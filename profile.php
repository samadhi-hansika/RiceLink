<?php
require_once __DIR__ . '/config/app.php';
require_login();

$userId = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('profile.php');

    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if ($name === '') {
            set_flash('error', 'Name cannot be empty.');
            redirect('profile.php');
        }

        $stmt = $conn->prepare("UPDATE users SET name = ?, phone = ?, address = ? WHERE user_id = ?");
        $stmt->bind_param('sssi', $name, $phone, $address, $userId);
        $stmt->execute();
        $stmt->close();

        $_SESSION['name'] = $name;
        $_SESSION['phone'] = $phone;
        $_SESSION['address'] = $address;

        set_flash('success', 'Profile updated successfully.');
        redirect('profile.php');
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($current, $row['password'])) {
            set_flash('error', 'Current password is incorrect.');
            redirect('profile.php');
        }
        if (strlen($newPass) < 6 || $newPass !== $confirm) {
            set_flash('error', 'New passwords must match and be at least 6 characters.');
            redirect('profile.php');
        }

        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
        $upd->bind_param('si', $hash, $userId);
        $upd->execute();
        $upd->close();

        set_flash('success', 'Password changed successfully.');
        redirect('profile.php');
    }
}

$stmt = $conn->prepare("SELECT user_id, name, email, role, phone, address, created_at FROM users WHERE user_id = ? LIMIT 1");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$pageTitle = 'My Profile - RiceLink';
$activeNav = 'profile';
include __DIR__ . '/includes/header.php';
?>

<div class="page-wrap">
    <div class="page-header">
        <div>
            <h1>👤 Account Profile</h1>
            <p class="page-subtitle">Manage your contact details, default pickup/delivery address, and password.</p>
        </div>
        <span class="badge badge-approved">Role: <?= e(ucfirst($user['role'])) ?></span>
    </div>

    <div class="grid-2">
        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-id-card"></i> Personal &amp; Contact Details</h3>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">

                <div class="form-group">
                    <label>Full Name / සම්පූර්ණ නම</label>
                    <input type="text" name="name" value="<?= e($user['name']) ?>" required>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" value="<?= e($user['email']) ?>" disabled>
                </div>

                <div class="form-group">
                    <label>Phone Number / දුරකථන අංකය</label>
                    <input type="tel" name="phone" value="<?= e($user['phone']) ?>" placeholder="e.g. 077 123 4567" required>
                </div>

                <div class="form-group">
                    <label>Default Address / ලිපිනය</label>
                    <textarea name="address" rows="3" placeholder="Farm / Pickup or Delivery Address" required><?= e($user['address']) ?></textarea>
                </div>

                <button type="submit" class="btn btn-block">💾 Save Changes</button>
            </form>
        </div>

        <div class="card">
            <h3 class="card-title"><i class="fa-solid fa-lock"></i> Security &amp; Password</h3>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>
                </div>

                <div class="form-group">
                    <label>New Password (min 6 characters)</label>
                    <input type="password" name="new_password" minlength="6" required>
                </div>

                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" minlength="6" required>
                </div>

                <button type="submit" class="btn btn-secondary btn-block">🔑 Update Password</button>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
