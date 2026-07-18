<?php
require_once __DIR__ . '/includes/config.php';
requireLogin();
$db = getDB();

$startDate = sanitize(isset($_GET['start']) ? $_GET['start'] : date('Y-m-01'));
$endDate   = sanitize(isset($_GET['end']) ? $_GET['end'] : date('Y-m-d'));


if (!strtotime($startDate)) $startDate = date('Y-m-01');
if (!strtotime($endDate)) $endDate = date('Y-m-d');
if ($startDate > $endDate) { $tmp = $startDate; $startDate = $endDate; $endDate = $tmp; }


$stmt = $db->prepare("SELECT COUNT(*) as total_tickets, COALESCE(SUM(total_amount),0) as total_revenue, COALESCE(AVG(duration_minutes),0) as avg_duration
    FROM tickets WHERE status='completed' AND DATE(check_out) BETWEEN ? AND ?");
$stmt->execute([$startDate, $endDate]);
$summary = $stmt->fetch();

$stmt = $db->prepare("SELECT COUNT(*) FROM tickets WHERE DATE(check_in) BETWEEN ? AND ?");
$stmt->execute([$startDate, $endDate]);
$totalEntries = $stmt->fetchColumn();


$stmt = $db->prepare("SELECT v.vehicle_type, COUNT(*) as cnt, COALESCE(SUM(t.total_amount),0) as revenue
    FROM tickets t JOIN vehicles v ON t.vehicle_id = v.id
    WHERE t.status='completed' AND DATE(t.check_out) BETWEEN ? AND ?
    GROUP BY v.vehicle_type");
$stmt->execute([$startDate, $endDate]);
$byType = $stmt->fetchAll();


$stmt = $db->prepare("SELECT payment_method, COUNT(*) as cnt, COALESCE(SUM(total_amount),0) as revenue
    FROM tickets WHERE status='completed' AND DATE(check_out) BETWEEN ? AND ? GROUP BY payment_method");
$stmt->execute([$startDate, $endDate]);
$byPayment = $stmt->fetchAll();


$stmt = $db->prepare("SELECT DATE(check_out) as d, COALESCE(SUM(total_amount),0) as revenue, COUNT(*) as cnt
    FROM tickets WHERE status='completed' AND DATE(check_out) BETWEEN ? AND ?
    GROUP BY DATE(check_out) ORDER BY d");
$stmt->execute([$startDate, $endDate]);
$dailyRows = $stmt->fetchAll();
$dailyMap = [];
foreach ($dailyRows as $r) $dailyMap[$r['d']] = $r;

$chartLabels = [];
$chartRevenue = [];
$period = new DatePeriod(new DateTime($startDate), new DateInterval('P1D'), (new DateTime($endDate))->modify('+1 day'));
foreach ($period as $date) {
    $key = $date->format('Y-m-d');
    $chartLabels[] = $date->format('d M');
    $chartRevenue[] = isset($dailyMap[$key]) ? (float)$dailyMap[$key]['revenue'] : 0;
}


$stmt = $db->prepare("SELECT t.*, v.plate_number, v.vehicle_type, ps.slot_number, u.full_name as issued_by_name
    FROM tickets t JOIN vehicles v ON t.vehicle_id=v.id JOIN parking_slots ps ON t.slot_id=ps.id JOIN users u ON t.issued_by=u.id
    WHERE t.status='completed' AND DATE(t.check_out) BETWEEN ? AND ? ORDER BY t.check_out DESC LIMIT 100");
$stmt->execute([$startDate, $endDate]);
$transactions = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';

$typeColors = ['car' => '#1a56db', 'motorcycle' => '#057a55', 'truck' => '#c27803'];
$paymentColors = ['cash' => '#1a56db', 'mpesa' => '#057a55', 'card' => '#7c3aed'];
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-bar-chart-line me-2 text-primary"></i>Reports</h1>
        <p class="page-subtitle">Revenue and traffic analysis for the selected period.</p>
    </div>
</div>


<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label mb-1">From</label>
                <input type="date" name="start" class="form-control form-control-sm" value="<?= sanitize($startDate) ?>">
            </div>
            <div class="col-auto">
                <label class="form-label mb-1">To</label>
                <input type="date" name="end" class="form-control form-control-sm" value="<?= sanitize($endDate) ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Apply</button>
            </div>
            <div class="col-auto d-flex gap-1">
                <a href="?start=<?= date('Y-m-d') ?>&end=<?= date('Y-m-d') ?>" class="btn btn-sm btn-outline-secondary">Today</a>
                <a href="?start=<?= date('Y-m-d', strtotime('-6 days')) ?>&end=<?= date('Y-m-d') ?>" class="btn btn-sm btn-outline-secondary">Last 7 Days</a>
                <a href="?start=<?= date('Y-m-01') ?>&end=<?= date('Y-m-d') ?>" class="btn btn-sm btn-outline-secondary">This Month</a>
            </div>
        </form>
    </div>
</div>


<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="bi bi-ticket-perforated"></i></div>
            <div><div class="stat-value"><?= $totalEntries ?></div><div class="stat-label">Vehicles Entered</div></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="bi bi-check2-square"></i></div>
            <div><div class="stat-value"><?= $summary['total_tickets'] ?></div><div class="stat-label">Completed Tickets</div></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon yellow"><i class="bi bi-cash-stack"></i></div>
            <div><div class="stat-value" style="font-size:1.2rem"><?= formatMoney($summary['total_revenue']) ?></div><div class="stat-label">Total Revenue</div></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div class="stat-icon purple"><i class="bi bi-stopwatch"></i></div>
            <div><div class="stat-value"><?= round($summary['avg_duration']) ?>m</div><div class="stat-label">Avg. Duration</div></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-graph-up text-primary"></i> Daily Revenue</div>
            <div class="card-body"><canvas id="dailyChart" height="220"></canvas></div>
        </div>
    </div>
    
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-pie-chart text-primary"></i> Revenue by Vehicle Type</div>
            <div class="card-body">
                <canvas id="typeChart" height="220"></canvas>
                <?php if (empty($byType)): ?>
                <p class="text-center text-muted small mt-3 mb-0">No completed tickets in this period.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-credit-card text-primary"></i> Payment Methods</div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Method</th><th>Count</th><th>Revenue</th></tr></thead>
                    <tbody>
                        <?php foreach ($byPayment as $p): ?>
                        <tr>
                            <td><?= $p['payment_method'] ? strtoupper($p['payment_method']) : 'N/A' ?></td>
                            <td><?= $p['cnt'] ?></td>
                            <td><?= formatMoney($p['revenue']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($byPayment)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">No data</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-car-front text-primary"></i> Vehicle Type Breakdown</div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Type</th><th>Tickets</th><th>Revenue</th><th>Avg. per Ticket</th></tr></thead>
                    <tbody>
                        <?php foreach ($byType as $t): ?>
                        <tr>
                            <td><?= ucfirst($t['vehicle_type']) ?></td>
                            <td><?= $t['cnt'] ?></td>
                            <td><?= formatMoney($t['revenue']) ?></td>
                            <td><?= formatMoney($t['cnt'] > 0 ? $t['revenue'] / $t['cnt'] : 0) ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($byType)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No data</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-list-ul text-primary"></i> Completed Transactions</span>
        <span class="badge bg-secondary"><?= count($transactions) ?> records</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr><th>Ticket 
                </thead>
                <tbody>
                <?php foreach ($transactions as $t): ?>
                <tr>
                    <td><span class="ticket-number" style="font-size:.72rem"><?= sanitize($t['ticket_number']) ?></span></td>
                    <td><strong><?= sanitize($t['plate_number']) ?></strong></td>
                    <td><?= ucfirst($t['vehicle_type']) ?></td>
                    <td><?= sanitize($t['slot_number']) ?></td>
                    <td><?= date('d/m H:i', strtotime($t['check_in'])) ?></td>
                    <td><?= date('d/m H:i', strtotime($t['check_out'])) ?></td>
                    <td><?= floor($t['duration_minutes']/60) ?>h <?= $t['duration_minutes']%60 ?>m</td>
                    <td><?= formatMoney($t['total_amount']) ?></td>
                    <td><span class="badge-status status-paid"><?= strtoupper($t['payment_method']) ?></span></td>
                    <td><?= sanitize($t['issued_by_name']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($transactions)): ?>
                <tr><td colspan="10" class="text-center text-muted py-5">No completed transactions in this period.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$extraJS = '<script>
const dailyCtx = document.getElementById("dailyChart");
if (dailyCtx) {
    new Chart(dailyCtx, {
        type: "line",
        data: {
            labels: ' . json_encode($chartLabels) . ',
            datasets: [{
                label: "Revenue (KSh)",
                data: ' . json_encode($chartRevenue) . ',
                borderColor: "#1a56db",
                backgroundColor: "rgba(26,86,219,.1)",
                tension: .3,
                fill: true,
                pointRadius: 3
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

const typeCtx = document.getElementById("typeChart");
if (typeCtx) {
    new Chart(typeCtx, {
        type: "doughnut",
        data: {
            labels: ' . json_encode(array_map(function($t) { return ucfirst($t['vehicle_type']); }, $byType)) . ',
            datasets: [{
                data: ' . json_encode(array_map(function($t) { return (float)$t['revenue']; }, $byType)) . ',
                backgroundColor: ' . json_encode(array_map(function($t) use ($typeColors) { return isset($typeColors[$t['vehicle_type']]) ? $typeColors[$t['vehicle_type']] : "#94a3b8"; }, $byType)) . '
            }]
        },
        options: {
            responsive: true,
            plugins: { legend: { position: "bottom" } }
        }
    });
}
</script>';
include __DIR__ . '/includes/footer.php';
?>
