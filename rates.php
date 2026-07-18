<?php
require_once __DIR__ . '/includes/config.php';
requireAdmin();
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vehicleTypes = ['car', 'motorcycle', 'truck'];
    $changes = [];
    foreach ($vehicleTypes as $vt) {
        if (isset($_POST['rate_' . $vt])) {
            $rate  = (float)$_POST['rate_' . $vt];
            $min   = (float)$_POST['min_' . $vt];
            $grace = (int)$_POST['grace_' . $vt];

            if ($rate < 0 || $min < 0 || $grace < 0) {
                redirect(BASE_URL . '/rates.php', 'Values cannot be negative.', 'error');
            }

            $stmt = $db->prepare("UPDATE rates SET rate_per_hour=?, minimum_charge=?, grace_period_minutes=? WHERE vehicle_type=?");
            $stmt->execute([$rate, $min, $grace, $vt]);
            $changes[] = "$vt: " . formatMoney($rate) . "/hr";
        }
    }
    logActivity('RATES_UPDATED', 'Updated rates -> ' . implode(', ', $changes));
    redirect(BASE_URL . '/rates.php', 'Parking rates updated successfully.', 'success');
}

$rates = $db->query("SELECT * FROM rates")->fetchAll(PDO::FETCH_ASSOC);
$rateMap = [];
foreach ($rates as $r) $rateMap[$r['vehicle_type']] = $r;

include __DIR__ . '/includes/header.php';

$config = [
    'car'        => ['label' => 'Car',        'icon' => 'bi-car-front-fill', 'color' => 'blue'],
    'motorcycle' => ['label' => 'Motorcycle', 'icon' => 'bi-bicycle',        'color' => 'green'],
    'truck'      => ['label' => 'Truck',      'icon' => 'bi-truck',          'color' => 'yellow'],
];
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-cash-coin me-2 text-primary"></i>Parking Rates</h1>
        <p class="page-subtitle">Set the hourly rate, minimum charge, and free grace period per vehicle type.</p>
    </div>
</div>

<div class="alert alert-info">
    <i class="bi bi-info-circle me-2"></i>
    <strong>How billing works:</strong> the first <em>grace period</em> minutes are free. After that, the total parked
    time is rounded up to the next full hour and billed at the hourly rate &mdash; but never less than the minimum charge.
</div>

<form method="POST">
<div class="row g-3">
    <?php foreach ($config as $type => $c): $r = isset($rateMap[$type]) ? $rateMap[$type] : ['rate_per_hour'=>0,'minimum_charge'=>0,'grace_period_minutes'=>15]; ?>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <span class="stat-icon <?= $c['color'] ?>" style="width:36px;height:36px;font-size:1rem;"><i class="bi <?= $c['icon'] ?>"></i></span>
                <?= $c['label'] ?>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Hourly Rate (<?= CURRENCY_SIGN ?>)</label>
                    <div class="input-group">
                        <span class="input-group-text"><?= CURRENCY_SIGN ?></span>
                        <input type="number" step="0.01" min="0" name="rate_<?= $type ?>" class="form-control" value="<?= $r['rate_per_hour'] ?>" required>
                        <span class="input-group-text">/ hr</span>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Minimum Charge (<?= CURRENCY_SIGN ?>)</label>
                    <div class="input-group">
                        <span class="input-group-text"><?= CURRENCY_SIGN ?></span>
                        <input type="number" step="0.01" min="0" name="min_<?= $type ?>" class="form-control" value="<?= $r['minimum_charge'] ?>" required>
                    </div>
                    <div class="form-text">Charged even if the calculated fee is lower (excluding free grace period).</div>
                </div>
                <div class="mb-0">
                    <label class="form-label">Free Grace Period (minutes)</label>
                    <div class="input-group">
                        <input type="number" step="1" min="0" name="grace_<?= $type ?>" class="form-control" value="<?= $r['grace_period_minutes'] ?>" required>
                        <span class="input-group-text">min</span>
                    </div>
                    <div class="form-text">No charge if the vehicle leaves within this time.</div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="d-flex justify-content-end mt-3">
    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check-circle me-1"></i>Save Rates</button>
</div>
</form>

<?php include __DIR__ . '/includes/footer.php'; ?>
