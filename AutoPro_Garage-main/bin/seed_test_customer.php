<?php
declare(strict_types=1);

require_once __DIR__ . '/../tests/_guard.php';
require_once __DIR__ . '/../app/bootstrap.php';

$guardDb = (string) getenv('GMS_DB_NAME');
$password = (string) getenv('TEST_CUSTOMER_PASS');
if ($password === '') {
    fwrite(STDERR, "TEST_CUSTOMER_PASS must be set explicitly; refusing to seed a default password.\n");
    exit(2);
}

$pdo = Database::pdo();
$activeDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($activeDb !== $guardDb || !str_ends_with($activeDb, '_test')) {
    fwrite(STDERR, "Refusing to seed: active database '$activeDb' is not the guarded test database.\n");
    exit(2);
}

echo "Seeding in $activeDb...\n";
$passHash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("SELECT id FROM roles WHERE name = 'customer'");
$stmt->execute();
$custRoleId = (int) $stmt->fetchColumn();
if (!$custRoleId) {
    $pdo->exec("INSERT INTO roles (name, label, description) VALUES ('customer', 'Customer', 'Public website account without staff dashboard access')");
    $custRoleId = (int) $pdo->lastInsertId();
}

$stmt = $pdo->prepare("SELECT id FROM users WHERE username = 'test_cust_alice'");
$stmt->execute();
$alice = $stmt->fetch();

if (!$alice) {
    $stmt = $pdo->prepare("INSERT INTO users (role_id, username, full_name, email, phone, password_hash, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([$custRoleId, 'test_cust_alice', 'Alice Customer', 'alice@customer.example', '+251911112233', $passHash]);
    $aliceId = (int) $pdo->lastInsertId();
} else {
    $aliceId = (int) $alice['id'];
    $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, is_active = 1 WHERE id = ?");
    $stmt->execute([$passHash, $aliceId]);
}

$stmt = $pdo->prepare("SELECT id FROM customers WHERE user_id = ? OR created_by = ?");
$stmt->execute([$aliceId, $aliceId]);
$cust = $stmt->fetch();

if (!$cust) {
    $stmt = $pdo->prepare("INSERT INTO customers (full_name, phone, email, address, created_by, user_id, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute(['Alice Customer', '+251911112233', 'alice@customer.example', 'Bole Atlas, Addis Ababa', $aliceId, $aliceId]);
    $custId = (int) $pdo->lastInsertId();
} else {
    $custId = (int) $cust['id'];
    $stmt = $pdo->prepare("UPDATE customers SET user_id = ?, is_active = 1 WHERE id = ?");
    $stmt->execute([$aliceId, $custId]);
}

$stmt = $pdo->prepare("SELECT id FROM vehicles WHERE customer_id = ?");
$stmt->execute([$custId]);
$veh = $stmt->fetch();

if (!$veh) {
    $stmt = $pdo->prepare("INSERT INTO vehicles (customer_id, plate_number, make, model, year, fuel_type, is_active) VALUES (?, 'ALICE-01', 'Audi', 'A6', 2023, 'Petrol', 1)");
    $stmt->execute([$custId]);
}

echo "Successfully ensured test_cust_alice in $activeDb (User ID: $aliceId, Customer ID: $custId)\n";