<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/students/teacher_students.php
// Teacher view - My Students (Students handled by the teacher)

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

// Only Teachers can access this page
if (!hasRole('Teacher')) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'My Students';
$current_page = 'students';
$base_url = BASE_URL;

$teacher_id = $_SESSION['user_id'];

// Get selected grade filter
$selected_grade = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';

// Get active school year
$active_sy = getRecord("SELECT sy_id, sy_name FROM school_years WHERE is_active = 1");
$school_year_id = $active_sy ? $active_sy['sy_id'] : 0;

// Get teacher's assigned sections with students
$teacher_sections = getRecords("
    SELECT DISTINCT ts.section_id, s.section_name, s.grade_level, s.strand,
           COUNT(DISTINCT ts.subject_code) as subject_count
    FROM teacher_subjects ts
    JOIN sections s ON ts.section_id = s.section_id
    WHERE ts.teacher_id = ? AND ts.school_year_id = ?
    GROUP BY ts.section_id
    ORDER BY s.grade_level, s.section_name
", [$teacher_id, $school_year_id]);

// Get students per section - ONLY sections with students
$section_students = [];
$total_students = 0;
$available_grades = [];

foreach ($teacher_sections as $section) {
    // Check if section matches selected grade filter
    if (!empty($selected_grade) && $section['grade_level'] != $selected_grade) {
        continue;
    }
    
    $students = getRecords("
        SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.middle_name,
               s.grade_level, s.strand, s.enrollment_status
        FROM students s
        JOIN enrollments e ON s.student_id = e.student_id
        WHERE e.section_id = ? 
        AND e.school_year_id = ?
        AND e.enrollment_status = 'Approved'
        AND s.is_active = 1
        ORDER BY s.last_name, s.first_name
    ", [$section['section_id'], $school_year_id]);
    
    // Track available grade levels for filter
    if (!in_array($section['grade_level'], $available_grades)) {
        $available_grades[] = $section['grade_level'];
    }
    
    // ONLY ADD SECTION IF IT HAS STUDENTS
    if (count($students) > 0) {
        $section_students[$section['section_id']] = [
            'section' => $section,
            'students' => $students,
            'count' => count($students)
        ];
        $total_students += count($students);
    }
}

include '../../includes/header.php';
?>

<style>
    .section-card {
        transition: all 0.3s ease;
        border-radius: 12px;
        overflow: hidden;
    }
    .section-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.12) !important;
    }
    .section-card .card-header {
        background: linear-gradient(135deg, #1565c0, #0d47a1);
        color: white;
        padding: 15px 20px;
    }
    .section-card .card-header .section-name {
        font-size: 18px;
        font-weight: 700;
    }
    .section-card .card-header .section-count {
        font-size: 13px;
        opacity: 0.8;
    }
    .student-row {
        transition: background 0.2s;
    }
    .student-row:hover {
        background: #f5f9ff;
    }
    .badge-strand {
        background: #e3f2fd;
        color: #0d47a1;
        padding: 3px 10px;
        border-radius: 20px;
        font-size: 11px;
    }
    .filter-badge {
        cursor: pointer;
        transition: all 0.3s;
        padding: 8px 16px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 13px;
        background: #e8ecf1;
        color: #374151;
        border: 2px solid transparent;
        text-decoration: none;
        display: inline-block;
    }
    .filter-badge:hover {
        background: #d1d5db;
        transform: translateY(-2px);
        text-decoration: none;
        color: #374151;
    }
    .filter-badge.active {
        background: #1565c0;
        color: white;
        border-color: #0d47a1;
    }
    .filter-badge.active:hover {
        background: #0d47a1;
        color: white;
    }
    .filter-badge .count {
        background: rgba(255,255,255,0.2);
        padding: 1px 8px;
        border-radius: 12px;
        margin-left: 5px;
        font-size: 11px;
    }
    .filter-badge.active .count {
        background: rgba(255,255,255,0.25);
    }
    .no-students-main {
        padding: 60px 20px;
        text-align: center;
        color: #999;
    }
    .no-students-main .icon {
        font-size: 60px;
        margin-bottom: 20px;
        color: #ddd;
    }
    .section-divider {
        border-bottom: 2px dashed #e0e0e0;
        margin: 20px 0;
    }
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <i class="fas fa-user-graduate text-primary me-2"></i>
                My Students
                <span class="badge bg-secondary ms-2"><?php echo $total_students; ?> total</span>
            </h2>
            <div>
                <span class="badge bg-info me-2">
                    <i class="fas fa-calendar me-1"></i>
                    <?php echo $active_sy ? $active_sy['sy_name'] : 'N/A'; ?>
                </span>
                <button class="btn btn-outline-primary btn-sm" onclick="location.reload()">
                    <i class="fas fa-sync me-1"></i> Refresh
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Grade Level Filters -->
<div class="card shadow-sm rounded-3 mb-4">
    <div class="card-body">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="fw-bold text-muted me-2"><i class="fas fa-filter me-1"></i>Filter by Grade:</span>
            <a href="?grade=" class="filter-badge <?php echo empty($selected_grade) ? 'active' : ''; ?>">
                <i class="fas fa-undo me-1"></i> All
                <span class="count"><?php echo count($section_students); ?></span>
            </a>
            <?php
            $grade_levels = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
            foreach ($grade_levels as $grade):
                // Count sections for this grade
                $grade_count = 0;
                foreach ($section_students as $sec) {
                    if ($sec['section']['grade_level'] == $grade) {
                        $grade_count++;
                    }
                }
                if ($grade_count > 0 || $selected_grade == $grade):
                    $grade_num = str_replace('Grade ', '', $grade);
            ?>
                <a href="?grade=<?php echo urlencode($grade); ?>" 
                   class="filter-badge <?php echo $selected_grade == $grade ? 'active' : ''; ?>">
                    <?php echo $grade_num; ?> - <?php echo $grade; ?>
                    <span class="count"><?php echo $grade_count; ?></span>
                </a>
            <?php endif; endforeach; ?>
        </div>
    </div>
</div>

<!-- Sections with Students - Each section is SEPARATED -->
<?php if (count($section_students) > 0): ?>
    <?php 
    $current_grade = '';
    $counter = 0;
    foreach ($section_students as $section_id => $data): 
        $section = $data['section'];
        $students = $data['students'];
        $count = $data['count'];
        $is_shs = ($section['grade_level'] === 'Grade 11' || $section['grade_level'] === 'Grade 12');
        $counter++;
        
        // Show grade level header when grade changes
        if ($section['grade_level'] != $current_grade) {
            $current_grade = $section['grade_level'];
            $grade_num = str_replace('Grade ', '', $current_grade);
    ?>
        <div class="section-divider"></div>
        <div class="d-flex align-items-center mb-3">
            <h4 class="mb-0 text-primary">
                <i class="fas fa-graduation-cap me-2"></i>
                <?php echo $current_grade; ?>
            </h4>
            <span class="badge bg-secondary ms-2">
                <?php 
                    $grade_count = 0;
                    foreach ($section_students as $sec) {
                        if ($sec['section']['grade_level'] == $current_grade) {
                            $grade_count += $sec['count'];
                        }
                    }
                    echo $grade_count . ' students';
                ?>
            </span>
        </div>
    <?php } ?>
    
        <!-- EACH SECTION IS A SEPARATE CARD -->
        <div class="card section-card shadow-sm mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <span class="section-name">
                        <i class="fas fa-users me-2"></i>
                        <?php echo htmlspecialchars($section['section_name']); ?>
                    </span>
                    <span class="badge bg-light text-dark ms-2">
                        <i class="fas fa-layer-group me-1"></i>
                        <?php echo htmlspecialchars($section['grade_level']); ?>
                    </span>
                    <?php if ($is_shs && !empty($section['strand'])): ?>
                        <span class="badge-strand ms-2">
                            <i class="fas fa-layer-group me-1"></i>
                            <?php echo htmlspecialchars($section['strand']); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="section-count">
                    <i class="fas fa-user-graduate me-1"></i>
                    <?php echo $count; ?> student<?php echo $count > 1 ? 's' : ''; ?>
                    <span class="ms-2 text-light opacity-75">
                        <i class="fas fa-book me-1"></i>
                        <?php echo $section['subject_count']; ?> subject<?php echo $section['subject_count'] > 1 ? 's' : ''; ?>
                    </span>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>LRN</th>
                                <th>Student Name</th>
                                <th>Grade Level</th>
                                <?php if ($is_shs): ?>
                                    <th>Strand</th>
                                <?php endif; ?>
                                <th>Status</th>
                                <th class="text-center" style="width: 130px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $row_counter = 1; ?>
                            <?php foreach ($students as $student): ?>
                                <tr class="student-row">
                                    <td><?php echo $row_counter++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
                                    <td>
                                        <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?>
                                        <?php if (!empty($student['middle_name'])): ?>
                                            <?php echo ' ' . htmlspecialchars($student['middle_name']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($student['grade_level']); ?></td>
                                    <?php if ($is_shs): ?>
                                        <td>
                                            <?php if (!empty($student['strand'])): ?>
                                                <span class="badge-strand"><?php echo htmlspecialchars($student['strand']); ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">N/A</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="badge bg-<?php echo $student['enrollment_status'] == 'Enrolled' ? 'success' : 'warning'; ?>">
                                            <?php echo $student['enrollment_status'] ?? 'Pending'; ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="view.php?id=<?php echo $student['student_id']; ?>" 
                                               class="btn btn-outline-primary" title="View Profile">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="../grading/?section_id=<?php echo $section_id; ?>" 
                                               class="btn btn-outline-success" title="View Grades">
                                                <i class="fas fa-calculator"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
    <?php endforeach; ?>
<?php else: ?>
    <div class="card shadow-sm rounded-3">
        <div class="card-body text-center py-5 no-students-main">
            <div class="icon">
                <i class="fas fa-user-graduate"></i>
            </div>
            <h4 class="text-muted">No students assigned yet</h4>
            <p class="text-muted">You don't have any students assigned to your classes.</p>
            <p class="text-muted small">Please contact the administrator to assign sections to you.</p>
        </div>
    </div>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>