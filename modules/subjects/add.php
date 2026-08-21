<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/subjects/add.php
// Add new subject with strand support

require_once __DIR__ . '/../../config/database.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}
require_once __DIR__ . '/../../includes/auth.php';

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Add Subject';
$current_page = 'subjects';
$base_url = '../../';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $subject_code = strtoupper(sanitize($_POST['subject_code'] ?? ''));
        $subject_name = sanitize($_POST['subject_name'] ?? '');
        $description = sanitize($_POST['description'] ?? '');
        $grade_level = sanitize($_POST['grade_level'] ?? '');
        $strand = sanitize($_POST['strand'] ?? '');
        
        // Validation
        if (empty($subject_code)) $errors[] = 'Subject code is required.';
        if (empty($subject_name)) $errors[] = 'Subject name is required.';
        if (empty($grade_level)) $errors[] = 'Grade level is required.';
        
        // If Grade 11 or 12, strand is required
        if (($grade_level === 'Grade 11' || $grade_level === 'Grade 12') && empty($strand)) {
            $errors[] = 'Strand is required for Grade 11 and 12 subjects.';
        }
        
        // Check duplicate subject code
        if (empty($errors)) {
            $check = getRecord("SELECT subject_code FROM subjects WHERE subject_code = ?", [$subject_code]);
            if ($check) $errors[] = 'Subject code already exists.';
        }
        
        // If no errors, insert
        if (empty($errors)) {
            $sql = "INSERT INTO subjects (subject_code, subject_name, description, grade_level, strand, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            
            $params = [$subject_code, $subject_name, $description, $grade_level, $strand, 1];
            $result = executeQuery($sql, $params);
            
            if ($result) {
                logActivity($_SESSION['user_id'], 'Added subject', 'subjects', "Added subject: $subject_code - $subject_name (Grade: $grade_level, Strand: $strand)");
                $_SESSION['success_message'] = 'Subject added successfully!';
                header('Location: index.php?success=1');
                exit;
            } else {
                $errors[] = 'Failed to add subject. Please try again.';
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
            <h2><i class="fas fa-book-open text-primary me-2"></i>Add Subject</h2>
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
                <div class="col-md-4">
                    <label class="form-label">Subject Code <span class="text-danger">*</span></label>
                    <input type="text" name="subject_code" class="form-control" placeholder="e.g., MATH101" value="<?php echo htmlspecialchars($_POST['subject_code'] ?? ''); ?>" required>
                    <small class="text-muted">Unique identifier for the subject.</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Subject Name <span class="text-danger">*</span></label>
                    <input type="text" name="subject_name" class="form-control" placeholder="Enter subject name" value="<?php echo htmlspecialchars($_POST['subject_name'] ?? ''); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Grade Level <span class="text-danger">*</span></label>
                    <select name="grade_level" class="form-select" required id="gradeLevelSelect">
                        <option value="">Select Grade Level</option>
                        <?php
                        $grades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
                        foreach ($grades as $grade):
                        ?>
                            <option value="<?php echo $grade; ?>" <?php echo ($_POST['grade_level'] ?? '') == $grade ? 'selected' : ''; ?>>
                                <?php echo $grade; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-4" id="strandDiv" style="display: <?php echo (isset($_POST['grade_level']) && ($_POST['grade_level'] === 'Grade 11' || $_POST['grade_level'] === 'Grade 12')) ? 'block' : 'none'; ?>;">
                    <label class="form-label">Strand (for SHS) <span class="text-danger" id="strandRequired">*</span></label>
                    <select name="strand" class="form-select">
                        <option value="">Select Strand</option>
                        <option value="GAS" <?php echo ($_POST['strand'] ?? '') == 'GAS' ? 'selected' : ''; ?>>GAS - General Academic Strand</option>
                        <option value="HUMSS" <?php echo ($_POST['strand'] ?? '') == 'HUMSS' ? 'selected' : ''; ?>>HUMSS - Humanities and Social Sciences</option>
                    </select>
                    <small class="text-muted">Only GAS and HUMSS strands are available.</small>
                </div>
                
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Enter subject description"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>
            </div>
            
            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="index.php" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Save Subject
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Show/hide strand based on grade level
document.getElementById('gradeLevelSelect').addEventListener('change', function() {
    var strandDiv = document.getElementById('strandDiv');
    var strandRequired = document.getElementById('strandRequired');
    if (this.value === 'Grade 11' || this.value === 'Grade 12') {
        strandDiv.style.display = 'block';
        strandRequired.style.display = 'inline';
    } else {
        strandDiv.style.display = 'none';
        strandRequired.style.display = 'none';
    }
});
</script>

<?php include '../../includes/footer.php'; ?>