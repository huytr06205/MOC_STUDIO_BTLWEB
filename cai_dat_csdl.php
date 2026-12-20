<?php
declare(strict_types=1);

// Trình cài đặt 1 chạm: tự tạo database moc_studio, 5 bảng và dữ liệu mẫu ban đầu

require_once __DIR__ . '/cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/ham_dung_chung/ho_tro.php';

$cfg = get_db_config();
$messages = [];
$errors = [];

try {
    $dbNameQuoted = '`' . str_replace('`', '``', $cfg['dbname']) . '`';
    get_server_pdo()->exec("CREATE DATABASE IF NOT EXISTS {$dbNameQuoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $messages[] = "Đã sẵn sàng cơ sở dữ liệu '{$cfg['dbname']}'.";

    $pdo = get_pdo();
    $schemaSql = file_get_contents(__DIR__ . '/co_so_du_lieu/cau_truc_bang.sql') ?: '';
    foreach (array_filter(array_map('trim', explode(';', $schemaSql))) as $stmtSql) {
        if (!preg_match('/^(CREATE\s+DATABASE|USE)\b/i', $stmtSql)) {
            $pdo->exec($stmtSql);
        }
    }
    $messages[] = 'Đã kiểm tra và khởi tạo 5 bảng dữ liệu (users, products, vouchers, orders, order_items).';

    if (!is_dir(__DIR__ . '/tai_nguyen/tai_len')) {
        mkdir(__DIR__ . '/tai_nguyen/tai_len', 0775, true);
    }

    $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $insUser = $pdo->prepare('INSERT INTO users (name, identifier, email, phone, address, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
        $insUser->execute(['Quản trị viên MỘC', 'admin@mocstudio.vn', 'admin@mocstudio.vn', '0900000001', 'Văn phòng MỘC STUDIO, Quận 1, TP.HCM', password_hash('admin123', PASSWORD_DEFAULT), 'admin']);
        $insUser->execute(['Nguyễn Minh Anh', 'khach@mocstudio.vn', 'khach@mocstudio.vn', '0912345678', 'Số 18 Lê Lợi, Quận 1, TP.HCM', password_hash('123456', PASSWORD_DEFAULT), 'customer']);
        $messages[] = 'Đã tạo sẵn tài khoản Admin (admin@mocstudio.vn) và tài khoản khách mẫu (khach@mocstudio.vn).';
    } else {
        $messages[] = "Bảng users đã có {$userCount} tài khoản (giữ nguyên dữ liệu hiện tại).";
    }

    $productCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    if ($productCount === 0) {
        $seedProducts = [
            ['ao-thun-cotton-kem', 'Áo Thun Cotton Heavyweight', 'Áo', 249000, 299000, 'Bán chạy', 4.9, 328, 'Kích thước', ['S', 'M', 'L', 'XL'], 'tai_nguyen/hinh_anh/ao-thun.png', 'Chất liệu cotton 250gsm dày dặn, thoáng mát và giữ form chuẩn sau nhiều lần giặt. Phom dáng suông dễ phối cùng quần jeans, kaki hoặc mặc layer hằng ngày.'],
            ['ao-so-mi-linen-trang', 'Áo Sơ Mi Linen Tay Dài', 'Áo', 389000, null, 'Mới', 4.8, 142, 'Kích thước', ['S', 'M', 'L'], 'tai_nguyen/hinh_anh/ao-so-mi.png', 'Vải linen pha cotton mềm nhẹ, hạn chế nhăn và thấm hút mồ hôi tốt cho khí hậu nhiệt đới. Thiết kế cổ đứng tối giản phù hợp cả đi làm lẫn dạo phố.'],
            ['ao-khoac-kaki', 'Áo Khoác Kaki Form Rộng', 'Áo', 549000, 650000, 'Giảm sâu', 4.9, 96, 'Kích thước', ['M', 'L', 'XL'], 'tai_nguyen/hinh_anh/ao-khoac.png', 'Kaki dệt chéo bền chắc màu cát ấm, có hai túi hộp trước tiện dụng và đường may hai kim sắc nét. Dễ dàng khoác ngoài áo thun cho những ngày se lạnh hoặc tránh nắng.'],
            ['tui-tote-canvas', 'Túi Tote Canvas Đeo Vai', 'Túi', 179000, null, 'Bán chạy', 4.8, 512, 'Màu sắc', ['Kem', 'Đen', 'Xanh rêu'], 'tai_nguyen/hinh_anh/tui-tote.png', 'Vải bố canvas 14oz đứng dáng, vừa vặn laptop 14 inch, sổ tay và bình nước cá nhân. Bên trong có ngăn nhỏ khóa kéo giúp cất gọn chìa khóa và thẻ xe.'],
            ['balo-toi-gian', 'Balo Laptop Tối Giản 15"', 'Túi', 490000, 560000, null, 4.9, 215, 'Màu sắc', ['Đen nhám', 'Xám ghi'], 'tai_nguyen/hinh_anh/balo.png', 'Thiết kế gọn gàng với chất liệu vải trượt nước nhẹ, ngăn chống sốc riêng cho laptop 15 inch và quai đeo đệm êm giảm áp lực vai khi di chuyển cả ngày.'],
            ['mu-luoi-trai', 'Mũ Lưỡi Trai Cotton Washed', 'Phụ kiện', 149000, null, null, 4.7, 284, 'Màu sắc', ['Be', 'Đen', 'Navy'], 'tai_nguyen/hinh_anh/mu-luoi-trai.png', 'Bề mặt cotton wash mềm mại tự nhiên, vành cong nhẹ tôn dáng khuôn mặt. Khóa gài kim loại phía sau giúp điều chỉnh kích cỡ linh hoạt cho nhiều vòng đầu.'],
            ['kinh-mat-acetate', 'Kính Mát Gọng Acetate Cổ Điển', 'Phụ kiện', 279000, null, 'Mới', 4.8, 119, 'Màu sắc', ['Đen bóng', 'Đồi mồi'], 'tai_nguyen/hinh_anh/kinh-mat.svg', 'Gọng acetate đúc nhẹ tay và bền màu, tròng kính chống tia UV400 bảo vệ mắt hiệu quả khi lái xe hoặc hoạt động ngoài trời. Kèm hộp đựng và khăn lau microfiber.'],
            ['giay-sneaker-canvas', 'Giày Sneaker Canvas Low-Top', 'Giày dép', 590000, 690000, 'Bán chạy', 4.9, 407, 'Size giày', ['39', '40', '41', '42'], 'tai_nguyen/hinh_anh/giay-sneaker.png', 'Thân giày canvas thoáng khí kết hợp đế cao su lưu hóa êm chân và bám đường tốt. Tông trắng ngà cổ điển dễ phối cùng mọi trang phục thường nhật.'],
        ];
        $insProd = $pdo->prepare('INSERT INTO products (slug, name, category, price, original_price, tag, rating, sold, variant_label, variants_json, image, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
        foreach ($seedProducts as $p) {
            $p[9] = json_encode($p[9], JSON_UNESCAPED_UNICODE);
            $insProd->execute($p);
        }
        $messages[] = 'Đã thêm 8 sản phẩm mẫu vào bảng products.';
    } else {
        $messages[] = "Bảng products đã có {$productCount} sản phẩm (giữ nguyên dữ liệu hiện tại).";
    }

    $voucherCount = (int)$pdo->query('SELECT COUNT(*) FROM vouchers')->fetchColumn();
    if ($voucherCount === 0) {
        $seedVouchers = [
            ['GIAM10', 'Giảm 10% (tối đa 100k)', 'Quanh năm', 'percent', 10, 100000, 0, 0, null, null],
            ['CHAO50', 'Giảm 50k cho đơn từ 300k', 'Quanh năm', 'fixed', 50000, null, 300000, 0, null, null],
            ['FREESHIP', 'Miễn phí vận chuyển', 'Quanh năm', 'freeship', 0, null, 0, 0, null, null],
            ['MEMBER15', 'Giảm 15% thành viên (tối đa 150k)', 'Thành viên', 'percent', 15, 150000, 0, 1, null, null],
            ['THUDONG20', 'Ưu đãi Thu Đông giảm 20% (tối đa 200k)', 'Thu Đông', 'percent', 20, 200000, 400000, 0, null, null],
            ['XUAN2026', 'Lì xì Mùa Xuân giảm 80k đơn từ 500k', 'Mùa Xuân', 'fixed', 80000, null, 500000, 0, '2026-01-15', '2026-03-31'],
        ];
        $insVoucher = $pdo->prepare('INSERT INTO vouchers (code, label, season, type, value, max_discount, min_subtotal, member_only, starts_at, ends_at, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
        foreach ($seedVouchers as $v) {
            $insVoucher->execute($v);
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
  <script>
    (function () {
      try {
        var saved = localStorage.getItem("moc_studio_theme_v1");
        if (saved === "dark" || saved === "light") document.documentElement.setAttribute("data-theme", saved);
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="quan_tri/giao_dien_quan_tri.css" />
</head>
<body class="login-page">
  <div class="login-card" style="max-width:680px;">
    <span class="pill pill-accent">Laragon • PHP + MySQL Setup</span>
    <h1>Khởi tạo hệ thống MỘC STUDIO</h1>

    <?php if ($errors): ?>
      <div class="flash flash-error">
        <strong>Không thể kết nối hoặc khởi tạo MySQL:</strong>
        <ul style="margin:8px 0;padding-left:18px;">
          <?php foreach ($errors as $err): ?>
            <li><?= h($err) ?></li>
          <?php endforeach; ?>
        </ul>
        Hãy kiểm tra MySQL trong Laragon đã bấm <strong>Start All</strong> chưa, hoặc cấu hình lại thông số tại <code>cau_hinh/ket_noi_csdl.php</code>.
      </div>
    <?php else: ?>
      <div class="flash flash-success">
        <strong>Cài đặt thành công!</strong> Hệ thống PHP &amp; MySQL đã sẵn sàng hoạt động.
      </div>
      <ul style="margin:10px 0 16px;padding-left:20px;font-size:0.9rem;">
        <?php foreach ($messages as $msg): ?>
          <li><?= h($msg) ?></li>
        <?php endforeach; ?>
      </ul>
      <div class="admin-user-chip" style="margin-bottom:18px;font-size:0.88rem;">
        <strong>Tài khoản mặc định:</strong>
        <span>• Admin: <code>admin@mocstudio.vn</code> / <code>admin123</code></span>
        <span>• Khách hàng mẫu: <code>khach@mocstudio.vn</code> / <code>123456</code></span>
      </div>
      <div class="row-actions">
        <a class="btn btn-primary" href="quan_tri/trang_chu_quan_tri.php">Vào trang Quản trị (Admin)</a>
        <a class="btn btn-secondary" href="trang_chu.html">Mở trang bán hàng</a>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
