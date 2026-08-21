<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/students/edit.php
// Edit student details with strand support - UPDATE SECTION COUNT

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Edit Student';
$current_page = 'students';
$base_url = BASE_URL;

$student_id = intval($_GET['id'] ?? 0);
if ($student_id <= 0) {
    header('Location: index.php');
    exit;
}

// Get student data
$student = getRecord("SELECT * FROM students WHERE student_id = ? AND is_active = 1", [$student_id]);
if (!$student) {
    header('Location: index.php');
    exit;
}

$errors = [];
$success = false;

// Get sections with strand info
$sections = getRecords("SELECT section_id, section_name, grade_level, strand, is_senior_high FROM sections WHERE is_active = 1 ORDER BY grade_level, section_name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $lrn = sanitize($_POST['lrn'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $middle_name = sanitize($_POST['middle_name'] ?? '');
        $birth_date = sanitize($_POST['birth_date'] ?? '');
        $gender = sanitize($_POST['gender'] ?? '');
        $contact_number = sanitize($_POST['contact_number'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $address = sanitize($_POST['address'] ?? '');
        $guardian_name = sanitize($_POST['guardian_name'] ?? '');
        $guardian_contact = sanitize($_POST['guardian_contact'] ?? '');
        $grade_level = sanitize($_POST['grade_level'] ?? '');
        $strand = sanitize($_POST['strand'] ?? '');
        $section_id = !empty($_POST['section_id']) ? intval($_POST['section_id']) : null;
        $enrollment_status = sanitize($_POST['enrollment_status'] ?? '');
        
        // Validation
        if (empty($lrn)) $errors[] = 'LRN is required.';
        if (strlen($lrn) > 12) $errors[] = 'LRN must not exceed 12 characters.';
        if (empty($first_name)) $errors[] = 'First name is required.';
        if (empty($last_name)) $errors[] = 'Last name is required.';
        if (empty($birth_date)) $errors[] = 'Birth date is required.';
        if (empty($gender)) $errors[] = 'Gender is required.';
        if (empty($grade_level)) $errors[] = 'Grade level is required.';
        
        // If Grade 11 or 12, strand is required
        if (($grade_level === 'Grade 11' || $grade_level === 'Grade 12') && empty($strand)) {
            $errors[] = 'Strand is required for Grade 11 and 12 students.';
        }
        
        if (!empty($email) && !validateEmail($email)) $errors[] = 'Invalid email address.';
        
        // Check duplicate LRN (excluding current student)
        if (empty($errors)) {
            $check = getRecord("SELECT student_id FROM students WHERE lrn = ? AND student_id != ?", [$lrn, $student_id]);
            if ($check) {
                $errors[] = 'LRN already exists in the system.';
            }
        }
        
        // If no errors, update
        if (empty($errors)) {
            // Get the old section_id before update
            $old_section_id = $student['section_id'];
            $old_enrollment_status = $student['enrollment_status'];
            
            $sql = "UPDATE students SET 
                    lrn = ?, first_name = ?, last_name = ?, middle_name = ?, 
                    birth_date = ?, gender = ?, contact_number = ?, email = ?, 
                    address = ?, guardian_name = ?, guardian_contact = ?, 
                    grade_level = ?, strand = ?, section_id = ?, enrollment_status = ? 
                    WHERE student_id = ?";
            
            $params = [
                $lrn, $first_name, $last_name, $middle_name, $birth_date, $gender,
                $contact_number, $email, $address, $guardian_name, $guardian_contact,
                $grade_level, $strand, $section_id, $enrollment_status, $student_id
            ];
            
            $result = executeQuery($sql, $params);
            
            if ($result) {
                // ✅ UPDATE SECTION ENROLLMENT COUNTS - FIX SECTION CHANGE
                
                // If section changed and student was enrolled
                if ($old_section_id != $section_id && $enrollment_status == 'Enrolled') {
                    // Decrement old section count
                    if ($old_section_id) {
                        $old_section = getRecord("SELECT current_enrollment FROM sections WHERE section_id = ?", [$old_section_id]);
                        if ($old_section && $old_section['current_enrollment'] > 0) {
                            executeQuery("UPDATE sections SET current_enrollment = current_enrollment - 1 WHERE section_id = ?", [$old_section_id]);
                        }
                    }
                    
                    // Increment new section count
                    if ($section_id) {
                        executeQuery("UPDATE sections SET current_enrollment = current_enrollment + 1 WHERE section_id = ?", [$section_id]);
                    }
                }
                
                logActivity($_SESSION['user_id'], 'Updated student', 'students', "Updated student: $last_name, $first_name (ID: $student_id)");
                $_SESSION['success_message'] = 'Student updated successfully!';
                header('Location: index.php?success=1');
                exit;
            } else {
                $errors[] = 'Failed to update student. Please try again.';
            }
        }
    }
}

$csrf_token = generateCSRFToken();
include '../../includes/header.php';
?>

<!-- Rest of the HTML remains the same -->
<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-user-edit text-primary me-2"></i>Edit Student</h2>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to List
            </a>
        </div>
    </div>
</div>

<!-- Display errors -->
<?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fas fa-exclamation-circle me-2"></i>
        <strong>Please fix the following errors:</strong>
        <ul class="mb-0 mt-2">
            <?php foreach ($errors as $error): ?>
                <li><?php echo $error; ?></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Edit Student Form -->
<div class="card shadow-sm rounded-3">
    <div class="card-body">
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            
            <!-- Personal Information -->
            <h5 class="mb-3 text-primary"><i class="fas fa-user me-2"></i>Personal Information</h5>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">LRN <span class="text-danger">*</span></label>
                    <input type="text" name="lrn" class="form-control" placeholder="Enter LRN" value="<?php echo htmlspecialchars($student['lrn']); ?>" maxlength="12" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                    <input type="text" name="first_name" class="form-control" placeholder="Enter first name" value="<?php echo htmlspecialchars($student['first_name']); ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Middle Name</label>
                    <input type="text" name="middle_name" class="form-control" placeholder="Enter middle name" value="<?php echo htmlspecialchars($student['middle_name'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" name="last_name" class="form-control" placeholder="Enter last name" value="<?php echo htmlspecialchars($student['last_name']); ?>" required>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Birth Date <span class="text-danger">*</span></label>
                    <input type="date" name="birth_date" class="form-control" value="<?php echo htmlspecialchars($student['birth_date']); ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Gender <span class="text-danger">*</span></label>
                    <select name="gender" class="form-select" required>
                        <option value="">Select Gender</option>
                        <option value="Male" <?php echo $student['gender'] == 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?php echo $student['gender'] == 'Female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Contact Number</label>
                    <input type="text" name="contact_number" class="form-control" placeholder="Enter contact number" value="<?php echo htmlspecialchars($student['contact_number'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" placeholder="Enter email address" value="<?php echo htmlspecialchars($student['email'] ?? ''); ?>">
                </div>
                
                <div class="col-12">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control" rows="2" placeholder="Enter complete address"><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea>
                </div>
            </div>
            
            <!-- Guardian Information -->
            <h5 class="mb-3 text-primary"><i class="fas fa-user-friends me-2"></i>Guardian Information</h5>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label">Guardian Name</label>
                    <input type="text" name="guardian_name" class="form-control" placeholder="Enter guardian's full name" value="<?php echo htmlspecialchars($student['guardian_name'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Guardian Contact</label>
                    <input type="text" name="guardian_contact" class="form-control" placeholder="Enter guardian's contact number" value="<?php echo htmlspecialchars($student['guardian_contact'] ?? ''); ?>">
                </div>
            </div>
            
            <!-- Academic Information -->
            <h5 class="mb-3 text-primary"><i class="fas fa-graduation-cap me-2"></i>Academic Information</h5>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">Grade Level <span class="text-danger">*</span></label>
                    <select name="grade_level" class="form-select" required id="gradeLevelSelect">
                        <option value="">Select Grade Level</option>
                        <?php
                        $grades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
                        foreach ($grades as $grade):
                        ?>
                            <option value="<?php echo $grade; ?>" <?php echo $student['grade_level'] == $grade ? 'selected' : ''; ?>>
                                <?php echo $grade; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3" id="strandDiv" style="display: <?php echo ($student['grade_level'] === 'Grade 11' || $student['grade_level'] === 'Grade 12') ? 'block' : 'none'; ?>;">
                    <label class="form-label">Strand (for SHS) <span class="text-danger">*</span></label>
                    <select name="strand" class="form-select">
                        <option value="">Select Strand</option>
                        <option value="GAS" <?php echo ($student['strand'] ?? '') == 'GAS' ? 'selected' : ''; ?>>GAS - General Academic Strand</option>
                        <option value="HUMSS" <?php echo ($student['strand'] ?? '') == 'HUMSS' ? 'selected' : ''; ?>>HUMSS - Humanities and Social Sciences</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Section</label>
                    <select name="section_id" class="form-select">
                        <option value="">Select Section</option>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?php echo $sec['section_id']; ?>" <?php echo $student['section_id'] == $sec['section_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sec['section_name']); ?>
                                <?php if ($sec['is_senior_high']): ?>
                                    (<?php echo htmlspecialchars($sec['strand']); ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Enrollment Status</label>
                    <select name="enrollment_status" class="form-select">
                        <option value="Pending" <?php echo ($student['enrollment_status'] ?? '') == 'Pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="Enrolled" <?php echo ($student['enrollment_status'] ?? '') == 'Enrolled' ? 'selected' : ''; ?>>Enrolled</option>
                        <option value="Transferred" <?php echo ($student['enrollment_status'] ?? '') == 'Transferred' ? 'selected' : ''; ?>>Transferred</option>
                        <option value="Graduated" <?php echo ($student['enrollment_status'] ?? '') == 'Graduated' ? 'selected' : ''; ?>>Graduated</option>
                    </select>
                </div>
            </div>
            
            <div class="d-flex justify-content-end gap-2">
                <a href="index.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Update Student
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Show/hide strand based on grade level
document.getElementById('gradeLevelSelect').addEventListener('change', function() {
    var strandDiv = document.getElementById('strandDiv');
    if (this.value === 'Grade 11' || this.value === 'Grade 12') {
        strandDiv.style.display = 'block';
    } else {
        strandDiv.style.display = 'none';
    }
});
</script>

<?php include '../../includes/footer.php'; ?>