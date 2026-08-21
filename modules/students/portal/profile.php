<?php
// modules/students/portal/profile.php
// Student Portal - My Profile with Edit Functionality

session_start();
require_once '../../../config/database.php';

if (!isset($_SESSION['student_id']) || $_SESSION['role'] !== 'Student') {
    header('Location: ../../../student_login.php');
    exit;
}

$student_id = $_SESSION['student_id'];
$student_name = $_SESSION['student_name'];
$lrn = $_SESSION['student_lrn'];

$errors = [];
$success = '';
$upload_error = '';
$upload_success = '';

// Get student data
$student = getRecord("
    SELECT s.*, sec.section_name, sec.adviser_id, sy.sy_name,
           CONCAT(adv.last_name, ', ', adv.first_name) AS adviser_name
    FROM students s
    LEFT JOIN sections sec ON s.section_id = sec.section_id
    LEFT JOIN users adv ON sec.adviser_id = adv.user_id
    LEFT JOIN school_years sy ON s.school_year_id = sy.sy_id
    WHERE s.student_id = ?
", [$student_id]);

if (!$student) {
    header('Location: dashboard.php');
    exit;
}

// Handle profile photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_image'])) {
    $file = $_FILES['profile_image'];
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $max_size = 2 * 1024 * 1024;
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        if (!in_array($file['type'], $allowed_types)) {
            $upload_error = 'Only JPG, PNG, GIF, and WEBP images are allowed.';
        } elseif ($file['size'] > $max_size) {
            $upload_error = 'Image size must be less than 2MB.';
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'profile_' . $student_id . '_' . time() . '.' . $ext;
            $upload_path = '../../../static/uploads/profiles/' . $filename;
            
            if (!is_dir('../../../static/uploads/profiles/')) {
                mkdir('../../../static/uploads/profiles/', 0777, true);
            }
            
            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                $old = getRecord("SELECT profile_image FROM students WHERE student_id = ?", [$student_id]);
                if ($old && !empty($old['profile_image']) && file_exists('../../../static/uploads/profiles/' . $old['profile_image'])) {
                    unlink('../../../static/uploads/profiles/' . $old['profile_image']);
                }
                executeQuery("UPDATE students SET profile_image = ? WHERE student_id = ?", [$filename, $student_id]);
                $_SESSION['profile_image'] = $filename;
                $upload_success = 'Profile photo updated successfully!';
                $student = getRecord("SELECT * FROM students WHERE student_id = ?", [$student_id]);
            } else {
                $upload_error = 'Failed to upload image. Please try again.';
            }
        }
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $contact_number = sanitize($_POST['contact_number'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $address = sanitize($_POST['address'] ?? '');
        $guardian_name = sanitize($_POST['guardian_name'] ?? '');
        $guardian_contact = sanitize($_POST['guardian_contact'] ?? '');
        
        if (!empty($email) && !validateEmail($email)) {
            $errors[] = 'Invalid email address.';
        }
        if (!empty($email) && $email !== $student['email']) {
            $check = getRecord("SELECT student_id FROM students WHERE email = ? AND student_id != ?", [$email, $student_id]);
            if ($check) $errors[] = 'Email already exists in the system.';
        }
        
        if (empty($errors)) {
            $sql = "UPDATE students SET contact_number = ?, email = ?, address = ?, guardian_name = ?, guardian_contact = ? WHERE student_id = ?";
            $params = [$contact_number, $email, $address, $guardian_name, $guardian_contact, $student_id];
            $result = executeQuery($sql, $params);
            
            if ($result) {
                $success = 'Profile updated successfully!';
                $student = getRecord("SELECT * FROM students WHERE student_id = ?", [$student_id]);
                $_SESSION['student_name'] = $student['first_name'] . ' ' . $student['last_name'];
            } else {
                $errors[] = 'Failed to update profile. Please try again.';
            }
        }
    }
}

// Check profile image
$profile_image = '';
if (!empty($student['profile_image']) && file_exists('../../../static/uploads/profiles/' . $student['profile_image'])) {
    $profile_image = '../../../static/uploads/profiles/' . $student['profile_image'];
}

$csrf_token = generateCSRFToken();
$page_title = 'My Profile';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - EGRADEPRO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="../../../static/css/style.css" rel="stylesheet">
    <style>
        .profile-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 30px; box-shadow: var(--shadow-sm); }
        .profile-avatar-wrapper { position: relative; width: 150px; height: 150px; margin: 0 auto 15px; }
        .profile-avatar { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid var(--ink); background: var(--gold-tint); display: flex; align-items: center; justify-content: center; font-size: 60px; color: var(--ink); }
        .profile-avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .upload-btn { position: absolute; bottom: 5px; right: 5px; background: var(--gold); color: var(--ink); border: none; border-radius: 50%; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.3s; box-shadow: 0 2px 10px rgba(0,0,0,0.2); }
        .upload-btn:hover { background: var(--gold-dark); transform: scale(1.1); }
        .upload-btn input { position: absolute; opacity: 0; width: 100%; height: 100%; cursor: pointer; }
        .info-row { padding: 12px 0; border-bottom: 1px solid var(--border); }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: var(--text-muted); font-weight: 600; width: 140px; display: inline-block; }
        .info-value { font-weight: 500; }
        .badge-status { padding: 6px 16px; border-radius: 20px; }
        .alert-upload { border-radius: 10px; margin-bottom: 15px; }
        .edit-btn { background: var(--ink); color: white; border: none; padding: 8px 20px; border-radius: 8px; transition: all 0.3s; cursor: pointer; }
        .edit-btn:hover { background: var(--ink-soft); color: white; }
        .cancel-btn { background: #6c757d; color: white; border: none; padding: 8px 20px; border-radius: 8px; transition: all 0.3s; cursor: pointer; }
        .cancel-btn:hover { background: #5a6268; color: white; }
        .edit-mode { background: var(--warning-tint); border-left: 4px solid var(--gold); padding: 15px; border-radius: 8px; margin-bottom: 20px; }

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
            .profile-avatar-wrapper { width: 100px; height: 100px; }
            .profile-avatar { width: 100px; height: 100px; font-size: 40px; }
            .info-label { width: 100px; font-size: 13px; }
        }
        @media (max-width: 576px) {
            .sidebar { width: 260px; left: -280px; }
            .main-content { padding: 10px !important; }
            .topbar { padding: 8px 12px !important; }
            .topbar h4 { font-size: 14px !important; }
            .mobile-menu-btn { padding: 5px 12px; font-size: 16px; }
            .profile-avatar-wrapper { width: 80px; height: 80px; }
            .profile-avatar { width: 80px; height: 80px; font-size: 30px; }
            .upload-btn { width: 30px; height: 30px; font-size: 12px; }
            .info-label { width: 80px; font-size: 12px; }
            .info-value { font-size: 12px; }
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
                <a href="enrollment.php" class="nav-link"><i class="fas fa-user-plus"></i> Enrollment Status</a>
                <a href="profile.php" class="nav-link active"><i class="fas fa-user"></i> My Profile</a>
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
                        <h4><i class="fas fa-user text-primary me-2"></i>My Profile</h4>
                        <small class="text-muted">LRN: <span class="lrn"><?php echo htmlspecialchars($lrn); ?></span></small>
                    </div>
                </div>
                <a href="dashboard.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
            </div>

            <!-- Messages -->
            <?php if ($upload_success): ?>
                <div class="alert alert-success alert-upload alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i> <?php echo $upload_success; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
            <?php endif; ?>
            <?php if ($upload_error): ?>
                <div class="alert alert-danger alert-upload alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i> <?php echo $upload_error; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success alert-upload alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i> <?php echo $success; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
            <?php endif; ?>
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger alert-upload alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?php echo $error; ?></li><?php endforeach; ?></ul><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
            <?php endif; ?>

            <div class="row">
                <!-- Profile Image -->
                <div class="col-md-4">
                    <div class="profile-card text-center">
                        <div class="profile-avatar-wrapper">
                            <?php if ($profile_image): ?>
                                <div class="profile-avatar"><img src="<?php echo $profile_image; ?>" alt="Profile Photo"></div>
                            <?php else: ?>
                                <div class="profile-avatar"><i class="fas fa-user-graduate"></i></div>
                            <?php endif; ?>
                            <form method="POST" action="" enctype="multipart/form-data" class="upload-btn">
                                <input type="file" name="profile_image" accept="image/*" onchange="this.form.submit()">
                                <i class="fas fa-camera"></i>
                            </form>
                        </div>
                        <h4><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h4>
                        <p class="text-muted"><?php echo htmlspecialchars($student['lrn']); ?></p>
                        <span class="badge badge-status bg-<?php echo $student['enrollment_status'] == 'Enrolled' ? 'success' : 'warning'; ?>"><?php echo $student['enrollment_status'] ?? 'Pending'; ?></span>
                        <?php if (!empty($student['strand'])): ?><br><span class="badge bg-info mt-2"><?php echo htmlspecialchars($student['strand']); ?></span><?php endif; ?>
                        <hr>
                        <p class="text-muted small"><i class="fas fa-info-circle me-1"></i> Click the camera icon to upload a photo</p>
                        <p class="text-muted small"><i class="fas fa-image me-1"></i> JPG, PNG, GIF, WEBP • Max 2MB</p>
                    </div>
                </div>

                <!-- Profile Information -->
                <div class="col-md-8">
                    <div class="profile-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="mb-0"><i class="fas fa-info-circle text-primary me-2"></i>Personal Information</h5>
                            <button class="edit-btn" id="toggleEditBtn" onclick="toggleEdit()"><i class="fas fa-edit me-1"></i> Edit Profile</button>
                        </div>

                        <!-- View Mode -->
                        <div id="viewMode">
                            <div class="info-row"><span class="info-label">LRN:</span><span class="info-value"><strong><?php echo htmlspecialchars($student['lrn']); ?></strong></span></div>
                            <div class="info-row"><span class="info-label">Full Name:</span><span class="info-value"><?php echo htmlspecialchars($student['first_name']); ?><?php if (!empty($student['middle_name'])): ?> <?php echo htmlspecialchars($student['middle_name']); ?><?php endif; ?> <?php echo htmlspecialchars($student['last_name']); ?></span></div>
                            <div class="info-row"><span class="info-label">Gender:</span><span class="info-value"><?php echo $student['gender']; ?></span></div>
                            <div class="info-row"><span class="info-label">Birth Date:</span><span class="info-value"><?php echo date('F d, Y', strtotime($student['birth_date'])); ?></span></div>
                            <div class="info-row"><span class="info-label">Contact Number:</span><span class="info-value"><?php echo htmlspecialchars($student['contact_number'] ?? 'N/A'); ?></span></div>
                            <div class="info-row"><span class="info-label">Email:</span><span class="info-value"><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></span></div>
                            <div class="info-row"><span class="info-label">Address:</span><span class="info-value"><?php echo nl2br(htmlspecialchars($student['address'] ?? 'N/A')); ?></span></div>

                            <?php if (!empty($student['guardian_name'])): ?>
                            <hr><h6 class="mb-3"><i class="fas fa-user-friends text-primary me-2"></i>Guardian Information</h6>
                            <div class="info-row"><span class="info-label">Guardian Name:</span><span class="info-value"><?php echo htmlspecialchars($student['guardian_name']); ?></span></div>
                            <div class="info-row"><span class="info-label">Guardian Contact:</span><span class="info-value"><?php echo htmlspecialchars($student['guardian_contact'] ?? 'N/A'); ?></span></div>
                            <?php endif; ?>

                            <hr><h6 class="mb-3"><i class="fas fa-graduation-cap text-primary me-2"></i>Academic Information</h6>
                            <div class="info-row"><span class="info-label">Grade Level:</span><span class="info-value"><?php echo htmlspecialchars($student['grade_level']); ?></span></div>
                            <div class="info-row"><span class="info-label">Section:</span><span class="info-value"><?php echo htmlspecialchars($student['section_name'] ?? 'Not Assigned'); ?></span></div>
                            <div class="info-row"><span class="info-label">Adviser:</span><span class="info-value"><?php echo htmlspecialchars($student['adviser_name'] ?? 'Not yet assigned'); ?></span></div>
                            <?php if (!empty($student['strand'])): ?>
                            <div class="info-row"><span class="info-label">Strand:</span><span class="info-value"><span class="badge bg-info"><?php echo htmlspecialchars($student['strand']); ?></span></span></div>
                            <?php endif; ?>
                            <div class="info-row"><span class="info-label">School Year:</span><span class="info-value"><?php echo htmlspecialchars($student['sy_name'] ?? 'N/A'); ?></span></div>
                        </div>

                        <!-- Edit Mode -->
                        <div id="editMode" style="display: none;">
                            <div class="edit-mode"><i class="fas fa-info-circle me-2"></i> Update your contact information below.</div>
                            <form method="POST" action="">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                <input type="hidden" name="update_profile" value="1">
                                <div class="row g-3">
                                    <div class="col-md-6"><label class="form-label">Contact Number</label><input type="text" name="contact_number" class="form-control" value="<?php echo htmlspecialchars($student['contact_number'] ?? ''); ?>"></div>
                                    <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($student['email'] ?? ''); ?>"></div>
                                    <div class="col-12"><label class="form-label">Address</label><textarea name="address" class="form-control" rows="2"><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea></div>
                                    <div class="col-md-6"><label class="form-label">Guardian Name</label><input type="text" name="guardian_name" class="form-control" value="<?php echo htmlspecialchars($student['guardian_name'] ?? ''); ?>"></div>
                                    <div class="col-md-6"><label class="form-label">Guardian Contact</label><input type="text" name="guardian_contact" class="form-control" value="<?php echo htmlspecialchars($student['guardian_contact'] ?? ''); ?>"></div>
                                </div>
                                <div class="d-flex justify-content-end gap-2 mt-4">
                                    <button type="button" class="cancel-btn" onclick="toggleEdit()"><i class="fas fa-times me-1"></i> Cancel</button>
                                    <button type="submit" class="edit-btn"><i class="fas fa-save me-1"></i> Save Changes</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleEdit() {
    var viewMode = document.getElementById('viewMode');
    var editMode = document.getElementById('editMode');
    var btn = document.getElementById('toggleEditBtn');
    if (viewMode.style.display === 'none') {
        viewMode.style.display = 'block';
        editMode.style.display = 'none';
        btn.innerHTML = '<i class="fas fa-edit me-1"></i> Edit Profile';
    } else {
        viewMode.style.display = 'none';
        editMode.style.display = 'block';
        btn.innerHTML = '<i class="fas fa-times me-1"></i> Cancel Edit';
    }
}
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