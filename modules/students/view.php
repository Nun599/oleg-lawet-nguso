<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/students/view.php
// Admin/Teacher view student details WITH PROFILE PICTURE

require_once __DIR__ . '/../../config/database.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}
require_once __DIR__ . '/../../includes/auth.php';

if (!hasAnyRole(['Administrator', 'Registrar', 'Teacher'])) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Student Details';
$current_page = 'students';
$base_url = '../../';

$student_id = intval($_GET['id'] ?? 0);
if ($student_id <= 0) {
    header('Location: index.php');
    exit;
}

// Get student data with profile image
$student = getRecord("
    SELECT s.*, sec.section_name, sy.sy_name 
    FROM students s 
    LEFT JOIN sections sec ON s.section_id = sec.section_id 
    LEFT JOIN school_years sy ON s.school_year_id = sy.sy_id 
    WHERE s.student_id = ? AND s.is_active = 1
", [$student_id]);

if (!$student) {
    header('Location: index.php');
    exit;
}

// Check profile image
$profile_image = '';
if (!empty($student['profile_image']) && file_exists('../../static/uploads/profiles/' . $student['profile_image'])) {
    $profile_image = '../../static/uploads/profiles/' . $student['profile_image'];
}

// Get grades
$grades = getRecords("
    SELECT g.*, sub.subject_name 
    FROM grades g 
    JOIN subjects sub ON g.subject_code = sub.subject_code 
    WHERE g.student_id = ? 
    ORDER BY g.term
", [$student_id]);

// Get AI analysis
$ai_analysis = getRecord("
    SELECT * FROM ai_analysis 
    WHERE student_id = ? 
    ORDER BY generated_at DESC LIMIT 1
", [$student_id]);

include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-user-graduate text-primary me-2"></i>Student Details</h2>
            <div>
                <a href="edit.php?id=<?php echo $student['student_id']; ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-edit me-1"></i>Edit
                </a>
                <a href="index.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-arrow-left me-1"></i>Back
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-4">
        <div class="card shadow-sm rounded-3 mb-3">
            <div class="card-body text-center">
                <!-- PROFILE PICTURE - ITO ANG BAGO! -->
                <div class="mb-3">
                    <?php if ($profile_image): ?>
                        <img src="<?php echo $profile_image; ?>" alt="Profile" 
                             style="width: 120px; height: 120px; border-radius: 50%; object-fit: cover; border: 4px solid #1565c0;">
                    <?php else: ?>
                        <div style="width: 120px; height: 120px; border-radius: 50%; background: #e3f2fd; display: flex; align-items: center; justify-content: center; font-size: 50px; color: #1565c0; margin: 0 auto; border: 4px solid #1565c0;">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                    <?php endif; ?>
                </div>
                
                <h5><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></h5>
                <span class="badge bg-<?php echo $student['enrollment_status'] == 'Enrolled' ? 'success' : 'warning'; ?>">
                    <?php echo $student['enrollment_status'] ?? 'Pending'; ?>
                </span>
                <?php if (!empty($student['strand'])): ?>
                    <br><span class="badge bg-info mt-2"><?php echo htmlspecialchars($student['strand']); ?></span>
                <?php endif; ?>
                <hr>
                <table class="table table-sm table-borderless text-start">
                    <tr><td class="fw-bold">LRN:</td><td><?php echo htmlspecialchars($student['lrn']); ?></td></tr>
                    <tr><td class="fw-bold">Grade Level:</td><td><?php echo htmlspecialchars($student['grade_level']); ?></td></tr>
                    <tr><td class="fw-bold">Section:</td><td><?php echo htmlspecialchars($student['section_name'] ?? 'N/A'); ?></td></tr>
                    <tr><td class="fw-bold">Gender:</td><td><?php echo $student['gender']; ?></td></tr>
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
                                        <td><?php echo $g['term']; ?></td>
                                        <td><?php echo number_format($g['written_work'], 2); ?></td>
                                        <td><?php echo number_format($g['performance_task'], 2); ?></td>
                                        <td><?php echo number_format($g['quarterly_assessment'], 2); ?></td>
                                        <td><strong><?php echo number_format($g['final_grade'], 2); ?></strong></td>
                                        <td>
                                            <span class="badge bg-<?php echo $g['final_grade'] >= 75 ? 'success' : 'danger'; ?>">
                                                <?php echo $g['remarks']; ?>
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

<?php include '../../includes/footer.php'; ?>