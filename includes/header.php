<?php
require_once __DIR__ . '/config.php';
requireLogin();
$flash = getFlash();
$currentUser = isset($_SESSION['username']) ? $_SESSION['username'] : '';
$currentRole = isset($_SESSION['role']) ? $_SESSION['role'] : '';
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= SITE_NAME ?> - Smart Parking</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>


<div class="d-flex" id="wrapper">
    <div id="sidebar" class="sidebar-wrapper">
        <div class="sidebar-brand">
            <i class="bi bi-p-circle-fill me-2"></i>
            <span><?= SITE_NAME ?></span>
        </div>
        <hr class="sidebar-divider">

        <nav class="sidebar-nav">
            <a href="<?= BASE_URL ?>/index.php" class="nav-link <?= $currentPage==='index'?'active':'' ?>">
                <i class="bi bi-speedometer2"></i><span>Dashboard</span>
            </a>
            <a href="<?= BASE_URL ?>/tickets.php" class="nav-link <?= $currentPage==='tickets'?'active':'' ?>">
                <i class="bi bi-ticket-perforated"></i><span>Issue Ticket</span>
            </a>
            <a href="<?= BASE_URL ?>/active_tickets.php" class="nav-link <?= $currentPage==='active_tickets'?'active':'' ?>">
                <i class="bi bi-clock-history"></i><span>Active Tickets</span>
            </a>
            <a href="<?= BASE_URL ?>/checkout.php" class="nav-link <?= $currentPage==='checkout'?'active':'' ?>">
                <i class="bi bi-box-arrow-right"></i><span>Check Out</span>
            </a>
            <a href="<?= BASE_URL ?>/verify.php" class="nav-link <?= $currentPage==='verify'?'active':'' ?>" target="_blank">
                <i class="bi bi-qr-code-scan"></i><span>Verify QR</span>
            </a>
            <a href="<?= BASE_URL ?>/slots.php" class="nav-link <?= $currentPage==='slots'?'active':'' ?>">
                <i class="bi bi-grid-3x3-gap"></i><span>Parking Slots</span>
            </a>
            <a href="<?= BASE_URL ?>/reports.php" class="nav-link <?= $currentPage==='reports'?'active':'' ?>">
                <i class="bi bi-bar-chart-line"></i><span>Reports</span>
            </a>
            <?php if (isAdmin()): ?>
            <hr class="sidebar-divider">
            <div class="sidebar-section-label">Admin</div>
            <a href="<?= BASE_URL ?>/users.php" class="nav-link <?= $currentPage==='users'?'active':'' ?>">
                <i class="bi bi-people"></i><span>Manage Users</span>
            </a>
            <a href="<?= BASE_URL ?>/rates.php" class="nav-link <?= $currentPage==='rates'?'active':'' ?>">
                <i class="bi bi-cash-coin"></i><span>Parking Rates</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <div class="user-avatar">
                    <?= strtoupper(substr($currentUser, 0, 1)) ?>
                </div>
                <div class="user-info">
                    <div class="user-name"><?= sanitize($currentUser) ?></div>
                    <div class="user-role"><?= ucfirst($currentRole) ?></div>
                </div>
            </div>
            <a href="<?= BASE_URL ?>/logout.php" class="btn-logout" title="Logout" data-confirm="Are you sure you want to log out?">
                <i class="bi bi-box-arrow-left"></i>
            </a>
        </div>
    </div>

    
    <div id="page-content-wrapper">
        
        <nav class="navbar top-navbar">
            <div class="d-flex align-items-center gap-3">
                <button id="sidebarToggle" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-list"></i>
                </button>
                <nav aria-label="breadcrumb" class="d-none d-md-block">
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/index.php">Home</a></li>
                        <li class="breadcrumb-item active"><?= ucwords(str_replace('_',' ',$currentPage)) ?></li>
                    </ol>
                </nav>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-success-subtle text-success fw-normal">
                    <i class="bi bi-circle-fill me-1" style="font-size:8px"></i>Online
                </span>
                <span class="text-muted small d-none d-md-block">
                    <i class="bi bi-clock me-1"></i>
                    <span id="live-clock" data-login="<?= isset($_SESSION['login_time']) ? (int)$_SESSION['login_time'] : '' ?>"></span>
                </span>
            </div>
        </nav>

        <div class="main-content">
            <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : $flash['type'] ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-<?= $flash['type']==='success'?'check-circle':'exclamation-triangle' ?> me-2"></i>
                <?= sanitize($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
