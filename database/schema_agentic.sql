-- =====================================================================
-- Agentic AI layer + extended garment modules.
-- Safe to run more than once. Applied by install.php and upgrade.php
-- to the database named in config/config.php.
-- =====================================================================

-- ---- AI copilot ------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_conversations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(160) NOT NULL DEFAULT 'New chat',
  `agent` VARCHAR(30) NOT NULL DEFAULT 'orchestrator',
  `pinned` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`, `updated_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `ai_messages` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `conversation_id` INT UNSIGNED NOT NULL,
  `role` ENUM('user','assistant') NOT NULL,
  `content` MEDIUMTEXT NOT NULL,
  `meta` MEDIUMTEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`conversation_id`, `id`),
  FOREIGN KEY (`conversation_id`) REFERENCES `ai_conversations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `ai_actions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `conversation_id` INT UNSIGNED DEFAULT NULL,
  `agent` VARCHAR(30) NOT NULL,
  `type` VARCHAR(50) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `summary` TEXT DEFAULT NULL,
  `payload` MEDIUMTEXT NOT NULL,
  `status` ENUM('pending','executed','rejected','failed') NOT NULL DEFAULT 'pending',
  `result` TEXT DEFAULT NULL,
  `ref_url` VARCHAR(255) DEFAULT NULL,
  `decided_by` INT UNSIGNED DEFAULT NULL,
  `decided_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`), INDEX (`user_id`), INDEX (`conversation_id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `ai_insights` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `fingerprint` VARCHAR(120) NOT NULL UNIQUE,
  `agent` VARCHAR(30) NOT NULL,
  `severity` ENUM('critical','warning','info') NOT NULL DEFAULT 'warning',
  `kind` ENUM('actual','prediction') NOT NULL DEFAULT 'actual',
  `title` VARCHAR(200) NOT NULL,
  `detail` TEXT NOT NULL,
  `recommendation` TEXT DEFAULT NULL,
  `url` VARCHAR(255) DEFAULT NULL,
  `permission` VARCHAR(40) NOT NULL DEFAULT 'mfg.view',
  `status` ENUM('open','acknowledged','dismissed','resolved') NOT NULL DEFAULT 'open',
  `first_seen` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_seen` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `severity`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `tasks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(200) NOT NULL,
  `detail` TEXT DEFAULT NULL,
  `department` VARCHAR(60) NOT NULL DEFAULT 'Management',
  `priority` ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
  `assigned_to` INT UNSIGNED DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `status` ENUM('open','in_progress','done') NOT NULL DEFAULT 'open',
  `source` ENUM('manual','copilot') NOT NULL DEFAULT 'manual',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `due_date`)
) ENGINE=InnoDB;

-- ---- Buyers, merchandising, product development ------------------------
CREATE TABLE IF NOT EXISTS `buyer_profiles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL UNIQUE,
  `business_model` ENUM('cmt','fob','oem','odm') NOT NULL DEFAULT 'fob',
  `currency` CHAR(3) NOT NULL DEFAULT 'LKR',
  `incoterm` VARCHAR(10) DEFAULT NULL,
  `destination_country` VARCHAR(60) DEFAULT NULL,
  `aql_level` VARCHAR(20) DEFAULT NULL,
  `quality_requirements` TEXT DEFAULT NULL,
  `label_requirements` TEXT DEFAULT NULL,
  `packaging_requirements` TEXT DEFAULT NULL,
  `delivery_instructions` TEXT DEFAULT NULL,
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE `sales_orders` ADD COLUMN IF NOT EXISTS `business_model` ENUM('cmt','fob','oem','odm') NOT NULL DEFAULT 'fob';

CREATE TABLE IF NOT EXISTS `tech_packs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `style_id` INT UNSIGNED NOT NULL,
  `version` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('draft','approved','superseded') NOT NULL DEFAULT 'draft',
  `fabric_spec` TEXT DEFAULT NULL,
  `construction` TEXT DEFAULT NULL,
  `stitching` TEXT DEFAULT NULL,
  `measurements` TEXT DEFAULT NULL,
  `labels_trims` TEXT DEFAULT NULL,
  `washing_finishing` TEXT DEFAULT NULL,
  `packaging` TEXT DEFAULT NULL,
  `document_path` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`style_id`, `version`),
  FOREIGN KEY (`style_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `samples` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `sample_no` VARCHAR(30) NOT NULL UNIQUE,
  `style_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `so_id` INT UNSIGNED DEFAULT NULL,
  `tech_pack_version` INT UNSIGNED DEFAULT NULL,
  `stage` ENUM('proto','fit','size_set','pre_production','production') NOT NULL DEFAULT 'proto',
  `status` ENUM('requested','in_progress','submitted','approved','revision','rejected') NOT NULL DEFAULT 'requested',
  `due_date` DATE DEFAULT NULL,
  `submitted_date` DATE DEFAULT NULL,
  `decided_date` DATE DEFAULT NULL,
  `buyer_comments` TEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`, `due_date`),
  FOREIGN KEY (`style_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `quotations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `quote_no` VARCHAR(30) NOT NULL,
  `version` INT UNSIGNED NOT NULL DEFAULT 1,
  `customer_id` INT UNSIGNED NOT NULL,
  `style_id` INT UNSIGNED NOT NULL,
  `business_model` ENUM('cmt','fob','oem','odm') NOT NULL DEFAULT 'fob',
  `qty` INT UNSIGNED NOT NULL,
  `currency` CHAR(3) NOT NULL DEFAULT 'LKR',
  `fx_rate` DECIMAL(12,4) NOT NULL DEFAULT 1,
  `smv` DECIMAL(6,2) NOT NULL DEFAULT 0,
  `efficiency_pct` DECIMAL(5,2) NOT NULL DEFAULT 70,
  `fabric` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `trims` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `cutting` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `sewing` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `finishing` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `packaging` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `outsourced` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `freight` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `overhead` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` ENUM('draft','pending_approval','approved','rejected','won','lost','superseded') NOT NULL DEFAULT 'draft',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`quote_no`, `version`), INDEX (`status`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`style_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `buyer_materials` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT UNSIGNED NOT NULL,
  `so_id` INT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(160) NOT NULL,
  `unit` VARCHAR(20) NOT NULL DEFAULT 'm',
  `qty_received` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_issued` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_returned` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `received_date` DATE NOT NULL,
  `reference` VARCHAR(60) DEFAULT NULL,
  INDEX (`customer_id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB;

-- ---- Sourcing ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `rfqs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rfq_no` VARCHAR(30) NOT NULL UNIQUE,
  `material_id` INT UNSIGNED NOT NULL,
  `qty` DECIMAL(14,3) NOT NULL,
  `needed_by` DATE DEFAULT NULL,
  `status` ENUM('open','awarded','cancelled') NOT NULL DEFAULT 'open',
  `po_id` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`material_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `rfq_quotes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rfq_id` INT UNSIGNED NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(14,4) NOT NULL,
  `lead_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) DEFAULT NULL,
  `awarded` TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY (`rfq_id`, `supplier_id`),
  FOREIGN KEY (`rfq_id`) REFERENCES `rfqs`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`)
) ENGINE=InnoDB;

-- ---- Work study & skills -----------------------------------------------
CREATE TABLE IF NOT EXISTS `style_operations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `style_id` INT UNSIGNED NOT NULL,
  `seq` INT UNSIGNED NOT NULL DEFAULT 1,
  `name` VARCHAR(100) NOT NULL,
  `machine_type` VARCHAR(60) DEFAULT NULL,
  `smv` DECIMAL(6,2) NOT NULL,
  `piece_rate` DECIMAL(10,2) NOT NULL DEFAULT 0,
  INDEX (`style_id`, `seq`),
  FOREIGN KEY (`style_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `employee_skills` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `operation` VARCHAR(100) NOT NULL,
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `efficiency_pct` DECIMAL(5,2) NOT NULL DEFAULT 60,
  UNIQUE KEY (`employee_id`, `operation`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `training_records` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `topic` VARCHAR(120) NOT NULL,
  `training_date` DATE NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---- Shipping & export -------------------------------------------------
CREATE TABLE IF NOT EXISTS `shipments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `shipment_no` VARCHAR(30) NOT NULL UNIQUE,
  `so_id` INT UNSIGNED NOT NULL,
  `delivery_id` INT UNSIGNED DEFAULT NULL,
  `method` ENUM('sea','air','road','courier') NOT NULL DEFAULT 'sea',
  `port_loading` VARCHAR(80) DEFAULT NULL,
  `port_destination` VARCHAR(80) DEFAULT NULL,
  `forwarder` VARCHAR(120) DEFAULT NULL,
  `bl_awb_no` VARCHAR(60) DEFAULT NULL,
  `lc_no` VARCHAR(60) DEFAULT NULL,
  `lc_expiry` DATE DEFAULT NULL,
  `customs_ref` VARCHAR(60) DEFAULT NULL,
  `cartons` INT UNSIGNED NOT NULL DEFAULT 0,
  `gross_weight_kg` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `volume_cbm` DECIMAL(10,3) NOT NULL DEFAULT 0,
  `etd` DATE DEFAULT NULL,
  `eta` DATE DEFAULT NULL,
  `status` ENUM('planned','booked','shipped','arrived','cancelled') NOT NULL DEFAULT 'planned',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`so_id`),
  FOREIGN KEY (`so_id`) REFERENCES `sales_orders`(`id`)
) ENGINE=InnoDB;

-- ---- Maintenance spares ------------------------------------------------
CREATE TABLE IF NOT EXISTS `machine_spares` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(30) NOT NULL UNIQUE,
  `name` VARCHAR(120) NOT NULL,
  `machine_type` VARCHAR(60) DEFAULT NULL,
  `qty_on_hand` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `reorder_level` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(12,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- ---- Payroll: salary advances and APIT ---------------------------------
CREATE TABLE IF NOT EXISTS `salary_advances` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `advance_date` DATE NOT NULL,
  `run_id` INT UNSIGNED DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  INDEX (`employee_id`, `run_id`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`)
) ENGINE=InnoDB;

ALTER TABLE `payslips` ADD COLUMN IF NOT EXISTS `apit` DECIMAL(12,2) NOT NULL DEFAULT 0;

INSERT IGNORE INTO `accounts` (`code`,`name`,`type`,`is_system`) VALUES
('1400','Salary Advances','asset',1),
('2320','APIT Payable','liability',1);

INSERT IGNORE INTO `settings` (`setting_key`,`setting_value`) VALUES
('min_order_margin_pct','20'),
('apit_slabs','');

-- The role a chat was held under, so memory never crosses a role change.
ALTER TABLE ai_conversations ADD COLUMN IF NOT EXISTS role VARCHAR(30) NOT NULL DEFAULT '';
