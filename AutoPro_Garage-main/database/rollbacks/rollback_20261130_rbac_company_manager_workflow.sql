-- ROLLBACK for 20261130_rbac_company_manager_workflow.sql
-- Reverts company_manager -> inventory_manager (preserving id=4) and drops added workflow columns/tables.
-- Note: audit_logs is never modified.

UPDATE roles
SET name = 'inventory_manager',
    label = 'Inventory Manager',
    description = 'Spare parts, stock and issuing'
WHERE name = 'company_manager'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM roles) AS r2 WHERE r2.name = 'inventory_manager');

-- Restore administrator full permissions if rolling back to legacy RBAC
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'administrator';

-- Remove newly added permissions (cascades from role_permissions)
DELETE FROM permissions WHERE code IN (
  'appointments.approve',
  'quotations.approve',
  'quotations.approve_discount',
  'invoices.approve_discount',
  'expenses.approve',
  'reports.performance'
);

DROP TABLE IF EXISTS quotation_items;
DROP TABLE IF EXISTS quotations;

SET @col_exp_status = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'approval_status');
SET @sql = IF(@col_exp_status > 0, 'ALTER TABLE expenses DROP COLUMN approval_notes, DROP COLUMN approved_at, DROP COLUMN approved_by, DROP COLUMN approval_status', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_inv_disc = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'discount_approved_by');
SET @sql = IF(@col_inv_disc > 0, 'ALTER TABLE invoices DROP COLUMN discount_approved_at, DROP COLUMN discount_approved_by, DROP COLUMN discount_requested_by, DROP COLUMN discount_reason, DROP COLUMN discount_status, DROP COLUMN discount_requested', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_jc_fc = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'job_cards' AND COLUMN_NAME = 'finance_clear');
SET @sql = IF(@col_jc_fc > 0, 'ALTER TABLE job_cards DROP COLUMN finance_clear', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
