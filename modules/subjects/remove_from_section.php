<?php
// modules/subjects/remove_from_section.php
// Remove subject from section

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

$subject_code = isset($_GET['subject']) ? sanitize($_GET['subject']) : '';
$section_id = isset($_GET['section']) ? intval($_GET['section']) : 0;
$grade_level = isset($_GET['grade']) ? sanitize($_GET['grade']) : '';

if (empty($subject_code) || empty($section_id)) {
    header('Location: index.php');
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

// Delete assignment
$sql = "DELETE FROM teacher_subjects 
        WHERE subject_code = ? AND section_id = ? AND school_year_id = ?";
$result = executeQuery($sql, [$subject_code, $section_id, $school_year_id]);

if ($result) {
    logActivity($_SESSION['user_id'], 'Removed subject from section', 'subjects', 
        "Removed subject: $subject_code from section: $section_id");
    $_SESSION['success_message'] = 'Subject removed from section successfully!';
} else {
    $_SESSION['error_message'] = 'Failed to remove subject from section.';
}

header('Location: index.php?grade=' . urlencode($grade_level) . '&section=' . $section_id);
exit;
?>