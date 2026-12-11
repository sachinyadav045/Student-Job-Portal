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

$target_user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($target_user_id <= 0) {
    header("Location: browse_students.php");
    exit();
}

$stmt_stu = $pdo->prepare("SELECT s.*, u.email, u.created_at FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt_stu->execute([$target_user_id]);
$student = $stmt_stu->fetch();
if (!$student) {
    header("Location: browse_students.php");
    exit();
}

$stmt_skills = $pdo->prepare("SELECT sk.skill_name FROM student_skills ss JOIN skills sk ON ss.skill_id = sk.id WHERE ss.student_id = ? ORDER BY sk.skill_name ASC");
$stmt_skills->execute([$student['id']]);
$skills = $stmt_skills->fetchAll(PDO::FETCH_COLUMN);
if (empty($skills) && !empty($student['technical_skills'])) {
    $skills = array_filter(array_map('trim', explode(',', $student['technical_skills'])));
}

$stmt_res = $pdo->prepare("SELECT * FROM student_resumes WHERE student_id = ? ORDER BY is_primary DESC, uploaded_at DESC LIMIT 1");
$stmt_res->execute([$student['id']]);
$primary_resume = $stmt_res->fetch();

$stmt_apps = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE student_id = ?");
$stmt_apps->execute([$student['id']]);
$app_count = (int)$stmt_apps->fetchColumn();

// Load job context if opened from a specific job's applicants list
$job_id_ctx = isset($_GET['job_id']) ? (int)$_GET['job_id'] : 0;
$job_ctx = null;
if ($job_id_ctx > 0) {
    $stmt_jctx = $pdo->prepare("SELECT id, title, required_skills FROM jobs WHERE id = ? AND company_id = ?");
    $stmt_jctx->execute([$job_id_ctx, (int)$company_row['id']]);
    $job_ctx = $stmt_jctx->fetch();
}

$suitability = assessStudentRoleSuitability($pdo, (int)$student['id'], $job_ctx['required_skills'] ?? '');

$success_msg = $error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['notify'])) {
    try {
        $msg = "Congratulations! Your profile has been shortlisted by <b>" . e($company_row['company_name']) . "</b>.";
        $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Shortlisted', ?)")->execute([$target_user_id, $msg]);
        $success_msg = "Shortlist notification sent successfully!";
    } catch (PDOException $e) {
        $error_msg = "Failed to send notification. Please try again.";
    }
}

$page_title = $student['full_name'] . ' | Student Profile';
$page_heading = 'Candidate Profile';
include '../includes/company_header.php';
?>

<div class="mb-3">
    <a href="browse_students.php" class="btn btn-soft-navy btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Students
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

<div class="row g-4">
    <div class="col-lg-8">
        <div class="portal-card p-4 p-lg-5">
            <div class="d-flex flex-wrap align-items-center gap-3 pb-4 mb-4 border-bottom">
                <?= renderStudentAvatar($student['profile_image'] ?? '', $student['full_name'], '../', 'avatar-circle-lg') ?>
                <div>
                    <h3 class="fw-bold mb-1"><?= e($student['full_name']) ?></h3>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="skill-pill skill-pill-teal"><i class="bi bi-briefcase"></i> <?= e($student['field_of_interest']) ?></span>
                        <span class="skill-pill"><i class="bi bi-geo-alt text-teal"></i> <?= e(trim($student['city'] . (!empty($student['state']) ? ', ' . $student['state'] : ''))) ?></span>
                        <span class="skill-pill"><?= e($student['work_experience'] ?: 'Fresher') ?></span>
                    </div>
                </div>
            </div>

            <?php if (!empty($student['career_objective'])): ?>
                <div class="mb-4">
                    <h6 class="fw-bold text-uppercase small text-muted mb-2">Career Objective</h6>
                    <p class="small text-secondary lh-lg mb-0"><?= nl2br(e($student['career_objective'])) ?></p>
                </div>
            <?php endif; ?>

            <h6 class="fw-bold text-uppercase small text-muted mb-3">Personal &amp; Academic Details</h6>
            <div class="row g-3 mb-4">
                <div class="col-sm-6">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block mb-1"><i class="bi bi-envelope me-1 text-teal"></i>Email</small>
                        <div class="fw-semibold text-dark text-break"><?= e($student['email']) ?></div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block mb-1"><i class="bi bi-telephone me-1 text-teal"></i>Mobile</small>
                        <div class="fw-semibold text-dark"><?= e($student['phone']) ?></div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block mb-1"><i class="bi bi-mortarboard me-1 text-teal"></i>Qualification</small>
                        <div class="fw-semibold text-dark">
                            <?= e($student['education'] ?: 'Not specified') ?>
                            <?= !empty($student['passing_year']) ? ' (' . (int)$student['passing_year'] . ')' : '' ?>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block mb-1"><i class="bi bi-bank me-1 text-teal"></i>College / University</small>
                        <div class="fw-semibold text-dark"><?= e($student['college'] ?: 'Not specified') ?></div>
                    </div>
                </div>
            </div>

            <h6 class="fw-bold text-uppercase small text-muted mb-2">Technical Skills (Verification Status)</h6>
            <?php if (count($skills) > 0): ?>
                <div class="d-flex flex-wrap gap-2 mb-4">
                    <?php foreach ($skills as $sk):
                        $skKey = strtolower(trim($sk));
                        $isVerified = isset($suitability['verified_map'][$skKey]);
                    ?>
                        <?php if ($isVerified):
                            $evScore = (int)$suitability['verified_map'][$skKey]['total_score'];
                        ?>
                            <span class="skill-pill skill-pill-teal py-2 px-3" title="Verified via evaluated project">
                                <i class="bi bi-patch-check-fill me-1"></i><?= e($sk) ?> (Verified &middot; <?= $evScore ?>/100)
                            </span>
                        <?php else: ?>
                            <span class="skill-pill py-2 px-3" title="Self-claimed skill; no passed project evaluation yet">
                                <?= e($sk) ?> <small class="text-muted ms-1">(Self-Claimed)</small>
                            </span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted fst-italic small mb-4">No technical skills added yet.</p>
            <?php endif; ?>

            <!-- Evidence-Based Role Suitability & Project Evaluations -->
            <div class="p-3 p-lg-4 rounded-3 border bg-light mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="fw-bold text-uppercase small text-navy mb-0">
                        <i class="bi bi-shield-check text-teal me-1"></i>
                        <?= $job_ctx ? 'Role Suitability Assessment: ' . e($job_ctx['title']) : 'Verified Project Assessment Evidence' ?>
                    </h6>
                    <span class="status-badge <?= e($suitability['badge_class']) ?>">
                        <?= e($suitability['label']) ?>
                    </span>
                </div>

                <p class="small text-secondary mb-3"><?= e($suitability['summary']) ?></p>

                <?php if ($job_ctx && count($suitability['required_skills']) > 0): ?>
                    <div class="small mb-3">
                        <strong>Role Required Skills Check:</strong>
                        <div class="d-flex flex-wrap gap-2 mt-1">
                            <?php foreach ($suitability['required_skills'] as $reqSk):
                                $hasEv = isset($suitability['verified_map'][strtolower($reqSk)]);
                            ?>
                                <span class="badge <?= $hasEv ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-dark' ?>">
                                    <i class="bi <?= $hasEv ? 'bi-check-circle-fill' : 'bi-dash-circle' ?> me-1"></i>
                                    <?= e($reqSk) ?>: <?= $hasEv ? 'Verified' : 'Not Evaluated' ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (count($suitability['evaluations']) > 0): ?>
                    <div class="d-grid gap-3 mt-3">
                        <?php foreach ($suitability['evaluations'] as $ev): ?>
                            <div class="p-3 rounded-3 bg-white border">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div>
                                        <span class="skill-pill skill-pill-teal me-1"><?= e($ev['skill_name']) ?></span>
                                        <strong class="small text-dark"><?= e($ev['project_title']) ?></strong>
                                    </div>
                                    <span class="badge bg-success-subtle text-success">
                                        Passed: <?= (int)$ev['total_score'] ?>/100 (Min: <?= (int)$ev['pass_score'] ?>)
                                    </span>
                                </div>
                                <div class="small text-muted mb-2">
                                    Criteria Breakdown &mdash;
                                    Functionality: <strong><?= (int)$ev['functionality_score'] ?>/40</strong> &middot;
                                    Code Quality: <strong><?= (int)$ev['code_quality_score'] ?>/30</strong> &middot;
                                    Problem Solving: <strong><?= (int)$ev['problem_solving_score'] ?>/30</strong> &middot;
                                    Evaluated: <?= date('d M Y', strtotime($ev['evaluated_at'])) ?>
                                </div>
                                <div class="small text-dark bg-light p-2 rounded border">
                                    <strong>Evaluator Evidence:</strong> <?= e($ev['evidence_summary']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="small text-muted bg-white p-3 rounded border">
                        <i class="bi bi-info-circle me-1"></i>
                        No evaluated projects on record yet. Role suitability assurance is withheld until the candidate passes a rubric-graded project assessment.
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($student['soft_skills'])): ?>
                <h6 class="fw-bold text-uppercase small text-muted mb-2">Soft Skills</h6>
                <p class="small text-secondary mb-4"><?= e($student['soft_skills']) ?></p>
            <?php endif; ?>

            <?php if (!empty($student['linkedin_url']) || !empty($student['github_url']) || !empty($student['portfolio_url'])): ?>
                <h6 class="fw-bold text-uppercase small text-muted mb-2">Links &amp; Portfolio</h6>
                <div class="d-flex flex-wrap gap-2">
                    <?php if (!empty($student['linkedin_url'])): ?>
                        <a href="<?= e(formatWebsiteUrl($student['linkedin_url'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-soft-navy btn-sm">
                            <i class="bi bi-linkedin me-1"></i>LinkedIn
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($student['github_url'])): ?>
                        <a href="<?= e(formatWebsiteUrl($student['github_url'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-soft-navy btn-sm">
                            <i class="bi bi-github me-1"></i>GitHub
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($student['portfolio_url'])): ?>
                        <a href="<?= e(formatWebsiteUrl($student['portfolio_url'])) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-soft-navy btn-sm">
                            <i class="bi bi-globe me-1"></i>Portfolio
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="portal-card p-4 mb-4">
            <h6 class="fw-bold mb-3">Candidate Resume</h6>
            <?php if ($primary_resume): ?>
                <?php $isPdf = (strtolower(pathinfo($primary_resume['original_name'], PATHINFO_EXTENSION)) === 'pdf'); ?>
                <div class="p-3 rounded-3 bg-light border mb-3">
                    <div class="fw-semibold small text-dark text-truncate"><?= e($primary_resume['original_name']) ?></div>
                    <small class="text-muted"><?= formatFileSize((int)$primary_resume['file_size']) ?></small>
                </div>
                <div class="d-grid gap-2">
                    <?php if ($isPdf): ?>
                        <a href="../download_resume.php?id=<?= (int)$primary_resume['id'] ?>&action=preview" target="_blank" class="btn btn-soft-teal btn-sm">
                            <i class="bi bi-eye me-1"></i>Preview Resume (PDF)
                        </a>
                    <?php endif; ?>
                    <a href="../download_resume.php?id=<?= (int)$primary_resume['id'] ?>&action=download" class="btn btn-soft-navy btn-sm">
                        <i class="bi bi-download me-1"></i>Download Resume
                    </a>
                </div>
            <?php else: ?>
                <p class="small text-muted mb-0">This student hasn't uploaded a resume yet.</p>
            <?php endif; ?>
        </div>

        <div class="portal-card p-4">
            <h6 class="fw-bold mb-3">Platform Activity</h6>
            <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center mb-4">
                <div>
                    <div class="fw-semibold text-dark small">Jobs Applied</div>
                    <small class="text-muted">Total submissions</small>
                </div>
                <h3 class="fw-bold mb-0" style="color: var(--navy-800);"><?= $app_count ?></h3>
            </div>

            <form method="POST" onsubmit="return confirm('Send shortlist notification to this student?');">
                <button type="submit" name="notify" class="btn btn-teal w-100 py-2.5 mb-2">
                    <i class="bi bi-star-fill me-2"></i>Send Shortlist Notification
                </button>
            </form>
            <a href="browse_students.php" class="btn btn-soft-navy w-100">Back to Directory</a>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>