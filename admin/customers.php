<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

$search = trim($_GET['q'] ?? '');
$sql = "
    SELECT
        u.user_id,
        u.name,
        u.email,
        u.phone,
        u.address,
        COUNT(o.id) AS total_orders,
        COALESCE(SUM(CASE WHEN o.order_status != 'Cancelled' THEN o.total_kg ELSE 0 END), 0) AS total_bought_kg,
        COALESCE(SUM(CASE WHEN o.order_status != 'Cancelled' THEN o.total_amount ELSE 0 END), 0) AS total_spent
    FROM users u
    LEFT JOIN customer_orders o ON o.customer_id = u.user_id
    WHERE u.role = 'customer'
";
$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.address LIKE ?)";
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
    $types = 'ssss';
}

$sql .= " GROUP BY u.user_id ORDER BY u.user_id DESC";
$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$customers = $stmt->get_result();

$pageTitle = 'Registered Customers - RiceLink Admin';
$activeNav = 'admin/customers';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>🛍️ Registered Customers</h1>
            <p class="page-subtitle">View customer accounts, order counts, and total purchases.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>admin/orders.php" class="btn btn-outline">View All Orders</a>
    </div>

    <div class="card">
        <form method="GET" style="display:flex; gap:10px; margin-bottom:14px;">
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search customer by name, email, phone, or address...">
            <button type="submit" class="btn">Search</button>
            <?php if ($search !== ''): ?>
                <a href="<?= e(BASE_URL) ?>admin/customers.php" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Phone &amp; Address</th>
                        <th>Total Orders</th>
                        <th>Total Purchased</th>
                        <th>Total Spent</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($customers->num_rows > 0): ?>
                        <?php while ($c = $customers->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= (int)$c['user_id'] ?></td>
                                <td>
                                    <strong><?= e($c['name']) ?></strong><br>
                                    <span class="page-subtitle" style="font-size:12px;"><?= e($c['email']) ?></span>
                                </td>
                                <td style="font-size:13px;">
                                    <?= e($c['phone'] ?: '-') ?><br>
                                    <span class="page-subtitle"><?= e($c['address'] ?: '-') ?></span>
                                </td>
                                <td><?= (int)$c['total_orders'] ?></td>
                                <td><?= number_format((float)$c['total_bought_kg'], 1) ?> kg</td>
                                <td><strong><?= money_fmt($c['total_spent']) ?></strong></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6" style="text-align:center; padding:32px;">No customers registered yet.</td></tr>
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
