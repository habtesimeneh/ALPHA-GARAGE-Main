-- ============================================================================
-- Alpha Garage Management System — Complete Single-File Import
-- 1) Select your database in phpMyAdmin (e.g. if0_43674933_alphagarage)
-- 2) Import this file directly (37 Tables first, then Seed Data)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- Alpha Garage Management System — Complete Schema (37 Tables)
-- InnoDB / utf8mb4_unicode_ci
-- ============================================================================







-- ----------------------------------------------------------------------------
-- 1. Table: `schema_migrations`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `checksum` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Table: `garage_settings`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `garage_settings` (
  `setting_key` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `updated_by` int(10) unsigned DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Table: `roles`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Table: `permissions`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `permissions` (
  `id` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Table: `role_permissions`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` tinyint(3) unsigned NOT NULL,
  `permission_id` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  KEY `fk_rp_perm` (`permission_id`),
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Table: `users`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` tinyint(3) unsigned NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `avatar_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_token` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `remember_expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_users_role` (`role_id`),
  KEY `idx_users_remember_token` (`remember_token`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Table: `login_attempts`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `success` tinyint(1) NOT NULL DEFAULT '0',
  `attempted_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_la_user` (`username`,`attempted_at`),
  KEY `idx_la_ip` (`ip_address`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Table: `password_resets`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `idx_pr_user` (`user_id`),
  KEY `idx_pr_expires` (`expires_at`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Table: `customers`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `registered_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` int(10) unsigned DEFAULT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_cust_user` (`created_by`),
  KEY `idx_cust_name` (`full_name`),
  KEY `idx_cust_phone` (`phone`),
  KEY `idx_cust_user_id` (`user_id`),
  CONSTRAINT `fk_cust_linked_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cust_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Table: `customer_link_tokens`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_link_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clt_token_hash` (`token_hash`),
  KEY `idx_clt_user` (`user_id`),
  KEY `idx_clt_customer` (`customer_id`),
  KEY `idx_clt_expires` (`expires_at`),
  CONSTRAINT `fk_clt_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_clt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. Table: `vehicles`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `vehicles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` int(10) unsigned NOT NULL,
  `plate_number` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `make` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `year` smallint(5) unsigned DEFAULT NULL,
  `color` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `vin` varchar(17) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mileage` int(10) unsigned NOT NULL DEFAULT '0',
  `fuel_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Petrol',
  `vehicle_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Sedan',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `plate_number` (`plate_number`),
  UNIQUE KEY `vin` (`vin`),
  KEY `idx_veh_customer` (`customer_id`),
  KEY `idx_veh_cust_active` (`customer_id`,`is_active`),
  CONSTRAINT `fk_veh_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. Table: `services`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `services` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `standard_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `estimated_hours` decimal(4,2) NOT NULL DEFAULT '1.00',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_srv_cat` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. Table: `mechanics`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mechanics` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `specialty` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `availability` enum('available','busy','off_duty') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_mech_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. Table: `job_cards`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `job_cards` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `vehicle_id` int(10) unsigned NOT NULL,
  `mechanic_id` int(10) unsigned DEFAULT NULL,
  `date_received` date NOT NULL,
  `reported_problem` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `initial_condition` text COLLATE utf8mb4_unicode_ci,
  `diagnosis` text COLLATE utf8mb4_unicode_ci,
  `required_repairs` text COLLATE utf8mb4_unicode_ci,
  `labor_cost` decimal(12,2) NOT NULL DEFAULT '0.00',
  `estimated_completion` date DEFAULT NULL,
  `actual_completion` date DEFAULT NULL,
  `mileage_in` int(10) unsigned DEFAULT NULL,
  `status` enum('Pending','Diagnosing','Waiting for Parts','In Progress','Completed','Delivered','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `workflow_stage` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'assigned',
  `claim_ticket_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `claim_ticket_hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `work_completed_by` int(10) unsigned DEFAULT NULL,
  `work_completed_at` datetime DEFAULT NULL,
  `work_completion_notes` text COLLATE utf8mb4_unicode_ci,
  `finance_status` enum('Pending','Cleared','Payment Due') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `finance_clear` tinyint(1) NOT NULL DEFAULT '0',
  `finance_balance` decimal(12,2) NOT NULL DEFAULT '0.00',
  `finance_reviewed_by` int(10) unsigned DEFAULT NULL,
  `finance_reviewed_at` datetime DEFAULT NULL,
  `finance_notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_notified_at` datetime DEFAULT NULL,
  `vehicle_released_by` int(10) unsigned DEFAULT NULL,
  `vehicle_released_at` datetime DEFAULT NULL,
  `delivered_by` int(10) unsigned DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  `priority` enum('Low','Normal','High','Urgent') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Normal',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `job_number` (`job_number`),
  UNIQUE KEY `claim_ticket_number` (`claim_ticket_number`),
  KEY `fk_job_user` (`created_by`),
  KEY `idx_job_status` (`status`),
  KEY `idx_job_mech` (`mechanic_id`),
  KEY `idx_job_vehicle` (`vehicle_id`),
  KEY `idx_job_customer` (`customer_id`),
  KEY `idx_job_received` (`date_received`),
  KEY `idx_job_mech_status` (`mechanic_id`,`status`),
  KEY `idx_job_cust_status` (`customer_id`,`status`),
  KEY `idx_jc_workflow_stage` (`workflow_stage`),
  KEY `idx_claim_ticket` (`claim_ticket_number`),
  KEY `idx_jc_ticket_hash` (`claim_ticket_hash`),
  CONSTRAINT `fk_job_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_job_mech` FOREIGN KEY (`mechanic_id`) REFERENCES `mechanics` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_job_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_job_veh` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. Table: `suppliers`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `suppliers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contact_person` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_sup_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. Table: `spare_parts`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `spare_parts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `sku` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unit` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pcs',
  `quantity` int(11) NOT NULL DEFAULT '0',
  `reorder_level` int(11) NOT NULL DEFAULT '5',
  `unit_cost` decimal(12,2) NOT NULL DEFAULT '0.00',
  `unit_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `supplier` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supplier_id` int(10) unsigned DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sku` (`sku`),
  KEY `fk_sp_supplier` (`supplier_id`),
  KEY `idx_part_name` (`name`),
  KEY `idx_part_category` (`category`),
  CONSTRAINT `fk_sp_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ----------------------------------------------------------------------------
-- 17. Table: `appointments`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `appointment_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `vehicle_id` int(10) unsigned NOT NULL,
  `service_id` int(10) unsigned DEFAULT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `status` enum('scheduled','confirmed','in_progress','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'scheduled',
  `workflow_stage` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_reception',
  `manager_approved_by` int(10) unsigned DEFAULT NULL,
  `manager_approved_at` datetime DEFAULT NULL,
  `manager_notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `problem_description` text COLLATE utf8mb4_unicode_ci,
  `converted_job_id` int(10) unsigned DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `appointment_number` (`appointment_number`),
  KEY `fk_apt_veh` (`vehicle_id`),
  KEY `fk_apt_srv` (`service_id`),
  KEY `fk_apt_job` (`converted_job_id`),
  KEY `idx_apt_date` (`appointment_date`),
  KEY `idx_apt_status` (`status`),
  KEY `idx_apt_status_date` (`status`,`appointment_date`),
  KEY `idx_apt_cust_date_status` (`customer_id`,`appointment_date`,`status`),
  KEY `idx_workflow_stage` (`workflow_stage`),
  CONSTRAINT `fk_apt_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_apt_job` FOREIGN KEY (`converted_job_id`) REFERENCES `job_cards` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_apt_srv` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_apt_veh` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. Table: `job_services`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `job_services` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `service_id` int(10) unsigned DEFAULT NULL,
  `service_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `status` enum('Pending','In Progress','Completed','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `assigned_mechanic_id` int(10) unsigned DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_js_service` (`service_id`),
  KEY `fk_js_mech` (`assigned_mechanic_id`),
  KEY `idx_js_job` (`job_id`),
  CONSTRAINT `fk_js_job` FOREIGN KEY (`job_id`) REFERENCES `job_cards` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_js_mech` FOREIGN KEY (`assigned_mechanic_id`) REFERENCES `mechanics` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_js_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. Table: `job_updates`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `job_updates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned DEFAULT NULL,
  `update_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'status',
  `old_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `hours` decimal(6,2) DEFAULT NULL,
  `amount` decimal(12,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_ju_user` (`user_id`),
  KEY `idx_ju_job` (`job_id`,`created_at`),
  CONSTRAINT `fk_ju_job` FOREIGN KEY (`job_id`) REFERENCES `job_cards` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ju_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. Table: `part_requests`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `part_requests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `part_id` int(10) unsigned NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','issued','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `requested_by` int(10) unsigned DEFAULT NULL,
  `handled_by` int(10) unsigned DEFAULT NULL,
  `handled_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_pr_part` (`part_id`),
  KEY `fk_pr_req` (`requested_by`),
  KEY `fk_pr_hand` (`handled_by`),
  KEY `idx_pr_status` (`status`),
  KEY `idx_pr_job_status` (`job_id`,`status`),
  CONSTRAINT `fk_pr_hand` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_pr_job` FOREIGN KEY (`job_id`) REFERENCES `job_cards` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pr_part` FOREIGN KEY (`part_id`) REFERENCES `spare_parts` (`id`),
  CONSTRAINT `fk_pr_req` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 21. Table: `job_parts`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `job_parts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int(10) unsigned NOT NULL,
  `part_id` int(10) unsigned NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `returned` tinyint(1) NOT NULL DEFAULT '0',
  `issued_by` int(10) unsigned DEFAULT NULL,
  `issued_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_jp_part` (`part_id`),
  KEY `fk_jp_user` (`issued_by`),
  KEY `idx_jp_job` (`job_id`),
  CONSTRAINT `fk_jp_job` FOREIGN KEY (`job_id`) REFERENCES `job_cards` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_jp_part` FOREIGN KEY (`part_id`) REFERENCES `spare_parts` (`id`),
  CONSTRAINT `fk_jp_user` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. Table: `inventory_transactions`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory_transactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `part_id` int(10) unsigned NOT NULL,
  `txn_type` enum('purchase','issue','return','adjustment_in','adjustment_out') COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` int(10) unsigned NOT NULL,
  `balance_after` int(11) NOT NULL,
  `unit_cost` decimal(12,2) DEFAULT NULL,
  `supplier` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `job_card_id` int(10) unsigned DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_it_user` (`created_by`),
  KEY `idx_it_part` (`part_id`,`created_at`),
  KEY `idx_it_type` (`txn_type`),
  KEY `idx_it_job` (`job_card_id`),
  KEY `idx_it_type_created` (`txn_type`,`created_at`),
  CONSTRAINT `fk_it_job` FOREIGN KEY (`job_card_id`) REFERENCES `job_cards` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_it_part` FOREIGN KEY (`part_id`) REFERENCES `spare_parts` (`id`),
  CONSTRAINT `fk_it_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 23. Table: `quotations`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quotations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `quotation_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `job_id` int(10) unsigned NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `labor_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `parts_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  `discount_requested` decimal(12,2) NOT NULL DEFAULT '0.00',
  `discount_approved` decimal(12,2) NOT NULL DEFAULT '0.00',
  `discount_status` enum('none','pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'none',
  `discount_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_requested_by` int(10) unsigned DEFAULT NULL,
  `discount_approved_by` int(10) unsigned DEFAULT NULL,
  `discount_approved_at` datetime DEFAULT NULL,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `grand_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `status` enum('draft','pending_discount','sent','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `customer_response_by` int(10) unsigned DEFAULT NULL,
  `customer_response_at` datetime DEFAULT NULL,
  `confirmation_method` enum('portal','phone','in_person') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `confirmation_operator_id` int(10) unsigned DEFAULT NULL,
  `confirmation_evidence` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_quot_number` (`quotation_number`),
  UNIQUE KEY `uq_quot_job` (`job_id`),
  KEY `idx_quot_cust` (`customer_id`),
  KEY `idx_quot_status` (`status`),
  CONSTRAINT `fk_quot_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_quot_job` FOREIGN KEY (`job_id`) REFERENCES `job_cards` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 24. Table: `invoices`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `job_card_id` int(10) unsigned NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `vehicle_id` int(10) unsigned NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `labor_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `parts_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  `discount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `discount_requested` decimal(12,2) NOT NULL DEFAULT '0.00',
  `discount_status` enum('none','pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'none',
  `discount_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_requested_by` int(10) unsigned DEFAULT NULL,
  `discount_approved_by` int(10) unsigned DEFAULT NULL,
  `discount_approved_at` datetime DEFAULT NULL,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `grand_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `amount_paid` decimal(12,2) NOT NULL DEFAULT '0.00',
  `balance` decimal(12,2) NOT NULL DEFAULT '0.00',
  `payment_status` enum('Unpaid','Partially Paid','Paid','Refunded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Unpaid',
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_number` (`invoice_number`),
  UNIQUE KEY `job_card_id` (`job_card_id`),
  KEY `fk_inv_veh` (`vehicle_id`),
  KEY `fk_inv_user` (`created_by`),
  KEY `idx_inv_status` (`payment_status`),
  KEY `idx_inv_customer` (`customer_id`),
  KEY `idx_inv_date` (`issue_date`),
  KEY `idx_inv_cust_status` (`customer_id`,`payment_status`,`balance`),
  CONSTRAINT `fk_inv_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_inv_job` FOREIGN KEY (`job_card_id`) REFERENCES `job_cards` (`id`),
  CONSTRAINT `fk_inv_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_inv_veh` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 25. Table: `invoice_items`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int(10) unsigned NOT NULL,
  `item_type` enum('labor','part') COLLATE utf8mb4_unicode_ci NOT NULL,
  `part_id` int(10) unsigned DEFAULT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(10,2) NOT NULL DEFAULT '1.00',
  `unit_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `line_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  PRIMARY KEY (`id`),
  KEY `fk_ii_part` (`part_id`),
  KEY `idx_ii_invoice` (`invoice_id`),
  CONSTRAINT `fk_ii_inv` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ii_part` FOREIGN KEY (`part_id`) REFERENCES `spare_parts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 26. Table: `expenses`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `expense_date` date NOT NULL,
  `reference` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_by` int(10) unsigned DEFAULT NULL,
  `approval_status` enum('pending','approved','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'approved',
  `approved_by` int(10) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `approval_notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_expense_user` (`recorded_by`),
  KEY `idx_expense_date` (`expense_date`),
  KEY `idx_expense_category_date` (`category`,`expense_date`),
  CONSTRAINT `fk_expense_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 27. Table: `payment_methods`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_methods` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_am` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('bank','mobile_money','cash','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bank',
  `bank_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_number` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone_number` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `merchant_number` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `till_number` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `branch` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `account_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `instructions` text COLLATE utf8mb4_unicode_ci,
  `instructions_am` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `requires_reference` tinyint(1) NOT NULL DEFAULT '1',
  `requires_screenshot` tinyint(1) NOT NULL DEFAULT '1',
  `display_order` int(11) NOT NULL DEFAULT '0',
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_pm_active_order` (`is_active`,`display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 28. Table: `payments`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `receipt_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `invoice_id` int(10) unsigned NOT NULL,
  `kind` enum('payment','refund') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'payment',
  `amount` decimal(12,2) NOT NULL,
  `method` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paid_at` datetime NOT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recorded_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `receipt_number` (`receipt_number`),
  KEY `fk_pay_user` (`recorded_by`),
  KEY `idx_pay_invoice` (`invoice_id`),
  KEY `idx_pay_date` (`paid_at`),
  CONSTRAINT `fk_pay_inv` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  CONSTRAINT `fk_pay_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 29. Table: `payment_submissions`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_submissions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `submission_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `invoice_id` int(10) unsigned NOT NULL,
  `customer_id` int(10) unsigned NOT NULL,
  `payment_method_id` int(10) unsigned NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `currency` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ETB',
  `transaction_reference` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_date` date NOT NULL,
  `transaction_time` time DEFAULT NULL,
  `sender_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sender_phone` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `proof_file_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_file_mime` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_file_size` int(10) unsigned DEFAULT NULL,
  `customer_notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_provider_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_provider_name_am` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_account_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_account_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_phone_number` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `snapshot_instructions` text COLLATE utf8mb4_unicode_ci,
  `snapshot_instructions_am` text COLLATE utf8mb4_unicode_ci,
  `status` enum('pending_verification','under_review','verified','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_verification',
  `payment_id` int(10) unsigned DEFAULT NULL,
  `verified_amount` decimal(12,2) DEFAULT NULL,
  `reviewer_id` int(10) unsigned DEFAULT NULL,
  `reconciled_payment_id` int(10) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `rejection_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `submission_number` (`submission_number`),
  KEY `fk_ps_payment` (`payment_id`),
  KEY `fk_ps_reviewer` (`reviewer_id`),
  KEY `idx_ps_status` (`status`),
  KEY `idx_ps_invoice` (`invoice_id`),
  KEY `idx_ps_customer` (`customer_id`),
  KEY `idx_ps_dup_check` (`payment_method_id`,`transaction_reference`),
  CONSTRAINT `fk_ps_cust` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ps_inv` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ps_method` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`),
  CONSTRAINT `fk_ps_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ps_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 30. Table: `payment_active_references`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_active_references` (
  `payment_method_id` int(10) unsigned NOT NULL,
  `transaction_reference` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `submission_id` int(10) unsigned NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_method_id`,`transaction_reference`),
  KEY `idx_par_sub` (`submission_id`),
  CONSTRAINT `fk_par_method` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_par_sub` FOREIGN KEY (`submission_id`) REFERENCES `payment_submissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 31. Table: `payment_idempotency_keys`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_idempotency_keys` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `idempotency_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `invoice_id` int(10) unsigned NOT NULL,
  `operation_type` enum('payment','refund') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'payment',
  `amount` decimal(12,2) NOT NULL,
  `request_hash` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','completed','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `payment_id` int(10) unsigned DEFAULT NULL,
  `response_payload` text COLLATE utf8mb4_unicode_ci,
  `error_message` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idempotency_key` (`idempotency_key`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_invoice_id` (`invoice_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 32. Table: `audit_chain_head`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_chain_head` (
  `id` tinyint(3) unsigned NOT NULL,
  `last_id` bigint(20) unsigned NOT NULL DEFAULT '0',
  `last_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 33. Table: `audit_logs`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_role` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module_name` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_id` bigint(20) unsigned DEFAULT NULL,
  `previous_value` mediumtext COLLATE utf8mb4_unicode_ci,
  `new_value` mediumtext COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_result` enum('success','failure','denied') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'success',
  `created_at` datetime NOT NULL,
  `prev_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `row_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_al_user` (`user_id`),
  KEY `idx_al_action` (`action_type`),
  KEY `idx_al_module` (`module_name`,`record_id`),
  KEY `idx_al_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 34. Table: `notifications`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `role_name` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `link` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user` (`user_id`,`is_read`),
  KEY `idx_notif_role` (`role_name`,`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 35. Table: `sms_logs`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sms_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `recipient_phone` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `recipient_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recipient_role` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_type` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `related_entity_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `related_entity_id` int(10) unsigned DEFAULT NULL,
  `status` enum('sent','queued','delivered','failed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sent',
  `gateway` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local_spool',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_phone` (`recipient_phone`),
  KEY `idx_event` (`event_type`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 36. Table: `contact_inquiries`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `contact_inquiries` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `channel` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Web Contact Form',
  `subject` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('new','in_progress','resolved') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 37. Table: `videos`
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `videos` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Diagnostics',
  `source_type` enum('youtube','upload') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'youtube',
  `youtube_id` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `youtube_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_file` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `thumbnail_file` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `duration` varchar(32) COLLATE utf8mb4_unicode_ci DEFAULT '',
  `is_published` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int(11) NOT NULL DEFAULT '0',
  `views_count` int(10) unsigned NOT NULL DEFAULT '0',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_videos_pub` (`is_published`,`sort_order`,`created_at`),
  KEY `idx_videos_cat` (`category`),
  KEY `idx_videos_slug` (`slug`),
  KEY `fk_videos_user` (`created_by`),
  CONSTRAINT `fk_videos_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed & RBAC Data (Deduplicated, Safe INSERT IGNORE)
-- ============================================================================

-- Ensure company_manager role exists for RBAC migration grants
INSERT IGNORE INTO roles (name, label, description) VALUES ('company_manager','Company Manager','Approvals, financial & operational oversight');

-- ============================================================================
-- Alpha Garage Management System — Unified INSERT Statements (Seed & Demo)
-- Safe to review/import into garage_management_system
-- ============================================================================






-- ----------------------------------------------------------------------------
-- Source: AutoPro_Garage-main/database/database.sql (11 INSERT statement(s))
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO audit_chain_head (id, last_id, last_hash) VALUES (1, 0, REPEAT('0', 64));

INSERT IGNORE INTO roles (name, label, description) VALUES
 ('administrator','Administrator','Full system access, user management, audit logs'),
 ('receptionist','Receptionist','Customers, vehicles, job cards, invoices, payments'),
 ('mechanic','Mechanic','Works on assigned job cards'),
 ('inventory_manager','Inventory Manager','Spare parts, stock and issuing'),
 ('accountant','Accountant','Invoices, payments and financial reports'),
 ('customer','Customer','Public website account without staff dashboard access');

INSERT IGNORE INTO permissions (code, module, label) VALUES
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

INSERT IGNORE INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name = 'administrator';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','customers.view','customers.manage','vehicles.view','vehicles.manage','jobs.view_all','jobs.create',
  'jobs.edit','jobs.assign','mechanics.view','invoices.view','invoices.create','invoices.edit','payments.view',
  'payments.record','reports.view','services.view','appointments.view','appointments.manage','suppliers.view','jobs.release_vehicle') WHERE r.name = 'receptionist';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','vehicles.view','jobs.view_assigned','jobs.progress','jobs.request_parts','inventory.view','services.view')
 WHERE r.name = 'mechanic';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','inventory.view','inventory.manage','inventory.stock','inventory.issue','jobs.view_all',
  'reports.inventory','suppliers.view','suppliers.manage') WHERE r.name = 'inventory_manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
 SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN
 ('dashboard.view','customers.view','invoices.view','payments.view','payments.record','reports.view',
  'reports.financial','expenses.view','expenses.manage','jobs.finance_clear') WHERE r.name = 'accountant';

INSERT IGNORE INTO garage_settings (setting_key, setting_value) VALUES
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

INSERT IGNORE INTO videos (title, slug, description, category, source_type, youtube_id, youtube_url, duration, is_published, sort_order, views_count)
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

INSERT IGNORE INTO payment_methods (code, name, name_am, type, bank_name, account_name, account_number, phone_number, instructions, instructions_am, is_active, requires_reference, requires_screenshot, display_order)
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
