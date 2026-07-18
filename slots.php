<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();
$db = getDB();


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isAdmin()) {
        redirect(BASE_URL . '/slots.php', 'Only administrators can modify parking slots.', 'error');
    }
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'add') {
        $slotNumber = strtoupper(sanitize(isset($_POST['slot_number']) ? $_POST['slot_number'] : ''));
        $slotType   = sanitize(isset($_POST['slot_type']) ? $_POST['slot_type'] : 'car');
        $floor      = strtoupper(sanitize(isset($_POST['floor']) ? $_POST['floor'] : 'G'));

        if (!$slotNumber) {
            redirect(BASE_URL . '/slots.php', 'Slot number is required.', 'error');
        }
        try {
            $stmt = $db->prepare("INSERT INTO parking_slots (slot_number, slot_type, floor) VALUES (?,?,?)");
            $stmt->execute([$slotNumber, $slotType, $floor]);
            logActivity('SLOT_ADDED', "Added slot $slotNumber ($slotType, floor $floor)");
            redirect(BASE_URL . '/slots.php', "Slot $slotNumber added successfully.", 'success');
        } catch (Exception $e) {
            redirect(BASE_URL . '/slots.php', 'Could not add slot. The slot number may already exist.', 'error');
        }
    } elseif ($action === 'update_status') {
        $slotId = (int)(isset($_POST['slot_id']) ? $_POST['slot_id'] : 0);
        $status = sanitize(isset($_POST['status']) ? $_POST['status'] : '');
        if (in_array($status, ['available', 'occupied', 'maintenance'])) {
            
            $stmt = $db->prepare("SELECT COUNT(*) FROM tickets WHERE slot_id=? AND status='active'");
            $stmt->execute([$slotId]);
            $hasActive = (int)$stmt->fetchColumn() > 0;

            if ($hasActive && $status !== 'occupied') {
                redirect(BASE_URL . '/slots.php', 'Cannot change status: this slot has an active ticket. Check the vehicle out first.', 'error');
            }
            $stmt = $db->prepare("UPDATE parking_slots SET status=? WHERE id=?");
            $stmt->execute([$status, $slotId]);
            logActivity('SLOT_STATUS', "Set slot #$slotId to $status");
            redirect(BASE_URL . '/slots.php', 'Slot status updated.', 'success');
        }
        redirect(BASE_URL . '/slots.php', 'Invalid status.', 'error');
    } elseif ($action === 'delete') {
        $slotId = (int)(isset($_POST['slot_id']) ? $_POST['slot_id'] : 0);
        $stmt = $db->prepare("SELECT COUNT(*) FROM tickets WHERE slot_id=? AND status='active'");
        $stmt->execute([$slotId]);
        if ((int)$stmt->fetchColumn() > 0) {
            redirect(BASE_URL . '/slots.php', 'Cannot delete: slot has an active ticket.', 'error');
        }
        $stmt = $db->prepare("DELETE FROM parking_slots WHERE id=?");
        $stmt->execute([$slotId]);
        logActivity('SLOT_DELETED', "Deleted slot #$slotId");
        redirect(BASE_URL . '/slots.php', 'Slot deleted.', 'success');
    }
}


$floorFilter = sanitize(isset($_GET['floor']) ? $_GET['floor'] : '');
$typeFilter  = sanitize(isset($_GET['type']) ? $_GET['type'] : '');

$sql = "SELECT ps.*, t.id as active_ticket_id, t.ticket_number, v.plate_number
        FROM parking_slots ps
        LEFT JOIN tickets t ON t.slot_id = ps.id AND t.status='active'
        LEFT JOIN vehicles v ON t.vehicle_id = v.id
        WHERE 1=1";
$params = [];
if ($floorFilter) { $sql .= " AND ps.floor = ?"; $params[] = $floorFilter; }
if ($typeFilter)  { $sql .= " AND ps.slot_type = ?"; $params[] = $typeFilter; }
$sql .= " ORDER BY ps.floor, ps.slot_type, ps.slot_number";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$slots = $stmt->fetchAll();

$floors = $db->query("SELECT DISTINCT floor FROM parking_slots ORDER BY floor")->fetchAll(PDO::FETCH_COLUMN);


$summary = $db->query("SELECT status, COUNT(*) as c FROM parking_slots GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

include __DIR__ . '/includes/header.php';

$iconMap = ['car' => 'bi-car-front-fill', 'motorcycle' => 'bi-bicycle', 'truck' => 'bi-truck'];
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-grid-3x3-gap me-2 text-primary"></i>Parking Slots</h1>
        <p class="page-subtitle">View and manage all parking slots across the facility.</p>
    </div>
    <?php if (isAdmin()): ?>
    <div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addSlotModal">
            <i class="bi bi-plus-lg me-1"></i>Add Slot
        </button>
    </div>
    <?php endif; ?>
</div>


<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
            <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check-circle"></i></div>
            <div><div class="stat-value text-success"><?= isset($summary['available']) ? $summary['available'] : 0 ?></div><div class="stat-label">Available</div></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
            <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-car-front"></i></div>
            <div><div class="stat-value text-danger"><?= isset($summary['occupied']) ? $summary['occupied'] : 0 ?></div><div class="stat-label">Occupied</div></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
            <div class="stat-card">
            <div class="stat-icon yellow"><i class="bi bi-tools"></i></div>
            <div><div class="stat-value text-warning"><?= isset($summary['maintenance']) ? $summary['maintenance'] : 0 ?></div><div class="stat-label">Maintenance</div></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-grid"></i></div>
            <div><div class="stat-value"><?= array_sum($summary) ?></div><div class="stat-label">Total Slots</div></div>
        </div>
    </div>
</div>


<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label mb-1">Floor</label>
                <select name="floor" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Floors</option>
                    <?php foreach ($floors as $f): ?>
                    <option value="<?= sanitize($f) ?>" <?= $floorFilter === $f ? 'selected' : '' ?>>Floor <?= sanitize($f) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label mb-1">Type</label>
                <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Types</option>
                    <option value="car" <?= $typeFilter==='car'?'selected':'' ?>>Car</option>
                    <option value="motorcycle" <?= $typeFilter==='motorcycle'?'selected':'' ?>>Motorcycle</option>
                    <option value="truck" <?= $typeFilter==='truck'?'selected':'' ?>>Truck</option>
                </select>
            </div>
            <?php if ($floorFilter || $typeFilter): ?>
            <div class="col-auto"><a href="slots.php" class="btn btn-sm btn-outline-secondary">Clear Filters</a></div>
            <?php endif; ?>
            <div class="col-auto ms-auto d-flex gap-3 align-items-center small text-muted">
                <span><span class="slot-card available d-inline-block" style="width:14px;height:14px;padding:0;border-radius:4px;vertical-align:middle;margin-right:4px;"></span>Available</span>
                <span><span class="slot-card occupied d-inline-block" style="width:14px;height:14px;padding:0;border-radius:4px;vertical-align:middle;margin-right:4px;"></span>Occupied</span>
                <span><span class="slot-card maintenance d-inline-block" style="width:14px;height:14px;padding:0;border-radius:4px;vertical-align:middle;margin-right:4px;"></span>Maintenance</span>
            </div>
        </form>
    </div>
</div>


<div class="card">
    <div class="card-body">
        <?php if (empty($slots)): ?>
        <div class="text-center text-muted py-5"><i class="bi bi-inbox fs-1 d-block mb-2"></i>No slots match the selected filters.</div>
        <?php else: ?>
        <div class="slot-grid">
            <?php foreach ($slots as $s):
                $icon = isset($iconMap[$s['slot_type']]) ? $iconMap[$s['slot_type']] : 'bi-car-front-fill';
            ?>
            <div class="slot-card <?= $s['status'] ?> <?= isAdmin() ? 'slot-clickable' : '' ?>"
                 <?php if (isAdmin()): ?>
                 data-bs-toggle="modal" data-bs-target="#slotModal"
                 data-id="<?= $s['id'] ?>"
                 data-number="<?= sanitize($s['slot_number']) ?>"
                 data-type="<?= $s['slot_type'] ?>"
                 data-floor="<?= sanitize($s['floor']) ?>"
                 data-status="<?= $s['status'] ?>"
                 data-ticket="<?= $s['ticket_number'] ? sanitize($s['ticket_number']) : '' ?>"
                 data-plate="<?= $s['plate_number'] ? sanitize($s['plate_number']) : '' ?>"
                 <?php endif; ?>
                 title="<?= sanitize($s['slot_number']) ?> &middot; <?= ucfirst($s['status']) ?><?= $s['plate_number'] ? ' &middot; ' . sanitize($s['plate_number']) : '' ?>">
                <i class="bi <?= $icon ?> slot-icon"></i>
                <?= sanitize($s['slot_number']) ?>
                <div style="font-size:.68rem; font-weight:400; opacity:.8;">
                    <?= $s['status'] === 'occupied' && $s['plate_number'] ? sanitize($s['plate_number']) : 'Fl. ' . sanitize($s['floor']) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (isAdmin()): ?>

<div class="modal fade" id="addSlotModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i>Add Parking Slot</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Slot Number</label>
                        <input type="text" name="slot_number" class="form-control text-uppercase" placeholder="e.g. F2-01" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vehicle Type</label>
                        <select name="slot_type" class="form-select">
                            <option value="car">Car</option>
                            <option value="motorcycle">Motorcycle</option>
                            <option value="truck">Truck</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Floor</label>
                        <input type="text" name="floor" class="form-control text-uppercase" placeholder="e.g. F2" value="G" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Slot</button>
                </div>
            </form>
        </div>
    </div>
</div>


<div class="modal fade" id="slotModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="slotModalTitle"><i class="bi bi-grid me-2"></i>Slot Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="slotModalInfo" class="mb-3 small text-muted"></div>
                <form method="POST" id="statusForm">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="slot_id" id="modalSlotId">
                    <label class="form-label">Status</label>
                    <select name="status" id="modalSlotStatus" class="form-select mb-3">
                        <option value="available">Available</option>
                        <option value="occupied">Occupied</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check-circle me-1"></i>Update Status</button>
                </form>
                <hr>
                <form method="POST" data-confirm="Delete this slot permanently? This cannot be undone.">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="slot_id" id="modalSlotIdDelete">
                    <button type="submit" class="btn btn-outline-danger w-100"><i class="bi bi-trash me-1"></i>Delete Slot</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.slot-card.slot-clickable').forEach(card => {
    card.addEventListener('click', () => {
        const d = card.dataset;
        document.getElementById('slotModalTitle').innerHTML = '<i class="bi bi-grid me-2"></i>Slot ' + d.number;
        document.getElementById('modalSlotId').value = d.id;
        document.getElementById('modalSlotIdDelete').value = d.id;
        document.getElementById('modalSlotStatus').value = d.status;
        let info = '<strong>Type:</strong> ' + d.type.charAt(0).toUpperCase() + d.type.slice(1)
                 + ' &middot; <strong>Floor:</strong> ' + d.floor;
        if (d.status === 'occupied' && d.plate) {
            info += '<br><strong>Vehicle:</strong> ' + d.plate + ' (' + d.ticket + ')';
        }
        document.getElementById('slotModalInfo').innerHTML = info;
    });
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
