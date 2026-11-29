<?php
require_once __DIR__ . '/../config/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

require_csrf_or_redirect('index.php');

$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$redirectAfter = trim($_POST['redirect_to'] ?? '');

if (!isset($_SESSION['attempt'])) {
    $_SESSION['attempt'] = 0;
}
if (!isset($_SESSION['attempt_lock_until'])) {
    $_SESSION['attempt_lock_until'] = 0;
}

if (time() < $_SESSION['attempt_lock_until']) {
    $wait = $_SESSION['attempt_lock_until'] - time();
    set_flash('error', "Too many failed attempts. Please try again in {$wait} seconds.");
    redirect('index.php');
}

if ($email === '' || $password === '') {
    set_flash('error', 'Please enter both email and password.');
    redirect('index.php');
}

$stmt = $conn->prepare("SELECT user_id, name, email, password, role, phone, address FROM users WHERE email = ? LIMIT 1");
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    if (password_verify($password, $row['password'])) {
        $_SESSION['attempt'] = 0;
        $_SESSION['attempt_lock_until'] = 0;
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int)$row['user_id'];
        $_SESSION['name'] = $row['name'];
        $_SESSION['email'] = $row['email'];
        $_SESSION['role'] = $row['role'];
        $_SESSION['phone'] = $row['phone'] ?? '';
        $_SESSION['address'] = $row['address'] ?? '';

        set_flash('success', 'Welcome back, ' . $row['name'] . '!');

        if ($row['role'] === 'customer' && $redirectAfter === 'checkout') {
            redirect('customer/checkout.php');
        }
        if ($row['role'] === 'admin') {
            redirect('admin/dashboard.php');
        } elseif ($row['role'] === 'customer') {
            redirect('customer/dashboard.php');
        } else {
            redirect('farmer/dashboard.php');
        }
    } else {
        $_SESSION['attempt']++;
        if ($_SESSION['attempt'] >= 10) {
            $_SESSION['attempt_lock_until'] = time() + 180;
            $_SESSION['attempt'] = 0;
        }
        set_flash('error', 'Incorrect password. Please try again.');
        redirect('index.php');
    }
} else {
    $_SESSION['attempt']++;
    if ($_SESSION['attempt'] >= 10) {
        $_SESSION['attempt_lock_until'] = time() + 180;
        $_SESSION['attempt'] = 0;
    }
    set_flash('error', 'No account found with that email address.');
    redirect('index.php');
}
