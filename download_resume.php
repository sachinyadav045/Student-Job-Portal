<?php
session_start();
require_once __DIR__ . '/includes/db.php';

// 1. Authentication Check: Must be logged in
if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$role = (string)$_SESSION['role'];

if (!in_array($role, ['student', 'company', 'admin'], true)) {
    http_response_code(403);
    die("Access denied.");
}

$resume_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$student_id_param = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$action = (($_GET['action'] ?? 'download') === 'preview') ? 'preview' : 'download';

$resume = null;

if ($resume_id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM student_resumes WHERE id = ? LIMIT 1");
    $stmt->execute([$resume_id]);
    $resume = $stmt->fetch();
} elseif ($student_id_param > 0) {
    // Fallback used by Browse Students / Company Dashboard when fetching primary/latest resume
    $stmt = $pdo->prepare("SELECT * FROM student_resumes WHERE student_id = ? ORDER BY is_primary DESC, uploaded_at DESC LIMIT 1");
    $stmt->execute([$student_id_param]);
    $resume = $stmt->fetch();
}

if (!$resume) {
    http_response_code(404);
    die("Resume not found. The student has not uploaded a resume yet.");
}

// 2. Ownership / Role Authorization Check
if ($role === 'student') {
    $stmtOwn = $pdo->prepare("SELECT id FROM students WHERE user_id = ? LIMIT 1");
    $stmtOwn->execute([$user_id]);
    $own_student_id = (int)$stmtOwn->fetchColumn();

    if ($own_student_id <= 0 || $own_student_id !== (int)$resume['student_id']) {
        http_response_code(403);
        die("Access denied. You can only view or download your own resume.");
    }
}

// 3. Safe File Resolution (Prevent directory traversal)
$storedName = basename((string)($resume['file_name'] ?? $resume['resume_file'] ?? ''));
if ($storedName === '') {
    http_response_code(404);
    die("Resume file reference is missing.");
}

$fullPath = __DIR__ . '/uploads/resumes/' . $storedName;
if (!is_file($fullPath)) {
    http_response_code(404);
    die("Resume file does not exist on the server.");
}

$downloadName = basename((string)($resume['original_name'] ?: $storedName));
$downloadName = preg_replace('/[^\w.\- ()]/', '_', $downloadName);
$ext = strtolower(pathinfo($storedName, PATHINFO_EXTENSION));

$mimeMap = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];
$contentType = $mimeMap[$ext] ?? 'application/octet-stream';

// Only allow inline browser preview for PDFs
$disposition = ($action === 'preview' && $ext === 'pdf') ? 'inline' : 'attachment';

// Clear any accidental output buffers before streaming binary file
if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Description: File Transfer');
header('Content-Type: ' . $contentType);
header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=0, must-revalidate');

readfile($fullPath);
exit();