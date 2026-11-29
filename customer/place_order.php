<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('customer/checkout.php');
}

require_csrf_or_redirect('customer/checkout.php');

$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    set_flash('error', 'Your cart is empty.');
    redirect('shop.php');
}

$customerId = current_user_id();
$recipientName = trim($_POST['recipient_name'] ?? ($_SESSION['name'] ?? 'Customer'));
$phone = trim($_POST['phone'] ?? '');
$district = trim($_POST['district'] ?? 'Colombo');
$address = trim($_POST['delivery_address'] ?? '');
$deliverySlot = trim($_POST['delivery_slot'] ?? 'Morning (8:00 AM - 12:00 PM)');
$deliveryMethod = $_POST['delivery_method'] ?? 'Delivery';
$paymentMethod = $_POST['payment_method'] ?? 'Cash on Delivery';
$promoInput = trim($_POST['promo_code'] ?? '');
$notes = trim($_POST['notes'] ?? '');

if (!in_array($deliveryMethod, ['Delivery', 'Pickup'], true)) {
    $deliveryMethod = 'Delivery';
}
if (!in_array($paymentMethod, ['Cash on Delivery', 'Bank Transfer', 'Card'], true)) {
    $paymentMethod = 'Cash on Delivery';
}

if ($recipientName === '' || $phone === '' || $address === '') {
    set_flash('error', 'Recipient name, phone number, and delivery address are required.');
    redirect('customer/checkout.php');
}

$paymentStatus = ($paymentMethod === 'Card') ? 'Paid' : 'Unpaid';

$conn->begin_transaction();

try {
    $verifiedItems = [];
    $subtotal = 0.0;
    $totalKg = 0.0;

    $lockStmt = $conn->prepare("SELECT id, name, selling_price, stock_kg, min_order_kg, is_active FROM paddy_types WHERE id = ? FOR UPDATE");

    foreach ($cart as $pid => $qty) {
        $pid = (int)$pid;
        $qty = round((float)$qty, 2);
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }

        $lockStmt->bind_param('i', $pid);
        $lockStmt->execute();
        $p = $lockStmt->get_result()->fetch_assoc();

        if (!$p || (int)$p['is_active'] !== 1) {
            throw new RuntimeException('One of the selected items is no longer available.');
        }

        $stock = (float)$p['stock_kg'];
        $minOrder = (float)$p['min_order_kg'];
        if ($qty < $minOrder) {
            throw new RuntimeException("Minimum order for {$p['name']} is {$minOrder} kg.");
        }
        if ($stock < $qty) {
            throw new RuntimeException("Insufficient stock for {$p['name']}. Only {$stock} kg remaining.");
        }

        $unitPrice = (float)$p['selling_price'];
        $lineTotal = round($unitPrice * $qty, 2);
        $subtotal += $lineTotal;
        $totalKg += $qty;

        $verifiedItems[] = [
            'id' => $pid,
            'name' => $p['name'],
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'line_total' => $lineTotal,
            'new_stock' => round($stock - $qty, 2),
        ];
    }
    $lockStmt->close();

    if (empty($verifiedItems)) {
        throw new RuntimeException('No valid items found in cart.');
    }

    $deliveryFee = delivery_fee_for($subtotal, $deliveryMethod, $district);
    $promo = promo_discount_for($conn, $promoInput, $subtotal, $deliveryFee);
    $promoCode = $promo['valid'] ? $promo['code'] : null;
    $discountAmount = $promo['valid'] ? (float)$promo['discount'] : 0.00;
    $totalAmount = max(0.00, round($subtotal + $deliveryFee - $discountAmount, 2));
    $orderNumber = 'RLO-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

    $ordStmt = $conn->prepare("
        INSERT INTO customer_orders
        (order_number, customer_id, total_kg, subtotal, promo_code, discount_amount, delivery_fee, total_amount, delivery_method, payment_method, payment_status, order_status, recipient_name, phone, district, delivery_address, delivery_slot, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?, ?, ?, ?, ?)
    ");
    $ordStmt->bind_param(
        'sidddsdddssssssss',
        $orderNumber,
        $customerId,
        $totalKg,
        $subtotal,
        $promoCode,
        $discountAmount,
        $deliveryFee,
        $totalAmount,
        $deliveryMethod,
        $paymentMethod,
        $paymentStatus,
        $recipientName,
        $phone,
        $district,
        $address,
        $deliverySlot,
        $notes
    );
    if (!$ordStmt->execute()) {
        throw new RuntimeException('Failed to create order.');
    }
    $orderId = (int)$ordStmt->insert_id;
    $ordStmt->close();

    $itemStmt = $conn->prepare("
        INSERT INTO customer_order_items (order_id, paddy_type_id, quantity_kg, unit_price, line_total)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stockStmt = $conn->prepare("UPDATE paddy_types SET stock_kg = ? WHERE id = ?");

    foreach ($verifiedItems as $item) {
        $itemStmt->bind_param('iiddd', $orderId, $item['id'], $item['qty'], $item['unit_price'], $item['line_total']);
        $itemStmt->execute();

        $stockStmt->bind_param('di', $item['new_stock'], $item['id']);
        $stockStmt->execute();

        $negQty = -$item['qty'];
        log_stock_movement(
            $conn,
            $item['id'],
            'SALE_OUT',
            $negQty,
            $item['new_stock'],
            'customer_order',
            $orderId,
            "Customer Order {$orderNumber}",
            $customerId
        );
    }
    $itemStmt->close();
    $stockStmt->close();

    $conn->commit();
    $_SESSION['cart'] = [];

    set_flash('success', "Order {$orderNumber} confirmed! Your rice will be prepared for {$deliveryMethod}.");
    redirect('customer/order_view.php?id=' . $orderId);
} catch (Throwable $e) {
    $conn->rollback();
    set_flash('error', $e->getMessage());
    redirect('customer/cart.php');
}
