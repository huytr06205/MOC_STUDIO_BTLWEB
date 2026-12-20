-- =====================================================================
-- LƯỢC ĐỒ CƠ SỞ DỮ LIỆU: MỘC STUDIO
-- Gồm 5 bảng: users (tài khoản), products (sản phẩm), vouchers (mã giảm),
-- orders (đơn hàng) và order_items (chi tiết từng món trong đơn).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `moc_studio` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `moc_studio`;

-- 1. Bảng tài khoản người dùng & quản trị viên
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `identifier` VARCHAR(190) NOT NULL,
  `email` VARCHAR(190) NOT NULL DEFAULT '',
  `phone` VARCHAR(24) NOT NULL DEFAULT '',
  `address` VARCHAR(255) NOT NULL DEFAULT '',
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_users_identifier` (`identifier`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Bảng danh sách sản phẩm cửa hàng
CREATE TABLE IF NOT EXISTS `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(160) NOT NULL,
  `name` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `price` INT UNSIGNED NOT NULL,
  `original_price` INT UNSIGNED NULL DEFAULT NULL,
  `tag` VARCHAR(60) NULL DEFAULT NULL,
  `rating` DECIMAL(2,1) NOT NULL DEFAULT 4.9,
  `sold` INT UNSIGNED NOT NULL DEFAULT 0,
  `variant_label` VARCHAR(80) NOT NULL DEFAULT 'Kích thước',
  `variants_json` TEXT NOT NULL,
  `image` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_products_slug` (`slug`),
  KEY `idx_products_category` (`category`),
  KEY `idx_products_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Bảng mã giảm giá (voucher) theo mùa & thành viên
CREATE TABLE IF NOT EXISTS `vouchers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(40) NOT NULL,
  `label` VARCHAR(180) NOT NULL,
  `season` VARCHAR(60) NOT NULL DEFAULT 'Quanh năm',
  `type` ENUM('percent', 'fixed', 'freeship') NOT NULL DEFAULT 'percent',
  `value` INT UNSIGNED NOT NULL DEFAULT 0,
  `max_discount` INT UNSIGNED NULL DEFAULT NULL,
  `min_subtotal` INT UNSIGNED NOT NULL DEFAULT 0,
  `member_only` TINYINT(1) NOT NULL DEFAULT 0,
  `starts_at` DATE NULL DEFAULT NULL,
  `ends_at` DATE NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_vouchers_code` (`code`),
  KEY `idx_vouchers_season` (`season`),
  KEY `idx_vouchers_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Bảng thông tin đơn hàng
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_code` VARCHAR(32) NOT NULL,
  `user_id` INT UNSIGNED NULL DEFAULT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_phone` VARCHAR(24) NOT NULL,
  `customer_address` VARCHAR(255) NOT NULL,
  `customer_note` VARCHAR(255) NOT NULL DEFAULT '',
  `payment_method` ENUM('cod', 'bank') NOT NULL DEFAULT 'cod',
  `voucher_code` VARCHAR(40) NOT NULL DEFAULT '',
  `total_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `subtotal` INT UNSIGNED NOT NULL DEFAULT 0,
  `discount` INT UNSIGNED NOT NULL DEFAULT 0,
  `shipping_fee` INT UNSIGNED NOT NULL DEFAULT 0,
  `final_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('pending', 'confirmed', 'shipping', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uniq_orders_code` (`order_code`),
  KEY `idx_orders_user_id` (`user_id`),
  KEY `idx_orders_created` (`created_at`),
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Bảng chi tiết từng sản phẩm trong mỗi đơn hàng
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NULL DEFAULT NULL,
  `product_name` VARCHAR(180) NOT NULL,
  `variant` VARCHAR(80) NOT NULL DEFAULT '',
  `unit_price` INT UNSIGNED NOT NULL DEFAULT 0,
  `qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `line_total` INT UNSIGNED NOT NULL DEFAULT 0,
  KEY `idx_order_items_order_id` (`order_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
