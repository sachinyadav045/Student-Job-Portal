<<<<<<< HEAD
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JobPortal - Find Your Dream Job</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary: #2563eb;
            --secondary: #7c3aed;
            --dark: #0f172a;
            --light: #f8fafc;
        }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: var(--dark); overflow-x: hidden; }
        
        /* Navbar */
        .navbar { background: white; box-shadow: 0 2px 15px rgba(0,0,0,0.05); padding: 15px 0; }
        .nav-link { font-weight: 500; color: #64748b; margin: 0 10px; }
        .nav-link:hover { color: var(--primary); }
        .btn-login { border: 1px solid #e2e8f0; color: var(--dark); border-radius: 8px; padding: 8px 20px; }
        .btn-signup { background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white; border: none; border-radius: 8px; padding: 8px 20px; font-weight: 600; }

        /* Hero Section */
        .hero-section {
            padding: 80px 0;
            background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
            position: relative;
        }
        .hero-title { font-size: 3.5rem; font-weight: 800; line-height: 1.2; margin-bottom: 20px; }
        .hero-title span {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .hero-subtitle { font-size: 1.2rem; color: #64748b; margin-bottom: 40px; }

        /* Search Bar Box */
        .search-box {
            background: white;
            padding: 10px;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(37, 99, 235, 0.1);
            display: flex;
            gap: 10px;
            border: 1px solid #e2e8f0;
        }
        .search-input { border: none; box-shadow: none; padding: 15px; background: #f8fafc; border-radius: 8px; }
        .search-input:focus { background: white; box-shadow: 0 0 0 2px var(--primary); }

        /* Featured Jobs */
        .featured-section { padding: 60px 0; background: #fff; }
        .job-card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 25px;
            transition: all 0.3s ease;
            height: 100%;
            background: white;
        }
        .job-card:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,0,0,0.08); border-color: var(--primary); }
        .company-logo { width: 50px; height: 50px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.5rem; }
        .badge-type { background: #f1f5f9; color: #475569; font-size: 0.75rem; padding: 4px 10px; border-radius: 20px; }
        .salary { color: var(--primary); font-weight: 600; }

        /* Stats */
        .stats-section { background: #f8fafc; padding: 50px 0; }
        .stat-item h3 { font-size: 2.5rem; font-weight: 800; color: var(--primary); }

        /* Footer */
        footer { background: #0f172a; color: #94a3b8; padding: 40px 0; }
        footer a { color: #cbd5e1; text-decoration: none; }
        footer a:hover { color: white; }
    </style>
</head>
<body>

<!-- 🧭 Navbar -->
<nav class="navbar navbar-expand-lg fixed-top">
    <div class="container">
        <a class="navbar-brand fw-bold fs-4" href="#">
            <i class="bi bi-briefcase-fill text-primary"></i> Job<span class="text-secondary">Portal</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav mx-auto">
                <li class="nav-item"><a class="nav-link" href="#">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="student/view_jobs.php">Find Jobs</a></li>
                <li class="nav-item"><a class="nav-link" href="#">Companies</a></li>
            </ul>
            <div class="d-flex gap-2">
                <a href="login.php" class="btn btn-login">Log In</a>
                <a href="register.php" class="btn btn-signup">Sign Up</a>
            </div>
        </div>
    </div>
</nav>

<!-- 🚀 Hero Section -->
<section class="hero-section">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6 mb-5 mb-lg-0">
                <h1 class="hero-title">Find the <span>Right Job</span> <br> That Fits You</h1>
                <p class="hero-subtitle">Explore over 100+ job opportunities from top companies. The fastest way to land your dream role.</p>
                
                <!-- Search Bar -->
                <form action="student/view_jobs.php" method="GET" class="search-box mb-4">
                    <input type="text" name="search" class="form-control search-input" placeholder="Job title or keyword...">
                    <input type="text" name="city" class="form-control search-input" placeholder="Location (e.g. Delhi)">
                    <button type="submit" class="btn btn-signup px-4">Search</button>
                </form>

                <!-- Popular Tags -->
                <div class="d-flex align-items-center gap-2 text-muted small">
                    <span>Trending:</span>
                    <a href="student/view_jobs.php?field=IT" class="badge bg-light text-dark p-2">IT & Software</a>
                    <a href="student/view_jobs.php?field=Marketing" class="badge bg-light text-dark p-2">Marketing</a>
                    <a href="student/view_jobs.php?field=Design" class="badge bg-light text-dark p-2">Design</a>
                </div>
            </div>
            
            <!-- Hero Image / Illustration -->
            <div class="col-lg-6 text-center">
                <img src="https://cdni.iconscout.com/illustration/premium/thumb/job-search-2996644-2500076.png" alt="Job Search" class="img-fluid" style="max-height: 400px; filter: drop-shadow(0 10px 20px rgba(0,0,0,0.1));">
            </div>
        </div>
    </div>
</section>

<!-- 📊 Stats Section -->
<section class="stats-section">
    <div class="container">
        <div class="row text-center g-4">
            <div class="col-md-4">
                <div class="stat-item">
                    <h3>50+</h3>
                    <p class="text-muted fw-bold">Trusted Companies</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-item">
                    <h3>200+</h3>
                    <p class="text-muted fw-bold">Jobs Posted</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-item">
                    <h3>1000+</h3>
                    <p class="text-muted fw-bold">Candidates Registered</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 🔥 Featured Jobs -->
<section class="featured-section">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold">Featured Job Openings</h2>
            <p class="text-muted">Hand-picked jobs from top companies just for you</p>
        </div>

        <div class="row g-4">
            <!-- Job Card 1 -->
            <div class="col-md-4">
                <div class="job-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="company-logo bg-primary text-white"><i class="bi bi-windows"></i></div>
                            <div>
                                <h6 class="fw-bold mb-0">UI/UX Designer</h6>
                                <small class="text-muted">Microsoft</small>
                            </div>
                        </div>
                        <span class="badge-type">Full Time</span>
                    </div>
                    <div class="d-flex gap-2 mb-3">
                        <small class="text-muted"><i class="bi bi-geo-alt"></i> Bangalore</small>
                        <small class="text-muted"><i class="bi bi-clock"></i> 2 days ago</small>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                        <span class="salary">₹80k - ₹1.2L</span>
                        <a href="register.php" class="btn btn-sm btn-outline-primary">Apply Now</a>
                    </div>
                </div>
            </div>

            <!-- Job Card 2 -->
            <div class="col-md-4">
                <div class="job-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="company-logo bg-success text-white"><i class="bi bi-code-slash"></i></div>
                            <div>
                                <h6 class="fw-bold mb-0">React Developer</h6>
                                <small class="text-muted">TechFlow</small>
                            </div>
                        </div>
                        <span class="badge-type">Remote</span>
                    </div>
                    <div class="d-flex gap-2 mb-3">
                        <small class="text-muted"><i class="bi bi-geo-alt"></i> Remote</small>
                        <small class="text-muted"><i class="bi bi-clock"></i> 5 days ago</small>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                        <span class="salary">₹60k - ₹90k</span>
                        <a href="register.php" class="btn btn-sm btn-outline-primary">Apply Now</a>
                    </div>
                </div>
            </div>

            <!-- Job Card 3 -->
            <div class="col-md-4">
                <div class="job-card">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="company-logo bg-warning text-white"><i class="bi bi-megaphone"></i></div>
                            <div>
                                <h6 class="fw-bold mb-0">Marketing Lead</h6>
                                <small class="text-muted">GrowthBox</small>
                            </div>
                        </div>
                        <span class="badge-type">Hybrid</span>
                    </div>
                    <div class="d-flex gap-2 mb-3">
                        <small class="text-muted"><i class="bi bi-geo-alt"></i> Mumbai</small>
                        <small class="text-muted"><i class="bi bi-clock"></i> 1 week ago</small>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                        <span class="salary">₹50k - ₹75k</span>
                        <a href="register.php" class="btn btn-sm btn-outline-primary">Apply Now</a>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="text-center mt-5">
            <a href="student/view_jobs.php" class="btn btn-signup px-4 py-2 fs-5">View All Jobs <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</section>

<!-- 📜 Footer -->
<footer>
    <div class="container">
        <div class="row">
            <div class="col-md-4 mb-4">
                <h5 class="text-white mb-3">JobPortal</h5>
                <p class="small">Connecting talent with opportunity. The best place to find your next career move.</p>
            </div>
            <div class="col-md-4 mb-4">
                <h5 class="text-white mb-3">Quick Links</h5>
                <ul class="list-unstyled">
                    <li><a href="register.php">For Students</a></li>
                    <li><a href="register.php">For Companies</a></li>
                    <li><a href="#">About Us</a></li>
                    <li><a href="#">Contact</a></li>
                </ul>
            </div>
            <div class="col-md-4 mb-4">
                <h5 class="text-white mb-3">Contact Us</h5>
                <p class="small"><i class="bi bi-envelope me-2"></i> support@jobportal.com</p>
                <p class="small"><i class="bi bi-telephone me-2"></i> +91 98765 43210</p>
            </div>
        </div>
        <hr class="border-secondary">
        <div class="text-center small">
            &copy; 2026 JobPortal. All rights reserved.
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
=======
<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

$page_title = 'JobPortal — Find Your Dream Job & Build Your Future';
$role = $_SESSION['role'] ?? null;
$is_student = ($role === 'student');
$is_company = ($role === 'company');

$total_companies = 0;
$total_active_jobs = 0;
$total_students = 0;
$total_applications = 0;
$featured_jobs = [];
$featured_companies = [];
$trending_fields = [];

try {
    $total_companies = (int) $pdo->query("SELECT COUNT(*) FROM companies")->fetchColumn();
    $total_active_jobs = (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE status = 'active'")->fetchColumn();
    $total_students = (int) $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $total_applications = (int) $pdo->query("SELECT COUNT(*) FROM applications")->fetchColumn();

    $trending_fields = $pdo->query("SELECT DISTINCT COALESCE(NULLIF(job_category,''), job_field) AS cat FROM jobs WHERE status = 'active' HAVING cat IS NOT NULL AND cat != '' ORDER BY cat ASC LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);

    $stmt_jobs = $pdo->query("
        SELECT j.*, c.id AS comp_id, COALESCE(c.company_name, 'Hiring Company') AS company_name, c.industry, c.logo
        FROM jobs j
        LEFT JOIN companies c ON j.company_id = c.id
        WHERE j.status = 'active'
        ORDER BY j.posted_at DESC
        LIMIT 6
    ");
    $featured_jobs = $stmt_jobs->fetchAll();

    $stmt_comps = $pdo->query("
        SELECT c.*, COUNT(CASE WHEN j.status = 'active' THEN 1 END) AS active_jobs
        FROM companies c
        LEFT JOIN jobs j ON c.id = j.company_id
        GROUP BY c.id
        ORDER BY active_jobs DESC, c.id DESC
        LIMIT 4
    ");
    $featured_companies = $stmt_comps->fetchAll();
} catch (PDOException $e) {
    // Gracefully fallback if DB not initialized
}

$has_real_stats = ($total_companies + $total_active_jobs + $total_students) > 0;
$search_action = $is_student ? 'student/view_jobs.php' : 'jobs.php';

include 'includes/header.php';
?>

<!-- Hero Section -->
<section class="hero-section">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-7 fade-up">
                <span class="hero-eyebrow">
                    <i class="bi bi-stars"></i> Career Launchpad for Students &amp; Recruiters
                </span>
                <h1 class="hero-title">
                    Find Your <span class="text-teal">Dream Job</span> &amp; Build Your Future.
                </h1>
                <p class="hero-subtitle">
                    Connecting ambitious students and fresh graduates with verified companies. Upload your resume, showcase technical skills, explore company profiles, and track every application in real time.
                </p>

                <!-- Search Bar -->
                <form action="<?= e($search_action) ?>" method="GET" class="hero-search-bar mb-4">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <div class="input-icon-group">
                                <i class="bi bi-search input-icon"></i>
                                <input type="text" name="search" class="form-control" placeholder="Job title, skill, or company...">
                            </div>
                        </div>
                        <div class="col-md-4 border-md-start position-relative">
                            <div class="input-icon-group">
                                <i class="bi bi-geo-alt input-icon"></i>
                                <input type="text" name="city" class="form-control" placeholder="Location (e.g. Delhi, Remote)"
                                       data-location-autocomplete data-list-target="heroLocList" autocomplete="off">
                            </div>
                            <div id="heroLocList" class="list-group autocomplete-dropdown d-none"></div>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button type="submit" class="btn btn-teal py-2.5">
                                Search Jobs
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Primary CTA Buttons -->
                <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
                    <a href="<?= $is_student ? 'student/view_jobs.php' : 'jobs.php' ?>" class="btn btn-navy btn-lg px-4">
                        <i class="bi bi-briefcase me-2"></i>Find Jobs
                    </a>
                    <a href="<?= $is_company ? 'company/post_job.php' : 'register.php?role=company' ?>" class="btn btn-outline-navy btn-lg px-4">
                        <i class="bi bi-building-add me-2"></i>Hire Talent
                    </a>
                </div>

                <?php if (!empty($trending_fields)): ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 small">
                        <span class="text-muted fw-semibold">Active Categories:</span>
                        <?php foreach ($trending_fields as $tf): ?>
                            <a href="<?= $is_student ? 'student/view_jobs.php?field=' . urlencode($tf) : 'jobs.php?category=' . urlencode($tf) ?>" class="skill-pill text-decoration-none">
                                <?= e($tf) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Visual Preview Card -->
            <div class="col-lg-5 d-none d-lg-block fade-up">
                <div class="position-relative ps-3">
                    <div class="hero-visual-card">
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom">
                            <div class="d-flex align-items-center gap-3">
                                <div class="avatar-circle"><i class="bi bi-briefcase-fill"></i></div>
                                <div>
                                    <h6 class="fw-bold mb-0">Smart Recruitment Portal</h6>
                                    <small class="text-muted">Verified Companies &amp; Resume Matching</small>
                                </div>
                            </div>
                            <span class="status-badge status-active"><i class="bi bi-check-circle"></i> Live</span>
                        </div>

                        <div class="p-3 rounded-3 mb-3" style="background: #F8FAFC; border: 1px solid #E2E8F0;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-semibold small text-dark">Application Pipeline</span>
                                <span class="badge rounded-pill" style="background: #CCFBF1; color: #0D9488;">Real-Time</span>
                            </div>
                            <div class="d-flex gap-2 flex-wrap">
                                <span class="status-badge status-applied">Pending</span>
                                <span class="status-badge status-shortlisted">Shortlisted</span>
                                <span class="status-badge status-interview">Interview</span>
                                <span class="status-badge status-hired">Selected</span>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-6">
                                <div class="p-3 rounded-3 border bg-white">
                                    <div class="text-muted small mb-1">Resume Ready</div>
                                    <div class="fw-bold fs-6 text-navy">PDF / DOC / DOCX</div>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-3 rounded-3 border bg-white">
                                    <div class="text-muted small mb-1">API Powered</div>
                                    <div class="fw-bold fs-6" style="color: var(--teal-600);">Location &amp; Uni Search</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="floating-badge-card d-flex align-items-center gap-2" style="bottom: -18px; left: -10px;">
                        <span class="kpi-icon-box kpi-teal" style="width: 36px; height: 36px; font-size: 1rem;">
                            <i class="bi bi-file-earmark-check-fill"></i>
                        </span>
                        <div class="lh-sm">
                            <div class="fw-bold small text-dark">1-Click Resume Apply</div>
                            <small class="text-muted">Upload once, apply everywhere</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Real Data Statistics Strip -->
<?php if ($has_real_stats): ?>
<section class="stats-strip">
    <div class="container">
        <div class="row text-center g-4">
            <div class="col-6 col-md-3">
                <h3 class="mb-1"><?= number_format($total_active_jobs) ?></h3>
                <p>Active Job Openings</p>
            </div>
            <div class="col-6 col-md-3">
                <h3 class="mb-1"><?= number_format($total_companies) ?></h3>
                <p>Registered Companies</p>
            </div>
            <div class="col-6 col-md-3">
                <h3 class="mb-1"><?= number_format($total_students) ?></h3>
                <p>Student Candidates</p>
            </div>
            <div class="col-6 col-md-3">
                <h3 class="mb-1"><?= number_format($total_applications) ?></h3>
                <p>Applications Submitted</p>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Featured Jobs Section -->
<section id="featured-jobs" class="section-pad bg-white">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-5 gap-3">
            <div>
                <span class="section-tag">Opportunities</span>
                <h2 class="fw-bold mb-1">Latest Job Openings</h2>
                <p class="text-muted mb-0">Live active openings fetched directly from our employer database</p>
            </div>
            <a href="<?= $is_student ? 'student/view_jobs.php' : 'jobs.php' ?>" class="btn btn-outline-navy">
                Explore All Jobs <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>

        <?php if (count($featured_jobs) > 0): ?>
            <div class="row g-4">
                <?php foreach ($featured_jobs as $job): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <?= renderCompanyLogo($job['logo'] ?? '', $job['company_name'], '') ?>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold mb-0 text-dark text-truncate"><?= e($job['title']) ?></h6>
                                        <a href="company_details.php?id=<?= (int)$job['comp_id'] ?>" class="small text-muted text-decoration-none text-truncate d-block">
                                            <?= e($job['company_name']) ?>
                                        </a>
                                    </div>
                                </div>
                                <span class="badge bg-light text-dark border"><?= e($job['job_type'] ?? 'Full-Time') ?></span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="skill-pill"><i class="bi bi-geo-alt text-teal"></i> <?= e($job['city']) ?></span>
                                <span class="skill-pill skill-pill-teal"><?= e($job['work_mode'] ?? 'On-Site') ?></span>
                                <span class="skill-pill"><i class="bi bi-briefcase"></i> <?= e($job['job_category'] ?: $job['job_field']) ?></span>
                            </div>

                            <p class="text-secondary small mb-3" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= e($job['description']) ?>
                            </p>

                            <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="fw-bold small" style="color: var(--navy-800);">
                                        <?= !empty($job['salary_range']) ? e($job['salary_range']) : 'Competitive Salary' ?>
                                    </div>
                                    <small class="text-muted" style="font-size: 0.76rem;">Posted <?= date('M d, Y', strtotime($job['posted_at'])) ?></small>
                                </div>
                                <?php if ($is_student): ?>
                                    <a href="student/job_details.php?id=<?= (int)$job['id'] ?>" class="btn btn-teal btn-sm">Apply Now</a>
                                <?php else: ?>
                                    <a href="jobs.php?search=<?= urlencode($job['title']) ?>" class="btn btn-teal btn-sm">View Details</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="portal-card p-5 text-center">
                <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-briefcase"></i></div>
                <h5 class="fw-bold">No Active Jobs Posted Yet</h5>
                <p class="text-muted mb-3">Companies haven't published active job openings yet. Register as a company to post your first job!</p>
                <a href="register.php?role=company" class="btn btn-teal">Post a Job</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Registered Companies Spotlight -->
<section class="section-pad" style="background: var(--bg-light);">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-3">
            <div>
                <span class="section-tag">Employers</span>
                <h2 class="fw-bold mb-1">Registered Hiring Companies</h2>
                <p class="text-muted mb-0">Explore verified employers actively recruiting on JobPortal</p>
            </div>
            <a href="companies.php" class="btn btn-outline-navy">
                All Companies <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>

        <?php if (count($featured_companies) > 0): ?>
            <div class="row g-4">
                <?php foreach ($featured_companies as $comp): ?>
                    <div class="col-md-6 col-lg-3">
                        <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?= renderCompanyLogo($comp['logo'] ?? '', $comp['company_name'], '') ?>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 text-truncate"><?= e($comp['company_name']) ?></h6>
                                    <small class="text-muted d-block text-truncate"><?= e($comp['industry']) ?></small>
                                </div>
                            </div>
                            <p class="small text-secondary mb-3" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= e($comp['description'] ?: 'Hiring talented students and fresh graduates in ' . $comp['city'] . '.') ?>
                            </p>
                            <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center">
                                <span class="skill-pill skill-pill-teal"><?= (int)$comp['active_jobs'] ?> Open Role<?= (int)$comp['active_jobs'] === 1 ? '' : 's' ?></span>
                                <a href="company_details.php?id=<?= (int)$comp['id'] ?>" class="small fw-semibold text-decoration-none" style="color: var(--navy-800);">
                                    Profile &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="portal-card p-4 text-center text-muted">
                No companies registered yet. <a href="register.php?role=company" class="fw-semibold">Create a Company Profile</a>.
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Live External API Jobs Feed -->
<section class="section-pad bg-white">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
            <div>
                <span class="section-tag">Live External Market Feed</span>
                <h3 class="fw-bold mb-1">Global Remote Tech Opportunities</h3>
                <p class="text-muted small mb-0">Fetched live via Remotive Public Jobs API (external reference feed)</p>
            </div>
            <span class="badge bg-light text-dark border px-3 py-2"><i class="bi bi-cloud-check text-teal me-1"></i>Live API Feed</span>
        </div>
        <div id="externalJobsFeed" data-query="software"></div>
    </div>
</section>

<!-- How It Works Section -->
<section id="how-it-works" class="section-pad" style="background: var(--bg-light);">
    <div class="container">
        <div class="text-center mx-auto mb-5" style="max-width: 620px;">
            <span class="section-tag">Simple Process</span>
            <h2 class="fw-bold">How JobPortal Works</h2>
            <p class="text-muted mb-0">From profile creation and resume upload to interviews and hiring—all in one unified platform.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="portal-card p-4 h-100">
                    <div class="step-number">01</div>
                    <h5 class="fw-bold mb-2">Build Profile &amp; Upload Resume</h5>
                    <p class="text-muted small mb-0">Students add education, skills, links, and upload a PDF/DOCX resume; companies showcase their brand, logo, and open roles.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="portal-card p-4 h-100">
                    <div class="step-number">02</div>
                    <h5 class="fw-bold mb-2">Smart Search &amp; 1-Click Apply</h5>
                    <p class="text-muted small mb-0">Filter active jobs by location, salary, category, experience, job type, and work mode, then apply with your stored resume.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="portal-card p-4 h-100">
                    <div class="step-number">03</div>
                    <h5 class="fw-bold mb-2">Shortlist, Interview &amp; Hire</h5>
                    <p class="text-muted small mb-0">Companies review resumes and cover letters, update application status, and trigger instant notifications to candidates.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="site-footer">
    <div class="container">
        <div class="row g-4 pb-4">
            <div class="col-lg-4">
                <a class="brand-logo text-white mb-3" href="index.php">
                    <span class="brand-logo-icon"><i class="bi bi-briefcase-fill"></i></span>
                    <span>Job<span class="accent">Portal</span></span>
                </a>
                <p class="small mb-0" style="color: #94A3B8;">
                    A modern Student Job Portal built with PHP, MySQL (PDO), Bootstrap 5, JavaScript, and live REST API integrations.
                </p>
            </div>
            <div class="col-6 col-lg-2 offset-lg-1">
                <h6>Explore</h6>
                <ul class="list-unstyled d-grid gap-2">
                    <li><a href="jobs.php">Browse Jobs</a></li>
                    <li><a href="companies.php">Companies</a></li>
                    <li><a href="register.php?role=student">Student Sign Up</a></li>
                    <li><a href="register.php?role=company">Company Sign Up</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h6>Account</h6>
                <ul class="list-unstyled d-grid gap-2">
                    <li><a href="login.php">Sign In</a></li>
                    <li><a href="student/dashboard.php">Student Dashboard</a></li>
                    <li><a href="company/dashboard.php">Company Dashboard</a></li>
                </ul>
            </div>
            <div class="col-lg-3">
                <h6>Technology</h6>
                <ul class="list-unstyled d-grid gap-2 small">
                    <li><i class="bi bi-shield-check text-teal me-2"></i>PDO Prepared Statements</li>
                    <li><i class="bi bi-file-earmark-lock text-teal me-2"></i>Protected Resume Uploads</li>
                    <li><i class="bi bi-cloud-check text-teal me-2"></i>API + DB Fallback Layer</li>
                </ul>
            </div>
        </div>

        <hr style="border-color: rgba(255,255,255,0.1);">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small" style="color: #94A3B8;">
            <span>&copy; <?= date('Y') ?> JobPortal. All rights reserved.</span>
            <span>MCA Capstone Project</span>
        </div>
    </div>
</footer>

<?php include 'includes/footer.php'; ?>
>>>>>>> b37b444 (First Commit)
