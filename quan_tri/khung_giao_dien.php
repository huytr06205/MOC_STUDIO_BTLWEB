<?php
declare(strict_types=1);

// Khung giao diện dùng chung cho toàn bộ trang quản trị (header, sidebar, nút sáng/tối, footer)

require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';

// Tạo thẻ input ẩn chứa mã CSRF chống giả mạo yêu cầu
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '" />';
}

// Kiểm tra mã CSRF khi quản trị viên gửi biểu mẫu POST
function check_admin_csrf(?array &$flash): bool
{
    if (verify_csrf($_POST['csrf_token'] ?? null)) {
        return true;
    }
    $flash = ['type' => 'error', 'message' => 'Phiên làm việc không hợp lệ (CSRF). Vui lòng thử lại.'];
    return false;
}

// Tạo nút thao tác nhanh (form POST kèm CSRF) trong bảng dữ liệu
function admin_action_btn(string $url, string $action, int $id, string $label, string $btnClass = 'btn-secondary', string $confirm = ''): string
{
    $onsubmit = $confirm !== '' ? ' onsubmit="return confirm(\'' . h($confirm) . '\');"' : '';
    return '<form method="post" action="' . h($url) . '" style="display:inline;"' . $onsubmit . '>'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . h($action) . '" />'
        . '<input type="hidden" name="id" value="' . $id . '" />'
        . '<button type="submit" class="btn ' . h($btnClass) . ' btn-sm">' . h($label) . '</button>'
        . '</form>';
}

// Hiển thị phần đầu trang và thanh menu bên trái của trang quản trị
function render_admin_header(string $title, string $activeNav, array $adminUser, ?array $flash = null): void
{
    $navItems = [
        'dashboard' => ['trang_chu_quan_tri.php', 'Tổng quan'],
        'products' => ['san_pham.php', 'Sản phẩm & Giá'],
        'vouchers' => ['ma_giam_gia.php', 'Voucher theo mùa'],
        'users' => ['tai_khoan.php', 'Tài khoản'],
        'orders' => ['don_hang.php', 'Đơn hàng'],
    ];
    ?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= h($title) ?> — Quản trị MỘC STUDIO</title>
  <script>
    // Đọc trước chế độ Sáng/Tối đã lưu để tránh nháy giao diện khi tải trang
    (function () {
      try {
        var t = localStorage.getItem("moc_studio_theme_v1");
        if (t === "dark" || t === "light") document.documentElement.setAttribute("data-theme", t);
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="giao_dien_quan_tri.css" />
</head>
<body>
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a href="trang_chu_quan_tri.php" class="admin-brand">
        <span class="admin-brand-mark">M</span>
        <span class="admin-brand-text"><strong>MỘC STUDIO</strong><span>Quản trị Laragon PHP</span></span>
      </a>
      <nav class="admin-nav" aria-label="Menu quản trị">
        <?php foreach ($navItems as $key => [$href, $label]): ?>
          <a href="<?= h($href) ?>" class="admin-nav-link<?= $activeNav === $key ? ' is-active' : '' ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <div class="admin-sidebar-footer">
        <div class="admin-user-chip">
          <strong><?= h($adminUser['name'] ?? 'Admin') ?></strong>
          <span><?= h($adminUser['identifier'] ?? '') ?></span>
        </div>
        <button id="admin-theme-toggle" type="button" class="btn btn-secondary btn-sm" aria-label="Chuyển đổi giao diện sáng tối">Chế độ tối</button>
        <a href="../trang_chu.html" class="btn btn-secondary btn-sm">Xem cửa hàng</a>
        <a href="dang_xuat.php" class="btn btn-danger btn-sm">Đăng xuất</a>
      </div>
    </aside>
    <main class="admin-main">
      <?php if ($flash !== null && !empty($flash['message'])): ?>
        <div class="flash <?= ($flash['type'] ?? 'success') === 'error' ? 'flash-error' : 'flash-success' ?>"><?= h($flash['message']) ?></div>
      <?php endif; ?>
    <?php
}

// Hiển thị phần đóng trang và script chuyển đổi chế độ Sáng / Tối
function render_admin_footer(): void
{
    ?>
    </main>
  </div>
  <script>
    // Xử lý nút chuyển đổi giao diện Sáng / Tối (dùng chung key localStorage với cửa hàng)
    (function () {
      var btn = document.getElementById('admin-theme-toggle');
      if (!btn) return;
      function applyLabel() {
        var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        btn.textContent = isDark ? 'Chế độ sáng' : 'Chế độ tối';
      }
      applyLabel();
      btn.addEventListener('click', function () {
        var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('moc_studio_theme_v1', next); } catch (e) {}
        applyLabel();
      });
    })();
  </script>
</body>
</html>
<?php
}
