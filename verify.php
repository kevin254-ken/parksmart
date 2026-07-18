<?php
require_once __DIR__ . '/includes/config.php';
startSecureSession();

$code = sanitize(isset($_GET['code']) ? $_GET['code'] : '');
$ticket = null;
$searched = false;

if ($code !== '') {
    $searched = true;
    $db = getDB();
    
    $stmt = $db->prepare("SELECT t.*, v.plate_number, v.vehicle_type, v.owner_name, v.owner_phone, ps.slot_number, ps.floor, u.full_name as issued_by_name
        FROM tickets t
        JOIN vehicles v ON t.vehicle_id = v.id
        JOIN parking_slots ps ON t.slot_id = ps.id
        JOIN users u ON t.issued_by = u.id
        WHERE t.qr_code = ? OR t.ticket_number = ? LIMIT 1");
    $stmt->execute([$code, $code]);
    $ticket = $stmt->fetch();

    
    if (function_exists('logActivity')) {
        try {
            $logDb = getDB();
            $stmtLog = $logDb->prepare("INSERT INTO activity_log (user_id, action, details, ip_address) VALUES (?,?,?,?)");
            $stmtLog->execute([
                isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null,
                'QR_VERIFY',
                $ticket ? "Verified ticket {$ticket['ticket_number']} (" . ($ticket['status']) . ")" : "Invalid verification code scanned: $code",
                isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown'
            ]);
        } catch (Exception $e) {  }
    }
}

$iconMap = ['car' => 'bi-car-front-fill', 'motorcycle' => 'bi-bicycle', 'truck' => 'bi-truck'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Ticket | <?= SITE_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>
<div class="verify-page-wrapper">
    <div class="verify-topbar">
        <span><i class="bi bi-p-circle-fill me-1"></i><strong><?= SITE_NAME ?></strong> &middot; Ticket Verification</span>
        <?php if (isLoggedIn()): ?>
        <a href="<?= BASE_URL ?>/index.php"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
        <?php else: ?>
        <a href="<?= BASE_URL ?>/login.php"><i class="bi bi-box-arrow-in-right me-1"></i>Staff Login</a>
        <?php endif; ?>
    </div>

    <div class="verify-card fade-in">
        <div class="text-center mb-3">
            <i class="bi bi-qr-code-scan" style="font-size:2.5rem; color:var(--primary);"></i>
            <h4 class="mt-2 mb-0">Verify Parking Ticket</h4>
            <p class="text-muted small mb-0">Scan a ticket's QR code or enter its code manually.</p>
        </div>

        <!-- Manual / pasted code form -->
        <form method="GET" class="d-flex gap-2 mb-3">
            <input type="text" name="code" class="form-control" placeholder="Enter ticket verification code"
                   value="<?= sanitize($code) ?>" style="font-family:'Courier New',monospace;">
            <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i></button>
        </form>

        <!-- Camera scanner -->
        <div class="text-center mb-3">
            <button type="button" id="scanBtn" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-camera me-1"></i>Scan QR with Camera
            </button>
        </div>
        <div id="scannerWrap" class="d-none mb-3">
            <div class="scanner-box">
                <video id="qr-video" muted playsinline></video>
                <div class="scan-frame"></div>
            </div>
            <p class="text-center text-muted small mt-2">Point your camera at the ticket's QR code</p>
            <div class="text-center">
                <button type="button" id="stopScanBtn" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-x-lg me-1"></i>Cancel Scan
                </button>
            </div>
        </div>

        <?php if ($searched): ?>
            <?php if ($ticket):
                $icon = isset($iconMap[$ticket['vehicle_type']]) ? $iconMap[$ticket['vehicle_type']] : 'bi-car-front-fill';
                $isActive = $ticket['status'] === 'active';
            ?>
            <div class="verify-result <?= $isActive ? 'verify-success' : 'verify-warning' ?>">
                <i class="bi <?= $isActive ? 'bi-check-circle-fill' : 'bi-info-circle-fill' ?> verify-icon"></i>
                <h3 class="mb-1"><?= $isActive ? 'Valid &mdash; Vehicle Parked' : 'Valid &mdash; Ticket Completed' ?></h3>
                <p class="mb-0">
                    <?= $isActive
                        ? 'This ticket is genuine and the vehicle is currently parked on the premises.'
                        : 'This ticket is genuine. The vehicle has already checked out.' ?>
                </p>

                <div class="verify-details">
                    <div class="ticket-row"><span class="label">Ticket Number</span><span class="value ticket-number"><?= sanitize($ticket['ticket_number']) ?></span></div>
                    <div class="ticket-row"><span class="label"><i class="bi <?= $icon ?> me-1"></i>Plate Number</span><span class="value"><?= sanitize($ticket['plate_number']) ?></span></div>
                    <div class="ticket-row"><span class="label">Vehicle Type</span><span class="value"><?= ucfirst($ticket['vehicle_type']) ?></span></div>
                    <div class="ticket-row"><span class="label">Slot</span><span class="value"><?= sanitize($ticket['slot_number']) ?> (Floor <?= sanitize($ticket['floor']) ?>)</span></div>
                    <div class="ticket-row"><span class="label">Check-In</span><span class="value"><?= date('d M Y, H:i', strtotime($ticket['check_in'])) ?></span></div>
                    <?php if ($ticket['check_out']): ?>
                    <div class="ticket-row"><span class="label">Check-Out</span><span class="value"><?= date('d M Y, H:i', strtotime($ticket['check_out'])) ?></span></div>
                    <div class="ticket-row"><span class="label">Amount Paid</span><span class="value"><?= formatMoney($ticket['total_amount']) ?></span></div>
                    <div class="ticket-row"><span class="label">Payment</span><span class="value"><span class="badge-status status-<?= $ticket['payment_status'] ?>"><?= ucfirst($ticket['payment_status']) ?></span> <?= $ticket['payment_method'] ? '&middot; ' . strtoupper($ticket['payment_method']) : '' ?></span></div>
                    <?php endif; ?>
                    <div class="ticket-row"><span class="label">Status</span><span class="value"><span class="badge-status status-<?= $ticket['status'] ?>"><?= ucfirst($ticket['status']) ?></span></span></div>
                </div>
            </div>
            <?php else: ?>
            <div class="verify-result verify-error">
                <i class="bi bi-x-circle-fill verify-icon"></i>
                <h3 class="mb-1">Invalid Ticket</h3>
                <p class="mb-0">No ticket matches this code. It may be forged, mistyped, or does not belong to this system.</p>
            </div>
            <?php endif; ?>
        <?php else: ?>
        <div class="text-center text-muted small">
            <i class="bi bi-shield-check me-1"></i>
            Results show whether a ticket is authentic and its current status.
        </div>
        <?php endif; ?>
    </div>

    <p class="text-center text-secondary small mt-3 mb-0">&copy; <?= date('Y') ?> <?= SITE_NAME ?> &mdash; <?= SITE_TAGLINE ?></p>
</div>

<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
<script>
document.getElementById('scanBtn').addEventListener('click', function () {
    document.getElementById('scannerWrap').classList.remove('d-none');
    this.classList.add('d-none');
    initQRScanner('qr-video', function (data) {
        
        window.location.href = data;
    });
});
document.getElementById('stopScanBtn').addEventListener('click', function () {
    stopQRScanner();
    document.getElementById('scannerWrap').classList.add('d-none');
    document.getElementById('scanBtn').classList.remove('d-none');
});
</script>
</body>
</html>
