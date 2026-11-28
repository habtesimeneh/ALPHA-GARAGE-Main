# ALPHA GARAGE — BACKUP & DISASTER RECOVERY RUNBOOK
## BUSINESS CONTINUITY, BACKUP STRATEGY & DISASTER RESTORATION

**Application:** ALPHA GARAGE (`AutoPro_Garage-main`)  
**Target Environments:** Staging & Linux Production VPS (Ubuntu 24.04 LTS)  
**Recovery Objectives (match the shipped schedule):**
- **Recovery Point Objective (RPO):** 24 hours with the daily 02:00 EAT job. If the business
  needs a shorter RPO, add a more frequent database-only schedule and verified binary-log
  retention; do not claim < 1 hour until that schedule is operating and tested.
- **Recovery Time Objective (RTO):** < 30 minutes for database-only restoration on a warm host.

---

## 1. BACKUP TOPOLOGY & ASSET INVENTORY

ALPHA GARAGE business operations depend on three critical asset classes:

| Asset Class | Storage Location | Backup Mechanism | Frequency | Encryption & Protection |
| :--- | :--- | :--- | :---: | :--- |
| **Relational Database** | MySQL 8.0+ / `garage_management_system` | `mysqldump --single-transaction --routines --triggers --events` | Hourly / Daily | Authenticated AES-256-GCM or GPG encrypted, SHA-256 verified |
| **Customer Payment Proofs & Media** | `storage/uploads/` (including `payment_proofs/`) | Tarball archive with timestamp | Hourly / Daily | Authenticated AES-256-GCM or GPG encrypted, SHA-256 verified |
| **Application Configuration & Keys** | `/var/www/alpha-garage/shared/local.php`, `storage/private/` | Offline encrypted vault backup | On modification | Restricted `chmod 640`, stored off-host |

---

## 2. AUTOMATED BACKUP ENGINE (`scripts/backup_database.sh`)

The authoritative backup script resides at `scripts/backup_database.sh`. It enforces:
- ACID-consistent InnoDB database snapshot without locking (`--single-transaction`).
- Routines, triggers, events, and hex-blob serialization for binary integrity.
- Automatic archive of all uploaded customer payment receipts and attachments.
- Zero plaintext retention: immediate Authenticated AES-256-GCM (with 128-bit authentication tag and PBKDF2-SHA256 key derivation) or GPG encryption.
- Automated SHA-256 checksum generation for both database and uploads archives.
- Automated retention rotation purging snapshots older than the configured threshold (default: 30 days).

### 2.1 Configuration Environment Variables

| Variable | Description | Default |
| :--- | :--- | :--- |
| `GMS_BACKUP_DB` | Target MySQL database name | `garage_management_system` |
| `GMS_BACKUP_DIR` | Destination directory for encrypted backups | `/var/backups/alpha-garage` |
| `GMS_MYSQL_DEFAULTS` | Path to MySQL options file with credentials | `/etc/mysql/backup.cnf` or `~/.my.cnf` |
| `GMS_BACKUP_PASSPHRASE_FILE` | Path to file containing encryption passphrase | Required (or `GMS_BACKUP_GPG_RECIPIENT`) |
| `GMS_BACKUP_GPG_RECIPIENT` | GPG recipient email/key ID for asymmetric encryption | Optional |
| `GMS_UPLOADS_DIR` | Absolute path to shared uploads directory | Auto-detected from shared storage |
| `GMS_BACKUP_RETENTION_DAYS` | Number of days to retain local backups | `30` |

### 2.2 Security Hardening & Prerequisites

1. **MySQL Backup Authentication (`/etc/mysql/backup.cnf`):**
Use the dedicated dump-only account from `database/least_privilege.sql`, not the
migration or runtime account:
```ini
[client]
user = garage_backup
password = SECURE_LONG_RANDOM_BACKUP_PASSWORD
host = 127.0.0.1
protocol = TCP
```
Set strict root ownership:
```bash
sudo chown root:root /etc/mysql/backup.cnf
sudo chmod 600 /etc/mysql/backup.cnf
```
If the MySQL build rejects `--routines` for this account, grant `SHOW_ROUTINE` separately
after review rather than widening it to global privileges.

2. **Encryption Secret (`/etc/alpha-garage/backup.pass`):**
```bash
sudo mkdir -p /etc/alpha-garage
openssl rand -base64 48 | sudo tee /etc/alpha-garage/backup.pass > /dev/null
sudo chmod 600 /etc/alpha-garage/backup.pass
```

### 2.3 Automated Cron Schedule (`/etc/cron.d/alpha-garage-backups`)

```cron
# Alpha Garage Automated Daily Database & Uploads Backup at 02:00 EAT
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin
GMS_MYSQL_DEFAULTS=/etc/mysql/backup.cnf
GMS_BACKUP_PASSPHRASE_FILE=/etc/alpha-garage/backup.pass
GMS_STORAGE_DIR=/var/www/alpha-garage/shared/storage
GMS_BACKUP_DIR=/var/backups/alpha-garage

0 2 * * * root /var/www/alpha-garage/current/scripts/backup_database.sh >> /var/log/alpha_garage_backup.log 2>&1
```

---

## 3. RESTORATION PROCEDURE — ISOLATED SCRATCH VERIFICATION

> **Safety rule:** every restore rehearsal imports into a brand-new database whose name
> starts with `garage_restore_`. Never run `DROP DATABASE garage_management_system`, never
> import over the live schema, and never extract uploads over `shared/storage/uploads`.
> Promotion of a verified scratch restore to production is a separate, approved maintenance
> action with a fresh pre-change backup; it is outside this runbook.

Run the whole section on staging or on a maintenance host. Replace the credentials and
backup filenames with the real ones. Run as a user who can create a scratch database.

### Step 1: Set Isolated Paths and Verify Archive Integrity
```bash
set -euo pipefail
umask 077

STAMP="$(date +%Y%m%d_%H%M%S)"
RESTORE_DB="garage_restore_${STAMP}"
RESTORE_DIR="/var/tmp/alpha-garage-restore-${STAMP}"

# Guard rail: refuse to continue if the target is the production schema.
if [ "$RESTORE_DB" = "garage_management_system" ]; then
    echo "Refusing to restore over the production database." >&2
    exit 1
fi

mkdir -p "$RESTORE_DIR"
cd /var/backups/alpha-garage
sha256sum -c garage_management_system_20261123_020000.sql.gz.enc.sha256
sha256sum -c garage_management_system_20261123_020000_uploads.tar.gz.enc.sha256
```
Both must print `OK`. If either fails, stop and inspect an earlier snapshot.

### Step 2: Decrypt Into the Protected Scratch Directory
```bash
php /var/www/alpha-garage/current/scripts/backup_crypto.php decrypt \
    /var/backups/alpha-garage/garage_management_system_20261123_020000.sql.gz.enc \
    "$RESTORE_DIR/db_restore.sql.gz" \
    /etc/alpha-garage/backup.pass

php /var/www/alpha-garage/current/scripts/backup_crypto.php decrypt \
    /var/backups/alpha-garage/garage_management_system_20261123_020000_uploads.tar.gz.enc \
    "$RESTORE_DIR/uploads_restore.tar.gz" \
    /etc/alpha-garage/backup.pass
```
The utility fails closed on a wrong passphrase or tampered ciphertext. If the archive was
produced by the OpenSSL fallback (Encrypt-then-MAC), verify its HMAC sidecar before use.

### Step 3: Inspect the Plaintext Dump Before Importing
```bash
if gzip -dc "$RESTORE_DIR/db_restore.sql.gz" \
    | grep -nE '^(DROP DATABASE|CREATE DATABASE|USE `?garage_management_system`?;)' ; then
    echo "Dump contains database-level statements; stop and use a sanitized dump." >&2
    exit 1
fi
```
A normal backup produced by `scripts/backup_database.sh` has those statements stripped.
Do not import a dump that would select or drop the production schema.

### Step 4: Create and Restore the Scratch Database
```bash
mysql --protocol=TCP -h 127.0.0.1 -u root -p \
    -e "CREATE DATABASE \`${RESTORE_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

gzip -dc "$RESTORE_DIR/db_restore.sql.gz" \
    | mysql --protocol=TCP -h 127.0.0.1 -u root -p "$RESTORE_DB"
```
The target is a new empty database; no existing data is overwritten.

### Step 5: Verify Data and the Audit Chain in the Scratch Database
Point the application's configuration at the scratch database **only for this command**
(overrides are process-scoped and do not edit `local.php`):
```bash
GMS_DB_HOST=127.0.0.1 \
GMS_DB_PORT=3306 \
GMS_DB_NAME="$RESTORE_DB" \
GMS_DB_USER=root \
GMS_DB_PASS='ROOT_PASSWORD_FOR_THIS_HOST' \
php -r '
require "/var/www/alpha-garage/current/app/bootstrap.php";
$pdo = Database::pdo();
foreach (["users","invoices","payments","audit_logs","payment_submissions"] as $t) {
    echo $t, ": ", $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(), PHP_EOL;
}
echo "audit chain: ", json_encode(AuditLogger::verifyChain()), PHP_EOL;
'
```
Require both of the following before declaring the backup usable:
- the row counts match the source (or the expected point-in-time counts); and
- `"ok":true` from `AuditLogger::verifyChain()` (an empty chain is valid when the source
  had no audit records, but a non-empty backup must report a matching chain head).

### Step 6: Verify Uploads in Isolation
```bash
mkdir -p "$RESTORE_DIR/uploads"
tar -xzf "$RESTORE_DIR/uploads_restore.tar.gz" -C "$RESTORE_DIR/uploads"
find "$RESTORE_DIR/uploads/payment_proofs" -type f | wc -l
```
Compare the count and spot-check a few files against known submission records. Do **not**
copy them into the live `shared/storage/uploads` tree during the rehearsal.

### Step 7: Clean Up the Scratch Environment
```bash
mysql --protocol=TCP -h 127.0.0.1 -u root -p \
    -e "DROP DATABASE IF EXISTS \`${RESTORE_DB}\`;"
rm -rf "$RESTORE_DIR"
```
Only the `garage_restore_*` database and the `/var/tmp` scratch directory are removed.
The production schema and live uploads are untouched.
