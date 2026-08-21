<?php
// modules/subjects/add_to_section.php
// Add subject to section

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasRole('Administrator')) {
    header('Location: ../../index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error_message'] = 'Invalid security token.';
        header('Location: index.php?grade=' . urlencode($_POST['grade_level'] ?? ''));
        exit;
    }
    
    $section_id = intval($_POST['section_id'] ?? 0);
    $subject_code = sanitize($_POST['subject_code'] ?? '');
    $grade_level = sanitize($_POST['grade_level'] ?? '');
    
    if (empty($section_id) || empty($subject_code)) {
        $_SESSION['error_message'] = 'Please select a subject.';
        header('Location: index.php?grade=' . urlencode($grade_level));
        exit;
    }
    
    // Get active school year
    $active_sy = getRecord("SELECT sy_id FROM school_years WHERE is_active = 1");
    $school_year_id = $active_sy ? $active_sy['sy_id'] : 0;
    
    if ($school_year_id <= 0) {
        $_SESSION['error_message'] = 'No active school year found.';
        header('Location: index.php?grade=' . urlencode($grade_level));
        exit;
    }
    
    // Check if already assigned
    $check = getRecord("
        SELECT ts_id FROM teacher_subjects 
        WHERE subject_code = ? AND section_id = ? AND school_year_id = ?
    ", [$subject_code, $section_id, $school_year_id]);
    
    if ($check) {
        $_SESSION['error_message'] = 'Subject is already assigned to this section.';
        header('Location: index.php?grade=' . urlencode($grade_level) . '&section=' . $section_id);
        exit;
    }
    
    // Get a default teacher (you can modify this logic)
    $teacher = getRecord("
        SELECT teacher_id FROM teacher_subjects 
        WHERE section_id = ? AND school_year_id = ?
        LIMIT 1
    ", [$section_id, $school_year_id]);
    
    if (!$teacher) {
        $_SESSION['error_message'] = 'No teacher found for this section. Please assign a teacher first.';
        header('Location: index.php?grade=' . urlencode($grade_level) . '&section=' . $section_id);
        exit;
    }
    
    // Insert assignment
    $sql = "INSERT INTO teacher_subjects (teacher_id, subject_code, section_id, school_year_id) 
            VALUES (?, ?, ?, ?)";
    $result = executeQuery($sql, [$teacher['teacher_id'], $subject_code, $section_id, $school_year_id]);
    
    if ($result) {
        logActivity($_SESSION['user_id'], 'Added subject to section', 'subjects', 
            "Added subject: $subject_code to section: $section_id");
        $_SESSION['success_message'] = 'Subject added to section successfully!';
    } else {
        $_SESSION['error_message'] = 'Failed to add subject to section.';
    }
    
    header('Location: index.php?grade=' . urlencode($grade_level) . '&section=' . $section_id);
    exit;
}

header('Location: index.php');
exit;
?>