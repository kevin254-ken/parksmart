<?php
require_once __DIR__ . '/includes/config.php';
startSecureSession();

$userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
$loginTs = isset($_SESSION['login_time']) ? (int)$_SESSION['login_time'] : (isset($_SESSION['last_activity']) ? (int)$_SESSION['last_activity'] : null);
if ($loginTs !== null && $userId !== null) {
	$duration = time() - $loginTs;
	logActivity('SESSION_DURATION', 'Session length: ' . $duration . ' seconds', $userId);
}
logActivity('LOGOUT', 'User logged out', $userId);
session_destroy();
header('Location: ' . BASE_URL . '/login.php');
exit;
