<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — CROSS-DEVICE SESSION INVALIDATION SUITE
 * Verifies that a password change invalidates other sessions, keeps the current
 * device signed in, and prevents remember-me token reuse. Test database only.
 */

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../app/bootstrap.php';

$baseUrl = rtrim(getenv('BASE') ?: 'http://127.0.0.1:8080/', '/');
$originalPass = (string) getenv('TEST_CUSTOMER_PASS');
if ($originalPass === '') {
    fwrite(STDERR, "TEST_CUSTOMER_PASS must be set.\n");
    exit(2);
}

$allPassed = true;
$total = 0;
$passed = 0;
function check_inv(string $name, bool $ok, string $detail = ''): void {
    global $allPassed, $total, $passed;
    $total++;
    if ($ok) { $passed++; echo "  [PASS] $name\n"; }
    else { $allPassed = false; echo "  [FAIL] $name" . ($detail ? " ($detail)" : '') . "\n"; }
}

$alice = Database::one("SELECT u.id, u.password_hash FROM users u WHERE u.username = 'test_cust_alice' AND u.is_active = 1");
if (!$alice) {
    fwrite(STDERR, "test_cust_alice missing; run bin/seed_test_customer.php first.\n");
    exit(2);
}
$uid = (int) $alice['id'];
check_inv('users.session_version column exists', AuthService::sessionVersionSupported());

function jar_request(string $url, string $jar, bool $post = false, array $fields = [], bool $follow = true): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($post) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return ['body' => $body, 'code' => $code, 'loc' => $loc];
}

function csrf_from(string $html): string
{
    return preg_match('/name="_csrf"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function login_jar(string $baseUrl, string $jar, string $user, string $pass, bool $remember): bool
{
    $page = jar_request($baseUrl . '/login.php', $jar);
    $token = csrf_from($page['body']);
    $res = jar_request($baseUrl . '/login.php', $jar, true, [
        'username' => $user, 'password' => $pass, '_csrf' => $token, 'remember' => $remember ? 1 : 0,
    ]);
    return $res['code'] === 200 && str_contains($res['body'], 'Customer Portal');
}

$jarA = tempnam(sys_get_temp_dir(), 'invA_');
$jarB = tempnam(sys_get_temp_dir(), 'invB_');
$jarR = tempnam(sys_get_temp_dir(), 'invR_');

check_inv('Device A login (customer)', login_jar($baseUrl, $jarA, 'test_cust_alice', $originalPass, false));
check_inv('Device B login (customer)', login_jar($baseUrl, $jarB, 'test_cust_alice', $originalPass, false));
check_inv('Device R login with remember-me', login_jar($baseUrl, $jarR, 'test_cust_alice', $originalPass, true));

$rememberToken = '';
foreach (file($jarR) ?: [] as $line) {
    $line = rtrim($line, "\r\n");
    if ($line === '' || (str_starts_with($line, '#') && !str_starts_with($line, '#HttpOnly_'))) { continue; }
    if (str_starts_with($line, '#HttpOnly_')) { $line = substr($line, 10); }
    $parts = preg_split('/\t+/', $line);
    if (($parts[5] ?? '') === 'GMS_REMEMBER') { $rememberToken = $parts[6] ?? ''; }
}
check_inv('Remember-me cookie issued', preg_match('/^[a-f0-9]{64}$/', $rememberToken) === 1);

$versionBefore = AuthService::sessionVersionFor($uid);
$profile = jar_request($baseUrl . '/profile.php', $jarA);
check_inv('Device A can open profile', $profile['code'] === 200 && csrf_from($profile['body']) !== '');

$newPass = 'Temp#Pass2-2026x';
$change = jar_request($baseUrl . '/profile.php', $jarA, true, [
    '_csrf' => csrf_from($profile['body']),
    'current_password' => $originalPass,
    'new_password' => $newPass,
    'confirm_password' => $newPass,
]);
check_inv('Password change accepted on device A', $change['code'] === 200);

$versionAfter = AuthService::sessionVersionFor($uid);
check_inv('session_version incremented', $versionAfter === $versionBefore + 1, "before=$versionBefore after=$versionAfter");

$stillA = jar_request($baseUrl . '/customer.php', $jarA, false, [], false);
check_inv('Device A session remains valid after its own password change', $stillA['code'] === 200 && str_contains($stillA['body'], 'Customer Portal'));

$otherB = jar_request($baseUrl . '/customer.php', $jarB, false, [], false);
check_inv('Device B session invalidated', $otherB['code'] === 302 && str_contains($otherB['loc'], 'login.php'));
$otherR = jar_request($baseUrl . '/customer.php', $jarR, false, [], false);
check_inv('Device R session invalidated', $otherR['code'] === 302);

$rememberOnly = curl_init($baseUrl . '/customer.php');
curl_setopt_array($rememberOnly, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => ['Cookie: GMS_REMEMBER=' . $rememberToken]]);
curl_exec($rememberOnly);
$rememberCode = (int) curl_getinfo($rememberOnly, CURLINFO_HTTP_CODE);
$rememberLoc = (string) curl_getinfo($rememberOnly, CURLINFO_REDIRECT_URL);
curl_close($rememberOnly);
check_inv('Remember-me token cannot be reused after password change', $rememberCode === 302 && str_contains($rememberLoc, 'login.php'));

$rememberRow = Database::one('SELECT remember_token, remember_expires_at FROM users WHERE id = ?', [$uid]);
check_inv('Remember-me token cleared in database', $rememberRow['remember_token'] === null && $rememberRow['remember_expires_at'] === null);

// Service-level: a stale session version is rejected by current_user().
$_SESSION = ['uid' => $uid, 'sv' => $versionBefore, 'started_at' => time(), 'last_activity' => time(), 'ua' => hash('sha256', user_agent())];
check_inv('Stale session version rejected by current_user()', current_user(true) === null);

// Service-level: a fresh version is accepted.
$_SESSION = ['uid' => $uid, 'sv' => $versionAfter, 'started_at' => time(), 'last_activity' => time(), 'ua' => hash('sha256', user_agent())];
check_inv('Current session version accepted by current_user()', (current_user(true)['id'] ?? null) === $uid);

// Password-reset flow: a completed reset bumps the version and revokes remember-me.
$rawToken = bin2hex(random_bytes(32));
Database::run(
    'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
    [$uid, hash('sha256', $rawToken), date('Y-m-d H:i:s', time() + 3600)]
);
$resetPass = 'Reset#Pass3-2026x';
$resetResult = PasswordResetService::completeReset($rawToken, $resetPass);
check_inv('Password reset service completes', ($resetResult['ok'] ?? false) === true);
check_inv('Password reset bumped session_version', AuthService::sessionVersionFor($uid) === $versionAfter + 1);
$afterReset = Database::one('SELECT password_hash, remember_token FROM users WHERE id = ?', [$uid]);
check_inv('Password reset installed the new password hash', password_verify($resetPass, $afterReset['password_hash']));
check_inv('Password reset revoked remember-me token', $afterReset['remember_token'] === null);

// Restore the seeded password so other suites remain repeatable (test DB only).
Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [AuthService::hash($originalPass), $uid]);
foreach ([$jarA, $jarB, $jarR] as $j) { if (is_file($j)) { @unlink($j); } }

echo "\nSESSION INVALIDATION SUMMARY: $passed/$total passed.\n";
exit($allPassed ? 0 : 1);