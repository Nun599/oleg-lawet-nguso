<?php
// modules/students/index.php
// Student management - Grade Level → Sections → Students

require_once '../../config/database.php';
require_once '../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Student Management';
$current_page = 'students';
$base_url = BASE_URL;

$selected_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$selected_strand = isset($_GET['strand']) ? sanitize($_GET['strand']) : '';
$selected_section = isset($_GET['section']) ? intval($_GET['section']) : 0;

// Get active school year
$active_sy = getRecord("SELECT sy_id, sy_name FROM school_years WHERE is_active = 1");
$school_year_id = $active_sy ? $active_sy['sy_id'] : 0;

// Get all sections grouped by grade level
$all_sections = getRecords("
    SELECT s.section_id, s.section_name, s.grade_level, s.strand, s.capacity, s.current_enrollment,
           CONCAT(adv.last_name, ', ', adv.first_name) AS adviser_name
    FROM sections s
    LEFT JOIN users adv ON s.adviser_id = adv.user_id
    WHERE s.is_active = 1 
    ORDER BY s.grade_level, s.section_name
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
    } else {
        // SHS but no strand selected yet - show all sections (or empty)
        $filtered_sections = [];
    }
}

// Get students for selected section - Only show ACTIVE students (is_active = 1)
$section_students = [];
$section_info = null;

if ($selected_section > 0) {
    $section_info = getRecord("
        SELECT sec.*, CONCAT(adv.last_name, ', ', adv.first_name) AS adviser_name
        FROM sections sec
        LEFT JOIN users adv ON sec.adviser_id = adv.user_id
        WHERE sec.section_id = ?
    ", [$selected_section]);
    if ($section_info) {
        $section_students = getRecords("
            SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name,
                   s.grade_level, s.strand, s.enrollment_status, s.email, s.contact_number,
                   e.enrollment_date
            FROM students s
            JOIN enrollments e ON s.student_id = e.student_id
            WHERE e.section_id = ? 
            AND e.school_year_id = ?
            AND e.enrollment_status = 'Approved'
            AND s.is_active = 1
            ORDER BY s.last_name, s.first_name
        ", [$selected_section, $school_year_id]);
    }
}


// ============================================================
// OVERVIEW DATA (shown when no grade is selected yet)
// ============================================================
$search_q = isset($_GET['q']) ? trim(sanitize($_GET['q'])) : '';
$overview = [];
$recent_enrollments = [];
$search_results = [];
$grade_totals = [];

if (!$selected_grade) {
    $overview['total_students'] = (int)(getRecord("SELECT COUNT(*) AS c FROM students WHERE is_active = 1")['c'] ?? 0);
    $overview['enrolled'] = (int)(getRecord("SELECT COUNT(*) AS c FROM enrollments WHERE school_year_id = ? AND enrollment_status = 'Approved'", [$school_year_id])['c'] ?? 0);
    $overview['pending'] = (int)(getRecord("SELECT COUNT(*) AS c FROM enrollments WHERE school_year_id = ? AND enrollment_status = 'Pending'", [$school_year_id])['c'] ?? 0);
    $overview['sections'] = count($all_sections);
    $overview['capacity'] = 0;
    foreach ($all_sections as $sec) { $overview['capacity'] += (int)$sec['capacity']; }

    $grade_totals = getRecords("
        SELECT s.grade_level, COUNT(*) AS total
        FROM enrollments e
        JOIN students s ON s.student_id = e.student_id
        WHERE e.school_year_id = ? AND e.enrollment_status = 'Approved' AND s.is_active = 1
        GROUP BY s.grade_level
    ", [$school_year_id]);
    $grade_totals_map = [];
    foreach ($grade_totals as $g) { $grade_totals_map[$g['grade_level']] = (int)$g['total']; }

    $recent_enrollments = getRecords("
        SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.grade_level,
               e.enrollment_status, e.enrollment_date, sec.section_name
        FROM enrollments e
        JOIN students s ON s.student_id = e.student_id
        LEFT JOIN sections sec ON sec.section_id = e.section_id
        WHERE e.school_year_id = ?
        ORDER BY e.enrollment_date DESC, e.enrollment_id DESC
        LIMIT 8
    ", [$school_year_id]);

    if ($search_q !== '') {
        $like = '%' . $search_q . '%';
        $search_results = getRecords("
            SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name,
                   s.grade_level, s.strand, s.enrollment_status, sec.section_name
            FROM students s
            LEFT JOIN enrollments e ON e.student_id = s.student_id AND e.school_year_id = ?
            LEFT JOIN sections sec ON sec.section_id = e.section_id
            WHERE s.is_active = 1
              AND (s.lrn LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?
                   OR CONCAT(s.first_name,' ',s.last_name) LIKE ?)
            ORDER BY s.last_name, s.first_name
            LIMIT 25
        ", [$school_year_id, $like, $like, $like, $like]);
    }
}
if (!isset($grade_totals_map)) { $grade_totals_map = []; }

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
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-user-graduate text-primary me-2"></i>Student Management</h2>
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
                 onclick="window.location.href='?grade=<?php echo urlencode($grade); ?>&strand=&section=0'">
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
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-3"
                     style="width:48px;height:48px;background:#e3f2fd;color:#1565c0;">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <div>
                    <div class="text-muted small text-uppercase">Active Students</div>
                    <div class="fw-bold" style="font-size:24px;"><?php echo $overview['total_students']; ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-3"
                     style="width:48px;height:48px;background:#e8f5e9;color:#2e7d32;">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div>
                    <div class="text-muted small text-uppercase">Enrolled (<?php echo $active_sy ? $active_sy['sy_name'] : 'No SY'; ?>)</div>
                    <div class="fw-bold" style="font-size:24px;"><?php echo $overview['enrolled']; ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-3"
                     style="width:48px;height:48px;background:#fff8e1;color:#ef6c00;">
                    <i class="fas fa-hourglass-half"></i>
                </div>
                <div>
                    <div class="text-muted small text-uppercase">Pending Approval</div>
                    <div class="fw-bold" style="font-size:24px;"><?php echo $overview['pending']; ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-body d-flex align-items-center">
                <div class="rounded-circle d-flex align-items-center justify-content-center me-3"
                     style="width:48px;height:48px;background:#f3e5f5;color:#6a1b9a;">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div>
                    <div class="text-muted small text-uppercase">Sections / Slots</div>
                    <div class="fw-bold" style="font-size:24px;"><?php echo $overview['sections']; ?> <span class="text-muted fw-normal" style="font-size:14px;">/ <?php echo $overview['capacity']; ?></span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-center">
            <div class="col-md-9">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fas fa-search text-muted"></i></span>
                    <input type="text" name="q" class="form-control border-start-0"
                           value="<?php echo htmlspecialchars($search_q); ?>"
                           placeholder="Search all students by LRN or name (no need to pick a grade)">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-primary flex-grow-1"><i class="fas fa-search me-1"></i> Search</button>
                <?php if ($search_q !== ''): ?>
                    <a href="?" class="btn btn-outline-secondary">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if ($search_q !== ''): ?>
<div class="card border-0 shadow-sm rounded-3 mb-4">
    <div class="card-header bg-white border-0 pt-3">
        <h5 class="mb-0"><i class="fas fa-list text-primary me-2"></i>Search Results
            <span class="badge bg-secondary ms-2"><?php echo count($search_results); ?></span></h5>
    </div>
    <div class="card-body pt-0">
        <?php if (empty($search_results)): ?>
            <div class="text-center text-muted py-4">
                <i class="fas fa-user-slash fa-2x mb-2 d-block"></i>
                No student matched "<?php echo htmlspecialchars($search_q); ?>".
            </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="text-uppercase text-muted small">
                    <tr><th>LRN</th><th>Student Name</th><th>Grade</th><th>Section</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($search_results as $st): ?>
                    <tr>
                        <td class="text-muted"><?php echo htmlspecialchars($st['lrn']); ?></td>
                        <td class="fw-semibold"><?php echo htmlspecialchars($st['last_name'] . ', ' . $st['first_name'] . ' ' . ($st['middle_name'] ?? '')); ?></td>
                        <td><?php echo htmlspecialchars($st['grade_level']); ?><?php echo !empty($st['strand']) ? ' - ' . htmlspecialchars($st['strand']) : ''; ?></td>
                        <td><?php echo $st['section_name'] ? htmlspecialchars($st['section_name']) : '<span class="text-muted">Unassigned</span>'; ?></td>
                        <td><span class="badge bg-<?php echo $st['enrollment_status'] === 'Enrolled' || $st['enrollment_status'] === 'Approved' ? 'success' : 'warning'; ?>"><?php echo htmlspecialchars($st['enrollment_status']); ?></span></td>
                        <td class="text-end">
                            <a href="edit.php?id=<?php echo (int)$st['student_id']; ?>" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-edit"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-clock text-primary me-2"></i>Recent Enrollment Activity</h5>
            </div>
            <div class="card-body pt-0">
                <?php if (empty($recent_enrollments)): ?>
                    <div class="text-center text-muted py-4">
                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                        Wala pang enrollment record para sa active school year.
                    </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="text-uppercase text-muted small">
                            <tr><th>Student</th><th>Grade</th><th>Section</th><th>Status</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recent_enrollments as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($r['last_name'] . ', ' . $r['first_name']); ?></td>
                                <td><?php echo htmlspecialchars($r['grade_level']); ?></td>
                                <td><?php echo $r['section_name'] ? htmlspecialchars($r['section_name']) : '<span class="text-muted">-</span>'; ?></td>
                                <td>
                                    <?php $st = $r['enrollment_status']; ?>
                                    <span class="badge bg-<?php echo $st === 'Approved' ? 'success' : ($st === 'Pending' ? 'warning' : 'secondary'); ?>"><?php echo htmlspecialchars($st); ?></span>
                                </td>
                                <td class="text-muted small"><?php echo $r['enrollment_date'] ? date('M d, Y', strtotime($r['enrollment_date'])) : '-'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-chart-simple text-primary me-2"></i>Students per Grade Level</h5>
            </div>
            <div class="card-body pt-0">
                <?php
                $max_total = 1;
                foreach ($grade_levels_preview = ['Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12'] as $g) {
                    $max_total = max($max_total, $grade_totals_map[$g] ?? 0);
                }
                foreach ($grade_levels_preview as $g):
                    $val = $grade_totals_map[$g] ?? 0;
                    $pct = $max_total > 0 ? round(($val / $max_total) * 100) : 0;
                ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold"><?php echo $g; ?></span>
                            <span class="text-muted"><?php echo $val; ?> students</span>
                        </div>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar" role="progressbar" style="width: <?php echo $pct; ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div class="alert alert-light border mt-3 mb-0 small">
                    <i class="fas fa-circle-info text-primary me-1"></i>
                    Pumili ng grade level sa taas para makita ang sections at listahan ng mga estudyante.
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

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
                             onclick="window.location.href='?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo $strand; ?>&section=0'">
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
                <i class="fas fa-layer-group text-primary me-2"></i>
                Sections in <?php echo $selected_grade; ?>
                <?php if ($selected_strand): ?>
                    - <?php echo $selected_strand; ?>
                <?php endif; ?>
                <span class="badge bg-secondary ms-2"><?php echo count($filtered_sections); ?></span>
            </h5>
            <div>
                <?php if ($is_shs_grade && $selected_strand): ?>
                    <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=&section=0" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Back to Strands
                    </a>
                <?php endif; ?>
                <a href="?grade=0&strand=&section=0" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-times me-1"></i> Clear
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-2">
                <?php foreach ($filtered_sections as $sec): 
                    $is_selected = ($selected_section == $sec['section_id']);
                    $is_shs = ($selected_grade === 'Grade 11' || $selected_grade === 'Grade 12');
                ?>
                    <div class="col-md-3 col-lg-2">
                        <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo urlencode($selected_strand); ?>&section=<?php echo $sec['section_id']; ?>" 
                           class="text-decoration-none">
                            <div class="card section-card <?php echo $is_selected ? 'active' : 'border-0 shadow-sm'; ?>">
                                <div class="card-body text-center py-3">
                                    <div class="section-name <?php echo $is_selected ? 'text-primary' : 'text-dark'; ?>">
                                        <?php echo htmlspecialchars($sec['section_name']); ?>
                                    </div>
                                    <?php if ($is_shs && !empty($sec['strand'])): ?>
                                        <div class="section-strand">
                                            <span class="badge bg-info"><?php echo htmlspecialchars($sec['strand']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                    <div class="mt-1">
                                        <span class="badge bg-secondary">
                                            <?php echo $sec['current_enrollment'] ?? 0; ?>/<?php echo $sec['capacity'] ?? 45; ?>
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
<!-- STEP 4: STUDENTS IN SELECTED SECTION -->
<!-- ============================================================ -->
<?php if ($selected_section > 0 && $section_info): 
    // ✅ Check if this is SHS (Grade 11-12) to show strand column
    $show_strand = ($section_info['grade_level'] === 'Grade 11' || $section_info['grade_level'] === 'Grade 12');
?>
    <div class="card shadow-sm rounded-3">
        <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-users text-primary me-2"></i>
                Students in <?php echo htmlspecialchars($section_info['section_name']); ?>
                <span class="badge bg-secondary ms-2"><?php echo count($section_students); ?> students</span>
                <div class="mt-1" style="font-size: 13px; font-weight: 400; color: #888;">
                    <i class="fas fa-chalkboard-teacher me-1"></i> Adviser:
                    <?php echo htmlspecialchars($section_info['adviser_name'] ?? 'Not yet assigned'); ?>
                </div>
            </h5>
            <div>
                <a href="?grade=<?php echo urlencode($selected_grade); ?>&strand=<?php echo urlencode($selected_strand); ?>&section=0" 
                   class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left me-1"></i> Back to Sections
                </a>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (count($section_students) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>LRN</th>
                                <th>Student Name</th>
                                <th>Grade Level</th>
                                <?php if ($show_strand): ?>
                                    <!-- ✅ STRAND COLUMN - ONLY FOR SHS (Grade 11-12) -->
                                    <th>Strand</th>
                                <?php endif; ?>
                                <th>Email</th>
                                <th>Contact</th>
                                <th>Enrollment Date</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; ?>
                            <?php foreach ($section_students as $student): ?>
                                <tr>
                                    <td><?php echo $counter++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
                                    <td>
                                        <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?>
                                        <?php if (!empty($student['middle_name'])): ?>
                                            <?php echo htmlspecialchars($student['middle_name']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($student['grade_level']); ?></td>
                                    <?php if ($show_strand): ?>
                                        <!-- ✅ STRAND COLUMN - ONLY FOR SHS -->
                                        <td>
                                            <?php if (!empty($student['strand'])): ?>
                                                <span class="badge bg-info"><?php echo htmlspecialchars($student['strand']); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></td>
                                    <td><?php echo htmlspecialchars($student['contact_number'] ?? 'N/A'); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($student['enrollment_date'])); ?></td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="view.php?id=<?php echo $student['student_id']; ?>" class="btn btn-outline-primary" title="View">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="edit.php?id=<?php echo $student['student_id']; ?>" class="btn btn-outline-success" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <?php if (hasRole('Administrator')): ?>
                                            <button type="button" class="btn btn-outline-danger" title="Delete" 
                                                    onclick="showDeleteOptions(<?php echo $student['student_id']; ?>, '<?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                            <?php else: ?>
                                            <button type="button" class="btn btn-outline-danger" title="Delete" 
                                                    onclick="showDeleteModal(<?php echo $student['student_id']; ?>, '<?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?>')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="fas fa-users fa-3x d-block mb-3"></i>
                    <h5>No students enrolled in this section</h5>
                    <p>Students will appear here after enrollment approval.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- DELETE MODALS -->
<!-- ============================================================ -->

<!-- SOFT DELETE MODAL -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: #dc3545; color: white; border-radius: 10px 10px 0 0;">
                <h5 class="modal-title"><i class="fas fa-trash-alt me-2"></i>Confirm Delete</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding: 25px;">
                <div class="text-center mb-3">
                    <i class="fas fa-trash-alt" style="font-size: 45px; color: #dc3545;"></i>
                </div>
                <p class="text-center" id="deleteMessage" style="font-size: 16px;">Are you sure you want to delete this student?</p>
                <p class="text-center text-muted small" id="deleteSubMessage">This can be restored later.</p>
            </div>
            <div class="modal-footer" style="border-top: none; padding: 0 25px 20px 25px;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 8px; padding: 8px 25px;">Cancel</button>
                <a href="#" id="confirmDeleteBtn" class="btn btn-danger" style="border-radius: 8px; padding: 8px 25px;">
                    <i class="fas fa-trash me-1"></i> Delete
                </a>
            </div>
        </div>
    </div>
</div>

<!-- PERMANENT DELETE MODAL -->
<div class="modal fade" id="permanentDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: #dc3545; color: white; border-radius: 10px 10px 0 0;">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Permanent Delete</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="padding: 25px;">
                <div class="text-center mb-3">
                    <i class="fas fa-exclamation-triangle" style="font-size: 45px; color: #dc3545;"></i>
                </div>
                <p class="text-center" id="permanentDeleteMessage" style="font-size: 16px;"><strong>This action cannot be undone!</strong></p>
                <div class="alert alert-danger mt-3" style="border-radius: 8px;">
                    <i class="fas fa-info-circle me-2"></i>
                    This will permanently delete:
                    <ul class="mt-2 mb-0" style="list-style: none; padding-left: 0;">
                        <li><i class="fas fa-times-circle text-danger me-2"></i>Student record</li>
                        <li><i class="fas fa-times-circle text-danger me-2"></i>All grades</li>
                        <li><i class="fas fa-times-circle text-danger me-2"></i>All enrollments</li>
                        <li><i class="fas fa-times-circle text-danger me-2"></i>All related records</li>
                    </ul>
                </div>
                <p class="text-muted small mt-2"><i class="fas fa-info-circle me-1"></i>This action is logged for security.</p>
            </div>
            <div class="modal-footer" style="border-top: none; padding: 0 25px 20px 25px;">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 8px; padding: 8px 25px;">Cancel</button>
                <a href="#" id="confirmPermanentDeleteBtn" class="btn btn-danger" style="border-radius: 8px; padding: 8px 25px;">
                    <i class="fas fa-trash me-1"></i> Delete Permanently
                </a>
            </div>
        </div>
    </div>
</div>

<!-- SweetAlert2 CDN -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
function showDeleteOptions(id, name) {
    Swal.fire({
        title: 'Delete Student',
        text: 'Choose delete type for: ' + name,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="fas fa-trash me-1"></i> Soft Delete',
        cancelButtonText: 'Cancel',
        showDenyButton: true,
        denyButtonText: '<i class="fas fa-skull me-1"></i> Permanent Delete',
        denyButtonColor: '#dc3545'
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById('deleteMessage').innerHTML = 'Are you sure you want to delete <strong>' + name + '</strong>?';
            document.getElementById('deleteSubMessage').innerHTML = 'This can be restored later.';
            document.getElementById('confirmDeleteBtn').href = 'delete.php?id=' + id + '&from=index';
            var modal = new bootstrap.Modal(document.getElementById('deleteModal'));
            modal.show();
        } else if (result.isDenied) {
            document.getElementById('permanentDeleteMessage').innerHTML = 'Are you sure you want to <strong>PERMANENTLY DELETE</strong> <strong>' + name + '</strong>?<br><small class="text-muted">This action cannot be undone.</small>';
            document.getElementById('confirmPermanentDeleteBtn').href = 'delete_permanent.php?id=' + id + '&confirm=yes&from=index';
            var modal = new bootstrap.Modal(document.getElementById('permanentDeleteModal'));
            modal.show();
        }
    });
}

function showDeleteModal(id, name) {
    document.getElementById('deleteMessage').innerHTML = 'Are you sure you want to delete <strong>' + name + '</strong>?';
    document.getElementById('deleteSubMessage').innerHTML = 'This can be restored later.';
    document.getElementById('confirmDeleteBtn').href = 'delete.php?id=' + id + '&from=index';
    var modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
}
</script>

<?php include '../../includes/footer.php'; ?>