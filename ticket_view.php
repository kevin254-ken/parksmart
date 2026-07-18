<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();
$db = getDB();

$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$stmt = $db->prepare("SELECT t.*, v.plate_number, v.vehicle_type, v.owner_name, v.owner_phone, ps.slot_number, ps.floor, u.full_name as issued_by_name
    FROM tickets t JOIN vehicles v ON t.vehicle_id=v.id JOIN parking_slots ps ON t.slot_id=ps.id JOIN users u ON t.issued_by=u.id
    WHERE t.id=?");
$stmt->execute([$id]);
$ticket = $stmt->fetch();

if (!$ticket) {
    redirect(BASE_URL . '/index.php', 'Ticket not found.', 'error');
}

$verifyUrl = BASE_URL . '/verify.php?code=' . $ticket['qr_code'];
$iconMap = ['car' => 'bi-car-front-fill', 'motorcycle' => 'bi-bicycle', 'truck' => 'bi-truck'];
$icon = isset($iconMap[$ticket['vehicle_type']]) ? $iconMap[$ticket['vehicle_type']] : 'bi-car-front-fill';

include __DIR__ . '/includes/header.php';
?>

<div class="page-header no-print">
    <div>
        <h1 class="page-title"><i class="bi bi-receipt me-2 text-primary"></i>Parking Ticket</h1>
        <p class="page-subtitle">Ticket <?= sanitize($ticket['ticket_number']) ?> &mdash; issued by <?= sanitize($ticket['issued_by_name']) ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a>
        <?php if ($ticket['status'] === 'active'): ?>
        <a href="checkout.php?id=<?= $ticket['id'] ?>" class="btn btn-primary"><i class="bi bi-box-arrow-right me-1"></i>Check Out</a>
        <?php endif; ?>
        <button type="button" class="btn btn-dark" onclick="printTicket()"><i class="bi bi-printer me-1"></i>Print</button>
    </div>
</div>

<?php if (isset($_GET['checked_out'])): ?>
<div class="alert alert-success no-print">
    <i class="bi bi-check-circle me-2"></i>Checkout complete! Slot <?= sanitize($ticket['slot_number']) ?> is now available.
</div>
<?php endif; ?>

<div class="ticket-preview fade-in">
    <div class="ticket-header">
        <h4><?= SITE_NAME ?></h4>
        <small><?= SITE_TAGLINE ?></small>
    </div>
    <div class="ticket-body">
        <div class="text-center mb-3">
            <span class="badge-status status-<?= $ticket['status'] ?>" style="font-size:.8rem;">
                <?= ucfirst($ticket['status']) ?>
            </span>
            <?php if ($ticket['status'] === 'completed'): ?>
            <span class="badge-status status-<?= $ticket['payment_status'] ?>" style="font-size:.8rem;">
                <?= ucfirst($ticket['payment_status']) ?> &middot; <?= $ticket['payment_method'] ? strtoupper($ticket['payment_method']) : '' ?>
            </span>
            <?php endif; ?>
        </div>

        <div class="text-center mb-3">
            <div class="ticket-number fs-5"><?= sanitize($ticket['ticket_number']) ?></div>
        </div>

        <div class="ticket-row"><span class="label"><i class="bi <?= $icon ?> me-1"></i>Plate Number</span><span class="value"><?= sanitize($ticket['plate_number']) ?></span></div>
        <div class="ticket-row"><span class="label">Vehicle Type</span><span class="value"><?= ucfirst($ticket['vehicle_type']) ?></span></div>
        <?php if ($ticket['owner_name']): ?>
        <div class="ticket-row"><span class="label">Owner</span><span class="value"><?= sanitize($ticket['owner_name']) ?></span></div>
        <?php endif; ?>
        <?php if ($ticket['owner_phone']): ?>
        <div class="ticket-row"><span class="label">Phone</span><span class="value"><?= sanitize($ticket['owner_phone']) ?></span></div>
        <?php endif; ?>
        <div class="ticket-row"><span class="label">Slot</span><span class="value"><?= sanitize($ticket['slot_number']) ?> (Floor <?= sanitize($ticket['floor']) ?>)</span></div>
        <div class="ticket-row"><span class="label">Check-In</span><span class="value"><?= date('d M Y, H:i', strtotime($ticket['check_in'])) ?></span></div>

        <?php if ($ticket['status'] === 'active'): ?>
        <div class="ticket-row"><span class="label">Duration</span><span class="value" data-checkin="<?= $ticket['check_in'] ?>">--</span></div>
        <div class="ticket-row"><span class="label">Rate</span><span class="value"><?= formatMoney($ticket['rate_per_hour']) ?> / hour</span></div>
        <?php else: ?>
        <div class="ticket-row"><span class="label">Check-Out</span><span class="value"><?= date('d M Y, H:i', strtotime($ticket['check_out'])) ?></span></div>
        <div class="ticket-row"><span class="label">Duration</span><span class="value">
            <?= floor($ticket['duration_minutes']/60) ?>h <?= $ticket['duration_minutes']%60 ?>m
        </span></div>
        <div class="ticket-row"><span class="label fw-bold text-dark">Total Amount</span><span class="value text-primary fs-6"><?= formatMoney($ticket['total_amount']) ?></span></div>
        <?php endif; ?>

        <?php if ($ticket['notes']): ?>
        <div class="ticket-row"><span class="label">Notes</span><span class="value"><?= sanitize($ticket['notes']) ?></span></div>
        <?php endif; ?>
    </div>

    <div class="ticket-qr" id="qr-code-container" data-ticket="<?= htmlspecialchars($verifyUrl, ENT_QUOTES) ?>">
        <canvas id="qr-canvas"></canvas>
        <p class="small text-muted mt-2 mb-0">Scan this QR code to verify the ticket</p>
        <p class="small text-muted mb-0" style="font-family:'Courier New',monospace; word-break:break-all;">
            <?= sanitize($ticket['qr_code']) ?>
        </p>
    </div>
</div>

<p class="text-center text-muted small mt-3 no-print">
    Verification link: <a href="<?= htmlspecialchars($verifyUrl) ?>" target="_blank"><?= htmlspecialchars($verifyUrl) ?></a>
</p>

<?php include __DIR__ . '/includes/footer.php'; ?>
