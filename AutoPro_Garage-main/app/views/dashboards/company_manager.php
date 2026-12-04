<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — COMPANY MANAGER EXECUTIVE DASHBOARD
 * Combines Garage Operations, Inventory Control, and Executive Performance & Finance.
 * Strictly enforces server-side report permissions and never exposes system settings, RBAC, or receiving accounts.
 */

$today = new DateTimeImmutable('today');
$range = DashboardAnalyticsService::range($_GET, $today);
$currency = DashboardAnalyticsService::currency();
$rangeStartSql = $range['startSql'];
$rangeEndExclusiveSql = $range['endExclusive'];
$rangeLabel = $range['label'];

$canFinancial = can('reports.financial');
$canInventory = can('reports.inventory') || can('inventory.view');
$canPerformance = can('reports.performance');
$canExpenses = can('expenses.view');

// 1. Consolidated Garage Operations KPIs (single query)
$jobOps = Database::one(
    "SELECT
        SUM(CASE WHEN status IN ('Pending','Diagnosing','Waiting for Parts','In Progress') THEN 1 ELSE 0 END) AS active_jobs,
        SUM(CASE WHEN status IN ('Pending','Diagnosing','In Progress') THEN 1 ELSE 0 END) AS awaiting_repair,
        SUM(CASE WHEN status = 'Completed' AND id NOT IN (SELECT job_card_id FROM invoices) THEN 1 ELSE 0 END) AS completed_awaiting_invoice,
        SUM(CASE WHEN workflow_stage = 'pending_finance' OR (status = 'Completed' AND finance_status <> 'Cleared') THEN 1 ELSE 0 END) AS awaiting_finance,
        SUM(CASE WHEN status = 'Delivered' THEN 1 ELSE 0 END) AS delivered_jobs,
        SUM(CASE WHEN status IN ('Completed','Delivered') THEN 1 ELSE 0 END) AS completed_total,
        SUM(CASE WHEN status <> 'Cancelled' THEN 1 ELSE 0 END) AS eligible_total
     FROM job_cards"
) ?: [];

$aptOps = Database::one(
    "SELECT
        SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS pending_appts,
        SUM(CASE WHEN workflow_stage = 'pending_manager' AND status <> 'cancelled' THEN 1 ELSE 0 END) AS escalated_appts
     FROM appointments"
) ?: [];

$quotOps = ['awaiting_quote' => 0, 'pending_discounts' => 0];
try {
    $quotOps = Database::one(
        "SELECT
            SUM(CASE WHEN status IN ('draft','pending_discount','sent') THEN 1 ELSE 0 END) AS awaiting_quote,
            SUM(CASE WHEN discount_status = 'pending' THEN 1 ELSE 0 END) AS pending_discounts
         FROM quotations"
    ) ?: $quotOps;
} catch (Throwable $e) {}

$pendingExpenseCount = 0;
if ($canExpenses) {
    try {
        $pendingExpenseCount = (int) Database::value("SELECT COUNT(*) FROM expenses WHERE approval_status = 'pending'");
    } catch (Throwable $e) {}
}

// 2. Inventory Control KPIs (single query)
$invSummary = $canInventory ? DashboardAnalyticsService::inventorySummary() : ['items' => 0, 'available' => 0, 'low' => 0, 'out' => 0, 'value' => 0.0];
$issuedPartsCount = $canInventory ? (int) Database::value(
    "SELECT COALESCE(SUM(quantity), 0) FROM inventory_transactions WHERE txn_type = 'issue' AND created_at >= ? AND created_at < ?",
    [$rangeStartSql, $rangeEndExclusiveSql]
) : 0;
$supplierCount = can('suppliers.view') ? (int) Database::value("SELECT COUNT(*) FROM suppliers WHERE is_active = 1") : 0;

$criticalStock = $canInventory ? Database::all(
    "SELECT id, sku, name, category, unit, quantity, reorder_level, supplier
     FROM spare_parts
     WHERE is_active = 1 AND quantity <= reorder_level
     ORDER BY quantity ASC, name ASC
     LIMIT 8"
) : [];

$pendingPartRequests = can('inventory.issue') ? Database::all(
    "SELECT pr.id, pr.job_id, pr.part_id, pr.quantity, pr.note, pr.created_at,
            sp.name AS part_name, sp.sku, sp.quantity AS in_stock, sp.unit,
            j.job_number, v.plate_number, u.full_name AS requester_name
     FROM part_requests pr
     JOIN spare_parts sp ON sp.id = pr.part_id
     JOIN job_cards j ON j.id = pr.job_id
     JOIN vehicles v ON v.id = j.vehicle_id
     LEFT JOIN users u ON u.id = pr.requested_by
     WHERE pr.status = 'pending'
     ORDER BY pr.id ASC
     LIMIT 15"
) : [];

$recentMovements = $canInventory ? Database::all(
    "SELECT it.txn_type, it.quantity, it.balance_after, it.reference, it.created_at,
            sp.sku, sp.name AS part_name, sp.unit, u.full_name AS operator_name
     FROM inventory_transactions it
     JOIN spare_parts sp ON sp.id = it.part_id
     LEFT JOIN users u ON u.id = it.created_by
     ORDER BY it.id DESC
     LIMIT 8"
) : [];

// 3. Escalated Appointments & Pending Discount Approvals
$escalatedAppointments = can('appointments.manager_approve') ? Database::all(
    "SELECT a.id, a.appointment_number, a.appointment_date, a.appointment_time, a.manager_notes,
            c.full_name AS customer_name, v.plate_number, v.make, v.model, s.name AS service_name
     FROM appointments a
     JOIN customers c ON c.id = a.customer_id
     JOIN vehicles v ON v.id = a.vehicle_id
     LEFT JOIN services s ON s.id = a.service_id
     WHERE a.workflow_stage = 'pending_manager' AND a.status <> 'cancelled'
     ORDER BY a.appointment_date ASC, a.appointment_time ASC
     LIMIT 10"
) : [];

$pendingDiscounts = [];
if (can('quotations.approve_discount')) {
    try {
        $pendingDiscounts = Database::all(
            "SELECT q.id, q.quotation_number, q.job_id, q.subtotal, q.discount_requested, q.discount_reason,
                    j.job_number, c.full_name AS customer_name, u.full_name AS requester_name
             FROM quotations q
             JOIN job_cards j ON j.id = q.job_id
             JOIN customers c ON c.id = q.customer_id
             LEFT JOIN users u ON u.id = q.discount_requested_by
             WHERE q.discount_status = 'pending'
             ORDER BY q.id ASC
             LIMIT 10"
        );
    } catch (Throwable $e) {}
}

$pendingExpenses = [];
if (can('expenses.approve')) {
    try {
        $pendingExpenses = Database::all(
            "SELECT e.id, e.category, e.description, e.amount, e.expense_date, u.full_name AS recorded_by_name
             FROM expenses e
             LEFT JOIN users u ON u.id = e.recorded_by
             WHERE e.approval_status = 'pending'
             ORDER BY e.id ASC
             LIMIT 10"
        );
    } catch (Throwable $e) {}
}

// 4. Financial & Performance Summaries
$revenue = $canFinancial ? DashboardAnalyticsService::revenueTotals($rangeStartSql, $rangeEndExclusiveSql) : ['total' => 0.0, 'received' => 0.0, 'refunded' => 0.0, 'invoiced' => 0.0];
$expenses = $canExpenses ? DashboardAnalyticsService::expenseTotals($rangeStartSql, $rangeEndExclusiveSql) : ['total' => 0.0, 'ready' => false];
$netProfit = ($canFinancial && ($expenses['ready'] ?? false)) ? ($revenue['total'] - $expenses['total']) : null;

$mechanicPerf = $canPerformance ? Database::all(
    "SELECT m.id, m.full_name, m.specialty, m.availability,
            COUNT(j.id) AS total_jobs,
            SUM(CASE WHEN j.status IN ('Pending','Diagnosing','Waiting for Parts','In Progress') THEN 1 ELSE 0 END) AS active_jobs,
            SUM(CASE WHEN j.status IN ('Completed','Delivered') THEN 1 ELSE 0 END) AS completed_jobs
     FROM mechanics m
     LEFT JOIN job_cards j ON j.mechanic_id = m.id AND j.created_at >= ? AND j.created_at < ?
     WHERE m.is_active = 1
     GROUP BY m.id, m.full_name, m.specialty, m.availability
     ORDER BY completed_jobs DESC, active_jobs DESC
     LIMIT 12",
    [$rangeStartSql, $rangeEndExclusiveSql]
) : [];

$eligibleTotal = (int) ($jobOps['eligible_total'] ?? 0);
$completedTotal = (int) ($jobOps['completed_total'] ?? 0);
$completionRate = $eligibleTotal > 0 ? round(($completedTotal / $eligibleTotal) * 100, 1) : 0.0;

ui_header(t('Company Manager Dashboard', 'Company Manager Dashboard'), 'dashboard', [
    'styles' => ['assets/css/dashboard.css'],
]);
page_header(
    t('Company Manager Executive Dashboard', 'Company Manager Executive Dashboard'),
    t('Garage operations, inventory control, approvals, and executive performance', 'Garage operations, inventory control, approvals, and executive performance') . ' · ' . t($rangeLabel, $rangeLabel)
);
?>

<form class="filters" method="get">
  <div class="field">
    <label for="range"><?= e(t('Reporting Period', 'Reporting Period')) ?></label>
    <select class="input" id="range" name="range" data-autosubmit>
      <?php foreach (['7d' => t('Last 7 Days', 'Last 7 Days'), '30d' => t('Last 30 Days', 'Last 30 Days'), 'month' => t('This Month', 'This Month'), '90d' => t('Last 90 Days', 'Last 90 Days')] as $k => $lbl): ?>
        <option value="<?= e($k) ?>"<?= $range['key'] === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button class="btn btn-primary" type="submit"><?= e(t('Apply', 'Apply')) ?></button>
</form>

<!-- SECTION 1: GARAGE OPERATIONS -->
<div class="section-head">
  <h2><?= e(t('Garage Operations', 'Garage Operations')) ?></h2>
</div>
<div class="kpi-grid">
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Active Jobs', 'Active Jobs')) ?></span>
    <strong class="kpi-val"><?= (int) ($jobOps['active_jobs'] ?? 0) ?></strong>
    <span class="kpi-sub"><?= (int) ($jobOps['awaiting_repair'] ?? 0) ?> <?= e(t('in workshop', 'in workshop')) ?></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Pending Appointments', 'Pending Appointments')) ?></span>
    <strong class="kpi-val"><?= (int) ($aptOps['pending_appts'] ?? 0) ?></strong>
    <span class="kpi-sub"><?= (int) ($aptOps['escalated_appts'] ?? 0) ?> <?= e(t('escalated to manager', 'escalated to manager')) ?></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Awaiting Quote Approval', 'Awaiting Quote Approval')) ?></span>
    <strong class="kpi-val"><?= (int) ($quotOps['awaiting_quote'] ?? 0) ?></strong>
    <span class="kpi-sub"><?= (int) ($quotOps['pending_discounts'] ?? 0) ?> <?= e(t('discount approvals', 'discount approvals')) ?></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Awaiting Invoice / Finance', 'Awaiting Invoice / Finance')) ?></span>
    <strong class="kpi-val"><?= (int) ($jobOps['completed_awaiting_invoice'] ?? 0) ?> / <?= (int) ($jobOps['awaiting_finance'] ?? 0) ?></strong>
    <span class="kpi-sub"><?= (int) ($jobOps['delivered_jobs'] ?? 0) ?> <?= e(t('delivered', 'delivered')) ?></span>
  </div>
</div>

<!-- APPROVAL QUEUES -->
<div class="grid-2">
  <div class="card">
    <div class="card-head">
      <h3><?= e(t('Escalated Appointments', 'Escalated Appointments')) ?> (<?= count($escalatedAppointments) ?>)</h3>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('appointments/')) ?>"><?= e(t('View all', 'View all')) ?></a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>#</th><th><?= e(t('Customer & Vehicle', 'Customer & Vehicle')) ?></th><th><?= e(t('Date', 'Date')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($escalatedAppointments as $a): ?>
          <tr>
            <td class="mono"><?= e($a['appointment_number']) ?></td>
            <td><strong><?= e($a['customer_name']) ?></strong><br><small class="muted"><?= e($a['plate_number'] . ' · ' . $a['make'] . ' ' . $a['model']) ?></small></td>
            <td><?= e(fmt_date($a['appointment_date'])) ?> <?= e(substr((string)$a['appointment_time'], 0, 5)) ?></td>
            <td>
              <form method="post" action="<?= e(url('appointments/action.php')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                <input type="hidden" name="action" value="manager_approve">
                <button class="btn btn-primary btn-sm" type="submit"><?= e(t('Approve', 'Approve')) ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$escalatedAppointments): ?><tr><td colspan="4" class="empty"><?= e(t('No escalated appointments pending.', 'No escalated appointments pending.')) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h3><?= e(t('Pending Discount & Expense Approvals', 'Pending Discount & Expense Approvals')) ?></h3>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(t('Type', 'Type')) ?></th><th><?= e(t('Details', 'Details')) ?></th><th class="num"><?= e(t('Amount', 'Amount')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pendingDiscounts as $d): ?>
          <tr>
            <td><?= badge(t('Discount', 'Discount'), 'badge-warning') ?></td>
            <td><strong><?= e($d['quotation_number']) ?></strong> (<?= e($d['job_number']) ?>)<br><small class="muted"><?= e($d['discount_reason'] ?: $d['customer_name']) ?></small></td>
            <td class="num font-mono"><?= e(money($d['discount_requested'])) ?></td>
            <td><a class="btn btn-primary btn-sm" href="<?= e(url('job-cards/view.php?id=' . (int)$d['job_id'])) ?>"><?= e(t('Review', 'Review')) ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php foreach ($pendingExpenses as $ex): ?>
          <tr>
            <td><?= badge(t('Expense', 'Expense'), 'badge-info') ?></td>
            <td><strong><?= e($ex['category']) ?></strong><br><small class="muted"><?= e($ex['description']) ?></small></td>
            <td class="num font-mono"><?= e(money($ex['amount'])) ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('expenses/')) ?>"><?= e(t('Review', 'Review')) ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pendingDiscounts && !$pendingExpenses): ?><tr><td colspan="4" class="empty"><?= e(t('No pending discount or expense approvals.', 'No pending discount or expense approvals.')) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- SECTION 2: INVENTORY CONTROL -->
<?php if ($canInventory): ?>
<div class="section-head">
  <h2><?= e(t('Inventory Control', 'Inventory Control')) ?></h2>
</div>
<div class="kpi-grid">
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Active Spare Parts', 'Active Spare Parts')) ?></span>
    <strong class="kpi-val"><?= (int) $invSummary['items'] ?></strong>
    <span class="kpi-sub"><?= (int) $invSummary['available'] ?> <?= e(t('units in stock', 'units in stock')) ?></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Low / Out of Stock', 'Low / Out of Stock')) ?></span>
    <strong class="kpi-val"><?= (int) $invSummary['low'] ?> / <?= (int) $invSummary['out'] ?></strong>
    <span class="kpi-sub"><a href="<?= e(url('inventory/?stock=low')) ?>"><?= e(t('Review stock alerts', 'Review stock alerts')) ?></a></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Pending Part Requests', 'Pending Part Requests')) ?></span>
    <strong class="kpi-val"><?= count($pendingPartRequests) ?></strong>
    <span class="kpi-sub"><?= (int) $issuedPartsCount ?> <?= e(t('units issued in period', 'units issued in period')) ?></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Inventory Valuation', 'Inventory Valuation')) ?></span>
    <strong class="kpi-val"><?= e(money((string) $invSummary['value'])) ?></strong>
    <span class="kpi-sub"><?= (int) $supplierCount ?> <?= e(t('active suppliers', 'active suppliers')) ?></span>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-head">
      <h3><?= e(t('Pending Part Requests', 'Pending Part Requests')) ?></h3>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('inventory/issue.php')) ?>"><?= e(t('Issue Parts', 'Issue Parts')) ?></a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(t('Job', 'Job')) ?></th><th><?= e(t('Part', 'Part')) ?></th><th class="num"><?= e(t('Qty / Stock', 'Qty / Stock')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pendingPartRequests as $pr): ?>
          <tr>
            <td class="mono"><a href="<?= e(url('job-cards/view.php?id=' . (int)$pr['job_id'])) ?>"><?= e($pr['job_number']) ?></a></td>
            <td><strong><?= e($pr['part_name']) ?></strong><br><small class="muted"><?= e($pr['sku']) ?> · <?= e($pr['requester_name'] ?: '') ?></small></td>
            <td class="num"><?= (int) $pr['quantity'] ?> / <?= (int) $pr['in_stock'] ?> <?= e($pr['unit']) ?></td>
            <td class="nowrap">
              <?= post_button(url('job-cards/action.php'), ['do' => 'approve_part_request', 'id' => $pr['job_id'], 'request_id' => $pr['id']], t('Approve & Issue', 'Approve & Issue'), 'btn btn-primary btn-sm') ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pendingPartRequests): ?><tr><td colspan="4" class="empty"><?= e(t('No pending part requests.', 'No pending part requests.')) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <h3><?= e(t('Recent Stock Movements', 'Recent Stock Movements')) ?></h3>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('inventory/history.php')) ?>"><?= e(t('Full history', 'Full history')) ?></a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(t('Part', 'Part')) ?></th><th><?= e(t('Type', 'Type')) ?></th><th class="num"><?= e(t('Qty', 'Qty')) ?></th><th class="num"><?= e(t('Balance', 'Balance')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($recentMovements as $mv): ?>
          <tr>
            <td><strong><?= e($mv['part_name']) ?></strong><br><small class="muted"><?= e($mv['reference'] ?: $mv['operator_name'] ?: '') ?></small></td>
            <td><?= badge($mv['txn_type']) ?></td>
            <td class="num"><?= (int) $mv['quantity'] ?> <?= e($mv['unit']) ?></td>
            <td class="num font-mono"><?= (int) $mv['balance_after'] ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recentMovements): ?><tr><td colspan="4" class="empty"><?= e(t('No recent stock movements.', 'No recent stock movements.')) ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- SECTION 3: PERFORMANCE & FINANCE -->
<div class="section-head">
  <h2><?= e(t('Performance & Finance', 'Performance & Finance')) ?></h2>
</div>
<div class="kpi-grid">
  <?php if ($canFinancial): ?>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Period Revenue', 'Period Revenue')) ?></span>
    <strong class="kpi-val"><?= e(money((string) $revenue['total'])) ?></strong>
    <span class="kpi-sub"><?= e(t('Invoiced:', 'Invoiced:')) ?> <?= e(money((string) $revenue['invoiced'])) ?></span>
  </div>
  <?php endif; ?>
  <?php if ($canExpenses): ?>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Period Expenses', 'Period Expenses')) ?></span>
    <strong class="kpi-val"><?= e(money((string) $expenses['total'])) ?></strong>
    <span class="kpi-sub"><?= (int) $pendingExpenseCount ?> <?= e(t('pending approval', 'pending approval')) ?></span>
  </div>
  <?php endif; ?>
  <?php if ($netProfit !== null): ?>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Net Operating Result', 'Net Operating Result')) ?></span>
    <strong class="kpi-val"><?= e(money((string) $netProfit)) ?></strong>
    <span class="kpi-sub"><?= e(t('Verified payments minus expenses', 'Verified payments minus expenses')) ?></span>
  </div>
  <?php endif; ?>
  <div class="kpi">
    <span class="kpi-label"><?= e(t('Job Completion Rate', 'Job Completion Rate')) ?></span>
    <strong class="kpi-val"><?= e((string) $completionRate) ?>%</strong>
    <span class="kpi-sub"><?= $completedTotal ?> / <?= $eligibleTotal ?> <?= e(t('jobs completed', 'jobs completed')) ?></span>
  </div>
</div>

<?php if ($canPerformance): ?>
<div class="card">
  <div class="card-head">
    <h3><?= e(t('Mechanic Workload & Performance', 'Mechanic Workload & Performance')) ?></h3>
    <?php if ($canFinancial || $canInventory): ?>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('reports/')) ?>"><?= e(t('Detailed Reports', 'Detailed Reports')) ?></a>
    <?php endif; ?>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(t('Mechanic', 'Mechanic')) ?></th><th><?= e(t('Specialty', 'Specialty')) ?></th><th><?= e(t('Status', 'Status')) ?></th><th class="num"><?= e(t('Active Jobs', 'Active Jobs')) ?></th><th class="num"><?= e(t('Completed', 'Completed')) ?></th><th class="num"><?= e(t('Total', 'Total')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($mechanicPerf as $mp): ?>
        <tr>
          <td><strong><?= e($mp['full_name']) ?></strong></td>
          <td><?= e($mp['specialty'] ?: '—') ?></td>
          <td><?= badge($mp['availability']) ?></td>
          <td class="num"><?= (int) $mp['active_jobs'] ?></td>
          <td class="num"><?= (int) $mp['completed_jobs'] ?></td>
          <td class="num"><?= (int) $mp['total_jobs'] ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mechanicPerf): ?><tr><td colspan="6" class="empty"><?= e(t('No active mechanics found.', 'No active mechanics found.')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php ui_footer();
