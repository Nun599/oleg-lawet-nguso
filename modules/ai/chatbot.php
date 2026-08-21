<?php
// modules/ai/chatbot.php
// AJAX endpoint: AI Assistant chat for at-risk student suggestions

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json');

if (!hasAnyRole(['Administrator', 'Teacher'])) {
    http_response_code(403);
    echo json_encode(['reply' => 'Unauthorized.']);
    exit;
}

$student_id = $_POST['student_id'] ?? null;
$message = trim($_POST['message'] ?? '');

if (!$student_id) {
    echo json_encode(['reply' => 'Missing student.']);
    exit;
}

$active_sy = getRecord("SELECT * FROM school_years WHERE is_active = 1");

$student = getRecord("SELECT * FROM students WHERE student_id = ?", [$student_id]);
$grades = getRecords("
    SELECT sub.subject_name, g.final_grade
    FROM grades g
    JOIN subjects sub ON g.subject_code = sub.subject_code
    WHERE g.student_id = ? AND g.school_year_id = ?
    ORDER BY g.final_grade ASC",
    [$student_id, $active_sy['sy_id'] ?? 0]
);

if (!$student || !$grades) {
    echo json_encode(['reply' => 'No grade data found for this student yet.']);
    exit;
}

$weak_subjects = array_values(array_filter($grades, function ($g) {
    return $g['final_grade'] < 75;
}));

function aiSubjectTip($subject_name)
{
    $s = strtolower($subject_name);
    $tips = [
        'math'      => 'Practice a few problems daily, revisit the specific topics missed on the last exam, and try peer tutoring or short daily math drills.',
        'science'   => 'Review key concepts using diagrams and real-life examples, and use hands-on activities or simple experiments to reinforce lessons.',
        'english'   => 'Read short stories daily, keep a vocabulary journal, and practice writing short paragraphs with feedback.',
        'filipino'  => 'Magbasa ng maiikling kwento araw-araw at magsanay sa pagsulat ng maikling sanaysay o journal.',
        'araling panlipunan' => 'Use timelines and concept maps to connect events, and review with flashcards before quizzes.',
        'mapeh'     => 'Balance study time between physical practice and written concepts, and review performance-task rubrics beforehand.',
        'tle'       => 'Focus on hands-on, step-by-step practice and review procedures before each activity.',
        'values'    => 'Reflect on lessons through short journaling and class discussions.',
    ];
    foreach ($tips as $key => $tip) {
        if (strpos($s, $key) !== false) {
            return $tip;
        }
    }
    return 'Set aside focused review time after class, go over notes within 24 hours, and ask for extra practice materials.';
}

$student_name = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
$msg_lower = strtolower($message);
$reply = '';

if ($message === '') {
    // Initial greeting with personalized suggestions
    $reply = "Hi! I'm the AI Assistant for " . $student_name . ". ";
    if (count($weak_subjects) > 0) {
        $reply .= "Based on current grades, here are subjects that need attention:\n\n";
        foreach ($weak_subjects as $g) {
            $reply .= "- " . $g['subject_name'] . " (" . number_format($g['final_grade'], 2) . "%): " . aiSubjectTip($g['subject_name']) . "\n";
        }
        $reply .= "\nYou can ask me about a study schedule, parent involvement, or motivation strategies for this student.";
    } else {
        $reply .= "All recorded subjects currently meet the passing mark, but the student is still flagged as at-risk overall. Keep monitoring closely and check for a low grade in a specific term.";
    }
} elseif (strpos($msg_lower, 'schedule') !== false || strpos($msg_lower, 'study plan') !== false || strpos($msg_lower, 'plano') !== false) {
    $reply = "Suggested weekly study plan: 30-45 minutes daily per weak subject, review notes within 24 hours after class, and a short weekly quiz to check retention.";
} elseif (strpos($msg_lower, 'parent') !== false || strpos($msg_lower, 'magulang') !== false) {
    $reply = "Consider scheduling a parent-teacher conference to discuss performance, agree on a home study routine, and set up regular progress check-ins (weekly or bi-weekly).";
} elseif (strpos($msg_lower, 'motivat') !== false || strpos($msg_lower, 'gana') !== false) {
    $reply = "Try small, achievable goals with positive reinforcement, peer study groups, and connect lessons to the student's interests to boost engagement.";
} elseif (strpos($msg_lower, 'thank') !== false || strpos($msg_lower, 'salamat') !== false) {
    $reply = "You're welcome! Let me know if you need more suggestions for this student.";
    $save_as_recommendation = false;
} else {
    $focus_subject = count($weak_subjects) > 0 ? $weak_subjects[0]['subject_name'] : 'the weakest subject';
    $reply = "A few general tips: give extra review time to " . $focus_subject . ", encourage consistent attendance, and celebrate small improvements. You can also ask me about 'study schedule', 'parent involvement', or 'motivation'.";
}

// Save meaningful tips so the student can see them in their portal's Recommendations card
if (!isset($save_as_recommendation) || $save_as_recommendation !== false) {
    $already_saved = getRecord(
        "SELECT recommendation_id FROM ai_chat_recommendations WHERE student_id = ? AND message = ? LIMIT 1",
        [$student_id, $reply]
    );
    if (!$already_saved) {
        insertRecord(
            "INSERT INTO ai_chat_recommendations (student_id, teacher_id, message) VALUES (?, ?, ?)",
            [$student_id, $_SESSION['user_id'] ?? null, $reply]
        );
    }
}

echo json_encode(['reply' => $reply]);
