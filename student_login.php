<?php
// student_login.php
// Student Portal Login using LRN only

session_start();
require_once 'config/database.php';

// If already logged in as student, redirect to dashboard
if (isset($_SESSION['student_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'Student') {
    header('Location: modules/students/portal/dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lrn = sanitize($_POST['lrn'] ?? '');
    
    if (empty($lrn)) {
        $error = 'Please enter your LRN.';
    } else {
        // Check if student exists with this LRN
        $student = getRecord("
            SELECT s.*, e.enrollment_status, e.section_id, sec.section_name, sec.grade_level
            FROM students s
            LEFT JOIN enrollments e ON s.student_id = e.student_id 
                AND e.school_year_id = (SELECT sy_id FROM school_years WHERE is_active = 1)
            LEFT JOIN sections sec ON e.section_id = sec.section_id
            WHERE s.lrn = ? AND s.is_active = 1
        ", [$lrn]);
        
        if ($student) {
            // Set student session
            $_SESSION['student_id'] = $student['student_id'];
            $_SESSION['student_lrn'] = $student['lrn'];
            $_SESSION['student_name'] = $student['first_name'] . ' ' . $student['last_name'];
            $_SESSION['student_grade'] = $student['grade_level'];
            $_SESSION['student_section'] = $student['section_name'] ?? 'Not Assigned';
            $_SESSION['enrollment_status'] = $student['enrollment_status'] ?? 'Not Enrolled';
            $_SESSION['role'] = 'Student';
            $_SESSION['is_student_portal'] = true;
            
            // Log the login
            logActivity(null, 'Student Portal Login', 'student', "Student $lrn logged in");
            
            // Redirect to student dashboard
            header('Location: modules/students/portal/dashboard.php');
            exit;
        } else {
            $error = 'Invalid LRN. Please check your LRN and try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal - EGRADEPRO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            /* Pinalitan na ang solid blue background ng image */
            background-image: url('static/images/bg_logo.png');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;

            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 20px;
        }
        .login-container {
            max-width: 420px;
            width: 100%;
        }
        .login-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideUp 0.5s ease;
        }
        @keyframes slideUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .login-header .logo {
            width: 80px;
            height: 80px;
            background: #1565c0;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 40px;
            color: white;
        }
        .login-header h3 {
            color: #1a237e;
            font-weight: 700;
            margin: 0;
        }
        .login-header p {
            color: #666;
            font-size: 14px;
        }
        .form-control {
            border-radius: 10px;
            padding: 14px 18px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s;
            font-size: 16px;
            text-align: center;
            letter-spacing: 2px;
        }
        .form-control:focus {
            border-color: #1565c0;
            box-shadow: 0 0 0 0.25rem rgba(21, 101, 192, 0.1);
        }
        .btn-login {
            background: #1565c0;
            color: white;
            border: none;
            border-radius: 10px;
            padding: 14px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
            font-size: 16px;
        }
        .btn-login:hover {
            background: #0d47a1;
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(21, 101, 192, 0.3);
        }
        .input-group-text {
            background: #f5f5f5;
            border: 2px solid #e0e0e0;
            border-right: none;
            border-radius: 10px 0 0 10px;
            font-size: 18px;
        }
        .input-group .form-control {
            border-radius: 0 10px 10px 0;
        }
        .alert {
            border-radius: 10px;
        }
        .info-text {
            font-size: 13px;
            color: #888;
            text-align: center;
            margin-top: 15px;
        }
        .info-text i {
            color: #1565c0;
        }
        .back-link {
            display: block;
            text-align: center;
            margin-top: 15px;
            color: #1565c0;
            text-decoration: none;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <div class="logo">
                    <i class="fas fa-user-graduate"></i>
                </div>
                <h3>Student Portal</h3>
                <p>Enter your LRN to access your records</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="mb-4">
                    <label class="form-label fw-semibold">LRN</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                        <input type="text" name="lrn" class="form-control" 
                               placeholder="Enter your LRN" 
                               maxlength="12" required autofocus>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-login">
                    <i class="fas fa-sign-in-alt me-2"></i> Sign In
                </button>
            </form>
            <div style="text-align:center;margin-top:18px">
                <a href="online_enrollment.php" style="color:#1565c0;font-weight:600;text-decoration:none">
                    Not yet enrolled? Apply online here &rarr;
                </a>
            </div>
            
            <a href="login.php" class="back-link">
                <i class="fas fa-arrow-left me-1"></i> Back to Admin Login
            </a>
            
            <div class="info-text">
                <i class="fas fa-info-circle me-1"></i>
                Contact your registrar if you don't know your Student ID
            </div>
            
            <hr class="my-4">
            
            <div class="text-center text-muted small">
                <p>© <?php echo date('Y'); ?> EGRADEPRO. All rights reserved.</p>
                <p class="mb-0">Imelda Integrated Secondary School</p>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>