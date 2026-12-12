-- ============================================================================
-- Alpha Garage Management System — Unified INSERT Statements (Seed & Demo)
-- Safe to review/import into garage_management_system
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

USE `garage_management_system`;

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/database.sql (11 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT INTO audit_chain_head (id, last_id, last_hash) VALUES (1, 0, REPEAT('0', 64));

INSERT INTO roles (name, label, description) VALUES
 ('administrator','Administrator','Full system access, user management, audit logs'),
 ('receptionist','Receptionist','Customers, vehicles, job cards, invoices, payments'),
 ('mechanic','Mechanic','Works on assigned job cards'),
 ('inventory_manager','Inventory Manager','Spare parts, stock and issuing'),
 ('accountant','Accountant','Invoices, payments and financial reports'),
 ('customer','Customer','Public website account without staff dashboard access');

INSERT INTO permissions (code, module, label) VALUES
 ('dashboard.view','Dashboard','View dashboard'),
 ('customers.view','Customers','View customers'),
 ('customers.manage','Customers','Create and edit customers'),
 ('customers.deactivate','Customers','Deactivate / reactivate customers'),
 ('vehicles.view','Vehicles','View vehicles'),
 ('vehicles.manage','Vehicles','Create and edit vehicles'),
 ('jobs.view_all','Job cards','View all job cards'),
 ('jobs.view_assigned','Job cards','View only job cards assigned to me'),
 ('jobs.create','Job cards','Create job cards'),
 ('jobs.edit','Job cards','Edit job card details and cancel jobs'),
 ('jobs.assign','Job cards','Assign mechanics'),
 ('jobs.progress','Job cards','Update status, notes and labor'),
 ('jobs.request_parts','Job cards','Request spare parts'),
 ('mechanics.view','Mechanics','View mechanics'),
 ('mechanics.manage','Mechanics','Edit mechanic profiles'),
 ('inventory.view','Inventory','View spare parts'),
 ('inventory.manage','Inventory','Create and edit spare parts'),
 ('inventory.stock','Inventory','Record purchases and stock adjustments'),
 ('inventory.issue','Inventory','Issue parts to job cards'),
 ('invoices.view','Invoices','View invoices'),
 ('invoices.create','Invoices','Generate invoices'),
 ('invoices.edit','Invoices','Edit invoice discount / sync from job'),
 ('payments.view','Payments','View payments'),
 ('payments.record','Payments','Record payments'),
 ('payments.refund','Payments','Authorise refunds'),
 ('expenses.view','Expenses','View recorded operating expenses'),
 ('expenses.manage','Expenses','Record operating expenses'),
 ('reports.view','Reports','Operational reports'),
 ('reports.financial','Reports','Financial reports'),
 ('reports.inventory','Reports','Inventory reports'),
 ('services.view','Services','View service catalog'),
 ('services.manage','Services','Create and edit garage services'),
 ('suppliers.view','Suppliers','View suppliers'),
 ('suppliers.manage','Suppliers','Create and edit suppliers'),
 ('appointments.view','Appointments','View service appointments'),
 ('appointments.manage','Appointments','Create, update and convert appointments'),
 ('appointments.manager_approve','appointments','Manager approval of service bookings'),
 ('jobs.finance_clear','job_cards','Review and clear job card financial billing'),
 ('jobs.release_vehicle','job_cards','Release finished vehicle to customer upon claim ticket'),
 ('jobs.manager_deliver','job_cards','Manager final sign-off and vehicle delivery completion'),
 ('sms.view_logs','notifications','View SMS notification dispatch logs'),
 ('users.manage','Administration','Manage users'),
 ('roles.manage','Administration','Manage role permissions'),
 ('settings.manage','Administration','Manage garage settings'),
 ('audit.view','Administration','View and export audit logs');

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name = 'administrator';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','customers.view','customers.manage','vehicles.view','vehicles.manage','jobs.view_all','jobs.create',
  'jobs.edit','jobs.assign','mechanics.view','invoices.view','invoices.create','invoices.edit','payments.view',
  'payments.record','reports.view','services.view','appointments.view','appointments.manage','suppliers.view','jobs.release_vehicle') WHERE r.name = 'receptionist';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','vehicles.view','jobs.view_assigned','jobs.progress','jobs.request_parts','inventory.view','services.view')
 WHERE r.name = 'mechanic';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','inventory.view','inventory.manage','inventory.stock','inventory.issue','jobs.view_all',
  'reports.inventory','suppliers.view','suppliers.manage') WHERE r.name = 'inventory_manager';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','customers.view','invoices.view','payments.view','payments.record','reports.view',
  'reports.financial','expenses.view','expenses.manage','jobs.finance_clear') WHERE r.name = 'accountant';

INSERT INTO garage_settings (setting_key, setting_value) VALUES
 ('garage_name','Alpha Garage'),
 ('garage_address','Bole Road, Addis Ababa, Ethiopia'),
 ('garage_phone','+251 11 000 0000'),
 ('garage_email','info@autopro-garage.example'),
 ('currency','ETB'),
 ('tax_rate','15'),
 ('labor_hourly_rate','350'),
 ('invoice_due_days','14'),
 ('payment_methods','Cash,Bank Transfer,Telebirr,Chapa,Card'),
 ('invoice_footer','Thank you for choosing us. Parts are covered by the supplier warranty; labor is guaranteed for 30 days.');

INSERT INTO services (code, name, category, description, standard_price, estimated_hours) VALUES
 ('SRV-ENG-001', 'Full Engine Diagnostic Scan', 'Diagnostics', 'Comprehensive OBD-II diagnostics, sensor check and report', 750.00, 1.00),
 ('SRV-MAINT-001', 'Complete Oil & Filter Service', 'Maintenance', 'Engine oil drain & refill with premium synthetic oil and OEM filter', 1200.00, 1.00),
 ('SRV-BRK-001', 'Front Brake Pad Replacement & Rotor Check', 'Brakes', 'Inspect rotors and replace front disc brake pads', 950.00, 1.50),
 ('SRV-BRK-002', 'Brake Fluid Flush & Bleed', 'Brakes', 'Complete brake hydraulic fluid flush and pressure bleed', 600.00, 1.00),
 ('SRV-SUSP-001', 'Wheel Alignment & Balancing (4 Wheels)', 'Suspension', 'Computerized 4-wheel laser alignment and dynamic balancing', 850.00, 1.50),
 ('SRV-AC-001', 'Air Conditioning Re-gas & Leak Test', 'AC & Heating', 'R134a evacuation, nitrogen leak test and precision refrigerant recharge', 1100.00, 1.25),
 ('SRV-TRN-001', 'Automatic Transmission Fluid Service', 'Transmission', 'Transmission fluid flush, pan gasket replacement and road test', 1800.00, 2.00),
 ('SRV-ELE-001', 'Battery & Charging System Health Test', 'Electrical', 'Battery conductance load test, alternator and starter health test', 450.00, 0.75);

INSERT INTO suppliers (code, name, contact_person, phone, email, address) VALUES
 ('SUP-BOSCH', 'Bosch Auto Parts Ethiopia', 'Mulugeta Tadesse', '+251 11 661 2233', 'sales@bosch-eth.example', 'Bole Subcity, Addis Ababa'),
 ('SUP-DENSO', 'Denso Filtration & Electronics', 'Hiwot Bekele', '+251 11 552 4411', 'info@denso-eth.example', 'Kality Industrial Zone, Addis Ababa'),
 ('SUP-BREMBO', 'Brembo Brake Systems Direct', 'Yonas Alemu', '+251 11 440 9988', 'support@brembo-direct.example', 'Akaki Kality, Addis Ababa'),
 ('SUP-SHELL', 'National Lubricants & Oils Supply', 'Dawit Kebede', '+251 11 278 1122', 'orders@natlubricants.example', 'Mexico Square, Addis Ababa');

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/database-demo.sql (11 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT INTO audit_chain_head (id, last_id, last_hash) VALUES (1, 0, REPEAT('0', 64));

INSERT INTO roles (name, label, description) VALUES
 ('administrator','Administrator','Full system access, user management, audit logs'),
 ('receptionist','Receptionist','Customers, vehicles, job cards, invoices, payments'),
 ('mechanic','Mechanic','Works on assigned job cards'),
 ('inventory_manager','Inventory Manager','Spare parts, stock and issuing'),
 ('accountant','Accountant','Invoices, payments and financial reports'),
 ('customer','Customer','Public website account without staff dashboard access');

INSERT INTO permissions (code, module, label) VALUES
 ('dashboard.view','Dashboard','View dashboard'),
 ('customers.view','Customers','View customers'),
 ('customers.manage','Customers','Create and edit customers'),
 ('customers.deactivate','Customers','Deactivate / reactivate customers'),
 ('vehicles.view','Vehicles','View vehicles'),
 ('vehicles.manage','Vehicles','Create and edit vehicles'),
 ('jobs.view_all','Job cards','View all job cards'),
 ('jobs.view_assigned','Job cards','View only job cards assigned to me'),
 ('jobs.create','Job cards','Create job cards'),
 ('jobs.edit','Job cards','Edit job card details and cancel jobs'),
 ('jobs.assign','Job cards','Assign mechanics'),
 ('jobs.progress','Job cards','Update status, notes and labor'),
 ('jobs.request_parts','Job cards','Request spare parts'),
 ('mechanics.view','Mechanics','View mechanics'),
 ('mechanics.manage','Mechanics','Edit mechanic profiles'),
 ('inventory.view','Inventory','View spare parts'),
 ('inventory.manage','Inventory','Create and edit spare parts'),
 ('inventory.stock','Inventory','Record purchases and stock adjustments'),
 ('inventory.issue','Inventory','Issue parts to job cards'),
 ('invoices.view','Invoices','View invoices'),
 ('invoices.create','Invoices','Generate invoices'),
 ('invoices.edit','Invoices','Edit invoice discount / sync from job'),
 ('payments.view','Payments','View payments'),
 ('payments.record','Payments','Record payments'),
 ('payments.refund','Payments','Authorise refunds'),
 ('expenses.view','Expenses','View recorded operating expenses'),
 ('expenses.manage','Expenses','Record operating expenses'),
 ('reports.view','Reports','Operational reports'),
 ('reports.financial','Reports','Financial reports'),
 ('reports.inventory','Reports','Inventory reports'),
 ('services.view','Services','View service catalog'),
 ('services.manage','Services','Create and edit garage services'),
 ('suppliers.view','Suppliers','View suppliers'),
 ('suppliers.manage','Suppliers','Create and edit suppliers'),
 ('appointments.view','Appointments','View service appointments'),
 ('appointments.manage','Appointments','Create, update and convert appointments'),
 ('users.manage','Administration','Manage users'),
 ('roles.manage','Administration','Manage role permissions'),
 ('settings.manage','Administration','Manage garage settings'),
 ('audit.view','Administration','View and export audit logs');

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name = 'administrator';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','customers.view','customers.manage','vehicles.view','vehicles.manage','jobs.view_all','jobs.create',
  'jobs.edit','jobs.assign','mechanics.view','invoices.view','invoices.create','invoices.edit','payments.view',
  'payments.record','reports.view','services.view','appointments.view','appointments.manage','suppliers.view') WHERE r.name = 'receptionist';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','vehicles.view','jobs.view_assigned','jobs.progress','jobs.request_parts','inventory.view','services.view')
 WHERE r.name = 'mechanic';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','inventory.view','inventory.manage','inventory.stock','inventory.issue','jobs.view_all',
  'reports.inventory','suppliers.view','suppliers.manage') WHERE r.name = 'inventory_manager';

INSERT INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','customers.view','invoices.view','payments.view','payments.record','reports.view',
  'reports.financial','expenses.view','expenses.manage') WHERE r.name = 'accountant';

INSERT INTO garage_settings (setting_key, setting_value) VALUES
 ('garage_name','Alpha Garage'),
 ('garage_address','Bole Road, Addis Ababa, Ethiopia'),
 ('garage_phone','+251 11 000 0000'),
 ('garage_email','info@autopro-garage.example'),
 ('currency','ETB'),
 ('tax_rate','15'),
 ('labor_hourly_rate','350'),
 ('invoice_due_days','14'),
 ('payment_methods','Cash,Bank Transfer,Telebirr,Chapa,Card'),
 ('invoice_footer','Thank you for choosing us. Parts are covered by the supplier warranty; labor is guaranteed for 30 days.');

INSERT INTO services (code, name, category, description, standard_price, estimated_hours) VALUES
 ('SRV-ENG-001', 'Full Engine Diagnostic Scan', 'Diagnostics', 'Comprehensive OBD-II diagnostics, sensor check and report', 750.00, 1.00),
 ('SRV-MAINT-001', 'Complete Oil & Filter Service', 'Maintenance', 'Engine oil drain & refill with premium synthetic oil and OEM filter', 1200.00, 1.00),
 ('SRV-BRK-001', 'Front Brake Pad Replacement & Rotor Check', 'Brakes', 'Inspect rotors and replace front disc brake pads', 950.00, 1.50),
 ('SRV-BRK-002', 'Brake Fluid Flush & Bleed', 'Brakes', 'Complete brake hydraulic fluid flush and pressure bleed', 600.00, 1.00),
 ('SRV-SUSP-001', 'Wheel Alignment & Balancing (4 Wheels)', 'Suspension', 'Computerized 4-wheel laser alignment and dynamic balancing', 850.00, 1.50),
 ('SRV-AC-001', 'Air Conditioning Re-gas & Leak Test', 'AC & Heating', 'R134a evacuation, nitrogen leak test and precision refrigerant recharge', 1100.00, 1.25),
 ('SRV-TRN-001', 'Automatic Transmission Fluid Service', 'Transmission', 'Transmission fluid flush, pan gasket replacement and road test', 1800.00, 2.00),
 ('SRV-ELE-001', 'Battery & Charging System Health Test', 'Electrical', 'Battery conductance load test, alternator and starter health test', 450.00, 0.75);

INSERT INTO suppliers (code, name, contact_person, phone, email, address) VALUES
 ('SUP-BOSCH', 'Bosch Auto Parts Ethiopia', 'Mulugeta Tadesse', '+251 11 661 2233', 'sales@bosch-eth.example', 'Bole Subcity, Addis Ababa'),
 ('SUP-DENSO', 'Denso Filtration & Electronics', 'Hiwot Bekele', '+251 11 552 4411', 'info@denso-eth.example', 'Kality Industrial Zone, Addis Ababa'),
 ('SUP-BREMBO', 'Brembo Brake Systems Direct', 'Yonas Alemu', '+251 11 440 9988', 'support@brembo-direct.example', 'Akaki Kality, Addis Ababa'),
 ('SUP-SHELL', 'National Lubricants & Oils Supply', 'Dawit Kebede', '+251 11 278 1122', 'orders@natlubricants.example', 'Mexico Square, Addis Ababa');

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/20261108_expense_ledger.sql (3 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, label) VALUES
  ('expenses.view', 'Expenses', 'View recorded operating expenses'),
  ('expenses.manage', 'Expenses', 'Record operating expenses');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
  WHERE r.name = 'administrator' AND p.code IN ('expenses.view', 'expenses.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
  WHERE r.name = 'accountant' AND p.code IN ('expenses.view', 'expenses.manage');

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/20261121_create_videos_table.sql (3 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, label) VALUES
('videos.view', 'Media', 'View video management'),
('videos.manage', 'Media', 'Create, edit, delete, and publish videos');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, p.id FROM permissions p WHERE p.code IN ('videos.view', 'videos.manage');

INSERT INTO videos (title, slug, description, category, source_type, youtube_id, youtube_url, duration, is_published, sort_order, views_count)
VALUES
(
    'Precision ECU Diagnostic Scan & Calibration Workflow',
    'precision-ecu-diagnostic-scan-calibration-workflow',
    'Experience our certified technicians performing full-spectrum OBD-II and ECU diagnostic scans using industry-leading Autel and Bosch diagnostic computers to detect subtle powertrain anomalies.',
    'Diagnostics',
    'youtube',
    'aCsBOLfFPpU',
    'https://www.youtube.com/watch?v=aCsBOLfFPpU',
    '08:45',
    1,
    1,
    142
),
(
    'V8 Twin-Turbo Engine Rebuild & Cylinder Honing',
    'v8-twin-turbo-engine-rebuild-cylinder-honing',
    'Step inside our cleanroom engine rebuild bay as master mechanics tear down, measure micrometers, hone cylinders, and torque rod bearings on a twin-turbocharged high-performance engine.',
    'Engine & Transmission',
    'youtube',
    'G7LnT4Vyc4E',
    'https://www.youtube.com/watch?v=G7LnT4Vyc4E',
    '14:20',
    1,
    2,
    289
),
(
    'Hybrid & Electric Vehicle Battery Health Inspection',
    'hybrid-electric-vehicle-battery-health-inspection',
    'Deep-dive into high-voltage pack safety isolation, cell balancing diagnostics, and thermal management fluid service for modern hybrid and fully electric European vehicles.',
    'Electrical & Battery',
    'youtube',
    'x6s43CxHys8',
    'https://www.youtube.com/watch?v=x6s43CxHys8',
    '06:15',
    1,
    3,
    98
),
(
    'Ultra-Gloss Multi-Stage Paint Correction & 9H Ceramic Shield',
    'ultra-gloss-multi-stage-paint-correction-ceramic-shield',
    'Watch our detailing artisans eliminate swirl marks through dual-action rotary polishers before infusing an aerospace-grade 9H hydrophobic ceramic coating.',
    'Detailing & Ceramic',
    'youtube',
    'zkwrQ8ybeS0',
    'https://www.youtube.com/watch?v=zkwrQ8ybeS0',
    '11:30',
    1,
    4,
    365
)
ON DUPLICATE KEY UPDATE title = VALUES(title);

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/20261122_manual_payment_system.sql (4 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, label) VALUES
('payments.verify', 'Payments', 'Verify and approve manual customer payment submissions'),
('payments.methods', 'Payments', 'Manage manual payment methods and account status');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
WHERE r.name = 'administrator' AND p.code IN ('payments.verify', 'payments.methods');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'payments.verify'
WHERE r.name = 'accountant';

INSERT INTO payment_methods (code, name, name_am, type, bank_name, account_name, account_number, phone_number, instructions, instructions_am, is_active, requires_reference, requires_screenshot, display_order)
VALUES
('cbe', 'Commercial Bank of Ethiopia (CBE)', 'የኢትዮጵያ ንግድ ባንክ (CBE)', 'bank', 'Commercial Bank of Ethiopia', 'ALPHA GARAGE PLC', '1000123456789', NULL, 'Transfer via CBE Mobile Banking, CBE Birr, or branch deposit. Enter transaction reference and upload screenshot.', 'በኢትዮጵያ ንግድ ባንክ ሞባይል ባንኪንግ ወይም ቅርንጫፍ ገቢ ያድርጉ እና የደረሰኝ ቁጥር በማስገባት ስክሪንሾት ይላኩ።', 1, 1, 1, 1),
('telebirr', 'Telebirr (Ethio Telecom)', 'ቴሌብር (ኢትዮ ቴሌኮም)', 'mobile_money', NULL, 'ALPHA GARAGE PLC', NULL, '0911002233', 'Pay via Telebirr app or *127# to merchant number 0911002233. Upload SMS or app screenshot.', 'በቴሌብር መተግበሪያ ወይም በ *127# ወደ 0911002233 ይላኩ። የክፍያ ስክሪንሾት ወይም SMS ማረጋገጫ ይላኩ።', 1, 1, 1, 2),
('boa', 'Bank of Abyssinia', 'አቢሲኒያ ባንክ', 'bank', 'Bank of Abyssinia', 'ALPHA GARAGE PLC', '2000987654321', NULL, 'Transfer via Apollo or BOA Mobile Banking. Upload transaction screenshot.', 'በአቢሲኒያ ባንክ አፖሎ ወይም ሞባይል ባንኪንግ ገቢ ያድርጉ እና የደረሰኝ ስክሪንሾት ይላኩ።', 1, 1, 1, 3),
('awash', 'Awash Bank', 'አዋሽ ባንክ', 'bank', 'Awash Bank', 'ALPHA GARAGE PLC', '01304567891000', NULL, 'Transfer via Awash Birr Pro or Awash Online. Upload payment receipt.', 'በአዋሽ ብር ወይም አዋሽ ሞባይል ባንኪንግ ገቢ ያድርጉ እና የደረሰኝ ስክሪንሾት ይላኩ።', 1, 1, 1, 4),
('dashen', 'Dashen Bank', 'ዳሸን ባንክ', 'bank', 'Dashen Bank', 'ALPHA GARAGE PLC', '5012345678011', NULL, 'Transfer via Amole or Dashen Mobile App. Upload transaction proof.', 'በዳሸን ባንክ አሞሌ ወይም ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 5),
('mpesa', 'M-Pesa (Safaricom)', 'ኤም-ፔሳ (ሳፋሪኮም)', 'mobile_money', NULL, 'ALPHA GARAGE PLC', NULL, '0711002233', 'Pay via M-Pesa Safaricom to till number 0711002233. Upload confirmation SMS or app screenshot.', 'በኤም-ፔሳ ሳፋሪኮም ወደ 0711002233 ይላኩ። የክፍያ ማረጋገጫ SMS ወይም ስክሪንሾት ይላኩ።', 1, 1, 1, 6),
('cbe_birr', 'CBE Birr', 'ሲቢኢ ብር', 'mobile_money', NULL, 'ALPHA GARAGE PLC', NULL, '0922003344', 'Pay via CBE Birr to 0922003344. Upload transaction screenshot.', 'በሲቢኢ ብር ወደ 0922003344 ይላኩ። የግብይት ስክሪንሾት ይላኩ።', 1, 1, 1, 7),
('amole', 'Amole (Dashen)', 'አሞሌ (ዳሸን)', 'mobile_money', NULL, 'ALPHA GARAGE PLC', NULL, '0933004455', 'Pay via Amole wallet to 0933004455. Upload confirmation screenshot.', 'በአሞሌ ወደ 0933004455 ይላኩ። የማረጋገጫ ስክሪንሾት ይላኩ።', 1, 1, 1, 8),
('hibret', 'Hibret Bank (United Bank)', 'ህብረት ባንክ', 'bank', 'Hibret Bank', 'ALPHA GARAGE PLC', '1010101010101', NULL, 'Transfer via Hibret Bank Mobile. Upload payment receipt.', 'በህብረት ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ደረሰኝ ይላኩ።', 1, 1, 1, 9),
('wegagen', 'Wegagen Bank', 'ወጋገን ባንክ', 'bank', 'Wegagen Bank', 'ALPHA GARAGE PLC', '0812345678901', NULL, 'Transfer via Wegagen Mobile Banking. Upload payment slip.', 'በወጋገን ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ደረሰኝ ይላኩ።', 1, 1, 1, 10),
('nib', 'Nib International Bank', 'ንብ ኢንተርናሽናል ባንክ', 'bank', 'Nib International Bank', 'ALPHA GARAGE PLC', '7001234567890', NULL, 'Transfer via Nib Mobile Banking. Upload payment receipt.', 'በንብ ኢንተርናሽናል ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ደረሰኝ ይላኩ።', 1, 1, 1, 11),
('coopbank', 'Cooperative Bank of Oromia (Coopbank)', 'የኦሮሚያ ህብረት ስራ ባንክ', 'bank', 'Cooperative Bank of Oromia', 'ALPHA GARAGE PLC', '1000023456781', NULL, 'Transfer via Coopnet / CoopApp. Upload payment proof.', 'በኦሮሚያ ህብረት ስራ ባንክ ኩፕኔት ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 12),
('oromia_bank', 'Oromia Bank', 'ኦሮሚያ ባንክ', 'bank', 'Oromia Bank', 'ALPHA GARAGE PLC', '1234567890123', NULL, 'Transfer via Oromia Bank Mobile. Upload payment receipt.', 'በኦሮሚያ ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ደረሰኝ ይላኩ።', 1, 1, 1, 13),
('zemen', 'Zemen Bank', 'ዘመን ባንክ', 'bank', 'Zemen Bank', 'ALPHA GARAGE PLC', '3001234567890', NULL, 'Transfer via Zemen Mobile Banking. Upload transaction proof.', 'በዘመን ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 14),
('amhara_bank', 'Amhara Bank', 'አማራ ባንክ', 'bank', 'Amhara Bank', 'ALPHA GARAGE PLC', '4001234567890', NULL, 'Transfer via Amhara Bank Mobile. Upload transaction proof.', 'በአማራ ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 15),
('enat_bank', 'Enat Bank', 'እናት ባንክ', 'bank', 'Enat Bank', 'ALPHA GARAGE PLC', '5001234567890', NULL, 'Transfer via Enat Bank Mobile. Upload payment receipt.', 'በእናት ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ደረሰኝ ይላኩ።', 1, 1, 1, 16),
('bunna_bank', 'Bunna Bank', 'ቡና ባንክ', 'bank', 'Bunna Bank', 'ALPHA GARAGE PLC', '6001234567890', NULL, 'Transfer via Bunna Mobile Banking. Upload payment proof.', 'በቡና ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 17),
('berhan_bank', 'Berhan Bank', 'ብርሃን ባንክ', 'bank', 'Berhan Bank', 'ALPHA GARAGE PLC', '7009876543210', NULL, 'Transfer via Berhan Mobile. Upload payment receipt.', 'በብርሃን ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ደረሰኝ ይላኩ።', 1, 1, 1, 18),
('lion_bank', 'Lion International Bank', 'አንበሳ ኢንተርናሽናል ባንክ', 'bank', 'Lion International Bank', 'ALPHA GARAGE PLC', '8001234567890', NULL, 'Transfer via Anbessa Mobile. Upload payment proof.', 'በአንበሳ ኢንተርናሽናል ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 19),
('addis_bank', 'Addis International Bank', 'አዲስ ኢንተርናሽናል ባንክ', 'bank', 'Addis International Bank', 'ALPHA GARAGE PLC', '9001234567890', NULL, 'Transfer via Addis Bank Mobile. Upload payment proof.', 'በአዲስ ኢንተርናሽናል ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 20),
('goh_bank', 'Goh Betoch Bank', 'ጎህ ቤቶች ባንክ', 'bank', 'Goh Betoch Bank', 'ALPHA GARAGE PLC', '1101234567890', NULL, 'Transfer via Goh Bank Mobile. Upload payment proof.', 'በጎህ ቤቶች ባንክ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 21),
('tsehay_bank', 'Tsehay Bank', 'ፀሐይ ባንክ', 'bank', 'Tsehay Bank', 'ALPHA GARAGE PLC', '1201234567890', NULL, 'Transfer via Tsehay Bank Mobile. Upload payment proof.', 'በፀሐይ ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 22),
('siinqee_bank', 'Siinqee Bank', 'ሲንቄ ባንክ', 'bank', 'Siinqee Bank', 'ALPHA GARAGE PLC', '1301234567890', NULL, 'Transfer via Siinqee Bank Mobile. Upload payment proof.', 'በሲንቄ ባንክ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 23),
('global_bank', 'Global Bank Ethiopia', 'ግሎባል ባንክ ኢትዮጵያ', 'bank', 'Global Bank Ethiopia', 'ALPHA GARAGE PLC', '1401234567890', NULL, 'Transfer via Global Bank Mobile. Upload payment proof.', 'በግሎባል ባንክ ኢትዮጵያ ሞባይል ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 24),
('hijra_bank', 'Hijra Bank', 'ሂጅራ ባንክ', 'bank', 'Hijra Bank', 'ALPHA GARAGE PLC', '1501234567890', NULL, 'Transfer via Hijra Interest-Free Banking. Upload payment proof.', 'በሂጅራ ባንክ ወለድ አልባ የባንክ አገልግሎት ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 25),
('zamzam_bank', 'ZamZam Bank', 'ዘምዘም ባንክ', 'bank', 'ZamZam Bank', 'ALPHA GARAGE PLC', '1601234567890', NULL, 'Transfer via ZamZam Sharia Banking. Upload payment proof.', 'በዘምዘም ባንክ ሸሪዓ ባንኪንግ ገቢ ያድርጉ እና ማረጋገጫ ይላኩ።', 1, 1, 1, 26),
('cash', 'Cash (Over-the-Counter)', 'ጥሬ ገንዘብ (በቀጥታ)', 'cash', NULL, 'ALPHA GARAGE Front Desk', NULL, NULL, 'Pay directly in cash at the ALPHA GARAGE reception desk. An official verified receipt will be issued.', 'በአልፋ ጋራዥ የፊት ዴስክ በቀጥታ በጥሬ ገንዘብ ይክፈሉ። የደረሰኝ ማረጋገጫ ይሰጥዎታል።', 1, 0, 0, 27)
ON DUPLICATE KEY UPDATE
name = VALUES(name),
name_am = VALUES(name_am),
instructions = VALUES(instructions),
instructions_am = VALUES(instructions_am);

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/20261122_payment_system_enhancements.sql (1 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO payment_active_references (payment_method_id, transaction_reference, submission_id, created_at)
SELECT payment_method_id, transaction_reference, id, created_at
FROM payment_submissions
WHERE status IN ('pending_verification', 'under_review', 'verified')
  AND transaction_reference IS NOT NULL
  AND transaction_reference != '';

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/20261130_rbac_company_manager_workflow.sql (6 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, label) VALUES
  ('appointments.approve', 'Appointments', 'Approve standard service appointments'),
  ('quotations.approve', 'Quotations', 'Approve or reject service quotations'),
  ('quotations.approve_discount', 'Quotations', 'Approve or reject quotation discounts'),
  ('invoices.approve_discount', 'Invoices', 'Approve or reject invoice discounts'),
  ('expenses.approve', 'Expenses', 'Approve or reject operating expenses'),
  ('reports.performance', 'Reports', 'Mechanic and workshop performance reports');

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

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/enterprise_upgrade.sql (6 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO permissions (code, module, label) VALUES
  ('services.view', 'Services', 'View service catalog'),
  ('services.manage', 'Services', 'Create and edit garage services'),
  ('suppliers.view', 'Suppliers', 'View suppliers'),
  ('suppliers.manage', 'Suppliers', 'Create and edit suppliers'),
  ('appointments.view', 'Appointments', 'View service appointments'),
  ('appointments.manage', 'Appointments', 'Create, update and convert appointments');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
  WHERE r.name = 'administrator' AND p.code IN ('services.view','services.manage','suppliers.view','suppliers.manage','appointments.view','appointments.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
  WHERE r.name = 'receptionist' AND p.code IN ('services.view','appointments.view','appointments.manage','suppliers.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
  WHERE r.name = 'inventory_manager' AND p.code IN ('suppliers.view','suppliers.manage');

INSERT IGNORE INTO services (code, name, category, description, standard_price, estimated_hours) VALUES
  ('SRV-ENG-001', 'Full Engine Diagnostic Scan', 'Diagnostics', 'Comprehensive OBD-II diagnostics, sensor check and report', 750.00, 1.00),
  ('SRV-MAINT-001', 'Complete Oil & Filter Service', 'Maintenance', 'Engine oil drain & refill with premium synthetic oil and OEM filter', 1200.00, 1.00),
  ('SRV-BRK-001', 'Front Brake Pad Replacement & Rotor Check', 'Brakes', 'Inspect rotors and replace front disc brake pads', 950.00, 1.50),
  ('SRV-BRK-002', 'Brake Fluid Flush & Bleed', 'Brakes', 'Complete brake hydraulic fluid flush and pressure bleed', 600.00, 1.00),
  ('SRV-SUSP-001', 'Wheel Alignment & Balancing (4 Wheels)', 'Suspension', 'Computerized 4-wheel laser alignment and dynamic balancing', 850.00, 1.50),
  ('SRV-AC-001', 'Air Conditioning Re-gas & Leak Test', 'AC & Heating', 'R134a evacuation, nitrogen leak test and precision refrigerant recharge', 1100.00, 1.25),
  ('SRV-TRN-001', 'Automatic Transmission Fluid Service', 'Transmission', 'Transmission fluid flush, pan gasket replacement and road test', 1800.00, 2.00),
  ('SRV-ELE-001', 'Battery & Charging System Health Test', 'Electrical', 'Battery conductance load test, alternator and starter health test', 450.00, 0.75);

INSERT IGNORE INTO suppliers (code, name, contact_person, phone, email, address) VALUES
  ('SUP-BOSCH', 'Bosch Auto Parts Ethiopia', 'Mulugeta Tadesse', '+251 11 661 2233', 'sales@bosch-eth.example', 'Bole Subcity, Addis Ababa'),
  ('SUP-DENSO', 'Denso Filtration & Electronics', 'Hiwot Bekele', '+251 11 552 4411', 'info@denso-eth.example', 'Kality Industrial Zone, Addis Ababa'),
  ('SUP-BREMBO', 'Brembo Brake Systems Direct', 'Yonas Alemu', '+251 11 440 9988', 'support@brembo-direct.example', 'Akaki Kality, Addis Ababa'),
  ('SUP-SHELL', 'National Lubricants & Oils Supply', 'Dawit Kebede', '+251 11 278 1122', 'orders@natlubricants.example', 'Mexico Square, Addis Ababa');

-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/migrations/password_resets.sql (2 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO roles (name, label, description) VALUES
  ('customer', 'Customer', 'Vehicle owner with access to service booking and repair history');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r CROSS JOIN permissions p
  WHERE r.name = 'customer' AND p.code IN ('dashboard.view', 'vehicles.view', 'appointments.view', 'appointments.manage');

SET FOREIGN_KEY_CHECKS = 1;
