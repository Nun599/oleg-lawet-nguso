<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/subjects/index.php
// Subject management - Grade Level Boxes UI

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Subject Management';
$current_page = 'subjects';
$base_url = '../../';

$selected_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$selected_strand = isset($_GET['strand']) ? sanitize($_GET['strand']) : '';
$selected_section = isset($_GET['section']) ? sanitize($_GET['section']) : '';

// Get active school year
$active_sy = getRecord("SELECT sy_id, sy_name FROM school_years WHERE is_active = 1");
$school_year_id = $active_sy ? $active_sy['sy_id'] : 0;

// Get all sections grouped by grade level
$all_sections = getRecords("
    SELECT section_id, section_name, grade_level, strand 
    FROM sections 
    WHERE is_active = 1 
    ORDER BY grade_level, section_name
");

// Group sections by grade level
$sections_by_grade = [];
foreach ($all_sections as $sec) {
    $sections_by_grade[$sec['grade_level']][] = $sec;
}

// GET SECTIONS FOR SELECTED GRADE AND STRAND
$filtered_sections = [];
if ($selected_grade && $selected_strand) {
    // For SHS: filter by strand
    foreach ($sections_by_grade[$selected_grade] as $sec) {
        if ($sec['strand'] === $selected_strand) {
            $filtered_sections[] = $sec;
        }
    }
} elseif ($selected_grade) {
    // For JHS: show all sections (no strand filter)
    $filtered_sections = $sections_by_grade[$selected_grade] ?? [];
}

// GET SUBJECTS FOR SELECTED SECTION WITH TEACHER INFO
$section_subjects = [];
$section_info = null;

if ($selected_section) {
    $section_info = getRecord("SELECT * FROM sections WHERE section_id = ?", [$selected_section]);
    if ($section_info) {
        // Get subjects with teacher assignments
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
        
        if ($section_info['grade_level'] === 'Grade 11' || $section_info['grade_level'] === 'Grade 12') {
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


// ============================================================
// OVERVIEW DATA (shown when no grade is selected yet)
// ============================================================
$subj_overview = [];
$subjects_by_grade_count = [];
$unassigned = [];
if (!$selected_grade) {
    $subj_overview['total'] = (int)(getRecord("SELECT COUNT(*) AS c FROM subjects WHERE is_active = 1")['c'] ?? 0);
    $subj_overview['jhs'] = (int)(getRecord("SELECT COUNT(*) AS c FROM subjects WHERE is_active = 1 AND grade_level IN ('Grade 7','Grade 8','Grade 9','Grade 10')")['c'] ?? 0);
    $subj_overview['shs'] = (int)(getRecord("SELECT COUNT(*) AS c FROM subjects WHERE is_active = 1 AND grade_level IN ('Grade 11','Grade 12')")['c'] ?? 0);
    $subj_overview['assigned'] = (int)(getRecord("SELECT COUNT(*) AS c FROM teacher_subjects WHERE school_year_id = ?", [$school_year_id])['c'] ?? 0);

    $rows = getRecords("
        SELECT grade_level, COUNT(*) AS total
        FROM subjects WHERE is_active = 1 GROUP BY grade_level
    ");
    foreach ($rows as $r) { $subjects_by_grade_count[$r['grade_level']] = (int)$r['total']; }

    $unassigned = getRecords("
        SELECT s.subject_code, s.subject_name, s.grade_level, s.strand
        FROM subjects s
        WHERE s.is_active = 1
          AND NOT EXISTS (
              SELECT 1 FROM teacher_subjects ts
              WHERE ts.subject_code = s.subject_code AND ts.school_year_id = ?
          )
        ORDER BY s.grade_level, s.subject_name
        LIMIT 10
    ", [$school_year_id]);
}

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
    .no-subjects {
        padding: 30px;
        text-align: center;
        color: #999;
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
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-book text-primary me-2"></i>Subject Management</h2>
            <!-- BUTTONS REMOVED - Wala nang Add Subject at Manage Sections -->
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- GRADE LEVEL CARDS -->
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
                 onclick="window.location.href='?grade=<?php echo urlencode($grade); ?>&strand=&section='">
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
<!-- OVERVIEW PANEL (fills the page when no grade is selected) -->
<!-- ============================================================ -->
<?php if (!$selected_grade): ?>
<div class="row g-3 mb-4">
    <?php
    $tiles = [
        ['Total Subjects', $subj_overview['total'], 'fa-book', '#e3f2fd', '#1565c0'],
        ['Junior High Subjects', $subj_overview['jhs'], 'fa-school', '#e8f5e9', '#2e7d32'],
        ['Senior High Subjects', $subj_overview['shs'], 'fa-graduation-cap', '#fff8e1', '#ef6c00'],
        ['Teacher Assignments', $subj_overview['assigned'], 'fa-user-check', '#f3e5f5', '#6a1b9a'],
    ];
    foreach ($tiles as $t): ?>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-3"
                     style="width:48px;height:48px;background:<?php echo $t[3]; ?>;color:<?php echo $t[4]; ?>;">
                    <i class="fas <?php echo $t[2]; ?>"></i>
                </div>
                <div>
                    <div class="text-muted small text-uppercase"><?php echo $t[0]; ?></div>
                    <div class="fw-bold" style="font-size:24px;"><?php echo $t[1]; ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-chart-simple text-primary me-2"></i>Subjects per Grade Level</h5>
            </div>
            <div class="card-body pt-0">
                <?php
                $glist = ['Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12'];
                $maxc = 1;
                foreach ($glist as $g) { $maxc = max($maxc, $subjects_by_grade_count[$g] ?? 0); }
                foreach ($glist as $g):
                    $val = $subjects_by_grade_count[$g] ?? 0;
                    $pct = round(($val / $maxc) * 100);
                ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold"><?php echo $g; ?></span>
                        <span class="text-muted"><?php echo $val; ?> subjects</span>
                    </div>
                    <div class="progress" style="height:8px;">
                        <div class="progress-bar" style="width:<?php echo $pct; ?>%;"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-triangle-exclamation text-warning me-2"></i>Subjects Without Teacher</h5>
                <span class="badge bg-secondary"><?php echo count($unassigned); ?></span>
            </div>
            <div class="card-body pt-0">
                <?php if (empty($unassigned)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="fas fa-circle-check fa-2x mb-2 d-block text-success"></i>
                        Lahat ng subject ay may assigned teacher para sa active school year.
                    </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="text-uppercase text-muted small">
                            <tr><th>Code</th><th>Subject</th><th>Grade</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($unassigned as $u): ?>
                            <tr>
                                <td class="text-muted"><?php echo htmlspecialchars($u['subject_code']); ?></td>
                                <td class="fw-semibold"><?php echo htmlspecialchars($u['subject_name']); ?></td>
                                <td><?php echo htmlspecialchars($u['grade_level']); ?><?php echo !empty($u['strand']) ? ' - ' . htmlspecialchars($u['strand']) : ''; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
                <div class="alert alert-light border mt-3 mb-0 small">
                    <i class="fas fa-circle-info text-primary me-1"></i>
                    Pumili ng grade level sa taas para i-manage ang subjects at teacher assignments per section.
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>


<!-- ============================================================ -->
<!-- STRAND FILTER FOR SHS (Grade 11 & 12) ONLY -->
<!-- ============================================================ -->
<?php if ($selected_grade && ($selected_grade === 'Grade 11' || $selected_grade === 'Grade 12') && !$selected_strand): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3">
            <h5 class="mb-0">
                <i class="fas fa-layer-group text-primary me-2"></i>
                Select Strand for <?php echo $selected_grade; ?>
            </h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <?php 
                $strands = ['GAS', 'HUMSS'];
                foreach ($strands as $strand):
                    $strand_sections = 0;
                    foreach ($sections_by_grade[$selected_grade] ?? [] as $sec) {
                        if ($sec['strand'] === $strand) {
                            $strand_sections++;
                        }
                    }
                ?>
                    <div class="col-md-3">
                        <div class="card strand-card border-0 shadow-sm" 
                             onclick="window.location.href='?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo $strand; ?>&section='">
                            <div class="card-body text-center">
                                <div class="strand-icon <?php echo $strand === 'GAS' ? 'text-info' : 'text-primary'; ?>">
                                    <i class="fas <?php echo $strand === 'GAS' ? 'fa-flask' : 'fa-users'; ?>"></i>
                                </div>
                                <div class="strand-label"><?php echo $strand; ?></div>
                                <div class="strand-sub"><?php echo $strand_sections; ?> sections</div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- SECTIONS UNDER SELECTED GRADE & STRAND -->
<!-- ============================================================ -->
<?php if ($selected_grade && $selected_strand && !empty($filtered_sections)): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-layer-group text-primary me-2"></i>
                Sections under <?php echo $selected_grade; ?> - <?php echo $selected_strand; ?>
                <span class="badge bg-secondary ms-2"><?php echo count($filtered_sections); ?></span>
            </h5>
            <div>
                <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=&section=0" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left me-1"></i> Back to Strands
                </a>
                <a href="?grade=0&strand=&section=0" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-times me-1"></i> Clear All
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2">
                <?php foreach ($filtered_sections as $sec): 
                    $is_selected = ($selected_section == $sec['section_id']);
                ?>
                    <div class="col-md-3 col-lg-2">
                        <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo urlencode($selected_strand); ?>&section=<?php echo $sec['section_id']; ?>" 
                           class="text-decoration-none">
                            <div class="card section-card <?php echo $is_selected ? 'active' : 'border-0 shadow-sm'; ?>">
                                <div class="card-body text-center py-3">
                                    <div class="section-name <?php echo $is_selected ? 'text-primary' : 'text-dark'; ?>">
                                        <?php echo htmlspecialchars($sec['section_name']); ?>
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
<!-- SECTIONS FOR JHS (Grade 7-10) - NO STRAND DISPLAY -->
<!-- ============================================================ -->
<?php if ($selected_grade && !($selected_grade === 'Grade 11' || $selected_grade === 'Grade 12') && !empty($filtered_sections)): ?>
    <div class="card shadow-sm rounded-3 mb-4">
        <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-layer-group text-primary me-2"></i>
                Sections under <?php echo $selected_grade; ?>
                <span class="badge bg-secondary ms-2"><?php echo count($filtered_sections); ?></span>
            </h5>
            <div>
                <a href="?grade=0&strand=&section=0" class="btn btn-sm btn-outline-secondary">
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
                        <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=&section=<?php echo $sec['section_id']; ?>" 
                           class="text-decoration-none">
                            <div class="card section-card <?php echo $is_selected ? 'active' : 'border-0 shadow-sm'; ?>">
                                <div class="card-body text-center py-3">
                                    <div class="section-name <?php echo $is_selected ? 'text-primary' : 'text-dark'; ?>">
                                        <?php echo htmlspecialchars($sec['section_name']); ?>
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
<!-- SUBJECTS FOR SELECTED SECTION - STRAND COLUMN HIDDEN FOR JHS -->
<!-- ============================================================ -->
<?php if ($selected_section && $section_info): 
    $is_shs = ($section_info['grade_level'] === 'Grade 11' || $section_info['grade_level'] === 'Grade 12');
?>
    <div class="card shadow-sm rounded-3">
        <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-list text-primary me-2"></i>
                Subjects in <?php echo htmlspecialchars($section_info['section_name']); ?>
                <span class="badge bg-secondary ms-2"><?php echo count($section_subjects); ?></span>
            </h5>
            <div>
                <?php if ($selected_grade && ($selected_grade === 'Grade 11' || $selected_grade === 'Grade 12')): ?>
                    <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo urlencode($selected_strand); ?>&section=0" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Sections
                    </a>
                <?php else: ?>
                    <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=&section=0" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Sections
                    </a>
                <?php endif; ?>
                <a href="?grade=0&strand=&section=0" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-times me-1"></i> Clear
                </a>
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
                                <?php if ($is_shs): ?>
                                    <!-- STRAND COLUMN - ONLY FOR SHS (Grade 11-12) -->
                                    <th>Strand</th>
                                <?php endif; ?>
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
                                <tr>
                                    <td><?php echo $counter++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($subject['subject_code']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($subject['subject_name']); ?></td>
                                    <?php if ($is_shs): ?>
                                        <!-- STRAND COLUMN - ONLY FOR SHS -->
                                        <td>
                                            <?php if (!empty($subject['strand'])): ?>
                                                <span class="badge <?php echo $subject['strand'] == 'GAS' ? 'bg-info' : 'bg-primary'; ?>">
                                                    <?php echo htmlspecialchars($subject['strand']); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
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
                                            <!-- + BUTTON REMOVED - Wala nang Add button -->
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="no-subjects">
                    <i class="fas fa-book fa-3x d-block mb-3 text-muted"></i>
                    <h5>No subjects found for this section</h5>
                    <p class="text-muted">Please ensure subjects are added to the system for <?php echo $section_info['grade_level']; ?>.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>