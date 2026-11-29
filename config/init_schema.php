<?php
/**
 * Idempotent production schema & migration helper.
 * Ensures all required tables and columns exist without inserting demo users or fake reviews.
 */
function ricelink_column_exists(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return ((int)($res['cnt'] ?? 0)) > 0;
}

function ricelink_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $conn->query("
        CREATE TABLE IF NOT EXISTS `users` (
            `user_id` INT(11) NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(100) NOT NULL,
            `email` VARCHAR(100) NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `role` ENUM('farmer','customer','admin') NOT NULL DEFAULT 'farmer',
            `phone` VARCHAR(25) DEFAULT NULL,
            `address` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`user_id`),
            UNIQUE KEY `email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `paddy_types` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(100) NOT NULL,
            `grade` VARCHAR(50) NOT NULL DEFAULT 'Grade A',
            `category` VARCHAR(50) NOT NULL DEFAULT 'Rice',
            `badge_text` VARCHAR(40) DEFAULT NULL,
            `description` TEXT DEFAULT NULL,
            `image_path` VARCHAR(255) DEFAULT NULL,
            `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `selling_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `mrp_price` DECIMAL(10,2) DEFAULT NULL,
            `stock_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `min_order_kg` DECIMAL(10,2) NOT NULL DEFAULT 5.00,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `sales` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `user_id` INT(11) DEFAULT NULL,
            `paddy_type_id` INT(11) DEFAULT NULL,
            `quantity` DECIMAL(10,2) NOT NULL,
            `price` DECIMAL(10,2) NOT NULL,
            `total` DECIMAL(10,2) NOT NULL,
            `quality_grade` VARCHAR(40) DEFAULT 'Standard',
            `phone` VARCHAR(25) DEFAULT NULL,
            `address` VARCHAR(255) DEFAULT NULL,
            `pickup_date` DATE DEFAULT NULL,
            `notes` TEXT DEFAULT NULL,
            `admin_note` VARCHAR(255) DEFAULT NULL,
            `status` ENUM('Pending','Approved','Rejected','Paid') NOT NULL DEFAULT 'Pending',
            `stock_added` TINYINT(1) NOT NULL DEFAULT 0,
            `paid_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`),
            KEY `idx_sales_user` (`user_id`),
            KEY `idx_sales_paddy` (`paddy_type_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `customer_orders` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `order_number` VARCHAR(30) NOT NULL,
            `customer_id` INT(11) NOT NULL,
            `total_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `promo_code` VARCHAR(30) DEFAULT NULL,
            `discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `delivery_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `total_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `delivery_method` ENUM('Delivery','Pickup') NOT NULL DEFAULT 'Delivery',
            `payment_method` ENUM('Cash on Delivery','Bank Transfer','Card') NOT NULL DEFAULT 'Cash on Delivery',
            `payment_status` ENUM('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
            `order_status` ENUM('Pending','Confirmed','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Pending',
            `recipient_name` VARCHAR(120) DEFAULT NULL,
            `phone` VARCHAR(25) NOT NULL,
            `district` VARCHAR(80) DEFAULT 'Colombo',
            `delivery_address` VARCHAR(255) NOT NULL,
            `delivery_slot` VARCHAR(60) DEFAULT 'Morning (8AM - 12PM)',
            `notes` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_order_number` (`order_number`),
            KEY `idx_orders_customer` (`customer_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `customer_order_items` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `order_id` INT(11) NOT NULL,
            `paddy_type_id` INT(11) NOT NULL,
            `quantity_kg` DECIMAL(10,2) NOT NULL,
            `unit_price` DECIMAL(10,2) NOT NULL,
            `line_total` DECIMAL(10,2) NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_item_order` (`order_id`),
            KEY `idx_item_paddy` (`paddy_type_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `stock_movements` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `paddy_type_id` INT(11) NOT NULL,
            `movement_type` ENUM('PURCHASE_IN','SALE_OUT','ORDER_CANCEL_RETURN','ADJUSTMENT') NOT NULL,
            `quantity_change` DECIMAL(10,2) NOT NULL,
            `balance_after` DECIMAL(10,2) NOT NULL,
            `reference_type` VARCHAR(40) DEFAULT NULL,
            `reference_id` INT(11) DEFAULT NULL,
            `note` VARCHAR(255) DEFAULT NULL,
            `created_by` INT(11) DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`),
            KEY `idx_movement_paddy` (`paddy_type_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `product_reviews` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `paddy_type_id` INT(11) NOT NULL,
            `user_id` INT(11) NOT NULL,
            `rating` TINYINT(1) NOT NULL DEFAULT 5,
            `title` VARCHAR(120) DEFAULT NULL,
            `comment` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`),
            KEY `idx_rev_paddy` (`paddy_type_id`),
            KEY `idx_rev_user` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `wishlist` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `user_id` INT(11) NOT NULL,
            `paddy_type_id` INT(11) NOT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_wish_user_paddy` (`user_id`, `paddy_type_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS `promo_codes` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `code` VARCHAR(30) NOT NULL,
            `discount_type` ENUM('PERCENT','FREE_DELIVERY') NOT NULL DEFAULT 'PERCENT',
            `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `min_subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `expires_at` DATE DEFAULT NULL,
            `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_promo_code` (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Safe column migrations for existing databases
    $conn->query("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('farmer','customer','admin') NOT NULL DEFAULT 'farmer'");
    if (!ricelink_column_exists($conn, 'users', 'phone')) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `phone` VARCHAR(25) DEFAULT NULL AFTER `role`");
    }
    if (!ricelink_column_exists($conn, 'users', 'created_at')) {
        $conn->query("ALTER TABLE `users` ADD COLUMN `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() AFTER `address`");
    }

    if (!ricelink_column_exists($conn, 'paddy_types', 'grade')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `grade` VARCHAR(50) NOT NULL DEFAULT 'Grade A' AFTER `name`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'category')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `category` VARCHAR(50) NOT NULL DEFAULT 'Rice' AFTER `grade`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'badge_text')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `badge_text` VARCHAR(40) DEFAULT NULL AFTER `category`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'description')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `description` TEXT DEFAULT NULL AFTER `badge_text`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'image_path')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `image_path` VARCHAR(255) DEFAULT NULL AFTER `description`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'selling_price')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `selling_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `price`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'mrp_price')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `mrp_price` DECIMAL(10,2) DEFAULT NULL AFTER `selling_price`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'stock_kg')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `stock_kg` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `mrp_price`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'min_order_kg')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `min_order_kg` DECIMAL(10,2) NOT NULL DEFAULT 5.00 AFTER `stock_kg`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'is_active')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `min_order_kg`");
    }
    if (!ricelink_column_exists($conn, 'paddy_types', 'updated_at')) {
        $conn->query("ALTER TABLE `paddy_types` ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP()");
    }

    if (!ricelink_column_exists($conn, 'sales', 'quality_grade')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `quality_grade` VARCHAR(40) DEFAULT 'Standard' AFTER `total`");
    }
    if (!ricelink_column_exists($conn, 'sales', 'phone')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `phone` VARCHAR(25) DEFAULT NULL AFTER `quality_grade`");
    }
    if (!ricelink_column_exists($conn, 'sales', 'pickup_date')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `pickup_date` DATE DEFAULT NULL AFTER `address`");
    }
    if (!ricelink_column_exists($conn, 'sales', 'notes')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `notes` TEXT DEFAULT NULL AFTER `pickup_date`");
    }
    if (!ricelink_column_exists($conn, 'sales', 'admin_note')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `admin_note` VARCHAR(255) DEFAULT NULL AFTER `notes`");
    }
    if (!ricelink_column_exists($conn, 'sales', 'stock_added')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `stock_added` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`");
    }
    if (!ricelink_column_exists($conn, 'sales', 'paid_at')) {
        $conn->query("ALTER TABLE `sales` ADD COLUMN `paid_at` DATETIME DEFAULT NULL AFTER `stock_added`");
    }

    if (!ricelink_column_exists($conn, 'customer_orders', 'promo_code')) {
        $conn->query("ALTER TABLE `customer_orders` ADD COLUMN `promo_code` VARCHAR(30) DEFAULT NULL AFTER `subtotal`");
    }
    if (!ricelink_column_exists($conn, 'customer_orders', 'discount_amount')) {
        $conn->query("ALTER TABLE `customer_orders` ADD COLUMN `discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `promo_code`");
    }
    if (!ricelink_column_exists($conn, 'customer_orders', 'recipient_name')) {
        $conn->query("ALTER TABLE `customer_orders` ADD COLUMN `recipient_name` VARCHAR(120) DEFAULT NULL AFTER `order_status`");
    }
    if (!ricelink_column_exists($conn, 'customer_orders', 'district')) {
        $conn->query("ALTER TABLE `customer_orders` ADD COLUMN `district` VARCHAR(80) DEFAULT 'Colombo' AFTER `phone`");
    }
    if (!ricelink_column_exists($conn, 'customer_orders', 'delivery_slot')) {
        $conn->query("ALTER TABLE `customer_orders` ADD COLUMN `delivery_slot` VARCHAR(60) DEFAULT 'Morning (8AM - 12PM)' AFTER `delivery_address`");
    }

    // Master paddy varieties catalog ONLY if table is completely empty (0 stock until supplied/stocked by admin)
    $paddyCount = (int)($conn->query("SELECT COUNT(*) AS c FROM paddy_types")->fetch_assoc()['c'] ?? 0);
    if ($paddyCount === 0) {
        $conn->query("
            INSERT INTO `paddy_types` (`name`, `grade`, `category`, `description`, `image_path`, `price`, `selling_price`, `stock_kg`, `min_order_kg`, `is_active`) VALUES
            ('Samba (සම්බා)', 'Premium Grade A', 'Samba', 'Fine aromatic Samba rice & paddy sourced from local farms.', 'assets/rice_images/samba.jpg', 120.00, 155.00, 0.00, 5.00, 1),
            ('Nadu (නාඩු)', 'Standard Grade A', 'Nadu', 'Clean Sri Lankan Nadu rice ideal for everyday meals.', 'assets/rice_images/nadu.jpg', 110.00, 140.00, 0.00, 5.00, 1),
            ('White Kekulu (සුදු කැකුළු)', 'Grade A', 'Kekulu', 'Fresh raw white Kekulu rice directly from local harvests.', 'assets/rice_images/white-kekulu.jpg', 105.00, 135.00, 0.00, 5.00, 1),
            ('Red Kekulu (රතු කැකුළු)', 'Grade A', 'Kekulu', 'Traditional Red Kekulu rice with natural bran nutrients.', 'assets/rice_images/red-kekulu.jpg', 130.00, 168.00, 0.00, 5.00, 1),
            ('Keeri Samba (කීරි සම්බා)', 'Export Grade A+', 'Keeri Samba', 'Short-grain premium Keeri Samba with soft texture.', 'assets/rice_images/keeri-samba.jpg', 145.00, 190.00, 0.00, 5.00, 1)
        ");
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS `ricelink_migrations` (
            `migration_key` VARCHAR(100) NOT NULL,
            `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP(),
            PRIMARY KEY (`migration_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $imageMigrationKey = 'default_rice_images_v1';
    $migrationCheck = $conn->prepare("SELECT `migration_key` FROM `ricelink_migrations` WHERE `migration_key` = ? LIMIT 1");
    $migrationCheck->bind_param('s', $imageMigrationKey);
    $migrationCheck->execute();
    $imageMigrationApplied = (bool)$migrationCheck->get_result()->fetch_assoc();
    $migrationCheck->close();

    if (!$imageMigrationApplied) {
        $defaultRiceImages = [
            'Samba (සම්බා)' => 'assets/rice_images/samba.jpg',
            'සම්බා - Samba' => 'assets/rice_images/samba.jpg',
            'Nadu (නාඩු)' => 'assets/rice_images/nadu.jpg',
            'නාඩු - Nadu' => 'assets/rice_images/nadu.jpg',
            'White Kekulu (සුදු කැකුළු)' => 'assets/rice_images/white-kekulu.jpg',
            'කැකුලු සුදු - Kekulu White' => 'assets/rice_images/white-kekulu.jpg',
            'Red Kekulu (රතු කැකුළු)' => 'assets/rice_images/red-kekulu.jpg',
            'රතු කැකුලු - Red Kekulu' => 'assets/rice_images/red-kekulu.jpg',
            'Keeri Samba (කීරි සම්බා)' => 'assets/rice_images/keeri-samba.jpg',
            'සුදු කැකුලු - White Kekulu' => 'assets/rice_images/keeri-samba.jpg',
        ];
        $conn->begin_transaction();
        $imageStmt = $conn->prepare("UPDATE `paddy_types` SET `image_path` = ? WHERE `name` = ?");
        foreach ($defaultRiceImages as $varietyName => $imagePath) {
            $imageStmt->bind_param('ss', $imagePath, $varietyName);
            if (!$imageStmt->execute()) {
                $imageStmt->close();
                $conn->rollback();
                throw new RuntimeException('Could not assign default rice images.');
            }
        }
        $imageStmt->close();

        $migrationInsert = $conn->prepare("INSERT INTO `ricelink_migrations` (`migration_key`) VALUES (?)");
        $migrationInsert->bind_param('s', $imageMigrationKey);
        if (!$migrationInsert->execute()) {
            $migrationInsert->close();
            $conn->rollback();
            throw new RuntimeException('Could not record the default rice image migration.');
        }
        $migrationInsert->close();
        $conn->commit();
    }

    $additionalImageMigrationKey = 'additional_rice_images_v1';
    $migrationCheck = $conn->prepare("SELECT `migration_key` FROM `ricelink_migrations` WHERE `migration_key` = ? LIMIT 1");
    $migrationCheck->bind_param('s', $additionalImageMigrationKey);
    $migrationCheck->execute();
    $additionalImageMigrationApplied = (bool)$migrationCheck->get_result()->fetch_assoc();
    $migrationCheck->close();

    if (!$additionalImageMigrationApplied) {
        $additionalRiceImages = [
            'පරිවාර සම්බා - Parivar Samba' => 'assets/rice_images/parivar-samba.jpg',
            'හීනටි - Heenati' => 'assets/rice_images/heenati.jpg',
            'සුවඳැල් - Suwandel' => 'assets/rice_images/suwandel.jpg',
            'කලු හීනටි - Kalu Heenati' => 'assets/rice_images/kalu-heenati.jpg',
            'මා සුගන්ධ - Ma-Sugandha' => 'assets/rice_images/ma-sugandha.jpg',
            'ආටි 303 - AT 303' => 'assets/rice_images/at-303.jpg',
            'BG 300 - BG 300' => 'assets/rice_images/bg-300.jpg',
            'BG 352 - BG 352' => 'assets/rice_images/bg-352.jpg',
            'BG 358 - BG 358' => 'assets/rice_images/bg-358.jpg',
            'LD 356 - LD 356' => 'assets/rice_images/ld-356.jpg',
        ];
        $conn->begin_transaction();
        $imageStmt = $conn->prepare(
            "UPDATE `paddy_types` SET `image_path` = ?
             WHERE `name` = ? AND (`image_path` IS NULL OR TRIM(`image_path`) = '')"
        );
        foreach ($additionalRiceImages as $varietyName => $imagePath) {
            $imageStmt->bind_param('ss', $imagePath, $varietyName);
            if (!$imageStmt->execute()) {
                $imageStmt->close();
                $conn->rollback();
                throw new RuntimeException('Could not assign additional rice images.');
            }
        }
        $imageStmt->close();

        $migrationInsert = $conn->prepare("INSERT INTO `ricelink_migrations` (`migration_key`) VALUES (?)");
        $migrationInsert->bind_param('s', $additionalImageMigrationKey);
        if (!$migrationInsert->execute()) {
            $migrationInsert->close();
            $conn->rollback();
            throw new RuntimeException('Could not record the additional rice image migration.');
        }
        $migrationInsert->close();
        $conn->commit();
    }
}
