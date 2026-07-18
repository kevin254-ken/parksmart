<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();

$db = getDB();


$totalSlots     = $db->query("SELECT COUNT(*) FROM parking_slots")->fetchColumn();
$availableSlots = $db->query("SELECT COUNT(*) FROM parking_slots WHERE status='available'")->fetchColumn();
$occupiedSlots  = $db->query("SELECT COUNT(*) FROM parking_slots WHERE status='occupied'")->fetchColumn();
$activeTickets  = $db->query("SELECT COUNT(*) FROM tickets WHERE status='active'")->fetchColumn();
$todayRevenue   = $db->query("SELECT COALESCE(SUM(total_amount),0) FROM tickets WHERE DATE(check_out)=CURDATE() AND status='completed' AND payment_status='paid'")->fetchColumn();
$todayTickets   = $db->query("SELECT COUNT(*) FROM tickets WHERE DATE(check_in)=CURDATE()")->fetchColumn();
$monthRevenue   = $db->query("SELECT COALESCE(SUM(total_amount),0) FROM tickets WHERE MONTH(check_out)=MONTH(CURDATE()) AND YEAR(check_out)=YEAR(CURDATE()) AND status='completed' AND payment_status='paid'")->fetchColumn();


$recentTickets  = $db->query("
    SELECT t.*, v.plate_number, v.vehicle_type, ps.slot_number, u.full_name as issued_by_name
    FROM tickets t
    JOIN vehicles v ON t.vehicle_id = v.id
    JOIN parking_slots ps ON t.slot_id = ps.id
    JOIN users u ON t.issued_by = u.id
    ORDER BY t.check_in DESC LIMIT 10
")->fetchAll();


$floors = $db->query("
    SELECT floor, 
           COUNT(*) as total,
           SUM(status='available') as available,
           SUM(status='occupied') as occupied
    FROM parking_slots GROUP BY floor ORDER BY floor
")->fetchAll();


$chartLabels = [];
$chartData = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $chartLabels[] = date('D', strtotime($date));
    $stmt = $db->prepare("SELECT COALESCE(SUM(total_amount),0) FROM tickets WHERE DATE(check_out)=? AND status='completed' AND payment_status='paid'");
    $stmt->execute([$date]);
    $chartData[] = (float)$stmt->fetchColumn();
}

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-speedometer2 me-2 text-primary"></i>Dashboard</h1>
        <p class="page-subtitle">Welcome back, <?= sanitize($_SESSION['full_name']) ?>! Here's today's overview.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="tickets.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Issue Ticket
        </a>
        <a href="verify.php" target="_blank" class="btn btn-outline-secondary">
            <i class="bi bi-qr-code-scan me-1"></i>Verify QR
        </a>
    </div>
</div>


<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-grid-3x3-gap"></i></div>
            <div>
                <div class="stat-value"><?= $totalSlots ?></div>
                <div class="stat-label">Total Slots</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check-circle"></i></div>
            <div>
                <div class="stat-value text-success"><?= $availableSlots ?></div>
                <div class="stat-label">Available</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-car-front"></i></div>
            <div>
                <div class="stat-value text-danger"><?= $occupiedSlots ?></div>
                <div class="stat-label">Occupied</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon yellow"><i class="bi bi-ticket-perforated"></i></div>
            <div>
                <div class="stat-value text-warning"><?= $activeTickets ?></div>
                <div class="stat-label">Active Tickets</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-cash-stack"></i></div>
            <div>
                <div class="stat-value" style="font-size:1.1rem"><?= formatMoney($todayRevenue) ?></div>
                <div class="stat-label">Today's Revenue</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-calendar-check"></i></div>
            <div>
                <div class="stat-value"><?= $todayTickets ?></div>
                <div class="stat-label">Today's Tickets</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon yellow"><i class="bi bi-graph-up"></i></div>
            <div>
                <div class="stat-value" style="font-size:1.1rem"><?= formatMoney($monthRevenue) ?></div>
                <div class="stat-label">Month Revenue</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon red"><i class="bi bi-percent"></i></div>
            <div>
                <div class="stat-value"><?= $totalSlots > 0 ? round(($occupiedSlots/$totalSlots)*100) : 0 ?>%</div>
                <div class="stat-label">Occupancy Rate</div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-layers text-primary"></i> Floor Overview
            </div>
            <div class="card-body">
                <?php foreach ($floors as $floor): ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="fw-600">Floor <?= sanitize($floor['floor']) ?></span>
                        <span class="text-muted small"><?= $floor['available'] ?> / <?= $floor['total'] ?> free</span>
                    </div>
                    <?php $pct = $floor['total'] > 0 ? ($floor['occupied']/$floor['total'])*100 : 0; ?>
                    <div class="progress" style="height:8px; border-radius:4px">
                        <div class="progress-bar <?= $pct > 80 ? 'bg-danger' : ($pct > 50 ? 'bg-warning' : 'bg-success') ?>"
                             style="width:<?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
                <a href="slots.php" class="btn btn-sm btn-outline-primary mt-2 w-100">
                    <i class="bi bi-grid me-1"></i>View All Slots
                </a>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header"><i class="bi bi-bar-chart-line text-primary"></i> Revenue (Last 7 Days)</div>
            <div class="card-body">
                <canvas id="revenueChart" height="180"></canvas>
            </div>
        </div>
    </div>

    
    <div class="col-md-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history text-primary"></i> Recent Tickets</span>
                <a href="active_tickets.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Ticket 
                                <th>Plate</th>
                                <th>Slot</th>
                                <th>Check In</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recentTickets as $t): ?>
                        <tr>
                            <td><span class="ticket-number" style="font-size:.75rem"><?= sanitize($t['ticket_number']) ?></span></td>
                            <td><strong><?= sanitize($t['plate_number']) ?></strong></td>
                            <td><?= sanitize($t['slot_number']) ?></td>
                            <td><?= date('d/m H:i', strtotime($t['check_in'])) ?></td>
                            <td>
                                <?php if ($t['status'] === 'active'): ?>
                                <span data-checkin="<?= $t['check_in'] ?>">--</span>
                                <?php else: ?>
                                <?= $t['duration_minutes'] ?>m
                                <?php endif; ?>
                            </td>
                            <td><span class="badge-status status-<?= $t['status'] ?>"><?= ucfirst($t['status']) ?></span></td>
                            <td>
                                <a href="ticket_view.php?id=<?= $t['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($recentTickets)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No tickets yet today</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraJS = '<script>
const revCtx = document.getElementById("revenueChart");
if (revCtx) {
    new Chart(revCtx, {
        type: "bar",
        data: {
            labels: ' . json_encode($chartLabels) . ',
            datasets: [{
                label: "Revenue (KSh)",
                data: ' . json_encode($chartData) . ',
                backgroundColor: "rgba(26,86,219,.18)",
                borderColor: "#1a56db",
                borderWidth: 2,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, ticks: { callback: v => "KSh " + v.toLocaleString() } },
                x: { grid: { display: false } }
            }
        }
    });
}
</script>';
include __DIR__ . '/includes/footer.php';
?>
