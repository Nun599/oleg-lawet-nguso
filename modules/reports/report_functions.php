<?php
// modules/reports/report_functions.php
// Shared report-rendering functions. Each function echoes a full,
// standalone HTML document (own <html>/<head>/<body>) for one report.
// Included by generate.php, which is the ONLY page that outputs these —
// generate.php has no header/sidebar/live-dashboard around it, so the
// browser tab that opens shows just the report, nothing else.

// Look up a student by EITHER their internal Student ID or their LRN.
// The "Student" field on the Generate Report form (and the LRN column
// everyone actually sees in the UI, e.g. the At-Risk list) shows the
// LRN — not the internal auto-increment student_id — so most people
// naturally type the LRN in. Matching only on student_id silently
// failed for that case (blank report), so this checks both.
function findStudentByIdentifier($identifier) {
    $identifier = trim((string)$identifier);
    if ($identifier === '') {
        return null;
    }
    return getRecord(
        "SELECT * FROM students WHERE is_active = 1 AND (student_id = ? OR lrn = ?) LIMIT 1",
        [$identifier, $identifier]
    );
}

// Small "Print / Save as PDF" button shared by every report template.
// Wrapped in .no-print so it disappears from the printed/PDF output —
// only the report itself gets printed, not the button.
function reportPrintButton() {
    echo '<div class="no-print" style="text-align:right; margin-bottom:10px;">'
       . '<button class="print-btn" onclick="window.print()">Print / Save as PDF</button>'
       . '</div>';
}

// Function to generate SF1 - School Register
function generateSF1($section_id, $grade_level) {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>SF1 - School Register</title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 12px; }
            .header { text-align: center; margin-bottom: 20px; }
            .header h2 { margin: 0; }
            .header p { margin: 5px 0; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            table th, table td { border: 1px solid #000; padding: 5px; text-align: left; }
            table th { background: #f0f0f0; }
            .print-btn { padding: 8px 16px; background: #198754; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <?php reportPrintButton(); ?>
        <div class="header">
            <h2>DEPARTMENT OF EDUCATION</h2>
            <h3>SCHOOL FORM 1 (SF1) - School Register</h3>
            <p><strong>Imelda Integrated Secondary School</strong></p>
            <p>School Year: <?php echo date('Y') . '-' . (date('Y') + 1); ?></p>
            <?php if ($section_id): ?>
                <?php $section = getRecord("SELECT section_name, grade_level FROM sections WHERE section_id = ?", [$section_id]); ?>
                <p>Section: <?php echo htmlspecialchars($section['section_name'] ?? 'N/A'); ?></p>
                <p>Grade Level: <?php echo htmlspecialchars($section['grade_level'] ?? 'N/A'); ?></p>
            <?php elseif ($grade_level): ?>
                <p>Grade Level: <?php echo htmlspecialchars($grade_level); ?></p>
            <?php endif; ?>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>LRN</th>
                    <th>Student Name</th>
                    <th>Birth Date</th>
                    <th>Gender</th>
                    <th>Guardian</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sql = "SELECT s.*, e.enrollment_status 
                        FROM students s 
                        JOIN enrollments e ON s.student_id = e.student_id 
                        WHERE s.is_active = 1 AND e.enrollment_status = 'Approved'";
                $params = [];
                
                if ($section_id) {
                    $sql .= " AND e.section_id = ?";
                    $params[] = $section_id;
                }
                if ($grade_level) {
                    $sql .= " AND s.grade_level = ?";
                    $params[] = $grade_level;
                }
                
                $sql .= " ORDER BY s.last_name, s.first_name";
                $students = getRecords($sql, $params);
                
                $counter = 1;
                foreach ($students as $student):
                ?>
                <tr>
                    <td><?php echo $counter++; ?></td>
                    <td><?php echo htmlspecialchars($student['lrn']); ?></td>
                    <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                    <td><?php echo date('Y-m-d', strtotime($student['birth_date'])); ?></td>
                    <td><?php echo $student['gender']; ?></td>
                    <td><?php echo htmlspecialchars($student['guardian_name'] ?? ''); ?></td>
                    <td><?php echo $student['enrollment_status']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="7"><strong>Total: <?php echo count($students); ?> students</strong></td>
                </tr>
            </tfoot>
        </table>
    </body>
    </html>
    <?php
}

// Function to generate SF5 - Report on Promotion and Learning Progress
function generateSF5($section_id) {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>SF5 - Report on Promotion</title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 12px; }
            .header { text-align: center; margin-bottom: 20px; }
            .header h2 { margin: 0; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            table th, table td { border: 1px solid #000; padding: 5px; text-align: center; }
            table th { background: #f0f0f0; }
            .print-btn { padding: 8px 16px; background: #198754; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <?php reportPrintButton(); ?>
        <div class="header">
            <h2>DEPARTMENT OF EDUCATION</h2>
            <h3>SCHOOL FORM 5 (SF5) - Report on Promotion and Learning Progress</h3>
            <p><strong>Imelda Integrated Secondary School</strong></p>
            <p>School Year: <?php echo date('Y') . '-' . (date('Y') + 1); ?></p>
            <?php if ($section_id): ?>
                <?php $section = getRecord("SELECT section_name, grade_level FROM sections WHERE section_id = ?", [$section_id]); ?>
                <p>Section: <?php echo htmlspecialchars($section['section_name'] ?? 'N/A'); ?></p>
                <p>Grade Level: <?php echo htmlspecialchars($section['grade_level'] ?? 'N/A'); ?></p>
            <?php endif; ?>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>LRN</th>
                    <th>Student Name</th>
                    <th>Average</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sql = "SELECT s.student_id, s.lrn, s.first_name, s.last_name,
                               AVG(g.final_grade) as average
                        FROM students s 
                        JOIN enrollments e ON s.student_id = e.student_id
                        JOIN grades g ON s.student_id = g.student_id
                        WHERE s.is_active = 1 AND e.enrollment_status = 'Approved'";
                $params = [];
                
                if ($section_id) {
                    $sql .= " AND e.section_id = ?";
                    $params[] = $section_id;
                }
                
                $sql .= " GROUP BY s.student_id ORDER BY s.last_name, s.first_name";
                $students = getRecords($sql, $params);
                
                $counter = 1;
                foreach ($students as $student):
                    $avg = round($student['average'] ?? 0, 2);
                    $status = $avg >= 75 ? 'Promoted' : 'Retained';
                ?>
                <tr>
                    <td><?php echo $counter++; ?></td>
                    <td><?php echo htmlspecialchars($student['lrn']); ?></td>
                    <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                    <td><?php echo number_format($avg, 2); ?></td>
                    <td><?php echo $status; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
}

// Function to generate SF9 - Report Card
function generateSF9($student_id) {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>SF9 - Report Card</title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 12px; }
            .header { text-align: center; margin-bottom: 20px; }
            .header h2 { margin: 0; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            table th, table td { border: 1px solid #000; padding: 5px; text-align: center; }
            table th { background: #f0f0f0; }
            .print-btn { padding: 8px 16px; background: #198754; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <?php
        // Accepts either the internal Student ID or the LRN — the form
        // field and every place in the UI that shows a student actually
        // displays the LRN, so look up both instead of only student_id.
        $student = findStudentByIdentifier($student_id);
        if (!$student) {
            echo '<p style="font-family:Arial,sans-serif;">No active student found for that LRN/Student ID.</p>';
            echo '<p class="no-print"><a href="index.php">&larr; Back to Reports</a></p>';
            echo '</body></html>';
            return;
        }
        // From here on, always use the real numeric primary key pulled
        // from the row we just found — never the raw form input, since
        // that may have been the LRN rather than the internal ID.
        $real_student_id = $student['student_id'];
        ?>
        <?php reportPrintButton(); ?>
        <div class="header">
            <h2>DEPARTMENT OF EDUCATION</h2>
            <h3>SCHOOL FORM 9 (SF9) - Report Card</h3>
            <p><strong>Imelda Integrated Secondary School</strong></p>
            <p>School Year: <?php echo date('Y') . '-' . (date('Y') + 1); ?></p>
        </div>
        
        <div style="margin-bottom: 15px;">
            <p><strong>Student Name:</strong> <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></p>
            <p><strong>LRN:</strong> <?php echo htmlspecialchars($student['lrn']); ?></p>
            <p><strong>Grade Level:</strong> <?php echo htmlspecialchars($student['grade_level']); ?></p>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>Subject</th>
                    <th>1st Quarter</th>
                    <th>2nd Quarter</th>
                    <th>3rd Quarter</th>
                    <th>4th Quarter</th>
                    <th>Final Average</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $grades = getRecords("
                    SELECT sub.subject_name, g.term, g.final_grade 
                    FROM grades g 
                    JOIN subjects sub ON g.subject_code = sub.subject_code 
                    WHERE g.student_id = ? 
                    ORDER BY sub.subject_name",
                    [$real_student_id]
                );
                
                // Group by subject
                $subject_grades = [];
                foreach ($grades as $g) {
                    $subject_grades[$g['subject_name']][$g['term']] = $g['final_grade'];
                }
                
                $subjects = ['1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'];
                foreach ($subject_grades as $subject => $grades_by_term):
                    $averages = [];
                    foreach ($subjects as $term) {
                        $averages[] = $grades_by_term[$term] ?? '';
                    }
                    $final_avg = array_sum(array_filter($averages)) / count(array_filter($averages));
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($subject); ?></td>
                    <?php foreach ($subjects as $term): ?>
                        <td><?php echo isset($grades_by_term[$term]) ? number_format($grades_by_term[$term], 2) : '-'; ?></td>
                    <?php endforeach; ?>
                    <td><?php echo $final_avg ? number_format($final_avg, 2) : '-'; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </body>
    </html>
    <?php
}

// Function to generate Grade Summary
function generateGradeSummary($section_id) {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Grade Summary</title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 12px; }
            .header { text-align: center; margin-bottom: 20px; }
            .header h2 { margin: 0; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            table th, table td { border: 1px solid #000; padding: 5px; text-align: center; }
            table th { background: #f0f0f0; }
            .print-btn { padding: 8px 16px; background: #198754; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <?php reportPrintButton(); ?>
        <div class="header">
            <h2>GRADE SUMMARY</h2>
            <p><strong>Imelda Integrated Secondary School</strong></p>
            <p>School Year: <?php echo date('Y') . '-' . (date('Y') + 1); ?></p>
            <?php if ($section_id): ?>
                <?php $section = getRecord("SELECT section_name, grade_level FROM sections WHERE section_id = ?", [$section_id]); ?>
                <p>Section: <?php echo htmlspecialchars($section['section_name'] ?? 'N/A'); ?></p>
            <?php endif; ?>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th>No.</th>
                    <th>LRN</th>
                    <th>Student Name</th>
                    <th>Average</th>
                    <th>Passing</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sql = "SELECT s.student_id, s.lrn, s.first_name, s.last_name,
                               AVG(g.final_grade) as average
                        FROM students s 
                        JOIN enrollments e ON s.student_id = e.student_id
                        JOIN grades g ON s.student_id = g.student_id
                        WHERE s.is_active = 1 AND e.enrollment_status = 'Approved'";
                $params = [];
                
                if ($section_id) {
                    $sql .= " AND e.section_id = ?";
                    $params[] = $section_id;
                }
                
                $sql .= " GROUP BY s.student_id ORDER BY s.last_name, s.first_name";
                $students = getRecords($sql, $params);
                
                $counter = 1;
                $passing_count = 0;
                foreach ($students as $student):
                    $avg = round($student['average'] ?? 0, 2);
                    $is_passing = $avg >= 75;
                    if ($is_passing) $passing_count++;
                    $remarks = $is_passing ? 'Passed' : 'Failed';
                ?>
                <tr>
                    <td><?php echo $counter++; ?></td>
                    <td><?php echo htmlspecialchars($student['lrn']); ?></td>
                    <td><?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></td>
                    <td><?php echo number_format($avg, 2); ?></td>
                    <td><?php echo $is_passing ? 'Yes' : 'No'; ?></td>
                    <td><?php echo $remarks; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3"><strong>Total: <?php echo count($students); ?> students</strong></td>
                    <td colspan="3"><strong>Passing: <?php echo $passing_count; ?> (<?php echo count($students) > 0 ? round(($passing_count / count($students)) * 100, 2) : 0; ?>%)</strong></td>
                </tr>
            </tfoot>
        </table>
    </body>
    </html>
    <?php
}

// Function to generate Report Card
function generateReportCard($student_id) {
    generateSF9($student_id);
}

// Function to generate a focused, single-student report for an at-risk
// or failing student. Unlike SF5 (which lists a whole section), this
// shows ONLY the one student: their grades, their status, a set of
// recommended actions to get back on track, and a direct link to their
// account in the system.
function generateAtRiskStudentReport($student_id) {
    // Accepts either the internal Student ID or the LRN (see
    // findStudentByIdentifier for why — same fix as SF9/Report Card).
    $student = findStudentByIdentifier($student_id);
    if (!$student) {
        echo '<!DOCTYPE html><html><head><title>Student Not Found</title></head><body>';
        echo '<p style="font-family:Arial,sans-serif;">No active student found for that ID/LRN.</p>';
        echo '</body></html>';
        return;
    }
    // Always use the real numeric primary key from here on, never the
    // raw form input (which may have been the LRN).
    $real_student_id = $student['student_id'];

    $active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");
    $school_year_id = $active_sy['sy_id'] ?? 0;

    $pass_mark_row = getRecord("SELECT setting_value FROM system_settings WHERE setting_key = 'grading_pass_mark'");
    $pass_mark = floatval($pass_mark_row['setting_value'] ?? 75);
    $at_risk_low = $pass_mark - 5;

    $enrollment = getRecord("
        SELECT sec.section_name, sec.grade_level
        FROM enrollments e
        LEFT JOIN sections sec ON sec.section_id = e.section_id
        WHERE e.student_id = ? AND e.school_year_id = ? AND e.enrollment_status = 'Approved'
        LIMIT 1
    ", [$real_student_id, $school_year_id]);

    // Per-subject average (across whatever terms have been recorded so far)
    $subject_grades = getRecords("
        SELECT sub.subject_name, AVG(g.final_grade) AS subject_average
        FROM grades g
        JOIN subjects sub ON g.subject_code = sub.subject_code
        WHERE g.student_id = ?
        GROUP BY sub.subject_code, sub.subject_name
        ORDER BY sub.subject_name
    ", [$real_student_id]);

    $overall_average = 0;
    $weak_subjects = [];
    if ($subject_grades) {
        $sum = 0;
        foreach ($subject_grades as &$sg) {
            $sg['subject_average'] = round(floatval($sg['subject_average']), 2);
            $sum += $sg['subject_average'];
            if ($sg['subject_average'] < $pass_mark) {
                $weak_subjects[] = $sg['subject_name'];
            }
        }
        unset($sg);
        $overall_average = round($sum / count($subject_grades), 2);
    }

    if ($overall_average < $at_risk_low) {
        $status = 'Failing';
        $status_color = '#dc3545';
    } elseif ($overall_average < $pass_mark) {
        $status = 'At Risk';
        $status_color = '#e6a700';
    } else {
        $status = 'Passing';
        $status_color = '#198754';
    }

    // Recommended actions — a mix of general support steps and one
    // per weak subject, so the plan is specific to what's actually failing.
    $recommendations = [
        'Schedule a conference with the class adviser to review progress and set weekly check-ins.',
        'Refer to the guidance office for study-habits and time-management support.',
        'Coordinate with parent/guardian so progress can be monitored at home as well.',
    ];
    foreach ($weak_subjects as $subj) {
        $recommendations[] = 'Attend remedial or tutorial sessions for ' . htmlspecialchars($subj) . ' and complete any missing requirements.';
    }
    if (empty($weak_subjects) && $status !== 'Passing') {
        $recommendations[] = 'Review overall study load — the average is close to the passing mark across subjects, so a general study-skills check-in is recommended.';
    }
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Student Progress Report - <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></title>
        <style>
            body { font-family: Arial, sans-serif; font-size: 13px; color: #212529; margin: 24px; }
            .header { text-align: center; margin-bottom: 20px; }
            .header h2 { margin: 0; }
            .header h3 { margin: 4px 0; }
            .info-box { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 6px; padding: 12px 16px; margin-bottom: 18px; }
            .info-box p { margin: 4px 0; }
            .status-badge { display: inline-block; padding: 4px 12px; border-radius: 12px; color: #fff; font-weight: bold; background: <?php echo $status_color; ?>; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; margin-bottom: 20px; }
            table th, table td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
            table th { background: #f0f0f0; }
            .section-title { color: #0d6efd; margin-top: 24px; margin-bottom: 8px; }
            ul.recommendations { padding-left: 20px; }
            ul.recommendations li { margin-bottom: 6px; }
            .account-link { display: inline-block; margin-top: 20px; padding: 10px 18px; background: #0d6efd; color: #fff; text-decoration: none; border-radius: 6px; font-weight: bold; }
            .account-link:hover { background: #0b5ed7; }
            .print-btn { padding: 8px 16px; background: #198754; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print" style="text-align:right; margin-bottom:10px;">
            <button class="print-btn" onclick="window.print()">Print / Save as PDF</button>
        </div>

        <div class="header">
            <h2>Imelda Integrated Secondary School</h2>
            <h3>Student Progress &amp; Intervention Report</h3>
            <p>School Year: <?php echo date('Y') . '-' . (date('Y') + 1); ?></p>
        </div>

        <div class="info-box">
            <p><strong>Student Name:</strong> <?php echo htmlspecialchars($student['last_name'] . ', ' . $student['first_name']); ?></p>
            <p><strong>LRN:</strong> <?php echo htmlspecialchars($student['lrn']); ?></p>
            <p><strong>Grade Level:</strong> <?php echo htmlspecialchars($enrollment['grade_level'] ?? $student['grade_level'] ?? 'N/A'); ?></p>
            <p><strong>Section:</strong> <?php echo htmlspecialchars($enrollment['section_name'] ?? 'Unassigned'); ?></p>
            <p><strong>Overall Average:</strong> <?php echo number_format($overall_average, 2); ?>
                &nbsp; <span class="status-badge"><?php echo $status; ?></span>
            </p>
        </div>

        <h4 class="section-title">Grades by Subject</h4>
        <table>
            <thead>
                <tr>
                    <th>Subject</th>
                    <th>Average</th>
                    <th>Standing</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subject_grades)): ?>
                <tr><td colspan="3">No grades recorded yet.</td></tr>
                <?php else: foreach ($subject_grades as $sg): ?>
                <tr>
                    <td><?php echo htmlspecialchars($sg['subject_name']); ?></td>
                    <td><?php echo number_format($sg['subject_average'], 2); ?></td>
                    <td><?php echo $sg['subject_average'] < $pass_mark ? 'Needs Improvement' : 'Passing'; ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>

        <h4 class="section-title">Recommended Actions</h4>
        <?php if ($status === 'Passing'): ?>
            <p>This student is currently passing all subjects. No intervention needed at this time.</p>
        <?php else: ?>
            <ul class="recommendations">
                <?php foreach ($recommendations as $r): ?>
                <li><?php echo $r; ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <div class="no-print">
            <a class="account-link" href="../students/view.php?id=<?php echo (int)$real_student_id; ?>">
                View Student Account &rarr;
            </a>
        </div>
    </body>
    </html>
    <?php
}