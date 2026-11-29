<?php
require_once __DIR__ . '/../config/app.php';
require_role('farmer');

$userId = current_user_id();

// KPI Summary using prepared statement
$kpiStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_submissions,
        COALESCE(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) AS pending_count,
        COALESCE(SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved_count,
        COALESCE(SUM(CASE WHEN status = 'Paid' THEN quantity ELSE 0 END), 0) AS supplied_kg,
        COALESCE(SUM(CASE WHEN status = 'Paid' THEN total ELSE 0 END), 0) AS total_earned
    FROM sales
    WHERE user_id = ?
");
$kpiStmt->bind_param('i', $userId);
$kpiStmt->execute();
$kpi = $kpiStmt->get_result()->fetch_assoc();
$kpiStmt->close();

// Monthly earnings chart (Paid + Approved)
$chartStmt = $conn->prepare("
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS month,
        COALESCE(SUM(CASE WHEN status = 'Paid' THEN total ELSE 0 END), 0) AS paid_total,
        COALESCE(SUM(total), 0) AS submitted_total
    FROM sales
    WHERE user_id = ? AND status != 'Rejected'
    GROUP BY month
    ORDER BY month ASC
");
$chartStmt->bind_param('i', $userId);
$chartStmt->execute();
$chartRes = $chartStmt->get_result();

$months = [];
$paidSeries = [];
$submittedSeries = [];
while ($row = $chartRes->fetch_assoc()) {
    $months[] = $row['month'];
    $paidSeries[] = (float)$row['paid_total'];
    $submittedSeries[] = (float)$row['submitted_total'];
}
$chartStmt->close();

// Recent notifications
$notiStmt = $conn->prepare("
    SELECT s.id, s.status, s.quantity, s.total, s.address, s.admin_note, s.created_at, p.name AS paddy_name
    FROM sales s
    LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
    WHERE s.user_id = ?
    ORDER BY s.id DESC
    LIMIT 6
");
$notiStmt->bind_param('i', $userId);
$notiStmt->execute();
$notiRes = $notiStmt->get_result();

// Current buying prices
$ratesRes = $conn->query("SELECT id, name, grade, price FROM paddy_types WHERE is_active = 1 ORDER BY id ASC");

$pageTitle = 'Farmer Dashboard - RiceLink';
$activeNav = 'farmer/dashboard';
$includeChartJs = true;
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>👨‍🌾 Welcome, <?= e($_SESSION['name'] ?? 'Farmer') ?></h1>
            <p class="page-subtitle">Track your paddy harvest sales, live buying rates, and verified payments.</p>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="<?= e(BASE_URL) ?>farmer/add_sale.php" class="btn"><i class="fa-solid fa-plus"></i> Sell Harvest / අස්වැන්න විකුණන්න</a>
            <a href="<?= e(BASE_URL) ?>farmer/my_sales.php" class="btn btn-outline"><i class="fa-solid fa-file-invoice"></i> View All Supplies</a>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card">
            <span class="kpi-label">Total Earned (Paid)</span>
            <span class="kpi-value"><?= money_fmt($kpi['total_earned'] ?? 0) ?></span>
            <span class="kpi-sub"><?= number_format((float)($kpi['supplied_kg'] ?? 0), 1) ?> kg collected &amp; paid</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Total Harvest Requests</span>
            <span class="kpi-value"><?= (int)($kpi['total_submissions'] ?? 0) ?></span>
            <span class="kpi-sub">All submissions</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Pending Review</span>
            <span class="kpi-value"><?= (int)($kpi['pending_count'] ?? 0) ?></span>
            <span class="kpi-sub">Awaiting admin approval</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-label">Approved for Pickup</span>
            <span class="kpi-value"><?= (int)($kpi['approved_count'] ?? 0) ?></span>
            <span class="kpi-sub">Ready for collection &amp; payment</span>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-chart-column"></i> Monthly Harvest Value &amp; Earnings</h3>
            <canvas id="farmerEarningsChart" height="170"></canvas>
        </div>

        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-seedling"></i> Today's Farmer Buying Rates</h3>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Paddy Variety</th>
                            <th>Grade</th>
                            <th>Buying Rate</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($rate = $ratesRes->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?= e($rate['name']) ?></strong></td>
                                <td><?= e($rate['grade']) ?></td>
                                <td><strong><?= money_fmt($rate['price']) ?>/kg</strong></td>
                                <td>
                                    <a href="<?= e(BASE_URL) ?>farmer/add_sale.php?type=<?= (int)$rate['id'] ?>" class="btn btn-sm">Sell</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <h3 class="card-title"><i class="fa-solid fa-bell"></i> Recent Activity &amp; Payment Updates</h3>
        <?php if ($notiRes->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Ref #</th>
                            <th>Paddy Variety</th>
                            <th>Qty</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Note / Pickup</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($n = $notiRes->fetch_assoc()):
                            $st = $n['status'];
                            $badgeClass = 'badge-pending';
                            if ($st === 'Approved') $badgeClass = 'badge-approved';
                            elseif ($st === 'Paid') $badgeClass = 'badge-paid';
                            elseif ($st === 'Rejected') $badgeClass = 'badge-rejected';
                        ?>
                            <tr>
                                <td>#<?= (int)$n['id'] ?></td>
                                <td><?= e($n['paddy_name'] ?? '-') ?></td>
                                <td><?= number_format((float)$n['quantity'], 1) ?> kg</td>
                                <td><strong><?= money_fmt($n['total']) ?></strong></td>
                                <td><span class="badge <?= $badgeClass ?>"><?= e($st) ?></span></td>
                                <td>
                                    <?php if (!empty($n['admin_note'])): ?>
                                        <span><?= e($n['admin_note']) ?></span>
                                    <?php elseif (!empty($n['address'])): ?>
                                        <span class="page-subtitle">📍 <?= e($n['address']) ?></span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="page-subtitle">No harvest submissions yet. Click "Sell Harvest" to submit your first paddy batch.</p>
        <?php endif; ?>
    </div>
</div>

<script>
const ctx = document.getElementById('farmerEarningsChart');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($months ?: ['No Data']) ?>,
            datasets: [
                {
                    label: 'Paid Earnings (Rs)',
                    data: <?= json_encode($paidSeries ?: [0]) ?>,
                    backgroundColor: '#1b4332',
                    borderRadius: 6
                },
                {
                    label: 'Submitted Value (Rs)',
                    data: <?= json_encode($submittedSeries ?: [0]) ?>,
                    backgroundColor: '#95d5b2',
                    borderRadius: 6
                }
            ]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: 'bottom' } }
        }
    });
}
</script>

<?php
$notiStmt->close();
include __DIR__ . '/../includes/footer.php';
?>
