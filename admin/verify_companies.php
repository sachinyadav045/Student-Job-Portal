<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// 1. Security Check: Allow only logged-in admins
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

// 2. Handle Verify / Revoke Company Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
        $company_id = (int)($_POST['company_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        try {
            $stmtComp = $pdo->prepare("SELECT id, user_id, company_name, is_verified FROM companies WHERE id = ? LIMIT 1");
            $stmtComp->execute([$company_id]);
            $comp = $stmtComp->fetch();

            if (!$comp) {
                throw new RuntimeException("Company record not found.");
            }

            if ($action === 'verify_company') {
                $pdo->prepare("UPDATE companies SET is_verified = 1, verified_at = NOW() WHERE id = ?")
                    ->execute([$company_id]);

                $notifMsg = "Congratulations! Your employer profile for <b>" . e($comp['company_name']) . "</b> has been verified by the portal administrator. Your job postings now display the Verified Employer badge.";
                $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Company Account Verified', ?)")
                    ->execute([(int)$comp['user_id'], $notifMsg]);

                $success = "Company \"{$comp['company_name']}\" has been marked as Verified.";
            } elseif ($action === 'revoke_verification') {
                $pdo->prepare("UPDATE companies SET is_verified = 0, verified_at = NULL WHERE id = ?")
                    ->execute([$company_id]);

                $notifMsg = "Verification status for <b>" . e($comp['company_name']) . "</b> was revoked by the administrator. Please update your company profile details for re-verification.";
                $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Company Verification Revoked', ?)")
                    ->execute([(int)$comp['user_id'], $notifMsg]);

                $success = "Verification revoked for \"{$comp['company_name']}\".";
            }
        } catch (RuntimeException $re) {
            $error = $re->getMessage();
        } catch (PDOException $e) {
            $error = "Database error while updating company verification status.";
        }
    }
}

// 3. Fetch All Registered Companies with Active Job Counts
$stmtCompanies = $pdo->query("
    SELECT c.*, u.email AS account_email, u.created_at AS registered_at,
           (SELECT COUNT(*) FROM jobs j WHERE j.company_id = c.id AND j.status = 'active') AS active_jobs_count
    FROM companies c
    JOIN users u ON c.user_id = u.id
    ORDER BY c.is_verified ASC, u.created_at DESC
");
$companies = $stmtCompanies->fetchAll();

$unverified_count = 0;
foreach ($companies as $c) {
    if ((int)$c['is_verified'] === 0) {
        $unverified_count++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Verification | Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark px-4 py-3" style="background: #142B4A;">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="evaluate_projects.php">
            <i class="bi bi-shield-check text-info"></i>
            <span>JobPortal <span class="text-info">Admin Workspace</span></span>
        </a>
        <div class="d-flex align-items-center gap-2">
            <a href="evaluate_projects.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-patch-check me-1"></i>Project Evaluations
            </a>
            <a href="verify_companies.php" class="btn btn-info btn-sm text-dark fw-semibold">
                <i class="bi bi-buildings me-1"></i>Verify Companies (<?= $unverified_count ?>)
            </a>
            <a href="../logout.php" class="btn btn-outline-light btn-sm ms-2">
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

    <div class="portal-card p-4 bg-white">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 pb-3 border-bottom">
            <div>
                <h4 class="fw-bold mb-1">Employer Verification Directory</h4>
                <p class="text-muted small mb-0">
                    Review employer contact details and websites before granting the Verified Employer badge on job listings.
                </p>
            </div>
            <span class="badge bg-warning-subtle text-dark px-3 py-2">
                Pending Verification: <?= $unverified_count ?>
            </span>
        </div>

        <?php if (count($companies) > 0): ?>
            <div class="table-responsive">
                <table class="table portal-table mb-0">
                    <thead>
                        <tr>
                            <th>Company</th>
                            <th>Contact &amp; Website</th>
                            <th>Location &amp; Industry</th>
                            <th>Active Jobs</th>
                            <th>Verification Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($companies as $comp):
                            $isVerified = ((int)$comp['is_verified'] === 1);
                            $webUrl = formatWebsiteUrl($comp['website'] ?? '');
                        ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?= renderCompanyLogo($comp['logo'] ?? '', $comp['company_name'], '../') ?>
                                        <div>
                                            <div class="fw-bold text-dark">
                                                <?= e($comp['company_name']) ?>
                                                <?php if ($isVerified): ?>
                                                    <i class="bi bi-patch-check-fill text-teal ms-1" title="Verified"></i>
                                                <?php endif; ?>
                                            </div>
                                            <small class="text-muted">Joined <?= date('d M Y', strtotime($comp['registered_at'])) ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td class="small">
                                    <div class="text-dark fw-semibold"><?= e($comp['contact_person'] ?: 'N/A') ?></div>
                                    <div class="text-muted"><?= e($comp['account_email']) ?> &middot; <?= e($comp['phone'] ?: 'No phone') ?></div>
                                    <?php if ($webUrl !== ''): ?>
                                        <a href="<?= e($webUrl) ?>" target="_blank" rel="noopener noreferrer" class="text-teal text-decoration-none">
                                            <?= e($comp['website']) ?> <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted fst-italic">No website provided</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <div class="text-dark"><?= e($comp['city'] ?: 'Not specified') ?></div>
                                    <small class="text-muted"><?= e($comp['industry'] ?: 'General') ?></small>
                                </td>
                                <td class="fw-semibold text-dark"><?= (int)$comp['active_jobs_count'] ?></td>
                                <td>
                                    <?php if ($isVerified): ?>
                                        <span class="status-badge status-active">
                                            <i class="bi bi-patch-check-fill"></i> Verified
                                        </span>
                                        <?php if (!empty($comp['verified_at'])): ?>
                                            <small class="text-muted d-block mt-1"><?= date('d M Y', strtotime($comp['verified_at'])) ?></small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="status-badge status-shortlisted">
                                            <i class="bi bi-hourglass-split"></i> Unverified
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="verify_companies.php" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="company_id" value="<?= (int)$comp['id'] ?>">
                                        <?php if (!$isVerified): ?>
                                            <input type="hidden" name="action" value="verify_company">
                                            <button type="submit" class="btn btn-teal btn-sm">
                                                <i class="bi bi-check-circle me-1"></i>Approve &amp; Verify
                                            </button>
                                        <?php else: ?>
                                            <input type="hidden" name="action" value="revoke_verification">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Revoke verification for this company?');">
                                                Revoke
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-buildings fs-1 d-block mb-2 text-teal"></i>
                <p class="mb-0">No companies have registered on the portal yet.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>