<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();
$db = getDB();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plate       = strtoupper(sanitize(isset($_POST['plate_number']) ? $_POST['plate_number'] : ''));
    $vehicleType = sanitize(isset($_POST['vehicle_type']) ? $_POST['vehicle_type'] : 'car');
    $ownerName   = sanitize(isset($_POST['owner_name']) ? $_POST['owner_name'] : '');
    $ownerPhone  = sanitize(isset($_POST['owner_phone']) ? $_POST['owner_phone'] : '');
    $slotId      = (int)(isset($_POST['slot_id']) ? $_POST['slot_id'] : 0);
    $notes       = sanitize(isset($_POST['notes']) ? $_POST['notes'] : '');

    if (!$plate) $errors[] = 'Plate number is required.';
    if (!in_array($vehicleType, ['car','motorcycle','truck'])) $errors[] = 'Invalid vehicle type.';
    if (!$slotId) $errors[] = 'Please select a parking slot.';

    $slot = null;
    if (!$errors) {
        $stmt = $db->prepare("SELECT * FROM parking_slots WHERE id=? AND status='available'");
        $stmt->execute([$slotId]);
        $slot = $stmt->fetch();
        if (!$slot) {
            $errors[] = 'Selected slot is no longer available. Please choose another.';
        } elseif ($slot['slot_type'] !== $vehicleType) {
            $errors[] = 'Selected slot does not match the chosen vehicle type.';
        }
    }

    if (!$errors) {
        try {
            $db->beginTransaction();

            
            $stmt = $db->prepare("SELECT id FROM vehicles WHERE plate_number=? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$plate]);
            $vehicle = $stmt->fetch();
            if ($vehicle) {
                $vehicleId = $vehicle['id'];
                $stmt = $db->prepare("UPDATE vehicles SET vehicle_type=?, owner_name=?, owner_phone=? WHERE id=?");
                $stmt->execute([$vehicleType, $ownerName, $ownerPhone, $vehicleId]);
            } else {
                $stmt = $db->prepare("INSERT INTO vehicles (plate_number, vehicle_type, owner_name, owner_phone) VALUES (?,?,?,?)");
                $stmt->execute([$plate, $vehicleType, $ownerName, $ownerPhone]);
                $vehicleId = $db->lastInsertId();
            }

            
            $stmt = $db->prepare("SELECT rate_per_hour FROM rates WHERE vehicle_type=?");
            $stmt->execute([$vehicleType]);
            $rate = $stmt->fetch();
            $ratePerHour = $rate ? $rate['rate_per_hour'] : 100.00;

            $ticketNumber = generateTicketNumber();
            $qrCode = generateQRToken();

            $stmt = $db->prepare("INSERT INTO tickets (ticket_number, qr_code, slot_id, vehicle_id, issued_by, rate_per_hour, status, payment_status, notes) VALUES (?,?,?,?,?,?,'active','unpaid',?)");
            $stmt->execute([$ticketNumber, $qrCode, $slotId, $vehicleId, $_SESSION['user_id'], $ratePerHour, $notes]);
            $ticketId = $db->lastInsertId();

            $stmt = $db->prepare("UPDATE parking_slots SET status='occupied' WHERE id=?");
            $stmt->execute([$slotId]);

            $db->commit();

            logActivity('TICKET_ISSUED', "Issued ticket $ticketNumber for $plate at slot {$slot['slot_number']}");

            redirect(BASE_URL . '/ticket_view.php?id=' . $ticketId, 'Ticket issued successfully! Print or share the QR code with the driver.', 'success');
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Error issuing ticket: ' . $e->getMessage();
        }
    }
}


$slots = $db->query("SELECT * FROM parking_slots WHERE status='available' ORDER BY slot_type, floor, slot_number")->fetchAll();


$ratesRows = $db->query("SELECT * FROM rates")->fetchAll();
$rateMap = [];
foreach ($ratesRows as $r) $rateMap[$r['vehicle_type']] = $r;

$availableByType = ['car' => 0, 'motorcycle' => 0, 'truck' => 0];
foreach ($slots as $s) {
    if (isset($availableByType[$s['slot_type']])) $availableByType[$s['slot_type']]++;
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-ticket-perforated me-2 text-primary"></i>Issue Ticket</h1>
        <p class="page-subtitle">Register an incoming vehicle and print a QR-coded parking ticket.</p>
    </div>
</div>

<?php if ($errors): ?>
<div class="alert alert-danger alert-dismissible fade show">
    <i class="bi bi-exclamation-triangle me-2"></i>
    <?= implode('<br>', array_map('sanitize', $errors)) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<form method="POST" action="">
<div class="row g-3">
    
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-car-front text-primary"></i> Vehicle Details</div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Plate Number</label>
                          <input type="text" name="plate_number" class="form-control text-uppercase" placeholder="e.g. KDA 123A"
                              value="<?= sanitize(isset($_POST['plate_number']) ? $_POST['plate_number'] : '') ?>" required autofocus style="font-weight:700; letter-spacing:.05em;">
                </div>
                <div class="mb-3">
                    <label class="form-label">Vehicle Type</label>
                    <select name="vehicle_type" id="vehicle_type" class="form-select" required>
                        <option value="car" <?= ((isset($_POST['vehicle_type']) ? $_POST['vehicle_type'] : 'car')==='car')?'selected':'' ?>>Car (<?= $availableByType['car'] ?> free)</option>
                        <option value="motorcycle" <?= ((isset($_POST['vehicle_type']) ? $_POST['vehicle_type'] : '')==='motorcycle')?'selected':'' ?>>Motorcycle (<?= $availableByType['motorcycle'] ?> free)</option>
                        <option value="truck" <?= ((isset($_POST['vehicle_type']) ? $_POST['vehicle_type'] : '')==='truck')?'selected':'' ?>>Truck (<?= $availableByType['truck'] ?> free)</option>
                    </select>
                    <div id="rate-info" class="form-text"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Owner Name <span class="text-muted">(optional)</span></label>
                          <input type="text" name="owner_name" class="form-control" placeholder="e.g. Jane Wanjiru"
                              value="<?= sanitize(isset($_POST['owner_name']) ? $_POST['owner_name'] : '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Phone Number <span class="text-muted">(optional)</span></label>
                          <input type="text" name="owner_phone" class="form-control" placeholder="e.g. 0712345678"
                              value="<?= sanitize(isset($_POST['owner_phone']) ? $_POST['owner_phone'] : '') ?>">
                </div>
                <div class="mb-0">
                    <label class="form-label">Notes <span class="text-muted">(optional)</span></label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="e.g. Visitor, blue Toyota Axio"><?= sanitize(isset($_POST['notes']) ? $_POST['notes'] : '') ?></textarea>
                </div>
            </div>
        </div>
    </div>

    
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-grid-3x3-gap text-primary"></i> Select a Parking Slot</span>
                <span class="badge bg-success-subtle text-success"><?= count($slots) ?> available</span>
            </div>
            <div class="card-body">
                <?php if (empty($slots)): ?>
                <div class="text-center text-muted py-5">
                    <i class="bi bi-exclamation-circle fs-1 d-block mb-2"></i>
                    No parking slots are currently available.
                </div>
                <?php else: ?>
                <div class="slot-grid" id="slotGrid">
                    <?php foreach ($slots as $s):
                        $iconMap = ['car' => 'bi-car-front-fill', 'motorcycle' => 'bi-bicycle', 'truck' => 'bi-truck'];
                        $icon = isset($iconMap[$s['slot_type']]) ? $iconMap[$s['slot_type']] : 'bi-car-front-fill';
                    ?>
                    <label class="slot-card available selectable" data-type="<?= $s['slot_type'] ?>">
                        <input type="radio" name="slot_id" value="<?= $s['id'] ?>" class="visually-hidden"
                               <?= (isset($_POST['slot_id']) && (int)$_POST['slot_id'] === (int)$s['id']) ? 'checked' : '' ?> required>
                        <i class="bi <?= $icon ?> slot-icon"></i>
                        <?= sanitize($s['slot_number']) ?>
                        <div class="text-muted" style="font-size:.7rem; font-weight:400;">Floor <?= sanitize($s['floor']) ?></div>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="d-flex justify-content-end gap-2 mt-3">
    <a href="index.php" class="btn btn-outline-secondary">Cancel</a>
    <button type="submit" class="btn btn-primary px-4" <?= empty($slots) ? 'disabled' : '' ?>>
        <i class="bi bi-check-circle me-1"></i>Issue Ticket
    </button>
</div>
</form>

<?php
$extraJS = '<script>const RATES = ' . json_encode($rateMap) . ';</script>';
include __DIR__ . '/includes/footer.php';
?>
