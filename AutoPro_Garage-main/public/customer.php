<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — CUSTOMER PORTAL DASHBOARD CONTROLLER
 * Serves the VIP Client Services Portal for registered vehicle owners.
 * Complete data isolation and strict client-side scoping.
 */

require __DIR__ . '/../app/bootstrap.php';
require_once APP_ROOT . '/app/views/layout.php';

$user = require_login();

// Strictly restrict customer portal to customer role and administrator (for preview/support)
if ($user['role_name'] !== 'customer' && $user['role_name'] !== 'administrator') {
    abort(403, 'Customer portal is exclusively for registered vehicle owners.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'quotation_response') {
    require_post();
    if ($user['role_name'] !== 'customer') {
        abort(403, 'Only the customer account owner may approve or reject quotations.');
    }
    $customerRecord = CustomerIdentityService::resolveCustomer($user);
    if (!$customerRecord) {
        abort(403, 'Customer profile not linked.');
    }
    try {
        QuotationService::customerRespond(post_int('quotation_id'), (int) $customerRecord['id'], post('decision', ''));
        flash('success', t('Your quotation decision has been recorded.', 'Your quotation decision has been recorded.'));
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    redirect('customer.php');
}

require APP_ROOT . '/app/views/dashboards/customer.php';
