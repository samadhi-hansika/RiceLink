<?php
require_once __DIR__ . '/../config/app.php';
require_role('farmer');

$userId = current_user_id();
$preselectedType = isset($_GET['type']) ? (int)$_GET['type'] : 0;

$userStmt = $conn->prepare("SELECT phone, address FROM users WHERE user_id = ? LIMIT 1");
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$farmerInfo = $userStmt->get_result()->fetch_assoc() ?: ['phone' => '', 'address' => ''];
$userStmt->close();

$paddyRes = $conn->query("SELECT id, name, grade, price FROM paddy_types WHERE is_active = 1 ORDER BY id ASC");

$pageTitle = 'Sell Harvest - RiceLink';
$activeNav = 'add_sale';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap" style="max-width:860px;">
    <div class="page-header">
        <div>
            <h1>🌾 Sell Paddy Harvest / අස්වැන්න විකුණන්න</h1>
            <p class="page-subtitle">Submit your paddy quantity, quality grade, and pickup details to sell directly to RiceLink.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>farmer/my_sales.php" class="btn btn-outline">My Supplies</a>
    </div>

    <div class="card">
        <form action="<?= e(BASE_URL) ?>farmer/save_sales.php" method="POST">
            <?= csrf_field() ?>

            <div class="form-row">
                <div class="form-group">
                    <label>🌾 Paddy Variety / වී වර්ගය</label>
                    <select name="type" id="paddySelect" required>
                        <option value="">-- Select Paddy Type / වී වර්ගය තෝරන්න --</option>
                        <?php while ($r = $paddyRes->fetch_assoc()): ?>
                            <option value="<?= (int)$r['id'] ?>"
                                    data-price="<?= e((string)$r['price']) ?>"
                                    <?= $preselectedType === (int)$r['id'] ? 'selected' : '' ?>>
                                <?= e($r['name']) ?> (<?= e($r['grade']) ?>) — Rs. <?= number_format((float)$r['price'], 2) ?>/kg
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>🏅 Quality / Moisture Condition</label>
                    <select name="quality_grade" required>
                        <option value="Dry Grade A (14% Moisture)">Dry Grade A (14% Moisture)</option>
                        <option value="Standard Grade">Standard Clean Paddy</option>
                        <option value="Fresh Harvest (Needs Drying)">Fresh Harvest (Needs Drying)</option>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>⚖️ Quantity (Kg) / ප්‍රමාණය</label>
                    <input type="number" id="qtyInput" name="qty" min="1" step="0.5" placeholder="e.g. 250" required>
                </div>

                <div class="form-group">
                    <label>📅 Preferred Pickup / Delivery Date</label>
                    <input type="date" name="pickup_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>

            <div class="kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); margin-bottom:18px;">
                <div class="kpi-card" style="background:#f8fbf9;">
                    <span class="kpi-label">Buying Rate</span>
                    <span class="kpi-value" style="font-size:21px;">Rs. <span id="rateDisplay">0.00</span> / kg</span>
                </div>
                <div class="kpi-card" style="background:#e4f5ea;">
                    <span class="kpi-label">Estimated Payout</span>
                    <span class="kpi-value" style="font-size:21px;">Rs. <span id="totalDisplay">0.00</span></span>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>📞 Contact Phone / දුරකථන අංකය</label>
                    <input type="tel" name="phone" value="<?= e($farmerInfo['phone']) ?>" placeholder="e.g. 077 123 4567" required>
                </div>
            </div>

            <div class="form-group">
                <label>📍 Farm / Pickup Address / ගොවි බිම ලිපිනය</label>
                <textarea name="address" rows="3" placeholder="e.g. Kurunegala, Rideegama, Field No 12" required><?= e($farmerInfo['address']) ?></textarea>
            </div>

            <div class="form-group">
                <label>📝 Notes (Optional)</label>
                <textarea name="notes" rows="2" placeholder="Bag count, road access details for lorry pickup, etc."></textarea>
            </div>

            <button type="submit" class="btn btn-lg btn-block">
                <i class="fa-solid fa-paper-plane"></i> Submit Harvest Offer / ඉදිරිපත් කරන්න
            </button>
        </form>
    </div>
</div>

<script>
const paddySelect = document.getElementById('paddySelect');
const qtyInput = document.getElementById('qtyInput');
const rateDisplay = document.getElementById('rateDisplay');
const totalDisplay = document.getElementById('totalDisplay');

function updateCalc() {
    const opt = paddySelect.options[paddySelect.selectedIndex];
    const price = parseFloat(opt && opt.dataset.price ? opt.dataset.price : 0) || 0;
    const qty = parseFloat(qtyInput.value) || 0;
    rateDisplay.textContent = price.toFixed(2);
    totalDisplay.textContent = (price * qty).toFixed(2);
}

paddySelect.addEventListener('change', updateCalc);
qtyInput.addEventListener('input', updateCalc);
updateCalc();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
