<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

$search = trim($_GET['search'] ?? '');
$filter_city = trim($_GET['city'] ?? '');
$filter_industry = trim($_GET['industry'] ?? '');

$sql = "
    SELECT c.*, COUNT(CASE WHEN j.status = 'active' THEN 1 END) AS active_jobs
    FROM companies c
    LEFT JOIN jobs j ON c.id = j.company_id
    WHERE 1=1
";
$params = [];

if ($search !== '') {
    $sql .= " AND (c.company_name LIKE ? OR c.industry LIKE ? OR c.description LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($filter_city !== '') {
    $sql .= " AND c.city = ?";
    $params[] = $filter_city;
}
if ($filter_industry !== '') {
    $sql .= " AND c.industry = ?";
    $params[] = $filter_industry;
}

$sql .= " GROUP BY c.id ORDER BY c.is_verified DESC, active_jobs DESC, c.company_name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$companies = $stmt->fetchAll();

$cities = $pdo->query("SELECT DISTINCT city FROM companies WHERE city IS NOT NULL AND city != '' ORDER BY city ASC")->fetchAll(PDO::FETCH_COLUMN);
$industries = $pdo->query("SELECT DISTINCT industry FROM companies WHERE industry IS NOT NULL AND industry != '' ORDER BY industry ASC")->fetchAll(PDO::FETCH_COLUMN);
$has_filters = ($search !== '' || $filter_city !== '' || $filter_industry !== '');

$page_title = 'Registered Companies | JobPortal';
include 'includes/header.php';
?>

<section class="section-pad" style="padding-top: 105px; background: var(--bg-light); min-height: 85vh;">
    <div class="container">
        <div class="mb-4">
            <span class="section-tag">Employers Directory</span>
            <h2 class="fw-bold mb-1">Hiring Companies on JobPortal</h2>
            <p class="text-muted mb-0">Browse registered employers, check verification status, and explore their open positions.</p>
        </div>

        <!-- Filter Bar -->
        <div class="portal-card p-4 mb-4">
            <form method="GET" action="companies.php" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small">Company Name or Keyword</label>
                    <div class="input-icon-group">
                        <i class="bi bi-search input-icon"></i>
                        <input type="text" name="search" class="form-control" placeholder="Search company or domain..." value="<?= e($search) ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">City</label>
                    <select name="city" class="form-select">
                        <option value="">All Cities</option>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?= e($c) ?>" <?= ($filter_city === $c) ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Industry</label>
                    <select name="industry" class="form-select">
                        <option value="">All Industries</option>
                        <?php foreach ($industries as $ind): ?>
                            <option value="<?= e($ind) ?>" <?= ($filter_industry === $ind) ? 'selected' : '' ?>><?= e($ind) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-teal flex-grow-1">Filter</button>
                    <?php if ($has_filters): ?>
                        <a href="companies.php" class="btn btn-soft-navy" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <?php if (count($companies) > 0): ?>
            <div class="row g-4">
                <?php foreach ($companies as $comp): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?= renderCompanyLogo($comp['logo'] ?? '', $comp['company_name'], '') ?>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 text-dark text-truncate">
                                        <?= e($comp['company_name']) ?>
                                        <?php if (!empty($comp['is_verified'])): ?>
                                            <i class="bi bi-patch-check-fill text-teal ms-1" title="Verified Employer"></i>
                                        <?php endif; ?>
                                    </h6>
                                    <small class="text-muted d-block text-truncate">
                                        <?= e($comp['industry'] ?: 'General') ?> &middot; <?= e($comp['city'] ?: 'India') ?>
                                    </small>
                                </div>
                            </div>

                            <p class="small text-secondary mb-3" style="display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                                <?= e($comp['description'] ?: 'Recruiting skilled candidates and fresh graduates on JobPortal.') ?>
                            </p>

                            <div class="mt-auto pt-3 border-top d-flex justify-content-between align-items-center">
                                <span class="skill-pill skill-pill-teal">
                                    <?= (int)$comp['active_jobs'] ?> Open Role<?= (int)$comp['active_jobs'] === 1 ? '' : 's' ?>
                                </span>
                                <a href="company_details.php?id=<?= (int)$comp['id'] ?>" class="btn btn-soft-navy btn-sm">
                                    View Profile <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="portal-card p-5 text-center">
                <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-buildings"></i></div>
                <h5 class="fw-bold">No companies match your search</h5>
                <p class="text-muted small mb-3">Try resetting your search filters to view all registered employers.</p>
                <a href="companies.php" class="btn btn-outline-navy">Show All Companies</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>