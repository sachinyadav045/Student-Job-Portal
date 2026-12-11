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

// Handle Save / Unsave Job Bookmark
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_save_job_id'])) {
    $save_jid = (int)$_POST['toggle_save_job_id'];
    if ($save_jid > 0) {
        $chk = $pdo->prepare("SELECT id FROM saved_jobs WHERE student_id = ? AND job_id = ?");
        $chk->execute([$student_id, $save_jid]);
        if ($chk->fetch()) {
            $pdo->prepare("DELETE FROM saved_jobs WHERE student_id = ? AND job_id = ?")->execute([$student_id, $save_jid]);
        } else {
            $pdo->prepare("INSERT IGNORE INTO saved_jobs (student_id, job_id) VALUES (?, ?)")->execute([$student_id, $save_jid]);
        }
    }
    $qs = $_SERVER['QUERY_STRING'] ? ('?' . $_SERVER['QUERY_STRING']) : '';
    header("Location: view_jobs.php" . $qs);
    exit();
}

// Applied & Saved lookups
$applied_map = [];
$stmtApplied = $pdo->prepare("SELECT job_id, status FROM applications WHERE student_id = ?");
$stmtApplied->execute([$student_id]);
foreach ($stmtApplied->fetchAll() as $row) {
    $applied_map[(int)$row['job_id']] = $row['status'];
}

$stmtSaved = $pdo->prepare("SELECT job_id FROM saved_jobs WHERE student_id = ?");
$stmtSaved->execute([$student_id]);
$saved_ids = $stmtSaved->fetchAll(PDO::FETCH_COLUMN);
$saved_set = array_flip(array_map('intval', $saved_ids));

// Filters
$search = trim($_GET['search'] ?? '');
$filter_city = trim($_GET['city'] ?? '');
$filter_field = trim($_GET['field'] ?? ($_GET['category'] ?? ''));
$filter_salary = trim($_GET['salary'] ?? '');
$filter_exp = trim($_GET['experience'] ?? '');
$filter_type = trim($_GET['job_type'] ?? '');
$filter_mode = trim($_GET['work_mode'] ?? '');

$sql = "SELECT j.*, c.id AS comp_id, COALESCE(c.company_name, 'Hiring Company') AS company_name, c.logo, c.is_verified
        FROM jobs j
        LEFT JOIN companies c ON j.company_id = c.id
        WHERE j.status = 'active'";
$params = [];

if ($search !== '') {
    $sql .= " AND (j.title LIKE ? OR j.description LIKE ? OR j.required_skills LIKE ? OR c.company_name LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($filter_city !== '') {
    $sql .= " AND j.city LIKE ?";
    $params[] = "%$filter_city%";
}
if ($filter_field !== '') {
    $sql .= " AND (j.job_category = ? OR j.job_field = ?)";
    $params[] = $filter_field;
    $params[] = $filter_field;
}
if ($filter_salary !== '') {
    $sql .= " AND j.salary_range LIKE ?";
    $params[] = "%$filter_salary%";
}
if ($filter_exp !== '') {
    $sql .= " AND j.experience_required LIKE ?";
    $params[] = "%$filter_exp%";
}
if ($filter_type !== '') {
    $sql .= " AND j.job_type = ?";
    $params[] = $filter_type;
}
if ($filter_mode !== '') {
    $sql .= " AND j.work_mode = ?";
    $params[] = $filter_mode;
}

$sql .= " ORDER BY j.posted_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$jobs = $stmt->fetchAll();

$cities = $pdo->query("SELECT DISTINCT city FROM jobs WHERE status='active' AND city != '' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$categories = getJobCategoriesList($pdo);
$db_fields = $pdo->query("SELECT DISTINCT job_field FROM jobs WHERE status='active' AND job_field IS NOT NULL AND job_field != '' ORDER BY job_field")->fetchAll(PDO::FETCH_COLUMN);
$all_categories = array_values(array_unique(array_merge($categories, $db_fields)));
sort($all_categories);

$has_filters = ($search !== '' || $filter_city !== '' || $filter_field !== '' || $filter_salary !== '' || $filter_exp !== '' || $filter_type !== '' || $filter_mode !== '');

$page_title = 'Browse Jobs | Student Portal';
$page_heading = 'Browse Jobs';
include '../includes/student_header.php';
?>

<!-- Filter Bar -->
<div class="portal-card p-4 mb-4">
    <form method="GET" action="" class="row g-3 align-items-end">
        <div class="col-md-6 col-lg-4">
            <label class="form-label small">Search Keyword</label>
            <div class="input-icon-group">
                <i class="bi bi-search input-icon"></i>
                <input type="text" name="search" class="form-control" placeholder="Title, skills, or company..." value="<?= e($search) ?>">
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <label class="form-label small">Location</label>
            <select name="city" class="form-select searchable-select" data-allow-create="true">
                <option value="">All Locations</option>
                <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c) ?>" <?= ($filter_city === $c) ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 col-lg-3">
            <label class="form-label small">Category / Field</label>
            <select name="field" class="form-select searchable-select">
                <option value="">All Categories</option>
                <?php foreach ($all_categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= ($filter_field === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 col-lg-2">
            <label class="form-label small">Job Type</label>
            <select name="job_type" class="form-select">
                <option value="">Any Type</option>
                <option value="Full-Time" <?= $filter_type === 'Full-Time' ? 'selected' : '' ?>>Full-Time</option>
                <option value="Part-Time" <?= $filter_type === 'Part-Time' ? 'selected' : '' ?>>Part-Time</option>
                <option value="Internship" <?= $filter_type === 'Internship' ? 'selected' : '' ?>>Internship</option>
            </select>
        </div>

        <div class="col-md-4 col-lg-3">
            <label class="form-label small">Work Mode</label>
            <select name="work_mode" class="form-select">
                <option value="">Any Mode</option>
                <option value="On-Site" <?= $filter_mode === 'On-Site' ? 'selected' : '' ?>>On-Site</option>
                <option value="Remote" <?= $filter_mode === 'Remote' ? 'selected' : '' ?>>Remote</option>
                <option value="Hybrid" <?= $filter_mode === 'Hybrid' ? 'selected' : '' ?>>Hybrid</option>
            </select>
        </div>
        <div class="col-md-4 col-lg-3">
            <label class="form-label small">Experience</label>
            <input type="text" name="experience" class="form-control" placeholder="e.g., Fresher, 0-1 Years" value="<?= e($filter_exp) ?>">
        </div>
        <div class="col-md-4 col-lg-3">
            <label class="form-label small">Salary</label>
            <input type="text" name="salary" class="form-control" placeholder="e.g., 25,000 or 6 LPA" value="<?= e($filter_salary) ?>">
        </div>
        <div class="col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-teal flex-grow-1">Filter Jobs</button>
            <?php if ($has_filters): ?>
                <a href="view_jobs.php" class="btn btn-soft-navy" title="Reset Filters"><i class="bi bi-arrow-counterclockwise"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Results Header -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">
        Showing <strong class="text-dark"><?= count($jobs) ?></strong> active opening<?= count($jobs) === 1 ? '' : 's' ?>
    </p>
    <a href="saved_jobs.php" class="btn btn-soft-navy btn-sm">
        <i class="bi bi-bookmark-heart me-1"></i>Saved Jobs (<?= count($saved_set) ?>)
    </a>
</div>

<!-- Jobs Grid -->
<?php if (count($jobs) > 0): ?>
    <div class="row g-4">
        <?php foreach ($jobs as $job):
            $job_id = (int)$job['id'];
            $app_status = $applied_map[$job_id] ?? null;
            $is_saved = isset($saved_set[$job_id]);
            $skills = array_filter(array_map('trim', explode(',', (string)$job['required_skills'])));
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <?= renderCompanyLogo($job['logo'] ?? '', $job['company_name'], '../') ?>
                        <div class="min-w-0">
                            <h6 class="fw-bold mb-0 text-dark text-truncate"><?= e($job['title']) ?></h6>
                            <a href="../company_details.php?id=<?= (int)$job['comp_id'] ?>" class="small text-muted text-decoration-none text-truncate d-block">
                                <?= e($job['company_name']) ?>
                                <?php if (!empty($job['is_verified'])): ?>
                                    <i class="bi bi-patch-check-fill text-teal ms-1" title="Verified Employer"></i>
                                <?php endif; ?>
                            </a>
                        </div>
                    </div>
                    <form method="POST" class="m-0">
                        <input type="hidden" name="toggle_save_job_id" value="<?= $job_id ?>">
                        <button type="submit" class="btn btn-sm <?= $is_saved ? 'btn-teal' : 'btn-soft-navy' ?>" title="<?= $is_saved ? 'Saved' : 'Save Job' ?>">
                            <i class="bi <?= $is_saved ? 'bi-bookmark-fill' : 'bi-bookmark' ?>"></i>
                        </button>
                    </form>
                </div>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="skill-pill"><i class="bi bi-geo-alt text-teal"></i> <?= e($job['city']) ?></span>
                    <span class="skill-pill skill-pill-teal"><?= e($job['job_type']) ?></span>
                    <span class="skill-pill"><?= e($job['work_mode']) ?></span>
                    <?php if (!empty($job['salary_range'])): ?>
                        <span class="skill-pill"><i class="bi bi-cash-stack text-success"></i> <?= e($job['salary_range']) ?></span>
                    <?php endif; ?>
                </div>

                <p class="small text-secondary mb-3" style="display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                    <?= e($job['description']) ?>
                </p>

                <?php if (!empty($skills)): ?>
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        <?php foreach (array_slice($skills, 0, 3) as $sk): ?>
                            <span class="badge bg-light text-secondary border fw-normal"><?= e($sk) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center gap-2">
                    <div>
                        <?= $app_status ? getStatusBadge($app_status) : '<small class="text-muted">' . (int)$job['vacancies'] . ' Vacancy</small>' ?>
                    </div>
                    <div class="d-flex gap-1">
                        <a href="job_details.php?id=<?= $job_id ?>" class="btn btn-soft-navy btn-sm">View Details</a>
                        <?php if (!$app_status): ?>
                            <a href="job_details.php?id=<?= $job_id ?>#applyBox" class="btn btn-teal btn-sm">Apply Now</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="portal-card p-5 text-center">
        <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-briefcase"></i></div>
        <h5 class="fw-bold"><?= $has_filters ? 'No jobs match your filters' : 'No active jobs available' ?></h5>
        <p class="text-muted small mb-3">Try adjusting your search or filter criteria.</p>
        <?php if ($has_filters): ?>
            <a href="view_jobs.php" class="btn btn-outline-navy">Clear Filters</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>