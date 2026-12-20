<?php
declare(strict_types=1);

// API đơn hàng: GET để xem lịch sử đơn của tài khoản đang đăng nhập, POST để tạo đơn hàng mới

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';

try {
    $pdo = get_pdo();
} catch (PDOException $e) {
    json_response(['ok' => false, 'message' => 'Lỗi kết nối cơ sở dữ liệu.'], 503);
}

$user = current_user($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (!$user) {
        json_response(['ok' => false, 'message' => 'Vui lòng đăng nhập để xem lịch sử đơn hàng.'], 401);
    }
    json_response(['ok' => true, 'orders' => fetch_user_orders($pdo, (int)$user['id'])]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
}

$body = read_json_body();
$customerName = trim((string)($body['customerName'] ?? ''));
$customerPhone = (string)preg_replace('/[\s.\-]+/', '', trim((string)($body['customerPhone'] ?? '')));
$customerAddress = trim((string)($body['customerAddress'] ?? ''));
$customerNote = trim((string)($body['customerNote'] ?? ''));
$paymentMethod = ($body['paymentMethod'] ?? 'cod') === 'bank' ? 'bank' : 'cod';
$voucherCode = strtoupper(trim((string)($body['voucherCode'] ?? '')));
$items = $body['items'] ?? [];

if (mb_strlen($customerName, 'UTF-8') < 2) {
    json_response(['ok' => false, 'message' => 'Vui lòng nhập họ tên người nhận.'], 422);
}
if (!is_valid_phone($customerPhone)) {
    json_response(['ok' => false, 'message' => 'Số điện thoại không hợp lệ (cần 9–11 chữ số).'], 422);
}
if (mb_strlen($customerAddress, 'UTF-8') < 5) {
    json_response(['ok' => false, 'message' => 'Vui lòng nhập địa chỉ nhận hàng cụ thể.'], 422);
}
if (!is_array($items) || !$items) {
    json_response(['ok' => false, 'message' => 'Đơn hàng chưa có sản phẩm nào.'], 422);
}

$slugs = [];
foreach ($items as $it) {
    $slug = is_array($it) ? trim((string)($it['productId'] ?? '')) : '';
    if ($slug !== '') {
        $slugs[$slug] = true;
    }
}
$slugList = array_keys($slugs);
if (!$slugList) {
    json_response(['ok' => false, 'message' => 'Danh sách sản phẩm không hợp lệ.'], 422);
}

$prodStmt = $pdo->prepare('SELECT * FROM products WHERE slug IN (' . implode(',', array_fill(0, count($slugList), '?')) . ') AND is_active = 1');
$prodStmt->execute($slugList);
$productsBySlug = [];
foreach ($prodStmt->fetchAll() as $row) {
    $productsBySlug[(string)$row['slug']] = $row;
}

$orderLines = [];
foreach ($items as $it) {
    if (!is_array($it)) {
        continue;
    }
    $slug = trim((string)($it['productId'] ?? ''));
    $qty = max(0, (int)($it['qty'] ?? 0));
    if ($qty <= 0 || !isset($productsBySlug[$slug])) {
        continue;
    }
    $prod = $productsBySlug[$slug];
    $variants = json_decode((string)$prod['variants_json'], true);
    $variants = (is_array($variants) && $variants) ? $variants : ['Tiêu chuẩn'];
    $variant = trim((string)($it['variant'] ?? ''));
    if ($variant === '' || !in_array($variant, $variants, true)) {
        $variant = (string)$variants[0];
    }
    $price = (int)$prod['price'];
    $orderLines[] = [
        'product_id' => (int)$prod['id'],
        'product_name' => (string)$prod['name'],
        'variant' => $variant,
        'unit_price' => $price,
        'qty' => $qty,
        'line_total' => $price * $qty,
    ];
}

if (!$orderLines) {
    json_response(['ok' => false, 'message' => 'Không tìm thấy sản phẩm hợp lệ trong kho.'], 422);
}

$voucherRow = null;
if ($voucherCode !== '') {
    $vStmt = $pdo->prepare('SELECT * FROM vouchers WHERE code = ? LIMIT 1');
    $vStmt->execute([$voucherCode]);
    $voucherRow = $vStmt->fetch() ?: null;
    if ($voucherRow === null) {
        json_response(['ok' => false, 'message' => "Mã \"{$voucherCode}\" không tồn tại hoặc đã hết hạn."], 422);
    }
}

$totals = calculate_order_totals($orderLines, $voucherRow, $user !== null);
if ($voucherCode !== '' && $totals['voucherWarning'] !== '') {
    json_response(['ok' => false, 'message' => $totals['voucherWarning']], 422);
}

$appliedCode = $totals['appliedVoucher'] ? (string)$totals['appliedVoucher']['code'] : '';
$orderCode = '#MC-' . random_int(100000, 999999);

try {
    $pdo->beginTransaction();

    $checkCode = $pdo->prepare('SELECT id FROM orders WHERE order_code = ? LIMIT 1');
    for ($i = 0; $i < 5; $i++) {
        $checkCode->execute([$orderCode]);
        if (!$checkCode->fetch()) {
            break;
        }
        $orderCode = '#MC-' . random_int(100000, 999999);
    }

    $pdo->prepare(
        'INSERT INTO orders (order_code, user_id, customer_name, customer_phone, customer_address, customer_note, payment_method, voucher_code, total_qty, subtotal, discount, shipping_fee, final_total, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $orderCode, $user ? (int)$user['id'] : null, $customerName, $customerPhone, $customerAddress, $customerNote,
        $paymentMethod, $appliedCode, $totals['totalQty'], $totals['subtotal'], $totals['discount'], $totals['shippingFee'], $totals['finalTotal'], 'pending',
    ]);
    $orderId = (int)$pdo->lastInsertId();

    $insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, variant, unit_price, qty, line_total) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $updSold = $pdo->prepare('UPDATE products SET sold = sold + ? WHERE id = ?');
    foreach ($orderLines as $line) {
        $insItem->execute([$orderId, $line['product_id'], $line['product_name'], $line['variant'], $line['unit_price'], $line['qty'], $line['line_total']]);
        $updSold->execute([$line['qty'], $line['product_id']]);
    }

    if ($user && (empty($user['phone']) || empty($user['address']))) {
        $pdo->prepare('UPDATE users SET phone = ?, address = ? WHERE id = ?')->execute([
            empty($user['phone']) ? $customerPhone : (string)$user['phone'],
            empty($user['address']) ? $customerAddress : (string)$user['address'],
            (int)$user['id'],
        ]);
    }

    $pdo->commit();
    $paymentLabel = $paymentMethod === 'bank' ? 'Chuyển khoản QR' : 'Thanh toán khi nhận hàng (COD)';
    json_response([
        'ok' => true,
        'order' => [
            'id' => $orderCode,
            'totalQty' => $totals['totalQty'],
            'subtotal' => $totals['subtotal'],
            'discount' => $totals['discount'],
            'shippingFee' => $totals['shippingFee'],
            'total' => $totals['finalTotal'],
            'paymentLabel' => $paymentLabel,
            'voucherCode' => $appliedCode,
        ],
        'orders' => $user ? fetch_user_orders($pdo, (int)$user['id']) : [],
    ], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['ok' => false, 'message' => 'Không thể tạo đơn hàng lúc này. Vui lòng thử lại.'], 500);
}
