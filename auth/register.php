<?php
require_once __DIR__ . '/../config/app.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

require_csrf_or_redirect('index.php');

$name = trim($_POST['name'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$phone = trim($_POST['phone'] ?? '');
$address = trim($_POST['address'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
$role = $_POST['role'] ?? 'farmer';

// Never allow admin self-registration
if (!in_array($role, ['farmer', 'customer'], true)) {
    $role = 'farmer';
}

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    set_flash('error', 'Please enter a valid full name and email address.');
    redirect('index.php');
}

if (strlen($password) < 6) {
    set_flash('error', 'Password must be at least 6 characters long.');
    redirect('index.php');
}

if ($confirmPassword !== '' && $password !== $confirmPassword) {
    set_flash('error', 'Passwords do not match.');
    redirect('index.php');
}

// Check duplicate email
$chk = $conn->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
$chk->bind_param('s', $email);
$chk->execute();
if ($chk->get_result()->fetch_assoc()) {
    $chk->close();
    set_flash('error', 'An account with this email already exists. Please log in.');
    redirect('index.php');
}
$chk->close();

$hashed = password_hash($password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("INSERT INTO users (name, email, password, role, phone, address) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->bind_param('ssssss', $name, $email, $hashed, $role, $phone, $address);

if ($stmt->execute()) {
    $newUserId = (int)$stmt->insert_id;
    $stmt->close();

    session_regenerate_id(true);
    $_SESSION['user_id'] = $newUserId;
    $_SESSION['name'] = $name;
    $_SESSION['email'] = $email;
    $_SESSION['role'] = $role;
    $_SESSION['phone'] = $phone;
    $_SESSION['address'] = $address;

    set_flash('success', 'Account created successfully! Welcome to RiceLink.');
    if ($role === 'customer') {
        if (!empty($_SESSION['cart'])) {
            redirect('customer/cart.php');
        }
        redirect('shop.php');
    }
    redirect('farmer/dashboard.php');
} else {
    $stmt->close();
    set_flash('error', 'Registration failed. Please try again.');
    redirect('index.php');
}
