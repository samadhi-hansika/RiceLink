<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

$adminId = current_user_id();
$riceImageDir = __DIR__ . '/../assets/rice_images';
$riceImagePrefix = 'assets/rice_images/';

function save_rice_image(array $file, string $directory, string $pathPrefix): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please try again.');
    }
    if (!isset($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Please select a valid image file.');
    }

    $fileSize = filesize($file['tmp_name']);
    if ($fileSize === false || $fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
        throw new RuntimeException('Please upload an image smaller than 5 MB.');
    }

    $imageInfo = @getimagesize($file['tmp_name']);
    $mime = $imageInfo['mime'] ?? '';
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime]) || $imageInfo[0] * $imageInfo[1] > 40000000) {
        throw new RuntimeException('Please upload a valid JPG, PNG, or WebP image.');
    }

    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The image upload folder could not be created.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('The image could not be saved. Check folder permissions.');
    }

    return $pathPrefix . $filename;
}

function delete_rice_image(?string $path, string $directory, string $pathPrefix): void
{
    if ($path === null || strpos($path, $pathPrefix) !== 0 || basename($path) !== substr($path, strlen($pathPrefix))) {
        return;
    }
    $filePath = $directory . DIRECTORY_SEPARATOR . basename($path);
    if (is_file($filePath)) {
        unlink($filePath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('admin/price_update.php');
    $action = $_POST['action'] ?? '';

    if ($action === 'update_variety') {
        $id = (int)($_POST['id'] ?? 0);
        $buyPrice = (float)($_POST['price'] ?? 0);
        $sellPrice = (float)($_POST['selling_price'] ?? 0);
        $mrpRaw = trim($_POST['mrp_price'] ?? '');
        $mrpPrice = $mrpRaw !== '' ? (float)$mrpRaw : null;
        $minOrder = max(1, (float)($_POST['min_order_kg'] ?? 5));
        $grade = trim($_POST['grade'] ?? 'Grade A');
        $category = trim($_POST['category'] ?? 'Rice');
        $badge = trim($_POST['badge_text'] ?? '');
        $badgeVal = $badge !== '' ? $badge : null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $removeImage = isset($_POST['remove_image']);

        if ($id > 0 && $buyPrice >= 0 && $sellPrice >= 0) {
            $currentStmt = $conn->prepare("SELECT image_path FROM paddy_types WHERE id = ? LIMIT 1");
            $currentStmt->bind_param('i', $id);
            $currentStmt->execute();
            $current = $currentStmt->get_result()->fetch_assoc();
            $currentStmt->close();

            if (!$current) {
                set_flash('error', 'Rice variety not found.');
                redirect('admin/price_update.php');
            }

            $newImagePath = null;
            try {
                $newImagePath = save_rice_image($_FILES['image'] ?? [], $riceImageDir, $riceImagePrefix);
            } catch (RuntimeException $e) {
                set_flash('error', $e->getMessage());
                redirect('admin/price_update.php');
            }
            $imagePath = $newImagePath ?? ($removeImage ? '' : $current['image_path']);
            $stmt = $conn->prepare("
                UPDATE paddy_types
                SET price = ?, selling_price = ?, mrp_price = ?, min_order_kg = ?, grade = ?, category = ?, badge_text = ?, is_active = ?, image_path = ?
                WHERE id = ?
            ");
            $stmt->bind_param('ddddsssisi', $buyPrice, $sellPrice, $mrpPrice, $minOrder, $grade, $category, $badgeVal, $isActive, $imagePath, $id);
            $updated = $stmt->execute();
            $stmt->close();
            if ($updated) {
                if ($newImagePath !== null || $removeImage) {
                    delete_rice_image($current['image_path'], $riceImageDir, $riceImagePrefix);
                }
                set_flash('success', 'Variety details and image updated.');
            } else {
                if ($newImagePath !== null) {
                    delete_rice_image($newImagePath, $riceImageDir, $riceImagePrefix);
                }
                set_flash('error', 'Variety could not be updated.');
            }
        } else {
            set_flash('error', 'Invalid price values.');
        }
        redirect('admin/price_update.php');
    }

    if ($action === 'adjust_stock') {
        $id = (int)($_POST['id'] ?? 0);
        $delta = (float)($_POST['stock_delta'] ?? 0);
        $note = trim($_POST['note'] ?? 'Manual admin stock adjustment');

        if ($id > 0 && $delta != 0.0) {
            $conn->begin_transaction();
            try {
                $lock = $conn->prepare("SELECT name, stock_kg FROM paddy_types WHERE id = ? FOR UPDATE");
                $lock->bind_param('i', $id);
                $lock->execute();
                $row = $lock->get_result()->fetch_assoc();
                $lock->close();

                if (!$row) {
                    throw new RuntimeException('Variety not found.');
                }

                $newStock = round((float)$row['stock_kg'] + $delta, 2);
                if ($newStock < 0) {
                    throw new RuntimeException('Stock cannot go below 0 kg.');
                }

                $upd = $conn->prepare("UPDATE paddy_types SET stock_kg = ? WHERE id = ?");
                $upd->bind_param('di', $newStock, $id);
                $upd->execute();
                $upd->close();

                log_stock_movement($conn, $id, 'ADJUSTMENT', $delta, $newStock, 'manual', null, $note, $adminId);
                $conn->commit();
                set_flash('success', "Adjusted {$row['name']} stock by {$delta} kg (New balance: {$newStock} kg).");
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('error', $e->getMessage());
            }
        }
        redirect('admin/price_update.php');
    }

    if ($action === 'add_variety') {
        $name = trim($_POST['name'] ?? '');
        $grade = trim($_POST['grade'] ?? 'Grade A');
        $category = trim($_POST['category'] ?? 'Rice');
        $badge = trim($_POST['badge_text'] ?? '');
        $badgeVal = $badge !== '' ? $badge : null;
        $desc = trim($_POST['description'] ?? '');
        $buyPrice = (float)($_POST['price'] ?? 0);
        $sellPrice = (float)($_POST['selling_price'] ?? 0);
        $mrpRaw = trim($_POST['mrp_price'] ?? '');
        $mrpPrice = $mrpRaw !== '' ? (float)$mrpRaw : null;
        $stockKg = max(0, (float)($_POST['stock_kg'] ?? 0));
        $minOrder = max(1, (float)($_POST['min_order_kg'] ?? 5));

        if ($name === '' || $buyPrice <= 0 || $sellPrice <= 0) {
            set_flash('error', 'Please enter a variety name and valid buying & selling prices.');
            redirect('admin/price_update.php');
        }

        try {
            $imagePath = save_rice_image($_FILES['image'] ?? [], $riceImageDir, $riceImagePrefix);
        } catch (RuntimeException $e) {
            set_flash('error', $e->getMessage());
            redirect('admin/price_update.php');
        }

        $conn->begin_transaction();
        try {
            $ins = $conn->prepare("
                INSERT INTO paddy_types (name, grade, category, badge_text, description, image_path, price, selling_price, mrp_price, stock_kg, min_order_kg, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $ins->bind_param('ssssssddddd', $name, $grade, $category, $badgeVal, $desc, $imagePath, $buyPrice, $sellPrice, $mrpPrice, $stockKg, $minOrder);
            $ins->execute();
            $newId = (int)$ins->insert_id;
            $ins->close();

            if ($stockKg > 0) {
                log_stock_movement($conn, $newId, 'ADJUSTMENT', $stockKg, $stockKg, 'manual', null, 'Initial stock on creation', $adminId);
            }

            $conn->commit();
            set_flash('success', "Added new variety: {$name}.");
        } catch (Throwable $e) {
            $conn->rollback();
            delete_rice_image($imagePath, $riceImageDir, $riceImagePrefix);
            set_flash('error', 'Could not add variety.');
        }
        redirect('admin/price_update.php');
    }

    if ($action === 'add_promo') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $type = $_POST['discount_type'] ?? 'PERCENT';
        $val = (float)($_POST['discount_value'] ?? 0);
        $minSub = max(0, (float)($_POST['min_subtotal'] ?? 0));
        $expires = trim($_POST['expires_at'] ?? '');
        $expVal = $expires !== '' ? $expires : null;

        if ($code === '' || !in_array($type, ['PERCENT', 'FREE_DELIVERY'], true)) {
            set_flash('error', 'Invalid promo code details.');
            redirect('admin/price_update.php');
        }

        $stmt = $conn->prepare("INSERT INTO promo_codes (code, discount_type, discount_value, min_subtotal, is_active, expires_at) VALUES (?, ?, ?, ?, 1, ?)");
        $stmt->bind_param('ssdds', $code, $type, $val, $minSub, $expVal);
        if ($stmt->execute()) {
            set_flash('success', "Promo code {$code} created.");
        } else {
            set_flash('error', "Promo code {$code} already exists or could not be saved.");
        }
        $stmt->close();
        redirect('admin/price_update.php');
    }

    if ($action === 'toggle_promo') {
        $pid = (int)($_POST['promo_id'] ?? 0);
        if ($pid > 0) {
            $tStmt = $conn->prepare("UPDATE promo_codes SET is_active = 1 - is_active WHERE id = ?");
            $tStmt->bind_param('i', $pid);
            $tStmt->execute();
            $tStmt->close();
        }
        set_flash('success', 'Promo status updated.');
        redirect('admin/price_update.php');
    }
}

$varieties = $conn->query("SELECT * FROM paddy_types ORDER BY id ASC");
$promos = $conn->query("SELECT * FROM promo_codes ORDER BY id DESC");
$movements = $conn->query("
    SELECT m.*, p.name AS paddy_name
    FROM stock_movements m
    LEFT JOIN paddy_types p ON m.paddy_type_id = p.id
    ORDER BY m.id DESC
    LIMIT 25
");

$pageTitle = 'Prices, Inventory & Promos - RiceLink Admin';
$activeNav = 'price_update';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>💰 Prices, Warehouse Stock &amp; Promo Codes</h1>
            <p class="page-subtitle">Manage farmer buying rates, customer selling prices, store badges, inventory, and vouchers.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>admin/dashboard.php" class="btn btn-outline">← Admin Dashboard</a>
    </div>

    <div class="card">
        <h3 class="card-title"><i class="fa-solid fa-sliders"></i> Manage Varieties &amp; Pricing</h3>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Variety</th>
                        <th>Stock</th>
                        <th>Pricing, Category &amp; Badge</th>
                        <th>Stock Adjust (+/- kg)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $varieties->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <?php if (!empty($row['image_path'])): ?>
                                    <img src="<?= e(BASE_URL . $row['image_path']) ?>" alt="<?= e($row['name']) ?>" style="width:76px; height:56px; object-fit:cover; border-radius:8px; margin-bottom:6px;">
                                <?php endif; ?>
                                <strong><?= e($row['name']) ?></strong><br>
                                <span class="badge <?= (int)$row['is_active'] === 1 ? 'badge-approved' : 'badge-rejected' ?>">
                                    <?= (int)$row['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                                </span>
                            </td>
                            <td>
                                <strong style="font-size:17px; color:var(--primary);"><?= number_format((float)$row['stock_kg'], 1) ?> kg</strong>
                            </td>
                            <td>
                                <form method="POST" enctype="multipart/form-data" style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_variety">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">

                                    <div style="width:95px;">
                                        <label style="font-size:11px;">Buy (Rs)</label>
                                        <input type="number" step="0.01" name="price" value="<?= e((string)$row['price']) ?>" required>
                                    </div>
                                    <div style="width:95px;">
                                        <label style="font-size:11px;">Sell (Rs)</label>
                                        <input type="number" step="0.01" name="selling_price" value="<?= e((string)$row['selling_price']) ?>" required>
                                    </div>
                                    <div style="width:95px;">
                                        <label style="font-size:11px;">Old MRP</label>
                                        <input type="number" step="0.01" name="mrp_price" value="<?= e((string)($row['mrp_price'] ?? '')) ?>" placeholder="Optional">
                                    </div>
                                    <div style="width:72px;">
                                        <label style="font-size:11px;">Min kg</label>
                                        <input type="number" step="1" min="1" name="min_order_kg" value="<?= e((string)$row['min_order_kg']) ?>" required>
                                    </div>
                                    <div style="width:110px;">
                                        <label style="font-size:11px;">Category</label>
                                        <input type="text" name="category" value="<?= e($row['category'] ?? 'Rice') ?>" required>
                                    </div>
                                    <div style="width:115px;">
                                        <label style="font-size:11px;">Grade</label>
                                        <input type="text" name="grade" value="<?= e($row['grade']) ?>" required>
                                    </div>
                                    <div style="width:115px;">
                                        <label style="font-size:11px;">Store Badge</label>
                                        <input type="text" name="badge_text" value="<?= e($row['badge_text'] ?? '') ?>" placeholder="Best Seller">
                                    </div>
                                    <div style="width:180px;">
                                        <label style="font-size:11px;">Rice Image (JPG/PNG/WebP)</label>
                                        <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                        <?php if (!empty($row['image_path'])): ?>
                                            <label style="display:inline-flex; align-items:center; gap:5px; font-size:11px;">
                                                <input type="checkbox" name="remove_image" value="1" style="width:auto;"> Remove image
                                            </label>
                                        <?php endif; ?>
                                    </div>
                                    <label style="display:inline-flex; align-items:center; gap:5px; margin:0 4px 8px 0; font-size:12px;">
                                        <input type="checkbox" name="is_active" value="1" <?= (int)$row['is_active'] === 1 ? 'checked' : '' ?> style="width:auto;"> Active
                                    </label>
                                    <button type="submit" class="btn btn-sm">Save</button>
                                </form>
                            </td>
                            <td>
                                <form method="POST" style="display:flex; flex-wrap:wrap; gap:6px; align-items:flex-end;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="adjust_stock">
                                    <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                    <div style="width:82px;">
                                        <label style="font-size:11px;">+/- kg</label>
                                        <input type="number" step="0.5" name="stock_delta" placeholder="+50" required>
                                    </div>
                                    <div style="width:125px;">
                                        <label style="font-size:11px;">Reason</label>
                                        <input type="text" name="note" placeholder="Opening / Audit" required>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-secondary">Apply</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid-2" style="align-items:start;">
        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-plus-circle"></i> Add New Paddy / Rice Variety</h3>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_variety">

                <div class="form-row">
                    <div class="form-group">
                        <label>Variety Name (English / සිංහල)</label>
                        <input type="text" name="name" placeholder="e.g. Suwandel (සුවඳැල්)" required>
                    </div>
                    <div class="form-group">
                        <label>Category</label>
                        <input type="text" name="category" value="Specialty" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Grade</label>
                        <input type="text" name="grade" value="Premium Grade A" required>
                    </div>
                    <div class="form-group">
                        <label>Store Badge (Optional)</label>
                        <input type="text" name="badge_text" placeholder="e.g. New Harvest">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Farmer Buying Price (Rs/kg)</label>
                        <input type="number" step="0.01" min="1" name="price" required>
                    </div>
                    <div class="form-group">
                        <label>Customer Selling Price (Rs/kg)</label>
                        <input type="number" step="0.01" min="1" name="selling_price" required>
                    </div>
                    <div class="form-group">
                        <label>Old MRP (Optional)</label>
                        <input type="number" step="0.01" min="0" name="mrp_price">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Initial Stock (kg)</label>
                        <input type="number" step="0.5" min="0" name="stock_kg" value="0" required>
                    </div>
                    <div class="form-group">
                        <label>Min Order (kg)</label>
                        <input type="number" step="1" min="1" name="min_order_kg" value="5" required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="2" placeholder="Short description for customers..."></textarea>
                </div>

                <div class="form-group">
                    <label>Rice Image (JPG, PNG, or WebP; up to 5 MB)</label>
                    <input type="file" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                </div>

                <button type="submit" class="btn btn-block"><i class="fa-solid fa-plus"></i> Add Variety</button>
            </form>
        </div>

        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-ticket"></i> Customer Promo &amp; Voucher Codes</h3>
            <form method="POST" style="margin-bottom:18px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_promo">
                <div class="form-row">
                    <div class="form-group">
                        <label>Code</label>
                        <input type="text" name="code" placeholder="e.g. SAVE10" style="text-transform:uppercase;" required>
                    </div>
                    <div class="form-group">
                        <label>Type</label>
                        <select name="discount_type">
                            <option value="PERCENT">Percentage Off (%)</option>
                            <option value="FREE_DELIVERY">Free Home Delivery</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Discount % (if Percent)</label>
                        <input type="number" step="0.5" min="0" max="100" name="discount_value" value="5">
                    </div>
                    <div class="form-group">
                        <label>Min Subtotal (Rs.)</label>
                        <input type="number" step="10" min="0" name="min_subtotal" value="0">
                    </div>
                    <div class="form-group">
                        <label>Expiry Date (Optional)</label>
                        <input type="date" name="expires_at">
                    </div>
                </div>
                <button type="submit" class="btn btn-sm">Create Promo Code</button>
            </form>

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Discount</th>
                            <th>Min Order</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($promos && $promos->num_rows > 0): ?>
                            <?php while ($pr = $promos->fetch_assoc()): ?>
                                <tr>
                                    <td><strong><?= e($pr['code']) ?></strong></td>
                                    <td><?= $pr['discount_type'] === 'FREE_DELIVERY' ? 'Free Delivery' : number_format((float)$pr['discount_value'], 0) . '% Off' ?></td>
                                    <td><?= money_fmt($pr['min_subtotal']) ?></td>
                                    <td><span class="badge <?= (int)$pr['is_active'] === 1 ? 'badge-approved' : 'badge-rejected' ?>"><?= (int)$pr['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                                    <td>
                                        <form method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_promo">
                                            <input type="hidden" name="promo_id" value="<?= (int)$pr['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline">Toggle</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5" style="text-align:center;">No promo codes created yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <h3 class="card-title"><i class="fa-solid fa-book"></i> Recent Stock Movement Ledger</h3>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Variety</th>
                        <th>Type</th>
                        <th>Change</th>
                        <th>Balance</th>
                        <th>Note</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($movements && $movements->num_rows > 0): ?>
                        <?php while ($m = $movements->fetch_assoc()):
                            $chg = (float)$m['quantity_change'];
                        ?>
                            <tr>
                                <td style="font-size:12px;"><?= e(date('m-d H:i', strtotime($m['created_at']))) ?></td>
                                <td><?= e($m['paddy_name'] ?? '-') ?></td>
                                <td><span class="badge <?= $chg >= 0 ? 'badge-approved' : 'badge-pending' ?>"><?= e($m['movement_type']) ?></span></td>
                                <td><strong><?= ($chg >= 0 ? '+' : '') . number_format($chg, 1) ?> kg</strong></td>
                                <td><?= number_format((float)$m['balance_after'], 1) ?> kg</td>
                                <td style="font-size:12px;"><?= e($m['note'] ?? '-') ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6" style="text-align:center;">No stock movements recorded yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
