# ALPHA GARAGE — RBAC & Workflow Migration Guide

## Migration Files
- **Forward:** `database/migrations/20261130_rbac_company_manager_workflow.sql`
- **Rollback:** `database/rollbacks/rollback_20261130_rbac_company_manager_workflow.sql`

## Pre-Migration Checklist (Production)
1. **Take a full MySQL backup** (`mysqldump`) before running any migration.
2. **Review the `stock` user (`id=5`, `Dawit Inventory Head`, `role_id=4`)**:
   - Renaming `roles.id=4` from `inventory_manager` to `company_manager` keeps `users.role_id=4` pointing to `company_manager`.
   - **Do not** leave `stock` on `role_id=4` unless explicitly approved to promote `stock` to Company Manager. Otherwise, reassign `stock` or create a dedicated `company_manager` user.
3. **Verify `migrate.php` credentials** (`GMS_MIGRATION_DB_USER`, `GMS_MIGRATION_DB_PASS`).

## Applying & Rolling Back
- **Apply (after explicit approval):**
  ```powershell
  C:\MAMP\bin\php\php8.3.1\php.exe -c C:\MAMP\conf\php8.3.1\php.ini AutoPro_Garage-main/database/migrate.php
  ```
- **Rollback:**
  Execute `database/rollbacks/rollback_20261130_rbac_company_manager_workflow.sql` via `mysql` CLI, then delete the `20261130_rbac_company_manager_workflow.sql` row from `schema_migrations`.
- **Audit History:** `audit_logs` is append-only (`trg_audit_no_update`, `trg_audit_no_delete`) and is never modified by forward or rollback migrations.
