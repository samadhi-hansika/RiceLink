<?php
require_once __DIR__ . '/../config/app.php';

$cart = $_SESSION['cart'] ?? [];
$items = [];
$subtotal = 0.0;
$totalKg = 0.0;

if (!empty($cart)) {
    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $stmt = $conn->prepare("SELECT id, name, grade, selling_price, stock_kg, min_order_kg, is_active FROM paddy_types WHERE id IN ({$placeholders})");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $res = $stmt->get_result();

    $byId = [];
    while ($row = $res->fetch_assoc()) {
        $byId[(int)$row['id']] = $row;
    }
    $stmt->close();

    foreach ($cart as $pid => $qty) {
        $pid = (int)$pid;
        $qty = (float)$qty;
        if (!isset($byId[$pid]) || (int)$byId[$pid]['is_active'] !== 1) {
            unset($_SESSION['cart'][$pid]);
            continue;
        }
        $p = $byId[$pid];
        $lineTotal = round($qty * (float)$p['selling_price'], 2);
        $subtotal += $lineTotal;
        $totalKg += $qty;
        $items[] = [
            'product' => $p,
            'qty' => $qty,
            'line_total' => $lineTotal,
        ];
    }
}

$freeThreshold = 15000.0;
$freePct = min(100, round(($subtotal / $freeThreshold) * 100));

$pageTitle = 'Shopping Cart - RiceLink';
$activeNav = 'cart';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>🛒 Shopping Cart</h1>
            <p class="page-subtitle">Review your items before proceeding to doorstep home delivery checkout.</p>
        </div>
        <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Continue Shopping</a>
    </div>

    <?php if (!empty($items)): ?>
        <div class="card" style="padding:16px 22px; background:#f8fbf9;">
            <div style="display:flex; justify-content:space-between; font-size:13.5px; font-weight:700;">
                <?php if ($subtotal >= $freeThreshold): ?>
                    <span style="color:var(--success);">🎉 You qualify for FREE Islandwide Home Delivery!</span>
                <?php else: ?>
                    <span>🚚 Add <strong><?= money_fmt($freeThreshold - $subtotal) ?></strong> more to get <strong>FREE Home Delivery</strong></span>
                <?php endif; ?>
                <span><?= $freePct ?>%</span>
            </div>
            <div class="stock-bar-bg" style="height:8px; margin-top:8px;">
                <div class="stock-bar-fill" style="width:<?= $freePct ?>%;"></div>
            </div>
        </div>

        <div class="grid-2" style="grid-template-columns:1.6fr 1fr; align-items:start;">
            <div class="card">
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Price / kg</th>
                                <th>Quantity (kg)</th>
                                <th>Subtotal</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $entry):
                                $p = $entry['product'];
                                $stock = (float)$p['stock_kg'];
                                $minOrder = (float)$p['min_order_kg'];
                            ?>
                                <tr>
                                    <td>
                                        <a href="<?= e(BASE_URL) ?>product.php?id=<?= (int)$p['id'] ?>" style="text-decoration:none; color:var(--primary);">
                                            <strong><?= e($p['name']) ?></strong>
                                        </a><br>
                                        <span class="page-subtitle" style="font-size:12px;">
                                            <?= e($p['grade']) ?> &bull; Available: <?= number_format($stock, 1) ?> kg
                                        </span>
                                    </td>
                                    <td><?= money_fmt($p['selling_price']) ?></td>
                                    <td>
                                        <form action="<?= e(BASE_URL) ?>customer/cart_action.php" method="POST" style="display:flex; gap:6px; align-items:center;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="update">
                                            <input type="hidden" name="paddy_id" value="<?= (int)$p['id'] ?>">
                                            <input type="number" name="qty" min="<?= e((string)$minOrder) ?>" max="<?= e((string)$stock) ?>" step="0.5" value="<?= e((string)$entry['qty']) ?>" style="width:88px;" required>
                                            <button type="submit" class="btn btn-sm btn-outline">Update</button>
                                        </form>
                                    </td>
                                    <td><strong><?= money_fmt($entry['line_total']) ?></strong></td>
                                    <td>
                                        <form action="<?= e(BASE_URL) ?>customer/cart_action.php" method="POST">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="paddy_id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="Remove">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:16px; display:flex; justify-content:flex-end;">
                    <form action="<?= e(BASE_URL) ?>customer/cart_action.php" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="clear">
                        <button type="submit" class="btn btn-sm btn-secondary">Clear Cart</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <h3 class="card-title"><i class="fa-solid fa-receipt"></i> Order Summary</h3>
                <div style="margin:16px 0; display:flex; flex-direction:column; gap:10px; font-size:15px;">
                    <div style="display:flex; justify-content:space-between;">
                        <span>Total Weight:</span>
                        <strong><?= number_format($totalKg, 1) ?> kg</strong>
                    </div>
                    <div style="display:flex; justify-content:space-between;">
                        <span>Items Subtotal:</span>
                        <strong><?= money_fmt($subtotal) ?></strong>
                    </div>
                    <div style="display:flex; justify-content:space-between; color:var(--text-muted); font-size:13.5px;">
                        <span>Home Delivery:</span>
                        <span><?= $subtotal >= 15000 ? 'FREE' : 'From Rs. 350.00' ?></span>
                    </div>
                    <hr style="border:none; border-top:1px solid var(--border);">
                    <div style="display:flex; justify-content:space-between; font-size:18px; color:var(--primary);">
                        <strong>Estimated Total:</strong>
                        <strong><?= money_fmt($subtotal + delivery_fee_for($subtotal, 'Delivery')) ?></strong>
                    </div>
                </div>

                <?php if (current_user_role() === 'customer'): ?>
                    <a href="<?= e(BASE_URL) ?>customer/checkout.php" class="btn btn-daraz btn-lg btn-block">
                        Proceed to Checkout <i class="fa-solid fa-arrow-right"></i>
                    </a>
                <?php elseif (!is_logged_in()): ?>
                    <a href="<?= e(BASE_URL) ?>index.php?next=checkout#loginBox" class="btn btn-daraz btn-lg btn-block" style="margin-bottom:10px;">
                        <i class="fa-solid fa-right-to-bracket"></i> Sign In to Checkout
                    </a>
                    <p class="page-subtitle" style="text-align:center; font-size:13px;">
                        New customer? Register on the home page to complete your order.
                    </p>
                <?php else: ?>
                    <div class="alert alert-warning" style="margin:0;">
                        Please sign in with a Customer account to complete checkout.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="card" style="text-align:center; padding:48px;">
            <h3>Your cart is empty</h3>
            <p class="page-subtitle" style="margin:8px 0 20px;">Explore fresh rice varieties in the RiceLink Store.</p>
            <a href="<?= e(BASE_URL) ?>shop.php" class="btn btn-lg"><i class="fa-solid fa-store"></i> Shop Now</a>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
