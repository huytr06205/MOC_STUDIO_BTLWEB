<?php
declare(strict_types=1);

// Trang tổng quan quản trị: thống kê sản phẩm, tài khoản, voucher, đơn hàng và doanh thu

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';
require_once __DIR__ . '/khung_giao_dien.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$today = date('Y-m-d');

$prodStats = $pdo->query('SELECT COUNT(*) AS total, SUM(is_active = 1) AS active FROM products')->fetch();
$userStats = $pdo->query("SELECT COUNT(*) AS total, SUM(role = 'admin' AND is_active = 1) AS admins FROM users")->fetch();
$vStmt = $pdo->prepare('SELECT COUNT(*) FROM vouchers WHERE is_active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?)');
$vStmt->execute([$today, $today]);
$activeVouchersCount = (int)$vStmt->fetchColumn();
$orderStats = $pdo->query("SELECT COUNT(*) AS total_orders, COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN final_total ELSE 0 END), 0) AS revenue FROM orders")->fetch();

$recentOrders = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC, id DESC LIMIT 6')->fetchAll();
$allVouchers = $pdo->query('SELECT * FROM vouchers ORDER BY is_active DESC, id DESC LIMIT 6')->fetchAll();

render_admin_header('Tổng quan', 'dashboard', $adminUser);
?>
<div class="admin-topbar">
  <h1>Tổng quan cửa hàng</h1>
  <div class="admin-topbar-actions">
    <a href="san_pham.php#product-form" class="btn btn-primary">+ Thêm sản phẩm mới</a>
    <a href="ma_giam_gia.php#voucher-form" class="btn btn-accent">+ Thêm voucher theo mùa</a>
    <a href="tai_khoan.php#user-form" class="btn btn-secondary">+ Thêm tài khoản</a>
  </div>
</div>

<section class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Sản phẩm đang bán</div>
    <div class="kpi-value"><?= (int)$prodStats['active'] ?> / <?= (int)$prodStats['total'] ?></div>
    <div class="kpi-sub"><a href="san_pham.php">Cập nhật giá &amp; kho →</a></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Tài khoản thành viên</div>
    <div class="kpi-value"><?= (int)$userStats['total'] ?></div>
    <div class="kpi-sub">Gồm <?= (int)$userStats['admins'] ?> quản trị viên • <a href="tai_khoan.php">Quản lý →</a></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Voucher đang chạy</div>
    <div class="kpi-value"><?= $activeVouchersCount ?></div>
    <div class="kpi-sub"><a href="ma_giam_gia.php">Quản lý theo mùa →</a></div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Đơn hàng &amp; Doanh thu</div>
    <div class="kpi-value"><?= (int)$orderStats['total_orders'] ?> đơn</div>
    <div class="kpi-sub">Doanh thu: <strong><?= h(format_vnd((int)$orderStats['revenue'])) ?></strong></div>
  </div>
</section>

<div class="panel-grid">
  <section class="card">
    <div class="card-head">
      <h2>Đơn hàng gần đây</h2>
      <a href="don_hang.php" class="btn btn-secondary btn-sm">Xem tất cả</a>
    </div>
    <?php if (!$recentOrders): ?>
      <p class="form-help">Chưa có đơn hàng nào được tạo từ cửa hàng.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Tổng tiền</th><th>Trạng thái</th></tr></thead>
          <tbody>
            <?php foreach ($recentOrders as $order): ?>
              <tr>
                <td><strong><?= h($order['order_code']) ?></strong></td>
                <td><div><?= h($order['customer_name']) ?></div><div class="form-help"><?= h($order['customer_phone']) ?></div></td>
                <td><strong><?= h(format_vnd((int)$order['final_total'])) ?></strong></td>
                <td><span class="pill pill-neutral"><?= h(ORDER_STATUS_LABELS[$order['status']] ?? $order['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <div class="card-head">
      <h2>Voucher theo mùa</h2>
      <a href="ma_giam_gia.php" class="btn btn-secondary btn-sm">Quản lý</a>
    </div>
    <?php if (!$allVouchers): ?>
      <p class="form-help">Chưa có voucher nào.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Mã</th><th>Mùa</th><th>Trạng thái</th></tr></thead>
          <tbody>
            <?php foreach ($allVouchers as $v): ?>
              <tr>
                <td><strong><?= h($v['code']) ?></strong><div class="form-help"><?= h($v['label']) ?></div></td>
                <td><span class="pill pill-accent"><?= h($v['season']) ?></span></td>
                <td><?= render_voucher_status_pill(get_voucher_status($v, $today)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php render_admin_footer();
