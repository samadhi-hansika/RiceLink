<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

$customerId = current_user_id();

$kpiStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN order_status IN ('Pending','Confirmed','Shipped') THEN 1 ELSE 0 END), 0) AS active_orders,
        COALESCE(SUM(CASE WHEN order_status = 'Delivered' THEN 1 ELSE 0 END), 0) AS delivered_orders,
        COALESCE(SUM(CASE WHEN order_status != 'Cancelled' THEN total_amount ELSE 0 END), 0) AS total_spent
    FROM customer_orders
    WHERE customer_id = ?
");
$kpiStmt->bind_param('i', $customerId);
$kpiStmt->execute();
$kpi = $kpiStmt->get_result()->fetch_assoc();
$kpiStmt->close();

$ordersStmt = $conn->prepare("
    SELECT * FROM customer_orders
    WHERE customer_id = ?
    ORDER BY id DESC
    LIMIT 6
");
$ordersStmt->bind_param('i', $customerId);
$ordersStmt->execute();
$recentOrders = $ordersStmt->get_result();

$pageTitle = 'Customer Dashboard - RiceLink';
$activeNav = 'customer/dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>🛍️ Welcome, <?= e($_SESSION['name'] ?? 'Customer') ?></h1>
            <p class="page-subtitle">Browse fresh rice &amp; paddy varieties, track active orders, and download invoices.</p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="<?= e(BASE_URL) ?>shop.php" class="btn"><i class="fa-solid fa-store"></i> Shop Rice &amp; Paddy</a>
            <a href="<?= e(BASE_URL) ?>customer/orders.php" class="btn btn-outline"><i class="fa-solid fa-box"></i> All My Orders</a>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <span class="kpi-label">Total Orders</span>
            <span class="kpi-value"><?= (int)($kpi['total_orders'] ?? 0) ?></span>
            <span class="kpi-sub">All orders placed</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Active Orders</span>
            <span class="kpi-value"><?= (int)($kpi['active_orders'] ?? 0) ?></span>
            <span class="kpi-sub">Pending, Confirmed, or Shipped</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Delivered</span>
            <span class="kpi-value"><?= (int)($kpi['delivered_orders'] ?? 0) ?></span>
            <span class="kpi-sub">Completed orders</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Total Spent</span>
            <span class="kpi-value"><?= money_fmt($kpi['total_spent'] ?? 0) ?></span>
            <span class="kpi-sub">Excludes cancelled orders</span>
        </div>
    </div>

    <div class="card">
        <h3 class="card-title"><i class="fa-solid fa-clock-rotate-left"></i> Recent Orders</h3>
        <?php if ($recentOrders->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Weight</th>
                            <th>Total</th>
                            <th>Method</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($o = $recentOrders->fetch_assoc()):
                            $st = $o['order_status'];
                            $badgeCls = 'badge-pending';
                            if ($st === 'Confirmed') $badgeCls = 'badge-confirmed';
                            elseif ($st === 'Shipped') $badgeCls = 'badge-shipped';
                            elseif ($st === 'Delivered') $badgeCls = 'badge-delivered';
                            elseif ($st === 'Cancelled') $badgeCls = 'badge-cancelled';
                        ?>
                            <tr>
                                <td><strong><?= e($o['order_number']) ?></strong></td>
                                <td><?= number_format((float)$o['total_kg'], 1) ?> kg</td>
                                <td><strong><?= money_fmt($o['total_amount']) ?></strong></td>
                                <td><?= e($o['delivery_method']) ?></td>
                                <td>
                                    <span class="badge <?= $o['payment_status'] === 'Paid' ? 'badge-paid' : 'badge-unpaid' ?>">
                                        <?= e($o['payment_status']) ?>
                                    </span>
                                </td>
                                <td><span class="badge <?= $badgeCls ?>"><?= e($st) ?></span></td>
                                <td><?= e(date('Y-m-d', strtotime($o['created_at']))) ?></td>
                                <td>
                                    <a href="<?= e(BASE_URL) ?>customer/order_view.php?id=<?= (int)$o['id'] ?>" class="btn btn-sm btn-outline">Details</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="page-subtitle">You haven't placed any orders yet. Visit the <a href="<?= e(BASE_URL) ?>shop.php">Marketplace</a> to get started!</p>
        <?php endif; ?>
    </div>
</div>

<?php
$ordersStmt->close();
include __DIR__ . '/../includes/footer.php';
?>
