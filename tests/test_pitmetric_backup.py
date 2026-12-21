import importlib.util
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch


MODULE = Path(__file__).resolve().parents[1] / "app/Console/pitmetric_backup.py"
SPEC = importlib.util.spec_from_file_location("pitmetric_backup", MODULE)
backup = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(backup)


class ConfigurationTests(unittest.TestCase):
    def test_s3_requires_https_without_embedded_secrets(self):
        with patch.dict(os.environ, {}, clear=True):
            self.assertIsNone(backup.validate_repository("s3:https://s3.example.test/bucket/pitmetric"))
            for value in ("s3:http://example.test/bucket", "s3:https://user:secret@example.test/bucket",
                          "s3:https://example.test", "s3:https://example.test/bucket?token=secret",
                          "/tmp/local"):
                with self.subTest(value=value), self.assertRaises(backup.BackupError):
                    backup.validate_repository(value)

    def test_local_repository_needs_explicit_test_mode(self):
        with tempfile.TemporaryDirectory() as path:
            with patch.dict(os.environ, {"PITMETRIC_BACKUP_ALLOW_LOCAL": "1"}, clear=True):
                self.assertEqual(backup.validate_repository(path), Path(path).resolve())
                with self.assertRaises(backup.BackupError):
                    backup.validate_repository(".")

    def test_secret_permissions_and_path_isolation(self):
        with tempfile.TemporaryDirectory() as path:
            folder = Path(path)
            key = folder / "key"
            key.write_text("test-only")
            key.chmod(0o644)
            with patch.dict(os.environ, {"RESTIC_PASSWORD_FILE": str(key)}, clear=True):
                with self.assertRaises(backup.BackupError):
                    backup.secret_file("RESTIC_PASSWORD_FILE")
                key.chmod(0o600)
                self.assertEqual(backup.secret_file("RESTIC_PASSWORD_FILE"), key.resolve())
            self.assertTrue(backup.overlap(folder, key))
            self.assertFalse(backup.overlap(folder / "public", folder / "private"))

    def test_bad_retention_values_fail_closed(self):
        for value in ("0", "-1", "", "2x", "10000"):
            with self.subTest(value=value), patch.dict(os.environ, {"KEEP": value}, clear=True):
                with self.assertRaises(backup.BackupError):
                    backup.positive_integer("KEEP", 7)

    def test_work_lock_prevents_overlapping_operations(self):
        with tempfile.TemporaryDirectory() as path:
            with backup.exclusive_run(Path(path)):
                with self.assertRaises(backup.BackupError), backup.exclusive_run(Path(path)):
                    self.fail("An overlapping run acquired the lock")


class RetentionTests(unittest.TestCase):
    def test_plan_never_deletes_and_is_scoped(self):
        with patch.dict(os.environ, {}, clear=True), patch.object(backup, "complete_snapshots"), \
                patch.object(backup, "restic") as restic:
            backup.retention("pitmetric-prod", False)
            arguments = restic.call_args.args
            self.assertIn("--dry-run", arguments)
            self.assertNotIn("--prune", arguments)
            self.assertIn("pitmetric-prod", arguments)
            self.assertIn(backup.COMPLETE, arguments)
            self.assertIn("--keep-last", arguments)

    def test_deletion_is_disabled_by_default(self):
        with patch.dict(os.environ, {}, clear=True), patch.object(backup, "restic") as restic:
            with self.assertRaises(backup.BackupError):
                backup.retention("pitmetric-prod", True)
            restic.assert_not_called()

    def test_integrity_failure_prevents_retention(self):
        with patch.dict(os.environ, {"PITMETRIC_BACKUP_ENABLE_RETENTION": "1"}, clear=True), \
                patch.object(backup, "complete_snapshots"), \
                patch.object(backup, "restic", side_effect=backup.BackupError("check failed")) as restic:
            with self.assertRaises(backup.BackupError):
                backup.retention("pitmetric-prod", True)
            restic.assert_called_once_with("check", "--read-data")


if __name__ == "__main__":
    unittest.main()
