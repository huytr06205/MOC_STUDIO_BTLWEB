<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/layout.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$flash = null;

$statusLabels = [
    'pending' => 'Chờ xác nhận',
    'confirmed' => 'Đã xác nhận',
    'shipping' => 'Đang giao',
    'completed' => 'Hoàn thành',
    'cancelled' => 'Đã hủy',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $flash = ['type' => 'error', 'message' => 'Phiên làm việc không hợp lệ (CSRF).'];
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'update_status') {
            $orderId = (int)($_POST['id'] ?? 0);
            $nextStatus = (string)($_POST['status'] ?? '');
            if ($orderId > 0 && array_key_exists($nextStatus, $statusLabels)) {
                $stmt = $pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
                $stmt->execute([':status' => $nextStatus, ':id' => $orderId]);
                $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái đơn hàng.'];
            }
        }
    }
}

$filterStatus = trim((string)($_GET['status'] ?? ''));
if ($filterStatus !== '' && array_key_exists($filterStatus, $statusLabels)) {
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE status = :status ORDER BY created_at DESC, id DESC');
    $stmt->execute([':status' => $filterStatus]);
    $orders = $stmt->fetchAll();
} else {
    $filterStatus = '';
    $orders = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC, id DESC')->fetchAll();
}

$itemsByOrder = [];
if (count($orders) > 0) {
    $ids = array_map(static fn(array $o): int => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ({$placeholders}) ORDER BY id ASC");
    $itemsStmt->execute($ids);
    foreach ($itemsStmt->fetchAll() as $it) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
}

render_admin_header('Quản lý đơn hàng', 'orders', $adminUser, $flash);
?>

<div class="admin-topbar">
  <h1>Quản lý đơn hàng</h1>
</div>

<section class="card">
  <div class="card-head">
    <h2>Danh sách đơn hàng (<?= count($orders) ?>)</h2>
  </div>

  <div class="season-pills">
    <a href="orders.php" class="season-pill<?= $filterStatus === '' ? ' is-active' : '' ?>">Tất cả</a>
    <?php foreach ($statusLabels as $key => $label): ?>
      <a href="orders.php?status=<?= urlencode($key) ?>" class="season-pill<?= $filterStatus === $key ? ' is-active' : '' ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (count($orders) === 0): ?>
    <p class="form-help">Chưa có đơn hàng nào khớp bộ lọc.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Mã đơn</th>
            <th>Khách hàng</th>
            <th>Sản phẩm</th>
            <th>Thanh toán &amp; Tổng</th>
            <th>Trạng thái</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $order): ?>
            <?php $orderItems = $itemsByOrder[(int)$order['id']] ?? []; ?>
            <tr>
              <td>
                <strong><?= h($order['order_code']) ?></strong>
                <div class="form-help"><?= h($order['created_at']) ?></div>
              </td>
              <td>
                <strong><?= h($order['customer_name']) ?></strong>
                <div class="form-help"><?= h($order['customer_phone']) ?></div>
                <div class="form-help"><?= h($order['customer_address']) ?></div>
                <?php if (!empty($order['customer_note'])): ?>
                  <div class="form-help">Ghi chú: <?= h($order['customer_note']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php foreach ($orderItems as $it): ?>
                  <div style="margin-bottom:4px;">
                    <?= h($it['product_name']) ?> (<?= h($it['variant']) ?>) × <strong><?= (int)$it['qty'] ?></strong>
                  </div>
                <?php endforeach; ?>
                <?php if (!empty($order['voucher_code'])): ?>
                  <span class="pill pill-accent">Mã: <?= h($order['voucher_code']) ?> (-<?= h(format_vnd((int)$order['discount'])) ?>)</span>
                <?php endif; ?>
              </td>
              <td>
                <div><strong><?= h(format_vnd((int)$order['final_total'])) ?></strong></div>
                <div class="form-help">
                  <?= $order['payment_method'] === 'bank' ? 'Chuyển khoản QR' : 'COD' ?>
                  • Ship: <?= (int)$order['shipping_fee'] === 0 ? 'Miễn phí' : h(format_vnd((int)$order['shipping_fee'])) ?>
                </div>
              </td>
              <td>
                <form method="post" action="orders.php" class="inline-price-form">
                  <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                  <input type="hidden" name="action" value="update_status" />
                  <input type="hidden" name="id" value="<?= (int)$order['id'] ?>" />
                  <select name="status" style="min-height:32px;padding:4px 8px;border:1px solid var(--border);border-radius:6px;font-size:0.82rem;">
                    <?php foreach ($statusLabels as $sKey => $sLabel): ?>
                      <option value="<?= h($sKey) ?>" <?= $order['status'] === $sKey ? 'selected' : '' ?>><?= h($sLabel) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn btn-secondary btn-sm">Lưu</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php
render_admin_footer();
