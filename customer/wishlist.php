<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

$uid = current_user_id();
$stmt = $conn->prepare("
    SELECT w.created_at AS wished_at, p.*
    FROM wishlist w
    JOIN paddy_types p ON p.id = w.paddy_type_id
    WHERE w.user_id = ? AND p.is_active = 1
    ORDER BY w.id DESC
");
$stmt->bind_param('i', $uid);
$stmt->execute();
$items = $stmt->get_result();

$pageTitle = 'My Wishlist - RiceLink';
$activeNav = 'wishlist';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>❤️ My Saved Wishlist</h1>
            <p class="page-subtitle">Quickly move your favorite rice varieties to your shopping cart.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-outline">Browse Store</a>
    </div>

    <?php if ($items->num_rows > 0): ?>
        <div class="product-grid">
            <?php while ($p = $items->fetch_assoc()):
                $pid = (int)$p['id'];
                $stock = (float)$p['stock_kg'];
                $minOrder = (float)$p['min_order_kg'];
                $inStock = $stock >= $minOrder && $stock > 0;
            ?>
                <div class="product-card">
                    <?php if (!empty($p['image_path'])): ?>
                        <img class="rice-product-image" src="<?= e(BASE_URL . $p['image_path']) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
                    <?php endif; ?>
                    <div class="product-card-visual">
                        <span class="badge <?= $inStock ? 'badge-in-stock' : 'badge-out-of-stock' ?>">
                            <?= $inStock ? number_format($stock, 0) . ' kg Ready' : 'Out of Stock' ?>
                        </span>
                        <form action="<?= e(BASE_URL) ?>customer/wishlist_action.php" method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="paddy_id" value="<?= $pid ?>">
                            <input type="hidden" name="return_to" value="customer/wishlist.php">
                            <button type="submit" class="wish-btn wished" title="Remove">
                                <i class="fa-solid fa-heart"></i>
                            </button>
                        </form>
                    </div>
                    <div class="product-card-body">
                        <div>
                            <a href="<?= e(BASE_URL) ?>product.php?id=<?= $pid ?>" style="text-decoration:none;">
                                <h3 style="color:var(--primary);"><?= e($p['name']) ?></h3>
                            </a>
                            <p class="page-subtitle" style="font-size:13px;"><?= e($p['grade']) ?></p>
                            <div style="font-size:22px; font-weight:800; color:var(--primary); margin-top:8px;">
                                <?= money_fmt($p['selling_price']) ?> <span style="font-size:12.5px; font-weight:500;">/ kg</span>
                            </div>
                        </div>

                        <?php if ($inStock): ?>
                            <form action="<?= e(BASE_URL) ?>customer/cart_action.php" method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="paddy_id" value="<?= $pid ?>">
                                <input type="hidden" name="qty" value="<?= e((string)$minOrder) ?>">
                                <input type="hidden" name="return_to" value="customer/cart.php">
                                <button type="submit" class="btn btn-amazon btn-block">
                                    <i class="fa-solid fa-cart-plus"></i> Move <?= number_format($minOrder, 0) ?>kg to Cart
                                </button>
                            </form>
                        <?php else: ?>
                            <button type="button" class="btn btn-block disabled" disabled>Currently Out of Stock</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="card" style="text-align:center; padding:44px;">
            <h3>Your wishlist is empty</h3>
            <p class="page-subtitle" style="margin:8px 0 18px;">Tap the heart icon on any variety in the store to save it here.</p>
            <a href="<?= e(BASE_URL) ?>shop.php" class="btn">Explore Rice Varieties</a>
        </div>
    <?php endif; ?>
</div>

<?php
$stmt->close();
include __DIR__ . '/../includes/footer.php';
?>
