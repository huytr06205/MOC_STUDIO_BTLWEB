<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['ok' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
}

try {
    $pdo = get_pdo();

    $prodStmt = $pdo->query('SELECT * FROM products WHERE is_active = 1 ORDER BY id ASC');
    $productRows = $prodStmt->fetchAll();
    $products = array_map('format_product_for_api', $productRows);

    $today = date('Y-m-d');
    $voucherStmt = $pdo->prepare(
        'SELECT * FROM vouchers
         WHERE is_active = 1
           AND (starts_at IS NULL OR starts_at <= :today_start)
           AND (ends_at IS NULL OR ends_at >= :today_end)
         ORDER BY member_only ASC, id ASC'
    );
    $voucherStmt->execute([
        ':today_start' => $today,
        ':today_end' => $today,
    ]);
    $voucherRows = $voucherStmt->fetchAll();

    $vouchersMap = [];
    foreach ($voucherRows as $row) {
        $formatted = format_voucher_for_api($row);
        $vouchersMap[$formatted['code']] = $formatted;
    }

    $userRow = current_user($pdo);
    $user = $userRow ? format_user_for_api($userRow) : null;
    $orders = $userRow ? fetch_user_orders($pdo, (int)$userRow['id']) : [];

    json_response([
        'ok' => true,
        'mode' => 'php',
        'config' => [
            'freeshipThreshold' => SHOP_FREESHIP_THRESHOLD,
            'defaultShippingFee' => SHOP_DEFAULT_SHIPPING_FEE,
            'vouchers' => $vouchersMap,
        ],
        'products' => $products,
        'user' => $user,
        'orders' => $orders,
    ]);
} catch (PDOException $e) {
    json_response([
        'ok' => false,
        'needsSetup' => true,
        'message' => 'Chưa khởi tạo cơ sở dữ liệu. Hãy mở setup.php để cài đặt 1 chạm.',
    ], 503);
}
