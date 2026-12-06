<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/layout.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $flash = ['type' => 'error', 'message' => 'Phiên làm việc không hợp lệ (CSRF).'];
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'toggle_active') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE vouchers SET is_active = 1 - is_active WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái voucher.'];
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM vouchers WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $flash = ['type' => 'success', 'message' => 'Đã xóa voucher khỏi hệ thống.'];
            }
        } elseif ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $code = strtoupper((string)preg_replace('/\s+/', '', trim((string)($_POST['code'] ?? ''))));
            $label = trim((string)($_POST['label'] ?? ''));
            $seasonSelect = trim((string)($_POST['season'] ?? 'Quanh năm'));
            $seasonCustom = trim((string)($_POST['season_custom'] ?? ''));
            $season = $seasonSelect === '__custom__' ? $seasonCustom : $seasonSelect;
            if ($season === '') {
                $season = 'Quanh năm';
            }

            $type = (string)($_POST['type'] ?? 'percent');
            if (!in_array($type, ['percent', 'fixed', 'freeship'], true)) {
                $type = 'percent';
            }
            $value = $type === 'freeship' ? 0 : max(0, (int)($_POST['value'] ?? 0));
            $maxDiscountRaw = trim((string)($_POST['max_discount'] ?? ''));
            $maxDiscount = ($type === 'percent' && $maxDiscountRaw !== '' && (int)$maxDiscountRaw > 0)
                ? (int)$maxDiscountRaw
                : null;
            $minSubtotal = max(0, (int)($_POST['min_subtotal'] ?? 0));
            $startsAt = trim((string)($_POST['starts_at'] ?? ''));
            $endsAt = trim((string)($_POST['ends_at'] ?? ''));
            $startsAtVal = $startsAt !== '' ? $startsAt : null;
            $endsAtVal = $endsAt !== '' ? $endsAt : null;
            $memberOnly = isset($_POST['member_only']) ? 1 : 0;
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($code === '' || mb_strlen($label, 'UTF-8') < 2) {
                $flash = ['type' => 'error', 'message' => 'Vui lòng nhập Mã voucher và Mô tả ưu đãi.'];
            } elseif ($type === 'percent' && ($value <= 0 || $value > 100)) {
                $flash = ['type' => 'error', 'message' => 'Mức giảm theo % phải nằm trong khoảng 1 đến 100.'];
            } elseif ($type === 'fixed' && $value <= 0) {
                $flash = ['type' => 'error', 'message' => 'Số tiền giảm cố định phải lớn hơn 0₫.'];
            } elseif ($startsAtVal !== null && $endsAtVal !== null && $startsAtVal > $endsAtVal) {
                $flash = ['type' => 'error', 'message' => 'Ngày bắt đầu không được lớn hơn ngày kết thúc.'];
            } else {
                $dupStmt = $pdo->prepare('SELECT id FROM vouchers WHERE code = :code AND id <> :id LIMIT 1');
                $dupStmt->execute([':code' => $code, ':id' => $id]);
                if ($dupStmt->fetch()) {
                    $flash = ['type' => 'error', 'message' => "Mã voucher \"{$code}\" đã tồn tại."];
                } elseif ($id > 0) {
                    $upd = $pdo->prepare(
                        'UPDATE vouchers
                         SET code = :code, label = :label, season = :season, type = :type, value = :value,
                             max_discount = :max_discount, min_subtotal = :min_subtotal,
                             member_only = :member_only, starts_at = :starts_at, ends_at = :ends_at, is_active = :is_active
                         WHERE id = :id'
                    );
                    $upd->execute([
                        ':code' => $code,
                        ':label' => $label,
                        ':season' => $season,
                        ':type' => $type,
                        ':value' => $value,
                        ':max_discount' => $maxDiscount,
                        ':min_subtotal' => $minSubtotal,
                        ':member_only' => $memberOnly,
                        ':starts_at' => $startsAtVal,
                        ':ends_at' => $endsAtVal,
                        ':is_active' => $isActive,
                        ':id' => $id,
                    ]);
                    $flash = ['type' => 'success', 'message' => "Đã cập nhật voucher {$code} ({$season})."];
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO vouchers (code, label, season, type, value, max_discount, min_subtotal, member_only, starts_at, ends_at, is_active)
                         VALUES (:code, :label, :season, :type, :value, :max_discount, :min_subtotal, :member_only, :starts_at, :ends_at, :is_active)'
                    );
                    $ins->execute([
                        ':code' => $code,
                        ':label' => $label,
                        ':season' => $season,
                        ':type' => $type,
                        ':value' => $value,
                        ':max_discount' => $maxDiscount,
                        ':min_subtotal' => $minSubtotal,
                        ':member_only' => $memberOnly,
                        ':starts_at' => $startsAtVal,
                        ':ends_at' => $endsAtVal,
                        ':is_active' => $isActive,
                    ]);
                    $flash = ['type' => 'success', 'message' => "Đã thêm voucher mới {$code} cho mùa {$season}."];
                }
            }
        }
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$editingVoucher = null;
if ($editId > 0) {
    $edStmt = $pdo->prepare('SELECT * FROM vouchers WHERE id = :id LIMIT 1');
    $edStmt->execute([':id' => $editId]);
    $editingVoucher = $edStmt->fetch() ?: null;
}

$filterSeason = trim((string)($_GET['season'] ?? ''));
if ($filterSeason !== '') {
    $listStmt = $pdo->prepare('SELECT * FROM vouchers WHERE season = :season ORDER BY id DESC');
    $listStmt->execute([':season' => $filterSeason]);
    $vouchers = $listStmt->fetchAll();
} else {
    $vouchers = $pdo->query('SELECT * FROM vouchers ORDER BY id DESC')->fetchAll();
}

$seasonRows = $pdo->query('SELECT DISTINCT season FROM vouchers ORDER BY season ASC')->fetchAll();
$dbSeasons = array_map(static fn(array $r): string => (string)$r['season'], $seasonRows);
$allSeasons = array_values(array_unique(array_merge(VOUCHER_SEASONS, $dbSeasons)));

$editingSeason = $editingVoucher['season'] ?? 'Thu Đông';
$isCustomSeason = $editingVoucher !== null && !in_array($editingSeason, VOUCHER_SEASONS, true);
$today = date('Y-m-d');

render_admin_header('Quản lý Voucher theo mùa', 'vouchers', $adminUser, $flash);
?>

<div class="admin-topbar">
  <h1>Voucher giảm giá theo mùa</h1>
</div>

<section id="voucher-form" class="card">
  <div class="card-head">
    <h2><?= $editingVoucher ? 'Chỉnh sửa voucher: ' . h($editingVoucher['code']) : 'Tạo voucher theo mùa mới' ?></h2>
    <?php if ($editingVoucher): ?>
      <a href="vouchers.php" class="btn btn-secondary btn-sm">+ Tạo mã mới</a>
    <?php endif; ?>
  </div>

  <form method="post" action="vouchers.php">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="id" value="<?= $editingVoucher ? (int)$editingVoucher['id'] : 0 ?>" />

    <div class="form-grid-3">
      <div class="form-field">
        <label for="v-code">Mã voucher *</label>
        <input id="v-code" name="code" type="text" value="<?= h($editingVoucher['code'] ?? '') ?>" placeholder="VD: HE2026, TET30" style="text-transform:uppercase;" required />
      </div>

      <div class="form-field">
        <label for="v-season">Mùa / Chiến dịch *</label>
        <select id="v-season" name="season" onchange="document.getElementById('v-season-custom-wrap').hidden = (this.value !== '__custom__');">
          <?php foreach (VOUCHER_SEASONS as $s): ?>
            <option value="<?= h($s) ?>" <?= !$isCustomSeason && $editingSeason === $s ? 'selected' : '' ?>><?= h($s) ?></option>
          <?php endforeach; ?>
          <option value="__custom__" <?= $isCustomSeason ? 'selected' : '' ?>>Mùa khác (tự nhập)...</option>
        </select>
      </div>

      <div id="v-season-custom-wrap" class="form-field" <?= $isCustomSeason ? '' : 'hidden' ?>>
        <label for="v-season-custom">Tên mùa tùy chỉnh</label>
        <input id="v-season-custom" name="season_custom" type="text" value="<?= $isCustomSeason ? h($editingSeason) : '' ?>" placeholder="VD: Back to School" />
      </div>

      <div class="form-field is-full">
        <label for="v-label">Mô tả ngắn hiển thị cho khách *</label>
        <input id="v-label" name="label" type="text" value="<?= h($editingVoucher['label'] ?? '') ?>" placeholder="VD: Giảm 20% BST Mùa Hè (tối đa 150k)" required />
      </div>

      <div class="form-field">
        <label for="v-type">Loại ưu đãi</label>
        <select id="v-type" name="type">
          <?php $curType = $editingVoucher['type'] ?? 'percent'; ?>
          <option value="percent" <?= $curType === 'percent' ? 'selected' : '' ?>>Giảm theo %</option>
          <option value="fixed" <?= $curType === 'fixed' ? 'selected' : '' ?>>Giảm tiền cố định (VNĐ)</option>
          <option value="freeship" <?= $curType === 'freeship' ? 'selected' : '' ?>>Miễn phí vận chuyển</option>
        </select>
      </div>

      <div class="form-field">
        <label for="v-value">Giá trị (% hoặc VNĐ)</label>
        <input id="v-value" name="value" type="number" min="0" value="<?= h((string)($editingVoucher['value'] ?? '15')) ?>" />
      </div>

      <div class="form-field">
        <label for="v-max">Giảm tối đa (VNĐ, nếu dùng %)</label>
        <input id="v-max" name="max_discount" type="number" min="0" step="1000" value="<?= h((string)($editingVoucher['max_discount'] ?? '')) ?>" placeholder="VD: 150000" />
      </div>

      <div class="form-field">
        <label for="v-min">Đơn tối thiểu (VNĐ)</label>
        <input id="v-min" name="min_subtotal" type="number" min="0" step="1000" value="<?= h((string)($editingVoucher['min_subtotal'] ?? '0')) ?>" />
      </div>

      <div class="form-field">
        <label for="v-start">Ngày bắt đầu (tùy chọn)</label>
        <input id="v-start" name="starts_at" type="date" value="<?= h((string)($editingVoucher['starts_at'] ?? '')) ?>" />
      </div>

      <div class="form-field">
        <label for="v-end">Ngày kết thúc (tùy chọn)</label>
        <input id="v-end" name="ends_at" type="date" value="<?= h((string)($editingVoucher['ends_at'] ?? '')) ?>" />
      </div>

      <div class="form-field is-full" style="flex-direction:row;gap:24px;flex-wrap:wrap;padding-top:6px;">
        <label class="checkbox-row">
          <input type="checkbox" name="member_only" value="1" <?= $editingVoucher && (int)$editingVoucher['member_only'] === 1 ? 'checked' : '' ?> />
          <span>Chỉ dành cho thành viên đã đăng nhập</span>
        </label>

        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= !$editingVoucher || (int)$editingVoucher['is_active'] === 1 ? 'checked' : '' ?> />
          <span>Kích hoạt ngay</span>
        </label>
      </div>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= $editingVoucher ? 'Lưu cập nhật voucher' : '+ Tạo voucher' ?></button>
      <?php if ($editingVoucher): ?>
        <a href="vouchers.php" class="btn btn-secondary">Hủy sửa</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-head">
    <h2>Danh sách voucher theo mùa (<?= count($vouchers) ?>)</h2>
  </div>

  <div class="season-pills">
    <a href="vouchers.php" class="season-pill<?= $filterSeason === '' ? ' is-active' : '' ?>">Tất cả mùa</a>
    <?php foreach ($allSeasons as $s): ?>
      <a href="vouchers.php?season=<?= urlencode($s) ?>" class="season-pill<?= $filterSeason === $s ? ' is-active' : '' ?>"><?= h($s) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Mã &amp; Mô tả</th>
          <th>Mùa</th>
          <th>Mức giảm</th>
          <th>Thời gian áp dụng</th>
          <th>Trạng thái</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($vouchers as $v): ?>
          <?php $st = get_voucher_status($v, $today); ?>
          <tr>
            <td>
              <strong><?= h($v['code']) ?></strong>
              <?php if ((int)$v['member_only'] === 1): ?>
                <span class="pill pill-neutral" style="margin-left:4px;">Thành viên</span>
              <?php endif; ?>
              <div class="form-help"><?= h($v['label']) ?></div>
            </td>
            <td><span class="pill pill-accent"><?= h($v['season']) ?></span></td>
            <td>
              <?php if ($v['type'] === 'percent'): ?>
                <strong>-<?= (int)$v['value'] ?>%</strong>
                <?php if ($v['max_discount'] !== null): ?>
                  <div class="form-help">Tối đa <?= h(format_vnd((int)$v['max_discount'])) ?></div>
                <?php endif; ?>
              <?php elseif ($v['type'] === 'fixed'): ?>
                <strong>-<?= h(format_vnd((int)$v['value'])) ?></strong>
              <?php else: ?>
                <strong>Freeship</strong>
              <?php endif; ?>
              <?php if ((int)$v['min_subtotal'] > 0): ?>
                <div class="form-help">Đơn từ <?= h(format_vnd((int)$v['min_subtotal'])) ?></div>
              <?php endif; ?>
            </td>
            <td>
              <?php if (!empty($v['starts_at']) || !empty($v['ends_at'])): ?>
                <div><?= h($v['starts_at'] ?: 'Không giới hạn') ?> → <?= h($v['ends_at'] ?: 'Không giới hạn') ?></div>
              <?php else: ?>
                <span class="form-help">Không giới hạn ngày</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($st === 'active'): ?>
                <span class="pill pill-green">Đang chạy</span>
              <?php elseif ($st === 'upcoming'): ?>
                <span class="pill pill-amber">Sắp diễn ra</span>
              <?php elseif ($st === 'expired'): ?>
                <span class="pill pill-red">Hết hạn</span>
              <?php else: ?>
                <span class="pill pill-neutral">Đã tắt</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="row-actions">
                <a href="vouchers.php?edit=<?= (int)$v['id'] ?>#voucher-form" class="btn btn-secondary btn-sm">Sửa</a>
                <form method="post" action="vouchers.php" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                  <input type="hidden" name="action" value="toggle_active" />
                  <input type="hidden" name="id" value="<?= (int)$v['id'] ?>" />
                  <button type="submit" class="btn btn-secondary btn-sm">
                    <?= (int)$v['is_active'] === 1 ? 'Tắt' : 'Bật' ?>
                  </button>
                </form>
                <form method="post" action="vouchers.php" style="display:inline;" onsubmit="return confirm('Xóa mã voucher này?');">
                  <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                  <input type="hidden" name="action" value="delete" />
                  <input type="hidden" name="id" value="<?= (int)$v['id'] ?>" />
                  <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
                </form>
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
