<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['ok' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
}

try {
    $pdo = get_pdo();
    $products = array_map('format_product_for_api', $pdo->query('SELECT * FROM products WHERE is_active = 1 ORDER BY id ASC')->fetchAll());

    $today = date('Y-m-d');
    $vStmt = $pdo->prepare('SELECT * FROM vouchers WHERE is_active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY member_only ASC, id ASC');
    $vStmt->execute([$today, $today]);
    $vouchers = [];
    foreach ($vStmt->fetchAll() as $row) {
        $v = format_voucher_for_api($row);
        $vouchers[$v['code']] = $v;
    }

    $userRow = current_user($pdo);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    json_response([
        'ok' => true,
        'mode' => 'php',
        'config' => ['freeshipThreshold' => SHOP_FREESHIP_THRESHOLD, 'defaultShippingFee' => SHOP_DEFAULT_SHIPPING_FEE, 'vouchers' => $vouchers],
        'products' => $products,
        'user' => $userRow ? format_user_for_api($userRow) : null,
        'orders' => $userRow ? fetch_user_orders($pdo, (int)$userRow['id']) : [],
    ]);
} catch (PDOException $e) {
    json_response(['ok' => false, 'needsSetup' => true, 'message' => 'Chưa khởi tạo cơ sở dữ liệu. Hãy mở setup.php để cài đặt 1 chạm.'], 503);
}
