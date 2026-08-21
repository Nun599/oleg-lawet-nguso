<?php
// modules/students/portal/enrollment.php
// Student Portal - Enrollment Status

session_start();
require_once '../../../config/database.php';

// Check if student is logged in
if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'Student') {
    header('Location: ../../../student_login.php');
    exit;
}

$student_id = $_SESSION['student_id'];
$student_name = $_SESSION['student_name'];
$lrn = $_SESSION['student_lrn'];

// Get current enrollment
$current_enrollment = getRecord("
    SELECT e.*, sec.section_name, sy.sy_name,
           u.first_name as processed_first, u.last_name as processed_last
    FROM enrollments e
    LEFT JOIN sections sec ON e.section_id = sec.section_id
    LEFT JOIN school_years sy ON e.school_year_id = sy.sy_id
    LEFT JOIN users u ON e.processed_by = u.user_id
    WHERE e.student_id = ? AND sy.is_active = 1
", [$student_id]);

// Get enrollment history
$enrollment_history = getRecords("
    SELECT e.*, sec.section_name, sy.sy_name
    FROM enrollments e
    LEFT JOIN sections sec ON e.section_id = sec.section_id
    LEFT JOIN school_years sy ON e.school_year_id = sy.sy_id
    WHERE e.student_id = ?
    ORDER BY e.school_year_id DESC
", [$student_id]);

// Get student info
$student = getRecord("SELECT * FROM students WHERE student_id = ?", [$student_id]);

$page_title = 'Enrollment Status';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollment Status - EGRADEPRO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../../../static/css/style.css" rel="stylesheet">
    <style>
        .status-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 25px; box-shadow: var(--shadow-sm); }
        .status-badge { padding: 8px 20px; border-radius: 20px; font-weight: 600; font-size: 16px; }
        .status-approved { background: var(--success-tint); color: var(--success); }
        .status-pending { background: var(--warning-tint); color: var(--gold-dark); }
        .status-rejected { background: var(--danger-tint); color: var(--danger); }
        .info-row { padding: 8px 0; border-bottom: 1px solid var(--border); }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: var(--text-muted); font-weight: 600; width: 140px; display: inline-block; }
        .info-value { font-weight: 500; }

        @media (max-width: 768px) {
            .sidebar { position: fixed !important; top: 0; left: -300px; width: 280px; height: 100vh; z-index: 1050; transition: left 0.3s ease; overflow-y: auto; padding-top: 20px; box-shadow: 2px 0 20px rgba(0,0,0,0.3); }
            .sidebar.show { left: 0; }
            .mobile-menu-btn { display: inline-block !important; }
            .main-content { padding: 15px !important; margin-left: 0 !important; }
            .topbar { flex-wrap: wrap; gap: 10px; padding: 10px 15px !important; }
            .topbar h4 { font-size: 16px !important; }
            .topbar .badge { font-size: 11px !important; padding: 4px 10px !important; }
            .topbar small { font-size: 12px !important; }
            .btn-logout { padding: 5px 12px !important; font-size: 12px !important; }
            .table-responsive { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .table { min-width: 600px; font-size: 13px; }
            .table td, .table th { padding: 8px 10px !important; white-space: nowrap; }
        }
        @media (max-width: 576px) {
            .sidebar { width: 260px; left: -280px; }
            .main-content { padding: 10px !important; }
            .topbar { padding: 8px 12px !important; }
            .topbar h4 { font-size: 14px !important; }
            .mobile-menu-btn { padding: 5px 12px; font-size: 16px; }
            .table { font-size: 12px; min-width: 500px; }
        }
        @media (min-width: 769px) {
            .mobile-menu-btn { display: none !important; }
            .sidebar-overlay { display: none !important; }
            .sidebar { display: block !important; position: fixed !important; top: 0 !important; left: 0 !important; height: 100vh !important; overflow-y: auto !important; }
            .main-content { margin-left: var(--sidebar-width, 250px) !important; width: calc(100% - var(--sidebar-width, 250px)) !important; max-width: calc(100% - var(--sidebar-width, 250px)) !important; flex: 0 0 auto !important; }
        }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
        <div class="col-md-2 sidebar">
            <div class="logo">
                <img src="../../../static/images/logo.png" alt="School Logo" class="sidebar-logo-img"
                    onerror="this.remove(); this.closest('.logo').classList.add('no-logo');">
                <span>EGRADEPRO<br><small style="font-size:10px;font-weight:500;letter-spacing:0.08em;color:rgba(255,255,255,0.5);">STUDENT PORTAL</small></span>
            </div>
            <nav class="nav flex-column">
                <a href="dashboard.php" class="nav-link"><i class="fas fa-home"></i> Dashboard</a>
                <a href="grades.php" class="nav-link"><i class="fas fa-calculator"></i> My Grades</a>
                <a href="enrollment.php" class="nav-link active"><i class="fas fa-user-plus"></i> Enrollment Status</a>
                <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> My Profile</a>
                <hr>
                <a href="../../../logout.php" class="nav-link text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </nav>
            <div class="mt-auto" style="margin-top: 50px;"><small style="color: rgba(255,255,255,0.4);">© <?php echo date('Y'); ?></small></div>
        </div>

        <!-- Main Content -->
        <div class="col-md-10 main-content">
            <!-- Top Bar -->
            <div class="topbar">
                <div class="d-flex align-items-center gap-3">
                    <button class="mobile-menu-btn" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
                    <div>
                        <h4><i class="fas fa-user-plus text-primary me-2"></i>Enrollment Status</h4>
                        <small class="text-muted"><?php echo htmlspecialchars($student_name); ?> • LRN: <span class="lrn"><?php echo htmlspecialchars($lrn); ?></span></small>
                    </div>
                </div>
                <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
            </div>

            <!-- Current Enrollment -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="status-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0"><i class="fas fa-info-circle text-primary me-2"></i>Current Enrollment</h5>
                            <?php if ($current_enrollment): ?>
                                <span class="status-badge status-<?php echo strtolower($current_enrollment['enrollment_status']); ?>">
                                    <i class="fas fa-circle me-1" style="font-size: 10px;"></i>
                                    <?php echo $current_enrollment['enrollment_status']; ?>
                                </span>
                            <?php else: ?>
                                <span class="status-badge bg-secondary text-white" style="padding: 8px 20px; border-radius: 20px; font-weight: 600; font-size: 16px;">
                                    <i class="fas fa-circle me-1" style="font-size: 10px;"></i> Not Enrolled
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($current_enrollment): ?>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="info-row"><span class="info-label">School Year:</span><span class="info-value"><?php echo htmlspecialchars($current_enrollment['sy_name']); ?></span></div>
                                    <div class="info-row"><span class="info-label">Grade Level:</span><span class="info-value"><?php echo htmlspecialchars($current_enrollment['grade_level']); ?></span></div>
                                    <div class="info-row"><span class="info-label">Section:</span><span class="info-value"><?php echo htmlspecialchars($current_enrollment['section_name'] ?? 'Not Assigned'); ?></span></div>
                                </div>
                                <div class="col-md-6">
                                    <div class="info-row"><span class="info-label">Enrollment Date:</span><span class="info-value"><?php echo date('F d, Y', strtotime($current_enrollment['enrollment_date'])); ?></span></div>
                                    <?php if ($current_enrollment['processed_by']): ?>
                                    <div class="info-row"><span class="info-label">Processed By:</span><span class="info-value"><?php echo htmlspecialchars($current_enrollment['processed_first'] . ' ' . $current_enrollment['processed_last']); ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($current_enrollment['strand'])): ?>
                                    <div class="info-row"><span class="info-label">Strand:</span><span class="info-value"><span class="badge bg-info"><?php echo htmlspecialchars($current_enrollment['strand']); ?></span></span></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4 text-muted"><i class="fas fa-user-plus fa-3x d-block mb-3"></i><h5>You are not currently enrolled</h5><p>Please visit the registrar's office for enrollment.</p></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Student Information -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="status-card">
                        <h5 class="mb-3"><i class="fas fa-user text-primary me-2"></i>Student Information</h5>
                        <div class="row">
                            <div class="col-md-4"><div class="info-row"><span class="info-label">LRN:</span><span class="info-value"><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></span></div></div>
                            <div class="col-md-4"><div class="info-row"><span class="info-label">Name:</span><span class="info-value"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></span></div></div>
                            <div class="col-md-4"><div class="info-row"><span class="info-label">Gender:</span><span class="info-value"><?php echo $student['gender']; ?></span></div></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Enrollment History -->
            <?php if ($enrollment_history && count($enrollment_history) > 0): ?>
            <div class="row">
                <div class="col-12">
                    <div class="status-card">
                        <h5 class="mb-3"><i class="fas fa-history text-primary me-2"></i>Enrollment History</h5>
                        <div class="table-responsive">
                            <table class="table table-hover history-table">
                                <thead><tr><th>School Year</th><th>Grade Level</th><th>Section</th><th>Strand</th><th>Status</th><th>Enrollment Date</th></tr></thead>
                                <tbody>
                                    <?php foreach ($enrollment_history as $e): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($e['sy_name']); ?></td>
                                        <td><?php echo htmlspecialchars($e['grade_level']); ?></td>
                                        <td><?php echo htmlspecialchars($e['section_name'] ?? 'N/A'); ?></td>
                                        <td><?php if (!empty($e['strand'])): ?><span class="badge bg-info"><?php echo htmlspecialchars($e['strand']); ?></span><?php else: ?><span class="text-muted">N/A</span><?php endif; ?></td>
                                        <td><span class="badge bg-<?php echo $e['enrollment_status'] == 'Approved' ? 'success' : ($e['enrollment_status'] == 'Pending' ? 'warning' : 'danger'); ?>"><?php echo $e['enrollment_status']; ?></span></td>
                                        <td><?php echo date('M d, Y', strtotime($e['enrollment_date'])); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.querySelector('.sidebar').classList.toggle('show');
    document.getElementById('sidebarOverlay').classList.toggle('show');
}
document.addEventListener('click', function(e) {
    var sidebar = document.querySelector('.sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var btn = document.querySelector('.mobile-menu-btn');
    if (!sidebar) return;
    if (!sidebar.contains(e.target) && !(btn && btn.contains(e.target)) && window.innerWidth <= 768) {
        sidebar.classList.remove('show');
        overlay.classList.remove('show');
    }
});
window.addEventListener('resize', function() {
    if (window.innerWidth > 768) {
        document.querySelector('.sidebar')?.classList.remove('show');
        document.getElementById('sidebarOverlay')?.classList.remove('show');
    }
});
</script>
</body>
</html>