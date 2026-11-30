<?php
declare(strict_types=1);

/**
 * Sets the reusable staff test accounts to operator-supplied passwords.
 * Test database only; refuses to run without the explicit guard environment.
 */

require_once __DIR__ . '/../tests/_guard.php';
require_once __DIR__ . '/../app/bootstrap.php';

$adminPass = (string) getenv('TEST_ADMIN_PASS');
$demoPass = (string) getenv('TEST_DEMO_PASS');
if ($adminPass === '' || $demoPass === '') {
    fwrite(STDERR, "TEST_ADMIN_PASS and TEST_DEMO_PASS must be set.\n");
    exit(2);
}

$targets = [
    'admin' => $adminPass,
    'reception' => $demoPass,
    'mechanic1' => $demoPass,
    'stock' => $demoPass,
    'accounts' => $demoPass,
];

$optional = [
    'test_unlinked_mech' => [
        'role' => 'mechanic',
        'full_name' => 'Unlinked Mech',
        'email' => 'unlinked@garage.example',
        'password' => $demoPass,
    ],
];

$missing = [];
foreach ($targets as $username => $password) {
    $row = Database::one('SELECT id FROM users WHERE username = ?', [$username]);
    if (!$row) {
        $missing[] = $username;
        continue;
    }
    Database::run(
        'UPDATE users SET password_hash = ?, must_change_password = 0, remember_token = NULL, remember_expires_at = NULL, is_active = 1 WHERE id = ?',
        [AuthService::hash($password), (int) $row['id']]
    );
}

foreach ($optional as $username => $spec) {
    $row = Database::one('SELECT id FROM users WHERE username = ?', [$username]);
    if (!$row) {
        $roleId = (int) Database::value('SELECT id FROM roles WHERE name = ?', [$spec['role']]);
        $row = ['id' => Database::insert(
            'INSERT INTO users (role_id, username, full_name, email, password_hash, is_active) VALUES (?,?,?,?,?,1)',
            [$roleId, $username, $spec['full_name'], $spec['email'], AuthService::hash($spec['password'])]
        )];
    }
    Database::run(
        'UPDATE users SET password_hash = ?, must_change_password = 0, remember_token = NULL, remember_expires_at = NULL, is_active = 1 WHERE id = ?',
        [AuthService::hash($spec['password']), (int) $row['id']]
    );
}

if ($missing) {
    fwrite(STDERR, 'Missing test staff accounts: ' . implode(', ', $missing) . "\n");
    exit(2);
}
echo "Seeded staff test accounts for the guarded test database.\n";