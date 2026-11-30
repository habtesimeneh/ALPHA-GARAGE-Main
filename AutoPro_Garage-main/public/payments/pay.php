<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';
require_once APP_ROOT . '/app/views/layout.php';

require_login();

$u = current_user();

// PHASE3-F05: the customer payment portal is scoped to customer accounts (and administrators
// for preview/support). Staff use the authorised payments desk interfaces instead.
$role = (string) ($u['role_name'] ?? '');
if (!in_array($role, ['customer', 'administrator'], true)) {
    AuditLogger::logSafe('role_scope_denied', 'payments', null, null, [
        'actor_user_id' => $u['id'],
        'role'          => $role,
        'uri'           => $_SERVER['REQUEST_URI'] ?? '',
        'reason'        => 'customer_payment_portal',
    ], 'denied');
    abort(403, 'The online payment portal is reserved for customer accounts. Staff should record payments through the payments desk.');
}

$isStaff = $role !== 'customer' && can_any('payments.view', 'payments.record', 'invoices.view');
$invoiceId = get_int('invoice_id') ?: post_int('invoice_id');
$errors = [];
$successSubmission = null;

if (get('success') === '1' && get_int('sub_id') > 0) {
    $successSubmission = ManualPaymentService::getSubmission(get_int('sub_id'));

    // PHASE3-F02: never disclose another customer's submission details on the success view.
    if ($successSubmission) {
        $mayView = can('payments.view')
            || in_array((int) ($successSubmission['customer_id'] ?? 0), CustomerIdentityService::getLinkedCustomerIds((int) $u['id']), true);
        if (!$mayView) {
            AuditLogger::logSafe('idor_payment_submission_view_blocked', 'payment_submissions', (int) $successSubmission['id'], null, [
                'actor_user_id'      => $u['id'],
                'actor_role'         => $role,
                'submission_customer' => (int) ($successSubmission['customer_id'] ?? 0),
            ], 'denied');
            abort(404, 'Payment submission not found.');
        }
    }
}

$inv = $invoiceId ? InvoiceService::find($invoiceId) : null;

// Validate customer authorization (anti-IDOR)
if ($inv && !$isStaff) {
    $customer = CustomerIdentityService::resolveCustomer($u);
    $linkedCustIds = CustomerIdentityService::getLinkedCustomerIds((int) $u['id']);
    if (!in_array((int) $customer['id'], $linkedCustIds, true)) {
        $linkedCustIds[] = (int) $customer['id'];
    }
    if (!in_array((int)$inv['customer_id'], $linkedCustIds, true)) {
        AuditLogger::logSafe('idor_payment_pay_blocked', 'payments', (int) $inv['id'], null, [
            'actor_user_id' => $u['id'],
            'actor_customer_id' => $customer['id'],
            'target_invoice_customer' => $inv['customer_id'],
        ], 'denied');
        abort(403, 'You are not authorized to access this invoice payment portal.');
    }
}

// Handle Form Submission with server-side CSRF validation
if (is_post() && !$successSubmission) {
    verify_csrf();

    if (!$inv) {
        abort(404, 'Invoice not found.');
    }

    try {
        $customerId = (int)($inv['customer_id'] ?? ($u['customer_id'] ?? 0));
        $file = $_FILES['proof'] ?? null;
        $submission = ManualPaymentService::submitPayment($customerId, (int)$inv['id'], $_POST, $file);

        flash('success', t('Payment submitted successfully! Your submission tracking number is ', 'የክፍያ ማረጋገጫዎ በተሳካ ሁኔታ ቀርቧል! የመከታተያ ቁጥርዎ ') . $submission['submission_number']);
        redirect('payments/pay.php?success=1&sub_id=' . $submission['id'] . '&invoice_id=' . $inv['id']);
    } catch (DomainException $e) {
        $errors['general'] = $e->getMessage();
    } catch (Throwable $e) {
        $errors['general'] = 'An unexpected error occurred while processing your submission. Please try again.';
        app_log('Payment submission error: ' . $e->getMessage());
    }
}

$activeMethods = ManualPaymentService::getActiveMethods();

ui_header(t('Submit Invoice Payment', 'የደረሰኝ ክፍያ ማረጋገጫ ማስገቢያ'), 'invoices', ['styles' => ['payments']]);
page_header(
    t('Manual Payment & Proof Submission', 'የእጅ ክፍያ እና የደረሰኝ ማረጋገጫ ማቅረቢያ'),
    t('Pay via Ethiopian banks, Telebirr, or M-Pesa and submit your transaction proof for verification',
      'በኢትዮጵያ ባንኮች፣ በቴሌብር ወይም በኤም-ፔሳ ከፍለው የግብይት ማረጋገጫዎን እዚህ ያስገቡ')
);
?>

<?php if ($successSubmission): ?>
<!-- Submission Success Card -->
<div class="card pay-success-card">
    <div class="pay-success-icon">✓</div>
    <h2 class="pay-success-title"><?= e(t('Payment Proof Submitted Successfully!', 'የክፍያ ማረጋገጫ በተሳካ ሁኔታ ገብቷል!')) ?></h2>
    <p class="muted pay-success-intro">
        <?= e(t('Our accounting team will manually verify the transaction against bank records. Once verified, your invoice balance will be updated immediately.',
               'የሂሳብ ክፍላችን የባንክ መዝገብ በማየት ክፍያውን ያረጋግጣል። እንደተረጋገጠ የደረሰኝዎ ሂሳብ ወዲያውኑ ይስተካከላል።')) ?>
    </p>

    <div class="pay-receipt">
        <div class="pay-kv">
            <span class="muted"><?= e(t('Tracking Number:', 'የመከታተያ ቁጥር:')) ?></span>
            <strong class="mono pay-kv-value"><?= e($successSubmission['submission_number']) ?></strong>
        </div>
        <div class="pay-kv">
            <span class="muted"><?= e(t('Invoice Number:', 'የደረሰኝ ቁጥር:')) ?></span>
            <strong><?= e($successSubmission['invoice_number']) ?></strong>
        </div>
        <div class="pay-kv">
            <span class="muted"><?= e(t('Payment Provider:', 'የክፍያ አቅራቢ:')) ?></span>
            <strong><?= e(current_lang() === 'am' ? ($successSubmission['display_provider_name_am'] ?? $successSubmission['display_provider_name']) : $successSubmission['display_provider_name']) ?></strong>
        </div>
        <div class="pay-kv">
            <span class="muted"><?= e(t('Transaction Reference:', 'የግብይት ቁጥር:')) ?></span>
            <span class="mono"><?= e($successSubmission['transaction_reference'] ?: '—') ?></span>
        </div>
        <div class="pay-kv">
            <span class="muted"><?= e(t('Amount Submitted:', 'የተከፈለው መጠን:')) ?></span>
            <strong class="pay-kv-amount"><?= e(money($successSubmission['amount'])) ?></strong>
        </div>
        <div class="pay-kv">
            <span class="muted"><?= e(t('Current Status:', 'ወቅታዊ ሁኔታ:')) ?></span>
            <span class="badge badge-pending"><?= e(t('Pending Verification', 'ማረጋገጫ የሚጠብቅ')) ?></span>
        </div>
    </div>

    <div class="pay-success-actions">
        <a href="<?= e(url('customer.php#invoices')) ?>" class="btn btn-primary">
            <?= e(t('Return to My Dashboard', 'ወደ ዳሽቦርድ ተመለስ')) ?>
        </a>
        <a href="<?= e(url('invoices/view.php?id=' . $successSubmission['invoice_id'])) ?>" class="btn btn-ghost">
            <?= e(t('View Invoice', 'ደረሰኝ ተመልከት')) ?>
        </a>
    </div>
</div>

<?php elseif (!$inv): ?>
<!-- Invoice Selector if none passed -->
<div class="card pay-select-card">
    <h3><?= e(t('Select Invoice to Pay', 'የሚከፍሉትን ደረሰኝ ይምረጡ')) ?></h3>
    <p class="muted"><?= e(t('Please select an invoice with an outstanding balance from your customer dashboard.', 'እባክዎ ያልተከፈለ ቀሪ ሂሳብ ያለበትን ደረሰኝ ከዳሽቦርድዎ ይምረጡ።')) ?></p>
    <a href="<?= e(url('customer.php#invoices')) ?>" class="btn btn-primary mt2"><?= e(t('View My Invoices', 'ደረሰኞቼን ተመልከት')) ?></a>
</div>

<?php else: ?>

<!-- Main Payment Submission Workflow -->
<div class="pay-wrap">
    <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-danger mb3"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <!-- Prominent Verification Warning Banner -->
    <div class="alert alert-warning pay-warning-banner mb3">
        <span class="pay-warning-icon">⚠️</span>
        <div>
            <strong class="pay-warning-title"><?= e(t('Manual Payment Verification Notice', 'የእጅ ክፍያ ማረጋገጫ ማሳሰቢያ')) ?></strong>
            <div class="pay-warning-text">
                <?= e(t('Submitting payment evidence does not automatically confirm payment. Your payment will be manually verified by ALPHA GARAGE staff.',
                       'የክፍያ ማረጋገጫ ማስገባት ክፍያውን በቀጥታ አያረጋግጥም። ክፍያዎ በ ALPHA GARAGE ሰራተኞች በእጅ ይረጋገጣል።')) ?>
            </div>
        </div>
    </div>

    <!-- Invoice Summary Banner -->
    <div class="card pay-summary-card mb3">
        <div class="pay-summary-row">
            <div>
                <span class="muted small"><?= e(t('ALPHA GARAGE PLC — Service Invoice', 'አልፋ ጋራዥ ኃ/የተ/የግ/ማ — የአገልግሎት ደረሰኝ')) ?></span>
                <h3 class="pay-invoice-number"><?= e($inv['invoice_number']) ?></h3>
                <div class="muted small pay-summary-meta">
                    <?= e(t('Customer: ', 'ደንበኛ: ')) ?><strong><?= e($inv['customer_name'] ?? ($u['full_name'] ?? '')) ?></strong> ·
                    <?= e(t('Vehicle: ', 'ተሽከርካሪ: ')) ?><strong><?= e($inv['plate_number'] ?? '—') ?></strong> ·
                    <?= e(t('Due Date: ', 'የመክፈያ ቀን: ') . fmt_date($inv['due_date'])) ?>
                </div>
            </div>
            <div class="pay-summary-right">
                <div class="muted small"><?= e(t('Outstanding Balance Due', 'ያልተከፈለ ቀሪ ሂሳብ')) ?></div>
                <div class="pay-summary-balance"><?= e(money($inv['balance'])) ?></div>
                <div class="muted small"><?= e(t('Total: ', 'ጠቅላላ: ') . money($inv['grand_total'])) ?> · <?= e(t('Paid: ', 'የተከፈለ: ') . money($inv['amount_paid'])) ?></div>
            </div>
        </div>
    </div>

    <!-- Payment Submission Form -->
    <div class="card">
        <form method="post" action="<?= e(url('payments/pay.php')) ?>" enctype="multipart/form-data" data-validate data-payment-form novalidate
              data-label-bank="<?= e(t('Bank Account No:', 'የባንክ ሂሳብ ቁጥር:')) ?>"
              data-label-branch="<?= e(t('Branch: ', 'ቅርንጫፍ: ')) ?>"
              data-label-merchant="<?= e(t('Merchant Number:', 'የነጋዴ ቁጥር:')) ?>"
              data-label-till="<?= e(t('Till Number:', 'የቲል ቁጥር:')) ?>"
              data-label-mobile="<?= e(t('Mobile / Wallet Number:', 'የሞባይል / ዋሌት ቁጥር:')) ?>"
              data-label-cash="<?= e(t('Direct Reception Desk Cash Settlement', 'በጋራዥ የፊት ዴስክ በጥሬ ገንዘብ ይከፈላል')) ?>"
              data-label-account-holder="<?= e(t('Account Holder: ', 'የሂሳብ ባለቤት ስም: ')) ?>"
              data-default-instructions="<?= e(t('Please complete the transfer and provide the reference code.', 'እባክዎ ክፍያውን ፈጽመው የግብይት ቁጥሩን ያስገቡ።')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>">

            <!-- Step 1: Select Payment Method -->
            <div class="mb3">
                <h4 class="pay-section-title pay-section-title-tight">
                    1. <?= e(t('Choose Payment Method & View Account Details', 'የክፍያ መንገድ ይምረጡ እና የሂሳብ ዝርዝር ይመልከቱ')) ?>
                </h4>
                <div class="field">
                    <label for="payment_method_id"><?= e(t('Select Bank, Mobile Wallet, or Cash:', 'ባንክ፣ ሞባይል ዋሌት ወይም ጥሬ ገንዘብ ይምረጡ:')) ?> *</label>
                    <select class="input" id="payment_method_id" name="payment_method_id" required>
                        <option value=""><?= e(t('— Select Payment Provider —', '— የክፍያ አቅራቢ ይምረጡ —')) ?></option>
                        <?php foreach ($activeMethods as $m): ?>
                            <option value="<?= (int)$m['id'] ?>"
                                    data-type="<?= e($m['type']) ?>"
                                    data-account-name="<?= e($m['account_name'] ?? '') ?>"
                                    data-account-number="<?= e($m['account_number'] ?? '') ?>"
                                    data-phone="<?= e($m['phone_number'] ?? '') ?>"
                                    data-merchant="<?= e($m['merchant_number'] ?? '') ?>"
                                    data-till="<?= e($m['till_number'] ?? '') ?>"
                                    data-branch="<?= e($m['branch'] ?? '') ?>"
                                    data-instructions="<?= e($m['instructions'] ?? '') ?>"
                                    data-instructions-am="<?= e($m['instructions_am'] ?? '') ?>"
                                    data-requires-ref="<?= (int)$m['requires_reference'] ?>"
                                    data-requires-proof="<?= (int)$m['requires_screenshot'] ?>"
                                    <?= post_int('payment_method_id') === (int)$m['id'] ? 'selected' : '' ?>>
                                <?= e(current_lang() === 'am' && !empty($m['name_am']) ? $m['name_am'] : $m['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Dynamic Account Information Box -->
                <div id="method_details_box" class="pay-method-box" hidden>
                    <div class="pay-method-box-head">
                        <span aria-hidden="true">🏦</span> <span id="method_box_title"><?= e(t('Garage Receiving Account Information', 'የጋራዥ መቀበያ ሂሳብ መረጃ')) ?></span>
                    </div>
                    <div id="method_box_account" class="pay-method-account"></div>
                    <div id="method_box_name" class="muted small pay-method-name"></div>
                    <div id="method_box_instructions" class="pay-method-instructions"></div>
                </div>
            </div>

            <hr class="pay-divider">

            <!-- Step 2: Payment Transaction Information -->
            <div class="mb3">
                <h4 class="pay-section-title">
                    2. <?= e(t('Enter Transaction Information', 'የግብይት መረጃዎን ያስገቡ')) ?>
                </h4>

                <div class="grid-2">
                    <div class="field">
                        <label for="amount"><?= e(t('Amount Paid (ETB):', 'የተከፈለው መጠን (ብር):')) ?> *</label>
                        <input class="input" type="number" step="0.01" min="0.01" max="<?= e($inv['balance']) ?>"
                               id="amount" name="amount" required
                               value="<?= e(post('amount', $inv['balance'])) ?>">
                        <div class="pay-amount-buttons">
                            <button type="button" class="btn btn-ghost btn-sm pay-amount-btn" id="btn_pay_full" data-balance="<?= e((string) (float) $inv['balance']) ?>">
                                <?= e(t('Pay Full Balance', 'ሙሉውን ቀሪ ሂሳብ ክፈል')) ?> (<?= e(money($inv['balance'])) ?>)
                            </button>
                            <?php $halfBalance = round((float)$inv['balance'] / 2, 2); ?>
                            <?php if ($halfBalance > 0 && $halfBalance < (float)$inv['balance']): ?>
                            <button type="button" class="btn btn-ghost btn-sm pay-amount-btn" id="btn_pay_half" data-balance="<?= e((string) $halfBalance) ?>">
                                <?= e(t('Pay 50%', '50% ክፈል')) ?> (<?= e(money($halfBalance)) ?>)
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="field">
                        <label for="transaction_reference">
                            <span id="label_tx_ref"><?= e(t('Transaction Reference / ID:', 'የግብይት ቁጥር / ሪፈረንስ:')) ?></span>
                            <span id="ref_required_asterisk">*</span>
                        </label>
                        <input class="input" type="text" id="transaction_reference" name="transaction_reference" required
                               value="<?= e(post('transaction_reference')) ?>"
                               placeholder="<?= e(t('e.g. CBE Mobile FT26..., Telebirr 8AG..., etc.', 'ምሳሌ: የቴሌብር ወይም የሲቢኢ ግብይት ቁጥር')) ?>">
                        <span class="muted small"><?= e(t('Found in your bank confirmation SMS or transaction receipt.', 'በባንክዎ የማረጋገጫ መልእክት ወይም ደረሰኝ ላይ የሚገኝ።')) ?></span>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label for="transaction_date"><?= e(t('Transaction Date:', 'የግብይት ቀን:')) ?> *</label>
                        <input class="input" type="date" id="transaction_date" name="transaction_date" required
                               value="<?= e(post('transaction_date', date('Y-m-d'))) ?>">
                    </div>

                    <div class="field">
                        <label for="transaction_time"><?= e(t('Transaction Time (Optional):', 'የግብይት ሰዓት (አማራጭ):')) ?></label>
                        <input class="input" type="time" id="transaction_time" name="transaction_time"
                               value="<?= e(post('transaction_time', date('H:i'))) ?>">
                    </div>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label for="sender_name"><?= e(t('Sender / Payer Full Name:', 'የከፋይ ሙሉ ስም:')) ?> *</label>
                        <input class="input" type="text" id="sender_name" name="sender_name" required
                               value="<?= e(post('sender_name', $u['full_name'] ?? ($inv['customer_name'] ?? ''))) ?>"
                               placeholder="<?= e(t('Name as shown on bank / mobile account', 'በባንክ ወይም ሞባይል ሂሳብ ላይ የሚታየው ስም')) ?>">
                    </div>

                    <div class="field">
                        <label for="sender_phone"><?= e(t('Sender Phone Number:', 'የከፋይ ስልክ ቁጥር:')) ?> *</label>
                        <input class="input" type="text" id="sender_phone" name="sender_phone" required
                               value="<?= e(post('sender_phone', $u['phone'] ?? ($inv['customer_phone'] ?? ''))) ?>"
                               placeholder="e.g. 0911223344">
                    </div>
                </div>
            </div>

            <hr class="pay-divider">

            <!-- Step 3: Payment Proof Screenshot / Receipt -->
            <div class="mb3">
                <h4 class="pay-section-title">
                    3. <?= e(t('Upload Payment Proof Screenshot or Receipt', 'የደረሰኝ ስክሪንሾት ወይም ፒዲኤፍ ደረሰኝ ያያይዙ')) ?>
                </h4>

                <div class="field" id="proof_field_wrapper">
                    <label for="proof">
                        <span id="label_proof"><?= e(t('Proof File (JPG, PNG, WEBP, or PDF - Max 5MB):', 'የማረጋገጫ ፋይል (JPG, PNG, WEBP, ወይም PDF - ቢበዛ 5MB):')) ?></span>
                        <span id="proof_required_asterisk">*</span>
                    </label>

                    <!-- Drag & Drop Container -->
                    <div id="drop_zone" class="pay-dropzone">
                        <div class="pay-dropzone-icon" aria-hidden="true">📎</div>
                        <div class="pay-dropzone-title">
                            <?= e(t('Drag & drop payment receipt screenshot or PDF here, or click to browse', 'የክፍያ ማረጋገጫ ስክሪንሾት ወይም ፒዲኤፍ እዚህ ይጎትቱ ወይም ፋይል ለመምረጥ ይጫኑ')) ?>
                        </div>
                        <div class="muted small"><?= e(t('Supports: JPG, PNG, WEBP, PDF (Maximum file size: 5 MB)', 'የሚደገፉ: JPG, PNG, WEBP, PDF (ከፍተኛው መጠን: 5 MB)')) ?></div>
                        <input type="file" id="proof" name="proof" class="pay-file-input" accept="image/jpeg,image/png,image/webp,application/pdf">
                    </div>

                    <!-- Selected File Info & Live Preview -->
                    <div id="file_selected_info" class="pay-file-row" hidden>
                        <div class="pay-file-meta">
                            <span id="file_icon" class="pay-file-icon" aria-hidden="true">📄</span>
                            <div>
                                <div id="selected_file_name" class="pay-file-name"></div>
                                <div id="selected_file_size" class="muted small"></div>
                            </div>
                        </div>
                        <button type="button" id="btn_remove_file" class="btn btn-outline btn-sm pay-remove-btn">
                            ✕ <?= e(t('Remove', 'አስወግድ')) ?>
                        </button>
                    </div>

                    <!-- Image Preview Box -->
                    <div id="image_preview_box" class="pay-preview" hidden>
                        <img id="image_preview" class="pay-preview-img" src="" alt="<?= e(t('Payment proof preview', 'የክፍያ ማረጋገጫ ቅድመ-እይታ')) ?>">
                        <div class="muted small mt1"><?= e(t('Attached payment proof preview', 'የተያያዘው የክፍያ ማረጋገጫ ቅድመ-እይታ')) ?></div>
                    </div>
                </div>
            </div>

            <div class="field mb3">
                <label for="customer_notes"><?= e(t('Additional Customer Notes (Optional):', 'ተጨማሪ ማስታወሻ (አማራጭ):')) ?></label>
                <textarea class="input" id="customer_notes" name="customer_notes" rows="2"
                          placeholder="<?= e(t('Any remarks or special instructions regarding this payment...', 'ከክፍያው ጋር የተያያዘ ማንኛውም ተጨማሪ ማብራሪያ...')) ?>"><?= e(post('customer_notes')) ?></textarea>
            </div>

            <div class="pay-actions">
                <button class="btn btn-primary pay-submit-btn" type="submit">
                    ✓ <?= e(t('Submit Payment for Verification', 'ክፍያውን ለማረጋገጫ ላክ')) ?>
                </button>
                <a href="<?= e(url('customer.php#invoices')) ?>" class="btn btn-ghost">
                    <?= e(t('Cancel & Return', 'ሰርዝ እና ተመለስ')) ?>
                </a>
            </div>
        </form>
    </div>
</div>

<script src="<?= e(asset('js/payments.js')) ?>"></script>

<?php endif; ?>

<?php ui_footer(); ?>
