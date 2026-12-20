<?php
declare(strict_types=1);

// Trang quản lý sản phẩm: thêm, sửa, xóa, ẩn/hiện, tải ảnh và sửa giá nhanh

require_once __DIR__ . '/../cau_hinh/ket_noi_csdl.php';
require_once __DIR__ . '/../ham_dung_chung/ho_tro.php';
require_once __DIR__ . '/khung_giao_dien.php';

$pdo = get_pdo();
$adminUser = require_admin_page($pdo);
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_admin_csrf($flash)) {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'quick_price') {
        $price = (int)($_POST['price'] ?? 0);
        $origRaw = trim((string)($_POST['original_price'] ?? ''));
        $orig = ($origRaw !== '' && (int)$origRaw > $price) ? (int)$origRaw : null;
        if ($id <= 0 || $price <= 0) {
            $flash = ['type' => 'error', 'message' => 'Giá bán phải lớn hơn 0₫.'];
        } else {
            $pdo->prepare('UPDATE products SET price = ?, original_price = ? WHERE id = ?')->execute([$price, $orig, $id]);
            $flash = ['type' => 'success', 'message' => 'Đã cập nhật giá tiền sản phẩm.'];
        }
    } elseif ($action === 'toggle_active' && $id > 0) {
        $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái hiển thị sản phẩm.'];
    } elseif ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
        $flash = ['type' => 'success', 'message' => 'Đã xóa sản phẩm khỏi danh sách.'];
    } elseif ($action === 'save') {
        $name = trim((string)($_POST['name'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        $price = (int)($_POST['price'] ?? 0);
        $origRaw = trim((string)($_POST['original_price'] ?? ''));
        $orig = ($origRaw !== '' && (int)$origRaw > $price) ? (int)$origRaw : null;
        $tag = trim((string)($_POST['tag'] ?? ''));
        $variantLabel = trim((string)($_POST['variant_label'] ?? 'Kích thước')) ?: 'Kích thước';
        $variantsArr = array_values(array_filter(array_map('trim', explode(',', (string)($_POST['variants_text'] ?? 'S, M, L')))));
        $variantsJson = json_encode($variantsArr ?: ['Tiêu chuẩn'], JSON_UNESCAPED_UNICODE);
        $imageUrl = trim((string)($_POST['image_url'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $uploadError = '';
        $uploadedPath = '';
        if (isset($_FILES['image_file']) && (int)($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = handle_product_image_upload($_FILES['image_file']);
            $upload['ok'] ? ($uploadedPath = $upload['path']) : ($uploadError = $upload['error']);
        }

        if ($uploadError !== '') {
            $flash = ['type' => 'error', 'message' => $uploadError];
        } elseif (mb_strlen($name, 'UTF-8') < 2 || $category === '' || $price <= 0) {
            $flash = ['type' => 'error', 'message' => 'Vui lòng nhập đầy đủ Tên sản phẩm, Danh mục và Giá bán > 0.'];
        } else {
            $existing = null;
            if ($id > 0) {
                $s = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
                $s->execute([$id]);
                $existing = $s->fetch() ?: null;
            }
            $finalImage = $uploadedPath ?: ($imageUrl ?: ($existing['image'] ?? 'tai_nguyen/hinh_anh/ao-thun.png'));
            $fields = [$name, $category, $price, $orig, $tag !== '' ? $tag : null, $variantLabel, $variantsJson, $finalImage, $description, $isActive];

            if ($existing) {
                $pdo->prepare('UPDATE products SET name=?, category=?, price=?, original_price=?, tag=?, variant_label=?, variants_json=?, image=?, description=?, is_active=? WHERE id=?')
                    ->execute([...$fields, $id]);
                $flash = ['type' => 'success', 'message' => "Đã cập nhật sản phẩm \"{$name}\"."];
            } else {
                $baseSlug = slugify_vn($name);
                $slug = $baseSlug;
                $chk = $pdo->prepare('SELECT id FROM products WHERE slug = ? LIMIT 1');
                for ($n = 2; ; $n++) {
                    $chk->execute([$slug]);
                    if (!$chk->fetch()) {
                        break;
                    }
                    $slug = "{$baseSlug}-{$n}";
                }
                $pdo->prepare('INSERT INTO products (name, category, price, original_price, tag, variant_label, variants_json, image, description, is_active, slug, rating, sold) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 5.0, 0)')
                    ->execute([...$fields, $slug]);
                $flash = ['type' => 'success', 'message' => "Đã thêm sản phẩm mới \"{$name}\"."];
            }
        }
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$editingProduct = null;
if ($editId > 0) {
    $edStmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $edStmt->execute([$editId]);
    $editingProduct = $edStmt->fetch() ?: null;
}

$filterQuery = trim((string)($_GET['q'] ?? ''));
$filterCategory = trim((string)($_GET['category'] ?? ''));
$where = [];
$params = [];
if ($filterQuery !== '') {
    $where[] = '(name LIKE ? OR slug LIKE ?)';
    $params[] = "%{$filterQuery}%";
    $params[] = "%{$filterQuery}%";
}
if ($filterCategory !== '') {
    $where[] = 'category = ?';
    $params[] = $filterCategory;
}

$listStmt = $pdo->prepare('SELECT * FROM products' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200');
$listStmt->execute($params);
$products = $listStmt->fetchAll();
$categories = $pdo->query('SELECT DISTINCT category FROM products ORDER BY category ASC')->fetchAll(PDO::FETCH_COLUMN);

$decodedVars = $editingProduct ? json_decode((string)$editingProduct['variants_json'], true) : null;
$editingVariantsText = (is_array($decodedVars) && $decodedVars) ? implode(', ', $decodedVars) : 'S, M, L';

render_admin_header('Quản lý sản phẩm & giá tiền', 'products', $adminUser, $flash);
?>
<div class="admin-topbar">
  <h1>Sản phẩm &amp; Giá tiền</h1>
  <div class="admin-topbar-actions"><a href="../trang_chu.html" class="btn btn-secondary">Xem trên cửa hàng</a></div>
</div>

<section id="product-form" class="card">
  <div class="card-head">
    <h2><?= $editingProduct ? 'Chỉnh sửa sản phẩm: ' . h($editingProduct['name']) : 'Thêm sản phẩm mới' ?></h2>
    <?php if ($editingProduct): ?><a href="san_pham.php" class="btn btn-secondary btn-sm">+ Chuyển sang thêm mới</a><?php endif; ?>
  </div>
  <form method="post" action="san_pham.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="id" value="<?= $editingProduct ? (int)$editingProduct['id'] : 0 ?>" />
    <div class="form-grid">
      <div class="form-field">
        <label for="prod-name">Tên sản phẩm *</label>
        <input id="prod-name" name="name" type="text" value="<?= h($editingProduct['name'] ?? '') ?>" placeholder="VD: Áo Len Cổ Tròn Cashmere" required />
      </div>
      <div class="form-field">
        <label for="prod-category">Danh mục *</label>
        <input id="prod-category" name="category" type="text" list="category-suggestions" value="<?= h($editingProduct['category'] ?? 'Áo') ?>" required />
        <datalist id="category-suggestions">
          <option value="Áo"></option><option value="Quần"></option><option value="Túi"></option><option value="Phụ kiện"></option><option value="Giày dép"></option>
        </datalist>
      </div>
      <div class="form-field">
        <label for="prod-price">Giá bán (VNĐ) *</label>
        <input id="prod-price" name="price" type="number" min="1000" step="1000" value="<?= h((string)($editingProduct['price'] ?? '299000')) ?>" required />
      </div>
      <div class="form-field">
        <label for="prod-orig-price">Giá gốc gạch ngang (tùy chọn)</label>
        <input id="prod-orig-price" name="original_price" type="number" min="0" step="1000" value="<?= h((string)($editingProduct['original_price'] ?? '')) ?>" placeholder="Để trống nếu không giảm giá" />
      </div>
      <div class="form-field">
        <label for="prod-tag">Nhãn nổi bật (tùy chọn)</label>
        <input id="prod-tag" name="tag" type="text" value="<?= h($editingProduct['tag'] ?? '') ?>" placeholder="VD: Mới, Bán chạy, Giảm sâu" />
      </div>
      <div class="form-field">
        <label for="prod-variant-label">Tên nhóm phân loại</label>
        <input id="prod-variant-label" name="variant_label" type="text" value="<?= h($editingProduct['variant_label'] ?? 'Kích thước') ?>" placeholder="Kích thước / Màu sắc / Size giày" />
      </div>
      <div class="form-field is-full">
        <label for="prod-variants">Các phân loại (cách nhau bằng dấu phẩy)</label>
        <input id="prod-variants" name="variants_text" type="text" value="<?= h($editingVariantsText) ?>" placeholder="S, M, L, XL" />
      </div>
      <div class="form-field">
        <label for="prod-image-file">Tải ảnh từ máy tính (JPG/PNG/WEBP)</label>
        <input id="prod-image-file" name="image_file" type="file" accept="image/*" />
        <span class="form-help">Lưu trực tiếp vào thư mục <code>tai_nguyen/tai_len/</code>.</span>
      </div>
      <div class="form-field">
        <label for="prod-image-url">Hoặc nhập đường dẫn ảnh sẵn có</label>
        <input id="prod-image-url" name="image_url" type="text" value="<?= h($editingProduct['image'] ?? 'tai_nguyen/hinh_anh/ao-thun.png') ?>" placeholder="tai_nguyen/hinh_anh/ao-thun.png" />
      </div>
      <div class="form-field is-full">
        <label for="prod-desc">Mô tả ngắn sản phẩm</label>
        <textarea id="prod-desc" name="description" placeholder="Mô tả chất liệu, form dáng..."><?= h($editingProduct['description'] ?? '') ?></textarea>
      </div>
      <div class="form-field is-full">
        <label class="checkbox-row">
          <input type="checkbox" name="is_active" value="1" <?= !$editingProduct || (int)$editingProduct['is_active'] === 1 ? 'checked' : '' ?> />
          <span>Hiển thị sản phẩm trên cửa hàng</span>
        </label>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= $editingProduct ? 'Lưu thay đổi sản phẩm' : '+ Thêm sản phẩm' ?></button>
      <?php if ($editingProduct): ?><a href="san_pham.php" class="btn btn-secondary">Hủy chỉnh sửa</a><?php endif; ?>
    </div>
  </form>
</section>

<section class="card">
  <div class="card-head"><h2>Danh sách sản phẩm (<?= count($products) ?>)</h2></div>
  <form method="get" action="san_pham.php" class="filter-bar">
    <input type="text" name="q" value="<?= h($filterQuery) ?>" placeholder="Tìm theo tên hoặc slug..." />
    <select name="category">
      <option value="">Tất cả danh mục</option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= h($cat) ?>" <?= $filterCategory === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-secondary">Lọc</button>
    <?php if ($filterQuery !== '' || $filterCategory !== ''): ?><a href="san_pham.php" class="btn btn-secondary">Xóa lọc</a><?php endif; ?>
  </form>

  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Sản phẩm</th><th>Danh mục</th><th>Chỉnh giá nhanh (VNĐ)</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
      <tbody>
        <?php foreach ($products as $p): ?>
          <tr>
            <td>
              <div class="row-actions" style="flex-wrap:nowrap;">
                <img class="thumb-sm" src="<?= h(admin_image_src((string)$p['image'])) ?>" alt="<?= h($p['name']) ?>" loading="lazy" decoding="async" />
                <div><strong><?= h($p['name']) ?></strong><div class="form-help"><?= h($p['slug']) ?> • Đã bán: <?= (int)$p['sold'] ?></div></div>
              </div>
            </td>
            <td><span class="pill pill-neutral"><?= h($p['category']) ?></span></td>
            <td>
              <form method="post" action="san_pham.php" class="inline-price-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="quick_price" />
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                <input type="number" name="price" min="1000" step="1000" value="<?= (int)$p['price'] ?>" title="Giá bán" required />
                <input type="number" name="original_price" min="0" step="1000" value="<?= h((string)($p['original_price'] ?? '')) ?>" placeholder="Giá gốc" title="Giá gốc" />
                <button type="submit" class="btn btn-secondary btn-sm">Lưu giá</button>
              </form>
            </td>
            <td><?= (int)$p['is_active'] === 1 ? '<span class="pill pill-green">Đang bán</span>' : '<span class="pill pill-neutral">Đang ẩn</span>' ?></td>
            <td>
              <div class="row-actions">
                <a href="san_pham.php?edit=<?= (int)$p['id'] ?>#product-form" class="btn btn-secondary btn-sm">Sửa</a>
                <?= admin_action_btn('san_pham.php', 'toggle_active', (int)$p['id'], (int)$p['is_active'] === 1 ? 'Ẩn' : 'Hiện') ?>
                <?= admin_action_btn('san_pham.php', 'delete', (int)$p['id'], 'Xóa', 'btn-danger', 'Bạn chắc chắn muốn xóa sản phẩm này?') ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_admin_footer();
