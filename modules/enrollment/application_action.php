<?php
// modules/enrollment/application_action.php
// ADMIN — approve or reject an online enrollment application.
// Approving converts the application into a real student + enrollment record.

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/enrollment_helpers_online.php';

if (file_exists(__DIR__ . '/../../config/email.php')) {
    require_once __DIR__ . '/../../config/email.php';
}

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    $_SESSION['error_message'] = 'Invalid request.';
    header('Location: applications.php');
    exit;
}

$application_id = intval($_POST['application_id'] ?? 0);
$action = $_POST['action'] ?? '';
$remarks = sanitize($_POST['remarks'] ?? '');

$app = getRecord("SELECT * FROM online_applications WHERE application_id = ?", [$application_id]);
if (!$app) {
    $_SESSION['error_message'] = 'Application not found.';
    header('Location: applications.php');
    exit;
}

if (!in_array($app['status'], ['Pending', 'Under Review'], true)) {
    $_SESSION['error_message'] = 'This application was already processed.';
    header('Location: applications.php');
    exit;
}

// ============================================================
// REJECT
// ============================================================
if ($action === 'reject') {
    executeQuery(
        "UPDATE online_applications SET status = 'Rejected', remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE application_id = ?",
        [$remarks, $_SESSION['user_id'], $application_id]
    );

    logActivity($_SESSION['user_id'], 'online_enrollment', 'Rejected online application', "Ref: {$app['reference_no']}");

    if (!empty($app['email']) && function_exists('sendEnrollmentNotification')) {
        try {
            sendEnrollmentNotification($app['email'], $app['first_name'] . ' ' . $app['last_name'], 'Rejected', $app['grade_level'], $app['strand'], '', $app['lrn']);
        } catch (Exception $e) {
            error_log('Online enrollment rejection email failed: ' . $e->getMessage());
        }
    }

    $_SESSION['success_message'] = 'Application ' . $app['reference_no'] . ' was rejected.';
    header('Location: applications.php');
    exit;
}

// ============================================================
// APPROVE
// ============================================================
if ($action !== 'approve') {
    header('Location: applications.php');
    exit;
}

$school_year_id = $app['school_year_id'];
if (!$school_year_id) {
    $sy = getRecord("SELECT sy_id FROM school_years WHERE is_active = 1");
    $school_year_id = $sy['sy_id'] ?? null;
}
if (!$school_year_id) {
    $_SESSION['error_message'] = 'No active school year is set. Please set one in Settings first.';
    header('Location: view_application.php?id=' . $application_id);
    exit;
}

$db->beginTransaction();

try {
    $section = assignSectionForApplication($app['grade_level'], (float) $app['average_grade'], $app['strand'], $school_year_id);
    $section_id = $section['section_id'] ?? null;

    // LRN: use the submitted one, otherwise generate a temporary placeholder
    $lrn = $app['lrn'];
    if (empty($lrn)) {
        $lrn = 'T' . str_pad((string) $application_id, 11, '0', STR_PAD_LEFT);
    }

    $existing_student = getRecord("SELECT student_id FROM students WHERE lrn = ?", [$lrn]);

    if ($existing_student) {
        $student_id = $existing_student['student_id'];
        executeQuery(
            "UPDATE students SET grade_level = ?, strand = ?, section_id = ?, school_year_id = ?, enrollment_status = 'Pending' WHERE student_id = ?",
            [$app['grade_level'], $app['strand'], $section_id, $school_year_id, $student_id]
        );
    } else {
        $student_id = insertRecord(
            "INSERT INTO students (lrn, first_name, last_name, middle_name, birth_date, gender, contact_number, email, address,
                                   guardian_name, guardian_contact, grade_level, strand, section_id, school_year_id, enrollment_status, is_active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Pending',1)",
            [
                $lrn, $app['first_name'], $app['last_name'], $app['middle_name'], $app['birth_date'], $app['gender'],
                $app['contact_number'], $app['email'], $app['address'], $app['guardian_name'], $app['guardian_contact'],
                $app['grade_level'], $app['strand'], $section_id, $school_year_id,
            ]
        );
        if (!$student_id) {
            throw new Exception('Failed to create the student record.');
        }
    }

    // Enrollment record (same table used by walk-in enrollment)
    $existing_enrollment = getRecord("SELECT enrollment_id FROM enrollments WHERE student_id = ? AND school_year_id = ?", [$student_id, $school_year_id]);
    if ($existing_enrollment) {
        $enrollment_id = $existing_enrollment['enrollment_id'];
    } else {
        $enrollment_id = insertRecord(
            "INSERT INTO enrollments (student_id, school_year_id, grade_level, strand, section_id, enrollment_date, enrollment_status, processed_by, remarks)
             VALUES (?,?,?,?,?, NOW(), 'Pending', ?, ?)",
            [$student_id, $school_year_id, $app['grade_level'], $app['strand'], $section_id, $_SESSION['user_id'], 'Online application ' . $app['reference_no']]
        );
        if (!$enrollment_id) {
            throw new Exception('Failed to create the enrollment record.');
        }
        executeQuery("INSERT INTO enrollment_requirements (enrollment_id, submitted_at) VALUES (?, NOW())", [$enrollment_id]);
    }

    executeQuery(
        "UPDATE online_applications SET status = 'Approved', remarks = ?, reviewed_by = ?, reviewed_at = NOW(), student_id = ?, enrollment_id = ? WHERE application_id = ?",
        [$remarks, $_SESSION['user_id'], $student_id, $enrollment_id, $application_id]
    );

    logActivity($_SESSION['user_id'], 'online_enrollment', 'Approved online application',
        "Ref: {$app['reference_no']} — created student ID $student_id, enrollment ID $enrollment_id");

    $db->commit();

    $section_name = $section['section_name'] ?? 'Pending assignment';

    if (!empty($app['email']) && function_exists('sendEnrollmentNotification')) {
        try {
            sendEnrollmentNotification($app['email'], $app['first_name'] . ' ' . $app['last_name'], 'Approved', $app['grade_level'], $app['strand'], $section_name, $lrn);
        } catch (Exception $e) {
            error_log('Online enrollment approval email failed: ' . $e->getMessage());
        }
    }

    $_SESSION['success_message'] = 'Application ' . $app['reference_no'] . ' approved. Student record created and assigned to section ' . $section_name . '.';
    header('Location: index.php');
    exit;
} catch (Exception $e) {
    $db->rollBack();
    $_SESSION['error_message'] = 'Approval failed: ' . $e->getMessage();
    header('Location: view_application.php?id=' . $application_id);
    exit;
}
