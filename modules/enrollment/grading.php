<?php
// modules/grading/index.php
// Grade management

require_once '../../config/database.php';
require_once '../../includes/auth.php';
require_once '../../includes/grading_helpers.php';

if (!hasAnyRole(['Administrator', 'Teacher'])) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Grade Management';
$current_page = 'grading';
$base_url = '../../';

// Get active school year
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");

$teacher_id = $_SESSION['user_id'];
$section_id = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;
$subject_code = isset($_GET['subject_code']) ? sanitize($_GET['subject_code']) : '';
$term = isset($_GET['term']) ? sanitize($_GET['term']) : '1st Quarter';

$selected_subject = !empty($subject_code)
    ? getRecord("SELECT subject_type FROM subjects WHERE subject_code = ?", [$subject_code])
    : null;
$subject_type = $selected_subject['subject_type'] ?? 'Languages';

// Get teacher's assigned classes
$classes = getRecords("
    SELECT ts.*, s.section_name, sub.subject_name, sub.subject_code
    FROM teacher_subjects ts
    JOIN sections s ON ts.section_id = s.section_id
    JOIN subjects sub ON ts.subject_code = sub.subject_code
    WHERE ts.teacher_id = ? AND ts.school_year_id = ?
    ORDER BY s.grade_level, s.section_name",
    [$teacher_id, $active_sy['sy_id'] ?? 0]
);

// Get students for selected class
$students = [];
$grade_data = [];
if ($section_id > 0 && !empty($subject_code)) {
    $students = getRecords("
        SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name
        FROM students s
        JOIN enrollments e ON s.student_id = e.student_id
        WHERE e.section_id = ? AND e.school_year_id = ? AND e.enrollment_status = 'Approved'
        ORDER BY s.last_name, s.first_name",
        [$section_id, $active_sy['sy_id'] ?? 0]
    );
    
    // Get existing grades
    if ($students) {
        $student_ids = array_column($students, 'student_id');
        $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
        $grade_data = getRecords("
            SELECT * FROM grades 
            WHERE student_id IN ($placeholders) 
            AND subject_code = ? AND section_id = ? AND school_year_id = ? AND term = ?",
            array_merge($student_ids, [$subject_code, $section_id, $active_sy['sy_id'] ?? 0, $term])
        );
        // Index by student_id for easy lookup
        $grade_data_indexed = [];
        foreach ($grade_data as $g) {
            $grade_data_indexed[$g['student_id']] = $g;
        }
        $grade_data = $grade_data_indexed;
    }
}

// Handle grade submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_grades'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $grades_data = $_POST['grades'] ?? [];
        $success_count = 0;
        
        foreach ($grades_data as $student_id => $grade) {
            $written_work = floatval($grade['written_work'] ?? 0);
            $performance_task = floatval($grade['performance_task'] ?? 0);
            $quarterly_assessment = floatval($grade['quarterly_assessment'] ?? 0);
            
            // Compute using the shared DepEd subject-type weights and transmutation table.
            $computed = computeQuarterGrade($subject_type, $written_work, $performance_task, $quarterly_assessment);
            $initial_grade = $computed['initial_grade'];
            $transmuted_grade = $computed['transmuted_grade'];
            $final_grade = $transmuted_grade;
            $remarks = $final_grade >= 75 ? 'Passed' : 'Failed';
            
            // Check if grade exists
            $existing = getRecord("SELECT grade_id FROM grades WHERE student_id = ? AND subject_code = ? AND section_id = ? AND school_year_id = ? AND term = ?",
                [$student_id, $subject_code, $section_id, $active_sy['sy_id'] ?? 0, $term]);
            
            if ($existing) {
                // Update
                $sql = "UPDATE grades SET 
                        written_work = ?, performance_task = ?, quarterly_assessment = ?,
                        initial_grade = ?, transmuted_grade = ?, final_grade = ?, remarks = ?,
                        updated_at = NOW()
                        WHERE grade_id = ?";
                $params = [$written_work, $performance_task, $quarterly_assessment, $initial_grade, $transmuted_grade, $final_grade, $remarks, $existing['grade_id']];
            } else {
                // Insert
                $sql = "INSERT INTO grades (student_id, subject_code, teacher_id, section_id, school_year_id, term,
                        written_work, performance_task, quarterly_assessment, initial_grade, transmuted_grade, final_grade, remarks, encoded_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $params = [
                    $student_id, $subject_code, $teacher_id, $section_id, $active_sy['sy_id'] ?? 0, $term,
                    $written_work, $performance_task, $quarterly_assessment, $initial_grade, $transmuted_grade, $final_grade, $remarks, $teacher_id
                ];
            }
            
            if (executeQuery($sql, $params)) {
                $success_count++;
            }
        }
        
        logActivity($teacher_id, 'Saved grades', 'grading', "Saved grades for subject: $subject_code, section: $section_id, term: $term");
        
        $_SESSION['success_message'] = "$success_count grades saved successfully!";
        header("Location: index.php?section_id=$section_id&subject_code=$subject_code&term=$term");
        exit;
    }
}

$weights = getSubjectWeights($subject_type);
$csrf_token = generateCSRFToken();
include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-calculator text-primary me-2"></i>Grade Management</h2>
        </div>
    </div>
</div>

<!-- Class Selection -->
<div class="card shadow-sm rounded-3 mb-4">
    <div class="card-body">
        <form method="GET" action="" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Select Class</label>
                <select name="section_id" class="form-select" onchange="this.form.submit()">
                    <option value="">Select a class...</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo $class['section_id']; ?>" <?php echo $section_id == $class['section_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class['section_name'] . ' - ' . $class['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($section_id > 0): ?>
            <div class="col-md-3">
                <label class="form-label">Subject</label>
                <select name="subject_code" class="form-select" onchange="this.form.submit()">
                    <option value="">Select subject...</option>
                    <?php foreach ($classes as $class): ?>
                        <?php if ($class['section_id'] == $section_id): ?>
                            <option value="<?php echo $class['subject_code']; ?>" <?php echo $subject_code == $class['subject_code'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['subject_name']); ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Term</label>
                <select name="term" class="form-select" onchange="this.form.submit()">
                    <?php
                    $terms = ['1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'];
                    foreach ($terms as $t):
                    ?>
                        <option value="<?php echo $t; ?>" <?php echo $term == $t ? 'selected' : ''; ?>>
                            <?php echo $t; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">&nbsp;</label>
                <a href="index.php" class="btn btn-secondary d-block">Reset</a>
            </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($section_id > 0 && !empty($subject_code) && $students): ?>
    <!-- Grade Input Form -->
    <div class="card shadow-sm rounded-3">
        <div class="card-header bg-white border-0 pt-3">
            <h5 class="mb-0">
                <i class="fas fa-edit text-primary me-2"></i>
                <?php 
                $class_info = getRecord("SELECT s.section_name, sub.subject_name FROM sections s, subjects sub WHERE s.section_id = ? AND sub.subject_code = ?", 
                    [$section_id, $subject_code]);
                ?>
                <?php echo htmlspecialchars($class_info['section_name'] ?? 'Class'); ?> - 
                <?php echo htmlspecialchars($class_info['subject_name'] ?? 'Subject'); ?>
                <span class="badge bg-secondary ms-2"><?php echo $term; ?></span>
            </h5>
            <div class="text-muted small"><?php echo count($students); ?> students</div>
        </div>
        <div class="card-body">
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                <input type="hidden" name="save_grades" value="1">
                
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Student Name</th>
                                <th style="width: 120px;">Written Works (<?php echo (int)round($weights['ww'] * 100); ?>%)</th>
                                <th style="width: 120px;">Performance Tasks (<?php echo (int)round($weights['pt'] * 100); ?>%)</th>
                                <th style="width: 120px;">Quarterly Assessment (<?php echo (int)round($weights['qa'] * 100); ?>%)</th>
                                <th style="width: 80px;">Initial Grade</th>
                                <th style="width: 80px;">Final Grade</th>
                                <th style="width: 100px;">Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; ?>
                            <?php foreach ($students as $student): ?>
                                <?php 
                                $grade = $grade_data[$student['student_id']] ?? null;
                                $ww = $grade ? $grade['written_work'] : '';
                                $pt = $grade ? $grade['performance_task'] : '';
                                $qa = $grade ? $grade['quarterly_assessment'] : '';
                                $initial = $grade ? $grade['initial_grade'] : '';
                                $final = $grade ? $grade['final_grade'] : '';
                                $remarks = $grade ? $grade['remarks'] : '';
                                ?>
                                <tr>
                                    <td><?php echo $counter++; ?></td>
                                    <td>
                                        <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?>
                                        <input type="hidden" name="grades[<?php echo $student['student_id']; ?>][student_id]" value="<?php echo $student['student_id']; ?>">
                                    </td>
                                    <td>
                                        <input type="number" name="grades[<?php echo $student['student_id']; ?>][written_work]" 
                                               class="form-control form-control-sm grade-input" 
                                               value="<?php echo $ww; ?>" min="0" max="100" step="0.01"
                                               onchange="calculateGrade(this, '<?php echo $student['student_id']; ?>')">
                                    </td>
                                    <td>
                                        <input type="number" name="grades[<?php echo $student['student_id']; ?>][performance_task]" 
                                               class="form-control form-control-sm grade-input" 
                                               value="<?php echo $pt; ?>" min="0" max="100" step="0.01"
                                               onchange="calculateGrade(this, '<?php echo $student['student_id']; ?>')">
                                    </td>
                                    <td>
                                        <input type="number" name="grades[<?php echo $student['student_id']; ?>][quarterly_assessment]" 
                                               class="form-control form-control-sm grade-input" 
                                               value="<?php echo $qa; ?>" min="0" max="100" step="0.01"
                                               onchange="calculateGrade(this, '<?php echo $student['student_id']; ?>')">
                                    </td>
                                    <td class="text-center initial-grade" id="initial-<?php echo $student['student_id']; ?>">
                                        <?php echo $initial ? number_format($initial, 2) : ''; ?>
                                    </td>
                                    <td class="text-center final-grade" id="final-<?php echo $student['student_id']; ?>">
                                        <?php echo $final ? number_format($final, 2) : ''; ?>
                                    </td>
                                    <td class="text-center remarks" id="remarks-<?php echo $student['student_id']; ?>">
                                        <?php if ($remarks): ?>
                                            <span class="badge bg-<?php echo $remarks == 'Passed' ? 'success' : 'danger'; ?>">
                                                <?php echo $remarks; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="d-flex justify-content-end gap-2 mt-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Save Grades
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function calculateGrade(input, studentId) {
        var row = input.closest('tr');
        var ww = parseFloat(row.querySelector('input[name="grades[' + studentId + '][written_work]"]').value) || 0;
        var pt = parseFloat(row.querySelector('input[name="grades[' + studentId + '][performance_task]"]').value) || 0;
        var qa = parseFloat(row.querySelector('input[name="grades[' + studentId + '][quarterly_assessment]"]').value) || 0;
        
        // Subject-specific DepEd weights
        var wwWeight = <?php echo json_encode($weights['ww']); ?>;
        var ptWeight = <?php echo json_encode($weights['pt']); ?>;
        var qaWeight = <?php echo json_encode($weights['qa']); ?>;
        
        var initial = (ww * wwWeight) + (pt * ptWeight) + (qa * qaWeight);
        var transmuted = transmuteGrade(initial);
        var remarks = transmuted >= 75 ? 'Passed' : 'Failed';
        
        document.getElementById('initial-' + studentId).textContent = initial.toFixed(2);
        document.getElementById('final-' + studentId).textContent = transmuted.toFixed(2);
        
        var remarksCell = document.getElementById('remarks-' + studentId);
        var badgeClass = remarks === 'Passed' ? 'success' : 'danger';
        remarksCell.innerHTML = '<span class="badge bg-' + badgeClass + '">' + remarks + '</span>';
    }
    
    function transmuteGrade(grade) {
        var transmutation = {
            0:60,1:60,2:60,3:60,4:60,5:60,6:61,7:61,8:61,9:62,10:62,
            11:63,12:63,13:64,14:64,15:65,16:65,17:66,18:66,19:67,20:67,
            21:68,22:68,23:69,24:69,25:70,26:70,27:71,28:71,29:72,30:72,
            31:73,32:73,33:74,34:74,35:75,36:75,37:76,38:76,39:77,40:77,
            41:78,42:78,43:79,44:79,45:80,46:80,47:81,48:81,49:82,50:82,
            51:83,52:83,53:84,54:84,55:85,56:85,57:86,58:86,59:87,60:87,
            61:88,62:88,63:89,64:89,65:90,66:90,67:91,68:91,69:92,70:92,
            71:93,72:93,73:94,74:94,75:95,76:95,77:96,78:96,79:97,80:97,
            81:98,82:98,83:99,84:99,85:100,86:100,87:100,88:100,89:100,90:100,
            91:100,92:100,93:100,94:100,95:100,96:100,97:100,98:100,99:100,100:100
        };
        var rounded = Math.round(grade);
        return transmutation[rounded] || grade;
    }
    </script>

<?php elseif ($section_id > 0 && !empty($subject_code) && !$students): ?>
    <div class="card shadow-sm rounded-3">
        <div class="card-body text-center py-5 text-muted">
            <i class="fas fa-users fa-3x d-block mb-3"></i>
            <h5>No students found for this class</h5>
            <p>Please ensure students are enrolled in this section.</p>
        </div>
    </div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>