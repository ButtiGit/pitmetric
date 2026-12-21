"""A bounded file exchange between the web app and the isolated backup runner."""

import fcntl
import json
import os
import re
import shutil
import tarfile
import tempfile
import time
from pathlib import Path


MAX_BYTES = 2 * 1024**3
JOB_ID = re.compile(r'[0-9a-f]{32}')
SNAPSHOT = re.compile(r'[0-9a-f]{64}')
MEMBER = re.compile(r'config|(?:index|keys|snapshots)/[0-9a-f]{64}|data/[0-9a-f]{2}/[0-9a-f]{64}')


class PortalError(Exception):
    pass


def atomic_json(path, value):
    with tempfile.NamedTemporaryFile(dir=path.parent, mode='w', delete=False) as file:
        temporary = Path(file.name)
        json.dump(value, file, separators=(',', ':'))
    try:
        os.replace(temporary, path)
    finally:
        temporary.unlink(missing_ok=True)


def read_json(path):
    if path.is_symlink() or not path.is_file() or path.stat().st_size > 256 * 1024:
        raise PortalError('Invalid exchange metadata')
    return json.loads(path.read_text())


def pack_repository(repo, target):
    paths = sorted(repo.rglob('*'))
    estimated = 10240 + sum(512 + ((path.stat().st_size + 511) // 512) * 512 for path in paths if path.is_file() and not path.is_symlink())
    if estimated > MAX_BYTES or shutil.disk_usage(target.parent).free < estimated + 134217728:
        raise PortalError('Archive exceeds transfer limit or available space')
    with tarfile.open(target, 'w', format=tarfile.USTAR_FORMAT) as archive:
        for path in paths:
            if path.is_dir() and not path.is_symlink():
                continue
            name = path.relative_to(repo).as_posix()
            if path.is_symlink() or not path.is_file() or not MEMBER.fullmatch(name):
                raise PortalError('Unexpected portable repository content')
            info = archive.gettarinfo(str(path), arcname=name)
            if not info.isfile():
                raise PortalError('Unexpected portable repository file type')
            with path.open('rb') as file:
                archive.addfile(info, file)
    if target.stat().st_size > MAX_BYTES:
        raise PortalError('Archive exceeds the portal transfer limit')


def unpack_repository(source, target):
    if source.is_symlink() or not source.is_file() or not 0 < source.stat().st_size <= MAX_BYTES:
        raise PortalError('Invalid archive size')
    if shutil.disk_usage(target).free < source.stat().st_size:
        raise PortalError('Insufficient space to verify archive')
    seen = set()
    total = 0
    # No extractall(), compressed inputs, links, special nodes or arbitrary file names.
    with tarfile.open(source, 'r:') as archive:
        for member in archive:
            if (not member.isfile() or member.type not in (tarfile.REGTYPE, tarfile.AREGTYPE)
                    or not MEMBER.fullmatch(member.name) or member.name in seen or len(seen) >= 100000):
                raise PortalError('Archive contains unsupported or unsafe entries')
            total += member.size
            if member.size < 0 or total > source.stat().st_size:
                raise PortalError('Archive payload exceeds its declared size')
            seen.add(member.name)
            path = target / member.name
            path.parent.mkdir(parents=True, exist_ok=True)
            with archive.extractfile(member) as original, path.open('xb') as destination:
                shutil.copyfileobj(original, destination)
    if 'config' not in seen or not any(name.startswith('snapshots/') for name in seen):
        raise PortalError('Archive is not a portable backup repository')


class Portal:
    def __init__(self, runner, exchange):
        self.runner = runner
        self.exchange = exchange
        self.request = exchange / 'request.json'

    def repository_run(self, repo, args, stage, **kwargs):
        base = ['restic', '--repo', str(repo), '--password-file', str(self.runner.password), '--no-cache']
        return self.runner.run(base + args, stage, **kwargs)

    def snapshots(self, repo=None):
        args = ['--json', 'snapshots']
        if repo is None:
            raw = self.runner.restic(args + ['--host', self.runner.host, '--tag', 'pitmetric-complete'],
                                     'Read snapshot inventory', capture=True)
        else:
            raw = self.repository_run(repo, args, 'Read portable snapshot', capture=True)
        rows = json.loads(raw)
        if repo is not None and (len(rows) != 1 or rows[0].get('hostname') != self.runner.host
                                 or rows[0].get('tags') != ['pitmetric-complete']):
            raise PortalError('Portable repository must contain exactly one complete installation snapshot')
        return [row for row in rows if isinstance(row.get('id'), str) and SNAPSHOT.fullmatch(row['id'])]

    def publish(self):
        rows = sorted(self.snapshots(), key=lambda row: row['time'], reverse=True)[:100]
        atomic_json(self.exchange / 'catalog.json', {'updated_at': int(time.time()), 'snapshots': [
            {'id': row['id'], 'time': row['time']} for row in rows
        ]})

    def prepare(self, job_id, snapshot):
        if not isinstance(snapshot, str) or not SNAPSHOT.fullmatch(snapshot) or not any(
            row['id'] == snapshot for row in self.snapshots()
        ):
            raise PortalError('Requested complete snapshot is unavailable')
        stats = json.loads(self.runner.restic(['--json', 'stats', '--mode', 'raw-data', snapshot], 'Estimate export size', capture=True))
        estimate = int(stats.get('total_size', 0))
        if estimate > MAX_BYTES or shutil.disk_usage(self.runner.workdir).free < estimate + 134217728:
            raise PortalError('Insufficient space or snapshot exceeds transfer limit')
        archive = self.exchange / f'archive-{job_id}.tar'
        temporary = self.exchange / f'export-{job_id}.tmp'
        temporary.unlink(missing_ok=True)
        source = ['--from-repo', self.runner.repo, '--from-password-file', str(self.runner.password)]
        try:
            with tempfile.TemporaryDirectory(dir=self.runner.workdir) as directory:
                repo = Path(directory) / 'repository'
                self.repository_run(repo, ['init', '--copy-chunker-params', *source], 'Initialize portable repository')
                self.repository_run(repo, ['copy', *source, snapshot], 'Copy selected snapshot')
                self.repository_run(repo, ['check', '--read-data'], 'Verify portable repository')
                portable = self.snapshots(repo)
                if len(portable) != 1:
                    raise PortalError('Portable repository must contain one complete snapshot')
                pack_repository(repo, temporary)
                os.replace(temporary, archive)
                self.record_archive(job_id, portable[0], 'export', archive, snapshot)
        finally:
            temporary.unlink(missing_ok=True)

    def receive(self, job_id, size):
        source = self.exchange / f'incoming-{job_id}.tar'
        try:
            if source.is_symlink() or not source.is_file() or source.stat().st_size != size:
                raise PortalError('Upload is incomplete')
            with tempfile.TemporaryDirectory(dir=self.runner.workdir) as directory:
                repo = Path(directory)
                unpack_repository(source, repo)
                self.repository_run(repo, ['check', '--read-data'], 'Verify uploaded repository')
                rows = self.snapshots(repo)
                expected = {str(self.runner.workdir / 'database.sql'), os.environ['PITMETRIC_BACKUP_PUBLIC_DIR'],
                            os.environ['PITMETRIC_BACKUP_PRIVATE_DIR']}
                if len(rows) != 1 or set(rows[0].get('paths', [])) != expected:
                    raise PortalError('Archive is not a complete backup of this installation')
                archive = self.exchange / f'archive-{job_id}.tar'
                os.replace(source, archive)
                self.record_archive(job_id, rows[0], 'upload', archive, None)
        finally:
            source.unlink(missing_ok=True)

    def record_archive(self, job_id, row, origin, archive, source_snapshot):
        atomic_json(self.exchange / f'archive-{job_id}.json', {
            'id': job_id, 'snapshot': row['id'], 'source_snapshot': source_snapshot,
            'time': row['time'], 'origin': origin, 'size': archive.stat().st_size, 'created_at': int(time.time()),
        })

    def cleanup(self):
        cutoff = time.time() - 7 * 86400
        for path in self.exchange.glob('archive-*.json'):
            if not re.fullmatch(r'archive-[0-9a-f]{32}\.json', path.name) or path.is_symlink():
                continue
            if path.stat().st_mtime < cutoff:
                path.with_suffix('.tar').unlink(missing_ok=True)
                path.unlink(missing_ok=True)
        # Clean abandoned transfer/export files, but never touch an active request.
        for pattern in ('incoming-*.tar', 'export-*.tmp', 'archive-*.tar'):
            for path in self.exchange.glob(pattern):
                if path.is_symlink() or not path.is_file() or path.stat().st_mtime >= cutoff:
                    continue
                if path.name.startswith('archive-') and path.with_suffix('.json').exists():
                    continue
                path.unlink(missing_ok=True)

    def process(self):
        lock_path = self.exchange / 'exchange.lock'
        with os.fdopen(os.open(lock_path, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600), 'w') as lock:
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError:
                return
            if not self.request.exists():
                self.cleanup()
                self.publish()
                return
            job = read_json(self.request)
            self.cleanup()
            job_id, operation = job.get('id'), job.get('operation')
            if not isinstance(job_id, str) or not JOB_ID.fullmatch(job_id) or operation not in ('backup', 'export', 'import'):
                raise PortalError('Invalid backup request')
            if job.get('state') == 'uploading':
                if int(job.get('updated_at', 0)) > time.time() - 7200:
                    return
                (self.exchange / f'incoming-{job_id}.tar').unlink(missing_ok=True)
                atomic_json(self.exchange / 'result.json', {'id': job_id, 'operation': operation, 'status': 'failed', 'at': int(time.time())})
                self.request.unlink()
                return
            if job.get('state') not in ('queued', 'running'):
                raise PortalError('Invalid backup request state')
            if operation in ('export', 'import') and len(list(self.exchange.glob('archive-*.json'))) >= 4:
                if operation == 'import':
                    (self.exchange / f'incoming-{job_id}.tar').unlink(missing_ok=True)
                atomic_json(self.exchange / 'result.json', {'id': job_id, 'operation': operation, 'status': 'failed', 'at': int(time.time())})
                self.request.unlink()
                raise PortalError('Four portable archives already exist; download and wait for expiration or remove them on the host')
            job['state'] = 'running'
            atomic_json(self.request, job)
            status = 'failed'
            try:
                if operation == 'backup':
                    self.runner.backup()
                elif operation == 'export':
                    self.prepare(job_id, job.get('snapshot'))
                else:
                    self.receive(job_id, job.get('total'))
                status = 'success'
            except Exception as error:
                # Detailed Restic errors are in the runner-only log; do not expose paths to the web.
                self.runner.log.write(f'Portal operation failed: {type(error).__name__}\n'.encode())
                raise
            finally:
                atomic_json(self.exchange / 'result.json', {'id': job_id, 'operation': operation,
                            'status': status, 'at': int(time.time())})
                self.request.unlink(missing_ok=True)
                self.publish()
