<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — Migration History Reconciliation Script
 *
 * Verifies whether legacy migrations have already taken effect in the target DB
 * schema and records them in `schema_migrations` WITHOUT re-executing SQL.
 *
 * Usage (test DB):
 *   GMS_DB_NAME=garage_management_system_test php scripts/reconcile_migration_history.php --apply
 * Dry-run (default, read-only):
 *   php scripts/reconcile_migration_history.php
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$root = dirname(__DIR__);
$local = require $root . '/app/config/local.php';

$dbHost = getenv('GMS_DB_HOST') ?: $local['host'];
$dbPort = getenv('GMS_DB_PORT') ?: ($local['port'] ?? '3306');
$dbUser = getenv('GMS_DB_USER') ?: $local['user'];
$dbPass = getenv('GMS_DB_PASS') !== false ? getenv('GMS_DB_PASS') : $local['pass'];
$dbName = getenv('GMS_DB_NAME') ?: $local['name'];

$apply = in_array('--apply', $argv, true);
if ($apply && $dbName === 'garage_management_system' && !in_array('--allow-prod', $argv, true)) {
    fwrite(STDERR, "Refusing --apply on production DB without --allow-prod.\n");
    exit(2);
}

$pdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$checks = [
    '20261121_create_videos_table.sql' => function (PDO $pdo): bool {
        return (bool) $pdo->query("SHOW TABLES LIKE 'videos'")->fetch();
    },
    '20261122_manual_payment_system.sql' => function (PDO $pdo): bool {
        return (bool) $pdo->query("SHOW COLUMNS FROM payments LIKE 'payment_method_id'")->fetch();
    },
    '20261128_sms_delivered_status.sql' => function (PDO $pdo): bool {
        $col = $pdo->query("SHOW COLUMNS FROM sms_logs LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
        return $col && str_contains((string) $col['Type'], 'delivered');
    },
    'extend_job_updates_types.sql' => function (PDO $pdo): bool {
        $col = $pdo->query("SHOW COLUMNS FROM job_updates LIKE 'update_type'")->fetch(PDO::FETCH_ASSOC);
        return $col && str_contains((string) $col['Type'], 'release');
    },
    'add_session_version_to_users.sql' => function (PDO $pdo): bool {
        return (bool) $pdo->query("SHOW COLUMNS FROM users LIKE 'session_version'")->fetch();
    },
];

$recorded = $pdo->query("SELECT migration FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);

echo "DB: $dbName | Mode: " . ($apply ? 'APPLY' : 'DRY-RUN') . "\n";
foreach ($checks as $file => $verifier) {
    $path = $root . '/database/migrations/' . $file;
    $sha = file_exists($path) ? hash_file('sha256', $path) : 'MISSING';
    $inHistory = in_array($file, $recorded, true);
    $schemaPresent = $verifier($pdo);

    echo sprintf("  %-40s | history=%-3s | schema=%-3s | sha=%s\n",
        $file,
        $inHistory ? 'YES' : 'NO',
        $schemaPresent ? 'YES' : 'NO',
        substr($sha, 0, 12) . '...'
    );

    if ($apply && !$inHistory && $schemaPresent && $sha !== 'MISSING') {
        $stmt = $pdo->prepare("INSERT INTO schema_migrations (migration, checksum) VALUES (?, ?)");
        $stmt->execute([$file, $sha]);
        echo "    -> Reconciled into schema_migrations.\n";
    }
}
