<?php
require_once __DIR__ . '/../config/app.php';
require_role(['admin', 'farmer']);

$id = (int)($_GET['id'] ?? 0);
$role = current_user_role();
$userId = current_user_id();

if ($role === 'admin') {
    $stmt = $conn->prepare("
        SELECT s.*, u.name AS farmer_name, u.email AS farmer_email, u.phone AS farmer_phone, p.name AS paddy_name
        FROM sales s
        LEFT JOIN users u ON s.user_id = u.user_id
        LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
        WHERE s.id = ? LIMIT 1
    ");
    $stmt->bind_param('i', $id);
} else {
    $stmt = $conn->prepare("
        SELECT s.*, u.name AS farmer_name, u.email AS farmer_email, u.phone AS farmer_phone, p.name AS paddy_name
        FROM sales s
        LEFT JOIN users u ON s.user_id = u.user_id
        LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
        WHERE s.id = ? AND s.user_id = ? LIMIT 1
    ");
    $stmt->bind_param('ii', $id, $userId);
}

$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || $row['status'] !== 'Paid') {
    set_flash('error', 'Paid receipt not found.');
    redirect($role === 'admin' ? 'admin/dashboard.php' : 'farmer/my_sales.php');
}

$receiptNumber = sprintf('RL-PAY-%05d', (int)$row['id']);
$paidAt = $row['paid_at'] ? date('Y-m-d H:i', strtotime($row['paid_at'])) : date('Y-m-d H:i');

$pageTitle = 'Payment Receipt ' . $receiptNumber . ' - RiceLink';
$activeNav = $role === 'admin' ? 'admin/dashboard' : 'my_sales';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap" style="max-width:820px;">
    <div class="page-header no-print">
        <div>
            <h1>🧾 Official Farmer Payment Receipt</h1>
            <p class="page-subtitle">Receipt #<?= e($receiptNumber) ?></p>
        </div>
        <div style="display:flex; gap:10px;">
            <a href="<?= e(BASE_URL . ($role === 'admin' ? 'admin/dashboard.php' : 'farmer/my_sales.php')) ?>" class="btn btn-outline">← Back</a>
            <button type="button" onclick="window.print()" class="btn btn-info"><i class="fa-solid fa-print"></i> Print / Save as PDF</button>
        </div>
    </div>

    <div class="card" style="padding:34px;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px; border-bottom:2px solid var(--primary); padding-bottom:18px; margin-bottom:22px;">
            <div>
                <h2 style="color:var(--primary); font-size:26px;">🌾 RiceLink Procurement</h2>
                <p class="page-subtitle">Official Farmer Harvest Payment Voucher</p>
                <p style="font-size:13px; color:var(--text-muted);">No. 120, Mill Road, Kurunegala &bull; support@ricelink.lk</p>
            </div>
            <div style="text-align:right;">
                <span class="badge badge-paid" style="font-size:15px; padding:7px 16px;">PAID</span>
                <div style="margin-top:8px;"><strong>Receipt No:</strong> <?= e($receiptNumber) ?></div>
                <div><strong>Paid At:</strong> <?= e($paidAt) ?></div>
            </div>
        </div>

        <div class="grid-2" style="margin-bottom:22px;">
            <div>
                <h4 style="color:var(--primary); margin-bottom:6px;">Paid To (Farmer)</h4>
                <p><strong>Name:</strong> <?= e($row['farmer_name']) ?></p>
                <p><strong>Email:</strong> <?= e($row['farmer_email']) ?></p>
                <p><strong>Phone:</strong> <?= e($row['phone'] ?: $row['farmer_phone'] ?: '-') ?></p>
            </div>
            <div>
                <h4 style="color:var(--primary); margin-bottom:6px;">Collection &amp; Stock Details</h4>
                <p><strong>Pickup Address:</strong> <?= e($row['address'] ?: '-') ?></p>
                <p><strong>Quality Grade:</strong> <?= e($row['quality_grade'] ?: 'Standard') ?></p>
                <p><strong>Warehouse Stock Status:</strong> <?= (int)$row['stock_added'] === 1 ? 'Added to Inventory' : 'Processed' ?></p>
            </div>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th>Paddy Variety</th>
                    <th>Quantity</th>
                    <th>Rate per kg</th>
                    <th>Total Paid</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong><?= e($row['paddy_name']) ?></strong></td>
                    <td><?= number_format((float)$row['quantity'], 2) ?> kg</td>
                    <td><?= money_fmt($row['price']) ?></td>
                    <td><strong style="font-size:17px; color:var(--primary);"><?= money_fmt($row['total']) ?></strong></td>
                </tr>
            </tbody>
        </table>

        <div style="margin-top:26px; padding-top:16px; border-top:1px dashed var(--border); display:flex; justify-content:space-between; flex-wrap:wrap; gap:12px; font-size:13px; color:var(--text-muted);">
            <div>Reference: Harvest Sale #<?= (int)$row['id'] ?></div>
            <div>Authorized Digital Voucher — RiceLink Sri Lanka</div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
