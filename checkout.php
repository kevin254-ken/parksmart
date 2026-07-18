<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();
$db = getDB();

$id = (int)(isset($_GET['id']) ? $_GET['id'] : (isset($_POST['ticket_id']) ? $_POST['ticket_id'] : 0));




if (!$id) {
    $search = sanitize(isset($_GET['search']) ? $_GET['search'] : '');
    if ($search) {
        $stmt = $db->prepare("SELECT t.*, v.plate_number, v.vehicle_type, ps.slot_number
            FROM tickets t JOIN vehicles v ON t.vehicle_id=v.id JOIN parking_slots ps ON t.slot_id=ps.id
            WHERE t.status='active' AND v.plate_number LIKE ? ORDER BY t.check_in DESC");
        $stmt->execute(["%$search%"]);
        $tickets = $stmt->fetchAll();
    } else {
        $tickets = $db->query("SELECT t.*, v.plate_number, v.vehicle_type, ps.slot_number
            FROM tickets t JOIN vehicles v ON t.vehicle_id=v.id JOIN parking_slots ps ON t.slot_id=ps.id
            WHERE t.status='active' ORDER BY t.check_in DESC LIMIT 20")->fetchAll();
    }

    include __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-box-arrow-right me-2 text-primary"></i>Check Out</h1>
        <p class="page-subtitle">Search for the vehicle's plate number to process checkout and payment.</p>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="d-flex gap-2">
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="text" name="search" class="form-control text-uppercase" placeholder="Enter plate number (e.g. KDA 123A)"
                       value="<?= sanitize($search) ?>" autofocus>
            </div>
            <button type="submit" class="btn btn-primary px-4">Search</button>
            <?php if ($search): ?><a href="checkout.php" class="btn btn-outline-secondary">Clear</a><?php endif; ?>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-list text-primary"></i> <?= $search ? 'Search Results' : 'Currently Parked Vehicles' ?></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Ticket #</th><th>Plate</th><th>Type</th><th>Slot</th><th>Check In</th><th>Duration</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                <?php foreach ($tickets as $t): ?>
                <tr>
                    <td><span class="ticket-number" style="font-size:.75rem"><?= sanitize($t['ticket_number']) ?></span></td>
                    <td><strong><?= sanitize($t['plate_number']) ?></strong></td>
                    <td><?= ucfirst($t['vehicle_type']) ?></td>
                    <td><span class="badge bg-primary-subtle text-primary"><?= sanitize($t['slot_number']) ?></span></td>
                    <td><?= date('d/m/Y H:i', strtotime($t['check_in'])) ?></td>
                    <td><span data-checkin="<?= $t['check_in'] ?>">--</span></td>
                    <td class="text-end"><a href="checkout.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-primary">Checkout <i class="bi bi-arrow-right"></i></a></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($tickets)): ?>
                <tr><td colspan="7" class="text-center text-muted py-5">
                    <i class="bi bi-info-circle fs-1 d-block mb-2"></i>
                    <?= $search ? 'No active ticket found for "' . sanitize($search) . '".' : 'No vehicles currently parked.' ?>
                </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
    include __DIR__ . '/includes/footer.php';
    exit;
}

// ============================================================
// MODE 2: Ticket specified -> show checkout / payment screen
// ============================================================
$stmt = $db->prepare("SELECT t.*, v.plate_number, v.vehicle_type, v.owner_name, v.owner_phone, ps.slot_number, ps.floor
    FROM tickets t JOIN vehicles v ON t.vehicle_id=v.id JOIN parking_slots ps ON t.slot_id=ps.id WHERE t.id=?");
$stmt->execute([$id]);
$ticket = $stmt->fetch();

if (!$ticket) {
    redirect(BASE_URL . '/checkout.php', 'Ticket not found.', 'error');
}
if ($ticket['status'] !== 'active') {
    redirect(BASE_URL . '/ticket_view.php?id=' . $id, 'This ticket has already been checked out.', 'info');
}

// rate configuration for this vehicle type
$stmt = $db->prepare("SELECT * FROM rates WHERE vehicle_type=?");
$stmt->execute([$ticket['vehicle_type']]);
$rateConfig = $stmt->fetch();
$minCharge = $rateConfig ? (float)$rateConfig['minimum_charge'] : 0;
$grace = $rateConfig ? (int)$rateConfig['grace_period_minutes'] : 0;

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $paymentMethod = sanitize(isset($_POST['payment_method']) ? $_POST['payment_method'] : '');
    if (!in_array($paymentMethod, ['cash', 'mpesa', 'card'])) {
        $errors[] = 'Please select a payment method.';
    }

    if (!$errors) {
        $minutes = calculateDuration($ticket['check_in']);
        $amount  = calculateAmount($minutes, $ticket['rate_per_hour'], $minCharge, $grace);

        try {
            $db->beginTransaction();

            $stmt = $db->prepare("UPDATE tickets SET check_out=NOW(), duration_minutes=?, total_amount=?, status='completed', payment_status='paid', payment_method=? WHERE id=?");
            $stmt->execute([$minutes, $amount, $paymentMethod, $id]);

            $stmt = $db->prepare("UPDATE parking_slots SET status='available' WHERE id=?");
            $stmt->execute([$ticket['slot_id']]);

            $db->commit();

            logActivity('TICKET_CHECKOUT', "Checked out ticket {$ticket['ticket_number']} ({$ticket['plate_number']}) - " . formatMoney($amount) . " via $paymentMethod");

            redirect(BASE_URL . '/ticket_view.php?id=' . $id . '&checked_out=1', 'Vehicle checked out successfully. Receipt is ready below.', 'success');
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Checkout failed: ' . $e->getMessage();
        }
    }
}

$currentMinutes = calculateDuration($ticket['check_in']);
$currentAmount  = calculateAmount($currentMinutes, $ticket['rate_per_hour'], $minCharge, $grace);

include __DIR__ . '/includes/header.php';

$iconMap = ['car' => 'bi-car-front-fill', 'motorcycle' => 'bi-bicycle', 'truck' => 'bi-truck'];
$icon = isset($iconMap[$ticket['vehicle_type']]) ? $iconMap[$ticket['vehicle_type']] : 'bi-car-front-fill';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-box-arrow-right me-2 text-primary"></i>Check Out Vehicle</h1>
        <p class="page-subtitle">Review the parking summary and confirm the payment to release the slot.</p>
    </div>
    <div><a href="checkout.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Back</a></div>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle me-2"></i><?= implode('<br>', array_map('sanitize', $errors)) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row g-3">
    <!-- Ticket Summary -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi <?= $icon ?> text-primary"></i> Ticket Summary</div>
            <div class="card-body">
                <div class="ticket-row"><span class="label">Ticket Number</span><span class="value ticket-number"><?= sanitize($ticket['ticket_number']) ?></span></div>
                <div class="ticket-row"><span class="label">Plate Number</span><span class="value"><?= sanitize($ticket['plate_number']) ?></span></div>
                <div class="ticket-row"><span class="label">Vehicle Type</span><span class="value"><?= ucfirst($ticket['vehicle_type']) ?></span></div>
                <div class="ticket-row"><span class="label">Owner</span><span class="value"><?= $ticket['owner_name'] ? sanitize($ticket['owner_name']) : '&mdash;' ?></span></div>
                <div class="ticket-row"><span class="label">Slot</span><span class="value"><?= sanitize($ticket['slot_number']) ?> (Floor <?= sanitize($ticket['floor']) ?>)</span></div>
                <div class="ticket-row"><span class="label">Check-In Time</span><span class="value"><?= date('d M Y, H:i', strtotime($ticket['check_in'])) ?></span></div>
                <div class="ticket-row"><span class="label">Duration So Far</span><span class="value" id="estimate-duration"
                        data-checkin="<?= $ticket['check_in'] ?>"><?= floor($currentMinutes/60) ?>h <?= $currentMinutes%60 ?>m</span></div>
                <div class="ticket-row"><span class="label">Rate</span><span class="value"><?= formatMoney($ticket['rate_per_hour']) ?> / hour</span></div>
                <div class="ticket-row"><span class="label">Free Grace Period</span><span class="value"><?= $grace ?> minutes</span></div>
                <div class="ticket-row"><span class="label">Minimum Charge</span><span class="value"><?= formatMoney($minCharge) ?></span></div>
                <div class="ticket-row" style="border-top:2px solid #e2e8f0; margin-top:6px; padding-top:10px;">
                    <span class="label fw-bold text-dark">Amount Due (now)</span>
                    <span class="value text-primary fs-5" id="estimate-amount"><?= formatMoney($currentAmount) ?></span>
                </div>
                <div id="fee-estimate" data-checkin="<?= $ticket['check_in'] ?>" data-rate="<?= $ticket['rate_per_hour'] ?>"
                     data-min="<?= $minCharge ?>" data-grace="<?= $grace ?>"></div>
                <p class="text-muted small mt-2 mb-0"><i class="bi bi-info-circle me-1"></i>The amount updates automatically the longer the vehicle stays.</p>
            </div>
        </div>
    </div>

    <!-- Payment -->
    <div class="col-lg-5">
        <form method="POST">
            <div class="card h-100">
                <div class="card-header"><i class="bi bi-cash-coin text-primary"></i> Payment</div>
                <div class="card-body">
                    <label class="form-label">Select Payment Method</label>
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="payment-option">
                                <input type="radio" name="payment_method" value="cash" class="visually-hidden" required>
                                <i class="bi bi-cash-stack"></i>Cash
                            </label>
                        </div>
                        <div class="col-4">
                            <label class="payment-option">
                                <input type="radio" name="payment_method" value="mpesa" class="visually-hidden">
                                <i class="bi bi-phone"></i>M-Pesa
                            </label>
                        </div>
                        <div class="col-4">
                            <label class="payment-option">
                                <input type="radio" name="payment_method" value="card" class="visually-hidden">
                                <i class="bi bi-credit-card"></i>Card
                            </label>
                        </div>
                    </div>
                    <div class="alert alert-info small">
                        <i class="bi bi-info-circle me-1"></i>
                        Confirming will mark the slot <strong><?= sanitize($ticket['slot_number']) ?></strong> as available and generate a receipt.
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">
                        <i class="bi bi-check-circle me-1"></i>Confirm Checkout
                    </button>
                    <a href="ticket_view.php?id=<?= $id ?>" class="btn btn-outline-secondary w-100 mt-2">
                        <i class="bi bi-receipt me-1"></i>View Ticket
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
