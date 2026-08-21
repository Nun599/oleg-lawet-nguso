<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/teachers/edit.php
// Edit teacher

require_once __DIR__ . '/../../config/database.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}
require_once __DIR__ . '/../../includes/auth.php';

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Edit Teacher';
$current_page = 'teachers';
$base_url = '../../';

$teacher_id = intval($_GET['id'] ?? 0);
$errors = [];
$teacher = null;

// Get teacher data
if ($teacher_id > 0) {
    $teacher = getRecord("SELECT * FROM users WHERE user_id = ? AND role_id = 3", [$teacher_id]);
    if (!$teacher) {
        $_SESSION['error_message'] = 'Teacher not found.';
        header('Location: index.php');
        exit;
    }
} else {
    $_SESSION['error_message'] = 'Invalid teacher ID.';
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $middle_name = sanitize($_POST['middle_name'] ?? '');
        $is_active = intval($_POST['is_active'] ?? 1);
        $password = $_POST['password'] ?? '';
        
        // Validation
        if (empty($username)) $errors[] = 'Username is required.';
        if (empty($email)) $errors[] = 'Email is required.';
        if (!validateEmail($email)) $errors[] = 'Invalid email address.';
        if (empty($first_name)) $errors[] = 'First name is required.';
        if (empty($last_name)) $errors[] = 'Last name is required.';
        
        // Check duplicate username (exclude current)
        if (empty($errors)) {
            $check = getRecord("SELECT user_id FROM users WHERE username = ? AND user_id != ?", [$username, $teacher_id]);
            if ($check) $errors[] = 'Username already exists.';
        }
        
        // Check duplicate email (exclude current)
        if (empty($errors)) {
            $check = getRecord("SELECT user_id FROM users WHERE email = ? AND user_id != ?", [$email, $teacher_id]);
            if ($check) $errors[] = 'Email already exists.';
        }
        
        // If no errors, update
        if (empty($errors)) {
            if (!empty($password) && strlen($password) >= 6) {
                $hashed_password = hashPassword($password);
                $sql = "UPDATE users SET 
                        username = ?, 
                        password_hash = ?, 
                        email = ?, 
                        first_name = ?, 
                        last_name = ?, 
                        middle_name = ?, 
                        is_active = ? 
                        WHERE user_id = ?";
                $params = [$username, $hashed_password, $email, $first_name, $last_name, $middle_name, $is_active, $teacher_id];
            } else {
                $sql = "UPDATE users SET 
                        username = ?, 
                        email = ?, 
                        first_name = ?, 
                        last_name = ?, 
                        middle_name = ?, 
                        is_active = ? 
                        WHERE user_id = ?";
                $params = [$username, $email, $first_name, $last_name, $middle_name, $is_active, $teacher_id];
            }
            
            $result = executeQuery($sql, $params);
            
            if ($result) {
                logActivity($_SESSION['user_id'], 'Updated teacher', 'teachers', "Updated teacher: $last_name, $first_name");
                $_SESSION['success_message'] = 'Teacher updated successfully!';
                header('Location: index.php?success=1');
                exit;
            } else {
                $errors[] = 'Failed to update teacher. Please try again.';
            }
        }
    }
}

$csrf_token = generateCSRFToken();
include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-user-edit text-primary me-2"></i>Edit Teacher</h2>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to List
            </a>
        </div>
    </div>
</div>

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

<div class="card shadow-sm rounded-3">
    <div class="card-body">
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Username <span class="text-danger">*</span></label>
                    <input type="text" name="username" class="form-control" 
                           value="<?php echo htmlspecialchars($teacher['username']); ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Password <span class="text-muted">(Leave blank to keep current)</span></label>
                    <input type="password" name="password" class="form-control" placeholder="Enter new password (min 6 chars)">
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                    <input type="text" name="first_name" class="form-control" 
                           value="<?php echo htmlspecialchars($teacher['first_name']); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Middle Name</label>
                    <input type="text" name="middle_name" class="form-control" 
                           value="<?php echo htmlspecialchars($teacher['middle_name'] ?? ''); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" name="last_name" class="form-control" 
                           value="<?php echo htmlspecialchars($teacher['last_name']); ?>" required>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" 
                           value="<?php echo htmlspecialchars($teacher['email']); ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="is_active" class="form-select">
                        <option value="1" <?php echo $teacher['is_active'] ? 'selected' : ''; ?>>Active</option>
                        <option value="0" <?php echo !$teacher['is_active'] ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>
            
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="index.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Update Teacher
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>