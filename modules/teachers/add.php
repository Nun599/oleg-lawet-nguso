<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/teachers/add.php
// Add new teacher

require_once __DIR__ . '/../../config/database.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}
require_once __DIR__ . '/../../includes/auth.php';

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Add Teacher';
$current_page = 'teachers';
$base_url = '../../';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $username = sanitize($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $email = sanitize($_POST['email'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $middle_name = sanitize($_POST['middle_name'] ?? '');
        
        // ✅ BAGONG MGA FIELD PARA SA DEPED TEACHER QUALIFICATION
        $specialization = sanitize($_POST['specialization'] ?? '');
        $prc_license_number = sanitize($_POST['prc_license_number'] ?? '');
        $years_experience = (int)($_POST['years_experience'] ?? 0);
        $qualification_status = sanitize($_POST['qualification_status'] ?? 'Pending');
        
        // Validation
        if (empty($username)) $errors[] = 'Username is required.';
        if (empty($password) || strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
        if (empty($email)) $errors[] = 'Email is required.';
        if (!validateEmail($email)) $errors[] = 'Invalid email address.';
        if (empty($first_name)) $errors[] = 'First name is required.';
        if (empty($last_name)) $errors[] = 'Last name is required.';
        if (empty($specialization)) $errors[] = 'Specialization is required.';
        
        // Check duplicate username
        if (empty($errors)) {
            $check = getRecord("SELECT user_id FROM users WHERE username = ?", [$username]);
            if ($check) $errors[] = 'Username already exists.';
        }
        
        // Check duplicate email
        if (empty($errors)) {
            $check = getRecord("SELECT user_id FROM users WHERE email = ?", [$email]);
            if ($check) $errors[] = 'Email already exists.';
        }
        
        // If no errors, insert
        if (empty($errors)) {
            $hashed_password = hashPassword($password);
            
            // ✅ UPDATED SQL WITH ALL DEPED FIELDS
            $sql = "INSERT INTO users (
                        username, password_hash, email, first_name, last_name, middle_name,
                        specialization, prc_license_number, years_experience, qualification_status,
                        role_id, is_active
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $params = [
                $username, 
                $hashed_password, 
                $email, 
                $first_name, 
                $last_name, 
                $middle_name,
                $specialization,
                $prc_license_number,
                $years_experience,
                $qualification_status,
                3,  // role_id = Teacher
                1   // is_active = 1
            ];
            $result = executeQuery($sql, $params);
            
            if ($result) {
                logActivity($_SESSION['user_id'], 'Added teacher', 'teachers', "Added teacher: $last_name, $first_name ($specialization)");
                $_SESSION['success_message'] = 'Teacher added successfully!';
                header('Location: index.php?success=1');
                exit;
            } else {
                $errors[] = 'Failed to add teacher. Please try again.';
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
            <h2><i class="fas fa-user-plus text-primary me-2"></i>Add Teacher</h2>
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
                <!-- ============================================ -->
                <!-- SECTION 1: ACCOUNT INFORMATION                -->
                <!-- ============================================ -->
                <div class="col-12">
                    <h5 class="border-bottom pb-2 mb-3"><i class="fas fa-user-circle text-primary me-2"></i>Account Information</h5>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Username <span class="text-danger">*</span></label>
                    <input type="text" name="username" class="form-control" placeholder="Enter username"
                        value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Password <span class="text-danger">*</span></label>
                    <input type="password" name="password" class="form-control"
                        placeholder="Enter password (min 6 chars)" required>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                    <input type="text" name="first_name" class="form-control" placeholder="Enter first name"
                        value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Middle Name</label>
                    <input type="text" name="middle_name" class="form-control" placeholder="Enter middle name"
                        value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" name="last_name" class="form-control" placeholder="Enter last name"
                        value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" required>
                </div>
                
                <div class="col-12">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" placeholder="Enter email address"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
                
                <!-- ============================================ -->
                <!-- SECTION 2: DEPED TEACHER QUALIFICATIONS      -->
                <!-- ============================================ -->
                <div class="col-12 mt-3">
                    <h5 class="border-bottom pb-2 mb-3"><i class="fas fa-graduation-cap text-success me-2"></i>DepEd Teacher Qualifications</h5>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Specialization/Major <span class="text-danger">*</span></label>
                    <select name="specialization" class="form-select" required>
                        <option value="">-- Select Specialization --</option>
                        <option value="Mathematics" <?php echo (($_POST['specialization'] ?? '') == 'Mathematics') ? 'selected' : ''; ?>>Mathematics</option>
                        <option value="English" <?php echo (($_POST['specialization'] ?? '') == 'English') ? 'selected' : ''; ?>>English</option>
                        <option value="Science" <?php echo (($_POST['specialization'] ?? '') == 'Science') ? 'selected' : ''; ?>>Science</option>
                        <option value="Filipino" <?php echo (($_POST['specialization'] ?? '') == 'Filipino') ? 'selected' : ''; ?>>Filipino</option>
                        <option value="Social Studies" <?php echo (($_POST['specialization'] ?? '') == 'Social Studies') ? 'selected' : ''; ?>>Social Studies</option>
                        <option value="MAPEH" <?php echo (($_POST['specialization'] ?? '') == 'MAPEH') ? 'selected' : ''; ?>>MAPEH</option>
                        <option value="TLE" <?php echo (($_POST['specialization'] ?? '') == 'TLE') ? 'selected' : ''; ?>>TLE</option>
                        <option value="ICT" <?php echo (($_POST['specialization'] ?? '') == 'ICT') ? 'selected' : ''; ?>>ICT</option>
                        <option value="ESP" <?php echo (($_POST['specialization'] ?? '') == 'ESP') ? 'selected' : ''; ?>>ESP</option>
                        <option value="Values Education" <?php echo (($_POST['specialization'] ?? '') == 'Values Education') ? 'selected' : ''; ?>>Values Education</option>
                        <option value="Physical Education" <?php echo (($_POST['specialization'] ?? '') == 'Physical Education') ? 'selected' : ''; ?>>Physical Education</option>
                        <option value="Music" <?php echo (($_POST['specialization'] ?? '') == 'Music') ? 'selected' : ''; ?>>Music</option>
                        <option value="Arts" <?php echo (($_POST['specialization'] ?? '') == 'Arts') ? 'selected' : ''; ?>>Arts</option>
                        <option value="Health" <?php echo (($_POST['specialization'] ?? '') == 'Health') ? 'selected' : ''; ?>>Health</option>
                        <option value="Computer" <?php echo (($_POST['specialization'] ?? '') == 'Computer') ? 'selected' : ''; ?>>Computer</option>
                        <option value="Research" <?php echo (($_POST['specialization'] ?? '') == 'Research') ? 'selected' : ''; ?>>Research</option>
                        <option value="Statistics" <?php echo (($_POST['specialization'] ?? '') == 'Statistics') ? 'selected' : ''; ?>>Statistics</option>
                        <option value="General Education" <?php echo (($_POST['specialization'] ?? '') == 'General Education') ? 'selected' : ''; ?>>General Education</option>
                    </select>
                    <small class="text-muted">Base sa TOR at PRC license ng guro</small>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">PRC License Number</label>
                    <input type="text" name="prc_license_number" class="form-control" placeholder="Enter PRC license number"
                        value="<?php echo htmlspecialchars($_POST['prc_license_number'] ?? ''); ?>">
                    <small class="text-muted">Optional but recommended</small>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Years of Teaching Experience</label>
                    <input type="number" name="years_experience" class="form-control" placeholder="0" min="0"
                        value="<?php echo htmlspecialchars($_POST['years_experience'] ?? 0); ?>">
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Qualification Status</label>
                    <select name="qualification_status" class="form-select">
                        <option value="Pending" <?php echo (($_POST['qualification_status'] ?? '') == 'Pending') ? 'selected' : ''; ?>>Pending</option>
                        <option value="Qualified" <?php echo (($_POST['qualification_status'] ?? '') == 'Qualified') ? 'selected' : ''; ?>>Qualified</option>
                        <option value="Not Qualified" <?php echo (($_POST['qualification_status'] ?? '') == 'Not Qualified') ? 'selected' : ''; ?>>Not Qualified</option>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Preferred Grade Level</label>
                    <select name="grade_level" class="form-select">
                        <option value="">-- Select Grade Level --</option>
                        <option value="Elementary" <?php echo (($_POST['grade_level'] ?? '') == 'Elementary') ? 'selected' : ''; ?>>Elementary</option>
                        <option value="Junior High School" <?php echo (($_POST['grade_level'] ?? '') == 'Junior High School') ? 'selected' : ''; ?>>Junior High School</option>
                        <option value="Senior High School" <?php echo (($_POST['grade_level'] ?? '') == 'Senior High School') ? 'selected' : ''; ?>>Senior High School</option>
                    </select>
                </div>
            </div>
            
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="index.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Save Teacher
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>