<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — Phase 8 Automated RBAC, Security & 9-Step Workflow Suite
 * Runs strictly in isolated test mode (garage_management_system_test + storage/testing).
 */

require __DIR__ . '/_guard.php';
require __DIR__ . '/../app/bootstrap.php';

$pass = 0;
$fail = 0;

function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] $name\n";
    } else {
        $fail++;
        echo "  [FAIL] $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

function impersonate(string $username): array
{
    $u = Database::one(
        'SELECT u.id, u.username, u.full_name, u.email, u.role_id, u.must_change_password, r.name AS role_name, r.label AS role_label
         FROM users u JOIN roles r ON r.id = u.role_id WHERE u.username = ? AND u.is_active = 1',
        [$username]
    );
    if (!$u) {
        throw new RuntimeException("Test user '$username' not found.");
    }
    $_SESSION['uid'] = (int) $u['id'];
    if (AuthService::sessionVersionSupported()) {
        $_SESSION['sv'] = AuthService::sessionVersionFor((int) $u['id']);
    }
    $_SESSION['last_activity'] = time();
    $_SESSION['started_at'] = time();
    $_SESSION['ua'] = hash('sha256', user_agent());
    return current_user(true) ?? $u;
}

function rolePerms(string $roleName): array
{
    return array_column(Database::all(
        'SELECT p.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.name = ? ORDER BY p.code',
        [$roleName]
    ), 'code');
}

echo "=== 1. SIX-ROLE RBAC MATRIX VERIFICATION ===\n";
$roles = Database::all('SELECT id, name FROM roles ORDER BY id');
$roleNames = array_column($roles, 'name');
check('Exactly 6 canonical roles exist', count($roles) === 6 && in_array('company_manager', $roleNames, true) && !in_array('inventory_manager', $roleNames, true));

$adminPerms = rolePerms('administrator');
check('Administrator has technical permissions', count(array_intersect(['users.manage', 'roles.manage', 'settings.manage', 'payments.methods', 'audit.view', 'sms.view_logs', 'payments.refund'], $adminPerms)) === 7);
check('Administrator lacks operational approvals', !in_array('appointments.manager_approve', $adminPerms, true) && !in_array('jobs.finance_clear', $adminPerms, true) && !in_array('jobs.manager_deliver', $adminPerms, true));

$cmPerms = rolePerms('company_manager');
check('Company Manager has executive & inventory permissions', count(array_intersect(['jobs.view_all', 'appointments.manager_approve', 'quotations.approve_discount', 'invoices.approve_discount', 'expenses.approve', 'expenses.view', 'reports.financial', 'reports.inventory', 'reports.performance', 'jobs.manager_deliver', 'inventory.view', 'inventory.manage', 'inventory.stock', 'inventory.issue', 'suppliers.manage', 'suppliers.view'], $cmPerms)) === 16);
check('Company Manager lacks settings/roles/payment_methods', !in_array('settings.manage', $cmPerms, true) && !in_array('roles.manage', $cmPerms, true) && !in_array('payments.methods', $cmPerms, true));

$accPerms = rolePerms('accountant');
check('Accountant has invoice/payment/clearance permissions', count(array_intersect(['invoices.create', 'invoices.edit', 'invoices.view', 'payments.record', 'payments.verify', 'jobs.finance_clear', 'expenses.view', 'expenses.manage', 'reports.financial'], $accPerms)) === 9);
check('Accountant lacks inventory.issue & discount approval', !in_array('inventory.issue', $accPerms, true) && !in_array('quotations.approve_discount', $accPerms, true) && !in_array('invoices.approve_discount', $accPerms, true));

$recPerms = rolePerms('receptionist');
check('Receptionist has front-desk & release permissions', count(array_intersect(['customers.manage', 'vehicles.manage', 'appointments.manage', 'appointments.approve', 'jobs.create', 'jobs.edit', 'jobs.assign', 'jobs.release_vehicle', 'invoices.view'], $recPerms)) === 9);
check('Receptionist lacks invoices.create/edit, payments.record, suppliers.view', !in_array('invoices.create', $recPerms, true) && !in_array('invoices.edit', $recPerms, true) && !in_array('payments.record', $recPerms, true) && !in_array('suppliers.view', $recPerms, true));

$mechPerms = rolePerms('mechanic');
check('Mechanic has assigned job & catalog view permissions', count(array_intersect(['jobs.view_assigned', 'jobs.progress', 'jobs.request_parts', 'inventory.view', 'services.view', 'vehicles.view'], $mechPerms)) === 6);
check('Mechanic lacks financial, customer, and approval permissions', !in_array('invoices.view', $mechPerms, true) && !in_array('customers.view', $mechPerms, true) && !in_array('inventory.issue', $mechPerms, true));

$custPerms = rolePerms('customer');
check('Customer has zero staff permissions in role_permissions', count($custPerms) === 0);

echo "\n=== 2. NINE-STEP END-TO-END WORKFLOW & ISOLATION ===\n";
// Create isolated test fixtures inside test DB
$suffix = bin2hex(random_bytes(3));
$custId1 = (int) Database::insert('INSERT INTO customers (full_name, phone, email, is_active) VALUES (?, ?, ?, 1)', ["Test Cust A $suffix", "+25191100" . random_int(1000, 9999), "custa_$suffix@test.local"]);
$custId2 = (int) Database::insert('INSERT INTO customers (full_name, phone, email, is_active) VALUES (?, ?, ?, 1)', ["Test Cust B $suffix", "+25191101" . random_int(1000, 9999), "custb_$suffix@test.local"]);
$vehId1 = (int) Database::insert('INSERT INTO vehicles (customer_id, plate_number, make, model, year, is_active) VALUES (?, ?, "Toyota", "Corolla", 2020, 1)', [$custId1, "TST-$suffix"]);
$mechRow = Database::one('SELECT id FROM mechanics WHERE is_active = 1 ORDER BY id ASC LIMIT 1');
$mechId = (int) ($mechRow['id'] ?? 1);
$partId = (int) Database::insert('INSERT INTO spare_parts (sku, name, category, unit, quantity, reorder_level, unit_cost, unit_price, is_active) VALUES (?, ?, "Filters", "pcs", 10, 2, 100.00, 150.00, 1)', ["SKU-$suffix", "Oil Filter $suffix"]);

// Ensure a company_manager test user exists in test DB (separate from stock)
$cmRoleId = (int) Database::value("SELECT id FROM roles WHERE name = 'company_manager'");
$cmUserId = (int) Database::value("SELECT id FROM users WHERE username = 'test_cm'");
if (!$cmUserId) {
    $cmUserId = (int) Database::insert(
        'INSERT INTO users (role_id, username, full_name, email, password_hash, is_active) VALUES (?, "test_cm", "Test Company Manager", "test_cm@test.local", ?, 1)',
        [$cmRoleId, AuthService::hash('TestPass123!')]
    );
} else {
    Database::run('UPDATE users SET role_id = ?, is_active = 1 WHERE id = ?', [$cmRoleId, $cmUserId]);
}

// Step 1: Appointment Booking
impersonate('reception');
$aptDate = date('Y-m-d', strtotime('+2 days'));
$aptId = AppointmentService::create([
    'customer_id' => $custId1,
    'vehicle_id' => $vehId1,
    'appointment_date' => $aptDate,
    'appointment_time' => '10:00:00',
    'problem_description' => 'Brake noise inspection',
]);
$apt = AppointmentService::find($aptId);
check('Step 1: Appointment created as scheduled / pending_reception', $apt && $apt['status'] === 'scheduled' && $apt['workflow_stage'] === 'pending_reception');

// Duplicate booking rejected
$dupBlocked = false;
try {
    AppointmentService::create([
        'customer_id' => $custId1,
        'vehicle_id' => $vehId1,
        'appointment_date' => $aptDate,
        'appointment_time' => '10:00:00',
        'problem_description' => 'Duplicate',
    ]);
} catch (DomainException $e) {
    $dupBlocked = true;
}
check('Step 1: Duplicate appointment booking blocked', $dupBlocked);

// Step 2: Escalation & Company Manager Approval
AppointmentService::sendToManager($aptId, 'VIP customer priority');
$apt = AppointmentService::find($aptId);
check('Step 2: Escalated appointment moves to pending_manager', $apt['workflow_stage'] === 'pending_manager');

$convBeforeApproveBlocked = false;
try {
    AppointmentService::convertToJob($aptId, $mechId);
} catch (DomainException $e) {
    $convBeforeApproveBlocked = true;
}
check('Step 2: Escalated appointment cannot be converted before manager approval', $convBeforeApproveBlocked);

impersonate('test_cm');
AppointmentService::managerApprove($aptId, 'Approved for priority bay');
$apt = AppointmentService::find($aptId);
check('Step 2: Company Manager approval sets confirmed / manager_approved', $apt['status'] === 'confirmed' && $apt['workflow_stage'] === 'manager_approved');

// Step 3: Job Card & Unpredictable Claim Ticket
impersonate('reception');
$jobId = AppointmentService::convertToJob($aptId, $mechId);
$job = JobService::find($jobId);
check('Step 3: Job card created with unpredictable 128-bit TKT- claim ticket', $job && preg_match('/^TKT-[A-F0-9]{32}$/', (string) $job['claim_ticket_number']) === 1);

$dupJobBlocked = false;
try {
    AppointmentService::convertToJob($aptId, $mechId);
} catch (DomainException $e) {
    $dupJobBlocked = true;
}
check('Step 3: Duplicate job conversion from same appointment blocked', $dupJobBlocked);

// Step 4: Mechanic Diagnosis, Labor, Part Request & Quotation
$mechUser = impersonate('mechanic1');
check('Mechanic can access assigned job', JobService::canAccess($job, $mechUser));
$unassignedJob = ['mechanic_id' => $mechId + 999];
check('Mechanic cannot access unassigned job', !JobService::canAccess($unassignedJob, $mechUser));

JobService::updateDiagnosis($jobId, 'Worn brake pads and dirty oil filter', 'Replace oil filter');
JobService::addLabor($jobId, '2.00', 'Diagnostic & service labor');
JobService::requestPart($jobId, $partId, 2, 'Needed for oil service');
$req = Database::one('SELECT * FROM part_requests WHERE job_id = ? ORDER BY id DESC LIMIT 1', [$jobId]);
check('Step 4: Part request starts in pending', $req && $req['status'] === 'pending');

$quotId = QuotationService::createOrUpdateForJob($jobId, '50.00', 'Loyal customer discount', 'Initial estimate');
$quot = QuotationService::find($quotId);
check('Step 4: Quotation enters pending_discount when discount requested', $quot && $quot['status'] === 'pending_discount' && $quot['discount_status'] === 'pending');

// Step 5: Self-approval prevented, Company Manager approves discount, Customer approves quotation
$selfApproveBlocked = false;
try {
    QuotationService::approveDiscount($quotId, '50.00', 'Self approve');
} catch (DomainException $e) {
    $selfApproveBlocked = true;
}
check('Step 5: Discount self-approval blocked', $selfApproveBlocked);

impersonate('test_cm');
QuotationService::approveDiscount($quotId, '50.00', 'Approved by CM');
$quot = QuotationService::find($quotId);
check('Step 5: Company Manager discount approval sets status=sent', $quot['discount_status'] === 'approved' && $quot['status'] === 'sent');

$otherCustBlocked = false;
try {
    QuotationService::customerRespond($quotId, $custId2, 'approved');
} catch (DomainException $e) {
    $otherCustBlocked = true;
}
check('Step 5: Other customer cannot approve/reject quotation (IDOR blocked)', $otherCustBlocked);

QuotationService::customerRespond($quotId, $custId1, 'approved');
$quot = QuotationService::find($quotId);
$job = JobService::find($jobId);
check('Step 5: Customer approval updates quotation=approved and workflow_stage=quote_approved', $quot['status'] === 'approved' && $job['workflow_stage'] === 'quote_approved');

// Step 6: Stock Issuance (once, insufficient stock rejected, duplicate rejected)
$overStockBlocked = false;
try {
    InventoryService::issue($jobId, $partId, 999);
} catch (DomainException $e) {
    $overStockBlocked = true;
}
check('Step 6: Insufficient stock rejected', $overStockBlocked);

InventoryService::issue($jobId, $partId, 2, (int) $req['id']);
$partQtyAfter = (int) Database::value('SELECT quantity FROM spare_parts WHERE id = ?', [$partId]);
check('Step 6: Stock deducted exactly once (10 -> 8)', $partQtyAfter === 8);

$dupIssueBlocked = false;
try {
    InventoryService::issue($jobId, $partId, 2, (int) $req['id']);
} catch (DomainException $e) {
    $dupIssueBlocked = true;
}
check('Step 6: Duplicate part request issuance blocked', $dupIssueBlocked);

// Step 7: Repair Completion
impersonate('mechanic1');
JobService::completeWork($jobId, 'Oil filter replaced and brakes tested');
$job = JobService::find($jobId);
check('Step 7: Job marked Completed / completed', $job['status'] === 'Completed' && $job['workflow_stage'] === 'completed');

// Step 8: Invoice, Payment & Finance Clearance
impersonate('accounts');
$invId = InvoiceService::createForJob($jobId);
$inv = InvoiceService::find($invId);
check('Step 8: Invoice generated for completed job', $inv && (float) $inv['grand_total'] > 0);

// Release blocked while unpaid
impersonate('reception');
$unpaidReleaseBlocked = false;
try {
    JobService::releaseVehicle($jobId, (string) $job['claim_ticket_number']);
} catch (DomainException $e) {
    $unpaidReleaseBlocked = true;
}
check('Step 9: Release blocked when invoice is unpaid', $unpaidReleaseBlocked);

// Company Manager deliver also blocked when unpaid
impersonate('test_cm');
$cmUnpaidBlocked = false;
try {
    JobService::managerDeliver($jobId, 'Trying to bypass payment');
} catch (DomainException $e) {
    $cmUnpaidBlocked = true;
}
check('Step 9: Company Manager delivery blocked when unpaid', $cmUnpaidBlocked);

// Settle invoice and issue finance clearance
impersonate('accounts');
PaymentService::record($invId, (string) $inv['grand_total'], 'cash', 'CASH-' . $suffix, 'Full settlement');
$clr = JobService::financeClearance($jobId, 'Paid in full');
check('Step 8: Finance clearance issued as Cleared', $clr['status'] === 'Cleared');

// Step 9: Invalid ticket blocked, valid ticket releases & closes, duplicate release blocked
impersonate('reception');
$badTicketBlocked = false;
try {
    JobService::releaseVehicle($jobId, 'TKT-INVALID0000');
} catch (DomainException $e) {
    $badTicketBlocked = !str_contains($e->getMessage(), (string) $job['claim_ticket_number']);
}
check('Step 9: Invalid claim ticket blocked without leaking expected ticket', $badTicketBlocked);

JobService::releaseVehicle($jobId, (string) $job['claim_ticket_number']);
$job = JobService::find($jobId);
check('Step 9: Valid ticket releases and closes job (Delivered / delivered)', $job['status'] === 'Delivered' && $job['workflow_stage'] === 'delivered');

$dupReleaseBlocked = false;
try {
    JobService::releaseVehicle($jobId, (string) $job['claim_ticket_number']);
} catch (DomainException $e) {
    $dupReleaseBlocked = true;
}
check('Step 9: Duplicate vehicle release blocked', $dupReleaseBlocked);

// SMS failure resilience check
$smsSafeOk = true;
try {
    SmsService::sendSafe(static function (): void {
        throw new RuntimeException('Simulated SMS gateway outage');
    });
} catch (Throwable $e) {
    $smsSafeOk = false;
}
check('Phase 7: SmsService::sendSafe isolates SMS gateway failures', $smsSafeOk);

echo "\n=== 3. DIRECT HTTP POST RBAC BYPASS TESTS ===\n";
// Spin up temporary PHP built-in server on ephemeral port in test mode
$port = random_int(18100, 18999);
$docRoot = realpath(__DIR__ . '/../public');
$phpBin = 'C:\\MAMP\\bin\\php\\php8.3.1\\php.exe';
$phpIni = 'C:\\MAMP\\conf\\php8.3.1\\php.ini';
$cmd = "\"$phpBin\" -c \"$phpIni\" -S 127.0.0.1:$port -t \"$docRoot\"";
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
usleep(450000);

function httpReq(string $url, string $method = 'GET', array $post = []): int
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

if (is_resource($proc)) {
    $base = "http://127.0.0.1:$port";
    // Anonymous POST to job-cards/action.php -> 302 redirect to login, 403, or 419 CSRF
    $cAnon = httpReq("$base/job-cards/action.php", 'POST', ['id' => $jobId, 'do' => 'release_vehicle']);
    check('HTTP: Anonymous POST to job-cards/action.php blocked (302/403/419)', in_array($cAnon, [302, 403, 419], true), "Got $cAnon");

    // Test direct GET/POST via test_user in test mode (CSRF blocks forged POST without token -> 419/403)
    $cNoCsrf = httpReq("$base/job-cards/action.php?test_user=reception", 'POST', ['id' => $jobId, 'do' => 'finance_clearance']);
    check('HTTP: POST without CSRF token blocked (419/403)', in_array($cNoCsrf, [403, 419], true), "Got $cNoCsrf");

    $cCmSettings = httpReq("$base/users/settings.php?test_user=test_cm", 'GET');
    check('HTTP: Company Manager blocked from users/settings.php (403)', $cCmSettings === 403, "Got $cCmSettings");

    $cCmRoles = httpReq("$base/users/roles.php?test_user=test_cm", 'GET');
    check('HTTP: Company Manager blocked from users/roles.php (403)', $cCmRoles === 403, "Got $cCmRoles");

    $cCmMethods = httpReq("$base/payments/methods.php?test_user=test_cm", 'GET');
    check('HTTP: Company Manager blocked from payments/methods.php (403)', $cCmMethods === 403, "Got $cCmMethods");

    $cRecSuppliers = httpReq("$base/suppliers/index.php?test_user=reception", 'GET');
    check('HTTP: Receptionist blocked from suppliers/index.php (403)', $cRecSuppliers === 403, "Got $cRecSuppliers");

    $cMechClaim = httpReq("$base/job-cards/claim-ticket.php?id=$jobId&test_user=mechanic1", 'GET');
    check('HTTP: Mechanic blocked from claim-ticket.php (403)', $cMechClaim === 403, "Got $cMechClaim");

    $cMechInv = httpReq("$base/invoices/index.php?test_user=mechanic1", 'GET');
    check('HTTP: Mechanic blocked from invoices/index.php (403)', $cMechInv === 403, "Got $cMechInv");

    $cAdminAppt = httpReq("$base/appointments/index.php?test_user=admin", 'GET');
    check('HTTP: Administrator blocked from operational appointments/index.php (403)', $cAdminAppt === 403, "Got $cAdminAppt");

    proc_terminate($proc);
    proc_close($proc);
} else {
    check('HTTP: Built-in test server started', false, 'proc_open failed');
}

echo "\n=================================================================\n";
echo "RESULT: $pass passed, $fail failed\n";
echo "=================================================================\n";
exit($fail > 0 ? 1 : 0);
