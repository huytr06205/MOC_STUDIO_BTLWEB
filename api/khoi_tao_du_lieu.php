<?php
declare(strict_types=1);

// API khởi tạo dữ liệu khi mở trang chủ: trả về sản phẩm, voucher đang chạy, người dùng & lịch sử đơn

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';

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
    json_response(['ok' => false, 'needsSetup' => true, 'message' => 'Chưa khởi tạo cơ sở dữ liệu. Hãy mở cai_dat_csdl.php để cài đặt 1 chạm.'], 503);
}
