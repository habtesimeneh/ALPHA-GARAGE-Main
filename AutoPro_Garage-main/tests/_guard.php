<?php
declare(strict_types=1);

/**
 * Shared fail-closed test-environment guard (Layer A).
 *
 * MUST be required before app/bootstrap.php and before any database access.
 * It validates only environment variables and filesystem paths; it opens no
 * database connection, so a failure exits before any query can run.
 *
 * Layer B (app/config/database.php) repeats these rules independently for
 * child processes or scripts that forget to include this file.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

$guardFail = static function (string $reason): never {
    fwrite(STDERR, 'TEST GUARD: ' . $reason . PHP_EOL);
    exit(2);
};

if (getenv('GMS_TEST_MODE') !== '1') {
    $guardFail('GMS_TEST_MODE=1 is required.');
}
if (getenv('GMS_ALLOW_DESTRUCTIVE_TESTS') !== '1') {
    $guardFail('GMS_ALLOW_DESTRUCTIVE_TESTS=1 is required.');
}

$dbNameRaw = getenv('GMS_DB_NAME');
if ($dbNameRaw === false || trim((string) $dbNameRaw) === '') {
    $guardFail('GMS_DB_NAME must be set explicitly; fallback to app/config/local.php is refused.');
}
$dbName = strtolower(trim((string) $dbNameRaw));
$denied = ['garage_management_system', 'garage_management_system_staging'];
if (in_array($dbName, $denied, true)) {
    $guardFail("Protected database '$dbName' is refused in test mode.");
}
if (!preg_match('/^[a-z0-9_]{1,60}_test$/', $dbName)) {
    $guardFail('GMS_DB_NAME must match ^[a-z0-9_]{1,60}_test$ (got an invalid name).');
}

$hostRaw = getenv('GMS_DB_HOST');
if ($hostRaw === false || trim((string) $hostRaw) === '') {
    $guardFail('GMS_DB_HOST must be set explicitly.');
}
$host = strtolower(trim((string) $hostRaw));
if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
    $guardFail("GMS_DB_HOST must be a loopback host (127.0.0.1, localhost, ::1); refused '$host'.");
}

foreach (['GMS_DB_USER', 'GMS_DB_PASS'] as $required) {
    $value = getenv($required);
    if ($value === false || (string) $value === '') {
        $guardFail($required . ' must be set explicitly.');
    }
}

$port = getenv('GMS_DB_PORT');
if ($port !== false && $port !== '' && (!ctype_digit((string) $port) || (int) $port < 1 || (int) $port > 65535)) {
    $guardFail('GMS_DB_PORT must be a valid TCP port when set.');
}

$root = defined('APP_ROOT') ? (string) APP_ROOT : dirname(__DIR__);
$root = str_replace('\\', '/', rtrim($root, '/\\'));
$defaultStorage = $root . '/storage/testing';
$storageEnv = getenv('GMS_STORAGE_PATH');
if ($storageEnv === false || trim((string) $storageEnv) === '') {
    putenv('GMS_STORAGE_PATH=' . $defaultStorage);
    $storage = $defaultStorage;
} else {
    $storage = str_replace('\\', '/', trim((string) $storageEnv));
}
$storage = rtrim($storage, '/');

$productionStorage = $root . '/storage';
$publicRoot = $root . '/public';
if (strcasecmp($storage, $productionStorage) === 0) {
    $guardFail('GMS_STORAGE_PATH must not be the production storage root.');
}
if (stripos($storage, $publicRoot) === 0) {
    $guardFail('GMS_STORAGE_PATH must not be inside the public web root.');
}
if (stripos($storage, 'test') === false) {
    $guardFail('GMS_STORAGE_PATH must be an isolated test directory (path must contain "test").');
}

$identity = $dbName . ' @ ' . $host . ($port !== false && $port !== '' ? ':' . $port : '');
fwrite(STDERR, 'TEST GUARD OK — DB: ' . $identity . ' | storage: ' . $storage . PHP_EOL);