<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

start_app_session();

$error = '';
$dbUnavailable = false;
$identifierInput = '';

try {
    $pdo = get_pdo();
    $existing = current_user($pdo);
    if ($existing && $existing['role'] === 'admin') {
        header('Location: index.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            $error = 'Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang và thử lại.';
        } else {
            $identifierInput = trim((string)($_POST['identifier'] ?? ''));
            $normalized = normalize_identifier($identifierInput);
            $password = (string)($_POST['password'] ?? '');

            if ($normalized === '' || $password === '') {
                $error = 'Vui lòng nhập đầy đủ Email/SĐT và mật khẩu.';
            } else {
                $stmt = $pdo->prepare('SELECT * FROM users WHERE identifier = :identifier LIMIT 1');
                $stmt->execute([':identifier' => $normalized]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, (string)$user['password_hash'])) {
                    $error = 'Sai thông tin đăng nhập hoặc mật khẩu.';
                } elseif ((int)$user['is_active'] !== 1) {
                    $error = 'Tài khoản này đang bị khóa.';
                } elseif ($user['role'] !== 'admin') {
                    $error = 'Tài khoản này không có quyền quản trị (Admin).';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['id'];
                    header('Location: index.php');
                    exit;
                }
            }
        }
    }
} catch (PDOException $e) {
    $dbUnavailable = true;
    $error = 'Chưa kết nối được MySQL hoặc chưa chạy setup.php để tạo bảng dữ liệu.';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Đăng nhập Quản trị — MỘC STUDIO</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="admin.css" />
</head>
<body class="login-page">
  <div class="login-card">
    <span class="pill pill-accent">MỘC STUDIO • ADMIN</span>
    <h1>Đăng nhập quản trị</h1>
    <p class="login-sub">Quản lý sản phẩm, giá tiền, tài khoản và voucher theo mùa.</p>

    <?php if ($error !== ''): ?>
      <div class="flash flash-error">
        <?= h($error) ?>
        <?php if ($dbUnavailable): ?>
          <div style="margin-top:8px;">
            <a href="../setup.php" class="btn btn-primary btn-sm">Chạy setup.php ngay</a>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />

      <div class="form-field" style="margin-bottom:12px;">
        <label for="identifier">Email hoặc Số điện thoại Admin</label>
        <input
          id="identifier"
          name="identifier"
          type="text"
          value="<?= h($identifierInput) ?>"
          placeholder="admin@mocstudio.vn"
          required
          autofocus
        />
      </div>

      <div class="form-field" style="margin-bottom:16px;">
        <label for="password">Mật khẩu</label>
        <input
          id="password"
          name="password"
          type="password"
          placeholder="••••••••"
          required
        />
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%;">Đăng nhập vào trang quản trị</button>
    </form>

    <div class="login-footer-links">
      <a href="../index.html">← Quay lại cửa hàng</a>
      <a href="../setup.php">Cài đặt DB (setup.php)</a>
    </div>
  </div>
</body>
</html>
