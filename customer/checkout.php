<?php
require_once __DIR__ . '/../config/app.php';
require_role('customer');

$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    set_flash('warning', 'Your cart is empty. Add rice varieties before checking out.');
    redirect('shop.php');
}

$userId = current_user_id();
$uStmt = $conn->prepare("SELECT name, email, phone, address FROM users WHERE user_id = ? LIMIT 1");
$uStmt->bind_param('i', $userId);
$uStmt->execute();
$customer = $uStmt->get_result()->fetch_assoc() ?: ['name' => '', 'email' => '', 'phone' => '', 'address' => ''];
$uStmt->close();

$ids = array_map('intval', array_keys($cart));
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));

$stmt = $conn->prepare("SELECT id, name, selling_price, stock_kg, min_order_kg, is_active FROM paddy_types WHERE id IN ({$placeholders})");
$stmt->bind_param($types, ...$ids);
$stmt->execute();
$res = $stmt->get_result();

$byId = [];
while ($row = $res->fetch_assoc()) {
    $byId[(int)$row['id']] = $row;
}
$stmt->close();

$items = [];
$subtotal = 0.0;
$totalKg = 0.0;
foreach ($cart as $pid => $qty) {
    $pid = (int)$pid;
    $qty = (float)$qty;
    if (!isset($byId[$pid]) || (int)$byId[$pid]['is_active'] !== 1) {
        continue;
    }
    $p = $byId[$pid];
    $line = round($qty * (float)$p['selling_price'], 2);
    $subtotal += $line;
    $totalKg += $qty;
    $items[] = ['product' => $p, 'qty' => $qty, 'line_total' => $line];
}

if (empty($items)) {
    $_SESSION['cart'] = [];
    set_flash('error', 'No valid items in your cart.');
    redirect('shop.php');
}

$districts = [
    'Colombo', 'Gampaha', 'Kalutara', 'Kurunegala', 'Kandy',
    'Galle', 'Matara', 'Hambantota', 'Anuradhapura', 'Polonnaruwa',
    'Matale', 'Nuwara Eliya', 'Kegalle', 'Ratnapura', 'Puttalam',
    'Badulla', 'Monaragala', 'Ampara', 'Batticaloa', 'Trincomalee',
    'Jaffna', 'Kilinochchi', 'Mannar', 'Vavuniya', 'Mullaitivu'
];

$defaultDistrict = 'Colombo';
$deliveryFee = delivery_fee_for($subtotal, 'Delivery', $defaultDistrict);

$pageTitle = 'Home Delivery Checkout - RiceLink';
$activeNav = 'cart';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>🚚 Home Delivery Checkout / ගෙදරටම ගෙන්වා ගැනීම</h1>
            <p class="page-subtitle">Enter your doorstep delivery address, district, and preferred time slot.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>customer/cart.php" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Back to Cart</a>
    </div>

    <div class="grid-2" style="grid-template-columns:1.35fr 1fr; align-items:start;">
        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-house-chimney"></i> Doorstep Delivery &amp; Payment Details</h3>
            <form action="<?= e(BASE_URL) ?>customer/place_order.php" method="POST">
                <?= csrf_field() ?>

                <div class="form-row">
                    <div class="form-group">
                        <label>Recipient Full Name / ලබන්නාගේ නම</label>
                        <input type="text" name="recipient_name" value="<?= e($customer['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Mobile Number / දුරකථන අංකය</label>
                        <input type="tel" name="phone" value="<?= e($customer['phone']) ?>" placeholder="071 987 6543" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Fulfillment Option</label>
                        <select name="delivery_method" id="deliveryMethod" required>
                            <option value="Delivery">🚚 Home Delivery (To Your Doorstep)</option>
                            <option value="Pickup">🏪 Mill Pickup (Kurunegala Central Mill - Free)</option>
                        </select>
                    </div>
                    <div class="form-group" id="districtGroup">
                        <label>District / දිස්ත්‍රික්කය</label>
                        <select name="district" id="districtSelect" required>
                            <?php foreach ($districts as $dist): ?>
                                <option value="<?= e($dist) ?>" <?= $dist === $defaultDistrict ? 'selected' : '' ?>><?= e($dist) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Preferred Delivery Time Slot</label>
                        <select name="delivery_slot" required>
                            <option value="Morning (8:00 AM - 12:00 PM)">🌅 Morning (8:00 AM – 12:00 PM)</option>
                            <option value="Afternoon (12:00 PM - 5:00 PM)">☀️ Afternoon (12:00 PM – 5:00 PM)</option>
                            <option value="Evening (5:00 PM - 8:00 PM)">🌆 Evening (5:00 PM – 8:00 PM)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Payment Method</label>
                        <select name="payment_method" required>
                            <option value="Cash on Delivery">💵 Cash on Delivery (ගෙදරට ලැබුණු පසු ගෙවන්න)</option>
                            <option value="Bank Transfer">🏦 Bank Transfer</option>
                            <option value="Card">💳 Card Payment (Online)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label>Home Address &amp; Landmark / නිවසේ ලිපිනය</label>
                    <textarea name="delivery_address" rows="3" placeholder="House No, Street Name, Town &amp; Nearest Landmark" required><?= e($customer['address']) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Promo Code (Optional)</label>
                    <input type="text" name="promo_code" placeholder="Enter voucher or promo code if you have one">
                </div>

                <div class="form-group">
                    <label>Delivery Instructions (Optional)</label>
                    <textarea name="notes" rows="2" placeholder="e.g. Call before arriving at gate, pack in 10kg bags..."></textarea>
                </div>

                <button type="submit" class="btn btn-daraz btn-lg btn-block">
                    <i class="fa-solid fa-truck-fast"></i> Confirm Home Delivery Order (<span id="checkoutTotalBtn"><?= money_fmt($subtotal + $deliveryFee) ?></span>)
                </button>
            </form>
        </div>

        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-basket-shopping"></i> Order Summary</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Variety</th>
                        <th>Qty</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $entry): ?>
                        <tr>
                            <td><strong><?= e($entry['product']['name']) ?></strong></td>
                            <td><?= number_format($entry['qty'], 1) ?> kg</td>
                            <td><strong><?= money_fmt($entry['line_total']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="margin-top:18px; display:flex; flex-direction:column; gap:9px; font-size:15px;">
                <div style="display:flex; justify-content:space-between;">
                    <span>Total Weight:</span>
                    <strong><?= number_format($totalKg, 1) ?> kg</strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span>Items Subtotal:</span>
                    <strong><?= money_fmt($subtotal) ?></strong>
                </div>
                <div style="display:flex; justify-content:space-between;">
                    <span>Home Delivery Fee:</span>
                    <strong id="feeDisplay"><?= money_fmt($deliveryFee) ?></strong>
                </div>
                <?php if ($subtotal < 15000): ?>
                    <div style="font-size:12.5px; color:var(--success); background:var(--success-bg); padding:8px 10px; border-radius:8px;">
                        💡 Add <?= money_fmt(15000 - $subtotal) ?> more to unlock <strong>FREE Islandwide Delivery</strong>!
                    </div>
                <?php else: ?>
                    <div style="font-size:12.5px; color:var(--success); background:var(--success-bg); padding:8px 10px; border-radius:8px;">
                        🎉 You unlocked <strong>FREE Islandwide Home Delivery</strong>!
                    </div>
                <?php endif; ?>
                <hr style="border:none; border-top:1px solid var(--border);">
                <div style="display:flex; justify-content:space-between; font-size:20px; color:var(--primary);">
                    <strong>Grand Total:</strong>
                    <strong id="grandDisplay"><?= money_fmt($subtotal + $deliveryFee) ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const subtotal = <?= json_encode($subtotal) ?>;
const expressZones = ['Colombo', 'Gampaha', 'Kurunegala', 'Kandy', 'Kalutara'];
const methodSel = document.getElementById('deliveryMethod');
const districtSel = document.getElementById('districtSelect');
const districtGroup = document.getElementById('districtGroup');
const feeDisplay = document.getElementById('feeDisplay');
const grandDisplay = document.getElementById('grandDisplay');
const btnTotal = document.getElementById('checkoutTotalBtn');

function updateFee() {
    let fee = 0;
    const isPickup = methodSel.value === 'Pickup';
    districtGroup.style.opacity = isPickup ? '0.5' : '1';
    if (!isPickup && subtotal > 0 && subtotal < 15000) {
        fee = expressZones.includes(districtSel.value) ? 350 : 500;
    }
    const grand = subtotal + fee;
    const fmt = n => 'Rs. ' + n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    feeDisplay.textContent = fmt(fee);
    grandDisplay.textContent = fmt(grand);
    btnTotal.textContent = fmt(grand);
}
methodSel.addEventListener('change', updateFee);
districtSel.addEventListener('change', updateFee);
updateFee();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
