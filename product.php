<?php
require_once __DIR__ . '/config/app.php';

$pid = (int)($_GET['id'] ?? 0);
if ($pid <= 0) {
    redirect('shop.php');
}

// Handle Customer Review Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_review') {
    require_role('customer');
    require_csrf_or_redirect('product.php?id=' . $pid);

    $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $title = trim($_POST['title'] ?? '');
    $comment = trim($_POST['comment'] ?? '');
    $uid = current_user_id();

    if ($title === '' || $comment === '') {
        set_flash('error', 'Please enter a review headline and comment.');
        redirect('product.php?id=' . $pid);
    }

    $rStmt = $conn->prepare("INSERT INTO product_reviews (paddy_type_id, user_id, rating, title, comment) VALUES (?, ?, ?, ?, ?)");
    $rStmt->bind_param('iiiss', $pid, $uid, $rating, $title, $comment);
    $rStmt->execute();
    $rStmt->close();

    set_flash('success', 'Thank you! Your customer review has been published.');
    redirect('product.php?id=' . $pid);
}

$stmt = $conn->prepare("SELECT * FROM paddy_types WHERE id = ? AND is_active = 1 LIMIT 1");
$stmt->bind_param('i', $pid);
$stmt->execute();
$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    set_flash('error', 'Product not found.');
    redirect('shop.php');
}

// Rating summary & reviews
$revStmt = $conn->prepare("
    SELECT r.*, u.name AS reviewer_name
    FROM product_reviews r
    LEFT JOIN users u ON r.user_id = u.user_id
    WHERE r.paddy_type_id = ?
    ORDER BY r.id DESC
");
$revStmt->bind_param('i', $pid);
$revStmt->execute();
$reviews = $revStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$revStmt->close();

$revCount = count($reviews);
$starBuckets = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$sumRating = 0;
foreach ($reviews as $rv) {
    $rt = (int)$rv['rating'];
    $sumRating += $rt;
    if (isset($starBuckets[$rt])) $starBuckets[$rt]++;
}
$avgRating = $revCount > 0 ? round($sumRating / $revCount, 1) : 0.0;

// Wishlist check
$isWished = false;
if (current_user_role() === 'customer' && current_user_id()) {
    $wChk = $conn->prepare("SELECT id FROM wishlist WHERE user_id = ? AND paddy_type_id = ? LIMIT 1");
    $uid = current_user_id();
    $wChk->bind_param('ii', $uid, $pid);
    $wChk->execute();
    $isWished = (bool)$wChk->get_result()->fetch_assoc();
    $wChk->close();
}

// Related products
$relStmt = $conn->prepare("SELECT id, name, grade, category, selling_price, stock_kg, image_path FROM paddy_types WHERE is_active = 1 AND id != ? ORDER BY id ASC LIMIT 4");
$relStmt->bind_param('i', $pid);
$relStmt->execute();
$related = $relStmt->get_result();

$stock = (float)$product['stock_kg'];
$minOrder = (float)$product['min_order_kg'];
$inStock = $stock >= $minOrder && $stock > 0;
$sell = (float)$product['selling_price'];
$mrp = !empty($product['mrp_price']) ? (float)$product['mrp_price'] : 0;
$discountPct = ($mrp > $sell && $sell > 0) ? round((($mrp - $sell) / $mrp) * 100) : 0;

$pageTitle = $product['name'] . ' - RiceLink Mall';
$activeNav = 'shop';
include __DIR__ . '/includes/header.php';
?>

<div class="page-wrap">
    <nav class="product-breadcrumb" aria-label="Breadcrumb">
        <a href="<?= e(BASE_URL) ?>shop.php">Store</a>
        <span aria-hidden="true">&rsaquo;</span>
        <a href="<?= e(BASE_URL) ?>shop.php?cat=<?= urlencode($product['category']) ?>"><?= e($product['category']) ?></a>
        <span aria-hidden="true">&rsaquo;</span>
        <strong><?= e($product['name']) ?></strong>
    </nav>

    <div class="product-detail-grid">
        <!-- LEFT: GALLERY & SPECS -->
        <div class="product-left-col">
            <div class="product-gallery-box">
                <?php if (!empty($product['image_path'])): ?>
                    <img class="rice-detail-image" src="<?= e(BASE_URL . $product['image_path']) ?>" alt="<?= e($product['name']) ?>">
                <?php else: ?>
                    <div class="rice-sack-emblem">
                        <span>🌾</span>
                        <span style="font-size:11px; font-weight:800; letter-spacing:0.06em;">RICELINK</span>
                    </div>
                <?php endif; ?>
                <span class="badge badge-approved"><?= e($product['grade']) ?></span>
                <h4 style="margin-top:12px; color:var(--primary);"><?= e($product['category']) ?> Collection</h4>
                <p class="page-subtitle" style="font-size:13px;">Hygienically cleaned, moisture-verified &amp; packed directly at RiceLink Central Mill.</p>
            </div>

            <div class="card product-specs-card">
                <h4 style="color:var(--primary); margin-bottom:10px;">Product Specifications</h4>
                <div class="product-specs-list">
                    <div class="product-spec-row"><span>Category</span><strong><?= e($product['category']) ?></strong></div>
                    <div class="product-spec-row"><span>Quality Grade</span><strong><?= e($product['grade']) ?></strong></div>
                    <div class="product-spec-row"><span>Minimum Order</span><strong><?= number_format($minOrder, 0) ?> kg</strong></div>
                    <div class="product-spec-row"><span>Dispatch Hub</span><strong>Kurunegala Mill</strong></div>
                </div>
            </div>
        </div>

        <!-- CENTER: DETAILS & RATINGS -->
        <div class="card product-info-card">
            <div class="product-title-row">
                <div>
                    <?php if (!empty($product['badge_text'])): ?>
                        <span class="badge badge-approved" style="margin-bottom:8px;"><?= e($product['badge_text']) ?></span>
                    <?php endif; ?>
                    <h1 class="product-title"><?= e($product['name']) ?></h1>
                </div>
                <form action="<?= e(BASE_URL) ?>customer/wishlist_action.php" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="paddy_id" value="<?= $pid ?>">
                    <input type="hidden" name="return_to" value="product.php?id=<?= $pid ?>">
                    <button type="submit" class="wish-btn <?= $isWished ? 'wished' : '' ?>" title="Save to Wishlist" aria-label="Save to Wishlist">
                        <i class="fa-<?= $isWished ? 'solid' : 'regular' ?> fa-heart"></i>
                    </button>
                </form>
            </div>

            <div class="product-rating-row">
                <?php if ($revCount > 0): ?>
                    <?= render_stars($avgRating) ?>
                    <strong><?= number_format($avgRating, 1) ?></strong>
                    <a href="#reviews" style="font-size:13.5px;"><?= $revCount ?> customer review(s)</a>
                <?php else: ?>
                    <span class="page-subtitle" style="font-size:13px;">No customer reviews yet</span>
                <?php endif; ?>
            </div>

            <div class="product-price-row">
                <?php if ($discountPct > 0): ?>
                    <span class="deal-tag">SAVE <?= (int)$discountPct ?>%</span>
                <?php endif; ?>
                <span class="product-main-price"><?= money_fmt($sell) ?></span>
                <span style="font-size:15px; color:var(--text-muted);">/ kg</span>
                <?php if ($discountPct > 0): ?>
                    <span class="mrp-strike" style="font-size:15px;"><?= money_fmt($mrp) ?></span>
                <?php endif; ?>
            </div>

            <p class="product-desc">
                <?= e($product['description'] ?: 'Fresh Sri Lankan harvest procured directly from local farmers, quality checked, and delivered to your doorstep.') ?>
            </p>

            <ul class="product-benefits">
                <li>Sourced directly from verified Sri Lankan paddy farmers.</li>
                <li>Available in custom kg or convenient 5kg, 10kg, 25kg, and 50kg packs.</li>
                <li>Islandwide doorstep home delivery within 1–2 business days.</li>
                <li>Pay securely via Cash on Delivery, Bank Transfer, or Card.</li>
            </ul>
        </div>

        <!-- RIGHT: AMAZON / DARAZ BUY BOX -->
        <div class="buy-box">
            <div style="font-size:22px; font-weight:800; color:var(--primary); margin-bottom:6px;">
                <?= money_fmt($sell) ?> <span style="font-size:13px; font-weight:600; color:var(--text-muted);">/ kg</span>
            </div>

            <div style="margin-bottom:14px;">
                <?php if ($inStock): ?>
                    <span class="badge badge-in-stock">✓ In Stock (<?= number_format($stock, 1) ?> kg available)</span>
                <?php else: ?>
                    <span class="badge badge-out-of-stock">Currently Out of Stock</span>
                <?php endif; ?>
            </div>

            <div class="delivery-info-box">
                <div>🚚 <strong>Home Delivery:</strong> Rs. 350 – 500 (<strong>FREE</strong> over Rs. 15,000)</div>
                <div>⏱️ <strong>Estimated Arrival:</strong> 1–2 Business Days</div>
                <div>🛡️ <strong>Guarantee:</strong> 7-Day Quality Replacement</div>
                <div>🏪 <strong>Sold By:</strong> RiceLink Official Store</div>
            </div>

            <?php if (current_user_role() === 'farmer' || current_user_role() === 'admin'): ?>
                <div class="alert alert-info" style="margin:0; font-size:13px;">
                    Signed in as <?= e(ucfirst(current_user_role())) ?>. Use a Customer account to purchase.
                </div>
            <?php elseif ($inStock): ?>
                <label>Select Pack Weight (kg)</label>
                <div class="pack-pills">
                    <?php foreach ([5, 10, 25, 50] as $pk): ?>
                        <?php if ($pk >= $minOrder && $pk <= $stock): ?>
                            <button type="button" class="pack-pill <?= $pk == $minOrder ? 'active' : '' ?>" onclick="selectBuyPack(this, <?= $pk ?>)">
                                <?= $pk ?> kg
                            </button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <form action="<?= e(BASE_URL) ?>customer/cart_action.php" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="paddy_id" value="<?= $pid ?>">
                    <input type="hidden" name="return_to" value="product.php?id=<?= $pid ?>">

                    <div class="form-group">
                        <label for="detailQty">Quantity (kg)</label>
                        <div class="qty-stepper">
                            <button type="button" class="qty-step-btn" onclick="stepDetailQty(-0.5)" aria-label="Decrease quantity">&minus;</button>
                            <input type="number" id="detailQty" name="qty" min="<?= e((string)$minOrder) ?>" max="<?= e((string)$stock) ?>" step="0.5" value="<?= e((string)$minOrder) ?>" required>
                            <button type="button" class="qty-step-btn" onclick="stepDetailQty(0.5)" aria-label="Increase quantity">+</button>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:space-between; font-size:14.5px; margin-bottom:14px;">
                        <span>Estimated Total:</span>
                        <strong style="color:var(--primary);" id="detailTotal"><?= money_fmt($sell * $minOrder) ?></strong>
                    </div>

                    <button type="submit" name="action" value="add" class="btn btn-amazon btn-lg btn-block" style="margin-bottom:10px;">
                        <i class="fa-solid fa-cart-plus"></i> Add to Cart
                    </button>
                    <button type="submit" name="action" value="buy_now" class="btn btn-daraz btn-lg btn-block">
                        <i class="fa-solid fa-bolt"></i> Buy Now (Home Delivery)
                    </button>
                </form>
            <?php else: ?>
                <button type="button" class="btn btn-block disabled" disabled>Out of Stock</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- CUSTOMER REVIEWS SECTION -->
    <div class="card reviews-card" id="reviews">
        <h2 class="card-title"><i class="fa-solid fa-star"></i> Customer Ratings &amp; Reviews</h2>
        <div class="grid-2 reviews-grid">
            <div>
                <div class="review-summary-head">
                    <div class="review-summary-score">
                        <?= $revCount > 0 ? number_format($avgRating, 1) : '0.0' ?>
                    </div>
                    <div>
                        <?= render_stars($avgRating) ?>
                        <div class="page-subtitle"><?= $revCount ?> verified review(s)</div>
                    </div>
                </div>

                <?php foreach ([5, 4, 3, 2, 1] as $star):
                    $cnt = $starBuckets[$star];
                    $pct = $revCount > 0 ? round(($cnt / $revCount) * 100) : 0;
                ?>
                    <div class="rating-bar-row">
                        <span style="width:36px;"><?= $star ?> ★</span>
                        <div class="rating-bar-track"><div class="rating-bar-fill" style="width:<?= $pct ?>%;"></div></div>
                        <span style="width:36px; text-align:right; color:var(--text-muted);"><?= $cnt ?></span>
                    </div>
                <?php endforeach; ?>

                <?php if (current_user_role() === 'customer'): ?>
                    <hr style="border:none; border-top:1px solid var(--border); margin:20px 0;">
                    <h4 style="color:var(--primary); margin-bottom:10px;">Write a Review</h4>
                    <form method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_review">
                        <div class="form-group">
                            <label>Rating</label>
                            <select name="rating" required>
                                <option value="5">★★★★★ (5 - Excellent)</option>
                                <option value="4">★★★★☆ (4 - Very Good)</option>
                                <option value="3">★★★☆☆ (3 - Good)</option>
                                <option value="2">★★☆☆☆ (2 - Fair)</option>
                                <option value="1">★☆☆☆☆ (1 - Poor)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Review Headline</label>
                            <input type="text" name="title" placeholder="e.g. Clean grains and fast delivery" required>
                        </div>
                        <div class="form-group">
                            <label>Your Review</label>
                            <textarea name="comment" rows="3" placeholder="Share your experience with quality and delivery..." required></textarea>
                        </div>
                        <button type="submit" class="btn">Submit Review</button>
                    </form>
                <?php endif; ?>
            </div>

            <div>
                <?php if ($revCount > 0): ?>
                    <?php foreach ($reviews as $rv): ?>
                        <div class="review-item">
                            <div class="review-item-head">
                                <strong><?= e($rv['reviewer_name'] ?: 'Customer') ?></strong>
                                <span style="font-size:12px; color:var(--text-muted);"><?= e(date('Y-m-d', strtotime($rv['created_at']))) ?></span>
                            </div>
                            <div class="review-item-title"><?= render_stars((float)$rv['rating']) ?> <strong><?= e($rv['title']) ?></strong></div>
                            <p style="font-size:14px; color:var(--text-muted);"><?= e($rv['comment']) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="page-subtitle">No customer reviews yet. Log in as a Customer to leave the first review!</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- RELATED PRODUCTS -->
    <?php if ($related->num_rows > 0): ?>
        <div class="related-section">
            <h2 style="color:var(--primary); margin-bottom:16px;">Customers Also Viewed</h2>
            <div class="product-grid">
                <?php while ($rel = $related->fetch_assoc()): ?>
                    <div class="product-card">
                        <?php if (!empty($rel['image_path'])): ?>
                            <img class="rice-product-image" src="<?= e(BASE_URL . $rel['image_path']) ?>" alt="<?= e($rel['name']) ?>" loading="lazy">
                        <?php endif; ?>
                        <div class="product-card-visual">
                            <span class="badge <?= (float)$rel['stock_kg'] > 0 ? 'badge-in-stock' : 'badge-out-of-stock' ?>">
                                <?= (float)$rel['stock_kg'] > 0 ? number_format((float)$rel['stock_kg'], 0) . ' kg Ready' : 'Out of Stock' ?>
                            </span>
                            <span style="font-size:12px; font-weight:700; color:var(--primary);"><?= e($rel['grade']) ?></span>
                        </div>
                        <div class="product-card-body">
                            <div>
                                <h4 style="color:var(--primary); font-size:17px;"><?= e($rel['name']) ?></h4>
                                <div style="font-size:18px; font-weight:800; color:var(--primary); margin-top:6px;">
                                    <?= money_fmt($rel['selling_price']) ?> <span style="font-size:12px; font-weight:500;">/ kg</span>
                                </div>
                            </div>
                            <a href="<?= e(BASE_URL) ?>product.php?id=<?= (int)$rel['id'] ?>" class="btn btn-sm btn-outline btn-block">View Product</a>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
const unitPrice = <?= json_encode($sell) ?>;
const detailQty = document.getElementById('detailQty');
const detailTotal = document.getElementById('detailTotal');

function updateDetailTotal() {
    if (!detailQty || !detailTotal) return;
    const q = parseFloat(detailQty.value) || 0;
    detailTotal.textContent = 'Rs. ' + (q * unitPrice).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function syncPackPills(kg) {
    document.querySelectorAll('.pack-pill').forEach(el => {
        const val = parseFloat(el.textContent);
        el.classList.toggle('active', val === kg);
    });
}

function stepDetailQty(delta) {
    if (!detailQty) return;
    const min = parseFloat(detailQty.min) || 0.5;
    const max = parseFloat(detailQty.max) || Infinity;
    const current = parseFloat(detailQty.value) || min;
    const next = Math.min(max, Math.max(min, Math.round((current + delta) * 2) / 2));
    detailQty.value = next;
    syncPackPills(next);
    updateDetailTotal();
}

function selectBuyPack(btn, kg) {
    if (detailQty) detailQty.value = kg;
    btn.parentElement.querySelectorAll('.pack-pill').forEach(el => el.classList.remove('active'));
    btn.classList.add('active');
    updateDetailTotal();
}

if (detailQty) {
    detailQty.addEventListener('input', function () {
        syncPackPills(parseFloat(detailQty.value));
        updateDetailTotal();
    });
}
</script>

<?php
$relStmt->close();
include __DIR__ . '/includes/footer.php';
?>
