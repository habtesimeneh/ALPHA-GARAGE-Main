# ALPHA GARAGE — Backup Restore Test Procedure

**Purpose:** Prove that an encrypted ALPHA GARAGE backup can be decrypted, restored and verified safely.  
**Scope:** Restore **only** into a disposable scratch database and scratch storage path.  
**Hard rule:** This procedure never drops, overwrites or restores the production database. Production cutover is a separate, approved change and is out of scope here.  
**Do not execute this document as part of the read-only Phase 1 audit.** It is an operator procedure to be run later on an isolated host or disposable MySQL instance.

---

## 1. Safety model

- Production database name: `garage_management_system` (never used as a restore target here).
- Scratch database name: `garage_restore_test_YYYYMMDD_HHMM` (must match the `garage_restore_test_` prefix).
- Scratch storage path: a temporary directory outside the web root, for example `/var/tmp/alpha-restore-YYYYMMDD`.
- Restore account: a dedicated account with privileges only on the scratch database, not `root`, not `garage_migrator`, not the runtime account.
- Encryption key/passphrase: supplied from the approved secret store; never printed, never copied beside the backup, never committed.
- Plaintext dump and decrypted uploads exist only inside the scratch directory, mode `0700`; remove them immediately after verification using an approved secure-deletion method.

Abort immediately if any of these is true:

- The target name is `garage_management_system` or does not start with `garage_restore_test_`.
- The SHA-256 sidecar does not match.
- Decryption fails authentication (GCM tag/HMAC/GPG failure). Do not “try again” with a different key on the same file.
- The dump contains `DROP DATABASE`, `CREATE DATABASE`, or `USE garage_management_system` unexpectedly. The backup script is supposed to strip database-level statements; treat a violation as an incident.
- The archive contains absolute paths, `../`, symlinks, device files, or ownership metadata that would escape the scratch directory.

---

## 2. Prerequisites

- [ ] A recent encrypted backup set:
  - `garage_management_system_<STAMP>.sql.gz.enc` or `.gpg`
  - `garage_management_system_<STAMP>_uploads.tar.gz.enc` or `.gpg`
  - matching `.sha256` sidecars (and `.hmac` sidecars if OpenSSL fallback was used)
- [ ] The approved passphrase file (mode `0600`, root-owned) or GPG private key available through the approved escrow process.
- [ ] A disposable MySQL 8 instance or isolated host with enough free disk for decrypted dump + restored database + uploads.
- [ ] `php` 8.3 and the application’s `scripts/backup_crypto.php`.
- [ ] A scratch database account with only the privileges needed for `CREATE`, `INSERT`, `SELECT`, `SHOW VIEW`, `TRIGGER` and `EVENT` on the scratch database. If the dump contains definers/triggers, coordinate with the DBA; do not grant global privileges as a shortcut.
- [ ] A change ticket for the **test**, including the scratch host and destruction time.
- [ ] No production application is pointed at the scratch host during the test.

**Never** use a production `local.php`, production FPM pool, or production storage path for the scratch restore. Use explicit environment overrides in the verification shell.

---

## 3. Test procedure

### Step 0 — Record the inventory

```bash
set -euo pipefail
umask 077

BACKUP_SRC="/secure/offsite/alpha-garage"          # adjust
STAMP="20261128_020000"                            # backup timestamp
SCRATCH_DB="garage_restore_test_$(date +%Y%m%d_%H%M)"
SCRATCH_DIR="$(mktemp -d /var/tmp/alpha-restore-XXXXXXXX)"
SCRATCH_STORAGE="$SCRATCH_DIR/storage"

case "$SCRATCH_DB" in
  garage_restore_test_*) ;;
  *) echo "Refusing: unsafe scratch database name" >&2; exit 1 ;;
esac

printf 'scratch_db=%s\nscratch_dir=%s\n' "$SCRATCH_DB" "$SCRATCH_DIR"
ls -l "$BACKUP_SRC" | tail -20
```

- [ ] Record the selected filenames, sizes and timestamps in the change ticket.
- [ ] Do not print passwords, passphrases or key material.

### Step 1 — Verify the checksum before decrypting

```bash
cd "$BACKUP_SRC"
sha256sum -c "garage_management_system_${STAMP}.sql.gz.enc.sha256"
sha256sum -c "garage_management_system_${STAMP}_uploads.tar.gz.enc.sha256"
```

For the OpenSSL fallback, verify the HMAC **before** decryption using the sidecar and the approved key material:

```bash
# Only if this backup used the OpenSSL Encrypt-then-MAC fallback.
openssl dgst -sha256 -hmac "$(cat /secure/keys/backup.hmac.key)" \
  "garage_management_system_${STAMP}.sql.gz.enc" | awk '{print $NF}'
# Compare with the value in the .hmac sidecar; do not echo the key.
```

- [ ] Both checksums verify.
- [ ] Any mismatch stops the test and opens an incident; do not restore an unverified artifact.

### Step 2 — Decrypt into the scratch directory

Use the project’s fail-closed decryptor for the `AGY_GCM1` format:

```bash
php scripts/backup_crypto.php decrypt \
  "$BACKUP_SRC/garage_management_system_${STAMP}.sql.gz.enc" \
  "$SCRATCH_DIR/db.sql.gz" \
  /secure/keys/backup.pass

php scripts/backup_crypto.php decrypt \
  "$BACKUP_SRC/garage_management_system_${STAMP}_uploads.tar.gz.enc" \
  "$SCRATCH_DIR/uploads.tar.gz" \
  /secure/keys/backup.pass
```

For GPG backups, use the escrowed private key non-interactively and verify the signature/recipient policy:

```bash
gpg --batch --yes --decrypt \
  --output "$SCRATCH_DIR/db.sql.gz" \
  "$BACKUP_SRC/garage_management_system_${STAMP}.sql.gz.gpg"
```

- [ ] Decryption succeeds without authentication errors.
- [ ] `gzip -t "$SCRATCH_DIR/db.sql.gz"` succeeds.
- [ ] `tar -tzf "$SCRATCH_DIR/uploads.tar.gz"` lists only expected relative paths; inspect before extraction.

### Step 3 — Pre-restore dump inspection

```bash
gzip -dc "$SCRATCH_DIR/db.sql.gz" > "$SCRATCH_DIR/db.sql"

if grep -Eiq '^[[:space:]]*(DROP[[:space:]]+DATABASE|CREATE[[:space:]]+DATABASE|USE[[:space:]]+`?garage_management_system)' "$SCRATCH_DIR/db.sql"; then
  echo "STOP: dump contains database-level statements" >&2
  exit 1
fi

head -40 "$SCRATCH_DIR/db.sql"
```

- [ ] No `DROP DATABASE`, `CREATE DATABASE`, or production `USE` statement.
- [ ] The dump is a normal schema/data dump, not a full server dump.
- [ ] The file is readable only by the restore operator (`0600`).

### Step 4 — Create the scratch database and restore

Connect with a **scratch-only** defaults file, not the production application account:

```bash
cat > "$SCRATCH_DIR/restore.cnf" <<'CNF'
[client]
user=garage_restore
password=<SCRATCH_RESTORE_PASSWORD>
host=127.0.0.1
port=3306
CNF
chmod 600 "$SCRATCH_DIR/restore.cnf"

mysql --defaults-extra-file="$SCRATCH_DIR/restore.cnf" \
  -e "CREATE DATABASE \`$SCRATCH_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

mysql --defaults-extra-file="$SCRATCH_DIR/restore.cnf" "$SCRATCH_DB" < "$SCRATCH_DIR/db.sql"

mysql --defaults-extra-file="$SCRATCH_DIR/restore.cnf" \
  -e "SELECT COUNT(*) AS tables_count FROM information_schema.tables WHERE table_schema = '$SCRATCH_DB';" 
```

- [ ] `CREATE DATABASE` targets only the `garage_restore_test_*` name.
- [ ] Restore completes without errors.
- [ ] Table count is **35** for the current schema (adjust only if an approved migration changed the count).
- [ ] No production database name appears in the restore shell history or defaults file.

### Step 5 — Restore uploads into scratch storage

```bash
mkdir -p "$SCRATCH_STORAGE/uploads"
tar -xzf "$SCRATCH_DIR/uploads.tar.gz" \
  --no-same-owner --no-same-permissions \
  -C "$SCRATCH_STORAGE"

find "$SCRATCH_STORAGE/uploads" -type f | wc -l
find "$SCRATCH_STORAGE/uploads" -type l -print
```

- [ ] Extraction stays inside `$SCRATCH_STORAGE`.
- [ ] No symlinks, device nodes or paths escaping the target.
- [ ] File count is recorded and compared with the backup manifest or known source count.

### Step 6 — Verify data, schema and audit chain

Point the verification process at the scratch database and scratch storage, never at production:

```bash
export GMS_DB_HOST=127.0.0.1
export GMS_DB_PORT=3306
export GMS_DB_NAME="$SCRATCH_DB"
export GMS_DB_USER=garage_restore
export GMS_DB_PASS='<SCRATCH_RESTORE_PASSWORD>'
export GMS_DB_TZ='+03:00'
export GMS_STORAGE_PATH="$SCRATCH_STORAGE"
export GMS_TEST_MODE=1

php -d display_errors=1 -r '
define("APP_ROOT", getcwd());
require APP_ROOT . "/app/bootstrap.php";

$pdo = Database::pdo();
$db  = Database::value("SELECT DATABASE()");
printf("database=%s\n", $db);
printf("tables=%d\n", (int) Database::value(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"
));

foreach (["users","roles","permissions","customers","vehicles","job_cards","invoices","payments","audit_logs"] as $table) {
    printf("%s=%d\n", $table, (int) Database::value("SELECT COUNT(*) FROM `" . $table . "`"));
}

printf("payment_trigger=%s\n", (string) Database::value(
    "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE() AND trigger_name = \"trg_payments_immutable\""
));

$chain = AuditLogger::verifyChain();
printf("audit_ok=%s checked=%d\n", $chain["ok"] ? "yes" : "no", (int) $chain["checked"]);
if (!$chain["ok"]) {
    fwrite(STDERR, "AUDIT CHAIN FAILURE: " . ($chain["message"] ?? "unknown") . PHP_EOL);
    exit(2);
}
'
```

Expected checks:

- [ ] `database` is the scratch name, not `garage_management_system`.
- [ ] Table count is 35 (or the approved migrated count).
- [ ] `users`, `roles`, `permissions`, `customers`, `vehicles`, `job_cards`, `invoices`, `payments` and `audit_logs` counts are non-zero where the source had data and match the recorded manifest within the expected backup point.
- [ ] `payment_trigger=1` (the append-only payment trigger exists).
- [ ] `audit_ok=yes`; `checked` is greater than zero for a populated database. A broken chain is a restore failure.
- [ ] `SELECT username, role_id FROM users` shows only accounts that existed at backup time; no demo/QA accounts are introduced by the restore.

**Important:** use `Database::pdo()` / `Database::value()` / `AuditLogger::verifyChain()`. Do not use the non-existent `Database::getInstance()` shown in the old runbook.

### Step 7 — Optional application smoke test against scratch

Only if a disposable application instance is available:

```bash
# Use a separate PHP built-in server port and the scratch environment above.
php -S 127.0.0.1:8099 -t public
```

- [ ] Open only the scratch instance; never point production DNS or the production vhost at it.
- [ ] Sign in with a known scratch account from the restored data; if no password is known, create a disposable admin **in the scratch database only** with `scripts/create_admin.php`, then discard the scratch DB.
- [ ] Check dashboard, a job card, an invoice/payment view, and an authorized payment-proof download.
- [ ] Confirm no CSP violations or console errors on the tested pages.
- [ ] Do not send real SMS/email from the scratch instance; disable gateways or use a test sink.

### Step 8 — Record evidence and clean up

Record: backup timestamp, checksum results, decrypt result, table count, row counts, audit-chain result, uploads count, smoke-test notes, operator and time.

```bash
# Drop ONLY the scratch database, with a prefix guard, while the credentials file still exists.
case "$SCRATCH_DB" in
  garage_restore_test_*)
    mysql --defaults-extra-file="$SCRATCH_DIR/restore.cnf" \
      -e "DROP DATABASE \`$SCRATCH_DB\`;" 2>/dev/null || true
    ;;
  *) echo "Refusing to drop non-scratch database" >&2 ;;
esac

# Remove plaintext dumps and scratch storage.
shred -u "$SCRATCH_DIR/db.sql" "$SCRATCH_DIR/db.sql.gz" 2>/dev/null || rm -f "$SCRATCH_DIR/db.sql" "$SCRATCH_DIR/db.sql.gz"
shred -u "$SCRATCH_DIR/uploads.tar.gz" 2>/dev/null || rm -f "$SCRATCH_DIR/uploads.tar.gz"
rm -rf "$SCRATCH_STORAGE"
rm -f "$SCRATCH_DIR/restore.cnf"

rmdir "$SCRATCH_DIR" 2>/dev/null || true
```

- [ ] Scratch database and scratch storage are gone.
- [ ] Plaintext dump/decrypted uploads are gone.
- [ ] The encrypted backup artifacts remain in the approved off-site location.
- [ ] Evidence is attached to the change ticket; no secret or PII is copied into the ticket.

---

## 4. Production cutover (separate approval required)

This section is **not** part of the restore test and is **not authorized** by the Phase 1 assessment.

If a real recovery is later approved:

1. Freeze writes or drain the application.
2. Take and verify a final encrypted backup.
3. Restore into a **new** production database name (for example `garage_management_system_restore_YYYYMMDD`), not over the live database.
4. Run the §6 verification against the new database.
5. Switch the application database name through the approved environment injection path; restart FPM.
6. Run the §8 smoke tests.
7. Keep the old database untouched until the observation window closes.
8. Only after explicit approval may the old database be retired; do not use `DROP DATABASE IF EXISTS garage_management_system` as a shortcut.

If any check fails, switch the application back to the old database and keep the failed restore target for investigation.

---

## 5. Failure handling

| Failure | Action |
|---|---|
| SHA-256 mismatch | Stop. Do not decrypt or restore. Re-fetch from off-site and re-verify; open an incident. |
| Decryption authentication failure | Stop. Verify the correct key ID/passphrase through escrow; do not brute-force or reuse a partial output. |
| Dump contains `DROP`/`CREATE DATABASE` | Stop. Treat the artifact as unsafe; inspect the backup pipeline before retrying. |
| Restore SQL error | Stop. Capture the error and restore a fresh scratch DB; do not patch the production schema by hand. |
| Table/row-count mismatch | Stop. Compare against the recorded manifest; do not cut over. |
| Audit chain `ok=false` | Stop. Restore is not trustworthy for audit purposes; escalate before any production change. |
| Uploads extraction escapes target | Stop. Treat as a security incident; do not use the archive. |

---

## 6. RPO/RTO note

The existing documentation claims RPO `< 1 hour` and RTO `< 30 minutes`, while the documented schedule is daily at 02:00. Agree the real objectives before relying on this procedure. If the service objective is under one hour, add more frequent dumps and/or binlog archiving; if it is daily, correct the documentation. A restore test measures the real RTO; record it.