<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
require_once APP_ROOT . '/app/views/layout.php';
require_login();
require_permission('payments.record');

$invoiceId = get_int('invoice_id') ?: post_int('invoice_id');
$inv = $invoiceId ? InvoiceService::find($invoiceId) : null;
$errors = [];
$idempotencyKey = post('idempotency_key') ?: PaymentIdempotencyService::generateKey();

if (is_post()) {
    verify_csrf();
    if (post('action') === 'create_invoice') {
        require_permission('invoices.create');
        $jobId = post_int('job_id');
        if ($jobId <= 0) {
            flash('error', t('Please select a completed job card to create an invoice.', 'Please select a completed job card to create an invoice.'));
            redirect('payments/record.php');
        }
        try {
            $newInvId = InvoiceService::createForJob($jobId);
            flash('success', t('Invoice generated. You can now record payment.', 'Invoice generated. You can now record payment.'));
            redirect('payments/record.php?invoice_id=' . $newInvId);
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            redirect('payments/record.php');
        }
    }
    if ($invoiceId <= 0) {
        $errors['invoice_id'] = t('Please select an invoice.', 'Please select an invoice.');
    } elseif (!$inv) {
        abort(404, 'Invoice not found.');
    }
    $errors = array_merge($errors, validate($_POST, ['amount' => 'required|numeric', 'method' => 'required|max:40', 'reference' => 'max:80', 'notes' => 'max:255']));
    if (!PaymentIdempotencyService::isValidFormat(post('idempotency_key'))) {
        $errors['idempotency_key'] = 'A valid idempotency key is required for payment processing.';
    }
    if (!$errors) {
        try {
            $u = current_user();
            $pid = PaymentService::record($invoiceId, post('amount'), post('method'), post('reference'), post('notes'), post('idempotency_key'));

            // If there was an active pending cash submission for this invoice, reconcile it automatically
            $pendingCashSub = Database::one(
                "SELECT ps.* FROM payment_submissions ps
                 JOIN payment_methods pm ON pm.id = ps.payment_method_id
                 WHERE ps.invoice_id = ? AND pm.type = 'cash' AND ps.status IN ('pending_verification', 'under_review') LIMIT 1",
                [$invoiceId]
            );
            if ($pendingCashSub) {
                ManualPaymentService::reconcileCashPayment((int)$pendingCashSub['id'], (int)($u['id'] ?? 1), $pid, post('reference'), post('notes'));
            }

            flash('success', 'Payment recorded.');
            redirect('payments/receipt.php?id=' . $pid);
        }
        catch (DomainException $e) { $errors['amount'] = $e->getMessage(); }
    }
}
$allInvoices = Database::all(
    "SELECT i.id, i.invoice_number, i.balance, i.payment_status, COALESCE(c.full_name, 'Customer') AS full_name
     FROM invoices i
     LEFT JOIN customers c ON c.id = i.customer_id
     ORDER BY (i.balance > 0 AND i.payment_status IN ('Unpaid','Partially Paid')) DESC, i.id DESC
     LIMIT 500"
);
$invoiceBalances = [];
foreach ($allInvoices as $o) {
    $invoiceBalances[(string) $o['id']] = number_format((float) $o['balance'], 2, '.', '');
}
$uninvoicedJobs = (!$inv && can('invoices.create')) ? Database::all(
    "SELECT j.id, j.job_number, j.status, COALESCE(c.full_name, 'Customer') AS customer_name, v.plate_number
     FROM job_cards j
     LEFT JOIN customers c ON c.id = j.customer_id
     LEFT JOIN vehicles v ON v.id = j.vehicle_id
     LEFT JOIN invoices i ON i.job_card_id = j.id
     WHERE i.id IS NULL AND j.status IN ('Completed', 'Delivered')
     ORDER BY j.id DESC
     LIMIT 200"
) : [];
$mo = []; foreach (Setting::paymentMethods() as $m) { $mo[$m] = $m; }
ui_header('Record payment', 'payments', ['styles' => ['payments']]);
page_header('Record payment', 'Multiple payments per invoice are supported; overpayment is blocked');
$pendingBadge = ManualPaymentService::getPendingCount();
?>
<div class="tabs pm-subnav">
    <a href="<?= e(url('payments/')) ?>" class="btn btn-ghost btn-sm">
        <?= e(t('Payment History', 'የክፍያ ታሪክ')) ?>
    </a>
    <?php if (can('payments.verify')): ?>
    <a href="<?= e(url('payments/verification.php')) ?>" class="btn btn-ghost btn-sm">
        <?= e(t('Verification Queue', 'የማረጋገጫ ረድፍ')) ?>
        <?php if ($pendingBadge > 0): ?>
            <span class="pm-count-badge"><?= $pendingBadge ?></span>
        <?php endif; ?>
    </a>
    <?php endif; ?>
    <?php if (can('payments.methods')): ?>
    <a href="<?= e(url('payments/methods.php')) ?>" class="btn btn-ghost btn-sm">
        <?= e(t('Payment Methods', 'የክፍያ መንገዶች')) ?>
    </a>
    <?php endif; ?>
    <?php if (can_any('payments.view', 'reports.financial')): ?>
    <a href="<?= e(url('payments/reports.php')) ?>" class="btn btn-ghost btn-sm">
        <?= e(t('Payment Reports', 'የክፍያ ሪፖርቶች')) ?>
    </a>
    <?php endif; ?>
    <a href="<?= e(url('payments/record.php')) ?>" class="btn btn-primary btn-sm">
        <?= e(t('Record Manual Payment', 'ክፍያ ይመዝግቡ')) ?>
    </a>
</div>
<div class="card w-sm"><?php if ($inv): ?><div class="alert alert-info"><strong><?= e($inv['invoice_number']) ?></strong> · <?= e($inv['customer_name']) ?><br>Total <?= e(money($inv['grand_total'])) ?> · Paid <?= e(money($inv['amount_paid'])) ?> · <strong>Balance <?= e(money($inv['balance'])) ?></strong></div><?php endif; ?>
<?php if (!empty($errors['idempotency_key'])): ?><div class="alert alert-danger"><?= e($errors['idempotency_key']) ?></div><?php endif; ?>
<form method="post" data-validate novalidate><?= csrf_field() ?>
<input type="hidden" name="idempotency_key" value="<?= e($idempotencyKey) ?>">
<?php if ($inv): ?>
<input type="hidden" name="invoice_id" value="<?= (int) $invoiceId ?>">
<?php else: ?>
<div class="field<?= !empty($errors['invoice_id']) ? ' has-error' : '' ?>">
  <label for="f_invoice_id"><?= e(t('Invoice', 'Invoice')) ?> <span class="req" aria-hidden="true">*</span></label>
  <select class="input" id="f_invoice_id" name="invoice_id" required data-fill-amount="#f_amount">
    <option value=""><?= e(t('— Select invoice —', '— Select invoice —')) ?></option>
    <?php foreach ($allInvoices as $o):
      $bal = number_format((float) $o['balance'], 2, '.', '');
      $statusTag = ((float) $o['balance'] > 0) ? ('due ' . money($o['balance'])) : t($o['payment_status'], $o['payment_status']);
      $label = $o['invoice_number'] . ' — ' . $o['full_name'] . ' (' . $statusTag . ')';
    ?>
      <option value="<?= (int) $o['id'] ?>" data-balance="<?= e($bal) ?>"<?= (int) $invoiceId === (int) $o['id'] ? ' selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <div class="field-error" id="f_invoice_id-error"><?= e($errors['invoice_id'] ?? '') ?></div>
</div>
<?php endif;
form_input('amount', 'Amount (' . Setting::get('currency') . ')', post('amount', $inv['balance'] ?? ''), $errors, ['type' => 'number', 'step' => '0.01', 'min' => '0.01', 'required' => true]);
form_select('method', 'Payment method', $mo, post('method'), $errors, ['required' => true]); form_input('reference', 'Reference (bank slip / transaction no.)', post('reference'), $errors, ['maxlength' => 80]); form_input('notes', 'Notes', post('notes'), $errors, ['maxlength' => 255]); ?>
<button class="btn btn-primary" type="submit"><?= e(t('Record payment', 'Record payment')) ?></button> <a class="btn btn-ghost" href="<?= e(url('payments/')) ?>"><?= e(t('Cancel', 'Cancel')) ?></a></form></div>

<?php if (!$inv && can('invoices.create')): ?>
<div class="card w-sm mt-1">
  <h3><?= e(t('No invoice for customer yet? Create invoice first', 'No invoice for customer yet? Create invoice first')) ?></h3>
  <?php if ($uninvoicedJobs): ?>
    <form method="post" data-validate novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_invoice">
      <div class="field">
        <label for="f_job_id"><?= e(t('Completed Job Card (without invoice)', 'Completed Job Card (without invoice)')) ?> <span class="req" aria-hidden="true">*</span></label>
        <select class="input" id="f_job_id" name="job_id" required>
          <option value=""><?= e(t('— Select completed job card —', '— Select completed job card —')) ?></option>
          <?php foreach ($uninvoicedJobs as $uj): ?>
            <option value="<?= (int) $uj['id'] ?>"><?= e($uj['job_number'] . ' — ' . $uj['customer_name'] . ' (' . $uj['plate_number'] . ' · ' . $uj['status'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-outline" type="submit"><?= e(t('Create Invoice & Continue to Payment', 'Create Invoice & Continue to Payment')) ?></button>
    </form>
  <?php else: ?>
    <p class="muted small"><?= e(t('All completed job cards already have invoices.', 'All completed job cards already have invoices.')) ?></p>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php ui_footer();
