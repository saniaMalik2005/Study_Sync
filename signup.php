<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

// Login kora thakle signup dekhabe na
if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    if (!verify_csrf()) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    if ($name === '') {
        $errors[] = 'Name cannot be empty.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'Name must be between 2 and 100 characters.';
    }

    if ($email === '') {
        $errors[] = 'Email cannot be empty.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        try {
            $user = new User();
            if ($user->emailExists($email)) {
                $errors[] = 'This email is already registered.';
            } else {
                $user->create($name, $email, $password);
                set_flash('success', 'Account created! Please log in.');
                redirect('login.php');
            }
        } catch (PDOException $ex) {
            error_log($ex->getMessage());
            $errors[] = 'Something went wrong, try again.';
        }
    }
}

$pageTitle = 'Sign Up';
require_once __DIR__ . '/includes/header.php';
?>

<div class="card auth-card overflow-hidden mx-auto">
    <div class="row g-0">

        <div class="col-md-5 auth-side d-none d-md-flex">
            <div>
                <i class="bi bi-rocket-takeoff fs-1"></i>
                <h3 class="fw-bold mt-3">Start planning</h3>
                <p class="opacity-75">Join StudySync and take control of your studies.</p>
                <ul class="list-unstyled mt-4 mb-0 small">
                    <li class="mb-2"><i class="bi bi-check-circle-fill me-2"></i>Free and simple</li>
                    <li class="mb-2"><i class="bi bi-check-circle-fill me-2"></i>Subjects, tasks and sessions</li>
                    <li><i class="bi bi-check-circle-fill me-2"></i>Charts that show your progress</li>
                </ul>
            </div>
        </div>

        <div class="col-md-7">
            <div class="p-4 p-md-5">
                <h3 class="mb-1">Create account</h3>
                <p class="text-muted mb-4">It only takes a minute.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form id="signupForm" method="POST" action="" novalidate>
                    <?= csrf_field() ?>

                    <div class="mb-3">
                        <label for="name" class="form-label">Full Name</label>
                        <input type="text" class="form-control" id="name" name="name"
                               value="<?= e($name) ?>" placeholder="Your name" required>
                        <div class="invalid-feedback">Name must be at least 2 characters.</div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= e($email) ?>" placeholder="you@example.com" required>
                        <div class="invalid-feedback">Please enter a valid email.</div>
                    </div>

                    <div class="row">
                        <div class="col-sm-6 mb-3">
                            <label for="password" class="form-label">Password</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   placeholder="At least 8 characters" required>
                            <div class="invalid-feedback">At least 8 characters.</div>
                        </div>
                        <div class="col-sm-6 mb-3">
                            <label for="confirm_password" class="form-label">Confirm</label>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                   placeholder="Repeat password" required>
                            <div class="invalid-feedback">Passwords do not match.</div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 mt-2">Sign Up</button>
                </form>

                <p class="text-center text-muted mt-4 mb-0">
                    Already have an account? <a href="<?= BASE_URL ?>/login.php" class="fw-semibold text-decoration-none">Log in</a>
                </p>
            </div>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>