<?php
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Home';
require_once __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>/assets/css/home.css?v=<?= filemtime(__DIR__ . '/assets/css/home.css') ?>">

<div class="home-page">

    <!-- HERO SECTION -->
    <section class="home-hero mb-5">
        <div class="row align-items-center g-5">

            <div class="col-lg-6">
                <div class="home-eyebrow">
                    <i class="bi bi-stars"></i>
                    Your smarter academic companion
                </div>

                <h1 class="home-title">
                    Make every study day
                    <span>count.</span>
                </h1>

                <p class="home-description">
                    Stay organized, manage assignments, plan your study sessions
                    and track your progress — all in one beautiful workspace.
                </p>

                <div class="home-actions">
                    <?php if (is_logged_in()): ?>
                        <a href="<?= BASE_URL ?>/dashboard.php" class="home-primary-btn">
                            Open Dashboard
                            <i class="bi bi-arrow-up-right"></i>
                        </a>
                    <?php else: ?>
                        <a href="<?= BASE_URL ?>/signup.php" class="home-primary-btn">
                            Get Started Free
                            <i class="bi bi-arrow-up-right"></i>
                        </a>

                        <a href="<?= BASE_URL ?>/login.php" class="home-secondary-btn">
                            Sign In
                        </a>
                    <?php endif; ?>
                </div>

                <div class="home-trust-note">
                    <span><i class="bi bi-check-circle-fill"></i> Simple to use</span>
                    <span><i class="bi bi-check-circle-fill"></i> Stay organized</span>
                    <span><i class="bi bi-check-circle-fill"></i> Study smarter</span>
                </div>
            </div>

            <!-- VISUAL DASHBOARD PREVIEW -->
            <div class="col-lg-6">
                <div class="home-preview-wrap">

                    <div class="preview-glow"></div>

                    <div class="home-preview-card">

                        <div class="preview-header">
                            <div>
                                <span class="preview-small-label">YOUR WORKSPACE</span>
                                <h5>Study Overview</h5>
                            </div>

                            <div class="preview-avatar">
                                <i class="bi bi-person-fill"></i>
                            </div>
                        </div>

                        <div class="preview-welcome">
                            <div>
                                <span>Welcome back!</span>
                                <h4>Ready to focus?</h4>
                            </div>
                            <div class="preview-sparkle">
                                <i class="bi bi-stars"></i>
                            </div>
                        </div>

                        <div class="preview-stats">
                            <div class="preview-stat">
                                <div class="preview-stat-icon purple">
                                    <i class="bi bi-list-check"></i>
                                </div>
                                <span>Assignments</span>
                                <strong>12</strong>
                                <small>Total tasks</small>
                            </div>

                            <div class="preview-stat">
                                <div class="preview-stat-icon cyan">
                                    <i class="bi bi-check2-circle"></i>
                                </div>
                                <span>Completed</span>
                                <strong>08</strong>
                                <small>Great progress</small>
                            </div>
                        </div>

                        <div class="preview-progress">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <strong>Weekly progress</strong>
                                <span>68%</span>
                            </div>

                            <div class="preview-progress-track">
                                <div class="preview-progress-fill"></div>
                            </div>

                            <small>Keep going! You're doing great.</small>
                        </div>

                        <div class="preview-task-heading">
                            <strong>Upcoming tasks</strong>
                            <span>This week</span>
                        </div>

                        <div class="preview-task">
                            <div class="preview-task-icon purple">
                                <i class="bi bi-file-earmark-text"></i>
                            </div>
                            <div class="preview-task-info">
                                <strong>Web Development Project</strong>
                                <small>Web Development</small>
                            </div>
                            <span class="preview-priority high">High</span>
                        </div>

                        <div class="preview-task">
                            <div class="preview-task-icon cyan">
                                <i class="bi bi-calculator"></i>
                            </div>
                            <div class="preview-task-info">
                                <strong>Math Practice</strong>
                                <small>Mathematics</small>
                            </div>
                            <span class="preview-priority medium">Medium</span>
                        </div>

                    </div>

                    <div class="preview-floating-note">
                        <div class="floating-note-icon">
                            <i class="bi bi-lightning-charge-fill"></i>
                        </div>
                        <div>
                            <strong>Stay productive</strong>
                            <small>One task at a time.</small>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </section>

    <!-- INTRODUCTION -->
    <section class="home-section-heading text-center">
        <span class="home-section-tag">WHY STUDYSYNC?</span>
        <h2>Everything in one place.</h2>
        <p>
            Less confusion, better planning and more time for what matters.
        </p>
    </section>

    <!-- FEATURES -->
    <section class="home-features row g-4 mb-5">

        <div class="col-sm-6 col-xl-3">
            <div class="home-feature-card">
                <div class="home-feature-icon purple">
                    <i class="bi bi-list-check"></i>
                </div>
                <h5>Assignment Tracking</h5>
                <p>Keep track of deadlines, priorities and task progress without missing important work.</p>
                <span class="feature-number">01</span>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="home-feature-card">
                <div class="home-feature-icon cyan">
                    <i class="bi bi-collection"></i>
                </div>
                <h5>Subject Management</h5>
                <p>Organize your academic work by subject and keep your study materials structured.</p>
                <span class="feature-number">02</span>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="home-feature-card">
                <div class="home-feature-icon amber">
                    <i class="bi bi-calendar2-week"></i>
                </div>
                <h5>Study Planning</h5>
                <p>Build a better routine, schedule study sessions and manage your available time.</p>
                <span class="feature-number">03</span>
            </div>
        </div>

        <div class="col-sm-6 col-xl-3">
            <div class="home-feature-card">
                <div class="home-feature-icon pink">
                    <i class="bi bi-graph-up-arrow"></i>
                </div>
                <h5>Progress Insights</h5>
                <p>Understand your progress with helpful summaries and visual progress tracking.</p>
                <span class="feature-number">04</span>
            </div>
        </div>

    </section>

    <!-- HOW IT WORKS -->
    <section class="home-how-section mb-5">

        <div class="home-section-heading text-center">
            <span class="home-section-tag">A SIMPLE WORKFLOW</span>
            <h2>Make studying feel easier.</h2>
            <p>Three simple steps to bring your academic life together.</p>
        </div>

        <div class="row g-4 mt-2">

            <div class="col-md-4">
                <div class="home-step-card">
                    <div class="home-step-number">01</div>
                    <div class="home-step-icon">
                        <i class="bi bi-pencil-square"></i>
                    </div>
                    <h5>Add your tasks</h5>
                    <p>Save assignments, subjects and important academic deadlines.</p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="home-step-card">
                    <div class="home-step-number">02</div>
                    <div class="home-step-icon">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                    <h5>Plan your time</h5>
                    <p>Organize your routine and create focused study sessions.</p>
                </div>
            </div>

            <div class="col-md-4">
                <div class="home-step-card">
                    <div class="home-step-number">03</div>
                    <div class="home-step-icon">
                        <i class="bi bi-trophy"></i>
                    </div>
                    <h5>Track your growth</h5>
                    <p>Complete your tasks and see how your consistency improves.</p>
                </div>
            </div>

        </div>
    </section>

    <!-- FINAL CTA -->
    <?php if (!is_logged_in()): ?>
        <section class="home-cta">
            <div class="home-cta-content">
                <div class="home-cta-icon">
                    <i class="bi bi-stars"></i>
                </div>

                <span>YOUR NEXT CHAPTER STARTS HERE</span>
                <h2>Ready to take control of your study life?</h2>
                <p>
                    Create your free account and make your academic journey
                    more organized, focused and productive.
                </p>

                <a href="<?= BASE_URL ?>/signup.php" class="home-primary-btn">
                    Create Your Account
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </section>
    <?php else: ?>
        <section class="home-cta">
            <div class="home-cta-content">
                <div class="home-cta-icon">
                    <i class="bi bi-stars"></i>
                </div>

                <span>KEEP MOVING FORWARD</span>
                <h2>Small steps. Big progress.</h2>
                <p>
                    Your next productive study session is just one click away.
                </p>

                <a href="<?= BASE_URL ?>/dashboard.php" class="home-primary-btn">
                    Go to Dashboard
                    <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </section>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>