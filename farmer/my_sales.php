<?php
require_once __DIR__ . '/../config/app.php';
require_role('farmer');

$userId = current_user_id();
$statusFilter = $_GET['status'] ?? 'All';
$allowedStatuses = ['All', 'Pending', 'Approved', 'Paid', 'Rejected'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'All';
}

if ($statusFilter === 'All') {
    $stmt = $conn->prepare("
        SELECT s.*, p.name AS paddy_name
        FROM sales s
        LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
        WHERE s.user_id = ?
        ORDER BY s.id DESC
    ");
    $stmt->bind_param('i', $userId);
} else {
    $stmt = $conn->prepare("
        SELECT s.*, p.name AS paddy_name
        FROM sales s
        LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
        WHERE s.user_id = ? AND s.status = ?
        ORDER BY s.id DESC
    ");
    $stmt->bind_param('is', $userId, $statusFilter);
}

$stmt->execute();
$res = $stmt->get_result();

$pageTitle = 'My Harvest Supplies - RiceLink';
$activeNav = 'my_sales';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>📄 My Harvest Supplies / මගේ විකුණුම්</h1>
            <p class="page-subtitle">Track approval status, pickup dates, and download payment receipts.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>farmer/add_sale.php" class="btn"><i class="fa-solid fa-plus"></i> New Harvest Sale</a>
    </div>

    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:14px;">
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <?php foreach ($allowedStatuses as $stOpt): ?>
                    <a href="?status=<?= urlencode($stOpt) ?>"
                       class="btn btn-sm <?= $statusFilter === $stOpt ? '' : 'btn-outline' ?>">
                        <?= e($stOpt) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Paddy Variety</th>
                        <th>Grade</th>
                        <th>Qty</th>
                        <th>Rate</th>
                        <th>Total</th>
                        <th>Pickup &amp; Address</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Action / Note</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($res->num_rows > 0): ?>
                        <?php while ($r = $res->fetch_assoc()):
                            $st = $r['status'];
                            $badgeClass = 'badge-pending';
                            if ($st === 'Approved') $badgeClass = 'badge-approved';
                            elseif ($st === 'Paid') $badgeClass = 'badge-paid';
                            elseif ($st === 'Rejected') $badgeClass = 'badge-rejected';
                        ?>
                            <tr>
                                <td>#<?= (int)$r['id'] ?></td>
                                <td><strong><?= e($r['paddy_name'] ?? '-') ?></strong></td>
                                <td><?= e($r['quality_grade'] ?? 'Standard') ?></td>
                                <td><?= number_format((float)$r['quantity'], 1) ?> kg</td>
                                <td><?= money_fmt($r['price']) ?></td>
                                <td><strong><?= money_fmt($r['total']) ?></strong></td>
                                <td>
                                    <div style="font-size:13px;">
                                        <?= e($r['address'] ?? '-') ?>
                                        <?php if (!empty($r['pickup_date'])): ?>
                                            <br><span class="page-subtitle">Pickup: <?= e($r['pickup_date']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><?= $r['created_at'] ? e(date('Y-m-d', strtotime($r['created_at']))) : '-' ?></td>
                                <td><span class="badge <?= $badgeClass ?>"><?= e($st) ?></span></td>
                                <td>
                                    <?php if ($st === 'Paid'): ?>
                                        <a href="<?= e(BASE_URL) ?>admin/receipt.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-info">
                                            <i class="fa-solid fa-receipt"></i> Receipt
                                        </a>
                                    <?php elseif (!empty($r['admin_note'])): ?>
                                        <span style="font-size:12.5px; color:var(--text-muted);"><?= e($r['admin_note']) ?></span>
                                    <?php else: ?>
                                        <span class="page-subtitle">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" style="text-align:center; padding:36px;">
                                🌾 No harvest records found for this filter.<br><br>
                                <a href="<?= e(BASE_URL) ?>farmer/add_sale.php" class="btn btn-sm">Submit New Harvest</a>
                            </td>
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
