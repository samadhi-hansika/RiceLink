<?php
require_once __DIR__ . '/../config/app.php';
require_role('farmer');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('farmer/add_sale.php');
}

require_csrf_or_redirect('farmer/add_sale.php');

$userId = current_user_id();
$typeId = (int)($_POST['type'] ?? 0);
$qty = (float)($_POST['qty'] ?? 0);
$quality = trim($_POST['quality_grade'] ?? 'Standard Grade');
$phone = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');
$pickupDate = trim($_POST['pickup_date'] ?? '');
$notes = trim($_POST['notes'] ?? '');

if ($typeId <= 0 || $qty <= 0 || $address === '' || $phone === '') {
    set_flash('error', 'Please fill in all required harvest details and enter a valid quantity.');
    redirect('farmer/add_sale.php');
}

// Fetch authoritative active buying rate from DB
$stmt = $conn->prepare("SELECT id, name, price FROM paddy_types WHERE id = ? AND is_active = 1 LIMIT 1");
$stmt->bind_param('i', $typeId);
$stmt->execute();
$paddy = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$paddy) {
    set_flash('error', 'Selected paddy variety is unavailable.');
    redirect('farmer/add_sale.php');
}

$price = (float)$paddy['price'];
$total = round($qty * $price, 2);
$pickupVal = $pickupDate !== '' ? $pickupDate : null;

$ins = $conn->prepare("
    INSERT INTO sales (user_id, paddy_type_id, quantity, price, total, quality_grade, phone, address, pickup_date, notes, status)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
");
$ins->bind_param('iidddsssss', $userId, $typeId, $qty, $price, $total, $quality, $phone, $address, $pickupVal, $notes);

if ($ins->execute()) {
    $ins->close();
    set_flash('success', 'Harvest sale submitted successfully! Admin will review and approve pickup shortly.');
    redirect('farmer/my_sales.php');
} else {
    $ins->close();
    set_flash('error', 'Could not save your harvest submission. Please try again.');
    redirect('farmer/add_sale.php');
}
