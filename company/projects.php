<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// 1. Security Check: Allow only logged-in companies
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$stmt_com = $pdo->prepare("SELECT id, company_name FROM companies WHERE user_id = ?");
$stmt_com->execute([$user_id]);
$company_row = $stmt_com->fetch();
if (!$company_row) {
    header("Location: ../login.php");
    exit();
}
$company_id = (int)$company_row['id'];
$company_name = $company_row['company_name'];

// 2. Secure Download for Student Submissions to This Company's Projects
if (isset($_GET['download_sp_id'])) {
    $dl_sp_id = (int)$_GET['download_sp_id'];
    $stmtFile = $pdo->prepare("
        SELECT sp.submission_file
        FROM student_projects sp
        JOIN projects p ON sp.project_id = p.id
        WHERE sp.id = ? AND p.company_id = ? AND p.source_type = 'company'
        LIMIT 1
    ");
    $stmtFile->execute([$dl_sp_id, $company_id]);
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
    die("Submission file not found or access denied.");
}

$success = '';
$error = '';

// 3. Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
        $action = $_POST['action'] ?? '';

        // ACTION A: Create Company Project & Auto-Assign to Students
        if ($action === 'create_project') {
            $title = trim((string)($_POST['title'] ?? ''));
            $skill_id = (int)($_POST['skill_id'] ?? 0);
            $job_id = !empty($_POST['job_id']) ? (int)$_POST['job_id'] : null;
            $difficulty = $_POST['difficulty'] ?? 'intermediate';
            $duration_days = max(1, min(30, (int)($_POST['duration_days'] ?? 5)));
            $pass_score = max(50, min(100, (int)($_POST['pass_score'] ?? 70)));
            $description = trim((string)($_POST['description'] ?? ''));
            $deliverables = trim((string)($_POST['deliverables'] ?? ''));
            $evaluation_rubric = trim((string)($_POST['evaluation_rubric'] ?? ''));

            if (!in_array($difficulty, ['beginner', 'intermediate', 'advanced'], true)) {
                $difficulty = 'intermediate';
            }

            try {
                if ($title === '' || $skill_id <= 0 || $description === '' || $deliverables === '') {
                    throw new RuntimeException("Project Title, Target Skill, Problem Description, and Deliverables are required.");
                }

                // Verify skill exists
                $stmtSk = $pdo->prepare("SELECT id, skill_name FROM skills WHERE id = ?");
                $stmtSk->execute([$skill_id]);
                $skillRow = $stmtSk->fetch();
                if (!$skillRow) {
                    throw new RuntimeException("Invalid skill selected.");
                }

                // Verify job belongs to this company if linked
                $jobTitle = '';
                if ($job_id !== null) {
                    $stmtJobChk = $pdo->prepare("SELECT id, title FROM jobs WHERE id = ? AND company_id = ?");
                    $stmtJobChk->execute([$job_id, $company_id]);
                    $jobRow = $stmtJobChk->fetch();
                    if (!$jobRow) {
                        throw new RuntimeException("Selected job does not belong to your company.");
                    }
                    $jobTitle = $jobRow['title'];
                }

                if ($evaluation_rubric === '') {
                    $evaluation_rubric = "Functionality: 40 marks | Code Quality: 30 marks | Problem Solving: 30 marks (Pass Score: {$pass_score}/100)";
                }

                $pdo->beginTransaction();

                $stmtIns = $pdo->prepare("
                    INSERT INTO projects
                        (title, description, deliverables, evaluation_rubric, skill_id, difficulty, duration_days, source_type, company_id, job_id, pass_score, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'company', ?, ?, ?, 1)
                ");
                $stmtIns->execute([
                    $title,
                    $description,
                    $deliverables,
                    $evaluation_rubric,
                    $skill_id,
                    $difficulty,
                    $duration_days,
                    $company_id,
                    $job_id,
                    $pass_score
                ]);
                $new_project_id = (int)$pdo->lastInsertId();

                // Portal auto-assigns this company project to target students
                $deadline = date('Y-m-d H:i:s', strtotime("+{$duration_days} days"));
                $assignedCount = 0;

                if ($job_id !== null) {
                    // Assign to all current applicants of the linked job
                    $stmtTargets = $pdo->prepare("
                        SELECT DISTINCT s.id AS student_id, s.user_id
                        FROM applications a
                        JOIN students s ON a.student_id = s.id
                        WHERE a.job_id = ?
                    ");
                    $stmtTargets->execute([$job_id]);
                    $targets = $stmtTargets->fetchAll();
                } else {
                    // Assign to students who possess the target skill
                    $stmtTargets = $pdo->prepare("
                        SELECT DISTINCT s.id AS student_id, s.user_id
                        FROM student_skills ss
                        JOIN students s ON ss.student_id = s.id
                        WHERE ss.skill_id = ?
                        LIMIT 25
                    ");
                    $stmtTargets->execute([$skill_id]);
                    $targets = $stmtTargets->fetchAll();
                }

                $insAssign = $pdo->prepare("
                    INSERT IGNORE INTO student_projects (student_id, project_id, deadline_at, status)
                    VALUES (?, ?, ?, 'assigned')
                ");
                $insNotif = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");

                foreach ($targets as $t) {
                    $insAssign->execute([(int)$t['student_id'], $new_project_id, $deadline]);
                    if ($insAssign->rowCount() > 0) {
                        $assignedCount++;
                        $roleNote = $jobTitle !== '' ? " for the role <b>" . e($jobTitle) . "</b>" : " matching your <b>" . e($skillRow['skill_name']) . "</b> skill";
                        $msg = "<b>" . e($company_name) . "</b> assigned you a practical assessment project: <b>" . e($title) . "</b>{$roleNote}. Pass this assessment before <b>" . date('d M Y, h:i A', strtotime($deadline)) . "</b> to unlock the next hiring stage.";
                        $insNotif->execute([(int)$t['user_id'], "Company Assessment Assigned: " . $title, $msg]);
                    }
                }

                $pdo->commit();
                $success = "Company project \"{$title}\" published! Portal automatically assigned it to {$assignedCount} student(s)" . ($job_id !== null ? " and will auto-assign it to all future applicants for '{$jobTitle}'." : ".");
            } catch (RuntimeException $re) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $re->getMessage();
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = "Database error while creating company project. Please try again.";
            }
        }

        // ACTION B: Evaluate Student Submission for Company Project
        elseif ($action === 'evaluate_company_project') {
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
                    throw new RuntimeException("Please enter concrete evaluation evidence (at least 15 characters).");
                }

                $stmtSp = $pdo->prepare("
                    SELECT sp.id, sp.status, s.user_id AS student_user_id, s.full_name,
                           p.title AS project_title, p.pass_score, sk.skill_name
                    FROM student_projects sp
                    JOIN students s ON sp.student_id = s.id
                    JOIN projects p ON sp.project_id = p.id
                    JOIN skills sk ON p.skill_id = sk.id
                    WHERE sp.id = ? AND p.company_id = ? AND p.source_type = 'company'
                    LIMIT 1
                ");
                $stmtSp->execute([$sp_id, $company_id]);
                $spRow = $stmtSp->fetch();

                if (!$spRow) {
                    throw new RuntimeException("Company project submission not found.");
                }
                if (!in_array($spRow['status'], ['submitted', 'under_review'], true)) {
                    throw new RuntimeException("This submission has already been evaluated.");
                }

                $total_score = $func_score + $code_score + $prob_score;
                $passed = ($total_score >= (int)$spRow['pass_score']) ? 1 : 0;
                $new_status = $passed ? 'passed' : 'failed';

                $pdo->beginTransaction();

                $pdo->prepare("
                    INSERT INTO project_evaluations
                        (student_project_id, evaluator_user_id, functionality_score, code_quality_score, problem_solving_score, total_score, passed, evidence_summary)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $sp_id,
                    $user_id,
                    $func_score,
                    $code_score,
                    $prob_score,
                    $total_score,
                    $passed,
                    $evidence_summary
                ]);

                $pdo->prepare("UPDATE student_projects SET status = ? WHERE id = ?")
                    ->execute([$new_status, $sp_id]);

                $outcomeText = $passed
                    ? "PASSED! You are now eligible for the next hiring stage at {$company_name}."
                    : "FAILED (Score below {$spRow['pass_score']}/100 threshold).";
                $notifMsg = "<b>" . e($company_name) . "</b> evaluated your submission for <b>" . e($spRow['project_title']) . "</b>. Score: <b>{$total_score}/100</b> &mdash; {$outcomeText}";
                $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                    ->execute([(int)$spRow['student_user_id'], "Company Assessment Result: " . $spRow['project_title'], $notifMsg]);

                $pdo->commit();
                $success = "Evaluation recorded for {$spRow['full_name']} — Score: {$total_score}/100 (" . ($passed ? 'Passed' : 'Failed') . ").";
            } catch (RuntimeException $re) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $re->getMessage();
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = "Database error while saving evaluation.";
            }
        }
    }
}

// Fetch Skills & Active Company Jobs for Form Dropdowns
$skills_list = $pdo->query("SELECT id, skill_name FROM skills ORDER BY skill_name ASC")->fetchAll();
$stmtJobs = $pdo->prepare("SELECT id, title FROM jobs WHERE company_id = ? AND status = 'active' ORDER BY posted_at DESC");
$stmtJobs->execute([$company_id]);
$company_jobs = $stmtJobs->fetchAll();

// Fetch Pending Submissions for This Company's Projects
$stmtPending = $pdo->prepare("
    SELECT sp.*, s.full_name, u.email,
           p.title AS project_title, p.pass_score, p.evaluation_rubric, p.deliverables,
           sk.skill_name, j.title AS job_title
    FROM student_projects sp
    JOIN students s ON sp.student_id = s.id
    JOIN users u ON s.user_id = u.id
    JOIN projects p ON sp.project_id = p.id
    JOIN skills sk ON p.skill_id = sk.id
    LEFT JOIN jobs j ON p.job_id = j.id
    WHERE p.company_id = ? AND p.source_type = 'company'
      AND sp.status IN ('submitted', 'under_review')
    ORDER BY sp.submitted_at ASC
");
$stmtPending->execute([$company_id]);
$pending_submissions = $stmtPending->fetchAll();

// Fetch All Projects Published by This Company
$stmtMyProjects = $pdo->prepare("
    SELECT p.*, sk.skill_name, j.title AS job_title,
           (SELECT COUNT(*) FROM student_projects sp WHERE sp.project_id = p.id) AS assigned_count,
           (SELECT COUNT(*) FROM student_projects sp WHERE sp.project_id = p.id AND sp.status = 'passed') AS passed_count
    FROM projects p
    JOIN skills sk ON p.skill_id = sk.id
    LEFT JOIN jobs j ON p.job_id = j.id
    WHERE p.company_id = ? AND p.source_type = 'company'
    ORDER BY p.created_at DESC
");
$stmtMyProjects->execute([$company_id]);
$company_projects = $stmtMyProjects->fetchAll();

$page_title = 'Company Assessment Projects | Company Portal';
$page_heading = 'Assessment Projects';
include '../includes/company_header.php';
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

<div class="row g-4 mb-4">
    <!-- Left: Create New Company Assessment Project -->
    <div class="col-lg-5">
        <div class="portal-card p-4 h-100">
            <h5 class="fw-bold mb-1"><i class="bi bi-plus-square-dotted text-teal me-2"></i>Publish Assessment Project</h5>
            <p class="text-muted small mb-3">
                Submit a real-world project challenge. The portal assigns it to candidates, and only students who pass can advance to interview/hiring stages.
            </p>

            <form method="POST" action="projects.php">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="create_project">

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Project Title *</label>
                    <input type="text" name="title" class="form-control" required maxlength="150" placeholder="e.g. Build a REST API Auth Module">
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Primary Skill *</label>
                        <select name="skill_id" class="form-select" required>
                            <option value="">-- Select Skill --</option>
                            <?php foreach ($skills_list as $sk): ?>
                                <option value="<?= (int)$sk['id'] ?>"><?= e($sk['skill_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Link to Job Role (Hiring Gate)</label>
                        <select name="job_id" class="form-select">
                            <option value="">General Skill Pool (No Job Lock)</option>
                            <?php foreach ($company_jobs as $cj): ?>
                                <option value="<?= (int)$cj['id'] ?>"><?= e($cj['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Difficulty</label>
                        <select name="difficulty" class="form-select">
                            <option value="beginner">Beginner</option>
                            <option value="intermediate" selected>Intermediate</option>
                            <option value="advanced">Advanced</option>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Deadline (Days)</label>
                        <input type="number" name="duration_days" class="form-control" value="5" min="1" max="30" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">Pass Score (/100)</label>
                        <input type="number" name="pass_score" class="form-control" value="70" min="50" max="100" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Problem Description *</label>
                    <textarea name="description" class="form-control" rows="3" required placeholder="Describe the technical task, requirements, and constraints..."></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Required Deliverables *</label>
                    <textarea name="deliverables" class="form-control" rows="2" required placeholder="e.g. 1. GitHub repository link&#10;2. Setup README & screenshots"></textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold">Evaluation Criteria (Optional)</label>
                    <textarea name="evaluation_rubric" class="form-control" rows="2" placeholder="Leave blank to use standard rubric (Functionality 40, Code Quality 30, Problem Solving 30)"></textarea>
                </div>

                <button type="submit" class="btn btn-teal w-100">
                    <i class="bi bi-send-plus me-1"></i>Publish &amp; Auto-Assign Project
                </button>
            </form>
        </div>
    </div>

    <!-- Right: Published Company Projects & Pending Evaluations -->
    <div class="col-lg-7">
        <!-- Pending Submissions to Grade -->
        <div class="portal-card p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Submissions Awaiting Your Evaluation</h5>
                    <small class="text-muted">Grade candidate submissions to unlock passing students for hiring stages</small>
                </div>
                <span class="badge bg-warning-subtle text-dark"><?= count($pending_submissions) ?> Pending</span>
            </div>

            <?php if (count($pending_submissions) > 0): ?>
                <div class="d-grid gap-3">
                    <?php foreach ($pending_submissions as $sub): ?>
                        <div class="p-3 rounded-3 border bg-light">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <span class="skill-pill skill-pill-teal me-1"><?= e($sub['skill_name']) ?></span>
                                    <strong class="text-dark"><?= e($sub['project_title']) ?></strong>
                                    <?php if (!empty($sub['job_title'])): ?>
                                        <span class="badge bg-primary-subtle text-primary ms-1">Role: <?= e($sub['job_title']) ?></span>
                                    <?php endif; ?>
                                    <div class="small text-muted mt-1">
                                        Candidate: <strong><?= e($sub['full_name']) ?></strong> (<?= e($sub['email']) ?>)
                                        &middot; Pass Score: <?= (int)$sub['pass_score'] ?>/100
                                    </div>
                                </div>
                            </div>

                            <div class="small mb-3 p-2 bg-white rounded border">
                                <?php if (!empty($sub['submission_url'])): ?>
                                    <div><strong>URL:</strong> <a href="<?= e($sub['submission_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($sub['submission_url']) ?></a></div>
                                <?php endif; ?>
                                <?php if (!empty($sub['submission_file'])): ?>
                                    <div class="mt-1">
                                        <strong>Archive:</strong>
                                        <a href="projects.php?download_sp_id=<?= (int)$sub['id'] ?>" class="btn btn-soft-navy btn-sm py-0 px-2">
                                            <i class="bi bi-download me-1"></i>Download Submission
                                        </a>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($sub['submission_notes'])): ?>
                                    <div class="text-secondary mt-1"><strong>Notes:</strong> <?= e($sub['submission_notes']) ?></div>
                                <?php endif; ?>
                            </div>

                            <form method="POST" action="projects.php" class="row g-2">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="evaluate_company_project">
                                <input type="hidden" name="student_project_id" value="<?= (int)$sub['id'] ?>">

                                <div class="col-4">
                                    <input type="number" name="functionality_score" class="form-control form-control-sm" min="0" max="40" required placeholder="Functionality /40">
                                </div>
                                <div class="col-4">
                                    <input type="number" name="code_quality_score" class="form-control form-control-sm" min="0" max="30" required placeholder="Code Quality /30">
                                </div>
                                <div class="col-4">
                                    <input type="number" name="problem_solving_score" class="form-control form-control-sm" min="0" max="30" required placeholder="Problem Solving /30">
                                </div>
                                <div class="col-12">
                                    <textarea name="evidence_summary" class="form-control form-control-sm" rows="2" required minlength="15" placeholder="Record concrete evaluation evidence & feedback..."></textarea>
                                </div>
                                <div class="col-12 text-end">
                                    <button type="submit" class="btn btn-teal btn-sm">
                                        <i class="bi bi-check2-circle me-1"></i>Submit Evaluation
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4 text-muted small">
                    No ungraded submissions right now.
                </div>
            <?php endif; ?>
        </div>

        <!-- Published Projects List -->
        <div class="portal-card p-4">
            <h5 class="fw-bold mb-3">Your Published Assessment Projects</h5>
            <?php if (count($company_projects) > 0): ?>
                <div class="table-responsive">
                    <table class="table portal-table mb-0">
                        <thead>
                            <tr>
                                <th>Project &amp; Skill</th>
                                <th>Linked Job</th>
                                <th>Deadline</th>
                                <th>Assigned / Passed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($company_projects as $cp): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark"><?= e($cp['title']) ?></div>
                                        <span class="skill-pill skill-pill-teal"><?= e($cp['skill_name']) ?></span>
                                        <small class="text-muted ms-1">Pass: <?= (int)$cp['pass_score'] ?>/100</small>
                                    </td>
                                    <td class="small">
                                        <?= !empty($cp['job_title']) ? '<span class="badge bg-primary-subtle text-primary">' . e($cp['job_title']) . '</span>' : '<span class="text-muted">All Matching Skill Students</span>' ?>
                                    </td>
                                    <td class="small text-muted"><?= (int)$cp['duration_days'] ?> days</td>
                                    <td class="small">
                                        <strong><?= (int)$cp['assigned_count'] ?></strong> assigned &middot;
                                        <span class="text-success fw-semibold"><?= (int)$cp['passed_count'] ?> passed</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="small text-muted mb-0">No company projects published yet. Use the form on the left to add one.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>