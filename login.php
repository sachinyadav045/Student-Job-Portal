<<<<<<< HEAD
<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'includes/db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    echo "Form submitted!<br>"; // Debug line
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    echo "Email: " . htmlspecialchars($email) . "<br>"; // Debug
    
    if (!empty($email) && !empty($password)) {
        try {
            $stmt = $pdo->prepare("SELECT id, password, role FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                echo "User found!<br>"; // Debug
                if (password_verify($password, $user['password'])) {
                    echo "Password correct! Redirecting...<br>"; // Debug
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    
                    $redirect = ($user['role'] == 'student') ? 'student/dashboard.php' : 'company/dashboard.php';
                    header("Location: $redirect");
                    exit();
                } else {
                    $error = "❌ Wrong password!";
                }
            } else {
                $error = "❌ User not found!";
            }
        } catch (PDOException $e) {
            $error = "❌ Error: " . $e->getMessage();
        }
    } else {
        $error = "❌ Please fill all fields!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Student Job Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            border-radius: 16px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            padding: 2.5rem;
            max-width: 420px;
            width: 100%;
        }
        .btn-primary {
            background: linear-gradient(90deg, #2563eb, #7c3aed);
            border: none;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="glass-card">
        <h3 class="text-center mb-4 fw-bold">Login</h3>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-3">
                <label class="form-label">Email</label>
                <input type="email" class="form-control" name="email" required>
            </div>
            <div class="mb-4">
                <label class="form-label">Password</label>
                <input type="password" class="form-control" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Login</button>
        </form>

        <p class="text-center mt-3 mb-0">
            <a href="register.php">Create Account</a>
        </p>
    </div>
</body>
</html>
=======
<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Redirect already authenticated users
if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        $dest = 'admin/evaluate_projects.php';
    } elseif ($_SESSION['role'] === 'company') {
        $dest = 'company/dashboard.php';
    } else {
        $dest = 'student/dashboard.php';
    }
    header("Location: $dest");
    exit();
}

$error = '';
$email_value = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $email_value = $email;

    if (!empty($email) && !empty($password)) {
        try {
            $stmt = $pdo->prepare("SELECT id, password, role FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                if (password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];

                    if ($user['role'] === 'admin') {
                        $redirect = 'admin/evaluate_projects.php';
                    } elseif ($user['role'] === 'company') {
                        $redirect = 'company/dashboard.php';
                    } else {
                        $redirect = 'student/dashboard.php';
                    }
                    header("Location: $redirect");
                    exit();
                } else {
                    $error = "Invalid password. Please double-check and try again.";
                }
            } else {
                $error = "No account found with that email address.";
            }
        } catch (PDOException $e) {
            $error = "Unable to sign in right now. Please try again.";
        }
    } else {
        $error = "Please enter both email and password.";
    }
}

$page_title = 'Sign In | JobPortal';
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

            <h2 class="text-white fw-bold display-6 mb-3">Welcome back to your career hub.</h2>
            <p class="mb-5" style="color: #CBD5E1; max-width: 400px;">
                Sign in to access your personalized student or recruiter dashboard, manage applications, and stay updated in real time.
            </p>

            <div class="auth-feature-item">
                <div class="auth-feature-icon"><i class="bi bi-mortarboard-fill"></i></div>
                <div>
                    <h6 class="text-white fw-semibold mb-1">For Students</h6>
                    <p class="small mb-0" style="color: #94A3B8;">Apply to active openings, update skills, and monitor interview progress.</p>
                </div>
            </div>

            <div class="auth-feature-item">
                <div class="auth-feature-icon"><i class="bi bi-buildings-fill"></i></div>
                <div>
                    <h6 class="text-white fw-semibold mb-1">For Companies</h6>
                    <p class="small mb-0" style="color: #94A3B8;">Post roles, browse qualified students, and shortlist candidates effortlessly.</p>
                </div>
            </div>
        </div>

        <div class="position-relative z-1 small" style="color: #94A3B8;">
            &copy; <?= date('Y') ?> JobPortal &middot; Secure Role-Based Access
        </div>
    </div>

    <!-- Right Form Panel -->
    <div class="auth-form-panel">
        <div class="auth-form-card fade-up">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <a href="index.php" class="brand-logo d-lg-none">
                    <span class="brand-logo-icon"><i class="bi bi-briefcase-fill"></i></span>
                    <span>Job<span class="accent">Portal</span></span>
                </a>
                <a href="index.php" class="btn btn-soft-navy btn-sm ms-auto">
                    <i class="bi bi-arrow-left me-1"></i>Home
                </a>
            </div>

            <h3 class="fw-bold mb-1">Sign In</h3>
            <p class="text-muted small mb-4">Enter your credentials to access your account</p>

            <?php if ($error): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 py-2 small" role="alert">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <div class="mb-3">
                    <label for="loginEmail" class="form-label">Email Address</label>
                    <div class="input-icon-group">
                        <i class="bi bi-envelope input-icon"></i>
                        <input type="email" id="loginEmail" name="email" class="form-control" placeholder="you@example.com" value="<?= e($email_value) ?>" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="loginPassword" class="form-label">Password</label>
                    <div class="input-icon-group">
                        <i class="bi bi-lock input-icon"></i>
                        <input type="password" id="loginPassword" name="password" class="form-control pe-5" placeholder="Enter your password" required>
                        <button type="button" class="password-toggle" data-toggle-password="loginPassword" aria-label="Toggle password visibility">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-navy w-100 py-2.5 mb-3">
                    Sign In <i class="bi bi-box-arrow-in-right ms-1"></i>
                </button>
            </form>

            <div class="text-center pt-3 border-top">
                <p class="text-muted small mb-0">
                    Don't have an account yet?
                    <a href="register.php" class="fw-semibold text-decoration-none" style="color: var(--teal-600);">Create Account</a>
                </p>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
>>>>>>> b37b444 (First Commit)
