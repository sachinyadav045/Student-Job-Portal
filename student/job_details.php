<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$stmt_stu = $pdo->prepare("SELECT id, full_name FROM students WHERE user_id = ?");
$stmt_stu->execute([$user_id]);
$student_row = $stmt_stu->fetch();
if (!$student_row) {
    header("Location: ../login.php");
    exit();
}
$student_id = (int)$student_row['id'];

$job_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($job_id <= 0) {
    header("Location: view_jobs.php");
    exit();
}

// Keep 7-day decision SLA statuses up to date
syncApplicationDecisionSla($pdo);

// Fetch Job + Company Details
$stmt_job = $pdo->prepare("
    SELECT j.*, c.id AS comp_id, c.user_id AS company_user_id, c.company_name, c.industry, c.website, c.city AS company_city, c.logo, c.company_size
    FROM jobs j
    LEFT JOIN companies c ON j.company_id = c.id
    WHERE j.id = ? AND j.status = 'active'
");
$stmt_job->execute([$job_id]);
$job = $stmt_job->fetch();
if (!$job) {
    header("Location: view_jobs.php");
    exit();
}

// Check if this job has mandatory company assessment projects
$stmtJobProjs = $pdo->prepare("
    SELECT p.*, sk.skill_name
    FROM projects p
    JOIN skills sk ON p.skill_id = sk.id
    WHERE p.job_id = ? AND p.source_type = 'company' AND p.is_active = 1
");
$stmtJobProjs->execute([$job_id]);
$linked_company_projects = $stmtJobProjs->fetchAll();

// Fetch Student's Uploaded Resumes
$stmt_res = $pdo->prepare("SELECT * FROM student_resumes WHERE student_id = ? ORDER BY is_primary DESC, uploaded_at DESC");
$stmt_res->execute([$student_id]);
$resumes = $stmt_res->fetchAll();

// Saved state
$stmt_saved = $pdo->prepare("SELECT id FROM saved_jobs WHERE student_id = ? AND job_id = ?");
$stmt_saved->execute([$student_id, $job_id]);
$is_saved = (bool)$stmt_saved->fetch();

// Check existing application
$stmt_app = $pdo->prepare("SELECT * FROM applications WHERE job_id = ? AND student_id = ?");
$stmt_app->execute([$job_id, $student_id]);
$application = $stmt_app->fetch();

$error_msg = '';

// Handle Save Toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_save'])) {
    if ($is_saved) {
        $pdo->prepare("DELETE FROM saved_jobs WHERE student_id = ? AND job_id = ?")->execute([$student_id, $job_id]);
    } else {
        $pdo->prepare("INSERT IGNORE INTO saved_jobs (student_id, job_id) VALUES (?, ?)")->execute([$student_id, $job_id]);
    }
    header("Location: job_details.php?id=$job_id");
    exit();
}

// Handle Apply Action with 7-Day Decision SLA + Company Project Auto-Assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply'])) {
    if ($application) {
        $error_msg = "You have already applied for this job.";
    } else {
        $selected_resume_id = isset($_POST['resume_id']) ? (int)$_POST['resume_id'] : 0;
        $cover_letter = trim($_POST['cover_letter'] ?? '');
        $resume_path = null;

        if ($selected_resume_id > 0) {
            $chk_res = $pdo->prepare("SELECT id, file_path FROM student_resumes WHERE id = ? AND student_id = ?");
            $chk_res->execute([$selected_resume_id, $student_id]);
            $res_row = $chk_res->fetch();
            if ($res_row) {
                $resume_path = $res_row['file_path'];
            } else {
                $selected_resume_id = 0;
            }
        }

        if (!empty($resumes) && $selected_resume_id === 0) {
            $error_msg = "Please select one of your uploaded resumes before applying.";
        } else {
            try {
                $decision_due_at = date('Y-m-d H:i:s', strtotime('+7 days'));
                $due_formatted = date('d M Y, h:i A', strtotime($decision_due_at));

                $stmt_insert = $pdo->prepare("
                    INSERT INTO applications (job_id, student_id, resume_id, resume_path, cover_letter, status, decision_due_at)
                    VALUES (?, ?, ?, ?, ?, 'applied', ?)
                ");
                $stmt_insert->execute([
                    $job_id,
                    $student_id,
                    $selected_resume_id > 0 ? $selected_resume_id : null,
                    $resume_path,
                    $cover_letter !== '' ? $cover_letter : null,
                    $decision_due_at
                ]);

                // Auto-assign any linked company assessment projects to this student
                $assigned_proj_count = 0;
                if (!empty($linked_company_projects)) {
                    $insSp = $pdo->prepare("
                        INSERT IGNORE INTO student_projects (student_id, project_id, deadline_at, status)
                        VALUES (?, ?, ?, 'assigned')
                    ");
                    $insProjNotif = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");

                    foreach ($linked_company_projects as $cp) {
                        $days = max(1, (int)$cp['duration_days']);
                        $proj_deadline = date('Y-m-d H:i:s', strtotime("+{$days} days"));
                        $insSp->execute([$student_id, (int)$cp['id'], $proj_deadline]);
                        if ($insSp->rowCount() > 0) {
                            $assigned_proj_count++;
                            $pMsg = "To advance to the next hiring stage for <b>" . e($job['title']) . "</b> at <b>" . e($job['company_name'] ?? 'Company') . "</b>, complete and pass the assessment project <b>" . e($cp['title']) . "</b> before <b>" . date('d M Y, h:i A', strtotime($proj_deadline)) . "</b>.";
                            $insProjNotif->execute([$user_id, "Assessment Project Assigned: " . $cp['title'], $pMsg]);
                        }
                    }
                }

                // Notify student of 7-day decision guarantee
                try {
                    $extraNote = $assigned_proj_count > 0 ? " Complete your assigned company assessment project in My Projects to unlock interview/hiring stages." : "";
                    $stu_notif = "Application submitted for <b>" . e($job['title']) . "</b> at <b>" . e($job['company_name'] ?? 'Hiring Company') . "</b>. Decision SLA: within 7 days (by <b>{$due_formatted}</b>).{$extraNote}";
                    $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Application Submitted (7-Day SLA)', ?)")
                        ->execute([$user_id, $stu_notif]);
                } catch (PDOException $ignored) {}

                // Notify company with 7-day decision deadline
                if (!empty($job['company_user_id'])) {
                    try {
                        $notif_msg = e($student_row['full_name']) . " applied for <b>" . e($job['title']) . "</b>. Please update the application status within 7 days (by <b>{$due_formatted}</b>).";
                        $stmt_notif = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'New Application (Decision Due in 7d)', ?)");
                        $stmt_notif->execute([(int)$job['company_user_id'], $notif_msg]);
                    } catch (PDOException $ignored) {}
                }

                header("Location: job_details.php?id=$job_id&success=1");
                exit();
            } catch (PDOException $e) {
                $error_msg = "You have already applied for this job or submission failed.";
            }
        }
    }
}

// Fetch Similar & Recommended Jobs
$stmt_sim = $pdo->prepare("
    SELECT j.*, COALESCE(c.company_name, 'Hiring Company') AS company_name, c.logo
    FROM jobs j
    LEFT JOIN companies c ON j.company_id = c.id
    WHERE j.status = 'active' AND j.id != ?
    ORDER BY (j.job_category = ? OR j.job_field = ? OR j.city = ?) DESC, j.posted_at DESC
    LIMIT 3
");
$stmt_sim->execute([$job_id, $job['job_category'] ?? '', $job['job_field'] ?? '', $job['city'] ?? '']);
$similar_jobs = $stmt_sim->fetchAll();

$company_name = $job['company_name'] ?? 'Hiring Company';
$website_url = formatWebsiteUrl($job['website'] ?? '');
$skills = array_filter(array_map('trim', explode(',', (string)$job['required_skills'])));

$page_title = $job['title'] . ' | Job Details';
$page_heading = 'Job Details';
include '../includes/student_header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <a href="view_jobs.php" class="btn btn-soft-navy btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Back to Jobs
    </a>
    <form method="POST" class="m-0">
        <button type="submit" name="toggle_save" class="btn btn-sm <?= $is_saved ? 'btn-teal' : 'btn-soft-navy' ?>">
            <i class="bi <?= $is_saved ? 'bi-bookmark-fill' : 'bi-bookmark' ?> me-1"></i>
            <?= $is_saved ? 'Saved' : 'Save Job' ?>
        </button>
    </form>
</div>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show small">
        <i class="bi bi-check-circle-fill me-1"></i>
        Application submitted!
        <?php if (!empty($linked_company_projects)): ?>
            A mandatory company assessment project has been assigned to you &mdash; complete it in <a href="my_projects.php" class="alert-link">My Projects</a> to qualify for the next hiring stage.
        <?php else: ?>
            You will receive a hiring decision or status update within 7 days. Track progress in <a href="my_applications.php" class="alert-link">My Applications</a>.
        <?php endif; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php elseif ($error_msg): ?>
    <div class="alert alert-warning alert-dismissible fade show small">
        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error_msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4 mb-5">
    <!-- Left: Full Job Details -->
    <div class="col-lg-8">
        <div class="portal-card p-4 p-lg-5">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 pb-4 border-bottom">
                <div class="d-flex align-items-center gap-3">
                    <?= renderCompanyLogo($job['logo'] ?? '', $company_name, '../', 'avatar-circle-lg') ?>
                    <div>
                        <h3 class="fw-bold mb-1"><?= e($job['title']) ?></h3>
                        <div class="text-muted small">
                            <a href="../company_details.php?id=<?= (int)$job['comp_id'] ?>" class="fw-semibold text-decoration-none" style="color: var(--navy-800);">
                                <?= e($company_name) ?>
                            </a>
                            <span class="mx-2">&bull;</span>
                            <span><i class="bi bi-geo-alt text-teal me-1"></i><?= e($job['city']) ?></span>
                            <span class="mx-2">&bull;</span>
                            <span><i class="bi bi-calendar3 me-1"></i>Posted <?= date('M d, Y', strtotime($job['posted_at'])) ?></span>
                        </div>
                    </div>
                </div>
                <?= getStatusBadge($job['status']) ?>
            </div>

            <?php if (!empty($linked_company_projects)): ?>
                <div class="p-3 rounded-3 border border-primary-subtle bg-primary-subtle bg-opacity-10 my-3">
                    <div class="fw-bold small text-navy mb-1">
                        <i class="bi bi-code-square text-primary me-1"></i> Company Assessment Gate Active
                    </div>
                    <p class="small text-secondary mb-0">
                        Applying to this role automatically assigns <strong><?= e($linked_company_projects[0]['title']) ?></strong> (<?= e($linked_company_projects[0]['skill_name']) ?>, Pass Score: <?= (int)$linked_company_projects[0]['pass_score'] ?>/100). Only candidates who pass this assessment advance to Shortlisted/Interview stages.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Key Highlights Grid -->
            <div class="row g-3 my-3">
                <div class="col-6 col-md-4">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block">Category</small>
                        <strong class="small text-dark"><?= e($job['job_category'] ?: $job['job_field']) ?></strong>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block">Job Type &amp; Mode</small>
                        <strong class="small text-dark"><?= e($job['job_type']) ?> &middot; <?= e($job['work_mode']) ?></strong>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block">Salary Range</small>
                        <strong class="small text-dark"><?= e($job['salary_range'] ?: 'Competitive') ?></strong>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block">Experience</small>
                        <strong class="small text-dark"><?= e($job['experience_required'] ?: 'Fresher / Open') ?></strong>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block">Qualification</small>
                        <strong class="small text-dark"><?= e($job['qualification'] ?: 'Any Graduate') ?></strong>
                    </div>
                </div>
                <div class="col-6 col-md-4">
                    <div class="p-3 rounded-3 bg-light border">
                        <small class="text-muted d-block">Decision Timeline</small>
                        <strong class="small text-teal"><i class="bi bi-shield-check me-1"></i>Within 7 Days</strong>
                    </div>
                </div>
            </div>

            <h5 class="fw-bold mt-4 mb-3">Job Description</h5>
            <div class="text-secondary lh-lg mb-4">
                <?= nl2br(e($job['description'])) ?>
            </div>

            <h5 class="fw-bold mb-3">Required Skills</h5>
            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($skills)): ?>
                    <?php foreach ($skills as $skill): ?>
                        <span class="skill-pill skill-pill-teal"><?= e($skill) ?></span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span class="text-muted small">No specific skills listed.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right: Apply With Resume Box & Company Info -->
    <div class="col-lg-4">
        <div class="portal-card p-4 mb-4" id="applyBox">
            <h5 class="fw-bold mb-3">Apply for This Role</h5>

            <?php if ($application): ?>
                <div class="p-3 rounded-3 text-center mb-3" style="background: #F0FDFA; border: 1px solid rgba(20, 184, 166, 0.3);">
                    <div class="mb-2"><?= getStatusBadge($application['status']) ?></div>
                    <div class="fw-bold text-dark">Already Applied</div>
                    <small class="text-muted d-block">Submitted on <?= date('M d, Y', strtotime($application['applied_at'])) ?></small>
                    <?php if (!empty($application['decision_due_at'])): ?>
                        <small class="text-teal fw-semibold d-block mt-1">
                            7-Day Decision Due: <?= date('M d, Y', strtotime($application['decision_due_at'])) ?>
                        </small>
                    <?php endif; ?>
                </div>
                <div class="d-grid gap-2">
                    <?php if (!empty($linked_company_projects)): ?>
                        <a href="my_projects.php" class="btn btn-teal w-100">
                            <i class="bi bi-kanban me-1"></i>Open Assigned Assessment Project
                        </a>
                    <?php endif; ?>
                    <a href="my_applications.php" class="btn btn-soft-navy w-100">
                        <i class="bi bi-journal-check me-1"></i>Track in My Applications
                    </a>
                </div>
            <?php else: ?>
                <form method="POST">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0">Select Resume</label>
                            <a href="resume.php" class="small text-teal text-decoration-none">+ Upload Resume</a>
                        </div>
                        <?php if (count($resumes) > 0): ?>
                            <select name="resume_id" class="form-select" required>
                                <?php foreach ($resumes as $res): ?>
                                    <option value="<?= (int)$res['id'] ?>" <?= $res['is_primary'] ? 'selected' : '' ?>>
                                        <?= e($res['original_name']) ?><?= $res['is_primary'] ? ' (Primary)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <div class="p-3 rounded-3 bg-light border small text-muted">
                                No resume uploaded yet. <a href="resume.php" class="fw-semibold text-teal">Upload your PDF/DOCX resume</a> first (or apply directly with your profile).
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Cover Letter (Optional)</label>
                        <textarea name="cover_letter" class="form-control" rows="4" placeholder="Introduce yourself and explain why you're a great fit..."></textarea>
                    </div>

                    <div class="small text-muted mb-3">
                        <i class="bi bi-clock-history text-teal me-1"></i>
                        Employers are required to provide a decision or stage update within <strong>7 days</strong> of submission.
                    </div>

                    <button type="submit" name="apply" class="btn btn-teal w-100 py-2.5">
                        <i class="bi bi-send-fill me-2"></i>Submit Application
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="portal-card p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-building text-teal me-2"></i>Hiring Company</h6>
            <ul class="list-unstyled small d-grid gap-2 mb-3 text-secondary">
                <li><strong class="text-dark">Company:</strong> <?= e($company_name) ?></li>
                <li><strong class="text-dark">Industry:</strong> <?= e($job['industry'] ?? 'N/A') ?></li>
                <?php if (!empty($job['company_size'])): ?>
                    <li><strong class="text-dark">Size:</strong> <?= e($job['company_size']) ?></li>
                <?php endif; ?>
                <?php if (!empty($job['company_city'])): ?>
                    <li><strong class="text-dark">Headquarters:</strong> <?= e($job['company_city']) ?></li>
                <?php endif; ?>
            </ul>
            <div class="d-grid gap-2">
                <a href="../company_details.php?id=<?= (int)$job['comp_id'] ?>" class="btn btn-soft-navy btn-sm">
                    <i class="bi bi-buildings me-1"></i>View Full Company Profile
                </a>
                <?php if ($website_url !== ''): ?>
                    <a href="<?= e($website_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-navy btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Company Website
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Similar & Recommended Jobs -->
<?php if (count($similar_jobs) > 0): ?>
<div class="mt-4">
    <h5 class="fw-bold mb-3">Similar &amp; Recommended Jobs</h5>
    <div class="row g-4">
        <?php foreach ($similar_jobs as $sjob): ?>
            <div class="col-md-4">
                <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <?= renderCompanyLogo($sjob['logo'] ?? '', $sjob['company_name'], '../') ?>
                        <div class="min-w-0">
                            <h6 class="fw-bold mb-0 text-truncate"><?= e($sjob['title']) ?></h6>
                            <small class="text-muted text-truncate d-block"><?= e($sjob['company_name']) ?></small>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="skill-pill"><i class="bi bi-geo-alt text-teal"></i> <?= e($sjob['city']) ?></span>
                        <span class="skill-pill skill-pill-teal"><?= e($sjob['job_type']) ?></span>
                    </div>
                    <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center">
                        <small class="fw-semibold text-dark"><?= e($sjob['salary_range'] ?: 'Salary Discussed') ?></small>
                        <a href="job_details.php?id=<?= (int)$sjob['id'] ?>" class="btn btn-soft-navy btn-sm">View</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>