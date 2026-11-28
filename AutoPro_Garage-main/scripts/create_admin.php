<?php
/**
 * AutoPro Garage Management System
 * Production CLI Administrator Provisioning Utility
 *
 * Usage:
 *   GMS_ADMIN_PASSWORD='...' php scripts/create_admin.php --username=admin --email=admin@alphagarage.et --name="System Administrator"
 * Or interactively (password prompt is hidden where the terminal supports it):
 *   php scripts/create_admin.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    fwrite(STDERR, "Error: CLI access only.\n");
    exit(1);
}

foreach ($argv as $rawArg) {
    if (str_starts_with((string) $rawArg, '--password')) {
        fwrite(STDERR, "Error: --password is not accepted. Set GMS_ADMIN_PASSWORD or answer the interactive prompt.\n");
        exit(1);
    }
}

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/app/helpers/functions.php';
require_once APP_ROOT . '/app/models/Database.php';

// Parse CLI options (never accept a password as an argument: argv leaks via
// shell history, process listings and CI logs).
$options = getopt('', ['username:', 'email:', 'name:']);

$username = $options['username'] ?? null;
$email    = $options['email'] ?? null;
$name     = $options['name'] ?? null;
$password = getenv('GMS_ADMIN_PASSWORD') ?: null;

// Helper to prompt interactively if running in an interactive terminal
function promptInput(string $prompt): string {
    echo $prompt . ": ";
    $line = fgets(STDIN);
    return trim($line ?: '');
}

function promptPassword(string $prompt): string {
    if (DIRECTORY_SEPARATOR === '/') {
        $previous = @shell_exec('stty -g 2>/dev/null');
        if (is_string($previous) && trim($previous) !== '') {
            @shell_exec('stty -echo');
            echo $prompt . ": ";
            $line = fgets(STDIN);
            @shell_exec('stty ' . escapeshellarg(trim($previous)));
            echo PHP_EOL;
            return trim($line ?: '');
        }
    }

    fwrite(STDERR, "WARNING: this terminal cannot hide typed input. Prefer GMS_ADMIN_PASSWORD for provisioning.\n");
    return promptInput($prompt);
}

if (!$username) {
    $username = promptInput("Enter Administrator Username (min 4 chars)");
}
if (!$email) {
    $email = promptInput("Enter Administrator Email");
}
if (!$name) {
    $name = promptInput("Enter Full Name");
}
if (!$password) {
    $password = promptPassword("Enter Master Password (min 10 chars, uppercase, lowercase, number, symbol)");
    if ($password !== '') {
        $confirm = promptPassword("Confirm Master Password");
        if (!hash_equals($password, $confirm)) {
            fwrite(STDERR, "Error: Password confirmation does not match.\n");
            exit(1);
        }
    }
}

// Drop the secret from this process environment before any further work.
if (getenv('GMS_ADMIN_PASSWORD') !== false) {
    putenv('GMS_ADMIN_PASSWORD');
    unset($_ENV['GMS_ADMIN_PASSWORD'], $_SERVER['GMS_ADMIN_PASSWORD']);
}

// 1. Validation
if (strlen($username) < 4 || !preg_match('/^[A-Za-z0-9_.-]+$/', $username)) {
    fwrite(STDERR, "Error: Username must be at least 4 alphanumeric characters (dots/dashes/underscores allowed).\n");
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Error: Invalid email format: $email\n");
    exit(1);
}

if (strlen($name) < 2) {
    fwrite(STDERR, "Error: Full name is required.\n");
    exit(1);
}

// NIST Password validation
$hasUpper = preg_match('/[A-Z]/', $password);
$hasLower = preg_match('/[a-z]/', $password);
$hasDigit = preg_match('/[0-9]/', $password);
$hasSpecial = preg_match('/[^A-Za-z0-9]/', $password);

if (strlen($password) < 10 || !$hasUpper || !$hasLower || !$hasDigit || !$hasSpecial) {
    fwrite(STDERR, "Error: Password must be at least 10 characters and contain uppercase, lowercase, digit, and special character.\n");
    exit(1);
}

try {
    $dbConfig = require APP_ROOT . '/app/config/database.php';
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $dbConfig['host'], $dbConfig['port'], $dbConfig['name'], $dbConfig['charset']);
    $pdo = new PDO($dsn, $dbConfig['user'], $dbConfig['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('SET time_zone = ' . $pdo->quote($dbConfig['tz']));

    // 2. Check if username or email already exists
    $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $email]);
    $existing = $stmt->fetch();
    if ($existing) {
        if ($existing['username'] === $username) {
            fwrite(STDERR, "Error: An account with username '$username' already exists (User ID: {$existing['id']}).\n");
        } else {
            fwrite(STDERR, "Error: An account with email '$email' already exists (User ID: {$existing['id']}).\n");
        }
        exit(1);
    }

    // 3. Find administrator role ID
    $stmt = $pdo->prepare("SELECT id FROM roles WHERE name IN ('administrator', 'super_admin') ORDER BY id ASC LIMIT 1");
    $stmt->execute();
    $roleId = $stmt->fetchColumn();
    if (!$roleId) {
        fwrite(STDERR, "Error: Could not locate 'administrator' or 'super_admin' role in database.\n");
        exit(1);
    }

    // 4. Hash password
    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    // 5. Insert Administrator
    $stmt = $pdo->prepare("
        INSERT INTO users (role_id, username, full_name, email, password_hash, is_active, must_change_password, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, 1, 0, NOW(), NOW())
    ");
    $stmt->execute([
        $roleId,
        $username,
        $name,
        $email,
        $passwordHash
    ]);
    $newUserId = (int)$pdo->lastInsertId();

    echo "========================================================\n";
    echo "SUCCESS: Administrator provisioned successfully!\n";
    echo "========================================================\n";
    echo "  User ID:   $newUserId\n";
    echo "  Username:  $username\n";
    echo "  Email:     $email\n";
    echo "  Full Name: $name\n";
    echo "  Role ID:   $roleId (Administrator)\n";
    echo "  Active:    Yes\n";
    echo "========================================================\n";
    exit(0);

} catch (Throwable $e) {
    fwrite(STDERR, "Fatal Error: " . $e->getMessage() . "\n");
    exit(1);
}
