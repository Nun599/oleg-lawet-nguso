<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/teachers/index.php
// Teacher management - Grade Level → Strand (SHS) → Sections → Subjects

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Teacher Management';
$current_page = 'teachers';
$base_url = '../../';

$selected_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$selected_strand = isset($_GET['strand']) ? sanitize($_GET['strand']) : '';
$selected_section = isset($_GET['section']) ? intval($_GET['section']) : 0;
$selected_subject = isset($_GET['subject']) ? sanitize($_GET['subject']) : '';

// Get active school year
$active_sy = getRecord("SELECT sy_id, sy_name FROM school_years WHERE is_active = 1");
$school_year_id = $active_sy ? $active_sy['sy_id'] : 0;

// Get all sections grouped by grade level
$all_sections = getRecords("
    SELECT section_id, section_name, grade_level, strand, capacity, current_enrollment
    FROM sections 
    WHERE is_active = 1 
    ORDER BY grade_level, section_name
");

// Group sections by grade level
$sections_by_grade = [];
foreach ($all_sections as $sec) {
    $sections_by_grade[$sec['grade_level']][] = $sec;
}

// Check if selected grade is SHS
$is_shs_grade = ($selected_grade === 'Grade 11' || $selected_grade === 'Grade 12');

// Get unique strands for selected SHS grade
$available_strands = [];
if ($is_shs_grade && $selected_grade) {
    $strand_list = [];
    foreach ($sections_by_grade[$selected_grade] as $sec) {
        if (!empty($sec['strand']) && !in_array($sec['strand'], $strand_list)) {
            $strand_list[] = $sec['strand'];
        }
    }
    $available_strands = $strand_list;
}

// Get sections based on selected grade and strand
$filtered_sections = [];
if ($selected_grade) {
    if ($is_shs_grade && $selected_strand) {
        // SHS: filter by strand
        foreach ($sections_by_grade[$selected_grade] as $sec) {
            if ($sec['strand'] === $selected_strand) {
                $filtered_sections[] = $sec;
            }
        }
    } elseif (!$is_shs_grade) {
        // JHS: show all sections
        $filtered_sections = $sections_by_grade[$selected_grade] ?? [];
    }
}

// ============================================================
// GET SUBJECTS FOR SELECTED SECTION (ONLY IF SECTION IS SELECTED)
// ============================================================
$section_subjects = [];
$section_info = null;

if ($selected_section > 0) {
    $section_info = getRecord("SELECT * FROM sections WHERE section_id = ?", [$selected_section]);
    if ($section_info) {
        $current_adviser = null;
        if (!empty($section_info['adviser_id'])) {
            $current_adviser = getRecord("SELECT user_id, first_name, last_name FROM users WHERE user_id = ?", [$section_info['adviser_id']]);
        }

        // Get subjects with teacher assignments for this specific section
        $sql = "SELECT s.*, 
                       ts.ts_id,
                       ts.teacher_id,
                       u.first_name as teacher_first,
                       u.last_name as teacher_last,
                       u.specialization
                FROM subjects s
                LEFT JOIN teacher_subjects ts ON s.subject_code = ts.subject_code 
                    AND ts.section_id = ? 
                    AND ts.school_year_id = ?
                LEFT JOIN users u ON ts.teacher_id = u.user_id
                WHERE s.is_active = 1 
                AND s.grade_level = ?";
        $params = [$selected_section, $school_year_id, $section_info['grade_level']];
        
        $is_shs = ($section_info['grade_level'] === 'Grade 11' || $section_info['grade_level'] === 'Grade 12');
        if ($is_shs) {
            if (!empty($section_info['strand'])) {
                $sql .= " AND s.strand = ?";
                $params[] = $section_info['strand'];
            }
        } else {
            $sql .= " AND (s.strand IS NULL OR s.strand = '')";
        }
        
        $sql .= " ORDER BY s.subject_name";
        $section_subjects = getRecords($sql, $params);
    }
}

// Get teachers for selected grade
$teachers = [];
$grade_section_ids = [];

if ($selected_grade) {
    $grade_section_ids = array_column($sections_by_grade[$selected_grade] ?? [], 'section_id');
    
    if (!empty($grade_section_ids)) {
        $placeholders = implode(',', array_fill(0, count($grade_section_ids), '?'));
        $teachers = getRecords("
            SELECT DISTINCT u.user_id, u.username, u.email, u.first_name, u.last_name, 
                   u.specialization, u.is_active, u.prc_license_number, u.years_experience,
                   u.qualification_status, r.role_name
            FROM users u
            JOIN teacher_subjects ts ON u.user_id = ts.teacher_id
            JOIN roles r ON u.role_id = r.role_id
            WHERE u.role_id = 3 
            AND u.is_active = 1
            AND ts.section_id IN ($placeholders)
            AND ts.school_year_id = ?
            ORDER BY u.last_name, u.first_name
        ", array_merge($grade_section_ids, [$school_year_id]));
    }
} else {
    $teachers = getRecords("
        SELECT u.*, r.role_name 
        FROM users u 
        JOIN roles r ON u.role_id = r.role_id 
        WHERE u.role_id = 3 AND u.is_active = 1 
        ORDER BY u.last_name, u.first_name
    ");
}

// Get all teachers for dropdown (when assigning)
$all_teachers = getRecords("
    SELECT user_id, first_name, last_name, specialization 
    FROM users 
    WHERE role_id = 3 AND is_active = 1 
    ORDER BY last_name, first_name
");

// Handle subject assignment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_subject') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = 'Invalid security token.';
    } else {
        $teacher_id = intval($_POST['teacher_id'] ?? 0);
        $subject_code = sanitize($_POST['subject_code'] ?? '');
        $section_id = intval($_POST['section_id'] ?? 0);
        
        if (empty($teacher_id) || empty($subject_code) || empty($section_id)) {
            $_SESSION['error_message'] = 'Please select a teacher, subject, and section.';
        } else {
            $check = getRecord("
                SELECT ts_id FROM teacher_subjects 
                WHERE teacher_id = ? AND subject_code = ? AND section_id = ? AND school_year_id = ?
            ", [$teacher_id, $subject_code, $section_id, $school_year_id]);
            
            if ($check) {
                $_SESSION['error_message'] = 'This subject is already assigned to this teacher for this section.';
            } else {
                $sql = "INSERT INTO teacher_subjects (teacher_id, subject_code, section_id, school_year_id) 
                        VALUES (?, ?, ?, ?)";
                $result = executeQuery($sql, [$teacher_id, $subject_code, $section_id, $school_year_id]);
                
                if ($result) {
                    $teacher = getRecord("SELECT first_name, last_name FROM users WHERE user_id = ?", [$teacher_id]);
                    logActivity($_SESSION['user_id'], 'Assigned subject to teacher', 'teachers', 
                               "Assigned $subject_code to {$teacher['first_name']} {$teacher['last_name']}");
                    $_SESSION['success_message'] = 'Subject assigned successfully!';
                } else {
                    $_SESSION['error_message'] = 'Failed to assign subject.';
                }
            }
        }
    }
    header('Location: index.php?grade=' . urlencode($selected_grade) . '&strand=' . urlencode($selected_strand) . '&section=' . $selected_section . '&subject=' . urlencode($selected_subject));
    exit;
}

// Handle section adviser assignment (Admin sets which teacher is the homeroom
// adviser of a section — this is what shows up in Grade Management for the admin).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'set_adviser') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = 'Invalid security token.';
    } else {
        $adviser_section_id = intval($_POST['section_id'] ?? 0);
        $adviser_id = intval($_POST['adviser_id'] ?? 0); // 0 = remove adviser

        if (empty($adviser_section_id)) {
            $_SESSION['error_message'] = 'Invalid section.';
        } else {
            $new_adviser_id = $adviser_id > 0 ? $adviser_id : null;
            $result = executeQuery("UPDATE sections SET adviser_id = ? WHERE section_id = ?", [$new_adviser_id, $adviser_section_id]);

            if ($result) {
                $sec_name = getRecord("SELECT section_name FROM sections WHERE section_id = ?", [$adviser_section_id]);
                if ($new_adviser_id) {
                    $adv = getRecord("SELECT first_name, last_name FROM users WHERE user_id = ?", [$new_adviser_id]);
                    logActivity($_SESSION['user_id'], 'Assigned section adviser', 'teachers',
                               "Set {$adv['first_name']} {$adv['last_name']} as adviser of " . ($sec_name['section_name'] ?? $adviser_section_id));
                    $_SESSION['success_message'] = 'Adviser assigned successfully!';
                } else {
                    logActivity($_SESSION['user_id'], 'Removed section adviser', 'teachers',
                               "Removed adviser from " . ($sec_name['section_name'] ?? $adviser_section_id));
                    $_SESSION['success_message'] = 'Adviser removed.';
                }
            } else {
                $_SESSION['error_message'] = 'Failed to update adviser.';
            }
        }
    }
    header('Location: index.php?grade=' . urlencode($selected_grade) . '&strand=' . urlencode($selected_strand) . '&section=' . $selected_section . '&subject=' . urlencode($selected_subject));
    exit;
}

// All active Teacher accounts, for the adviser dropdown
$all_teachers_for_adviser = getRecords("
    SELECT u.user_id, u.first_name, u.last_name
    FROM users u
    JOIN roles r ON u.role_id = r.role_id
    WHERE r.role_name = 'Teacher' AND u.is_active = 1
    ORDER BY u.last_name, u.first_name
");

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
    .section-card .section-strand {
        font-size: 12px;
        color: #888;
    }
    .strand-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-radius: 12px;
    }
    .strand-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.12) !important;
    }
    .strand-card.active {
        border: 3px solid #1565c0;
        background: #e3f2fd;
    }
    .strand-card .strand-icon {
        font-size: 28px;
        margin-bottom: 8px;
    }
    .strand-card .strand-label {
        font-size: 16px;
        font-weight: 600;
    }
    .strand-card .strand-sub {
        font-size: 12px;
        color: #888;
    }
    .subject-assigned {
        background: #e8f5e9;
        border-left: 3px solid #4caf50;
    }
    .subject-unassigned {
        background: #fff3e0;
        border-left: 3px solid #ff9800;
    }
    .teacher-badge {
        display: inline-block;
        padding: 2px 10px;
        border-radius: 20px;
        font-size: 11px;
        background: #e8f5e9;
        color: #1b5e20;
        border: 1px solid #a5d6a7;
    }
    .teacher-badge.no-teacher {
        background: #fff3e0;
        color: #e65100;
        border-color: #ffcc80;
    }
    .teacher-specialization {
        display: inline-block;
        padding: 2px 10px;
        border-radius: 20px;
        font-size: 11px;
        background: #e3f2fd;
        color: #0d47a1;
        border: 1px solid #90caf9;
    }
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-chalkboard-teacher text-primary me-2"></i>Teacher Management</h2>
            <div>
                <a href="add.php" class="btn btn-primary">
                    <i class="fas fa-plus me-2"></i>Add Teacher
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- STEP 1: GRADE LEVEL CARDS -->
<!-- ============================================================ -->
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
            case 'Grade 7': 
                $color = '#4CAF50'; 
                $display = '7';
                break;
            case 'Grade 8': 
                $color = '#2196F3'; 
                $display = '8';
                break;
            case 'Grade 9': 
                $color = '#FF9800'; 
                $display = '9';
                break;
            case 'Grade 10': 
                $color = '#9C27B0'; 
                $display = '10';
                break;
            case 'Grade 11': 
                $color = '#F44336'; 
                $display = '11';
                break;
            case 'Grade 12': 
                $color = '#607D8B'; 
                $display = '12';
                break;
        }
    ?>
        <div class="col-md-4 col-lg-2">
            <div class="card grade-card <?php echo $is_active ? 'active' : 'border-0 shadow-sm'; ?>" 
                 onclick="window.location.href='?grade=<?php echo urlencode($grade); ?>&strand=&section=0&subject=0'">
                <div class="card-body text-center">
                    <div class="grade-icon" style="color: <?php echo $color; ?>">
                        <span style="font-size: 32px; font-weight: 700;"><?php echo $display; ?></span>
                    </div>
                    <div class="grade-label"><?php echo $grade; ?></div>
                    <div class="section-count">
                        <?php echo $has_sections ? count($grade_sections) . ' sections' : 'No sections'; ?>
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
<!-- STEP 2: STRAND CARDS (SHS ONLY - Grade 11 & 12) -->
<!-- ============================================================ -->
<?php if ($is_shs_grade && $selected_grade && !$selected_strand && !empty($available_strands)): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3">
            <h5 class="mb-0">
                <i class="fas fa-layer-group text-primary me-2"></i>
                Select Strand for <?php echo $selected_grade; ?>
            </h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <?php foreach ($available_strands as $strand): 
                    $strand_count = 0;
                    foreach ($sections_by_grade[$selected_grade] as $sec) {
                        if ($sec['strand'] === $strand) {
                            $strand_count++;
                        }
                    }
                ?>
                    <div class="col-md-3">
                        <div class="card strand-card border-0 shadow-sm" 
                             onclick="window.location.href='?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo $strand; ?>&section=0&subject=0'">
                            <div class="card-body text-center">
                                <div class="strand-icon <?php echo $strand === 'GAS' ? 'text-info' : 'text-primary'; ?>">
                                    <i class="fas <?php echo $strand === 'GAS' ? 'fa-flask' : 'fa-users'; ?>"></i>
                                </div>
                                <div class="strand-label"><?php echo $strand; ?></div>
                                <div class="strand-sub"><?php echo $strand_count; ?> sections</div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 3: SECTIONS UNDER SELECTED GRADE / STRAND -->
<!-- ============================================================ -->
<?php if ($selected_grade && !empty($filtered_sections)): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-list text-primary me-2"></i>
                Sections in <?php echo $selected_grade; ?>
                <?php if ($selected_strand): ?>
                    - <?php echo $selected_strand; ?>
                <?php endif; ?>
                <span class="badge bg-secondary ms-2"><?php echo count($filtered_sections); ?></span>
            </h5>
            <div>
                <?php if ($is_shs_grade && $selected_strand): ?>
                    <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=&section=0&subject=0" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Strands
                    </a>
                <?php endif; ?>
                <a href="?grade=0&strand=&section=0&subject=0" class="btn btn-sm btn-outline-secondary">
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
                        <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo urlencode($selected_strand); ?>&section=<?php echo $sec['section_id']; ?>&subject=0" 
                           class="text-decoration-none">
                            <div class="card section-card <?php echo $is_selected ? 'active' : 'border-0 shadow-sm'; ?>">
                                <div class="card-body text-center py-3">
                                    <div class="section-name <?php echo $is_selected ? 'text-primary' : 'text-dark'; ?>">
                                        <?php echo htmlspecialchars($sec['section_name']); ?>
                                    </div>
                                    <?php if ($is_shs_grade && !empty($sec['strand'])): ?>
                                        <div class="section-strand">
                                            <span class="badge bg-info"><?php echo htmlspecialchars($sec['strand']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="mt-1">
                                        <span class="badge bg-secondary">
                                            <?php echo $sec['current_enrollment'] ?? 0; ?>/<?php echo $sec['capacity'] ?? 45; ?>
                                        </span>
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
<!-- SECTION ADVISER (Admin assigns the homeroom adviser for this section) -->
<!-- ============================================================ -->
<?php if ($selected_section > 0 && $section_info): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3">
            <h5 class="mb-0"><i class="fas fa-chalkboard-teacher text-primary me-2"></i>Section Adviser</h5>
        </div>
        <div class="card-body">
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

            <div class="d-flex flex-wrap align-items-center gap-3">
                <div>
                    <div class="text-muted small mb-1">Currently assigned</div>
                    <?php if ($current_adviser): ?>
                        <span class="badge bg-success" style="font-size: 14px;">
                            <i class="fas fa-user-check me-1"></i>
                            <?php echo htmlspecialchars($current_adviser['last_name'] . ', ' . $current_adviser['first_name']); ?>
                        </span>
                    <?php else: ?>
                        <span class="badge bg-secondary" style="font-size: 14px;">No adviser assigned</span>
                    <?php endif; ?>
                </div>

                <form method="POST" action="" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <input type="hidden" name="action" value="set_adviser">
                    <input type="hidden" name="section_id" value="<?php echo $selected_section; ?>">
                    <select name="adviser_id" class="form-select" style="width: 240px;">
                        <option value="0">-- No adviser --</option>
                        <?php foreach ($all_teachers_for_adviser as $t): ?>
                            <option value="<?php echo $t['user_id']; ?>" <?php echo ($current_adviser && $current_adviser['user_id'] == $t['user_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['last_name'] . ', ' . $t['first_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary text-nowrap">
                        <i class="fas fa-save me-1"></i> Save
                    </button>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- STEP 4: SUBJECTS IN SELECTED SECTION (ONLY IF SECTION IS SELECTED) -->
<!-- ============================================================ -->
<?php if ($selected_section > 0 && $section_info): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-book text-primary me-2"></i>
                Subjects in <?php echo htmlspecialchars($section_info['section_name']); ?>
                <span class="badge bg-secondary ms-2"><?php echo count($section_subjects); ?></span>
            </h5>
            <div>
                <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo urlencode($selected_strand); ?>&section=0&subject=0" 
                   class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left me-1"></i> Back to Sections
                </a>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#assignSubjectModal">
                    <i class="fas fa-plus me-1"></i> Assign Subject
                </button>
            </div>
        </div>
        <div class="card-body">
            <?php if (count($section_subjects) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Subject Code</th>
                                <th>Subject Name</th>
                                <th>Assigned Teacher</th>
                                <th>Specialization</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; ?>
                            <?php foreach ($section_subjects as $subject): 
                                $has_teacher = !empty($subject['teacher_id']);
                                $teacher_name = $has_teacher ? $subject['teacher_first'] . ' ' . $subject['teacher_last'] : 'Not Assigned';
                                $specialization = $subject['specialization'] ?? 'N/A';
                            ?>
                                <tr class="<?php echo $has_teacher ? 'subject-assigned' : 'subject-unassigned'; ?>">
                                    <td><?php echo $counter++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($subject['subject_code']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                    <td>
                                        <?php if ($has_teacher): ?>
                                            <span class="teacher-badge">
                                                <i class="fas fa-user-check text-success me-1"></i>
                                                <?php echo htmlspecialchars($teacher_name); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="teacher-badge no-teacher">
                                                <i class="fas fa-user-times text-danger me-1"></i>
                                                Not Assigned
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($has_teacher && $specialization != 'N/A'): ?>
                                            <span class="badge bg-light text-dark border">
                                                <?php echo htmlspecialchars($specialization); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($has_teacher): ?>
                                            <span class="badge bg-success">Assigned</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning">Unassigned</span>
                                            <button class="btn btn-sm btn-outline-primary ms-1" 
                                                    onclick="openAssignModal('<?php echo $subject['subject_code']; ?>', '<?php echo htmlspecialchars($subject['subject_name']); ?>')"
                                                    title="Assign Teacher">
                                                <i class="fas fa-user-plus"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-book fa-3x d-block mb-3"></i>
                    <h5>No subjects found for this section</h5>
                    <p>Please ensure subjects are added to the system for <?php echo $section_info['grade_level']; ?>.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- TEACHERS LIST -->
<!-- ============================================================ -->
<div class="card shadow-sm rounded-3">
    <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            <i class="fas fa-users text-primary me-2"></i>
            <?php if ($selected_grade): ?>
                Teachers handling <?php echo $selected_grade; ?>
                <?php if ($selected_strand): ?>
                    - <?php echo $selected_strand; ?>
                <?php endif; ?>
            <?php else: ?>
                All Teachers
            <?php endif; ?>
            <span class="badge bg-secondary ms-2"><?php echo count($teachers); ?></span>
        </h5>
        <?php if ($selected_grade): ?>
            <a href="?grade=0&strand=&section=0&subject=0" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-times me-1"></i> Clear Filter
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <?php if (count($teachers) > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Teacher Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Specialization</th>
                            <th>Assigned Sections</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $counter = 1; ?>
                        <?php foreach ($teachers as $teacher): ?>
                            <?php 
                            $assigned_sections = getRecords("
                                SELECT DISTINCT s.section_name, s.grade_level, s.strand
                                FROM teacher_subjects ts
                                JOIN sections s ON ts.section_id = s.section_id
                                WHERE ts.teacher_id = ? 
                                AND ts.school_year_id = ?
                                AND s.grade_level = ?
                                ORDER BY s.section_name
                            ", [$teacher['user_id'], $school_year_id, $selected_grade ?: 'Grade 7']);
                            
                            $section_names = [];
                            foreach ($assigned_sections as $sec) {
                                $name = $sec['section_name'];
                                $section_names[] = $name;
                            }
                            ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($teacher['last_name'] . ', ' . $teacher['first_name']); ?></strong>
                                </td>
                                <td><?php echo htmlspecialchars($teacher['username']); ?></td>
                                <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                                <td>
                                    <?php if (!empty($teacher['specialization'])): ?>
                                        <span class="teacher-specialization <?php echo $teacher['qualification_status'] == 'Qualified' ? 'qualified' : 'pending'; ?>">
                                            <?php echo htmlspecialchars($teacher['specialization']); ?>
                                            <?php if (!empty($teacher['qualification_status']) && $teacher['qualification_status'] !== 'Pending'): ?>
                                                <br><small><?php echo $teacher['qualification_status']; ?></small>
                                            <?php endif; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (count($section_names) > 0): ?>
                                        <?php foreach ($section_names as $name): ?>
                                            <span class="badge bg-light text-dark border ms-1"><?php echo $name; ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-muted">No sections</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $teacher['is_active'] ? 'success' : 'danger'; ?>">
                                        <?php echo $teacher['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm" role="group">
                                        <a href="edit.php?id=<?php echo $teacher['user_id']; ?>" class="btn btn-outline-primary" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="assign_students.php?id=<?php echo $teacher['user_id']; ?>&grade=<?php echo urlencode($selected_grade); ?>" 
                                           class="btn btn-outline-info" title="Assign Students">
                                            <i class="fas fa-user-graduate"></i>
                                        </a>
                                        <!-- ✅ REMOVED: Assign Subject button -->
                                        <a href="delete.php?id=<?php echo $teacher['user_id']; ?>" 
                                           class="btn btn-outline-danger" 
                                           title="Delete"
                                           onclick="return confirm('Are you sure you want to delete teacher: <?php echo htmlspecialchars($teacher['last_name'] . ', ' . $teacher['first_name']); ?>? This action cannot be undone.')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center py-5 text-muted">
                <i class="fas fa-chalkboard-teacher fa-3x d-block mb-3"></i>
                <h5><?php echo $selected_grade ? 'No teachers assigned to ' . $selected_grade : 'No teachers found'; ?></h5>
                <p><?php echo $selected_grade ? 'Please assign teachers to sections first.' : 'Click "Add Teacher" to create a new teacher.'; ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ============================================================ -->
<!-- ASSIGN SUBJECT MODAL -->
<!-- ============================================================ -->
<div class="modal fade" id="assignSubjectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-user-plus text-primary me-2"></i>Assign Subject to Teacher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    <input type="hidden" name="action" value="assign_subject">
                    <input type="hidden" name="grade_level" value="<?php echo htmlspecialchars($selected_grade); ?>">
                    <input type="hidden" name="strand" value="<?php echo htmlspecialchars($selected_strand); ?>">
                    <input type="hidden" name="section_id" value="<?php echo $selected_section; ?>">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Select Teacher <span class="text-danger">*</span></label>
                            <select name="teacher_id" class="form-select" required>
                                <option value="">-- Select Teacher --</option>
                                <?php foreach ($all_teachers as $teacher): ?>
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
                            <label class="form-label">Select Subject <span class="text-danger">*</span></label>
                            <select name="subject_code" class="form-select" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($section_subjects as $subject): ?>
                                    <option value="<?php echo $subject['subject_code']; ?>">
                                        <?php echo htmlspecialchars($subject['subject_code'] . ' - ' . $subject['subject_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="alert alert-info mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        Assign a teacher to handle a subject for section: 
                        <strong><?php echo htmlspecialchars($section_info['section_name'] ?? ''); ?></strong>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Assign Subject
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAssignModal(subjectCode, subjectName) {
    var modal = new bootstrap.Modal(document.getElementById('assignSubjectModal'));
    var select = document.querySelector('select[name="subject_code"]');
    for (var i = 0; i < select.options.length; i++) {
        if (select.options[i].value === subjectCode) {
            select.options[i].selected = true;
            break;
        }
    }
    modal.show();
}
</script>

<?php include '../../includes/footer.php'; ?>