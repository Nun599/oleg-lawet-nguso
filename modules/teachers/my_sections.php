<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/teachers/my_sections.php
// Teacher's My Sections - Grade Level → Sections → Students

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/grading_helpers.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

// Only Teachers can access this
if (!hasRole('Teacher')) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'My Sections';
$current_page = 'teachers';
$base_url = '../../';

$teacher_id = $_SESSION['user_id'];
$selected_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$selected_section = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;
$selected_subject = isset($_GET['subject_code']) ? sanitize($_GET['subject_code']) : '';
$term = isset($_GET['term']) ? sanitize($_GET['term']) : '1st Quarter';

// Get active school year
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");
$school_year_id = $active_sy ? $active_sy['sy_id'] : 0;

// Get teacher info
$teacher = getRecord("SELECT * FROM users WHERE user_id = ?", [$teacher_id]);

// ============================================================
// GET ALL SECTIONS ASSIGNED TO THIS TEACHER WITH ACTUAL ENROLLMENT COUNT
// ============================================================
$my_sections = getRecords("
    SELECT DISTINCT s.section_id, s.section_name, s.grade_level, s.strand, s.capacity, s.current_enrollment,
           CONCAT(adv.last_name, ', ', adv.first_name) AS adviser_name,
           (SELECT COUNT(*) FROM enrollments e 
            WHERE e.section_id = s.section_id 
            AND e.school_year_id = ? 
            AND e.enrollment_status = 'Approved') as actual_enrollment
    FROM sections s
    JOIN teacher_subjects ts ON s.section_id = ts.section_id
    LEFT JOIN users adv ON s.adviser_id = adv.user_id
    WHERE s.is_active = 1 
    AND ts.teacher_id = ?
    AND ts.school_year_id = ?
    ORDER BY s.grade_level, s.section_name
", [$school_year_id, $teacher_id, $school_year_id]);

// Group sections by grade level
$sections_by_grade = [];
foreach ($my_sections as $sec) {
    $sections_by_grade[$sec['grade_level']][] = $sec;
}

// ============================================================
// GET SECTIONS FOR SELECTED GRADE
// ============================================================
$filtered_sections = [];
if ($selected_grade) {
    $filtered_sections = $sections_by_grade[$selected_grade] ?? [];
}

// ============================================================
// GET SUBJECTS FOR SELECTED SECTION
// ============================================================
$section_subjects = [];
$section_info = null;
$section_students = [];
$grade_data = [];

if ($selected_section > 0) {
    $section_info = getRecord("
        SELECT sec.*, CONCAT(adv.last_name, ', ', adv.first_name) AS adviser_name
        FROM sections sec
        LEFT JOIN users adv ON sec.adviser_id = adv.user_id
        WHERE sec.section_id = ?
    ", [$selected_section]);
    
    if ($section_info) {
        // Get subjects assigned to this teacher for this section
        $section_subjects = getRecords("
            SELECT ts.*, sub.subject_name, sub.subject_code, sub.subject_type
            FROM teacher_subjects ts
            JOIN subjects sub ON ts.subject_code = sub.subject_code
            WHERE ts.teacher_id = ? 
            AND ts.section_id = ? 
            AND ts.school_year_id = ?
            ORDER BY sub.subject_name
        ", [$teacher_id, $selected_section, $school_year_id]);
        
        // Get students enrolled in this section
        $section_students = getRecords("
            SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name, 
                   s.grade_level, s.strand, s.email, s.contact_number,
                   e.enrollment_id, e.enrollment_status
            FROM students s
            JOIN enrollments e ON s.student_id = e.student_id
            WHERE e.section_id = ? 
            AND e.school_year_id = ?
            AND e.enrollment_status = 'Approved'
            AND s.is_active = 1
            ORDER BY s.last_name, s.first_name
        ", [$selected_section, $school_year_id]);
        
        // Get existing grades for these students
        if (!empty($section_students) && !empty($selected_subject)) {
            $student_ids = array_column($section_students, 'student_id');
            $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
            $grade_data_raw = getRecords("
                SELECT * FROM grades 
                WHERE student_id IN ($placeholders) 
                AND subject_code = ? 
                AND section_id = ? 
                AND school_year_id = ? 
                AND term = ?
            ", array_merge($student_ids, [$selected_subject, $selected_section, $school_year_id, $term]));
            
            $grade_data = [];
            foreach ($grade_data_raw as $g) {
                $grade_data[$g['student_id']] = $g;
            }
        }
    }
}

// ============================================================
// HANDLE GRADE SUBMISSION
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_grades'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = 'Invalid security token.';
    } else {
        $grades_data = $_POST['grades'] ?? [];
        $success_count = 0;
        $error_count = 0;
        
        // Get subject type
        $subject_type = 'Languages';
        foreach ($section_subjects as $subj) {
            if ($subj['subject_code'] == $selected_subject) {
                $subject_type = $subj['subject_type'] ?? 'Languages';
                break;
            }
        }
        
        foreach ($grades_data as $student_id => $grade) {
            $written_work = floatval($grade['written_work'] ?? 0);
            $performance_task = floatval($grade['performance_task'] ?? 0);
            $quarterly_assessment = floatval($grade['quarterly_assessment'] ?? 0);
            
            $computed = computeQuarterGrade($subject_type, $written_work, $performance_task, $quarterly_assessment);
            $initial_grade = $computed['initial_grade'];
            $transmuted_grade = $computed['transmuted_grade'];
            $final_grade = $transmuted_grade;
            $remarks = getPassFailRemark($final_grade);
            
            $existing = getRecord("SELECT grade_id FROM grades WHERE student_id = ? AND subject_code = ? AND section_id = ? AND school_year_id = ? AND term = ?",
                [$student_id, $selected_subject, $selected_section, $school_year_id, $term]);
            
            if ($existing) {
                $sql = "UPDATE grades SET 
                        written_work = ?, performance_task = ?, quarterly_assessment = ?,
                        initial_grade = ?, transmuted_grade = ?, final_grade = ?, remarks = ?,
                        updated_at = NOW()
                        WHERE grade_id = ?";
                $params = [$written_work, $performance_task, $quarterly_assessment, $initial_grade, $transmuted_grade, $final_grade, $remarks, $existing['grade_id']];
            } else {
                $sql = "INSERT INTO grades (student_id, subject_code, teacher_id, section_id, school_year_id, term,
                        written_work, performance_task, quarterly_assessment, initial_grade, transmuted_grade, final_grade, remarks, encoded_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $params = [
                    $student_id, $selected_subject, $teacher_id, $selected_section, $school_year_id, $term,
                    $written_work, $performance_task, $quarterly_assessment, $initial_grade, $transmuted_grade, $final_grade, $remarks, $teacher_id
                ];
            }
            
            if (executeQuery($sql, $params)) {
                $success_count++;
            } else {
                $error_count++;
            }
        }
        
        logActivity($teacher_id, 'Saved grades', 'grading', "Saved grades for subject: $selected_subject, section: $selected_section, term: $term");
        
        $_SESSION['success_message'] = $success_count . ' grades saved successfully!';
        if ($error_count > 0) {
            $_SESSION['error_message'] = $error_count . ' grades failed to save.';
        }
        
        header("Location: my_sections.php?grade=" . urlencode($selected_grade) . "&section_id=" . $selected_section . "&subject_code=" . urlencode($selected_subject) . "&term=" . urlencode($term));
        exit;
    }
}

$csrf_token = generateCSRFToken();
include '../../includes/header.php';
?>

<style>
    .grade-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-radius: 12px;
        overflow: hidden;
    }
    .grade-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.12) !important;
    }
    .grade-card .card-body {
        padding: 25px 20px;
    }
    .grade-card .grade-icon {
        font-size: 32px;
        margin-bottom: 10px;
    }
    .grade-card .grade-label {
        font-size: 18px;
        font-weight: 600;
    }
    .grade-card .section-count {
        font-size: 13px;
        color: #888;
    }
    .grade-card.active {
        border: 3px solid #1565c0;
        background: #e3f2fd;
    }
    .grade-card.active .grade-label {
        color: #1565c0;
    }
    .section-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-radius: 10px;
    }
    .section-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 15px rgba(0,0,0,0.1) !important;
    }
    .section-card.active {
        border: 2px solid #1565c0;
        background: #f5f9ff;
    }
    .section-card .section-name {
        font-weight: 600;
        font-size: 16px;
    }
    .grade-input {
        width: 100px;
    }
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="fas fa-chalkboard-teacher text-primary me-2"></i>My Sections</h2>
                <span class="text-muted">
                    <strong>Teacher:</strong> <?php echo htmlspecialchars($teacher['first_name'] . ' ' . $teacher['last_name']); ?>
                    <?php if (!empty($teacher['specialization'])): ?>
                        <span class="badge bg-info ms-2"><?php echo htmlspecialchars($teacher['specialization']); ?></span>
                    <?php endif; ?>
                </span>
            </div>
            <a href="<?php echo BASE_URL; ?>index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
        </div>
    </div>
</div>

<!-- Success/Error Messages -->
<?php if (isset($_SESSION['success_message'])): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i> <?php echo $_SESSION['success_message']; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['success_message']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error_message'])): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="fas fa-exclamation-circle me-2"></i> <?php echo $_SESSION['error_message']; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error_message']); ?>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 1: GRADE LEVEL CARDS -->
<!-- ============================================================ -->
<?php if (empty($my_sections)): ?>
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong>No sections assigned!</strong>
        <p class="mb-0">You have not been assigned to any sections yet. Please contact the administrator.</p>
    </div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <?php 
        $grade_levels = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
        foreach ($grade_levels as $grade): 
            $grade_sections = $sections_by_grade[$grade] ?? [];
            $has_sections = count($grade_sections) > 0;
            $is_active = ($selected_grade === $grade);
            $color = '';
            $display = '';
            
            switch($grade) {
                case 'Grade 7': $color = '#4CAF50'; $display = '7'; break;
                case 'Grade 8': $color = '#2196F3'; $display = '8'; break;
                case 'Grade 9': $color = '#FF9800'; $display = '9'; break;
                case 'Grade 10': $color = '#9C27B0'; $display = '10'; break;
                case 'Grade 11': $color = '#F44336'; $display = '11'; break;
                case 'Grade 12': $color = '#607D8B'; $display = '12'; break;
            }
            
            if (!$has_sections) continue;
        ?>
            <div class="col-md-4 col-lg-2">
                <div class="card grade-card <?php echo $is_active ? 'active' : 'border-0 shadow-sm'; ?>" 
                     onclick="window.location.href='?grade=<?php echo urlencode($grade); ?>&section_id=0&subject_code='">
                    <div class="card-body text-center">
                        <div class="grade-icon" style="color: <?php echo $color; ?>">
                            <span style="font-size: 32px; font-weight: 700;"><?php echo $display; ?></span>
                        </div>
                        <div class="grade-label"><?php echo $grade; ?></div>
                        <div class="section-count">
                            <?php echo count($grade_sections) . ' section' . (count($grade_sections) > 1 ? 's' : ''); ?>
                        </div>
                        <?php if ($is_active): ?>
                            <span class="badge bg-primary mt-2">Selected</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- ============================================================ -->
    <!-- STEP 2: SECTIONS UNDER SELECTED GRADE -->
    <!-- ============================================================ -->
    <?php if ($selected_grade && !empty($filtered_sections)): ?>
        <div class="card shadow-sm rounded-3 mb-4">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-list text-primary me-2"></i>
                    Sections in <?php echo $selected_grade; ?>
                    <span class="badge bg-secondary ms-2"><?php echo count($filtered_sections); ?></span>
                </h5>
                <div>
                    <a href="?grade=0&section_id=0&subject_code=" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-times me-1"></i> Clear
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div class="row g-2">
                    <?php foreach ($filtered_sections as $sec): 
                        $is_selected = ($selected_section == $sec['section_id']);
                    ?>
                        <div class="col-md-3 col-lg-2">
                            <a href="?grade=<?php echo urlencode($selected_grade); ?>&section_id=<?php echo $sec['section_id']; ?>&subject_code=" 
                               class="text-decoration-none">
                                <div class="card section-card <?php echo $is_selected ? 'active' : 'border-0 shadow-sm'; ?>">
                                    <div class="card-body text-center py-3">
                                        <div class="section-name <?php echo $is_selected ? 'text-primary' : 'text-dark'; ?>">
                                            <?php echo htmlspecialchars($sec['section_name']); ?>
                                        </div>
                                        <?php if (!empty($sec['strand'])): ?>
                                            <div class="section-strand">
                                                <span class="badge bg-info"><?php echo htmlspecialchars($sec['strand']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="mt-1">
                                            <span class="badge bg-secondary">
                                                <?php echo $sec['actual_enrollment'] ?? 0; ?>/<?php echo $sec['capacity'] ?? 45; ?> students
                                            </span>
                                        </div>
                                        <div class="text-muted small mt-1">
                                            <i class="fas fa-chalkboard-teacher me-1"></i><?php echo htmlspecialchars($sec['adviser_name'] ?? 'No adviser'); ?>
                                        </div>
                                        <?php if ($is_selected): ?>
                                            <span class="badge bg-primary mt-1">Viewing</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- STEP 3: STUDENTS IN SELECTED SECTION -->
    <!-- ============================================================ -->
    <?php if ($selected_section > 0 && $section_info): ?>
        <div class="card shadow-sm rounded-3 mb-4">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-users text-primary me-2"></i>
                    <?php echo htmlspecialchars($section_info['section_name']); ?>
                    <?php if (!empty($section_info['strand'])): ?>
                        <span class="badge bg-info"><?php echo htmlspecialchars($section_info['strand']); ?></span>
                    <?php endif; ?>
                    <span class="badge bg-secondary ms-2"><?php echo count($section_students); ?> students</span>
                    <div class="mt-1" style="font-size: 13px; font-weight: 400; color: #888;">
                        <i class="fas fa-chalkboard-teacher me-1"></i> Adviser:
                        <?php echo htmlspecialchars($section_info['adviser_name'] ?? 'Not yet assigned'); ?>
                    </div>
                </h5>
                <div>
                    <a href="?grade=<?php echo urlencode($selected_grade); ?>&section_id=0&subject_code=" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Sections
                    </a>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($section_subjects)): ?>
                    <!-- ✅ WALANG SUBJECTS - Ipakita lang ang students list, walang warning -->
                    <?php if (!empty($section_students)): ?>
                        <div class="mt-2">
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>LRN</th>
                                            <th>Student Name</th>
                                            <th>Grade Level</th>
                                            <th>Email</th>
                                            <th>Contact</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($section_students as $student): ?>
                                            <tr>
                                                <td><?php echo $counter++; ?></td>
                                                <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                                                <td><?php echo htmlspecialchars($student['grade_level']); ?></td>
                                                <td><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></td>
                                                <td><?php echo htmlspecialchars($student['contact_number'] ?? 'N/A'); ?></td>
                                                <td><span class="badge bg-success">Enrolled</span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-users fa-3x d-block mb-3"></i>
                            <h5>No students enrolled in this section</h5>
                            <p>Students will appear here after enrollment approval.</p>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <!-- ✅ MAY SUBJECTS - Show subject tabs and grade encoding -->
                    <ul class="nav nav-tabs mb-3">
                        <?php foreach ($section_subjects as $subject): ?>
                            <li class="nav-item">
                                <a class="nav-link <?php echo ($selected_subject == $subject['subject_code']) ? 'active' : ''; ?>" 
                                   href="?grade=<?php echo urlencode($selected_grade); ?>&section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($subject['subject_code']); ?>&term=<?php echo urlencode($term); ?>">
                                    <?php echo htmlspecialchars($subject['subject_name']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    
                    <!-- Term Selector -->
                    <div class="row g-2 mb-3">
                        <div class="col-md-3">
                            <label class="form-label">Term</label>
                            <select class="form-select" id="termSelect" onchange="changeTerm()">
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
                    </div>
                    
                    <!-- Grade Encoding -->
                    <?php if (empty($section_students)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-users fa-3x d-block mb-3"></i>
                            <h5>No students enrolled in this section</h5>
                            <p>Students will appear here after enrollment approval.</p>
                        </div>
                    <?php elseif (empty($selected_subject)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="fas fa-book fa-3x d-block mb-3"></i>
                            <h5>Select a subject above</h5>
                            <p>Click on a subject tab to encode grades for this section.</p>
                        </div>
                    <?php else: ?>
                        <?php
                            // Get subject type for weights
                            $subject_type = 'Languages';
                            foreach ($section_subjects as $subj) {
                                if ($subj['subject_code'] == $selected_subject) {
                                    $subject_type = $subj['subject_type'] ?? 'Languages';
                                    break;
                                }
                            }
                            $weights = getSubjectWeights($subject_type);
                            $ww_pct = (int)round($weights['ww'] * 100);
                            $pt_pct = (int)round($weights['pt'] * 100);
                            $qa_pct = (int)round($weights['qa'] * 100);
                        ?>
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            <input type="hidden" name="save_grades" value="1">
                            
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 50px;">#</th>
                                            <th>Student Name</th>
                                            <th>LRN</th>
                                            <th style="width: 120px;">Written Works (<?php echo $ww_pct; ?>%)</th>
                                            <th style="width: 120px;">Performance Tasks (<?php echo $pt_pct; ?>%)</th>
                                            <th style="width: 120px;">Quarterly Assessment (<?php echo $qa_pct; ?>%)</th>
                                            <th style="width: 80px;">Initial Grade</th>
                                            <th style="width: 80px;">Final Grade</th>
                                            <th style="width: 100px;">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $counter = 1; ?>
                                        <?php foreach ($section_students as $student): ?>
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
                                                <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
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
                                                    <?php echo $initial !== '' ? number_format($initial, 2) : ''; ?>
                                                </td>
                                                <td class="text-center final-grade" id="final-<?php echo $student['student_id']; ?>">
                                                    <?php echo $final !== '' ? number_format($final, 2) : ''; ?>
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
                                <button type="submit" class="btn btn-primary" onclick="return confirm('Save all grades for this subject?')">
                                    <i class="fas fa-save me-2"></i> Save Grades
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

<?php endif; ?>

<script>
var wwWeight = <?php echo isset($weights) ? $weights['ww'] : 0.30; ?>;
var ptWeight = <?php echo isset($weights) ? $weights['pt'] : 0.50; ?>;
var qaWeight = <?php echo isset($weights) ? $weights['qa'] : 0.20; ?>;

function changeTerm() {
    var term = document.getElementById('termSelect').value;
    var url = new URL(window.location.href);
    url.searchParams.set('term', term);
    window.location.href = url.toString();
}

function calculateGrade(input, studentId) {
    var row = input.closest('tr');
    var ww = parseFloat(row.querySelector('input[name="grades[' + studentId + '][written_work]"]').value) || 0;
    var pt = parseFloat(row.querySelector('input[name="grades[' + studentId + '][performance_task]"]').value) || 0;
    var qa = parseFloat(row.querySelector('input[name="grades[' + studentId + '][quarterly_assessment]"]').value) || 0;
    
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

<?php include '../../includes/footer.php'; ?>