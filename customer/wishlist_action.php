<?php
require_once __DIR__ . '/../config/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('shop.php');
}

$returnTo = trim($_POST['return_to'] ?? 'shop.php');
require_csrf_or_redirect($returnTo);

if (!is_logged_in()) {
    set_flash('info', 'Please sign in as a Customer to save items to your Wishlist.');
    redirect('index.php#loginBox');
}

if (current_user_role() !== 'customer') {
    set_flash('warning', 'Wishlist is available for Customer accounts.');
    redirect($returnTo);
}

$uid = current_user_id();
$pid = (int)($_POST['paddy_id'] ?? 0);

if ($pid > 0) {
    $chk = $conn->prepare("SELECT id FROM wishlist WHERE user_id = ? AND paddy_type_id = ? LIMIT 1");
    $chk->bind_param('ii', $uid, $pid);
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($existing) {
        $del = $conn->prepare("DELETE FROM wishlist WHERE id = ?");
        $wid = (int)$existing['id'];
        $del->bind_param('i', $wid);
        $del->execute();
        $del->close();
        set_flash('success', 'Removed item from your Wishlist.');
    } else {
        $ins = $conn->prepare("INSERT IGNORE INTO wishlist (user_id, paddy_type_id) VALUES (?, ?)");
        $ins->bind_param('ii', $uid, $pid);
        $ins->execute();
        $ins->close();
        set_flash('success', 'Saved item to your Wishlist.');
    }
}

redirect($returnTo);
