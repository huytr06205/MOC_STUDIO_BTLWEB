<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/layout.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);

$today = date('Y-m-d');

$productTotal = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$productActive = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();
$userTotal = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$adminTotal = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();

$voucherStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM vouchers
     WHERE is_active = 1
       AND (starts_at IS NULL OR starts_at <= :today_start)
       AND (ends_at IS NULL OR ends_at >= :today_end)'
);
$voucherStmt->execute([':today_start' => $today, ':today_end' => $today]);
$activeVouchersCount = (int)$voucherStmt->fetchColumn();

$orderStats = $pdo->query(
    "SELECT COUNT(*) AS total_orders, COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN final_total ELSE 0 END), 0) AS revenue FROM orders"
)->fetch();

$recentOrders = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC, id DESC LIMIT 6')->fetchAll();
$allVouchers = $pdo->query('SELECT * FROM vouchers ORDER BY is_active DESC, id DESC LIMIT 6')->fetchAll();

render_admin_header('Tổng quan', 'dashboard', $adminUser);
?>

<div class="admin-topbar">
  <div>
    <h1>Tổng quan cửa hàng</h1>
  </div>
  <div class="admin-topbar-actions">
    <a href="products.php#product-form" class="btn btn-primary">+ Thêm sản phẩm mới</a>
    <a href="vouchers.php#voucher-form" class="btn btn-accent">+ Thêm voucher theo mùa</a>
    <a href="users.php#user-form" class="btn btn-secondary">+ Thêm tài khoản</a>
  </div>
</div>

<section class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Sản phẩm đang bán</div>
    <div class="kpi-value"><?= $productActive ?> / <?= $productTotal ?></div>
    <div class="kpi-sub"><a href="products.php">Cập nhật giá &amp; kho →</a></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-label">Tài khoản thành viên</div>
    <div class="kpi-value"><?= $userTotal ?></div>
    <div class="kpi-sub">Gồm <?= $adminTotal ?> quản trị viên • <a href="users.php">Quản lý →</a></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-label">Voucher đang chạy</div>
    <div class="kpi-value"><?= $activeVouchersCount ?></div>
    <div class="kpi-sub"><a href="vouchers.php">Quản lý theo mùa →</a></div>
  </div>

  <div class="kpi-card">
    <div class="kpi-label">Đơn hàng &amp; Doanh thu</div>
    <div class="kpi-value"><?= (int)($orderStats['total_orders'] ?? 0) ?> đơn</div>
    <div class="kpi-sub">Doanh thu: <strong><?= h(format_vnd((int)($orderStats['revenue'] ?? 0))) ?></strong></div>
  </div>
</section>

<div class="panel-grid">
  <section class="card">
    <div class="card-head">
      <h2>Đơn hàng gần đây</h2>
      <a href="orders.php" class="btn btn-secondary btn-sm">Xem tất cả</a>
    </div>

    <?php if (count($recentOrders) === 0): ?>
      <p class="form-help">Chưa có đơn hàng nào được tạo từ cửa hàng.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Mã đơn</th>
              <th>Khách hàng</th>
              <th>Tổng tiền</th>
              <th>Trạng thái</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentOrders as $order): ?>
              <tr>
                <td><strong><?= h($order['order_code']) ?></strong></td>
                <td>
                  <div><?= h($order['customer_name']) ?></div>
                  <div class="form-help"><?= h($order['customer_phone']) ?></div>
                </td>
                <td><strong><?= h(format_vnd((int)$order['final_total'])) ?></strong></td>
                <td><span class="pill pill-neutral"><?= h($order['status']) ?></span></td>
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
      <a href="vouchers.php" class="btn btn-secondary btn-sm">Quản lý</a>
    </div>

    <?php if (count($allVouchers) === 0): ?>
      <p class="form-help">Chưa có voucher nào.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Mã</th>
              <th>Mùa</th>
              <th>Trạng thái</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($allVouchers as $v): ?>
              <?php $st = get_voucher_status($v, $today); ?>
              <tr>
                <td>
                  <strong><?= h($v['code']) ?></strong>
                  <div class="form-help"><?= h($v['label']) ?></div>
                </td>
                <td><span class="pill pill-accent"><?= h($v['season']) ?></span></td>
                <td>
                  <?php if ($st === 'active'): ?>
                    <span class="pill pill-green">Đang chạy</span>
                  <?php elseif ($st === 'upcoming'): ?>
                    <span class="pill pill-amber">Sắp diễn ra</span>
                  <?php elseif ($st === 'expired'): ?>
                    <span class="pill pill-red">Hết hạn</span>
                  <?php else: ?>
                    <span class="pill pill-neutral">Đã tắt</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php
render_admin_footer();
