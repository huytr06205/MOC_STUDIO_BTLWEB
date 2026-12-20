<?php
declare(strict_types=1);

/**
 * Tệp hàm dùng chung cho toàn bộ hệ thống (API & Trang quản trị):
 * - Quản lý phiên đăng nhập (Session) & bảo mật CSRF
 * - Định dạng tiền tệ VNĐ, kiểm tra Email/SĐT, chống XSS
 * - Tính toán giỏ hàng, mã giảm giá, xử lý tải ảnh sản phẩm
 */

const SHOP_FREESHIP_THRESHOLD = 500000;
const SHOP_DEFAULT_SHIPPING_FEE = 30000;
const VOUCHER_SEASONS = [
    'Quanh năm', 'Mùa Xuân', 'Mùa Hè', 'Mùa Thu', 'Mùa Đông',
    'Thu Đông', 'Tết Nguyên Đán', 'Black Friday', 'Giáng Sinh', 'Thành viên',
];
const ORDER_STATUS_LABELS = [
    'pending' => 'Chờ xác nhận',
    'confirmed' => 'Đã xác nhận',
    'shipping' => 'Đang giao',
    'completed' => 'Hoàn thành',
    'cancelled' => 'Đã hủy',
];

// Khởi tạo session an toàn với cookie HttpOnly
function start_app_session(): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

// Hủy session & xóa cookie đăng nhập
function destroy_app_session(): void
{
    start_app_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
}

// Thoát ký tự đặc biệt HTML để chống lỗ hổng XSS
function h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_vnd(int|float $amount): string
{
    $num = (int)round($amount);
    return ($num < 0 ? '-' : '') . number_format(abs($num), 0, ',', '.') . '₫';
}

// Trả về dữ liệu dạng JSON và dừng thực thi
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
    return str_contains($trimmed, '@')
        ? mb_strtolower($trimmed, 'UTF-8')
        : (string)preg_replace('/[\s.\-]+/', '', $trimmed);
}

function is_valid_email(string $value): bool
{
    return filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_phone(string $value): bool
{
    return preg_match('/^\d{9,11}$/', (string)preg_replace('/[\s.\-]+/', '', trim($value))) === 1;
}

function slugify_vn(string $text): string
{
    $lower = mb_strtolower($text, 'UTF-8');
    $groups = [
        '/[àáạảãâầấậẩẫăằắặẳẵ]/u' => 'a',
        '/[èéẹẻẽêềếệểễ]/u' => 'e',
        '/[ìíịỉĩ]/u' => 'i',
        '/[òóọỏõôồốộổỗơờớợởỡ]/u' => 'o',
        '/[ùúụủũưừứựửữ]/u' => 'u',
        '/[ỳýỵỷỹ]/u' => 'y',
        '/đ/u' => 'd',
    ];
    $ascii = (string)preg_replace(array_keys($groups), array_values($groups), $lower);
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
    return $slug !== '' ? $slug : 'san-pham-' . time();
}

// Tạo hoặc lấy mã CSRF token cho biểu mẫu quản trị
function csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Kiểm tra tính hợp lệ của mã CSRF token
function verify_csrf(?string $token): bool
{
    start_app_session();
    $stored = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && is_string($stored) && $stored !== '' && hash_equals($stored, $token);
}

// Lấy thông tin tài khoản đang đăng nhập từ Session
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

// Bắt buộc đăng nhập quyền Admin trước khi vào trang quản trị
function require_admin_page(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user || $user['role'] !== 'admin') {
        header('Location: dang_nhap.php');
        exit;
    }
    return $user;
}

function get_voucher_status(array $voucher, ?string $today = null): string
{
    if ((int)($voucher['is_active'] ?? 0) !== 1) {
        return 'inactive';
    }
    $ref = $today ?: date('Y-m-d');
    $starts = $voucher['starts_at'] ?? ($voucher['startsAt'] ?? null);
    $ends = $voucher['ends_at'] ?? ($voucher['endsAt'] ?? null);
    if (!empty($starts) && $ref < $starts) {
        return 'upcoming';
    }
    if (!empty($ends) && $ref > $ends) {
        return 'expired';
    }
    return 'active';
}

function render_voucher_status_pill(string $status): string
{
    [$cls, $label] = match ($status) {
        'active' => ['pill-green', 'Đang chạy'],
        'upcoming' => ['pill-amber', 'Sắp diễn ra'],
        'expired' => ['pill-red', 'Hết hạn'],
        default => ['pill-neutral', 'Đã tắt'],
    };
    return '<span class="pill ' . $cls . '">' . $label . '</span>';
}

// Tính tổng tiền đơn hàng, giảm giá voucher và phí vận chuyển phía máy chủ
function calculate_order_totals(array $items, ?array $voucher, bool $isMember, ?string $today = null): array
{
    $subtotal = 0;
    $totalQty = 0;
    foreach ($items as $item) {
        $qty = max(0, (int)($item['qty'] ?? 0));
        $totalQty += $qty;
        $subtotal += max(0, (int)($item['unit_price'] ?? 0)) * $qty;
    }

    $discount = 0;
    $appliedVoucher = null;
    $warning = '';
    if ($voucher !== null) {
        $status = get_voucher_status($voucher, $today);
        $code = (string)($voucher['code'] ?? '');
        $minSub = (int)($voucher['min_subtotal'] ?? ($voucher['minSubtotal'] ?? 0));
        $memberOnly = (int)($voucher['member_only'] ?? ($voucher['memberOnly'] ?? 0)) === 1;

        if ($status === 'inactive') {
            $warning = "Mã {$code} hiện đang tạm khóa.";
        } elseif ($status === 'upcoming') {
            $warning = "Mã {$code} chưa bắt đầu (hiệu lực từ " . ($voucher['starts_at'] ?? '') . ').';
        } elseif ($status === 'expired') {
            $warning = "Mã {$code} đã hết hạn áp dụng.";
        } elseif ($memberOnly && !$isMember) {
            $warning = "Mã {$code} chỉ áp dụng cho thành viên đã đăng nhập.";
        } elseif ($subtotal < $minSub) {
            $warning = "Mã {$code} áp dụng cho đơn từ " . format_vnd($minSub) . ' (cần thêm ' . format_vnd($minSub - $subtotal) . ').';
        } else {
            $appliedVoucher = $voucher;
            $type = (string)($voucher['type'] ?? 'percent');
            $val = (int)($voucher['value'] ?? 0);
            $max = $voucher['max_discount'] ?? ($voucher['maxDiscount'] ?? null);
            if ($type === 'percent') {
                $discount = (int)round(($subtotal * $val) / 100);
                if ($max !== null && (int)$max > 0) {
                    $discount = min($discount, (int)$max);
                }
            } elseif ($type === 'fixed') {
                $discount = $val;
            }
            $discount = min($subtotal, max(0, $discount));
        }
    }

    $hasFreeship = $appliedVoucher !== null && ($appliedVoucher['type'] ?? '') === 'freeship';
    $shippingFee = ($totalQty > 0 && $subtotal < SHOP_FREESHIP_THRESHOLD && !$hasFreeship) ? SHOP_DEFAULT_SHIPPING_FEE : 0;

    return [
        'totalQty' => $totalQty,
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shippingFee' => $shippingFee,
        'finalTotal' => max(0, $subtotal - $discount) + $shippingFee,
        'appliedVoucher' => $appliedVoucher,
        'voucherWarning' => $warning,
    ];
}

function format_product_for_api(array $row): array
{
    $variants = json_decode((string)($row['variants_json'] ?? '[]'), true);
    if (!is_array($variants) || !$variants) {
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

function fetch_order_items_map(PDO $pdo, array $orders): array
{
    if (!$orders) {
        return [];
    }
    $ids = array_map(static fn(array $o): int => (int)$o['id'], $orders);
    $stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id ASC');
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $it) {
        $map[(int)$it['order_id']][] = $it;
    }
    return $map;
}

// Lấy danh sách đơn hàng kèm chi tiết sản phẩm của một người dùng
function fetch_user_orders(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE user_id = :uid ORDER BY created_at DESC, id DESC LIMIT 30');
    $stmt->execute([':uid' => $userId]);
    $orders = $stmt->fetchAll();
    $itemsByOrder = fetch_order_items_map($pdo, $orders);

    return array_map(static function (array $o) use ($itemsByOrder): array {
        $items = array_map(static fn(array $it): array => [
            'name' => (string)$it['product_name'],
            'variant' => (string)$it['variant'],
            'qty' => (int)$it['qty'],
            'price' => (int)$it['unit_price'],
        ], $itemsByOrder[(int)$o['id']] ?? []);

        return [
            'id' => (string)$o['order_code'],
            'createdAt' => (string)$o['created_at'],
            'status' => (string)$o['status'],
            'items' => $items,
            'totalQty' => (int)$o['total_qty'],
            'subtotal' => (int)$o['subtotal'],
            'discount' => (int)$o['discount'],
            'shippingFee' => (int)$o['shipping_fee'],
            'total' => (int)$o['final_total'],
            'paymentLabel' => ($o['payment_method'] ?? 'cod') === 'bank' ? 'Chuyển khoản QR' : 'Thanh toán khi nhận hàng (COD)',
            'voucherCode' => (string)$o['voucher_code'],
        ];
    }, $orders);
}

// Xử lý tải lên và nén ảnh sản phẩm vào tai_nguyen/tai_len/
function handle_product_image_upload(array $file): array
{
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => '', 'error' => ''];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'error' => "Không thể tải ảnh lên (mã lỗi {$err})."];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'path' => '', 'error' => 'Ảnh tải lên phải nhỏ hơn 5MB.'];
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        return ['ok' => false, 'path' => '', 'error' => 'Chỉ hỗ trợ ảnh JPG, PNG, WEBP hoặc GIF.'];
    }
    $info = @getimagesize($tmp);
    if ($info === false) {
        return ['ok' => false, 'path' => '', 'error' => 'Tệp tải lên không phải là ảnh hợp lệ.'];
    }
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = 'prod-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['ok' => false, 'path' => '', 'error' => 'Không lưu được tệp ảnh vào thư mục uploads.'];
    }
    // Downscale oversized uploads (>800px) when GD is available to keep storefront fast on low-end PCs
    if (max((int)$info[0], (int)$info[1]) > 800 && $ext !== 'gif' && function_exists('imagecreatefromstring')) {
        $raw = @file_get_contents($dest);
        $src = $raw !== false ? @imagecreatefromstring($raw) : false;
        if ($src) {
            $scale = 800 / max((int)$info[0], (int)$info[1]);
            $nw = max(1, (int)round($info[0] * $scale));
            $nh = max(1, (int)round($info[1] * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            if ($ext === 'png' || $ext === 'webp') {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, (int)$info[0], (int)$info[1]);
            if ($ext === 'png') {
                imagepng($dst, $dest, 7);
            } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                imagewebp($dst, $dest, 82);
            } else {
                imagejpeg($dst, $dest, 82);
            }
        }
    }
    return ['ok' => true, 'path' => 'tai_nguyen/tai_len/' . $name, 'error' => ''];
}

// Chuẩn hóa đường dẫn ảnh khi hiển thị trong thư mục quan_tri/
function admin_image_src(string $path): string
{
    return (preg_match('#^https?://#i', $path) === 1 || str_starts_with($path, 'data:'))
        ? $path
        : '../' . ltrim($path, '/');
}
