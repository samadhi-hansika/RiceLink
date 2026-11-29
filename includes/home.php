<?php
require_once __DIR__ . '/../config/app.php';

$statsRes = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM paddy_types WHERE is_active = 1) AS variety_count,
        (SELECT COALESCE(SUM(stock_kg), 0) FROM paddy_types WHERE is_active = 1) AS total_stock,
        (SELECT COUNT(*) FROM users WHERE role = 'farmer') AS farmer_count
");
$homeStats = $statsRes ? $statsRes->fetch_assoc() : ['variety_count' => 0, 'total_stock' => 0, 'farmer_count' => 0];

$previewVarieties = $conn->query("SELECT id, name, grade, category, badge_text, description, image_path, price, selling_price, mrp_price, stock_kg FROM paddy_types WHERE is_active = 1 ORDER BY id ASC LIMIT 4");
$adminExists = has_admin_account($conn);

$pageTitle = 'RiceLink | Fresh Paddy Buying & Home Rice Delivery';
$activeNav = 'home';
include __DIR__ . '/header.php';
?>

<section class="hero" style="background-image: url('<?= e(BASE_URL) ?>assets/homeimage.jpg');">
    <div class="hero-inner">
        <div class="hero-left">
            <div class="hero-tag">🌾 Direct Farm Harvest &bull; Islandwide Home Delivery</div>
            <h1>Fresh Sri Lankan Paddy &amp; Rice Delivered Straight to Your Doorstep</h1>
            <p>
                ගොවීන්ගෙන් සාධාරණ මිලට ලබා ගන්නා නැවුම් වී සහ සහල් අතරමැදියන් නොමැතිව කෙලින්ම ඔබේ නිවසටම ගෙන්වා ගන්න.
                Farmers sell harvest at daily rates, and customers shop online with fast doorstep delivery.
            </p>

            <div class="hero-actions">
                <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-lg btn-gold">
                    <i class="fa-solid fa-store"></i> Shop Rice &amp; Paddy
                </a>
                <a href="<?= e(BASE_URL) ?>paddy_types.php" class="btn btn-lg btn-outline">
                    <i class="fa-solid fa-seedling"></i> Live Market Rates
                </a>
                <?php if (!is_logged_in()): ?>
                    <button type="button" class="btn btn-lg" onclick="openRegister('farmer')">
                        <i class="fa-solid fa-tractor"></i> Sell Harvest (Farmer)
                    </button>
                <?php endif; ?>
            </div>

            <div class="hero-stats">
                <div class="hero-stat">
                    <strong><?= (int)$homeStats['variety_count'] ?>+</strong>
                    <span>Rice Varieties</span>
                </div>
                <div class="hero-stat">
                    <strong><?= number_format((float)$homeStats['total_stock'], 0) ?> kg</strong>
                    <span>Ready Mill Stock</span>
                </div>
                <div class="hero-stat">
                    <strong>1–2 Days</strong>
                    <span>Home Delivery</span>
                </div>
            </div>
        </div>

        <div class="auth-card" id="loginBox">
            <?php if (is_logged_in()): ?>
                <h2>Welcome back, <?= e($_SESSION['name'] ?? 'User') ?>!</h2>
                <p class="page-subtitle" style="margin-bottom:18px;">
                    Signed in as <strong><?= e(ucfirst(current_user_role() ?? '')) ?></strong>.
                </p>
                <?php
                $role = current_user_role();
                $dashUrl = 'index.php';
                if ($role === 'admin') $dashUrl = 'admin/dashboard.php';
                elseif ($role === 'farmer') $dashUrl = 'farmer/dashboard.php';
                elseif ($role === 'customer') $dashUrl = 'customer/dashboard.php';
                ?>
                <a href="<?= e(BASE_URL . $dashUrl) ?>" class="btn btn-lg btn-block" style="margin-bottom:10px;">
                    <i class="fa-solid fa-gauge-high"></i> Open My Dashboard
                </a>
                <?php if ($role === 'customer'): ?>
                    <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-lg btn-gold btn-block" style="margin-bottom:10px;">
                        <i class="fa-solid fa-store"></i> Shop RiceLink Mall
                    </a>
                <?php elseif ($role === 'farmer'): ?>
                    <a href="<?= e(BASE_URL) ?>farmer/add_sale.php" class="btn btn-lg btn-gold btn-block" style="margin-bottom:10px;">
                        <i class="fa-solid fa-plus"></i> Submit Harvest Sale
                    </a>
                <?php endif; ?>
                <a href="<?= e(BASE_URL) ?>auth/logout.php" class="btn btn-secondary btn-block">
                    <i class="fa-solid fa-right-from-bracket"></i> Logout
                </a>
            <?php else: ?>
                <h2>Sign In / ඇතුල් වන්න</h2>
                <p class="page-subtitle" style="margin-bottom:18px;">
                    Sign in to manage harvest sales, track home deliveries, or administer the store.
                </p>

                <form action="<?= e(BASE_URL) ?>auth/login.php" method="POST">
                    <?= csrf_field() ?>
                    <?php if (isset($_GET['next']) && $_GET['next'] === 'checkout'): ?>
                        <input type="hidden" name="redirect_to" value="checkout">
                    <?php endif; ?>

                    <div class="form-group">
                        <label>Email / ඊමේල්</label>
                        <input type="email" name="email" placeholder="you@example.com" required>
                    </div>

                    <div class="form-group">
                        <label>Password / මුරපදය</label>
                        <input type="password" name="password" placeholder="Enter your password" required>
                    </div>

                    <button type="submit" class="btn btn-lg btn-block">
                        <i class="fa-solid fa-right-to-bracket"></i> Login / ඇතුල් වන්න
                    </button>
                </form>

                <div style="margin-top:16px; text-align:center; font-size:13.5px;">
                    New to RiceLink? / ගිණුමක් නැද්ද?<br>
                    <a href="javascript:void(0)" onclick="openRegister('customer')" style="font-weight:700;">Register as Customer</a>
                    &nbsp;&bull;&nbsp;
                    <a href="javascript:void(0)" onclick="openRegister('farmer')" style="font-weight:700;">Register as Farmer</a>
                </div>

                <?php if (!$adminExists): ?>
                    <div style="margin-top:14px; padding:12px; background:var(--warning-bg); border:1px solid #ffe58f; border-radius:10px; font-size:12.5px; text-align:center;">
                        No administrator account is configured yet.
                        <a href="<?= e(BASE_URL) ?>setup_admin.php" style="font-weight:700;">Create First Admin Account &rarr;</a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="section-band" id="how-it-works">
    <div class="section-inner">
        <div class="section-head">
            <h2>How RiceLink Works / ක්‍රියාත්මක වන ආකාරය</h2>
            <p>From local paddy fields straight to your family dining table — transparent pricing and real-time stock.</p>
        </div>

        <div class="feature-grid">
            <div class="feature-card">
                <div class="feature-icon"><i class="fa-solid fa-tractor"></i></div>
                <h3>1. Farmers Sell Harvest</h3>
                <p class="page-subtitle">ගොවීන් තම වී අස්වැන්න දෛනික සාධාරණ මිලට RiceLink වෙත අලෙවි කරයි.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                <h3>2. Quality Check &amp; Milling</h3>
                <p class="page-subtitle">ගුණාත්මකභාවය පරීක්ෂා කර ගෙවීම් සිදු කළ විගස ගබඩා තොගය (Stock) යාවත්කාලීන වේ.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fa-solid fa-bag-shopping"></i></div>
                <h3>3. Shop Like a Marketplace</h3>
                <p class="page-subtitle">පාරිභෝගිකයන්ට වර්ග, මිල, සහ reviews බලා 5kg, 10kg, 25kg ලෙස ඇණවුම් කළ හැක.</p>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fa-solid fa-truck-fast"></i></div>
                <h3>4. Doorstep Home Delivery</h3>
                <p class="page-subtitle">ඔබේ දිස්ත්‍රික්කය හා වේලාව තෝරා Cash on Delivery මගින් නිවසටම ගෙන්වා ගන්න.</p>
            </div>
        </div>
    </div>
</section>

<section class="section-band alt">
    <div class="section-inner">
        <div class="section-head">
            <h2>Featured Rice &amp; Paddy Varieties</h2>
            <p>Live warehouse stock and market rates updated directly from RiceLink operations.</p>
        </div>

        <div class="product-grid">
            <?php while ($v = $previewVarieties->fetch_assoc()):
                $stock = (float)$v['stock_kg'];
            ?>
                <div class="product-card">
                    <?php if (!empty($v['image_path'])): ?>
                        <img class="rice-product-image" src="<?= e(BASE_URL . $v['image_path']) ?>" alt="<?= e($v['name']) ?>" loading="lazy">
                    <?php endif; ?>
                    <div class="product-card-visual">
                        <span class="badge <?= $stock > 0 ? 'badge-in-stock' : 'badge-out-of-stock' ?>">
                            <?= $stock > 0 ? number_format($stock, 0) . ' kg Ready' : 'Out of Stock' ?>
                        </span>
                        <span style="font-size:12px; font-weight:700; color:var(--primary);"><?= e($v['grade']) ?></span>
                    </div>
                    <div class="product-card-body">
                        <div>
                            <a href="<?= e(BASE_URL) ?>product.php?id=<?= (int)$v['id'] ?>" style="text-decoration:none;">
                                <h3 style="color:var(--primary); font-size:19px; font-weight:800;"><?= e($v['name']) ?></h3>
                            </a>
                            <p class="page-subtitle" style="font-size:13px; margin-top:4px;"><?= e($v['description'] ?: 'Quality Sri Lankan harvest.') ?></p>
                        </div>
                        <div>
                            <div style="border-top:1px solid var(--border); padding-top:12px; margin-bottom:12px;">
                                <div style="display:flex; justify-content:space-between; font-size:13.5px; margin-bottom:4px;">
                                    <span>Farmer Buying Rate:</span>
                                    <strong><?= money_fmt($v['price']) ?>/kg</strong>
                                </div>
                                <div style="display:flex; justify-content:space-between; font-size:15.5px; color:var(--primary);">
                                    <span>Selling Price:</span>
                                    <strong><?= money_fmt($v['selling_price']) ?>/kg</strong>
                                </div>
                            </div>
                            <a href="<?= e(BASE_URL) ?>product.php?id=<?= (int)$v['id'] ?>" class="btn btn-sm btn-block">View Product</a>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    </div>
</section>

<section class="section-band" id="contact">
    <div class="section-inner">
        <div class="section-head">
            <h2>Contact RiceLink Support</h2>
            <p>Questions about harvest collection or doorstep rice delivery? Reach us Monday – Saturday, 8:00 AM – 6:00 PM.</p>
        </div>
        <div class="feature-grid">
            <div class="feature-card">
                <h3>📞 Hotline</h3>
                <p class="page-subtitle">+94 77 123 4567</p>
            </div>
            <div class="feature-card">
                <h3>📧 Email</h3>
                <p class="page-subtitle">support@ricelink.lk</p>
            </div>
            <div class="feature-card">
                <h3>📍 Central Mill &amp; Dispatch</h3>
                <p class="page-subtitle">No. 120, Mill Road, Kurunegala</p>
            </div>
        </div>
    </div>
</section>

<!-- REGISTER MODAL -->
<div class="modal" id="registerModal">
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="closeRegister()">&times;</button>
        <h2 style="color:var(--primary); margin-bottom:4px;">Create Account / ලියාපදිංචි වන්න</h2>
        <p class="page-subtitle" style="margin-bottom:18px;">Register as a Customer for home delivery or as a Farmer to sell paddy.</p>

        <form action="<?= e(BASE_URL) ?>auth/register.php" method="POST">
            <?= csrf_field() ?>

            <div class="form-group">
                <label>Account Type / ගිණුම් වර්ගය</label>
                <select name="role" id="registerRole" required>
                    <option value="customer">🛒 Customer (Order Rice Home Delivery / නිවසටම ගෙන්වා ගැනීමට)</option>
                    <option value="farmer">🌾 Farmer (Sell Paddy Harvest / වී විකිණීමට)</option>
                </select>
            </div>

            <div class="form-group">
                <label>Full Name / සම්පූර්ණ නම</label>
                <input type="text" name="name" placeholder="Full Name" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Email / ඊමේල්</label>
                    <input type="email" name="email" placeholder="you@example.com" required>
                </div>
                <div class="form-group">
                    <label>Phone / දුරකථනය</label>
                    <input type="tel" name="phone" placeholder="077 123 4567" required>
                </div>
            </div>

            <div class="form-group">
                <label>Home / Farm Address / ලිපිනය</label>
                <input type="text" name="address" placeholder="House No, Street, City" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Password (min 6 chars)</label>
                    <input type="password" name="password" minlength="6" required>
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password" minlength="6" required>
                </div>
            </div>

            <button type="submit" class="btn btn-lg btn-block">Create Account / ගිණුම සාදන්න</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
