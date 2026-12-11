<?php
$base_path = $base_path ?? '';
$is_dashboard_shell = $is_dashboard_shell ?? false;
?>
<?php if ($is_dashboard_shell): ?>
        </main>
        <footer class="app-footer d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
            <span>&copy; <?= date('Y') ?> <strong>JobPortal</strong> — Student Recruitment Platform</span>
            <span>MCA Capstone Project</span>
        </footer>
    </div>
</div>
<?php endif; ?>

<script>window.PORTAL_BASE_PATH = <?= json_encode($base_path) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script src="<?= $base_path ?>assets/javascript/main.js"></script>
<script src="<?= $base_path ?>assets/javascript/api-helpers.js"></script>
</body>
</html>
