<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT c.*, u.email FROM companies c JOIN users u ON c.user_id = u.id WHERE c.user_id = ?");
$stmt->execute([$user_id]);
$company = $stmt->fetch();
if (!$company) {
    header("Location: ../login.php");
    exit();
}

$company_id = (int)$company['id'];

// Real DB Stats
$stmt_jobs = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = ?");
$stmt_jobs->execute([$company_id]);
$jobs_count = (int)$stmt_jobs->fetchColumn();

$stmt_active = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = ? AND status = 'active'");
$stmt_active->execute([$company_id]);
$active_count = (int)$stmt_active->fetchColumn();

$stmt_apps = $pdo->prepare("SELECT COUNT(a.id) FROM applications a JOIN jobs j ON a.job_id = j.id WHERE j.company_id = ?");
$stmt_apps->execute([$company_id]);
$apps_count = (int)$stmt_apps->fetchColumn();

$stmt_short = $pdo->prepare("SELECT COUNT(a.id) FROM applications a JOIN jobs j ON a.job_id = j.id WHERE j.company_id = ? AND a.status = 'shortlisted'");
$stmt_short->execute([$company_id]);
$shortlisted_count = (int)$stmt_short->fetchColumn();

// Recent Applications with Resume ID
$stmt_recent = $pdo->prepare("
    SELECT a.id, a.job_id, a.resume_id, a.status, a.applied_at,
           s.id AS student_id, s.full_name AS student_name, s.user_id AS student_user_id, s.profile_image,
           j.title AS job_title
    FROM applications a
    JOIN jobs j ON a.job_id = j.id
    JOIN students s ON a.student_id = s.id
    WHERE j.company_id = ?
    ORDER BY a.applied_at DESC
    LIMIT 6
");
$stmt_recent->execute([$company_id]);
$recent_apps = $stmt_recent->fetchAll();

$page_title = 'Company Dashboard | JobPortal';
$page_heading = 'Dashboard';
include '../includes/company_header.php';
?>

<!-- Welcome Banner -->
<div class="portal-card p-4 mb-4 fade-up" style="background: linear-gradient(125deg, #142B4A 0%, #1D3B63 65%, #165B6D 100%); border: none; color: #fff;">
    <div class="row align-items-center g-3">
        <div class="col-lg-8">
            <span class="badge rounded-pill mb-2 px-3 py-2" style="background: rgba(20, 184, 166, 0.22); color: #5EEAD4;">
                <i class="bi bi-buildings-fill me-1"></i> Employer Portal
            </span>
            <h3 class="text-white fw-bold mb-1">Welcome, <?= e($company['company_name']) ?>!</h3>
            <p class="mb-0 small" style="color: #CBD5E1;">
                <i class="bi bi-geo-alt me-1 text-info"></i><?= e($company['city']) ?>
                <span class="mx-2">&bull;</span>
                <i class="bi bi-building me-1 text-info"></i><?= e($company['industry']) ?>
                <span class="mx-2">&bull;</span>
                <i class="bi bi-person-badge me-1 text-info"></i>Contact: <?= e($company['contact_person']) ?>
            </p>
        </div>
        <div class="col-lg-4 text-lg-end">
            <a href="post_job.php" class="btn btn-teal">
                <i class="bi bi-plus-circle me-2"></i>Post New Job
            </a>
        </div>
    </div>
</div>

<!-- KPI Stat Cards -->
<div class="row g-3 g-lg-4 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Total Jobs Posted</p>
                <h3 class="fw-bold mb-0"><?= $jobs_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-navy"><i class="bi bi-briefcase"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Active Jobs</p>
                <h3 class="fw-bold mb-0"><?= $active_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-teal"><i class="bi bi-check-circle"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Applications Received</p>
                <h3 class="fw-bold mb-0"><?= $apps_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-indigo"><i class="bi bi-people"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Shortlisted Candidates</p>
                <h3 class="fw-bold mb-0"><?= $shortlisted_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-amber"><i class="bi bi-star-fill"></i></div>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="portal-card p-4 mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div>
            <h6 class="fw-bold mb-1"><i class="bi bi-lightning-charge text-teal me-2"></i>Quick Actions</h6>
            <p class="small text-muted mb-0">Post openings, inspect resumes, and update candidate stages.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="post_job.php" class="btn btn-teal"><i class="bi bi-plus-circle me-1"></i>Post New Job</a>
            <a href="manage_jobs.php" class="btn btn-soft-navy"><i class="bi bi-list-check me-1"></i>Manage Jobs</a>
            <a href="view_applications.php" class="btn btn-soft-navy"><i class="bi bi-kanban me-1"></i>Applications</a>
            <a href="browse_students.php" class="btn btn-soft-navy"><i class="bi bi-people me-1"></i>Browse Students</a>
            <a href="profile.php" class="btn btn-soft-navy"><i class="bi bi-building-gear me-1"></i>Company Profile</a>
        </div>
    </div>
</div>

<!-- Recent Applications -->
<div class="portal-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0">Recent Applications</h5>
            <small class="text-muted">Latest student submissions across your job postings</small>
        </div>
        <a href="view_applications.php" class="btn btn-soft-teal btn-sm">Manage All</a>
    </div>

    <?php if (count($recent_apps) > 0): ?>
        <div class="table-responsive">
            <table class="table portal-table mb-0">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Applied For</th>
                        <th>Resume</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_apps as $app): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div style="width: 34px; height: 34px;">
                                        <?= renderStudentAvatar($app['profile_image'] ?? '', $app['student_name'], '../', 'w-100 h-100') ?>
                                    </div>
                                    <span class="fw-semibold text-dark"><?= e($app['student_name']) ?></span>
                                </div>
                            </td>
                            <td class="text-secondary"><?= e($app['job_title']) ?></td>
                            <td class="small">
                                <?php if (!empty($app['resume_id'])): ?>
                                    <a href="../download_resume.php?id=<?= (int)$app['resume_id'] ?>&action=download" class="text-teal text-decoration-none fw-semibold">
                                        <i class="bi bi-download me-1"></i>Resume
                                    </a>
                                <?php else: ?>
                                    <a href="../download_resume.php?student_id=<?= (int)$app['student_id'] ?>&action=download" class="text-muted text-decoration-none">
                                        <i class="bi bi-file-earmark me-1"></i>Check
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td><?= getStatusBadge($app['status']) ?></td>
                            <td class="text-muted small"><?= date('M d, Y', strtotime($app['applied_at'])) ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="student_profile.php?id=<?= (int)$app['student_user_id'] ?>" class="btn btn-sm btn-soft-navy">Profile</a>
                                    <a href="view_applications.php?job_id=<?= (int)$app['job_id'] ?>" class="btn btn-sm btn-soft-teal">Review</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="text-center py-5 text-muted">
            <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-inbox"></i></div>
            <h5 class="fw-bold">No applications received yet</h5>
            <p class="small mb-3">Post a new job opening to attract qualified student applicants.</p>
            <a href="post_job.php" class="btn btn-teal"><i class="bi bi-plus-lg me-1"></i>Post New Job</a>
        </div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>
