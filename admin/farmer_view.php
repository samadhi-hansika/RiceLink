<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

$id = (int)($_GET['id'] ?? 0);

$uStmt = $conn->prepare("SELECT user_id, name, email, phone, address, created_at FROM users WHERE user_id = ? AND role = 'farmer' LIMIT 1");
$uStmt->bind_param('i', $id);
$uStmt->execute();
$user = $uStmt->get_result()->fetch_assoc();
$uStmt->close();

if (!$user) {
    set_flash('error', 'Farmer not found.');
    redirect('admin/farmers.php');
}

$sStmt = $conn->prepare("
    SELECT s.*, p.name AS paddy_name
    FROM sales s
    LEFT JOIN paddy_types p ON s.paddy_type_id = p.id
    WHERE s.user_id = ?
    ORDER BY s.id DESC
");
$sStmt->bind_param('i', $id);
$sStmt->execute();
$sales = $sStmt->get_result();

$pageTitle = 'Farmer Details - ' . $user['name'];
$activeNav = 'admin/farmers';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>👨‍🌾 <?= e($user['name']) ?></h1>
            <p class="page-subtitle">Farmer profile &amp; complete harvest supply history.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>admin/farmers.php" class="btn btn-outline">← Back to Farmers</a>
    </div>

    <div class="card">
        <h3 class="card-title"><i class="fa-solid fa-id-badge"></i> Farmer Profile</h3>
        <div class="grid-2">
            <div>
                <p><strong>Email:</strong> <?= e($user['email']) ?></p>
                <p><strong>Phone:</strong> <?= e($user['phone'] ?: 'Not provided') ?></p>
            </div>
            <div>
                <p><strong>Address:</strong> <?= e($user['address'] ?: 'Not provided') ?></p>
                <p><strong>Joined:</strong> <?= $user['created_at'] ? e(date('Y-m-d', strtotime($user['created_at']))) : '-' ?></p>
            </div>
        </div>
    </div>

    <div class="card">
        <h3 class="card-title"><i class="fa-solid fa-boxes-packing"></i> Harvest Records</h3>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Paddy</th>
                        <th>Grade</th>
                        <th>Qty</th>
                        <th>Total</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($sales->num_rows > 0): ?>
                        <?php while ($s = $sales->fetch_assoc()):
                            $st = $s['status'];
                            $badgeCls = 'badge-pending';
                            if ($st === 'Approved') $badgeCls = 'badge-approved';
                            elseif ($st === 'Paid') $badgeCls = 'badge-paid';
                            elseif ($st === 'Rejected') $badgeCls = 'badge-rejected';
                        ?>
                            <tr>
                                <td>#<?= (int)$s['id'] ?></td>
                                <td><strong><?= e($s['paddy_name'] ?? '-') ?></strong></td>
                                <td><?= e($s['quality_grade'] ?? 'Standard') ?></td>
                                <td><?= number_format((float)$s['quantity'], 1) ?> kg</td>
                                <td><strong><?= money_fmt($s['total']) ?></strong></td>
                                <td><?= $s['created_at'] ? e(date('Y-m-d', strtotime($s['created_at']))) : '-' ?></td>
                                <td><span class="badge <?= $badgeCls ?>"><?= e($st) ?></span></td>
                                <td>
                                    <?php if ($st === 'Paid'): ?>
                                        <a href="<?= e(BASE_URL) ?>admin/receipt.php?id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline">Receipt</a>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="8" style="text-align:center; padding:28px;">No harvest records yet.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$sStmt->close();
include __DIR__ . '/../includes/footer.php';
?>
