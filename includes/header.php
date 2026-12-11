
<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../classes/User.php';

$theme = current_theme();

// Current page for active navigation
$currentPage = basename($_SERVER['SCRIPT_NAME']);

$navClass = function (string $file) use ($currentPage): string {
    return $currentPage === $file ? 'active' : '';
};

// Profile avatar information
$initial = '';
$headerProfileImage = null;

if (is_logged_in()) {
    $initial = mb_strtoupper(
        mb_substr($_SESSION['user_name'] ?? '?', 0, 1)
    );

    $headerUser = (new User())->findById(
        (int) $_SESSION['user_id']
    );

    if (!empty($headerUser['profile_image'])) {
        $imagePath = $headerUser['profile_image'];

        // Only allow profile images from the profile upload folder
        if (strpos($imagePath, 'uploads/profile/') === 0) {
            $fullImagePath = __DIR__ . '/../' . $imagePath;

            if (is_file($fullImagePath)) {
                $headerProfileImage = BASE_URL . '/' . $imagePath;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en" data-bs-theme="<?= e($theme) ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="base-url" content="<?= e(BASE_URL) ?>">

    <title><?= e($pageTitle ?? 'StudySync') ?> | StudySync</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Main stylesheet -->
    <link href="<?= BASE_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>" rel="stylesheet">

    <!-- Page-specific stylesheet -->
    <?php if (!empty($pageCss)): ?>
        <link href="<?= BASE_URL ?>/assets/css/<?= e($pageCss) ?>?v=<?= filemtime(__DIR__ . '/../assets/css/' . $pageCss) ?>" rel="stylesheet">
    <?php endif; ?>

</head>

<body class="d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-lg navbar-dark app-navbar sticky-top">

    <div class="container">

        <!-- Brand -->
        <a class="navbar-brand" href="<?= BASE_URL ?>/index.php">
            <i class="bi bi-journal-check me-2"></i>StudySync
        </a>

        <!-- Mobile Toggle -->
        <button class="navbar-toggler border-0"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNav"
                aria-controls="mainNav"
                aria-expanded="false"
                aria-label="Toggle navigation">

            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">

            <!-- Main Navigation -->
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">

                <li class="nav-item">
                    <a class="nav-link <?= $navClass('index.php') ?>"
                       href="<?= BASE_URL ?>/index.php">
                        <i class="bi bi-house-door me-1"></i>Home
                    </a>
                </li>

                <?php if (is_logged_in()): ?>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('dashboard.php') ?>"
                           href="<?= BASE_URL ?>/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i>Dashboard
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('assignments.php') ?>"
                           href="<?= BASE_URL ?>/assignments.php">
                            <i class="bi bi-list-check me-1"></i>Assignments
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('subjects.php') ?>"
                           href="<?= BASE_URL ?>/subjects.php">
                            <i class="bi bi-collection me-1"></i>Subjects
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('study-planner.php') ?>"
                           href="<?= BASE_URL ?>/study-planner.php">
                            <i class="bi bi-calendar-event me-1"></i>Study Planner
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('ai-access.php') ?>"
                           href="<?= BASE_URL ?>/ai-access.php">
                            <i class="bi bi-robot me-1"></i>AI Access
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('ai-chatbot.php') ?>"
                           href="<?= BASE_URL ?>/ai-chatbot.php">
                            <i class="bi bi-chat-dots me-1"></i>AI Chatbot
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('routine.php') ?>"
                           href="<?= BASE_URL ?>/routine.php">
                            <i class="bi bi-check2-square me-1"></i>Routine
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('focus.php') ?>"
                           href="<?= BASE_URL ?>/focus.php">
                            <i class="bi bi-stopwatch me-1"></i>Focus
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('calendar.php') ?>"
                           href="<?= BASE_URL ?>/calendar.php">
                            <i class="bi bi-calendar3 me-1"></i>Calendar
                        </a>
                    </li>

                    <?php if (is_admin()): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $navClass('admin.php') ?>"
                               href="<?= BASE_URL ?>/admin.php">
                                <i class="bi bi-shield-lock me-1"></i>Admin
                            </a>
                        </li>
                    <?php endif; ?>

                <?php endif; ?>

            </ul>

            <!-- Right Navigation -->
            <ul class="navbar-nav align-items-lg-center">

                <!-- Theme Toggle -->
                <li class="nav-item d-flex align-items-center me-lg-2 mb-2 mb-lg-0">
                    <button type="button"
                            id="themeToggle"
                            class="theme-toggle"
                            aria-label="Switch light or dark mode"
                            title="Switch light or dark mode">

                        <i class="bi bi-sun-fill theme-icon-dark"></i>
                        <i class="bi bi-moon-stars-fill theme-icon-light"></i>
                    </button>
                </li>

                <?php if (is_logged_in()): ?>

                    <!-- User Profile Dropdown -->
                    <li class="nav-item dropdown">

                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-2 <?= $navClass('profile.php') ?>"
                           href="#"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">

                            <?php if ($headerProfileImage): ?>
                                <img
                                    src="<?= e($headerProfileImage) ?>"
                                    alt="Profile photo"
                                    class="navbar-profile-image"
                                >
                            <?php else: ?>
                                <span class="avatar">
                                    <?= e($initial) ?>
                                </span>
                            <?php endif; ?>

                            <span>
                                <?= e($_SESSION['user_name']) ?>
                            </span>

                        </a>

                        <ul class="dropdown-menu dropdown-menu-end">

                            <li>
                                <a class="dropdown-item"
                                   href="<?= BASE_URL ?>/profile.php">
                                    <i class="bi bi-person me-2"></i>Profile
                                </a>
                            </li>

                            <li>
                                <hr class="dropdown-divider">
                            </li>

                            <li>
                                <a class="dropdown-item text-danger"
                                   href="<?= BASE_URL ?>/logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i>Logout
                                </a>
                            </li>

                        </ul>

                    </li>

                <?php else: ?>

                    <!-- Guest Navigation -->
                    <li class="nav-item">
                        <a class="nav-link <?= $navClass('login.php') ?>"
                           href="<?= BASE_URL ?>/login.php">
                            Login
                        </a>
                    </li>

                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-light btn-sm px-3 fw-semibold"
                           href="<?= BASE_URL ?>/signup.php">
                            Sign Up
                        </a>
                    </li>

                <?php endif; ?>

            </ul>

        </div>
    </div>
</nav>

<!-- Main Content -->
<main class="container py-4 py-md-5 flex-grow-1">

    <?php if ($flash = get_flash()): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm"
             role="alert">

            <?= e($flash['message']) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Close">
            </button>

        </div>
    <?php endif; ?>

