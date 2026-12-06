<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

try {
    $pdo = get_pdo();
} catch (PDOException $e) {
    json_response(['ok' => false, 'message' => 'Lỗi kết nối cơ sở dữ liệu.'], 503);
}

$user = current_user($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$user) {
        json_response(['ok' => false, 'message' => 'Vui lòng đăng nhập để xem lịch sử đơn hàng.'], 401);
    }
    json_response([
        'ok' => true,
        'orders' => fetch_user_orders($pdo, (int)$user['id']),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
}

$body = read_json_body();
$customerName = trim((string)($body['customerName'] ?? ''));
$rawPhone = trim((string)($body['customerPhone'] ?? ''));
$customerPhone = (string)preg_replace('/[\s.\-]+/', '', $rawPhone);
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
if (!is_array($items) || count($items) === 0) {
    json_response(['ok' => false, 'message' => 'Đơn hàng chưa có sản phẩm nào.'], 422);
}

// Load matching active products from MySQL for authoritative unit prices
$slugs = [];
foreach ($items as $it) {
    if (!is_array($it)) {
        continue;
    }
    $slug = trim((string)($it['productId'] ?? ''));
    if ($slug !== '') {
        $slugs[$slug] = true;
    }
}
$slugList = array_keys($slugs);
if (count($slugList) === 0) {
    json_response(['ok' => false, 'message' => 'Danh sách sản phẩm không hợp lệ.'], 422);
}

$placeholders = implode(',', array_fill(0, count($slugList), '?'));
$prodStmt = $pdo->prepare("SELECT * FROM products WHERE slug IN ({$placeholders}) AND is_active = 1");
$prodStmt->execute($slugList);
$prodRows = $prodStmt->fetchAll();

$productsBySlug = [];
foreach ($prodRows as $row) {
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
    if (!is_array($variants) || count($variants) === 0) {
        $variants = ['Tiêu chuẩn'];
    }
    $variant = trim((string)($it['variant'] ?? ''));
    if ($variant === '' || !in_array($variant, $variants, true)) {
        $variant = (string)$variants[0];
    }

    $unitPrice = (int)$prod['price'];
    $orderLines[] = [
        'product_id' => (int)$prod['id'],
        'product_name' => (string)$prod['name'],
        'variant' => $variant,
        'unit_price' => $unitPrice,
        'qty' => $qty,
        'line_total' => $unitPrice * $qty,
    ];
}

if (count($orderLines) === 0) {
    json_response(['ok' => false, 'message' => 'Không tìm thấy sản phẩm hợp lệ trong kho.'], 422);
}

$voucherRow = null;
if ($voucherCode !== '') {
    $vStmt = $pdo->prepare('SELECT * FROM vouchers WHERE code = :code LIMIT 1');
    $vStmt->execute([':code' => $voucherCode]);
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

    $checkCode = $pdo->prepare('SELECT id FROM orders WHERE order_code = :code LIMIT 1');
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $checkCode->execute([':code' => $orderCode]);
        if (!$checkCode->fetch()) {
            break;
        }
        $orderCode = '#MC-' . random_int(100000, 999999);
    }

    $insertOrder = $pdo->prepare(
        'INSERT INTO orders (order_code, user_id, customer_name, customer_phone, customer_address, customer_note, payment_method, voucher_code, total_qty, subtotal, discount, shipping_fee, final_total, status)
         VALUES (:order_code, :user_id, :customer_name, :customer_phone, :customer_address, :customer_note, :payment_method, :voucher_code, :total_qty, :subtotal, :discount, :shipping_fee, :final_total, :status)'
    );
    $insertOrder->execute([
        ':order_code' => $orderCode,
        ':user_id' => $user ? (int)$user['id'] : null,
        ':customer_name' => $customerName,
        ':customer_phone' => $customerPhone,
        ':customer_address' => $customerAddress,
        ':customer_note' => $customerNote,
        ':payment_method' => $paymentMethod,
        ':voucher_code' => $appliedCode,
        ':total_qty' => $totals['totalQty'],
        ':subtotal' => $totals['subtotal'],
        ':discount' => $totals['discount'],
        ':shipping_fee' => $totals['shippingFee'],
        ':final_total' => $totals['finalTotal'],
        ':status' => 'pending',
    ]);
    $orderId = (int)$pdo->lastInsertId();

    $insertItem = $pdo->prepare(
        'INSERT INTO order_items (order_id, product_id, product_name, variant, unit_price, qty, line_total)
         VALUES (:order_id, :product_id, :product_name, :variant, :unit_price, :qty, :line_total)'
    );
    $updateSold = $pdo->prepare('UPDATE products SET sold = sold + :qty WHERE id = :id');

    foreach ($orderLines as $line) {
        $insertItem->execute([
            ':order_id' => $orderId,
            ':product_id' => $line['product_id'],
            ':product_name' => $line['product_name'],
            ':variant' => $line['variant'],
            ':unit_price' => $line['unit_price'],
            ':qty' => $line['qty'],
            ':line_total' => $line['line_total'],
        ]);
        $updateSold->execute([
            ':qty' => $line['qty'],
            ':id' => $line['product_id'],
        ]);
    }

    if ($user) {
        $needPhone = empty($user['phone']);
        $needAddress = empty($user['address']);
        if ($needPhone || $needAddress) {
            $backfill = $pdo->prepare('UPDATE users SET phone = :phone, address = :address WHERE id = :id');
            $backfill->execute([
                ':phone' => $needPhone ? $customerPhone : (string)$user['phone'],
                ':address' => $needAddress ? $customerAddress : (string)$user['address'],
                ':id' => (int)$user['id'],
            ]);
        }
    }

    $pdo->commit();

    $paymentLabel = $paymentMethod === 'bank'
        ? 'Chuyển khoản QR'
        : 'Thanh toán khi nhận hàng (COD)';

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
