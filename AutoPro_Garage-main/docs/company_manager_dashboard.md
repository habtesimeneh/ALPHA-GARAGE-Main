# ALPHA GARAGE — Company Manager Executive Dashboard

**Controller:** `public/dashboard.php` (`case 'company_manager':`)  
**View:** `app/views/dashboards/company_manager.php`

## Sections & Metrics (100% Database-Backed)

1. **Garage Operations**:
   - Active Jobs, Workshop In-Progress, Pending Appointments, Escalated Appointments (`workflow_stage = 'pending_manager'`), Jobs Awaiting Quotation Approval, Completed Awaiting Invoice, Awaiting Finance Clearance, Delivered Jobs.
   - Actionable approval queues: Escalated Appointments (`appointments/action.php`), Pending Discount & Expense Approvals.
2. **Inventory Control**:
   - Active Spare Parts & Units in Stock, Low/Out-of-Stock Warnings, Pending Part Requests (`Approve & Issue` via `job-cards/action.php`), Period Issued Units, Inventory Valuation (`SUM(quantity * unit_cost)`), Active Suppliers, Recent Stock Movements.
3. **Performance & Finance**:
   - Period Revenue (`reports.financial`), Period Expenses (`expenses.view`), Net Operating Result (`revenue - expenses`), Job Completion Rate, and Mechanic Workload & Performance (`reports.performance`).

## Security & Constraints
- Enforces `can('reports.financial')`, `can('reports.inventory')`, `can('reports.performance')`, `can('expenses.view')`, `can('expenses.approve')`, `can('quotations.approve_discount')`, and `can('appointments.manager_approve')` server-side.
- Never exposes `users/settings.php`, `users/roles.php`, or `payments/methods.php`.
- Supports date range filtering (`7d`, `30d`, `month`, `90d`) and bilingual `t()` English/Amharic rendering.
