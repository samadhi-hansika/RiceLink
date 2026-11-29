<?php
require_once __DIR__ . '/config/app.php';

$res = $conn->query("SELECT * FROM paddy_types WHERE is_active = 1 ORDER BY id ASC");

$pageTitle = 'Live Paddy & Rice Market Prices - RiceLink';
$activeNav = 'paddy_types';
include __DIR__ . '/includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>🌾 Live Paddy &amp; Rice Market Board</h1>
            <p class="page-subtitle">Transparent daily farmer buying rates and customer home-delivery prices.</p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <?php if (current_user_role() === 'farmer'): ?>
                <a href="<?= e(BASE_URL) ?>farmer/add_sale.php" class="btn"><i class="fa-solid fa-plus"></i> Sell Your Harvest</a>
            <?php endif; ?>
            <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-gold"><i class="fa-solid fa-truck-fast"></i> Order Home Delivery</a>
        </div>
    </div>

    <div class="product-grid">
        <?php while ($r = $res->fetch_assoc()):
            $stock = (float)$r['stock_kg'];
        ?>
            <div class="product-card">
                <?php if (!empty($r['image_path'])): ?>
                    <img class="rice-product-image" src="<?= e(BASE_URL . $r['image_path']) ?>" alt="<?= e($r['name']) ?>" loading="lazy">
                <?php endif; ?>
                <div class="product-card-visual">
                    <span class="badge <?= $stock > 50 ? 'badge-in-stock' : ($stock > 0 ? 'badge-low' : 'badge-out-of-stock') ?>">
                        <?= $stock > 0 ? number_format($stock, 1) . ' kg Available' : 'Out of Stock' ?>
                    </span>
                    <span style="font-size:12px; color:var(--primary); font-weight:700;"><?= e($r['grade']) ?></span>
                </div>

                <div class="product-card-body">
                    <div>
                        <h3 style="color:var(--primary); font-size:20px; font-weight:800;"><?= e($r['name']) ?></h3>
                        <?php if (!empty($r['description'])): ?>
                            <p class="page-subtitle" style="font-size:13px; margin-top:6px;"><?= e($r['description']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div style="background:var(--surface-soft); border:1px solid var(--border); border-radius:12px; padding:12px; margin-bottom:12px;">
                            <div style="display:flex; justify-content:space-between; margin-bottom:6px; font-size:13.5px;">
                                <span>🚜 We Buy (Farmer):</span>
                                <strong style="color:var(--primary);"><?= money_fmt($r['price']) ?> / kg</strong>
                            </div>
                            <div style="display:flex; justify-content:space-between; font-size:14.5px;">
                                <span>🚚 Home Delivery Price:</span>
                                <strong style="color:var(--info);"><?= money_fmt($r['selling_price']) ?> / kg</strong>
                            </div>
                        </div>

                        <div style="display:flex; gap:8px;">
                            <?php if (current_user_role() === 'farmer'): ?>
                                <a href="<?= e(BASE_URL) ?>farmer/add_sale.php?type=<?= (int)$r['id'] ?>" class="btn btn-sm btn-block">Sell Harvest</a>
                            <?php endif; ?>
                            <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-sm btn-outline btn-block">Order Online</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
