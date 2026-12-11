<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$stmt_com = $pdo->prepare("SELECT id, company_name FROM companies WHERE user_id = ?");
$stmt_com->execute([$_SESSION['user_id']]);
$company_row = $stmt_com->fetch();
if (!$company_row) {
    header("Location: ../login.php");
    exit();
}
$company_id = (int)$company_row['id'];

// Sync 7-day decision SLA statuses & reminders
syncApplicationDecisionSla($pdo);

$stmt_jobs = $pdo->prepare("SELECT id, title, status FROM jobs WHERE company_id = ? ORDER BY posted_at DESC");
$stmt_jobs->execute([$company_id]);
$jobs = $stmt_jobs->fetchAll();

$selected_job_id = isset($_GET['job_id']) ? (int)$_GET['job_id'] : ($jobs[0]['id'] ?? null);
$current_job_title = '';
$current_job_skills = '';
$job_company_projects = [];

if ($selected_job_id) {
    $stmt_title = $pdo->prepare("SELECT title, required_skills FROM jobs WHERE id = ? AND company_id = ?");
    $stmt_title->execute([$selected_job_id, $company_id]);
    $job_meta = $stmt_title->fetch();
    $current_job_title = $job_meta['title'] ?? '';
    $current_job_skills = $job_meta['required_skills'] ?? '';

    // Fetch any active company assessment projects linked to this job
    $stmtLinkedProj = $pdo->prepare("
        SELECT id, title, pass_score
        FROM projects
        WHERE job_id = ? AND company_id = ? AND source_type = 'company' AND is_active = 1
    ");
    $stmtLinkedProj->execute([$selected_job_id, $company_id]);
    $job_company_projects = $stmtLinkedProj->fetchAll();
}

/**
 * Helper: Check whether a student has passed all linked company assessment projects for a job
 */
function hasStudentPassedJobAssessments(PDO $pdo, int $student_id, array $linkedProjects): array {
    if (empty($linkedProjects)) {
        return ['required' => false, 'passed' => true, 'status_label' => 'No Company Gate'];
    }

    foreach ($linkedProjects as $lp) {
        $stmtChk = $pdo->prepare("
            SELECT sp.status, pe.total_score
            FROM student_projects sp
            LEFT JOIN project_evaluations pe ON pe.student_project_id = sp.id
            WHERE sp.student_id = ? AND sp.project_id = ?
            LIMIT 1
        ");
        $stmtChk->execute([$student_id, (int)$lp['id']]);
        $row = $stmtChk->fetch();

        if (!$row) {
            return ['required' => true, 'passed' => false, 'status_label' => 'Not Assigned / Pending'];
        }
        if ($row['status'] !== 'passed') {
            $label = ucfirst(str_replace('_', ' ', $row['status']));
            return ['required' => true, 'passed' => false, 'status_label' => "Assessment: {$label}"];
        }
    }

    return ['required' => true, 'passed' => true, 'status_label' => 'Company Assessment Passed'];
}

$success_msg = $error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $app_id = (int)$_POST['app_id'];
    $new_status = trim((string)($_POST['new_status'] ?? ''));

    // Normalize legacy labels to exact DB ENUM values
    if ($new_status === 'pending') $new_status = 'applied';
    if ($new_status === 'selected') $new_status = 'hired';

    $valid_statuses = ['applied', 'shortlisted', 'interview', 'hired', 'rejected'];
    $advancement_stages = ['shortlisted', 'interview', 'hired'];

    if (in_array($new_status, $valid_statuses, true)) {
        try {
            // Fetch applicant info for validation & notification
            $stmt_target = $pdo->prepare("
                SELECT a.student_id, s.user_id, s.full_name, j.title
                FROM applications a
                JOIN students s ON a.student_id = s.id
                JOIN jobs j ON a.job_id = j.id
                WHERE a.id = ? AND j.company_id = ?
            ");
            $stmt_target->execute([$app_id, $company_id]);
            $target_info = $stmt_target->fetch();

            if (!$target_info) {
                throw new RuntimeException("Application not found.");
            }

            // Enforce Assessment Gate: Block advancement if linked company project is not passed
            if (!empty($job_company_projects) && in_array($new_status, $advancement_stages, true)) {
                $gateCheck = hasStudentPassedJobAssessments($pdo, (int)$target_info['student_id'], $job_company_projects);
                if (!$gateCheck['passed']) {
                    throw new RuntimeException("Stage locked for {$target_info['full_name']}: Candidates must pass the linked company assessment project before advancing to Shortlisted, Interview, or Selected.");
                }
            }

            $stmt_update = $pdo->prepare("
                UPDATE applications a
                JOIN jobs j ON a.job_id = j.id
                SET a.status = ?
                WHERE a.id = ? AND j.company_id = ?
            ");
            $stmt_update->execute([$new_status, $app_id, $company_id]);

            if ($new_status !== 'applied') {
                $labelMap = [
                    'shortlisted' => 'Shortlisted',
                    'interview'   => 'Interview Scheduled',
                    'hired'       => 'Selected / Hired',
                    'rejected'    => 'Not Selected (Rejected)'
                ];
                $status_label = $labelMap[$new_status] ?? ucfirst($new_status);
                $notif_msg = "Hiring decision update: Your application for <b>" . e($target_info['title']) . "</b> at <b>" . e($company_row['company_name']) . "</b> is now <b>" . e($status_label) . "</b>.";
                $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
                $stmt_notif->execute([(int)$target_info['user_id'], "Application Update: " . $status_label, $notif_msg]);
            }

            header("Location: view_applications.php?job_id=" . $selected_job_id . "&updated=1");
            exit();
        } catch (RuntimeException $re) {
            $error_msg = $re->getMessage();
        } catch (PDOException $e) {
            $error_msg = "Failed to update status. Try again.";
        }
    } else {
        $error_msg = "Invalid status selected.";
    }
}

if (isset($_GET['updated'])) {
    $success_msg = "Application status updated and student notified!";
}

$applications = [];
if ($selected_job_id && $current_job_title) {
    $stmt_apps = $pdo->prepare("
        SELECT a.*, s.id AS student_id, s.user_id AS student_user_id, s.full_name, s.city, s.phone,
               s.field_of_interest, s.education, s.college, s.profile_image, u.email,
               sr.original_name AS resume_name, sr.file_name AS resume_file_name
        FROM applications a
        JOIN students s ON a.student_id = s.id
        JOIN users u ON s.user_id = u.id
        LEFT JOIN student_resumes sr ON a.resume_id = sr.id
        WHERE a.job_id = ?
        ORDER BY FIELD(a.status, 'applied', 'shortlisted', 'interview', 'hired', 'rejected', 'no_response'), a.decision_due_at ASC
    ");
    $stmt_apps->execute([$selected_job_id]);
    $applications = $stmt_apps->fetchAll();
}

$page_title = 'View Applications | Company Portal';
$page_heading = 'Manage Applications';
include '../includes/company_header.php';
?>

<?php if ($success_msg): ?>
    <div class="alert alert-success alert-dismissible fade show small">
        <i class="bi bi-check-circle-fill me-1"></i> <?= e($success_msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($error_msg): ?>
    <div class="alert alert-danger alert-dismissible fade show small">
        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error_msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="portal-card p-4 mb-4">
    <form method="GET" action="" class="row g-3 align-items-end">
        <div class="col-md-9 col-lg-10">
            <label class="form-label">Select Job to Review Applications</label>
            <select name="job_id" class="form-select searchable-select" required>
                <?php if (empty($jobs)): ?>
                    <option value="">No jobs posted yet</option>
                <?php else: ?>
                    <?php foreach ($jobs as $j): ?>
                        <option value="<?= (int)$j['id'] ?>" <?= ($j['id'] == $selected_job_id) ? 'selected' : '' ?>>
                            <?= e($j['title']) ?> (<?= ucfirst(e($j['status'])) ?>)
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>
        <div class="col-md-3 col-lg-2 d-grid">
            <button type="submit" class="btn btn-navy">Load Applicants</button>
        </div>
    </form>
</div>

<?php if ($selected_job_id && $current_job_title): ?>
    <div class="portal-card p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3 border-bottom">
            <div>
                <h5 class="fw-bold mb-0">
                    Applications for: <span style="color: var(--teal-600);"><?= e($current_job_title) ?></span>
                </h5>
                <small class="text-muted">
                    <?= count($applications) ?> candidate<?= count($applications) === 1 ? '' : 's' ?> applied &middot; Please record a stage update within 7 days of application
                </small>
            </div>
            <?php if (!empty($job_company_projects)): ?>
                <span class="badge bg-primary-subtle text-primary px-3 py-2">
                    <i class="bi bi-shield-lock me-1"></i>Assessment Gate Active: <?= e($job_company_projects[0]['title']) ?>
                </span>
            <?php endif; ?>
        </div>

        <?php if (count($applications) > 0): ?>
            <div class="table-responsive">
                <table class="table portal-table mb-0">
                    <thead>
                        <tr>
                            <th>Candidate</th>
                            <th>Contact</th>
                            <th>Resume &amp; Letter</th>
                            <th>Skill &amp; Gate Status</th>
                            <th>Decision SLA</th>
                            <th>Status</th>
                            <th>Update Stage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($applications as $app):
                            $appSuitability = assessStudentRoleSuitability($pdo, (int)$app['student_id'], $current_job_skills);
                            $gateStatus = hasStudentPassedJobAssessments($pdo, (int)$app['student_id'], $job_company_projects);
                            $canAdvance = $gateStatus['passed'];
                        ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div style="width: 38px; height: 38px;">
                                            <?= renderStudentAvatar($app['profile_image'] ?? '', $app['full_name'], '../', 'w-100 h-100') ?>
                                        </div>
                                        <div>
                                            <a href="student_profile.php?id=<?= (int)$app['student_user_id'] ?>&job_id=<?= (int)$selected_job_id ?>" class="fw-semibold text-decoration-none" style="color: var(--navy-800);">
                                                <?= e($app['full_name']) ?>
                                            </a>
                                            <small class="text-muted d-block">
                                                <?= e($app['education'] ?: $app['field_of_interest']) ?> &middot; <?= e($app['city']) ?>
                                            </small>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="small text-dark"><?= e($app['email']) ?></div>
                                    <small class="text-muted"><?= e($app['phone']) ?></small>
                                </td>
                                <td class="small">
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php if (!empty($app['resume_id'])): ?>
                                            <?php $isPdf = (strtolower(pathinfo((string)$app['resume_name'], PATHINFO_EXTENSION)) === 'pdf'); ?>
                                            <?php if ($isPdf): ?>
                                                <a href="../download_resume.php?id=<?= (int)$app['resume_id'] ?>&action=preview" target="_blank" class="btn btn-soft-teal btn-sm">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            <?php endif; ?>
                                            <a href="../download_resume.php?id=<?= (int)$app['resume_id'] ?>&action=download" class="btn btn-soft-navy btn-sm">
                                                <i class="bi bi-download me-1"></i>Resume
                                            </a>
                                        <?php else: ?>
                                            <a href="../download_resume.php?student_id=<?= (int)$app['student_id'] ?>&action=download" class="btn btn-soft-navy btn-sm">
                                                <i class="bi bi-file-earmark me-1"></i>Resume
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($app['cover_letter'])): ?>
                                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#compClModal<?= (int)$app['id'] ?>">
                                                Cover Letter
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge <?= e($appSuitability['badge_class']) ?>">
                                        <?= e($appSuitability['label']) ?>
                                    </span>
                                    <?php if ($gateStatus['required']): ?>
                                        <div class="mt-1">
                                            <span class="badge <?= $canAdvance ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark' ?>">
                                                <i class="bi <?= $canAdvance ? 'bi-unlock-fill' : 'bi-lock-fill' ?> me-1"></i>
                                                <?= e($gateStatus['status_label']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="mt-1">
                                        <a href="student_profile.php?id=<?= (int)$app['student_user_id'] ?>&job_id=<?= (int)$selected_job_id ?>" class="small text-decoration-none">
                                            View Evidence (<?= count($appSuitability['evaluations']) ?>)
                                        </a>
                                    </div>
                                </td>
                                <td>
                                    <?= getApplicationSlaBadge($app) ?>
                                    <?php if (!empty($app['decision_due_at'])): ?>
                                        <small class="text-muted d-block mt-1">Due: <?= date('M d, Y', strtotime($app['decision_due_at'])) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= getStatusBadge($app['status']) ?></td>
                                <td>
                                    <form method="POST" class="d-flex gap-2 align-items-center">
                                        <input type="hidden" name="app_id" value="<?= (int)$app['id'] ?>">
                                        <select name="new_status" class="form-select form-select-sm" style="min-width: 150px;">
                                            <option value="applied" <?= in_array($app['status'], ['applied', 'pending', 'no_response'], true) ? 'selected' : '' ?>>Applied (Pending)</option>
                                            <option value="shortlisted" <?= $app['status'] === 'shortlisted' ? 'selected' : '' ?> <?= !$canAdvance ? 'disabled' : '' ?>>
                                                Shortlisted<?= !$canAdvance ? ' (Locked)' : '' ?>
                                            </option>
                                            <option value="interview" <?= $app['status'] === 'interview' ? 'selected' : '' ?> <?= !$canAdvance ? 'disabled' : '' ?>>
                                                Interview<?= !$canAdvance ? ' (Locked)' : '' ?>
                                            </option>
                                            <option value="hired" <?= in_array($app['status'], ['hired', 'selected'], true) ? 'selected' : '' ?> <?= !$canAdvance ? 'disabled' : '' ?>>
                                                Selected / Hired<?= !$canAdvance ? ' (Locked)' : '' ?>
                                            </option>
                                            <option value="rejected" <?= $app['status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                        </select>
                                        <button type="submit" name="update_status" class="btn btn-teal btn-sm">Update</button>
                                    </form>
                                </td>
                            </tr>

                            <?php if (!empty($app['cover_letter'])): ?>
                            <div class="modal fade" id="compClModal<?= (int)$app['id'] ?>" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content" style="border-radius: 16px;">
                                        <div class="modal-header">
                                            <h6 class="modal-title fw-bold">Cover Letter — <?= e($app['full_name']) ?></h6>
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
                <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-inbox"></i></div>
                <h5 class="fw-bold">No applications yet</h5>
                <p class="small mb-0">No students have applied to this job opening yet.</p>
            </div>
        <?php endif; ?>
    </div>
<?php elseif (empty($jobs)): ?>
    <div class="portal-card p-5 text-center">
        <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-briefcase"></i></div>
        <h5 class="fw-bold">No jobs posted yet</h5>
        <p class="small text-muted mb-3">Post a job opening first to start receiving applications.</p>
        <a href="post_job.php" class="btn btn-teal"><i class="bi bi-plus-lg me-1"></i>Post New Job</a>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>