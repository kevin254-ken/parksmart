<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();
$db = getDB();

$search = sanitize(isset($_GET['search']) ? $_GET['search'] : '');

$sql = "SELECT t.*, v.plate_number, v.vehicle_type, v.owner_name, v.owner_phone, ps.slot_number, ps.floor, u.full_name as issued_by_name
        FROM tickets t
        JOIN vehicles v ON t.vehicle_id = v.id
        JOIN parking_slots ps ON t.slot_id = ps.id
        JOIN users u ON t.issued_by = u.id
        WHERE t.status='active'";
$params = [];
if ($search) {
    $sql .= " AND v.plate_number LIKE ?";
    $params[] = "%$search%";
}
$sql .= " ORDER BY t.check_in DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-clock-history me-2 text-primary"></i>Active Tickets</h1>
        <p class="page-subtitle">Vehicles currently parked on the premises (<?= count($tickets) ?> active).</p>
    </div>
    <div>
        <a href="tickets.php" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Issue Ticket</a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <form method="GET" class="d-flex w-100 gap-2">
            <div class="input-group" style="max-width:320px;">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="text" name="search" class="form-control text-uppercase" placeholder="Search by plate number"
                       value="<?= sanitize($search) ?>">
            </div>
            <button type="submit" class="btn btn-outline-primary">Search</button>
            <?php if ($search): ?>
            <a href="active_tickets.php" class="btn btn-outline-secondary">Clear</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Ticket 
                        <th>Plate</th>
                        <th>Type</th>
                        <th>Slot</th>
                        <th>Owner</th>
                        <th>Check In</th>
                        <th>Duration</th>
                        <th>Rate</th>
                        <th>Issued By</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $t):
                    $iconMap = ['car' => 'bi-car-front-fill', 'motorcycle' => 'bi-bicycle', 'truck' => 'bi-truck'];
                    $icon = isset($iconMap[$t['vehicle_type']]) ? $iconMap[$t['vehicle_type']] : 'bi-car-front-fill';
                ?>
                <tr>
                    <td><span class="ticket-number" style="font-size:.75rem"><?= sanitize($t['ticket_number']) ?></span></td>
                    <td><strong><?= sanitize($t['plate_number']) ?></strong></td>
                    <td><i class="bi <?= $icon ?> me-1 text-muted"></i><?= ucfirst($t['vehicle_type']) ?></td>
                    <td><span class="badge bg-primary-subtle text-primary"><?= sanitize($t['slot_number']) ?></span> <small class="text-muted">Fl. <?= sanitize($t['floor']) ?></small></td>
                    <td>
                        <?= $t['owner_name'] ? sanitize($t['owner_name']) : '<span class="text-muted">&mdash;</span>' ?>
                        <?php if ($t['owner_phone']): ?><br><small class="text-muted"><?= sanitize($t['owner_phone']) ?></small><?php endif; ?>
                    </td>
                    <td><?= date('d/m/Y H:i', strtotime($t['check_in'])) ?></td>
                    <td><span class="badge bg-warning-subtle text-warning fw-semibold" data-checkin="<?= $t['check_in'] ?>">--</span></td>
                    <td><?= formatMoney($t['rate_per_hour']) ?>/hr</td>
                    <td><?= sanitize($t['issued_by_name']) ?></td>
                    <td class="text-end">
                        <a href="ticket_view.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-outline-secondary" title="View Ticket">
                            <i class="bi bi-eye"></i>
                        </a>
                        <a href="checkout.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-primary" title="Check Out">
                            <i class="bi bi-box-arrow-right"></i> Checkout
                        </a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($tickets)): ?>
                <tr><td colspan="10" class="text-center text-muted py-5">
                    <i class="bi bi-check-circle fs-1 d-block mb-2"></i>
                    <?= $search ? 'No active tickets match "' . sanitize($search) . '".' : 'No vehicles currently parked.' ?>
                </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
