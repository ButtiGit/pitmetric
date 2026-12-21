#!/usr/bin/env bash
set -euo pipefail
umask 077

# Test fixtures only. The CI MySQL service is disposable and never uses production credentials.
: "${MYSQL_TEST_PORT:?Missing disposable MySQL test service port}"
: "${MYSQL_TEST_PASSWORD:?Missing fixture password}"
root="$(mktemp -d)"
trap 'rm -rf -- "$root"' EXIT

mkdir -m 700 "$root"/{work,repo,public,private,restored}
export PITMETRIC_BACKUP_ALLOW_LOCAL=1
export RESTIC_REPOSITORY="$root/repo"
export RESTIC_PASSWORD_FILE="$root/restic-password"
export PITMETRIC_BACKUP_WORK_DIR="$root/work"
export PITMETRIC_BACKUP_HOST=pitmetric-ci
export PITMETRIC_MYSQL_CNF="$root/mysql.cnf"
export PITMETRIC_DATABASE=pitmetric_fixture
export PITMETRIC_PUBLIC_DIR="$root/public"
export PITMETRIC_PRIVATE_DIR="$root/private"
printf 'fixture-repository-password-not-for-production\n' > "$RESTIC_PASSWORD_FILE"
printf '[client]\nhost=127.0.0.1\nport=%s\nuser=root\npassword=%s\n' \
    "$MYSQL_TEST_PORT" "$MYSQL_TEST_PASSWORD" > "$PITMETRIC_MYSQL_CNF"

mysql --defaults-extra-file="$PITMETRIC_MYSQL_CNF" <<'SQL'
CREATE DATABASE pitmetric_fixture;
CREATE DATABASE pitmetric_fixture_restore;
USE pitmetric_fixture;
CREATE TABLE records (id INT PRIMARY KEY, label VARCHAR(100), payload BLOB) ENGINE=InnoDB;
INSERT INTO records VALUES (1, 'PitMetric fixture', X'000102FEFF');
CREATE VIEW record_labels AS SELECT label FROM records;
SQL

mkdir "$PITMETRIC_PUBLIC_DIR/posts" "$PITMETRIC_PRIVATE_DIR/documents"
printf 'historic post media fixture\000\001' > "$PITMETRIC_PUBLIC_DIR/posts/photo.bin"
printf 'private document fixture\002\003' > "$PITMETRIC_PRIVATE_DIR/documents/doc.bin"
restic init

runner=(python3 app/Console/pitmetric_backup.py)
"${runner[@]}" backup
"${runner[@]}" verify
"${runner[@]}" retention-plan

snapshot="$(restic snapshots --json --host "$PITMETRIC_BACKUP_HOST" --tag pitmetric-complete | python3 -c 'import json,sys; v=json.load(sys.stdin); assert len(v)==1; print(v[0]["id"])')"
restic restore "$snapshot" --target "$root/restored" --verify
manifest="$(find "$root/restored" -name manifest.json -type f)"
test -n "$manifest"
payload="$(dirname "$manifest")"
(cd "$payload" && sha256sum -c database.sql.sha256)
mysql --defaults-extra-file="$PITMETRIC_MYSQL_CNF" pitmetric_fixture_restore < "$payload/database.sql"
test "$(mysql --defaults-extra-file="$PITMETRIC_MYSQL_CNF" -Nse 'SELECT CONCAT(label,":",HEX(payload)) FROM pitmetric_fixture_restore.records')" = "PitMetric fixture:000102FEFF"
test "$(mysql --defaults-extra-file="$PITMETRIC_MYSQL_CNF" -Nse 'SELECT label FROM pitmetric_fixture_restore.record_labels')" = "PitMetric fixture"
cmp "$PITMETRIC_PUBLIC_DIR/posts/photo.bin" "$root/restored$PITMETRIC_PUBLIC_DIR/posts/photo.bin"
cmp "$PITMETRIC_PRIVATE_DIR/documents/doc.bin" "$root/restored$PITMETRIC_PRIVATE_DIR/documents/doc.bin"

# A missing database or mount must never be treated as a successful backup.
if PITMETRIC_DATABASE=nonexistent_database "${runner[@]}" backup; then
    echo "Missing database was accepted" >&2; exit 1
fi
if PITMETRIC_PRIVATE_DIR="$root/missing" "${runner[@]}" backup; then
    echo "Missing media was accepted" >&2; exit 1
fi
if "${runner[@]}" retention-apply; then
    echo "Retention was enabled without authorization" >&2; exit 1
fi
test "$(restic snapshots --json --host "$PITMETRIC_BACKUP_HOST" --tag pitmetric-complete | python3 -c 'import json,sys; print(len(json.load(sys.stdin)))')" = 1
test -z "$(find "$root/work" -maxdepth 1 -type d -name 'run-*' -print)"

# The encrypted repository cannot be opened with a different password.
printf 'wrong-fixture-password\n' > "$root/wrong-password"
if RESTIC_PASSWORD_FILE="$root/wrong-password" restic snapshots --json; then
    echo "Repository opened with the wrong password" >&2; exit 1
fi

# The retention policy is explicitly enabled, scoped to this host and complete
# snapshots, and retains the current recovery point. Other groups must survive.
restic backup --host "$PITMETRIC_BACKUP_HOST" --tag pitmetric-complete --time '2020-01-01 01:00:00' "$PITMETRIC_PUBLIC_DIR"
restic backup --host unrelated-ci --tag pitmetric-complete --time '2020-01-01 01:00:00' "$PITMETRIC_PUBLIC_DIR"
restic backup --host "$PITMETRIC_BACKUP_HOST" --tag pitmetric-pending --time '2020-01-01 01:00:00' "$PITMETRIC_PUBLIC_DIR"
export PITMETRIC_BACKUP_KEEP_DAILY=1 PITMETRIC_BACKUP_KEEP_WEEKLY=1 PITMETRIC_BACKUP_KEEP_MONTHLY=1
"${runner[@]}" retention-plan
test "$(restic snapshots --json --host "$PITMETRIC_BACKUP_HOST" --tag pitmetric-complete | python3 -c 'import json,sys; print(len(json.load(sys.stdin)))')" = 2
PITMETRIC_BACKUP_ENABLE_RETENTION=1 "${runner[@]}" retention-apply
restic snapshots --json | python3 -c 'import json,sys; v=json.load(sys.stdin); assert len(v)==3; assert any(x["id"]==sys.argv[1] for x in v); assert any(x["hostname"]=="unrelated-ci" for x in v); assert any("pitmetric-pending" in x.get("tags",[]) for x in v)' "$snapshot"
"${runner[@]}" verify
echo "MySQL + public/private encrypted backup, restore, failure and retention checks passed."
