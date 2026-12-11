<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$is_dashboard_shell = true;
$base_path = '../';
$current_page = basename($_SERVER['PHP_SELF']);
$page_title = $page_title ?? 'Company Portal | JobPortal';
$page_heading = $page_heading ?? 'Recruiter Workspace';

if (!isset($company) || !is_array($company) || empty($company['company_name'])) {
    $stmt_hdr = $pdo->prepare("SELECT c.*, u.email FROM companies c JOIN users u ON c.user_id = u.id WHERE c.user_id = ?");
    $stmt_hdr->execute([$_SESSION['user_id']]);
    $company_hdr = $stmt_hdr->fetch();
    if (!$company_hdr) {
        header("Location: ../login.php");
        exit();
    }
    $company = isset($company) && is_array($company) ? array_merge($company_hdr, $company) : $company_hdr;
}

$unread_notifs = getUnreadNotificationCount($pdo, (int)$_SESSION['user_id']);
$company_display_name = $company['company_name'] ?? 'Company';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="app-shell">
    <!-- Sidebar -->
    <aside class="app-sidebar" id="appSidebar">
        <div class="sidebar-header d-flex align-items-center justify-content-between">
            <a href="dashboard.php" class="brand-logo">
                <span class="brand-logo-icon"><i class="bi bi-buildings-fill"></i></span>
                <span>Job<span class="accent">Portal</span></span>
            </a>
            <button type="button" class="btn btn-sm text-white d-lg-none p-1" id="sidebarCloseBtn" aria-label="Close menu">
                <i class="bi bi-x-lg fs-5"></i>
            </button>
        </div>

        <nav class="sidebar-nav">
            <div class="sidebar-section-label">Recruitment</div>
            <a href="dashboard.php" class="sidebar-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-grid-1x2-fill"></i> Dashboard</span>
            </a>
            <a href="post_job.php" class="sidebar-link <?= $current_page === 'post_job.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-plus-circle-fill"></i> Post New Job</span>
            </a>
            <a href="manage_jobs.php" class="sidebar-link <?= $current_page === 'manage_jobs.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-briefcase-fill"></i> Manage Jobs</span>
            </a>
            <a href="projects.php" class="sidebar-link <?= $current_page === 'projects.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-code-square"></i> Assessment Projects</span>
            </a>
            <a href="view_applications.php" class="sidebar-link <?= $current_page === 'view_applications.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-kanban-fill"></i> Applications</span>
            </a>
            <a href="browse_students.php" class="sidebar-link <?= ($current_page === 'browse_students.php' || $current_page === 'student_profile.php') ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-people-fill"></i> Browse Students</span>
            </a>

            <div class="sidebar-section-label mt-3">Company &amp; Alerts</div>
            <a href="profile.php" class="sidebar-link <?= $current_page === 'profile.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-building-gear"></i> Company Profile</span>
            </a>
            <a href="notifications.php" class="sidebar-link <?= $current_page === 'notifications.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-bell-fill"></i> Notifications</span>
                <?php if ($unread_notifs > 0): ?>
                    <span class="badge rounded-pill bg-danger"><?= $unread_notifs ?></span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../companies.php" class="sidebar-link mb-1">
                <span class="link-left"><i class="bi bi-globe"></i> Public Directory</span>
            </a>
            <a href="../logout.php" class="sidebar-link text-danger-emphasis">
                <span class="link-left"><i class="bi bi-box-arrow-right"></i> Logout</span>
            </a>
        </div>
    </aside>

    <!-- Main Workspace -->
    <div class="app-main">
        <header class="app-topbar">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-soft-navy btn-sm d-lg-none" id="sidebarToggleBtn" aria-label="Open navigation">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h5 class="mb-0 fw-bold"><?= e($page_heading) ?></h5>
                    <small class="text-muted d-none d-sm-inline">Employer Hiring Workspace</small>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 gap-sm-3">
                <a href="post_job.php" class="btn btn-teal btn-sm d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-lg"></i> Post Job
                </a>

                <a href="notifications.php" class="btn btn-soft-navy btn-sm position-relative" title="Notifications">
                    <i class="bi bi-bell"></i>
                    <?php if ($unread_notifs > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.65rem;">
                            <?= $unread_notifs ?>
                        </span>
                    <?php endif; ?>
                </a>

                <div class="d-flex align-items-center gap-2">
                    <div style="width: 38px; height: 38px;">
                        <?= renderCompanyLogo($company['logo'] ?? '', $company_display_name, '../', 'w-100 h-100') ?>
                    </div>
                    <div class="d-none d-md-block lh-sm">
                        <div class="fw-semibold small text-dark"><?= e($company_display_name) ?></div>
                        <small class="text-muted" style="font-size: 0.75rem;">Company Account</small>
                    </div>
                </div>
            </div>
        </header>

        <main class="app-content">