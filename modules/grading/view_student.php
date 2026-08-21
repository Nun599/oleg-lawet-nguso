<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/grading/view_student.php
// Grade Management - Administrator (VIEW ONLY) - Student Details
// Reached only via the Grade Level -> Section -> Students drill-down (eye icon).
// No Edit button here on purpose: admin can only VIEW grades from this flow.

require_once __DIR__ . '/../../config/database.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}
require_once __DIR__ . '/../../includes/auth.php';

if (!hasRole('Administrator')) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'Student Details';
$current_page = 'grading';
$base_url = BASE_URL;

$student_id   = intval($_GET['id'] ?? 0);
$back_grade   = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';
$back_section = isset($_GET['section_id']) ? intval($_GET['section_id']) : 0;

if ($student_id <= 0) {
    header('Location: index.php');
    exit;
}

$student = getRecord("
    SELECT s.*, sec.section_name, sec.adviser_id,
           CONCAT(u.last_name, ', ', u.first_name) AS adviser_name
    FROM students s
    LEFT JOIN sections sec ON s.section_id = sec.section_id
    LEFT JOIN users u ON sec.adviser_id = u.user_id
    WHERE s.student_id = ? AND s.is_active = 1
", [$student_id]);

if (!$student) {
    header('Location: index.php');
    exit;
}

// Grades across all subjects/terms
$grades = getRecords("
    SELECT g.*, sub.subject_name
    FROM grades g
    JOIN subjects sub ON g.subject_code = sub.subject_code
    WHERE g.student_id = ?
    ORDER BY g.term
", [$student_id]);

// AI analysis
$ai_analysis = getRecord("
    SELECT * FROM ai_analysis
    WHERE student_id = ?
    ORDER BY generated_at DESC LIMIT 1
", [$student_id]);

// Per-subject teachers (used as a fallback if no homeroom adviser is set)
$subject_teachers = getRecords("
    SELECT DISTINCT sub.subject_name, CONCAT(u.last_name, ', ', u.first_name) AS teacher_name
    FROM grades g
    JOIN subjects sub ON g.subject_code = sub.subject_code
    JOIN users u ON g.teacher_id = u.user_id
    WHERE g.student_id = ?
    ORDER BY sub.subject_name
", [$student_id]);

// Back link: preserve where the admin drilled down from
$back_url = 'admin_view.php';
if (!empty($back_grade) && $back_section > 0) {
    $back_url = 'index.php?grade=' . urlencode($back_grade) . '&section_id=' . $back_section;
} elseif (!empty($back_grade)) {
    $back_url = 'index.php?grade=' . urlencode($back_grade);
} else {
    $back_url = 'index.php';
}

include __DIR__ . '/../../includes/header.php';
?>

<style>
    .view-only-badge {
        background: #eef4fb;
        color: #1565c0;
        font-weight: 600;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 13px;
    }
    .teacher-box {
        background: #f5f9ff;
        border: 1px solid #dce8fb;
        border-radius: 10px;
        padding: 14px 20px;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .teacher-box .teacher-icon {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        background: #1565c0;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        flex-shrink: 0;
    }
    .teacher-box .teacher-label {
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: .5px;
        color: #888;
        font-weight: 600;
    }
    .teacher-box .teacher-name {
        font-size: 16px;
        font-weight: 600;
        color: #1a1a2e;
    }
    .student-heading {
        font-size: 32px;
        font-weight: 700;
        color: #1a1a2e;
        margin-bottom: 4px;
    }
</style>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2 class="mb-0"><i class="fas fa-user-graduate text-primary me-2"></i>Student Details</h2>
            <div class="d-flex align-items-center gap-2">
                <span class="view-only-badge"><i class="fas fa-eye me-1"></i> View Only</span>
                <a href="<?php echo $back_url; ?>" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Who handles this student -->
<div class="teacher-box">
    <div class="teacher-icon"><i class="fas fa-chalkboard-teacher"></i></div>
    <div>
        <div class="teacher-label">Adviser / Teacher</div>
        <?php if (!empty($student['adviser_name'])): ?>
            <div class="teacher-name"><?php echo htmlspecialchars($student['adviser_name']); ?></div>
        <?php elseif (!empty($subject_teachers)): ?>
            <div class="teacher-name">
                <?php echo htmlspecialchars(implode(' · ', array_map(function($t) {
                    return $t['subject_name'] . ': ' . $t['teacher_name'];
                }, $subject_teachers))); ?>
            </div>
        <?php else: ?>
            <div class="teacher-name text-muted">No adviser assigned</div>
        <?php endif; ?>
    </div>
</div>

<!-- Student name -->
<div class="student-heading"><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></div>
<div class="mb-4">
    <span class="badge bg-<?php echo $student['enrollment_status'] == 'Enrolled' ? 'success' : 'warning'; ?>">
        <?php echo $student['enrollment_status'] ?? 'Pending'; ?>
    </span>
    <?php if (!empty($student['strand'])): ?>
        <span class="badge bg-info ms-1"><?php echo htmlspecialchars($student['strand']); ?></span>
    <?php endif; ?>
</div>

<div class="row">
    <div class="col-md-4">
        <div class="card shadow-sm rounded-3 mb-3">
            <div class="card-header bg-white border-0 pt-3">
                <h6 class="mb-0"><i class="fas fa-id-card text-primary me-2"></i>Student Information</h6>
            </div>
            <div class="card-body">
                <table class="table table-sm table-borderless text-start mb-0">
                    <tr><td class="fw-bold">LRN:</td><td><?php echo htmlspecialchars($student['lrn']); ?></td></tr>
                    <tr><td class="fw-bold">Grade Level:</td><td><?php echo htmlspecialchars($student['grade_level']); ?></td></tr>
                    <tr><td class="fw-bold">Section:</td><td><?php echo htmlspecialchars($student['section_name'] ?? 'N/A'); ?></td></tr>
                    <tr><td class="fw-bold">Gender:</td><td><?php echo htmlspecialchars($student['gender']); ?></td></tr>
                    <tr><td class="fw-bold">Birth Date:</td><td><?php echo date('M d, Y', strtotime($student['birth_date'])); ?></td></tr>
                    <tr><td class="fw-bold">Contact:</td><td><?php echo htmlspecialchars($student['contact_number'] ?? 'N/A'); ?></td></tr>
                    <tr><td class="fw-bold">Email:</td><td><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></td></tr>
                    <tr><td class="fw-bold">Guardian:</td><td><?php echo htmlspecialchars($student['guardian_name'] ?? 'N/A'); ?></td></tr>
                </table>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <!-- AI Analysis -->
        <?php if ($ai_analysis): ?>
        <div class="card shadow-sm rounded-3 mb-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-brain text-primary me-2"></i>AI Performance Analysis</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-6">
                        <div class="border rounded p-3 text-center">
                            <h6 class="text-muted">Performance Score</h6>
                            <h3><?php echo number_format($ai_analysis['performance_score'] ?? 0, 2); ?>%</h3>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="border rounded p-3 text-center">
                            <h6 class="text-muted">Risk Level</h6>
                            <h3>
                                <span class="badge bg-<?php echo $ai_analysis['risk_level'] == 'Low' ? 'success' : ($ai_analysis['risk_level'] == 'Medium' ? 'warning' : 'danger'); ?>" style="font-size: 20px;">
                                    <?php echo $ai_analysis['risk_level']; ?>
                                </span>
                            </h3>
                        </div>
                    </div>
                </div>
                <?php if (!empty($ai_analysis['recommendations'])): ?>
                <div class="alert alert-info mt-3">
                    <i class="fas fa-lightbulb me-2"></i>
                    <?php echo nl2br(htmlspecialchars($ai_analysis['recommendations'])); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Grades -->
        <div class="card shadow-sm rounded-3">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-calculator text-primary me-2"></i>Grades</h5>
            </div>
            <div class="card-body p-0">
                <?php if ($grades && count($grades) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Subject</th>
                                    <th>Term</th>
                                    <th>WW</th>
                                    <th>PT</th>
                                    <th>QA</th>
                                    <th>Final</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($grades as $g): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($g['subject_name']); ?></td>
                                        <td><?php echo htmlspecialchars($g['term']); ?></td>
                                        <td><?php echo number_format($g['written_work'], 2); ?></td>
                                        <td><?php echo number_format($g['performance_task'], 2); ?></td>
                                        <td><?php echo number_format($g['quarterly_assessment'], 2); ?></td>
                                        <td><strong><?php echo number_format($g['final_grade'], 2); ?></strong></td>
                                        <td>
                                            <span class="badge bg-<?php echo $g['final_grade'] >= 75 ? 'success' : 'danger'; ?>">
                                                <?php echo htmlspecialchars($g['remarks']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-calculator fa-2x d-block mb-2"></i>
                        No grades recorded.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
