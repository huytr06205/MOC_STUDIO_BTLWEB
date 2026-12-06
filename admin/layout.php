<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

function render_admin_header(string $title, string $activeNav, array $adminUser, ?array $flash = null): void
{
    $navItems = [
        'dashboard' => ['href' => 'index.php', 'label' => 'Tổng quan'],
        'products' => ['href' => 'products.php', 'label' => 'Sản phẩm & Giá'],
        'vouchers' => ['href' => 'vouchers.php', 'label' => 'Voucher theo mùa'],
        'users' => ['href' => 'users.php', 'label' => 'Tài khoản'],
        'orders' => ['href' => 'orders.php', 'label' => 'Đơn hàng'],
    ];
    ?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= h($title) ?> — Quản trị MỘC STUDIO</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="admin.css" />
</head>
<body>
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a href="index.php" class="admin-brand">
        <span class="admin-brand-mark">M</span>
        <span class="admin-brand-text">
          <strong>MỘC STUDIO</strong>
          <span>Quản trị Laragon PHP</span>
        </span>
      </a>

      <nav class="admin-nav" aria-label="Menu quản trị">
        <?php foreach ($navItems as $key => $item): ?>
          <a
            href="<?= h($item['href']) ?>"
            class="admin-nav-link<?= $activeNav === $key ? ' is-active' : '' ?>"
          >
            <?= h($item['label']) ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="admin-sidebar-footer">
        <div class="admin-user-chip">
          <strong><?= h($adminUser['name'] ?? 'Admin') ?></strong>
          <span><?= h($adminUser['identifier'] ?? '') ?></span>
        </div>
        <a href="../index.html" class="btn btn-secondary btn-sm">Xem cửa hàng</a>
        <a href="logout.php" class="btn btn-danger btn-sm">Đăng xuất</a>
      </div>
    </aside>

    <main class="admin-main">
      <?php if ($flash !== null && !empty($flash['message'])): ?>
        <div class="flash <?= ($flash['type'] ?? 'success') === 'error' ? 'flash-error' : 'flash-success' ?>">
          <?= h($flash['message']) ?>
        </div>
      <?php endif; ?>
    <?php
}

function render_admin_footer(): void
{
    ?>
    </main>
  </div>
</body>
</html>
    <?php
}
