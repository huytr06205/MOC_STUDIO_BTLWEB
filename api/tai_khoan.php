<?php
declare(strict_types=1);

// API xử lý tài khoản thành viên: đăng ký (register), đăng nhập (login), đăng xuất (logout), cập nhật hồ sơ (profile)

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => 'Chỉ hỗ trợ phương thức POST.'], 405);
}

try {
    $pdo = get_pdo();
} catch (PDOException $e) {
    json_response(['ok' => false, 'message' => 'Lỗi kết nối cơ sở dữ liệu.'], 503);
}

start_app_session();
$body = read_json_body();
$action = (string)($body['action'] ?? '');

if ($action === 'register') {
    $name = trim((string)($body['name'] ?? ''));
    $normalized = normalize_identifier((string)($body['identifier'] ?? ''));
    $password = (string)($body['password'] ?? '');
    $address = trim((string)($body['address'] ?? ''));
    $isEmail = is_valid_email($normalized);
    $isPhone = is_valid_phone($normalized);

    if (mb_strlen($name, 'UTF-8') < 2) {
        json_response(['ok' => false, 'message' => 'Vui lòng nhập họ và tên (tối thiểu 2 ký tự).'], 422);
    }
    if (!$isEmail && !$isPhone) {
        json_response(['ok' => false, 'message' => 'Vui lòng nhập số điện thoại (9–11 chữ số) hoặc email hợp lệ.'], 422);
    }
    if (strlen($password) < 6) {
        json_response(['ok' => false, 'message' => 'Mật khẩu cần có tối thiểu 6 ký tự.'], 422);
    }

    $dup = $pdo->prepare('SELECT id FROM users WHERE identifier = ? LIMIT 1');
    $dup->execute([$normalized]);
    if ($dup->fetch()) {
        json_response(['ok' => false, 'message' => 'SĐT hoặc Email này đã được đăng ký trước đó.'], 409);
    }

    $email = $isEmail ? $normalized : '';
    $phone = $isPhone ? $normalized : '';
    $pdo->prepare('INSERT INTO users (name, identifier, email, phone, address, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
        ->execute([$name, $normalized, $email, $phone, $address, password_hash($password, PASSWORD_DEFAULT), 'customer']);

    $newId = (int)$pdo->lastInsertId();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $newId;

    json_response([
        'ok' => true,
        'user' => ['id' => $newId, 'name' => $name, 'identifier' => $normalized, 'email' => $email, 'phone' => $phone, 'address' => $address, 'role' => 'customer'],
        'orders' => [],
    ], 201);
}

if ($action === 'login') {
    $normalized = normalize_identifier((string)($body['identifier'] ?? ''));
    $password = (string)($body['password'] ?? '');
    if ($normalized === '' || $password === '') {
        json_response(['ok' => false, 'message' => 'Vui lòng nhập đầy đủ SĐT/Email và mật khẩu.'], 422);
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE identifier = ? LIMIT 1');
    $stmt->execute([$normalized]);
    $userRow = $stmt->fetch();
    if (!$userRow || !password_verify($password, (string)$userRow['password_hash'])) {
        json_response(['ok' => false, 'message' => 'Thông tin đăng nhập chưa đúng hoặc tài khoản chưa tồn tại.'], 401);
    }
    if ((int)$userRow['is_active'] !== 1) {
        json_response(['ok' => false, 'message' => 'Tài khoản của bạn hiện đang bị khóa. Vui lòng liên hệ quản trị viên.'], 403);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$userRow['id'];
    json_response(['ok' => true, 'user' => format_user_for_api($userRow), 'orders' => fetch_user_orders($pdo, (int)$userRow['id'])]);
}

if ($action === 'logout') {
    destroy_app_session();
    json_response(['ok' => true]);
}

if ($action === 'profile') {
    $userRow = current_user($pdo);
    if (!$userRow) {
        json_response(['ok' => false, 'message' => 'Vui lòng đăng nhập để cập nhật hồ sơ.'], 401);
    }

    $name = trim((string)($body['name'] ?? ''));
    $phone = (string)preg_replace('/[\s.\-]+/', '', trim((string)($body['phone'] ?? '')));
    $address = trim((string)($body['address'] ?? ''));

    if (mb_strlen($name, 'UTF-8') < 2) {
        json_response(['ok' => false, 'message' => 'Họ tên cần tối thiểu 2 ký tự.'], 422);
    }
    if ($phone !== '' && !is_valid_phone($phone)) {
        json_response(['ok' => false, 'message' => 'Số điện thoại mặc định cần có 9–11 chữ số.'], 422);
    }

    $pdo->prepare('UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ?')->execute([$name, $phone, $address, (int)$userRow['id']]);
    $userRow['name'] = $name;
    $userRow['phone'] = $phone;
    $userRow['address'] = $address;
    json_response(['ok' => true, 'user' => format_user_for_api($userRow)]);
}

json_response(['ok' => false, 'message' => 'Hành động không hợp lệ.'], 400);
