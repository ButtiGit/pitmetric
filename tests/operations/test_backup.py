import fcntl
import json
import os
import shutil
import subprocess
import sys
import tempfile
import tarfile
import io
import time
import unittest
import uuid
from pathlib import Path


RUNNER = Path(__file__).resolve().parents[2] / 'bootstrap/operations/backup.py'
RESTIC = shutil.which('restic')


@unittest.skipUnless(RESTIC, 'restic executable required')
class BackupTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.work = self.root / 'work'
        self.public = self.root / 'public'
        self.private = self.root / 'private'
        self.bin = self.root / 'bin'
        for path in (self.work, self.public, self.private, self.bin):
            path.mkdir(mode=0o700)
        self.photo = self.private / 'gallery/photo.jpg'
        self.photo.parent.mkdir()
        self.photo.write_bytes(b'private photo fixture')
        self.video = self.public / 'video.mp4'
        self.video.write_bytes(b'public video fixture')
        self.document = self.private / 'document.pdf'
        self.document.write_bytes(b'document fixture')
        self.password = self.root / 'password'
        self.cnf = self.root / 'mysql.cnf'
        for path, contents in ((self.password, 'test-only-password'), (self.cnf, '[client]\npassword=test-only\n')):
            path.write_text(contents)
            path.chmod(0o600)
        self.repo = self.root / 'repo'
        self.repo.mkdir(mode=0o700)
        self.env = {**os.environ, 'PATH': str(self.bin) + os.pathsep + os.environ['PATH'],
                    'RESTIC_REPOSITORY': str(self.repo), 'RESTIC_PASSWORD_FILE': str(self.password),
                    'PITMETRIC_BACKUP_LOCAL_TEST': '1', 'PITMETRIC_BACKUP_HOST': 'test',
                    'PITMETRIC_BACKUP_DATABASE': 'pitmetric', 'PITMETRIC_BACKUP_MYSQL_CNF': str(self.cnf),
                    'PITMETRIC_BACKUP_WORK_DIR': str(self.work), 'PITMETRIC_BACKUP_PUBLIC_DIR': str(self.public),
                    'PITMETRIC_BACKUP_PRIVATE_DIR': str(self.private)}
        self.dump_content = 'CREATE TABLE fixture (id INT);\nINSERT INTO fixture VALUES (42);\n'
        self.fake_dump("printf '%s' " + repr(self.dump_content).replace('\\n', '\n'))
        self.restic('init')

    def fake_dump(self, body):
        executable = self.bin / 'mysqldump'
        executable.write_text('#!/bin/sh\n' + body + '\n')
        executable.chmod(0o700)

    def restic(self, *args):
        return subprocess.check_output([RESTIC, '--no-cache', *args], env=self.env,
                                       stderr=subprocess.STDOUT)

    def snapshots(self):
        return json.loads(self.restic('--json', 'snapshots'))

    def action(self, action='backup', env=None, success=True):
        result = subprocess.run([sys.executable, str(RUNNER), action], env=env or self.env,
                                capture_output=True, text=True)
        if success:
            details = (self.work / 'last-run.log').read_text() if (self.work / 'last-run.log').exists() else ''
            self.assertEqual(result.returncode, 0, result.stderr + details)
        else:
            self.assertNotEqual(result.returncode, 0, result.stdout)
        return result

    def test_backup_verify_restore_and_retention_preview(self):
        self.action()
        snapshots = self.snapshots()
        self.assertEqual(len(snapshots), 1)
        self.assertEqual(snapshots[0]['tags'], ['pitmetric-complete'])
        self.assertFalse((self.work / 'database.sql').exists())
        self.action('check')
        restored = self.root / 'restored'
        self.restic('restore', snapshots[0]['id'], '--target', str(restored), '--verify')
        for source in (self.photo, self.video, self.document):
            self.assertEqual((restored / source.relative_to('/')).read_bytes(), source.read_bytes())
        self.assertEqual((restored / (self.work / 'database.sql').relative_to('/')).read_text(), self.dump_content)
        self.action('retention-plan')
        self.assertEqual(self.snapshots(), snapshots)
        # At minimum the two newest complete snapshots must survive an actual retention run.
        self.action()
        self.action()
        self.action()
        before = self.snapshots()
        newest = sorted(before, key=lambda row: row['time'])[-2:]
        self.action('retention-apply')
        retained = {row['id'] for row in self.snapshots()}
        self.assertTrue({row['id'] for row in newest}.issubset(retained))
        self.assertLess(len(retained), len(before))

    def test_dump_failure_and_empty_dump_do_not_publish_snapshot(self):
        self.fake_dump('echo partial; echo private-path >&2; exit 1')
        result = self.action(success=False)
        self.assertNotIn('private-path', result.stderr)
        self.assertFalse((self.work / 'database.sql').exists())
        self.assertEqual(self.snapshots(), [])
        self.fake_dump('exit 0')
        self.action(success=False)
        self.assertEqual(self.snapshots(), [])
        self.assertFalse((self.work / 'database.sql').exists())

    def test_missing_source_and_insecure_configuration_fail_closed(self):
        self.action(env={**self.env, 'PITMETRIC_BACKUP_PRIVATE_DIR': str(self.root / 'absent')}, success=False)
        self.action(env={**self.env, 'RESTIC_REPOSITORY': 's3:http://example.com/bucket'}, success=False)
        self.action(env={**self.env, 'PITMETRIC_BACKUP_LOCAL_TEST': '0'}, success=False)
        self.cnf.chmod(0o644)
        self.action(success=False)
        self.assertEqual(self.snapshots(), [])

    def test_overlapping_operations_are_rejected(self):
        with (self.work / 'operation.lock').open('w') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            self.action(success=False)
        self.assertEqual(self.snapshots(), [])

    def test_unverified_snapshot_cannot_be_marked_complete(self):
        fake = self.bin / 'restic'
        # Run real backup but simulate a failed integrity check before publication.
        fake.write_text(f'#!/bin/sh\nfor arg in "$@"; do\n'
                        '  if [ "$arg" = check ]; then exit 1; fi\n'
                        f'done\nexec "{RESTIC}" "$@"\n')
        fake.chmod(0o700)
        self.action(success=False)
        snapshots = self.snapshots()
        self.assertEqual(len(snapshots), 1)
        self.assertEqual(snapshots[0]['tags'], ['pitmetric-pending'])
        self.assertFalse((self.work / 'database.sql').exists())
        fake.unlink()
        self.action('retention-apply')
        self.assertEqual(self.snapshots(), snapshots)

    def test_local_portal_create_export_upload_and_reject_unsafe_archive(self):
        exchange = self.root / 'exchange'
        exchange.mkdir(mode=0o700)
        self.env.update(PITMETRIC_BACKUP_LOCAL='1', PITMETRIC_BACKUP_LOCAL_TEST='0',
                        PITMETRIC_BACKUP_EXCHANGE=str(exchange))

        def request(operation, **fields):
            job = {'id': uuid.uuid4().hex, 'operation': operation, 'state': 'queued', **fields}
            (exchange / 'request.json').write_text(json.dumps(job))
            return job['id']

        request('backup')
        self.action('portal')
        snapshot = json.loads((exchange / 'catalog.json').read_text())['snapshots'][0]['id']
        exported = request('export', snapshot=snapshot)
        self.action('portal')
        archive = exchange / f'archive-{exported}.tar'
        self.assertTrue(archive.is_file())
        self.assertNotIn(b'private photo fixture', archive.read_bytes())
        self.assertNotIn(self.dump_content.encode(), archive.read_bytes())
        uploaded = request('import', total=archive.stat().st_size)
        shutil.copyfile(archive, exchange / f'incoming-{uploaded}.tar')
        self.action('portal')
        metadata = json.loads((exchange / f'archive-{uploaded}.json').read_text())
        self.assertEqual(metadata['origin'], 'upload')
        self.assertEqual(len(self.snapshots()), 1)  # Upload does not mutate live repository/database.
        unsafe = request('import', total=0)
        incoming = exchange / f'incoming-{unsafe}.tar'
        with tarfile.open(incoming, 'w') as bundle:
            item = tarfile.TarInfo('../escaped')
            item.size = 3
            bundle.addfile(item, io.BytesIO(b'bad'))
        job = json.loads((exchange / 'request.json').read_text())
        job['total'] = incoming.stat().st_size
        (exchange / 'request.json').write_text(json.dumps(job))
        self.action('portal', success=False)
        self.assertFalse((exchange / f'archive-{unsafe}.tar').exists())
        self.assertFalse((self.work / 'escaped').exists())
        self.assertEqual(json.loads((exchange / 'result.json').read_text())['status'], 'failed')
        # Expired uploads are cleared without creating a copy.
        partial = request('import', total=100, state='uploading', updated_at=int(time.time()) - 7300)
        (exchange / f'incoming-{partial}.tar').write_bytes(b'partial')
        self.action('portal')
        self.assertFalse((exchange / 'request.json').exists())
        self.assertFalse((exchange / f'incoming-{partial}.tar').exists())

    @unittest.skipUnless(os.environ.get('PITMETRIC_TEST_MYSQL') == '1', 'isolated MySQL CI service required')
    def test_mysql_dump_restores_rows_and_binary_data(self):
        # Only enabled for the disposable CI database. Never reuse live credentials.
        database = 'backup_test_' + uuid.uuid4().hex
        target = database + '_restore'
        self.cnf.write_text('[client]\nhost=127.0.0.1\nport=3306\nuser=root\npassword=backup-ci-only\n')
        (self.bin / 'mysqldump').unlink()

        def mysql(sql, db=None):
            args = ['mysql', f'--defaults-file={self.cnf}', '--batch', '--skip-column-names']
            if db:
                args.append(db)
            return subprocess.check_output(args, input=sql.encode(), stderr=subprocess.STDOUT).decode()

        try:
            mysql(f'CREATE DATABASE {database}; CREATE DATABASE {target};')
            mysql("CREATE TABLE fixture (id INT PRIMARY KEY, media LONGBLOB NOT NULL) ENGINE=InnoDB;"
                  " INSERT INTO fixture VALUES (42, UNHEX('00FFAACC'));", database)
            exchange = self.root / 'real-mysql-exchange'
            exchange.mkdir(mode=0o700)
            self.env.update(PITMETRIC_BACKUP_DATABASE=database, PITMETRIC_BACKUP_EXCHANGE=str(exchange))
            self.action()
            snapshot = self.snapshots()[0]
            job = {'id': uuid.uuid4().hex, 'operation': 'export', 'state': 'queued', 'snapshot': snapshot['id']}
            (exchange / 'request.json').write_text(json.dumps(job))
            self.action('portal')
            portable = self.root / 'portable-repository'
            portable.mkdir()
            with tarfile.open(exchange / f"archive-{job['id']}.tar", 'r:') as archive:
                archive.extractall(portable, filter='data')  # Trusted test fixture generated by the runner.
            metadata = json.loads((exchange / f"archive-{job['id']}.json").read_text())
            restored = self.root / 'restore-mysql'
            self.restic('--repo', str(portable), 'restore', metadata['snapshot'], '--target', str(restored), '--verify')
            dump = restored / (self.work / 'database.sql').relative_to('/')
            mysql(dump.read_text(), target)
            self.assertEqual(mysql('SELECT id, HEX(media) FROM fixture;', target).strip(), '42\t00FFAACC')
        finally:
            mysql(f'DROP DATABASE IF EXISTS {target}; DROP DATABASE IF EXISTS {database};')


if __name__ == '__main__':
    unittest.main()
