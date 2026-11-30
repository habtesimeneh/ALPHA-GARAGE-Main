-- ALPHA GARAGE: Phase 1-5 RBAC, Company Manager & 9-Step Workflow Upgrade
-- Idempotent, reversible migration. Preserves existing role primary keys, user assignments, and audit_logs.

-- 1. Rename inventory_manager -> company_manager safely (preserving role id=4)
UPDATE roles
SET name = 'company_manager',
    label = 'Company Manager',
    description = 'General Garage Manager: operations, inventory, suppliers, approvals, and executive reporting'
WHERE name = 'inventory_manager'
  AND NOT EXISTS (SELECT 1 FROM (SELECT name FROM roles) AS r2 WHERE r2.name = 'company_manager');

-- 2. Add missing canonical permissions safely
INSERT IGNORE INTO permissions (code, module, label) VALUES
  ('appointments.approve', 'Appointments', 'Approve standard service appointments'),
  ('quotations.approve', 'Quotations', 'Approve or reject service quotations'),
  ('quotations.approve_discount', 'Quotations', 'Approve or reject quotation discounts'),
  ('invoices.approve_discount', 'Invoices', 'Approve or reject invoice discounts'),
  ('expenses.approve', 'Expenses', 'Approve or reject operating expenses'),
  ('reports.performance', 'Reports', 'Mechanic and workshop performance reports');

-- 3. Rebuild role_permissions according to the canonical six-role architecture
-- 3a. Administrator: technical & infrastructure administration only (no operational approvals)
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.name = 'administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'administrator'
  AND p.code IN (
    'dashboard.view',
    'users.manage',
    'roles.manage',
    'settings.manage',
    'payments.methods',
    'audit.view',
    'sms.view_logs',
    'payments.refund'
  );

-- 3b. Company Manager: general garage oversight, inventory, suppliers, approvals, executive reports
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.name = 'company_manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'company_manager'
  AND p.code IN (
    'dashboard.view',
    'jobs.view_all',
    'appointments.view',
    'appointments.manager_approve',
    'quotations.approve_discount',
    'invoices.view',
    'invoices.approve_discount',
    'expenses.approve',
    'expenses.view',
    'reports.financial',
    'reports.inventory',
    'reports.performance',
    'jobs.manager_deliver',
    'inventory.view',
    'inventory.manage',
    'inventory.stock',
    'inventory.issue',
    'suppliers.manage',
    'suppliers.view'
  );

-- 3c. Accountant: invoices, payments, finance clearance, expenses, financial reports
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.name = 'accountant';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'accountant'
  AND p.code IN (
    'dashboard.view',
    'invoices.create',
    'invoices.edit',
    'invoices.view',
    'payments.view',
    'payments.record',
    'payments.verify',
    'jobs.finance_clear',
    'expenses.view',
    'expenses.manage',
    'reports.financial'
  );

-- 3d. Receptionist: front-desk customers, vehicles, appointments, job creation/assignment, vehicle release
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.name = 'receptionist';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'receptionist'
  AND p.code IN (
    'dashboard.view',
    'customers.view',
    'customers.manage',
    'vehicles.view',
    'vehicles.manage',
    'appointments.view',
    'appointments.manage',
    'appointments.approve',
    'jobs.view_all',
    'jobs.create',
    'jobs.edit',
    'jobs.assign',
    'jobs.release_vehicle',
    'mechanics.view',
    'services.view',
    'invoices.view'
  );

-- 3e. Mechanic: assigned jobs, progress, part requests, read-only catalog/inventory/vehicles
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.name = 'mechanic';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'mechanic'
  AND p.code IN (
    'dashboard.view',
    'jobs.view_assigned',
    'jobs.progress',
    'jobs.request_parts',
    'inventory.view',
    'services.view',
    'vehicles.view'
  );

-- 3f. Customer: no staff permissions in role_permissions (enforced via role_name + ownership)
DELETE rp FROM role_permissions rp
JOIN roles r ON r.id = rp.role_id
WHERE r.name = 'customer';

-- 4. Quotations table for Step 4 & Step 5 (diagnosis estimation, discount approval, customer approval)
CREATE TABLE IF NOT EXISTS quotations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  quotation_number VARCHAR(30) NOT NULL,
  job_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  labor_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  parts_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_requested DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_approved DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none',
  discount_reason VARCHAR(255) NULL,
  discount_requested_by INT UNSIGNED NULL,
  discount_approved_by INT UNSIGNED NULL,
  discount_approved_at DATETIME NULL,
  tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  grand_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('draft','pending_discount','sent','approved','rejected') NOT NULL DEFAULT 'draft',
  customer_response_by INT UNSIGNED NULL,
  customer_response_at DATETIME NULL,
  confirmation_method ENUM('portal','phone','in_person') NULL,
  confirmation_operator_id INT UNSIGNED NULL,
  confirmation_evidence VARCHAR(255) NULL,
  notes VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_quot_number (quotation_number),
  UNIQUE KEY uq_quot_job (job_id),
  KEY idx_quot_cust (customer_id),
  KEY idx_quot_status (status),
  CONSTRAINT fk_quot_cust FOREIGN KEY (customer_id) REFERENCES customers(id),
  CONSTRAINT fk_quot_job FOREIGN KEY (job_id) REFERENCES job_cards(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Expenses approval columns (idempotent per-column via information_schema)
SET @col_exp_status = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'approval_status');
SET @sql = IF(@col_exp_status = 0, "ALTER TABLE expenses ADD COLUMN approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved' AFTER recorded_by", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exp_app_by = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'expenses' AND COLUMN_NAME = 'approved_by');
SET @sql = IF(@col_exp_app_by = 0, "ALTER TABLE expenses ADD COLUMN approved_by INT UNSIGNED NULL AFTER approval_status, ADD COLUMN approved_at DATETIME NULL AFTER approved_by, ADD COLUMN approval_notes VARCHAR(255) NULL AFTER approved_at", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. Invoices discount approval columns (idempotent)
SET @col_inv_disc = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND COLUMN_NAME = 'discount_approved_by');
SET @sql = IF(@col_inv_disc = 0, "ALTER TABLE invoices ADD COLUMN discount_requested DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER discount, ADD COLUMN discount_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none' AFTER discount_requested, ADD COLUMN discount_reason VARCHAR(500) NULL AFTER discount_status, ADD COLUMN discount_requested_by INT UNSIGNED NULL AFTER discount_reason, ADD COLUMN discount_approved_by INT UNSIGNED NULL AFTER discount_requested_by, ADD COLUMN discount_approved_at DATETIME NULL AFTER discount_approved_by", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 7. Job cards claim_ticket_hash and finance_clear columns (idempotent per-column)
SET @col_jc_hash = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'job_cards' AND COLUMN_NAME = 'claim_ticket_hash');
SET @sql = IF(@col_jc_hash = 0, "ALTER TABLE job_cards ADD COLUMN claim_ticket_hash CHAR(64) NULL AFTER claim_ticket_number, ADD INDEX idx_jc_ticket_hash (claim_ticket_hash)", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_jc_fc = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'job_cards' AND COLUMN_NAME = 'finance_clear');
SET @sql = IF(@col_jc_fc = 0, "ALTER TABLE job_cards ADD COLUMN finance_clear TINYINT(1) NOT NULL DEFAULT 0 AFTER finance_status", 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE job_cards SET finance_clear = 1 WHERE finance_status = 'Cleared' AND finance_clear = 0;

-- 8. Ensure sms_logs.status supports 'delivered'
ALTER TABLE sms_logs MODIFY status ENUM('sent','queued','delivered','failed') NOT NULL DEFAULT 'sent';
