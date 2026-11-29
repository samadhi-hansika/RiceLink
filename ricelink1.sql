-- RiceLink Production Database Schema
-- Buying Paddy from Farmers & Selling Rice/Paddy to Customers

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+05:30";

/*!40101 SET NAMES utf8mb4 */;

CREATE DATABASE IF NOT EXISTS `ricelink1` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `ricelink1`;

-- --------------------------------------------------------
-- Users (Admin, Farmers, Customers)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('farmer','customer','admin') NOT NULL DEFAULT 'farmer',
  `phone` varchar(25) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Paddy / Rice Varieties & Warehouse Inventory
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `paddy_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `grade` varchar(50) NOT NULL DEFAULT 'Grade A',
  `category` varchar(50) NOT NULL DEFAULT 'Rice',
  `badge_text` varchar(40) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `selling_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `mrp_price` decimal(10,2) DEFAULT NULL,
  `stock_kg` decimal(10,2) NOT NULL DEFAULT 0.00,
  `min_order_kg` decimal(10,2) NOT NULL DEFAULT 5.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `paddy_types` (`id`, `name`, `grade`, `category`, `description`, `image_path`, `price`, `selling_price`, `stock_kg`, `min_order_kg`, `is_active`) VALUES
(1, 'Samba (සම්බා)', 'Premium Grade A', 'Samba', 'Fine aromatic Samba rice & paddy sourced from local farms.', 'assets/rice_images/samba.jpg', 120.00, 155.00, 0.00, 5.00, 1),
(2, 'Nadu (නාඩු)', 'Standard Grade A', 'Nadu', 'Clean Sri Lankan Nadu rice ideal for everyday meals.', 'assets/rice_images/nadu.jpg', 110.00, 140.00, 0.00, 5.00, 1),
(3, 'White Kekulu (සුදු කැකුළු)', 'Grade A', 'Kekulu', 'Fresh raw white Kekulu rice directly from local harvests.', 'assets/rice_images/white-kekulu.jpg', 105.00, 135.00, 0.00, 5.00, 1),
(4, 'Red Kekulu (රතු කැකුළු)', 'Grade A', 'Kekulu', 'Traditional Red Kekulu rice with natural bran nutrients.', 'assets/rice_images/red-kekulu.jpg', 130.00, 168.00, 0.00, 5.00, 1),
(5, 'Keeri Samba (කීරි සම්බා)', 'Export Grade A+', 'Keeri Samba', 'Short-grain premium Keeri Samba with soft texture.', 'assets/rice_images/keeri-samba.jpg', 145.00, 190.00, 0.00, 5.00, 1);

-- --------------------------------------------------------
-- Farmer Harvest Sales (Procurement: Farmer -> RiceLink)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `paddy_type_id` int(11) DEFAULT NULL,
  `quantity` decimal(10,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `quality_grade` varchar(40) DEFAULT 'Standard',
  `phone` varchar(25) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `pickup_date` date DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Paid') NOT NULL DEFAULT 'Pending',
  `stock_added` tinyint(1) NOT NULL DEFAULT 0,
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `paddy_type_id` (`paddy_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Customer Orders (Sales: RiceLink -> Customer)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(30) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `total_kg` decimal(10,2) NOT NULL DEFAULT 0.00,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `promo_code` varchar(30) DEFAULT NULL,
  `discount_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `delivery_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `delivery_method` enum('Delivery','Pickup') NOT NULL DEFAULT 'Delivery',
  `payment_method` enum('Cash on Delivery','Bank Transfer','Card') NOT NULL DEFAULT 'Cash on Delivery',
  `payment_status` enum('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
  `order_status` enum('Pending','Confirmed','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Pending',
  `recipient_name` varchar(120) DEFAULT NULL,
  `phone` varchar(25) NOT NULL,
  `district` varchar(80) DEFAULT 'Colombo',
  `delivery_address` varchar(255) NOT NULL,
  `delivery_slot` varchar(60) DEFAULT 'Morning (8AM - 12PM)',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_order_number` (`order_number`),
  KEY `idx_orders_customer` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Customer Order Line Items
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `paddy_type_id` int(11) NOT NULL,
  `quantity_kg` decimal(10,2) NOT NULL,
  `unit_price` decimal(10,2) NOT NULL,
  `line_total` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_item_order` (`order_id`),
  KEY `idx_item_paddy` (`paddy_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Stock Movements Audit Ledger
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `paddy_type_id` int(11) NOT NULL,
  `movement_type` enum('PURCHASE_IN','SALE_OUT','ORDER_CANCEL_RETURN','ADJUSTMENT') NOT NULL,
  `quantity_change` decimal(10,2) NOT NULL,
  `balance_after` decimal(10,2) NOT NULL,
  `reference_type` varchar(40) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_movement_paddy` (`paddy_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Product Reviews, Wishlist & Promo Codes
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `product_reviews` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `paddy_type_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `rating` tinyint(1) NOT NULL DEFAULT 5,
  `title` varchar(120) DEFAULT NULL,
  `comment` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_rev_paddy` (`paddy_type_id`),
  KEY `idx_rev_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wishlist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `paddy_type_id` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_wish_user_paddy` (`user_id`,`paddy_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `promo_codes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(30) NOT NULL,
  `discount_type` enum('PERCENT','FREE_DELIVERY') NOT NULL DEFAULT 'PERCENT',
  `discount_value` decimal(10,2) NOT NULL DEFAULT 0.00,
  `min_subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `expires_at` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_promo_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;
