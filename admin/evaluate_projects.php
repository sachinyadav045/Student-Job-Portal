<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// 1. Security Check: Allow only logged-in portal evaluators (admin role)
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

$evaluator_user_id = (int)$_SESSION['user_id'];

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. Secure File Download for Submitted Project Archives
if (isset($_GET['download_sp_id'])) {
    $dl_sp_id = (int)$_GET['download_sp_id'];
    $stmtFile = $pdo->prepare("SELECT submission_file FROM student_projects WHERE id = ? LIMIT 1");
    $stmtFile->execute([$dl_sp_id]);
    $fileName = $stmtFile->fetchColumn();

    if ($fileName) {
        $safeName = basename($fileName);
        $fullPath = __DIR__ . '/../uploads/submissions/' . $safeName;
        if (is_file($fullPath)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $safeName . '"');
            header('Content-Length: ' . filesize($fullPath));
            readfile($fullPath);
            exit();
        }
    }
    die("Requested submission file was not found on the server.");
}

$success = '';
$error = '';

// 3. Handle Evaluation Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_evaluation') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
        $sp_id = (int)($_POST['student_project_id'] ?? 0);
        $func_score = filter_input(INPUT_POST, 'functionality_score', FILTER_VALIDATE_INT);
        $code_score = filter_input(INPUT_POST, 'code_quality_score', FILTER_VALIDATE_INT);
        $prob_score = filter_input(INPUT_POST, 'problem_solving_score', FILTER_VALIDATE_INT);
        $evidence_summary = trim((string)($_POST['evidence_summary'] ?? ''));

        try {
            if ($func_score === false || $func_score < 0 || $func_score > 40) {
                throw new RuntimeException("Functionality score must be between 0 and 40.");
            }
            if ($code_score === false || $code_score < 0 || $code_score > 30) {
                throw new RuntimeException("Code Quality score must be between 0 and 30.");
            }
            if ($prob_score === false || $prob_score < 0 || $prob_score > 30) {
                throw new RuntimeException("Problem Solving score must be between 0 and 30.");
            }
            if (mb_strlen($evidence_summary) < 15) {
                throw new RuntimeException("Please provide concrete evaluation evidence (at least 15 characters) explaining how the rubric criteria were met or missed.");
            }

            // Fetch submitted project details
            $stmtSp = $pdo->prepare("
                SELECT sp.id, sp.status, s.user_id AS student_user_id, s.full_name,
                       p.title AS project_title, p.pass_score, sk.skill_name
                FROM student_projects sp
                JOIN students s ON sp.student_id = s.id
                JOIN projects p ON sp.project_id = p.id
                JOIN skills sk ON p.skill_id = sk.id
                WHERE sp.id = ? AND p.source_type = 'portal'
                LIMIT 1
            ");
            $stmtSp->execute([$sp_id]);
            $spRow = $stmtSp->fetch();

            if (!$spRow) {
                throw new RuntimeException("Submitted portal project record not found.");
            }
            if (!in_array($spRow['status'], ['submitted', 'under_review'], true)) {
                throw new RuntimeException("This submission has already been evaluated or is not ready for review.");
            }

            $total_score = $func_score + $code_score + $prob_score;
            $pass_score = (int)$spRow['pass_score'];
            $passed = ($total_score >= $pass_score) ? 1 : 0;
            $new_status = $passed ? 'passed' : 'failed';

            $pdo->beginTransaction();

            // Insert evaluation record
            $stmtEval = $pdo->prepare("
                INSERT INTO project_evaluations
                    (student_project_id, evaluator_user_id, functionality_score, code_quality_score, problem_solving_score, total_score, passed, evidence_summary)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtEval->execute([
                $sp_id,
                $evaluator_user_id,
                $func_score,
                $code_score,
                $prob_score,
                $total_score,
                $passed,
                $evidence_summary
            ]);

            // Update student_projects status
            $pdo->prepare("UPDATE student_projects SET status = ? WHERE id = ?")
                ->execute([$new_status, $sp_id]);

            // Notify student with score and outcome
            $outcomeLabel = $passed ? 'PASSED (Skill Verified)' : 'FAILED';
            $notifTitle = "Project Evaluated: {$spRow['project_title']}";
            $notifMsg = "Your '{$spRow['skill_name']}' project '{$spRow['project_title']}' was evaluated. Score: {$total_score}/100 ({$outcomeLabel}). Check My Projects for detailed rubric feedback.";
            $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                ->execute([(int)$spRow['student_user_id'], $notifTitle, $notifMsg]);

            $pdo->commit();
            $success = "Evaluation saved for {$spRow['full_name']} ({$spRow['project_title']}) — Score: {$total_score}/100 ({$outcomeLabel}).";
        } catch (RuntimeException $re) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $re->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Database error while saving evaluation. Please try again.";
        }
    }
}

// 4. Fetch Pending Portal Submissions
$stmtPending = $pdo->query("
    SELECT sp.*,
           s.full_name, s.education, s.city, s.profile_image, u.email,
           p.title AS project_title, p.deliverables, p.evaluation_rubric, p.pass_score, p.difficulty,
           sk.skill_name
    FROM student_projects sp
    JOIN students s ON sp.student_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN projects p ON sp.project_id = p.id
    JOIN skills sk ON p.skill_id = sk.id
    WHERE p.source_type = 'portal'
      AND sp.status IN ('submitted', 'under_review')
    ORDER BY sp.submitted_at ASC
");
$pending_submissions = $stmtPending->fetchAll();

// 5. Fetch Recent Completed Evaluations
$stmtCompleted = $pdo->query("
    SELECT pe.*, sp.submitted_at, sp.status,
           s.full_name, p.title AS project_title, p.pass_score, sk.skill_name
    FROM project_evaluations pe
    JOIN student_projects sp ON pe.student_project_id = sp.id
    JOIN students s ON sp.student_id = s.id
    JOIN projects p ON sp.project_id = p.id
    JOIN skills sk ON p.skill_id = sk.id
    WHERE p.source_type = 'portal'
    ORDER BY pe.evaluated_at DESC
    LIMIT 15
");
$completed_evaluations = $stmtCompleted->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Project Evaluator | JobPortal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark px-4 py-3" style="background: #142B4A;">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="evaluate_projects.php">
            <i class="bi bi-patch-check-fill text-info"></i>
            <span>JobPortal <span class="text-info">Evaluator Workspace</span></span>
        </a>
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-info-subtle text-dark">Pending Reviews: <?= count($pending_submissions) ?></span>
            <a href="../logout.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-box-arrow-right me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>

<div class="container py-4">
    <?php if ($success !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Pending Submissions Queue -->
    <div class="mb-5">
        <h4 class="fw-bold mb-1">Pending Project Evaluations</h4>
        <p class="text-muted small mb-4">
            Score each submission strictly against the rubric criteria and record verifiable evidence before approving a skill.
        </p>

        <?php if (count($pending_submissions) > 0): ?>
            <div class="d-grid gap-4">
                <?php foreach ($pending_submissions as $sub): ?>
                    <div class="portal-card p-4 bg-white">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 pb-3 mb-3 border-bottom">
                            <div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <span class="skill-pill skill-pill-teal fw-semibold"><?= e($sub['skill_name']) ?></span>
                                    <span class="badge bg-secondary-subtle text-dark text-uppercase"><?= e($sub['difficulty']) ?></span>
                                    <span class="badge bg-warning-subtle text-dark">Pass Threshold: <?= (int)$sub['pass_score'] ?>/100</span>
                                </div>
                                <h5 class="fw-bold text-dark mb-1"><?= e($sub['project_title']) ?></h5>
                                <div class="small text-muted">
                                    Candidate: <strong class="text-dark"><?= e($sub['full_name']) ?></strong> (<?= e($sub['email']) ?>)
                                    &middot; Submitted: <?= date('d M Y, h:i A', strtotime($sub['submitted_at'])) ?>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <h6 class="fw-bold small text-uppercase text-navy mb-2">Student Submission</h6>
                                    <?php if (!empty($sub['submission_url'])): ?>
                                        <div class="small mb-2">
                                            <strong>Repository / Demo Link:</strong><br>
                                            <a href="<?= e($sub['submission_url']) ?>" target="_blank" rel="noopener noreferrer" class="text-break">
                                                <?= e($sub['submission_url']) ?> <i class="bi bi-box-arrow-up-right ms-1"></i>
                                            </a>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($sub['submission_file'])): ?>
                                        <div class="small mb-2">
                                            <strong>Uploaded Archive:</strong>
                                            <a href="evaluate_projects.php?download_sp_id=<?= (int)$sub['id'] ?>" class="btn btn-soft-navy btn-sm ms-1">
                                                <i class="bi bi-download me-1"></i>Download File
                                            </a>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($sub['submission_notes'])): ?>
                                        <div class="small text-secondary mt-2">
                                            <strong>Student Notes:</strong> <?= nl2br(e($sub['submission_notes'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="p-3 rounded-3 bg-light border h-100">
                                    <h6 class="fw-bold small text-uppercase text-navy mb-2">Rubric &amp; Expected Deliverables</h6>
                                    <div class="small text-dark mb-2">
                                        <strong>Criteria:</strong><br><?= nl2br(e($sub['evaluation_rubric'])) ?>
                                    </div>
                                    <div class="small text-muted">
                                        <strong>Deliverables:</strong><br><?= nl2br(e($sub['deliverables'])) ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Evaluation Form -->
                        <form method="POST" action="evaluate_projects.php" class="p-3 rounded-3 border bg-light bg-opacity-50">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="action" value="submit_evaluation">
                            <input type="hidden" name="student_project_id" value="<?= (int)$sub['id'] ?>">

                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Functionality Score (0 - 40)</label>
                                    <input type="number" name="functionality_score" class="form-control" min="0" max="40" required placeholder="e.g. 32">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Code Quality Score (0 - 30)</label>
                                    <input type="number" name="code_quality_score" class="form-control" min="0" max="30" required placeholder="e.g. 24">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Problem Solving Score (0 - 30)</label>
                                    <input type="number" name="problem_solving_score" class="form-control" min="0" max="30" required placeholder="e.g. 22">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Evaluation Evidence &amp; Verification Notes (Mandatory)</label>
                                    <textarea name="evidence_summary" class="form-control" rows="2" required minlength="15"
                                              placeholder="Document concrete evidence from code review/demo (e.g., 'Tested CRUD endpoints, prepared statements properly used, responsive layout verified on mobile breakpoint')."></textarea>
                                </div>
                                <div class="col-12 d-flex justify-content-end">
                                    <button type="submit" class="btn btn-teal">
                                        <i class="bi bi-check2-square me-1"></i>Finalize Evaluation &amp; Record Evidence
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="portal-card p-5 text-center text-muted bg-white">
                <i class="bi bi-check2-circle fs-1 text-teal d-block mb-2"></i>
                <h6 class="fw-bold text-dark">No pending portal submissions</h6>
                <p class="small mb-0">All submitted portal projects have been evaluated.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Completed Evaluations History -->
    <div class="portal-card p-4 bg-white">
        <h5 class="fw-bold mb-3">Recent Evaluated Projects</h5>
        <?php if (count($completed_evaluations) > 0): ?>
            <div class="table-responsive">
                <table class="table portal-table mb-0">
                    <thead>
                        <tr>
                            <th>Candidate</th>
                            <th>Skill &amp; Project</th>
                            <th>Breakdown (F / Q / PS)</th>
                            <th>Total</th>
                            <th>Result</th>
                            <th>Evaluated At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($completed_evaluations as $ev): ?>
                            <tr>
                                <td class="fw-semibold text-dark"><?= e($ev['full_name']) ?></td>
                                <td>
                                    <span class="skill-pill skill-pill-teal me-1"><?= e($ev['skill_name']) ?></span>
                                    <span class="small text-dark"><?= e($ev['project_title']) ?></span>
                                </td>
                                <td class="small text-muted">
                                    <?= (int)$ev['functionality_score'] ?>/40 &middot;
                                    <?= (int)$ev['code_quality_score'] ?>/30 &middot;
                                    <?= (int)$ev['problem_solving_score'] ?>/30
                                </td>
                                <td class="fw-bold text-dark"><?= (int)$ev['total_score'] ?> / 100</td>
                                <td>
                                    <span class="status-badge <?= (int)$ev['passed'] === 1 ? 'status-active' : 'status-rejected' ?>">
                                        <?= (int)$ev['passed'] === 1 ? 'Passed' : 'Failed' ?>
                                    </span>
                                </td>
                                <td class="small text-muted"><?= date('d M Y, h:i A', strtotime($ev['evaluated_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="small text-muted mb-0">No evaluations recorded yet.</p>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>