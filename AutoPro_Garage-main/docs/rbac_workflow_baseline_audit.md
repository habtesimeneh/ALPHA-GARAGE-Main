# ALPHA GARAGE — Phase 0 RBAC & Workflow Baseline Audit

**Date:** 2026-11-30  
**Scope:** Read-only discovery and baseline audit of `AutoPro_Garage-main` (PHP 8.3 + MySQL).  
**Git Branch:** `phase2-security-remediation` (working tree has uncommitted changes from prior security/payment/test-guard work).

---

## 1. Roles, Users, and Permission Schema

### 1.1 Existing Roles (`roles` table)
| `id` | `name` (slug) | `label` | `description` |
|---|---|---|---|
| 1 | `administrator` | Administrator | Full system access, user management, audit logs |
| 2 | `receptionist` | Receptionist | Customers, vehicles, job cards, invoices, payments |
| 3 | `mechanic` | Mechanic | Works on assigned job cards |
| 4 | `inventory_manager` | Inventory Manager | Spare parts, stock and issuing |
| 5 | `accountant` | Accountant | Invoices, payments and financial reports |
| 6 | `customer` | Customer | Public website account without staff dashboard access |

### 1.2 Active User Accounts (`users` table, non-sensitive summary)
| `id` | `username` | `full_name` | `role_id` | `role_name` | `is_active` | Notes |
|---|---|---|---|---|---|---|
| 1 | `barok` | Habtamu Simeneh | 1 | `administrator` | 1 | Primary admin |
| 2 | `admin` | System Administrator | 1 | `administrator` | 1 | Admin account |
| 3 | `reception` | Selam Receptionist | 2 | `receptionist` | 1 | Receptionist |
| 4 | `mechanic1` | Abel Master Mechanic | 3 | `mechanic` | 1 | Mechanic |
| 5 | `stock` | Dawit Inventory Head | 4 | `inventory_manager` | 1 | **FLAGGED FOR APPROVAL** |
| 6 | `accounts` | Meron Chief Accountant | 5 | `accountant` | 1 | Accountant |
| 7 | `test_cust_alice` | Alice Customer | 6 | `customer` | 1 | Test customer in live DB |
| 8 | `Abr` | Xo | 6 | `customer` | 1 | Customer |

> **Important Account Governance Note (`stock`):**  
> Account `id=5` (`username = stock`, `full_name = Dawit Inventory Head`) currently holds `role_id = 4` (`inventory_manager`). When `inventory_manager` (id=4) is renamed to `company_manager`, `stock` would inherit executive Company Manager permissions unless reassigned or a separate Company Manager account is created. **Explicit approval is required** before promoting `stock` to `company_manager`.

### 1.3 Existing Permissions (`permissions` table: 49 total)
- **Already present (matching target architecture):**
  - `dashboard.view`, `customers.view`, `customers.manage`, `customers.deactivate`, `vehicles.view`, `vehicles.manage`
  - `jobs.view_all`, `jobs.view_assigned`, `jobs.create`, `jobs.edit`, `jobs.assign`, `jobs.progress`, `jobs.request_parts`, `jobs.finance_clear`, `jobs.release_vehicle`, `jobs.manager_deliver`
  - `mechanics.view`, `mechanics.manage`, `services.view`, `services.manage`
  - `inventory.view`, `inventory.manage`, `inventory.stock`, `inventory.issue`, `suppliers.view`, `suppliers.manage`
  - `invoices.view`, `invoices.create`, `invoices.edit`
  - `payments.view`, `payments.record`, `payments.refund`, `payments.verify`, `payments.methods`
  - `expenses.view`, `expenses.manage`
  - `reports.view`, `reports.financial`, `reports.inventory`
  - `appointments.view`, `appointments.manage`, `appointments.manager_approve`
  - `users.manage`, `roles.manage`, `settings.manage`, `audit.view`, `sms.view_logs`
  - `videos.view`, `videos.manage`
- **Missing (new permissions required by Phase 1/2):**
  - `appointments.approve`
  - `quotations.approve`
  - `quotations.approve_discount`
  - `invoices.approve_discount`
  - `expenses.approve`
  - `reports.performance`

### 1.4 Existing Role-Permission Matrix Summary
- **`administrator` (49 permissions):** Currently holds **all 49 permissions**, including operational approvals (`appointments.manager_approve`, `jobs.finance_clear`, `jobs.release_vehicle`, `jobs.manager_deliver`, `invoices.*`, `payments.record`, `payments.verify`, `inventory.*`).
- **`inventory_manager` (9 permissions):** `dashboard.view`, `inventory.view`, `inventory.manage`, `inventory.stock`, `inventory.issue`, `jobs.view_all`, `reports.inventory`, `suppliers.view`, `suppliers.manage`.
- **`accountant` (11 permissions):** `customers.view`, `dashboard.view`, `expenses.manage`, `expenses.view`, `invoices.view`, `jobs.finance_clear`, `payments.record`, `payments.verify`, `payments.view`, `reports.financial`, `reports.view`. *(Missing `invoices.create`, `invoices.edit`!)*
- **`receptionist` (21 permissions):** Includes prohibited `invoices.create`, `invoices.edit`, `payments.record`, `suppliers.view` — plus `appointments.*`, `customers.*`, `vehicles.*`, `jobs.create`, `jobs.edit`, `jobs.assign`, `jobs.release_vehicle`, `jobs.view_all`, `mechanics.view`, `payments.view`, `reports.view`, `services.view`.
- **`mechanic` (7 permissions):** `dashboard.view`, `inventory.view`, `jobs.progress`, `jobs.request_parts`, `jobs.view_assigned`, `services.view`, `vehicles.view`.
- **`customer` (0 permissions in `role_permissions`):** Handled via `role_name === 'customer'` checks in `customer.php`, `book.php`, `payments/pay.php`, `payments/proof.php`, `invoices/view.php`, and `layout.php`.

---

## 2. Auth, Permission Helpers, Routing & Navigation

- **Permission Helpers (`app/middleware/permissions.php`):**
  - `can(string $permission): bool`
  - `can_any(string ...$permissions): bool`
  - `require_permission(string ...$any): void` (calls `deny()` -> logs `authorization_denied` to `audit_logs` and aborts with HTTP 403).
  - *Note:* `hasPermission()` does not exist; the codebase consistently uses `can()` / `can_any()` / `require_permission()`.
- **Auth Middleware (`app/middleware/auth.php`):**
  - `current_user(bool $reload = false): ?array` reloads user + `role_name`, `role_label`, `permissions[]`, and `mechanic_id` from DB on every request, and checks `session_version`.
  - `require_login(bool $allowPasswordChangePage = false): array` enforces idle/absolute session timeouts, user-agent hash, and `must_change_password`.
- **Dashboard Routing (`public/dashboard.php`):**
  - Switches on `$user['role_name']`: `administrator`/`super_admin` -> `admin.php`, `receptionist` -> `receptionist.php`, `mechanic` -> `mechanic.php`, `inventory_manager` -> `inventory.php`, `accountant` -> `accountant.php`, `customer` -> redirects to `customer.php`.
  - No `company_manager` case exists yet.
- **Navigation (`app/views/layout.php`):**
  - `nav_items()` uses `can()` / `can_any()` for staff roles and a dedicated menu for `customer`.
  - `sms_logs` checks `can_any('sms.view_logs', 'notifications.view', 'audit.view')` (`notifications.view` is not in `permissions` table).

---

## 3. Database Schema, Constraints & Migration Conventions

- **Migration Runner (`database/migrate.php`):** CLI-only, tracks applied files + SHA-256 checksums in `schema_migrations(migration, checksum, applied_at)`.
- **Audit Log Immutability:** `audit_logs` has `BEFORE UPDATE` (`trg_audit_no_update`) and `BEFORE DELETE` (`trg_audit_no_delete`) triggers, plus hash-chaining (`prev_hash`, `row_hash`, `audit_chain_head`).
- **Workflow Tables:**
  - `appointments`: has `status` (`scheduled`, `confirmed`, `in_progress`, `completed`, `cancelled`), `workflow_stage` (`pending_reception` default), `manager_approved_by`, `manager_approved_at`, `manager_notes`, `converted_job_id`.
  - `job_cards`: has `status` (`Pending`, `Diagnosing`, `Waiting for Parts`, `In Progress`, `Completed`, `Delivered`, `Cancelled`), `workflow_stage` (`assigned` default), `claim_ticket_number` (unique), `work_completed_*`, `finance_status` (`Pending`, `Cleared`, `Payment Due`), `finance_balance`, `finance_reviewed_*`, `customer_notified_at`, `vehicle_released_*`, `delivered_*`.
  - `part_requests`: `status` (`pending`, `issued`, `rejected`), `requested_by`, `handled_by`, `handled_at`.
  - `invoices`: `UNIQUE KEY job_card_id` prevents duplicate invoices per job at DB level; has `discount`, `tax_rate`, `tax_amount`, `grand_total`, `amount_paid`, `balance`, `payment_status`.
  - `expenses`: no `status` or `approved_by` / `approved_at` columns yet (needed for `expenses.approve`).
  - `quotations`: **Does not exist yet** (needed for Step 4/5 quotation & discount approval workflow, or dedicated quotation tables).
  - `sms_logs`: `status` enum is `('sent','queued','failed')` in live DB (`SmsService.php` attempts to update to `'delivered'`, which fails silently unless `20261128_sms_delivered_status.sql` is applied).

---

## 4. Existing Workflow & Security Findings

### 4.1 Current Appointment-to-Delivery Flow
```mermaid
flowchart LR
    A[1. Book Appointment<br/>scheduled / pending_reception] --> B[2. Send to Manager<br/>pending_manager]
    B --> C[3. Manager Approve<br/>confirmed / manager_approved]
    C --> D[4. Convert to Job Card<br/>Pending / assigned + TKT]
    D --> E[5. Diagnosis & Parts<br/>Diagnosing / In Progress]
    E --> F[6. Complete Work<br/>Completed / work_completed]
    F --> G[7. Send to Finance<br/>pending_finance]
    G --> H[8. Finance Clearance<br/>finance_cleared]
    H --> I[9. Notify Pickup<br/>customer_notified]
    I --> J[10. Release Vehicle<br/>vehicle_released]
    J --> K[11. Manager Deliver<br/>Delivered / delivered]
```

### 4.2 Critical Security & Workflow Gaps Found
1. **Unprotected / Over-Permissive Actions in `public/job-cards/action.php`:**
   - `complete_work`, `send_to_finance`, `notify_customer_pickup`: **no `require_permission()` check**.
   - `finance_clearance`: checks `require_permission('jobs.finance_clear', 'invoices.view')` — allows Receptionist (`invoices.view`) to issue finance clearance.
   - `release_vehicle`: checks `require_permission('jobs.release_vehicle', 'jobs.progress')` — allows Mechanic (`jobs.progress`) to release vehicles.
   - `manager_deliver`: checks `require_permission('jobs.manager_deliver', 'jobs.edit')` — allows Receptionist (`jobs.edit`) to perform manager delivery sign-off.
2. **Predictable Claim Tickets & Ticket Leakage:**
   - `JobService::create()` and `assign()` generate `TKT-YYYYMMDD-000N` sequentially.
   - `JobService::releaseVehicle()` error message leaks `$expectedTicket` on mismatch and permits release if no invoice exists (`if ($inv && ...)`).
3. **Mechanic Financial/PII Exposure:**
   - `public/job-cards/view.php` (lines 410–411) renders part `unit_price` and line totals to Mechanics.
   - `public/job-cards/claim-ticket.php` renders `customer_phone` to any user with `JobService::canAccess()` (including assigned Mechanics).
4. **SMS Inside DB Transactions:**
   - `AppointmentService` and `JobService` call `SmsService::notify*()` inside `Database::transaction(...)`.
   - `SmsService` hardcodes `APP_ROOT . '/storage/sms'` instead of `storage_path('sms')`.
5. **Missing 9-Step Workflow Elements:**
   - No `quotations` / discount approval workflow (`quotations.approve`, `quotations.approve_discount`, `invoices.approve_discount`, self-approval prevention).
   - No `expenses.approve` workflow or status column on `expenses`.
   - Receptionist currently holds `invoices.create`, `invoices.edit`, `payments.record`, `suppliers.view`, while Accountant lacks `invoices.create` and `invoices.edit`.

---

## 5. Files & Database Objects Requiring Changes

- **Database Migrations:**
  - New idempotent migration: rename `inventory_manager` -> `company_manager` (preserving `id=4`), insert 6 missing permissions, rebuild `role_permissions` for all 6 roles per canonical matrix, add `quotations` / discount approval / expense approval columns or tables, and sync `sms_logs.status` enum if needed.
- **Middleware & Helpers:**
  - `app/middleware/permissions.php`, `app/views/layout.php`, `public/dashboard.php`.
- **Services:**
  - `app/services/AppointmentService.php`, `app/services/JobService.php`, `app/services/InvoiceService.php`, `app/services/InventoryService.php`, `app/services/SmsService.php`, `app/services/DashboardAnalyticsService.php`, `app/services/ReportService.php`, plus new/extended Quotation & Expense approval methods.
- **Public Endpoints & Views:**
  - `public/job-cards/action.php`, `public/job-cards/view.php`, `public/job-cards/claim-ticket.php`, `public/appointments/action.php`, `public/invoices/action.php`, `public/expenses/index.php`, `public/customer.php`, `app/views/dashboards/inventory.php` -> Company Manager dashboard.

---

## 6. Migration Risk Assessment

| Risk | Severity | Mitigation |
|---|---|---|
| `stock` user (`id=5`) inherits `company_manager` if `role_id=4` is renamed in place | **High** | Do not auto-promote `stock`; request explicit user decision (reassign `stock` or create dedicated manager account). |
| `audit_logs` has `NO UPDATE / NO DELETE` triggers | **Low** | Never touch `audit_logs` in migration; existing `user_role` strings in historical logs remain intact. |
| `schema_migrations` checksums | **Low** | Use a new timestamped `.sql` migration file; test on `garage_management_system_test` first. |
| Existing tests expecting `inventory_manager` or `administrator` operational perms | **Medium** | Update/add RBAC & workflow tests in Phase 7 after verifying baseline. |

---

## 7. Baseline Test Results (Isolated Test DB: `garage_management_system_test`)

Executed on 2026-11-30 with `GMS_TEST_MODE=1` and `storage/testing/`:

| Suite | Result | Details |
|---|---|---|
| `tests/auth_unit.php` | **PASS** (exit 0) | Authentication unit tests passed |
| `tests/inventory_unit.php` | **PASS** (exit 0) | Inventory unit tests passed |
| `tests/security_hardening_unit.php` | **PASS** (exit 0) | Security hardening unit tests passed |
| `tests/safety_validation.php` | **PASS** (exit 0) | 6/6 safety boundary assertions passed |
