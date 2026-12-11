<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// 1. Security Check: Allow only logged-in students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fetch student record
$stmt = $pdo->prepare("SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$user_id]);
$student = $stmt->fetch();
if (!$student) {
    header("Location: ../login.php");
    exit();
}
$student_id = (int)$student['id'];

// Automatically mark overdue 'assigned' projects as 'expired'
$pdo->prepare("
    UPDATE student_projects
    SET status = 'expired'
    WHERE student_id = ? AND status = 'assigned' AND deadline_at < NOW()
")->execute([$student_id]);

$success = '';
$error = '';

// 2. Handle Project Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_project') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
        $sp_id = (int)($_POST['student_project_id'] ?? 0);
        $submission_url = trim((string)($_POST['submission_url'] ?? ''));
        $submission_notes = trim((string)($_POST['submission_notes'] ?? ''));
        $has_file = isset($_FILES['submission_file']) && ($_FILES['submission_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        try {
            // Verify ownership, status, and deadline
            $stmtCheck = $pdo->prepare("
                SELECT sp.id, sp.status, sp.deadline_at, p.title, p.source_type, p.company_id
                FROM student_projects sp
                JOIN projects p ON sp.project_id = p.id
                WHERE sp.id = ? AND sp.student_id = ?
                LIMIT 1
            ");
            $stmtCheck->execute([$sp_id, $student_id]);
            $spRow = $stmtCheck->fetch();

            if (!$spRow) {
                throw new RuntimeException("Assigned project record not found.");
            }
            if ($spRow['status'] !== 'assigned') {
                throw new RuntimeException("This project cannot be submitted because its current status is '" . $spRow['status'] . "'.");
            }
            if (strtotime($spRow['deadline_at']) < time()) {
                $pdo->prepare("UPDATE student_projects SET status = 'expired' WHERE id = ?")->execute([$sp_id]);
                throw new RuntimeException("The deadline for this project has passed. Submission is closed.");
            }

            // Validate URL if provided
            if ($submission_url !== '') {
                if (!filter_var($submission_url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $submission_url)) {
                    throw new RuntimeException("Please enter a valid URL starting with http:// or https:// (e.g., GitHub repository or live demo link).");
                }
            }

            if ($submission_url === '' && !$has_file) {
                throw new RuntimeException("Please provide either a project repository/demo URL or upload a project file.");
            }

            $stored_file_name = null;
            if ($has_file) {
                $allowedExts = ['zip', 'pdf', 'docx', 'xlsx', 'py', 'sql', 'txt'];
                $allowedMimes = [
                    'application/zip',
                    'application/x-zip-compressed',
                    'multipart/x-zip',
                    'application/pdf',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'text/plain',
                    'text/x-python',
                    'application/x-sql',
                    'application/octet-stream'
                ];

                $uploadRes = handleSecureUpload(
                    $_FILES['submission_file'],
                    __DIR__ . '/../uploads/submissions',
                    $allowedExts,
                    $allowedMimes,
                    15 * 1024 * 1024 // 15 MB max
                );

                if (!$uploadRes['ok']) {
                    throw new RuntimeException($uploadRes['error']);
                }
                $stored_file_name = $uploadRes['file_name'];
            }

            // Update student_projects record
            $stmtUpdate = $pdo->prepare("
                UPDATE student_projects
                SET status = 'submitted',
                    submission_url = ?,
                    submission_file = ?,
                    submission_notes = ?,
                    submitted_at = NOW()
                WHERE id = ? AND student_id = ?
            ");
            $stmtUpdate->execute([
                $submission_url !== '' ? $submission_url : null,
                $stored_file_name,
                $submission_notes !== '' ? $submission_notes : null,
                $sp_id,
                $student_id
            ]);

            // Notify student
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([
                    $user_id,
                    "Project Submitted: " . $spRow['title'],
                    "Your submission for '{$spRow['title']}' has been received and is awaiting evaluation."
                ]);

            // If company project, notify the company owner too
            if ($spRow['source_type'] === 'company' && !empty($spRow['company_id'])) {
                $stmtCompUser = $pdo->prepare("SELECT user_id FROM companies WHERE id = ?");
                $stmtCompUser->execute([(int)$spRow['company_id']]);
                $compUserId = (int)$stmtCompUser->fetchColumn();
                if ($compUserId > 0) {
                    $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                        ->execute([
                            $compUserId,
                            "New Project Submission: " . $spRow['title'],
                            "{$student['full_name']} has submitted work for your company project '{$spRow['title']}'."
                        ]);
                }
            }

            $success = "Project \"{$spRow['title']}\" submitted successfully! It is now queued for evaluation.";
        } catch (RuntimeException $re) {
            $error = $re->getMessage();
        } catch (PDOException $e) {
            $error = "A database error occurred while submitting your project. Please try again.";
        }
    }
}

// 3. Filter Handling
$status_filter = trim((string)($_GET['status'] ?? 'all'));
$allowed_filters = ['all', 'assigned', 'submitted', 'under_review', 'passed', 'failed', 'expired'];
if (!in_array($status_filter, $allowed_filters, true)) {
    $status_filter = 'all';
}

// Fetch all projects assigned to this student with evaluation details
$sql = "
    SELECT sp.*,
           p.title, p.description, p.deliverables, p.evaluation_rubric,
           p.difficulty, p.duration_days, p.source_type, p.pass_score,
           sk.skill_name,
           c.company_name,
           j.title AS job_title,
           pe.functionality_score, pe.code_quality_score, pe.problem_solving_score,
           pe.total_score, pe.passed AS eval_passed, pe.evidence_summary, pe.evaluated_at
    FROM student_projects sp
    JOIN projects p ON sp.project_id = p.id
    JOIN skills sk ON p.skill_id = sk.id
    LEFT JOIN companies c ON p.company_id = c.id
    LEFT JOIN jobs j ON p.job_id = j.id
    LEFT JOIN project_evaluations pe ON pe.student_project_id = sp.id
    WHERE sp.student_id = ?
";
$params = [$student_id];

if ($status_filter !== 'all') {
    $sql .= " AND sp.status = ?";
    $params[] = $status_filter;
}
$sql .= " ORDER BY FIELD(sp.status, 'assigned', 'submitted', 'under_review', 'passed', 'failed', 'expired'), sp.deadline_at ASC";

$stmtProjects = $pdo->prepare($sql);
$stmtProjects->execute($params);
$assigned_projects = $stmtProjects->fetchAll();

// Summary counts
$stmtCounts = $pdo->prepare("SELECT status, COUNT(*) AS cnt FROM student_projects WHERE student_id = ? GROUP BY status");
$stmtCounts->execute([$student_id]);
$counts_map = [];
$total_projects = 0;
foreach ($stmtCounts->fetchAll() as $row) {
    $counts_map[$row['status']] = (int)$row['cnt'];
    $total_projects += (int)$row['cnt'];
}

$page_title = 'My Skill Projects | Student Portal';
$page_heading = 'My Projects';
include '../includes/student_header.php';
?>

<?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show rounded-3 mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Header Banner & Quick Stats -->
<div class="portal-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <h4 class="fw-bold mb-1">Skill Assessment Projects</h4>
            <p class="text-muted small mb-0">
                Complete assigned projects before the deadline to verify your skills with real evaluation evidence.
            </p>
        </div>
        <a href="skills.php" class="btn btn-teal btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Add Skills / Get New Project
        </a>
    </div>

    <!-- Status Filter Pills -->
    <div class="d-flex flex-wrap gap-2 pt-2 border-top">
        <a href="my_projects.php?status=all" class="btn btn-sm <?= $status_filter === 'all' ? 'btn-navy' : 'btn-soft-navy' ?>">
            All (<?= $total_projects ?>)
        </a>
        <a href="my_projects.php?status=assigned" class="btn btn-sm <?= $status_filter === 'assigned' ? 'btn-navy' : 'btn-soft-navy' ?>">
            Pending Submission (<?= $counts_map['assigned'] ?? 0 ?>)
        </a>
        <a href="my_projects.php?status=submitted" class="btn btn-sm <?= $status_filter === 'submitted' ? 'btn-navy' : 'btn-soft-navy' ?>">
            Submitted (<?= ($counts_map['submitted'] ?? 0) + ($counts_map['under_review'] ?? 0) ?>)
        </a>
        <a href="my_projects.php?status=passed" class="btn btn-sm <?= $status_filter === 'passed' ? 'btn-navy' : 'btn-soft-navy' ?>">
            Passed (<?= $counts_map['passed'] ?? 0 ?>)
        </a>
        <a href="my_projects.php?status=failed" class="btn btn-sm <?= $status_filter === 'failed' ? 'btn-navy' : 'btn-soft-navy' ?>">
            Failed (<?= $counts_map['failed'] ?? 0 ?>)
        </a>
        <a href="my_projects.php?status=expired" class="btn btn-sm <?= $status_filter === 'expired' ? 'btn-navy' : 'btn-soft-navy' ?>">
            Expired (<?= $counts_map['expired'] ?? 0 ?>)
        </a>
    </div>
</div>

<!-- Project Cards List -->
<?php if (count($assigned_projects) > 0): ?>
    <div class="d-grid gap-4">
        <?php foreach ($assigned_projects as $proj):
            $status = $proj['status'];
            $deadlineTs = strtotime($proj['deadline_at']);
            $secondsLeft = $deadlineTs - time();
            $isOverdue = ($secondsLeft <= 0);

            // Badge styling
            $badgeClass = 'status-shortlisted';
            if ($status === 'passed') {
                $badgeClass = 'status-active';
            } elseif ($status === 'failed' || $status === 'expired') {
                $badgeClass = 'status-rejected';
            } elseif ($status === 'submitted' || $status === 'under_review') {
                $badgeClass = 'status-interview';
            }
        ?>
            <div class="portal-card p-4">
                <!-- Top Metadata Row -->
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3 pb-3 border-bottom">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="skill-pill skill-pill-teal fw-semibold">
                                <i class="bi bi-code-slash me-1"></i><?= e($proj['skill_name']) ?>
                            </span>
                            <span class="badge bg-secondary-subtle text-dark text-uppercase">
                                <?= e($proj['difficulty']) ?>
                            </span>
                            <?php if ($proj['source_type'] === 'company' && !empty($proj['company_name'])): ?>
                                <span class="badge bg-primary-subtle text-primary">
                                    <i class="bi bi-building me-1"></i>Company Challenge: <?= e($proj['company_name']) ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-secondary border">
                                    <i class="bi bi-patch-check me-1"></i>Portal Verified Project
                                </span>
                            <?php endif; ?>
                        </div>

                        <h5 class="fw-bold text-dark mb-1"><?= e($proj['title']) ?></h5>
                        <?php if (!empty($proj['job_title'])): ?>
                            <div class="small text-primary mb-1">
                                <i class="bi bi-briefcase me-1"></i>Linked Role: <strong><?= e($proj['job_title']) ?></strong>
                            </div>
                        <?php endif; ?>
                        <div class="small text-muted">
                            <i class="bi bi-calendar-plus me-1"></i>Assigned: <?= date('d M Y', strtotime($proj['assigned_at'])) ?>
                            <span class="mx-2">&bull;</span>
                            <i class="bi bi-alarm me-1 <?= ($status === 'assigned' && $secondsLeft < 86400) ? 'text-danger fw-bold' : '' ?>"></i>
                            Deadline: <strong><?= date('d M Y, h:i A', $deadlineTs) ?></strong>
                            <?php if ($status === 'assigned' && !$isOverdue):
                                $daysLeft = (int)floor($secondsLeft / 86400);
                                $hoursLeft = (int)floor(($secondsLeft % 86400) / 3600);
                            ?>
                                <span class="text-teal fw-semibold ms-1">(<?= $daysLeft ?>d <?= $hoursLeft ?>h left)</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="text-end">
                        <span class="status-badge <?= $badgeClass ?>">
                            <?= e(ucfirst(str_replace('_', ' ', $status))) ?>
                        </span>
                        <div class="small text-muted mt-1">Pass Score: <strong><?= (int)$proj['pass_score'] ?>/100</strong></div>
                    </div>
                </div>

                <!-- Project Brief, Deliverables & Evaluation Rubric -->
                <div class="row g-4 mb-3">
                    <div class="col-lg-12">
                        <h6 class="fw-semibold small text-uppercase text-muted mb-1">Project Problem Statement</h6>
                        <p class="text-dark small mb-0"><?= nl2br(e($proj['description'])) ?></p>
                    </div>

                    <?php if (!empty($proj['deliverables'])): ?>
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 bg-light h-100">
                                <h6 class="fw-semibold small text-uppercase text-navy mb-2">
                                    <i class="bi bi-list-check text-teal me-1"></i>Required Deliverables
                                </h6>
                                <div class="small text-dark"><?= nl2br(e($proj['deliverables'])) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($proj['evaluation_rubric'])): ?>
                        <div class="col-md-6">
                            <div class="p-3 rounded-3 bg-light h-100">
                                <h6 class="fw-semibold small text-uppercase text-navy mb-2">
                                    <i class="bi bi-clipboard2-data text-teal me-1"></i>Evaluation Criteria
                                </h6>
                                <div class="small text-dark"><?= nl2br(e($proj['evaluation_rubric'])) ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Action / Submission / Evaluation Section -->
                <?php if ($status === 'assigned'): ?>
                    <div class="p-3 p-lg-4 rounded-3 border bg-white mt-3">
                        <h6 class="fw-bold mb-3"><i class="bi bi-cloud-upload text-teal me-2"></i>Submit Your Completed Project</h6>
                        <form method="POST" action="my_projects.php" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="submit_project">
                            <input type="hidden" name="student_project_id" value="<?= (int)$proj['id'] ?>">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Repository / Live Demo URL</label>
                                    <input type="url" name="submission_url" class="form-control" placeholder="https://github.com/username/project-repo">
                                    <small class="text-muted">GitHub link, hosted demo, or shared Drive link (must start with https://).</small>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Upload Project Archive / Report (Optional if URL given)</label>
                                    <input type="file" name="submission_file" class="form-control" accept=".zip,.pdf,.docx,.xlsx,.py,.sql,.txt">
                                    <small class="text-muted">Allowed: ZIP, PDF, DOCX, XLSX, PY, SQL, TXT (Max 15 MB).</small>
                                </div>

                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Implementation Notes / Instructions to Run</label>
                                    <textarea name="submission_notes" class="form-control" rows="2" placeholder="Briefly explain what you built, setup instructions, or key features..."></textarea>
                                </div>

                                <div class="col-12 d-flex justify-content-end">
                                    <button type="submit" class="btn btn-teal">
                                        <i class="bi bi-send-check me-1"></i>Submit Project for Evaluation
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                <?php elseif ($status === 'submitted' || $status === 'under_review'): ?>
                    <div class="p-3 rounded-3 border border-info-subtle bg-info-subtle bg-opacity-10 mt-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <div class="fw-semibold text-dark small">
                                    <i class="bi bi-hourglass-split text-primary me-1"></i>
                                    Submitted on <?= date('d M Y, h:i A', strtotime($proj['submitted_at'])) ?> &mdash; Awaiting Evaluation
                                </div>
                                <?php if (!empty($proj['submission_url'])): ?>
                                    <div class="small mt-1">
                                        Link: <a href="<?= e($proj['submission_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($proj['submission_url']) ?></a>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($proj['submission_file'])): ?>
                                    <div class="small mt-1 text-muted">
                                        Uploaded File: <code><?= e($proj['submission_file']) ?></code>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                <?php elseif (($status === 'passed' || $status === 'failed') && $proj['total_score'] !== null): ?>
                    <div class="p-3 p-lg-4 rounded-3 border <?= $status === 'passed' ? 'border-success-subtle bg-success-subtle bg-opacity-10' : 'border-danger-subtle bg-danger-subtle bg-opacity-10' ?> mt-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h6 class="fw-bold mb-0">
                                <i class="bi <?= $status === 'passed' ? 'bi-award-fill text-success' : 'bi-x-circle-fill text-danger' ?> me-2"></i>
                                Evaluation Report &mdash; Total Score: <?= (int)$proj['total_score'] ?>/100
                            </h6>
                            <small class="text-muted">Evaluated on <?= date('d M Y, h:i A', strtotime($proj['evaluated_at'])) ?></small>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-4">
                                <div class="p-2 rounded bg-white border text-center">
                                    <div class="small text-muted">Functionality</div>
                                    <div class="fw-bold text-dark"><?= (int)$proj['functionality_score'] ?> / 40</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="p-2 rounded bg-white border text-center">
                                    <div class="small text-muted">Code Quality</div>
                                    <div class="fw-bold text-dark"><?= (int)$proj['code_quality_score'] ?> / 30</div>
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <div class="p-2 rounded bg-white border text-center">
                                    <div class="small text-muted">Problem Solving</div>
                                    <div class="fw-bold text-dark"><?= (int)$proj['problem_solving_score'] ?> / 30</div>
                                </div>
                            </div>
                        </div>

                        <div class="small text-dark bg-white p-3 rounded border">
                            <strong>Evaluator Evidence &amp; Feedback:</strong><br>
                            <?= nl2br(e($proj['evidence_summary'])) ?>
                        </div>
                    </div>

                <?php elseif ($status === 'expired'): ?>
                    <div class="p-3 rounded-3 border border-danger-subtle bg-danger-subtle bg-opacity-10 mt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-danger fw-semibold">
                            <i class="bi bi-exclamation-octagon-fill me-1"></i>
                            Deadline missed. This project expired before submission.
                        </div>
                        <a href="skills.php" class="btn btn-soft-navy btn-sm">Request a New Project in Skills</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="portal-card p-5 text-center text-muted">
        <i class="bi bi-kanban fs-1 d-block mb-2 text-teal"></i>
        <h6 class="fw-bold text-dark">No projects found in this category</h6>
        <p class="small mb-3">Add a skill in Manage Skills to automatically receive a hands-on project assignment.</p>
        <a href="skills.php" class="btn btn-teal btn-sm">Go to Manage Skills</a>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>