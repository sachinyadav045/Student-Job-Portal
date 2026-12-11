<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

$role = $_SESSION['role'] ?? null;
$is_student = ($role === 'student');

// Filters
$search = trim($_GET['search'] ?? '');
$filter_city = trim($_GET['city'] ?? '');
$filter_category = trim($_GET['category'] ?? ($_GET['field'] ?? ''));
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
if ($filter_category !== '') {
    $sql .= " AND (j.job_category = ? OR j.job_field = ?)";
    $params[] = $filter_category;
    $params[] = $filter_category;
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

$cities = $pdo->query("SELECT DISTINCT city FROM jobs WHERE status = 'active' AND city != '' ORDER BY city ASC")->fetchAll(PDO::FETCH_COLUMN);
$categories = getJobCategoriesList($pdo);
$has_filters = ($search !== '' || $filter_city !== '' || $filter_category !== '' || $filter_type !== '' || $filter_mode !== '');

$page_title = 'Browse Open Jobs | JobPortal';
include 'includes/header.php';
?>

<section class="section-pad" style="padding-top: 105px; background: var(--bg-light); min-height: 85vh;">
    <div class="container">
        <div class="mb-4">
            <span class="section-tag">Opportunities</span>
            <h2 class="fw-bold mb-1">Explore Active Job Openings</h2>
            <p class="text-muted mb-0">Discover internships and full-time roles posted by verified employers.</p>
        </div>

        <!-- Search & Filter Bar -->
        <div class="portal-card p-4 mb-4">
            <form method="GET" action="jobs.php" class="row g-3 align-items-end">
                <div class="col-md-6 col-lg-3">
                    <label class="form-label small">Keyword / Skill</label>
                    <div class="input-icon-group">
                        <i class="bi bi-search input-icon"></i>
                        <input type="text" name="search" class="form-control" placeholder="Role, skill, company..." value="<?= e($search) ?>">
                    </div>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small">City</label>
                    <select name="city" class="form-select">
                        <option value="">All Cities</option>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?= e($c) ?>" <?= ($filter_city === $c) ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label small">Category</label>
                    <select name="category" class="form-select">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= ($filter_category === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-lg-2">
                    <label class="form-label small">Job Type</label>
                    <select name="job_type" class="form-select">
                        <option value="">All Types</option>
                        <option value="Full-Time" <?= $filter_type === 'Full-Time' ? 'selected' : '' ?>>Full-Time</option>
                        <option value="Part-Time" <?= $filter_type === 'Part-Time' ? 'selected' : '' ?>>Part-Time</option>
                        <option value="Internship" <?= $filter_type === 'Internship' ? 'selected' : '' ?>>Internship</option>
                    </select>
                </div>
                <div class="col-md-3 col-lg-2 d-flex gap-2">
                    <button type="submit" class="btn btn-teal flex-grow-1">Search</button>
                    <?php if ($has_filters): ?>
                        <a href="jobs.php" class="btn btn-soft-navy" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <p class="text-muted small mb-0">
                Showing <strong class="text-dark"><?= count($jobs) ?></strong> active job<?= count($jobs) === 1 ? '' : 's' ?>
            </p>
        </div>

        <?php if (count($jobs) > 0): ?>
            <div class="row g-4">
                <?php foreach ($jobs as $job):
                    $job_id = (int)$job['id'];
                    $skills = array_filter(array_map('trim', explode(',', (string)$job['required_skills'])));
                    $apply_link = $is_student ? "student/job_details.php?id={$job_id}" : "login.php";
                ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?= renderCompanyLogo($job['logo'] ?? '', $job['company_name'], '') ?>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 text-dark text-truncate"><?= e($job['title']) ?></h6>
                                    <a href="company_details.php?id=<?= (int)$job['comp_id'] ?>" class="small text-muted text-decoration-none text-truncate d-block">
                                        <?= e($job['company_name']) ?>
                                        <?php if (!empty($job['is_verified'])): ?>
                                            <i class="bi bi-patch-check-fill text-teal ms-1" title="Verified Employer"></i>
                                        <?php endif; ?>
                                    </a>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="skill-pill"><i class="bi bi-geo-alt text-teal"></i> <?= e($job['city']) ?></span>
                                <span class="skill-pill skill-pill-teal"><?= e($job['job_type']) ?></span>
                                <span class="skill-pill"><?= e($job['work_mode']) ?></span>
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

                            <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center">
                                <small class="fw-semibold text-dark"><?= e($job['salary_range'] ?: 'Competitive') ?></small>
                                <a href="<?= e($apply_link) ?>" class="btn btn-teal btn-sm">
                                    <?= $is_student ? 'View & Apply' : 'Sign In to Apply' ?>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="portal-card p-5 text-center">
                <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-briefcase"></i></div>
                <h5 class="fw-bold">No active jobs found</h5>
                <p class="text-muted small mb-3">Try clearing your search filters or check back soon for new openings.</p>
                <?php if ($has_filters): ?>
                    <a href="jobs.php" class="btn btn-outline-navy">Clear Filters</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>