<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'company') {
    header("Location: ../login.php");
    exit();
}

$stmt_com = $pdo->prepare("SELECT id, company_name FROM companies WHERE user_id = ?");
$stmt_com->execute([$_SESSION['user_id']]);
$company_row = $stmt_com->fetch();
if (!$company_row) {
    header("Location: ../login.php");
    exit();
}

$success_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shortlist_id'])) {
    $target_student_user_id = (int)$_POST['shortlist_id'];
    $msg = "Congratulations! The company <b>" . e($company_row['company_name']) . "</b> has shortlisted your profile.";
    $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, 'Shortlisted', ?)")->execute([$target_student_user_id, $msg]);
    $success_msg = "Shortlist notification sent successfully!";
}

$search = trim($_GET['search'] ?? '');
$filter_city = trim($_GET['city'] ?? '');
$filter_field = trim($_GET['field'] ?? '');

$sql = "SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= " AND (s.full_name LIKE ? OR s.field_of_interest LIKE ? OR s.education LIKE ? OR s.technical_skills LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($filter_city !== '') {
    $sql .= " AND s.city = ?";
    $params[] = $filter_city;
}
if ($filter_field !== '') {
    $sql .= " AND s.field_of_interest = ?";
    $params[] = $filter_field;
}

$sql .= " ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$cities = $pdo->query("SELECT DISTINCT city FROM students WHERE city != '' ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$fields = $pdo->query("SELECT DISTINCT field_of_interest FROM students WHERE field_of_interest != '' ORDER BY field_of_interest")->fetchAll(PDO::FETCH_COLUMN);
$has_filters = ($search !== '' || $filter_city !== '' || $filter_field !== '');

$page_title = 'Browse Students | Company Portal';
$page_heading = 'Browse Students';
include '../includes/company_header.php';
?>

<?php if ($success_msg): ?>
    <div class="alert alert-success alert-dismissible fade show small">
        <i class="bi bi-check-circle-fill me-1"></i> <?= e($success_msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="portal-card p-4 mb-4">
    <form method="GET" action="" class="row g-3 align-items-end">
        <div class="col-lg-4">
            <label class="form-label">Search Candidates</label>
            <div class="input-icon-group">
                <i class="bi bi-search input-icon"></i>
                <input type="text" name="search" class="form-control" placeholder="Name, skills, degree, field..." value="<?= e($search) ?>">
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <label class="form-label">City</label>
            <select name="city" class="form-select searchable-select">
                <option value="">All Cities</option>
                <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c) ?>" <?= ($filter_city === $c) ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 col-lg-3">
            <label class="form-label">Field of Interest</label>
            <select name="field" class="form-select searchable-select">
                <option value="">All Fields</option>
                <?php foreach ($fields as $f): ?>
                    <option value="<?= e($f) ?>" <?= ($filter_field === $f) ? 'selected' : '' ?>><?= e($f) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 d-flex gap-2">
            <button type="submit" class="btn btn-teal flex-grow-1">Search</button>
            <?php if ($has_filters): ?>
                <a href="browse_students.php" class="btn btn-soft-navy" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">
        Showing <strong class="text-dark"><?= count($students) ?></strong> student profile<?= count($students) === 1 ? '' : 's' ?>
    </p>
</div>

<?php if (count($students) > 0): ?>
    <div class="row g-4">
        <?php foreach ($students as $stu):
            $stmt_sk = $pdo->prepare("SELECT sk.skill_name FROM student_skills ss JOIN skills sk ON ss.skill_id = sk.id WHERE ss.student_id = ?");
            $stmt_sk->execute([$stu['id']]);
            $skills = $stmt_sk->fetchAll(PDO::FETCH_COLUMN);
            if (empty($skills) && !empty($stu['technical_skills'])) {
                $skills = array_filter(array_map('trim', explode(',', $stu['technical_skills'])));
            }
            $has_res = !empty($stu['resume_path']);
            if (!$has_res) {
                $stmt_r = $pdo->prepare("SELECT COUNT(*) FROM student_resumes WHERE student_id = ?");
                $stmt_r->execute([$stu['id']]);
                $has_res = ((int)$stmt_r->fetchColumn() > 0);
            }
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="portal-card card-hover p-4 h-100 d-flex flex-column">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?= renderStudentAvatar($stu['profile_image'] ?? '', $stu['full_name'], '../') ?>
                    <div class="min-w-0">
                        <h6 class="fw-bold mb-0 text-dark text-truncate"><?= e($stu['full_name']) ?></h6>
                        <small class="text-muted d-block text-truncate">
                            <?= e($stu['field_of_interest']) ?> &middot; <?= e($stu['city']) ?>
                        </small>
                    </div>
                </div>

                <div class="small text-secondary d-grid gap-1 mb-3">
                    <div class="text-truncate"><i class="bi bi-envelope text-teal me-2"></i><?= e($stu['email']) ?></div>
                    <div><i class="bi bi-mortarboard text-teal me-2"></i><?= e($stu['education'] ?: 'Qualification not set') ?><?= !empty($stu['college']) ? ' &middot; ' . e($stu['college']) : '' ?></div>
                    <div><i class="bi bi-briefcase text-teal me-2"></i><?= e($stu['work_experience'] ?: 'Fresher') ?></div>
                </div>

                <div class="mb-3 flex-grow-1">
                    <div class="small fw-semibold text-muted mb-2">Skills</div>
                    <?php if (count($skills) > 0): ?>
                        <div class="d-flex flex-wrap gap-1">
                            <?php foreach (array_slice($skills, 0, 5) as $sk): ?>
                                <span class="skill-pill skill-pill-teal"><?= e($sk) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <span class="text-muted fst-italic small">No skills added yet</span>
                    <?php endif; ?>
                </div>

                <div class="mt-auto pt-3 border-top d-grid gap-2">
                    <div class="d-flex gap-2">
                        <a href="student_profile.php?id=<?= (int)$stu['user_id'] ?>" class="btn btn-soft-navy btn-sm flex-grow-1">
                            <i class="bi bi-person-lines-fill me-1"></i>Full Profile
                        </a>
                        <?php if ($has_res): ?>
                            <a href="../download_resume.php?student_id=<?= (int)$stu['id'] ?>&action=download" class="btn btn-soft-teal btn-sm" title="Download Resume">
                                <i class="bi bi-file-earmark-arrow-down"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <form method="POST" onsubmit="return confirm('Send shortlist notification to this student?');">
                        <input type="hidden" name="shortlist_id" value="<?= (int)$stu['user_id'] ?>">
                        <button type="submit" class="btn btn-teal btn-sm w-100">
                            <i class="bi bi-star-fill me-1"></i>Shortlist Student
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="portal-card p-5 text-center">
        <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-people"></i></div>
        <h5 class="fw-bold">No students found</h5>
        <p class="text-muted small mb-3">Try adjusting your search or filter criteria.</p>
        <a href="browse_students.php" class="btn btn-outline-navy">Clear Filters</a>
    </div>
<?php endif; ?>

<?php include '../includes/footer.php'; ?>
