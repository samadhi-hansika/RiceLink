<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

$statusFilter = $_GET['status'] ?? 'All';
$search = trim($_GET['q'] ?? '');
$allowed = ['All', 'Pending', 'Confirmed', 'Shipped', 'Delivered', 'Cancelled'];
if (!in_array($statusFilter, $allowed, true)) {
    $statusFilter = 'All';
}

$sql = "
    SELECT o.*, u.name AS customer_name, u.email AS customer_email
    FROM customer_orders o
    LEFT JOIN users u ON o.customer_id = u.user_id
    WHERE 1=1
";
$params = [];
$types = '';

if ($statusFilter !== 'All') {
    $sql .= " AND o.order_status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}
if ($search !== '') {
    $sql .= " AND (o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR o.phone LIKE ?)";
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types .= 'ssss';
}
$sql .= " ORDER BY o.id DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$orders = $stmt->get_result();

$pageTitle = 'Customer Orders - RiceLink Admin';
$activeNav = 'admin/orders';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>🛍️ Customer Orders Management</h1>
            <p class="page-subtitle">Confirm orders, track fulfillment &amp; payments, or cancel to automatically restore stock.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>admin/dashboard.php" class="btn btn-outline">← Admin Dashboard</a>
    </div>

    <div class="card">
        <form method="GET" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-bottom:14px;">
            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                <?php foreach ($allowed as $stOpt): ?>
                    <a href="?status=<?= urlencode($stOpt) ?>&q=<?= urlencode($search) ?>"
                       class="btn btn-sm <?= $statusFilter === $stOpt ? '' : 'btn-outline' ?>">
                        <?= e($stOpt) ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <div style="flex:1; min-width:200px;">
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search order #, customer, phone...">
                <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
            </div>
            <button type="submit" class="btn btn-sm">Filter</button>
        </form>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Weight / Amount</th>
                        <th>Delivery &amp; Address</th>
                        <th>Payment</th>
                        <th>Order Status</th>
                        <th>Update Status</th>
                        <th>Invoice</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($orders->num_rows > 0): ?>
                        <?php while ($o = $orders->fetch_assoc()):
                            $st = $o['order_status'];
                            $badgeCls = 'badge-pending';
                            if ($st === 'Confirmed') $badgeCls = 'badge-confirmed';
                            elseif ($st === 'Shipped') $badgeCls = 'badge-shipped';
                            elseif ($st === 'Delivered') $badgeCls = 'badge-delivered';
                            elseif ($st === 'Cancelled') $badgeCls = 'badge-cancelled';
                        ?>
                            <tr>
                                <td>
                                    <strong><?= e($o['order_number']) ?></strong><br>
                                    <span class="page-subtitle" style="font-size:12px;"><?= e(date('Y-m-d', strtotime($o['created_at']))) ?></span>
                                </td>
                                <td>
                                    <strong><?= e($o['recipient_name'] ?: ($o['customer_name'] ?? 'Customer')) ?></strong><br>
                                    <span class="page-subtitle" style="font-size:12px;">📞 <?= e($o['phone']) ?></span>
                                </td>
                                <td>
                                    <?= number_format((float)$o['total_kg'], 1) ?> kg<br>
                                    <strong><?= money_fmt($o['total_amount']) ?></strong>
                                </td>
                                <td style="max-width:230px; font-size:13px;">
                                    <strong><?= e($o['delivery_method']) ?></strong> (<?= e($o['district'] ?: 'Kurunegala') ?>)<br>
                                    <?= e($o['delivery_address']) ?><br>
                                    <span class="page-subtitle" style="font-size:11.5px;">🕒 <?= e($o['delivery_slot'] ?: '-') ?></span>
                                </td>
                                <td>
                                    <span style="font-size:12.5px;"><?= e($o['payment_method']) ?></span><br>
                                    <span class="badge <?= $o['payment_status'] === 'Paid' ? 'badge-paid' : 'badge-unpaid' ?>">
                                        <?= e($o['payment_status']) ?>
                                    </span>
                                </td>
                                <td><span class="badge <?= $badgeCls ?>"><?= e($st) ?></span></td>
                                <td>
                                    <?php if ($st !== 'Cancelled'): ?>
                                        <form action="<?= e(BASE_URL) ?>admin/update_order.php" method="POST" style="display:flex; flex-direction:column; gap:6px; min-width:155px;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                                            <select name="order_status" style="padding:6px 8px; font-size:12.5px;">
                                                <?php foreach (['Pending', 'Confirmed', 'Shipped', 'Delivered', 'Cancelled'] as $opt): ?>
                                                    <option value="<?= $opt ?>" <?= $st === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select name="payment_status" style="padding:6px 8px; font-size:12.5px;">
                                                <option value="Unpaid" <?= $o['payment_status'] === 'Unpaid' ? 'selected' : '' ?>>Unpaid</option>
                                                <option value="Paid" <?= $o['payment_status'] === 'Paid' ? 'selected' : '' ?>>Paid</option>
                                            </select>
                                            <button type="submit" class="btn btn-sm">Save</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="page-subtitle">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= e(BASE_URL) ?>customer/order_view.php?id=<?= (int)$o['id'] ?>" class="btn btn-sm btn-outline">
                                        <i class="fa-solid fa-file-invoice"></i> View
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align:center; padding:34px;">No customer orders found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$stmt->close();
include __DIR__ . '/../includes/footer.php';
?>
