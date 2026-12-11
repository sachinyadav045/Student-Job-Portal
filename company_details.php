<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

$company_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($company_id <= 0) {
    header("Location: companies.php");
    exit();
}

$stmtComp = $pdo->prepare("
    SELECT c.*, u.email AS account_email, u.created_at AS joined_at
    FROM companies c
    JOIN users u ON c.user_id = u.id
    WHERE c.id = ?
    LIMIT 1
");
$stmtComp->execute([$company_id]);
$company = $stmtComp->fetch();

if (!$company) {
    header("Location: companies.php");
    exit();
}

// Fetch active jobs posted by this company
$stmtJobs = $pdo->prepare("
    SELECT *
    FROM jobs
    WHERE company_id = ? AND status = 'active'
    ORDER BY posted_at DESC
");
$stmtJobs->execute([$company_id]);
$active_jobs = $stmtJobs->fetchAll();

$role = $_SESSION['role'] ?? null;
$is_student = ($role === 'student');
$website_url = formatWebsiteUrl($company['website'] ?? '');
$display_email = !empty($company['company_email']) ? $company['company_email'] : $company['account_email'];

$page_title = $company['company_name'] . ' | Company Profile';
include 'includes/header.php';
?>

<section class="section-pad" style="padding-top: 105px; background: var(--bg-light); min-height: 85vh;">
    <div class="container">
        <div class="mb-3">
            <a href="companies.php" class="btn btn-soft-navy btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Back to Companies
            </a>
        </div>

        <div class="row g-4">
            <!-- Left: Company Overview & Open Roles -->
            <div class="col-lg-8">
                <div class="portal-card p-4 p-lg-5 mb-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-4 mb-4 border-bottom">
                        <div class="d-flex align-items-center gap-3">
                            <?= renderCompanyLogo($company['logo'] ?? '', $company['company_name'], '', 'avatar-circle-lg') ?>
                            <div>
                                <h3 class="fw-bold mb-1">
                                    <?= e($company['company_name']) ?>
                                    <?php if (!empty($company['is_verified'])): ?>
                                        <i class="bi bi-patch-check-fill text-teal ms-1" title="Verified Employer"></i>
                                    <?php endif; ?>
                                </h3>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <span class="skill-pill skill-pill-teal"><?= e($company['industry'] ?: 'General') ?></span>
                                    <span class="skill-pill">
                                        <i class="bi bi-geo-alt text-teal"></i>
                                        <?= e(trim($company['city'] . (!empty($company['state']) ? ', ' . $company['state'] : ''))) ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($company['is_verified'])): ?>
                            <span class="status-badge status-active">
                                <i class="bi bi-patch-check-fill"></i> Verified Employer
                            </span>
                        <?php endif; ?>
                    </div>

                    <h5 class="fw-bold mb-2">About <?= e($company['company_name']) ?></h5>
                    <p class="text-secondary lh-lg mb-0">
                        <?= nl2br(e($company['description'] ?: 'This employer is actively recruiting students and fresh graduates on JobPortal.')) ?>
                    </p>
                </div>

                <!-- Active Openings at This Company -->
                <div class="portal-card p-4 p-lg-5">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0">Active Job Openings (<?= count($active_jobs) ?>)</h5>
                    </div>

                    <?php if (count($active_jobs) > 0): ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($active_jobs as $job):
                                $jid = (int)$job['id'];
                                $targetUrl = $is_student ? "student/job_details.php?id={$jid}" : "login.php";
                            ?>
                                <div class="p-3 rounded-3 border bg-light bg-opacity-50 d-flex flex-wrap justify-content-between align-items-center gap-3">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-1"><?= e($job['title']) ?></h6>
                                        <div class="small text-muted">
                                            <i class="bi bi-geo-alt text-teal me-1"></i><?= e($job['city']) ?>
                                            <span class="mx-2">&bull;</span>
                                            <span><?= e($job['job_type']) ?> (<?= e($job['work_mode']) ?>)</span>
                                            <?php if (!empty($job['salary_range'])): ?>
                                                <span class="mx-2">&bull;</span>
                                                <span class="text-dark fw-semibold"><?= e($job['salary_range']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <a href="<?= e($targetUrl) ?>" class="btn btn-teal btn-sm">
                                        <?= $is_student ? 'View & Apply' : 'Sign In to Apply' ?>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="small text-muted mb-0">This company currently has no open job listings.</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right: Company Metadata -->
            <div class="col-lg-4">
                <div class="portal-card p-4">
                    <h6 class="fw-bold mb-3">Company Information</h6>
                    <ul class="list-unstyled small d-grid gap-2 text-secondary mb-4">
                        <?php if (!empty($company['contact_person'])): ?>
                            <li><strong class="text-dark">HR / Contact:</strong> <?= e($company['contact_person']) ?></li>
                        <?php endif; ?>
                        <li><strong class="text-dark">Email:</strong> <?= e($display_email) ?></li>
                        <?php if (!empty($company['company_size'])): ?>
                            <li><strong class="text-dark">Company Size:</strong> <?= e($company['company_size']) ?></li>
                        <?php endif; ?>
                        <?php if (!empty($company['established_year'])): ?>
                            <li><strong class="text-dark">Established:</strong> <?= (int)$company['established_year'] ?></li>
                        <?php endif; ?>
                        <?php if (!empty($company['address'])): ?>
                            <li><strong class="text-dark">Address:</strong> <?= e($company['address']) ?></li>
                        <?php endif; ?>
                    </ul>

                    <?php if ($website_url !== ''): ?>
                        <a href="<?= e($website_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-soft-navy w-100">
                            <i class="bi bi-box-arrow-up-right me-1"></i>Visit Official Website
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>