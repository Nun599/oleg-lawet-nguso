<?php
// profile.php
// User profile management with profile picture

require_once 'config/database.php';
require_once 'includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . 'login.php');
    exit;
}

$page_title = 'My Profile';
$base_url = BASE_URL;

$user = getCurrentUser();
$errors = [];
$success = false;
$upload_error = '';
$upload_success = '';

// Handle profile photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_image'])) {
    $file = $_FILES['profile_image'];
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_size = 2 * 1024 * 1024; // 2MB
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        if (!in_array($file['type'], $allowed_types)) {
            $upload_error = 'Only JPG, PNG, GIF, and WEBP images are allowed.';
        } elseif ($file['size'] > $max_size) {
            $upload_error = 'Image size must be less than 2MB.';
        } else {
            // Generate unique filename
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'admin_' . $user['user_id'] . '_' . time() . '.' . $ext;
            $upload_path = 'static/uploads/profiles/' . $filename;
            
            // Create directory if not exists
            if (!is_dir('static/uploads/profiles/')) {
                mkdir('static/uploads/profiles/', 0777, true);
            }
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                // Delete old photo if exists
                $old = getRecord("SELECT profile_image FROM users WHERE user_id = ?", [$user['user_id']]);
                if ($old && !empty($old['profile_image']) && file_exists('static/uploads/profiles/' . $old['profile_image'])) {
                    unlink('static/uploads/profiles/' . $old['profile_image']);
                }
                
                // Update database
                executeQuery("UPDATE users SET profile_image = ? WHERE user_id = ?", [$filename, $user['user_id']]);
                $upload_success = 'Profile photo updated successfully!';
                
                // Refresh user data
                $user = getCurrentUser();
            } else {
                $upload_error = 'Failed to upload image. Please try again.';
            }
        }
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $middle_name = sanitize($_POST['middle_name'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        // Validation
        if (empty($first_name)) $errors[] = 'First name is required.';
        if (empty($last_name)) $errors[] = 'Last name is required.';
        if (empty($email)) $errors[] = 'Email is required.';
        if (!validateEmail($email)) $errors[] = 'Invalid email address.';
        
        // Check email uniqueness
        if (empty($errors)) {
            $check = getRecord("SELECT user_id FROM users WHERE email = ? AND user_id != ?", [$email, $user['user_id']]);
            if ($check) $errors[] = 'Email already exists in the system.';
        }
        
        // Password change
        if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
            if (empty($current_password)) {
                $errors[] = 'Current password is required to change password.';
            } elseif (!verifyPassword($current_password, $user['password_hash'])) {
                $errors[] = 'Current password is incorrect.';
            } elseif (empty($new_password) || strlen($new_password) < 6) {
                $errors[] = 'New password must be at least 6 characters.';
            } elseif ($new_password !== $confirm_password) {
                $errors[] = 'Passwords do not match.';
            }
        }
        
        // Update profile
        if (empty($errors)) {
            if (!empty($new_password)) {
                $hashed_password = hashPassword($new_password);
                $sql = "UPDATE users SET first_name = ?, last_name = ?, middle_name = ?, email = ?, password_hash = ? WHERE user_id = ?";
                $params = [$first_name, $last_name, $middle_name, $email, $hashed_password, $user['user_id']];
            } else {
                $sql = "UPDATE users SET first_name = ?, last_name = ?, middle_name = ?, email = ? WHERE user_id = ?";
                $params = [$first_name, $last_name, $middle_name, $email, $user['user_id']];
            }
            
            if (executeQuery($sql, $params)) {
                $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                logActivity($_SESSION['user_id'], 'Updated profile', 'profile', "User updated their profile");
                $_SESSION['success_message'] = 'Profile updated successfully!';
                header('Location: profile.php?success=1');
                exit;
            } else {
                $errors[] = 'Failed to update profile. Please try again.';
            }
        }
    }
}

// Check profile image
$profile_image = '';
if (!empty($user['profile_image']) && file_exists('static/uploads/profiles/' . $user['profile_image'])) {
    $profile_image = 'static/uploads/profiles/' . $user['profile_image'];
}

$csrf_token = generateCSRFToken();
include 'includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-user-circle text-primary me-2"></i>My Profile</h2>
        </div>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i>Profile updated successfully!
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($upload_success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i><?php echo $upload_success; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($upload_error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fas fa-exclamation-circle me-2"></i><?php echo $upload_error; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
                <li><?php echo $error; ?></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row">
    <!-- Profile Info with Photo -->
    <div class="col-md-4">
        <div class="card shadow-sm rounded-3 mb-4">
            <div class="card-body text-center">
                <!-- Profile Picture -->
                <div style="position: relative; width: 150px; height: 150px; margin: 0 auto 15px;">
                    <?php if ($profile_image): ?>
                        <img src="<?php echo $profile_image; ?>" alt="Profile" 
                             style="width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid #1565c0;">
                    <?php else: ?>
                        <div style="width: 150px; height: 150px; border-radius: 50%; background: #e3f2fd; display: flex; align-items: center; justify-content: center; font-size: 60px; color: #1565c0; border: 4px solid #1565c0;">
                            <i class="fas fa-user-circle"></i>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Upload Button -->
                    <form method="POST" action="" enctype="multipart/form-data" 
                          style="position: absolute; bottom: 5px; right: 5px;">
                        <input type="file" name="profile_image" accept="image/*" 
                               style="position: absolute; opacity: 0; width: 40px; height: 40px; cursor: pointer;" 
                               onchange="this.form.submit()">
                        <button type="button" style="background: #1565c0; color: white; border: none; border-radius: 50%; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; cursor: pointer; box-shadow: 0 2px 10px rgba(0,0,0,0.2);">
                            <i class="fas fa-camera"></i>
                        </button>
                    </form>
                </div>
                
                <h5><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h5>
                <p class="text-muted">
                    <span class="badge bg-primary"><?php echo htmlspecialchars($user['role_name']); ?></span>
                </p>
                <p class="text-muted small">
                    <i class="fas fa-info-circle me-1"></i>
                    Click the camera icon to upload a photo
                </p>
                <hr>
                <div class="text-start">
                    <p><strong><i class="fas fa-user me-2"></i>Username:</strong> <?php echo htmlspecialchars($user['username']); ?></p>
                    <p><strong><i class="fas fa-envelope me-2"></i>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                    <p><strong><i class="fas fa-clock me-2"></i>Last Login:</strong> <?php echo $user['last_login'] ? date('F d, Y h:i A', strtotime($user['last_login'])) : 'Never'; ?></p>
                    <p><strong><i class="fas fa-calendar me-2"></i>Member Since:</strong> <?php echo date('F d, Y', strtotime($user['created_at'])); ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Profile Form -->
    <div class="col-md-8">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-edit text-primary me-2"></i>Edit Profile</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">First Name <span class="text-danger">*</span></label>
                            <input type="text" name="first_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle Name</label>
                            <input type="text" name="middle_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['middle_name'] ?? ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last Name <span class="text-danger">*</span></label>
                            <input type="text" name="last_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                        </div>
                        
                        <div class="col-12">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['email']); ?>" required>
                        </div>
                    </div>
                    
                    <hr class="my-4">
                    
                    <h6 class="mb-3"><i class="fas fa-lock text-primary me-2"></i>Change Password</h6>
                    <p class="text-muted small">Leave blank if you don't want to change your password.</p>
                    
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" placeholder="Enter current password">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" placeholder="Min 6 characters">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" placeholder="Confirm new password">
                        </div>
                    </div>
                    
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Update Profile
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Add CSS for profile image -->
<style>
    .profile-image-wrapper {
        position: relative;
        display: inline-block;
    }
    .profile-image-wrapper:hover .upload-overlay {
        opacity: 1;
    }
    .upload-overlay {
        position: absolute;
        bottom: 5px;
        right: 5px;
        background: rgba(21, 101, 192, 0.9);
        color: white;
        border-radius: 50%;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        opacity: 0.7;
        transition: opacity 0.3s;
    }
    .upload-overlay:hover {
        opacity: 1;
        transform: scale(1.1);
    }
    .upload-overlay input {
        position: absolute;
        opacity: 0;
        width: 100%;
        height: 100%;
        cursor: pointer;
    }
</style>

<?php include 'includes/footer.php'; ?>