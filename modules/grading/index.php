<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/grading/index.php
// Grade Management - Grade Level → Sections → My Subjects → Students → Encode Grades

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/grading_helpers.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Teacher'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Grade Management';
$current_page = 'grading';
$base_url = BASE_URL;

// Get active school year
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");

if (!$active_sy) {
    include '../../includes/header.php';
    echo '<div class="alert alert-warning mt-4">⚠️ No active school year found.</div>';
    include '../../includes/footer.php';
    exit;
}

// ============================================================
// ADMINISTRATOR: view-only Grade Management (Grade Level → Section →
// Students → View Student). Admins are not assigned to teacher_subjects,
// so they get their own drill-down instead of the teacher encoding flow below.
// ============================================================
if (hasRole('Administrator')) {
    require_once __DIR__ . '/admin_view.php';
    exit;
}

$teacher_id = $_SESSION['user_id'];
$step = isset($_GET['step']) ? intval($_GET['step']) : 1;
$selected_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$selected_section = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;
$selected_subject = isset($_GET['subject_code']) ? sanitize($_GET['subject_code']) : '';
$term = isset($_GET['term']) ? sanitize($_GET['term']) : '1st Quarter';
$is_teacher = hasRole('Teacher');
$debug_subjects = [];

// ============================================================
// GET ALL SECTIONS ASSIGNED TO THIS TEACHER GROUPED BY GRADE
// ============================================================
$my_sections = [];
$sections_by_grade = [];

if ($is_teacher) {
    $my_sections = getRecords("
        SELECT 
            s.section_id,
            s.section_name,
            s.grade_level,
            s.strand,
            s.capacity,
            COUNT(DISTINCT ts.subject_code) as subject_count,
            (
                SELECT COUNT(*) FROM enrollments e 
                WHERE e.section_id = s.section_id 
                AND e.school_year_id = ? 
                AND e.enrollment_status = 'Approved'
            ) as student_count
        FROM sections s
        INNER JOIN teacher_subjects ts ON s.section_id = ts.section_id
        WHERE ts.teacher_id = ? 
        AND ts.school_year_id = ?
        AND s.is_active = 1
        GROUP BY s.section_id, s.section_name, s.grade_level, s.strand, s.capacity
        ORDER BY s.grade_level, s.section_name
    ", [$active_sy['sy_id'], $teacher_id, $active_sy['sy_id']]);
    
    foreach ($my_sections as $sec) {
        $sections_by_grade[$sec['grade_level']][] = $sec;
    }
}

// ============================================================
// GET SUBJECTS FOR SELECTED SECTION (MY SUBJECTS)
// ============================================================
$section_subjects = [];
$section_info = null;

if ($selected_section > 0) {
    $section_info = getRecord("SELECT * FROM sections WHERE section_id = ?", [$selected_section]);
    
    if ($section_info) {
        // ✅ Get subjects assigned to this teacher for this section
        $section_subjects = getRecords("
            SELECT 
                ts.subject_code,
                ts.teacher_id,
                sub.subject_name,
                sub.subject_type
            FROM teacher_subjects ts
            INNER JOIN subjects sub ON ts.subject_code = sub.subject_code
            WHERE ts.teacher_id = ? 
            AND ts.section_id = ?
            AND sub.is_active = 1
            ORDER BY sub.subject_name
        ", [$teacher_id, $selected_section]);
        
        // ✅ DEBUG: If no subjects found, check if there are records
        if (empty($section_subjects)) {
            $debug_subjects = getRecords("
                SELECT * FROM teacher_subjects 
                WHERE teacher_id = ? AND section_id = ?
            ", [$teacher_id, $selected_section]);
        }
    }
}

// ============================================================
// GET STUDENTS FOR SELECTED SECTION AND SUBJECT
// ============================================================
$section_students = [];
$grade_data = [];

if ($selected_section > 0 && !empty($selected_subject)) {
    $section_students = getRecords("
        SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name
        FROM students s
        INNER JOIN enrollments e ON s.student_id = e.student_id
        WHERE e.section_id = ? 
        AND e.school_year_id = ? 
        AND e.enrollment_status = 'Approved'
        AND s.is_active = 1
        ORDER BY s.last_name, s.first_name
    ", [$selected_section, $active_sy['sy_id']]);
    
    if (!empty($section_students)) {
        $student_ids = array_column($section_students, 'student_id');
        $placeholders = implode(',', array_fill(0, count($student_ids), '?'));
        $grade_data_raw = getRecords("
            SELECT * FROM grades 
            WHERE student_id IN ($placeholders) 
            AND subject_code = ? 
            AND section_id = ? 
            AND school_year_id = ? 
            AND term = ?
        ", array_merge($student_ids, [$selected_subject, $selected_section, $active_sy['sy_id'], $term]));
        
        $grade_data = [];
        foreach ($grade_data_raw as $g) {
            $grade_data[$g['student_id']] = $g;
        }
    }
}

// ============================================================
// GET ASSESSMENT ITEMS (AUTO-COMPUTATION) FOR THIS SUBJECT/SECTION/TERM
// ============================================================
$assessment_items = ['WW' => [], 'PT' => [], 'QA' => []];
$assessment_scores_map = [];

if ($selected_section > 0 && !empty($selected_subject)) {
    $assessment_items = getAssessmentItems($teacher_id, $selected_subject, $selected_section, $active_sy['sy_id'], $term);
    $all_item_ids = array_merge(
        array_column($assessment_items['WW'], 'item_id'),
        array_column($assessment_items['PT'], 'item_id'),
        array_column($assessment_items['QA'], 'item_id')
    );
    $assessment_scores_map = getAssessmentScoresMap($all_item_ids);
}

// ============================================================
// HANDLE GRADE SUBMISSION
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_grades'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = 'Invalid security token.';
    } else {
        $grades_data = $_POST['grades'] ?? [];
        $item_scores_data = $_POST['items'] ?? []; // [item_id][student_id] => raw score
        $success_count = 0;
        $error_count = 0;

        // ---- Save the raw per-item scores (auto-computation source data) ----
        foreach ($assessment_items as $cat_items) {
            foreach ($cat_items as $item) {
                $iid = $item['item_id'];
                if (!isset($item_scores_data[$iid])) continue;

                foreach ($item_scores_data[$iid] as $sid => $raw) {
                    $sid = intval($sid);
                    $raw = ($raw === '' || $raw === null) ? null : floatval($raw);

                    $existing_score = getRecord("SELECT score_id FROM assessment_scores WHERE item_id = ? AND student_id = ?", [$iid, $sid]);
                    if ($existing_score) {
                        executeQuery("UPDATE assessment_scores SET raw_score = ?, updated_at = NOW() WHERE score_id = ?", [$raw, $existing_score['score_id']]);
                    } else {
                        executeQuery("INSERT INTO assessment_scores (item_id, student_id, raw_score) VALUES (?, ?, ?)", [$iid, $sid, $raw]);
                    }
                }
            }
        }

        // Refresh the score map so the % computed below reflects what was just saved
        $all_item_ids = array_merge(
            array_column($assessment_items['WW'], 'item_id'),
            array_column($assessment_items['PT'], 'item_id'),
            array_column($assessment_items['QA'], 'item_id')
        );
        $assessment_scores_map = getAssessmentScoresMap($all_item_ids);

        $subject_type = 'Languages';
        foreach ($section_subjects as $subj) {
            if ($subj['subject_code'] == $selected_subject) {
                $subject_type = $subj['subject_type'] ?? 'Languages';
                break;
            }
        }

        foreach ($grades_data as $student_id => $grade) {
            // Auto-compute the category % from assessment items when items are
            // set up for that category ("Excel style"); otherwise fall back to
            // the manually-typed percentage for that category.
            if (!empty($assessment_items['WW'])) {
                $written_work = computeCategoryPercent($assessment_items['WW'], $assessment_scores_map, $student_id) ?? 0;
            } else {
                $written_work = floatval($grade['written_work'] ?? 0);
            }

            if (!empty($assessment_items['PT'])) {
                $performance_task = computeCategoryPercent($assessment_items['PT'], $assessment_scores_map, $student_id) ?? 0;
            } else {
                $performance_task = floatval($grade['performance_task'] ?? 0);
            }

            if (!empty($assessment_items['QA'])) {
                $quarterly_assessment = computeCategoryPercent($assessment_items['QA'], $assessment_scores_map, $student_id) ?? 0;
            } else {
                $quarterly_assessment = floatval($grade['quarterly_assessment'] ?? 0);
            }

            $computed = computeQuarterGrade($subject_type, $written_work, $performance_task, $quarterly_assessment);
            $initial_grade = $computed['initial_grade'];
            $transmuted_grade = $computed['transmuted_grade'];
            $final_grade = $transmuted_grade;
            $remarks = getPassFailRemark($final_grade);
            
            $existing = getRecord("SELECT grade_id FROM grades WHERE student_id = ? AND subject_code = ? AND section_id = ? AND school_year_id = ? AND term = ?",
                [$student_id, $selected_subject, $selected_section, $active_sy['sy_id'], $term]);
            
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
                    $student_id, $selected_subject, $teacher_id, $selected_section, $active_sy['sy_id'], $term,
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
        
        header("Location: index.php?step=5&section_id=" . $selected_section . "&subject_code=" . urlencode($selected_subject) . "&term=" . urlencode($term) . "&success=1");
        exit;
    }
}

$csrf_token = generateCSRFToken();

include '../../includes/header.php';
?>

<style>
    .step-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-radius: 12px;
        overflow: hidden;
    }
    .step-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.12) !important;
    }
    .step-card .card-body {
        padding: 25px 20px;
    }
    .step-card .step-icon {
        font-size: 32px;
        margin-bottom: 10px;
    }
    .step-card .step-label {
        font-size: 18px;
        font-weight: 600;
    }
    .step-card .step-count {
        font-size: 13px;
        color: #888;
    }
    .step-card.active {
        border: 3px solid #1565c0;
        background: #e3f2fd;
    }
    .step-card.active .step-label {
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
    
    .subject-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-radius: 10px;
    }
    .subject-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 15px rgba(0,0,0,0.1) !important;
    }
    .subject-card.active {
        border: 2px solid #1565c0;
        background: #f5f9ff;
    }
    
    .grade-input {
        width: 100%;
        border: 1px solid #ddd;
        border-radius: 6px;
        padding: 6px 10px;
        font-size: 14px;
        text-align: center;
        transition: all 0.3s ease;
    }
    .grade-input:focus {
        border-color: #1565c0;
        box-shadow: 0 0 0 3px rgba(21, 101, 192, 0.15);
        outline: none;
    }
    .grade-input:hover {
        border-color: #1565c0;
    }
    
    .breadcrumb-nav {
        background: #f8f9fa;
        border-radius: 10px;
        padding: 12px 20px;
        margin-bottom: 20px;
    }
    .breadcrumb-nav .step-breadcrumb {
        display: inline-block;
        padding: 5px 15px;
        border-radius: 20px;
        font-weight: 500;
        font-size: 14px;
    }
    .breadcrumb-nav .step-breadcrumb.active {
        background: #1565c0;
        color: white;
    }
    .breadcrumb-nav .step-breadcrumb.done {
        background: #e8f5e9;
        color: #2e7d32;
    }
    .breadcrumb-nav .step-breadcrumb.pending {
        background: #f5f5f5;
        color: #999;
    }
    .breadcrumb-nav .breadcrumb-arrow {
        color: #ccc;
        margin: 0 5px;
    }
    
    .grade-table thead th {
        background: #f8f9fa;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 12px 8px;
        border-bottom: 2px solid #dee2e6;
        text-align: center;
    }
    .grade-table tbody td {
        vertical-align: middle;
        padding: 10px 8px;
        text-align: center;
    }
    .grade-table tbody tr:hover {
        background: #f5f9ff;
    }
    
    .btn-save {
        background: linear-gradient(135deg, #1565c0 0%, #0d47a1 100%);
        border: none;
        padding: 10px 30px;
        font-weight: 600;
        border-radius: 8px;
        color: white;
    }
    .btn-save:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(21, 101, 192, 0.3);
        color: white;
    }
    
    .badge-status {
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }
    .badge-status.enrolled {
        background: #e8f5e9;
        color: #2e7d32;
    }
    .badge-status.passed {
        background: #e8f5e9;
        color: #2e7d32;
    }
    .badge-status.failed {
        background: #ffebee;
        color: #c62828;
    }
    
    .student-name {
        font-weight: 600;
        color: #1a1a2e;
    }
    .student-lrn {
        font-size: 12px;
        color: #888;
        font-weight: 500;
    }
</style>

<!-- Success/Error Messages -->
<?php if (isset($_GET['success']) && isset($_SESSION['success_message'])): ?>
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

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-calculator text-primary me-2"></i>Grade Management</h2>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- NO SECTIONS ASSIGNED -->
<!-- ============================================================ -->
<?php if (empty($my_sections)): ?>
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong>No sections assigned!</strong>
        <p class="mb-0">You have not been assigned to any sections yet. Please contact the administrator.</p>
        <hr>
        <p class="mb-0 small text-muted">
            <strong>Debug:</strong> Teacher ID: <?php echo $teacher_id; ?>
        </p>
    </div>
<?php else: ?>

<!-- ============================================================ -->
<!-- BREADCRUMB NAVIGATION -->
<!-- ============================================================ -->
<div class="breadcrumb-nav">
    <?php
    $steps = [
        1 => ['label' => 'Grade Level', 'icon' => 'fa-layer-group'],
        2 => ['label' => 'Sections', 'icon' => 'fa-list'],
        3 => ['label' => 'My Subjects', 'icon' => 'fa-book'],
        4 => ['label' => 'Students', 'icon' => 'fa-users'],
        5 => ['label' => 'Encode Grades', 'icon' => 'fa-edit']
    ];
    
    foreach ($steps as $num => $step_info):
        $is_active = ($step == $num);
        $is_done = ($step > $num);
        $class = $is_active ? 'active' : ($is_done ? 'done' : 'pending');
    ?>
        <?php if ($num > 1): ?>
            <span class="breadcrumb-arrow"><i class="fas fa-chevron-right"></i></span>
        <?php endif; ?>
        <span class="step-breadcrumb <?php echo $class; ?>">
            <i class="fas <?php echo $step_info['icon']; ?> me-1"></i>
            <?php echo $step_info['label']; ?>
        </span>
    <?php endforeach; ?>
</div>

<!-- ============================================================ -->
<!-- STEP 1: GRADE LEVEL CARDS -->
<!-- ============================================================ -->
<?php if ($step == 1): ?>
    <div class="row g-3">
        <?php 
        $grade_levels = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
        foreach ($grade_levels as $grade): 
            $grade_sections = $sections_by_grade[$grade] ?? [];
            $has_sections = count($grade_sections) > 0;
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
                <div class="card step-card border-0 shadow-sm" 
                     onclick="window.location.href='?step=2&grade=<?php echo urlencode($grade); ?>'">
                    <div class="card-body text-center">
                        <div class="step-icon" style="color: <?php echo $color; ?>">
                            <span style="font-size: 32px; font-weight: 700;"><?php echo $display; ?></span>
                        </div>
                        <div class="step-label"><?php echo $grade; ?></div>
                        <div class="step-count">
                            <?php echo count($grade_sections) . ' section' . (count($grade_sections) > 1 ? 's' : ''); ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 2: SECTIONS UNDER SELECTED GRADE -->
<!-- ============================================================ -->
<?php if ($step == 2 && !empty($selected_grade)): 
    $grade_sections = $sections_by_grade[$selected_grade] ?? [];
?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>
            <i class="fas fa-layer-group text-primary me-2"></i>
            Sections in <?php echo $selected_grade; ?>
            <span class="badge bg-secondary ms-2"><?php echo count($grade_sections); ?></span>
        </h4>
        <a href="?step=1" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to Grades
        </a>
    </div>
    
    <div class="row g-3">
        <?php foreach ($grade_sections as $section): ?>
            <div class="col-md-4 col-lg-3">
                <div class="card section-card border-0 shadow-sm">
                    <div class="card-body text-center">
                        <div class="section-name text-primary">
                            <i class="fas fa-users me-2"></i>
                            <?php echo htmlspecialchars($section['section_name']); ?>
                        </div>
                        <div class="text-muted small">
                            <?php echo $section['subject_count'] ?? 0; ?> subjects | 
                            <?php echo $section['student_count'] ?? 0; ?> students
                        </div>
                        <a href="?step=3&grade=<?php echo urlencode($selected_grade); ?>&section_id=<?php echo $section['section_id']; ?>" 
                           class="btn btn-primary btn-sm mt-2">
                            <i class="fas fa-arrow-right me-1"></i> View Subjects
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 3: MY SUBJECTS -->
<!-- ============================================================ -->
<?php if ($step == 3 && $selected_section > 0 && $section_info): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>
            <i class="fas fa-book text-primary me-2"></i>
            My Subjects in <?php echo htmlspecialchars($section_info['section_name']); ?>
            <span class="badge bg-secondary ms-2"><?php echo count($section_subjects); ?></span>
        </h4>
        <a href="?step=2&grade=<?php echo urlencode($selected_grade); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to Sections
        </a>
    </div>
    
    <?php if (empty($section_subjects)): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            No subjects assigned to you for this section.
            
            <?php if (!empty($debug_subjects)): ?>
                <hr>
                <p class="mb-0 small text-muted">
                    <strong>Debug Info:</strong><br>
                    Teacher ID: <?php echo $teacher_id; ?><br>
                    Section ID: <?php echo $selected_section; ?><br>
                    Found <?php echo count($debug_subjects); ?> records in teacher_subjects:
                </p>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead>
                            <tr>
                                <th>ts_id</th>
                                <th>teacher_id</th>
                                <th>subject_code</th>
                                <th>section_id</th>
                                <th>school_year_id</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($debug_subjects as $ds): ?>
                                <tr>
                                    <td><?php echo $ds['ts_id']; ?></td>
                                    <td><?php echo $ds['teacher_id']; ?></td>
                                    <td><strong><?php echo $ds['subject_code']; ?></strong></td>
                                    <td><?php echo $ds['section_id']; ?></td>
                                    <td><?php echo $ds['school_year_id']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            
            <p class="mb-0 small text-muted mt-2">Please contact the administrator to assign subjects.</p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($section_subjects as $subject): ?>
                <div class="col-md-4 col-lg-3">
                    <div class="card subject-card border-0 shadow-sm">
                        <div class="card-body text-center">
                            <i class="fas fa-book-open fa-2x text-primary d-block mb-2"></i>
                            <h6 class="mb-0"><?php echo htmlspecialchars($subject['subject_name']); ?></h6>
                            <small class="text-muted"><?php echo htmlspecialchars($subject['subject_code']); ?></small>
                            <div class="mt-2">
                                <span class="badge bg-info"><?php echo htmlspecialchars($subject['subject_type'] ?? 'General'); ?></span>
                            </div>
                            <a href="?step=4&section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($subject['subject_code']); ?>&term=1st Quarter" 
                               class="btn btn-success btn-sm mt-2">
                                <i class="fas fa-users me-1"></i> View Students
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 4: LIST OF STUDENTS -->
<!-- ============================================================ -->
<?php if ($step == 4 && $selected_section > 0 && !empty($selected_subject)): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4>
            <i class="fas fa-users text-primary me-2"></i>
            Students in <?php echo htmlspecialchars($section_info['section_name'] ?? ''); ?>
            <span class="badge bg-secondary ms-2"><?php echo count($section_students); ?></span>
        </h4>
        <div>
            <a href="?step=3&grade=<?php echo urlencode($selected_grade); ?>&section_id=<?php echo $selected_section; ?>" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to Subjects
            </a>
            <a href="?step=5&section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($selected_subject); ?>&term=<?php echo urlencode($term); ?>" 
               class="btn btn-success btn-sm">
                <i class="fas fa-edit me-1"></i> Encode Grades
            </a>
        </div>
    </div>
    
    <?php if (empty($section_students)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>
            No students enrolled in this section yet.
        </div>
    <?php else: ?>
        <div class="card shadow-sm rounded-3">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>LRN</th>
                                <th>Student Name</th>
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
                                    <td><span class="badge bg-success">Enrolled</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="mt-3">
            <a href="?step=5&section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($selected_subject); ?>&term=<?php echo urlencode($term); ?>" 
               class="btn btn-primary">
                <i class="fas fa-edit me-2"></i> Encode Grades
            </a>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 5: ENCODE GRADES -->
<!-- ============================================================ -->
<?php if ($step == 5 && $selected_section > 0 && !empty($selected_subject)): ?>
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <!-- Header -->
        <div style="background: linear-gradient(135deg, #1565c0 0%, #0d47a1 100%); color: white; padding: 20px 25px;">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">
                        <i class="fas fa-edit me-2"></i>
                        <?php if ($section_info): ?>
                            <?php echo htmlspecialchars($section_info['grade_level']); ?> - 
                            <?php echo htmlspecialchars($section_info['section_name']); ?>
                        <?php else: ?>
                            Section
                        <?php endif; ?>
                        <span class="badge bg-light text-dark ms-2"><?php echo $term; ?></span>
                    </h5>
                    <small>
                        <i class="fas fa-book me-1"></i>
                        <?php 
                        $subject_name = '';
                        foreach ($section_subjects as $subj) {
                            if ($subj['subject_code'] == $selected_subject) {
                                $subject_name = $subj['subject_name'];
                                break;
                            }
                        }
                        echo htmlspecialchars($subject_name);
                        ?>
                        <i class="fas fa-users ms-3 me-1"></i>
                        <?php echo count($section_students); ?> students
                    </small>
                </div>
                <div class="d-flex gap-2">
                    <a href="items.php?section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($selected_subject); ?>&term=<?php echo urlencode($term); ?>"
                       class="btn btn-light btn-sm">
                        <i class="fas fa-list-check me-1"></i> Manage Items
                    </a>
                    <a href="?step=4&section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($selected_subject); ?>&term=<?php echo urlencode($term); ?>" 
                       class="btn btn-light btn-sm">
                        <i class="fas fa-arrow-left me-1"></i> Back to Students
                    </a>
                </div>
            </div>
        </div>
        
        <div class="card-body p-4">
            <!-- Term and Subject Selector -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">
                        <i class="fas fa-calendar-alt me-1"></i> Term
                    </label>
                    <select class="form-select" id="termSelect" onchange="changeTerm()" style="border-radius: 8px; padding: 8px 15px;">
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
                <div class="col-md-3">
                    <label class="form-label fw-semibold">
                        <i class="fas fa-book me-1"></i> Subject
                    </label>
                    <select class="form-select" id="subjectSelect" onchange="changeSubject()" style="border-radius: 8px; padding: 8px 15px;">
                        <?php foreach ($section_subjects as $subj): ?>
                            <option value="<?php echo $subj['subject_code']; ?>" 
                                    <?php echo ($selected_subject == $subj['subject_code']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($subj['subject_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <!-- Grade Encoding Table -->
            <?php if (empty($section_students)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-users fa-3x d-block mb-3"></i>
                    <h5>No students enrolled</h5>
                    <p>Students will appear here after enrollment approval.</p>
                </div>
            <?php else: ?>
                <?php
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

                    $has_any_items = !empty($assessment_items['WW']) || !empty($assessment_items['PT']) || !empty($assessment_items['QA']);
                ?>
                <?php if (!$has_any_items): ?>
                    <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <i class="fas fa-circle-info me-2"></i>
                            Wala pang naka-set na quizzes/PTs/exams para sa subject na ito. Manual % ang gagamitin sa ibaba.
                            I-set ang mga item para awtomatiko nang makuha ang % (kagaya ng Excel).
                        </div>
                        <a href="items.php?section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($selected_subject); ?>&term=<?php echo urlencode($term); ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-list-check me-1"></i> Manage Items
                        </a>
                    </div>
                <?php endif; ?>
                <form method="POST" action="" id="gradeForm">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="save_grades" value="1">
                    
                    <div class="table-responsive">
                        <table class="table grade-table">
                            <thead>
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th style="min-width: 180px; text-align: left;">Student Name</th>
                                    <th style="width: 120px;">LRN</th>

                                    <?php foreach (['WW' => 'ww', 'PT' => 'pt', 'QA' => 'qa'] as $cat_key => $cat_short):
                                        $cat_items = $assessment_items[$cat_key];
                                        $cat_label = $cat_key == 'WW' ? 'Written Works' : ($cat_key == 'PT' ? 'Performance Tasks' : 'Quarterly Assessment');
                                        $cat_pct = ${$cat_short . '_pct'};
                                    ?>
                                        <?php if (!empty($cat_items)): ?>
                                            <?php foreach ($cat_items as $item): ?>
                                                <th style="width: 80px;" title="<?php echo htmlspecialchars($item['item_name']); ?> — <?php echo $cat_label; ?>">
                                                    <?php echo htmlspecialchars($item['item_name']); ?><br>
                                                    <small class="text-muted">/<?php echo rtrim(rtrim($item['highest_score'], '0'), '.'); ?></small>
                                                </th>
                                            <?php endforeach; ?>
                                            <th style="width: 100px; background:#eef4fb;">
                                                <?php echo $cat_label; ?> %<br><small class="text-muted">(weight <?php echo $cat_pct; ?>%)</small>
                                            </th>
                                        <?php else: ?>
                                            <th style="width: 130px;"><?php echo $cat_label; ?><br><small class="text-muted">(<?php echo $cat_pct; ?>%)</small></th>
                                        <?php endif; ?>
                                    <?php endforeach; ?>

                                    <th style="width: 90px;">Initial Grade</th>
                                    <th style="width: 90px;">Final Grade</th>
                                    <th style="width: 110px;">Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $counter = 1; ?>
                                <?php foreach ($section_students as $student): ?>
                                    <?php 
                                    $sid = $student['student_id'];
                                    $grade = $grade_data[$sid] ?? null;
                                    $ww = $grade ? $grade['written_work'] : '';
                                    $pt = $grade ? $grade['performance_task'] : '';
                                    $qa = $grade ? $grade['quarterly_assessment'] : '';
                                    $initial = $grade ? $grade['initial_grade'] : '';
                                    $final = $grade ? $grade['final_grade'] : '';
                                    $remarks = $grade ? $grade['remarks'] : '';

                                    $ww_live = !empty($assessment_items['WW']) ? computeCategoryPercent($assessment_items['WW'], $assessment_scores_map, $sid) : null;
                                    $pt_live = !empty($assessment_items['PT']) ? computeCategoryPercent($assessment_items['PT'], $assessment_scores_map, $sid) : null;
                                    $qa_live = !empty($assessment_items['QA']) ? computeCategoryPercent($assessment_items['QA'], $assessment_scores_map, $sid) : null;
                                    ?>
                                    <tr>
                                        <td><?php echo $counter++; ?></td>
                                        <td style="text-align: left;">
                                            <div class="student-name"><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></div>
                                            <input type="hidden" name="grades[<?php echo $sid; ?>][student_id]" value="<?php echo $sid; ?>">
                                        </td>
                                        <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>

                                        <?php foreach (['WW' => ['written_work', $ww, $ww_live], 'PT' => ['performance_task', $pt, $pt_live], 'QA' => ['quarterly_assessment', $qa, $qa_live]] as $cat_key => $cat_info):
                                            list($field_name, $manual_val, $live_pct) = $cat_info;
                                            $cat_items = $assessment_items[$cat_key];
                                        ?>
                                            <?php if (!empty($cat_items)): ?>
                                                <?php foreach ($cat_items as $item):
                                                    $raw = $assessment_scores_map[$item['item_id']][$sid] ?? '';
                                                ?>
                                                    <td>
                                                        <input type="number" name="items[<?php echo $item['item_id']; ?>][<?php echo $sid; ?>]"
                                                               class="grade-input"
                                                               value="<?php echo $raw; ?>"
                                                               min="0" max="<?php echo $item['highest_score']; ?>" step="0.01"
                                                               placeholder="/<?php echo rtrim(rtrim($item['highest_score'], '0'), '.'); ?>"
                                                               oninput="calculateGrade('<?php echo $sid; ?>')">
                                                    </td>
                                                <?php endforeach; ?>
                                                <td style="background:#f5f9ff;">
                                                    <span class="fw-bold" id="<?php echo strtolower($cat_key); ?>-pct-<?php echo $sid; ?>">
                                                        <?php echo $live_pct !== null ? number_format($live_pct, 2) . '%' : '—'; ?>
                                                    </span>
                                                </td>
                                            <?php else: ?>
                                                <td>
                                                    <input type="number" name="grades[<?php echo $sid; ?>][<?php echo $field_name; ?>]" 
                                                           class="grade-input" 
                                                           value="<?php echo $manual_val; ?>" 
                                                           min="0" max="100" step="0.01"
                                                           placeholder="0-100"
                                                           oninput="calculateGrade('<?php echo $sid; ?>')">
                                                </td>
                                            <?php endif; ?>
                                        <?php endforeach; ?>

                                        <td class="initial-grade" id="initial-<?php echo $sid; ?>">
                                            <span class="fw-bold <?php echo ($initial !== '' && $initial < 75) ? 'text-danger' : 'text-success'; ?>">
                                                <?php echo $initial !== '' ? number_format($initial, 2) : '—'; ?>
                                            </span>
                                        </td>
                                        <td class="final-grade" id="final-<?php echo $student['student_id']; ?>">
                                            <span class="fw-bold <?php echo ($final !== '' && $final < 75) ? 'text-danger' : 'text-success'; ?>">
                                                <?php echo $final !== '' ? number_format($final, 2) : '—'; ?>
                                            </span>
                                        </td>
                                        <td class="remarks" id="remarks-<?php echo $student['student_id']; ?>">
                                            <?php if ($remarks): ?>
                                                <span class="badge-status <?php echo $remarks == 'Passed' ? 'passed' : 'failed'; ?>">
                                                    <?php echo $remarks; ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="d-flex justify-content-end gap-3 mt-4">
                        <a href="?step=4&section_id=<?php echo $selected_section; ?>&subject_code=<?php echo urlencode($selected_subject); ?>&term=<?php echo urlencode($term); ?>" 
                           class="btn btn-outline-secondary">
                            <i class="fas fa-times me-1"></i> Cancel
                        </a>
                        <button type="submit" class="btn btn-save" onclick="return confirm('Save all grades for this subject?')">
                            <i class="fas fa-save me-2"></i> Save Grades
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script>
var wwWeight = <?php echo isset($weights) ? $weights['ww'] : 0.30; ?>;
var ptWeight = <?php echo isset($weights) ? $weights['pt'] : 0.50; ?>;
var qaWeight = <?php echo isset($weights) ? $weights['qa'] : 0.20; ?>;

// Assessment items per category — used to auto-compute the % Score
// ("Excel style": Total Raw / Total HPS x 100) as the teacher types.
var wwItems = <?php echo json_encode(array_map(function($i){ return ['id' => $i['item_id'], 'hps' => (float)$i['highest_score']]; }, $assessment_items['WW'])); ?>;
var ptItems = <?php echo json_encode(array_map(function($i){ return ['id' => $i['item_id'], 'hps' => (float)$i['highest_score']]; }, $assessment_items['PT'])); ?>;
var qaItems = <?php echo json_encode(array_map(function($i){ return ['id' => $i['item_id'], 'hps' => (float)$i['highest_score']]; }, $assessment_items['QA'])); ?>;

function changeTerm() {
    var term = document.getElementById('termSelect').value;
    var url = new URL(window.location.href);
    url.searchParams.set('term', term);
    window.location.href = url.toString();
}

function changeSubject() {
    var subject = document.getElementById('subjectSelect').value;
    var url = new URL(window.location.href);
    url.searchParams.set('subject_code', subject);
    window.location.href = url.toString();
}

// Auto-computes one category's % Score for a student, "Excel style":
// % Score = (Total Raw Score / Total Highest Possible Score) x 100.
// Falls back to the manually-typed percentage when no items are set up.
function computeCategoryPercentJS(items, studentId, manualFieldName, pctElPrefix) {
    if (!items || items.length === 0) {
        var manualInput = document.querySelector('input[name="grades[' + studentId + '][' + manualFieldName + ']"]');
        return manualInput ? (parseFloat(manualInput.value) || 0) : 0;
    }

    var rawTotal = 0, hpsTotal = 0;
    items.forEach(function (it) {
        var el = document.querySelector('input[name="items[' + it.id + '][' + studentId + ']"]');
        var v = el ? el.value : '';
        if (v === '' || v === null) return;
        rawTotal += parseFloat(v) || 0;
        hpsTotal += it.hps;
    });

    var pct = hpsTotal > 0 ? (rawTotal / hpsTotal) * 100 : 0;

    var pctEl = document.getElementById(pctElPrefix + '-pct-' + studentId);
    if (pctEl) pctEl.textContent = hpsTotal > 0 ? pct.toFixed(2) + '%' : '—';

    return pct;
}

function calculateGrade(studentId) {
    var ww = computeCategoryPercentJS(wwItems, studentId, 'written_work', 'ww');
    var pt = computeCategoryPercentJS(ptItems, studentId, 'performance_task', 'pt');
    var qa = computeCategoryPercentJS(qaItems, studentId, 'quarterly_assessment', 'qa');

    var initial = (ww * wwWeight) + (pt * ptWeight) + (qa * qaWeight);
    var transmuted = transmuteGrade(initial);
    var remarks = transmuted >= 75 ? 'Passed' : 'Failed';
    
    var initialEl = document.getElementById('initial-' + studentId);
    var finalEl = document.getElementById('final-' + studentId);
    var remarksEl = document.getElementById('remarks-' + studentId);
    
    initialEl.innerHTML = '<span class="fw-bold ' + (initial < 75 ? 'text-danger' : 'text-success') + '">' + initial.toFixed(2) + '</span>';
    finalEl.innerHTML = '<span class="fw-bold ' + (transmuted < 75 ? 'text-danger' : 'text-success') + '">' + transmuted.toFixed(2) + '</span>';
    
    var badgeClass = remarks === 'Passed' ? 'badge-status passed' : 'badge-status failed';
    remarksEl.innerHTML = '<span class="' + badgeClass + '">' + remarks + '</span>';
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

<?php endif; ?>

<?php include '../../includes/footer.php'; ?>