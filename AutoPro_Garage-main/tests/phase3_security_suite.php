<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — PHASE 3 CONTROLLED SECURITY REMEDIATION SUITE
 *
 * Regression coverage for:
 *  - P3-F01: unverified e-mail matching must never auto-link a walk-in customer record.
 *  - P3-F02: payment-submission success view must not disclose another customer's data.
 *  - P3-F03: untrusted Host headers must not influence e-mailed reset / linking URLs.
 *  - P3-F04: remember-me tokens are revoked on password reset and password change.
 *  - P3-F05: customer-only booking / payment portals reject other staff roles (403).
 *  - P3-F06: payment-proof storage goes through storage_path() and its test-mode guard.
 *
 * Target: garage_management_system_test (PROTECTED). No production access.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Error: tests must be run from the CLI.\n");
    exit(1);
}

define('APP_ROOT', str_replace('\\', '/', dirname(__DIR__)));
$phpBinary = 'C:\\MAMP\\bin\\php\\php8.3.1\\php.exe';
$phpIni = 'C:\\MAMP\\conf\\php8.3.1\\php.ini';

spl_autoload_register(function (string $class): void {
    foreach (['services', 'models'] as $dir) {
        $f = APP_ROOT . "/app/$dir/$class.php";
        if (is_file($f)) { require_once $f; return; }
    }
});

require_once __DIR__ . '/_guard.php';
$DEMO_PASS = (string) getenv('TEST_DEMO_PASS');
if ($DEMO_PASS === '') {
    fwrite(STDERR, "TEST_DEMO_PASS must be set.\n");
    exit(2);
}
putenv('GMS_APP_URL=');

$GLOBALS['config'] = require APP_ROOT . '/app/config/app.php';
date_default_timezone_set($GLOBALS['config']['timezone']);

require_once APP_ROOT . '/app/helpers/functions.php';

$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=garage_management_system_test;charset=utf8mb4", 'root', 'root', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$pdo->exec("SET time_zone = '+03:00'");

$activeDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($activeDb !== 'garage_management_system_test') {
    fwrite(STDERR, "FATAL SAFETY FAULT: Active database is '$activeDb', expected 'garage_management_system_test'!\n");
    exit(2);
}

require_once APP_ROOT . '/app/models/Database.php';
require_once APP_ROOT . '/app/services/AuthService.php';
require_once APP_ROOT . '/app/services/AuditLogger.php';
require_once APP_ROOT . '/app/services/CustomerIdentityService.php';
require_once APP_ROOT . '/app/services/PasswordResetService.php';
require_once APP_ROOT . '/app/services/ManualPaymentService.php';

// ---------------------------------------------------------------- HTTP harness
$serverPort = 8098;
$serverBase = "http://127.0.0.1:$serverPort/";

$serverLog = APP_ROOT . '/storage/testing/logs/test-server-phase3.log';
@mkdir(dirname($serverLog), 0777, true);
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['file', $serverLog, 'a'],
    2 => ['file', $serverLog, 'a'],
];
$serverEnv = array_merge($_ENV, getenv(), [
    'GMS_TEST_MODE' => '1',
    'GMS_ALLOW_DESTRUCTIVE_TESTS' => '1',
    'GMS_DB_NAME' => 'garage_management_system_test',
    'GMS_STORAGE_PATH' => APP_ROOT . '/storage/testing',
    'GMS_DB_USER' => getenv('GMS_DB_USER'),
    'GMS_DB_PASS' => getenv('GMS_DB_PASS'),
    'GMS_APP_URL' => '',
]);
$serverCmd = escapeshellarg($phpBinary) . ' -c ' . escapeshellarg($phpIni) . ' -S 127.0.0.1:' . $serverPort . ' -t ' . escapeshellarg(APP_ROOT . '/public');
$serverProc = proc_open($serverCmd, $descriptors, $serverPipes, APP_ROOT, $serverEnv);

if (!is_resource($serverProc)) {
    fwrite(STDERR, "FATAL: Failed to spawn isolated test server on port $serverPort.\n");
    exit(3);
}

$ready = false;
for ($i = 0; $i < 40; $i++) {
    usleep(100000);
    $sock = @fsockopen('127.0.0.1', $serverPort, $errno, $errstr, 0.5);
    if (is_resource($sock)) { fclose($sock); $ready = true; break; }
}
if (!$ready) {
    fwrite(STDERR, "FATAL: Test server on port $serverPort did not start in time.\n");
    @proc_terminate($serverProc);
    exit(3);
}

function p3_http(string $method, string $path, array $data = [], string $jar = ''): array
{
    global $serverBase;
    $ch = curl_init($serverBase . ltrim($path, '/'));
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FORBID_REUSE => true,
        CURLOPT_FRESH_CONNECT => true,
        CURLOPT_HTTPHEADER => ['Connection: close'],
    ];
    if ($jar !== '') { $opts[CURLOPT_COOKIEJAR] = $jar; $opts[CURLOPT_COOKIEFILE] = $jar; }
    if (strtoupper($method) === 'POST') {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($data);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);

    $raw = is_string($raw) ? $raw : '';
    $size = (int) ($info['header_size'] ?? 0);
    $head = substr($raw, 0, $size);
    $body = substr($raw, $size);
    $loc = '';
    if (preg_match('/^Location:\s*(.+)$/im', $head, $m)) { $loc = trim($m[1]); }
    return ['code' => (int) ($info['http_code'] ?? 0), 'head' => $head, 'body' => $body, 'loc' => $loc];
}

function p3_csrf(string $html): string
{
    if (preg_match('/name=["\']_csrf["\']\s+value=["\']([a-f0-9]{64})["\']/i', $html, $m)) { return $m[1]; }
    if (preg_match('/value=["\']([a-f0-9]{64})["\']\s+name=["\']_csrf["\']/i', $html, $m)) { return $m[1]; }
    return '';
}

function p3_login(string $username, string $password): array
{
    $jar = tempnam(sys_get_temp_dir(), 'gms_p3_');
    $page = p3_http('GET', 'login.php', [], $jar);
    $post = p3_http('POST', 'login.php', [
        '_csrf' => p3_csrf($page['body']),
        'username' => $username,
        'password' => $password,
    ], $jar);
    return [$jar, $post];
}

/** Run a throw-away PHP script (isolated environment for static-cached helpers/tests). */
function p3_run_php(string $code): array
{
    $tmp = APP_ROOT . '/storage/testing/tmp_p3_' . bin2hex(random_bytes(5)) . '.php';
    @mkdir(dirname($tmp), 0777, true);
    file_put_contents($tmp, "<?php\ndeclare(strict_types=1);\n" . $code);
    $cmd = escapeshellarg(PHP_BINARY) . ' -c ' . escapeshellarg('C:\\MAMP\\conf\\php8.3.1\\php.ini')
         . ' -d display_errors=1 -d error_reporting=E_ALL ' . escapeshellarg($tmp);
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) { @unlink($tmp); return ['out' => '', 'err' => 'proc_open failed', 'exit' => -1]; }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($proc);
    @unlink($tmp);
    return ['out' => trim((string) $out), 'err' => trim((string) $err), 'exit' => $exit];
}

$results = [];
function p3_record(string $id, string $desc, bool $passed, string $expected, string $actual, string $detail = ''): void
{
    global $results;
    $results[] = ['id' => $id, 'passed' => $passed];
    $status = $passed ? "\033[32m✔ PASS\033[0m" : "\033[31m✖ FAIL\033[0m";
    echo "  [$status] $id: $desc\n";
    if (!$passed) {
        echo "         Expected: $expected\n";
        echo "         Actual:   $actual\n";
        if ($detail !== '') { echo "         Detail:   $detail\n"; }
    }
}

echo "=================================================================\n";
echo "ALPHA GARAGE — PHASE 3 SECURITY REMEDIATION SUITE\n";
echo "Target: garage_management_system_test on 127.0.0.1:$serverPort\n";
echo "=================================================================\n\n";

// =========================================================================
// SETUP / CLEANUP OF PREVIOUS RUNS
// =========================================================================
$CUST_ROLE = (int) Database::value("SELECT id FROM roles WHERE name = 'customer'");
$MECH_ROLE = (int) Database::value("SELECT id FROM roles WHERE name = 'mechanic'");
$ADMIN_ROLE = (int) Database::value("SELECT id FROM roles WHERE name = 'administrator'");

$p3Emails = "'p3_f01@test.example','p3f02a@test.example','p3f02b@test.example','p3_f04@test.example','p3_f04p@test.example','p3admin@test.example'";
$p3Users = "'p3_f01_user','p3_f02_a','p3_f02_b','p3_f04_user','p3_f04_profile','p3_admin','p3_f05_mech'";

$cleanup = function () use ($pdo, $p3Emails, $p3Users): void {
    $pdo->exec("DELETE FROM payment_submissions WHERE submission_number LIKE 'SUB-P3F02-%'");
    $pdo->exec("DELETE FROM invoices WHERE invoice_number LIKE 'INV-P3F02-%'");
    $pdo->exec("DELETE FROM job_cards WHERE job_number LIKE 'JOB-P3F02-%'");
    $pdo->exec("DELETE FROM customer_link_tokens WHERE email LIKE 'p3_%@test.example' OR email LIKE 'p3f02%@test.example'");
    $pdo->exec("DELETE FROM password_resets WHERE user_id IN (SELECT id FROM users WHERE username IN ($p3Users))");
    $pdo->exec("DELETE FROM vehicles WHERE plate_number LIKE 'P3F%'");
    $pdo->exec("DELETE FROM customers WHERE email IN ($p3Emails)");
    $pdo->exec("DELETE FROM users WHERE username IN ($p3Users)");
    $pdo->exec("DELETE FROM login_attempts");
};
$cleanup();

// -------------------------------------------------------------------------
// FIXTURES
// -------------------------------------------------------------------------
// P3-F01: staff-entered walk-in record with an e-mail that is also claimed online
$f01WalkinId = (int) Database::insert(
    'INSERT INTO customers (full_name, phone, email, address, created_by, user_id) VALUES (?, ?, ?, ?, 1, NULL)',
    ['P3 F01 Walkin Name', '+251911700001', 'p3_f01@test.example', 'Bole']
);
Database::insert(
    'INSERT INTO vehicles (customer_id, plate_number, make, model, year) VALUES (?, "P3F01-001", "F01Make", "F01Model", 2020)',
    [$f01WalkinId]
);
$F01_PASS = 'F01#Claimant2026!';
$f01UserId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$CUST_ROLE, 'p3_f01_user', 'P3 F01 Claimant', 'p3_f01@test.example', '+251911700001', AuthService::hash($F01_PASS)]
);

// P3-F02: two customers, invoice for A + pending payment submission for A
$f02aId = (int) Database::insert(
    'INSERT INTO customers (full_name, phone, email) VALUES ("P3 F02 Alpha", "+251911700002", "p3f02a@test.example")'
);
$f02bId = (int) Database::insert(
    'INSERT INTO customers (full_name, phone, email) VALUES ("P3 F02 Bravo", "+251911700003", "p3f02b@test.example")'
);
$A_PASS = 'F02#Alpha2026!';
$B_PASS = 'F02#Bravo2026!';
$f02aUserId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$CUST_ROLE, 'p3_f02_a', 'P3 F02 Alpha', 'p3f02a@test.example', '+251911700002', AuthService::hash($A_PASS)]
);
$f02bUserId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$CUST_ROLE, 'p3_f02_b', 'P3 F02 Bravo', 'p3f02b@test.example', '+251911700003', AuthService::hash($B_PASS)]
);
// attach the customer records to their users (otherwise the portal creates dedicated records)
$pdo->exec("UPDATE customers SET user_id = $f02aUserId WHERE id = $f02aId");
$pdo->exec("UPDATE customers SET user_id = $f02bUserId WHERE id = $f02bId");

$f02VehId = (int) Database::insert(
    'INSERT INTO vehicles (customer_id, plate_number, make, model, year) VALUES (?, "P3F02-A1", "Toyota", "Corolla", 2021)',
    [$f02aId]
);
$f02JobId = (int) Database::insert(
    'INSERT INTO job_cards (job_number, customer_id, vehicle_id, date_received, status, reported_problem) VALUES ("JOB-P3F02-A", ?, ?, CURDATE(), "Completed", "Phase 3 fixture")',
    [$f02aId, $f02VehId]
);
$f02InvId = (int) Database::insert(
    'INSERT INTO invoices (invoice_number, job_card_id, customer_id, vehicle_id, issue_date, due_date, subtotal, tax_amount, grand_total, amount_paid, balance, payment_status)
     VALUES ("INV-P3F02-A", ?, ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 1000.00, 0.00, 1000.00, 0.00, 1000.00, "Unpaid")',
    [$f02JobId, $f02aId, $f02VehId]
);
$f02MethodId = (int) Database::value('SELECT id FROM payment_methods WHERE is_active = 1 ORDER BY id ASC LIMIT 1');
$f02SubId = (int) Database::insert(
    'INSERT INTO payment_submissions (submission_number, invoice_id, customer_id, payment_method_id, amount, transaction_reference, transaction_date, sender_name, sender_phone)
     VALUES ("SUB-P3F02-0001", ?, ?, ?, 500.00, "P3F02-TXREF-ALPHA", CURDATE(), "Alpha Sender", "0911700002")',
    [$f02InvId, $f02aId, $f02MethodId]
);

// P3-F04: users for reset / profile password-change checks
$F04_OLD = 'OldPass#2026x';
$f04UserId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$CUST_ROLE, 'p3_f04_user', 'P3 F04 Reset', 'p3_f04@test.example', '+251911700004', AuthService::hash($F04_OLD)]
);
$f04pUserId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$CUST_ROLE, 'p3_f04_profile', 'P3 F04 Profile', 'p3_f04p@test.example', '+251911700005', AuthService::hash($F04_OLD)]
);

// P3-F05: mechanic + administrator for role-scope checks
$F05_PASS = 'Mech#P32026x';
$f05MechId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$MECH_ROLE, 'p3_f05_mech', 'P3 F05 Mechanic', 'p3_f05@test.example', '+251911700006', AuthService::hash($F05_PASS)]
);
$ADMIN_PASS = (string) getenv('TEST_ADMIN_PASS');
$p3AdminId = (int) Database::insert(
    'INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)',
    [$ADMIN_ROLE, 'p3_admin', 'P3 Admin', 'p3admin@test.example', '+251911700007', AuthService::hash($ADMIN_PASS)]
);

// Sessions
[$f01Jar] = p3_login('p3_f01_user', $F01_PASS);
[$f02aJar] = p3_login('p3_f02_a', $A_PASS);
[$f02bJar] = p3_login('p3_f02_b', $B_PASS);
[$mechJar] = p3_login('p3_f05_mech', $F05_PASS);
[$adminJar] = p3_login('p3_admin', $ADMIN_PASS);
[$recJar] = p3_login('reception', $DEMO_PASS);
[$acctJar] = p3_login('accounts', $DEMO_PASS);
[$mech1Jar] = p3_login('mechanic1', $DEMO_PASS);

// =========================================================================
// SECTION 1 — P3-F01: e-mail alone never establishes ownership
// =========================================================================
echo "SECTION 1: P3-F01 CUSTOMER IDENTITY\n";

$f01UserRow = Database::one('SELECT id, username, full_name, email, phone FROM users WHERE id = ?', [$f01UserId]);
$resolved = CustomerIdentityService::resolveCustomer($f01UserRow);
$walkinAfterResolve = Database::one('SELECT user_id FROM customers WHERE id = ?', [$f01WalkinId]);
p3_record(
    'P3-F01-01',
    'resolveCustomer() creates/returns a dedicated record and leaves the e-mail-matching walk-in record unlinked',
    (int) $resolved['id'] !== $f01WalkinId && $walkinAfterResolve['user_id'] === null,
    'resolved id != walk-in id, walk-in user_id NULL',
    "resolved id {$resolved['id']}, walk-in user_id " . var_export($walkinAfterResolve['user_id'], true)
);

$portal = p3_http('GET', 'customer.php', [], $f01Jar);
$leaks = str_contains($portal['body'], 'P3F01-001') || str_contains($portal['body'], 'P3 F01 Walkin Name');
p3_record(
    'P3-F01-02',
    'Unverified account portal never renders the e-mail-matching walk-in vehicle or name',
    $portal['code'] === 200 && !$leaks && str_contains($portal['body'], 'In-Person Service Records'),
    'HTTP 200, no walk-in plate/name, neutral linking card present',
    "HTTP {$portal['code']}, leak=" . ($leaks ? 'yes' : 'no')
);

$linkReq = CustomerIdentityService::requestLinking(['id' => $f01UserId, 'username' => 'p3_f01_user', 'email' => 'p3_f01@test.example', 'full_name' => 'P3 F01 Claimant']);
p3_record(
    'P3-F01-03',
    'Verified token linking flow still finds the walk-in record and issues a 64-char single-use token',
    $linkReq['ok'] === true && strlen((string) ($linkReq['raw_token'] ?? '')) === 64,
    'ok: true, 64-char token',
    'token length ' . strlen((string) ($linkReq['raw_token'] ?? ''))
);

// =========================================================================
// SECTION 2 — P3-F02: success-view IDOR
// =========================================================================
echo "\nSECTION 2: P3-F02 PAYMENT SUBMISSION SUCCESS VIEW\n";

$subPath = 'payments/pay.php?success=1&sub_id=' . $f02SubId;
$otherView = p3_http('GET', $subPath, [], $f02bJar);
$disclosed = str_contains($otherView['body'], 'SUB-P3F02-0001')
    || str_contains($otherView['body'], 'P3F02-TXREF-ALPHA')
    || str_contains($otherView['body'], 'INV-P3F02-A');
p3_record(
    'P3-F02-01',
    'Customer B requesting customer A\'s submission id receives 404 with no reference/invoice/amount disclosure',
    $otherView['code'] === 404 && !$disclosed,
    'HTTP 404, no submission data',
    "HTTP {$otherView['code']}, disclosed=" . ($disclosed ? 'yes' : 'no')
);

$ownerView = p3_http('GET', $subPath, [], $f02aJar);
p3_record(
    'P3-F02-02',
    'Owning customer still sees the success card (no functional regression)',
    $ownerView['code'] === 200 && str_contains($ownerView['body'], 'SUB-P3F02-0001'),
    'HTTP 200 with tracking number',
    "HTTP {$ownerView['code']}"
);

$adminView = p3_http('GET', $subPath, [], $adminJar);
p3_record(
    'P3-F02-03',
    'Administrator (payments.view) retains legitimate access to the success view',
    $adminView['code'] === 200 && str_contains($adminView['body'], 'SUB-P3F02-0001'),
    'HTTP 200 with tracking number',
    "HTTP {$adminView['code']}"
);

// =========================================================================
// SECTION 3 — P3-F03: Host-header influence on outbound URLs
// =========================================================================
echo "\nSECTION 3: P3-F03 HOST HEADER INJECTION\n";

$appRoot = var_export(APP_ROOT, true);
$common = "define('APP_ROOT', $appRoot);\n"
    . "\$GLOBALS['config'] = require APP_ROOT . '/app/config/app.php';\n"
    . "\$GLOBALS['config']['app_url'] = '';\n"
    . "require APP_ROOT . '/app/helpers/functions.php';\n";

// 3a: unconfigured + attacker Host -> loopback only
$r1 = p3_run_php($common
    . "\$_SERVER['HTTP_HOST'] = 'evil.attacker.test';\n\$_SERVER['HTTPS'] = 'on';\nputenv('GMS_APP_URL=');\n"
    . "echo app_url('reset-password.php?token=abc');\n");
p3_record(
    'P3-F03-01',
    'Unconfigured base URL ignores a spoofed Host header for reset links',
    $r1['exit'] === 0 && !str_contains($r1['out'], 'evil.attacker.test') && str_starts_with($r1['out'], 'https://localhost/'),
    'URL on loopback host, no attacker host',
    $r1['out'] !== '' ? $r1['out'] : ('exit ' . $r1['exit'] . ' err=' . $r1['err'])
);

// 3b: configured GMS_APP_URL always wins
$r2 = p3_run_php($common
    . "\$_SERVER['HTTP_HOST'] = 'evil.attacker.test';\n\$_SERVER['HTTPS'] = 'on';\nputenv('GMS_APP_URL=https://garage.example.test');\n"
    . "echo app_url('reset-password.php?token=abc');\n");
p3_record(
    'P3-F03-02',
    'Configured GMS_APP_URL wins over the request Host header',
    $r2['exit'] === 0 && $r2['out'] === 'https://garage.example.test/reset-password.php?token=abc',
    'https://garage.example.test/reset-password.php?token=abc',
    $r2['out'] !== '' ? $r2['out'] : ('exit ' . $r2['exit'] . ' err=' . $r2['err'])
);

// 3c: loopback development host still accepted when unconfigured
$r3 = p3_run_php($common
    . "\$_SERVER['HTTP_HOST'] = '127.0.0.1:8098';\n\$_SERVER['HTTPS'] = 'off';\nputenv('GMS_APP_URL=');\n"
    . "echo app_url('reset-password.php?token=abc');\n");
p3_record(
    'P3-F03-03',
    'Local development on a loopback host still builds a working absolute URL',
    $r3['exit'] === 0 && str_starts_with($r3['out'], 'http://127.0.0.1:8098/'),
    'http://127.0.0.1:8098/...',
    $r3['out'] !== '' ? $r3['out'] : ('exit ' . $r3['exit'] . ' err=' . $r3['err'])
);

// =========================================================================
// SECTION 4 — P3-F04: remember-me revocation
// =========================================================================
echo "\nSECTION 4: P3-F04 REMEMBER-ME REVOCATION\n";

// 4a: password reset revokes the persistent token
$rawRemember = bin2hex(random_bytes(32));
Database::run(
    'UPDATE users SET remember_token = ?, remember_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?',
    [hash('sha256', $rawRemember), $f04UserId]
);
$rawReset = bin2hex(random_bytes(32));
Database::insert(
    'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))',
    [$f04UserId, hash('sha256', $rawReset)]
);
$resetRes = PasswordResetService::completeReset($rawReset, 'Fresh#Pass2026x');
$rowAfterReset = Database::one('SELECT remember_token, remember_expires_at FROM users WHERE id = ?', [$f04UserId]);
$_COOKIE['GMS_REMEMBER'] = $rawRemember;
$restored = AuthService::restoreFromRememberCookie();
unset($_COOKIE['GMS_REMEMBER']);
p3_record(
    'P3-F04-01',
    'Password reset clears remember-token columns and the old cookie can no longer restore a session',
    $resetRes['ok'] === true && $rowAfterReset['remember_token'] === null && $rowAfterReset['remember_expires_at'] === null && $restored === null,
    'reset ok, token columns NULL, restore = null',
    'reset=' . ($resetRes['ok'] ? 'ok' : 'fail') . ', token=' . var_export($rowAfterReset['remember_token'], true) . ', restore=' . ($restored === null ? 'null' : 'session')
);

// 4b: self-service password change revokes the persistent token
$rawRemember2 = bin2hex(random_bytes(32));
Database::run(
    'UPDATE users SET remember_token = ?, remember_expires_at = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?',
    [hash('sha256', $rawRemember2), $f04pUserId]
);
[$f04pJar] = p3_login('p3_f04_profile', $F04_OLD);
$profPage = p3_http('GET', 'profile.php', [], $f04pJar);
$f04NewPass = 'Changed#' . bin2hex(random_bytes(6)) . 'x';
$profPost = p3_http('POST', 'profile.php', [
    '_csrf' => p3_csrf($profPage['body']),
    'current_password' => $F04_OLD,
    'new_password' => $f04NewPass,
    'confirm_password' => $f04NewPass,
], $f04pJar);
$rowAfterChange = Database::one('SELECT remember_token, remember_expires_at FROM users WHERE id = ?', [$f04pUserId]);
p3_record(
    'P3-F04-02',
    'Profile password change clears the remember-token columns',
    $profPost['code'] === 302 && $rowAfterChange['remember_token'] === null && $rowAfterChange['remember_expires_at'] === null,
    'HTTP 302, token columns NULL',
    "HTTP {$profPost['code']}, token=" . var_export($rowAfterChange['remember_token'], true)
);

// =========================================================================
// SECTION 5 — P3-F05: role scoping for customer-only portals
// =========================================================================
echo "\nSECTION 5: P3-F05 CUSTOMER-ONLY CONTROLLER ROLE SCOPE\n";

$mechBook = p3_http('GET', 'book.php', [], $mechJar);
$mechCreated = (int) Database::value('SELECT COUNT(*) FROM customers WHERE created_by = ?', [$f05MechId]);
p3_record(
    'P3-F05-01',
    'Mechanic is denied the booking portal with 403 and no customer record is created',
    $mechBook['code'] === 403 && $mechCreated === 0,
    'HTTP 403, 0 customers created',
    "HTTP {$mechBook['code']}, created {$mechCreated}"
);

$mechPay = p3_http('GET', 'payments/pay.php?invoice_id=' . $f02InvId, [], $mechJar);
p3_record(
    'P3-F05-02',
    'Mechanic is denied the online payment portal with 403',
    $mechPay['code'] === 403,
    'HTTP 403',
    "HTTP {$mechPay['code']}"
);

$custBook = p3_http('GET', 'book.php', [], $f02aJar);
$adminBook = p3_http('GET', 'book.php', [], $adminJar);
p3_record(
    'P3-F05-03',
    'Customer and administrator preview still receive the booking portal (200)',
    $custBook['code'] === 200 && $adminBook['code'] === 200,
    'HTTP 200 for customer and administrator',
    "customer {$custBook['code']}, admin {$adminBook['code']}"
);

$recAppointments = p3_http('GET', 'appointments/index.php', [], $recJar);
$acctPayments = p3_http('GET', 'payments/index.php', [], $acctJar);
$mechJobs = p3_http('GET', 'job-cards/index.php', [], $mech1Jar);
p3_record(
    'P3-F05-04',
    'Staff workflows remain on their authorised interfaces (reception appointments, accounting payments, mechanic job cards)',
    $recAppointments['code'] === 200 && $acctPayments['code'] === 200 && $mechJobs['code'] === 200,
    'HTTP 200 for all three staff interfaces',
    "reception {$recAppointments['code']}, accounts {$acctPayments['code']}, mechanic {$mechJobs['code']}"
);

// =========================================================================
// SECTION 6 — P3-F06: payment-proof storage guard
// =========================================================================
echo "\nSECTION 6: P3-F06 PAYMENT PROOF STORAGE GUARD\n";

$f06Base = "define('APP_ROOT', $appRoot);\n"
    . "\$GLOBALS['config'] = require APP_ROOT . '/app/config/app.php';\n"
    . "require APP_ROOT . '/app/helpers/functions.php';\n"
    . "require APP_ROOT . '/app/services/ManualPaymentService.php';\n";

$r4 = p3_run_php($f06Base . "putenv('GMS_STORAGE_PATH');\nputenv('GMS_TEST_MODE=1');\n"
    . "try { echo 'UNGUARDED:' . ManualPaymentService::getStorageDir(); }\n"
    . "catch (RuntimeException \$e) { echo 'BLOCKED'; }\n"
    . "catch (Throwable \$e) { echo 'OTHER:' . get_class(\$e); }\n");
p3_record(
    'P3-F06-01',
    'Test mode without an isolated storage path refuses to resolve the production proof directory',
    $r4['exit'] === 0 && $r4['out'] === 'BLOCKED',
    'BLOCKED (RuntimeException)',
    $r4['out'] !== '' ? $r4['out'] : ('exit ' . $r4['exit'] . ' err=' . $r4['err'])
);

$r5 = p3_run_php($f06Base . "putenv('GMS_STORAGE_PATH=' . APP_ROOT . '/storage/testing');\nputenv('GMS_TEST_MODE=1');\n"
    . "echo ManualPaymentService::getStorageDir();\n");
$expectedDir = str_replace('\\', '/', APP_ROOT . '/storage/testing/uploads/payment_proofs');
p3_record(
    'P3-F06-02',
    'Isolated test storage path is used for payment proofs',
    $r5['exit'] === 0 && str_replace('\\', '/', $r5['out']) === $expectedDir,
    $expectedDir,
    $r5['out'] !== '' ? $r5['out'] : ('exit ' . $r5['exit'] . ' err=' . $r5['err'])
);

// =========================================================================
// CLEANUP & SUMMARY
// =========================================================================
foreach ([$f01Jar, $f02aJar, $f02bJar, $mechJar, $adminJar, $recJar, $acctJar, $mech1Jar] as $jar) {
    @unlink((string) $jar);
}
if (is_resource($serverProc)) { proc_terminate($serverProc); }

$cleanup();

$total = count($results);
$passed = count(array_filter($results, fn($r) => $r['passed']));
$rate = $total > 0 ? round(($passed / $total) * 100, 1) : 0;

echo "\n=================================================================\n";
echo "PHASE 3 SECURITY SUITE: $passed / $total PASSED ($rate%)\n";
echo "Target Test Database: garage_management_system_test (PROTECTED)\n";
echo "=================================================================\n";

exit($passed === $total ? 0 : 1);