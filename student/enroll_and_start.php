<?php
require_once '../config/database.php';
requireRole('student');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['exam_id'])) {
    header('Location: active_exams.php');
    exit;
}

$student_id = intval($_SESSION['user_id']);
$exam_id = intval($_POST['exam_id']);

// Load exam and previous attempts
$exam_sql = "SELECT e.*, 
                (SELECT COUNT(*) FROM exam_attempts WHERE exam_id = e.exam_id AND student_id = $student_id) as previous_attempts
             FROM exams e WHERE e.exam_id = $exam_id";
$exam_result = mysqli_query($conn, $exam_sql);
if (!$exam_result || mysqli_num_rows($exam_result) == 0) {
    header('Location: active_exams.php?error=' . urlencode('Exam not found.'));
    exit;
}
$exam = mysqli_fetch_assoc($exam_result);

// Validate exam is active and within date window
if ($exam['status'] !== 'active' || strtotime($exam['start_date']) > time() || strtotime($exam['end_date']) < time()) {
    header('Location: active_exams.php?error=' . urlencode('Exam is not currently available.'));
    exit;
}

// Check max attempts
$max_attempts = 1;
if (!empty($exam['allow_retake'])) {
    $max_attempts = intval($exam['max_attempts']) ?: 3;
}
if ($exam['previous_attempts'] >= $max_attempts) {
    header('Location: active_exams.php?error=' . urlencode('You have reached the maximum attempts for this exam.'));
    exit;
}

// If there is an in-progress attempt, redirect to it
$check_attempt_sql = "SELECT * FROM exam_attempts WHERE student_id = $student_id AND exam_id = $exam_id AND status = 'in_progress'";
$check_attempt_res = mysqli_query($conn, $check_attempt_sql);
if ($check_attempt_res && mysqli_num_rows($check_attempt_res) > 0) {
    $existing_attempt = mysqli_fetch_assoc($check_attempt_res);
    header("Location: take_exam.php?attempt_id={$existing_attempt['attempt_id']}");
    exit;
}

// Ensure enrollment exists or create/update it
$check_enroll_sql = "SELECT * FROM enrollments WHERE student_id = $student_id AND exam_id = $exam_id";
$enroll_res = mysqli_query($conn, $check_enroll_sql);
if (!$enroll_res) {
    header('Location: active_exams.php?error=' . urlencode('Database error (enrollment check).'));
    exit;
}

if (mysqli_num_rows($enroll_res) == 0) {
    $insert_enroll_sql = "INSERT INTO enrollments (student_id, exam_id, enrolled_at, status) VALUES ($student_id, $exam_id, NOW(), 'enrolled')";
    if (!mysqli_query($conn, $insert_enroll_sql)) {
        header('Location: active_exams.php?error=' . urlencode('Failed to enroll in exam.'));
        exit;
    }
} else {
    $enr = mysqli_fetch_assoc($enroll_res);
    if ($enr['status'] !== 'enrolled') {
        $update_enroll_sql = "UPDATE enrollments SET status = 'enrolled', enrolled_at = NOW() WHERE student_id = $student_id AND exam_id = $exam_id";
        if (!mysqli_query($conn, $update_enroll_sql)) {
            header('Location: active_exams.php?error=' . urlencode('Failed to update enrollment.'));
            exit;
        }
    }
}

// Start transaction for attempt creation and question assignment
mysqli_begin_transaction($conn);
try {
    // Create exam attempt
    $start_time = date('Y-m-d H:i:s');
    $insert_attempt_sql = "INSERT INTO exam_attempts (student_id, exam_id, start_time, status) VALUES ($student_id, $exam_id, '$start_time', 'in_progress')";
    if (!mysqli_query($conn, $insert_attempt_sql)) {
        throw new Exception('Failed to create exam attempt: ' . mysqli_error($conn));
    }
    $attempt_id = mysqli_insert_id($conn);

    // Fetch random questions from pool
    $pool_id = intval($exam['pool_id']);
    $limit = intval($exam['total_questions']);
    $questions_sql = "SELECT question_id FROM questions WHERE pool_id = $pool_id ORDER BY RAND() LIMIT $limit";
    $questions_res = mysqli_query($conn, $questions_sql);

    if (!$questions_res || mysqli_num_rows($questions_res) == 0) {
        throw new Exception('No questions available in the selected pool.');
    }

    while ($q = mysqli_fetch_assoc($questions_res)) {
        $qid = intval($q['question_id']);
        $ins = "INSERT INTO student_answers (attempt_id, question_id) VALUES ($attempt_id, $qid)";
        if (!mysqli_query($conn, $ins)) {
            throw new Exception('Failed to insert student answer: ' . mysqli_error($conn));
        }
    }

    // Calculate total marks for the attempt
    $total_marks_sql = "SELECT SUM(q.marks) as total_marks 
                        FROM student_answers sa 
                        JOIN questions q ON sa.question_id = q.question_id 
                        WHERE sa.attempt_id = $attempt_id";
    $total_res = mysqli_query($conn, $total_marks_sql);
    $total_marks = intval(mysqli_fetch_assoc($total_res)['total_marks'] ?? 0);
    mysqli_query($conn, "UPDATE exam_attempts SET total_marks = $total_marks WHERE attempt_id = $attempt_id");

    mysqli_commit($conn);

    // Redirect to take the exam
    header("Location: take_exam.php?attempt_id=$attempt_id");
    exit;
} catch (Exception $e) {
    mysqli_rollback($conn);
    // Remove enrollment created during this request? We leave enrollment but remove attempt if exists
    if (isset($attempt_id)) {
        mysqli_query($conn, "DELETE FROM student_answers WHERE attempt_id = $attempt_id");
        mysqli_query($conn, "DELETE FROM exam_attempts WHERE attempt_id = $attempt_id");
    }
    header('Location: active_exams.php?error=' . urlencode($e->getMessage()));
    exit;
}

?>