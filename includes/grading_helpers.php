<?php
// includes/grading_helpers.php
// DepEd K-12 grading computation helpers

// ============================================================
// SUBJECT TYPE WEIGHTS
// ============================================================

/**
 * Get the Written Work / Performance Task / Quarterly Assessment
 * weight breakdown for a given subject type, per DepEd Order 8, s. 2015.
 * @param string $subject_type
 * @return array ['ww' => float, 'pt' => float, 'qa' => float]
 */
function getSubjectWeights($subject_type) {
    $weights = [
        // Languages, AP, Edukasyon sa Pagpapakatao
        'Languages'       => ['ww' => 0.30, 'pt' => 0.50, 'qa' => 0.20],
        'AP'              => ['ww' => 0.30, 'pt' => 0.50, 'qa' => 0.20],
        'EsP'             => ['ww' => 0.30, 'pt' => 0.50, 'qa' => 0.20],

        // Science and Math
        'Science'         => ['ww' => 0.40, 'pt' => 0.40, 'qa' => 0.20],
        'Math'             => ['ww' => 0.40, 'pt' => 0.40, 'qa' => 0.20],

        // MAPEH and TLE
        'MAPEH'           => ['ww' => 0.20, 'pt' => 0.60, 'qa' => 0.20],
        'TLE'             => ['ww' => 0.20, 'pt' => 0.60, 'qa' => 0.20],

        // SHS Core Subjects
        'SHS Core'        => ['ww' => 0.25, 'pt' => 0.50, 'qa' => 0.25],

        // SHS Academic Track subjects
        'Academic Track'  => ['ww' => 0.25, 'pt' => 0.45, 'qa' => 0.30],
    ];

    return $weights[$subject_type] ?? $weights['Languages']; // safe default
}

/**
 * List of valid subject types, for dropdowns/validation.
 * @return array
 */
function getSubjectTypes() {
    return ['Languages', 'AP', 'EsP', 'Science', 'Math', 'MAPEH', 'TLE', 'SHS Core', 'Academic Track'];
}

// ============================================================
// TRANSMUTATION TABLE
// ============================================================

/**
 * Official DepEd transmutation table (Initial Grade -> Transmuted Grade).
 * @param float $initial_grade Raw computed grade, 0-100
 * @return int Transmuted grade, 60-100
 */
function transmuteGrade($initial_grade) {
    $transmutation = [
        0 => 60, 1 => 60, 2 => 60, 3 => 60, 4 => 60, 5 => 60,
        6 => 61, 7 => 61, 8 => 61, 9 => 62, 10 => 62,
        11 => 63, 12 => 63, 13 => 64, 14 => 64, 15 => 65,
        16 => 65, 17 => 66, 18 => 66, 19 => 67, 20 => 67,
        21 => 68, 22 => 68, 23 => 69, 24 => 69, 25 => 70,
        26 => 70, 27 => 71, 28 => 71, 29 => 72, 30 => 72,
        31 => 73, 32 => 73, 33 => 74, 34 => 74, 35 => 75,
        36 => 75, 37 => 76, 38 => 76, 39 => 77, 40 => 77,
        41 => 78, 42 => 78, 43 => 79, 44 => 79, 45 => 80,
        46 => 80, 47 => 81, 48 => 81, 49 => 82, 50 => 82,
        51 => 83, 52 => 83, 53 => 84, 54 => 84, 55 => 85,
        56 => 85, 57 => 86, 58 => 86, 59 => 87, 60 => 87,
        61 => 88, 62 => 88, 63 => 89, 64 => 89, 65 => 90,
        66 => 90, 67 => 91, 68 => 91, 69 => 92, 70 => 92,
        71 => 93, 72 => 93, 73 => 94, 74 => 94, 75 => 95,
        76 => 95, 77 => 96, 78 => 96, 79 => 97, 80 => 97,
        81 => 98, 82 => 98, 83 => 99, 84 => 99, 85 => 100,
        86 => 100, 87 => 100, 88 => 100, 89 => 100, 90 => 100,
        91 => 100, 92 => 100, 93 => 100, 94 => 100, 95 => 100,
        96 => 100, 97 => 100, 98 => 100, 99 => 100, 100 => 100
    ];

    $rounded = (int)round($initial_grade);
    $rounded = max(0, min(100, $rounded));
    return $transmutation[$rounded] ?? (int)round($initial_grade);
}

// ============================================================
// QUARTER GRADE COMPUTATION
// ============================================================

/**
 * Compute a student's quarter grade for one subject.
 * @param string $subject_type One of getSubjectTypes()
 * @param float $written_work Raw score, 0-100
 * @param float $performance_task Raw score, 0-100
 * @param float $quarterly_assessment Raw score, 0-100
 * @return array ['initial_grade' => float, 'transmuted_grade' => int, 'weights' => array]
 */
function computeQuarterGrade($subject_type, $written_work, $performance_task, $quarterly_assessment) {
    // Validate and clamp inputs to 0-100
    $written_work = max(0, min(100, (float)$written_work));
    $performance_task = max(0, min(100, (float)$performance_task));
    $quarterly_assessment = max(0, min(100, (float)$quarterly_assessment));

    $weights = getSubjectWeights($subject_type);

    $initial_grade = ($written_work * $weights['ww'])
                    + ($performance_task * $weights['pt'])
                    + ($quarterly_assessment * $weights['qa']);

    $transmuted_grade = transmuteGrade($initial_grade);

    return [
        'initial_grade' => round($initial_grade, 2),
        'transmuted_grade' => $transmuted_grade,
        'weights' => $weights,
    ];
}

// ============================================================
// ASSESSMENT ITEMS (AUTO-COMPUTATION — "Excel style" gradebook)
// ============================================================

/**
 * Get the assessment items (quizzes, PTs, exams, attendance, etc.)
 * a teacher has set up for a subject/section/term, grouped by category.
 * @return array ['WW' => [...items], 'PT' => [...items], 'QA' => [...items]]
 */
function getAssessmentItems($teacher_id, $subject_code, $section_id, $sy_id, $term) {
    $rows = getRecords("
        SELECT * FROM assessment_items
        WHERE teacher_id = ? AND subject_code = ? AND section_id = ?
        AND school_year_id = ? AND term = ? AND is_active = 1
        ORDER BY category, item_order, item_id
    ", [$teacher_id, $subject_code, $section_id, $sy_id, $term]);

    $grouped = ['WW' => [], 'PT' => [], 'QA' => []];
    foreach ($rows as $row) {
        $grouped[$row['category']][] = $row;
    }
    return $grouped;
}

/**
 * Get raw scores for a set of items, indexed by [item_id][student_id] => raw_score.
 * @param array $item_ids
 * @return array
 */
function getAssessmentScoresMap($item_ids) {
    $map = [];
    if (empty($item_ids)) return $map;

    $placeholders = implode(',', array_fill(0, count($item_ids), '?'));
    $rows = getRecords("SELECT * FROM assessment_scores WHERE item_id IN ($placeholders)", $item_ids);

    foreach ($rows as $row) {
        $map[$row['item_id']][$row['student_id']] = $row['raw_score'];
    }
    return $map;
}

/**
 * Compute a category's % Score from raw item scores, "Excel style":
 *     % Score = (Total Raw Score / Total Highest Possible Score) x 100
 * Items with no score encoded yet are skipped (not counted as zero),
 * so a partially-encoded set of quizzes still gives a fair running %.
 * @param array $items Assessment items for this category (each has 'highest_score', 'item_id')
 * @param array $scores_map [item_id][student_id] => raw_score, from getAssessmentScoresMap()
 * @param int $student_id
 * @return float|null Percentage 0-100, or null if no items/scores encoded yet
 */
function computeCategoryPercent($items, $scores_map, $student_id) {
    $raw_total = 0;
    $hps_total = 0;

    foreach ($items as $item) {
        $raw = $scores_map[$item['item_id']][$student_id] ?? null;
        if ($raw === null || $raw === '') continue;
        $raw_total += (float)$raw;
        $hps_total += (float)$item['highest_score'];
    }

    if ($hps_total <= 0) return null;
    return round(($raw_total / $hps_total) * 100, 2);
}

// ============================================================
// FINAL RATING (4-QUARTER AVERAGE)
// ============================================================

/**
 * Compute the final rating for a subject from up to 4 quarter grades.
 * Averages only the quarters that have a value, then rounds to nearest whole number.
 * @param array $quarter_grades e.g. [Q1, Q2, Q3, Q4] transmuted grades, nulls allowed
 * @return int|null Final rating, or null if no quarters have grades
 */
function computeFinalRating($quarter_grades) {
    $valid = array_filter($quarter_grades, function ($g) {
        return $g !== null && $g !== '';
    });

    if (empty($valid)) {
        return null;
    }

    $average = array_sum($valid) / count($valid);
    return (int)round($average);
}

// ============================================================
// GRADE DESCRIPTORS
// ============================================================

/**
 * Get the DepEd descriptor for a given grade.
 * @param int $grade
 * @return string
 */
function getGradeDescriptor($grade) {
    if ($grade >= 90) return 'Outstanding';
    if ($grade >= 85) return 'Very Satisfactory';
    if ($grade >= 80) return 'Satisfactory';
    if ($grade >= 75) return 'Fairly Satisfactory';
    return 'Did Not Meet Expectations';
}

/**
 * Get pass/fail remark for a given grade (75 is the DepEd passing mark).
 * @param int $grade
 * @return string 'Passed' or 'Failed'
 */
function getPassFailRemark($grade) {
    return $grade >= 75 ? 'Passed' : 'Failed';
}
