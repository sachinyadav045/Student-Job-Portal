<?php
/**
 * Shared Helper Functions for Student Job Portal
 */

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('formatWebsiteUrl')) {
    function formatWebsiteUrl(?string $url): string {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        return $url;
    }
}

if (!function_exists('getStatusBadge')) {
    function getStatusBadge(?string $status): string {
        $status = strtolower(trim((string)$status));
        $map = [
            'pending'     => ['class' => 'status-applied',     'icon' => 'bi-hourglass-split',   'label' => 'Applied (Pending)'],
            'applied'     => ['class' => 'status-applied',     'icon' => 'bi-send',              'label' => 'Applied (Pending)'],
            'shortlisted' => ['class' => 'status-shortlisted', 'icon' => 'bi-star-fill',         'label' => 'Shortlisted'],
            'interview'   => ['class' => 'status-interview',   'icon' => 'bi-calendar-event',    'label' => 'Interview'],
            'selected'    => ['class' => 'status-hired',       'icon' => 'bi-check-circle-fill', 'label' => 'Selected'],
            'hired'       => ['class' => 'status-hired',       'icon' => 'bi-check-circle-fill', 'label' => 'Selected'],
            'rejected'    => ['class' => 'status-rejected',    'icon' => 'bi-x-circle',          'label' => 'Rejected'],
            'no_response' => ['class' => 'status-closed',      'icon' => 'bi-clock-history',     'label' => 'No Response (7d SLA)'],
            'active'      => ['class' => 'status-active',      'icon' => 'bi-check-circle',      'label' => 'Active'],
            'closed'      => ['class' => 'status-closed',      'icon' => 'bi-lock',              'label' => 'Closed'],
        ];
        $cfg = $map[$status] ?? ['class' => 'status-closed', 'icon' => 'bi-dot', 'label' => ucfirst($status ?: 'Unknown')];
        return '<span class="status-badge ' . $cfg['class'] . '"><i class="bi ' . $cfg['icon'] . '"></i> ' . e($cfg['label']) . '</span>';
    }
}

if (!function_exists('getInitials')) {
    function getInitials(?string $name): string {
        $name = trim((string)$name);
        if ($name === '') {
            return 'JP';
        }
        $parts = preg_split('/\s+/', $name);
        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
        }
        return strtoupper(substr($name, 0, 2));
    }
}

if (!function_exists('renderCompanyLogo')) {
    function renderCompanyLogo(?string $logo, ?string $companyName, string $basePath = '', string $extraClass = ''): string {
        $logo = trim((string)$logo);
        $diskPath = __DIR__ . '/../uploads/logos/' . basename($logo);
        if ($logo !== '' && $logo !== 'default-logo.png' && is_file($diskPath)) {
            $src = $basePath . 'uploads/logos/' . rawurlencode(basename($logo));
            return '<img src="' . e($src) . '" alt="' . e($companyName) . ' logo" class="avatar-img ' . e($extraClass) . '">';
        }
        return '<div class="avatar-circle ' . e($extraClass) . '">' . e(getInitials($companyName)) . '</div>';
    }
}

if (!function_exists('renderStudentAvatar')) {
    function renderStudentAvatar(?string $photo, ?string $fullName, string $basePath = '', string $extraClass = ''): string {
        $photo = trim((string)$photo);
        $diskPath = __DIR__ . '/../uploads/profiles/' . basename($photo);
        if ($photo !== '' && $photo !== 'default.png' && is_file($diskPath)) {
            $src = $basePath . 'uploads/profiles/' . rawurlencode(basename($photo));
            return '<img src="' . e($src) . '" alt="' . e($fullName) . '" class="avatar-img ' . e($extraClass) . '">';
        }
        return '<div class="avatar-circle ' . e($extraClass) . '">' . e(getInitials($fullName)) . '</div>';
    }
}

if (!function_exists('handleSecureUpload')) {
    /**
     * Validate extension, real MIME type, and file size, then store with a unique filename.
     */
    function handleSecureUpload(array $file, string $targetDir, array $allowedExts, array $allowedMimes, int $maxBytes): array {
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'No file uploaded.', 'empty' => true];
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File upload failed (error code ' . (int)$file['error'] . ').'];
        }
        if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
            $mb = round($maxBytes / (1024 * 1024), 1);
            return ['ok' => false, 'error' => "File size must be less than {$mb} MB."];
        }

        $originalName = basename((string)($file['name'] ?? 'file'));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            return ['ok' => false, 'error' => 'Invalid file format. Allowed: ' . strtoupper(implode(', ', $allowedExts)) . '.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']) ?: '';
        if (!in_array($mime, $allowedMimes, true)) {
            return ['ok' => false, 'error' => 'File content MIME type (' . $mime . ') is not permitted.'];
        }

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $uniqueName = bin2hex(random_bytes(12)) . '_' . time() . '.' . $ext;
        $destPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $uniqueName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            return ['ok' => false, 'error' => 'Failed to store uploaded file on server.'];
        }

        return [
            'ok'            => true,
            'file_name'     => $uniqueName,
            'original_name' => $originalName,
            'mime_type'     => $mime,
            'file_size'     => (int)$file['size'],
            'ext'           => $ext,
        ];
    }
}

if (!function_exists('formatFileSize')) {
    function formatFileSize(int $bytes): string {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}

if (!function_exists('calculateStudentProfileCompletion')) {
    function calculateStudentProfileCompletion(array $student, int $skills_count = 0, bool $has_resume = false): array {
        $checks = [
            'Full Name'         => !empty(trim((string)($student['full_name'] ?? ''))),
            'Mobile Number'     => !empty(trim((string)($student['phone'] ?? ''))),
            'City & State'      => !empty(trim((string)($student['city'] ?? ''))),
            'Qualification'     => !empty(trim((string)($student['education'] ?? ''))),
            'College'           => !empty(trim((string)($student['college'] ?? ''))),
            'Field of Interest' => !empty(trim((string)($student['field_of_interest'] ?? ''))),
            'Skills'            => $skills_count > 0 || !empty(trim((string)($student['technical_skills'] ?? ''))),
            'Career Objective'  => !empty(trim((string)($student['career_objective'] ?? ''))),
            'Resume Uploaded'   => $has_resume || !empty(trim((string)($student['resume_path'] ?? ''))),
        ];

        $completed = 0;
        $missing = [];
        foreach ($checks as $label => $done) {
            if ($done) {
                $completed++;
            } else {
                $missing[] = $label;
            }
        }

        $percentage = (int) round(($completed / count($checks)) * 100);
        return [
            'percentage' => $percentage,
            'completed'  => $completed,
            'total'      => count($checks),
            'missing'    => $missing,
        ];
    }
}

if (!function_exists('getUnreadNotificationCount')) {
    function getUnreadNotificationCount(PDO $pdo, int $user_id): int {
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$user_id]);
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            return 0;
        }
    }
}

if (!function_exists('getJobCategoriesList')) {
    function getJobCategoriesList(PDO $pdo): array {
        try {
            $cats = $pdo->query("SELECT name FROM job_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($cats)) {
                return $cats;
            }
        } catch (PDOException $e) {}
        return ['IT / Software Development', 'Web Development', 'Digital Marketing', 'Finance & Accounting', 'Human Resources', 'UI/UX & Graphic Design', 'Sales & Business Development', 'Other'];
    }
}

if (!function_exists('assessStudentRoleSuitability')) {
    /**
     * Assess student skill verification and role suitability strictly from passed project evaluations and recorded evidence.
     */
    function assessStudentRoleSuitability(PDO $pdo, int $student_id, string $required_skills_csv = ''): array {
        $stmt = $pdo->prepare("
            SELECT pe.functionality_score, pe.code_quality_score, pe.problem_solving_score,
                   pe.total_score, pe.passed, pe.evidence_summary, pe.evaluated_at,
                   p.title AS project_title, p.difficulty, p.source_type, p.pass_score,
                   sk.skill_name
            FROM project_evaluations pe
            JOIN student_projects sp ON pe.student_project_id = sp.id
            JOIN projects p ON sp.project_id = p.id
            JOIN skills sk ON p.skill_id = sk.id
            WHERE sp.student_id = ?
              AND sp.status = 'passed'
              AND pe.passed = 1
            ORDER BY pe.evaluated_at DESC
        ");
        $stmt->execute([$student_id]);
        $evaluations = $stmt->fetchAll();

        $verifiedMap = [];
        foreach ($evaluations as $ev) {
            $key = strtolower(trim((string)$ev['skill_name']));
            if (!isset($verifiedMap[$key]) || (int)$ev['total_score'] > (int)$verifiedMap[$key]['total_score']) {
                $verifiedMap[$key] = $ev;
            }
        }

        $requiredSkills = [];
        if (trim($required_skills_csv) !== '') {
            $seen = [];
            foreach (explode(',', $required_skills_csv) as $rawSkill) {
                $clean = trim($rawSkill);
                $lower = strtolower($clean);
                if ($clean !== '' && !isset($seen[$lower])) {
                    $seen[$lower] = true;
                    $requiredSkills[] = $clean;
                }
            }
        }

        $matchedVerified = [];
        $missingVerification = [];
        foreach ($requiredSkills as $reqSkill) {
            $lower = strtolower($reqSkill);
            if (isset($verifiedMap[$lower])) {
                $matchedVerified[] = $verifiedMap[$lower];
            } else {
                $missingVerification[] = $reqSkill;
            }
        }

        $totalReq = count($requiredSkills);
        $matchedCount = count($matchedVerified);
        $totalVerifiedSkills = count($verifiedMap);

        if ($totalReq > 0) {
            if ($matchedCount === $totalReq) {
                $level = 'high';
                $label = 'Evidence-Backed Role Fit';
                $badgeClass = 'status-active';
                $summary = "All {$totalReq} required role skill(s) are backed by passed project evaluations with documented rubric scores and evidence.";
            } elseif ($matchedCount > 0) {
                $level = 'partial';
                $label = 'Partial Evidence';
                $badgeClass = 'status-shortlisted';
                $summary = "{$matchedCount} of {$totalReq} required role skill(s) have passed project evaluations. Remaining skills are not yet verified by project assessment.";
            } else {
                $level = 'none';
                $label = 'Unverified for Role';
                $badgeClass = 'status-rejected';
                $summary = "No passed project evaluation evidence exists for this role's required skills. No skill assurance is displayed until assessment criteria are met.";
            }
        } else {
            if ($totalVerifiedSkills > 0) {
                $level = 'verified_general';
                $label = 'Verified Skills Available';
                $badgeClass = 'status-active';
                $summary = "Candidate has {$totalVerifiedSkills} skill(s) verified through rubric-scored project evaluations and documented evidence.";
            } else {
                $level = 'none';
                $label = 'No Assessment Evidence';
                $badgeClass = 'status-rejected';
                $summary = "Candidate has not passed any project evaluation yet. Listed skills are self-claimed without assessment evidence.";
            }
        }

        return [
            'level'                => $level,
            'label'                => $label,
            'badge_class'          => $badgeClass,
            'summary'              => $summary,
            'evaluations'          => $evaluations,
            'verified_map'         => $verifiedMap,
            'required_skills'      => $requiredSkills,
            'matched_verified'     => $matchedVerified,
            'missing_verification' => $missingVerification,
        ];
    }
}

if (!function_exists('syncApplicationDecisionSla')) {
    /**
     * Enforce the 7-day hiring decision SLA:
     * 1. Ensure decision_due_at is populated (applied_at + 7 days).
     * 2. Send a 48-hour warning notification to companies with pending decisions.
     * 3. Automatically mark unanswered applications past 7 days as 'no_response' and notify both parties.
     */
    function syncApplicationDecisionSla(PDO $pdo): void {
        try {
            // Backfill missing decision_due_at values
            $pdo->exec("
                UPDATE applications
                SET decision_due_at = DATE_ADD(applied_at, INTERVAL 7 DAY)
                WHERE decision_due_at IS NULL
            ");

            // 1. Send 48-hour SLA reminder to companies for pending applications
            $stmtWarn = $pdo->query("
                SELECT a.id, a.decision_due_at, s.full_name AS student_name,
                       j.title AS job_title, c.user_id AS company_user_id
                FROM applications a
                JOIN students s ON a.student_id = s.id
                JOIN jobs j ON a.job_id = j.id
                JOIN companies c ON j.company_id = c.id
                WHERE a.status = 'applied'
                  AND a.decision_due_at > NOW()
                  AND a.decision_due_at <= DATE_ADD(NOW(), INTERVAL 48 HOUR)
            ");
            foreach ($stmtWarn->fetchAll() as $row) {
                $warnTitle = "7-Day SLA Reminder: Application #" . (int)$row['id'];
                $chkNotif = $pdo->prepare("SELECT id FROM notifications WHERE user_id = ? AND title = ? LIMIT 1");
                $chkNotif->execute([(int)$row['company_user_id'], $warnTitle]);
                if (!$chkNotif->fetch()) {
                    $dueFmt = date('d M Y, h:i A', strtotime($row['decision_due_at']));
                    $warnMsg = "Decision due soon: Please review <b>" . e($row['student_name']) . "</b>'s application for <b>" . e($row['job_title']) . "</b> before <b>{$dueFmt}</b> to avoid automatic No Response status.";
                    $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)")
                        ->execute([(int)$row['company_user_id'], $warnTitle, $warnMsg]);
                }
            }

            // 2. Expire overdue 'applied' applications (> 7 days) to 'no_response'
            $stmtOverdue = $pdo->query("
                SELECT a.id, s.user_id AS student_user_id, s.full_name AS student_name,
                       j.title AS job_title, c.company_name, c.user_id AS company_user_id
                FROM applications a
                JOIN students s ON a.student_id = s.id
                JOIN jobs j ON a.job_id = j.id
                JOIN companies c ON j.company_id = c.id
                WHERE a.status = 'applied'
                  AND a.decision_due_at < NOW()
            ");
            $overdueApps = $stmtOverdue->fetchAll();

            if (!empty($overdueApps)) {
                $updStmt = $pdo->prepare("UPDATE applications SET status = 'no_response' WHERE id = ? AND status = 'applied'");
                $insNotif = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");

                foreach ($overdueApps as $app) {
                    $updStmt->execute([(int)$app['id']]);
                    if ($updStmt->rowCount() > 0) {
                        $stuMsg = "The 7-day decision window for <b>" . e($app['job_title']) . "</b> at <b>" . e($app['company_name']) . "</b> elapsed without an employer update. Status is now marked as <b>No Response</b>.";
                        $insNotif->execute([(int)$app['student_user_id'], "7-Day Decision Window Expired", $stuMsg]);

                        $compMsg = "Application #" . (int)$app['id'] . " from <b>" . e($app['student_name']) . "</b> for <b>" . e($app['job_title']) . "</b> exceeded the 7-day decision SLA and was automatically marked <b>No Response</b>.";
                        $insNotif->execute([(int)$app['company_user_id'], "7-Day SLA Missed (No Response)", $compMsg]);
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("SLA Sync Error: " . $e->getMessage());
        }
    }
}

if (!function_exists('getApplicationSlaBadge')) {
    /**
     * Return a formatted HTML badge describing the 7-day decision SLA state of an application.
     */
    function getApplicationSlaBadge(array $app): string {
        $status = strtolower((string)($app['status'] ?? 'applied'));
        $dueStr = $app['decision_due_at'] ?? null;

        if ($status === 'no_response') {
            return '<span class="badge bg-secondary-subtle text-dark"><i class="bi bi-clock-history me-1"></i>7-Day Window Expired</span>';
        }
        if ($status !== 'applied') {
            $updatedStr = !empty($app['updated_at']) ? date('d M Y', strtotime($app['updated_at'])) : 'Updated';
            return '<span class="badge bg-success-subtle text-success"><i class="bi bi-check2-circle me-1"></i>Decision Updated (' . e($updatedStr) . ')</span>';
        }
        if (empty($dueStr)) {
            return '<span class="badge bg-info-subtle text-dark">7-Day SLA Active</span>';
        }

        $secondsLeft = strtotime($dueStr) - time();
        if ($secondsLeft <= 0) {
            return '<span class="badge bg-danger-subtle text-danger">Overdue</span>';
        }

        $daysLeft = (int)floor($secondsLeft / 86400);
        $hoursLeft = (int)floor(($secondsLeft % 86400) / 3600);

        if ($daysLeft < 2) {
            return '<span class="badge bg-warning-subtle text-dark"><i class="bi bi-exclamation-triangle me-1"></i>Due in ' . $daysLeft . 'd ' . $hoursLeft . 'h</span>';
        }
        return '<span class="badge bg-info-subtle text-dark"><i class="bi bi-hourglass-split me-1"></i>' . $daysLeft . 'd ' . $hoursLeft . 'h left</span>';
    }
}