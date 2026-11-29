<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('customer/orders.php');
}

require_csrf_or_redirect('customer/orders.php');

$uid = current_user_id();
$orderId = (int)($_POST['order_id'] ?? 0);

$chk = $conn->prepare("SELECT id FROM customer_orders WHERE id = ? AND customer_id = ? LIMIT 1");
$chk->bind_param('ii', $orderId, $uid);
$chk->execute();
if (!$chk->get_result()->fetch_assoc()) {
    $chk->close();
    set_flash('error', 'Order not found.');
    redirect('customer/orders.php');
}
$chk->close();

$stmt = $conn->prepare("
    SELECT i.paddy_type_id, i.quantity_kg, p.name, p.stock_kg, p.min_order_kg, p.is_active
    FROM customer_order_items i
    JOIN paddy_types p ON p.id = i.paddy_type_id
    WHERE i.order_id = ?
");
$stmt->bind_param('i', $orderId);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$added = 0;
foreach ($items as $it) {
    if ((int)$it['is_active'] !== 1 || (float)$it['stock_kg'] < (float)$it['min_order_kg']) {
        continue;
    }
    $pid = (int)$it['paddy_type_id'];
    $desired = (float)($_SESSION['cart'][$pid] ?? 0) + (float)$it['quantity_kg'];
    $qty = min($desired, (float)$it['stock_kg']);
    if ($qty >= (float)$it['min_order_kg']) {
        $_SESSION['cart'][$pid] = round($qty, 2);
        $added++;
    }
}

if ($added > 0) {
    set_flash('success', "Added {$added} item(s) from your previous order to your cart!");
    redirect('customer/cart.php');
} else {
    set_flash('warning', 'Items from that order are currently out of stock.');
    redirect('shop.php');
}
