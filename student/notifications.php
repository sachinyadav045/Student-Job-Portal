<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Handle Mark as Read / Mark All as Read
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_read_id'])) {
        $notif_id = (int)$_POST['mark_read_id'];
        $update = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $update->execute([$notif_id, $user_id]);
        header("Location: notifications.php");
        exit();
    } elseif (isset($_POST['mark_all_read'])) {
        $update_all = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $update_all->execute([$user_id]);
        header("Location: notifications.php");
        exit();
    }
}

// Fetch Notifications
$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$notifications = $stmt->fetchAll();

$unread_count = 0;
foreach ($notifications as $n) {
    if ((int)$n['is_read'] === 0) {
        $unread_count++;
    }
}

$page_title = 'Notifications | Student Portal';
$page_heading = 'Notifications';
include '../includes/student_header.php';
?>

<div class="portal-card p-4 p-lg-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 pb-3 border-bottom">
        <div>
            <h4 class="fw-bold mb-1">Notifications</h4>
            <p class="text-muted small mb-0">
                <?= $unread_count > 0 ? "You have {$unread_count} unread alert(s)." : "You're all caught up!" ?>
            </p>
        </div>
        <?php if ($unread_count > 0): ?>
            <form method="POST">
                <button type="submit" name="mark_all_read" class="btn btn-soft-teal btn-sm">
                    <i class="bi bi-check2-all me-1"></i>Mark All as Read
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (count($notifications) > 0): ?>
        <div class="d-grid gap-3">
            <?php foreach ($notifications as $notif):
                $is_unread = ((int)$notif['is_read'] === 0);
            ?>
                <div class="notif-item <?= $is_unread ? 'unread' : '' ?>">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-start gap-3">
                        <div class="d-flex gap-3">
                            <div class="kpi-icon-box <?= $is_unread ? 'kpi-teal' : 'kpi-navy' ?>" style="width: 42px; height: 42px; font-size: 1.1rem;">
                                <i class="bi <?= $is_unread ? 'bi-bell-fill' : 'bi-bell' ?>"></i>
                            </div>
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <h6 class="fw-bold mb-0"><?= e($notif['title']) ?></h6>
                                    <?php if ($is_unread): ?>
                                        <span class="badge rounded-pill" style="background: var(--teal-500); font-size: 0.7rem;">New</span>
                                    <?php endif; ?>
                                </div>
                                <p class="mb-1 small text-dark"><?= $notif['message'] ?></p>
                                <small class="text-muted"><i class="bi bi-clock me-1"></i><?= date('M d, Y h:i A', strtotime($notif['created_at'])) ?></small>
                            </div>
                        </div>

                        <div class="flex-shrink-0">
                            <?php if ($is_unread): ?>
                                <form method="POST">
                                    <input type="hidden" name="mark_read_id" value="<?= (int)$notif['id'] ?>">
                                    <button type="submit" class="btn btn-soft-teal btn-sm">Mark as Read</button>
                                </form>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border px-3 py-2">Read</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="text-center py-5 text-muted">
            <div class="kpi-icon-box kpi-navy mx-auto mb-3"><i class="bi bi-bell-slash"></i></div>
            <h5 class="fw-bold">No notifications yet</h5>
            <p class="small mb-0">Companies will notify you here when they shortlist or update your application.</p>
        </div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>
