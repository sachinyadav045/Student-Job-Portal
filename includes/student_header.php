<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$is_dashboard_shell = true;
$base_path = '../';
$current_page = basename($_SERVER['PHP_SELF']);
$page_title = $page_title ?? 'Student Portal | JobPortal';
$page_heading = $page_heading ?? 'Student Workspace';

if (!isset($student) || !is_array($student) || empty($student['full_name'])) {
    $stmt_hdr = $pdo->prepare("SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
    $stmt_hdr->execute([$_SESSION['user_id']]);
    $student_hdr = $stmt_hdr->fetch();
    if (!$student_hdr) {
        header("Location: ../login.php");
        exit();
    }
    $student = isset($student) && is_array($student) ? array_merge($student_hdr, $student) : $student_hdr;
}

$unread_notifs = getUnreadNotificationCount($pdo, (int)$_SESSION['user_id']);
$student_display_name = $student['full_name'] ?? 'Student';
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
                <span class="brand-logo-icon"><i class="bi bi-mortarboard-fill"></i></span>
                <span>Job<span class="accent">Portal</span></span>
            </a>
            <button type="button" class="btn btn-sm text-white d-lg-none p-1" id="sidebarCloseBtn" aria-label="Close menu">
                <i class="bi bi-x-lg fs-5"></i>
            </button>
        </div>

        <nav class="sidebar-nav">
            <div class="sidebar-section-label">Career Center</div>
            <a href="dashboard.php" class="sidebar-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-grid-1x2-fill"></i> Dashboard</span>
            </a>
            <a href="view_jobs.php" class="sidebar-link <?= ($current_page === 'view_jobs.php' || $current_page === 'job_details.php') ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-search"></i> Browse Jobs</span>
            </a>
            <a href="saved_jobs.php" class="sidebar-link <?= $current_page === 'saved_jobs.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-bookmark-heart-fill"></i> Saved Jobs</span>
            </a>
            <a href="my_applications.php" class="sidebar-link <?= $current_page === 'my_applications.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-file-earmark-check-fill"></i> My Applications</span>
            </a>
            <a href="../companies.php" class="sidebar-link">
                <span class="link-left"><i class="bi bi-buildings"></i> Companies</span>
            </a>

            <div class="sidebar-section-label mt-3">Profile &amp; Resume</div>
            <a href="resume.php" class="sidebar-link <?= $current_page === 'resume.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-file-earmark-pdf-fill"></i> My Resume</span>
            </a>
            <a href="skills.php" class="sidebar-link <?= $current_page === 'skills.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-stars"></i> Manage Skills</span>
            </a>
            <a href="my_projects.php" class="sidebar-link <?= $current_page === 'my_projects.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-kanban-fill"></i> My Projects</span>
            </a>
            <a href="profile.php" class="sidebar-link <?= $current_page === 'profile.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-person-badge-fill"></i> My Profile</span>
            </a>
            <a href="notifications.php" class="sidebar-link <?= $current_page === 'notifications.php' ? 'active' : '' ?>">
                <span class="link-left"><i class="bi bi-bell-fill"></i> Notifications</span>
                <?php if ($unread_notifs > 0): ?>
                    <span class="badge rounded-pill bg-danger"><?= $unread_notifs ?></span>
                <?php endif; ?>
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="../index.php" class="sidebar-link mb-1">
                <span class="link-left"><i class="bi bi-house-door"></i> Public Home</span>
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
                    <small class="text-muted d-none d-sm-inline">Student Career Workspace</small>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3">
                <a href="resume.php" class="btn btn-soft-teal btn-sm d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="bi bi-upload"></i> Resume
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
                        <?= renderStudentAvatar($student['profile_image'] ?? '', $student_display_name, '../', 'w-100 h-100') ?>
                    </div>
                    <div class="d-none d-md-block lh-sm">
                        <div class="fw-semibold small text-dark"><?= e($student_display_name) ?></div>
                        <small class="text-muted" style="font-size: 0.75rem;">Student Account</small>
                    </div>
                </div>
            </div>
        </header>

        <main class="app-content">
