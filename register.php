<<<<<<< HEAD
<?php
session_start();
require_once 'includes/db.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $role = $_POST['role'];
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $phone = trim($_POST['phone']);
    $city = trim($_POST['city']);

    // 1. Basic Validation
    if (empty($email) || empty($password) || empty($confirm_password) || empty($phone) || empty($city)) {
        $error = "All required fields must be filled!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (!preg_match('/^\d{10}$/', $phone)) {
        $error = "Phone number must be exactly 10 digits!";
    } else {
        try {
            $pdo->beginTransaction(); // Safe insert shuru

            // 2. Check if email already exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                throw new Exception("Email already registered!");
            }

            // 3. Insert into users table
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (email, password, role) VALUES (?, ?, ?)");
            $stmt->execute([$email, $hashed_password, $role]);
            $user_id = $pdo->lastInsertId();

            // 4. Insert into role-specific table
            if ($role === 'student') {
                $full_name = trim($_POST['full_name']);
                $field = trim($_POST['field_of_interest']);
                $education = trim($_POST['education']);

                if (empty($full_name) || empty($field)) {
                    throw new Exception("Student profile fields are required!");
                }

                $stmt = $pdo->prepare("INSERT INTO students (user_id, full_name, phone, city, field_of_interest, education) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $full_name, $phone, $city, $field, $education]);
                $success = "✅ Student registration successful! Please login.";
            } else {
                $company_name = trim($_POST['company_name']);
                $contact_person = trim($_POST['contact_person']);
                $industry = trim($_POST['industry']);
                $website = trim($_POST['website']);

                if (empty($company_name) || empty($contact_person) || empty($industry)) {
                    throw new Exception("Company profile fields are required!");
                }

                $stmt = $pdo->prepare("INSERT INTO companies (user_id, company_name, contact_person, phone, city, industry, website) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $company_name, $contact_person, $phone, $city, $industry, $website]);
                $success = "✅ Company registration successful! Please login.";
            }

            $pdo->commit(); // Sab sahi hua toh save
        } catch (Exception $e) {
            $pdo->rollBack(); // Kuch galat hua toh wapas undo
            $error = "❌ " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Student Job Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            border-radius: 16px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            max-width: 500px;
            width: 100%;
        }
        .toggle-btn { border-radius: 20px; font-weight: 600; transition: all 0.3s ease; }
        .toggle-btn.active { background-color: #2563eb; color: white; border-color: #2563eb; }
        .form-control:focus, .form-select:focus {
            border-color: #7c3aed;
            box-shadow: 0 0 0 0.2rem rgba(124, 58, 237, 0.25);
        }
        .btn-primary {
            background: linear-gradient(90deg, #2563eb, #7c3aed);
            border: none; font-weight: 600;
        }
        .btn-primary:hover { background: linear-gradient(90deg, #1d4ed8, #6d28d9); }
        .hidden { display: none; }
    </style>
</head>
<body>
    <div class="glass-card">
        <h3 class="text-center mb-4 fw-bold" style="color: #1e293b;">Create Account</h3>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show"><?php echo htmlspecialchars($success); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <form method="POST" action="">
            <!-- Role Toggle -->
            <div class="btn-group w-100 mb-4" role="group">
                <input type="radio" class="btn-check" name="role" id="roleStudent" value="student" checked>
                <label class="btn btn-outline-primary toggle-btn active" for="roleStudent" onclick="toggleRole('student')">🎓 Student</label>

                <input type="radio" class="btn-check" name="role" id="roleCompany" value="company">
                <label class="btn btn-outline-primary toggle-btn" for="roleCompany" onclick="toggleRole('company')">🏢 Company</label>
            </div>

            <!-- Common Fields -->
            <div class="mb-3"><label class="form-label">Email Address</label><input type="email" class="form-control" name="email" required placeholder="you@example.com"></div>
            <div class="mb-3"><label class="form-label">Password</label><input type="password" class="form-control" name="password" required minlength="6" placeholder="Min 6 characters"></div>
            <div class="mb-3"><label class="form-label">Confirm Password</label><input type="password" class="form-control" name="confirm_password" required minlength="6" placeholder="Re-enter password"></div>
            
            <div class="row g-3 mb-3">
                <div class="col-6"><label class="form-label">Phone</label><input type="tel" class="form-control" name="phone" required pattern="\d{10}" placeholder="10 digits"></div>
                <div class="col-6"><label class="form-label">City</label><input type="text" class="form-control" name="city" required placeholder="e.g., Delhi"></div>
            </div>

            <!-- Student Fields -->
            <div id="studentFields">
                <div class="mb-3"><label class="form-label">Full Name</label><input type="text" class="form-control" name="full_name" placeholder="Your Name"></div>
                <div class="mb-3"><label class="form-label">Field of Interest</label>
                    <select class="form-select" name="field_of_interest"><option value="">Select Field</option><option value="IT">IT / Software</option><option value="Marketing">Marketing</option><option value="Finance">Finance</option><option value="HR">HR</option><option value="Design">Design</option><option value="Sales">Sales</option></select>
                </div>
                <div class="mb-3"><label class="form-label">Education (Optional)</label><input type="text" class="form-control" name="education" placeholder="e.g., B.Tech 3rd Year"></div>
            </div>

            <!-- Company Fields -->
            <div id="companyFields" class="hidden">
                <div class="mb-3"><label class="form-label">Company Name</label><input type="text" class="form-control" name="company_name" placeholder="Company Name"></div>
                <div class="mb-3"><label class="form-label">Contact Person</label><input type="text" class="form-control" name="contact_person" placeholder="HR / Manager Name"></div>
                <div class="mb-3"><label class="form-label">Industry</label>
                    <select class="form-select" name="industry"><option value="">Select Industry</option><option value="IT">IT / Technology</option><option value="Healthcare">Healthcare</option><option value="Education">Education</option><option value="Retail">Retail</option><option value="Manufacturing">Manufacturing</option><option value="Other">Other</option></select>
                </div>
                <div class="mb-3"><label class="form-label">Website (Optional)</label><input type="url" class="form-control" name="website" placeholder="https://example.com"></div>
            </div>

            <button type="submit" name="register" class="btn btn-primary w-100 py-2 mt-3">Register Now</button>
        </form>

        <p class="text-center mt-3 mb-0">Already have an account? <a href="login.php" class="text-decoration-none fw-bold" style="color: #2563eb;">Login here</a></p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleRole(role) {
            document.getElementById('studentFields').classList.toggle('hidden', role !== 'student');
            document.getElementById('companyFields').classList.toggle('hidden', role !== 'company');
            document.querySelectorAll('.toggle-btn').forEach((btn, i) => {
                btn.classList.toggle('active', (i === 0 && role === 'student') || (i === 1 && role === 'company'));
            });
        }
    </script>
</body>
</html>
=======
<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Redirect already authenticated users
if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    $dest = ($_SESSION['role'] === 'company') ? 'company/dashboard.php' : 'student/dashboard.php';
    header("Location: $dest");
    exit();
}

$error = '';
$success = '';
$selected_role = (isset($_GET['role']) && $_GET['role'] === 'company') ? 'company' : 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $role = ($_POST['role'] ?? 'student') === 'company' ? 'company' : 'student';
    $selected_role = $role;
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $city = trim($_POST['city'] ?? '');

    if (empty($email) || empty($password) || empty($confirm_password) || empty($phone) || empty($city)) {
        $error = "All required fields must be filled!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters!";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (!preg_match('/^\d{10}$/', $phone)) {
        $error = "Phone number must be exactly 10 digits!";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                throw new Exception("Email already registered!");
            }

            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (email, password, role) VALUES (?, ?, ?)");
            $stmt->execute([$email, $hashed_password, $role]);
            $user_id = $pdo->lastInsertId();

            if ($role === 'student') {
                $full_name = trim($_POST['full_name'] ?? '');
                $field = trim($_POST['field_of_interest'] ?? '');
                $education = trim($_POST['education'] ?? '');

                if (empty($full_name) || empty($field)) {
                    throw new Exception("Student profile fields are required!");
                }

                $stmt = $pdo->prepare("INSERT INTO students (user_id, full_name, phone, city, field_of_interest, education) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $full_name, $phone, $city, $field, $education]);
                $success = "Student registration successful! You can now sign in.";
            } else {
                $company_name = trim($_POST['company_name'] ?? '');
                $contact_person = trim($_POST['contact_person'] ?? '');
                $industry = trim($_POST['industry'] ?? '');
                $website = trim($_POST['website'] ?? '');

                if (empty($company_name) || empty($contact_person) || empty($industry)) {
                    throw new Exception("Company profile fields are required!");
                }

                $stmt = $pdo->prepare("INSERT INTO companies (user_id, company_name, contact_person, phone, city, industry, website) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $company_name, $contact_person, $phone, $city, $industry, $website]);
                $success = "Company registration successful! You can now sign in.";
            }

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

$old = ($error !== '') ? $_POST : [];
$page_title = 'Create Account | JobPortal';
$head_only = true;
include 'includes/header.php';
?>

<div class="auth-wrapper">
    <!-- Left Split Panel -->
    <div class="auth-brand-panel col-lg-5 d-none d-lg-flex">
        <div class="position-relative z-1">
            <a href="index.php" class="brand-logo text-white mb-5">
                <span class="brand-logo-icon"><i class="bi bi-briefcase-fill"></i></span>
                <span>Job<span class="accent">Portal</span></span>
            </a>

            <h2 class="text-white fw-bold display-6 mb-3">Start your next chapter with JobPortal.</h2>
            <p class="mb-5" style="color: #CBD5E1; max-width: 400px;">
                Whether you're a student looking for your first breakthrough role or an employer hiring fresh talent, setup takes less than a minute.
            </p>

            <div class="auth-feature-item">
                <div class="auth-feature-icon"><i class="bi bi-check2-circle"></i></div>
                <div>
                    <h6 class="text-white fw-semibold mb-1">Dedicated Role Workspaces</h6>
                    <p class="small mb-0" style="color: #94A3B8;">Separate tailored dashboards for students and hiring companies.</p>
                </div>
            </div>

            <div class="auth-feature-item">
                <div class="auth-feature-icon"><i class="bi bi-lightning-charge-fill"></i></div>
                <div>
                    <h6 class="text-white fw-semibold mb-1">Instant Application Tracking</h6>
                    <p class="small mb-0" style="color: #94A3B8;">Real-time shortlist alerts and clear interview status updates.</p>
                </div>
            </div>
        </div>

        <div class="position-relative z-1 small" style="color: #94A3B8;">
            &copy; <?= date('Y') ?> JobPortal &middot; Verified Recruitment Ecosystem
        </div>
    </div>

    <!-- Right Registration Form -->
    <div class="auth-form-panel">
        <div class="auth-form-card fade-up" style="max-width: 560px;">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <a href="index.php" class="brand-logo d-lg-none">
                    <span class="brand-logo-icon"><i class="bi bi-briefcase-fill"></i></span>
                    <span>Job<span class="accent">Portal</span></span>
                </a>
                <a href="index.php" class="btn btn-soft-navy btn-sm ms-auto">
                    <i class="bi bi-arrow-left me-1"></i>Home
                </a>
            </div>

            <h3 class="fw-bold mb-1">Create Your Account</h3>
            <p class="text-muted small mb-4">Choose your account type and complete your profile</p>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 py-2 small">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span><?= e($error) ?></span>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show small">
                    <i class="bi bi-check-circle-fill me-1"></i> <?= e($success) ?>
                    <a href="login.php" class="alert-link ms-1">Sign In Now &rarr;</a>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <!-- Account Type Selector -->
                <div class="row g-2 mb-4">
                    <div class="col-6">
                        <input type="radio" class="btn-check" name="role" id="roleStudent" value="student" <?= $selected_role === 'student' ? 'checked' : '' ?>>
                        <label id="roleCardStudent" class="role-selector-card w-100 <?= $selected_role === 'student' ? 'active' : '' ?>" for="roleStudent" onclick="toggleRegisterRole('student')">
                            <span class="role-icon"><i class="bi bi-mortarboard-fill"></i></span>
                            <div class="lh-sm">
                                <div class="fw-bold small text-dark">Student</div>
                                <small class="text-muted" style="font-size: 0.74rem;">Find jobs</small>
                            </div>
                        </label>
                    </div>
                    <div class="col-6">
                        <input type="radio" class="btn-check" name="role" id="roleCompany" value="company" <?= $selected_role === 'company' ? 'checked' : '' ?>>
                        <label id="roleCardCompany" class="role-selector-card w-100 <?= $selected_role === 'company' ? 'active' : '' ?>" for="roleCompany" onclick="toggleRegisterRole('company')">
                            <span class="role-icon"><i class="bi bi-buildings-fill"></i></span>
                            <div class="lh-sm">
                                <div class="fw-bold small text-dark">Company</div>
                                <small class="text-muted" style="font-size: 0.74rem;">Hire talent</small>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Common Account Fields -->
                <div class="mb-3">
                    <label class="form-label">Email Address <span class="text-danger">*</span></label>
                    <div class="input-icon-group">
                        <i class="bi bi-envelope input-icon"></i>
                        <input type="email" class="form-control" name="email" value="<?= e($old['email'] ?? '') ?>" required placeholder="you@example.com">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Password <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="bi bi-lock input-icon"></i>
                            <input type="password" id="regPassword" class="form-control pe-5" name="password" required minlength="6" placeholder="Min 6 characters">
                            <button type="button" class="password-toggle" data-toggle-password="regPassword" aria-label="Toggle password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="bi bi-shield-lock input-icon"></i>
                            <input type="password" id="regConfirmPassword" class="form-control pe-5" name="confirm_password" required minlength="6" placeholder="Re-enter password">
                            <button type="button" class="password-toggle" data-toggle-password="regConfirmPassword" aria-label="Toggle confirm password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Phone (10 digits) <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="bi bi-telephone input-icon"></i>
                            <input type="tel" class="form-control" name="phone" value="<?= e($old['phone'] ?? '') ?>" required pattern="\d{10}" placeholder="9876543210">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">City <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="bi bi-geo-alt input-icon"></i>
                            <input type="text" class="form-control" name="city" value="<?= e($old['city'] ?? '') ?>" required placeholder="e.g., Delhi">
                        </div>
                    </div>
                </div>

                <!-- Student Fields -->
                <div id="studentFields" class="<?= $selected_role === 'student' ? '' : 'hidden' ?>">
                    <hr class="my-3">
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <div class="input-icon-group">
                            <i class="bi bi-person input-icon"></i>
                            <input type="text" class="form-control" name="full_name" value="<?= e($old['full_name'] ?? '') ?>" placeholder="Your Full Name">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Field of Interest <span class="text-danger">*</span></label>
                            <select class="form-select" name="field_of_interest">
                                <option value="">Select Field</option>
                                <?php
                                $student_fields = ['IT' => 'IT / Software', 'Marketing' => 'Marketing', 'Finance' => 'Finance', 'HR' => 'HR', 'Design' => 'Design', 'Sales' => 'Sales'];
                                foreach ($student_fields as $val => $label):
                                ?>
                                    <option value="<?= e($val) ?>" <?= (($old['field_of_interest'] ?? '') === $val) ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Education (Optional)</label>
                            <input type="text" class="form-control" name="education" value="<?= e($old['education'] ?? '') ?>" placeholder="e.g., MCA / B.Tech">
                        </div>
                    </div>
                </div>

                <!-- Company Fields -->
                <div id="companyFields" class="<?= $selected_role === 'company' ? '' : 'hidden' ?>">
                    <hr class="my-3">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <div class="input-icon-group">
                                <i class="bi bi-building input-icon"></i>
                                <input type="text" class="form-control" name="company_name" value="<?= e($old['company_name'] ?? '') ?>" placeholder="Company Name">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Person <span class="text-danger">*</span></label>
                            <div class="input-icon-group">
                                <i class="bi bi-person-badge input-icon"></i>
                                <input type="text" class="form-control" name="contact_person" value="<?= e($old['contact_person'] ?? '') ?>" placeholder="HR / Manager Name">
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Industry <span class="text-danger">*</span></label>
                            <select class="form-select" name="industry">
                                <option value="">Select Industry</option>
                                <?php
                                $industries = ['IT' => 'IT / Technology', 'Healthcare' => 'Healthcare', 'Education' => 'Education', 'Retail' => 'Retail', 'Manufacturing' => 'Manufacturing', 'Other' => 'Other'];
                                foreach ($industries as $val => $label):
                                ?>
                                    <option value="<?= e($val) ?>" <?= (($old['industry'] ?? '') === $val) ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Website (Optional)</label>
                            <div class="input-icon-group">
                                <i class="bi bi-globe input-icon"></i>
                                <input type="url" class="form-control" name="website" value="<?= e($old['website'] ?? '') ?>" placeholder="https://example.com">
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" name="register" class="btn btn-teal w-100 py-2.5 mt-2 mb-3">
                    Create Account <i class="bi bi-arrow-right ms-1"></i>
                </button>
            </form>

            <div class="text-center pt-3 border-top">
                <p class="text-muted small mb-0">
                    Already have an account?
                    <a href="login.php" class="fw-semibold text-decoration-none" style="color: var(--navy-800);">Sign in here</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
>>>>>>> b37b444 (First Commit)
