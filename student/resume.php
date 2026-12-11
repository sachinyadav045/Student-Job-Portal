<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// 1. Security Check: Allow only logged-in students
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$stmt = $pdo->prepare("SELECT s.*, u.email FROM students s JOIN users u ON s.user_id = u.id WHERE s.user_id = ?");
$stmt->execute([$user_id]);
$student = $stmt->fetch();
if (!$student) {
    header("Location: ../login.php");
    exit();
}
$student_id = (int)$student['id'];

/**
 * Helper: Keep students.resume_path synced with the student's primary resume
 */
function syncStudentPrimaryResumePath(PDO $pdo, int $student_id): void {
    $stmt = $pdo->prepare("SELECT file_path FROM student_resumes WHERE student_id = ? ORDER BY is_primary DESC, uploaded_at DESC LIMIT 1");
    $stmt->execute([$student_id]);
    $path = $stmt->fetchColumn();
    $pdo->prepare("UPDATE students SET resume_path = ? WHERE id = ?")->execute([$path ?: null, $student_id]);
}

$success = '';
$error = '';

// 2. Handle Upload, Set Primary & Delete Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        $error = "Invalid security token. Please refresh the page and try again.";
    } else {
        $action = $_POST['action'] ?? '';

        // ACTION A: Upload New Resume
        if ($action === 'upload_resume') {
            $set_primary = isset($_POST['set_primary']) ? 1 : 0;

            $allowedExts = ['pdf', 'doc', 'docx'];
            $allowedMimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/octet-stream'
            ];

            $upload = handleSecureUpload(
                $_FILES['resume_file'] ?? [],
                __DIR__ . '/../uploads/resumes',
                $allowedExts,
                $allowedMimes,
                5 * 1024 * 1024 // 5 MB max
            );

            if (!$upload['ok']) {
                $error = $upload['error'];
            } else {
                try {
                    // Check if student already has any resume
                    $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM student_resumes WHERE student_id = ?");
                    $stmtCount->execute([$student_id]);
                    $existingCount = (int)$stmtCount->fetchColumn();

                    if ($existingCount === 0) {
                        $set_primary = 1;
                    }

                    $pdo->beginTransaction();

                    if ($set_primary === 1) {
                        $pdo->prepare("UPDATE student_resumes SET is_primary = 0 WHERE student_id = ?")->execute([$student_id]);
                    }

                    $relPath = 'uploads/resumes/' . $upload['file_name'];
                    $stmtIns = $pdo->prepare("
                        INSERT INTO student_resumes
                            (student_id, original_name, file_name, file_path, resume_file, is_primary, file_size, mime_type)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmtIns->execute([
                        $student_id,
                        $upload['original_name'],
                        $upload['file_name'],
                        $relPath,
                        $upload['file_name'],
                        $set_primary,
                        $upload['file_size'],
                        $upload['mime_type']
                    ]);

                    syncStudentPrimaryResumePath($pdo, $student_id);
                    $pdo->commit();
                    $success = "Resume \"{$upload['original_name']}\" uploaded successfully! Employers can now view and download it.";
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $diskFile = __DIR__ . '/../uploads/resumes/' . basename($upload['file_name']);
                    if (is_file($diskFile)) @unlink($diskFile);
                    $error = "Database error while saving resume record. Please try again.";
                }
            }
        }

        // ACTION B: Set Primary Resume
        elseif ($action === 'make_primary') {
            $res_id = (int)($_POST['resume_id'] ?? 0);
            $stmtChk = $pdo->prepare("SELECT id FROM student_resumes WHERE id = ? AND student_id = ?");
            $stmtChk->execute([$res_id, $student_id]);
            if ($stmtChk->fetch()) {
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE student_resumes SET is_primary = 0 WHERE student_id = ?")->execute([$student_id]);
                $pdo->prepare("UPDATE student_resumes SET is_primary = 1 WHERE id = ? AND student_id = ?")->execute([$res_id, $student_id]);
                syncStudentPrimaryResumePath($pdo, $student_id);
                $pdo->commit();
                $success = "Primary resume updated.";
            } else {
                $error = "Selected resume was not found.";
            }
        }

        // ACTION C: Delete Resume
        elseif ($action === 'delete_resume') {
            $res_id = (int)($_POST['resume_id'] ?? 0);
            $stmtChk = $pdo->prepare("SELECT id, file_name, is_primary FROM student_resumes WHERE id = ? AND student_id = ?");
            $stmtChk->execute([$res_id, $student_id]);
            $row = $stmtChk->fetch();

            if ($row) {
                $pdo->beginTransaction();
                $pdo->prepare("DELETE FROM student_resumes WHERE id = ? AND student_id = ?")->execute([$res_id, $student_id]);

                // If deleted resume was primary, promote the newest remaining resume
                if ((int)$row['is_primary'] === 1) {
                    $stmtNext = $pdo->prepare("SELECT id FROM student_resumes WHERE student_id = ? ORDER BY uploaded_at DESC LIMIT 1");
                    $stmtNext->execute([$student_id]);
                    $nextId = (int)$stmtNext->fetchColumn();
                    if ($nextId > 0) {
                        $pdo->prepare("UPDATE student_resumes SET is_primary = 1 WHERE id = ?")->execute([$nextId]);
                    }
                }

                syncStudentPrimaryResumePath($pdo, $student_id);
                $pdo->commit();

                $diskFile = __DIR__ . '/../uploads/resumes/' . basename((string)$row['file_name']);
                if (is_file($diskFile)) {
                    @unlink($diskFile);
                }
                $success = "Resume deleted successfully.";
            } else {
                $error = "Resume record not found.";
            }
        }
    }
}

// Fetch all uploaded resumes for this student
$stmtList = $pdo->prepare("SELECT * FROM student_resumes WHERE student_id = ? ORDER BY is_primary DESC, uploaded_at DESC");
$stmtList->execute([$student_id]);
$resumes = $stmtList->fetchAll();

$page_title = 'My Resume | Student Portal';
$page_heading = 'My Resume';
include '../includes/student_header.php';
?>

<?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show small">
        <i class="bi bi-check-circle-fill me-1"></i> <?= e($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show small">
        <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Left Column: Upload Resume Form -->
    <div class="col-lg-5">
        <div class="portal-card p-4 h-100">
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="kpi-icon-box kpi-teal" style="width: 40px; height: 40px; font-size: 1.1rem;">
                    <i class="bi bi-file-earmark-arrow-up"></i>
                </span>
                <div>
                    <h5 class="fw-bold mb-0">Upload Resume</h5>
                    <small class="text-muted">PDF, DOC, or DOCX (Max 5 MB)</small>
                </div>
            </div>

            <hr class="my-3">

            <form method="POST" action="resume.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="upload_resume">

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Choose Resume File *</label>
                    <input type="file" name="resume_file" class="form-control" accept=".pdf,.doc,.docx" required>
                    <small class="text-muted">PDF format is recommended so recruiters can preview it directly in their browser.</small>
                </div>

                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="set_primary" id="setPrimaryCheck" checked>
                    <label class="form-check-label small" for="setPrimaryCheck">
                        Set as my Primary Resume (visible on profile &amp; default for job applications)
                    </label>
                </div>

                <button type="submit" class="btn btn-teal w-100">
                    <i class="bi bi-cloud-upload me-1"></i>Upload Resume
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Uploaded Resumes List -->
    <div class="col-lg-7">
        <div class="portal-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0">Uploaded Resumes</h5>
                    <small class="text-muted">Total Files: <?= count($resumes) ?></small>
                </div>
            </div>

            <?php if (count($resumes) > 0): ?>
                <div class="d-grid gap-3">
                    <?php foreach ($resumes as $res):
                        $isPrimary = ((int)$res['is_primary'] === 1);
                        $ext = strtolower(pathinfo((string)$res['original_name'], PATHINFO_EXTENSION));
                        $isPdf = ($ext === 'pdf');
                    ?>
                        <div class="p-3 rounded-3 border <?= $isPrimary ? 'border-teal bg-light' : 'bg-white' ?>">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <div class="kpi-icon-box <?= $isPdf ? 'kpi-navy' : 'kpi-indigo' ?>" style="width: 42px; height: 42px;">
                                        <i class="bi <?= $isPdf ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-word-fill' ?>"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark text-truncate">
                                            <?= e($res['original_name']) ?>
                                            <?php if ($isPrimary): ?>
                                                <span class="badge bg-success-subtle text-success ms-1">Primary</span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted">
                                            <?= formatFileSize((int)$res['file_size']) ?> &middot; Uploaded <?= date('d M Y, h:i A', strtotime($res['uploaded_at'])) ?>
                                        </small>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap gap-1">
                                    <?php if ($isPdf): ?>
                                        <a href="../download_resume.php?id=<?= (int)$res['id'] ?>&action=preview" target="_blank" class="btn btn-soft-teal btn-sm" title="Preview PDF">
                                            <i class="bi bi-eye me-1"></i>Preview
                                        </a>
                                    <?php endif; ?>

                                    <a href="../download_resume.php?id=<?= (int)$res['id'] ?>&action=download" class="btn btn-soft-navy btn-sm" title="Download">
                                        <i class="bi bi-download"></i>
                                    </a>

                                    <?php if (!$isPrimary): ?>
                                        <form method="POST" action="resume.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="make_primary">
                                            <input type="hidden" name="resume_id" value="<?= (int)$res['id'] ?>">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm">Set Primary</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" action="resume.php" class="d-inline" onsubmit="return confirm('Delete this resume permanently?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="delete_resume">
                                        <input type="hidden" name="resume_id" value="<?= (int)$res['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-file-earmark-pdf fs-1 d-block mb-2 text-teal"></i>
                    <h6 class="fw-bold text-dark">No resume uploaded yet</h6>
                    <p class="small mb-0">Upload your PDF or DOCX resume on the left so employers can view it when you apply.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>