<?php
// config/email.php
// Email configuration using PHPMailer

// ✅ GAMITIN ANG COMPOSER AUTOLOADER
require_once __DIR__ . '/../vendor/autoload.php';

// I-require ang database
require_once __DIR__ . '/database.php';

// Use PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

function getEmailSettings() {
    $settings = getRecords("SELECT setting_key, setting_value FROM system_settings WHERE setting_group = 'email'");
    $result = [];
    foreach ($settings as $s) {
        $result[$s['setting_key']] = $s['setting_value'];
    }
    return $result;
}

function sendEmail($to, $subject, $body, $isHTML = true) {
    $settings = getEmailSettings();
    
    if (empty($settings['smtp_host']) || empty($settings['smtp_username'])) {
        error_log("Email not sent: SMTP settings not configured");
        return ['success' => false, 'message' => 'SMTP settings not configured'];
    }
    
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = $settings['smtp_host'] ?? 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $settings['smtp_username'] ?? '';
        $mail->Password   = $settings['smtp_password'] ?? '';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = intval($settings['smtp_port'] ?? 587);
        
        // Sender and recipients
        $from_email = $settings['smtp_from'] ?? $settings['smtp_username'] ?? '';
        $from_name = $settings['smtp_from_name'] ?? 'EGRADEPRO System';
        
        $mail->setFrom($from_email, $from_name);
        $mail->addAddress($to);
        $mail->addReplyTo($from_email, $from_name);
        
        // Content
        $mail->isHTML($isHTML);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);
        
        $mail->send();
        return ['success' => true, 'message' => 'Email sent successfully'];
    } catch (Exception $e) {
        error_log("Email error: " . $mail->ErrorInfo);
        return ['success' => false, 'message' => "Email could not be sent. Mailer Error: {$mail->ErrorInfo}"];
    }
}

function sendEnrollmentNotification($student_email, $student_name, $status, $grade_level, $strand, $section, $lrn = '') {
    $school_name = getSchoolName();
    
    // ✅ FIXED: Full URL with localhost
    $portal_link = 'http://localhost/watdahel/student_login.php';
    
    if ($status === 'Approved') {
        $subject = "🎓 Enrollment Approved - EGRADEPRO Student Portal";
        $body = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #1565c0; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f5f5f5; padding: 30px; border-radius: 0 0 10px 10px; }
                .card { background: white; padding: 20px; border-radius: 10px; margin: 15px 0; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
                .lrn-box { background: #e3f2fd; padding: 15px; border-radius: 10px; text-align: center; font-size: 24px; font-weight: bold; letter-spacing: 3px; color: #1565c0; }
                .btn { background: #1565c0; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; display: inline-block; }
                .footer { text-align: center; font-size: 12px; color: #999; margin-top: 20px; }
                .steps { padding-left: 20px; }
                .steps li { margin: 8px 0; }
                .status-badge { background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; text-align: center; font-size: 18px; font-weight: bold; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎓 EGRADEPRO</h1>
                    <p>Enrollment Management System</p>
                </div>
                <div class='content'>
                    <h2>✅ Enrollment Approved!</h2>
                    <p>Dear <strong>" . htmlspecialchars($student_name) . "</strong>,</p>
                    <p>We are pleased to inform you that your enrollment has been <strong>APPROVED</strong>!</p>
                    
                    <div class='status-badge'>✅ ENROLLMENT APPROVED</div>
                    
                    <div class='card'>
                        <h3>📋 Enrollment Details</h3>
                        <p><strong>Student Name:</strong> " . htmlspecialchars($student_name) . "</p>
                        <p><strong>Grade Level:</strong> " . htmlspecialchars($grade_level) . "</p>
                        <p><strong>Section:</strong> " . htmlspecialchars($section) . "</p>
                        " . (!empty($strand) ? "<p><strong>Strand:</strong> " . htmlspecialchars($strand) . "</p>" : "") . "
                    </div>
                    
                    <div class='card'>
                        <h3>🔑 Your Student Portal Access</h3>
                        <p>Use your LRN to access the Student Portal:</p>
                        <div class='lrn-box'>
                            📛 " . htmlspecialchars($lrn) . "
                        </div>
                        <br>
                        <p><strong>Portal Link:</strong></p>
                        <p><a href='" . $portal_link . "' class='btn'>🔐 Go to Student Portal</a></p>
                        <p style='margin-top: 10px; font-size: 14px;'>
                            Or copy this link to your browser:<br>
                            <code>" . $portal_link . "</code>
                        </p>
                    </div>
                    
                    <div class='card'>
                        <h3>📝 Instructions</h3>
                        <ol class='steps'>
                            <li>Click the <strong>Go to Student Portal</strong> link above</li>
                            <li>Enter your <strong>LRN</strong>: <code>" . htmlspecialchars($lrn) . "</code></li>
                            <li>Click <strong>Access My Records</strong></li>
                            <li>You can now view your:
                                <ul>
                                    <li>📊 Dashboard</li>
                                    <li>📚 Grades</li>
                                    <li>📋 Enrollment Status</li>
                                    <li>👤 Profile</li>
                                </ul>
                            </li>
                        </ol>
                    </div>
                    
                    <div class='card' style='background: #fff3cd; border: 1px solid #ffc107;'>
                        <h4>⚠️ Important Notes</h4>
                        <ul>
                            <li>Keep your LRN confidential. Do not share it with others.</li>
                            <li>If you encounter any issues, contact the registrar's office.</li>
                            <li>For inquiries, email: registrar@egradepro.com</li>
                        </ul>
                    </div>
                    
                    <p style='text-align: center;'>
                        <a href='" . $portal_link . "' class='btn'>🚀 Go to Student Portal Now</a>
                    </p>
                </div>
                <div class='footer'>
                    <p>© " . date('Y') . " EGRADEPRO | " . htmlspecialchars($school_name) . "</p>
                    <p>This is an automated message. Please do not reply to this email.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    } else {
        $subject = "📋 Enrollment Update - EGRADEPRO";
        $body = "
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #dc3545; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f5f5f5; padding: 30px; border-radius: 0 0 10px 10px; }
                .card { background: white; padding: 20px; border-radius: 10px; margin: 15px 0; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
                .status-badge { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; text-align: center; font-size: 18px; font-weight: bold; }
                .footer { text-align: center; font-size: 12px; color: #999; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>🎓 EGRADEPRO</h1>
                    <p>Enrollment Management System</p>
                </div>
                <div class='content'>
                    <h2>❌ Enrollment Rejected</h2>
                    <p>Dear <strong>" . htmlspecialchars($student_name) . "</strong>,</p>
                    <p>We regret to inform you that your enrollment has been <strong>REJECTED</strong>.</p>
                    
                    <div class='status-badge'>❌ ENROLLMENT REJECTED</div>
                    
                    <div class='card'>
                        <h3>📋 Enrollment Details</h3>
                        <p><strong>Student Name:</strong> " . htmlspecialchars($student_name) . "</p>
                        <p><strong>Grade Level:</strong> " . htmlspecialchars($grade_level) . "</p>
                        " . (!empty($strand) ? "<p><strong>Strand:</strong> " . htmlspecialchars($strand) . "</p>" : "") . "
                    </div>
                    
                    <div class='card' style='background: #f8d7da; border: 1px solid #dc3545;'>
                        <h4>📞 What to Do Next</h4>
                        <ul>
                            <li>Contact the registrar's office for more information</li>
                            <li>Check if you have submitted all requirements</li>
                            <li>You may re-apply for enrollment</li>
                        </ul>
                    </div>
                </div>
                <div class='footer'>
                    <p>© " . date('Y') . " EGRADEPRO | " . htmlspecialchars($school_name) . "</p>
                    <p>This is an automated message. Please do not reply to this email.</p>
                </div>
            </div>
        </body>
        </html>
        ";
    }
    
    return sendEmail($student_email, $subject, $body);
}
?>