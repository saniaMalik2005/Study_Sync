
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

require_login();

$userModel = new User();
$userId = (int) $_SESSION['user_id'];
$user = $userModel->findById($userId);

if (!$user) {
    redirect('logout.php');
}

$profileErrors = [];
$passwordErrors = [];
$imageErrors = [];

$name = $user['name'];
$email = $user['email'];

$uploadDirectory = __DIR__ . '/uploads/profile/';
$uploadUrl = BASE_URL . '/uploads/profile/';

function deleteProfileImageFile(?string $imagePath): void
{
    if (!$imagePath) {
        return;
    }

    $prefix = 'uploads/profile/';

    if (strpos($imagePath, $prefix) !== 0) {
        return;
    }

    $filename = basename($imagePath);

    if ($filename === '' || $filename === '.' || $filename === '..') {
        return;
    }

    $fullPath = __DIR__ . '/' . $prefix . $filename;

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!verify_csrf()) {
        set_flash('danger', 'Invalid form submission. Please try again.');
        redirect('profile.php');
    }

    // ---------- Profile information update ----------
    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($name === '') {
            $profileErrors[] = 'Name cannot be empty.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $profileErrors[] = 'Name must be between 2 and 100 characters.';
        }

        if ($email === '') {
            $profileErrors[] = 'Email cannot be empty.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileErrors[] = 'Please enter a valid email address.';
        }

        if (empty($profileErrors)) {
            try {
                if ($userModel->emailTakenByOther($email, $userId)) {
                    $profileErrors[] = 'This email is already used by another account.';
                } else {
                    $userModel->updateProfile($userId, $name, $email);
                    $_SESSION['user_name'] = $name;

                    set_flash('success', 'Profile updated successfully.');
                    redirect('profile.php');
                }
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $profileErrors[] = 'Something went wrong. Please try again.';
            }
        }
    }

    // ---------- Profile picture upload ----------
    if ($action === 'upload_image') {
        if (
            !isset($_FILES['profile_image']) ||
            $_FILES['profile_image']['error'] !== UPLOAD_ERR_OK
        ) {
            $imageErrors[] = 'Please choose a valid image to upload.';
        } elseif ($_FILES['profile_image']['size'] > 2 * 1024 * 1024) {
            $imageErrors[] = 'Image size must be 2 MB or less.';
        } else {
            $tmpFile = $_FILES['profile_image']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($tmpFile);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            $imageInfo = @getimagesize($tmpFile);

            if (
                !isset($allowedTypes[$mimeType]) ||
                $imageInfo === false
            ) {
                $imageErrors[] = 'Only JPG, PNG and WebP images are allowed.';
            } else {
                try {
                    if (!is_dir($uploadDirectory)) {
                        if (!mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                            throw new RuntimeException('Could not create upload directory.');
                        }
                    }

                    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
                    $relativePath = 'uploads/profile/' . $filename;
                    $destination = $uploadDirectory . $filename;

                    if (!move_uploaded_file($tmpFile, $destination)) {
                        throw new RuntimeException('Image upload failed.');
                    }

                    $oldImage = $user['profile_image'] ?? null;

                    try {
                        if (!$userModel->updateProfileImage($userId, $relativePath)) {
                            throw new RuntimeException('Could not save profile image.');
                        }
                    } catch (Throwable $e) {
                        if (is_file($destination)) {
                            @unlink($destination);
                        }
                        throw $e;
                    }

                    deleteProfileImageFile($oldImage);

                    set_flash('success', 'Profile picture updated successfully.');
                    redirect('profile.php');

                } catch (Throwable $ex) {
                    error_log($ex->getMessage());
                    $imageErrors[] = 'Could not upload the image. Please try again.';
                }
            }
        }
    }

    // ---------- Profile picture remove ----------
    if ($action === 'remove_image') {
        try {
            $oldImage = $user['profile_image'] ?? null;

            if ($userModel->removeProfileImage($userId)) {
                deleteProfileImageFile($oldImage);
                set_flash('success', 'Profile picture removed successfully.');
                redirect('profile.php');
            }

            $imageErrors[] = 'Could not remove your profile picture.';
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $imageErrors[] = 'Something went wrong. Please try again.';
        }
    }

    // ---------- Password change ----------
    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_new_password'] ?? '';

        if ($current === '') {
            $passwordErrors[] = 'Current password cannot be empty.';
        }

        if (strlen($new) < 8) {
            $passwordErrors[] = 'New password must be at least 8 characters.';
        }

        if ($new !== $confirm) {
            $passwordErrors[] = 'New passwords do not match.';
        }

        if (empty($passwordErrors)) {
            try {
                if ($userModel->changePassword($userId, $current, $new)) {
                    session_regenerate_id(true);
                    set_flash('success', 'Password changed successfully.');
                    redirect('profile.php');
                }

                $passwordErrors[] = 'Current password is incorrect.';
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $passwordErrors[] = 'Something went wrong. Please try again.';
            }
        }
    }
}

// Refresh user data after form processing
$user = $userModel->findById($userId);

if (!$user) {
    redirect('logout.php');
}

$name = $name ?? $user['name'];
$email = $email ?? $user['email'];

$profileImage = $user['profile_image'] ?? null;
$hasProfileImage = (
    is_string($profileImage) &&
    strpos($profileImage, 'uploads/profile/') === 0 &&
    is_file(__DIR__ . '/' . $profileImage)
);

$memberSince = !empty($user['created_at'])
    ? date('d M Y', strtotime($user['created_at']))
    : 'N/A';

$pageTitle = 'My Profile';
require_once __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet"
      href="<?= BASE_URL ?>/assets/css/profile.css?v=<?= filemtime(__DIR__ . '/assets/css/profile.css') ?>">

<div class="profile-page">

    <div class="profile-heading">
        <div>
            <span class="profile-eyebrow">
                <i class="bi bi-person-badge"></i> YOUR ACCOUNT
            </span>
            <h1>My Profile</h1>
            <p>Manage your personal information and account security.</p>
        </div>

        <a href="<?= BASE_URL ?>/dashboard.php" class="profile-back-link">
            <i class="bi bi-arrow-left"></i> Back to Dashboard
        </a>
    </div>

    <?php if (!empty($imageErrors)): ?>
        <div class="alert alert-danger profile-alert">
            <?php foreach ($imageErrors as $error): ?>
                <div><?= e($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="profile-hero-card">
        <div class="profile-hero-decoration profile-decoration-one"></div>
        <div class="profile-hero-decoration profile-decoration-two"></div>

        <div class="profile-hero-content">

            <div class="profile-avatar-area">
                <div class="profile-avatar">
                    <?php if ($hasProfileImage): ?>
                        <img src="<?= e(BASE_URL . '/' . $profileImage) ?>"
                             alt="Profile picture">
                    <?php else: ?>
                        <span><?= e(strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
                    <?php endif; ?>
                </div>

                <span class="profile-online-indicator" title="Account active"></span>
            </div>

            <div class="profile-hero-info">
                <span class="profile-welcome">WELCOME BACK</span>
                <h2><?= e($user['name']) ?></h2>
                <p><?= e($user['email']) ?></p>

                <div class="profile-badges">
                    <span>
                        <i class="bi bi-shield-check"></i>
                        <?= e(ucfirst($user['role'])) ?> Account
                    </span>
                    <span>
                        <i class="bi bi-calendar3"></i>
                        Joined <?= e($memberSince) ?>
                    </span>
                </div>
            </div>

            <div class="profile-hero-action">
                <a href="#profile-information" class="profile-edit-hero-btn">
                    <i class="bi bi-pencil-square"></i> Edit Profile
                </a>
            </div>

        </div>
    </section>

    <div class="profile-content-grid">

        <!-- LEFT COLUMN -->
        <div class="profile-main-column">

            <!-- Profile picture -->
            <section class="profile-panel" id="profile-picture">
                <div class="profile-panel-heading">
                    <div class="profile-panel-icon purple">
                        <i class="bi bi-camera"></i>
                    </div>
                    <div>
                        <h3>Profile Picture</h3>
                        <p>Make your account feel more personal.</p>
                    </div>
                </div>

                <div class="profile-photo-content">
                    <div class="profile-photo-preview">
                        <?php if ($hasProfileImage): ?>
                            <img src="<?= e(BASE_URL . '/' . $profileImage) ?>"
                                 alt="Current profile picture">
                        <?php else: ?>
                            <span><?= e(strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="profile-photo-details">
                        <h4><?= e($user['name']) ?></h4>
                        <p>JPG, PNG or WebP. Maximum file size 2 MB.</p>

                        <div class="profile-photo-actions">
                            <form method="POST" enctype="multipart/form-data"
                                  class="profile-upload-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="upload_image">

                                <label for="profile_image" class="profile-upload-btn">
                                    <i class="bi bi-cloud-arrow-up"></i>
                                    Choose Photo
                                </label>

                                <input type="file" id="profile_image"
                                       name="profile_image"
                                       accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                       hidden required>

                                <span id="profileFileName" class="profile-file-name">
                                    No file selected
                                </span>

                                <button type="submit" class="profile-save-photo-btn">
                                    Upload Photo
                                </button>
                            </form>

                            <?php if ($hasProfileImage): ?>
                                <form method="POST" class="profile-remove-form"
                                      onsubmit="return confirm('Are you sure you want to remove your profile picture?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_image">

                                    <button type="submit" class="profile-remove-btn">
                                        <i class="bi bi-trash3"></i> Remove
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Personal information -->
            <section class="profile-panel" id="profile-information">
                <div class="profile-panel-heading">
                    <div class="profile-panel-icon cyan">
                        <i class="bi bi-person-lines-fill"></i>
                    </div>
                    <div>
                        <h3>Personal Information</h3>
                        <p>Update your name and email address.</p>
                    </div>
                </div>

                <?php if (!empty($profileErrors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($profileErrors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" id="profileForm" class="profile-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="profile-form-group">
                        <label for="profile_name">Full Name</label>
                        <div class="profile-input-wrap">
                            <i class="bi bi-person"></i>
                            <input type="text" id="profile_name" name="name"
                                   value="<?= e($name) ?>" minlength="2"
                                   maxlength="100" required>
                        </div>
                    </div>

                    <div class="profile-form-group">
                        <label for="profile_email">Email Address</label>
                        <div class="profile-input-wrap">
                            <i class="bi bi-envelope"></i>
                            <input type="email" id="profile_email" name="email"
                                   value="<?= e($email) ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="profile-primary-btn">
                        <i class="bi bi-check2-circle"></i> Save Changes
                    </button>
                </form>
            </section>

        </div>

        <!-- RIGHT COLUMN -->
        <div class="profile-side-column">

            <!-- Account overview -->
            <section class="profile-panel account-overview-panel">
                <div class="profile-panel-heading">
                    <div class="profile-panel-icon amber">
                        <i class="bi bi-stars"></i>
                    </div>
                    <div>
                        <h3>Account Overview</h3>
                        <p>Your StudySync account details.</p>
                    </div>
                </div>

                <div class="account-detail-row">
                    <span class="account-detail-icon">
                        <i class="bi bi-person-vcard"></i>
                    </span>
                    <div>
                        <small>Account Name</small>
                        <strong><?= e($user['name']) ?></strong>
                    </div>
                </div>

                <div class="account-detail-row">
                    <span class="account-detail-icon">
                        <i class="bi bi-envelope-at"></i>
                    </span>
                    <div>
                        <small>Email Address</small>
                        <strong><?= e($user['email']) ?></strong>
                    </div>
                </div>

                <div class="account-detail-row">
                    <span class="account-detail-icon">
                        <i class="bi bi-shield-lock"></i>
                    </span>
                    <div>
                        <small>Account Role</small>
                        <strong><?= e(ucfirst($user['role'])) ?></strong>
                    </div>
                </div>

                <div class="account-detail-row">
                    <span class="account-detail-icon">
                        <i class="bi bi-calendar-check"></i>
                    </span>
                    <div>
                        <small>Member Since</small>
                        <strong><?= e($memberSince) ?></strong>
                    </div>
                </div>

                <div class="account-status">
                    <span class="account-status-dot"></span>
                    Your account is active
                </div>
            </section>

            <!-- Password -->
            <section class="profile-panel password-panel">
                <div class="profile-panel-heading">
                    <div class="profile-panel-icon pink">
                        <i class="bi bi-shield-lock"></i>
                    </div>
                    <div>
                        <h3>Security Settings</h3>
                        <p>Keep your account protected.</p>
                    </div>
                </div>

                <?php if (!empty($passwordErrors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($passwordErrors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" id="passwordForm" class="profile-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="profile-form-group">
                        <label for="current_password">Current Password</label>
                        <div class="profile-input-wrap password-input-wrap">
                            <i class="bi bi-lock"></i>
                            <input type="password" id="current_password"
                                   name="current_password" required>
                            <button type="button" class="password-toggle"
                                    data-target="current_password"
                                    aria-label="Show or hide password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="profile-form-group">
                        <label for="new_password">New Password</label>
                        <div class="profile-input-wrap password-input-wrap">
                            <i class="bi bi-key"></i>
                            <input type="password" id="new_password"
                                   name="new_password" minlength="8" required>
                            <button type="button" class="password-toggle"
                                    data-target="new_password"
                                    aria-label="Show or hide password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="profile-form-group">
                        <label for="confirm_new_password">Confirm New Password</label>
                        <div class="profile-input-wrap password-input-wrap">
                            <i class="bi bi-check2-circle"></i>
                            <input type="password" id="confirm_new_password"
                                   name="confirm_new_password" minlength="8" required>
                            <button type="button" class="password-toggle"
                                    data-target="confirm_new_password"
                                    aria-label="Show or hide password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="profile-password-btn">
                        <i class="bi bi-shield-check"></i> Update Password
                    </button>
                </form>

                <div class="password-tip">
                    <i class="bi bi-info-circle"></i>
                    Use at least 8 characters for your new password.
                </div>
            </section>

        </div>
    </div>

    <div class="profile-footer-note">
        <i class="bi bi-heart-fill"></i>
        Made for a more organized study life with StudySync.
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const fileInput = document.getElementById('profile_image');
    const fileName = document.getElementById('profileFileName');

    if (fileInput && fileName) {
        fileInput.addEventListener('change', function () {
            const file = this.files[0];

            if (!file) {
                fileName.textContent = 'No file selected';
                return;
            }

            fileName.textContent = file.name;

            if (file.size > 2 * 1024 * 1024) {
                alert('Image size must be 2 MB or less.');
                this.value = '';
                fileName.textContent = 'No file selected';
            }
        });
    }

    document.querySelectorAll('.password-toggle').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = document.getElementById(this.dataset.target);
            const icon = this.querySelector('i');

            if (!input || !icon) return;

            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';

            icon.classList.toggle('bi-eye', !showPassword);
            icon.classList.toggle('bi-eye-slash', showPassword);
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
