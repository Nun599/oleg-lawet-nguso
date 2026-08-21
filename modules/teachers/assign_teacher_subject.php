<?php
// modules/teachers/assign_subject.php
// I-assign ang teacher sa subjects at sections

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Assign Teacher Subject';
$current_page = 'teachers';
$base_url = '../../';
$errors = [];
$success = false;

// Kunin ang listahan ng teachers (role_id = 3)
$teachers = getRecords("SELECT user_id, first_name, last_name, specialization 
                        FROM users 
                        WHERE role_id = 3 AND is_active = 1 
                        ORDER BY last_name, first_name");

// Kunin ang listahan ng subjects
$subjects = getRecords("SELECT subject_code, subject_name, grade_level 
                        FROM subjects 
                        WHERE is_active = 1 
                        ORDER BY grade_level, subject_name");

// Kunin ang listahan ng sections
$sections = getRecords("SELECT section_id, section_name, grade_level, strand 
                        FROM sections 
                        WHERE is_active = 1 
                        ORDER BY grade_level, section_name");

// Kunin ang active school year
$active_sy = getRecord("SELECT sy_id, sy_name FROM school_years WHERE is_active = 1");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $teacher_id = $_POST['teacher_id'] ?? 0;
    $subject_code = $_POST['subject_code'] ?? '';
    $section_id = $_POST['section_id'] ?? 0;
    $school_year_id = $active_sy['sy_id'] ?? 0;
    
    // Validation
    if (empty($teacher_id)) $errors[] = 'Please select a teacher.';
    if (empty($subject_code)) $errors[] = 'Please select a subject.';
    if (empty($section_id)) $errors[] = 'Please select a section.';
    if (empty($school_year_id)) $errors[] = 'No active school year found.';
    
    // Check if duplicate
    if (empty($errors)) {
        $check = getRecord("SELECT ts_id FROM teacher_subjects 
                           WHERE teacher_id = ? AND subject_code = ? 
                           AND section_id = ? AND school_year_id = ?", 
                           [$teacher_id, $subject_code, $section_id, $school_year_id]);
        if ($check) {
            $errors[] = 'This teacher is already assigned to this subject and section.';
        }
    }
    
    // If no errors, insert
    if (empty($errors)) {
        $sql = "INSERT INTO teacher_subjects (teacher_id, subject_code, section_id, school_year_id) 
                VALUES (?, ?, ?, ?)";
        $result = executeQuery($sql, [$teacher_id, $subject_code, $section_id, $school_year_id]);
        
        if ($result) {
            $teacher = getRecord("SELECT first_name, last_name FROM users WHERE user_id = ?", [$teacher_id]);
            logActivity($_SESSION['user_id'], 'Assigned subject to teacher', 'teachers', 
                       "Assigned $subject_code to {$teacher['first_name']} {$teacher['last_name']}");
            $success = true;
            $_SESSION['success_message'] = 'Subject assigned successfully!';
        } else {
            $errors[] = 'Failed to assign subject. Please try again.';
        }
    }
}

$csrf_token = generateCSRFToken();
include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-chalkboard-teacher text-primary me-2"></i>Assign Subject to Teacher</h2>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Teachers
            </a>
        </div>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i>Subject assigned successfully!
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

<div class="card shadow-sm rounded-3">
    <div class="card-body">
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Select Teacher <span class="text-danger">*</span></label>
                    <select name="teacher_id" class="form-select" required>
                        <option value="">-- Select Teacher --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['user_id']; ?>">
                                <?php echo htmlspecialchars($teacher['last_name'] . ', ' . $teacher['first_name']); ?>
                                <?php if (!empty($teacher['specialization'])): ?>
                                    (<?php echo htmlspecialchars($teacher['specialization']); ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Subject <span class="text-danger">*</span></label>
                    <select name="subject_code" class="form-select" required>
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($subjects as $subject): ?>
                            <option value="<?php echo $subject['subject_code']; ?>">
                                <?php echo htmlspecialchars($subject['subject_code'] . ' - ' . $subject['subject_name']); ?>
                                (<?php echo htmlspecialchars($subject['grade_level']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Section <span class="text-danger">*</span></label>
                    <select name="section_id" class="form-select" required>
                        <option value="">-- Select Section --</option>
                        <?php foreach ($sections as $section): ?>
                            <option value="<?php echo $section['section_id']; ?>">
                                <?php echo htmlspecialchars($section['section_name']); ?>
                                (<?php echo htmlspecialchars($section['grade_level']); ?>
                                <?php echo !empty($section['strand']) ? '- ' . $section['strand'] : ''; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">School Year</label>
                    <input type="text" class="form-control" value="<?php echo $active_sy['sy_name'] ?? 'No Active SY'; ?>" disabled>
                    <input type="hidden" name="school_year_id" value="<?php echo $active_sy['sy_id'] ?? 0; ?>">
                </div>
            </div>
            
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="index.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Assign Subject
                </button>
            </div>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>