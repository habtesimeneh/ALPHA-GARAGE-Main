<?php
declare(strict_types=1);
/**
 * Shared Payment Transaction Log card for Admin & Finance (Accountant) dashboards.
 * Expects $paymentTxLog (array) and $currency (string) in scope.
 */
?>
<div class="card reveal-up card-interactive mb-4">
  <div class="card-head">
    <div>
      <h3><?= e(t('Payment Transaction Log', 'የክፍያ ግብይት መዝገብ')) ?></h3>
      <span class="muted small"><?= e(t('Live chronological log of settled receipts, refunds, and online manual payment submissions', 'የተረጋገጡ ደረሰኞች፣ ተመላሽ ክፍያዎች እና የኦንላይን የክፍያ ማስገቢያዎች ዝርዝር')) ?></span>
    </div>
    <div class="dashboard-actions-flex">
      <?php if (can('payments.verify')): ?>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('payments/verification.php')) ?>"><?= e(t('Verification Queue', 'የማረጋገጫ ረድፍ')) ?></a>
      <?php endif; ?>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('payments/')) ?>"><?= e(t('Full Payment History', 'ሙሉ የክፍያ ታሪክ')) ?></a>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table stack">
      <thead>
        <tr>
          <th><?= e(t('Date / Time', 'ቀን / ሰዓት')) ?></th>
          <th><?= e(t('Tx / Receipt #', 'የግብይት / ደረሰኝ ቁጥር')) ?></th>
          <th><?= e(t('Invoice', 'ደረሰኝ')) ?></th>
          <th><?= e(t('Customer', 'ደንበኛ')) ?></th>
          <th><?= e(t('Method & Reference', 'መንገድ እና ሪፈረንስ')) ?></th>
          <th><?= e(t('Status', 'ሁኔታ')) ?></th>
          <th class="num"><?= e(t('Amount', 'መጠን')) ?></th>
          <th><?= e(t('Recorded / Verified By', 'የመዘገበው / ያረጋገጠው')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($paymentTxLog)): ?>
          <?php foreach ($paymentTxLog as $tx):
            $status = (string) ($tx['status'] ?? '');
            $isRefund = ($tx['tx_type'] ?? '') === 'refund';
            $badgeCls = match ($status) {
                'paid' => 'badge-confirmed',
                'refunded' => 'badge-refunded',
                'rejected' => 'badge-cancelled',
                default => 'badge-pending',
            };
            $statusLabel = match ($status) {
                'paid' => t('Settled', 'ተከፍሏል'),
                'refunded' => t('Refunded', 'ተመላሽ'),
                'pending_verification' => t('Pending Verification', 'ማረጋገጫ ይጠብቃል'),
                'under_review' => t('Under Review', 'በግምገማ ላይ'),
                'rejected' => t('Rejected', 'ውድቅ ተደርጓል'),
                default => $status,
            };
            $txUrl = ($tx['source'] ?? '') === 'ledger'
                ? url('payments/receipt.php?id=' . (int) $tx['record_id'])
                : url('payments/verification.php?review=' . (int) $tx['record_id']);
          ?>
            <tr>
              <td class="nowrap small"><?= e(fmt_datetime($tx['tx_time'])) ?></td>
              <td class="mono nowrap"><a href="<?= e($txUrl) ?>"><strong><?= e($tx['tx_code']) ?></strong></a></td>
              <td><a href="<?= e(url('invoices/view.php?id=' . (int) $tx['invoice_id'])) ?>"><?= e($tx['invoice_number']) ?></a></td>
              <td><?= e($tx['customer_name']) ?></td>
              <td>
                <strong><?= e($tx['method_name']) ?></strong>
                <?php if (!empty($tx['tx_reference'])): ?>
                  <div class="muted small mono"><?= e($tx['tx_reference']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= badge($statusLabel, $badgeCls) ?></td>
              <td class="num nowrap">
                <strong class="<?= $isRefund ? 'text-red' : 'text-green' ?>">
                  <?= $isRefund ? '−' : '' ?><?= e($currency . ' ' . number_format((float) $tx['amount'], 2)) ?>
                </strong>
              </td>
              <td class="small"><?= e($tx['actor_name'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="8" class="empty"><?= e(t('No payment transactions recorded yet.', 'እስካሁን ምንም የክፍያ ግብይት አልተመዘገበም።')) ?></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
