<?php
// includes/enrollment_helpers_online.php
// Shared helpers for the ONLINE student enrollment module.
// (Walk-in enrollment stays in modules/enrollment/new.php — this file is only
//  for the public, self-service online application.)

require_once __DIR__ . '/../config/database.php';

if (!defined('APPLICATION_UPLOAD_DIR')) {
    define('APPLICATION_UPLOAD_DIR', __DIR__ . '/../static/uploads/applications/');
}
if (!defined('APPLICATION_UPLOAD_URL')) {
    define('APPLICATION_UPLOAD_URL', 'static/uploads/applications/');
}

/**
 * Requirements differ per grade level.
 *  - Grade 7        : incoming Junior High (from Grade 6 elementary)
 *  - Grade 8 to 10  : Junior High continuing / transferee
 *  - Grade 11       : incoming Senior High (from Grade 10) — needs strand
 *  - Grade 12       : Senior High continuing — needs strand
 *
 * @return array list of [key, label, hint, required]
 */
function getRequiredDocuments($grade_level)
{
    $psa        = ['key' => 'psa',          'label' => 'PSA / NSO Birth Certificate',                 'hint' => 'Clear photocopy or scanned copy.',                                  'required' => true];
    $good_moral = ['key' => 'good_moral',   'label' => 'Certificate of Good Moral Character',         'hint' => 'Issued by your previous school.',                                   'required' => true];
    $id_pic     = ['key' => 'id_picture',   'label' => '2x2 ID Picture (white background)',           'hint' => 'Recent photo, name tag optional.',                                  'required' => true];
    $form137    = ['key' => 'form137',      'label' => 'Form 137 (Permanent Record)',                 'hint' => 'Request from your previous school registrar.',                      'required' => false];
    $brgy       = ['key' => 'brgy_cert',    'label' => 'Barangay Certificate of Residency',           'hint' => 'Optional — for proof of address.',                                  'required' => false];

    switch ($grade_level) {
        case 'Grade 7':
            return [
                ['key' => 'form138', 'label' => 'Form 138 — Grade 6 Report Card',            'hint' => 'Front and back page, with the promotion remarks.', 'required' => true],
                ['key' => 'completion_cert', 'label' => 'Certificate of Completion (Elementary)', 'hint' => 'Proof that you finished Grade 6.',           'required' => true],
                $psa, $good_moral, $id_pic, $form137, $brgy,
            ];

        case 'Grade 8':
        case 'Grade 9':
        case 'Grade 10':
            $prev = 'Grade ' . (intval(str_replace('Grade ', '', $grade_level)) - 1);
            return [
                ['key' => 'form138', 'label' => 'Form 138 — ' . $prev . ' Report Card', 'hint' => 'Card from your last school year, with promotion remarks.', 'required' => true],
                array_merge($form137, ['required' => true]),
                $psa, $good_moral, $id_pic, $brgy,
            ];

        case 'Grade 11':
            return [
                ['key' => 'form138', 'label' => 'Form 138 — Grade 10 Report Card',                  'hint' => 'Junior High School card with the promotion remarks.', 'required' => true],
                ['key' => 'jhs_completion', 'label' => 'JHS Certificate of Completion',              'hint' => 'Proof of completing Junior High School.',             'required' => true],
                $psa, $good_moral, $id_pic,
                ['key' => 'esc_qvr',  'label' => 'ESC Certificate / QVR Voucher Number',             'hint' => 'Optional — only if you are a voucher recipient.',     'required' => false],
                ['key' => 'sf10_jhs', 'label' => 'SF10 / Form 137 (Junior High)',                    'hint' => 'Optional at application, required upon enrollment.',  'required' => false],
            ];

        case 'Grade 12':
            return [
                ['key' => 'form138', 'label' => 'Form 138 — Grade 11 Report Card',                   'hint' => 'Senior High card for both semesters.',                'required' => true],
                ['key' => 'cor_shs', 'label' => 'Certificate of Registration (Grade 11)',            'hint' => 'From your Grade 11 school.',                          'required' => true],
                ['key' => 'sf10_shs', 'label' => 'SF10 — Senior High Permanent Record',              'hint' => 'Shows your Grade 11 subjects and grades.',            'required' => true],
                $psa, $good_moral, $id_pic,
                ['key' => 'esc_qvr', 'label' => 'SHS Voucher / QVR Certificate',                     'hint' => 'Optional — voucher recipients only.',                 'required' => false],
            ];
    }

    return [$psa, $good_moral, $id_pic];
}

/** Grade levels open for online application */
function getOnlineGradeLevels()
{
    return ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
}

function isSeniorHigh($grade_level)
{
    return in_array($grade_level, ['Grade 11', 'Grade 12'], true);
}

/** Unique, human-friendly reference number: OE-2026-4F7K2Q */
function generateApplicationReference()
{
    do {
        $ref = 'OE-' . date('Y') . '-' . strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
        $exists = getRecord("SELECT application_id FROM online_applications WHERE reference_no = ?", [$ref]);
    } while ($exists);
    return $ref;
}

/**
 * Save one uploaded requirement file.
 * @return array{success:bool,message:string,path?:string,name?:string,type?:string,size?:int}
 */
function saveApplicationFile($file, $reference_no, $doc_key)
{
    $allowed = ['jpg', 'jpeg', 'png', 'pdf', 'webp'];
    $max_size = 5 * 1024 * 1024; // 5 MB

    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'message' => 'No file uploaded.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Upload failed (error code ' . $file['error'] . ').'];
    }
    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'File is larger than 5 MB.'];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return ['success' => false, 'message' => 'Only JPG, PNG, WEBP or PDF files are allowed.'];
    }

    if (!is_dir(APPLICATION_UPLOAD_DIR)) {
        @mkdir(APPLICATION_UPLOAD_DIR, 0775, true);
    }

    $safe_ref = preg_replace('/[^A-Za-z0-9\-]/', '', $reference_no);
    $safe_key = preg_replace('/[^a-z0-9_]/', '', $doc_key);
    $new_name = $safe_ref . '_' . $safe_key . '_' . time() . '.' . $ext;
    $target = APPLICATION_UPLOAD_DIR . $new_name;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        return ['success' => false, 'message' => 'Could not save the uploaded file.'];
    }

    return [
        'success' => true,
        'message' => 'Uploaded.',
        'path' => APPLICATION_UPLOAD_URL . $new_name,
        'name' => $file['name'],
        'type' => $file['type'] ?? $ext,
        'size' => (int) $file['size'],
    ];
}

/** Notify every Administrator / Registrar about a new online application. */
function notifyStaffNewApplication($application)
{
    $staff = getRecords("
        SELECT u.user_id FROM users u
        JOIN roles r ON u.role_id = r.role_id
        WHERE r.role_name IN ('Administrator', 'Registrar') AND u.is_active = 1
    ");

    $name = $application['first_name'] . ' ' . $application['last_name'];
    $title = 'New Online Enrollment Application';
    $message = $name . ' applied online for ' . $application['grade_level']
        . (!empty($application['strand']) ? ' (' . $application['strand'] . ')' : '')
        . '. Reference No. ' . $application['reference_no'] . '.';
    $link = 'modules/enrollment/view_application.php?id=' . $application['application_id'];

    foreach ($staff as $s) {
        executeQuery(
            "INSERT INTO notifications (user_id, title, message, type, link, is_read) VALUES (?, ?, ?, 'info', ?, 0)",
            [$s['user_id'], $title, $message, $link]
        );
    }
}

/** Count of applications still waiting for a decision (for the sidebar badge). */
function getPendingApplicationCount()
{
    $row = getRecord("SELECT COUNT(*) AS cnt FROM online_applications WHERE status IN ('Pending','Under Review')");
    return intval($row['cnt'] ?? 0);
}

/** Documents attached to an application. */
function getApplicationDocuments($application_id)
{
    return getRecords("SELECT * FROM application_documents WHERE application_id = ? ORDER BY document_id", [$application_id]);
}

// ============================================================
// SECTION ASSIGNMENT (same rules as walk-in: A/B homogeneous, C+ heterogeneous)
// ============================================================
if (!defined('ONLINE_HOMOGENEOUS_SLOTS')) {
    define('ONLINE_HOMOGENEOUS_SLOTS', 2);
    define('ONLINE_HOMOGENEOUS_THRESHOLD', 90);
}

if (!function_exists('onlineSectionLetter')) {
    function onlineSectionLetter($section_name)
    {
        $last = strtoupper(substr(rtrim(trim($section_name)), -1));
        return preg_match('/^[A-Z]$/', $last) ? $last : null;
    }
}

if (!function_exists('onlineSectionOccupancy')) {
    function onlineSectionOccupancy($section_id, $school_year_id)
    {
        $section = getRecord("SELECT current_enrollment FROM sections WHERE section_id = ?", [$section_id]);
        $pending = getRecord(
            "SELECT COUNT(*) AS cnt FROM enrollments WHERE section_id = ? AND school_year_id = ? AND enrollment_status = 'Pending'",
            [$section_id, $school_year_id]
        );
        return intval($section['current_enrollment'] ?? 0) + intval($pending['cnt'] ?? 0);
    }
}

if (!function_exists('onlineCreateNextSection')) {
    function onlineCreateNextSection($grade_level, $strand, $is_shs, $existing, $school_year_id)
    {
        $used = [];
        foreach ($existing as $s) {
            $l = onlineSectionLetter($s['section_name']);
            if ($l) $used[] = $l;
        }
        $next = null;
        for ($i = 0; $i < 26; $i++) {
            $c = chr(65 + $i);
            if (!in_array($c, $used, true)) { $next = $c; break; }
        }
        if ($next === null) return null;

        $grade_num = preg_replace('/[^0-9]/', '', $grade_level) ?: $grade_level;
        $section_name = ($is_shs && !empty($strand))
            ? $grade_num . '-' . $strand . ' ' . $next
            : $grade_num . '-' . $next;
        $capacity = $is_shs ? 40 : 45;

        $sy = getRecord("SELECT sy_name FROM school_years WHERE sy_id = ?", [$school_year_id]);
        $academic_year = $sy['sy_name'] ?? (date('Y') . '-' . (date('Y') + 1));

        $dupe = getRecord(
            "SELECT section_id, section_name, capacity, current_enrollment FROM sections WHERE section_name = ? AND academic_year = ? LIMIT 1",
            [$section_name, $academic_year]
        );
        if ($dupe) return $dupe;

        $section_id = insertRecord(
            "INSERT INTO sections (section_name, grade_level, strand, is_senior_high, academic_year, capacity, current_enrollment, is_active)
             VALUES (?, ?, ?, ?, ?, ?, 0, 1)",
            [$section_name, $grade_level, $is_shs ? $strand : null, $is_shs ? 1 : 0, $academic_year, $capacity]
        );
        if (!$section_id) return null;

        return ['section_id' => $section_id, 'section_name' => $section_name, 'capacity' => $capacity, 'current_enrollment' => 0];
    }
}

if (!function_exists('assignSectionForApplication')) {
    function assignSectionForApplication($grade_level, $average_grade, $strand, $school_year_id)
    {
        $is_shs = isSeniorHigh($grade_level);

        $sections = getRecords(
            "SELECT section_id, section_name, grade_level, strand, capacity, current_enrollment
             FROM sections WHERE is_active = 1 AND grade_level = ? ORDER BY section_name",
            [$grade_level]
        );

        if ($is_shs && !empty($strand)) {
            $sections = array_values(array_filter($sections, fn($s) => $s['strand'] === $strand));
        }

        usort($sections, fn($a, $b) => strcmp(onlineSectionLetter($a['section_name']) ?? 'Z', onlineSectionLetter($b['section_name']) ?? 'Z'));

        $homogeneous = array_slice($sections, 0, ONLINE_HOMOGENEOUS_SLOTS);
        $heterogeneous = array_slice($sections, ONLINE_HOMOGENEOUS_SLOTS);

        if ($average_grade >= ONLINE_HOMOGENEOUS_THRESHOLD) {
            foreach ($homogeneous as $s) {
                if (onlineSectionOccupancy($s['section_id'], $school_year_id) < intval($s['capacity'])) return $s;
            }
        }
        foreach ($heterogeneous as $s) {
            if (onlineSectionOccupancy($s['section_id'], $school_year_id) < intval($s['capacity'])) return $s;
        }

        return onlineCreateNextSection($grade_level, $strand, $is_shs, $sections, $school_year_id);
    }
}
