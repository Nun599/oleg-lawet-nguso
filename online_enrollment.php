<?php
// online_enrollment.php
// PUBLIC ONLINE STUDENT ENROLLMENT FORM (no login required).
// Different from walk-in enrollment (modules/enrollment/new.php):
//  - filled out by the student/parent themselves
//  - requires uploading the documents for their grade level
//  - creates an APPLICATION only; the registrar/admin reviews and approves it

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/enrollment_helpers_online.php';

$errors = [];
$success_ref = null;
$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");
$grade_levels = getOnlineGradeLevels();
$old = $_POST;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        $grade_level = sanitize($_POST['grade_level'] ?? '');
        $strand = sanitize($_POST['strand'] ?? '');
        $application_type = sanitize($_POST['application_type'] ?? 'New Student');

        $lrn = sanitize($_POST['lrn'] ?? '');
        $first_name = sanitize($_POST['first_name'] ?? '');
        $last_name = sanitize($_POST['last_name'] ?? '');
        $middle_name = sanitize($_POST['middle_name'] ?? '');
        $suffix = sanitize($_POST['suffix'] ?? '');
        $birth_date = sanitize($_POST['birth_date'] ?? '');
        $birth_place = sanitize($_POST['birth_place'] ?? '');
        $gender = sanitize($_POST['gender'] ?? '');
        $religion = sanitize($_POST['religion'] ?? '');
        $nationality = sanitize($_POST['nationality'] ?? 'Filipino');
        $contact_number = sanitize($_POST['contact_number'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $address = sanitize($_POST['address'] ?? '');

        $father_name = sanitize($_POST['father_name'] ?? '');
        $mother_name = sanitize($_POST['mother_name'] ?? '');
        $guardian_name = sanitize($_POST['guardian_name'] ?? '');
        $guardian_relationship = sanitize($_POST['guardian_relationship'] ?? '');
        $guardian_contact = sanitize($_POST['guardian_contact'] ?? '');

        $last_school_name = sanitize($_POST['last_school_name'] ?? '');
        $last_school_address = sanitize($_POST['last_school_address'] ?? '');
        $last_school_year = sanitize($_POST['last_school_year'] ?? '');
        $last_grade_completed = sanitize($_POST['last_grade_completed'] ?? '');

        $english_grade = floatval($_POST['english_grade'] ?? 0);
        $math_grade = floatval($_POST['math_grade'] ?? 0);
        $science_grade = floatval($_POST['science_grade'] ?? 0);
        $filipino_grade = floatval($_POST['filipino_grade'] ?? 0);
        $ap_grade = floatval($_POST['ap_grade'] ?? 0);
        $tle_grade = floatval($_POST['tle_grade'] ?? 0);
        $mapeh_grade = floatval($_POST['mapeh_grade'] ?? 0);
        $average_grade = round(($english_grade + $math_grade + $science_grade + $filipino_grade + $ap_grade + $tle_grade + $mapeh_grade) / 7, 2);

        // --- validation ---
        if (!in_array($grade_level, $grade_levels, true)) $errors[] = 'Please select the grade level you are applying for.';
        if (isSeniorHigh($grade_level) && !in_array($strand, ['GAS', 'HUMSS'], true)) $errors[] = 'Strand (GAS or HUMSS) is required for Grade 11 and Grade 12.';
        if (!isSeniorHigh($grade_level)) $strand = '';
        if ($first_name === '') $errors[] = 'First name is required.';
        if ($last_name === '') $errors[] = 'Last name is required.';
        if ($birth_date === '') $errors[] = 'Date of birth is required.';
        if (!in_array($gender, ['Male', 'Female'], true)) $errors[] = 'Please select your sex.';
        if ($contact_number === '') $errors[] = 'Contact number is required.';
        if ($email === '' || !validateEmail($email)) $errors[] = 'A valid email address is required — this is where we send your enrollment result.';
        if ($address === '') $errors[] = 'Complete address is required.';
        if ($guardian_name === '') $errors[] = 'Parent/Guardian name is required.';
        if ($guardian_contact === '') $errors[] = 'Parent/Guardian contact number is required.';
        if ($lrn !== '' && !preg_match('/^\d{12}$/', $lrn)) $errors[] = 'LRN must be exactly 12 digits.';
        if (empty($_POST['certify'])) $errors[] = 'You must certify that the information given is true and correct.';

        if ($lrn !== '') {
            $dupe_student = getRecord("SELECT student_id FROM students WHERE lrn = ?", [$lrn]);
            if ($dupe_student) $errors[] = 'This LRN is already registered. Please contact the registrar instead.';
            $dupe_app = getRecord("SELECT reference_no FROM online_applications WHERE lrn = ? AND status IN ('Pending','Under Review')", [$lrn]);
            if ($dupe_app) $errors[] = 'You already have a pending application (Ref. ' . $dupe_app['reference_no'] . ').';
        }

        // --- documents ---
        $required_docs = empty($errors) ? getRequiredDocuments($grade_level) : [];
        $uploads = [];
        foreach ($required_docs as $doc) {
            $field = 'doc_' . $doc['key'];
            $file = $_FILES[$field] ?? null;
            $has_file = $file && isset($file['error']) && $file['error'] !== UPLOAD_ERR_NO_FILE;

            if (!$has_file) {
                if ($doc['required']) $errors[] = $doc['label'] . ' is required for ' . $grade_level . '.';
                continue;
            }
            $uploads[] = ['doc' => $doc, 'file' => $file];
        }

        if (empty($errors)) {
            $reference_no = generateApplicationReference();

            $saved = [];
            foreach ($uploads as $u) {
                $res = saveApplicationFile($u['file'], $reference_no, $u['doc']['key']);
                if (!$res['success']) {
                    $errors[] = $u['doc']['label'] . ': ' . $res['message'];
                } else {
                    $saved[] = ['doc' => $u['doc'], 'res' => $res];
                }
            }

            if (empty($errors)) {
                $application_id = insertRecord(
                    "INSERT INTO online_applications
                     (reference_no, application_type, grade_level, strand, school_year_id,
                      lrn, first_name, last_name, middle_name, suffix, birth_date, birth_place, gender,
                      religion, nationality, contact_number, email, address,
                      father_name, mother_name, guardian_name, guardian_relationship, guardian_contact,
                      last_school_name, last_school_address, last_school_year, last_grade_completed,
                      english_grade, math_grade, science_grade, filipino_grade, ap_grade, tle_grade, mapeh_grade, average_grade,
                      status, submitted_ip)
                     VALUES (?,?,?,?,?, ?,?,?,?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?, ?,?,?,?, ?,?,?,?,?,?,?,?, 'Pending', ?)",
                    [
                        $reference_no, $application_type, $grade_level, ($strand ?: null), ($active_sy['sy_id'] ?? null),
                        ($lrn ?: null), $first_name, $last_name, $middle_name, $suffix, $birth_date, $birth_place, $gender,
                        $religion, $nationality, $contact_number, $email, $address,
                        $father_name, $mother_name, $guardian_name, $guardian_relationship, $guardian_contact,
                        $last_school_name, $last_school_address, $last_school_year, $last_grade_completed,
                        $english_grade, $math_grade, $science_grade, $filipino_grade, $ap_grade, $tle_grade, $mapeh_grade, $average_grade,
                        $_SERVER['REMOTE_ADDR'] ?? null,
                    ]
                );

                if ($application_id) {
                    foreach ($saved as $s) {
                        executeQuery(
                            "INSERT INTO application_documents (application_id, doc_key, doc_label, file_name, file_path, file_type, file_size)
                             VALUES (?,?,?,?,?,?,?)",
                            [$application_id, $s['doc']['key'], $s['doc']['label'], $s['res']['name'], $s['res']['path'], $s['res']['type'], $s['res']['size']]
                        );
                    }

                    notifyStaffNewApplication([
                        'application_id' => $application_id,
                        'reference_no' => $reference_no,
                        'first_name' => $first_name,
                        'last_name' => $last_name,
                        'grade_level' => $grade_level,
                        'strand' => $strand,
                    ]);

                    logActivity(null, 'online_enrollment', 'Online application submitted', "Ref: $reference_no — $last_name, $first_name ($grade_level)");

                    $success_ref = $reference_no;
                    $old = [];
                } else {
                    $errors[] = 'We could not save your application. Please try again.';
                }
            }
        }
    }
}

$csrf_token = generateCSRFToken();
$school_name = getSchoolName();
$selected_grade = $old['grade_level'] ?? '';
function ov($k, $old, $d = '') { return htmlspecialchars($old[$k] ?? $d, ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Enrollment — <?php echo htmlspecialchars($school_name); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #eef2f7; font-family: 'Segoe UI', Tahoma, sans-serif; }
        .oe-hero { background: linear-gradient(135deg, #0d47a1, #1565c0 55%, #1e88e5); color: #fff; padding: 34px 0 90px; }
        .oe-wrap { max-width: 960px; margin: -70px auto 60px; padding: 0 15px; }
        .oe-card { background: #fff; border-radius: 16px; box-shadow: 0 10px 40px rgba(13, 71, 161, .12); padding: 26px 28px; margin-bottom: 22px; }
        .oe-step { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; padding-bottom: 12px; border-bottom: 2px solid #f1f4f9; }
        .oe-step .num { width: 34px; height: 34px; border-radius: 50%; background: #1565c0; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; }
        .oe-step h5 { margin: 0; font-weight: 700; color: #0d47a1; }
        .oe-step small { color: #6b7a90; }
        .form-label { font-weight: 600; font-size: 13px; color: #37475c; }
        .req::after { content: ' *'; color: #d32f2f; }
        .doc-item { border: 1px dashed #c6d3e3; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; background: #fafcff; }
        .doc-item.required { border-color: #90b6e8; background: #f4f8ff; }
        .doc-item h6 { margin: 0 0 2px; font-weight: 700; font-size: 14px; color: #123a6b; }
        .doc-item small { color: #6b7a90; }
        .badge-req { background: #d32f2f; }
        .badge-opt { background: #78909c; }
        .grade-pick { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; }
        .grade-pick label { margin: 0; }
        .grade-pick input { display: none; }
        .grade-pick span { display: block; text-align: center; padding: 14px 8px; border: 2px solid #dbe4f0; border-radius: 12px; cursor: pointer; font-weight: 600; color: #37475c; transition: .2s; }
        .grade-pick input:checked + span { border-color: #1565c0; background: #1565c0; color: #fff; box-shadow: 0 8px 20px rgba(21, 101, 192, .25); }
        .success-box { text-align: center; padding: 40px 20px; }
        .success-box .ref { font-size: 30px; font-weight: 800; letter-spacing: 2px; color: #0d47a1; }
    </style>
</head>

<body>
    <div class="oe-hero">
        <div class="container text-center">
            <img src="<?php echo BASE_URL; ?>static/images/logo.png" alt="Logo" style="width:60px;height:60px" onerror="this.style.display='none'">
            <h2 class="mt-2 mb-1 fw-bold"><?php echo htmlspecialchars($school_name); ?></h2>
            <p class="mb-0">Online Student Enrollment<?php echo $active_sy ? ' &mdash; S.Y. ' . htmlspecialchars($active_sy['sy_name']) : ''; ?></p>
        </div>
    </div>

    <div class="oe-wrap">
        <?php if ($success_ref): ?>
            <div class="oe-card success-box">
                <i class="fas fa-circle-check text-success" style="font-size:64px"></i>
                <h3 class="mt-3 fw-bold">Application Submitted!</h3>
                <p class="text-muted mb-3">Your application was sent to the registrar for review. Save your reference number:</p>
                <div class="ref"><?php echo htmlspecialchars($success_ref); ?></div>
                <p class="text-muted mt-3">You will receive an email once your enrollment is approved or if a document needs to be re-submitted.</p>
                <a href="enrollment_status.php?ref=<?php echo urlencode($success_ref); ?>" class="btn btn-primary mt-2"><i class="fas fa-magnifying-glass me-2"></i>Track my application</a>
                <a href="online_enrollment.php" class="btn btn-outline-secondary mt-2">Submit another</a>
            </div>
        <?php else: ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <strong><i class="fas fa-triangle-exclamation me-2"></i>Please fix the following:</strong>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="oe-card d-flex flex-wrap justify-content-between align-items-center">
                <div>
                    <h5 class="fw-bold mb-1">Enrolling online?</h5>
                    <small class="text-muted">Fill out the form, upload your requirements, and wait for the registrar's approval by email.</small>
                </div>
                <div class="d-flex gap-2 mt-2 mt-md-0">
                    <a href="enrollment_status.php" class="btn btn-outline-primary btn-sm"><i class="fas fa-magnifying-glass me-1"></i>Track application</a>
                    <a href="student_login.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-right-to-bracket me-1"></i>Student portal</a>
                </div>
            </div>

            <form method="POST" enctype="multipart/form-data" id="oeForm" novalidate>
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

                <!-- STEP 1 -->
                <div class="oe-card">
                    <div class="oe-step"><div class="num">1</div><div><h5>Grade Level to Enroll</h5><small>Requirements change depending on your grade level.</small></div></div>
                    <div class="grade-pick mb-3">
                        <?php foreach ($grade_levels as $g): ?>
                            <label>
                                <input type="radio" name="grade_level" value="<?php echo $g; ?>" <?php echo $selected_grade === $g ? 'checked' : ''; ?> onchange="onGradeChange()">
                                <span><?php echo $g; ?><br><small style="font-weight:500;opacity:.75"><?php echo isSeniorHigh($g) ? 'Senior High' : 'Junior High'; ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6" id="strandWrap" style="display:none">
                            <label class="form-label req">Strand</label>
                            <select name="strand" class="form-select" id="strandSelect">
                                <option value="">-- Select strand --</option>
                                <option value="GAS" <?php echo ($old['strand'] ?? '') === 'GAS' ? 'selected' : ''; ?>>GAS — General Academic Strand</option>
                                <option value="HUMSS" <?php echo ($old['strand'] ?? '') === 'HUMSS' ? 'selected' : ''; ?>>HUMSS — Humanities and Social Sciences</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Applicant Type</label>
                            <select name="application_type" class="form-select">
                                <?php foreach (['New Student', 'Transferee', 'Returning', 'Continuing'] as $t): ?>
                                    <option value="<?php echo $t; ?>" <?php echo ($old['application_type'] ?? '') === $t ? 'selected' : ''; ?>><?php echo $t; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- STEP 2 -->
                <div class="oe-card">
                    <div class="oe-step"><div class="num">2</div><div><h5>Learner Information</h5><small>Write your name exactly as it appears on your PSA birth certificate.</small></div></div>
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label req">Last Name</label><input type="text" name="last_name" class="form-control" value="<?php echo ov('last_name', $old); ?>" required></div>
                        <div class="col-md-4"><label class="form-label req">First Name</label><input type="text" name="first_name" class="form-control" value="<?php echo ov('first_name', $old); ?>" required></div>
                        <div class="col-md-3"><label class="form-label">Middle Name</label><input type="text" name="middle_name" class="form-control" value="<?php echo ov('middle_name', $old); ?>"></div>
                        <div class="col-md-1"><label class="form-label">Suffix</label><input type="text" name="suffix" class="form-control" placeholder="Jr." value="<?php echo ov('suffix', $old); ?>"></div>

                        <div class="col-md-4"><label class="form-label">LRN (12 digits)</label><input type="text" name="lrn" class="form-control" maxlength="12" placeholder="Leave blank if none yet" value="<?php echo ov('lrn', $old); ?>"></div>
                        <div class="col-md-3"><label class="form-label req">Date of Birth</label><input type="date" name="birth_date" class="form-control" value="<?php echo ov('birth_date', $old); ?>" required></div>
                        <div class="col-md-5"><label class="form-label">Place of Birth</label><input type="text" name="birth_place" class="form-control" value="<?php echo ov('birth_place', $old); ?>"></div>

                        <div class="col-md-3"><label class="form-label req">Sex</label>
                            <select name="gender" class="form-select" required>
                                <option value="">-- Select --</option>
                                <option value="Male" <?php echo ($old['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo ($old['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>
                        <div class="col-md-3"><label class="form-label">Religion</label><input type="text" name="religion" class="form-control" value="<?php echo ov('religion', $old); ?>"></div>
                        <div class="col-md-3"><label class="form-label">Nationality</label><input type="text" name="nationality" class="form-control" value="<?php echo ov('nationality', $old, 'Filipino'); ?>"></div>
                        <div class="col-md-3"><label class="form-label req">Mobile Number</label><input type="text" name="contact_number" class="form-control" placeholder="09XXXXXXXXX" value="<?php echo ov('contact_number', $old); ?>" required></div>

                        <div class="col-md-6"><label class="form-label req">Email Address</label><input type="email" name="email" class="form-control" value="<?php echo ov('email', $old); ?>" required></div>
                        <div class="col-md-6"><label class="form-label req">Complete Address</label><input type="text" name="address" class="form-control" placeholder="House No., Street, Barangay, City/Municipality, Province" value="<?php echo ov('address', $old); ?>" required></div>
                    </div>
                </div>

                <!-- STEP 3 -->
                <div class="oe-card">
                    <div class="oe-step"><div class="num">3</div><div><h5>Parent / Guardian</h5><small>Contact person while the learner is enrolled.</small></div></div>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Father's Full Name</label><input type="text" name="father_name" class="form-control" value="<?php echo ov('father_name', $old); ?>"></div>
                        <div class="col-md-6"><label class="form-label">Mother's Maiden Name</label><input type="text" name="mother_name" class="form-control" value="<?php echo ov('mother_name', $old); ?>"></div>
                        <div class="col-md-5"><label class="form-label req">Parent/Guardian Name</label><input type="text" name="guardian_name" class="form-control" value="<?php echo ov('guardian_name', $old); ?>" required></div>
                        <div class="col-md-3"><label class="form-label">Relationship</label><input type="text" name="guardian_relationship" class="form-control" placeholder="Mother / Father / Aunt" value="<?php echo ov('guardian_relationship', $old); ?>"></div>
                        <div class="col-md-4"><label class="form-label req">Guardian Contact No.</label><input type="text" name="guardian_contact" class="form-control" value="<?php echo ov('guardian_contact', $old); ?>" required></div>
                    </div>
                </div>

                <!-- STEP 4 -->
                <div class="oe-card">
                    <div class="oe-step"><div class="num">4</div><div><h5>Previous School &amp; Report Card Grades</h5><small>Your general averages are used for automatic section assignment.</small></div></div>
                    <div class="row g-3 mb-2">
                        <div class="col-md-5"><label class="form-label">Last School Attended</label><input type="text" name="last_school_name" class="form-control" value="<?php echo ov('last_school_name', $old); ?>"></div>
                        <div class="col-md-4"><label class="form-label">School Address</label><input type="text" name="last_school_address" class="form-control" value="<?php echo ov('last_school_address', $old); ?>"></div>
                        <div class="col-md-3"><label class="form-label">School Year Attended</label><input type="text" name="last_school_year" class="form-control" placeholder="2025-2026" value="<?php echo ov('last_school_year', $old); ?>"></div>
                    </div>
                    <div class="row g-3">
                        <?php
                        $grade_fields = ['english_grade' => 'English', 'math_grade' => 'Mathematics', 'science_grade' => 'Science', 'filipino_grade' => 'Filipino', 'ap_grade' => 'Araling Panlipunan', 'tle_grade' => 'TLE', 'mapeh_grade' => 'MAPEH'];
                        foreach ($grade_fields as $f => $label): ?>
                            <div class="col-6 col-md-3">
                                <label class="form-label"><?php echo $label; ?></label>
                                <input type="number" step="0.01" min="0" max="100" name="<?php echo $f; ?>" class="form-control grade-input" value="<?php echo ov($f, $old); ?>" oninput="calcAvg()">
                            </div>
                        <?php endforeach; ?>
                        <div class="col-6 col-md-3">
                            <label class="form-label">General Average</label>
                            <input type="text" id="avgOut" class="form-control fw-bold text-primary" readonly value="0.00">
                        </div>
                    </div>
                </div>

                <!-- STEP 5 -->
                <div class="oe-card">
                    <div class="oe-step"><div class="num">5</div><div><h5>Upload Requirements</h5><small id="docHint">Select a grade level first to see what you need to submit.</small></div></div>

                    <?php foreach ($grade_levels as $g): ?>
                        <div class="doc-group" data-grade="<?php echo $g; ?>" style="display:none">
                            <div class="alert alert-info py-2">
                                <i class="fas fa-circle-info me-1"></i>
                                Requirements for <strong><?php echo $g; ?></strong> <?php echo isSeniorHigh($g) ? '(Senior High School)' : '(Junior High School)'; ?>.
                                Accepted files: JPG, PNG, WEBP or PDF, max 5&nbsp;MB each.
                            </div>
                            <?php foreach (getRequiredDocuments($g) as $doc): ?>
                                <div class="doc-item <?php echo $doc['required'] ? 'required' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <h6><?php echo htmlspecialchars($doc['label']); ?></h6>
                                            <small><?php echo htmlspecialchars($doc['hint']); ?></small>
                                        </div>
                                        <span class="badge <?php echo $doc['required'] ? 'badge-req' : 'badge-opt'; ?>"><?php echo $doc['required'] ? 'Required' : 'Optional'; ?></span>
                                    </div>
                                    <input type="file" class="form-control" name="doc_<?php echo $doc['key']; ?>" accept=".jpg,.jpeg,.png,.webp,.pdf" disabled>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- STEP 6 -->
                <div class="oe-card">
                    <div class="oe-step"><div class="num">6</div><div><h5>Certification</h5><small>Read before submitting.</small></div></div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="certify" value="1" id="certify">
                        <label class="form-check-label" for="certify">
                            I certify that all the information and documents I submitted are true, correct and authentic. I understand that any false statement may cancel my enrollment.
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100"><i class="fas fa-paper-plane me-2"></i>Submit Online Enrollment Application</button>
                    <p class="text-center text-muted mt-3 mb-0"><small>Original copies of your documents must still be presented to the registrar upon reporting to school.</small></p>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        function onGradeChange() {
            const picked = document.querySelector('input[name="grade_level"]:checked');
            const grade = picked ? picked.value : '';
            const shs = grade === 'Grade 11' || grade === 'Grade 12';

            document.getElementById('strandWrap').style.display = shs ? 'block' : 'none';
            const strand = document.getElementById('strandSelect');
            if (strand) strand.required = shs;

            document.querySelectorAll('.doc-group').forEach(g => {
                const match = g.dataset.grade === grade;
                g.style.display = match ? 'block' : 'none';
                g.querySelectorAll('input[type=file]').forEach(i => { i.disabled = !match; });
            });

            document.getElementById('docHint').textContent = grade
                ? 'These are the documents required for ' + grade + '.'
                : 'Select a grade level first to see what you need to submit.';
        }

        function calcAvg() {
            let total = 0, count = 0;
            document.querySelectorAll('.grade-input').forEach(i => {
                const v = parseFloat(i.value);
                if (!isNaN(v) && v > 0) { total += v; count++; }
            });
            document.getElementById('avgOut').value = count ? (total / count).toFixed(2) : '0.00';
        }

        onGradeChange();
        calcAvg();
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
