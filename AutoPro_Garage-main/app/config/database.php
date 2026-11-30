<?php
declare(strict_types=1);

/** Machine-specific credentials may be kept in the git-ignored local.php. */
$localPath = __DIR__ . '/local.php';
$local = is_file($localPath) ? require $localPath : [];
if (!is_array($local)) {
    throw new RuntimeException('app/config/local.php must return a database configuration array.');
}

/*
 * Layer B test-mode guard: independent of tests/_guard.php and executed before
 * any connection is made. Test mode must name its database and credentials
 * explicitly; local.php fallback is never allowed.
 */
$testModeActive = getenv('GMS_TEST_MODE') === '1' || getenv('GMS_ALLOW_DESTRUCTIVE_TESTS') === '1';
if ($testModeActive) {
    $testDbEnv = getenv('GMS_DB_NAME');
    $testHostEnv = getenv('GMS_DB_HOST');
    $testUserEnv = getenv('GMS_DB_USER');
    $testPassEnv = getenv('GMS_DB_PASS');
    if ($testDbEnv === false || trim((string) $testDbEnv) === '') {
        throw new RuntimeException('Test mode requires an explicit GMS_DB_NAME; local configuration fallback is refused.');
    }
    $testDbName = strtolower(trim((string) $testDbEnv));
    if (in_array($testDbName, ['garage_management_system', 'garage_management_system_staging'], true)) {
        throw new RuntimeException('Test mode refuses the protected production or staging database.');
    }
    if (!preg_match('/^[a-z0-9_]{1,60}_test$/', $testDbName)) {
        throw new RuntimeException('Test mode GMS_DB_NAME must end in _test.');
    }
    if ($testHostEnv === false || !in_array(strtolower(trim((string) $testHostEnv)), ['127.0.0.1', 'localhost', '::1'], true)) {
        throw new RuntimeException('Test mode requires a loopback GMS_DB_HOST.');
    }
    if ($testUserEnv === false || (string) $testUserEnv === '' || $testPassEnv === false || (string) $testPassEnv === '') {
        throw new RuntimeException('Test mode requires explicit GMS_DB_USER and GMS_DB_PASS.');
    }
}

$values = [];
foreach ([
    'GMS_DB_HOST' => 'host',
    'GMS_DB_PORT' => 'port',
    'GMS_DB_NAME' => 'name',
    'GMS_DB_USER' => 'user',
    'GMS_DB_PASS' => 'pass',
] as $environmentName => $localName) {
    $environmentValue = getenv($environmentName);
    $value = $environmentValue !== false ? $environmentValue : ($local[$localName] ?? null);
    if (!is_string($value) && !is_int($value)) {
        throw new RuntimeException('Configure database credentials in app/config/local.php or the web-server environment.');
    }
    $value = (string) $value;
    if ($value === '') {
        throw new RuntimeException('Configure database credentials in app/config/local.php or the web-server environment.');
    }
    $values[$localName] = $value;
}

if (!ctype_digit($values['port']) || (int) $values['port'] < 1 || (int) $values['port'] > 65535) {
    throw new RuntimeException('GMS_DB_PORT must be a valid TCP port.');
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $values['name'])) {
    throw new RuntimeException('GMS_DB_NAME contains invalid characters.');
}

$timezone = getenv('GMS_DB_TZ');
if ($timezone === false) {
    $timezone = $local['tz'] ?? '+03:00';
}
if (!is_string($timezone)) {
    throw new RuntimeException('Database timezone configuration must be a string.');
}
if (!preg_match('/^[+-](?:0\d|1[0-4]):[0-5]\d$/', $timezone)) {
    throw new RuntimeException('GMS_DB_TZ must use a signed offset such as +03:00.');
}

return [
    'host' => $values['host'],
    'port' => (int) $values['port'],
    'name' => $values['name'],
    'user' => $values['user'],
    'pass' => $values['pass'],
    'charset' => 'utf8mb4',
    'tz' => $timezone,
];
