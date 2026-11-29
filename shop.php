<?php
require_once __DIR__ . '/config/app.php';

$search = trim($_GET['q'] ?? '');
$catFilter = trim($_GET['cat'] ?? '');
$minPrice = isset($_GET['min_p']) && $_GET['min_p'] !== '' ? (float)$_GET['min_p'] : null;
$maxPrice = isset($_GET['max_p']) && $_GET['max_p'] !== '' ? (float)$_GET['max_p'] : null;
$minRating = isset($_GET['min_rating']) && $_GET['min_rating'] !== '' ? (float)$_GET['min_rating'] : 0;
$inStockOnly = isset($_GET['in_stock']) && $_GET['in_stock'] === '1';
$sort = $_GET['sort'] ?? 'featured';

// Fetch categories
$catRows = $conn->query("SELECT category, COUNT(*) AS cnt FROM paddy_types WHERE is_active = 1 GROUP BY category ORDER BY category ASC");
$categories = $catRows ? $catRows->fetch_all(MYSQLI_ASSOC) : [];

// Fetch customer wishlist IDs
$wishedIds = [];
if (current_user_role() === 'customer' && current_user_id()) {
    $wStmt = $conn->prepare("SELECT paddy_type_id FROM wishlist WHERE user_id = ?");
    $uid = current_user_id();
    $wStmt->bind_param('i', $uid);
    $wStmt->execute();
    $wRes = $wStmt->get_result();
    while ($wr = $wRes->fetch_assoc()) {
        $wishedIds[(int)$wr['paddy_type_id']] = true;
    }
    $wStmt->close();
}

$sql = "
    SELECT
        p.*,
        COALESCE(AVG(r.rating), 0) AS avg_rating,
        COUNT(DISTINCT r.id) AS review_count,
        COALESCE(SUM(CASE WHEN co.order_status != 'Cancelled' THEN coi.quantity_kg ELSE 0 END), 0) AS sold_kg
    FROM paddy_types p
    LEFT JOIN product_reviews r ON r.paddy_type_id = p.id
    LEFT JOIN customer_order_items coi ON coi.paddy_type_id = p.id
    LEFT JOIN customer_orders co ON co.id = coi.order_id
    WHERE p.is_active = 1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (p.name LIKE ? OR p.grade LIKE ? OR p.category LIKE ? OR p.description LIKE ?)";
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types .= 'ssss';
}
if ($catFilter !== '') {
    $sql .= " AND p.category = ?";
    $params[] = $catFilter;
    $types .= 's';
}
if ($minPrice !== null) {
    $sql .= " AND p.selling_price >= ?";
    $params[] = $minPrice;
    $types .= 'd';
}
if ($maxPrice !== null) {
    $sql .= " AND p.selling_price <= ?";
    $params[] = $maxPrice;
    $types .= 'd';
}
if ($inStockOnly) {
    $sql .= " AND p.stock_kg > 0";
}

$sql .= " GROUP BY p.id";

if ($minRating > 0) {
    $sql .= " HAVING avg_rating >= ?";
    $params[] = $minRating;
    $types .= 'd';
}

if ($sort === 'price_asc') {
    $sql .= " ORDER BY p.selling_price ASC";
} elseif ($sort === 'price_desc') {
    $sql .= " ORDER BY p.selling_price DESC";
} elseif ($sort === 'rating_desc') {
    $sql .= " ORDER BY avg_rating DESC, review_count DESC";
} elseif ($sort === 'best_selling') {
    $sql .= " ORDER BY sold_kg DESC, p.id ASC";
} else {
    $sql .= " ORDER BY (p.stock_kg > 0) DESC, p.id ASC";
}

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$products = $stmt->get_result();

$pageTitle = 'RiceLink Store | Order Rice & Paddy Online';
$activeNav = 'shop';
include __DIR__ . '/includes/header.php';
?>

<div class="page-wrap">
    <div class="delivery-banner">
        <div>
            <h2 style="font-size:21px; font-weight:800; margin-bottom:4px;">🛒 RiceLink Mall &mdash; Direct Farm-to-Doorstep Rice Store</h2>
            <p style="font-size:13.5px; opacity:0.9;">Freshly milled Sri Lankan varieties &bull; Free home delivery on orders Rs. 15,000+</p>
        </div>
        <div class="delivery-banner-pills">
            <span class="delivery-pill">🚚 1–2 Day Home Delivery</span>
            <span class="delivery-pill">💵 Cash on Delivery</span>
            <span class="delivery-pill">⭐ Verified Reviews</span>
        </div>
    </div>

    <div class="store-layout">
        <!-- AMAZON / DARAZ FILTER SIDEBAR -->
        <aside class="filter-sidebar">
            <div class="filter-section">
                <h4>Categories</h4>
                <a href="<?= e(BASE_URL) ?>shop.php" class="filter-link <?= $catFilter === '' ? 'active' : '' ?>">
                    <span>All Rice &amp; Paddy</span>
                </a>
                <?php foreach ($categories as $c): ?>
                    <a href="<?= e(BASE_URL) ?>shop.php?cat=<?= urlencode($c['category']) ?>"
                       class="filter-link <?= $catFilter === $c['category'] ? 'active' : '' ?>">
                        <span><?= e($c['category']) ?></span>
                        <span>(<?= (int)$c['cnt'] ?>)</span>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="GET" action="<?= e(BASE_URL) ?>shop.php">
                <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?= e($search) ?>"><?php endif; ?>
                <?php if ($catFilter !== ''): ?><input type="hidden" name="cat" value="<?= e($catFilter) ?>"><?php endif; ?>
                <?php if ($sort !== 'featured'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>

                <div class="filter-section">
                    <h4>Price Range (Rs./kg)</h4>
                    <div style="display:flex; gap:8px; align-items:center;">
                        <input type="number" name="min_p" placeholder="Min" value="<?= $minPrice !== null ? e((string)$minPrice) : '' ?>" min="0" step="1">
                        <span>-</span>
                        <input type="number" name="max_p" placeholder="Max" value="<?= $maxPrice !== null ? e((string)$maxPrice) : '' ?>" min="0" step="1">
                    </div>
                </div>

                <div class="filter-section">
                    <h4>Customer Rating</h4>
                    <select name="min_rating">
                        <option value="0" <?= $minRating == 0 ? 'selected' : '' ?>>All Ratings</option>
                        <option value="4" <?= $minRating == 4 ? 'selected' : '' ?>>4★ &amp; Up</option>
                        <option value="3" <?= $minRating == 3 ? 'selected' : '' ?>>3★ &amp; Up</option>
                    </select>
                </div>

                <div class="filter-section">
                    <h4>Availability</h4>
                    <label style="display:flex; align-items:center; gap:8px; font-weight:600; cursor:pointer; margin:0;">
                        <input type="checkbox" name="in_stock" value="1" <?= $inStockOnly ? 'checked' : '' ?> style="width:auto;">
                        In Stock Only
                    </label>
                </div>

                <button type="submit" class="btn btn-sm btn-block" style="margin-bottom:8px;">Apply Filters</button>
                <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-sm btn-outline btn-block">Clear All</a>
            </form>
        </aside>

        <!-- MAIN STOREFRONT GRID -->
        <div>
            <div class="card" style="padding:14px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <div style="font-size:14px;">
                    Showing <strong><?= (int)$products->num_rows ?></strong> product(s)
                    <?php if ($search !== ''): ?> for "<strong><?= e($search) ?></strong>"<?php endif; ?>
                    <?php if ($catFilter !== ''): ?> in <strong><?= e($catFilter) ?></strong><?php endif; ?>
                </div>
                <form method="GET" style="display:flex; align-items:center; gap:8px;">
                    <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?= e($search) ?>"><?php endif; ?>
                    <?php if ($catFilter !== ''): ?><input type="hidden" name="cat" value="<?= e($catFilter) ?>"><?php endif; ?>
                    <?php if ($inStockOnly): ?><input type="hidden" name="in_stock" value="1"><?php endif; ?>
                    <?php if ($minPrice !== null): ?><input type="hidden" name="min_p" value="<?= e((string)$minPrice) ?>"><?php endif; ?>
                    <?php if ($maxPrice !== null): ?><input type="hidden" name="max_p" value="<?= e((string)$maxPrice) ?>"><?php endif; ?>
                    <?php if ($minRating > 0): ?><input type="hidden" name="min_rating" value="<?= e((string)$minRating) ?>"><?php endif; ?>
                    <label style="margin:0; font-size:13px; white-space:nowrap;">Sort by:</label>
                    <select name="sort" onchange="this.form.submit()" style="width:auto; padding:7px 12px; font-size:13px;">
                        <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Featured</option>
                        <option value="best_selling" <?= $sort === 'best_selling' ? 'selected' : '' ?>>Best Selling</option>
                        <option value="rating_desc" <?= $sort === 'rating_desc' ? 'selected' : '' ?>>Top Rated</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                    </select>
                </form>
            </div>

            <?php if ($products->num_rows > 0): ?>
                <div class="product-grid">
                    <?php while ($p = $products->fetch_assoc()):
                        $pid = (int)$p['id'];
                        $stock = (float)$p['stock_kg'];
                        $minOrder = (float)$p['min_order_kg'];
                        $inStock = $stock >= $minOrder && $stock > 0;
                        $inCartQty = (float)($_SESSION['cart'][$pid] ?? 0);
                        $avgRating = round((float)$p['avg_rating'], 1);
                        $revCount = (int)$p['review_count'];
                        $soldKg = (float)$p['sold_kg'];
                        $mrp = !empty($p['mrp_price']) ? (float)$p['mrp_price'] : 0;
                        $sell = (float)$p['selling_price'];
                        $discountPct = ($mrp > $sell && $sell > 0) ? round((($mrp - $sell) / $mrp) * 100) : 0;
                        $isWished = isset($wishedIds[$pid]);
                    ?>
                        <div class="product-card">
                            <?php if (!empty($p['image_path'])): ?>
                                <img class="rice-product-image" src="<?= e(BASE_URL . $p['image_path']) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
                            <?php endif; ?>
                            <div class="product-card-visual">
                                <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                    <?php if ($discountPct > 0): ?>
                                        <span class="deal-tag">-<?= (int)$discountPct ?>%</span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['badge_text'])): ?>
                                        <span class="badge badge-approved"><?= e($p['badge_text']) ?></span>
                                    <?php else: ?>
                                        <span class="badge <?= $inStock ? 'badge-in-stock' : 'badge-out-of-stock' ?>">
                                            <?= $inStock ? number_format($stock, 0) . ' kg Ready' : 'Out of Stock' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <form action="<?= e(BASE_URL) ?>customer/wishlist_action.php" method="POST" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="paddy_id" value="<?= $pid ?>">
                                    <input type="hidden" name="return_to" value="shop.php">
                                    <button type="submit" class="wish-btn <?= $isWished ? 'wished' : '' ?>" title="<?= $isWished ? 'Remove from Wishlist' : 'Save to Wishlist' ?>">
                                        <i class="fa-<?= $isWished ? 'solid' : 'regular' ?> fa-heart"></i>
                                    </button>
                                </form>
                            </div>

                            <div class="product-card-body">
                                <div>
                                    <div style="font-size:11.5px; color:var(--text-muted); font-weight:700; text-transform:uppercase;">
                                        <?= e($p['category']) ?> &bull; <?= e($p['grade']) ?>
                                    </div>
                                    <a href="<?= e(BASE_URL) ?>product.php?id=<?= $pid ?>" style="text-decoration:none;">
                                        <h3 style="color:var(--primary); font-size:19px; font-weight:800; margin-top:4px;"><?= e($p['name']) ?></h3>
                                    </a>

                                    <div style="display:flex; align-items:center; gap:8px; margin:6px 0; font-size:12.5px;">
                                        <?php if ($revCount > 0): ?>
                                            <?= render_stars($avgRating) ?>
                                            <span><strong><?= number_format($avgRating, 1) ?></strong> (<?= $revCount ?>)</span>
                                        <?php else: ?>
                                            <span class="page-subtitle" style="font-size:12px;">No reviews yet</span>
                                        <?php endif; ?>
                                        <?php if ($soldKg > 0): ?>
                                            <span style="color:var(--text-muted);">&bull; <?= number_format($soldKg, 0) ?> kg sold</span>
                                        <?php endif; ?>
                                    </div>

                                    <p class="page-subtitle" style="font-size:13px;">
                                        <?= e($p['description'] ?: 'Fresh Sri Lankan harvest directly from farmers.') ?>
                                    </p>
                                </div>

                                <div>
                                    <div style="margin-bottom:10px;">
                                        <span style="font-size:24px; font-weight:800; color:var(--primary);"><?= money_fmt($sell) ?></span>
                                        <span style="font-size:12.5px; color:var(--text-muted);">/ kg</span>
                                        <?php if ($discountPct > 0): ?>
                                            <span class="mrp-strike"><?= money_fmt($mrp) ?></span>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (current_user_role() === 'farmer' || current_user_role() === 'admin'): ?>
                                        <a href="<?= e(BASE_URL) ?>product.php?id=<?= $pid ?>" class="btn btn-sm btn-outline btn-block">View Product Details</a>
                                    <?php elseif ($inStock): ?>
                                        <div style="display:flex; gap:8px;">
                                            <form action="<?= e(BASE_URL) ?>customer/cart_action.php" method="POST" style="flex:1;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="add">
                                                <input type="hidden" name="paddy_id" value="<?= $pid ?>">
                                                <input type="hidden" name="qty" value="<?= e((string)$minOrder) ?>">
                                                <input type="hidden" name="return_to" value="shop.php">
                                                <button type="submit" class="btn btn-sm btn-amazon btn-block">
                                                    <i class="fa-solid fa-cart-plus"></i> Add <?= number_format($minOrder, 0) ?>kg
                                                </button>
                                            </form>
                                            <a href="<?= e(BASE_URL) ?>product.php?id=<?= $pid ?>" class="btn btn-sm btn-outline">Details</a>
                                        </div>
                                        <?php if ($inCartQty > 0): ?>
                                            <div style="margin-top:6px; font-size:12px; color:var(--success); font-weight:700;">
                                                ✓ <?= number_format($inCartQty, 1) ?> kg in cart
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <a href="<?= e(BASE_URL) ?>product.php?id=<?= $pid ?>" class="btn btn-sm btn-outline btn-block">Out of Stock &bull; View Details</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="card" style="text-align:center; padding:44px;">
                    <h3>No products matched your filter</h3>
                    <p class="page-subtitle" style="margin:8px 0 18px;">Try adjusting your category, rating, or price range.</p>
                    <a href="<?= e(BASE_URL) ?>shop.php" class="btn">View All Products</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
$stmt->close();
include __DIR__ . '/includes/footer.php';
?>
