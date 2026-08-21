<?php
// login.php
// User login page

require_once 'config/database.php';
require_once 'includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

$error = '';
$success = '';

// Redirect if already logged in
if (isLoggedIn()) {
    // Check role to redirect to correct dashboard
    if (hasRole('Teacher')) {
        header('Location: modules/teachers/index.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Please enter username and password.';
    } else {
        $user = getUserByUsername($username);

        if ($user && verifyPassword($password, $user['password_hash'])) {
            if ($user['is_active'] != 1) {
                $error = 'Your account has been deactivated. Please contact the administrator.';
            } else {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role_name'];
                $_SESSION['role_id'] = $user['role_id'];
                $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];

                updateLastLogin($user['user_id']);
                logActivity($user['user_id'], 'Login', 'auth', 'User logged in');

                // ============================================================
                // ✅ REDIRECT LOGIC: Teacher goes to Teacher Portal, others to Index
                // ============================================================
                if ($user['role_name'] === 'Teacher') {
                    header('Location: modules/teachers/index.php');
                } else {
                    header('Location: index.php');
                }
                exit;
            }
        } else {
            $error = 'Invalid username or password.';
            logActivity(null, 'Failed Login', 'auth', 'Failed login attempt for: ' . $username);
        }
    }
}

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Imelda Integrated Secondary School</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="static/css/style.css" rel="stylesheet">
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
            max-width: 450px;
            width: 100%;
        }

        .login-card {
            background: #ffffff;
            border-radius: 20px;
            padding: 40px 30px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.5s ease;
        }

        @keyframes slideUp {
            from {
                transform: translateY(30px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .login-header {
            text-align: center;
            margin-bottom: 25px;
        }

        /* ===== BAGONG LOGO STYLE ===== */
        .login-header .logo-img {
            max-width: 120px;
            height: auto;
            margin-bottom: 15px;
            border-radius: 10px;
            /* Optional: shadow para sa logo */
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .login-header h3 {
            color: #1a237e;
            font-weight: 700;
            margin: 0;
            font-size: 20px;
        }

        .login-header p {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }

        .form-control {
            border-radius: 10px;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            transition: all 0.3s;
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
            padding: 12px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s;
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
        }

        .input-group .form-control {
            border-radius: 0 10px 10px 0;
        }

        .alert {
            border-radius: 10px;
        }

        .student-portal-link {
            display: block;
            text-align: center;
            margin: 10px 0 15px 0;
            color: #1565c0;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }

        .student-portal-link:hover {
            color: #0d47a1;
            text-decoration: underline;
        }

        .student-portal-link i {
            margin-right: 8px;
        }
    </style>
</head>

<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-header">
                <!-- ===== PINALITAN NA NG LOGO IMAGE ===== -->
                <img src="static/images/logo.png" alt="Imelda Integrated Secondary School" class="logo-img">

                <h3>EGRADEPRO</h3>
                <p>AI-Assisted Grading & Enrollment Management</p>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

                <div class="mb-3">
                    <label class="form-label fw-semibold">Username or Email</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" name="username" class="form-control" placeholder="Enter username or email"
                            required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" name="password" class="form-control" placeholder="Enter password"
                            required>
                    </div>
                </div>

                <button type="submit" class="btn btn-login">
                    <i class="fas fa-sign-in-alt me-2"></i> Sign In
                </button>
            </form>

            <hr class="my-4">

            <!-- Student Portal Link - NASA TAMANG POSISYON NA -->
            <a href="student_login.php" class="student-portal-link">
                <i class="fas fa-user-graduate"></i> Student Portal Login
            </a>

            <a href="online_enrollment.php" class="student-portal-link">
                <i class="fas fa-file-pen"></i> Enroll Online (New Applicant)
            </a>

            <div class="text-center text-muted small">
                <p>© <?php echo date('Y'); ?> All rights reserved.</p>
                <p class="mb-0">Imelda Integrated Secondary School</p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>