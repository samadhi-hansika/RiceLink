<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

// Overall KPIs
$kpi = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM sales) AS total_sales_count,
        (SELECT COUNT(*) FROM sales WHERE status = 'Pending') AS pending_farmer,
        (SELECT COALESCE(SUM(quantity), 0) FROM sales WHERE status = 'Paid') AS purchased_kg,
        (SELECT COALESCE(SUM(total), 0) FROM sales WHERE status = 'Paid') AS purchase_cost,
        (SELECT COUNT(*) FROM customer_orders) AS total_orders_count,
        (SELECT COUNT(*) FROM customer_orders WHERE order_status = 'Pending') AS pending_orders,
        (SELECT COALESCE(SUM(total_kg), 0) FROM customer_orders WHERE order_status != 'Cancelled') AS sold_kg,
        (SELECT COALESCE(SUM(total_amount), 0) FROM customer_orders WHERE order_status != 'Cancelled') AS sales_revenue,
        (SELECT COALESCE(SUM(stock_kg), 0) FROM paddy_types WHERE is_active = 1) AS total_stock_kg
")->fetch_assoc();

// Monthly comparison chart (last 6 months)
$monthlyPurchase = [];
$pRes = $conn->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COALESCE(SUM(total), 0) AS amt
    FROM sales WHERE status = 'Paid'
    GROUP BY ym ORDER BY ym ASC
");
while ($r = $pRes->fetch_assoc()) {
    $monthlyPurchase[$r['ym']] = (float)$r['amt'];
}

$monthlySales = [];
$sRes = $conn->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COALESCE(SUM(total_amount), 0) AS amt
    FROM customer_orders WHERE order_status != 'Cancelled'
    GROUP BY ym ORDER BY ym ASC
");
while ($r = $sRes->fetch_assoc()) {
    $monthlySales[$r['ym']] = (float)$r['amt'];
}

$allMonths = array_values(array_unique(array_merge(array_keys($monthlyPurchase), array_keys($monthlySales))));
sort($allMonths);
if (empty($allMonths)) {
    $allMonths = [date('Y-m')];
}
$chartPurchases = [];
$chartRevenues = [];
foreach ($allMonths as $m) {
    $chartPurchases[] = $monthlyPurchase[$m] ?? 0;
    $chartRevenues[] = $monthlySales[$m] ?? 0;
}

// Stock breakdown chart
$stockLabels = [];
$stockValues = [];
$stRes = $conn->query("SELECT name, stock_kg FROM paddy_types WHERE is_active = 1 ORDER BY id ASC");
while ($r = $stRes->fetch_assoc()) {
    $stockLabels[] = $r['name'];
    $stockValues[] = (float)$r['stock_kg'];
}

// Filter farmer sales table
$statusFilter = $_GET['status'] ?? 'All';
$search = trim($_GET['q'] ?? '');
$allowed = ['All', 'Pending', 'Approved', 'Paid', 'Rejected'];
if (!in_array($statusFilter, $allowed, true)) {
    $statusFilter = 'All';
}

$sql = "
    SELECT s.*, u.name AS farmer_name, u.email, p.name AS paddy_name
    FROM sales s
    LEFT JOIN users u ON s.user_id = u.user_id
    LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
    WHERE 1=1
";
$params = [];
$types = '';

if ($statusFilter !== 'All') {
    $sql .= " AND s.status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}
if ($search !== '') {
    $sql .= " AND (u.name LIKE ? OR u.email LIKE ? OR p.name LIKE ? OR s.address LIKE ?)";
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types .= 'ssss';
}
$sql .= " ORDER BY s.id DESC";

$salesStmt = $conn->prepare($sql);
if ($types !== '') {
    $salesStmt->bind_param($types, ...$params);
}
$salesStmt->execute();
$salesRes = $salesStmt->get_result();

$pageTitle = 'Admin Dashboard - RiceLink';
$activeNav = 'admin/dashboard';
$includeChartJs = true;
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>📊 RiceLink Operations Center</h1>
            <p class="page-subtitle">Manage paddy procurement from farmers, warehouse stock, and customer rice sales.</p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="<?= e(BASE_URL) ?>admin/orders.php" class="btn">
                <i class="fa-solid fa-bag-shopping"></i> Customer Orders
                <?php if ((int)$kpi['pending_orders'] > 0): ?>
                    <span class="cart-pill"><?= (int)$kpi['pending_orders'] ?></span>
                <?php endif; ?>
            </a>
            <a href="<?= e(BASE_URL) ?>admin/price_update.php" class="btn btn-gold">
                <i class="fa-solid fa-boxes-stacked"></i> Prices &amp; Inventory
            </a>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <span class="kpi-label">Paddy Procured (Paid)</span>
            <span class="kpi-value"><?= money_fmt($kpi['purchase_cost']) ?></span>
            <span class="kpi-sub"><?= number_format((float)$kpi['purchased_kg'], 1) ?> kg bought from farmers</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Customer Revenue</span>
            <span class="kpi-value"><?= money_fmt($kpi['sales_revenue']) ?></span>
            <span class="kpi-sub"><?= number_format((float)$kpi['sold_kg'], 1) ?> kg across <?= (int)$kpi['total_orders_count'] ?> orders</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Warehouse Stock</span>
            <span class="kpi-value"><?= number_format((float)$kpi['total_stock_kg'], 1) ?> kg</span>
            <span class="kpi-sub">Ready for customer orders</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Pending Actions</span>
            <span class="kpi-value"><?= (int)$kpi['pending_farmer'] + (int)$kpi['pending_orders'] ?></span>
            <span class="kpi-sub"><?= (int)$kpi['pending_farmer'] ?> farmer &bull; <?= (int)$kpi['pending_orders'] ?> customer</span>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-chart-bar"></i> Monthly Purchases vs Customer Sales (Rs.)</h3>
            <canvas id="cashflowChart" height="175"></canvas>
        </div>
        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-warehouse"></i> Live Warehouse Stock by Variety (kg)</h3>
            <canvas id="stockChart" height="175"></canvas>
        </div>
    </div>

    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
            <div>
                <h2 class="card-title" style="margin:0;"><i class="fa-solid fa-tractor"></i> Farmer Harvest Procurement Requests</h2>
                <p class="page-subtitle">Marking a harvest as <strong>Paid</strong> automatically adds the paddy quantity into warehouse stock.</p>
            </div>
        </div>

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
                <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search farmer, email, paddy, address...">
                <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
            </div>
            <button type="submit" class="btn btn-sm">Search</button>
        </form>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Farmer</th>
                        <th>Paddy &amp; Grade</th>
                        <th>Qty</th>
                        <th>Rate / Total</th>
                        <th>Pickup &amp; Contact</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($salesRes->num_rows > 0): ?>
                        <?php while ($r = $salesRes->fetch_assoc()):
                            $st = $r['status'];
                            $badgeCls = 'badge-pending';
                            if ($st === 'Approved') $badgeCls = 'badge-approved';
                            elseif ($st === 'Paid') $badgeCls = 'badge-paid';
                            elseif ($st === 'Rejected') $badgeCls = 'badge-rejected';
                        ?>
                            <tr>
                                <td>#<?= (int)$r['id'] ?></td>
                                <td>
                                    <strong><?= e($r['farmer_name'] ?? 'Unknown') ?></strong><br>
                                    <span class="page-subtitle" style="font-size:12px;"><?= e($r['email'] ?? '') ?></span>
                                </td>
                                <td>
                                    <strong><?= e($r['paddy_name'] ?? '-') ?></strong><br>
                                    <span class="page-subtitle" style="font-size:12px;"><?= e($r['quality_grade'] ?? 'Standard') ?></span>
                                </td>
                                <td><?= number_format((float)$r['quantity'], 1) ?> kg</td>
                                <td>
                                    <span style="font-size:12.5px; color:var(--text-muted);"><?= money_fmt($r['price']) ?>/kg</span><br>
                                    <strong><?= money_fmt($r['total']) ?></strong>
                                </td>
                                <td style="max-width:220px; font-size:13px;">
                                    <?= e($r['address'] ?? '-') ?>
                                    <?php if (!empty($r['phone'])): ?>
                                        <br><span class="page-subtitle">📞 <?= e($r['phone']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($r['pickup_date'])): ?>
                                        <br><span class="page-subtitle">📅 <?= e($r['pickup_date']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $r['created_at'] ? e(date('Y-m-d', strtotime($r['created_at']))) : '-' ?></td>
                                <td>
                                    <span class="badge <?= $badgeCls ?>"><?= e($st) ?></span>
                                    <?php if ((int)$r['stock_added'] === 1): ?>
                                        <div style="font-size:11px; color:var(--success); margin-top:3px; font-weight:700;">+Stock Added</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($st === 'Pending'): ?>
                                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                            <form action="<?= e(BASE_URL) ?>admin/update_status.php" method="POST">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                <input type="hidden" name="status" value="Approved">
                                                <button type="submit" class="btn btn-sm btn-success">
                                                    <i class="fa-solid fa-check"></i> Approve
                                                </button>
                                            </form>
                                            <form action="<?= e(BASE_URL) ?>admin/update_status.php" method="POST" onsubmit="return confirm('Reject this harvest offer?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                <input type="hidden" name="status" value="Rejected">
                                                <button type="submit" class="btn btn-sm btn-danger">
                                                    <i class="fa-solid fa-xmark"></i> Reject
                                                </button>
                                            </form>
                                        </div>
                                    <?php elseif ($st === 'Approved'): ?>
                                        <form action="<?= e(BASE_URL) ?>admin/update_status.php" method="POST" onsubmit="return confirm('Confirm payment & add <?= e((string)$r['quantity']) ?> kg to warehouse stock?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                            <input type="hidden" name="status" value="Paid">
                                            <button type="submit" class="btn btn-sm btn-info">
                                                <i class="fa-solid fa-money-check-dollar"></i> Mark Paid &amp; Stock In
                                            </button>
                                        </form>
                                    <?php elseif ($st === 'Paid'): ?>
                                        <a href="<?= e(BASE_URL) ?>admin/receipt.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline">
                                            <i class="fa-solid fa-receipt"></i> Receipt
                                        </a>
                                    <?php else: ?>
                                        <span class="page-subtitle">Closed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="text-align:center; padding:32px;">No harvest requests match this filter.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
const cashCtx = document.getElementById('cashflowChart');
if (cashCtx) {
    new Chart(cashCtx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($allMonths) ?>,
            datasets: [
                {
                    label: 'Paid to Farmers (Rs)',
                    data: <?= json_encode($chartPurchases) ?>,
                    backgroundColor: '#d4a373',
                    borderRadius: 6
                },
                {
                    label: 'Customer Sales Revenue (Rs)',
                    data: <?= json_encode($chartRevenues) ?>,
                    backgroundColor: '#1b4332',
                    borderRadius: 6
                }
            ]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });
}

const stockCtx = document.getElementById('stockChart');
if (stockCtx) {
    new Chart(stockCtx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($stockLabels) ?>,
            datasets: [{
                label: 'Available Stock (kg)',
                data: <?= json_encode($stockValues) ?>,
                backgroundColor: '#2d6a4f',
                borderRadius: 6
            }]
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });
}
</script>

<?php
$salesStmt->close();
include __DIR__ . '/../includes/footer.php';
?>
