<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

$customerId = current_user_id();
$statusFilter = $_GET['status'] ?? 'All';
$allowed = ['All', 'Pending', 'Confirmed', 'Shipped', 'Delivered', 'Cancelled'];
if (!in_array($statusFilter, $allowed, true)) {
    $statusFilter = 'All';
}

if ($statusFilter === 'All') {
    $stmt = $conn->prepare("SELECT * FROM customer_orders WHERE customer_id = ? ORDER BY id DESC");
    $stmt->bind_param('i', $customerId);
} else {
    $stmt = $conn->prepare("SELECT * FROM customer_orders WHERE customer_id = ? AND order_status = ? ORDER BY id DESC");
    $stmt->bind_param('is', $customerId, $statusFilter);
}
$stmt->execute();
$ordersList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Preload line items for all fetched orders
$itemsByOrder = [];
if (!empty($ordersList)) {
    $orderIds = array_map(fn($o) => (int)$o['id'], $ordersList);
    $ph = implode(',', array_fill(0, count($orderIds), '?'));
    $tp = str_repeat('i', count($orderIds));
    $itStmt = $conn->prepare("
        SELECT i.*, p.name AS paddy_name, p.grade
        FROM customer_order_items i
        LEFT JOIN paddy_types p ON p.id = i.paddy_type_id
        WHERE i.order_id IN ({$ph})
    ");
    $itStmt->bind_param($tp, ...$orderIds);
    $itStmt->execute();
    $itRes = $itStmt->get_result();
    while ($it = $itRes->fetch_assoc()) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
    $itStmt->close();
}

$pageTitle = 'My Orders - RiceLink';
$activeNav = 'customer/orders';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>📦 My Orders</h1>
            <p class="page-subtitle">Track doorstep deliveries, reorder favorites in one click, or print invoices.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>shop.php" class="btn"><i class="fa-solid fa-store"></i> Shop More</a>
    </div>

    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:20px;">
        <?php foreach ($allowed as $stOpt): ?>
            <a href="?status=<?= urlencode($stOpt) ?>" class="btn btn-sm <?= $statusFilter === $stOpt ? '' : 'btn-outline' ?>">
                <?= e($stOpt) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($ordersList)): ?>
        <?php foreach ($ordersList as $o):
            $oid = (int)$o['id'];
            $st = $o['order_status'];
            $badgeCls = 'badge-pending';
            if ($st === 'Confirmed') $badgeCls = 'badge-confirmed';
            elseif ($st === 'Shipped') $badgeCls = 'badge-shipped';
            elseif ($st === 'Delivered') $badgeCls = 'badge-delivered';
            elseif ($st === 'Cancelled') $badgeCls = 'badge-cancelled';
            $orderItems = $itemsByOrder[$oid] ?? [];
        ?>
            <div class="order-card">
                <div class="order-card-head">
                    <div style="display:flex; gap:24px; flex-wrap:wrap;">
                        <div>
                            <div style="color:var(--text-muted); font-size:11px; text-transform:uppercase;">Order Placed</div>
                            <strong><?= e(date('M d, Y', strtotime($o['created_at']))) ?></strong>
                        </div>
                        <div>
                            <div style="color:var(--text-muted); font-size:11px; text-transform:uppercase;">Total</div>
                            <strong><?= money_fmt($o['total_amount']) ?></strong>
                        </div>
                        <div>
                            <div style="color:var(--text-muted); font-size:11px; text-transform:uppercase;">Deliver To</div>
                            <strong><?= e($o['recipient_name'] ?: ($_SESSION['name'] ?? 'Customer')) ?> (<?= e($o['district'] ?: 'Kurunegala') ?>)</strong>
                        </div>
                    </div>
                    <div style="text-align:right;">
                        <div style="color:var(--text-muted); font-size:11px; text-transform:uppercase;">Order #<?= e($o['order_number']) ?></div>
                        <span class="badge <?= $badgeCls ?>"><?= e($st) ?></span>
                    </div>
                </div>

                <div class="order-card-body">
                    <div style="flex:1; min-width:260px;">
                        <?php foreach ($orderItems as $it): ?>
                            <div style="display:flex; justify-content:space-between; gap:12px; padding:6px 0; border-bottom:1px dashed #edf2ee;">
                                <div>
                                    <a href="<?= e(BASE_URL) ?>product.php?id=<?= (int)$it['paddy_type_id'] ?>" style="text-decoration:none; font-weight:700; color:var(--primary);">
                                        🌾 <?= e($it['paddy_name'] ?? 'Rice Variety') ?>
                                    </a>
                                    <span class="page-subtitle" style="font-size:12.5px;"> &times; <?= number_format((float)$it['quantity_kg'], 1) ?> kg</span>
                                </div>
                                <strong><?= money_fmt($it['line_total']) ?></strong>
                            </div>
                        <?php endforeach; ?>
                        <div style="margin-top:8px; font-size:12.5px; color:var(--text-muted);">
                            🚚 <?= e($o['delivery_method']) ?> &bull; 💳 <?= e($o['payment_method']) ?> (<?= e($o['payment_status']) ?>)
                        </div>
                    </div>

                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <a href="<?= e(BASE_URL) ?>customer/order_view.php?id=<?= $oid ?>" class="btn btn-sm">
                            <i class="fa-solid fa-truck-fast"></i> Track &amp; Invoice
                        </a>
                        <form action="<?= e(BASE_URL) ?>customer/buy_again.php" method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= $oid ?>">
                            <button type="submit" class="btn btn-sm btn-amazon">
                                <i class="fa-solid fa-rotate-right"></i> Buy Again
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="card" style="text-align:center; padding:44px;">
            <h3>No orders found</h3>
            <p class="page-subtitle" style="margin:8px 0 18px;">Browse the RiceLink Mall to place your first home delivery order.</p>
            <a href="<?= e(BASE_URL) ?>shop.php" class="btn">Shop Now</a>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
