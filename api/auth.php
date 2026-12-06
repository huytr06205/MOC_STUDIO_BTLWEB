<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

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
    $rawIdentifier = trim((string)($body['identifier'] ?? ''));
    $password = (string)($body['password'] ?? '');
    $address = trim((string)($body['address'] ?? ''));

    if (mb_strlen($name, 'UTF-8') < 2) {
        json_response(['ok' => false, 'message' => 'Vui lòng nhập họ và tên (tối thiểu 2 ký tự).'], 422);
    }

    $normalized = normalize_identifier($rawIdentifier);
    $isEmail = is_valid_email($normalized);
    $isPhone = is_valid_phone($normalized);

    if (!$isEmail && !$isPhone) {
        json_response(['ok' => false, 'message' => 'Vui lòng nhập số điện thoại (9–11 chữ số) hoặc email hợp lệ.'], 422);
    }

    if (strlen($password) < 6) {
        json_response(['ok' => false, 'message' => 'Mật khẩu cần có tối thiểu 6 ký tự.'], 422);
    }

    $dupStmt = $pdo->prepare('SELECT id FROM users WHERE identifier = :identifier LIMIT 1');
    $dupStmt->execute([':identifier' => $normalized]);
    if ($dupStmt->fetch()) {
        json_response(['ok' => false, 'message' => 'SĐT hoặc Email này đã được đăng ký trước đó.'], 409);
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO users (name, identifier, email, phone, address, password_hash, role, is_active)
         VALUES (:name, :identifier, :email, :phone, :address, :password_hash, :role, 1)'
    );
    $insertStmt->execute([
        ':name' => $name,
        ':identifier' => $normalized,
        ':email' => $isEmail ? $normalized : '',
        ':phone' => $isPhone ? $normalized : '',
        ':address' => $address,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ':role' => 'customer',
    ]);

    $newId = (int)$pdo->lastInsertId();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $newId;

    $userStmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute([':id' => $newId]);
    $userRow = $userStmt->fetch();

    json_response([
        'ok' => true,
        'user' => format_user_for_api($userRow),
        'orders' => [],
    ], 201);
}

if ($action === 'login') {
    $rawIdentifier = (string)($body['identifier'] ?? '');
    $password = (string)($body['password'] ?? '');
    $normalized = normalize_identifier($rawIdentifier);

    if ($normalized === '' || $password === '') {
        json_response(['ok' => false, 'message' => 'Vui lòng nhập đầy đủ SĐT/Email và mật khẩu.'], 422);
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE identifier = :identifier LIMIT 1');
    $stmt->execute([':identifier' => $normalized]);
    $userRow = $stmt->fetch();

    if (!$userRow || !password_verify($password, (string)$userRow['password_hash'])) {
        json_response(['ok' => false, 'message' => 'Thông tin đăng nhập chưa đúng hoặc tài khoản chưa tồn tại.'], 401);
    }

    if ((int)$userRow['is_active'] !== 1) {
        json_response(['ok' => false, 'message' => 'Tài khoản của bạn hiện đang bị khóa. Vui lòng liên hệ quản trị viên.'], 403);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$userRow['id'];

    json_response([
        'ok' => true,
        'user' => format_user_for_api($userRow),
        'orders' => fetch_user_orders($pdo, (int)$userRow['id']),
    ]);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
    json_response(['ok' => true]);
}

if ($action === 'profile') {
    $userRow = current_user($pdo);
    if (!$userRow) {
        json_response(['ok' => false, 'message' => 'Vui lòng đăng nhập để cập nhật hồ sơ.'], 401);
    }

    $name = trim((string)($body['name'] ?? ''));
    $rawPhone = trim((string)($body['phone'] ?? ''));
    $phone = (string)preg_replace('/[\s.\-]+/', '', $rawPhone);
    $address = trim((string)($body['address'] ?? ''));

    if (mb_strlen($name, 'UTF-8') < 2) {
        json_response(['ok' => false, 'message' => 'Họ tên cần tối thiểu 2 ký tự.'], 422);
    }
    if ($phone !== '' && !is_valid_phone($phone)) {
        json_response(['ok' => false, 'message' => 'Số điện thoại mặc định cần có 9–11 chữ số.'], 422);
    }

    $updateStmt = $pdo->prepare('UPDATE users SET name = :name, phone = :phone, address = :address WHERE id = :id');
    $updateStmt->execute([
        ':name' => $name,
        ':phone' => $phone,
        ':address' => $address,
        ':id' => (int)$userRow['id'],
    ]);

    $freshStmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $freshStmt->execute([':id' => (int)$userRow['id']]);
    $freshUser = $freshStmt->fetch();

    json_response([
        'ok' => true,
        'user' => format_user_for_api($freshUser),
    ]);
}

json_response(['ok' => false, 'message' => 'Hành động không hợp lệ.'], 400);
