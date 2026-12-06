<?php
$role = current_user_role();
$currentPath = $_SERVER['SCRIPT_NAME'] ?? '';
$activeNav = $activeNav ?? '';
$cartQtyCount = cart_count();
$wishCount = wishlist_count($conn);
$headerQuery = trim($_GET['q'] ?? '');

function nav_active(string $key, string $activeNav, string $currentPath): string
{
    if ($activeNav !== '') {
        return $activeNav === $key ? 'active' : '';
    }
    return stripos($currentPath, $key) !== false ? 'active' : '';
}
?>
<?php if ($role !== 'admin' && $role !== 'farmer'): ?>
<div class="top-utility-strip no-print">
    <div class="top-utility-inner">
        <span>🚚 Islandwide Doorstep Rice Delivery &bull; 💵 Cash on Delivery &bull; 🌾 100% Farmer-Direct</span>
        <div class="top-utility-links">
            <a href="<?= e(BASE_URL) ?>paddy_types.php">Live Market Rates</a>
            <?php if ($role === 'customer'): ?>
                <a href="<?= e(BASE_URL) ?>customer/orders.php">Track My Orders</a>
                <a href="<?= e(BASE_URL) ?>profile.php">Account Settings</a>
            <?php else: ?>
                <a href="<?= e(BASE_URL) ?>index.php#loginBox">Sell Paddy (Farmer Portal)</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<nav class="navbar">
    <a class="logo" href="<?= e(BASE_URL) ?><?= $role === 'customer' ? 'shop.php' : 'index.php' ?>">
        <span>🌾 RiceLink</span>
        <?php if ($role === 'admin'): ?>
            <span class="logo-badge">Admin</span>
        <?php elseif ($role === 'farmer'): ?>
            <span class="logo-badge">Farmer</span>
        <?php elseif ($role === 'customer'): ?>
            <span class="logo-badge">Mall</span>
        <?php endif; ?>
    </a>

    <?php if ($role !== 'admin' && $role !== 'farmer'): ?>
        <form class="ecom-search" action="<?= e(BASE_URL) ?>shop.php" method="GET">
            <input type="text" name="q" value="<?= e($headerQuery) ?>" placeholder="Search in RiceLink (e.g. Samba, Nadu, Red Kekulu, Keeri Samba)...">
            <button type="submit" aria-label="Search"><i class="fa-solid fa-magnifying-glass"></i></button>
        </form>
    <?php endif; ?>

    <button type="button" class="nav-toggle" onclick="toggleNavbar()" aria-label="Menu" aria-expanded="false" aria-controls="mainNavLinks">
        <i class="fa-solid fa-bars"></i> Menu
    </button>

    <div class="nav-links" id="mainNavLinks">
        <?php if ($role === 'admin'): ?>
            <a href="<?= e(BASE_URL) ?>admin/dashboard.php" class="<?= nav_active('admin/dashboard', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-chart-line"></i> Dashboard
            </a>
            <a href="<?= e(BASE_URL) ?>admin/orders.php" class="<?= nav_active('admin/orders', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-bag-shopping"></i> Orders
            </a>
            <a href="<?= e(BASE_URL) ?>admin/price_update.php" class="<?= nav_active('price_update', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-boxes-stacked"></i> Prices, Stock &amp; Promos
            </a>
            <a href="<?= e(BASE_URL) ?>admin/farmers.php" class="<?= nav_active('admin/farmers', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-tractor"></i> Farmers
            </a>
            <a href="<?= e(BASE_URL) ?>admin/customers.php" class="<?= nav_active('admin/customers', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-users"></i> Customers
            </a>
            <a href="<?= e(BASE_URL) ?>shop.php" class="<?= nav_active('shop', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-store"></i> Storefront
            </a>
            <a href="<?= e(BASE_URL) ?>auth/logout.php" class="nav-logout">
                <i class="fa-solid fa-right-from-bracket"></i> Logout
            </a>

        <?php elseif ($role === 'farmer'): ?>
            <a href="<?= e(BASE_URL) ?>farmer/dashboard.php" class="<?= nav_active('farmer/dashboard', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-chart-line"></i> Dashboard
            </a>
            <a href="<?= e(BASE_URL) ?>farmer/add_sale.php" class="<?= nav_active('add_sale', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-plus-circle"></i> Sell Harvest
            </a>
            <a href="<?= e(BASE_URL) ?>farmer/my_sales.php" class="<?= nav_active('my_sales', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-file-invoice"></i> My Supplies
            </a>
            <a href="<?= e(BASE_URL) ?>paddy_types.php" class="<?= nav_active('paddy_types', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-seedling"></i> Market Rates
            </a>
            <a href="<?= e(BASE_URL) ?>profile.php" class="<?= nav_active('profile', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-user-gear"></i> Profile
            </a>
            <a href="<?= e(BASE_URL) ?>auth/logout.php" class="nav-logout">
                <i class="fa-solid fa-right-from-bracket"></i> Logout
            </a>

        <?php elseif ($role === 'customer'): ?>
            <a href="<?= e(BASE_URL) ?>shop.php" class="<?= nav_active('shop', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-store"></i> Store
            </a>
            <a href="<?= e(BASE_URL) ?>customer/dashboard.php" class="<?= nav_active('customer/dashboard', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-user"></i> <?= e(explode(' ', $_SESSION['name'] ?? 'Account')[0]) ?>
            </a>
            <a href="<?= e(BASE_URL) ?>customer/orders.php" class="<?= nav_active('customer/orders', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-box"></i> Orders
            </a>
            <a href="<?= e(BASE_URL) ?>customer/wishlist.php" class="<?= nav_active('wishlist', $activeNav, $currentPath) ?>">
                <i class="fa-regular fa-heart"></i> Wishlist
                <?php if ($wishCount > 0): ?><span class="cart-pill"><?= $wishCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(BASE_URL) ?>customer/cart.php" class="<?= nav_active('cart', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-cart-shopping"></i> Cart
                <?php if ($cartQtyCount > 0): ?><span class="cart-pill"><?= $cartQtyCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(BASE_URL) ?>auth/logout.php" class="nav-logout" title="Logout" aria-label="Logout">
                <i class="fa-solid fa-right-from-bracket"></i> <span class="nav-mobile-label">Logout</span>
            </a>

        <?php else: ?>
            <a href="<?= e(BASE_URL) ?>index.php" class="<?= nav_active('home', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-home"></i> Home
            </a>
            <a href="<?= e(BASE_URL) ?>shop.php" class="<?= nav_active('shop', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-store"></i> Shop
            </a>
            <a href="<?= e(BASE_URL) ?>customer/cart.php" class="<?= nav_active('cart', $activeNav, $currentPath) ?>">
                <i class="fa-solid fa-cart-shopping"></i> Cart
                <?php if ($cartQtyCount > 0): ?><span class="cart-pill"><?= $cartQtyCount ?></span><?php endif; ?>
            </a>
            <a href="<?= e(BASE_URL) ?>index.php#loginBox">
                <i class="fa-solid fa-right-to-bracket"></i> Sign In / Register
            </a>
        <?php endif; ?>
    </div>
</nav>

<?php if ($role !== 'admin' && $role !== 'farmer'): ?>
<div class="cat-bar no-print">
    <div class="cat-bar-inner">
        <a href="<?= e(BASE_URL) ?>shop.php"><i class="fa-solid fa-border-all"></i> All Varieties</a>
        <a href="<?= e(BASE_URL) ?>shop.php?cat=Samba">Samba</a>
        <a href="<?= e(BASE_URL) ?>shop.php?cat=Nadu">Nadu</a>
        <a href="<?= e(BASE_URL) ?>shop.php?cat=Kekulu">Kekulu (White &amp; Red)</a>
        <a href="<?= e(BASE_URL) ?>shop.php?cat=Keeri+Samba">Keeri Samba</a>
        <a href="<?= e(BASE_URL) ?>shop.php?in_stock=1">✓ In Stock Ready to Ship</a>
        <a href="<?= e(BASE_URL) ?>paddy_types.php">📊 Live Farmer &amp; Market Rates</a>
    </div>
</div>
<?php endif; ?>

<?php
$flash = get_flash();
if ($flash):
    $cls = 'alert-info';
    if ($flash['type'] === 'success') $cls = 'alert-success';
    elseif ($flash['type'] === 'error') $cls = 'alert-error';
    elseif ($flash['type'] === 'warning') $cls = 'alert-warning';
?>
<div class="page-wrap" style="margin-top:20px;margin-bottom:0;flex:0;">
    <div class="alert <?= $cls ?>">
        <span><?= e($flash['message']) ?></span>
        <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:inherit;">&times;</button>
    </div>
</div>
<?php endif; ?>
