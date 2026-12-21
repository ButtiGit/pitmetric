#!/usr/bin/env python3
"""Operator-only disaster recovery runner; does not execute in the web process."""

import argparse
import fcntl
import json
import os
import re
import stat
import subprocess
import sys
import tarfile
import time
from pathlib import Path
from urllib.parse import urlsplit

from backup_portal import Portal, PortalError


PENDING = 'pitmetric-pending'
COMPLETE = 'pitmetric-complete'


class BackupError(Exception):
    pass


def required(name):
    value = os.environ.get(name)
    if not value:
        raise BackupError(f'Missing configuration: {name}')
    return value


def private_path(name, directory=False):
    path = Path(required(name))
    if not path.is_absolute() or path.is_symlink():
        raise BackupError(f'{name} must be an absolute, non-symlink path')
    info = path.stat()
    expected_type = stat.S_ISDIR if directory else stat.S_ISREG
    if not expected_type(info.st_mode) or info.st_uid != os.geteuid() or info.st_mode & 0o077:
        raise BackupError(f'{name} must be owned by the runner and inaccessible to group/others')
    return path.resolve(strict=True)


def source_directory(name):
    path = Path(required(name))
    if not path.is_absolute() or path.is_symlink() or not path.is_dir():
        raise BackupError(f'{name} must be an existing absolute upload directory')
    return path.resolve(strict=True)


def overlaps(a, b):
    return a == b or a in b.parents or b in a.parents


def repository():
    repo = required('RESTIC_REPOSITORY')
    if repo.startswith('s3:https://'):
        endpoint = urlsplit(repo[3:])
        if endpoint.hostname and endpoint.path.strip('/') and not (
            endpoint.username or endpoint.password or endpoint.query or endpoint.fragment
        ):
            return repo
    if (os.environ.get('PITMETRIC_BACKUP_LOCAL') == '1' or os.environ.get('PITMETRIC_BACKUP_LOCAL_TEST') == '1') and Path(repo).is_absolute():
        path = Path(repo)
        if path.is_dir() and not path.is_symlink() and path.stat().st_uid == os.geteuid() and not path.stat().st_mode & 0o077:
            return str(path.resolve(strict=True))
    raise BackupError('Configure a private local repository or a dedicated HTTPS S3 repository')


class Runner:
    def __init__(self, workdir, log):
        self.workdir = workdir
        self.log = log
        self.password = private_path('RESTIC_PASSWORD_FILE')
        if not self.password.read_bytes().strip():
            raise BackupError('RESTIC_PASSWORD_FILE is empty')
        self.repo = repository()
        self.host = required('PITMETRIC_BACKUP_HOST')
        if not re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9._-]{0,63}', self.host):
            raise BackupError('Invalid PITMETRIC_BACKUP_HOST')
        # Do not let inherited Restic options override required security controls.
        self.env = {k: v for k, v in os.environ.items() if not k.startswith('RESTIC_')}
        self.env['TMPDIR'] = str(workdir)
        self.base = ['restic', '--repo', self.repo, '--password-file', str(self.password),
                     '--no-cache', '--retry-lock', '2m']

    def run(self, args, stage, *, output=None, capture=False, env=None):
        try:
            result = subprocess.run(args, stdin=subprocess.DEVNULL,
                                    stdout=subprocess.PIPE if capture else (output or self.log),
                                    stderr=self.log, env=env or self.env, check=False)
        except OSError as error:
            raise BackupError(f'{stage} could not start') from error
        if capture:
            self.log.write(result.stdout)
        if result.returncode != 0:
            raise BackupError(f'{stage} failed (exit {result.returncode})')
        return result.stdout if capture else None

    def restic(self, args, stage, **kwargs):
        return self.run(self.base + args, stage, **kwargs)

    def backup(self):
        public = source_directory('PITMETRIC_BACKUP_PUBLIC_DIR')
        private = source_directory('PITMETRIC_BACKUP_PRIVATE_DIR')
        if any(overlaps(a, b) for a, b in ((public, private), (public, self.workdir),
                                          (private, self.workdir), (public, self.password),
                                          (private, self.password))):
            raise BackupError('Backup sources, credentials and working directory must be separate')
        defaults = private_path('PITMETRIC_BACKUP_MYSQL_CNF')
        if overlaps(public, defaults) or overlaps(private, defaults):
            raise BackupError('MySQL credentials must not be stored in upload directories')
        if Path(self.repo).is_absolute() and any(overlaps(Path(self.repo), item) for item in (public, private, self.workdir, self.password, defaults)):
            raise BackupError('Local repository must be separate from uploads, temporary work and secrets')
        database = required('PITMETRIC_BACKUP_DATABASE')
        if not re.fullmatch(r'[a-zA-Z0-9_][a-zA-Z0-9_$-]{0,63}', database):
            raise BackupError('Invalid database name')

        dump = self.workdir / 'database.sql'
        # With the lock held, remove a stale dump left by an interrupted runner.
        dump.unlink(missing_ok=True)
        try:
            with dump.open('xb') as file:
                self.run(['mysqldump', f'--defaults-file={defaults}', '--single-transaction',
                          '--quick', '--skip-lock-tables', '--no-tablespaces',
                          '--set-gtid-purged=OFF', '--hex-blob', '--default-character-set=utf8mb4',
                          '--triggers', database], 'MySQL dump', output=file,
                         env={k: v for k, v in self.env.items() if not k.startswith(('AWS_', 'MYSQL_'))})
            if dump.stat().st_size == 0:
                raise BackupError('MySQL returned an empty dump')

            result = self.restic(['--json', 'backup', '--host', self.host, '--tag', PENDING,
                                  '--group-by', 'host,paths', '--', str(dump), str(public), str(private)],
                                 'Snapshot creation', capture=True)
            summary = [json.loads(line) for line in result.splitlines() if line.strip()]
            ids = [row.get('snapshot_id') for row in summary if row.get('message_type') == 'summary']
            if len(ids) != 1 or not isinstance(ids[0], str) or not re.fullmatch(r'[0-9a-f]{8,64}', ids[0]):
                raise BackupError('Restic did not confirm a snapshot identifier')
            # Exit 3 means an incomplete snapshot; run() rejects it before tagging or retention.
            self.restic(['check'], 'Repository integrity check')
            self.restic(['tag', '--add', COMPLETE, '--remove', PENDING, ids[0]], 'Snapshot approval')
            print('Backup complete: encrypted snapshot and repository integrity check succeeded.')
        finally:
            dump.unlink(missing_ok=True)

    def retention(self, apply):
        policy = ['forget', '--host', self.host, '--tag', COMPLETE, '--group-by', 'host,tags',
                  '--keep-last', '2', '--keep-daily', '7', '--keep-weekly', '4', '--keep-monthly', '3']
        if apply:
            self.restic(['check', '--read-data'], 'Full data integrity check')
            self.restic(policy + ['--prune'], 'Retention and prune')
            self.restic(['check'], 'Post-retention integrity check')
            print('Retention applied and repository verified.')
        else:
            self.restic(policy + ['--dry-run'], 'Retention preview')
            print('Retention preview generated in the private operation log; nothing deleted.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['backup', 'check', 'retention-plan', 'retention-apply', 'portal'])
    parser.add_argument('--wait', type=int, default=0, choices=range(0, 3601), metavar='SECONDS')
    args = parser.parse_args()
    os.umask(0o077)
    try:
        workdir = private_path('PITMETRIC_BACKUP_WORK_DIR', directory=True)
        # Work directory must be created by the operator with mode 0700, outside the web root.
        lock_path = workdir / 'operation.lock'
        with os.fdopen(os.open(lock_path, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600), 'w') as lock:
            deadline = time.monotonic() + args.wait
            while True:
                try:
                    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
                    break
                except BlockingIOError as error:
                    if args.action == 'portal':
                        return 0
                    if time.monotonic() >= deadline:
                        raise BackupError('Another backup operation is running') from error
                    time.sleep(1)
            log_path = workdir / 'last-run.log'
            with os.fdopen(os.open(log_path, os.O_CREAT | os.O_WRONLY | os.O_TRUNC | os.O_NOFOLLOW,
                                   0o600), 'wb', buffering=0) as log:
                runner = Runner(workdir, log)
                if args.action == 'portal':
                    exchange = private_path('PITMETRIC_BACKUP_EXCHANGE', directory=True)
                    sources = [source_directory('PITMETRIC_BACKUP_PUBLIC_DIR'), source_directory('PITMETRIC_BACKUP_PRIVATE_DIR'), workdir, runner.password, private_path('PITMETRIC_BACKUP_MYSQL_CNF')]
                    if Path(runner.repo).is_absolute():
                        sources.append(Path(runner.repo))
                    if any(overlaps(exchange, item) for item in sources):
                        raise BackupError('Portal exchange must be separate from uploads, work, repository and credentials')
                    Portal(runner, exchange).process()
                elif args.action == 'backup':
                    runner.backup()
                elif args.action == 'check':
                    runner.restic(['check', '--read-data'], 'Full data integrity check')
                    print('Full repository data integrity check succeeded.')
                else:
                    runner.retention(args.action == 'retention-apply')
    except (BackupError, PortalError, OSError, ValueError, tarfile.TarError) as error:
        # Subprocess output may contain customer paths; keep it in the restricted log, not cron output.
        message = str(error) if isinstance(error, (BackupError, PortalError)) else 'Invalid configuration or local I/O error'
        print(f'PitMetric backup: {message}. Inspect the private operation log if available.', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
