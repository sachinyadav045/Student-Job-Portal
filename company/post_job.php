<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$stmt = $pdo->prepare("SELECT id, company_name FROM companies WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$company_row = $stmt->fetch();
if (!$company_row) {
    header("Location: ../login.php");
    exit();
}
$company_id = (int)$company_row['id'];

$edit_id = isset($_GET['edit_id']) ? (int)$_GET['edit_id'] : 0;
$editing_job = null;
if ($edit_id > 0) {
    $stmt_ed = $pdo->prepare("SELECT * FROM jobs WHERE id = ? AND company_id = ?");
    $stmt_ed->execute([$edit_id, $company_id]);
    $editing_job = $stmt_ed->fetch();
    if (!$editing_job) {
        header("Location: manage_jobs.php");
        exit();
    }
}

$categories = getJobCategoriesList($pdo);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['job_category'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $skills = trim($_POST['skills'] ?? '');
    $qualification = trim($_POST['qualification'] ?? '');
    $experience = trim($_POST['experience_required'] ?? '');
    $salary = trim($_POST['salary'] ?? '');
    $job_type = $_POST['job_type'] ?? 'Full-Time';
    $work_mode = $_POST['work_mode'] ?? 'On-Site';
    $vacancies = max(1, (int)($_POST['vacancies'] ?? 1));
    $city = trim($_POST['city'] ?? '');
    $deadline = !empty($_POST['deadline']) ? $_POST['deadline'] : null;

    if (!in_array($job_type, ['Full-Time', 'Part-Time', 'Internship'], true)) $job_type = 'Full-Time';
    if (!in_array($work_mode, ['On-Site', 'Remote', 'Hybrid'], true)) $work_mode = 'On-Site';

    if (empty($title) || empty($desc) || empty($skills) || empty($city) || empty($category)) {
        $error = "Please fill all required fields (Title, Category, Description, Skills, and Location)!";
    } else {
        try {
            if ($editing_job) {
                $stmt_upd = $pdo->prepare("
                    UPDATE jobs SET
                        title=?, description=?, required_skills=?, qualification=?, experience_required=?,
                        city=?, job_field=?, job_category=?, salary_range=?, job_type=?, work_mode=?, vacancies=?, deadline=?
                    WHERE id=? AND company_id=?
                ");
                $stmt_upd->execute([
                    $title, $desc, $skills, $qualification, $experience,
                    $city, $category, $category, $salary, $job_type, $work_mode, $vacancies, $deadline,
                    $edit_id, $company_id
                ]);
                $success = "Job updated successfully! Redirecting to Manage Jobs...";
                header("Refresh: 1.5; url=manage_jobs.php");
            } else {
                $stmt_ins = $pdo->prepare("
                    INSERT INTO jobs (
                        company_id, title, description, required_skills, qualification, experience_required,
                        city, job_field, job_category, salary_range, job_type, work_mode, vacancies, deadline, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
                ");
                $stmt_ins->execute([
                    $company_id, $title, $desc, $skills, $qualification, $experience,
                    $city, $category, $category, $salary, $job_type, $work_mode, $vacancies, $deadline
                ]);
                $success = "Job posted successfully! Redirecting to Manage Jobs...";
                header("Refresh: 1.5; url=manage_jobs.php");
            }
        } catch (PDOException $e) {
            $error = "Failed to save job. Please try again.";
        }
    }
}

$val = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : ($editing_job ?: []);

$page_title = ($editing_job ? 'Edit Job' : 'Post New Job') . ' | Company Portal';
$page_heading = $editing_job ? 'Edit Job Posting' : 'Post New Job';
include '../includes/company_header.php';
?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="portal-card p-4 p-lg-5">
            <h4 class="fw-bold mb-1"><?= $editing_job ? 'Update Job Opening' : 'Create a New Job Opening' ?></h4>
            <p class="text-muted small mb-4">Provide clear role details, requirements, and deadline to attract qualified students.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show small">
                    <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show small">
                    <i class="bi bi-check-circle-fill me-1"></i> <?= e($success) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label">Job Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="title" value="<?= e($val['title'] ?? '') ?>" required placeholder="e.g., Full Stack PHP Developer">
                    </div>

                    <div class="col-md-5">
                        <label class="form-label">Job Category <span class="text-danger">*</span></label>
                        <select class="form-select searchable-select" name="job_category" data-allow-create="true" required>
                            <option value="">Select Category</option>
                            <?php
                            $curCat = $val['job_category'] ?? ($val['job_field'] ?? '');
                            if ($curCat !== '' && !in_array($curCat, $categories, true)) {
                                array_unshift($categories, $curCat);
                            }
                            foreach ($categories as $cat):
                            ?>
                                <option value="<?= e($cat) ?>" <?= $curCat === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Job Description <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="description" rows="5" required placeholder="Describe responsibilities, key projects, and perks..."><?= e($val['description'] ?? '') ?></textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Required Skills (comma-separated) <span class="text-danger">*</span></label>
                        <input type="text" id="skillsInput" class="form-control" name="skills" value="<?= e($val['skills'] ?? ($val['required_skills'] ?? '')) ?>" required placeholder="e.g., PHP, MySQL, Bootstrap 5, JavaScript">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Qualification</label>
                        <select class="form-select searchable-select" name="qualification" data-allow-create="true">
                            <option value="">Any Graduate / Open</option>
                            <?php
                            $curQual = $val['qualification'] ?? '';
                            $quals = ['MCA / BCA', 'B.Tech / B.E.', 'M.Tech', 'B.Sc / M.Sc (CS/IT)', 'MBA / BBA', 'Any Graduate', 'Diploma'];
                            if ($curQual !== '' && !in_array($curQual, $quals, true)) array_unshift($quals, $curQual);
                            foreach ($quals as $q):
                            ?>
                                <option value="<?= e($q) ?>" <?= $curQual === $q ? 'selected' : '' ?>><?= e($q) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Experience Required</label>
                        <select class="form-select searchable-select" name="experience_required" data-allow-create="true">
                            <?php
                            $curExp = $val['experience_required'] ?? 'Fresher';
                            $exps = ['Fresher', '0-1 Years', '1-2 Years', '2-4 Years', '4+ Years'];
                            if ($curExp !== '' && !in_array($curExp, $exps, true)) array_unshift($exps, $curExp);
                            foreach ($exps as $ex):
                            ?>
                                <option value="<?= e($ex) ?>" <?= $curExp === $ex ? 'selected' : '' ?>><?= e($ex) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Job Type <span class="text-danger">*</span></label>
                        <select class="form-select" name="job_type" required>
                            <?php foreach (['Full-Time', 'Part-Time', 'Internship'] as $jt): ?>
                                <option value="<?= $jt ?>" <?= ($val['job_type'] ?? 'Full-Time') === $jt ? 'selected' : '' ?>><?= $jt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Work Mode <span class="text-danger">*</span></label>
                        <select class="form-select" name="work_mode" required>
                            <?php foreach (['On-Site', 'Remote', 'Hybrid'] as $wm): ?>
                                <option value="<?= $wm ?>" <?= ($val['work_mode'] ?? 'On-Site') === $wm ? 'selected' : '' ?>><?= $wm ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Number of Vacancies</label>
                        <input type="number" class="form-control" name="vacancies" min="1" max="500" value="<?= (int)($val['vacancies'] ?? 1) ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Salary / Stipend Range</label>
                        <input type="text" class="form-control" name="salary" value="<?= e($val['salary'] ?? ($val['salary_range'] ?? '')) ?>" placeholder="e.g., ₹25,000 - ₹40,000 / mo">
                    </div>

                    <div class="col-md-4 position-relative">
                        <label class="form-label">Job Location <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="city" value="<?= e($val['city'] ?? '') ?>" required
                               placeholder="Type city or Remote..." data-location-autocomplete data-list-target="jobLocList" autocomplete="off">
                        <div id="jobLocList" class="list-group autocomplete-dropdown d-none"></div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Application Deadline</label>
                        <input type="date" class="form-control" name="deadline" value="<?= e($val['deadline'] ?? '') ?>">
                    </div>

                    <div class="col-12 mt-4 d-flex justify-content-end gap-2">
                        <a href="manage_jobs.php" class="btn btn-soft-navy">Cancel</a>
                        <button type="submit" class="btn btn-teal px-4">
                            <i class="bi bi-send-fill me-1"></i><?= $editing_job ? 'Update Job' : 'Publish Job' ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="portal-card p-4 mb-4">
            <h6 class="fw-bold mb-2"><i class="bi bi-tags text-teal me-2"></i>Skills Badge Preview</h6>
            <p class="small text-muted mb-3">Comma-separated skills appear as searchable tags for candidates.</p>
            <div id="skillsPreview" class="d-flex flex-wrap gap-2 p-3 rounded-3 bg-light border">
                <span class="text-muted small fst-italic">Skill badges preview will appear here...</span>
            </div>
        </div>

        <div class="portal-card p-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-lightbulb text-teal me-2"></i>Checklist for High-Quality Listings</h6>
            <ul class="list-unstyled small text-secondary d-grid gap-2 mb-0">
                <li><i class="bi bi-check2 text-teal me-2"></i>Specify clear Job Type &amp; Work Mode.</li>
                <li><i class="bi bi-check2 text-teal me-2"></i>Include salary range and vacancy count.</li>
                <li><i class="bi bi-check2 text-teal me-2"></i>Set an application deadline so students apply promptly.</li>
            </ul>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
