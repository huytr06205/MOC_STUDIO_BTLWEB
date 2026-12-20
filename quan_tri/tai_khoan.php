<?php
declare(strict_types=1);

// Trang quản lý tài khoản: tạo mới, phân quyền Admin/Khách, khóa/mở khóa, đặt lại mật khẩu

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';
require_once __DIR__ . '/khung_giao_dien.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$flash = null;

function guard_admin_change(PDO $pdo, array $target, array $admin, string $action): string
{
    if ((int)$target['id'] === (int)$admin['id']) {
        return match ($action) {
            'toggle_active' => 'Không thể tự khóa tài khoản đang đăng nhập.',
            'toggle_role' => 'Không thể tự hạ quyền tài khoản đang đăng nhập.',
            default => 'Không thể tự xóa tài khoản đang đăng nhập.',
        };
    }
    $activeAdmins = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
    if ($target['role'] === 'admin' && (int)$target['is_active'] === 1 && $activeAdmins <= 1) {
        return match ($action) {
            'toggle_active' => 'Phải giữ ít nhất 1 tài khoản Admin đang hoạt động.',
            'toggle_role' => 'Không thể bỏ quyền của Admin hoạt động cuối cùng.',
            default => 'Không thể xóa tài khoản Admin hoạt động cuối cùng.',
        };
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_admin_csrf($flash)) {
    $action = (string)($_POST['action'] ?? '');
    $targetId = (int)($_POST['id'] ?? 0);

    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $normalized = normalize_identifier((string)($_POST['identifier'] ?? ''));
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
            $dup = $pdo->prepare('SELECT id FROM users WHERE identifier = ? LIMIT 1');
            $dup->execute([$normalized]);
            if ($dup->fetch()) {
                $flash = ['type' => 'error', 'message' => 'Tài khoản này đã tồn tại.'];
            } else {
                $pdo->prepare('INSERT INTO users (name, identifier, email, phone, address, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
                    ->execute([$name, $normalized, $isEmail ? $normalized : '', $isPhone ? $normalized : '', $address, password_hash($password, PASSWORD_DEFAULT), $role]);
                $flash = ['type' => 'success', 'message' => "Đã tạo tài khoản cho \"{$name}\"."];
            }
        }
    } elseif ($targetId > 0) {
        $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $uStmt->execute([$targetId]);
        $target = $uStmt->fetch();

        if (!$target) {
            $flash = ['type' => 'error', 'message' => 'Không tìm thấy tài khoản.'];
        } elseif ($action === 'reset_password') {
            $newPassword = (string)($_POST['new_password'] ?? '');
            if (strlen($newPassword) < 6) {
                $flash = ['type' => 'error', 'message' => 'Mật khẩu mới cần tối thiểu 6 ký tự.'];
            } else {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $targetId]);
                $flash = ['type' => 'success', 'message' => "Đã đặt lại mật khẩu cho {$target['name']}."];
            }
        } elseif (in_array($action, ['toggle_active', 'toggle_role', 'delete'], true)) {
            $err = guard_admin_change($pdo, $target, $adminUser, $action);
            if ($err !== '') {
                $flash = ['type' => 'error', 'message' => $err];
            } elseif ($action === 'toggle_active') {
                $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$targetId]);
                $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái tài khoản.'];
            } elseif ($action === 'toggle_role') {
                $nextRole = $target['role'] === 'admin' ? 'customer' : 'admin';
                $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$nextRole, $targetId]);
                $flash = ['type' => 'success', 'message' => "Đã chuyển quyền tài khoản thành {$nextRole}."];
            } else {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
                $flash = ['type' => 'success', 'message' => 'Đã xóa tài khoản khỏi hệ thống.'];
            }
        }
    }
}

$users = $pdo->query('SELECT u.*, COUNT(o.id) AS order_count FROM users u LEFT JOIN orders o ON o.user_id = u.id GROUP BY u.id ORDER BY u.role DESC, u.id DESC')->fetchAll();

render_admin_header('Quản lý tài khoản & đăng nhập', 'users', $adminUser, $flash);
?>
<div class="admin-topbar"><h1>Quản lý tài khoản</h1></div>

<section id="user-form" class="card">
  <div class="card-head"><h2>Tạo tài khoản mới</h2></div>
  <form method="post" action="tai_khoan.php">
    <?= csrf_field() ?>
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
    <div class="form-actions"><button type="submit" class="btn btn-primary">+ Tạo tài khoản</button></div>
  </form>
</section>

<section class="card">
  <div class="card-head"><h2>Danh sách tài khoản (<?= count($users) ?>)</h2></div>
  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Thành viên</th><th>Quyền</th><th>Đơn hàng</th><th>Trạng thái</th><th>Đặt lại mật khẩu</th><th>Thao tác</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <?php $isSelf = (int)$u['id'] === (int)$adminUser['id']; ?>
          <tr>
            <td>
              <strong><?= h($u['name']) ?></strong>
              <?php if ($isSelf): ?><span class="pill pill-neutral" style="margin-left:4px;">Bạn</span><?php endif; ?>
              <div class="form-help"><?= h($u['identifier']) ?></div>
              <?php if (!empty($u['address'])): ?><div class="form-help"><?= h($u['address']) ?></div><?php endif; ?>
            </td>
            <td><?= $u['role'] === 'admin' ? '<span class="pill pill-accent">Admin</span>' : '<span class="pill pill-neutral">Khách hàng</span>' ?></td>
            <td><?= (int)$u['order_count'] ?> đơn</td>
            <td><?= (int)$u['is_active'] === 1 ? '<span class="pill pill-green">Hoạt động</span>' : '<span class="pill pill-red">Đang khóa</span>' ?></td>
            <td>
              <form method="post" action="tai_khoan.php" class="inline-price-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password" />
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>" />
                <input type="password" name="new_password" class="inline-input" placeholder="Mật khẩu mới" minlength="6" required />
                <button type="submit" class="btn btn-secondary btn-sm">Đổi MK</button>
              </form>
            </td>
            <td>
              <div class="row-actions">
                <?php if (!$isSelf): ?>
                  <?= admin_action_btn('tai_khoan.php', 'toggle_role', (int)$u['id'], $u['role'] === 'admin' ? 'Hạ khách' : 'Cấp Admin') ?>
                  <?= admin_action_btn('tai_khoan.php', 'toggle_active', (int)$u['id'], (int)$u['is_active'] === 1 ? 'Khóa' : 'Mở khóa') ?>
                  <?= admin_action_btn('tai_khoan.php', 'delete', (int)$u['id'], 'Xóa', 'btn-danger', 'Xóa tài khoản này? Đơn hàng cũ vẫn được giữ lại.') ?>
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
<?php render_admin_footer();
