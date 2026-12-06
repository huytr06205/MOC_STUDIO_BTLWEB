<?php
declare(strict_types=1);

const SHOP_FREESHIP_THRESHOLD = 500000;
const SHOP_DEFAULT_SHIPPING_FEE = 30000;
const VOUCHER_SEASONS = [
    'Quanh năm',
    'Mùa Xuân',
    'Mùa Hè',
    'Mùa Thu',
    'Mùa Đông',
    'Thu Đông',
    'Tết Nguyên Đán',
    'Black Friday',
    'Giáng Sinh',
    'Thành viên',
];

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_vnd(int|float $amount): string
{
    $num = (int)round($amount);
    $sign = $num < 0 ? '-' : '';
    return $sign . number_format(abs($num), 0, ',', '.') . '₫';
}

function json_response(array $payload, int $status = 200): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function normalize_identifier(string $value): string
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return '';
    }
    if (str_contains($trimmed, '@')) {
        return mb_strtolower($trimmed, 'UTF-8');
    }
    return (string)preg_replace('/[\s.\-]+/', '', $trimmed);
}

function is_valid_email(string $value): bool
{
    return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_phone(string $value): bool
{
    $cleaned = (string)preg_replace('/[\s.\-]+/', '', trim($value));
    return preg_match('/^\d{9,11}$/', $cleaned) === 1;
}

function slugify_vn(string $text): string
{
    $map = [
        'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a',
        'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a',
        'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
        'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e',
        'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
        'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o',
        'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o',
        'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u',
        'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
        'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
        'đ' => 'd',
        'À' => 'a', 'Á' => 'a', 'Ạ' => 'a', 'Ả' => 'a', 'Ã' => 'a',
        'Â' => 'a', 'Ầ' => 'a', 'Ấ' => 'a', 'Ậ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a',
        'Ă' => 'a', 'Ằ' => 'a', 'Ắ' => 'a', 'Ặ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a',
        'È' => 'e', 'É' => 'e', 'Ẹ' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e',
        'Ê' => 'e', 'Ề' => 'e', 'Ế' => 'e', 'Ệ' => 'e', 'Ể' => 'e', 'Ễ' => 'e',
        'Ì' => 'i', 'Í' => 'i', 'Ị' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i',
        'Ò' => 'o', 'Ó' => 'o', 'Ọ' => 'o', 'Ỏ' => 'o', 'Õ' => 'o',
        'Ô' => 'o', 'Ồ' => 'o', 'Ố' => 'o', 'Ộ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o',
        'Ơ' => 'o', 'Ờ' => 'o', 'Ớ' => 'o', 'Ợ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o',
        'Ù' => 'u', 'Ú' => 'u', 'Ụ' => 'u', 'Ủ' => 'u', 'Ũ' => 'u',
        'Ư' => 'u', 'Ừ' => 'u', 'Ứ' => 'u', 'Ự' => 'u', 'Ử' => 'u', 'Ữ' => 'u',
        'Ỳ' => 'y', 'Ý' => 'y', 'Ỵ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y',
        'Đ' => 'd',
    ];
    $ascii = strtr($text, $map);
    $lower = strtolower($ascii);
    $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $lower);
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'san-pham-' . time();
}

function csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    start_app_session();
    $stored = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && is_string($stored) && $stored !== '' && hash_equals($stored, $token);
}

function current_user(PDO $pdo): ?array
{
    start_app_session();
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, name, identifier, email, phone, address, role, is_active, created_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$userId]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function require_admin_page(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user || $user['role'] !== 'admin') {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function require_admin_api(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user || $user['role'] !== 'admin') {
        json_response(['ok' => false, 'message' => 'Bạn không có quyền quản trị.'], 403);
    }
    return $user;
}

function get_voucher_status(array $voucher, ?string $today = null): string
{
    if ((int)($voucher['is_active'] ?? 0) !== 1) {
        return 'inactive';
    }
    $refDate = $today ?: date('Y-m-d');
    $startsAt = $voucher['starts_at'] ?? ($voucher['startsAt'] ?? null);
    $endsAt = $voucher['ends_at'] ?? ($voucher['endsAt'] ?? null);

    if (!empty($startsAt) && $refDate < $startsAt) {
        return 'upcoming';
    }
    if (!empty($endsAt) && $refDate > $endsAt) {
        return 'expired';
    }
    return 'active';
}

function calculate_order_totals(array $items, ?array $voucher, bool $isMember, ?string $today = null): array
{
    $subtotal = 0;
    $totalQty = 0;

    foreach ($items as $item) {
        $price = max(0, (int)($item['unit_price'] ?? 0));
        $qty = max(0, (int)($item['qty'] ?? 0));
        $totalQty += $qty;
        $subtotal += $price * $qty;
    }

    $discount = 0;
    $appliedVoucher = null;
    $voucherWarning = '';

    if ($voucher !== null) {
        $status = get_voucher_status($voucher, $today);
        $code = (string)($voucher['code'] ?? '');
        $minSubtotal = (int)($voucher['min_subtotal'] ?? ($voucher['minSubtotal'] ?? 0));
        $memberOnly = (int)($voucher['member_only'] ?? ($voucher['memberOnly'] ?? 0)) === 1;

        if ($status === 'inactive') {
            $voucherWarning = "Mã {$code} hiện đang tạm khóa.";
        } elseif ($status === 'upcoming') {
            $starts = (string)($voucher['starts_at'] ?? '');
            $voucherWarning = "Mã {$code} chưa bắt đầu (hiệu lực từ {$starts}).";
        } elseif ($status === 'expired') {
            $voucherWarning = "Mã {$code} đã hết hạn áp dụng.";
        } elseif ($memberOnly && !$isMember) {
            $voucherWarning = "Mã {$code} chỉ áp dụng cho thành viên đã đăng nhập.";
        } elseif ($subtotal < $minSubtotal) {
            $missing = $minSubtotal - $subtotal;
            $voucherWarning = "Mã {$code} áp dụng cho đơn từ " . format_vnd($minSubtotal) . ' (cần thêm ' . format_vnd($missing) . ').';
        } else {
            $appliedVoucher = $voucher;
            $type = (string)($voucher['type'] ?? 'percent');
            $value = (int)($voucher['value'] ?? 0);
            $maxDiscount = $voucher['max_discount'] ?? ($voucher['maxDiscount'] ?? null);

            if ($type === 'percent') {
                $discount = (int)round(($subtotal * $value) / 100);
                if ($maxDiscount !== null && (int)$maxDiscount > 0) {
                    $discount = min($discount, (int)$maxDiscount);
                }
            } elseif ($type === 'fixed') {
                $discount = $value;
            }
            $discount = min($subtotal, max(0, $discount));
        }
    }

    $shippingFee = 0;
    if ($totalQty > 0) {
        $hasFreeshipVoucher = $appliedVoucher !== null && ($appliedVoucher['type'] ?? '') === 'freeship';
        if ($subtotal >= SHOP_FREESHIP_THRESHOLD || $hasFreeshipVoucher) {
            $shippingFee = 0;
        } else {
            $shippingFee = SHOP_DEFAULT_SHIPPING_FEE;
        }
    }

    $finalTotal = max(0, $subtotal - $discount) + $shippingFee;

    return [
        'totalQty' => $totalQty,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shippingFee' => $shippingFee,
        'finalTotal' => $finalTotal,
        'appliedVoucher' => $appliedVoucher,
        'voucherWarning' => $voucherWarning,
    ];
}

function format_product_for_api(array $row): array
{
    $variants = json_decode((string)($row['variants_json'] ?? '[]'), true);
    if (!is_array($variants) || count($variants) === 0) {
        $variants = ['Tiêu chuẩn'];
    }

    return [
        'dbId' => (int)$row['id'],
        'id' => (string)$row['slug'],
        'name' => (string)$row['name'],
        'category' => (string)$row['category'],
        'price' => (int)$row['price'],
        'originalPrice' => $row['original_price'] !== null ? (int)$row['original_price'] : null,
        'tag' => $row['tag'] !== '' ? $row['tag'] : null,
        'rating' => (float)$row['rating'],
        'sold' => (int)$row['sold'],
        'variantLabel' => (string)$row['variant_label'],
        'variants' => array_values(array_map('strval', $variants)),
        'image' => (string)$row['image'],
        'description' => (string)$row['description'],
    ];
}

function format_voucher_for_api(array $row): array
{
    return [
        'code' => (string)$row['code'],
        'label' => (string)$row['label'],
        'season' => (string)$row['season'],
        'type' => (string)$row['type'],
        'value' => (int)$row['value'],
        'maxDiscount' => $row['max_discount'] !== null ? (int)$row['max_discount'] : null,
        'minSubtotal' => (int)$row['min_subtotal'],
        'memberOnly' => (int)$row['member_only'] === 1,
        'startsAt' => $row['starts_at'] ?: null,
        'endsAt' => $row['ends_at'] ?: null,
    ];
}

function format_user_for_api(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'identifier' => (string)$row['identifier'],
        'email' => (string)($row['email'] ?? ''),
        'phone' => (string)($row['phone'] ?? ''),
        'address' => (string)($row['address'] ?? ''),
        'role' => (string)($row['role'] ?? 'customer'),
    ];
}

function fetch_user_orders(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE user_id = :uid ORDER BY created_at DESC, id DESC LIMIT 30');
    $stmt->execute([':uid' => $userId]);
    $orders = $stmt->fetchAll();

    if (!$orders) {
        return [];
    }

    $orderIds = array_map(static fn(array $o): int => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ({$placeholders}) ORDER BY id ASC");
    $itemsStmt->execute($orderIds);
    $allItems = $itemsStmt->fetchAll();

    $itemsByOrder = [];
    foreach ($allItems as $it) {
        $oid = (int)$it['order_id'];
        $itemsByOrder[$oid][] = [
            'name' => (string)$it['product_name'],
            'variant' => (string)$it['variant'],
            'qty' => (int)$it['qty'],
            'price' => (int)$it['unit_price'],
        ];
    }

    $result = [];
    foreach ($orders as $order) {
        $oid = (int)$order['id'];
        $paymentLabel = ($order['payment_method'] ?? 'cod') === 'bank'
            ? 'Chuyển khoản QR'
            : 'Thanh toán khi nhận hàng (COD)';
        $result[] = [
            'id' => (string)$order['order_code'],
            'createdAt' => (string)$order['created_at'],
            'status' => (string)$order['status'],
            'items' => $itemsByOrder[$oid] ?? [],
            'totalQty' => (int)$order['total_qty'],
            'subtotal' => (int)$order['subtotal'],
            'discount' => (int)$order['discount'],
            'shippingFee' => (int)$order['shipping_fee'],
            'total' => (int)$order['final_total'],
            'paymentLabel' => $paymentLabel,
            'voucherCode' => (string)$order['voucher_code'],
        ];
    }

    return $result;
}

function handle_product_image_upload(array $file): array
{
    $errorCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => '', 'error' => ''];
    }
    if ($errorCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => 'Không thể tải ảnh lên (mã lỗi ' . $errorCode . ').'];
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Ảnh tải lên phải nhỏ hơn 5MB.'];
    }

    $origName = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Chỉ hỗ trợ ảnh JPG, PNG, WEBP hoặc GIF.'];
    }

    if (@getimagesize($tmpName) === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Tệp tải lên không phải là ảnh hợp lệ.'];
    }

    $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $fileName = 'prod-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        return ['ok' => false, 'path' => '', 'error' => 'Không lưu được tệp ảnh vào thư mục uploads.'];
    }

    return ['ok' => true, 'path' => 'assets/uploads/' . $fileName, 'error' => ''];
}

function admin_image_src(string $path): string
{
    if (preg_match('#^https?://#i', $path) === 1 || str_starts_with($path, 'data:')) {
        return $path;
    }
    return '../' . ltrim($path, '/');
}
