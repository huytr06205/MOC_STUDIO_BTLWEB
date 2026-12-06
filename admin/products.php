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
        $flash = ['type' => 'error', 'message' => 'Phiên làm việc không hợp lệ (CSRF). Vui lòng thử lại.'];
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'quick_price') {
            $id = (int)($_POST['id'] ?? 0);
            $price = (int)($_POST['price'] ?? 0);
            $origRaw = trim((string)($_POST['original_price'] ?? ''));
            $originalPrice = $origRaw !== '' ? (int)$origRaw : null;

            if ($id <= 0 || $price <= 0) {
                $flash = ['type' => 'error', 'message' => 'Giá bán phải lớn hơn 0₫.'];
            } else {
                if ($originalPrice !== null && $originalPrice <= $price) {
                    $originalPrice = null;
                }
                $stmt = $pdo->prepare('UPDATE products SET price = :price, original_price = :original_price WHERE id = :id');
                $stmt->execute([
                    ':price' => $price,
                    ':original_price' => $originalPrice,
                    ':id' => $id,
                ]);
                $flash = ['type' => 'success', 'message' => 'Đã cập nhật giá tiền sản phẩm.'];
            }
        } elseif ($action === 'toggle_active') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE products SET is_active = 1 - is_active WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $flash = ['type' => 'success', 'message' => 'Đã cập nhật trạng thái hiển thị sản phẩm.'];
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $flash = ['type' => 'success', 'message' => 'Đã xóa sản phẩm khỏi danh sách.'];
            }
        } elseif ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $category = trim((string)($_POST['category'] ?? ''));
            $price = (int)($_POST['price'] ?? 0);
            $origRaw = trim((string)($_POST['original_price'] ?? ''));
            $originalPrice = $origRaw !== '' ? (int)$origRaw : null;
            $tag = trim((string)($_POST['tag'] ?? ''));
            $variantLabel = trim((string)($_POST['variant_label'] ?? 'Kích thước'));
            $variantsRaw = trim((string)($_POST['variants_text'] ?? 'S, M, L'));
            $imageUrl = trim((string)($_POST['image_url'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            $variantsArr = array_values(array_filter(array_map('trim', explode(',', $variantsRaw)), static fn(string $v): bool => $v !== ''));
            if (count($variantsArr) === 0) {
                $variantsArr = ['Tiêu chuẩn'];
            }

            if ($originalPrice !== null && $originalPrice <= $price) {
                $originalPrice = null;
            }

            $uploadError = '';
            $uploadedPath = '';
            if (isset($_FILES['image_file']) && (int)($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upload = handle_product_image_upload($_FILES['image_file']);
                if ($upload['ok']) {
                    $uploadedPath = $upload['path'];
                } else {
                    $uploadError = $upload['error'];
                }
            }

            if ($uploadError !== '') {
                $flash = ['type' => 'error', 'message' => $uploadError];
            } elseif (mb_strlen($name, 'UTF-8') < 2 || $category === '' || $price <= 0) {
                $flash = ['type' => 'error', 'message' => 'Vui lòng nhập đầy đủ Tên sản phẩm, Danh mục và Giá bán > 0.'];
            } else {
                $existingRow = null;
                if ($id > 0) {
                    $exStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
                    $exStmt->execute([':id' => $id]);
                    $existingRow = $exStmt->fetch() ?: null;
                }

                $finalImage = $uploadedPath !== ''
                    ? $uploadedPath
                    : ($imageUrl !== '' ? $imageUrl : ($existingRow['image'] ?? 'assets/images/ao-thun.png'));

                if ($existingRow !== null) {
                    $upd = $pdo->prepare(
                        'UPDATE products
                         SET name = :name, category = :category, price = :price, original_price = :original_price,
                             tag = :tag, variant_label = :variant_label, variants_json = :variants_json,
                             image = :image, description = :description, is_active = :is_active
                         WHERE id = :id'
                    );
                    $upd->execute([
                        ':name' => $name,
                        ':category' => $category,
                        ':price' => $price,
                        ':original_price' => $originalPrice,
                        ':tag' => $tag !== '' ? $tag : null,
                        ':variant_label' => $variantLabel !== '' ? $variantLabel : 'Kích thước',
                        ':variants_json' => json_encode($variantsArr, JSON_UNESCAPED_UNICODE),
                        ':image' => $finalImage,
                        ':description' => $description,
                        ':is_active' => $isActive,
                        ':id' => $id,
                    ]);
                    $flash = ['type' => 'success', 'message' => "Đã cập nhật sản phẩm \"{$name}\"."];
                } else {
                    $baseSlug = slugify_vn($name);
                    $slug = $baseSlug;
                    $chk = $pdo->prepare('SELECT id FROM products WHERE slug = :slug LIMIT 1');
                    $suffix = 2;
                    while (true) {
                        $chk->execute([':slug' => $slug]);
                        if (!$chk->fetch()) {
                            break;
                        }
                        $slug = $baseSlug . '-' . $suffix;
                        $suffix++;
                    }

                    $ins = $pdo->prepare(
                        'INSERT INTO products (slug, name, category, price, original_price, tag, rating, sold, variant_label, variants_json, image, description, is_active)
                         VALUES (:slug, :name, :category, :price, :original_price, :tag, 5.0, 0, :variant_label, :variants_json, :image, :description, :is_active)'
                    );
                    $ins->execute([
                        ':slug' => $slug,
                        ':name' => $name,
                        ':category' => $category,
                        ':price' => $price,
                        ':original_price' => $originalPrice,
                        ':tag' => $tag !== '' ? $tag : null,
                        ':variant_label' => $variantLabel !== '' ? $variantLabel : 'Kích thước',
                        ':variants_json' => json_encode($variantsArr, JSON_UNESCAPED_UNICODE),
                        ':image' => $finalImage,
                        ':description' => $description,
                        ':is_active' => $isActive,
                    ]);
                    $flash = ['type' => 'success', 'message' => "Đã thêm sản phẩm mới \"{$name}\"."];
                }
            }
        }
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$editingProduct = null;
if ($editId > 0) {
    $edStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
    $edStmt->execute([':id' => $editId]);
    $editingProduct = $edStmt->fetch() ?: null;
}

$filterQuery = trim((string)($_GET['q'] ?? ''));
$filterCategory = trim((string)($_GET['category'] ?? ''));

$where = [];
$params = [];
if ($filterQuery !== '') {
    $where[] = '(name LIKE :q_name OR slug LIKE :q_slug)';
    $params[':q_name'] = '%' . $filterQuery . '%';
    $params[':q_slug'] = '%' . $filterQuery . '%';
}
if ($filterCategory !== '') {
    $where[] = 'category = :category';
    $params[':category'] = $filterCategory;
}

$sql = 'SELECT * FROM products';
if (count($where) > 0) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY id DESC';

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$products = $listStmt->fetchAll();

$categoriesRows = $pdo->query('SELECT DISTINCT category FROM products ORDER BY category ASC')->fetchAll();
$categories = array_map(static fn(array $r): string => (string)$r['category'], $categoriesRows);

$editingVariantsText = 'S, M, L';
if ($editingProduct) {
    $decodedVars = json_decode((string)$editingProduct['variants_json'], true);
    if (is_array($decodedVars) && count($decodedVars) > 0) {
        $editingVariantsText = implode(', ', $decodedVars);
    }
}

render_admin_header('Quản lý sản phẩm & giá tiền', 'products', $adminUser, $flash);
?>

<div class="admin-topbar">
  <h1>Sản phẩm &amp; Giá tiền</h1>
  <div class="admin-topbar-actions">
    <a href="../index.html" class="btn btn-secondary">Xem trên cửa hàng</a>
  </div>
</div>

<!-- Add / Edit Product Form -->
<section id="product-form" class="card">
  <div class="card-head">
    <h2><?= $editingProduct ? 'Chỉnh sửa sản phẩm: ' . h($editingProduct['name']) : 'Thêm sản phẩm mới' ?></h2>
    <?php if ($editingProduct): ?>
      <a href="products.php" class="btn btn-secondary btn-sm">+ Chuyển sang thêm mới</a>
    <?php endif; ?>
  </div>

  <form method="post" action="products.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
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
          <option value="Áo"></option>
          <option value="Quần"></option>
          <option value="Túi"></option>
          <option value="Phụ kiện"></option>
          <option value="Giày dép"></option>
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
        <span class="form-help">Lưu trực tiếp vào thư mục <code>assets/uploads/</code>.</span>
      </div>

      <div class="form-field">
        <label for="prod-image-url">Hoặc nhập đường dẫn ảnh sẵn có</label>
        <input id="prod-image-url" name="image_url" type="text" value="<?= h($editingProduct['image'] ?? 'assets/images/ao-thun.png') ?>" placeholder="assets/images/ao-thun.png" />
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
      <?php if ($editingProduct): ?>
        <a href="products.php" class="btn btn-secondary">Hủy chỉnh sửa</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- Product Catalog Table -->
<section class="card">
  <div class="card-head">
    <h2>Danh sách sản phẩm (<?= count($products) ?>)</h2>
  </div>

  <form method="get" action="products.php" class="filter-bar">
    <input type="text" name="q" value="<?= h($filterQuery) ?>" placeholder="Tìm theo tên hoặc slug..." />
    <select name="category">
      <option value="">Tất cả danh mục</option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= h($cat) ?>" <?= $filterCategory === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-secondary">Lọc</button>
    <?php if ($filterQuery !== '' || $filterCategory !== ''): ?>
      <a href="products.php" class="btn btn-secondary">Xóa lọc</a>
    <?php endif; ?>
  </form>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>Sản phẩm</th>
          <th>Danh mục</th>
          <th>Chỉnh giá nhanh (VNĐ)</th>
          <th>Trạng thái</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px;">
                <img class="thumb-sm" src="<?= h(admin_image_src((string)$p['image'])) ?>" alt="<?= h($p['name']) ?>" />
                <div>
                  <strong><?= h($p['name']) ?></strong>
                  <div class="form-help">
                    <?= h($p['slug']) ?> • Đã bán: <?= (int)$p['sold'] ?>
                  </div>
                </div>
              </div>
            </td>
            <td><span class="pill pill-neutral"><?= h($p['category']) ?></span></td>
            <td>
              <form method="post" action="products.php" class="inline-price-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                <input type="hidden" name="action" value="quick_price" />
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                <input type="number" name="price" min="1000" step="1000" value="<?= (int)$p['price'] ?>" title="Giá bán" required />
                <input type="number" name="original_price" min="0" step="1000" value="<?= h((string)($p['original_price'] ?? '')) ?>" placeholder="Giá gốc" title="Giá gốc" />
                <button type="submit" class="btn btn-secondary btn-sm">Lưu giá</button>
              </form>
            </td>
            <td>
              <?php if ((int)$p['is_active'] === 1): ?>
                <span class="pill pill-green">Đang bán</span>
              <?php else: ?>
                <span class="pill pill-neutral">Đang ẩn</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="row-actions">
                <a href="products.php?edit=<?= (int)$p['id'] ?>#product-form" class="btn btn-secondary btn-sm">Sửa</a>
                <form method="post" action="products.php" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                  <input type="hidden" name="action" value="toggle_active" />
                  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                  <button type="submit" class="btn btn-secondary btn-sm">
                    <?= (int)$p['is_active'] === 1 ? 'Ẩn' : 'Hiện' ?>
                  </button>
                </form>
                <form method="post" action="products.php" style="display:inline;" onsubmit="return confirm('Bạn chắc chắn muốn xóa sản phẩm này?');">
                  <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
                  <input type="hidden" name="action" value="delete" />
                  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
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
