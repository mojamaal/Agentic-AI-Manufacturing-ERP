-- =====================================================================
-- CALITRADE ERP - Garment & Apparel Manufacturing ERP (Sri Lanka)
-- Database: calitrade_ai   (completely separate from calitrade / calipos / calimax)
-- Engine: InnoDB, Charset: utf8mb4
--
-- INSTALL:  php database/install.php          (creates DB + schema + demo data)
--      or:  mysql -uroot < database/schema.sql  then  php database/seed_demo.php
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `calitrade_ai` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `calitrade_ai`;

SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- SYSTEM: users, audit, settings, numbering
-- ---------------------------------------------------------------------
CREATE TABLE `territories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `role` VARCHAR(30) NOT NULL DEFAULT 'sales_rep',
  `territory_id` INT UNSIGNED DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`territory_id`) REFERENCES `territories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `login_attempts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`username`, `attempted_at`), INDEX (`ip_address`, `attempted_at`)
) ENGINE=InnoDB;

CREATE TABLE `activity_log` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(40) DEFAULT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`user_id`), INDEX (`action`), INDEX (`created_at`), INDEX (`entity_type`, `entity_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `settings` (
  `setting_key` VARCHAR(100) PRIMARY KEY,
  `setting_value` TEXT
) ENGINE=InnoDB;

CREATE TABLE `document_sequences` (
  `seq_key` VARCHAR(40) PRIMARY KEY,
  `next_value` INT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CATALOGUE: categories, products, packaging, pricing
-- ---------------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL UNIQUE,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `products` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(40) NOT NULL UNIQUE,
  `barcode` VARCHAR(60) DEFAULT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `brand` VARCHAR(100) DEFAULT NULL,
  `base_unit` VARCHAR(30) NOT NULL DEFAULT 'Unit',
  `tracking` ENUM('none','batch','serial') NOT NULL DEFAULT 'none',
  `track_expiry` TINYINT(1) NOT NULL DEFAULT 0,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `avg_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `default_price` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `min_order_qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `reorder_level` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `warranty_months` INT UNSIGNED NOT NULL DEFAULT 0,
  `item_type` ENUM('finished','material','style') NOT NULL DEFAULT 'finished',
  `parent_id` INT UNSIGNED DEFAULT NULL,
  `size` VARCHAR(20) DEFAULT NULL,
  `colour` VARCHAR(40) DEFAULT NULL,
  `material_group` VARCHAR(30) DEFAULT NULL,
  `fabric_desc` VARCHAR(150) DEFAULT NULL,
  `composition` VARCHAR(100) DEFAULT NULL,
  `width_cm` DECIMAL(6,1) DEFAULT NULL,
  `gsm` INT UNSIGNED DEFAULT NULL,
  `sizes_offered` VARCHAR(120) DEFAULT NULL,
  `colours_offered` VARCHAR(200) DEFAULT NULL,
  `preferred_supplier_id` INT UNSIGNED DEFAULT NULL,
  `lead_time_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (`item_type`), INDEX (`parent_id`),
  INDEX (`name`), INDEX (`barcode`), INDEX (`category_id`),
  FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Packaging: 1 Carton = 24 base units, etc.
CREATE TABLE `product_units` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(30) NOT NULL,
  `factor` INT UNSIGNED NOT NULL,
  UNIQUE KEY (`product_id`, `name`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `customer_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(80) NOT NULL UNIQUE,
  `description` VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB;

-- Price per BASE unit for each customer category.
CREATE TABLE `product_prices` (
  `product_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `price` DECIMAL(14,2) NOT NULL,
  PRIMARY KEY (`product_id`, `category_id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`category_id`) REFERENCES `customer_categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Bulk quantity discounts (min qty in base units).
CREATE TABLE `product_price_breaks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `min_qty` INT UNSIGNED NOT NULL,
  `discount_pct` DECIMAL(5,2) NOT NULL,
  UNIQUE KEY (`product_id`, `min_qty`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- WAREHOUSES & STOCK
-- ---------------------------------------------------------------------
CREATE TABLE `warehouses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `type` ENUM('raw','trims','wip','finished','general') NOT NULL DEFAULT 'general',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- One row per product / warehouse / batch (batch_id 0 = untracked or serial item).
CREATE TABLE `stock` (
  `product_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `on_hand` DECIMAL(14,3) NOT NULL DEFAULT 0,        -- saleable condition
  `quarantine` DECIMAL(14,3) NOT NULL DEFAULT 0,     -- awaiting inspection / blocked
  `damaged` DECIMAL(14,3) NOT NULL DEFAULT 0,
  PRIMARY KEY (`product_id`, `warehouse_id`, `batch_id`),
  INDEX (`warehouse_id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`),
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `stock_movements` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `serial_id` INT UNSIGNED DEFAULT NULL,
  `bucket` ENUM('on_hand','quarantine','damaged') NOT NULL DEFAULT 'on_hand',
  `change_qty` DECIMAL(14,3) NOT NULL,
  `balance_after` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `type` VARCHAR(30) NOT NULL,
  `reference_type` VARCHAR(40) DEFAULT NULL,
  `reference_id` INT UNSIGNED DEFAULT NULL,
  `reference_no` VARCHAR(40) DEFAULT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`product_id`, `warehouse_id`), INDEX (`batch_id`), INDEX (`serial_id`), INDEX (`type`), INDEX (`reference_type`, `reference_id`), INDEX (`created_at`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SUPPLIERS & PROCUREMENT
-- ---------------------------------------------------------------------
CREATE TABLE `suppliers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `tax_no` VARCHAR(40) DEFAULT NULL,
  `payment_terms_days` INT UNSIGNED NOT NULL DEFAULT 30,
  `notes` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `purchase_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `po_no` VARCHAR(30) NOT NULL UNIQUE,
  `supplier_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `status` ENUM('draft','pending_approval','approved','sent','partially_received','received','closed','cancelled','rejected') NOT NULL DEFAULT 'draft',
  `order_date` DATE NOT NULL,
  `expected_date` DATE DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `decision_note` VARCHAR(255) DEFAULT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`supplier_id`), INDEX (`status`),
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`),
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `purchase_order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `po_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `pack_name` VARCHAR(30) DEFAULT NULL,
  `pack_factor` INT UNSIGNED NOT NULL DEFAULT 1,
  `qty` DECIMAL(14,3) NOT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `received_qty` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  INDEX (`po_id`),
  FOREIGN KEY (`po_id`) REFERENCES `purchase_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `supplier_invoices` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bill_no` VARCHAR(30) NOT NULL UNIQUE,
  `supplier_ref` VARCHAR(60) NOT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `po_id` INT UNSIGNED DEFAULT NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `subtotal` DECIMAL(14,2) NOT NULL,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL,
  `paid_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `status` ENUM('unpaid','partial','paid','void') NOT NULL DEFAULT 'unpaid',
  `grn_value` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `variance` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `match_status` ENUM('matched','variance','unmatched') NOT NULL DEFAULT 'unmatched',
  `match_note` VARCHAR(255) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`supplier_id`), INDEX (`status`), INDEX (`due_date`),
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `goods_receipts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `grn_no` VARCHAR(30) NOT NULL UNIQUE,
  `po_id` INT UNSIGNED DEFAULT NULL,
  `supplier_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `received_date` DATE NOT NULL,
  `supplier_ref` VARCHAR(60) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `total_value` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_value` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `supplier_invoice_id` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`po_id`), INDEX (`supplier_id`),
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`),
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `grn_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `grn_id` INT UNSIGNED NOT NULL,
  `po_item_id` INT UNSIGNED DEFAULT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `qty_received` DECIMAL(14,3) NOT NULL,
  `qty_rejected` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(14,4) NOT NULL,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `reject_reason` VARCHAR(150) DEFAULT NULL,
  INDEX (`grn_id`),
  FOREIGN KEY (`grn_id`) REFERENCES `goods_receipts`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `supplier_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `pay_no` VARCHAR(30) NOT NULL UNIQUE,
  `supplier_id` INT UNSIGNED NOT NULL,
  `kind` ENUM('payment','return_credit') NOT NULL DEFAULT 'payment',
  `amount` DECIMAL(14,2) NOT NULL,
  `method` VARCHAR(30) NOT NULL DEFAULT 'bank_transfer',
  `pay_date` DATE NOT NULL,
  `reference` VARCHAR(60) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`supplier_id`),
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `supplier_payment_allocations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  INDEX (`invoice_id`),
  FOREIGN KEY (`payment_id`) REFERENCES `supplier_payments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`invoice_id`) REFERENCES `supplier_invoices`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `purchase_returns` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_no` VARCHAR(30) NOT NULL UNIQUE,
  `supplier_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `return_date` DATE NOT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `payment_id` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `purchase_return_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `serial_id` INT UNSIGNED DEFAULT NULL,
  `qty` DECIMAL(14,3) NOT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL,
  `from_bucket` VARCHAR(20) NOT NULL DEFAULT 'on_hand',
  FOREIGN KEY (`return_id`) REFERENCES `purchase_returns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- BATCHES & SERIAL NUMBERS (traceability)
-- ---------------------------------------------------------------------
CREATE TABLE `batches` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_no` VARCHAR(60) NOT NULL,
  `supplier_id` INT UNSIGNED DEFAULT NULL,
  `grn_id` INT UNSIGNED DEFAULT NULL,
  `received_date` DATE NOT NULL,
  `mfg_date` DATE DEFAULT NULL,
  `expiry_date` DATE DEFAULT NULL,
  `received_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `status` ENUM('active','quarantined','recalled','expired') NOT NULL DEFAULT 'active',
  `status_note` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`product_id`, `batch_no`), INDEX (`expiry_date`), INDEX (`status`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `serial_numbers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL,
  `serial_no` VARCHAR(80) NOT NULL,
  `warehouse_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('available','reserved','dispatched','sold','returned','under_inspection','under_repair','damaged','returned_to_supplier','written_off') NOT NULL DEFAULT 'available',
  `supplier_id` INT UNSIGNED DEFAULT NULL,
  `po_id` INT UNSIGNED DEFAULT NULL,
  `grn_id` INT UNSIGNED DEFAULT NULL,
  `received_date` DATE DEFAULT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `sales_order_id` INT UNSIGNED DEFAULT NULL,
  `delivery_id` INT UNSIGNED DEFAULT NULL,
  `invoice_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `sold_date` DATE DEFAULT NULL,
  `warranty_months` INT UNSIGNED NOT NULL DEFAULT 0,
  `warranty_expiry` DATE DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY (`product_id`, `serial_no`), INDEX (`serial_no`), INDEX (`status`), INDEX (`customer_id`), INDEX (`warehouse_id`, `status`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

-- Lifecycle timeline for serials and batches.
CREATE TABLE `trace_events` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `entity_type` ENUM('serial','batch') NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(40) NOT NULL,
  `title` VARCHAR(150) NOT NULL,
  `detail` VARCHAR(255) DEFAULT NULL,
  `ref_type` VARCHAR(40) DEFAULT NULL,
  `ref_id` INT UNSIGNED DEFAULT NULL,
  `ref_no` VARCHAR(40) DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`entity_type`, `entity_id`)
) ENGINE=InnoDB;

CREATE TABLE `batch_recalls` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `recall_no` VARCHAR(30) NOT NULL UNIQUE,
  `batch_id` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `status` ENUM('open','closed') NOT NULL DEFAULT 'open',
  `initiated_by` INT UNSIGNED DEFAULT NULL,
  `initiated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `closed_at` DATETIME DEFAULT NULL,
  FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `recall_customers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `recall_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `qty_delivered` INT NOT NULL DEFAULT 0,
  `qty_recovered` INT NOT NULL DEFAULT 0,
  `status` ENUM('pending','contacted','partial','recovered') NOT NULL DEFAULT 'pending',
  `contacted_at` DATETIME DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  UNIQUE KEY (`recall_id`, `customer_id`),
  FOREIGN KEY (`recall_id`) REFERENCES `batch_recalls`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `warranty_claims` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `claim_no` VARCHAR(30) NOT NULL UNIQUE,
  `serial_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `invoice_id` INT UNSIGNED DEFAULT NULL,
  `issue` VARCHAR(255) NOT NULL,
  `in_warranty` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('open','in_repair','replaced','resolved','rejected') NOT NULL DEFAULT 'open',
  `resolution` VARCHAR(255) DEFAULT NULL,
  `replacement_serial_id` INT UNSIGNED DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `closed_at` DATETIME DEFAULT NULL,
  FOREIGN KEY (`serial_id`) REFERENCES `serial_numbers`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CUSTOMERS, REPS, DELIVERY RESOURCES
-- ---------------------------------------------------------------------
CREATE TABLE `customers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `business_name` VARCHAR(150) NOT NULL,
  `contact_person` VARCHAR(100) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `city` VARCHAR(80) DEFAULT NULL,
  `tax_no` VARCHAR(40) DEFAULT NULL,
  `category_id` INT UNSIGNED DEFAULT NULL,
  `rep_id` INT UNSIGNED DEFAULT NULL,
  `territory_id` INT UNSIGNED DEFAULT NULL,
  `credit_limit` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `payment_terms_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`business_name`), INDEX (`rep_id`), INDEX (`category_id`),
  FOREIGN KEY (`category_id`) REFERENCES `customer_categories`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`rep_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`territory_id`) REFERENCES `territories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `customer_prices` (
  `customer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `price` DECIMAL(14,2) NOT NULL,
  PRIMARY KEY (`customer_id`, `product_id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `drivers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `licence_no` VARCHAR(40) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `vehicles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `reg_no` VARCHAR(30) NOT NULL UNIQUE,
  `type` VARCHAR(50) DEFAULT NULL,
  `capacity_kg` INT UNSIGNED DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `rep_targets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `month` CHAR(7) NOT NULL,
  `target_amount` DECIMAL(14,2) NOT NULL,
  UNIQUE KEY (`user_id`, `month`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- SALES: orders, deliveries, invoices, receipts, credit notes, returns
-- ---------------------------------------------------------------------
CREATE TABLE `sales_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `so_no` VARCHAR(30) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `rep_id` INT UNSIGNED DEFAULT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `order_date` DATE NOT NULL,
  `required_date` DATE DEFAULT NULL,
  `payment_type` ENUM('cash','credit') NOT NULL DEFAULT 'credit',
  `status` ENUM('draft','pending_approval','confirmed','partially_fulfilled','dispatched','completed','cancelled','rejected') NOT NULL DEFAULT 'draft',
  `customer_po_ref` VARCHAR(60) DEFAULT NULL,
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `discount_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `approval_reason` VARCHAR(500) DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `decision_note` VARCHAR(255) DEFAULT NULL,
  `cancel_reason` VARCHAR(255) DEFAULT NULL,
  `cancelled_by` INT UNSIGNED DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`customer_id`), INDEX (`rep_id`), INDEX (`status`), INDEX (`order_date`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `sales_order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `so_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `pack_name` VARCHAR(30) DEFAULT NULL,
  `pack_factor` INT UNSIGNED NOT NULL DEFAULT 1,
  `qty` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(14,4) NOT NULL,
  `list_price` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `discount_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `line_net` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `line_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `qty_dispatched` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_cancelled` INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX (`so_id`), INDEX (`product_id`),
  FOREIGN KEY (`so_id`) REFERENCES `sales_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `deliveries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `dn_no` VARCHAR(30) NOT NULL UNIQUE,
  `so_id` INT UNSIGNED NOT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `status` ENUM('pending_pick','picked','packed','dispatched','delivered','failed','cancelled') NOT NULL DEFAULT 'pending_pick',
  `planned_date` DATE DEFAULT NULL,
  `picked_by` INT UNSIGNED DEFAULT NULL,
  `picked_at` DATETIME DEFAULT NULL,
  `packed_by` INT UNSIGNED DEFAULT NULL,
  `packed_at` DATETIME DEFAULT NULL,
  `driver_id` INT UNSIGNED DEFAULT NULL,
  `vehicle_id` INT UNSIGNED DEFAULT NULL,
  `dispatched_by` INT UNSIGNED DEFAULT NULL,
  `dispatched_at` DATETIME DEFAULT NULL,
  `delivered_at` DATETIME DEFAULT NULL,
  `received_by_name` VARCHAR(100) DEFAULT NULL,
  `pod_note` VARCHAR(255) DEFAULT NULL,
  `failure_reason` VARCHAR(255) DEFAULT NULL,
  `has_discrepancy` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`so_id`), INDEX (`status`), INDEX (`customer_id`),
  FOREIGN KEY (`so_id`) REFERENCES `sales_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `delivery_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `delivery_id` INT UNSIGNED NOT NULL,
  `so_item_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `qty_planned` INT UNSIGNED NOT NULL,
  `qty_picked` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_accepted` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_rejected` INT UNSIGNED NOT NULL DEFAULT 0,
  `reject_reason` VARCHAR(150) DEFAULT NULL,
  `qty_invoiced` INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX (`delivery_id`),
  FOREIGN KEY (`delivery_id`) REFERENCES `deliveries`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`so_item_id`) REFERENCES `sales_order_items`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `delivery_allocations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `delivery_item_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `serial_id` INT UNSIGNED DEFAULT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `rejected_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX (`delivery_item_id`), INDEX (`batch_id`), INDEX (`serial_id`),
  FOREIGN KEY (`delivery_item_id`) REFERENCES `delivery_items`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `sales_invoices` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `inv_no` VARCHAR(30) NOT NULL UNIQUE,
  `so_id` INT UNSIGNED DEFAULT NULL,
  `delivery_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED NOT NULL,
  `rep_id` INT UNSIGNED DEFAULT NULL,
  `warehouse_id` INT UNSIGNED DEFAULT NULL,
  `invoice_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `payment_type` ENUM('cash','credit') NOT NULL DEFAULT 'credit',
  `subtotal` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `paid_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `credited_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `status` ENUM('unpaid','partial','paid','void') NOT NULL DEFAULT 'unpaid',
  `cogs` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`customer_id`), INDEX (`rep_id`), INDEX (`status`), INDEX (`invoice_date`), INDEX (`due_date`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `sales_invoice_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_id` INT UNSIGNED NOT NULL,
  `delivery_item_id` INT UNSIGNED DEFAULT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `pack_name` VARCHAR(30) DEFAULT NULL,
  `pack_factor` INT UNSIGNED NOT NULL DEFAULT 1,
  `qty` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(14,4) NOT NULL,
  `discount_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `line_net` DECIMAL(14,2) NOT NULL,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `tax_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `line_total` DECIMAL(14,2) NOT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `returned_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX (`invoice_id`), INDEX (`product_id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `sales_invoices`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `customer_payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `receipt_no` VARCHAR(30) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `rep_id` INT UNSIGNED DEFAULT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `allocated` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `method` VARCHAR(30) NOT NULL DEFAULT 'cash',
  `pay_date` DATE NOT NULL,
  `reference` VARCHAR(60) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`customer_id`), INDEX (`pay_date`), INDEX (`rep_id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `customer_payment_allocations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  INDEX (`invoice_id`),
  FOREIGN KEY (`payment_id`) REFERENCES `customer_payments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`invoice_id`) REFERENCES `sales_invoices`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `sales_returns` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `rma_no` VARCHAR(30) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `status` ENUM('requested','approved','received','closed','rejected') NOT NULL DEFAULT 'requested',
  `reason` VARCHAR(255) DEFAULT NULL,
  `decision_note` VARCHAR(255) DEFAULT NULL,
  `requested_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `received_at` DATETIME DEFAULT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  `credit_note_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`customer_id`), INDEX (`invoice_id`), INDEX (`status`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `sales_invoices`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `sales_return_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `return_id` INT UNSIGNED NOT NULL,
  `invoice_item_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `serial_id` INT UNSIGNED DEFAULT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(14,4) NOT NULL,
  `discount_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `reason` VARCHAR(150) DEFAULT NULL,
  `condition_note` VARCHAR(255) DEFAULT NULL,
  `disposition` ENUM('pending','restock','repair','replace','return_supplier','dispose') NOT NULL DEFAULT 'pending',
  `give_credit` TINYINT(1) NOT NULL DEFAULT 1,
  `resolved_at` DATETIME DEFAULT NULL,
  INDEX (`return_id`),
  FOREIGN KEY (`return_id`) REFERENCES `sales_returns`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `credit_notes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `cn_no` VARCHAR(30) NOT NULL UNIQUE,
  `customer_id` INT UNSIGNED NOT NULL,
  `invoice_id` INT UNSIGNED NOT NULL,
  `return_id` INT UNSIGNED DEFAULT NULL,
  `cn_date` DATE NOT NULL,
  `subtotal` DECIMAL(14,2) NOT NULL,
  `tax_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,2) NOT NULL,
  `reason` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`customer_id`), INDEX (`invoice_id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `sales_invoices`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- WAREHOUSE OPERATIONS: transfers, adjustments, counts
-- ---------------------------------------------------------------------
CREATE TABLE `stock_transfers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `tr_no` VARCHAR(30) NOT NULL UNIQUE,
  `from_wh` INT UNSIGNED NOT NULL,
  `to_wh` INT UNSIGNED NOT NULL,
  `status` ENUM('draft','in_transit','received','cancelled') NOT NULL DEFAULT 'draft',
  `transfer_date` DATE NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `sent_by` INT UNSIGNED DEFAULT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `received_by` INT UNSIGNED DEFAULT NULL,
  `received_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`from_wh`) REFERENCES `warehouses`(`id`),
  FOREIGN KEY (`to_wh`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `stock_transfer_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `transfer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_sent` DECIMAL(14,3) NOT NULL,
  `qty_received` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  FOREIGN KEY (`transfer_id`) REFERENCES `stock_transfers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `stock_transfer_serials` (
  `transfer_id` INT UNSIGNED NOT NULL,
  `serial_id` INT UNSIGNED NOT NULL,
  `received` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`transfer_id`, `serial_id`),
  FOREIGN KEY (`transfer_id`) REFERENCES `stock_transfers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `stock_adjustments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `adj_no` VARCHAR(30) NOT NULL UNIQUE,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(30) NOT NULL,
  `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `source` ENUM('manual','count') NOT NULL DEFAULT 'manual',
  `count_id` INT UNSIGNED DEFAULT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `value_change` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `requested_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `stock_adjustment_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `adjustment_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `serial_id` INT UNSIGNED DEFAULT NULL,
  `qty_change` DECIMAL(14,3) NOT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `note` VARCHAR(255) DEFAULT NULL,
  FOREIGN KEY (`adjustment_id`) REFERENCES `stock_adjustments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `stock_counts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `count_no` VARCHAR(30) NOT NULL UNIQUE,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `status` ENUM('open','submitted','approved','cancelled') NOT NULL DEFAULT 'open',
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `submitted_at` DATETIME DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `stock_count_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `count_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `batch_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `system_qty` DECIMAL(14,3) NOT NULL,
  `counted_qty` DECIMAL(14,3) DEFAULT NULL,
  FOREIGN KEY (`count_id`) REFERENCES `stock_counts`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- ACCOUNTING: chart of accounts, double-entry journal, expenses
-- ---------------------------------------------------------------------
CREATE TABLE `accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(10) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `type` ENUM('asset','liability','equity','income','cogs','expense') NOT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `journal_entries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `je_no` VARCHAR(30) NOT NULL UNIQUE,
  `entry_date` DATE NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  `ref_type` VARCHAR(40) DEFAULT NULL,
  `ref_id` INT UNSIGNED DEFAULT NULL,
  `ref_no` VARCHAR(40) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`entry_date`), INDEX (`ref_type`, `ref_id`)
) ENGINE=InnoDB;

CREATE TABLE `journal_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `entry_id` INT UNSIGNED NOT NULL,
  `account_id` INT UNSIGNED NOT NULL,
  `debit` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `credit` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `memo` VARCHAR(150) DEFAULT NULL,
  INDEX (`account_id`),
  FOREIGN KEY (`entry_id`) REFERENCES `journal_entries`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`account_id`) REFERENCES `accounts`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `expense_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL UNIQUE,
  `account_id` INT UNSIGNED NOT NULL,
  FOREIGN KEY (`account_id`) REFERENCES `accounts`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `expenses` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `exp_no` VARCHAR(30) NOT NULL UNIQUE,
  `category_id` INT UNSIGNED NOT NULL,
  `expense_date` DATE NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `method` VARCHAR(30) NOT NULL DEFAULT 'cash',
  `payee` VARCHAR(120) DEFAULT NULL,
  `reference` VARCHAR(60) DEFAULT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`expense_date`),
  FOREIGN KEY (`category_id`) REFERENCES `expense_categories`(`id`)
) ENGINE=InnoDB;

-- =====================================================================
-- MANUFACTURING LAYER
-- =====================================================================

-- ---------------------------------------------------------------------
-- PEOPLE & PLANT: departments, production lines, employees, machines
-- ---------------------------------------------------------------------
CREATE TABLE `departments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(80) NOT NULL,
  `is_factory` TINYINT(1) NOT NULL DEFAULT 0   -- factory departments carry manufacturing labour cost
) ENGINE=InnoDB;

CREATE TABLE `production_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(80) NOT NULL,
  `kind` ENUM('sewing','cutting','finishing') NOT NULL DEFAULT 'sewing',
  `daily_target` INT UNSIGNED NOT NULL DEFAULT 0,      -- pieces per working day (illustrative target)
  `workers_planned` INT UNSIGNED NOT NULL DEFAULT 0,
  `working_hours` DECIMAL(4,1) NOT NULL DEFAULT 8,
  `supervisor_id` INT UNSIGNED DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `employees` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `emp_no` VARCHAR(20) NOT NULL UNIQUE,
  `full_name` VARCHAR(120) NOT NULL,
  `nic` VARCHAR(20) DEFAULT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `department_id` INT UNSIGNED DEFAULT NULL,
  `line_id` INT UNSIGNED DEFAULT NULL,
  `designation` VARCHAR(80) DEFAULT NULL,
  `join_date` DATE DEFAULT NULL,
  `basic_salary` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `allowance` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `epf_no` VARCHAR(30) DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('active','resigned','terminated') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`department_id`), INDEX (`line_id`), INDEX (`status`),
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`line_id`) REFERENCES `production_lines`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `attendance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `employee_id` INT UNSIGNED NOT NULL,
  `att_date` DATE NOT NULL,
  `status` ENUM('present','absent','leave','half_day','holiday') NOT NULL DEFAULT 'present',
  `leave_type` VARCHAR(30) DEFAULT NULL,
  `in_time` TIME DEFAULT NULL,
  `out_time` TIME DEFAULT NULL,
  `ot_hours` DECIMAL(4,1) NOT NULL DEFAULT 0,
  `note` VARCHAR(150) DEFAULT NULL,
  `recorded_by` INT UNSIGNED DEFAULT NULL,
  UNIQUE KEY (`employee_id`, `att_date`), INDEX (`att_date`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `payroll_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `run_no` VARCHAR(30) NOT NULL UNIQUE,
  `period` CHAR(7) NOT NULL UNIQUE,                    -- YYYY-MM
  `status` ENUM('draft','approved','paid') NOT NULL DEFAULT 'draft',
  `total_gross` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total_net` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total_epf_employee` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total_epf_employer` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `total_etf` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `paid_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE `payslips` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `run_id` INT UNSIGNED NOT NULL,
  `employee_id` INT UNSIGNED NOT NULL,
  `days_worked` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `days_absent` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `leave_days` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `ot_hours` DECIMAL(6,1) NOT NULL DEFAULT 0,
  `basic` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `allowance` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `ot_pay` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `no_pay` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `gross` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `epf_employee` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `other_deduction` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `net` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `epf_employer` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `etf` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `is_factory` TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY (`run_id`, `employee_id`),
  FOREIGN KEY (`run_id`) REFERENCES `payroll_runs`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `machines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(100) NOT NULL,
  `type` VARCHAR(40) NOT NULL DEFAULT 'Sewing machine',
  `brand_model` VARCHAR(100) DEFAULT NULL,
  `line_id` INT UNSIGNED DEFAULT NULL,
  `location` VARCHAR(80) DEFAULT NULL,
  `purchase_date` DATE DEFAULT NULL,
  `purchase_cost` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `status` ENUM('operational','breakdown','under_maintenance','retired') NOT NULL DEFAULT 'operational',
  `service_interval_days` INT UNSIGNED NOT NULL DEFAULT 90,
  `next_service_date` DATE DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`line_id`), INDEX (`status`),
  FOREIGN KEY (`line_id`) REFERENCES `production_lines`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE `machine_jobs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_no` VARCHAR(30) NOT NULL UNIQUE,
  `machine_id` INT UNSIGNED NOT NULL,
  `kind` ENUM('breakdown','preventive') NOT NULL DEFAULT 'breakdown',
  `problem` VARCHAR(255) NOT NULL,
  `severity` ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  `reported_at` DATETIME NOT NULL,
  `reported_by` INT UNSIGNED DEFAULT NULL,
  `assigned_to` VARCHAR(100) DEFAULT NULL,
  `status` ENUM('reported','in_progress','resolved') NOT NULL DEFAULT 'reported',
  `started_at` DATETIME DEFAULT NULL,
  `resolved_at` DATETIME DEFAULT NULL,
  `downtime_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `repair_notes` VARCHAR(255) DEFAULT NULL,
  `parts_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `labour_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `expense_id` INT UNSIGNED DEFAULT NULL,
  INDEX (`machine_id`), INDEX (`status`),
  FOREIGN KEY (`machine_id`) REFERENCES `machines`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- BILL OF MATERIALS
-- ---------------------------------------------------------------------
CREATE TABLE `boms` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bom_no` VARCHAR(30) NOT NULL UNIQUE,
  `product_id` INT UNSIGNED NOT NULL,                   -- the style (or finished product) this BOM makes
  `version` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
  `name` VARCHAR(120) DEFAULT NULL,
  `sam_minutes` DECIMAL(6,2) NOT NULL DEFAULT 0,        -- standard allowed minutes per piece
  `std_labour` DECIMAL(10,2) NOT NULL DEFAULT 0,        -- planned labour cost per piece
  `std_overhead` DECIMAL(10,2) NOT NULL DEFAULT 0,      -- planned overhead per piece
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`product_id`, `status`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `bom_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bom_id` INT UNSIGNED NOT NULL,
  `material_id` INT UNSIGNED NOT NULL,
  `qty_per_unit` DECIMAL(14,4) NOT NULL,
  `wastage_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `size` VARCHAR(20) DEFAULT NULL,                      -- NULL = every size
  `colour` VARCHAR(40) DEFAULT NULL,                    -- NULL = every colour
  `notes` VARCHAR(150) DEFAULT NULL,
  INDEX (`bom_id`),
  FOREIGN KEY (`bom_id`) REFERENCES `boms`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`material_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- MANUFACTURING ORDERS
-- ---------------------------------------------------------------------
CREATE TABLE `manufacturing_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `mo_no` VARCHAR(30) NOT NULL UNIQUE,
  `so_id` INT UNSIGNED DEFAULT NULL,
  `customer_id` INT UNSIGNED DEFAULT NULL,
  `product_id` INT UNSIGNED NOT NULL,                   -- style
  `bom_id` INT UNSIGNED NOT NULL,
  `status` ENUM('draft','released','in_progress','completed','closed','cancelled') NOT NULL DEFAULT 'draft',
  `priority` ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
  `qty_planned` INT UNSIGNED NOT NULL DEFAULT 0,
  `start_date` DATE DEFAULT NULL,
  `due_date` DATE DEFAULT NULL,
  `line_id` INT UNSIGNED DEFAULT NULL,
  `rm_warehouse_id` INT UNSIGNED DEFAULT NULL,
  `fg_warehouse_id` INT UNSIGNED DEFAULT NULL,
  `cost_transferred` DECIMAL(14,2) NOT NULL DEFAULT 0,  -- WIP cost already moved to finished goods
  `planned_cost` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `notes` VARCHAR(255) DEFAULT NULL,
  `released_by` INT UNSIGNED DEFAULT NULL,
  `released_at` DATETIME DEFAULT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`status`), INDEX (`so_id`), INDEX (`due_date`), INDEX (`line_id`),
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`),
  FOREIGN KEY (`bom_id`) REFERENCES `boms`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `mo_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `mo_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,                   -- finished SKU (size + colour)
  `so_item_id` INT UNSIGNED DEFAULT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `qty_cut` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_finished` INT UNSIGNED NOT NULL DEFAULT 0,       -- finishing completed
  `qty_qc` INT UNSIGNED NOT NULL DEFAULT 0,             -- passed final quality inspection
  `qty_packed` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_fg` INT UNSIGNED NOT NULL DEFAULT 0,             -- received into finished goods
  `qty_rejected` INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `mo_materials` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `mo_id` INT UNSIGNED NOT NULL,
  `material_id` INT UNSIGNED NOT NULL,
  `qty_required` DECIMAL(14,3) NOT NULL,
  `qty_issued` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_returned` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `std_unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  UNIQUE KEY (`mo_id`, `material_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`material_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `material_issues` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `issue_no` VARCHAR(30) NOT NULL UNIQUE,
  `mo_id` INT UNSIGNED NOT NULL,
  `kind` ENUM('issue','return') NOT NULL DEFAULT 'issue',
  `warehouse_id` INT UNSIGNED NOT NULL,
  `cutting_id` INT UNSIGNED DEFAULT NULL,
  `issue_date` DATE NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `total_cost` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `material_issue_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `issue_id` INT UNSIGNED NOT NULL,
  `material_id` INT UNSIGNED NOT NULL,
  `roll_id` INT UNSIGNED DEFAULT NULL,
  `qty` DECIMAL(14,3) NOT NULL,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  INDEX (`issue_id`), INDEX (`material_id`),
  FOREIGN KEY (`issue_id`) REFERENCES `material_issues`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `fabric_rolls` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `roll_no` VARCHAR(40) NOT NULL UNIQUE,
  `material_id` INT UNSIGNED NOT NULL,
  `grn_id` INT UNSIGNED DEFAULT NULL,
  `supplier_id` INT UNSIGNED DEFAULT NULL,
  `lot_no` VARCHAR(40) DEFAULT NULL,
  `shade` VARCHAR(40) DEFAULT NULL,
  `width_cm` DECIMAL(6,1) DEFAULT NULL,
  `length_m` DECIMAL(10,2) NOT NULL,
  `remaining_m` DECIMAL(10,2) NOT NULL,
  `warehouse_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('available','quarantine','consumed') NOT NULL DEFAULT 'available',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`material_id`, `status`),
  FOREIGN KEY (`material_id`) REFERENCES `products`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- CUTTING
-- ---------------------------------------------------------------------
CREATE TABLE `cutting_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `co_no` VARCHAR(30) NOT NULL UNIQUE,
  `mo_id` INT UNSIGNED NOT NULL,
  `status` ENUM('open','fabric_issued','cut','transferred','cancelled') NOT NULL DEFAULT 'open',
  `table_no` VARCHAR(20) DEFAULT NULL,
  `marker_ref` VARCHAR(60) DEFAULT NULL,
  `plies` INT UNSIGNED NOT NULL DEFAULT 0,
  `planned_fabric` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `issued_fabric` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `returned_fabric` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `consumed_fabric` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `workers` INT UNSIGNED NOT NULL DEFAULT 0,
  `hours` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `cut_date` DATE DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `cutting_rolls` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `cutting_id` INT UNSIGNED NOT NULL,
  `roll_id` INT UNSIGNED NOT NULL,
  `issued_m` DECIMAL(10,2) NOT NULL,
  `used_m` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `returned_m` DECIMAL(10,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (`cutting_id`) REFERENCES `cutting_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`roll_id`) REFERENCES `fabric_rolls`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `cutting_sizes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `cutting_id` INT UNSIGNED NOT NULL,
  `mo_line_id` INT UNSIGNED NOT NULL,
  `qty_required` INT UNSIGNED NOT NULL,
  `qty_cut` INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (`cutting_id`) REFERENCES `cutting_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`mo_line_id`) REFERENCES `mo_lines`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `bundles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `bundle_no` VARCHAR(30) NOT NULL UNIQUE,
  `mo_id` INT UNSIGNED NOT NULL,
  `mo_line_id` INT UNSIGNED NOT NULL,
  `cutting_id` INT UNSIGNED DEFAULT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `status` ENUM('cut','at_sewing','sewing_done','finished') NOT NULL DEFAULT 'cut',
  `line_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mo_id`, `status`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- PLANNING & PRODUCTION EXECUTION
-- ---------------------------------------------------------------------
CREATE TABLE `mo_schedule` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `mo_id` INT UNSIGNED NOT NULL,
  `line_id` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `daily_target` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('planned','active','done','reassigned') NOT NULL DEFAULT 'planned',
  `note` VARCHAR(150) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  INDEX (`mo_id`), INDEX (`line_id`, `start_date`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`line_id`) REFERENCES `production_lines`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `production_logs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `log_date` DATE NOT NULL,
  `shift` ENUM('day','evening','night') NOT NULL DEFAULT 'day',
  `hour_from` TIME DEFAULT NULL,
  `hour_to` TIME DEFAULT NULL,
  `mo_id` INT UNSIGNED NOT NULL,
  `line_id` INT UNSIGNED NOT NULL,
  `qty_input` INT UNSIGNED NOT NULL DEFAULT 0,          -- bundles/pieces loaded onto the line
  `qty_output` INT UNSIGNED NOT NULL DEFAULT 0,         -- pieces sewn
  `qty_rework` INT UNSIGNED NOT NULL DEFAULT 0,
  `target_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `workers` INT UNSIGNED NOT NULL DEFAULT 0,
  `hours` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `downtime_min` INT UNSIGNED NOT NULL DEFAULT 0,
  `delay_reason` VARCHAR(150) DEFAULT NULL,
  `labour_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `overhead_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`log_date`), INDEX (`mo_id`), INDEX (`line_id`, `log_date`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`),
  FOREIGN KEY (`line_id`) REFERENCES `production_lines`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- QUALITY
-- ---------------------------------------------------------------------
CREATE TABLE `defect_types` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(80) NOT NULL,
  `stage` ENUM('material','cutting','inline','final','all') NOT NULL DEFAULT 'all',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE `inspections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `insp_no` VARCHAR(30) NOT NULL UNIQUE,
  `stage` ENUM('material','cutting','inline','final') NOT NULL,
  `mo_id` INT UNSIGNED DEFAULT NULL,
  `line_id` INT UNSIGNED DEFAULT NULL,
  `grn_id` INT UNSIGNED DEFAULT NULL,
  `material_id` INT UNSIGNED DEFAULT NULL,
  `insp_date` DATE NOT NULL,
  `inspector_id` INT UNSIGNED DEFAULT NULL,
  `qty_inspected` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_passed` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_failed` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_rework` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_reject` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `qty_reworked` DECIMAL(14,3) NOT NULL DEFAULT 0,
  `aql_level` VARCHAR(20) DEFAULT NULL,
  `sample_size` INT UNSIGNED DEFAULT NULL,
  `accept_no` INT UNSIGNED DEFAULT NULL,
  `result` ENUM('pass','fail','conditional') NOT NULL DEFAULT 'pass',
  `status` ENUM('submitted','approved','rejected') NOT NULL DEFAULT 'submitted',
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`stage`), INDEX (`mo_id`), INDEX (`line_id`), INDEX (`insp_date`)
) ENGINE=InnoDB;

CREATE TABLE `inspection_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `inspection_id` INT UNSIGNED NOT NULL,
  `mo_line_id` INT UNSIGNED NOT NULL,
  `qty_inspected` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_passed` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_failed` INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (`inspection_id`) REFERENCES `inspections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `inspection_defects` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `inspection_id` INT UNSIGNED NOT NULL,
  `defect_type_id` INT UNSIGNED NOT NULL,
  `qty` DECIMAL(14,3) NOT NULL,
  `disposition` ENUM('rework','reject','return_supplier','accept') NOT NULL DEFAULT 'rework',
  FOREIGN KEY (`inspection_id`) REFERENCES `inspections`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`defect_type_id`) REFERENCES `defect_types`(`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- FINISHING, PACKING, FINISHED GOODS RECEIPT
-- ---------------------------------------------------------------------
CREATE TABLE `finishing_records` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `fin_no` VARCHAR(30) NOT NULL UNIQUE,
  `mo_id` INT UNSIGNED NOT NULL,
  `rec_date` DATE NOT NULL,
  `workers` INT UNSIGNED NOT NULL DEFAULT 0,
  `hours` DECIMAL(5,1) NOT NULL DEFAULT 0,
  `qty_finished` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_rework` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_rejected` INT UNSIGNED NOT NULL DEFAULT 0,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `finishing_lines` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `finishing_id` INT UNSIGNED NOT NULL,
  `mo_line_id` INT UNSIGNED NOT NULL,
  `qty_finished` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_rework` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty_rejected` INT UNSIGNED NOT NULL DEFAULT 0,
  FOREIGN KEY (`finishing_id`) REFERENCES `finishing_records`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `cartons` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `carton_no` VARCHAR(30) NOT NULL UNIQUE,
  `mo_id` INT UNSIGNED NOT NULL,
  `packed_date` DATE NOT NULL,
  `total_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('packed','in_fg','dispatched') NOT NULL DEFAULT 'packed',
  `created_by` INT UNSIGNED DEFAULT NULL,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `carton_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `carton_id` INT UNSIGNED NOT NULL,
  `mo_line_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  FOREIGN KEY (`carton_id`) REFERENCES `cartons`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE `fg_receipts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `fgr_no` VARCHAR(30) NOT NULL UNIQUE,
  `mo_id` INT UNSIGNED NOT NULL,
  `warehouse_id` INT UNSIGNED NOT NULL,
  `rec_date` DATE NOT NULL,
  `qty_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `unit_cost` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `cost_total` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `is_final` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `fg_receipt_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `receipt_id` INT UNSIGNED NOT NULL,
  `mo_line_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  FOREIGN KEY (`receipt_id`) REFERENCES `fg_receipts`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- COSTING & TIME-AND-ACTION
-- ---------------------------------------------------------------------
CREATE TABLE `mo_cost_entries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `mo_id` INT UNSIGNED NOT NULL,
  `kind` ENUM('labour','overhead','other') NOT NULL,
  `source` VARCHAR(30) NOT NULL,                        -- production_log | cutting | finishing | manual
  `source_id` INT UNSIGNED DEFAULT NULL,
  `entry_date` DATE NOT NULL,
  `amount` DECIMAL(14,2) NOT NULL,
  `note` VARCHAR(255) DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`mo_id`),
  FOREIGN KEY (`mo_id`) REFERENCES `manufacturing_orders`(`id`)
) ENGINE=InnoDB;

CREATE TABLE `tna_tasks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `so_id` INT UNSIGNED NOT NULL,
  `mo_id` INT UNSIGNED DEFAULT NULL,
  `seq` INT UNSIGNED NOT NULL DEFAULT 0,
  `name` VARCHAR(100) NOT NULL,
  `department` VARCHAR(60) DEFAULT NULL,
  `auto_key` VARCHAR(30) DEFAULT NULL,
  `planned_start` DATE NOT NULL,
  `planned_end` DATE NOT NULL,
  `actual_start` DATE DEFAULT NULL,
  `actual_end` DATE DEFAULT NULL,
  `status` ENUM('pending','in_progress','completed') NOT NULL DEFAULT 'pending',
  `remarks` VARCHAR(255) DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  INDEX (`so_id`), INDEX (`planned_end`),
  FOREIGN KEY (`so_id`) REFERENCES `sales_orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- ESSENTIAL SEED DATA (chart of accounts, settings, departments, owner account)
-- ---------------------------------------------------------------------
INSERT INTO `accounts` (`code`,`name`,`type`,`is_system`) VALUES
('1000','Cash in Hand','asset',1),
('1010','Bank Account','asset',1),
('1100','Accounts Receivable','asset',1),
('1200','Raw Materials Inventory','asset',1),
('1210','Work-in-Progress (WIP)','asset',1),
('1220','Finished Goods Inventory','asset',1),
('1300','Input Tax (VAT Receivable)','asset',1),
('1500','Plant & Machinery','asset',0),
('2000','Accounts Payable','liability',1),
('2100','Goods Received Not Invoiced','liability',1),
('2200','Output Tax (VAT Payable)','liability',1),
('2300','Salaries & Wages Payable','liability',1),
('2310','EPF / ETF Payable','liability',1),
('3000','Owner''s Capital','equity',1),
('4000','Sales Revenue','income',1),
('4100','Sales Returns & Allowances','income',1),
('4900','Other Income','income',0),
('5000','Cost of Goods Sold','cogs',1),
('5100','Inventory Adjustments & Production Losses','cogs',1),
('5200','Purchase Price Variance','cogs',1),
('5300','Factory Wages & Labour','cogs',1),
('5390','Labour Applied to Production','cogs',1),
('5400','Factory Electricity & Utilities','cogs',1),
('5410','Machine Repairs & Maintenance','cogs',1),
('5420','Factory Rent & Other Overheads','cogs',1),
('5490','Overheads Applied to Production','cogs',1),
('6000','Warehouse Rent','expense',0),
('6010','Staff Salaries (Non-factory)','expense',0),
('6020','Vehicle Fuel','expense',0),
('6030','Transportation & Shipping','expense',0),
('6040','Vehicle Maintenance','expense',0),
('6050','Office Electricity & Utilities','expense',0),
('6060','Packaging','expense',0),
('6070','Office Expenses','expense',0),
('6900','Other Expenses','expense',0);

INSERT INTO `expense_categories` (`name`,`account_id`)
SELECT n, (SELECT id FROM accounts WHERE code = c) FROM (
  SELECT 'Factory electricity' n, '5400' c UNION ALL SELECT 'Machine repairs & spares','5410' UNION ALL SELECT 'Factory rent & overheads','5420'
  UNION ALL SELECT 'Office rent','6000' UNION ALL SELECT 'Staff salaries (non-factory)','6010' UNION ALL SELECT 'Vehicle fuel','6020'
  UNION ALL SELECT 'Transport & shipping','6030' UNION ALL SELECT 'Vehicle maintenance','6040' UNION ALL SELECT 'Office utilities','6050'
  UNION ALL SELECT 'Packaging','6060' UNION ALL SELECT 'Office expenses','6070' UNION ALL SELECT 'Other','6900') t;

INSERT INTO `departments` (`code`,`name`,`is_factory`) VALUES
('MGT','Management',0),('SAL','Sales & Merchandising',0),('PRO','Procurement',0),('STR','Stores / Warehouse',1),('PLN','Production Planning',1),
('CUT','Cutting',1),('SEW','Sewing',1),('FIN','Finishing & Packing',1),('QC','Quality Control',1),('MNT','Maintenance',1),('ACC','Finance & Accounts',0),('HR','HR & Admin',0);

INSERT INTO `defect_types` (`name`,`stage`) VALUES
('Fabric hole / flaw','material'),('Shade variation','material'),('Width / GSM out of spec','material'),('Wrong colour','material'),('Short length per roll','material'),
('Wrong pattern / size cut','cutting'),('Cut piece measurement off','cutting'),('Fabric defect in cut piece','cutting'),('Notch / mark missing','cutting'),
('Incorrect stitching','inline'),('Skipped / broken stitch','inline'),('Uneven seam','inline'),('Loose thread','inline'),('Missing component','inline'),('Puckering','inline'),
('Measurement issue','final'),('Stain / oil mark','final'),('Missing label','final'),('Button / zipper fault','final'),('Poor pressing / finishing','final'),('Colour inconsistency','final');

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('company_name', 'Calitrade Apparel (Pvt) Ltd'),
('company_address', 'No. 112, Industrial Zone, Biyagama, Sri Lanka'),
('company_phone', '+94 11 245 7788'),
('company_email', 'info@calitrade.lk'),
('tax_name', 'VAT'),
('tax_no', 'VAT 134455667-7000'),
('currency_symbol', 'Rs.'),
('allocation_policy', 'fifo'),
('expiry_warning_days', '90'),
('expiry_critical_days', '30'),
('credit_include_open_orders', '1'),
('flag_overdue_customers', '1'),
('max_rep_discount_pct', '5'),
('po_approval_threshold', '1000000'),
('invoice_match_tolerance_pct', '1'),
('default_payment_terms', '30'),
('so_prefix', 'SO'), ('po_prefix', 'PO'), ('grn_prefix', 'GRN'), ('dn_prefix', 'DN'), ('inv_prefix', 'INV'),
('std_labour_rate_hour', '160'),
('overhead_rate_hour', '95'),
('fabric_wastage_alert_pct', '3'),
('epf_employee_pct', '8'), ('epf_employer_pct', '12'), ('etf_pct', '3'),
('ot_multiplier', '1.5'), ('working_days_month', '26'), ('working_hours_day', '8');

-- Owner account: username "admin", password "admin123" (CHANGE THIS IN PRODUCTION)
INSERT INTO `users` (`username`, `password_hash`, `full_name`, `email`, `role`, `is_active`) VALUES
('admin', '$2y$10$A1Djd5beAmr4hIRvvjK.eeSK85AQSpOGhzxHCy0H5jHhEmDHgeevS', 'Business Owner', 'owner@calitrade.lk', 'owner', 1);
