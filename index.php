<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Home';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hero text-white mb-5">
    <div class="row align-items-center g-4">
        <div class="col-lg-7">
            <span class="badge hero-badge mb-3">
                <i class="bi bi-stars me-1"></i>Smart Academic Planner
            </span>
            <h1 class="display-5 fw-bold mb-3">Plan smarter.<br>Study calmer.</h1>
            <p class="lead mb-4 opacity-75">
                Organize assignments by subject, set deadlines, plan study sessions
                and watch your progress grow, all in one place.
            </p>

            <?php if (is_logged_in()): ?>
                <a href="<?= BASE_URL ?>/dashboard.php" class="btn btn-light btn-lg px-4 fw-semibold">
                    Go to Dashboard <i class="bi bi-arrow-right ms-1"></i>
                </a>
            <?php else: ?>
                <a href="<?= BASE_URL ?>/signup.php" class="btn btn-light btn-lg px-4 fw-semibold me-2 mb-2">
                    Get Started <i class="bi bi-arrow-right ms-1"></i>
                </a>
                <a href="<?= BASE_URL ?>/login.php" class="btn btn-outline-light btn-lg px-4 mb-2">Login</a>
            <?php endif; ?>
        </div>

        <!-- Sundor ekta preview (shudhu dekhanor jonno) -->
        <div class="col-lg-5 d-none d-lg-block">
            <div class="mock-card">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>This week</strong>
                    <span class="badge bg-primary">3 tasks</span>
                </div>
                <div class="mock-row">
                    <div>
                        <div class="fw-semibold small">Physics lab report</div>
                        <div class="text-muted small">Physics</div>
                    </div>
                    <span class="badge bg-danger">High</span>
                </div>
                <div class="mock-row">
                    <div>
                        <div class="fw-semibold small">Chapter 4 exercises</div>
                        <div class="text-muted small">Mathematics</div>
                    </div>
                    <span class="badge bg-warning text-dark">Medium</span>
                </div>
                <div class="mock-row">
                    <div>
                        <div class="fw-semibold small">Reading notes</div>
                        <div class="text-muted small">English</div>
                    </div>
                    <span class="badge bg-success">Done</span>
                </div>
                <div class="progress mt-3" style="height: 8px;">
                    <div class="progress-bar bg-success" style="width: 33%;"></div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="text-center mb-4">
    <h2 class="mb-2">Everything you need to stay on track</h2>
    <p class="text-muted mb-0">Simple tools that make academic planning easy.</p>
</div>

<div class="row g-4 mb-5">
    <div class="col-sm-6 col-lg-3">
        <div class="card feature-card h-100">
            <div class="card-body p-4">
                <div class="feature-icon mb-3"><i class="bi bi-list-check"></i></div>
                <h5>Track Assignments</h5>
                <p class="text-muted mb-0">Set deadlines and priorities so nothing gets forgotten.</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card feature-card h-100">
            <div class="card-body p-4">
                <div class="feature-icon green mb-3"><i class="bi bi-collection"></i></div>
                <h5>Organize Subjects</h5>
                <p class="text-muted mb-0">Group your work by subject and keep everything tidy.</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card feature-card h-100">
            <div class="card-body p-4">
                <div class="feature-icon amber mb-3"><i class="bi bi-calendar-event"></i></div>
                <h5>Plan Study Time</h5>
                <p class="text-muted mb-0">Schedule sessions. We stop you from double-booking.</p>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card feature-card h-100">
            <div class="card-body p-4">
                <div class="feature-icon pink mb-3"><i class="bi bi-graph-up-arrow"></i></div>
                <h5>See Your Progress</h5>
                <p class="text-muted mb-0">Charts and summaries show how far you have come.</p>
            </div>
        </div>
    </div>
</div>

<?php if (!is_logged_in()): ?>
    <div class="card text-center">
        <div class="card-body p-5">
            <h3 class="mb-2">Ready to get organized?</h3>
            <p class="text-muted">Create your free account in less than a minute.</p>
            <a href="<?= BASE_URL ?>/signup.php" class="btn btn-primary btn-lg px-4">Create an account</a>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>