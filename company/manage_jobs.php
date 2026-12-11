<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$stmt_com = $pdo->prepare("SELECT id FROM companies WHERE user_id = ?");
$stmt_com->execute([$_SESSION['user_id']]);
$company_id = (int)$stmt_com->fetchColumn();
if (!$company_id) {
    header("Location: ../login.php");
    exit();
}

$success_msg = $error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['toggle_status'])) {
        $job_id = (int)$_POST['job_id'];
        $current_status = $_POST['current_status'];
        $new_status = ($current_status === 'active') ? 'closed' : 'active';

        try {
            $pdo->prepare("UPDATE jobs SET status = ? WHERE id = ? AND company_id = ?")->execute([$new_status, $job_id, $company_id]);
            $success_msg = "Job status updated to " . ucfirst($new_status) . "!";
        } catch (PDOException $e) {
            $error_msg = "Failed to update status.";
        }
    } elseif (isset($_POST['delete_job'])) {
        $job_id = (int)$_POST['job_id'];
        try {
            $pdo->prepare("DELETE FROM jobs WHERE id = ? AND company_id = ?")->execute([$job_id, $company_id]);
            $success_msg = "Job deleted successfully!";
        } catch (PDOException $e) {
            $error_msg = "Failed to delete job.";
        }
    }
}

$stmt_jobs = $pdo->prepare("
    SELECT j.*, COUNT(a.id) AS app_count
    FROM jobs j
    LEFT JOIN applications a ON j.id = a.job_id
    WHERE j.company_id = ?
    GROUP BY j.id
    ORDER BY j.posted_at DESC
");
$stmt_jobs->execute([$company_id]);
$jobs = $stmt_jobs->fetchAll();

$page_title = 'Manage Jobs | Company Portal';
$page_heading = 'Manage Jobs';
include '../includes/company_header.php';
?>

<div class="portal-card p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h5 class="fw-bold mb-0">Your Job Openings (<?= count($jobs) ?>)</h5>
            <small class="text-muted">Edit, activate, close, or review applicants for each posted role</small>
        </div>
        <a href="post_job.php" class="btn btn-teal btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Post New Job
        </a>
    </div>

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

    <?php if (count($jobs) > 0): ?>
        <div class="table-responsive">
            <table class="table portal-table mb-0">
                <thead>
                    <tr>
                        <th>Job Title</th>
                        <th>Type &amp; Location</th>
                        <th>Vacancies / Deadline</th>
                        <th>Applicants</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $job): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-dark"><?= e($job['title']) ?></div>
                                <small class="text-muted"><?= e($job['job_category'] ?: $job['job_field']) ?></small>
                            </td>
                            <td>
                                <span class="skill-pill skill-pill-teal"><?= e($job['job_type']) ?></span>
                                <span class="skill-pill"><?= e($job['work_mode']) ?></span>
                                <small class="text-muted d-block mt-1"><i class="bi bi-geo-alt"></i> <?= e($job['city']) ?></small>
                            </td>
                            <td class="small text-secondary">
                                <div><?= (int)$job['vacancies'] ?> Opening<?= (int)$job['vacancies'] === 1 ? '' : 's' ?></div>
                                <small class="text-muted"><?= !empty($job['deadline']) ? 'Due ' . date('M d, Y', strtotime($job['deadline'])) : 'No deadline' ?></small>
                            </td>
                            <td>
                                <a href="view_applications.php?job_id=<?= (int)$job['id'] ?>" class="btn btn-soft-navy btn-sm">
                                    <i class="bi bi-people me-1"></i><?= (int)$job['app_count'] ?>
                                </a>
                            </td>
                            <td><?= getStatusBadge($job['status']) ?></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="post_job.php?edit_id=<?= (int)$job['id'] ?>" class="btn btn-soft-teal btn-sm" title="Edit Job">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
                                        <input type="hidden" name="current_status" value="<?= e($job['status']) ?>">
                                        <?php if ($job['status'] === 'active'): ?>
                                            <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-warning" title="Close Job">
                                                <i class="bi bi-lock"></i>
                                            </button>
                                        <?php else: ?>
                                            <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-success" title="Reopen Job">
                                                <i class="bi bi-unlock"></i>
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="job_id" value="<?= (int)$job['id'] ?>">
                                        <button type="submit" name="delete_job" class="btn btn-sm btn-outline-danger"
                                                onclick="return confirm('Delete this job and all its applications?');"
                                                title="Delete Job">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="text-center py-5 text-muted">
            <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-briefcase"></i></div>
            <h5 class="fw-bold">No jobs posted yet</h5>
            <p class="small mb-3">Publish your first job opening to start receiving applications.</p>
            <a href="post_job.php" class="btn btn-teal"><i class="bi bi-plus-lg me-1"></i>Post New Job</a>
        </div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>
