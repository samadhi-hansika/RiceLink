<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/orders.php');
}

require_csrf_or_redirect('admin/orders.php');

$orderId = (int)($_POST['order_id'] ?? 0);
$newStatus = $_POST['order_status'] ?? '';
$newPayment = $_POST['payment_status'] ?? 'Unpaid';
$adminId = current_user_id();

$allowedStatuses = ['Pending', 'Confirmed', 'Shipped', 'Delivered', 'Cancelled'];
$allowedPay = ['Unpaid', 'Paid'];

if ($orderId <= 0 || !in_array($newStatus, $allowedStatuses, true) || !in_array($newPayment, $allowedPay, true)) {
    set_flash('error', 'Invalid order update request.');
    redirect('admin/orders.php');
}

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("SELECT id, order_number, order_status FROM customer_orders WHERE id = ? FOR UPDATE");
    $stmt->bind_param('i', $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Order not found.');
    }

    if ($order['order_status'] === 'Cancelled') {
        throw new RuntimeException('Cancelled orders cannot be reopened.');
    }

    // Restore stock when transitioning to Cancelled
    if ($newStatus === 'Cancelled') {
        $itemsStmt = $conn->prepare("SELECT paddy_type_id, quantity_kg FROM customer_order_items WHERE order_id = ?");
        $itemsStmt->bind_param('i', $orderId);
        $itemsStmt->execute();
        $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $itemsStmt->close();

        $lockPaddy = $conn->prepare("SELECT stock_kg FROM paddy_types WHERE id = ? FOR UPDATE");
        $updStock = $conn->prepare("UPDATE paddy_types SET stock_kg = ? WHERE id = ?");

        foreach ($items as $it) {
            $pid = (int)$it['paddy_type_id'];
            $qty = (float)$it['quantity_kg'];
            $lockPaddy->bind_param('i', $pid);
            $lockPaddy->execute();
            $pRow = $lockPaddy->get_result()->fetch_assoc();
            if ($pRow) {
                $newStock = round((float)$pRow['stock_kg'] + $qty, 2);
                $updStock->bind_param('di', $newStock, $pid);
                $updStock->execute();

                log_stock_movement(
                    $conn,
                    $pid,
                    'ORDER_CANCEL_RETURN',
                    $qty,
                    $newStock,
                    'customer_order',
                    $orderId,
                    "Cancelled Order {$order['order_number']} (Admin)",
                    $adminId
                );
            }
        }
        $lockPaddy->close();
        $updStock->close();
    }

    // Auto-mark Paid if Delivered
    if ($newStatus === 'Delivered' && $newPayment === 'Unpaid') {
        $newPayment = 'Paid';
    }

    $upd = $conn->prepare("UPDATE customer_orders SET order_status = ?, payment_status = ? WHERE id = ?");
    $upd->bind_param('ssi', $newStatus, $newPayment, $orderId);
    $upd->execute();
    $upd->close();

    $conn->commit();
    set_flash('success', "Order {$order['order_number']} updated to {$newStatus} ({$newPayment}).");
} catch (Throwable $e) {
    $conn->rollback();
    set_flash('error', $e->getMessage());
}

redirect('admin/orders.php');
