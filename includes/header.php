<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$base_path = $base_path ?? '';
$page_title = $page_title ?? 'JobPortal — Student Recruitment Platform';
$body_class = $body_class ?? '';
$head_only = $head_only ?? false;
$role = $_SESSION['role'] ?? null;
$current_pub = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base_path ?>assets/css/style.css">
</head>
<body class="<?= htmlspecialchars($body_class, ENT_QUOTES, 'UTF-8') ?>">
<?php if (!$head_only): ?>
<nav class="navbar navbar-expand-lg public-navbar fixed-top">
    <div class="container">
        <a class="brand-logo" href="<?= $base_path ?>index.php">
            <span class="brand-logo-icon"><i class="bi bi-briefcase-fill"></i></span>
            <span>Job<span class="accent">Portal</span></span>
        </a>

        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#publicNavMenu" aria-controls="publicNavMenu" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNavMenu">
            <ul class="navbar-nav mx-auto align-items-lg-center gap-lg-1 mt-3 mt-lg-0">
                <li class="nav-item"><a class="nav-link <?= $current_pub === 'index.php' ? 'active' : '' ?>" href="<?= $base_path ?>index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link <?= $current_pub === 'jobs.php' ? 'active' : '' ?>" href="<?= $base_path ?>jobs.php">Jobs</a></li>
                <li class="nav-item"><a class="nav-link <?= ($current_pub === 'companies.php' || $current_pub === 'company_details.php') ? 'active' : '' ?>" href="<?= $base_path ?>companies.php">Companies</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= $base_path ?>index.php#how-it-works">How It Works</a></li>
            </ul>

            <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="<?= $base_path . ($role === 'company' ? 'company/dashboard.php' : 'student/dashboard.php') ?>" class="btn btn-teal">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                    <a href="<?= $base_path ?>logout.php" class="btn btn-outline-navy">Logout</a>
                <?php else: ?>
                    <a href="<?= $base_path ?>login.php" class="btn btn-outline-navy">Log In</a>
                    <a href="<?= $base_path ?>register.php" class="btn btn-navy">Sign Up</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>
