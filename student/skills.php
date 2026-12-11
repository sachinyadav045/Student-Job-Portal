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

/**
 * Helper: Keep students.technical_skills column synced with the student_skills table
 */
function syncTechnicalSkillsColumn(PDO $pdo, int $student_id): void {
    $stmt = $pdo->prepare("
        SELECT sk.skill_name
        FROM student_skills ss
        JOIN skills sk ON ss.skill_id = sk.id
        WHERE ss.student_id = ?
        ORDER BY sk.skill_name ASC
    ");
    $stmt->execute([$student_id]);
    $names = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $csv = implode(', ', $names);

    $pdo->prepare("UPDATE students SET technical_skills = ? WHERE id = ?")->execute([$csv, $student_id]);
}

/**
 * Helper: Assign a new, previously unassigned portal project for a given skill
 */
function assignUniquePortalProject(PDO $pdo, int $student_id, int $user_id, int $skill_id, string $skill_name): array {
    // Check if an active/in-progress project already exists for this skill
    $stmtActive = $pdo->prepare("
        SELECT sp.id, p.title
        FROM student_projects sp
        JOIN projects p ON sp.project_id = p.id
        WHERE sp.student_id = ?
          AND p.skill_id = ?
          AND sp.status IN ('assigned', 'submitted', 'under_review')
        LIMIT 1
    ");
    $stmtActive->execute([$student_id, $skill_id]);
    $activeProj = $stmtActive->fetch();
    if ($activeProj) {
        return [
            'assigned' => false,
            'message'  => "An active project (\"{$activeProj['title']}\") is already in progress for this skill. Please submit or complete it first."
        ];
    }

    // Pick a random active portal project never assigned to this student before
    $stmtPick = $pdo->prepare("
        SELECT p.*
        FROM projects p
        WHERE p.skill_id = ?
          AND p.source_type = 'portal'
          AND p.is_active = 1
          AND p.id NOT IN (
              SELECT sp.project_id FROM student_projects sp WHERE sp.student_id = ?
          )
        ORDER BY RAND()
        LIMIT 1
    ");
    $stmtPick->execute([$skill_id, $student_id]);
    $project = $stmtPick->fetch();

    if (!$project) {
        // Check if any active portal projects exist for this skill
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM projects WHERE skill_id = ? AND source_type = 'portal' AND is_active = 1");
        $stmtTotal->execute([$skill_id]);
        $totalForSkill = (int)$stmtTotal->fetchColumn();

        if ($totalForSkill === 0) {
            return [
                'assigned' => false,
                'message'  => "Skill \"{$skill_name}\" has been added, though no portal projects are currently available for this custom skill."
            ];
        }
        return [
            'assigned' => false,
            'message'  => "All available portal projects for \"{$skill_name}\" have already been assigned to you."
        ];
    }

    $days = max(1, (int)$project['duration_days']);
    $deadline = date('Y-m-d H:i:s', strtotime("+{$days} days"));

    // Insert assignment record
    $stmtInsert = $pdo->prepare("
        INSERT INTO student_projects (student_id, project_id, deadline_at, status)
        VALUES (?, ?, ?, 'assigned')
    ");
    $stmtInsert->execute([$student_id, (int)$project['id'], $deadline]);

    // Send notification to student
    $notifTitle = "New Project Assigned: " . $project['title'];
    $notifMsg = "Based on your '{$skill_name}' skill, you have been assigned '{$project['title']}'. Deadline: " . date('d M Y, h:i A', strtotime($deadline)) . ".";
    $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
        ->execute([$user_id, $notifTitle, $notifMsg]);

    return [
        'assigned' => true,
        'message'  => "New project assigned: \"{$project['title']}\" (Deadline: " . date('d M Y', strtotime($deadline)) . ")."
    ];
}

$success = '';
$error = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
        $action = $_POST['action'] ?? '';

        // ACTION 1: Add Skill + Auto-Assign Project
        if ($action === 'add_skill') {
            $selected_skill_id = (int)($_POST['skill_id'] ?? 0);
            $custom_skill = trim((string)($_POST['custom_skill'] ?? ''));

            try {
                $skill_id = 0;
                $skill_name = '';

                if ($custom_skill !== '') {
                    if (mb_strlen($custom_skill) > 50) {
                        throw new RuntimeException("Skill name must be 50 characters or fewer.");
                    }
                    $chk = $pdo->prepare("SELECT id, skill_name FROM skills WHERE LOWER(skill_name) = LOWER(?) LIMIT 1");
                    $chk->execute([$custom_skill]);
                    $existing = $chk->fetch();

                    if ($existing) {
                        $skill_id = (int)$existing['id'];
                        $skill_name = $existing['skill_name'];
                    } else {
                        $insSkill = $pdo->prepare("INSERT INTO skills (skill_name) VALUES (?)");
                        $insSkill->execute([$custom_skill]);
                        $skill_id = (int)$pdo->lastInsertId();
                        $skill_name = $custom_skill;
                    }
                } elseif ($selected_skill_id > 0) {
                    $chk = $pdo->prepare("SELECT id, skill_name FROM skills WHERE id = ? LIMIT 1");
                    $chk->execute([$selected_skill_id]);
                    $existing = $chk->fetch();
                    if (!$existing) {
                        throw new RuntimeException("The selected skill is invalid.");
                    }
                    $skill_id = (int)$existing['id'];
                    $skill_name = $existing['skill_name'];
                } else {
                    throw new RuntimeException("Please select a skill from the dropdown or enter a custom skill.");
                }

                // Check if student already has this skill
                $chkDup = $pdo->prepare("SELECT id FROM student_skills WHERE student_id = ? AND skill_id = ?");
                $chkDup->execute([$student_id, $skill_id]);
                if ($chkDup->fetch()) {
                    $error = "The skill \"{$skill_name}\" is already added to your profile.";
                } else {
                    $pdo->prepare("INSERT INTO student_skills (student_id, skill_id) VALUES (?, ?)")
                        ->execute([$student_id, $skill_id]);
                    syncTechnicalSkillsColumn($pdo, $student_id);

                    $assignRes = assignUniquePortalProject($pdo, $student_id, $user_id, $skill_id, $skill_name);
                    $success = "Skill \"{$skill_name}\" added! " . $assignRes['message'];
                }
            } catch (RuntimeException $re) {
                $error = $re->getMessage();
            } catch (PDOException $e) {
                $error = "A database error occurred while adding the skill. Please try again.";
            }
        }

        // ACTION 2: Request Another Project for Existing Skill
        elseif ($action === 'request_next_project') {
            $skill_id = (int)($_POST['skill_id'] ?? 0);
            $stmtSk = $pdo->prepare("
                SELECT sk.id, sk.skill_name
                FROM student_skills ss
                JOIN skills sk ON ss.skill_id = sk.id
                WHERE ss.student_id = ? AND sk.id = ?
            ");
            $stmtSk->execute([$student_id, $skill_id]);
            $skRow = $stmtSk->fetch();

            if (!$skRow) {
                $error = "This skill was not found in your profile.";
            } else {
                $assignRes = assignUniquePortalProject($pdo, $student_id, $user_id, (int)$skRow['id'], $skRow['skill_name']);
                if ($assignRes['assigned']) {
                    $success = $assignRes['message'];
                } else {
                    $error = $assignRes['message'];
                }
            }
        }

        // ACTION 3: Remove Skill
        elseif ($action === 'remove_skill') {
            $skill_id = (int)($_POST['skill_id'] ?? 0);
            $pdo->prepare("DELETE FROM student_skills WHERE student_id = ? AND skill_id = ?")
                ->execute([$student_id, $skill_id]);
            syncTechnicalSkillsColumn($pdo, $student_id);
            $success = "Skill removed from your profile.";
        }
    }
}

// Fetch student's current skills and latest assigned project per skill
$stmtMySkills = $pdo->prepare("
    SELECT sk.id AS skill_id, sk.skill_name,
           sp.id AS sp_id, sp.status AS project_status, sp.deadline_at,
           p.title AS project_title, p.difficulty, p.duration_days
    FROM student_skills ss
    JOIN skills sk ON ss.skill_id = sk.id
    LEFT JOIN student_projects sp ON sp.id = (
        SELECT sp2.id
        FROM student_projects sp2
        JOIN projects p2 ON sp2.project_id = p2.id
        WHERE sp2.student_id = ss.student_id AND p2.skill_id = sk.id
        ORDER BY sp2.assigned_at DESC, sp2.id DESC
        LIMIT 1
    )
    LEFT JOIN projects p ON sp.project_id = p.id
    WHERE ss.student_id = ?
    ORDER BY sk.skill_name ASC
");
$stmtMySkills->execute([$student_id]);
$my_skills = $stmtMySkills->fetchAll();

// Fetch remaining available skills for the dropdown
$stmtAvailableSkills = $pdo->prepare("
    SELECT id, skill_name
    FROM skills
    WHERE id NOT IN (SELECT skill_id FROM student_skills WHERE student_id = ?)
    ORDER BY skill_name ASC
");
$stmtAvailableSkills->execute([$student_id]);
$available_skills = $stmtAvailableSkills->fetchAll();

$page_title = 'Manage Skills & Auto Projects | Student Portal';
$page_heading = 'Manage Skills';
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

<div class="row g-4">
    <!-- Left Column: Add Skill Card -->
    <div class="col-lg-5">
        <div class="portal-card p-4 h-100">
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="kpi-icon-box kpi-teal" style="width: 40px; height: 40px; font-size: 1.1rem;">
                    <i class="bi bi-stars"></i>
                </span>
                <div>
                    <h5 class="fw-bold mb-0">Add a New Skill</h5>
                    <small class="text-muted">A relevant project is assigned automatically when you add a skill</small>
                </div>
            </div>

            <hr class="my-3">

            <form method="POST" action="skills.php">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add_skill">

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Select Portal Verified Skill</label>
                    <select name="skill_id" class="form-select">
                        <option value="">-- Choose a skill --</option>
                        <?php foreach ($available_skills as $sk): ?>
                            <option value="<?= (int)$sk['id'] ?>"><?= e($sk['skill_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Hands-on projects are ready in the portal bank for these skills.</small>
                </div>

                <div class="text-center text-muted small my-2">— OR —</div>

                <div class="mb-4">
                    <label class="form-label fw-semibold small">Add Custom Skill (Optional)</label>
                    <input type="text" name="custom_skill" class="form-control" maxlength="50" placeholder="e.g. Node.js, Power BI, Java">
                </div>

                <button type="submit" class="btn btn-teal w-100">
                    <i class="bi bi-plus-circle me-1"></i>Add Skill &amp; Get Project
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Added Skills & Assigned Project Status -->
    <div class="col-lg-7">
        <div class="portal-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">My Skills &amp; Assigned Projects</h5>
                    <small class="text-muted">Total Skills: <?= count($my_skills) ?></small>
                </div>
                <a href="my_projects.php" class="btn btn-soft-navy btn-sm">
                    <i class="bi bi-kanban me-1"></i>Open My Projects
                </a>
            </div>

            <?php if (count($my_skills) > 0): ?>
                <div class="d-grid gap-3">
                    <?php foreach ($my_skills as $item):
                        $pStatus = $item['project_status'] ?? '';
                        $canRequestNext = in_array($pStatus, ['passed', 'failed', 'expired'], true);
                    ?>
                        <div class="p-3 rounded-3 border bg-light bg-opacity-50">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="skill-pill skill-pill-teal fw-semibold">
                                        <i class="bi bi-check2-circle me-1"></i><?= e($item['skill_name']) ?>
                                    </span>
                                    <?php if (!empty($item['difficulty'])): ?>
                                        <span class="badge bg-secondary-subtle text-dark text-uppercase" style="font-size: 0.7rem;">
                                            <?= e($item['difficulty']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($canRequestNext): ?>
                                        <form method="POST" action="skills.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="request_next_project">
                                            <input type="hidden" name="skill_id" value="<?= (int)$item['skill_id'] ?>">
                                            <button type="submit" class="btn btn-soft-teal btn-sm" title="Get a different project for this skill">
                                                <i class="bi bi-arrow-repeat me-1"></i>New Project
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" action="skills.php" class="d-inline" onsubmit="return confirm('Remove this skill from your profile?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="remove_skill">
                                        <input type="hidden" name="skill_id" value="<?= (int)$item['skill_id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Remove Skill">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <?php if (!empty($item['project_title'])): ?>
                                <div class="small text-dark mt-2 pt-2 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div>
                                        <span class="text-muted">Latest Project:</span>
                                        <strong><?= e($item['project_title']) ?></strong>
                                        <div class="text-muted" style="font-size: 0.78rem;">
                                            <i class="bi bi-clock me-1"></i>Deadline: <?= date('d M Y, h:i A', strtotime($item['deadline_at'])) ?>
                                        </div>
                                    </div>
                                    <span class="status-badge <?= $pStatus === 'passed' ? 'status-active' : ($pStatus === 'failed' || $pStatus === 'expired' ? 'status-rejected' : 'status-shortlisted') ?>">
                                        <?= e(ucfirst(str_replace('_', ' ', $pStatus))) ?>
                                    </span>
                                </div>
                            <?php else: ?>
                                <div class="small text-muted mt-2 pt-2 border-top">
                                    No portal project is currently assigned for this skill.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-stars fs-1 d-block mb-2 text-teal"></i>
                    <p class="mb-0">No skills added yet. Use the left panel to add your first skill!</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>