<?php
require_once __DIR__ . '/../config/app.php';
require_role(['customer', 'admin']);

$orderId = (int)($_GET['id'] ?? 0);
$role = current_user_role();
$userId = current_user_id();

if ($role === 'admin') {
    $stmt = $conn->prepare("
        SELECT o.*, u.name AS customer_name, u.email AS customer_email
        FROM customer_orders o
        LEFT JOIN users u ON o.customer_id = u.user_id
        WHERE o.id = ? LIMIT 1
    ");
    $stmt->bind_param('i', $orderId);
} else {
    $stmt = $conn->prepare("
        SELECT o.*, u.name AS customer_name, u.email AS customer_email
        FROM customer_orders o
        LEFT JOIN users u ON o.customer_id = u.user_id
        WHERE o.id = ? AND o.customer_id = ? LIMIT 1
    ");
    $stmt->bind_param('ii', $orderId, $userId);
}

$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect($role === 'admin' ? 'admin/orders.php' : 'customer/orders.php');
}

$itemStmt = $conn->prepare("
    SELECT i.*, p.name AS paddy_name, p.grade
    FROM customer_order_items i
    LEFT JOIN paddy_types p ON i.paddy_type_id = p.id
    WHERE i.order_id = ?
");
$itemStmt->bind_param('i', $orderId);
$itemStmt->execute();
$items = $itemStmt->get_result();

$pageTitle = 'Order ' . $order['order_number'] . ' - RiceLink';
$activeNav = $role === 'admin' ? 'admin/orders' : 'customer/orders';
include __DIR__ . '/../includes/header.php';

$st = $order['order_status'];
$badgeCls = 'badge-pending';
if ($st === 'Confirmed') $badgeCls = 'badge-confirmed';
elseif ($st === 'Shipped') $badgeCls = 'badge-shipped';
elseif ($st === 'Delivered') $badgeCls = 'badge-delivered';
elseif ($st === 'Cancelled') $badgeCls = 'badge-cancelled';

$steps = [
    ['key' => 'Pending',   'icon' => '📝', 'label' => 'Order Placed'],
    ['key' => 'Confirmed', 'icon' => '📦', 'label' => 'Packed at Mill'],
    ['key' => 'Shipped',   'icon' => '🚚', 'label' => 'Out for Delivery'],
    ['key' => 'Delivered', 'icon' => '🏠', 'label' => 'Delivered Home'],
];
$stepIndex = ['Pending' => 0, 'Confirmed' => 1, 'Shipped' => 2, 'Delivered' => 3];
$curIdx = $stepIndex[$st] ?? -1;
?>

<div class="page-wrap" style="max-width:960px;">
    <div class="page-header no-print">
        <div>
            <h1>🧾 Order <?= e($order['order_number']) ?></h1>
            <p class="page-subtitle">Placed on <?= e(date('Y-m-d H:i', strtotime($order['created_at']))) ?></p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="<?= e(BASE_URL . ($role === 'admin' ? 'admin/orders.php' : 'customer/orders.php')) ?>" class="btn btn-outline">← Back</a>
            <button type="button" onclick="window.print()" class="btn btn-info"><i class="fa-solid fa-print"></i> Print / Save PDF</button>
            <?php if ($role === 'customer' && $st === 'Pending'): ?>
                <form action="<?= e(BASE_URL) ?>customer/cancel_order.php" method="POST" onsubmit="return confirm('Cancel this order and restore warehouse stock?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
                    <button type="submit" class="btn btn-danger"><i class="fa-solid fa-xmark"></i> Cancel Order</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($st !== 'Cancelled'): ?>
        <div class="card no-print">
            <h3 class="card-title"><i class="fa-solid fa-truck-fast"></i> Live Home Delivery Progress</h3>
            <div class="order-stepper">
                <?php foreach ($steps as $idx => $s):
                    $cls = $idx < $curIdx ? 'done' : ($idx === $curIdx ? 'current' : '');
                ?>
                    <div class="step-item <?= $cls ?>">
                        <div class="step-icon"><?= $s['icon'] ?></div>
                        <div class="step-label"><?= e($s['label']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-error">This order was cancelled and stock has been returned to the warehouse.</div>
    <?php endif; ?>

    <div class="card">
        <div style="display:flex; justify-content:space-between; flex-wrap:wrap; gap:16px; border-bottom:1px solid var(--border); padding-bottom:16px; margin-bottom:18px;">
            <div>
                <h2 style="color:var(--primary);">🌾 RiceLink Customer Invoice</h2>
                <p class="page-subtitle">RiceLink Central Mill &amp; Home Delivery, Kurunegala</p>
            </div>
            <div style="text-align:right;">
                <div><strong>Order No:</strong> <?= e($order['order_number']) ?></div>
                <div><strong>Status:</strong> <span class="badge <?= $badgeCls ?>"><?= e($st) ?></span></div>
                <div style="margin-top:4px;"><strong>Payment:</strong> <?= e($order['payment_method']) ?> (<?= e($order['payment_status']) ?>)</div>
            </div>
        </div>

        <div class="grid-2" style="margin-bottom:20px;">
            <div>
                <h4 style="color:var(--primary); margin-bottom:6px;">Recipient Details</h4>
                <p><strong>Name:</strong> <?= e($order['recipient_name'] ?: $order['customer_name']) ?></p>
                <p><strong>Account Email:</strong> <?= e($order['customer_email']) ?></p>
                <p><strong>Phone:</strong> <?= e($order['phone']) ?></p>
            </div>
            <div>
                <h4 style="color:var(--primary); margin-bottom:6px;">Delivery Details</h4>
                <p><strong>Method:</strong> <?= e($order['delivery_method']) ?> (<?= e($order['district'] ?: 'Kurunegala') ?>)</p>
                <p><strong>Address:</strong> <?= e($order['delivery_address']) ?></p>
                <p><strong>Time Slot:</strong> <?= e($order['delivery_slot'] ?: 'Standard Hours') ?></p>
                <?php if (!empty($order['notes'])): ?>
                    <p><strong>Instructions:</strong> <?= e($order['notes']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Variety</th>
                        <th>Grade</th>
                        <th>Qty (kg)</th>
                        <th>Unit Price</th>
                        <th>Line Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($it = $items->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= e($it['paddy_name'] ?? 'Paddy Variety') ?></strong></td>
                            <td><?= e($it['grade'] ?? '-') ?></td>
                            <td><?= number_format((float)$it['quantity_kg'], 1) ?> kg</td>
                            <td><?= money_fmt($it['unit_price']) ?></td>
                            <td><strong><?= money_fmt($it['line_total']) ?></strong></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>

        <div style="max-width:340px; margin-left:auto; margin-top:20px; display:flex; flex-direction:column; gap:8px;">
            <div style="display:flex; justify-content:space-between;">
                <span>Total Weight:</span>
                <strong><?= number_format((float)$order['total_kg'], 1) ?> kg</strong>
            </div>
            <div style="display:flex; justify-content:space-between;">
                <span>Subtotal:</span>
                <strong><?= money_fmt($order['subtotal']) ?></strong>
            </div>
            <div style="display:flex; justify-content:space-between;">
                <span>Delivery Fee:</span>
                <strong><?= money_fmt($order['delivery_fee']) ?></strong>
            </div>
            <?php if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
                <div style="display:flex; justify-content:space-between; color:var(--success);">
                    <span>Promo Discount (<?= e($order['promo_code'] ?: 'PROMO') ?>):</span>
                    <strong>- <?= money_fmt($order['discount_amount']) ?></strong>
                </div>
            <?php endif; ?>
            <hr style="border:none; border-top:1px solid var(--border);">
            <div style="display:flex; justify-content:space-between; font-size:19px; color:var(--primary);">
                <strong>Total Amount:</strong>
                <strong><?= money_fmt($order['total_amount']) ?></strong>
            </div>
        </div>
    </div>
</div>

<?php
$itemStmt->close();
include __DIR__ . '/../includes/footer.php';
?>
