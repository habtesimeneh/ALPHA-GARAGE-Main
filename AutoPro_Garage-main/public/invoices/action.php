<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';
require_login(); require_post();
$id = post_int('id');
$do = post('do');
try {
    if ($do === 'sync') {
        require_permission('invoices.edit');
        InvoiceService::syncFromJob($id);
        flash('success', 'Invoice re-synchronised with the job card.');
    } elseif ($do === 'discount') {
        $dVal = post('discount') ?: '0';
        $e = validate(['d' => $dVal, 'n' => post('notes')], ['d' => 'numeric', 'n' => 'max:500']);
        if ($e) { throw new DomainException(reset($e)); }
        if (to_cents($dVal) > 0) {
            require_permission('invoices.approve_discount');
        } else {
            require_permission('invoices.edit', 'invoices.approve_discount');
        }
        InvoiceService::setDiscount($id, $dVal, post('notes'));
        flash('success', 'Invoice updated.');
    } else {
        abort(400, 'Unknown action.');
    }
} catch (DomainException $e) { flash('error', $e->getMessage()); }
redirect('invoices/view.php?id=' . $id);
