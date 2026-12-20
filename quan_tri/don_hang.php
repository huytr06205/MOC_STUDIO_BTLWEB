<?php
declare(strict_types=1);

// Trang quản lý danh sách đơn hàng và cập nhật trạng thái xử lý

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';
require_once __DIR__ . '/khung_giao_dien.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_admin_csrf($flash)) {
    $orderId = (int)($_POST['id'] ?? 0);
    $nextStatus = (string)($_POST['status'] ?? '');
    if (($_POST['action'] ?? '') === 'update_status' && $orderId > 0 && isset(ORDER_STATUS_LABELS[$nextStatus])) {
        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$nextStatus, $orderId]);
        $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái đơn hàng.'];
    }
}

$filterStatus = trim((string)($_GET['status'] ?? ''));
if ($filterStatus !== '' && isset(ORDER_STATUS_LABELS[$filterStatus])) {
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE status = ? ORDER BY created_at DESC, id DESC LIMIT 100');
    $stmt->execute([$filterStatus]);
    $orders = $stmt->fetchAll();
} else {
    $filterStatus = '';
    $orders = $pdo->query('SELECT * FROM orders ORDER BY created_at DESC, id DESC LIMIT 100')->fetchAll();
}
$itemsByOrder = fetch_order_items_map($pdo, $orders);

render_admin_header('Quản lý đơn hàng', 'orders', $adminUser, $flash);
?>
<div class="admin-topbar"><h1>Quản lý đơn hàng</h1></div>

<section class="card">
  <div class="card-head"><h2>Danh sách đơn hàng (<?= count($orders) ?>)</h2></div>
  <div class="season-pills">
    <a href="don_hang.php" class="season-pill<?= $filterStatus === '' ? ' is-active' : '' ?>">Tất cả</a>
    <?php foreach (ORDER_STATUS_LABELS as $key => $label): ?>
      <a href="don_hang.php?status=<?= urlencode($key) ?>" class="season-pill<?= $filterStatus === $key ? ' is-active' : '' ?>"><?= h($label) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if (!$orders): ?>
    <p class="form-help">Chưa có đơn hàng nào khớp bộ lọc.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Sản phẩm</th><th>Thanh toán &amp; Tổng</th><th>Trạng thái</th></tr></thead>
        <tbody>
          <?php foreach ($orders as $order): ?>
            <tr>
              <td><strong><?= h($order['order_code']) ?></strong><div class="form-help"><?= h($order['created_at']) ?></div></td>
              <td>
                <strong><?= h($order['customer_name']) ?></strong>
                <div class="form-help"><?= h($order['customer_phone']) ?></div>
                <div class="form-help"><?= h($order['customer_address']) ?></div>
                <?php if (!empty($order['customer_note'])): ?>
                  <div class="form-help">Ghi chú: <?= h($order['customer_note']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php foreach ($itemsByOrder[(int)$order['id']] ?? [] as $it): ?>
                  <div style="margin-bottom:4px;"><?= h($it['product_name']) ?> (<?= h($it['variant']) ?>) × <strong><?= (int)$it['qty'] ?></strong></div>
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
                <form method="post" action="don_hang.php" class="inline-price-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_status" />
                  <input type="hidden" name="id" value="<?= (int)$order['id'] ?>" />
                  <select name="status" class="inline-select">
                    <?php foreach (ORDER_STATUS_LABELS as $sKey => $sLabel): ?>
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
<?php render_admin_footer();
