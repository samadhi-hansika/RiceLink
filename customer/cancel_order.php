<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('customer/orders.php');
}

require_csrf_or_redirect('customer/orders.php');

$customerId = current_user_id();
$orderId = (int)($_POST['order_id'] ?? 0);

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("SELECT id, order_number, order_status FROM customer_orders WHERE id = ? AND customer_id = ? FOR UPDATE");
    $stmt->bind_param('ii', $orderId, $customerId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Order not found.');
    }
    if ($order['order_status'] !== 'Pending') {
        throw new RuntimeException('Only pending orders can be cancelled.');
    }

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
                "Cancelled Order {$order['order_number']} (Customer)",
                $customerId
            );
        }
    }
    $lockPaddy->close();
    $updStock->close();

    $updOrd = $conn->prepare("UPDATE customer_orders SET order_status = 'Cancelled' WHERE id = ?");
    $updOrd->bind_param('i', $orderId);
    $updOrd->execute();
    $updOrd->close();

    $conn->commit();
    set_flash('success', "Order {$order['order_number']} cancelled and stock restored to warehouse.");
} catch (Throwable $e) {
    $conn->rollback();
    set_flash('error', $e->getMessage());
}

redirect('customer/order_view.php?id=' . $orderId);
