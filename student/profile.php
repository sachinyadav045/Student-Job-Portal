<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$stmt = $pdo->prepare("SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) {
    header("Location: ../login.php");
    exit();
}
$student_id = (int)$student['id'];

$success = '';
$error = '';

$skills_options = [];
try {
    $skills_options = $pdo->query("SELECT skill_name FROM skills ORDER BY skill_name ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $dob = !empty($_POST['dob']) ? $_POST['dob'] : null;
    $gender = trim($_POST['gender'] ?? '');
    $country = trim($_POST['country'] ?? 'India');
    $state = trim($_POST['state'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $education = trim($_POST['education'] ?? '');
    $college = trim($_POST['college'] ?? '');
    $passing_year = !empty($_POST['passing_year']) ? (int)$_POST['passing_year'] : null;
    $field = trim($_POST['field'] ?? '');

    $tech_selected = $_POST['technical_skills_select'] ?? [];
    $tech_extra = trim($_POST['technical_skills_extra'] ?? '');
    $technical_skills = trim(implode(', ', array_filter(array_unique(array_merge(
        is_array($tech_selected) ? $tech_selected : [],
        array_map('trim', explode(',', $tech_extra))
    )))));

    $soft_skills = trim($_POST['soft_skills'] ?? '');
    $work_experience = trim($_POST['work_experience'] ?? '');
    $career_objective = trim($_POST['career_objective'] ?? '');
    $linkedin_url = trim($_POST['linkedin_url'] ?? '');
    $github_url = trim($_POST['github_url'] ?? '');
    $portfolio_url = trim($_POST['portfolio_url'] ?? '');

    if (empty($full_name) || empty($phone) || empty($city) || empty($field)) {
        $error = "Full Name, Mobile Number, City, and Field of Interest are required!";
    } else {
        $profile_image = $student['profile_image'] ?: 'default.png';

        if (!empty($_FILES['profile_image']['name'])) {
            $up = handleSecureUpload(
                $_FILES['profile_image'],
                __DIR__ . '/../uploads/profiles',
                ['jpg', 'jpeg', 'png', 'webp'],
                ['image/jpeg', 'image/png', 'image/webp'],
                2 * 1024 * 1024
            );
            if (!$up['ok']) {
                $error = "Profile Photo: " . $up['error'];
            } else {
                if ($profile_image !== 'default.png') {
                    $oldImg = __DIR__ . '/../uploads/profiles/' . basename($profile_image);
                    if (is_file($oldImg)) @unlink($oldImg);
                }
                $profile_image = $up['file_name'];
            }
        }

        if ($error === '') {
            try {
                $update = $pdo->prepare("
                    UPDATE students SET
                        full_name=?, phone=?, dob=?, gender=?, country=?, state=?, city=?, address=?,
                        field_of_interest=?, education=?, college=?, passing_year=?,
                        technical_skills=?, soft_skills=?, work_experience=?, career_objective=?,
                        linkedin_url=?, github_url=?, portfolio_url=?, profile_image=?
                    WHERE user_id=?
                ");
                $update->execute([
                    $full_name, $phone, $dob, $gender, $country, $state, $city, $address,
                    $field, $education, $college, $passing_year,
                    $technical_skills, $soft_skills, $work_experience, $career_objective,
                    $linkedin_url, $github_url, $portfolio_url, $profile_image, $_SESSION['user_id']
                ]);

                // Sync technical skills into student_skills table too
                if ($technical_skills !== '') {
                    foreach (array_filter(array_map('trim', explode(',', $technical_skills))) as $skName) {
                        $chk = $pdo->prepare("SELECT id FROM skills WHERE LOWER(skill_name) = LOWER(?)");
                        $chk->execute([$skName]);
                        $skId = $chk->fetchColumn();
                        if (!$skId) {
                            $ins = $pdo->prepare("INSERT INTO skills (skill_name) VALUES (?)");
                            $ins->execute([ucwords($skName)]);
                            $skId = $pdo->lastInsertId();
                        }
                        $pdo->prepare("INSERT IGNORE INTO student_skills (student_id, skill_id) VALUES (?, ?)")->execute([$student_id, $skId]);
                    }
                }

                $success = "Profile updated successfully!";
                $stmt->execute([$_SESSION['user_id']]);
                $student = $stmt->fetch();
            } catch (PDOException $e) {
                $error = "Failed to update profile. Please verify phone number uniqueness and try again.";
            }
        }
    }
}

$stmt_sk_count = $pdo->prepare("SELECT COUNT(*) FROM student_skills WHERE student_id = ?");
$stmt_sk_count->execute([$student_id]);
$skills_count = (int)$stmt_sk_count->fetchColumn();

$stmt_res_count = $pdo->prepare("SELECT COUNT(*) FROM student_resumes WHERE student_id = ?");
$stmt_res_count->execute([$student_id]);
$has_resume = ((int)$stmt_res_count->fetchColumn() > 0) || !empty($student['resume_path']);

$completion = calculateStudentProfileCompletion($student, $skills_count, $has_resume);
$current_tech_arr = array_filter(array_map('trim', explode(',', (string)($student['technical_skills'] ?? ''))));

$page_title = 'My Profile | Student Portal';
$page_heading = 'My Profile';
include '../includes/student_header.php';
?>

<div class="row g-4">
    <!-- Left Summary Card -->
    <div class="col-lg-4">
        <div class="portal-card p-4 text-center mb-4">
            <div class="mx-auto mb-3" style="width: 84px; height: 84px;">
                <?= renderStudentAvatar($student['profile_image'] ?? '', $student['full_name'], '../', 'avatar-circle-lg w-100 h-100') ?>
            </div>
            <h5 class="fw-bold mb-1"><?= e($student['full_name']) ?></h5>
            <p class="text-muted small mb-3"><?= e($student['field_of_interest']) ?> &middot; <?= e($student['city']) ?></p>

            <div class="p-3 rounded-3 bg-light text-start mb-3">
                <div class="d-flex justify-content-between small fw-semibold mb-1">
                    <span>Profile Completion</span>
                    <span style="color: var(--teal-600);"><?= $completion['percentage'] ?>%</span>
                </div>
                <div class="progress mb-2" style="height: 8px; border-radius: 999px;">
                    <div class="progress-bar" style="width: <?= $completion['percentage'] ?>%; background: var(--teal-500);"></div>
                </div>
                <small class="text-muted d-block">
                    <?= $has_resume ? 'Resume uploaded' : 'Resume not uploaded yet' ?>
                </small>
            </div>

            <div class="text-start small text-secondary d-grid gap-2 mb-3">
                <div><i class="bi bi-envelope text-teal me-2"></i><?= e($student['email']) ?></div>
                <div><i class="bi bi-telephone text-teal me-2"></i><?= e($student['phone']) ?></div>
                <div><i class="bi bi-mortarboard text-teal me-2"></i><?= e($student['education'] ?: 'Qualification not set') ?></div>
                <?php if (!empty($student['college'])): ?>
                    <div><i class="bi bi-bank text-teal me-2"></i><?= e($student['college']) ?></div>
                <?php endif; ?>
            </div>

            <div class="d-grid gap-2">
                <a href="resume.php" class="btn btn-teal btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>Manage Resume</a>
                <a href="skills.php" class="btn btn-soft-navy btn-sm"><i class="bi bi-stars me-1"></i>Skill Tags (<?= $skills_count ?>)</a>
            </div>
        </div>
    </div>

    <!-- Right Complete Editable Form -->
    <div class="col-lg-8">
        <div class="portal-card p-4 p-lg-5">
            <h4 class="fw-bold mb-1">Complete Student Profile</h4>
            <p class="text-muted small mb-4">Keep your personal, academic, skills, and portfolio information updated.</p>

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
                <h6 class="fw-bold text-uppercase small text-muted mb-3">Personal Details</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" class="form-control" value="<?= e($student['full_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Mobile Number <span class="text-danger">*</span></label>
                        <input type="tel" name="phone" class="form-control" value="<?= e($student['phone']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date of Birth</label>
                        <input type="date" name="dob" class="form-control" value="<?= e($student['dob'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Gender</label>
                        <select name="gender" class="form-select">
                            <option value="">Select</option>
                            <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                                <option value="<?= $g ?>" <?= ($student['gender'] ?? '') === $g ? 'selected' : '' ?>><?= $g ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Update Profile Photo</label>
                        <input type="file" name="profile_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    </div>
                </div>

                <h6 class="fw-bold text-uppercase small text-muted mb-3">Location &amp; Address</h6>
                <div class="p-3 rounded-3 bg-light border mb-3" data-location-cascade>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small">Country</label>
                            <select name="country" class="form-select" data-country-select data-selected="<?= e($student['country'] ?: 'India') ?>">
                                <option value="<?= e($student['country'] ?: 'India') ?>"><?= e($student['country'] ?: 'India') ?></option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">State</label>
                            <select name="state" class="form-select" data-state-select data-selected="<?= e($student['state'] ?? '') ?>">
                                <option value="<?= e($student['state'] ?? '') ?>"><?= e($student['state'] ?: 'Select State') ?></option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">City <span class="text-danger">*</span></label>
                            <select name="city" class="form-select" data-city-select data-selected="<?= e($student['city'] ?? '') ?>" required>
                                <option value="<?= e($student['city'] ?? '') ?>"><?= e($student['city'] ?: 'Select City') ?></option>
                            </select>
                        </div>
                    </div>
                    <small data-location-status class="text-muted small mt-1 d-block"></small>
                </div>

                <div class="mb-4">
                    <label class="form-label">Complete Address</label>
                    <input type="text" name="address" class="form-control" value="<?= e($student['address'] ?? '') ?>" placeholder="House/Street, Locality, PIN Code">
                </div>

                <h6 class="fw-bold text-uppercase small text-muted mb-3">Education &amp; Career</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-5">
                        <label class="form-label">Highest Qualification</label>
                        <select name="education" class="form-select searchable-select" data-allow-create="true">
                            <option value="">Select Qualification</option>
                            <?php
                            $quals = ['MCA', 'BCA', 'B.Tech / B.E.', 'M.Tech', 'B.Sc (CS/IT)', 'M.Sc (CS/IT)', 'MBA', 'BBA', 'B.Com', 'Diploma'];
                            if (!empty($student['education']) && !in_array($student['education'], $quals, true)) {
                                array_unshift($quals, $student['education']);
                            }
                            foreach ($quals as $q):
                            ?>
                                <option value="<?= e($q) ?>" <?= ($student['education'] ?? '') === $q ? 'selected' : '' ?>><?= e($q) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5 position-relative">
                        <label class="form-label">College / University</label>
                        <input type="text" name="college" class="form-control" value="<?= e($student['college'] ?? '') ?>"
                               placeholder="Start typing university..." data-university-autocomplete data-list-target="stuProfUniList" autocomplete="off">
                        <div id="stuProfUniList" class="list-group autocomplete-dropdown d-none"></div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Passing Year</label>
                        <input type="number" name="passing_year" class="form-control" min="1995" max="2035" value="<?= e($student['passing_year'] ?? '') ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Field of Interest <span class="text-danger">*</span></label>
                        <select name="field" class="form-select searchable-select" required>
                            <option value="">Select Field</option>
                            <?php foreach (['IT' => 'IT / Software', 'Web Development' => 'Web Development', 'Data Science' => 'Data Science & AI', 'Marketing' => 'Marketing', 'Finance' => 'Finance', 'HR' => 'HR / Admin', 'Design' => 'Design', 'Sales' => 'Sales', 'Other' => 'Other'] as $val => $lbl): ?>
                                <option value="<?= e($val) ?>" <?= ($student['field_of_interest'] ?? '') === $val ? 'selected' : '' ?>><?= e($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Work Experience</label>
                        <select name="work_experience" class="form-select">
                            <?php foreach (['Fresher', 'Internship Experience', '0-1 Years', '1-3 Years', '3+ Years'] as $exp): ?>
                                <option value="<?= e($exp) ?>" <?= ($student['work_experience'] ?? 'Fresher') === $exp ? 'selected' : '' ?>><?= e($exp) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Technical Skills</label>
                        <select name="technical_skills_select[]" class="form-select searchable-select" multiple data-allow-create="true">
                            <?php
                            $all_sk = array_unique(array_merge($skills_options, $current_tech_arr));
                            foreach ($all_sk as $sk):
                            ?>
                                <option value="<?= e($sk) ?>" <?= in_array($sk, $current_tech_arr, true) ? 'selected' : '' ?>><?= e($sk) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Additional Technical &amp; Soft Skills</label>
                        <input type="text" name="technical_skills_extra" class="form-control mb-2" placeholder="Extra technical skills (comma-separated)">
                        <input type="text" name="soft_skills" class="form-control" value="<?= e($student['soft_skills'] ?? '') ?>" placeholder="Soft skills (e.g., Communication, Teamwork)">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Career Objective</label>
                        <textarea name="career_objective" class="form-control" rows="3" placeholder="Summarize your career goals and strengths..."><?= e($student['career_objective'] ?? '') ?></textarea>
                    </div>
                </div>

                <h6 class="fw-bold text-uppercase small text-muted mb-3">Links &amp; Portfolio</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label">LinkedIn Profile</label>
                        <input type="url" name="linkedin_url" class="form-control" value="<?= e($student['linkedin_url'] ?? '') ?>" placeholder="https://linkedin.com/in/...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">GitHub Profile</label>
                        <input type="url" name="github_url" class="form-control" value="<?= e($student['github_url'] ?? '') ?>" placeholder="https://github.com/...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Portfolio URL</label>
                        <input type="url" name="portfolio_url" class="form-control" value="<?= e($student['portfolio_url'] ?? '') ?>" placeholder="https://portfolio.com">
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="dashboard.php" class="btn btn-soft-navy">Cancel</a>
                    <button type="submit" class="btn btn-teal px-4">
                        <i class="bi bi-check2-circle me-1"></i>Save Complete Profile
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
