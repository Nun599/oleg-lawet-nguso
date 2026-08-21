<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/enrollment/view.php
// View enrollment details

require_once __DIR__ . '/../../config/database.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}
require_once __DIR__ . '/../../includes/auth.php';

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ../../index.php');
    exit;
}

$page_title = 'Enrollment Details';
$current_page = 'enrollment';
$base_url = '../../';

$enrollment_id = intval($_GET['id'] ?? 0);
if ($enrollment_id <= 0) {
    header('Location: index.php');
    exit;
}

// Get enrollment details
$enrollment = getRecord("
    SELECT e.*, s.lrn, s.first_name, s.last_name, s.middle_name, s.birth_date, s.gender,
           s.contact_number, s.email, s.address, s.guardian_name, s.guardian_contact,
           sec.section_name, sy.sy_name,
           u.first_name as processed_first, u.last_name as processed_last
    FROM enrollments e 
    JOIN students s ON e.student_id = s.student_id 
    LEFT JOIN sections sec ON e.section_id = sec.section_id 
    LEFT JOIN school_years sy ON e.school_year_id = sy.sy_id 
    LEFT JOIN users u ON e.processed_by = u.user_id 
    WHERE e.enrollment_id = ?", 
    [$enrollment_id]
);

if (!$enrollment) {
    header('Location: index.php');
    exit;
}

include '../../includes/header.php';
?>

<div class="row mt-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-file-invoice text-primary me-2"></i>Enrollment Details</h2>
            <div>
                <?php if ($enrollment['enrollment_status'] == 'Pending'): ?>
                    <a href="approve.php?id=<?php echo $enrollment['enrollment_id']; ?>" class="btn btn-success" onclick="return confirm('Approve this enrollment?')">
                        <i class="fas fa-check me-2"></i>Approve
                    </a>
                    <a href="reject.php?id=<?php echo $enrollment['enrollment_id']; ?>" class="btn btn-danger" onclick="return confirm('Reject this enrollment?')">
                        <i class="fas fa-times me-2"></i>Reject
                    </a>
                <?php endif; ?>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3 mb-4">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-user text-primary me-2"></i>Student Information</h5>
            </div>
            <div class="card-body">
                <table class="table table-borderless">
                    <tr>
                        <td class="fw-bold" style="width: 140px;">LRN:</td>
                        <td><?php echo htmlspecialchars($enrollment['lrn']); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Name:</td>
                        <td><?php echo htmlspecialchars($enrollment['last_name'] . ', ' . $enrollment['first_name'] . ' ' . ($enrollment['middle_name'] ?? '')); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Birth Date:</td>
                        <td><?php echo date('F d, Y', strtotime($enrollment['birth_date'])); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Gender:</td>
                        <td><?php echo $enrollment['gender']; ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Contact:</td>
                        <td><?php echo htmlspecialchars($enrollment['contact_number'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Email:</td>
                        <td><?php echo htmlspecialchars($enrollment['email'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Address:</td>
                        <td><?php echo nl2br(htmlspecialchars($enrollment['address'] ?? 'N/A')); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Guardian:</td>
                        <td><?php echo htmlspecialchars($enrollment['guardian_name'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Guardian Contact:</td>
                        <td><?php echo htmlspecialchars($enrollment['guardian_contact'] ?? 'N/A'); ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
    
    <div class="col-md-6">
        <div class="card shadow-sm rounded-3 mb-4">
            <div class="card-header bg-white border-0 pt-3">
                <h5 class="mb-0"><i class="fas fa-graduation-cap text-primary me-2"></i>Enrollment Information</h5>
            </div>
            <div class="card-body">
                <table class="table table-borderless">
                    <tr>
                        <td class="fw-bold" style="width: 140px;">Grade Level:</td>
                        <td><?php echo htmlspecialchars($enrollment['grade_level']); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Section:</td>
                        <td><?php echo htmlspecialchars($enrollment['section_name'] ?? 'Not Assigned'); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">School Year:</td>
                        <td><?php echo htmlspecialchars($enrollment['sy_name'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Status:</td>
                        <td>
                            <?php
                            $status_class = [
                                'Pending' => 'warning',
                                'Approved' => 'success',
                                'Rejected' => 'danger',
                                'Transferred' => 'info'
                            ];
                            $status = $enrollment['enrollment_status'];
                            $class = $status_class[$status] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?php echo $class; ?>"><?php echo $status; ?></span>
                        </td>
                    </tr>
                    <tr>
                        <td class="fw-bold">Enrollment Date:</td>
                        <td><?php echo date('F d, Y h:i A', strtotime($enrollment['enrollment_date'])); ?></td>
                    </tr>
                    <?php if ($enrollment['processed_by']): ?>
                        <tr>
                            <td class="fw-bold">Processed By:</td>
                            <td><?php echo htmlspecialchars($enrollment['processed_first'] . ' ' . $enrollment['processed_last']); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ($enrollment['remarks']): ?>
                        <tr>
                            <td class="fw-bold">Remarks:</td>
                            <td><?php echo nl2br(htmlspecialchars($enrollment['remarks'])); ?></td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>