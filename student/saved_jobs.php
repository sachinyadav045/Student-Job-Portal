<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// 1. Security Check: Allow only logged-in students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$stmt_stu = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
$stmt_stu->execute([$_SESSION['user_id']]);
$student_id = (int)$stmt_stu->fetchColumn();
if (!$student_id) {
    header("Location: ../login.php");
    exit();
}

$success = '';
$error = '';

// 2. Handle Remove Bookmark
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_saved_id'])) {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh and try again.";
    } else {
        $job_id = (int)$_POST['remove_saved_id'];
        $pdo->prepare("DELETE FROM saved_jobs WHERE student_id = ? AND job_id = ?")
            ->execute([$student_id, $job_id]);
        $success = "Job removed from your saved list.";
    }
}

// Lookup already-applied jobs
$applied_map = [];
$stmtApp = $pdo->prepare("SELECT job_id, status FROM applications WHERE student_id = ?");
$stmtApp->execute([$student_id]);
foreach ($stmtApp->fetchAll() as $row) {
    $applied_map[(int)$row['job_id']] = $row['status'];
}

// Fetch saved jobs
$stmtSaved = $pdo->prepare("
    SELECT sj.saved_at, j.*, c.id AS comp_id, COALESCE(c.company_name, 'Hiring Company') AS company_name, c.logo, c.is_verified
    FROM saved_jobs sj
    JOIN jobs j ON sj.job_id = j.id
    LEFT JOIN companies c ON j.company_id = c.id
    WHERE sj.student_id = ?
    ORDER BY sj.saved_at DESC
");
$stmtSaved->execute([$student_id]);
$saved_jobs = $stmtSaved->fetchAll();

$page_title = 'Saved Jobs | Student Portal';
$page_heading = 'Saved Jobs';
include '../includes/student_header.php';
?>

<?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show small">
        <i class="bi bi-check-circle-fill me-1"></i> <?= e($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show small">
        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h5 class="fw-bold mb-0">Bookmarked Openings (<?= count($saved_jobs) ?>)</h5>
        <small class="text-muted">Review your saved jobs and submit applications before deadlines close</small>
    </div>
    <a href="view_jobs.php" class="btn btn-teal btn-sm">
        <i class="bi bi-search me-1"></i>Browse More Jobs
    </a>
</div>

<?php if (count($saved_jobs) > 0): ?>
    <div class="row g-4">
        <?php foreach ($saved_jobs as $job):
            $job_id = (int)$job['id'];
            $app_status = $applied_map[$job_id] ?? null;
            $is_active = ($job['status'] === 'active');
        ?>
            <div class="col-md-6 col-xl-4">
                <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <div class="d-flex align-items-center gap-3 min-w-0">
                            <?= renderCompanyLogo($job['logo'] ?? '', $job['company_name'], '../') ?>
                            <div class="min-w-0">
                                <h6 class="fw-bold mb-0 text-dark text-truncate"><?= e($job['title']) ?></h6>
                                <a href="../company_details.php?id=<?= (int)$job['comp_id'] ?>" class="small text-muted text-decoration-none text-truncate d-block">
                                    <?= e($job['company_name']) ?>
                                    <?php if (!empty($job['is_verified'])): ?>
                                        <i class="bi bi-patch-check-fill text-teal ms-1" title="Verified Employer"></i>
                                    <?php endif; ?>
                                </a>
                            </div>
                        </div>

                        <form method="POST" action="saved_jobs.php" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="remove_saved_id" value="<?= $job_id ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Remove from Saved">
                                <i class="bi bi-bookmark-x"></i>
                            </button>
                        </form>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="skill-pill"><i class="bi bi-geo-alt text-teal"></i> <?= e($job['city']) ?></span>
                        <span class="skill-pill skill-pill-teal"><?= e($job['job_type']) ?></span>
                        <span class="skill-pill"><?= e($job['work_mode']) ?></span>
                    </div>

                    <p class="small text-secondary mb-3" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                        <?= e($job['description']) ?>
                    </p>

                    <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <?php if ($app_status): ?>
                                <?= getStatusBadge($app_status) ?>
                            <?php elseif (!$is_active): ?>
                                <?= getStatusBadge('closed') ?>
                            <?php else: ?>
                                <small class="text-muted">Saved <?= date('M d', strtotime($job['saved_at'])) ?></small>
                            <?php endif; ?>
                        </div>

                        <?php if ($is_active): ?>
                            <a href="job_details.php?id=<?= $job_id ?>" class="btn btn-teal btn-sm">
                                <?= $app_status ? 'View Details' : 'View & Apply' ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="portal-card p-5 text-center">
        <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-bookmark-heart"></i></div>
        <h5 class="fw-bold">No saved jobs yet</h5>
        <p class="text-muted small mb-3">Bookmark interesting openings while browsing so you can easily apply later.</p>
        <a href="view_jobs.php" class="btn btn-teal">Explore Active Jobs</a>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>