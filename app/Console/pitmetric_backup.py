#!/usr/bin/env python3
"""Operator-only backup runner. Run outside the web container."""

import argparse
import contextlib
import datetime
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import tempfile
from urllib.parse import urlsplit


COMPLETE = "pitmetric-complete"
PENDING = "pitmetric-pending"


class BackupError(Exception):
    pass


def required(name):
    value = os.environ.get(name, "")
    if not value:
        raise BackupError(f"Missing setting: {name}")
    return value


def directory(name, private=False):
    path = Path(required(name)).resolve(strict=True)
    if not path.is_dir() or path == Path("/"):
        raise BackupError(f"{name} must be a dedicated directory")
    if private and (path.stat().st_uid != os.geteuid() or stat.S_IMODE(path.stat().st_mode) != 0o700):
        raise BackupError(f"{name} must be owned by the runner with mode 0700")
    return path


def secret_file(name):
    path = Path(required(name)).resolve(strict=True)
    metadata = path.stat()
    if (not stat.S_ISREG(metadata.st_mode) or metadata.st_uid != os.geteuid()
            or stat.S_IMODE(metadata.st_mode) & 0o077 or metadata.st_size == 0):
        raise BackupError(f"{name} must be a non-empty private file owned by the runner")
    return path


def overlap(first, second):
    return first == second or first.is_relative_to(second) or second.is_relative_to(first)


def validate_repository(value):
    if value.startswith("s3:"):
        parsed = urlsplit(value[3:])
        if (parsed.scheme != "https" or not parsed.hostname or not parsed.path.strip("/")
                or parsed.username or parsed.password or parsed.query or parsed.fragment):
            raise BackupError("Use an HTTPS S3 repository without credentials in its URL")
        return None

    if os.environ.get("PITMETRIC_BACKUP_ALLOW_LOCAL") == "1":
        path = Path(value)
        if not path.is_absolute():
            raise BackupError("Local test repository must have an absolute path")
        path = path.resolve(strict=True)
        if path.is_dir() and path != Path("/"):
            return path

    raise BackupError("An external HTTPS S3 repository is required (local mode is for tests only)")


def positive_integer(name, default):
    value = os.environ.get(name, str(default))
    if not re.fullmatch(r"[1-9][0-9]{0,3}", value):
        raise BackupError(f"{name} must be an integer between 1 and 9999")
    return value


def run(command, **kwargs):
    try:
        return subprocess.run(command, check=True, **kwargs)
    except subprocess.CalledProcessError as error:
        raise BackupError(f"{command[0]} failed with exit status {error.returncode}") from None
    except FileNotFoundError:
        raise BackupError(f"Required executable is missing: {command[0]}") from None


def restic(*arguments, **kwargs):
    return run(["restic", *map(str, arguments)], **kwargs)


def restic_json(*arguments):
    result = restic(*arguments, stdout=subprocess.PIPE, text=True)
    return json.loads(result.stdout)


def digest(path):
    with path.open("rb") as source:
        return hashlib.file_digest(source, "sha256").hexdigest()


def snapshot_digest(snapshot, path):
    try:
        with subprocess.Popen(["restic", "dump", snapshot, str(path)], stdout=subprocess.PIPE) as process:
            result = hashlib.file_digest(process.stdout, "sha256").hexdigest()
            if process.wait() != 0:
                raise BackupError("Could not read the encrypted database dump back")
            return result
    except FileNotFoundError:
        raise BackupError("Required executable is missing: restic") from None


@contextlib.contextmanager
def exclusive_run(work):
    fd = os.open(work / ".backup.lock", os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600)
    try:
        try:
            fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise BackupError("Another PitMetric backup operation is running") from None
        yield
    finally:
        os.close(fd)


def setup():
    repository = validate_repository(required("RESTIC_REPOSITORY"))
    password = secret_file("RESTIC_PASSWORD_FILE")
    work = directory("PITMETRIC_BACKUP_WORK_DIR", private=True)
    host = required("PITMETRIC_BACKUP_HOST")
    if not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9_.-]{0,63}", host):
        raise BackupError("PITMETRIC_BACKUP_HOST must be a stable, simple environment identifier")
    if repository is not None and (overlap(repository, work) or overlap(repository, password)):
        raise BackupError("The local repository must be separate from the work directory and secrets")
    # Force the private password file; do not allow env/command overrides.
    os.environ["RESTIC_PASSWORD_FILE"] = str(password)
    os.environ.pop("RESTIC_PASSWORD", None)
    os.environ.pop("RESTIC_PASSWORD_COMMAND", None)
    return work, host, repository, password


def backup(work, host, repository, password):
    public = directory("PITMETRIC_PUBLIC_DIR")
    private = directory("PITMETRIC_PRIVATE_DIR")
    credentials = secret_file("PITMETRIC_MYSQL_CNF")
    database = required("PITMETRIC_DATABASE")
    if not re.fullmatch(r"[A-Za-z0-9_]{1,64}", database):
        raise BackupError("Invalid MySQL database name")
    # Do not back up the work directory, the repository, or credential files.
    for location in (public, private):
        for excluded in (work, password, credentials, repository):
            if excluded is not None and overlap(location, excluded):
                raise BackupError("Media directories must be isolated from work, repository and secrets")
    if overlap(public, private):
        raise BackupError("Public and private media directories must be distinct")

    # Fail before a database dump if the repository/key are not usable.
    restic_json("snapshots", "--json")
    with tempfile.TemporaryDirectory(prefix="run-", dir=work) as temporary:
        stage = Path(temporary)
        payload = stage / "payload"
        payload.mkdir(mode=0o700)
        dump = payload / "database.sql"
        with dump.open("wb") as target:
            run([
                "mysqldump", f"--defaults-extra-file={credentials}",
                "--single-transaction", "--quick", "--skip-lock-tables",
                "--no-tablespaces", "--set-gtid-purged=OFF",
                "--routines", "--events", "--triggers", "--hex-blob",
                "--default-character-set=utf8mb4", database,
            ], stdout=target)
        if dump.stat().st_size == 0:
            raise BackupError("Database dump is empty")
        checksum = digest(dump)
        manifest = {
            "format": 1,
            "captured_at": datetime.datetime.now(datetime.timezone.utc).isoformat(),
            "database": database,
            "database_dump": str(dump),
            "database_sha256": checksum,
            "database_bytes": dump.stat().st_size,
            "public_media": str(public),
            "private_media": str(private),
        }
        (payload / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
        (payload / "database.sql.sha256").write_text(f"{checksum}  database.sql\n", encoding="ascii")

        # A partial snapshot (including restic exit 3) is never marked complete.
        # Keep progress output outside the payload so no growing log is archived.
        output = stage / "restic.jsonl"
        with output.open("w", encoding="utf-8") as log:
            restic("backup", "--json", "--host", host, "--tag", PENDING,
                   "--", payload, public, private, stdout=log)
        snapshot = None
        with output.open(encoding="utf-8") as log:
            for line in log:
                event = json.loads(line)
                if event.get("message_type") == "summary":
                    snapshot = event.get("snapshot_id")
        if not isinstance(snapshot, str) or not re.fullmatch(r"[0-9a-f]{8,64}", snapshot):
            raise BackupError("Backup did not produce a usable snapshot ID")

        entries = restic_json("snapshots", "--json", snapshot)
        if (len(entries) != 1 or entries[0].get("hostname") != host
                or entries[0].get("tags") != [PENDING]):
            raise BackupError("Unexpected pending snapshot metadata")
        if snapshot_digest(snapshot, dump) != checksum:
            raise BackupError("Database checksum did not match after encrypted upload")
        restic("check")
        restic("tag", "--set", COMPLETE, snapshot)
        print("PitMetric backup verified and marked complete.")


def complete_snapshots(host):
    entries = restic_json("snapshots", "--json", "--host", host, "--tag", COMPLETE)
    if not entries:
        raise BackupError("No complete snapshots exist for this environment")
    return entries


def retention(host, apply):
    daily = positive_integer("PITMETRIC_BACKUP_KEEP_DAILY", 7)
    weekly = positive_integer("PITMETRIC_BACKUP_KEEP_WEEKLY", 4)
    monthly = positive_integer("PITMETRIC_BACKUP_KEEP_MONTHLY", 6)
    if apply and os.environ.get("PITMETRIC_BACKUP_ENABLE_RETENTION") != "1":
        raise BackupError("Retention deletion is disabled; review retention-plan first")
    complete_snapshots(host)
    arguments = [
        "forget", "--host", host, "--tag", COMPLETE, "--group-by", "host,tags",
        "--keep-last", "1", "--keep-daily", daily,
        "--keep-weekly", weekly, "--keep-monthly", monthly,
    ]
    if apply:
        # Never expire known recovery points before checking repository data.
        restic("check", "--read-data")
        restic(*arguments, "--prune")
    else:
        restic(*arguments, "--dry-run")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=["backup", "verify", "retention-plan", "retention-apply"])
    args = parser.parse_args()
    os.umask(0o077)
    try:
        work, host, repository, password = setup()
        with exclusive_run(work):
            if args.command == "backup":
                backup(work, host, repository, password)
            elif args.command == "verify":
                complete_snapshots(host)
                restic("check", "--read-data")
                print("PitMetric repository integrity check passed.")
            else:
                retention(host, args.command == "retention-apply")
    except (BackupError, OSError, ValueError, json.JSONDecodeError) as error:
        # Avoid echoing raw settings or subprocess arguments into scheduler logs.
        message = str(error) if isinstance(error, BackupError) else type(error).__name__
        print(f"PitMetric backup operation failed: {message}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
