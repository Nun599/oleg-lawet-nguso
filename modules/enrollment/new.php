<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
// modules/enrollment/new.php
// 🔥 NEW ENROLLMENT - PREMIUM EDITION 🔥

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

if (!defined('BASE_URL')) {
    define('BASE_URL', '/watdahel/');
}

if (!hasAnyRole(['Administrator', 'Registrar'])) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}

$page_title = 'New Enrollment';
$current_page = 'enrollment';
$base_url = BASE_URL;

$errors = [];
$success = false;
$student_found = false;
$student_data = null;
$assigned_section = null;

// Get active school year
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");

// Get sections with strand info
$sections = getRecords("
    SELECT section_id, section_name, grade_level, strand, is_senior_high, capacity, current_enrollment 
    FROM sections 
    WHERE is_active = 1 
    ORDER BY grade_level, section_name
");

// Check if LRN is provided for existing student
if (isset($_GET['lrn']) && !empty($_GET['lrn'])) {
    $lrn_check = sanitize($_GET['lrn']);
    $student_data = getRecord("SELECT * FROM students WHERE lrn = ? AND is_active = 1", [$lrn_check]);
    if ($student_data) {
        $student_found = true;
    }
}

// ============================================================
// AUTO-ASSIGN SECTION — homogeneous (A, B) then heterogeneous (C, D, E, ...)
// ============================================================
// Rules (as specified by the registrar):
// 1. Sections A and B are HOMOGENEOUS — reserved only for students whose
//    average grade is >= HOMOGENEOUS_THRESHOLD (default 90). A fills first,
//    then B once A is full.
// 2. Any student who doesn't qualify for A/B (average below the threshold),
//    OR who does qualify but A and B are both already full, goes into the
//    HETEROGENEOUS pool: C, then D, then E, etc. — mixed grade ranges,
//    first-available, in order.
// 3. Once every existing section for that grade level (and strand, for SHS)
//    is full, a brand new section is created automatically (next letter)
//    so walk-in enrollment is never blocked.
//
// IMPORTANT: Because "current_enrollment" on the sections table is only
// incremented when an enrollment is APPROVED (see approve.php), checking
// capacity using that column alone lets many still-Pending walk-ins pile
// into the same section before any of them are approved. To keep counts
// accurate at the moment of walk-in enrollment, we treat a section's
// occupancy as: current_enrollment (approved) + count of Pending
// enrollments already routed to that section for the same school year.

define('HOMOGENEOUS_SLOTS', 2);      // first N sections per grade/strand = A, B
define('HOMOGENEOUS_THRESHOLD', 90); // minimum average to qualify for A/B

function getSectionLetter($section_name) {
    $trimmed = rtrim(trim($section_name));
    $last = strtoupper(substr($trimmed, -1));
    return preg_match('/^[A-Z]$/', $last) ? $last : null;
}

function getSectionOccupancy($section_id, $school_year_id) {
    $section = getRecord("SELECT current_enrollment FROM sections WHERE section_id = ?", [$section_id]);
    $approved = intval($section['current_enrollment'] ?? 0);

    $pending = getRecord(
        "SELECT COUNT(*) as cnt FROM enrollments 
         WHERE section_id = ? AND school_year_id = ? AND enrollment_status = 'Pending'",
        [$section_id, $school_year_id]
    );
    $pending_count = intval($pending['cnt'] ?? 0);

    return $approved + $pending_count;
}

function createNextSection($grade_level, $strand, $is_shs, $existing_sections, $school_year_id) {
    // Figure out the next unused letter after whatever already exists
    $used_letters = [];
    foreach ($existing_sections as $s) {
        $letter = getSectionLetter($s['section_name']);
        if ($letter) $used_letters[] = $letter;
    }

    $next_letter = null;
    for ($i = 0; $i < 26; $i++) {
        $candidate = chr(65 + $i); // A, B, C, ...
        if (!in_array($candidate, $used_letters, true)) {
            $next_letter = $candidate;
            break;
        }
    }
    if ($next_letter === null) {
        return null; // ran out of letters (26 sections for one grade/strand) — bail out
    }

    $grade_num = preg_replace('/[^0-9]/', '', $grade_level);
    if ($grade_num === '') $grade_num = $grade_level;

    if ($is_shs && !empty($strand)) {
        $section_name = $grade_num . '-' . $strand . ' ' . $next_letter;
        $default_capacity = 40;
    } else {
        $section_name = $grade_num . '-' . $next_letter;
        $default_capacity = 45;
    }

    $sy = getRecord("SELECT sy_name FROM school_years WHERE sy_id = ?", [$school_year_id]);
    $academic_year = $sy['sy_name'] ?? (date('Y') . '-' . (date('Y') + 1));

    // Avoid duplicate inserts if another request already created this section
    $existing_dupe = getRecord(
        "SELECT section_id, section_name, grade_level, strand, is_senior_high, capacity, current_enrollment 
         FROM sections WHERE section_name = ? AND academic_year = ? LIMIT 1",
        [$section_name, $academic_year]
    );
    if ($existing_dupe) {
        return $existing_dupe;
    }

    $capacity = !empty($existing_sections) ? intval($existing_sections[0]['capacity'] ?? $default_capacity) : $default_capacity;

    $sql = "INSERT INTO sections (section_name, grade_level, strand, is_senior_high, academic_year, capacity, current_enrollment, is_active)
            VALUES (?, ?, ?, ?, ?, ?, 0, 1)";
    $section_id = insertRecord($sql, [
        $section_name, $grade_level, $is_shs ? $strand : null, $is_shs ? 1 : 0, $academic_year, $capacity
    ]);

    if ($section_id === false) {
        return null;
    }

    if (isset($_SESSION['user_id'])) {
        logActivity($_SESSION['user_id'], 'enrollment', 'Auto-created section',
            "Automatically created section {$section_name} because all existing {$grade_level}" .
            (!empty($strand) ? " ({$strand})" : "") . " sections were full.");
    }

    return [
        'section_id' => $section_id,
        'section_name' => $section_name,
        'grade_level' => $grade_level,
        'strand' => $is_shs ? $strand : null,
        'is_senior_high' => $is_shs ? 1 : 0,
        'capacity' => $capacity,
        'current_enrollment' => 0,
    ];
}

function autoAssignSection($grade_level, $average_grade, $strand, $school_year_id) {
    global $sections;

    $is_shs = ($grade_level === 'Grade 11' || $grade_level === 'Grade 12');

    // All active sections for this grade level (and strand, for SHS)
    $grade_sections = array_values(array_filter($sections, function ($s) use ($grade_level, $is_shs, $strand) {
        if ($s['grade_level'] != $grade_level) return false;
        if ($is_shs && !empty($strand) && $s['strand'] != $strand) return false;
        return true;
    }));

    // Sort by letter suffix (A, B, C, ...) so tiering is predictable
    usort($grade_sections, function ($a, $b) {
        $la = getSectionLetter($a['section_name']) ?? 'Z';
        $lb = getSectionLetter($b['section_name']) ?? 'Z';
        return strcmp($la, $lb);
    });

    $homogeneous = array_slice($grade_sections, 0, HOMOGENEOUS_SLOTS);   // A, B
    $heterogeneous = array_slice($grade_sections, HOMOGENEOUS_SLOTS);    // C, D, E, ...

    // Step 1: qualifies for the homogeneous (high-average) sections — try A then B
    if ($average_grade >= HOMOGENEOUS_THRESHOLD) {
        foreach ($homogeneous as $section) {
            $capacity = intval($section['capacity'] ?? 45);
            $occupancy = getSectionOccupancy($section['section_id'], $school_year_id);
            if ($occupancy < $capacity) {
                return $section;
            }
        }
    }

    // Step 2: heterogeneous overflow pool — any average grade lands here once
    // A/B don't apply (grade too low) or A/B are already full
    foreach ($heterogeneous as $section) {
        $capacity = intval($section['capacity'] ?? 45);
        $occupancy = getSectionOccupancy($section['section_id'], $school_year_id);
        if ($occupancy < $capacity) {
            return $section;
        }
    }

    // Step 3: every existing section for this grade/strand is full (or none
    // exist yet beyond A/B) — automatically open a new section
    return createNextSection($grade_level, $strand, $is_shs, $grade_sections, $school_year_id);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid security token.';
    } else {
        $student_id = !empty($_POST['student_id']) ? intval($_POST['student_id']) : 0;
        $lrn = sanitize($_POST['lrn'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $middle_name = sanitize($_POST['middle_name'] ?? '');
        $birth_date = sanitize($_POST['birth_date'] ?? '');
        $gender = sanitize($_POST['gender'] ?? '');
        $contact_number = sanitize($_POST['contact_number'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $address = sanitize($_POST['address'] ?? '');
        $guardian_name = sanitize($_POST['guardian_name'] ?? '');
        $guardian_contact = sanitize($_POST['guardian_contact'] ?? '');
        $grade_level = sanitize($_POST['grade_level'] ?? '');
        $strand = sanitize($_POST['strand'] ?? '');
        $school_year_id = !empty($_POST['school_year_id']) ? intval($_POST['school_year_id']) : 0;
        
        $english_grade = floatval($_POST['english_grade'] ?? 0);
        $math_grade = floatval($_POST['math_grade'] ?? 0);
        $science_grade = floatval($_POST['science_grade'] ?? 0);
        $filipino_grade = floatval($_POST['filipino_grade'] ?? 0);
        $ap_grade = floatval($_POST['ap_grade'] ?? 0);
        $tle_grade = floatval($_POST['tle_grade'] ?? 0);
        $mapeh_grade = floatval($_POST['mapeh_grade'] ?? 0);
        
        $total_grades = $english_grade + $math_grade + $science_grade + $filipino_grade + $ap_grade + $tle_grade + $mapeh_grade;
        $subject_count = 7;
        $average_grade = $total_grades / $subject_count;
        
        // Validation
        if (empty($lrn)) $errors[] = 'LRN is required.';
        if (strlen($lrn) > 12) $errors[] = 'LRN must not exceed 12 characters.';
        if (empty($first_name)) $errors[] = 'First name is required.';
        if (empty($last_name)) $errors[] = 'Last name is required.';
        if (empty($birth_date)) $errors[] = 'Birth date is required.';
        if (empty($gender)) $errors[] = 'Gender is required.';
        if (empty($grade_level)) $errors[] = 'Grade level is required.';
        if (empty($school_year_id)) $errors[] = 'School year is required.';
        
        $valid_strands = ['GAS', 'HUMSS'];
        if ($grade_level === 'Grade 11' || $grade_level === 'Grade 12') {
            if (empty($strand)) {
                $errors[] = 'Strand is required for Grade 11 and 12 students.';
            } elseif (!in_array($strand, $valid_strands, true)) {
                $errors[] = 'Select a valid strand (GAS or HUMSS).';
            }
        }
        
        if (!empty($email) && !validateEmail($email)) $errors[] = 'Invalid email address.';
        
        $assigned_section = null;
        if (empty($errors) && $average_grade > 0) {
            $assigned_section = autoAssignSection($grade_level, $average_grade, $strand, $school_year_id);
            // Don't throw error if no section found — createNextSection() inside
            // autoAssignSection() will open a new section automatically if needed
        }
        
        if (empty($errors)) {
            $section_id = $assigned_section ? $assigned_section['section_id'] : null;
            
            if ($student_id <= 0) {
                $sql = "INSERT INTO students (lrn, first_name, last_name, middle_name, birth_date, gender, 
                        contact_number, email, address, guardian_name, guardian_contact, 
                        grade_level, strand, section_id, school_year_id, enrollment_status, is_active) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $params = [
                    $lrn, $first_name, $last_name, $middle_name, $birth_date, $gender,
                    $contact_number, $email, $address, $guardian_name, $guardian_contact,
                    $grade_level, $strand, $section_id, $school_year_id, 'Pending', 1
                ];
                
                $result = executeQuery($sql, $params);
                if ($result) {
                    $student_id = $db->lastInsertId();
                } else {
                    $errors[] = 'Failed to create student record.';
                }
            } else {
                $sql = "UPDATE students SET 
                        grade_level = ?, strand = ?, section_id = ?, school_year_id = ?, 
                        enrollment_status = 'Pending'
                        WHERE student_id = ?";
                $params = [$grade_level, $strand, $section_id, $school_year_id, $student_id];
                executeQuery($sql, $params);
            }
        }
        
        if (empty($errors) && $student_id > 0) {
            $existing = getRecord("SELECT enrollment_id FROM enrollments WHERE student_id = ? AND school_year_id = ?", 
                [$student_id, $school_year_id]);
            
            if ($existing) {
                $errors[] = 'Student is already enrolled for this school year.';
            } else {
                $section_id = $assigned_section ? $assigned_section['section_id'] : null;
                
                $sql = "INSERT INTO enrollments (student_id, school_year_id, grade_level, strand, section_id, 
                        enrollment_date, enrollment_status, processed_by) 
                        VALUES (?, ?, ?, ?, ?, NOW(), 'Pending', ?)";
                
                $params = [$student_id, $school_year_id, $grade_level, $strand, $section_id, $_SESSION['user_id']];
                $result = executeQuery($sql, $params);
                
                if ($result) {
                    // ✅ REMOVED: Huwag mag-increment dito! Sa approve.php lang dapat
                    
                    $enrollment = getRecord("SELECT enrollment_id FROM enrollments WHERE student_id = ? AND school_year_id = ?", 
                        [$student_id, $school_year_id]);
                    
                    if ($enrollment) {
                        $enrollment_id = $enrollment['enrollment_id'];
                        $req_sql = "INSERT INTO enrollment_requirements (enrollment_id, submitted_at) VALUES (?, NOW())";
                        executeQuery($req_sql, [$enrollment_id]);
                    }
                    
                    logActivity($_SESSION['user_id'], 'Created enrollment', 'enrollment', 
                        "Enrolled student ID: $student_id for school year: $school_year_id");
                    
                    $section_name = $assigned_section ? $assigned_section['section_name'] : 'Pending assignment';
                    $_SESSION['success_message'] = 'Enrollment submitted successfully! Section: ' . $section_name;
                    header('Location: index.php?success=1');
                    exit;
                } else {
                    $errors[] = 'Failed to create enrollment record.';
                }
            }
        }
    }
}

$csrf_token = generateCSRFToken();

if ($student_found && $student_data) {
    $_POST['student_id'] = $student_data['student_id'];
    $_POST['lrn'] = $student_data['lrn'];
    $_POST['first_name'] = $student_data['first_name'];
    $_POST['last_name'] = $student_data['last_name'];
    $_POST['middle_name'] = $student_data['middle_name'] ?? '';
    $_POST['birth_date'] = $student_data['birth_date'];
    $_POST['gender'] = $student_data['gender'];
    $_POST['contact_number'] = $student_data['contact_number'] ?? '';
    $_POST['email'] = $student_data['email'] ?? '';
    $_POST['address'] = $student_data['address'] ?? '';
    $_POST['guardian_name'] = $student_data['guardian_name'] ?? '';
    $_POST['guardian_contact'] = $student_data['guardian_contact'] ?? '';
    $_POST['grade_level'] = $student_data['grade_level'];
    $_POST['strand'] = $student_data['strand'] ?? '';
}

include '../../includes/header.php';
?>

<style>
    /* ============================================================
       🔥 PREMIUM ENROLLMENT FORM STYLES 🔥
       ============================================================ */
    
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    @keyframes pulseGlow {
        0% { box-shadow: 0 0 20px rgba(21, 101, 192, 0.1); }
        50% { box-shadow: 0 0 40px rgba(21, 101, 192, 0.2); }
        100% { box-shadow: 0 0 20px rgba(21, 101, 192, 0.1); }
    }
    
    @keyframes shimmer {
        0% { background-position: -200% center; }
        100% { background-position: 200% center; }
    }
    
    .enrollment-hero {
        background: linear-gradient(135deg, #0d47a1 0%, #1565c0 50%, #1e88e5 100%);
        padding: 25px 30px;
        border-radius: 16px;
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
        box-shadow: 0 15px 50px rgba(21, 101, 192, 0.3);
        animation: pulseGlow 3s ease-in-out infinite;
    }
    
    .enrollment-hero::before {
        content: '';
        position: absolute;
        top: -50%;
        left: -50%;
        width: 200%;
        height: 200%;
        background: radial-gradient(circle at 30% 50%, rgba(255,255,255,0.05) 0%, transparent 70%);
        animation: gradientShift 8s ease-in-out infinite;
    }
    
    .enrollment-hero::after {
        content: '';
        position: absolute;
        top: -100%;
        left: -100%;
        width: 300%;
        height: 300%;
        background: repeating-linear-gradient(
            45deg,
            transparent,
            transparent 50px,
            rgba(255,255,255,0.02) 50px,
            rgba(255,255,255,0.02) 51px
        );
        animation: shimmer 20s linear infinite;
    }
    
    @keyframes gradientShift {
        0% { background-position: 0% 50%; }
        50% { background-position: 100% 50%; }
        100% { background-position: 0% 50%; }
    }
    
    .enrollment-hero h2 {
        color: white;
        font-weight: 800;
        letter-spacing: -0.5px;
        text-shadow: 0 2px 20px rgba(0,0,0,0.2);
        position: relative;
        z-index: 1;
    }
    
    .enrollment-hero .badge-premium {
        background: rgba(255,255,255,0.15);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255,255,255,0.2);
        color: white;
        padding: 6px 16px;
        border-radius: 50px;
        font-weight: 600;
        font-size: 13px;
        position: relative;
        z-index: 1;
    }
    
    .enrollment-hero .btn-hero {
        background: rgba(255,255,255,0.15);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(255,255,255,0.25);
        color: white;
        padding: 10px 24px;
        border-radius: 12px;
        font-weight: 600;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        z-index: 1;
    }
    
    .enrollment-hero .btn-hero:hover {
        background: rgba(255,255,255,0.25);
        transform: translateY(-2px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    }
    
    .enrollment-hero .btn-hero-primary {
        background: white;
        color: #1565c0;
        border: none;
    }
    
    .enrollment-hero .btn-hero-primary:hover {
        background: white;
        transform: translateY(-2px);
        box-shadow: 0 10px 30px rgba(0,0,0,0.25);
    }
    
    /* Search Card Premium */
    .search-card-premium {
        background: white;
        border-radius: 16px;
        padding: 25px 30px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.06);
        border: none;
        margin-bottom: 30px;
        border-left: 5px solid #1565c0;
        transition: all 0.3s ease;
    }
    
    .search-card-premium:hover {
        box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        transform: translateY(-2px);
    }
    
    .search-card-premium .search-title {
        font-weight: 700;
        color: #1a237e;
        font-size: 16px;
    }
    
    .search-card-premium .form-control-premium {
        border-radius: 12px;
        border: 2px solid #e8ecf1;
        padding: 12px 18px;
        font-size: 14px;
        transition: all 0.3s ease;
        background: #f8fafc;
    }
    
    .search-card-premium .form-control-premium:focus {
        border-color: #1565c0;
        box-shadow: 0 0 0 4px rgba(21, 101, 192, 0.1);
        background: white;
    }
    
    .search-card-premium .btn-search {
        border-radius: 12px;
        padding: 12px 30px;
        font-weight: 600;
        transition: all 0.3s ease;
    }
    
    .search-card-premium .btn-search:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(21, 101, 192, 0.25);
    }
    
    .search-result {
        margin-top: 15px;
        padding: 15px 20px;
        border-radius: 12px;
        animation: fadeInUp 0.5s ease;
    }
    
    .search-result-success {
        background: #e8f5e9;
        border-left: 4px solid #2e7d32;
        color: #1b5e20;
    }
    
    .search-result-warning {
        background: #fff3e0;
        border-left: 4px solid #e65100;
        color: #bf360c;
    }
    
    /* Form Card Premium */
    .form-card-premium {
        background: white;
        border-radius: 16px;
        padding: 30px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.06);
        border: none;
        animation: fadeInUp 0.6s ease;
    }
    
    .form-card-premium .section-title {
        font-weight: 700;
        color: #1a237e;
        font-size: 17px;
        padding-bottom: 12px;
        border-bottom: 2px solid #e8ecf1;
        margin-bottom: 20px;
    }
    
    .form-card-premium .section-title i {
        color: #1565c0;
        margin-right: 10px;
    }
    
    .form-card-premium .form-label-premium {
        font-weight: 600;
        font-size: 13px;
        color: #374151;
        margin-bottom: 6px;
    }
    
    .form-card-premium .form-label-premium .required {
        color: #dc3545;
        margin-left: 2px;
    }
    
    .form-card-premium .form-control-premium,
    .form-card-premium .form-select-premium {
        border-radius: 12px;
        border: 2px solid #e8ecf1;
        padding: 11px 16px;
        font-size: 14px;
        transition: all 0.3s ease;
        background: #f8fafc;
    }
    
    .form-card-premium .form-control-premium:focus,
    .form-card-premium .form-select-premium:focus {
        border-color: #1565c0;
        box-shadow: 0 0 0 4px rgba(21, 101, 192, 0.1);
        background: white;
    }
    
    .form-card-premium .form-control-premium:hover,
    .form-card-premium .form-select-premium:hover {
        border-color: #90caf9;
    }
    
    .form-card-premium .form-control-premium:disabled {
        background: #f1f3f5;
        cursor: not-allowed;
    }
    
    .form-card-premium .btn-submit {
        border-radius: 12px;
        padding: 12px 40px;
        font-weight: 700;
        font-size: 15px;
        transition: all 0.3s ease;
        background: linear-gradient(135deg, #0d47a1, #1565c0);
        border: none;
        color: white;
    }
    
    .form-card-premium .btn-submit:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 30px rgba(21, 101, 192, 0.3);
        background: linear-gradient(135deg, #0a3a8a, #0d47a1);
    }
    
    .form-card-premium .btn-cancel {
        border-radius: 12px;
        padding: 12px 30px;
        font-weight: 600;
        transition: all 0.3s ease;
        background: #e8ecf1;
        border: none;
        color: #374151;
    }
    
    .form-card-premium .btn-cancel:hover {
        background: #d1d5db;
        transform: translateY(-2px);
    }
    
    /* Grades Section */
    .grades-section {
        background: linear-gradient(135deg, #f5f7fa, #e8ecf1);
        border-radius: 16px;
        padding: 25px 25px 15px 25px;
        margin-bottom: 20px;
    }
    
    .grades-section .grade-input {
        background: white;
        border-radius: 10px;
        border: 2px solid #e8ecf1;
        padding: 10px 14px;
        font-size: 14px;
        font-weight: 600;
        transition: all 0.3s ease;
        text-align: center;
    }
    
    .grades-section .grade-input:focus {
        border-color: #1565c0;
        box-shadow: 0 0 0 4px rgba(21, 101, 192, 0.1);
        background: white;
    }
    
    .grades-section .grade-average {
        background: linear-gradient(135deg, #1565c0, #1e88e5);
        color: white;
        border-radius: 12px;
        padding: 14px;
        font-size: 20px;
        font-weight: 800;
        text-align: center;
        border: none;
    }
    
    .grades-section .grade-label {
        font-weight: 600;
        font-size: 13px;
        color: #374151;
        margin-bottom: 4px;
    }
    
    .alert-info-premium {
        background: linear-gradient(135deg, #e3f2fd, #bbdefb);
        border: none;
        border-radius: 12px;
        padding: 15px 20px;
        color: #0d47a1;
        font-weight: 500;
        border-left: 4px solid #1565c0;
    }
    
    .alert-info-premium i {
        color: #1565c0;
        font-size: 18px;
    }
    
    .error-list {
        border-radius: 12px;
        padding: 15px 20px;
        background: #ffebee;
        border-left: 4px solid #c62828;
        animation: fadeInUp 0.5s ease;
    }
    
    .error-list ul {
        margin: 0;
        padding-left: 20px;
        color: #b71c1c;
        font-weight: 500;
    }
    
    /* Responsive */
    @media (max-width: 768px) {
        .enrollment-hero {
            padding: 20px;
            border-radius: 12px;
        }
        .enrollment-hero h2 {
            font-size: 20px;
        }
        .form-card-premium {
            padding: 20px;
        }
        .search-card-premium {
            padding: 20px;
        }
        .grades-section {
            padding: 20px 15px 10px 15px;
        }
        .grades-section .grade-average {
            font-size: 16px;
            padding: 10px;
        }
    }
</style>

<!-- ============================================================ -->
<!-- 🔥 HERO BANNER -->
<!-- ============================================================ -->
<div class="enrollment-hero">
    <div class="row align-items-center">
        <div class="col-md-8">
            <div class="d-flex align-items-center gap-3 mb-2 flex-wrap">
                <span class="badge-premium">
                    <i class="fas fa-user-plus me-2"></i> NEW ENROLLMENT
                </span>
                <span class="badge-premium" style="background: rgba(255,215,0,0.2); border-color: rgba(255,215,0,0.3);">
                    <i class="fas fa-store me-2"></i> WALK-IN
                </span>
                <span class="badge-premium" style="background: rgba(76, 175, 80, 0.2); border-color: rgba(76, 175, 80, 0.3);">
                    <i class="fas fa-calendar-alt me-2"></i> <?php echo date('F d, Y'); ?>
                </span>
            </div>
            <h2 class="mb-1">📋 Enroll New Student</h2>
            <p style="color: rgba(255,255,255,0.8); font-size: 14px; position: relative; z-index: 1;">
                Process walk-in enrollment for new or existing students.
                <span class="badge bg-light text-dark ms-2" style="opacity: 0.6;">
                    <i class="fas fa-clock me-1"></i> Quick & Easy
                </span>
            </p>
        </div>
        <div class="col-md-4 text-md-end mt-3 mt-md-0">
            <a href="index.php" class="btn btn-hero btn-hero-primary">
                <i class="fas fa-arrow-left me-2"></i> Back
            </a>
        </div>
    </div>
</div>

<!-- Display errors -->
<?php if (!empty($errors)): ?>
    <div class="error-list mb-4">
        <i class="fas fa-exclamation-circle me-2"></i>
        <strong>Please fix the following errors:</strong>
        <ul class="mt-2">
            <?php foreach ($errors as $error): ?>
                <li><?php echo $error; ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- 🔍 SEARCH EXISTING STUDENT -->
<!-- ============================================================ -->
<div class="search-card-premium">
    <div class="row align-items-center">
        <div class="col-md-8">
            <div class="search-title">
                <i class="fas fa-search text-primary me-2"></i> Search Existing Student
            </div>
            <small class="text-muted">Enter LRN to quickly find and enroll an existing student</small>
        </div>
        <div class="col-md-4 mt-3 mt-md-0">
            <form method="GET" action="" class="d-flex gap-2">
                <input type="text" name="lrn" class="form-control form-control-premium" 
                       placeholder="Enter LRN..." value="<?php echo htmlspecialchars($_GET['lrn'] ?? ''); ?>">
                <button type="submit" class="btn btn-primary btn-search">
                    <i class="fas fa-search me-1"></i> Search
                </button>
            </form>
        </div>
    </div>
    
    <?php if ($student_found && $student_data): ?>
        <div class="search-result search-result-success">
            <i class="fas fa-check-circle me-2"></i>
            <strong>Student found:</strong> 
            <?php echo htmlspecialchars($student_data['last_name'] . ', ' . $student_data['first_name']); ?>
            <span class="badge bg-success ms-2">LRN: <?php echo htmlspecialchars($student_data['lrn']); ?></span>
            <span class="badge bg-info ms-2"><?php echo htmlspecialchars($student_data['grade_level'] ?? 'N/A'); ?></span>
            <br><small class="text-muted">Student information has been auto-filled below.</small>
        </div>
    <?php elseif (isset($_GET['lrn']) && !empty($_GET['lrn']) && !$student_found): ?>
        <div class="search-result search-result-warning">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>Student not found.</strong> 
            Please fill out the form below to create a new student record.
        </div>
    <?php endif; ?>
</div>

<!-- ============================================================ -->
<!-- 📋 ENROLLMENT FORM - PREMIUM -->
<!-- ============================================================ -->
<div class="form-card-premium">
    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
        <input type="hidden" name="student_id" value="<?php echo htmlspecialchars($_POST['student_id'] ?? ''); ?>">
        
        <!-- ============================================ -->
        <!-- SECTION 1: PERSONAL INFORMATION -->
        <!-- ============================================ -->
        <div class="section-title">
            <i class="fas fa-user"></i> Personal Information
            <span class="badge bg-primary ms-2">Step 1</span>
        </div>
        
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <label class="form-label-premium">LRN <span class="required">*</span></label>
                <input type="text" name="lrn" class="form-control form-control-premium" 
                       placeholder="Enter LRN" value="<?php echo htmlspecialchars($_POST['lrn'] ?? ''); ?>" 
                       maxlength="12" required>
            </div>
            <div class="col-md-3">
                <label class="form-label-premium">First Name <span class="required">*</span></label>
                <input type="text" name="first_name" class="form-control form-control-premium" 
                       placeholder="Enter first name" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label-premium">Middle Name</label>
                <input type="text" name="middle_name" class="form-control form-control-premium" 
                       placeholder="Enter middle name" value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label-premium">Last Name <span class="required">*</span></label>
                <input type="text" name="last_name" class="form-control form-control-premium" 
                       placeholder="Enter last name" value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" required>
            </div>
            
            <div class="col-md-3">
                <label class="form-label-premium">Birth Date <span class="required">*</span></label>
                <input type="date" name="birth_date" class="form-control form-control-premium" 
                       value="<?php echo htmlspecialchars($_POST['birth_date'] ?? ''); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label-premium">Gender <span class="required">*</span></label>
                <select name="gender" class="form-select form-select-premium" required>
                    <option value="">Select Gender</option>
                    <option value="Male" <?php echo ($_POST['gender'] ?? '') == 'Male' ? 'selected' : ''; ?>>Male</option>
                    <option value="Female" <?php echo ($_POST['gender'] ?? '') == 'Female' ? 'selected' : ''; ?>>Female</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label-premium">Contact Number</label>
                <input type="text" name="contact_number" class="form-control form-control-premium" 
                       placeholder="Enter contact number" value="<?php echo htmlspecialchars($_POST['contact_number'] ?? ''); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label-premium">Email</label>
                <input type="email" name="email" class="form-control form-control-premium" 
                       placeholder="Enter email address" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            </div>
            
            <div class="col-12">
                <label class="form-label-premium">Address</label>
                <textarea name="address" class="form-control form-control-premium" rows="2" 
                          placeholder="Enter complete address"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
            </div>
        </div>
        
        <!-- ============================================ -->
        <!-- SECTION 2: GUARDIAN INFORMATION -->
        <!-- ============================================ -->
        <div class="section-title">
            <i class="fas fa-user-friends"></i> Guardian Information
            <span class="badge bg-primary ms-2">Step 2</span>
        </div>
        
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label-premium">Guardian Name</label>
                <input type="text" name="guardian_name" class="form-control form-control-premium" 
                       placeholder="Enter guardian's full name" value="<?php echo htmlspecialchars($_POST['guardian_name'] ?? ''); ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label-premium">Guardian Contact</label>
                <input type="text" name="guardian_contact" class="form-control form-control-premium" 
                       placeholder="Enter guardian's contact number" value="<?php echo htmlspecialchars($_POST['guardian_contact'] ?? ''); ?>">
            </div>
        </div>
        
        <!-- ============================================ -->
        <!-- SECTION 3: ACADEMIC INFORMATION -->
        <!-- ============================================ -->
        <div class="section-title">
            <i class="fas fa-graduation-cap"></i> Academic Information
            <span class="badge bg-primary ms-2">Step 3</span>
        </div>
        
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <label class="form-label-premium">Grade Level <span class="required">*</span></label>
                <select name="grade_level" class="form-select form-select-premium" required id="gradeLevelSelect">
                    <option value="">Select Grade Level</option>
                    <?php
                    $grades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
                    foreach ($grades as $grade):
                    ?>
                        <option value="<?php echo $grade; ?>" <?php echo ($_POST['grade_level'] ?? '') == $grade ? 'selected' : ''; ?>>
                            <?php echo $grade; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4" id="strandDiv" style="display: <?php echo (isset($_POST['grade_level']) && ($_POST['grade_level'] === 'Grade 11' || $_POST['grade_level'] === 'Grade 12')) ? 'block' : 'none'; ?>;">
                <label class="form-label-premium">Strand (for SHS) <span class="required">*</span></label>
                <select name="strand" class="form-select form-select-premium">
                    <option value="">Select Strand</option>
                    <option value="GAS" <?php echo ($_POST['strand'] ?? '') == 'GAS' ? 'selected' : ''; ?>>GAS - General Academic Strand</option>
                    <option value="HUMSS" <?php echo ($_POST['strand'] ?? '') == 'HUMSS' ? 'selected' : ''; ?>>HUMSS - Humanities and Social Sciences</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label-premium">School Year <span class="required">*</span></label>
                <select name="school_year_id" class="form-select form-select-premium" required>
                    <option value="">Select School Year</option>
                    <?php
                    $school_years = getRecords("SELECT sy_id, sy_name FROM school_years ORDER BY sy_name DESC");
                    foreach ($school_years as $sy):
                    ?>
                        <option value="<?php echo $sy['sy_id']; ?>" <?php echo (isset($_POST['school_year_id']) && $_POST['school_year_id'] == $sy['sy_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sy['sy_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        
        <!-- ============================================ -->
        <!-- SECTION 4: GRADES FROM PREVIOUS SCHOOL YEAR -->
        <!-- ============================================ -->
        <div class="section-title">
            <i class="fas fa-calculator"></i> Previous Grades
            <span class="badge bg-primary ms-2">Step 4</span>
        </div>
        
        <div class="alert alert-info-premium">
            <i class="fas fa-info-circle me-2"></i>
            Please enter the grades from the previous school year. This will be used to assign the student to the appropriate section.
        </div>
        
        <div class="grades-section">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="grade-label">English <span class="required">*</span></div>
                    <input type="number" name="english_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['english_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label">Mathematics <span class="required">*</span></div>
                    <input type="number" name="math_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['math_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label">Science <span class="required">*</span></div>
                    <input type="number" name="science_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['science_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label">Filipino <span class="required">*</span></div>
                    <input type="number" name="filipino_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['filipino_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label">Araling Panlipunan <span class="required">*</span></div>
                    <input type="number" name="ap_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['ap_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label">TLE <span class="required">*</span></div>
                    <input type="number" name="tle_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['tle_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label">MAPEH <span class="required">*</span></div>
                    <input type="number" name="mapeh_grade" class="form-control grade-input" 
                           placeholder="0-100" min="0" max="100" 
                           value="<?php echo htmlspecialchars($_POST['mapeh_grade'] ?? ''); ?>" required>
                </div>
                <div class="col-md-3">
                    <div class="grade-label fw-bold">Average Grade</div>
                    <input type="text" id="averageGrade" class="form-control grade-average" readonly value="0.00">
                </div>
            </div>
        </div>
        
        <!-- ============================================ -->
        <!-- FORM ACTIONS -->
        <!-- ============================================ -->
        <div class="d-flex justify-content-end gap-2 mt-4">
            <a href="index.php" class="btn btn-cancel">
                <i class="fas fa-times me-2"></i> Cancel
            </a>
            <button type="submit" class="btn btn-submit">
                <i class="fas fa-save me-2"></i> Enroll Student
            </button>
        </div>
    </form>
</div>

<script>
// Auto-compute average grade
document.querySelectorAll('input[name="english_grade"], input[name="math_grade"], input[name="science_grade"], input[name="filipino_grade"], input[name="ap_grade"], input[name="tle_grade"], input[name="mapeh_grade"]').forEach(function(input) {
    input.addEventListener('input', function() {
        var english = parseFloat(document.querySelector('input[name="english_grade"]').value) || 0;
        var math = parseFloat(document.querySelector('input[name="math_grade"]').value) || 0;
        var science = parseFloat(document.querySelector('input[name="science_grade"]').value) || 0;
        var filipino = parseFloat(document.querySelector('input[name="filipino_grade"]').value) || 0;
        var ap = parseFloat(document.querySelector('input[name="ap_grade"]').value) || 0;
        var tle = parseFloat(document.querySelector('input[name="tle_grade"]').value) || 0;
        var mapeh = parseFloat(document.querySelector('input[name="mapeh_grade"]').value) || 0;
        
        var total = english + math + science + filipino + ap + tle + mapeh;
        var average = total / 7;
        document.getElementById('averageGrade').value = average.toFixed(2);
    });
});

// Show/hide strand based on grade level
document.getElementById('gradeLevelSelect').addEventListener('change', function() {
    var strandDiv = document.getElementById('strandDiv');
    if (this.value === 'Grade 11' || this.value === 'Grade 12') {
        strandDiv.style.display = 'block';
    } else {
        strandDiv.style.display = 'none';
    }
});
</script>

<?php include '../../includes/footer.php'; ?>