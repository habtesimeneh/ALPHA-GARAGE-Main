# ALPHA GARAGE — Six-Role & Permission Matrix

## 1. Canonical Six Roles

| ID | Slug | Display Name | Scope |
|---|---|---|---|
| 1 | `administrator` | Administrator | Technical & infrastructure administration only (no operational approvals) |
| 2 | `receptionist` | Receptionist | Front desk: customers, vehicles, appointments, job creation/assignment, vehicle release |
| 3 | `mechanic` | Mechanic | Workshop technician: assigned jobs, diagnosis, labor, part requests |
| 4 | `company_manager` | Company Manager | General Garage Manager: operations, inventory, suppliers, approvals, executive reports |
| 5 | `accountant` | Accountant | Finance: invoices, payments, verification, finance clearance, expenses, financial reports |
| 6 | `customer` | Customer | Client portal: own appointments, vehicles, job progress, quotations, payment slips, invoices |

## 2. Permission Matrix

| Permission Code | Admin | Company Manager | Accountant | Receptionist | Mechanic | Customer |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| `dashboard.view` | ✔ | ✔ | ✔ | ✔ | ✔ | — |
| `users.manage` | ✔ | — | — | — | — | — |
| `roles.manage` | ✔ | — | — | — | — | — |
| `settings.manage` | ✔ | — | — | — | — | — |
| `payments.methods` | ✔ | — | — | — | — | — |
| `audit.view` | ✔ | — | — | — | — | — |
| `sms.view_logs` | ✔ | — | — | — | — | — |
| `payments.refund` | ✔ | — | — | — | — | — |
| `jobs.view_all` | — | ✔ | — | ✔ | — | — |
| `jobs.view_assigned` | — | — | — | — | ✔ | — |
| `jobs.create` / `edit` / `assign` | — | — | — | ✔ | — | — |
| `jobs.progress` / `request_parts` | — | — | — | — | ✔ | — |
| `jobs.finance_clear` | — | — | ✔ | — | — | — |
| `jobs.release_vehicle` | — | — | — | ✔ | — | — |
| `jobs.manager_deliver` | — | ✔ | — | — | — | — |
| `appointments.view` / `manage` / `approve` | — | `view` | — | ✔ | — | Own (Portal) |
| `appointments.manager_approve` | — | ✔ | — | — | — | — |
| `quotations.approve_discount` | — | ✔ | — | — | — | — |
| `invoices.view` | — | ✔ | ✔ | ✔ | — | Own (Portal) |
| `invoices.create` / `edit` | — | — | ✔ | — | — | — |
| `invoices.approve_discount` | — | ✔ | — | — | — | — |
| `payments.view` / `record` / `verify` | — | — | ✔ | — | — | Own Slips |
| `expenses.view` | — | ✔ | ✔ | — | — | — |
| `expenses.manage` | — | — | ✔ | — | — | — |
| `expenses.approve` | — | ✔ | — | — | — | — |
| `inventory.view` | — | ✔ | — | — | ✔ | — |
| `inventory.manage` / `stock` / `issue` | — | ✔ | — | — | — | — |
| `suppliers.view` / `manage` | — | ✔ | — | — | — | — |
| `reports.financial` | — | ✔ | ✔ | — | — | — |
| `reports.inventory` / `performance` | — | ✔ | — | — | — | — |
| `customers.view` / `manage` | — | — | — | ✔ | — | Own |
| `vehicles.view` / `manage` | — | — | — | ✔ | `view` | Own |
| `services.view` | — | — | — | ✔ | ✔ | Public |
| `mechanics.view` | — | — | — | ✔ | — | — |
