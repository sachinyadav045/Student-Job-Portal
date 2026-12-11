<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$user_id]);
$student = $stmt->fetch();
if (!$student) {
    header("Location: ../login.php");
    exit();
}

$student_id = (int)$student['id'];

// Real DB Stats
$stmt_apps = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ?");
$stmt_apps->execute([$student_id]);
$apps_count = (int)$stmt_apps->fetchColumn();

$stmt_pending = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ? AND status IN ('applied', 'pending')");
$stmt_pending->execute([$student_id]);
$pending_count = (int)$stmt_pending->fetchColumn();

$stmt_short = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ? AND status = 'shortlisted'");
$stmt_short->execute([$student_id]);
$short_count = (int)$stmt_short->fetchColumn();

$stmt_saved = $pdo->prepare("SELECT COUNT(*) FROM saved_jobs WHERE student_id = ?");
$stmt_saved->execute([$student_id]);
$saved_count = (int)$stmt_saved->fetchColumn();

// Skills & Resume status
$stmt_sk_count = $pdo->prepare("SELECT COUNT(*) FROM student_skills WHERE student_id = ?");
$stmt_sk_count->execute([$student_id]);
$skills_count = (int)$stmt_sk_count->fetchColumn();

$stmt_res = $pdo->prepare("SELECT * FROM student_resumes WHERE student_id = ? ORDER BY is_primary DESC, uploaded_at DESC LIMIT 1");
$stmt_res->execute([$student_id]);
$primary_resume = $stmt_res->fetch();
$has_resume = (bool)$primary_resume || !empty($student['resume_path']);

$completion = calculateStudentProfileCompletion($student, $skills_count, $has_resume);

// Recommended Jobs (matching student's field of interest)
$stmt_rec = $pdo->prepare("
    SELECT j.*, COALESCE(c.company_name, 'Hiring Company') AS company_name, c.logo
    FROM jobs j
    LEFT JOIN companies c ON j.company_id = c.id
    WHERE j.status = 'active'
    ORDER BY (j.job_field = ? OR j.job_category LIKE ?) DESC, j.posted_at DESC
    LIMIT 4
");
$field_val = $student['field_of_interest'] ?? '';
$stmt_rec->execute([$field_val, "%$field_val%"]);
$recommended_jobs = $stmt_rec->fetchAll();

// Recent Job Listings
$stmt_recent_jobs = $pdo->query("
    SELECT j.*, COALESCE(c.company_name, 'Hiring Company') AS company_name, c.logo
    FROM jobs j
    LEFT JOIN companies c ON j.company_id = c.id
    WHERE j.status = 'active'
    ORDER BY j.posted_at DESC
    LIMIT 5
");
$recent_jobs = $stmt_recent_jobs->fetchAll();

$page_title = 'Student Dashboard | JobPortal';
$page_heading = 'Dashboard';
include '../includes/student_header.php';
?>

<!-- Welcome Banner -->
<div class="portal-card p-4 mb-4 fade-up" style="background: linear-gradient(125deg, #142B4A 0%, #1D3B63 65%, #165B6D 100%); border: none; color: #fff;">
    <div class="row align-items-center g-3">
        <div class="col-lg-8">
            <span class="badge rounded-pill mb-2 px-3 py-2" style="background: rgba(20, 184, 166, 0.22); color: #5EEAD4;">
                <i class="bi bi-mortarboard-fill me-1"></i> Student Portal
            </span>
            <h3 class="text-white fw-bold mb-1">Welcome back, <?= e($student['full_name']) ?>!</h3>
            <p class="mb-0 small" style="color: #CBD5E1;">
                <i class="bi bi-geo-alt me-1 text-info"></i><?= e($student['city']) ?>
                <span class="mx-2">&bull;</span>
                <i class="bi bi-briefcase me-1 text-info"></i><?= e($student['field_of_interest']) ?>
                <span class="mx-2">&bull;</span>
                <i class="bi bi-envelope me-1 text-info"></i><?= e($student['email']) ?>
            </p>
        </div>
        <div class="col-lg-4 text-lg-end d-flex flex-wrap justify-content-lg-end gap-2">
            <a href="resume.php" class="btn btn-outline-light btn-sm py-2 px-3">
                <i class="bi bi-file-earmark-pdf me-1"></i>My Resume
            </a>
            <a href="view_jobs.php" class="btn btn-teal">
                <i class="bi bi-search me-1"></i>Find Jobs
            </a>
        </div>
    </div>
</div>

<!-- KPI Stat Cards -->
<div class="row g-3 g-lg-4 mb-4">
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Total Applications</p>
                <h3 class="fw-bold mb-0"><?= $apps_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-navy"><i class="bi bi-file-earmark-text"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Applied / Pending</p>
                <h3 class="fw-bold mb-0"><?= $pending_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-indigo"><i class="bi bi-hourglass-split"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between">
            <div>
                <p class="text-muted small fw-semibold mb-1">Shortlisted Jobs</p>
                <h3 class="fw-bold mb-0"><?= $short_count ?></h3>
            </div>
            <div class="kpi-icon-box kpi-amber"><i class="bi bi-star-fill"></i></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <a href="saved_jobs.php" class="text-decoration-none">
            <div class="kpi-card d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted small fw-semibold mb-1">Saved Jobs</p>
                    <h3 class="fw-bold mb-0"><?= $saved_count ?></h3>
                </div>
                <div class="kpi-icon-box kpi-teal"><i class="bi bi-bookmark-heart-fill"></i></div>
            </div>
        </a>
    </div>
</div>

<!-- Profile Completion + Resume Status -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="portal-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0"><i class="bi bi-person-check text-teal me-2"></i>Profile Completion</h6>
                <span class="fw-bold" style="color: var(--teal-600);"><?= $completion['percentage'] ?>%</span>
            </div>
            <div class="progress mb-3" style="height: 10px; border-radius: 999px; background: #E2E8F0;">
                <div class="progress-bar" role="progressbar"
                     style="width: <?= $completion['percentage'] ?>%; background: linear-gradient(90deg, #142B4A, #14B8A6); border-radius: 999px;"></div>
            </div>
            <?php if ($completion['percentage'] < 100): ?>
                <p class="small text-muted mb-3">
                    Missing: <strong class="text-dark"><?= e(implode(', ', $completion['missing'])) ?></strong>
                </p>
                <a href="profile.php" class="btn btn-soft-navy btn-sm">Complete Profile</a>
            <?php else: ?>
                <p class="small text-success mb-3"><i class="bi bi-check-circle-fill me-1"></i>Your profile is 100% complete!</p>
                <a href="profile.php" class="btn btn-soft-teal btn-sm">Review Profile</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="portal-card p-4 h-100 d-flex flex-column justify-content-between">
            <div class="d-flex justify-content-between align-items-start gap-3">
                <div>
                    <h6 class="fw-bold mb-1"><i class="bi bi-file-earmark-pdf text-teal me-2"></i>Resume Status</h6>
                    <?php if ($primary_resume): ?>
                        <p class="small text-success fw-semibold mb-1">
                            <i class="bi bi-check-circle-fill me-1"></i>Uploaded: <?= e($primary_resume['original_name']) ?>
                        </p>
                        <small class="text-muted">
                            <?= formatFileSize((int)$primary_resume['file_size']) ?> &middot; Updated <?= date('M d, Y', strtotime($primary_resume['uploaded_at'])) ?>
                        </small>
                    <?php else: ?>
                        <p class="small text-warning fw-semibold mb-1">
                            <i class="bi bi-exclamation-circle me-1"></i>No resume uploaded yet
                        </p>
                        <small class="text-muted">Upload a PDF, DOC, or DOCX resume to attach when applying.</small>
                    <?php endif; ?>
                </div>
                <span class="status-badge <?= $has_resume ? 'status-active' : 'status-shortlisted' ?>">
                    <?= $has_resume ? 'Ready' : 'Action Needed' ?>
                </span>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="resume.php" class="btn btn-teal btn-sm">
                    <i class="bi bi-upload me-1"></i><?= $has_resume ? 'Manage / Replace Resume' : 'Upload Resume Now' ?>
                </a>
                <?php if ($primary_resume): ?>
                    <a href="../download_resume.php?id=<?= (int)$primary_resume['id'] ?>&action=download" class="btn btn-soft-navy btn-sm">
                        <i class="bi bi-download me-1"></i>Download
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Recommended Jobs & Recent Job Listings -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="portal-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Recommended Jobs</h5>
                    <small class="text-muted">Matched for <?= e($student['field_of_interest']) ?></small>
                </div>
                <a href="view_jobs.php" class="btn btn-soft-teal btn-sm">Browse All</a>
            </div>

            <?php if (count($recommended_jobs) > 0): ?>
                <div class="d-grid gap-3">
                    <?php foreach ($recommended_jobs as $job): ?>
                        <div class="p-3 rounded-3 border bg-light bg-opacity-50 d-flex justify-content-between align-items-center gap-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <?= renderCompanyLogo($job['logo'] ?? '', $job['company_name'], '../') ?>
                                <div class="min-w-0">
                                    <div class="fw-bold text-dark text-truncate"><?= e($job['title']) ?></div>
                                    <small class="text-muted d-block text-truncate">
                                        <?= e($job['company_name']) ?> &middot; <?= e($job['city']) ?> &middot; <?= e($job['job_type']) ?>
                                    </small>
                                </div>
                            </div>
                            <a href="job_details.php?id=<?= (int)$job['id'] ?>" class="btn btn-navy btn-sm flex-shrink-0">Apply</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4 text-muted small">No active jobs available right now.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="portal-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Recent Job Listings</h5>
                    <small class="text-muted">Latest positions posted by companies</small>
                </div>
                <a href="my_applications.php" class="btn btn-soft-navy btn-sm">My Applications</a>
            </div>

            <?php if (count($recent_jobs) > 0): ?>
                <div class="table-responsive">
                    <table class="table portal-table mb-0">
                        <thead>
                            <tr>
                                <th>Job</th>
                                <th>Location</th>
                                <th>Type</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_jobs as $job): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($job['title']) ?></div>
                                        <small class="text-muted"><?= e($job['company_name']) ?></small>
                                    </td>
                                    <td class="small text-secondary"><?= e($job['city']) ?></td>
                                    <td><span class="skill-pill skill-pill-teal"><?= e($job['job_type']) ?></span></td>
                                    <td class="text-end">
                                        <a href="job_details.php?id=<?= (int)$job['id'] ?>" class="btn btn-outline-navy btn-sm">View</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4 text-muted small">No recent job listings yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
