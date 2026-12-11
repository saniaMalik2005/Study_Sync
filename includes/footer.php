
</main>

<footer class="app-footer mt-auto">
    <div class="container py-4 d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-journal-check text-primary me-1"></i>StudySync
        </span>
        <small class="text-muted">&copy; <?= date('Y') ?> Smart Academic Planner</small>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/theme.js"></script>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>

<?php if (function_exists('is_logged_in') && is_logged_in()): ?>
<script src="<?= BASE_URL ?>/assets/js/mcp-bridge.js"></script>
<?php endif; ?>

<?= $extraScripts ?? '' ?>
</body>
</html>
