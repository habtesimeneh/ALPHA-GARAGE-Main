# ALPHA GARAGE — Nine-Step End-to-End Garage Workflow

```mermaid
flowchart TD
    S1["1. Appointment Booking<br/>(scheduled / pending_reception)"] --> S2A["2a. Standard Approval<br/>(confirmed)"]
    S1 --> S2B["2b. Manager Escalation<br/>(pending_manager -> manager_approved)"]
    S2A --> S3["3. Job Card & Claim Ticket<br/>(Pending / assigned + TKT-XXXXXXXXXX)"]
    S2B --> S3
    S3 --> S4["4. Diagnosis & Estimation<br/>(QuotationService -> awaiting_quote_approval)"]
    S4 --> S5A["5a. Discount Approval<br/>(Company Manager, no self-approval)"]
    S5A --> S5B["5b. Customer Quotation<br/>(Portal or Audited Phone -> quote_approved)"]
    S4 --> S5B
    S5B --> S6["6. Parts Approval & Issuance<br/>(FOR UPDATE, single deduction)"]
    S6 --> S7["7. Repair Execution & Completion<br/>(Completed / completed)"]
    S7 --> S8["8. Invoice, Payment & Finance Clearance<br/>(Cleared / finance_clear = 1)"]
    S8 --> S9["9. Vehicle Release & Closure<br/>(Ticket + Paid + Cleared -> Delivered)"]
```

## Service Layer Implementation

1. **Step 1 (`AppointmentService::create`)**: Validates customer/vehicle ownership, active status, and duplicate slot; commits before dispatching SMS via `SmsService::sendSafe()`.
2. **Step 2 (`AppointmentService::approveStandard`, `sendToManager`, `managerApprove`)**: Enforces `appointments.approve` vs `appointments.manager_approve`, logs actor and reason, and dispatches SMS post-commit.
3. **Step 3 (`AppointmentService::convertToJob`, `JobService::create`)**: Locks appointment (`FOR UPDATE`) to prevent duplicate jobs; generates cryptographically random `TKT-` ticket + SHA-256 `claim_ticket_hash`.
4. **Step 4 (`JobService::updateDiagnosis`, `addLabor`, `requestPart`, `QuotationService::createOrUpdateForJob`)**: Builds quotation in integer cents; routes to `pending_discount` if a discount is requested.
5. **Step 5 (`QuotationService::approveDiscount`, `customerRespond`, `recordPhoneConfirmation`)**: Prevents self-approval; enforces customer ownership on portal decisions; audits Receptionist phone confirmation without customer impersonation.
6. **Step 6 (`InventoryService::issue`)**: Locks `job_cards`, `spare_parts`, and `part_requests` (`FOR UPDATE`), prevents negative stock and duplicate issuance, and records immutable `inventory_transactions`.
7. **Step 7 (`JobService::completeWork`)**: Marks job `Completed` / `completed` and notifies Reception/Accountant post-commit.
8. **Step 8 (`InvoiceService::createForJob`, `PaymentService::record`, `JobService::financeClearance`)**: Sets `finance_status = 'Cleared'` and `finance_clear = 1` only when invoice balance is zero and `payment_status = 'Paid'`.
9. **Step 9 (`JobService::releaseVehicle`, `JobService::managerDeliver`)**: Independently verifies claim ticket (`hash_equals`), `Completed` status, finalized invoice, `finance_status = 'Cleared'`, and zero balance before atomically closing as `Delivered`.
