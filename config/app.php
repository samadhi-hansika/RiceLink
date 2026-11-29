<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Compute dynamic BASE_URL pointing to the project root (e.g. "/RiceLink/RiceLink/" or "/").
 */
function ricelink_base_url(): string
{
    static $baseUrl = null;
    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

    if ($docRoot !== '' && $appRoot !== '' && stripos($appRoot, $docRoot) === 0) {
        $relative = trim(substr($appRoot, strlen($docRoot)), '/');
        $baseUrl = $relative === '' ? '/' : '/' . $relative . '/';
    } else {
        $baseUrl = '/';
    }

    return $baseUrl;
}

if (!defined('BASE_URL')) {
    define('BASE_URL', ricelink_base_url());
}

require_once __DIR__ . '/db.php';

function e(?string $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function money_fmt($amount): string
{
    return 'Rs. ' . number_format((float)$amount, 2);
}

function redirect(string $path): void
{
    if (preg_match('#^https?://#i', $path) || strpos($path, '/') === 0) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . BASE_URL . ltrim($path, '/'));
    }
    exit();
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $posted = $_POST['csrf_token'] ?? '';
    $stored = $_SESSION['csrf_token'] ?? '';
    return $posted !== '' && $stored !== '' && hash_equals($stored, $posted);
}

function require_csrf_or_redirect(string $fallbackPath): void
{
    if (!verify_csrf()) {
        set_flash('error', 'Security verification failed. Please try again.');
        redirect($fallbackPath);
    }
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function current_user_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

function is_logged_in(): bool
{
    return current_user_id() !== null;
}

function require_login(string $redirectTo = 'index.php'): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        redirect($redirectTo);
    }
}

/**
 * @param string|array $roles
 */
function require_role($roles): void
{
    require_login();
    $allowed = is_array($roles) ? $roles : [$roles];
    $role = current_user_role();
    if (!in_array($role, $allowed, true)) {
        set_flash('error', 'Access denied for your account role.');
        if ($role === 'admin') {
            redirect('admin/dashboard.php');
        } elseif ($role === 'farmer') {
            redirect('farmer/dashboard.php');
        } elseif ($role === 'customer') {
            redirect('customer/dashboard.php');
        }
        redirect('index.php');
    }
}

function cart_count(): int
{
    if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }
    return count($_SESSION['cart']);
}

function delivery_fee_for(float $subtotal, string $method, string $district = 'Colombo'): float
{
    if ($method === 'Pickup' || $subtotal <= 0) {
        return 0.00;
    }
    // Free home delivery on orders Rs. 15,000+
    if ($subtotal >= 15000) {
        return 0.00;
    }
    $expressZones = ['Colombo', 'Gampaha', 'Kurunegala', 'Kandy', 'Kalutara'];
    return in_array($district, $expressZones, true) ? 350.00 : 500.00;
}

function promo_discount_for(mysqli $conn, string $code, float $subtotal, float $deliveryFee): array
{
    $clean = strtoupper(trim($code));
    if ($clean === '' || $subtotal <= 0) {
        return ['valid' => false, 'code' => '', 'discount' => 0.00, 'free_delivery' => false, 'label' => ''];
    }

    $stmt = $conn->prepare("
        SELECT code, discount_type, discount_value, min_subtotal, expires_at
        FROM promo_codes
        WHERE code = ? AND is_active = 1
        LIMIT 1
    ");
    $stmt->bind_param('s', $clean);
    $stmt->execute();
    $promo = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$promo) {
        return ['valid' => false, 'code' => '', 'discount' => 0.00, 'free_delivery' => false, 'label' => 'Invalid promo code.'];
    }

    if (!empty($promo['expires_at']) && $promo['expires_at'] < date('Y-m-d')) {
        return ['valid' => false, 'code' => '', 'discount' => 0.00, 'free_delivery' => false, 'label' => 'Promo code has expired.'];
    }

    if ($subtotal < (float)$promo['min_subtotal']) {
        return [
            'valid' => false,
            'code' => '',
            'discount' => 0.00,
            'free_delivery' => false,
            'label' => 'Minimum order of ' . money_fmt($promo['min_subtotal']) . ' required for this code.',
        ];
    }

    if ($promo['discount_type'] === 'FREE_DELIVERY') {
        return [
            'valid' => true,
            'code' => $promo['code'],
            'discount' => $deliveryFee,
            'free_delivery' => true,
            'label' => 'Free Home Delivery Applied',
        ];
    }

    $pct = max(0.0, min(100.0, (float)$promo['discount_value']));
    $disc = round($subtotal * ($pct / 100.0), 2);
    return [
        'valid' => true,
        'code' => $promo['code'],
        'discount' => $disc,
        'free_delivery' => false,
        'label' => number_format($pct, 0) . '% Promo Discount Applied',
    ];
}

function has_admin_account(mysqli $conn): bool
{
    $res = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role = 'admin'");
    return ((int)($res->fetch_assoc()['c'] ?? 0)) > 0;
}

function wishlist_count(mysqli $conn): int
{
    $uid = current_user_id();
    if (!$uid || current_user_role() !== 'customer') {
        return 0;
    }
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM wishlist WHERE user_id = ?");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $c = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();
    return $c;
}

function render_stars(float $avg): string
{
    $full = (int)floor($avg);
    $half = ($avg - $full) >= 0.4 ? 1 : 0;
    $empty = max(0, 5 - $full - $half);
    $html = '<span class="star-row" aria-label="' . number_format($avg, 1) . ' out of 5 stars">';
    for ($i = 0; $i < $full; $i++) $html .= '<i class="fa-solid fa-star"></i>';
    if ($half) $html .= '<i class="fa-solid fa-star-half-stroke"></i>';
    for ($i = 0; $i < $empty; $i++) $html .= '<i class="fa-regular fa-star"></i>';
    $html .= '</span>';
    return $html;
}

/**
 * Record a stock ledger movement inside an active transaction or connection.
 */
function log_stock_movement(
    mysqli $conn,
    int $paddyId,
    string $type,
    float $qtyChange,
    float $balanceAfter,
    ?string $refType,
    ?int $refId,
    string $note,
    ?int $createdBy
): void {
    $stmt = $conn->prepare(
        "INSERT INTO stock_movements
         (paddy_type_id, movement_type, quantity_change, balance_after, reference_type, reference_id, note, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('isddsisi', $paddyId, $type, $qtyChange, $balanceAfter, $refType, $refId, $note, $createdBy);
    $stmt->execute();
    $stmt->close();
}
