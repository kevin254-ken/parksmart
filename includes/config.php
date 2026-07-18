<?php





define('DB_HOST', 'localhost');
define('DB_USER', 'root');         
define('DB_PASS', '');             
define('DB_NAME', 'parking_system');

define('SITE_NAME', 'ParkSmart');
define('SITE_TAGLINE', 'Smart Parking Management System');
define('CURRENCY', 'KES');
define('CURRENCY_SIGN', 'KSh');


define('BASE_URL', 'http://localhost/parksmart');


define('TICKET_PREFIX', 'PKT');


define('SESSION_TIMEOUT', 60);




function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die('Database connection failed: ' . $e->getMessage());
        }
    }
    return $pdo;
}




function startSecureSession() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function isLoggedIn() {
    startSecureSession();
    return isset($_SESSION['user_id']) && isset($_SESSION['username']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    if (isset($_SESSION['last_activity'])) {
        $inactive = time() - $_SESSION['last_activity'];
        if ($inactive > SESSION_TIMEOUT * 60) {
            session_destroy();
            header('Location: ' . BASE_URL . '/login.php?timeout=1');
            exit;
        }
    }
    $_SESSION['last_activity'] = time();
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        redirect(BASE_URL . '/index.php', 'You do not have permission to access that page.', 'error');
    }
}

function logActivity($action, $details = '', $userId = null) {
    try {
        $db = getDB();
        $uid = $userId !== null ? $userId : (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null);
        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
        $stmt = $db->prepare("INSERT INTO activity_log (user_id, action, details, ip_address) VALUES (?,?,?,?)");
        $stmt->execute([$uid, $action, $details, $ip]);
    } catch (Exception $e) {  }
}




function generateTicketNumber() {
    $date = date('Ymd');
    $rand = strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 6));
    return TICKET_PREFIX . '-' . $date . '-' . $rand;
}



function generateQRToken() {
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes(16)); 
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes(16, $strong);
        if ($bytes !== false && isset($strong) && $strong === true) {
            return bin2hex($bytes);
        }
    }
    
    return substr(hash('sha256', uniqid((string)mt_rand(), true) . session_id() . microtime(true)), 0, 32);
}

function formatMoney($amount) {
    return CURRENCY_SIGN . ' ' . number_format((float)$amount, 2);
}

function calculateDuration($checkIn, $checkOut = null) {
    $in = new DateTime($checkIn);
    $out = $checkOut ? new DateTime($checkOut) : new DateTime();
    $diff = $in->diff($out);
    return ($diff->days * 24 * 60) + ($diff->h * 60) + $diff->i;
}

function calculateAmount($minutes, $ratePerHour, $minimumCharge, $gracePeriod) {
    if ($minutes <= $gracePeriod) return 0;
    $billableMinutes = $minutes - $gracePeriod;
    $hours = ceil($billableMinutes / 60);
    $amount = $hours * $ratePerHour;
    return max($amount, $minimumCharge);
}

function sanitize($input) {
    return htmlspecialchars(strip_tags(trim((string)$input)), ENT_QUOTES, 'UTF-8');
}

function redirect($url, $message = '', $type = 'success') {
    if ($message) {
        startSecureSession();
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header('Location: ' . $url);
    exit;
}

function getFlash() {
    startSecureSession();
    if (isset($_SESSION['flash_message'])) {
        $msg = $_SESSION['flash_message'];
        $type = isset($_SESSION['flash_type']) ? $_SESSION['flash_type'] : 'info';
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return ['message' => $msg, 'type' => $type];
    }
    return null;
}


function statusBadgeClass($status) {
    return 'status-' . strtolower($status);
}
