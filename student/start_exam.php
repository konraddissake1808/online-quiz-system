<?php
require_once '../config/database.php';
requireRole(['student']);

$student_id = $_SESSION['user_id'];
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if (!$exam_id) {
    header('Location: active_exams.php');
    exit;
}

// Check if already enrolled
$enrollment_sql = "SELECT * FROM enrollments 
                  WHERE student_id = $student_id 
                  AND exam_id = $exam_id";
$enrollment_result = mysqli_query($conn, $enrollment_sql);

if (mysqli_num_rows($enrollment_result) == 0) {
    header('Location: active_exams.php?error=Not enrolled in this exam');
    exit;
}

// Check if there's an existing in-progress attempt
$check_attempt_sql = "SELECT * FROM exam_attempts 
                     WHERE student_id = $student_id 
                     AND exam_id = $exam_id 
                     AND status = 'in_progress'";
$check_result = mysqli_query($conn, $check_attempt_sql);

if (mysqli_num_rows($check_result) > 0) {
    // Resume existing attempt
    $existing_attempt = mysqli_fetch_assoc($check_result);
    $current_attempt_id = $existing_attempt['attempt_id'];
    header("Location: take_exam.php?attempt_id=$current_attempt_id");
    exit;
}

// Get exam details
$exam_sql = "SELECT e.* FROM exams e WHERE e.exam_id = $exam_id";
$exam_result = mysqli_query($conn, $exam_sql);
$exam = mysqli_fetch_assoc($exam_result);

if (!$exam) {
    header('Location: active_exams.php?error=Exam not found');
    exit;
}

// Create new attempt
$start_time = date('Y-m-d H:i:s');
$insert_sql = "INSERT INTO exam_attempts (student_id, exam_id, start_time, status) 
              VALUES ($student_id, $exam_id, '$start_time', 'in_progress')";

if (mysqli_query($conn, $insert_sql)) {
    $current_attempt_id = mysqli_insert_id($conn);
    
    // Get random questions from pool
    $questions_sql = "SELECT question_id FROM questions 
                     WHERE pool_id = {$exam['pool_id']} 
                     ORDER BY RAND() 
                     LIMIT {$exam['total_questions']}";
    $questions_result = mysqli_query($conn, $questions_sql);
    
    if (mysqli_num_rows($questions_result) > 0) {
        // Store questions for this attempt
        while($question = mysqli_fetch_assoc($questions_result)) {
            $question_id = $question['question_id'];
            $insert_question_sql = "INSERT INTO student_answers (attempt_id, question_id) 
                                   VALUES ($current_attempt_id, $question_id)";
            mysqli_query($conn, $insert_question_sql);
        }
        
        // Calculate total marks
        $total_marks_sql = "SELECT SUM(q.marks) as total_marks 
                           FROM student_answers sa 
                           JOIN questions q ON sa.question_id = q.question_id 
                           WHERE sa.attempt_id = $current_attempt_id";
        $total_result = mysqli_query($conn, $total_marks_sql);
        $total_marks = mysqli_fetch_assoc($total_result)['total_marks'];
        
        // Update attempt with total marks
        $update_sql = "UPDATE exam_attempts SET total_marks = $total_marks 
                      WHERE attempt_id = $current_attempt_id";
        mysqli_query($conn, $update_sql);
        
        header("Location: take_exam.php?attempt_id=$current_attempt_id");
        exit;
    } else {
        // Delete the attempt since no questions
        $delete_sql = "DELETE FROM exam_attempts WHERE attempt_id = $current_attempt_id";
        mysqli_query($conn, $delete_sql);
        
        header('Location: active_exams.php?error=No questions found in this exam pool');
        exit;
    }
} else {
    header('Location: active_exams.php?error=Error starting exam');
    exit;
}