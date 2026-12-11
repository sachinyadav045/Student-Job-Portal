<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$stmt = $pdo->prepare("SELECT c.*, u.email FROM companies c JOIN users u ON c.user_id = u.id WHERE c.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$company = $stmt->fetch();
if (!$company) {
    header("Location: ../login.php");
    exit();
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['company_name'] ?? '');
    $company_email = trim($_POST['company_email'] ?? '');
    $contact = trim($_POST['contact_person'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $industry = trim($_POST['industry'] ?? '');
    $country = trim($_POST['country'] ?? 'India');
    $state = trim($_POST['state'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $location = trim($_POST['location'] ?? $city);
    $website = trim($_POST['website'] ?? '');
    $company_size = trim($_POST['company_size'] ?? '');
    $established_year = !empty($_POST['established_year']) ? (int)$_POST['established_year'] : null;
    $address = trim($_POST['address'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if (empty($name) || empty($contact) || empty($industry) || empty($city)) {
        $error = "Company Name, Contact Person, Industry, and City are required!";
    } else {
        $logo_file = $company['logo'] ?: 'default-logo.png';

        if (!empty($_FILES['company_logo']['name'])) {
            $up = handleSecureUpload(
                $_FILES['company_logo'],
                __DIR__ . '/../uploads/logos',
                ['jpg', 'jpeg', 'png', 'webp'],
                ['image/jpeg', 'image/png', 'image/webp'],
                2 * 1024 * 1024
            );
            if (!$up['ok']) {
                $error = "Company Logo: " . $up['error'];
            } else {
                if ($logo_file !== 'default-logo.png') {
                    $oldLogo = __DIR__ . '/../uploads/logos/' . basename($logo_file);
                    if (is_file($oldLogo)) @unlink($oldLogo);
                }
                $logo_file = $up['file_name'];
            }
        }

        if ($error === '') {
            try {
                $update = $pdo->prepare("
                    UPDATE companies SET
                        company_name=?, company_email=?, contact_person=?, phone=?,
                        industry=?, country=?, state=?, city=?, location=?,
                        website=?, company_size=?, established_year=?, address=?, description=?, logo=?
                    WHERE user_id=?
                ");
                $update->execute([
                    $name, $company_email ?: $company['email'], $contact, $phone,
                    $industry, $country, $state, $city, $location,
                    $website, $company_size, $established_year, $address, $description, $logo_file,
                    $_SESSION['user_id']
                ]);
                $success = "Company profile updated successfully!";

                $stmt->execute([$_SESSION['user_id']]);
                $company = $stmt->fetch();
            } catch (PDOException $e) {
                $error = "Failed to update profile. Please verify contact number uniqueness and try again.";
            }
        }
    }
}

$website_url = formatWebsiteUrl($company['website'] ?? '');
$display_email = !empty($company['company_email']) ? $company['company_email'] : $company['email'];

$page_title = 'Company Profile | Company Portal';
$page_heading = 'Company Profile';
include '../includes/company_header.php';
?>

<div class="row g-4">
    <!-- Left Summary Card -->
    <div class="col-lg-4">
        <div class="portal-card p-4 text-center">
            <div class="mx-auto mb-3" style="width: 84px; height: 84px;">
                <?= renderCompanyLogo($company['logo'] ?? '', $company['company_name'], '../', 'avatar-circle-lg w-100 h-100') ?>
            </div>
            <h5 class="fw-bold mb-1"><?= e($company['company_name']) ?></h5>
            <p class="text-muted small mb-3"><?= e($company['industry']) ?> &middot; <?= e($company['city']) ?></p>

            <div class="text-start small text-secondary d-grid gap-2 p-3 rounded-3 bg-light mb-3">
                <div><i class="bi bi-person-badge text-teal me-2"></i><?= e($company['contact_person']) ?></div>
                <div class="text-break"><i class="bi bi-envelope text-teal me-2"></i><?= e($display_email) ?></div>
                <div><i class="bi bi-telephone text-teal me-2"></i><?= e($company['phone'] ?: 'No phone added') ?></div>
                <?php if (!empty($company['company_size'])): ?>
                    <div><i class="bi bi-people text-teal me-2"></i><?= e($company['company_size']) ?></div>
                <?php endif; ?>
                <?php if (!empty($company['established_year'])): ?>
                    <div><i class="bi bi-calendar-check text-teal me-2"></i>Est. <?= (int)$company['established_year'] ?></div>
                <?php endif; ?>
            </div>

            <div class="d-grid gap-2">
                <a href="../company_details.php?id=<?= (int)$company['id'] ?>" class="btn btn-soft-teal btn-sm">
                    <i class="bi bi-eye me-1"></i>View Public Company Profile
                </a>
                <?php if ($website_url !== ''): ?>
                    <a href="<?= e($website_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-soft-navy btn-sm">
                        <i class="bi bi-globe me-1"></i>Visit Website
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Complete Editable Form -->
    <div class="col-lg-8">
        <div class="portal-card p-4 p-lg-5">
            <h4 class="fw-bold mb-1">Edit Company Profile</h4>
            <p class="text-muted small mb-4">Complete all company details, upload your logo, or auto-fill overview from your website.</p>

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

            <form method="POST" action="" enctype="multipart/form-data">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Company Name <span class="text-danger">*</span></label>
                        <input type="text" id="companyNameInput" class="form-control" name="company_name" value="<?= e($company['company_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Company Logo (JPG/PNG/WEBP)</label>
                        <input type="file" class="form-control" name="company_logo" accept=".jpg,.jpeg,.png,.webp">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Company Email</label>
                        <input type="email" class="form-control" name="company_email" value="<?= e($display_email) ?>" placeholder="hr@company.com">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Contact Person <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="contact_person" value="<?= e($company['contact_person']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Contact Number</label>
                        <input type="tel" class="form-control" name="phone" value="<?= e($company['phone']) ?>" placeholder="9876543210">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Industry / Company Type <span class="text-danger">*</span></label>
                        <select class="form-select searchable-select" name="industry" data-allow-create="true" required>
                            <option value="">Select Industry</option>
                            <?php
                            $industries = ['IT / Software', 'Technology', 'Healthcare', 'Education', 'Finance', 'Marketing', 'E-Commerce', 'Retail', 'Manufacturing', 'Consulting', 'HR', 'Design', 'Sales', 'Other'];
                            if (!empty($company['industry']) && !in_array($company['industry'], $industries, true)) {
                                array_unshift($industries, $company['industry']);
                            }
                            foreach ($industries as $ind):
                            ?>
                                <option value="<?= e($ind) ?>" <?= ($company['industry'] ?? '') === $ind ? 'selected' : '' ?>><?= e($ind) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Website URL</label>
                        <div class="input-group">
                            <input type="url" id="companyWebsiteInput" class="form-control" name="website" value="<?= e($company['website']) ?>" placeholder="https://example.com">
                            <button type="button" id="companyLookupBtn" class="btn btn-soft-teal">
                                <i class="bi bi-magic me-1"></i>Auto-Fill Info
                            </button>
                        </div>
                        <div id="companyLookupStatus"></div>
                    </div>

                    <!-- Cascading Location -->
                    <div class="col-12">
                        <div class="p-3 rounded-3 bg-light border" data-location-cascade>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small">Country</label>
                                    <select name="country" class="form-select" data-country-select data-selected="<?= e($company['country'] ?: 'India') ?>">
                                        <option value="<?= e($company['country'] ?: 'India') ?>"><?= e($company['country'] ?: 'India') ?></option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">State</label>
                                    <select name="state" class="form-select" data-state-select data-selected="<?= e($company['state'] ?? '') ?>">
                                        <option value="<?= e($company['state'] ?? '') ?>"><?= e($company['state'] ?: 'Select State') ?></option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">City <span class="text-danger">*</span></label>
                                    <select name="city" class="form-select" data-city-select data-selected="<?= e($company['city'] ?? '') ?>" required>
                                        <option value="<?= e($company['city'] ?? '') ?>"><?= e($company['city'] ?: 'Select City') ?></option>
                                    </select>
                                </div>
                            </div>
                            <small data-location-status class="text-muted small mt-1 d-block"></small>
                        </div>
                    </div>

                    <div class="col-md-4 position-relative">
                        <label class="form-label">Company Location / Hub</label>
                        <input type="text" class="form-control" name="location" value="<?= e($company['location'] ?: $company['city']) ?>"
                               placeholder="Search location..." data-location-autocomplete data-list-target="compEditLocList" autocomplete="off">
                        <div id="compEditLocList" class="list-group autocomplete-dropdown d-none"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Company Size</label>
                        <select class="form-select" name="company_size">
                            <option value="">Select Size</option>
                            <?php foreach (['1-10 Employees', '11-50 Employees', '51-200 Employees', '201-500 Employees', '500+ Employees'] as $sz): ?>
                                <option value="<?= $sz ?>" <?= ($company['company_size'] ?? '') === $sz ? 'selected' : '' ?>><?= $sz ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Established Year</label>
                        <input type="number" class="form-control" name="established_year" min="1850" max="<?= date('Y') ?>" value="<?= e($company['established_year'] ?? '') ?>" placeholder="e.g., 2018">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Company Address</label>
                        <input type="text" class="form-control" name="address" value="<?= e($company['address'] ?? '') ?>" placeholder="Full office street address">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Company Description</label>
                        <textarea id="companyDescInput" class="form-control" name="description" rows="4" placeholder="Describe your company, products/services, and hiring culture..."><?= e($company['description'] ?? '') ?></textarea>
                    </div>

                    <div class="col-12 mt-4 d-flex justify-content-end gap-2">
                        <a href="dashboard.php" class="btn btn-soft-navy">Cancel</a>
                        <button type="submit" class="btn btn-teal px-4">
                            <i class="bi bi-check2-circle me-1"></i>Save Company Profile
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
