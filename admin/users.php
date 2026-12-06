<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/layout.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$flash = null;

function count_active_admins(PDO $pdo): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $flash = ['type' => 'error', 'message' => 'Phiên làm việc không hợp lệ (CSRF).'];
    } else {
        $action = (string)($_POST['action'] ?? '');
        $targetId = (int)($_POST['id'] ?? 0);

        if ($action === 'create') {
            $name = trim((string)($_POST['name'] ?? ''));
            $rawIdentifier = trim((string)($_POST['identifier'] ?? ''));
            $normalized = normalize_identifier($rawIdentifier);
            $password = (string)($_POST['password'] ?? '');
            $role = ($_POST['role'] ?? 'customer') === 'admin' ? 'admin' : 'customer';
            $address = trim((string)($_POST['address'] ?? ''));

            $isEmail = is_valid_email($normalized);
            $isPhone = is_valid_phone($normalized);

            if (mb_strlen($name, 'UTF-8') < 2) {
                $flash = ['type' => 'error', 'message' => 'Họ tên cần tối thiểu 2 ký tự.'];
            } elseif (!$isEmail && !$isPhone) {
                $flash = ['type' => 'error', 'message' => 'Nhập Email hoặc Số điện thoại (9–11 chữ số) hợp lệ.'];
            } elseif (strlen($password) < 6) {
                $flash = ['type' => 'error', 'message' => 'Mật khẩu cần tối thiểu 6 ký tự.'];
            } else {
                $dup = $pdo->prepare('SELECT id FROM users WHERE identifier = :identifier LIMIT 1');
                $dup->execute([':identifier' => $normalized]);
                if ($dup->fetch()) {
                    $flash = ['type' => 'error', 'message' => 'Tài khoản này đã tồn tại.'];
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO users (name, identifier, email, phone, address, password_hash, role, is_active)
                         VALUES (:name, :identifier, :email, :phone, :address, :password_hash, :role, 1)'
                    );
                    $ins->execute([
                        ':name' => $name,
                        ':identifier' => $normalized,
                        ':email' => $isEmail ? $normalized : '',
                        ':phone' => $isPhone ? $normalized : '',
                        ':address' => $address,
                        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        ':role' => $role,
                    ]);
                    $flash = ['type' => 'success', 'message' => "Đã tạo tài khoản cho \"{$name}\"."];
                }
            }
        } elseif ($targetId > 0) {
            $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
            $uStmt->execute([':id' => $targetId]);
            $targetUser = $uStmt->fetch();

            if (!$targetUser) {
                $flash = ['type' => 'error', 'message' => 'Không tìm thấy tài khoản.'];
            } elseif ($action === 'toggle_active') {
                if ($targetId === (int)$adminUser['id']) {
                    $flash = ['type' => 'error', 'message' => 'Không thể tự khóa tài khoản đang đăng nhập.'];
                } elseif (
                    $targetUser['role'] === 'admin' &&
                    (int)$targetUser['is_active'] === 1 &&
                    count_active_admins($pdo) <= 1
                ) {
                    $flash = ['type' => 'error', 'message' => 'Phải giữ ít nhất 1 tài khoản Admin đang hoạt động.'];
                } else {
                    $upd = $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = :id');
                    $upd->execute([':id' => $targetId]);
                    $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái tài khoản.'];
                }
            } elseif ($action === 'toggle_role') {
                if ($targetId === (int)$adminUser['id']) {
                    $flash = ['type' => 'error', 'message' => 'Không thể tự hạ quyền tài khoản đang đăng nhập.'];
                } else {
                    $nextRole = $targetUser['role'] === 'admin' ? 'customer' : 'admin';
                    if (
                        $targetUser['role'] === 'admin' &&
                        $nextRole === 'customer' &&
                        (int)$targetUser['is_active'] === 1 &&
                        count_active_admins($pdo) <= 1
                    ) {
                        $flash = ['type' => 'error', 'message' => 'Không thể bỏ quyền của Admin hoạt động cuối cùng.'];
                    } else {
                        $upd = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                        $upd->execute([':role' => $nextRole, ':id' => $targetId]);
                        $flash = ['type' => 'success', 'message' => "Đã chuyển quyền tài khoản thành {$nextRole}."];
                    }
                }
            } elseif ($action === 'reset_password') {
                $newPassword = (string)($_POST['new_password'] ?? '');
                if (strlen($newPassword) < 6) {
                    $flash = ['type' => 'error', 'message' => 'Mật khẩu mới cần tối thiểu 6 ký tự.'];
                } else {
                    $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                    $upd->execute([
                        ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                        ':id' => $targetId,
                    ]);
                    $flash = ['type' => 'success', 'message' => "Đã đặt lại mật khẩu cho {$targetUser['name']}."];
                }
            } elseif ($action === 'delete') {
                if ($targetId === (int)$adminUser['id']) {
                    $flash = ['type' => 'error', 'message' => 'Không thể tự xóa tài khoản đang đăng nhập.'];
                } elseif (
                    $targetUser['role'] === 'admin' &&
                    (int)$targetUser['is_active'] === 1 &&
                    count_active_admins($pdo) <= 1
                ) {
                    $flash = ['type' => 'error', 'message' => 'Không thể xóa tài khoản Admin hoạt động cuối cùng.'];
                } else {
                    $del = $pdo->prepare('DELETE FROM users WHERE id = :id');
                    $del->execute([':id' => $targetId]);
                    $flash = ['type' => 'success', 'message' => 'Đã xóa tài khoản khỏi hệ thống.'];
                }
            }
        }
    }
}

$users = $pdo->query(
    'SELECT u.*, COUNT(o.id) AS order_count
     FROM users u
     LEFT JOIN orders o ON o.user_id = u.id
     GROUP BY u.id
     ORDER BY u.role DESC, u.id DESC'
)->fetchAll();

render_admin_header('Quản lý tài khoản & đăng nhập', 'users', $adminUser, $flash);
?>

<div class="admin-topbar">
  <h1>Quản lý tài khoản</h1>
</div>

<section id="user-form" class="card">
  <div class="card-head">
    <h2>Tạo tài khoản mới</h2>
  </div>

  <form method="post" action="users.php">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
    <input type="hidden" name="action" value="create" />

    <div class="form-grid">
      <div class="form-field">
        <label for="u-name">Họ và tên *</label>
        <input id="u-name" name="name" type="text" placeholder="Trần Bảo Ngọc" required />
      </div>

      <div class="form-field">
        <label for="u-identifier">Email hoặc Số điện thoại *</label>
        <input id="u-identifier" name="identifier" type="text" placeholder="ngoc@email.com hoặc 0912345678" required />
      </div>

      <div class="form-field">
        <label for="u-pass">Mật khẩu (tối thiểu 6 ký tự) *</label>
        <input id="u-pass" name="password" type="password" placeholder="••••••" required />
      </div>

      <div class="form-field">
        <label for="u-role">Phân quyền</label>
        <select id="u-role" name="role">
          <option value="customer">Khách hàng (Customer)</option>
          <option value="admin">Quản trị viên (Admin)</option>
        </select>
      </div>

      <div class="form-field is-full">
        <label for="u-address">Địa chỉ (tùy chọn)</label>
        <input id="u-address" name="address" type="text" placeholder="Địa chỉ nhận hàng mặc định" />
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">+ Tạo tài khoản</button>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <h2>Danh sách tài khoản (<?= count($users) ?>)</h2>
  </div>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Thành viên</th>
          <th>Quyền</th>
          <th>Đơn hàng</th>
          <th>Trạng thái</th>
          <th>Đặt lại mật khẩu</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <?php $isSelf = (int)$u['id'] === (int)$adminUser['id']; ?>
          <tr>
            <td>
              <strong><?= h($u['name']) ?></strong>
              <?php if ($isSelf): ?>
                <span class="pill pill-neutral" style="margin-left:4px;">Bạn</span>
              <?php endif; ?>
              <div class="form-help"><?= h($u['identifier']) ?></div>
              <?php if (!empty($u['address'])): ?>
                <div class="form-help"><?= h($u['address']) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($u['role'] === 'admin'): ?>
                <span class="pill pill-accent">Admin</span>
              <?php else: ?>
                <span class="pill pill-neutral">Khách hàng</span>
              <?php endif; ?>
            </td>
            <td><?= (int)$u['order_count'] ?> đơn</td>
            <td>
              <?php if ((int)$u['is_active'] === 1): ?>
                <span class="pill pill-green">Hoạt động</span>
              <?php else: ?>
                <span class="pill pill-red">Đang khóa</span>
              <?php endif; ?>
            </td>
            <td>
              <form method="post" action="users.php" class="inline-price-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                <input type="hidden" name="action" value="reset_password" />
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>" />
                <input type="password" name="new_password" placeholder="Mật khẩu mới" minlength="6" style="width:120px;min-height:32px;padding:4px 7px;border:1px solid var(--border);border-radius:6px;font-size:0.8rem;" required />
                <button type="submit" class="btn btn-secondary btn-sm">Đổi MK</button>
              </form>
            </td>
            <td>
              <div class="row-actions">
                <?php if (!$isSelf): ?>
                  <form method="post" action="users.php" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                    <input type="hidden" name="action" value="toggle_role" />
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>" />
                    <button type="submit" class="btn btn-secondary btn-sm">
                      <?= $u['role'] === 'admin' ? 'Hạ khách' : 'Cấp Admin' ?>
                    </button>
                  </form>

                  <form method="post" action="users.php" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                    <input type="hidden" name="action" value="toggle_active" />
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>" />
                    <button type="submit" class="btn btn-secondary btn-sm">
                      <?= (int)$u['is_active'] === 1 ? 'Khóa' : 'Mở khóa' ?>
                    </button>
                  </form>

                  <form method="post" action="users.php" style="display:inline;" onsubmit="return confirm('Xóa tài khoản này? Đơn hàng cũ vẫn được giữ lại.');">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                    <input type="hidden" name="action" value="delete" />
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>" />
                    <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
                  </form>
                <?php else: ?>
                  <span class="form-help">Đang đăng nhập</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php
render_admin_footer();
