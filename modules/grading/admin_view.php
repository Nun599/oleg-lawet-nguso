<?php
// modules/grading/admin_view.php
// Grade Management - Administrator (VIEW ONLY)
// Flow: Grade Level boxes -> Section boxes -> Student list -> View Student (eye icon)
// Included from modules/grading/index.php when the logged-in user is an Administrator.
// $active_sy is already available at this point.

$page_title = 'Grade Management';
$current_page = 'grading';
$base_url = BASE_URL;

$selected_grade   = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$selected_section = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;

$grade_levels = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
$grade_colors = [
    'Grade 7'  => '#4CAF50',
    'Grade 8'  => '#2196F3',
    'Grade 9'  => '#FF9800',
    'Grade 10' => '#9C27B0',
    'Grade 11' => '#F44336',
    'Grade 12' => '#607D8B',
];

// ============================================================
// ALL ACTIVE SECTIONS (grouped by grade level) — school-wide, not
// limited to any one teacher, since the admin can see everything.
// ============================================================
$all_sections = getRecords("
    SELECT
        s.section_id,
        s.section_name,
        s.grade_level,
        s.adviser_id,
        CONCAT(u.last_name, ', ', u.first_name) AS adviser_name,
        (
            SELECT COUNT(*) FROM enrollments e
            WHERE e.section_id = s.section_id
            AND e.school_year_id = ?
            AND e.enrollment_status = 'Approved'
        ) AS student_count
    FROM sections s
    LEFT JOIN users u ON s.adviser_id = u.user_id
    WHERE s.is_active = 1
    ORDER BY s.grade_level, s.section_name
", [$active_sy['sy_id']]);

$sections_by_grade = [];
foreach ($all_sections as $sec) {
    $sections_by_grade[$sec['grade_level']][] = $sec;
}

// ============================================================
// SELECTED SECTION -> STUDENT LIST
// ============================================================
$section_info = null;
$section_students = [];

if ($selected_section > 0) {
    foreach ($all_sections as $sec) {
        if ($sec['section_id'] == $selected_section) {
            $section_info = $sec;
            break;
        }
    }

    if ($section_info) {
        $section_students = getRecords("
            SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name, s.enrollment_status
            FROM students s
            INNER JOIN enrollments e ON s.student_id = e.student_id
            WHERE e.section_id = ?
            AND e.school_year_id = ?
            AND e.enrollment_status = 'Approved'
            AND s.is_active = 1
            ORDER BY s.last_name, s.first_name
        ", [$selected_section, $active_sy['sy_id']]);
    }
}

include __DIR__ . '/../../includes/header.php';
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
    .step-card .card-body { padding: 25px 20px; }
    .step-card .step-label { font-size: 18px; font-weight: 600; }
    .step-card .step-count { font-size: 13px; color: #888; }

    .section-card {
        transition: all 0.3s ease;
        cursor: pointer;
        border-radius: 10px;
    }
    .section-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 4px 15px rgba(0,0,0,0.1) !important;
    }
    .section-card .section-name { font-weight: 600; font-size: 16px; }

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
    .breadcrumb-nav .step-breadcrumb.active { background: #1565c0; color: white; }
    .breadcrumb-nav .step-breadcrumb.done { background: #e8f5e9; color: #2e7d32; }
    .breadcrumb-nav .step-breadcrumb.pending { background: #f5f5f5; color: #999; }
    .breadcrumb-nav .breadcrumb-arrow { color: #ccc; margin: 0 5px; }

    .view-only-badge {
        background: #eef4fb;
        color: #1565c0;
        font-weight: 600;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 13px;
    }

    .student-name { font-weight: 600; color: #1a1a2e; }
    .btn-eye {
        background: #eef4fb;
        color: #1565c0;
        border: none;
        width: 34px;
        height: 34px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all .2s ease;
    }
    .btn-eye:hover { background: #1565c0; color: #fff; }
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2 class="mb-0"><i class="fas fa-calculator text-primary me-2"></i>Grade Management</h2>
            <span class="view-only-badge"><i class="fas fa-eye me-1"></i> View Only</span>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- BREADCRUMB -->
<!-- ============================================================ -->
<div class="breadcrumb-nav">
    <?php
    $bc_step = $selected_section > 0 ? 3 : (!empty($selected_grade) ? 2 : 1);
    $bc_steps = [
        1 => ['label' => 'Grade Level', 'icon' => 'fa-layer-group'],
        2 => ['label' => 'Sections', 'icon' => 'fa-list'],
        3 => ['label' => 'Students', 'icon' => 'fa-users'],
    ];
    foreach ($bc_steps as $num => $info):
        $class = $bc_step == $num ? 'active' : ($bc_step > $num ? 'done' : 'pending');
    ?>
        <?php if ($num > 1): ?><span class="breadcrumb-arrow"><i class="fas fa-chevron-right"></i></span><?php endif; ?>
        <span class="step-breadcrumb <?php echo $class; ?>">
            <i class="fas <?php echo $info['icon']; ?> me-1"></i><?php echo $info['label']; ?>
        </span>
    <?php endforeach; ?>
</div>

<?php if ($selected_section > 0 && $section_info): ?>
    <!-- ============================================================ -->
    <!-- STEP 3: STUDENTS IN SELECTED SECTION -->
    <!-- ============================================================ -->
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="mb-0">
            <i class="fas fa-users text-primary me-2"></i>
            Students in <?php echo htmlspecialchars($section_info['grade_level'] . ' - ' . $section_info['section_name']); ?>
            <span class="badge bg-secondary ms-2"><?php echo count($section_students); ?></span>
            <div class="mt-1" style="font-size: 13px; font-weight: 400; color: #888;">
                <i class="fas fa-chalkboard-teacher me-1"></i> Adviser:
                <?php echo !empty($section_info['adviser_name']) ? htmlspecialchars($section_info['adviser_name']) : 'Not yet assigned'; ?>
            </div>
        </h4>
        <a href="?grade=<?php echo urlencode($selected_grade); ?>" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to Sections
        </a>
    </div>

    <?php if (empty($section_students)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i> No students enrolled in this section yet.
        </div>
    <?php else: ?>
        <div class="card shadow-sm rounded-3">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>LRN</th>
                                <th>Student Name</th>
                                <th>Status</th>
                                <th style="width: 70px;" class="text-center">View</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $counter = 1; ?>
                            <?php foreach ($section_students as $student): ?>
                                <tr>
                                    <td><?php echo $counter++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                                    <td><span class="badge bg-success"><?php echo htmlspecialchars($student['enrollment_status']); ?></span></td>
                                    <td class="text-center">
                                        <a href="view_student.php?id=<?php echo $student['student_id']; ?>&grade=<?php echo urlencode($selected_grade); ?>&section_id=<?php echo $selected_section; ?>"
                                           class="btn-eye" title="View student">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>

<?php elseif (!empty($selected_grade)): ?>
    <!-- ============================================================ -->
    <!-- STEP 2: SECTIONS UNDER SELECTED GRADE -->
    <!-- ============================================================ -->
    <?php $grade_sections = $sections_by_grade[$selected_grade] ?? []; ?>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="mb-0">
            <i class="fas fa-layer-group text-primary me-2"></i>
            Sections in <?php echo htmlspecialchars($selected_grade); ?>
            <span class="badge bg-secondary ms-2"><?php echo count($grade_sections); ?></span>
        </h4>
        <a href="index.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to Grade Levels
        </a>
    </div>

    <?php if (empty($grade_sections)): ?>
        <div class="alert alert-info"><i class="fas fa-info-circle me-2"></i> No active sections under this grade level.</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($grade_sections as $section): ?>
                <div class="col-md-4 col-lg-3">
                    <div class="card section-card border-0 shadow-sm">
                        <div class="card-body text-center" style="cursor:pointer;"
                             onclick="window.location.href='?grade=<?php echo urlencode($selected_grade); ?>&section_id=<?php echo $section['section_id']; ?>'">
                            <div class="section-name text-primary">
                                <i class="fas fa-users me-2"></i><?php echo htmlspecialchars($section['section_name']); ?>
                            </div>
                            <div class="text-muted small mt-1">
                                <?php if (!empty($section['adviser_name'])): ?>
                                    <?php echo htmlspecialchars($section['adviser_name']); ?>
                                <?php else: ?>
                                    No adviser assigned
                                <?php endif; ?>
                            </div>
                            <div class="text-muted small"><?php echo $section['student_count'] ?? 0; ?> students</div>
                        </div>
                        <?php if (empty($section['adviser_name'])): ?>
                            <div class="text-center pb-2">
                                <a href="<?php echo BASE_URL; ?>modules/teachers/index.php?grade=<?php echo urlencode($selected_grade); ?>&section=<?php echo $section['section_id']; ?>"
                                   class="small" onclick="event.stopPropagation();">
                                    <i class="fas fa-user-plus me-1"></i>Assign adviser
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>

<?php else: ?>
    <!-- ============================================================ -->
    <!-- STEP 1: GRADE LEVEL CARDS -->
    <!-- ============================================================ -->
    <div class="row g-3">
        <?php foreach ($grade_levels as $grade):
            $grade_sections = $sections_by_grade[$grade] ?? [];
            if (empty($grade_sections)) continue;
            $color = $grade_colors[$grade];
            $display = str_replace('Grade ', '', $grade);
            $total_students = array_sum(array_column($grade_sections, 'student_count'));
        ?>
            <div class="col-md-4 col-lg-2">
                <div class="card step-card border-0 shadow-sm" onclick="window.location.href='?grade=<?php echo urlencode($grade); ?>'">
                    <div class="card-body text-center">
                        <div class="step-icon" style="color: <?php echo $color; ?>">
                            <span style="font-size: 32px; font-weight: 700;"><?php echo $display; ?></span>
                        </div>
                        <div class="step-label"><?php echo $grade; ?></div>
                        <div class="step-count">
                            <?php echo count($grade_sections) . ' section' . (count($grade_sections) > 1 ? 's' : ''); ?>
                            &middot; <?php echo $total_students; ?> students
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (empty($all_sections)): ?>
        <div class="alert alert-warning mt-3">
            <i class="fas fa-exclamation-triangle me-2"></i> No active sections found for the current school year.
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
