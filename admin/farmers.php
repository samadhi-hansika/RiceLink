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
        COUNT(s.id) AS total_requests,
        COALESCE(SUM(CASE WHEN s.status = 'Paid' THEN s.quantity ELSE 0 END), 0) AS total_supplied_kg,
        COALESCE(SUM(CASE WHEN s.status = 'Paid' THEN s.total ELSE 0 END), 0) AS total_paid_amount,
        (SELECT status FROM sales s2 WHERE s2.user_id = u.user_id ORDER BY s2.id DESC LIMIT 1) AS last_status
    FROM users u
    LEFT JOIN sales s ON s.user_id = u.user_id
    WHERE u.role = 'farmer'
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
$farmers = $stmt->get_result();

$pageTitle = 'Registered Farmers - RiceLink Admin';
$activeNav = 'admin/farmers';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>👨‍🌾 Registered Farmers</h1>
            <p class="page-subtitle">View farmer profiles, total paddy supplied, and payout history.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>admin/dashboard.php" class="btn btn-outline">← Admin Dashboard</a>
    </div>

    <div class="card">
        <form method="GET" style="display:flex; gap:10px; margin-bottom:14px;">
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search farmer by name, email, phone, or address...">
            <button type="submit" class="btn">Search</button>
            <?php if ($search !== ''): ?>
                <a href="<?= e(BASE_URL) ?>admin/farmers.php" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </form>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Farmer</th>
                        <th>Phone &amp; Address</th>
                        <th>Submissions</th>
                        <th>Supplied (Paid)</th>
                        <th>Total Paid</th>
                        <th>Last Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($farmers->num_rows > 0): ?>
                        <?php while ($r = $farmers->fetch_assoc()):
                            $st = $r['last_status'] ?? 'No Data';
                            $badgeCls = 'badge-pending';
                            if ($st === 'Approved') $badgeCls = 'badge-approved';
                            elseif ($st === 'Paid') $badgeCls = 'badge-paid';
                            elseif ($st === 'Rejected') $badgeCls = 'badge-rejected';
                        ?>
                            <tr>
                                <td>#<?= (int)$r['user_id'] ?></td>
                                <td>
                                    <strong><?= e($r['name']) ?></strong><br>
                                    <span class="page-subtitle" style="font-size:12px;"><?= e($r['email']) ?></span>
                                </td>
                                <td style="font-size:13px;">
                                    <?= e($r['phone'] ?: '-') ?><br>
                                    <span class="page-subtitle"><?= e($r['address'] ?: '-') ?></span>
                                </td>
                                <td><?= (int)$r['total_requests'] ?></td>
                                <td><?= number_format((float)$r['total_supplied_kg'], 1) ?> kg</td>
                                <td><strong><?= money_fmt($r['total_paid_amount']) ?></strong></td>
                                <td><span class="badge <?= $badgeCls ?>"><?= e($st) ?></span></td>
                                <td>
                                    <a href="<?= e(BASE_URL) ?>admin/farmer_view.php?id=<?= (int)$r['user_id'] ?>" class="btn btn-sm btn-outline">View History</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="8" style="text-align:center; padding:32px;">No farmers found.</td></tr>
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
