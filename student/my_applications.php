<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$stmt_stu = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
$stmt_stu->execute([$_SESSION['user_id']]);
$student_id = (int)$stmt_stu->fetchColumn();
if (!$student_id) {
    header("Location: ../login.php");
    exit();
}

// Run 7-day decision SLA check before loading applications
syncApplicationDecisionSla($pdo);

$success_msg = '';
$error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_app_id'])) {
    $app_id = (int)$_POST['cancel_app_id'];
    $check = $pdo->prepare("SELECT status FROM applications WHERE id = ? AND student_id = ?");
    $check->execute([$app_id, $student_id]);
    $app = $check->fetch();

    if ($app && in_array($app['status'], ['applied', 'pending'], true)) {
        $pdo->prepare("DELETE FROM applications WHERE id = ? AND student_id = ?")->execute([$app_id, $student_id]);
        $success_msg = "Application withdrawn successfully.";
    } else {
        $error_msg = "Application has already been processed and cannot be withdrawn.";
    }
}

$stmt_apps = $pdo->prepare("
    SELECT a.*, j.title AS job_title, j.city, j.job_type, j.status AS job_status, c.id AS comp_id, c.company_name, c.logo,
           sr.original_name AS resume_name
    FROM applications a
    JOIN jobs j ON a.job_id = j.id
    JOIN companies c ON j.company_id = c.id
    LEFT JOIN student_resumes sr ON a.resume_id = sr.id
    WHERE a.student_id = ?
    ORDER BY a.applied_at DESC
");
$stmt_apps->execute([$student_id]);
$applications = $stmt_apps->fetchAll();

$status_counts = ['total' => count($applications), 'pending' => 0, 'shortlisted' => 0, 'selected' => 0];
foreach ($applications as $a) {
    if (in_array($a['status'], ['applied', 'pending'], true)) $status_counts['pending']++;
    if (in_array($a['status'], ['shortlisted', 'interview'], true)) $status_counts['shortlisted']++;
    if (in_array($a['status'], ['hired', 'selected'], true)) $status_counts['selected']++;
}

$page_title = 'My Applications | Student Portal';
$page_heading = 'My Applications';
include '../includes/student_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Total Applied</div>
            <h4 class="fw-bold mb-0 mt-1"><?= $status_counts['total'] ?></h4>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Awaiting Decision (7d)</div>
            <h4 class="fw-bold mb-0 mt-1" style="color: #0369A1;"><?= $status_counts['pending'] ?></h4>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Shortlisted / Interview</div>
            <h4 class="fw-bold mb-0 mt-1" style="color: #D97706;"><?= $status_counts['shortlisted'] ?></h4>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="text-muted small fw-semibold">Selected</div>
            <h4 class="fw-bold mb-0 mt-1 text-success"><?= $status_counts['selected'] ?></h4>
        </div>
    </div>
</div>

<div class="portal-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h5 class="fw-bold mb-0">Application History &amp; 7-Day Decision Tracker</h5>
            <small class="text-muted">Every application tracks a 7-day employer response SLA with real-time stage updates</small>
        </div>
        <a href="view_jobs.php" class="btn btn-teal btn-sm">
            <i class="bi bi-search me-1"></i>Browse More Jobs
        </a>
    </div>

    <?php if ($success_msg): ?>
        <div class="alert alert-success alert-dismissible fade show small">
            <i class="bi bi-check-circle-fill me-1"></i> <?= e($success_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert alert-warning alert-dismissible fade show small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (count($applications) > 0): ?>
        <div class="table-responsive">
            <table class="table portal-table mb-0">
                <thead>
                    <tr>
                        <th>Job &amp; Company</th>
                        <th>Resume</th>
                        <th>Applied &amp; 7-Day Due</th>
                        <th>Current Stage</th>
                        <th>Decision SLA</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?= renderCompanyLogo($app['logo'] ?? '', $app['company_name'], '../') ?>
                                    <div>
                                        <?php if ($app['job_status'] === 'active'): ?>
                                            <a href="job_details.php?id=<?= (int)$app['job_id'] ?>" class="fw-semibold text-decoration-none" style="color: var(--navy-800);">
                                                <?= e($app['job_title']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="fw-semibold text-dark"><?= e($app['job_title']) ?></span>
                                        <?php endif; ?>
                                        <small class="text-muted d-block">
                                            <?= e($app['company_name']) ?> &middot; <?= e($app['city']) ?>
                                        </small>
                                    </div>
                                </div>
                            </td>
                            <td class="small">
                                <?php if (!empty($app['resume_id'])): ?>
                                    <a href="../download_resume.php?id=<?= (int)$app['resume_id'] ?>&action=download" class="text-decoration-none text-teal fw-semibold">
                                        <i class="bi bi-file-earmark-pdf me-1"></i><?= e($app['resume_name'] ?: 'Resume') ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">Profile Only</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="text-dark">Applied: <?= date('M d, Y', strtotime($app['applied_at'])) ?></div>
                                <?php if (!empty($app['decision_due_at'])): ?>
                                    <small class="text-muted">Due: <?= date('M d, Y', strtotime($app['decision_due_at'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= getStatusBadge($app['status']) ?></td>
                            <td><?= getApplicationSlaBadge($app) ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <?php if (!empty($app['cover_letter'])): ?>
                                        <button type="button" class="btn btn-soft-navy btn-sm" data-bs-toggle="modal" data-bs-target="#clModal<?= (int)$app['id'] ?>">
                                            Cover Letter
                                        </button>
                                    <?php endif; ?>
                                    <?php if (in_array($app['status'], ['applied', 'pending'], true)): ?>
                                        <form method="POST" onsubmit="return confirm('Withdraw this application?');" class="d-inline">
                                            <input type="hidden" name="cancel_app_id" value="<?= (int)$app['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Withdraw</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>

                        <?php if (!empty($app['cover_letter'])): ?>
                        <div class="modal fade" id="clModal<?= (int)$app['id'] ?>" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog">
                                <div class="modal-content" style="border-radius: 16px;">
                                    <div class="modal-header">
                                        <h6 class="modal-title fw-bold">Cover Letter — <?= e($app['job_title']) ?></h6>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body small text-secondary lh-lg">
                                        <?= nl2br(e($app['cover_letter'])) ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="text-center py-5 text-muted">
            <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-clipboard-x"></i></div>
            <h5 class="fw-bold">No applications yet</h5>
            <p class="small mb-3">Browse open jobs and apply using your uploaded resume.</p>
            <a href="view_jobs.php" class="btn btn-teal"><i class="bi bi-search me-1"></i>Browse Jobs</a>
        </div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>