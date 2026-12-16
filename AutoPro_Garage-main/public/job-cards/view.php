<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
require_once APP_ROOT . '/app/views/layout.php';
$user = require_login();
require_permission('jobs.view_all', 'jobs.view_assigned');

$id = get_int('id');
$j = JobService::find($id);
if (!$j) { abort(404, 'Job card not found.'); }
if (!JobService::canAccess($j, $user)) { deny('jobs.view_all (object access)', 'job_cards', $id); }

$updates = Database::all('SELECT ju.*, u.full_name AS author FROM job_updates ju LEFT JOIN users u ON u.id = ju.user_id WHERE ju.job_id = ? ORDER BY ju.id DESC', [$id]);
$parts = Database::all('SELECT jp.*, sp.name, sp.sku, u.full_name AS issued_by_name FROM job_parts jp JOIN spare_parts sp ON sp.id = jp.part_id LEFT JOIN users u ON u.id = jp.issued_by WHERE jp.job_id = ? ORDER BY jp.id', [$id]);
$requests = Database::all('SELECT pr.*, sp.name, sp.sku, sp.quantity AS in_stock, u.full_name AS requester FROM part_requests pr JOIN spare_parts sp ON sp.id = pr.part_id LEFT JOIN users u ON u.id = pr.requested_by WHERE pr.job_id = ? ORDER BY pr.id DESC', [$id]);
$jobServices = CatalogService::forJob($id);
$catalogServices = CatalogService::all(true);

$isOpen = in_array($j['status'], JobService::OPEN, true);
$canProgress = can('jobs.progress') && JobService::canAccess($j, $user);
$targets = array_values(array_filter(JobService::TRANSITIONS[$j['status']] ?? [], function ($t) use ($j, $user) {
    return JobService::canChangeStatus($j, $user, $t);
}));
$partsTotal = 0; foreach ($parts as $p) { if (!$p['returned']) { $partsTotal += to_cents($p['unit_price']) * (int) $p['quantity']; } }
$stockParts = ($canProgress && can('jobs.request_parts') && $isOpen) ? Database::all('SELECT id, sku, name, quantity, unit FROM spare_parts WHERE is_active = 1 ORDER BY name LIMIT 2000') : [];
$mechanics = can('jobs.assign') && $isOpen ? Database::all('SELECT id, full_name, availability FROM mechanics WHERE is_active = 1 ORDER BY full_name') : [];
$act = url('job-cards/action.php');

$canViewClaimTicket = can('jobs.release_vehicle') || can('jobs.create');
$actions = '<button class="btn btn-ghost no-print" type="button" data-print>' . e(t('🖨 Print Job Card', '🖨 Print Job Card')) . '</button>';
if ($canViewClaimTicket && !empty($j['claim_ticket_number'])) {
    $actions .= '<a class="btn btn-ghost" href="' . e(url('job-cards/claim-ticket.php?id=' . $id)) . '" target="_blank">' . e(t('🎫 Claim Ticket', '🎫 Claim Ticket')) . '</a>';
}
if (can('jobs.edit') && ($isOpen || $j['status'] === 'Completed')) { $actions .= '<a class="btn btn-ghost" href="' . e(url('job-cards/form.php?id=' . $id)) . '">' . e(t('Edit Details', 'Edit Details')) . '</a>'; }
if ($j['invoice_id'] && can('invoices.view')) { $actions .= '<a class="btn btn-ghost" href="' . e(url('invoices/view.php?id=' . $j['invoice_id'])) . '">' . e(t('View Invoice', 'View Invoice')) . '</a>'; }
elseif (!$j['invoice_id'] && in_array($j['status'], ['Completed', 'Delivered'], true) && can('invoices.create')) { $actions .= post_button(url('invoices/create.php'), ['job_id' => $id], t('Generate Invoice', 'Generate Invoice'), 'btn btn-primary'); }

ui_header($j['job_number'], 'jobs', ['styles' => ['job-cards']]);
page_header($j['job_number'], $j['customer_name'] . ' · ' . $j['plate_number'] . (($canViewClaimTicket && $j['claim_ticket_number']) ? ' · Ticket: ' . $j['claim_ticket_number'] : ''), $actions);
?>

<!-- ==================== OPERATIONAL WORKFLOW PROGRESS BAR ==================== -->
<?php
$stage = $j['workflow_stage'] ?? 'assigned';
$stages = [
    'assigned'          => '1. Mechanic Assigned',
    'work_completed'    => '2. Work Completed',
    'pending_finance'   => '3. Finance Review',
    'finance_cleared'   => '4. Finance Cleared',
    'customer_notified' => '5. Customer Notified',
    'vehicle_released'  => '6. Vehicle Handover',
    'delivered'         => '7. Delivered',
];
$stageKeys = array_keys($stages);
$currentStageIdx = array_search($stage, $stageKeys, true);
if ($currentStageIdx === false) { $currentStageIdx = 0; }
if ($j['status'] === 'Delivered') { $currentStageIdx = 6; }
?>
<div class="card jv-wf-card">
  <div class="card-head jv-wf-head">
    <h3 class="jv-wf-title">
      <?= e(t('Workshop Workflow Lifecycle', 'Workshop Workflow Lifecycle')) ?> &bull; <span class="jv-wf-stage-name"><?= e(t($stages[$stage] ?? ucfirst($stage), $stages[$stage] ?? ucfirst($stage))) ?></span>
    </h3>
    <div>
      <?php if ($canViewClaimTicket && !empty($j['claim_ticket_number'])): ?>
        <span class="badge jv-ticket-badge">
          🎫 <?= e(t('Claim Ticket', 'Ticket')) ?>: <?= e($j['claim_ticket_number']) ?>
        </span>
      <?php endif; ?>
    </div>
  </div>
  <div class="jv-stages">
    <?php foreach ($stages as $sk => $sLabel): 
      $idx = array_search($sk, $stageKeys, true);
      $isActive = ($idx === $currentStageIdx);
      $isDone = ($idx < $currentStageIdx);
      $stageClass = $isActive ? 'jv-stage-active' : ($isDone ? 'jv-stage-done' : 'jv-stage-pending');
    ?>
      <div class="jv-stage <?= $stageClass ?>">
        <?= $isDone ? '✓ ' : '' ?><?= e(t($sLabel, $sLabel)) ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ==================== WORKFLOW CONTEXTUAL ACTION BANNERS ==================== -->
<?php if ($isOpen && can('jobs.progress') && (can('jobs.view_all') || (!empty($user['mechanic_id']) && (int) $user['mechanic_id'] === (int) $j['mechanic_id']))): ?>
  <div class="card jv-banner jv-banner-success">
    <div class="jv-banner-row">
      <div>
        <strong class="jv-banner-title jv-text-green">🔧 Step 6: Mechanic Repair Completion</strong>
        <p class="muted small jv-banner-desc">All repairs, diagnostic notes, labor hours, and parts recorded? Mark completed to automatically notify reception via SMS.</p>
      </div>
      <div>
        <?= post_button($act, ['do' => 'complete_work', 'id' => $id], t('✓ Complete Work & Notify Reception', '✓ Complete Work & Notify Reception'), 'btn btn-success', t('Confirm all work is complete and dispatch SMS notification to Reception?', 'Confirm all work is complete and dispatch SMS notification to Reception?')) ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($stage === 'work_completed' && can('jobs.edit')): ?>
  <div class="card jv-banner jv-banner-warning">
    <div class="jv-banner-row">
      <div>
        <strong class="jv-banner-title jv-text-amber">📋 Step 7: Receptionist Review &bull; Work Finished by Technician</strong>
        <p class="muted small jv-banner-desc">Technician finished repairs on <?= e(fmt_datetime($j['work_completed_at'])) ?>. Forward this job to Finance for invoice &amp; payment clearance.</p>
      </div>
      <div>
        <?= post_button($act, ['do' => 'send_to_finance', 'id' => $id], t('→ Send to Finance for Billing Clearance', '→ Send to Finance for Billing Clearance'), 'btn btn-warning', t('Forward completed job to Finance Manager?', 'Forward completed job to Finance Manager?')) ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($stage === 'pending_finance' && can('jobs.finance_clear')): ?>
  <div class="card jv-banner jv-banner-info">
    <div class="jv-banner-row">
      <div>
        <strong class="jv-banner-title jv-text-blue">💰 Step 8: Finance Manager Clearance Review</strong>
        <p class="muted small jv-banner-desc">Review parts charge (<?= money(from_cents($partsTotal)) ?>), labor (<?= money($j['labor_cost']) ?>), VAT, and payment status before returning to reception.</p>
      </div>
      <div>
        <?= post_button($act, ['do' => 'finance_clearance', 'id' => $id], t('✓ Verify & Issue Financial Clearance', '✓ Verify & Issue Financial Clearance'), 'btn btn-primary', t('Issue financial clearance and notify reception via SMS?', 'Issue financial clearance and notify reception via SMS?')) ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($stage === 'finance_cleared' && can('jobs.release_vehicle')): ?>
  <div class="card jv-banner jv-banner-success">
    <div class="jv-banner-row">
      <div>
        <strong class="jv-banner-title jv-text-green">📱 Step 9: Financial Review Complete &bull; Contact Customer</strong>
        <p class="muted small jv-banner-desc">
          Status: <span class="badge <?= $j['finance_status'] === 'Cleared' ? 'badge-success' : 'badge-warning' ?>"><?= e($j['finance_status']) ?></span> &bull;
          Outstanding Balance: <strong><?= money((string) $j['finance_balance']) ?></strong>.
          Dispatch SMS or call customer to collect vehicle.
        </p>
      </div>
      <div>
        <?= post_button($act, ['do' => 'notify_customer_pickup', 'id' => $id], t('📱 Send Vehicle Ready SMS to Customer', '📱 Send Vehicle Ready SMS to Customer'), 'btn btn-primary') ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (can('jobs.release_vehicle') && in_array($stage, ['finance_cleared', 'customer_notified'], true)): ?>
  <div class="card jv-banner jv-banner-release">
    <div class="card-head">
      <h3>🔑 Steps 10 &amp; 11: Customer Arrival &bull; Claim Ticket Verification</h3>
    </div>
    <div class="jv-section-pad">
      <?php 
        $finBal = (float) ($j['finance_balance'] ?? 0);
        $isFinPaid = ($finBal <= 0.01 && $j['finance_status'] === 'Cleared');
      ?>
      <?php if (!$isFinPaid): ?>
        <div class="callout jv-callout jv-callout-danger">
          <strong>⚠️ <?= e(t('UNPAID BALANCE DETECTED', 'UNPAID BALANCE DETECTED')) ?> (<?= money((string) $finBal) ?>):</strong><br>
          <?= e(t('Customer must settle payment with the Finance Manager / Cashier before vehicle release.', 'Customer must settle payment with the Finance Manager / Cashier before vehicle release.')) ?>
          <?php if ($j['invoice_id']): ?>
            <a class="btn btn-danger btn-sm jv-callout-btn" href="<?= e(url('invoices/view.php?id=' . $j['invoice_id'])) ?>"><?= e(t('Process Payment in Finance', 'Process Payment in Finance')) ?></a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="callout jv-callout jv-callout-success">
          <strong><?= e(t('FINANCIAL STATUS: FULLY SETTLED.', '✓ FINANCIAL STATUS: FULLY SETTLED.')) ?></strong> <?= e(t('All payments cleared. Verify customer\'s Claim Ticket to release vehicle.', 'All payments cleared. Verify customer\'s Claim Ticket to release vehicle.')) ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= e($act) ?>" class="inline-form jv-release-form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="release_vehicle">
        <input type="hidden" name="id" value="<?= $id ?>">
        <label for="claim_ticket_input" class="jv-release-label"><?= e(t('Customer Claim Ticket #:', 'Customer Claim Ticket #:')) ?></label>
        <input type="text" id="claim_ticket_input" name="claim_ticket" class="input jv-release-input" placeholder="e.g. TKT-..." value="" autocomplete="off" required>
        <button class="btn btn-success" type="submit" <?= !$isFinPaid ? 'title="' . e(t('Payment required before release', 'Payment required before release')) . '"' : '' ?>>
          <?= e(t('🔑 Verify Ticket & Release Vehicle', '🔑 Verify Ticket & Release Vehicle')) ?>
        </button>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php if ($stage === 'vehicle_released' && can('jobs.manager_deliver')): ?>
  <div class="card jv-banner jv-banner-purple">
    <div class="jv-banner-row">
      <div>
        <strong class="jv-banner-title jv-text-purple">🏁 Steps 12 &amp; 13: Workshop Manager Final Delivery Sign-off</strong>
        <p class="muted small jv-banner-desc">Customer has collected vehicle on <?= e(fmt_datetime($j['vehicle_released_at'])) ?> with verified Claim Ticket. Sign off to mark Delivered and dispatch thank-you SMS.</p>
      </div>
      <div>
        <?= post_button($act, ['do' => 'manager_deliver', 'id' => $id], t('🏁 Sign Off & Mark Delivered', '🏁 Sign Off & Mark Delivered'), 'btn btn-primary', t('Finalize delivery sign-off for this vehicle?', 'Finalize delivery sign-off for this vehicle?')) ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-head">
    <div class="job-status-row">
      <span class="muted">Workflow Status:</span> <?= badge($j['status']) ?>
      <?php foreach ($targets as $t): ?>
        <?= post_button($act, ['do' => 'status', 'id' => $id, 'status' => $t], '→ ' . $t, $t === 'Cancelled' ? 'btn btn-danger btn-sm' : 'btn btn-primary btn-sm', in_array($t, ['Cancelled', 'Delivered'], true) ? "Change status to \"$t\"?" . ($t === 'Cancelled' ? ' Issued parts will be returned to stock.' : '') : '') ?>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><h3>Job Information</h3></div>
    <dl class="kv">
      <dt>Work Order #</dt><dd><code><?= e($j['job_number']) ?></code></dd>
      <dt>Date Received</dt><dd><?= e(fmt_date($j['date_received'])) ?></dd>
      <dt>Estimated Delivery</dt><dd><?= e(fmt_date($j['estimated_completion'])) ?></dd>
      <dt>Actual Delivery</dt><dd><?= e(fmt_date($j['actual_completion'])) ?></dd>
      <dt>Assigned Mechanic</dt><dd><strong><?= e($j['mechanic_name'] ?: 'Unassigned') ?></strong></dd>
      <dt>Odometer In</dt><dd><?= $j['mileage_in'] !== null ? e(number_format((int) $j['mileage_in'])) . ' km' : '—' ?></dd>
      <?php if (isset($j['priority']) && $j['priority'] !== ''): ?><dt>Priority</dt><dd><?= badge($j['priority']) ?></dd><?php endif; ?>
      <dt>Service Writer</dt><dd><?= e($j['created_by_name'] ?: '—') ?></dd>
      <dt>Labor Total</dt><dd class="font-mono"><strong><?= e(money($j['labor_cost'])) ?></strong></dd>
    </dl>
  </div>

  <div class="card">
    <div class="card-head"><h3>Customer &amp; Vehicle</h3></div>
    <dl class="kv">
      <dt>Customer</dt><dd><?= can('customers.view') ? '<a href="' . e(url('customers/view.php?id=' . $j['customer_id'])) . '"><strong>' . e($j['customer_name']) . '</strong></a>' : e($j['customer_name']) ?></dd>
      <?php if (can('customers.view')): ?><dt>Contact Phone</dt><dd><?= e($j['customer_phone']) ?></dd><?php endif; ?>
      <dt>Vehicle</dt><dd><strong><?= e($j['make'] . ' ' . $j['model'] . ($j['vehicle_year'] ? ' (' . $j['vehicle_year'] . ')' : '')) ?></strong></dd>
      <dt>Plate Number</dt><dd><?= can('vehicles.view') ? '<a href="' . e(url('vehicles/view.php?id=' . $j['vehicle_id'])) . '"><code>' . e($j['plate_number']) . '</code></a>' : e($j['plate_number']) ?></dd>
      <dt>VIN Number</dt><dd class="font-mono"><?= e($j['vin'] ?: '—') ?></dd>
      <dt>Color / Fuel</dt><dd><?= e(($j['color'] ?: '—') . ' · ' . $j['fuel_type']) ?></dd>
    </dl>
  </div>
</div>

<!-- Services Checklist -->
<div class="card">
  <div class="card-head">
    <h3>Service Checklist &amp; Tasks (<?= count($jobServices) ?>)</h3>
  </div>
  <div class="table-wrap">
    <table class="table stack">
      <thead>
        <tr>
          <th>Service Name</th>
          <th>Category</th>
          <th>Technician</th>
          <th class="num">Standard Price</th>
          <th>Status</th>
          <?php if ($canProgress && $isOpen): ?><th>Update Status</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($jobServices)): ?>
          <tr><td colspan="<?= ($canProgress && $isOpen) ? 6 : 5 ?>" class="empty">No catalog services attached to this work order yet.</td></tr>
        <?php else: foreach ($jobServices as $js): ?>
          <tr>
            <td>
              <strong><?= e($js['service_name']) ?></strong>
              <?php if (!empty($js['notes'])): ?><br><small class="muted"><?= e($js['notes']) ?></small><?php endif; ?>
            </td>
            <td><span class="badge"><?= e($js['category'] ?: 'General Repair') ?></span></td>
            <td><?= e($js['mechanic_name'] ?: 'Job Technician') ?></td>
            <td class="num font-mono"><?= money($js['price']) ?></td>
            <td><?= badge($js['status']) ?></td>
            <?php if ($canProgress && $isOpen): ?>
              <td>
                <form method="post" action="<?= e($act) ?>" class="inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="do" value="service_status">
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <input type="hidden" name="job_service_id" value="<?= $js['id'] ?>">
                  <select name="service_status" class="input input-compact" data-autosubmit>
                    <?php foreach (['Pending', 'In Progress', 'Completed', 'Cancelled'] as $stOpt): ?>
                      <option value="<?= e($stOpt) ?>"<?= $js['status'] === $stOpt ? ' selected' : '' ?>><?= e($stOpt) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($canProgress && $isOpen && $catalogServices): ?>
    <div class="subsection">
      <h4>+ Attach Service from Catalog</h4>
      <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="attach_service">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="form-grid">
          <div>
            <?php 
              $sOpts = ['' => '— Choose service —'];
              foreach ($catalogServices as $cs) {
                  $sOpts[$cs['id']] = $cs['name'] . ' (' . money($cs['standard_price']) . ')';
              }
              form_select('service_id', 'Service Catalog Item', $sOpts, '', [], ['required' => true]);
            ?>
          </div>
          <div>
            <?php 
              $mOpts = ['' => '— Default job mechanic —'];
              foreach ($mechanics as $m) {
                  $mOpts[$m['id']] = $m['full_name'];
              }
              form_select('service_mechanic_id', 'Assign Technician (optional)', $mOpts, '');
            ?>
          </div>
          <div class="full">
            <?php form_input('service_notes', 'Task Notes (optional)', '', [], ['placeholder' => 'Specific inspection points or notes for this service...']); ?>
          </div>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">Attach Service</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-head"><h3>Inspection, Problem &amp; Diagnosis</h3></div>
  <dl class="kv">
    <dt>Customer Problem</dt><dd class="pre-wrap"><?= e($j['reported_problem']) ?></dd>
    <dt>Check-in Condition</dt><dd class="pre-wrap"><?= e($j['initial_condition'] ?: '—') ?></dd>
    <dt>Technical Diagnosis</dt><dd class="pre-wrap"><?= e($j['diagnosis'] ?: '—') ?></dd>
    <dt>Required Repairs</dt><dd class="pre-wrap"><?= e($j['required_repairs'] ?: '—') ?></dd>
  </dl>
  <?php if ($canProgress && $isOpen): ?>
    <hr class="section-divider">
    <h4>Update Technical Diagnosis</h4>
    <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="diagnosis">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="form-grid">
        <?php 
          form_textarea('diagnosis', 'Technician Diagnosis', $j['diagnosis'] ?? '', [], ['maxlength' => 2000]);
          form_textarea('required_repairs', 'Required Repairs & Action Plan', $j['required_repairs'] ?? '', [], ['maxlength' => 2000]);
        ?>
      </div>
      <button class="btn btn-primary btn-sm" type="submit">Save Diagnosis</button>
    </form>
    <hr class="section-divider">
    <h4><?= e(t('Send Inspection & Required Parts to Manager & Reception', 'Send Inspection & Required Parts to Manager & Reception')) ?></h4>
    <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="send_inspection_parts">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="form-grid">
        <?php
          form_textarea('diagnosis', 'Vehicle Fault / Diagnosis', $j['diagnosis'] ?? '', [], ['maxlength' => 2000, 'placeholder' => 'Describe vehicle fault found during inspection...']);
          form_textarea('required_repairs', 'Required Repairs & Action Plan', $j['required_repairs'] ?? '', [], ['maxlength' => 2000]);
          if ($stockParts) {
              $partOpts = ['' => '— Optional: Select Spare Part from Inventory —'];
              foreach ($stockParts as $sp) {
                  $partOpts[$sp['id']] = $sp['name'] . ' (' . $sp['sku'] . ') · Stock: ' . $sp['quantity'];
              }
              form_select('part_id', 'Required Spare Part (Optional)', $partOpts, '', [], []);
              form_input('quantity', 'Quantity', '1', [], ['type' => 'number', 'min' => 1, 'max' => 1000]);
          }
          form_input('parts_note', 'Other Required Parts / Notes (Manager & Reception)', '', [], ['maxlength' => 500, 'placeholder' => 'e.g. Front brake pads x1, Engine oil 5W-30...']);
        ?>
      </div>
      <button class="btn btn-primary btn-sm" type="submit">📤 <?= e(t('Send Inspection & Parts to Manager & Reception', 'Send Inspection & Parts to Manager & Reception')) ?></button>
    </form>
  <?php endif; ?>
</div>

<?php if ($canProgress && $isOpen): ?>
<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><h3>Add Repair Note</h3></div>
    <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="note">
      <input type="hidden" name="id" value="<?= $id ?>">
      <?php form_textarea('note', 'Progress Note', '', [], ['required' => true, 'maxlength' => 2000, 'placeholder' => 'Document findings, repair stages, or customer updates...']); ?>
      <button class="btn btn-primary btn-sm" type="submit">Add Note</button>
    </form>
  </div>

  <div class="card">
    <div class="card-head"><h3>Record Labor Hours</h3></div>
    <p class="muted small">Billed at <?= e(money(Setting::get('labor_hourly_rate'))) ?> per hour and added to the work order labor charge.</p>
    <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="do" value="labor">
      <input type="hidden" name="id" value="<?= $id ?>">
      <?php 
        form_input('hours', 'Hours Worked', '', [], ['type' => 'number', 'step' => '0.25', 'min' => '0.25', 'max' => '24', 'required' => true, 'placeholder' => 'e.g. 1.5']);
        form_input('note', 'Description of Work Done', '', [], ['maxlength' => 255, 'placeholder' => 'e.g. Replaced front calipers and bled brakes']);
      ?>
      <button class="btn btn-primary btn-sm" type="submit">Record Labor</button>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="grid grid-2-1">
  <div class="card">
    <div class="card-head">
      <h3><?= e(t('Spare Parts Issued', 'Spare Parts Issued')) ?></h3>
      <?php if (can('inventory.issue') && $isOpen): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('inventory/issue.php?job_id=' . $id)) ?>"><?= e(t('+ Issue parts', '+ Issue parts')) ?></a>
      <?php endif; ?>
    </div>
    <div class="table-wrap">
      <table class="table stack">
        <thead>
          <tr>
            <th><?= e(t('Part', 'Part')) ?></th>
          <?php $showPartPrices = can_any('invoices.view', 'inventory.manage', 'inventory.issue', 'reports.financial'); ?>
            <th class="num"><?= e(t('Qty', 'Qty')) ?></th>
            <?php if ($showPartPrices): ?>
            <th class="num"><?= e(t('Unit Price', 'Unit Price')) ?></th>
            <th class="num"><?= e(t('Line Total', 'Line Total')) ?></th>
            <?php endif; ?>
            <th><?= e(t('Issued Time', 'Issued Time')) ?></th>
            <?php if (can('inventory.issue') && $isOpen): ?><th></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($parts as $p): ?>
            <tr>
              <td>
                <strong><?= e($p['name']) ?></strong> <span class="muted small"><code><?= e($p['sku']) ?></code></span>
                <?= $p['returned'] ? badge(t('Returned', 'Returned'), 'badge-cancelled') : '' ?>
              </td>
              <td class="num"><?= (int) $p['quantity'] ?></td>
              <?php if ($showPartPrices): ?>
              <td class="num font-mono"><?= money($p['unit_price'], false) ?></td>
              <td class="num font-mono"><strong><?= money(from_cents(to_cents($p['unit_price']) * (int) $p['quantity']), false) ?></strong></td>
              <?php endif; ?>
              <td class="small"><?= fmt_datetime($p['issued_at']) ?><br><span class="muted"><?= e($p['issued_by_name'] ?: '') ?></span></td>
              <?php if (can('inventory.issue') && $isOpen): ?>
                <td class="nowrap">
                  <?php if (!$p['returned']): ?>
                    <?= post_button($act, ['do' => 'return_part', 'id' => $id, 'job_part_id' => $p['id']], t('Remove / Return', 'Remove / Return'), 'btn btn-ghost btn-sm', t('Remove this part from the job and return stock to warehouse?', 'Remove this part from the job and return stock to warehouse?')) ?>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <?php if (!$parts): ?>
            <tr><td colspan="<?= ($showPartPrices ? 5 : 3) + ((can('inventory.issue') && $isOpen) ? 1 : 0) ?>" class="empty"><?= e(t('No spare parts issued to this job yet.', 'No spare parts issued to this job yet.')) ?></td></tr>
          <?php endif; ?>
        </tbody>
        <?php if ($parts): ?>
          <tfoot>
            <tr>
              <td colspan="3"><strong><?= e(t('Total Parts Charge', 'Total Parts Charge')) ?></strong></td>
              <td class="num font-mono"><strong><?= money(from_cents($partsTotal)) ?></strong></td>
              <td colspan="<?= (can('inventory.issue') && $isOpen) ? 2 : 1 ?>"></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>

    <h4 class="subsection-tight"><?= e(t('Technician Part Requests', 'Technician Part Requests')) ?></h4>
    <?php if ($requests): ?>
      <div class="table-wrap">
        <table class="table stack">
          <thead>
            <tr><th><?= e(t('Part', 'Part')) ?></th><th class="num"><?= e(t('Qty', 'Qty')) ?></th><th><?= e(t('Requested By', 'Requested By')) ?></th><th><?= e(t('Status', 'Status')) ?></th><?php if (can('inventory.issue') && $isOpen): ?><th></th><?php endif; ?></tr>
          </thead>
          <tbody>
            <?php foreach ($requests as $r): ?>
              <tr>
                <td><strong><?= e($r['name']) ?></strong> <span class="muted small"><code><?= e($r['sku']) ?></code></span><?php if ($r['note']): ?><br><small class="muted"><?= e($r['note']) ?></small><?php endif; ?></td>
                <td class="num"><?= (int) $r['quantity'] ?></td>
                <td class="small"><?= e($r['requester'] ?: '—') ?><br><small class="muted"><?= fmt_datetime($r['created_at']) ?></small></td>
                <td><?= badge(t(ucfirst($r['status']), ucfirst($r['status']))) ?></td>
                <?php if (can('inventory.issue') && $isOpen): ?>
                  <td class="nowrap">
                    <?php if ($r['status'] === 'pending'): ?>
                      <?= post_button($act, ['do' => 'approve_part_request', 'id' => $id, 'request_id' => $r['id']], t('Approve', 'Approve'), 'btn btn-primary btn-sm') ?>
                      <?= post_button($act, ['do' => 'reject_part_request', 'id' => $id, 'request_id' => $r['id']], t('Remove / Reject', 'Remove / Reject'), 'btn btn-ghost btn-sm', t('Reject this request?', 'Reject this request?')) ?>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p class="muted small"><?= e(t('No pending or historical part requests.', 'No pending or historical part requests.')) ?></p>
    <?php endif; ?>

    <?php if ($stockParts): ?>
      <div class="subsection">
        <h4><?= e(t('Request Parts from Stock', 'Request Parts from Stock')) ?></h4>
        <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="request_part">
          <input type="hidden" name="id" value="<?= $id ?>">
          <div class="form-grid">
            <?php 
              $po = ['' => t('— Select part from warehouse —', '— Select part from warehouse —')];
              foreach ($stockParts as $sp) {
                  $po[$sp['id']] = $sp['name'] . ' (' . $sp['sku'] . ') — ' . $sp['quantity'] . ' ' . $sp['unit'] . ' ' . t('available', 'available');
              }
              form_select('part_id', t('Select Part', 'Select Part'), $po, '', [], ['required' => true]);
              form_input('quantity', t('Quantity', 'Quantity'), '1', [], ['type' => 'number', 'min' => 1, 'max' => 1000, 'required' => true]);
            ?>
            <div class="full">
              <?php form_input('note', t('Note for Inventory Manager', 'Note for Inventory Manager'), '', [], ['maxlength' => 255, 'placeholder' => t('e.g. Needed for front axle overhaul', 'e.g. Needed for front axle overhaul')]); ?>
            </div>
          </div>
          <button class="btn btn-primary btn-sm" type="submit"><?= e(t('Submit Part Request', 'Submit Part Request')) ?></button>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <div>
    <?php if ($mechanics): ?>
      <div class="card">
        <div class="card-head"><h3>Assign Mechanic</h3></div>
        <form method="post" action="<?= e($act) ?>" data-validate autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="assign">
          <input type="hidden" name="id" value="<?= $id ?>">
          <?php 
            $mo = ['' => '— Unassigned —'];
            foreach ($mechanics as $m) {
                $mo[$m['id']] = $m['full_name'] . ' (' . str_replace('_', ' ', $m['availability']) . ')';
            }
            form_select('mechanic_id', 'Technician', $mo, $j['mechanic_id'] ?? '');
          ?>
          <button class="btn btn-primary btn-sm" type="submit">Save Assignment</button>
        </form>
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-head"><h3>Progress &amp; Activity Timeline</h3></div>
      <ul class="feed">
        <?php foreach ($updates as $u): ?>
          <li>
            <span class="dot"></span>
            <div>
              <strong><?= $u['update_type'] === 'status' && $u['new_status'] ? e(($u['old_status'] ? $u['old_status'] . ' → ' : '') . $u['new_status']) : e(ucfirst($u['update_type'])) ?></strong>
              <?php if ($u['hours']): ?>
                <span class="badge"><?= e($u['hours']) ?> hrs · <?= money($u['amount']) ?></span>
              <?php endif; ?>
              <?php if ($u['note']): ?>
                <div class="pre-wrap job-update-note"><?= e($u['note']) ?></div>
              <?php endif; ?>
              <div class="muted small"><?= e($u['author'] ?: 'System') ?> · <?= fmt_datetime($u['created_at']) ?></div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<?php ui_footer();
