<?php
require_once __DIR__ . '/../config/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('shop.php');
}

$fallback = trim($_POST['return_to'] ?? 'shop.php');
require_csrf_or_redirect($fallback);

if (current_user_role() === 'farmer' || current_user_role() === 'admin') {
    set_flash('warning', 'Please log in with a Customer account to purchase from the store.');
    redirect($fallback);
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$action = $_POST['action'] ?? '';
$paddyId = (int)($_POST['paddy_id'] ?? 0);

if ($action === 'clear') {
    $_SESSION['cart'] = [];
    set_flash('success', 'Your cart has been cleared.');
    redirect('customer/cart.php');
}

if ($action === 'remove' && $paddyId > 0) {
    unset($_SESSION['cart'][$paddyId]);
    set_flash('success', 'Item removed from cart.');
    redirect('customer/cart.php');
}

if (($action === 'add' || $action === 'update' || $action === 'buy_now') && $paddyId > 0) {
    $qty = (float)($_POST['qty'] ?? 0);

    $stmt = $conn->prepare("SELECT id, name, stock_kg, min_order_kg, is_active FROM paddy_types WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $paddyId);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$item || (int)$item['is_active'] !== 1) {
        set_flash('error', 'This variety is currently unavailable.');
        redirect($fallback);
    }

    $stock = (float)$item['stock_kg'];
    $minOrder = (float)$item['min_order_kg'];

    $newQty = ($action === 'add')
        ? ((float)($_SESSION['cart'][$paddyId] ?? 0) + $qty)
        : $qty;

    if ($newQty <= 0) {
        unset($_SESSION['cart'][$paddyId]);
        set_flash('success', $item['name'] . ' removed from cart.');
        redirect('customer/cart.php');
    }

    if ($newQty < $minOrder) {
        set_flash('error', "Minimum order quantity for {$item['name']} is {$minOrder} kg.");
        redirect($fallback);
    }

    if ($newQty > $stock) {
        if ($stock < $minOrder) {
            set_flash('error', "Insufficient stock for {$item['name']}.");
            redirect($fallback);
        }
        $newQty = $stock;
        $_SESSION['cart'][$paddyId] = $newQty;
        set_flash('warning', "Adjusted {$item['name']} quantity to maximum available stock ({$stock} kg).");
        redirect($action === 'buy_now' ? 'customer/checkout.php' : 'customer/cart.php');
    }

    $_SESSION['cart'][$paddyId] = round($newQty, 2);

    if ($action === 'buy_now') {
        if (current_user_role() === 'customer') {
            redirect('customer/checkout.php');
        }
        set_flash('info', 'Please sign in or register as a Customer to complete your order.');
        redirect('index.php?next=checkout#loginBox');
    }

    set_flash('success', "Added {$item['name']} ({$newQty} kg) to your cart.");
    redirect($action === 'update' ? 'customer/cart.php' : $fallback);
}

redirect('shop.php');
