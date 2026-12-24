-- ============================================================
-- Pharmacy Management System - Database Schema & Seed Data
-- Compatible with MySQL 8.0+ / MariaDB 10.4+ (XAMPP)
-- ============================================================

CREATE DATABASE IF NOT EXISTS `pharmacy_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `pharmacy_db`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `sale_items`;
DROP TABLE IF EXISTS `sales`;
DROP TABLE IF EXISTS `medicines`;
DROP TABLE IF EXISTS `admins`;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- 1. Admins Table (Strict Admin-Only Access)
-- ------------------------------------------------------------
CREATE TABLE `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. Medicines Inventory Table
-- ------------------------------------------------------------
CREATE TABLE `medicines` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `generic_name` VARCHAR(150) NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `batch_no` VARCHAR(60) NOT NULL,
    `location` VARCHAR(60) NOT NULL DEFAULT '',
    `expiry_date` DATE NOT NULL,
    `buy_price` DECIMAL(10, 2) NOT NULL,
    `sell_price` DECIMAL(10, 2) NOT NULL,
    `quantity` INT UNSIGNED NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_medicine_batch` (`name`, `batch_no`),
    KEY `idx_medicines_name` (`name`),
    KEY `idx_medicines_generic` (`generic_name`),
    KEY `idx_medicines_batch` (`batch_no`),
    KEY `idx_medicines_location` (`location`),
    KEY `idx_medicines_expiry` (`expiry_date`),
    KEY `idx_medicines_quantity` (`quantity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. Sales Header Table
-- ------------------------------------------------------------
CREATE TABLE `sales` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_no` VARCHAR(40) NOT NULL,
    `customer_name` VARCHAR(120) NOT NULL DEFAULT 'Walk-in Customer',
    `customer_phone` VARCHAR(30) DEFAULT NULL,
    `subtotal` DECIMAL(12, 2) NOT NULL,
    `discount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `grand_total` DECIMAL(12, 2) NOT NULL,
    `sale_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_sales_invoice_no` (`invoice_no`),
    KEY `idx_sales_date` (`sale_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. Sale Items Detail Table
-- ------------------------------------------------------------
CREATE TABLE `sale_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sale_id` INT UNSIGNED NOT NULL,
    `medicine_id` INT UNSIGNED NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `unit_price` DECIMAL(10, 2) NOT NULL,
    `total_price` DECIMAL(12, 2) NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_sale_items_sale_id` (`sale_id`),
    KEY `idx_sale_items_medicine_id` (`medicine_id`),
    CONSTRAINT `fk_sale_items_sale`
        FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_sale_items_medicine`
        FOREIGN KEY (`medicine_id`) REFERENCES `medicines` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Seed Data: Default Admin Account
-- Username: admin
-- Password: password
-- To generate a new hash: php -r "echo password_hash('YourStrongPass', PASSWORD_DEFAULT);"
-- ------------------------------------------------------------
INSERT INTO `admins` (`username`, `password_hash`) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- ------------------------------------------------------------
-- Seed Data: Sample Medicines (with Rack/Column Locations)
-- ------------------------------------------------------------
INSERT INTO `medicines` (`name`, `generic_name`, `category`, `batch_no`, `location`, `expiry_date`, `buy_price`, `sell_price`, `quantity`) VALUES
('Napa Extend 665mg', 'Paracetamol', 'Analgesic', 'NP-2026-01', 'R1, C2', DATE_ADD(CURDATE(), INTERVAL 18 MONTH), 1.50, 2.50, 250),
('Seclo 20mg', 'Omeprazole', 'Antacid', 'SC-2026-14', 'R3, C4', DATE_ADD(CURDATE(), INTERVAL 14 MONTH), 4.20, 6.00, 140),
('Azithrocin 500mg', 'Azithromycin', 'Antibiotic', 'AZ-2026-08', 'R1, C1', DATE_ADD(CURDATE(), INTERVAL 10 MONTH), 28.00, 35.00, 8),
('Monas 10mg', 'Montelukast', 'Respiratory', 'MN-2026-22', 'R4, C1', DATE_ADD(CURDATE(), INTERVAL 20 MONTH), 12.00, 16.50, 6),
('Fexo 120mg', 'Fexofenadine', 'Antihistamine', 'FX-2026-05', 'R2, C9', DATE_ADD(CURDATE(), INTERVAL 20 DAY), 6.50, 9.00, 45),
('Ceevit 250mg', 'Ascorbic Acid (Vitamin C)', 'Supplement', 'CV-2026-31', 'R5, C3', DATE_ADD(CURDATE(), INTERVAL 12 MONTH), 1.20, 2.00, 300),
('Sergel 20mg', 'Esomeprazole', 'Antacid', 'SG-2025-99', 'R3, C5', DATE_SUB(CURDATE(), INTERVAL 12 DAY), 5.00, 7.00, 18),
('Maxpro 40mg', 'Esomeprazole', 'Antacid', 'MP-2026-11', 'R3, C6', DATE_ADD(CURDATE(), INTERVAL 25 DAY), 7.50, 10.00, 5);
