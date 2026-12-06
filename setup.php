<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/helpers.php';

$cfg = get_db_config();
$messages = [];
$errors = [];

try {
    $serverPdo = get_server_pdo();
    $dbNameQuoted = '`' . str_replace('`', '``', $cfg['dbname']) . '`';
    $serverPdo->exec("CREATE DATABASE IF NOT EXISTS {$dbNameQuoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $messages[] = "Đã sẵn sàng cơ sở dữ liệu '{$cfg['dbname']}'.";

    $pdo = get_pdo();

    $ddlStatements = [
        "CREATE TABLE IF NOT EXISTS `users` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(120) NOT NULL,
            `identifier` VARCHAR(190) NOT NULL,
            `email` VARCHAR(190) NOT NULL DEFAULT '',
            `phone` VARCHAR(24) NOT NULL DEFAULT '',
            `address` VARCHAR(255) NOT NULL DEFAULT '',
            `password_hash` VARCHAR(255) NOT NULL,
            `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_users_identifier` (`identifier`),
            KEY `idx_users_role` (`role`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `products` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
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
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_products_slug` (`slug`),
            KEY `idx_products_category` (`category`),
            KEY `idx_products_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `vouchers` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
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
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_vouchers_code` (`code`),
            KEY `idx_vouchers_season` (`season`),
            KEY `idx_vouchers_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `orders` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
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
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_orders_code` (`order_code`),
            KEY `idx_orders_user_id` (`user_id`),
            KEY `idx_orders_created` (`created_at`),
            CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS `order_items` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `order_id` INT UNSIGNED NOT NULL,
            `product_id` INT UNSIGNED NULL DEFAULT NULL,
            `product_name` VARCHAR(180) NOT NULL,
            `variant` VARCHAR(80) NOT NULL DEFAULT '',
            `unit_price` INT UNSIGNED NOT NULL DEFAULT 0,
            `qty` INT UNSIGNED NOT NULL DEFAULT 1,
            `line_total` INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            KEY `idx_order_items_order_id` (`order_id`),
            CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];

    foreach ($ddlStatements as $sql) {
        $pdo->exec($sql);
    }
    $messages[] = 'Đã kiểm tra và khởi tạo 5 bảng dữ liệu (users, products, vouchers, orders, order_items).';

    $uploadDir = __DIR__ . '/assets/uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    // Seed users
    $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $insertUser = $pdo->prepare(
            'INSERT INTO users (name, identifier, email, phone, address, password_hash, role, is_active)
             VALUES (:name, :identifier, :email, :phone, :address, :password_hash, :role, 1)'
        );
        $insertUser->execute([
            ':name' => 'Quản trị viên MỘC',
            ':identifier' => 'admin@mocstudio.vn',
            ':email' => 'admin@mocstudio.vn',
            ':phone' => '0900000001',
            ':address' => 'Văn phòng MỘC STUDIO, Quận 1, TP.HCM',
            ':password_hash' => password_hash('admin123', PASSWORD_DEFAULT),
            ':role' => 'admin',
        ]);
        $insertUser->execute([
            ':name' => 'Nguyễn Minh Anh',
            ':identifier' => 'khach@mocstudio.vn',
            ':email' => 'khach@mocstudio.vn',
            ':phone' => '0912345678',
            ':address' => 'Số 18 Lê Lợi, Quận 1, TP.HCM',
            ':password_hash' => password_hash('123456', PASSWORD_DEFAULT),
            ':role' => 'customer',
        ]);
        $messages[] = 'Đã tạo sẵn tài khoản Admin (admin@mocstudio.vn) và tài khoản khách mẫu (khach@mocstudio.vn).';
    } else {
        $messages[] = "Bảng users đã có {$userCount} tài khoản (giữ nguyên dữ liệu hiện tại).";
    }

    // Seed products
    $productCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if ($productCount === 0) {
        $seedProducts = [
            [
                'slug' => 'ao-thun-cotton-kem',
                'name' => 'Áo Thun Cotton Heavyweight',
                'category' => 'Áo',
                'price' => 249000,
                'original_price' => 299000,
                'tag' => 'Bán chạy',
                'rating' => 4.9,
                'sold' => 328,
                'variant_label' => 'Kích thước',
                'variants' => ['S', 'M', 'L', 'XL'],
                'image' => 'assets/images/ao-thun.png',
                'description' => 'Chất liệu cotton 250gsm dày dặn, thoáng mát và giữ form chuẩn sau nhiều lần giặt. Phom dáng suông dễ phối cùng quần jeans, kaki hoặc mặc layer hằng ngày.',
            ],
            [
                'slug' => 'ao-so-mi-linen-trang',
                'name' => 'Áo Sơ Mi Linen Tay Dài',
                'category' => 'Áo',
                'price' => 389000,
                'original_price' => null,
                'tag' => 'Mới',
                'rating' => 4.8,
                'sold' => 142,
                'variant_label' => 'Kích thước',
                'variants' => ['S', 'M', 'L'],
                'image' => 'assets/images/ao-so-mi.png',
                'description' => 'Vải linen pha cotton mềm nhẹ, hạn chế nhăn và thấm hút mồ hôi tốt cho khí hậu nhiệt đới. Thiết kế cổ đứng tối giản phù hợp cả đi làm lẫn dạo phố.',
            ],
            [
                'slug' => 'ao-khoac-kaki',
                'name' => 'Áo Khoác Kaki Form Rộng',
                'category' => 'Áo',
                'price' => 549000,
                'original_price' => 650000,
                'tag' => 'Giảm sâu',
                'rating' => 4.9,
                'sold' => 96,
                'variant_label' => 'Kích thước',
                'variants' => ['M', 'L', 'XL'],
                'image' => 'assets/images/ao-khoac.png',
                'description' => 'Kaki dệt chéo bền chắc màu cát ấm, có hai túi hộp trước tiện dụng và đường may hai kim sắc nét. Dễ dàng khoác ngoài áo thun cho những ngày se lạnh hoặc tránh nắng.',
            ],
            [
                'slug' => 'tui-tote-canvas',
                'name' => 'Túi Tote Canvas Đeo Vai',
                'category' => 'Túi',
                'price' => 179000,
                'original_price' => null,
                'tag' => 'Bán chạy',
                'rating' => 4.8,
                'sold' => 512,
                'variant_label' => 'Màu sắc',
                'variants' => ['Kem', 'Đen', 'Xanh rêu'],
                'image' => 'assets/images/tui-tote.png',
                'description' => 'Vải bố canvas 14oz đứng dáng, vừa vặn laptop 14 inch, sổ tay và bình nước cá nhân. Bên trong có ngăn nhỏ khóa kéo giúp cất gọn chìa khóa và thẻ xe.',
            ],
            [
                'slug' => 'balo-toi-gian',
                'name' => 'Balo Laptop Tối Giản 15"',
                'category' => 'Túi',
                'price' => 490000,
                'original_price' => 560000,
                'tag' => null,
                'rating' => 4.9,
                'sold' => 215,
                'variant_label' => 'Màu sắc',
                'variants' => ['Đen nhám', 'Xám ghi'],
                'image' => 'assets/images/balo.png',
                'description' => 'Thiết kế gọn gàng với chất liệu vải trượt nước nhẹ, ngăn chống sốc riêng cho laptop 15 inch và quai đeo đệm êm giảm áp lực vai khi di chuyển cả ngày.',
            ],
            [
                'slug' => 'mu-luoi-trai',
                'name' => 'Mũ Lưỡi Trai Cotton Washed',
                'category' => 'Phụ kiện',
                'price' => 149000,
                'original_price' => null,
                'tag' => null,
                'rating' => 4.7,
                'sold' => 284,
                'variant_label' => 'Màu sắc',
                'variants' => ['Be', 'Đen', 'Navy'],
                'image' => 'assets/images/mu-luoi-trai.png',
                'description' => 'Bề mặt cotton wash mềm mại tự nhiên, vành cong nhẹ tôn dáng khuôn mặt. Khóa gài kim loại phía sau giúp điều chỉnh kích cỡ linh hoạt cho nhiều vòng đầu.',
            ],
            [
                'slug' => 'kinh-mat-acetate',
                'name' => 'Kính Mát Gọng Acetate Cổ Điển',
                'category' => 'Phụ kiện',
                'price' => 279000,
                'original_price' => null,
                'tag' => 'Mới',
                'rating' => 4.8,
                'sold' => 119,
                'variant_label' => 'Màu sắc',
                'variants' => ['Đen bóng', 'Đồi mồi'],
                'image' => 'assets/images/kinh-mat.svg',
                'description' => 'Gọng acetate đúc nhẹ tay và bền màu, tròng kính chống tia UV400 bảo vệ mắt hiệu quả khi lái xe hoặc hoạt động ngoài trời. Kèm hộp đựng và khăn lau microfiber.',
            ],
            [
                'slug' => 'giay-sneaker-canvas',
                'name' => 'Giày Sneaker Canvas Low-Top',
                'category' => 'Giày dép',
                'price' => 590000,
                'original_price' => 690000,
                'tag' => 'Bán chạy',
                'rating' => 4.9,
                'sold' => 407,
                'variant_label' => 'Size giày',
                'variants' => ['39', '40', '41', '42'],
                'image' => 'assets/images/giay-sneaker.png',
                'description' => 'Thân giày canvas thoáng khí kết hợp đế cao su lưu hóa êm chân và bám đường tốt. Tông trắng ngà cổ điển dễ phối cùng mọi trang phục thường nhật.',
            ],
        ];

        $insertProduct = $pdo->prepare(
            'INSERT INTO products (slug, name, category, price, original_price, tag, rating, sold, variant_label, variants_json, image, description, is_active)
             VALUES (:slug, :name, :category, :price, :original_price, :tag, :rating, :sold, :variant_label, :variants_json, :image, :description, 1)'
        );

        foreach ($seedProducts as $item) {
            $insertProduct->execute([
                ':slug' => $item['slug'],
                ':name' => $item['name'],
                ':category' => $item['category'],
                ':price' => $item['price'],
                ':original_price' => $item['original_price'],
                ':tag' => $item['tag'],
                ':rating' => $item['rating'],
                ':sold' => $item['sold'],
                ':variant_label' => $item['variant_label'],
                ':variants_json' => json_encode($item['variants'], JSON_UNESCAPED_UNICODE),
                ':image' => $item['image'],
                ':description' => $item['description'],
            ]);
        }
        $messages[] = 'Đã thêm 8 sản phẩm mẫu vào bảng products.';
    } else {
        $messages[] = "Bảng products đã có {$productCount} sản phẩm (giữ nguyên dữ liệu hiện tại).";
    }

    // Seed seasonal vouchers
    $voucherCount = (int)$pdo->query('SELECT COUNT(*) FROM vouchers')->fetchColumn();
    if ($voucherCount === 0) {
        $seedVouchers = [
            [
                'code' => 'GIAM10',
                'label' => 'Giảm 10% (tối đa 100k)',
                'season' => 'Quanh năm',
                'type' => 'percent',
                'value' => 10,
                'max_discount' => 100000,
                'min_subtotal' => 0,
                'member_only' => 0,
                'starts_at' => null,
                'ends_at' => null,
            ],
            [
                'code' => 'CHAO50',
                'label' => 'Giảm 50k cho đơn từ 300k',
                'season' => 'Quanh năm',
                'type' => 'fixed',
                'value' => 50000,
                'max_discount' => null,
                'min_subtotal' => 300000,
                'member_only' => 0,
                'starts_at' => null,
                'ends_at' => null,
            ],
            [
                'code' => 'FREESHIP',
                'label' => 'Miễn phí vận chuyển',
                'season' => 'Quanh năm',
                'type' => 'freeship',
                'value' => 0,
                'max_discount' => null,
                'min_subtotal' => 0,
                'member_only' => 0,
                'starts_at' => null,
                'ends_at' => null,
            ],
            [
                'code' => 'MEMBER15',
                'label' => 'Giảm 15% thành viên (tối đa 150k)',
                'season' => 'Thành viên',
                'type' => 'percent',
                'value' => 15,
                'max_discount' => 150000,
                'min_subtotal' => 0,
                'member_only' => 1,
                'starts_at' => null,
                'ends_at' => null,
            ],
            [
                'code' => 'THUDONG20',
                'label' => 'Ưu đãi Thu Đông giảm 20% (tối đa 200k)',
                'season' => 'Thu Đông',
                'type' => 'percent',
                'value' => 20,
                'max_discount' => 200000,
                'min_subtotal' => 400000,
                'member_only' => 0,
                'starts_at' => null,
                'ends_at' => null,
            ],
            [
                'code' => 'XUAN2026',
                'label' => 'Lì xì Mùa Xuân giảm 80k đơn từ 500k',
                'season' => 'Mùa Xuân',
                'type' => 'fixed',
                'value' => 80000,
                'max_discount' => null,
                'min_subtotal' => 500000,
                'member_only' => 0,
                'starts_at' => '2026-01-15',
                'ends_at' => '2026-03-31',
            ],
        ];

        $insertVoucher = $pdo->prepare(
            'INSERT INTO vouchers (code, label, season, type, value, max_discount, min_subtotal, member_only, starts_at, ends_at, is_active)
             VALUES (:code, :label, :season, :type, :value, :max_discount, :min_subtotal, :member_only, :starts_at, :ends_at, 1)'
        );
        foreach ($seedVouchers as $v) {
            $insertVoucher->execute([
                ':code' => $v['code'],
                ':label' => $v['label'],
                ':season' => $v['season'],
                ':type' => $v['type'],
                ':value' => $v['value'],
                ':max_discount' => $v['max_discount'],
                ':min_subtotal' => $v['min_subtotal'],
                ':member_only' => $v['member_only'],
                ':starts_at' => $v['starts_at'],
                ':ends_at' => $v['ends_at'],
            ]);
        }
        $messages[] = 'Đã thêm 6 mã voucher (gồm voucher quanh năm, thành viên và theo mùa).';
    } else {
        $messages[] = "Bảng vouchers đã có {$voucherCount} mã (giữ nguyên dữ liệu hiện tại).";
    }
} catch (Throwable $e) {
    $errors[] = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Cài đặt cơ sở dữ liệu — MỘC STUDIO</title>
  <style>
    body {
      margin: 0;
      padding: 36px 16px;
      font-family: system-ui, -apple-system, 'Segoe UI', sans-serif;
      background: #faf9f6;
      color: #18181b;
      line-height: 1.55;
    }
    .card {
      max-width: 700px;
      margin: 0 auto;
      background: #ffffff;
      border: 1px solid #e7e5e0;
      border-radius: 16px;
      padding: 28px;
      box-shadow: 0 12px 30px rgba(24, 24, 27, 0.06);
    }
    .eyebrow {
      font-size: 12px;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: #c2410c;
    }
    h1 {
      margin: 6px 0 10px;
      font-size: 24px;
    }
    .alert {
      padding: 12px 14px;
      border-radius: 10px;
      margin: 14px 0;
      font-size: 14px;
    }
    .alert-ok {
      background: #ecfdf3;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .alert-err {
      background: #fef2f2;
      color: #b91c1c;
      border: 1px solid #fecaca;
    }
    ul {
      margin: 10px 0 18px;
      padding-left: 20px;
      font-size: 14px;
    }
    .creds {
      background: #f5f4f0;
      border: 1px solid #e7e5e0;
      border-radius: 12px;
      padding: 14px 16px;
      font-size: 14px;
      margin-bottom: 20px;
    }
    .creds code {
      background: #ffffff;
      padding: 2px 6px;
      border-radius: 4px;
      border: 1px solid #e7e5e0;
    }
    .actions {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 10px 18px;
      border-radius: 8px;
      font-weight: 600;
      font-size: 14px;
      text-decoration: none;
    }
    .btn-primary {
      background: #1c1917;
      color: #ffffff;
    }
    .btn-secondary {
      background: #f5f4f0;
      color: #18181b;
      border: 1px solid #e7e5e0;
    }
  </style>
</head>
<body>
  <div class="card">
    <span class="eyebrow">Laragon • PHP + MySQL Setup</span>
    <h1>Khởi tạo hệ thống MỘC STUDIO</h1>

    <?php if (count($errors) > 0): ?>
      <div class="alert alert-err">
        <strong>Không thể kết nối hoặc khởi tạo MySQL:</strong>
        <ul>
          <?php foreach ($errors as $err): ?>
            <li><?= h($err) ?></li>
          <?php endforeach; ?>
        </ul>
        Hãy kiểm tra MySQL trong Laragon đã bấm <strong>Start All</strong> chưa, hoặc cấu hình lại thông số tại <code>config/db.php</code>.
      </div>
    <?php else: ?>
      <div class="alert alert-ok">
        <strong>Cài đặt thành công!</strong> Hệ thống PHP &amp; MySQL đã sẵn sàng hoạt động.
      </div>
      <ul>
        <?php foreach ($messages as $msg): ?>
          <li><?= h($msg) ?></li>
        <?php endforeach; ?>
      </ul>

      <div class="creds">
        <p style="margin:0 0 6px;"><strong>Tài khoản mặc định:</strong></p>
        <p style="margin:0 0 4px;">• <strong>Admin:</strong> <code>admin@mocstudio.vn</code> / mật khẩu <code>admin123</code></p>
        <p style="margin:0;">• <strong>Khách hàng mẫu:</strong> <code>khach@mocstudio.vn</code> / mật khẩu <code>123456</code></p>
      </div>

      <div class="actions">
        <a class="btn btn-primary" href="admin/index.php">Vào trang Quản trị (Admin)</a>
        <a class="btn btn-secondary" href="index.html">Mở trang bán hàng</a>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
