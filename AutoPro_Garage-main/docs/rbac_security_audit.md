# ALPHA GARAGE — RBAC Security Audit

**Audit Date:** 2026-11-30  
**Scope:** Server-side authorization, IDOR protection, CSRF, sensitive data exposure, and financial/workflow bypass prevention.

## Remediations Applied

1. **`public/job-cards/action.php`**:
   - Added `require_permission('jobs.progress')` to `complete_work`.
   - Added `require_permission('jobs.edit')` to `send_to_finance`.
   - Removed `'invoices.view'` from `finance_clearance` (strictly `jobs.finance_clear`).
   - Added `require_permission('jobs.release_vehicle', 'jobs.edit')` to `notify_customer_pickup`.
   - Removed `'jobs.progress'` from `release_vehicle` (strictly `jobs.release_vehicle`).
   - Removed `'jobs.edit'` from `manager_deliver` (strictly `jobs.manager_deliver`).
   - Added `prepare_quotation`, `approve_quotation_discount`, `reject_quotation_discount`, and `phone_confirm_quotation` with strict permission gates.
2. **`public/job-cards/view.php` & `public/job-cards/claim-ticket.php`**:
   - Restricted `claim-ticket.php` to `jobs.view_all`, `jobs.release_vehicle`, `jobs.create` (blocking Mechanics from customer phone/ticket views).
   - Hid issued part `unit_price` and line totals in `job-cards/view.php` from Mechanics.
   - Restricted `pending_finance` banner in `job-cards/view.php` to `can('jobs.finance_clear')`.
3. **`public/inventory/index.php`**:
   - Hid `unit_cost`, `unit_price`, and `supplier` columns when viewed by Mechanics (`inventory.view` only).
4. **`public/invoices/action.php` & `public/expenses/index.php`**:
   - Enforced `invoices.approve_discount` for applying positive invoice discounts.
   - Enforced `expenses.approve` and no self-approval on expense approval/rejection.
5. **`JobService.php`**:
   - Replaced predictable `TKT-YYYYMMDD-000N` with `random_bytes(5)` (`TKT-XXXXXXXXXX`) + SHA-256 `claim_ticket_hash`.
   - Removed expected ticket disclosure from `releaseVehicle()` error messages.
   - Blocked `releaseVehicle()` and `managerDeliver()` unless invoice exists, `finance_status === 'Cleared'`, `payment_status === 'Paid'`, and `balance <= 0.01`.
6. **`public/customer.php`**:
   - Enforced `role_name === 'customer'` and `CustomerIdentityService::resolveCustomer($user)` ownership verification on `quotation_response`.
