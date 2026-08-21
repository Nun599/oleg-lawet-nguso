<?php
// modules/analytics/index.php
// Data Analytics Dashboard - Performance Tracking + Recommendations

require_once '../../config/database.php';
require_once '../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar', 'Teacher'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Data Analytics';
$current_page = 'analytics';
$base_url = BASE_URL;

// Get active school year
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");
$sy_id = $active_sy ? $active_sy['sy_id'] : 0;

$user_id = $_SESSION['user_id'];
$is_teacher = hasRole('Teacher');
$is_admin = hasAnyRole(['Administrator', 'Registrar']);

// ============================================================
// 1. GET TEACHER'S STUDENTS & SECTIONS
// ============================================================
$teacher_student_ids = [];
$teacher_section_ids = [];

if ($is_teacher) {
    $teacher_sections = getRecords("
        SELECT DISTINCT section_id 
        FROM teacher_subjects 
        WHERE teacher_id = ? AND school_year_id = ?
    ", [$user_id, $sy_id]);
    $teacher_section_ids = array_column($teacher_sections, 'section_id');
    
    if (!empty($teacher_section_ids)) {
        $placeholders = implode(',', array_fill(0, count($teacher_section_ids), '?'));
        $teacher_students = getRecords("
            SELECT DISTINCT s.student_id 
            FROM students s
            JOIN enrollments e ON s.student_id = e.student_id
            WHERE e.section_id IN ($placeholders) 
            AND e.school_year_id = ? AND e.enrollment_status = 'Approved'
        ", array_merge($teacher_section_ids, [$sy_id]));
        $teacher_student_ids = array_column($teacher_students, 'student_id');
    }
}

// ============================================================
// 2. GET STUDENTS WITH GRADES
// ============================================================
if ($is_admin) {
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
} else {
    $students_with_grades = [];
    if (!empty($teacher_student_ids)) {
        $placeholders = implode(',', array_fill(0, count($teacher_student_ids), '?'));
        $students_with_grades = getRecords("
            SELECT s.student_id, s.lrn, s.first_name, s.last_name, s.grade_level, s.strand,
                   AVG(g.final_grade) as average_grade,
                   MIN(g.final_grade) as min_grade,
                   MAX(g.final_grade) as max_grade,
                   COUNT(g.grade_id) as subject_count
            FROM students s
            JOIN enrollments e ON s.student_id = e.student_id
            JOIN grades g ON s.student_id = g.student_id
            WHERE s.student_id IN ($placeholders) 
            AND e.school_year_id = ? AND e.enrollment_status = 'Approved' AND s.is_active = 1
            GROUP BY s.student_id
            ORDER BY average_grade DESC
        ", array_merge($teacher_student_ids, [$sy_id]));
    }
}

// ============================================================
// 3. SUBJECT PERFORMANCE ANALYSIS
// ============================================================
if ($is_admin) {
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
} else {
    $subject_performance = [];
    if (!empty($teacher_student_ids)) {
        $placeholders = implode(',', array_fill(0, count($teacher_student_ids), '?'));
        $subject_performance = getRecords("
            SELECT sub.subject_code, sub.subject_name, 
                   AVG(g.final_grade) as avg_grade,
                   COUNT(g.grade_id) as student_count,
                   SUM(CASE WHEN g.final_grade >= 75 THEN 1 ELSE 0 END) as passing_count
            FROM grades g
            JOIN subjects sub ON g.subject_code = sub.subject_code
            WHERE g.student_id IN ($placeholders) AND g.school_year_id = ?
            GROUP BY sub.subject_code
            ORDER BY avg_grade ASC
        ", array_merge($teacher_student_ids, [$sy_id]));
    }
}

// ============================================================
// 4. AT-RISK STUDENTS (PREDICTIVE ANALYSIS)
// ============================================================
$at_risk_students = [];
foreach ($students_with_grades as $student) {
    $avg = round($student['average_grade'] ?? 0, 2);
    if ($avg < 75) {
        $at_risk_students[] = $student;
    }
}

// ============================================================
// 5. GENERATE RECOMMENDATIONS
// ============================================================
function generateRecommendations($student) {
    $avg = round($student['average_grade'] ?? 0, 2);
    $min = round($student['min_grade'] ?? 0, 2);
    $recommendations = [];
    
    if ($avg < 75) {
        $recommendations[] = "🔴 Student needs immediate academic intervention";
        $recommendations[] = "📅 Schedule parent-teacher conference";
        $recommendations[] = "📚 Additional remedial classes recommended";
    } elseif ($avg < 80) {
        $recommendations[] = "🟡 Student needs additional support";
        $recommendations[] = "📝 Focus on improving weakest subjects";
    } elseif ($avg >= 90) {
        $recommendations[] = "⭐ Excellent performance! Consider advanced work";
        $recommendations[] = "🏆 Student is a top performer";
    } else {
        $recommendations[] = "✅ Student is performing at expected level";
        $recommendations[] = "📈 Keep up the good work";
    }
    
    if ($min < 75 && $avg >= 75) {
        $recommendations[] = "🎯 Focus on improving weakest subject(s)";
    }
    
    if (empty($recommendations)) {
        $recommendations[] = "✅ Student is performing well";
    }
    
    return $recommendations;
}

// ============================================================
// 6. STATISTICS
// ============================================================
$total_students = count($students_with_grades);
$passing_count = 0;
$failing_count = 0;
$total_average = 0;

foreach ($students_with_grades as $s) {
    $avg = round($s['average_grade'] ?? 0, 2);
    if ($avg >= 75) {
        $passing_count++;
    } else {
        $failing_count++;
    }
    $total_average += $avg;
}
$overall_average = $total_students > 0 ? round($total_average / $total_students, 2) : 0;
$passing_rate = $total_students > 0 ? round(($passing_count / $total_students) * 100, 2) : 0;

include '../../includes/header.php';
?>

<link href="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.css" rel="stylesheet">

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>
                <i class="fas fa-chart-line text-primary me-2"></i>
                Performance Analytics
                <?php if ($is_teacher): ?>
                <?php else: ?>
                <?php endif; ?>
            </h2>
            <div>
                <span class="badge bg-secondary me-2">School Year: <?php echo $active_sy ? $active_sy['sy_name'] : 'N/A'; ?></span>
                <button class="btn btn-outline-primary btn-sm" onclick="location.reload()">
                    <i class="fas fa-sync me-1"></i> Refresh
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- SUMMARY CARDS -->
<!-- ============================================================ -->
<div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted mb-1">Total Students</h6>
                        <h2 class="mb-0 fw-bold"><?php echo number_format($total_students); ?></h2>
                    </div>
                    <div class="stats-icon bg-primary bg-opacity-10">
                        <i class="fas fa-user-graduate text-primary"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted mb-1">Passing Students</h6>
                        <h2 class="mb-0 fw-bold text-success"><?php echo number_format($passing_count); ?></h2>
                    </div>
                    <div class="stats-icon bg-success bg-opacity-10">
                        <i class="fas fa-check-circle text-success"></i>
                    </div>
                </div>
                <div class="mt-2">
                    <small class="text-muted"><?php echo $passing_rate; ?>% passing rate</small>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted mb-1">At-Risk Students</h6>
                        <h2 class="mb-0 fw-bold text-danger"><?php echo number_format(count($at_risk_students)); ?></h2>
                    </div>
                    <div class="stats-icon bg-danger bg-opacity-10">
                        <i class="fas fa-exclamation-triangle text-danger"></i>
                    </div>
                </div>
                <div class="mt-2">
                    <small class="text-muted">Students below 75%</small>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted mb-1">Overall Average</h6>
                        <h2 class="mb-0 fw-bold text-info"><?php echo number_format($overall_average, 2); ?>%</h2>
                    </div>
                    <div class="stats-icon bg-info bg-opacity-10">
                        <i class="fas fa-star text-info"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- CHARTS ROW -->
<!-- ============================================================ -->
<div class="row g-3 mb-4">
    <!-- Passing/Failing Chart -->
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-chart-pie text-primary me-2"></i>Passing vs Failing</h5>
            </div>
            <div class="card-body">
                <canvas id="passingChart" height="220"></canvas>
            </div>
        </div>
    </div>

    <!-- Subject Performance -->
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3 h-100">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-chart-bar text-primary me-2"></i>Subject Performance</h5>
            </div>
            <div class="card-body">
                <canvas id="subjectChart" height="220"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- STUDENT PERFORMANCE TABLE -->
<!-- ============================================================ -->
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-users text-primary me-2"></i>
                    Performance Tracking
                </h5>
                <span class="badge bg-secondary"><?php echo count($students_with_grades); ?> students</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>LRN</th>
                                <th>Student Name</th>
                                <th>Grade Level</th>
                                <th>Strand</th>
                                <th>Average</th>
                                <th>Min Grade</th>
                                <th>Max Grade</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($students_with_grades && count($students_with_grades) > 0): ?>
                                <?php $counter = 1; ?>
                                <?php foreach ($students_with_grades as $student): ?>
                                    <?php 
                                    $avg = round($student['average_grade'] ?? 0, 2);
                                    $status = $avg >= 75 ? 'Passing' : 'Failing';
                                    $status_class = $avg >= 75 ? 'success' : 'danger';
                                    ?>
                                    <tr>
                                        <td><?php echo $counter++; ?></td>
                                        <td><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['grade_level']); ?></td>
                                        <td><?php echo htmlspecialchars($student['strand'] ?? 'N/A'); ?></td>
                                        <td>
                                            <strong class="text-<?php echo $avg >= 75 ? 'success' : 'danger'; ?>">
                                                <?php echo number_format($avg, 2); ?>%
                                            </strong>
                                        </td>
                                        <td><?php echo number_format($student['min_grade'] ?? 0, 2); ?></td>
                                        <td><?php echo number_format($student['max_grade'] ?? 0, 2); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $status_class; ?>">
                                                <?php echo $status; ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        <i class="fas fa-users fa-2x d-block mb-2"></i>
                                        <?php echo $is_teacher ? 'No students with grades in your classes.' : 'No students with grades found.'; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- RECOMMENDATION ENGINE -->
<!-- ============================================================ -->
<div class="row g-3">
    <div class="col-12">
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fas fa-lightbulb text-warning me-2"></i>
                    Recommendation Engine
                </h5>
                <span class="badge bg-warning text-dark">AI-Generated</span>
            </div>
            <div class="card-body">
                <?php if ($students_with_grades && count($students_with_grades) > 0): ?>
                    <div class="row">
                        <?php foreach ($students_with_grades as $student): ?>
                            <?php 
                            $avg = round($student['average_grade'] ?? 0, 2);
                            $recommendations = generateRecommendations($student);
                            $risk_level = $avg < 75 ? 'High' : ($avg < 80 ? 'Medium' : 'Low');
                            $risk_class = $risk_level === 'High' ? 'danger' : ($risk_level === 'Medium' ? 'warning' : 'success');
                            ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="card border-<?php echo $risk_class; ?> h-100">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="mb-1">
                                                    <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?>
                                                </h6>
                                                <small class="text-muted">
                                                    LRN: <?php echo htmlspecialchars($student['lrn']); ?>
                                                    <?php if (!empty($student['strand'])): ?>
                                                        • <?php echo htmlspecialchars($student['strand']); ?>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                            <span class="badge bg-<?php echo $risk_class; ?>">
                                                <?php echo $risk_level; ?> Risk
                                            </span>
                                        </div>
                                        <hr>
                                        <div>
                                            <strong>Average: <?php echo number_format($avg, 2); ?>%</strong>
                                        </div>
                                        <div class="mt-2">
                                            <small class="text-muted">Recommendations:</small>
                                            <ul class="list-unstyled mt-1">
                                                <?php foreach ($recommendations as $rec): ?>
                                                    <li class="small <?php echo strpos($rec, '🔴') !== false ? 'text-danger' : (strpos($rec, '🟡') !== false ? 'text-warning' : ''); ?>">
                                                        <?php echo $rec; ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-lightbulb fa-3x d-block mb-3 text-warning"></i>
                        <h5>No recommendations available</h5>
                        <p>Encode grades first to generate recommendations.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- CHARTS SCRIPTS -->
<!-- ============================================================ -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const colorPalette = ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74a3b', '#858796'];

    // 1. Passing vs Failing
    const passingCtx = document.getElementById('passingChart').getContext('2d');
    new Chart(passingCtx, {
        type: 'doughnut',
        data: {
            labels: ['Passing (>75%)', 'Failing (<75%)'],
            datasets: [{
                data: [<?php echo $passing_count; ?>, <?php echo $failing_count; ?>],
                backgroundColor: ['#1cc88a', '#e74a3b'],
                borderColor: '#fff',
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { font: { size: 11 } } }
            }
        }
    });

    // 2. Subject Performance
    const subjectCtx = document.getElementById('subjectChart').getContext('2d');
    const subjectLabels = <?php echo json_encode(array_column($subject_performance, 'subject_name')); ?>;
    const subjectData = <?php echo json_encode(array_column($subject_performance, 'avg_grade')); ?>;
    const subjectColors = subjectData.map(function(value) {
        return value >= 75 ? '#1cc88a' : '#e74a3b';
    });
    
    if (subjectLabels.length > 0) {
        new Chart(subjectCtx, {
            type: 'bar',
            data: {
                labels: subjectLabels,
                datasets: [{
                    label: 'Average Grade',
                    data: subjectData,
                    backgroundColor: subjectColors,
                    borderColor: subjectColors,
                    borderWidth: 1,
                    borderRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return 'Average: ' + context.raw.toFixed(2) + '%';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        ticks: {
                            callback: function(value) {
                                return value + '%';
                            }
                        }
                    }
                }
            }
        });
    } else {
        document.getElementById('subjectChart').parentElement.innerHTML = 
            '<div class="text-center text-muted py-4">No subject data available</div>';
    }
});
</script>

<style>
.stats-card {
    transition: transform 0.3s;
}
.stats-card:hover {
    transform: translateY(-5px);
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

<?php include '../../includes/footer.php'; ?>