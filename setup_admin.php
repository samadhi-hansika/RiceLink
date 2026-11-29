<?php
require_once __DIR__ . '/config/app.php';

if (has_admin_account($conn)) {
    set_flash('error', 'Administrator setup is locked because an admin account already exists.');
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('setup_admin.php');

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Please enter a valid name and email address.');
        redirect('setup_admin.php');
    }
    if (strlen($password) < 8 || $password !== $confirm) {
        set_flash('error', 'Password must be at least 8 characters and match confirmation.');
        redirect('setup_admin.php');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name, email, password, role, phone, address) VALUES (?, ?, ?, 'admin', ?, ?)");
    $stmt->bind_param('sssss', $name, $email, $hash, $phone, $address);

    if ($stmt->execute()) {
        $adminId = (int)$stmt->insert_id;
        $stmt->close();

        session_regenerate_id(true);
        $_SESSION['user_id'] = $adminId;
        $_SESSION['name'] = $name;
        $_SESSION['email'] = $email;
        $_SESSION['role'] = 'admin';
        $_SESSION['phone'] = $phone;
        $_SESSION['address'] = $address;

        set_flash('success', 'Administrator account created! Setup is now permanently locked.');
        redirect('admin/dashboard.php');
    } else {
        $stmt->close();
        set_flash('error', 'Could not create administrator account.');
        redirect('setup_admin.php');
    }
}

$pageTitle = 'Initial Admin Setup - RiceLink';
include __DIR__ . '/includes/header.php';
?>

<div class="page-wrap" style="max-width:560px;">
    <div class="card">
        <h2 style="color:var(--primary); margin-bottom:6px;">🔐 First-Time Administrator Setup</h2>
        <p class="page-subtitle" style="margin-bottom:20px;">
            Create your live RiceLink Administrator account. This setup page automatically locks once created.
        </p>

        <form method="POST">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Administrator Name</label>
                <input type="text" name="name" placeholder="Full Name" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Admin Email</label>
                    <input type="email" name="email" placeholder="admin@yourdomain.com" required>
                </div>
                <div class="form-group">
                    <label>Phone</label>
                    <input type="tel" name="phone" placeholder="077 123 4567" required>
                </div>
            </div>
            <div class="form-group">
                <label>Mill / Office Address</label>
                <input type="text" name="address" placeholder="Central Mill Address" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Password (min 8 chars)</label>
                    <input type="password" name="password" minlength="8" required>
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <input type="password" name="confirm_password" minlength="8" required>
                </div>
            </div>
            <button type="submit" class="btn btn-lg btn-block">Create Administrator Account</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
