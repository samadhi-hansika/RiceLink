<?php
require_once __DIR__ . '/../config/app.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/dashboard.php');
}

require_csrf_or_redirect('admin/dashboard.php');

$id = (int)($_POST['id'] ?? 0);
$newStatus = $_POST['status'] ?? '';
$adminNote = trim($_POST['admin_note'] ?? '');

$allowed = ['Pending', 'Approved', 'Rejected', 'Paid'];
if ($id <= 0 || !in_array($newStatus, $allowed, true)) {
    set_flash('error', 'Invalid status update request.');
    redirect('admin/dashboard.php');
}

$adminId = current_user_id();
$conn->begin_transaction();

try {
    $stmt = $conn->prepare("SELECT id, paddy_type_id, quantity, status, stock_added FROM sales WHERE id = ? FOR UPDATE");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $sale = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$sale) {
        throw new RuntimeException('Harvest record not found.');
    }

    if ($newStatus === 'Paid') {
        if ((int)$sale['stock_added'] === 0) {
            $paddyId = (int)$sale['paddy_type_id'];
            $qty = (float)$sale['quantity'];

            $pStmt = $conn->prepare("SELECT stock_kg FROM paddy_types WHERE id = ? FOR UPDATE");
            $pStmt->bind_param('i', $paddyId);
            $pStmt->execute();
            $pRow = $pStmt->get_result()->fetch_assoc();
            $pStmt->close();

            if ($pRow) {
                $newStock = round((float)$pRow['stock_kg'] + $qty, 2);
                $updP = $conn->prepare("UPDATE paddy_types SET stock_kg = ? WHERE id = ?");
                $updP->bind_param('di', $newStock, $paddyId);
                $updP->execute();
                $updP->close();

                log_stock_movement(
                    $conn,
                    $paddyId,
                    'PURCHASE_IN',
                    $qty,
                    $newStock,
                    'farmer_sale',
                    $id,
                    "Farmer Harvest Purchase #{$id} Paid",
                    $adminId
                );
            }
        }

        $noteVal = $adminNote !== '' ? $adminNote : 'Verified & Paid. Added to warehouse stock.';
        $updS = $conn->prepare("UPDATE sales SET status = 'Paid', stock_added = 1, paid_at = NOW(), admin_note = ? WHERE id = ?");
        $updS->bind_param('si', $noteVal, $id);
        $updS->execute();
        $updS->close();

        set_flash('success', "Harvest #{$id} marked as Paid and {$sale['quantity']} kg added to warehouse stock.");
    } else {
        $noteVal = $adminNote !== '' ? $adminNote : ($newStatus === 'Approved' ? 'Approved for collection.' : ($newStatus === 'Rejected' ? 'Rejected by admin.' : null));
        $updS = $conn->prepare("UPDATE sales SET status = ?, admin_note = ? WHERE id = ?");
        $updS->bind_param('ssi', $newStatus, $noteVal, $id);
        $updS->execute();
        $updS->close();

        set_flash('success', "Harvest #{$id} status updated to {$newStatus}.");
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    set_flash('error', $e->getMessage());
}

redirect('admin/dashboard.php');
