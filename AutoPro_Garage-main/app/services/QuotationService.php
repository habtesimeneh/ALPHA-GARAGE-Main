<?php
declare(strict_types=1);

/**
 * ALPHA GARAGE — Quotation & Discount Approval Service (Steps 4 & 5)
 * Uses integer cents, row-level locking, and strict separation of requester vs approver.
 */
final class QuotationService
{
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT q.*, j.job_number, j.status AS job_status, j.workflow_stage,
                    c.full_name AS customer_name, c.phone AS customer_phone,
                    v.plate_number, v.make, v.model
             FROM quotations q
             JOIN job_cards j ON j.id = q.job_id
             JOIN customers c ON c.id = q.customer_id
             JOIN vehicles v ON v.id = v.id AND j.vehicle_id = v.id
             WHERE q.id = ?',
            [$id]
        );
    }

    public static function findByJob(int $jobId): ?array
    {
        return Database::one('SELECT * FROM quotations WHERE job_id = ?', [$jobId]);
    }

    /** Step 4: Build or update quotation from job card labor + non-returned parts + optional discount request. */
    public static function createOrUpdateForJob(
        int $jobId,
        string $discountRequested = '0.00',
        string $discountReason = '',
        string $notes = ''
    ): int {
        $result = Database::transaction(function () use ($jobId, $discountRequested, $discountReason, $notes): array {
            $job = Database::one('SELECT * FROM job_cards WHERE id = ? FOR UPDATE', [$jobId]);
            if (!$job) {
                throw new DomainException('Job card not found.');
            }
            if (in_array($job['status'], ['Delivered', 'Cancelled'], true)) {
                throw new DomainException('Cannot create a quotation for a ' . $job['status'] . ' job card.');
            }

            $laborCents = to_cents((string) ($job['labor_cost'] ?? '0'));
            $partsCents = 0;
            foreach (Database::all('SELECT quantity, unit_price FROM job_parts WHERE job_id = ? AND returned = 0', [$jobId]) as $p) {
                $partsCents += to_cents((string) $p['unit_price']) * (int) $p['quantity'];
            }
            $subtotalCents = $laborCents + $partsCents;
            if ($subtotalCents <= 0) {
                throw new DomainException('Quotation requires labor or spare parts greater than zero.');
            }

            $discReqCents = to_cents($discountRequested ?: '0');
            if ($discReqCents < 0 || $discReqCents > $subtotalCents) {
                throw new DomainException('Requested discount must be between 0 and the quotation subtotal.');
            }
            if ($discReqCents > 0 && trim($discountReason) === '') {
                throw new DomainException('A reason is required when requesting a discount.');
            }

            $taxRate = (float) Setting::get('tax_rate', '0');
            $hasDiscountRequest = $discReqCents > 0;
            $discountStatus = $hasDiscountRequest ? 'pending' : 'none';
            $status = $hasDiscountRequest ? 'pending_discount' : 'sent';
            $workflowStage = $hasDiscountRequest ? 'awaiting_discount_approval' : 'awaiting_quote_approval';
            $totals = InvoiceService::totals($laborCents, $partsCents, 0, $taxRate);
            $uid = current_user()['id'] ?? null;

            $existing = Database::one('SELECT id, quotation_number FROM quotations WHERE job_id = ? FOR UPDATE', [$jobId]);
            if ($existing) {
                $qid = (int) $existing['id'];
                Database::run(
                    'UPDATE quotations SET labor_total=?, parts_total=?, subtotal=?, discount_requested=?, discount_approved=0.00,
                        discount_status=?, discount_reason=?, discount_requested_by=?, discount_approved_by=NULL, discount_approved_at=NULL,
                        tax_rate=?, tax_amount=?, grand_total=?, status=?, notes=? WHERE id=?',
                    [
                        from_cents($laborCents), from_cents($partsCents), from_cents($subtotalCents), from_cents($discReqCents),
                        $discountStatus, $hasDiscountRequest ? trim($discountReason) : null, $hasDiscountRequest ? $uid : null,
                        number_format($taxRate, 2, '.', ''), from_cents($totals['tax']), from_cents($totals['grand']),
                        $status, $notes ?: null, $qid
                    ]
                );
            } else {
                $qid = Database::insert(
                    'INSERT INTO quotations (quotation_number, job_id, customer_id, labor_total, parts_total, subtotal,
                        discount_requested, discount_approved, discount_status, discount_reason, discount_requested_by,
                        tax_rate, tax_amount, grand_total, status, notes, created_by)
                     VALUES (?,?,?,?,?, ?,?,0.00,?,?,?, ?,?,?,?, ?,?)',
                    [
                        Numbering::placeholder(), $jobId, (int) $job['customer_id'],
                        from_cents($laborCents), from_cents($partsCents), from_cents($subtotalCents),
                        from_cents($discReqCents), $discountStatus, $hasDiscountRequest ? trim($discountReason) : null,
                        $hasDiscountRequest ? $uid : null, number_format($taxRate, 2, '.', ''),
                        from_cents($totals['tax']), from_cents($totals['grand']), $status, $notes ?: null, $uid
                    ]
                );
                $qNum = Numbering::make('QUO', $qid);
                Database::run('UPDATE quotations SET quotation_number = ? WHERE id = ?', [$qNum, $qid]);
            }

            Database::run('UPDATE job_cards SET workflow_stage = ? WHERE id = ?', [$workflowStage, $jobId]);
            AuditLogger::log('quotation_prepared', 'quotations', $qid, null, [
                'job_id' => $jobId,
                'subtotal' => from_cents($subtotalCents),
                'discount_requested' => from_cents($discReqCents),
                'status' => $status,
            ]);

            return ['id' => $qid, 'send_sms' => !$hasDiscountRequest];
        });

        if ($result['send_sms']) {
            $job = JobService::find($jobId);
            $q = self::find((int) $result['id']);
            if ($job && $q) {
                SmsService::sendSafe(static fn () => SmsService::notifyQuotationReady($job, $q));
            }
        }
        return (int) $result['id'];
    }

    /** Step 5a: Company Manager approves requested discount (prevents self-approval). */
    public static function approveDiscount(int $quotationId, string $approvedAmount, string $notes = ''): void
    {
        $jobId = Database::transaction(function () use ($quotationId, $approvedAmount, $notes): int {
            $q = Database::one('SELECT * FROM quotations WHERE id = ? FOR UPDATE', [$quotationId]);
            if (!$q) {
                throw new DomainException('Quotation not found.');
            }
            if ($q['discount_status'] !== 'pending') {
                throw new DomainException('This quotation does not have a pending discount request.');
            }
            $uid = (int) (current_user()['id'] ?? 0);
            if ($uid > 0 && $q['discount_requested_by'] !== null && (int) $q['discount_requested_by'] === $uid) {
                throw new DomainException('Self-approval is prohibited: the discount requester cannot approve their own discount.');
            }

            $approvedCents = to_cents($approvedAmount);
            $requestedCents = to_cents((string) $q['discount_requested']);
            $subtotalCents = to_cents((string) $q['subtotal']);
            if ($approvedCents < 0 || $approvedCents > $requestedCents || $approvedCents > $subtotalCents) {
                throw new DomainException('Approved discount cannot exceed the requested discount or subtotal.');
            }

            $totals = InvoiceService::totals(to_cents((string) $q['labor_total']), to_cents((string) $q['parts_total']), $approvedCents, (float) $q['tax_rate']);
            Database::run(
                'UPDATE quotations SET discount_approved=?, discount_status="approved", discount_approved_by=?, discount_approved_at=NOW(),
                    tax_amount=?, grand_total=?, status="sent", notes=COALESCE(NULLIF(?, ""), notes) WHERE id=?',
                [from_cents($approvedCents), $uid ?: null, from_cents($totals['tax']), from_cents($totals['grand']), trim($notes), $quotationId]
            );
            Database::run('UPDATE job_cards SET workflow_stage = "awaiting_quote_approval" WHERE id = ?', [(int) $q['job_id']]);

            AuditLogger::log('quotation_discount_approved', 'quotations', $quotationId, [
                'discount_requested' => $q['discount_requested'],
            ], [
                'discount_approved' => from_cents($approvedCents),
                'approved_by' => $uid,
                'notes' => $notes,
            ]);

            return (int) $q['job_id'];
        });

        $job = JobService::find($jobId);
        $q = self::find($quotationId);
        if ($job && $q) {
            SmsService::sendSafe(static fn () => SmsService::notifyQuotationReady($job, $q));
        }
    }

    /** Step 5b: Company Manager rejects requested discount. */
    public static function rejectDiscount(int $quotationId, string $notes = ''): void
    {
        $jobId = Database::transaction(function () use ($quotationId, $notes): int {
            $q = Database::one('SELECT * FROM quotations WHERE id = ? FOR UPDATE', [$quotationId]);
            if (!$q || $q['discount_status'] !== 'pending') {
                throw new DomainException('This quotation does not have a pending discount request.');
            }
            $uid = (int) (current_user()['id'] ?? 0);
            if ($uid > 0 && $q['discount_requested_by'] !== null && (int) $q['discount_requested_by'] === $uid) {
                throw new DomainException('Self-approval/rejection by the requester is prohibited.');
            }
            $totals = InvoiceService::totals(to_cents((string) $q['labor_total']), to_cents((string) $q['parts_total']), 0, (float) $q['tax_rate']);
            Database::run(
                'UPDATE quotations SET discount_approved=0.00, discount_status="rejected", discount_approved_by=?, discount_approved_at=NOW(),
                    tax_amount=?, grand_total=?, status="sent", notes=COALESCE(NULLIF(?, ""), notes) WHERE id=?',
                [$uid ?: null, from_cents($totals['tax']), from_cents($totals['grand']), trim($notes), $quotationId]
            );
            Database::run('UPDATE job_cards SET workflow_stage = "awaiting_quote_approval" WHERE id = ?', [(int) $q['job_id']]);
            AuditLogger::log('quotation_discount_rejected', 'quotations', $quotationId, null, ['rejected_by' => $uid, 'notes' => $notes]);
            return (int) $q['job_id'];
        });

        $job = JobService::find($jobId);
        $q = self::find($quotationId);
        if ($job && $q) {
            SmsService::sendSafe(static fn () => SmsService::notifyQuotationReady($job, $q));
        }
    }

    /** Step 5c: Customer approves or rejects their own quotation via portal. */
    public static function customerRespond(int $quotationId, int $customerId, string $decision): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Invalid quotation decision.');
        }
        $jobId = Database::transaction(function () use ($quotationId, $customerId, $decision): int {
            $q = Database::one('SELECT * FROM quotations WHERE id = ? FOR UPDATE', [$quotationId]);
            if (!$q) {
                throw new DomainException('Quotation not found.');
            }
            if ((int) $q['customer_id'] !== $customerId) {
                throw new DomainException('You are not authorized to respond to this quotation.');
            }
            if ($q['status'] !== 'sent') {
                throw new DomainException('This quotation is not awaiting customer response.');
            }
            $uid = current_user()['id'] ?? null;
            $stage = $decision === 'approved' ? 'quote_approved' : 'quote_rejected';
            Database::run(
                'UPDATE quotations SET status=?, customer_response_by=?, customer_response_at=NOW(), confirmation_method="portal" WHERE id=?',
                [$decision, $uid, $quotationId]
            );
            Database::run('UPDATE job_cards SET workflow_stage = ? WHERE id = ?', [$stage, (int) $q['job_id']]);
            AuditLogger::log('quotation_customer_' . $decision, 'quotations', $quotationId, ['status' => 'sent'], [
                'status' => $decision,
                'method' => 'portal',
                'customer_id' => $customerId,
            ]);
            return (int) $q['job_id'];
        });

        $job = JobService::find($jobId);
        if ($job) {
            SmsService::sendSafe(static fn () => SmsService::notifyQuotationDecision($job, $decision));
        }
    }

    /** Step 5d: Receptionist records audited phone confirmation without impersonating customer. */
    public static function recordPhoneConfirmation(int $quotationId, string $decision, string $evidence): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Invalid quotation decision.');
        }
        if (trim($evidence) === '') {
            throw new DomainException('Phone confirmation evidence/notes are required.');
        }
        $jobId = Database::transaction(function () use ($quotationId, $decision, $evidence): int {
            $q = Database::one('SELECT * FROM quotations WHERE id = ? FOR UPDATE', [$quotationId]);
            if (!$q || $q['status'] !== 'sent') {
                throw new DomainException('Quotation is not awaiting customer confirmation.');
            }
            $uid = current_user()['id'] ?? null;
            $stage = $decision === 'approved' ? 'quote_approved' : 'quote_rejected';
            Database::run(
                'UPDATE quotations SET status=?, customer_response_at=NOW(), confirmation_method="phone",
                    confirmation_operator_id=?, confirmation_evidence=? WHERE id=?',
                [$decision, $uid, mb_substr(trim($evidence), 0, 255), $quotationId]
            );
            Database::run('UPDATE job_cards SET workflow_stage = ? WHERE id = ?', [$stage, (int) $q['job_id']]);
            AuditLogger::log('quotation_phone_' . $decision, 'quotations', $quotationId, ['status' => 'sent'], [
                'status' => $decision,
                'method' => 'phone',
                'operator_id' => $uid,
                'evidence' => mb_substr(trim($evidence), 0, 255),
            ]);
            return (int) $q['job_id'];
        });

        $job = JobService::find($jobId);
        if ($job) {
            SmsService::sendSafe(static fn () => SmsService::notifyQuotationDecision($job, $decision));
        }
    }
}
