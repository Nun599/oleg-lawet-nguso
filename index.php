<?php
// index.php
// Main dashboard page

require_once 'config/database.php';
require_once 'includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

$page_title = 'Dashboard';
$current_page = 'dashboard';
$base_url = BASE_URL;

// Redirect to login if not logged in
if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

// Include header
include 'includes/header.php';

// Get statistics based on role
$user_role = $_SESSION['role'] ?? '';
$user_id = $_SESSION['user_id'] ?? 0;

// Dashboard statistics
$stats = [];
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");

if (hasAnyRole(['Administrator', 'Registrar'])) {
    // Total Students
    $stats['total_students'] = getCount('students', 'is_active = 1');
    // Total Teachers
    $stats['total_teachers'] = getCount('users', 'role_id = 3 AND is_active = 1');
    // Active Enrollments
    $stats['active_enrollments'] = getCount('enrollments', "enrollment_status = 'Approved'");
    // Passing Rate
    $passing_sql = "SELECT COUNT(*) as total, SUM(CASE WHEN final_grade >= 75 THEN 1 ELSE 0 END) as passing FROM grades WHERE school_year_id = (SELECT sy_id FROM school_years WHERE is_active = 1)";
    $passing_result = getRecord($passing_sql);
    $stats['passing_rate'] = $passing_result && $passing_result['total'] > 0 ? round(($passing_result['passing'] / $passing_result['total']) * 100, 2) : 0;
}

if (hasRole('Teacher')) {
    $sql = "SELECT COUNT(DISTINCT section_id) as total
            FROM teacher_subjects
            WHERE teacher_id = ?
              AND school_year_id = (SELECT sy_id FROM school_years WHERE is_active = 1)";
    $result = getRecord($sql, [$user_id]);
    $stats['my_sections'] = $result ? $result['total'] : 0;

    $sql = "SELECT COUNT(DISTINCT s.student_id) as total FROM students s JOIN enrollments e ON s.student_id = e.student_id JOIN teacher_subjects ts ON e.section_id = ts.section_id WHERE ts.teacher_id = ? AND e.enrollment_status = 'Approved'";
    $result = getRecord($sql, [$user_id]);
    $stats['my_students'] = $result ? $result['total'] : 0;

    $sql = "SELECT COUNT(DISTINCT subject_code) as total
            FROM teacher_subjects
            WHERE teacher_id = ?
              AND school_year_id = (SELECT sy_id FROM school_years WHERE is_active = 1)";
    $result = getRecord($sql, [$user_id]);
    $stats['my_subjects'] = $result ? $result['total'] : 0;

    // ✅ AI Student Risk Analysis (teacher-scoped) — same thresholds as modules/ai/index.php
    $teacher_risk_low = 0;
    $teacher_risk_medium = 0;
    $teacher_risk_high = 0;
    if ($active_sy) {
        $teacher_students_for_risk = getRecords("
            SELECT DISTINCT s.student_id
            FROM students s
            JOIN enrollments e ON s.student_id = e.student_id
            JOIN teacher_subjects ts ON e.section_id = ts.section_id
            WHERE ts.teacher_id = ? AND e.enrollment_status = 'Approved' AND e.school_year_id = ?",
            [$user_id, $active_sy['sy_id']]
        );
        foreach ($teacher_students_for_risk as $trs) {
            $grades_for_risk = getRecords(
                "SELECT final_grade FROM grades WHERE student_id = ? AND school_year_id = ?",
                [$trs['student_id'], $active_sy['sy_id']]
            );
            if ($grades_for_risk && count($grades_for_risk) > 0) {
                $fg = array_column($grades_for_risk, 'final_grade');
                $avg = array_sum($fg) / count($fg);
                $min_g = min($fg);
                if ($avg < 75 || $min_g < 70) {
                    $teacher_risk_high++;
                } elseif ($avg < 80 || $min_g < 75) {
                    $teacher_risk_medium++;
                } else {
                    $teacher_risk_low++;
                }
            }
        }
    }
    $stats['risk_low'] = $teacher_risk_low;
    $stats['risk_medium'] = $teacher_risk_medium;
    $stats['risk_high'] = $teacher_risk_high;
}

if (hasRole('Student')) {
    $sql = "SELECT s.*, e.enrollment_status, sy.sy_name FROM students s LEFT JOIN enrollments e ON s.student_id = e.student_id LEFT JOIN school_years sy ON e.school_year_id = sy.sy_id WHERE s.user_id = ? AND sy.is_active = 1";
    $student = getRecord($sql, [$user_id]);

    if ($student) {
        $sql = "SELECT AVG(final_grade) as average FROM grades WHERE student_id = ?";
        $result = getRecord($sql, [$student['student_id']]);
        $stats['average_grade'] = $result && $result['average'] ? round($result['average'], 2) : 0;

        $sql = "SELECT COUNT(DISTINCT subject_code) as total FROM grades WHERE student_id = ?";
        $result = getRecord($sql, [$student['student_id']]);
        $stats['subjects_taken'] = $result ? $result['total'] : 0;
    }
}

// --- START: DATA FOR ANALYTICS (ADMIN ONLY) ---
$students_with_grades = [];
$subject_performance = [];
$total_students = 0;
$passing_count = 0;
$failing_count = 0;
$total_average = 0;
$overall_average = 0;
$passing_rate = 0;
$at_risk_students = [];

if (hasRole('Administrator') && $active_sy) {
    $sy_id = $active_sy['sy_id'];

    $students_with_grades = getRecords("
        SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.grade_level, s.strand,
               AVG(g.final_grade) as average_grade,
               MIN(g.final_grade) as min_grade,
               MAX(g.final_grade) as max_grade,
               COUNT(g.grade_id) as subject_count
        FROM students s
        JOIN enrollments e ON s.student_id = e.student_id
        JOIN grades g ON s.student_id = g.student_id
        WHERE e.school_year_id = ? AND e.enrollment_status = 'Approved' AND s.is_active = 1
        GROUP BY s.student_id
        ORDER BY average_grade DESC
    ", [$sy_id]);

    $subject_performance = getRecords("
        SELECT sub.subject_code, sub.subject_name, 
               AVG(g.final_grade) as avg_grade,
               COUNT(g.grade_id) as student_count,
               SUM(CASE WHEN g.final_grade >= 75 THEN 1 ELSE 0 END) as passing_count
        FROM grades g
        JOIN subjects sub ON g.subject_code = sub.subject_code
        WHERE g.school_year_id = ?
        GROUP BY sub.subject_code
        ORDER BY avg_grade ASC
    ", [$sy_id]);

    $total_students = count($students_with_grades);
    foreach ($students_with_grades as $s) {
        $avg = round($s['average_grade'] ?? 0, 2);
        if ($avg >= 75) {
            $passing_count++;
        } else {
            $failing_count++;
            $at_risk_students[] = $s;
        }
        $total_average += $avg;
    }
    $overall_average = $total_students > 0 ? round($total_average / $total_students, 2) : 0;
    $passing_rate = $total_students > 0 ? round(($passing_count / $total_students) * 100, 2) : 0;
}
// --- END: DATA FOR ANALYTICS ---
?>

<style>
    .stats-card {
        transition: transform 0.3s, box-shadow 0.3s;
        cursor: pointer;
        border: none;
        border-radius: 12px;
        overflow: hidden;
    }
    .stats-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0,0,0,0.12) !important;
    }
    .stats-card:active {
        transform: scale(0.98);
    }
    .stats-icon {
        width: 50px;
        height: 50px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
    }
    .card {
        border-radius: 12px;
        overflow: hidden;
    }
</style>

<!-- ============================================================ -->
<!-- TOP STATISTICS CARDS -->
<!-- ============================================================ -->
<div class="row g-3 mb-4">
    <?php if (hasAnyRole(['Administrator', 'Registrar'])): ?>
        <div class="col-xl-3 col-md-6">
            <a href="modules/students/" class="text-decoration-none">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Total Students</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($stats['total_students'] ?? 0); ?></h2>
                            </div>
                            <div class="stats-icon bg-primary bg-opacity-10"><i class="fas fa-user-graduate text-primary"></i></div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-xl-3 col-md-6">
            <a href="modules/teachers/" class="text-decoration-none">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Total Teachers</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($stats['total_teachers'] ?? 0); ?></h2>
                            </div>
                            <div class="stats-icon bg-success bg-opacity-10"><i class="fas fa-chalkboard-teacher text-success"></i></div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-xl-3 col-md-6">
            <a href="modules/enrollment/" class="text-decoration-none">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Active Enrollments</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($stats['active_enrollments'] ?? 0); ?></h2>
                            </div>
                            <div class="stats-icon bg-info bg-opacity-10"><i class="fas fa-users text-info"></i></div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-xl-3 col-md-6">
            <a href="modules/grading/" class="text-decoration-none">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">Passing Rate</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($stats['passing_rate'] ?? 0); ?>%</h2>
                            </div>
                            <div class="stats-icon bg-warning bg-opacity-10"><i class="fas fa-chart-line text-warning"></i></div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    <?php endif; ?>

    <?php if (hasRole('Teacher')): ?>
        <!-- ✅ MY SECTIONS - Now links to my_sections.php -->
<div class="col-xl-4 col-md-6">
    <a href="modules/teachers/my_sections.php" class="text-decoration-none">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted mb-1">My Sections</h6>
                        <h2 class="mb-0 fw-bold"><?php echo number_format($stats['my_sections'] ?? 0); ?></h2>
                    </div>
                    <div class="stats-icon bg-primary bg-opacity-10"><i class="fas fa-layer-group text-primary"></i></div>
                </div>
            </div>
        </div>
    </a>
</div>
        
        <!-- ✅ MY STUDENTS - Now links to teacher_students.php -->
        <div class="col-xl-4 col-md-6">
            <a href="modules/students/teacher_students.php" class="text-decoration-none">
                <div class="card stats-card border-0 shadow-sm rounded-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-1">My Students</h6>
                                <h2 class="mb-0 fw-bold"><?php echo number_format($stats['my_students'] ?? 0); ?></h2>
                            </div>
                            <div class="stats-icon bg-success bg-opacity-10"><i class="fas fa-users text-success"></i></div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    <?php endif; ?>
</div>

<?php if (hasRole('Teacher')): ?>
<!-- ============================================================ -->
<!-- QUICK ACTIONS - TEACHER -->
<!-- ============================================================ -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <h6 class="text-muted mb-3"><i class="fas fa-bolt me-1"></i> Quick Actions</h6>
                <div class="d-flex flex-wrap gap-2">
                    <a href="modules/grading/index.php" class="btn btn-primary">
                        <i class="fas fa-pen me-1"></i> Encode Grades
                    </a>
                    <a href="modules/reports/index.php" class="btn btn-outline-primary">
                        <i class="fas fa-file-export me-1"></i> Generate Reports
                    </a>
                    <a href="modules/reports/index.php" class="btn btn-outline-secondary">
                        <i class="fas fa-eye me-1"></i> View Reports
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- AI STUDENT RISK ANALYSIS - TEACHER -->
<!-- ============================================================ -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="text-muted mb-0"><i class="fas fa-robot me-1"></i> AI Student Risk Analysis</h6>
                    <a href="modules/ai/index.php" class="btn btn-sm btn-outline-info">View Details</a>
                </div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="d-flex align-items-center gap-3 p-3 rounded-3 bg-success bg-opacity-10">
                            <div class="stats-icon bg-success bg-opacity-25"><i class="fas fa-check-circle text-success"></i></div>
                            <div>
                                <h6 class="text-muted mb-1">Low Risk</h6>
                                <h3 class="mb-0 fw-bold text-success"><?php echo number_format($stats['risk_low'] ?? 0); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex align-items-center gap-3 p-3 rounded-3 bg-warning bg-opacity-10">
                            <div class="stats-icon bg-warning bg-opacity-25"><i class="fas fa-exclamation-circle text-warning"></i></div>
                            <div>
                                <h6 class="text-muted mb-1">Medium Risk</h6>
                                <h3 class="mb-0 fw-bold text-warning"><?php echo number_format($stats['risk_medium'] ?? 0); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex align-items-center gap-3 p-3 rounded-3 bg-danger bg-opacity-10">
                            <div class="stats-icon bg-danger bg-opacity-25"><i class="fas fa-exclamation-triangle text-danger"></i></div>
                            <div>
                                <h6 class="text-muted mb-1">High Risk</h6>
                                <h3 class="mb-0 fw-bold text-danger"><?php echo number_format($stats['risk_high'] ?? 0); ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
                <?php if (($stats['risk_low'] ?? 0) + ($stats['risk_medium'] ?? 0) + ($stats['risk_high'] ?? 0) === 0): ?>
                    <div class="text-muted small mt-3"><i class="fas fa-info-circle me-1"></i> No grade data yet for your students this school year — risk analysis will populate once grades are encoded.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- FULL ANALYTICS DASHBOARD - ADMIN ONLY -->
<!-- ============================================================ -->
<?php if (hasRole('Administrator')): ?>
<link href="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.css" rel="stylesheet">

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <span class="badge bg-secondary me-2">School Year: <?php echo $active_sy ? $active_sy['sy_name'] : 'N/A'; ?></span>
                <button class="btn btn-outline-primary btn-sm" onclick="location.reload()"><i class="fas fa-sync me-1"></i> Refresh</button>
            </div>
        </div>
    </div>
</div>

<!-- Analytics Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div><h6 class="text-muted mb-1">Total Students</h6><h2 class="mb-0 fw-bold"><?php echo number_format($total_students); ?></h2></div>
                    <div class="stats-icon bg-primary bg-opacity-10"><i class="fas fa-user-graduate text-primary"></i></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div><h6 class="text-muted mb-1">Passing Students</h6><h2 class="mb-0 fw-bold text-success"><?php echo number_format($passing_count); ?></h2></div>
                    <div class="stats-icon bg-success bg-opacity-10"><i class="fas fa-check-circle text-success"></i></div>
                </div>
                <div class="mt-2"><small class="text-muted"><?php echo $passing_rate; ?>% passing rate</small></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div><h6 class="text-muted mb-1">At-Risk Students</h6><h2 class="mb-0 fw-bold text-danger"><?php echo number_format(count($at_risk_students)); ?></h2></div>
                    <div class="stats-icon bg-danger bg-opacity-10"><i class="fas fa-exclamation-triangle text-danger"></i></div>
                </div>
                <div class="mt-2"><small class="text-muted">Students below 75%</small></div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div><h6 class="text-muted mb-1">Overall Average</h6><h2 class="mb-0 fw-bold text-info"><?php echo number_format($overall_average, 2); ?>%</h2></div>
                    <div class="stats-icon bg-info bg-opacity-10"><i class="fas fa-star text-info"></i></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3"><h5 class="mb-0"><i class="fas fa-chart-pie text-primary me-2"></i>Passing vs Failing</h5></div>
            <div class="card-body"><canvas id="passingChart" height="220"></canvas></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3"><h5 class="mb-0"><i class="fas fa-chart-bar text-primary me-2"></i>Subject Performance</h5></div>
            <div class="card-body"><canvas id="subjectChart" height="220"></canvas></div>
        </div>
    </div>
</div>

<!-- Student Performance Table -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-users text-primary me-2"></i>Performance Tracking</h5>
                <span class="badge bg-secondary"><?php echo count($students_with_grades); ?> students</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr><th>#</th><th>LRN</th><th>Student Name</th><th>Grade Level</th><th>Strand</th><th>Average</th><th>Min Grade</th><th>Max Grade</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            <?php if ($students_with_grades && count($students_with_grades) > 0): ?>
                                <?php $counter = 1; ?>
                                <?php foreach ($students_with_grades as $student): ?>
                                    <?php $avg = round($student['average_grade'] ?? 0, 2); $status = $avg >= 75 ? 'Passing' : 'Failing'; $status_class = $avg >= 75 ? 'success' : 'danger'; ?>
                                    <tr>
                                        <td><?php echo $counter++; ?></td>
                                        <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['grade_level']); ?></td>
                                        <td><?php echo htmlspecialchars($student['strand'] ?? 'N/A'); ?></td>
                                        <td><strong class="text-<?php echo $avg >= 75 ? 'success' : 'danger'; ?>"><?php echo number_format($avg, 2); ?>%</strong></td>
                                        <td><?php echo number_format($student['min_grade'] ?? 0, 2); ?></td>
                                        <td><?php echo number_format($student['max_grade'] ?? 0, 2); ?></td>
                                        <td><span class="badge bg-<?php echo $status_class; ?>"><?php echo $status; ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-users fa-2x d-block mb-2"></i>No students with grades found.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js Scripts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    new Chart(document.getElementById('passingChart').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: ['Passing (>75%)', 'Failing (<75%)'],
            datasets: [{
                data: [<?php echo $passing_count; ?>, <?php echo $failing_count; ?>],
                backgroundColor: ['#1cc88a', '#e74a3b'],
                borderColor: '#fff', borderWidth: 2
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { font: { size: 11 } } } } }
    });

    const subjectLabels = <?php echo json_encode(array_column($subject_performance, 'subject_name')); ?>;
    const subjectData = <?php echo json_encode(array_column($subject_performance, 'avg_grade')); ?>;
    const subjectColors = subjectData.map(v => v >= 75 ? '#1cc88a' : '#e74a3b');
    
    if (subjectLabels.length > 0) {
        new Chart(document.getElementById('subjectChart').getContext('2d'), {
            type: 'bar',
            data: {
                labels: subjectLabels,
                datasets: [{
                    label: 'Average Grade',
                    data: subjectData,
                    backgroundColor: subjectColors,
                    borderColor: subjectColors, borderWidth: 1, borderRadius: 5
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, max: 100, ticks: { callback: v => v + '%' } }
                }
            }
        });
    } else {
        document.getElementById('subjectChart').parentElement.innerHTML = '<div class="text-center text-muted py-4">No subject data available</div>';
    }
});
</script>
<?php endif; ?>
<!-- ============================================================ -->
<!-- END OF ANALYTICS DASHBOARD -->
<!-- ============================================================ -->

<?php include 'includes/footer.php'; ?>