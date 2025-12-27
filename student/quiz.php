<?php
// Add error reporting and output buffering at the VERY TOP
error_reporting(E_ALL);
ini_set('display_errors', 1);
ob_start();

require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if (!$exam_id) {
    header('Location: active_exams.php');
    exit;
}

// ========== HANDLE AJAX REQUESTS FIRST ==========
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ajax']) && $_POST['ajax'] == 'true') {
    // Clear any output before sending JSON
    ob_clean();
    
    if (isset($_POST['save_answer']) && isset($_POST['answer_id'])) {
        $answer_id = intval($_POST['answer_id']);
        $selected_answer = isset($_POST['answer']) ? mysqli_real_escape_string($conn, $_POST['answer']) : null;
        
        // Validate answer is a, b, c, or d
        if ($selected_answer && !in_array($selected_answer, ['a', 'b', 'c', 'd'])) {
            $selected_answer = null;
        }
        
        // Calculate if the answer is correct
        $is_correct = 0;
        if ($selected_answer) {
            $correct_sql = "SELECT q.correct_answer 
                           FROM student_answers sa
                           JOIN questions q ON sa.question_id = q.question_id 
                           WHERE sa.answer_id = $answer_id";
            $correct_result = mysqli_query($conn, $correct_sql);
            if ($correct_row = mysqli_fetch_assoc($correct_result)) {
                $is_correct = ($selected_answer == $correct_row['correct_answer']) ? 1 : 0;
            }
        }
        
        // FIXED: Remove answered_at column reference - it doesn't exist in your schema
        $update_sql = "UPDATE student_answers SET 
                      selected_answer = " . ($selected_answer ? "'$selected_answer'" : "NULL") . ",
                      is_correct = $is_correct
                      WHERE answer_id = $answer_id";
        
        if (mysqli_query($conn, $update_sql)) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true, 
                'message' => 'Answer saved successfully',
                'is_correct' => $is_correct
            ]);
        } else {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false, 
                'message' => 'Database error: ' . mysqli_error($conn)
            ]);
        }
        exit;
    }
    
    // Handle other AJAX requests if needed
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid AJAX request']);
    exit;
}
// ========== END AJAX HANDLER ==========

// ========== REGULAR PAGE LOAD CONTINUES ==========

// Check if student is enrolled in this exam
$enrollment_sql = "SELECT * FROM enrollments 
                  WHERE student_id = $student_id 
                  AND exam_id = $exam_id";
$enrollment_result = mysqli_query($conn, $enrollment_sql);

if (mysqli_num_rows($enrollment_result) == 0) {
    // Auto-enroll student if not enrolled
    $enroll_sql = "INSERT INTO enrollments (student_id, exam_id, enrolled_at) 
                   VALUES ($student_id, $exam_id, NOW())";
    if (!mysqli_query($conn, $enroll_sql)) {
        header('Location: active_exams.php?error=Failed to enroll in exam');
        exit;
    }
}

// Get exam details
$exam_sql = "SELECT e.*, qp.pool_name, qp.subject,
            TIMESTAMPDIFF(SECOND, NOW(), e.end_date) as time_until_end
            FROM exams e
            JOIN question_pools qp ON e.pool_id = qp.pool_id
            WHERE e.exam_id = $exam_id
            AND e.status = 'active'
            AND NOW() BETWEEN e.start_date AND e.end_date";

$exam_result = mysqli_query($conn, $exam_sql);
$exam = mysqli_fetch_assoc($exam_result);

if (!$exam) {
    header('Location: active_exams.php?error=Exam not found or not active');
    exit;
}

// Check if there's an existing in-progress attempt
$attempt_sql = "SELECT * FROM exam_attempts 
               WHERE student_id = $student_id 
               AND exam_id = $exam_id 
               AND status = 'in_progress' 
               ORDER BY start_time DESC 
               LIMIT 1";

$attempt_result = mysqli_query($conn, $attempt_sql);
$attempt = mysqli_fetch_assoc($attempt_result);

$is_new_attempt = false;

// If no in-progress attempt, create a new one
if (!$attempt) {
    // Check max attempts (default 1)
    $attempt_count_sql = "SELECT COUNT(*) as attempt_count 
                         FROM exam_attempts 
                         WHERE student_id = $student_id 
                         AND exam_id = $exam_id";
    $attempt_count_result = mysqli_query($conn, $attempt_count_sql);
    $attempt_count_data = mysqli_fetch_assoc($attempt_count_result);
    $attempt_count = $attempt_count_data['attempt_count'];
    
    $max_attempts = 1; // Default, no retakes
    
    if ($attempt_count >= $max_attempts) {
        header('Location: active_exams.php?error=You have already taken this exam');
        exit;
    }
    
    // Create new attempt
    $start_time = date('Y-m-d H:i:s');
    $insert_sql = "INSERT INTO exam_attempts (student_id, exam_id, start_time, status) 
                  VALUES ($student_id, $exam_id, '$start_time', 'in_progress')";
    
    if (mysqli_query($conn, $insert_sql)) {
        $attempt_id = mysqli_insert_id($conn);
        $is_new_attempt = true;
        
        // Get random questions from the exam's pool
        $questions_sql = "SELECT q.* FROM questions q 
                         WHERE q.pool_id = {$exam['pool_id']} 
                         ORDER BY RAND() 
                         LIMIT {$exam['total_questions']}";
        $questions_result = mysqli_query($conn, $questions_sql);
        
        if (mysqli_num_rows($questions_result) > 0) {
            $total_marks = 0;
            
            // Store questions for this attempt
            while($question = mysqli_fetch_assoc($questions_result)) {
                $question_id = $question['question_id'];
                $insert_question_sql = "INSERT INTO student_answers (attempt_id, question_id) 
                                       VALUES ($attempt_id, $question_id)";
                mysqli_query($conn, $insert_question_sql);
                $total_marks += $question['marks'];
            }
            
            // Update attempt with total marks
            $update_sql = "UPDATE exam_attempts SET total_marks = $total_marks 
                          WHERE attempt_id = $attempt_id";
            mysqli_query($conn, $update_sql);
            
            // Reload attempt data
            $attempt_result = mysqli_query($conn, $attempt_sql);
            $attempt = mysqli_fetch_assoc($attempt_result);
        } else {
            // Delete the attempt since no questions
            $delete_sql = "DELETE FROM exam_attempts WHERE attempt_id = $attempt_id";
            mysqli_query($conn, $delete_sql);
            
            header('Location: active_exams.php?error=No questions available for this exam');
            exit;
        }
    } else {
        header('Location: active_exams.php?error=Error starting exam');
        exit;
    }
}

$attempt_id = $attempt['attempt_id'];

// Calculate time remaining
$start_time = strtotime($attempt['start_time']);
$current_time = time();
$elapsed_seconds = $current_time - $start_time;
$total_allowed_seconds = $exam['exam_duration'] * 60;
$time_remaining = $total_allowed_seconds - $elapsed_seconds;

// If time expired, auto-submit
if ($time_remaining <= 0) {
    header("Location: submit_quiz.php?attempt_id=$attempt_id");
    exit;
}

// Get current question number
$current_question = isset($_GET['question']) ? intval($_GET['question']) : 1;
$offset = $current_question - 1;

// Get the question for this position in the attempt
$question_sql = "SELECT q.*, sa.selected_answer, sa.answer_id, sa.is_correct
                FROM student_answers sa
                JOIN questions q ON sa.question_id = q.question_id
                WHERE sa.attempt_id = $attempt_id
                ORDER BY sa.answer_id
                LIMIT 1 OFFSET $offset";

$question_result = mysqli_query($conn, $question_sql);
$question = mysqli_fetch_assoc($question_result);

// Get total questions count for this attempt
$total_sql = "SELECT COUNT(*) as total FROM student_answers WHERE attempt_id = $attempt_id";
$total_result = mysqli_query($conn, $total_sql);
$total_questions = mysqli_fetch_assoc($total_result)['total'];

// Handle regular form submissions (non-AJAX)
$saved_message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['ajax'])) {
    if (isset($_POST['save_answer']) && isset($_POST['answer_id'])) {
        $answer_id = intval($_POST['answer_id']);
        $selected_answer = isset($_POST['answer']) ? mysqli_real_escape_string($conn, $_POST['answer']) : null;
        
        // Validate answer is a, b, c, or d
        if ($selected_answer && !in_array($selected_answer, ['a', 'b', 'c', 'd'])) {
            $selected_answer = null;
        }
        
        // Calculate if the answer is correct
        $is_correct = 0;
        if ($selected_answer) {
            $correct_sql = "SELECT q.correct_answer 
                           FROM student_answers sa
                           JOIN questions q ON sa.question_id = q.question_id 
                           WHERE sa.answer_id = $answer_id";
            $correct_result = mysqli_query($conn, $correct_sql);
            if ($correct_row = mysqli_fetch_assoc($correct_result)) {
                $is_correct = ($selected_answer == $correct_row['correct_answer']) ? 1 : 0;
            }
        }
        
        // FIXED: Remove answered_at column reference
        $update_sql = "UPDATE student_answers SET 
                      selected_answer = " . ($selected_answer ? "'$selected_answer'" : "NULL") . ",
                      is_correct = $is_correct
                      WHERE answer_id = $answer_id";
        
        if (mysqli_query($conn, $update_sql)) {
            $saved_message = 'Answer saved!';
            
            // Determine next action for form submission
            if (isset($_POST['next_question']) && $current_question < $total_questions) {
                $next_question = $current_question + 1;
                header("Location: quiz.php?exam_id=$exam_id&question=$next_question");
                exit;
            } elseif (isset($_POST['prev_question']) && $current_question > 1) {
                $prev_question = $current_question - 1;
                header("Location: quiz.php?exam_id=$exam_id&question=$prev_question");
                exit;
            } else {
                // Stay on same question
                header("Location: quiz.php?exam_id=$exam_id&question=$current_question");
                exit;
            }
        } else {
            $saved_message = 'Error saving answer! ' . mysqli_error($conn);
        }
    }
    
    if (isset($_POST['submit_quiz'])) {
        header("Location: submit_quiz.php?attempt_id=$attempt_id");
        exit;
    }
}

// Get answered questions count
$answered_sql = "SELECT COUNT(*) as answered FROM student_answers 
                WHERE attempt_id = $attempt_id 
                AND selected_answer IS NOT NULL";
$answered_result = mysqli_query($conn, $answered_sql);
$answered = mysqli_fetch_assoc($answered_result)['answered'];

// Get all question statuses for navigation
$all_questions_sql = "SELECT sa.answer_id, sa.selected_answer, sa.is_correct
                     FROM student_answers sa
                     WHERE sa.attempt_id = $attempt_id
                     ORDER BY sa.answer_id";
$all_questions_result = mysqli_query($conn, $all_questions_sql);
$question_statuses = [];
while($status = mysqli_fetch_assoc($all_questions_result)) {
    $question_statuses[] = $status;
}

// If it's a new attempt, show welcome modal
$show_welcome = $is_new_attempt && !isset($_COOKIE['hide_welcome_' . $exam_id]);

// Clear output buffer before HTML
ob_end_flush();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quiz: <?php echo htmlspecialchars($exam['exam_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #4e73df;
            --success-color: #1cc88a;
            --warning-color: #f6c23e;
            --danger-color: #e74a3b;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .quiz-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            margin: 30px auto;
            max-width: 1200px;
        }
        
        .quiz-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #224abe 100%);
            color: white;
            padding: 25px 30px;
            position: relative;
        }
        
        .timer {
            background: rgba(255,255,255,0.2);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            padding: 15px 25px;
            font-family: 'Courier New', monospace;
            font-size: 1.8rem;
            font-weight: bold;
            text-align: center;
            min-width: 160px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .question-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
            border: 1px solid #e9ecef;
        }
        
        .option-card {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            margin: 15px 0;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            position: relative;
        }
        
        .option-card:hover {
            border-color: var(--primary-color);
            transform: translateX(5px);
            box-shadow: 0 5px 15px rgba(78, 115, 223, 0.2);
        }
        
        .option-card.selected {
            border-color: var(--primary-color);
            background: linear-gradient(135deg, #e7f1ff 0%, #d4e3ff 100%);
            transform: translateX(10px);
        }
        
        .option-radio {
            margin-right: 20px;
            transform: scale(1.3);
        }
        
        .option-label {
            font-size: 18px;
            font-weight: 500;
            margin: 0;
            flex: 1;
        }
        
        .question-nav {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(50px, 1fr));
            gap: 10px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 15px;
            margin: 20px;
        }
        
        .nav-btn {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            border: 2px solid #dee2e6;
            background: white;
            color: #495057;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .nav-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .nav-btn.current {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
            transform: scale(1.1);
        }
        
        .nav-btn.answered {
            background: var(--success-color);
            color: white;
            border-color: var(--success-color);
        }
        
        .nav-btn.correct {
            background: #28a745;
            color: white;
            border-color: #28a745;
        }
        
        .progress-container {
            height: 10px;
            background: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
            margin: 20px 0;
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, var(--success-color) 0%, #17a673 100%);
            transition: width 0.5s ease;
        }
        
        .difficulty-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
        }
        
        .quiz-footer {
            background: #f8f9fa;
            padding: 20px 30px;
            border-top: 1px solid #e9ecef;
            position: sticky;
            bottom: 0;
            z-index: 100;
        }
        
        .marks-badge {
            background: linear-gradient(135deg, #ff9a9e 0%, #fad0c4 100%);
            color: #721c24;
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 600;
        }
        
        @media (max-width: 768px) {
            .quiz-container {
                margin: 10px;
                border-radius: 15px;
            }
            
            .question-card {
                margin: 15px;
                padding: 20px;
            }
            
            .timer {
                font-size: 1.4rem;
                padding: 12px 20px;
                min-width: 140px;
            }
            
            .option-card {
                padding: 15px;
            }
            
            .option-label {
                font-size: 16px;
            }
        }
        
        /* Save notification */
        .save-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: var(--success-color);
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            z-index: 1000;
            display: none;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        .saving {
            opacity: 0.7;
            cursor: not-allowed;
        }
    </style>
</head>
<body>
    <!-- Welcome Modal -->
    <?php if ($show_welcome): ?>
    <div class="modal fade show" id="welcomeModal" tabindex="-1" aria-labelledby="welcomeModalLabel" style="display: block; background: rgba(0,0,0,0.5);" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="welcomeModalLabel">
                        <i class="bi bi-emoji-smile me-2"></i>Welcome to Your Quiz!
                    </h5>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <i class="bi bi-file-earmark-text display-1 text-primary"></i>
                        <h3 class="mt-3"><?php echo htmlspecialchars($exam['exam_title']); ?></h3>
                    </div>
                    
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        <strong>Exam Instructions:</strong>
                    </div>
                    
                    <ul class="mb-4">
                        <li><strong>Duration:</strong> <?php echo $exam['exam_duration']; ?> minutes</li>
                        <li><strong>Questions:</strong> <?php echo $total_questions; ?> questions</li>
                        <li><strong>Passing Score:</strong> <?php echo $exam['passing_score']; ?>%</li>
                        <li>Answers are auto-saved as you select them</li>
                        <li>Timer will show in the top right corner</li>
                        <li>Use the number grid to navigate between questions</li>
                        <li>Submit only when you're sure you've completed all questions</li>
                    </ul>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="dontShowAgain">
                        <label class="form-check-label" for="dontShowAgain">
                            Don't show this message again
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-lg w-100" onclick="startQuiz()">
                        <i class="bi bi-play-circle me-2"></i> Start Quiz
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Save Notification -->
    <div class="save-notification" id="saveNotification">
        <i class="bi bi-check-circle me-2"></i>
        <span id="saveMessage">Answer saved!</span>
    </div>

    <!-- Main Quiz Container -->
    <div class="quiz-container" <?php echo $show_welcome ? 'style="display: none;"' : ''; ?>>
        <!-- Quiz Header -->
        <div class="quiz-header">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2 class="mb-2">
                        <i class="bi bi-file-earmark-text me-2"></i>
                        <?php echo htmlspecialchars($exam['exam_title']); ?>
                    </h2>
                    <div class="d-flex align-items-center">
                        <span class="badge bg-light text-dark me-3">
                            <i class="bi bi-book me-1"></i><?php echo htmlspecialchars($exam['subject']); ?>
                        </span>
                        <span class="badge bg-warning">
                            <i class="bi bi-clock me-1"></i><?php echo $exam['exam_duration']; ?> min
                        </span>
                    </div>
                </div>
                <div class="col-md-6 text-end">
                    <div class="timer <?php echo $time_remaining < 300 ? 'bg-danger' : ($time_remaining < 600 ? 'bg-warning' : ''); ?>" 
                         id="timer">
                        <!-- Timer will be updated by JavaScript -->
                    </div>
                </div>
            </div>
            
            <!-- Progress Bar -->
            <div class="progress-container mt-4">
                <div class="progress-bar" id="progressBar" 
                     style="width: <?php echo ($answered / $total_questions) * 100; ?>%;"></div>
            </div>
            
            <div class="d-flex justify-content-between align-items-center mt-2">
                <small class="text-white-50">
                    <i class="bi bi-check-circle me-1"></i>
                    <span id="answeredCount"><?php echo $answered; ?></span> of <?php echo $total_questions; ?> answered
                </small>
                <small class="text-white-50">
                    Passing Score: <?php echo $exam['passing_score']; ?>%
                </small>
            </div>
        </div>

        <!-- Question Navigation -->
        <div class="question-nav">
            <?php for($i = 1; $i <= $total_questions; $i++): 
                $status = $question_statuses[$i-1] ?? null;
                $is_answered = !empty($status['selected_answer']);
                $is_correct = !empty($status['is_correct']);
                $is_current = $i == $current_question;
                $classes = 'nav-btn';
                if ($is_current) $classes .= ' current';
                if ($is_answered) $classes .= ' answered';
                if ($is_correct) $classes .= ' correct';
            ?>
            <a href="?exam_id=<?php echo $exam_id; ?>&question=<?php echo $i; ?>" 
               class="<?php echo $classes; ?>"
               title="Question <?php echo $i; ?>"
               onclick="return confirmNavigation()">
                <?php echo $i; ?>
            </a>
            <?php endfor; ?>
        </div>

        <!-- Question Card -->
        <div class="question-card">
            <?php if ($question): ?>
            <form method="POST" id="quizForm">
                <input type="hidden" name="answer_id" value="<?php echo $question['answer_id']; ?>">
                <input type="hidden" name="save_answer" value="1">
                
                <!-- Question Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h3 class="mb-0">
                            Question <?php echo $current_question; ?> of <?php echo $total_questions; ?>
                        </h3>
                        <span class="marks-badge">
                            <i class="bi bi-star-fill me-1"></i><?php echo $question['marks']; ?> marks
                        </span>
                    </div>
                    <span class="difficulty-badge bg-<?php 
                        echo $question['difficulty'] == 'easy' ? 'success' : 
                             ($question['difficulty'] == 'medium' ? 'warning' : 'danger'); 
                    ?>">
                        <?php echo ucfirst($question['difficulty']); ?>
                    </span>
                </div>
                
                <!-- Question Text -->
                <div class="mb-5">
                    <div class="bg-light p-4 rounded">
                        <h4><?php echo nl2br(htmlspecialchars($question['question_text'])); ?></h4>
                    </div>
                </div>
                
                <!-- Options -->
                <div class="options">
                    <?php 
                    $options = [
                        'a' => $question['option_a'],
                        'b' => $question['option_b'],
                        'c' => $question['option_c'],
                        'd' => $question['option_d']
                    ];
                    
                    foreach($options as $letter => $option):
                        if (!empty($option)):
                            $is_selected = $question['selected_answer'] == $letter;
                    ?>
                    <div class="option-card <?php echo $is_selected ? 'selected' : ''; ?>" 
                         onclick="selectOption('<?php echo $letter; ?>')">
                        <input type="radio" class="option-radio" name="answer" 
                               id="option_<?php echo $letter; ?>"
                               value="<?php echo $letter; ?>" 
                               <?php echo $is_selected ? 'checked' : ''; ?>>
                        <label class="option-label" for="option_<?php echo $letter; ?>">
                            <strong class="me-2"><?php echo strtoupper($letter); ?>.</strong>
                            <?php echo htmlspecialchars($option); ?>
                        </label>
                        <?php if ($is_selected): ?>
                        <i class="bi bi-check-circle-fill text-primary fs-4"></i>
                        <?php endif; ?>
                    </div>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                </div>
                
                <?php if ($saved_message): ?>
                <div class="alert alert-info mt-3" role="alert">
                    <?php echo $saved_message; ?>
                </div>
                <?php endif; ?>
            </form>
            <?php else: ?>
                <div class="alert alert-danger text-center py-5">
                    <i class="bi bi-exclamation-triangle display-4"></i>
                    <h3 class="mt-3">Question Not Found</h3>
                    <p class="mb-0">Please contact your instructor for assistance.</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Quiz Footer -->
        <div class="quiz-footer">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <button type="button" class="btn btn-outline-secondary"
                            onclick="exitQuiz()">
                        <i class="bi bi-arrow-left me-2"></i> Exit Quiz
                    </button>
                </div>
                <div class="col-md-4 text-center">
                    <div class="btn-group">
                        <?php if ($current_question > 1): ?>
                        <button type="button" class="btn btn-outline-primary" onclick="goToQuestion(<?php echo $current_question - 1; ?>)">
                            <i class="bi bi-chevron-left me-1"></i> Previous
                        </button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-primary px-4" onclick="saveAnswer()" id="saveButton">
                            <i class="bi bi-save me-1"></i> Save
                        </button>
                        
                        <?php if ($current_question < $total_questions): ?>
                        <button type="button" class="btn btn-outline-primary" onclick="goToQuestion(<?php echo $current_question + 1; ?>)">
                            Next <i class="bi bi-chevron-right ms-1"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <button type="button" class="btn btn-warning me-2" onclick="markForReview()">
                        <i class="bi bi-flag me-1"></i> Review
                    </button>
                    <button type="button" class="btn btn-danger px-4" onclick="showSubmitModal()">
                        <i class="bi bi-send-check me-1"></i> Submit
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Submit Modal -->
    <div class="modal fade" id="submitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle me-2"></i>Submit Quiz
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-shield-exclamation"></i>
                        <strong>Are you sure you want to submit?</strong> Once submitted, you cannot change your answers.
                    </div>
                    
                    <div class="row text-center mb-4">
                        <div class="col-6">
                            <div class="card border-primary">
                                <div class="card-body">
                                    <h2 class="text-primary mb-0" id="answeredModal"><?php echo $answered; ?></h2>
                                    <small class="text-muted">Answered</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card border-warning">
                                <div class="card-body">
                                    <h2 class="text-warning mb-0" id="unansweredModal"><?php echo $total_questions - $answered; ?></h2>
                                    <small class="text-muted">Unanswered</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="text-center">
                        <p class="text-muted">Time remaining: <span id="timeRemainingModal"></span></p>
                    </div>
                    
                    <form id="submitForm" method="POST">
                        <input type="hidden" name="submit_quiz" value="1">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="confirmSubmit" required>
                            <label class="form-check-label" for="confirmSubmit">
                                Yes, I confirm I want to submit my quiz
                            </label>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle me-1"></i> Cancel
                    </button>
                    <button type="button" class="btn btn-danger" onclick="submitQuiz()">
                        <i class="bi bi-send-check me-1"></i> Submit Quiz
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Global variables
        let timeRemaining = <?php echo $time_remaining; ?>; // in seconds
        let hasUnsavedChanges = false;
        let currentAnswer = '<?php echo $question['selected_answer'] ?? ''; ?>';
        let isSaving = false;
        
        // Timer functionality
        function updateTimer() {
            if (timeRemaining <= 0) {
                document.getElementById('timer').innerHTML = 'TIME\'S UP!';
                submitQuiz();
                return;
            }
            
            const hours = Math.floor(timeRemaining / 3600);
            const minutes = Math.floor((timeRemaining % 3600) / 60);
            const seconds = timeRemaining % 60;
            
            let timerText = '';
            if (hours > 0) {
                timerText += hours.toString().padStart(2, '0') + ':';
            }
            timerText += minutes.toString().padStart(2, '0') + ':' + seconds.toString().padStart(2, '0');
            
            const timerElement = document.getElementById('timer');
            timerElement.innerHTML = timerText;
            
            // Update timer color based on remaining time
            if (timeRemaining < 300) { // Less than 5 minutes
                timerElement.className = 'timer bg-danger';
            } else if (timeRemaining < 600) { // Less than 10 minutes
                timerElement.className = 'timer bg-warning';
            }
            
            // Update modal text
            const timeRemainingModal = document.getElementById('timeRemainingModal');
            if (timeRemainingModal) {
                timeRemainingModal.textContent = timerText;
            }
            
            timeRemaining--;
        }
        
        // Update timer every second
        setInterval(updateTimer, 1000);
        updateTimer(); // Initial call
        
        // Welcome modal functions
        function startQuiz() {
            const dontShowAgain = document.getElementById('dontShowAgain').checked;
            if (dontShowAgain) {
                // Set cookie to hide welcome modal for this exam
                document.cookie = `hide_welcome_<?php echo $exam_id; ?>=true; path=/; max-age=86400`;
            }
            
            document.getElementById('welcomeModal').style.display = 'none';
            document.querySelector('.quiz-container').style.display = 'block';
        }
        
        // Option selection
        function selectOption(letter) {
            if (isSaving) return;
            
            // Uncheck all radios
            document.querySelectorAll('input[name="answer"]').forEach(radio => {
                radio.checked = false;
            });
            
            // Check selected radio
            const selectedRadio = document.getElementById('option_' + letter);
            if (selectedRadio) {
                selectedRadio.checked = true;
                
                // Update visual selection
                document.querySelectorAll('.option-card').forEach(card => {
                    card.classList.remove('selected');
                });
                selectedRadio.closest('.option-card').classList.add('selected');
                
                // Mark that we have an answer selected
                currentAnswer = letter;
                hasUnsavedChanges = true;
                
                // Auto-save after delay
                setTimeout(saveAnswer, 500);
            }
        }
        
        // Save answer function - FIXED VERSION
        function saveAnswer() {
            if (isSaving) return;
            
            const form = document.getElementById('quizForm');
            const formData = new FormData(form);
            
            // Check if an answer is selected
            const selectedAnswer = document.querySelector('input[name="answer"]:checked');
            if (!selectedAnswer) {
                showNotification('Please select an answer first', 'warning');
                return;
            }
            
            // Add AJAX flag
            formData.append('ajax', 'true');
            
            isSaving = true;
            const saveBtn = document.getElementById('saveButton');
            const originalText = saveBtn.innerHTML;
            saveBtn.innerHTML = '<i class="bi bi-hourglass me-1"></i> Saving...';
            saveBtn.classList.add('saving');
            saveBtn.disabled = true;
            
            // Also disable navigation buttons
            document.querySelectorAll('.btn-group button').forEach(btn => {
                if (btn !== saveBtn) btn.disabled = true;
            });
            
            fetch('', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! Status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                console.log('Save response:', data);
                if (data.success) {
                    showNotification(data.message || 'Answer saved successfully!', 'success');
                    hasUnsavedChanges = false;
                    
                    // Update progress
                    updateProgress();
                    
                    // Update question status in navigation
                    const currentQuestion = <?php echo $current_question; ?>;
                    const navBtn = document.querySelector(`.nav-btn:nth-child(${currentQuestion})`);
                    if (navBtn) {
                        navBtn.classList.add('answered');
                        if (data.is_correct) {
                            navBtn.classList.add('correct');
                        }
                    }
                } else {
                    showNotification(data.message || 'Error saving answer', 'error');
                }
            })
            .catch(error => {
                console.error('Save error:', error);
                showNotification('Save failed. Please try again.', 'error');
            })
            .finally(() => {
                isSaving = false;
                saveBtn.innerHTML = originalText;
                saveBtn.classList.remove('saving');
                saveBtn.disabled = false;
                
                // Re-enable navigation buttons
                document.querySelectorAll('.btn-group button').forEach(btn => {
                    btn.disabled = false;
                });
            });
        }
        
        // Show notification
        function showNotification(message, type = 'success') {
            const notification = document.getElementById('saveNotification');
            const messageSpan = document.getElementById('saveMessage');
            
            // Set message and color
            messageSpan.textContent = message;
            notification.style.background = type === 'success' ? '#1cc88a' : 
                                          type === 'warning' ? '#f6c23e' : '#e74a3b';
            
            // Show notification
            notification.style.display = 'block';
            
            // Hide after 3 seconds
            setTimeout(() => {
                notification.style.display = 'none';
            }, 3000);
        }
        
        // Update progress bar and counter
        function updateProgress() {
            const answeredElement = document.getElementById('answeredCount');
            const answeredModal = document.getElementById('answeredModal');
            const unansweredModal = document.getElementById('unansweredModal');
            const totalQuestions = <?php echo $total_questions; ?>;
            
            let answered = parseInt(answeredElement.textContent);
            answered++;
            answeredElement.textContent = answered;
            
            if (answeredModal) answeredModal.textContent = answered;
            if (unansweredModal) unansweredModal.textContent = totalQuestions - answered;
            
            // Update progress bar
            const progress = (answered / totalQuestions) * 100;
            document.getElementById('progressBar').style.width = progress + '%';
        }
        
        // Mark for review
        function markForReview() {
            const currentQuestion = <?php echo $current_question; ?>;
            const navBtn = document.querySelector(`.nav-btn:nth-child(${currentQuestion})`);
            if (navBtn) {
                navBtn.classList.add('bg-warning');
                showNotification('Question marked for review', 'warning');
            }
        }
        
        // Navigate to another question
        function goToQuestion(questionNumber) {
            // Check if we have unsaved changes
            if (hasUnsavedChanges) {
                if (confirm('You have unsaved changes. Save before leaving?')) {
                    saveAnswer();
                    // Wait a moment for save to complete
                    setTimeout(() => {
                        window.location.href = `?exam_id=<?php echo $exam_id; ?>&question=${questionNumber}`;
                    }, 500);
                } else {
                    // User chose not to save, just navigate
                    window.location.href = `?exam_id=<?php echo $exam_id; ?>&question=${questionNumber}`;
                }
            } else {
                // No unsaved changes, just navigate
                window.location.href = `?exam_id=<?php echo $exam_id; ?>&question=${questionNumber}`;
            }
        }
        
        // Confirm navigation when clicking on question numbers
        function confirmNavigation() {
            if (hasUnsavedChanges) {
                return confirm('You have unsaved changes. Are you sure you want to leave this question?');
            }
            return true;
        }
        
        // Show submit modal
        function showSubmitModal() {
            // Update modal data
            const answered = <?php echo $answered; ?>;
            const totalQuestions = <?php echo $total_questions; ?>;
            const unansweredModal = document.getElementById('unansweredModal');
            if (unansweredModal) {
                unansweredModal.textContent = totalQuestions - answered;
            }
            
            const modal = new bootstrap.Modal(document.getElementById('submitModal'));
            modal.show();
        }
        
        // Submit quiz
        function submitQuiz() {
            if (!document.getElementById('confirmSubmit')?.checked) {
                showNotification('Please confirm that you want to submit the quiz', 'warning');
                return;
            }
            
            if (confirm('Final confirmation: Submit your quiz?\n\nYou will not be able to change your answers after submission.')) {
                // First save any unsaved changes
                if (hasUnsavedChanges) {
                    saveAnswer();
                    // Wait for save to complete
                    setTimeout(() => {
                        window.location.href = 'submit_quiz.php?attempt_id=<?php echo $attempt_id; ?>';
                    }, 1000);
                } else {
                    window.location.href = 'submit_quiz.php?attempt_id=<?php echo $attempt_id; ?>';
                }
            }
        }
        
        // Exit quiz
        function exitQuiz() {
            if (confirm('Are you sure you want to exit? Your progress will be saved and you can resume later.')) {
                // Save before leaving
                if (hasUnsavedChanges) {
                    saveAnswer();
                    setTimeout(() => {
                        window.location.href = 'active_exams.php';
                    }, 500);
                } else {
                    window.location.href = 'active_exams.php';
                }
            }
        }
        
        // Prevent accidental navigation
        window.addEventListener('beforeunload', function(e) {
            if (hasUnsavedChanges && !isSaving) {
                e.preventDefault();
                e.returnValue = 'You have unsaved changes. Are you sure you want to leave?';
                return e.returnValue;
            }
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (isSaving) return;
            
            // Number keys 1-4 for options A-D
            if (e.key >= '1' && e.key <= '4') {
                const letters = ['a', 'b', 'c', 'd'];
                selectOption(letters[parseInt(e.key) - 1]);
            }
            
            // Arrow keys for navigation
            if (e.key === 'ArrowLeft' && <?php echo $current_question; ?> > 1) {
                goToQuestion(<?php echo $current_question - 1; ?>);
            }
            
            if (e.key === 'ArrowRight' && <?php echo $current_question; ?> < <?php echo $total_questions; ?>) {
                goToQuestion(<?php echo $current_question + 1; ?>);
            }
            
            // S for save
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                saveAnswer();
            }
            
            // R for review
            if (e.key === 'r' || e.key === 'R') {
                e.preventDefault();
                markForReview();
            }
            
            // Enter to submit
            if (e.key === 'Enter' && e.ctrlKey) {
                e.preventDefault();
                showSubmitModal();
            }
            
            // Escape to exit
            if (e.key === 'Escape') {
                exitQuiz();
            }
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Scroll current question into view in navigation
            const currentQuestion = <?php echo $current_question; ?>;
            const navBtns = document.querySelectorAll('.nav-btn');
            navBtns.forEach((btn, index) => {
                if (index + 1 === currentQuestion) {
                    btn.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
            
            // Set initial state
            hasUnsavedChanges = false;
            
            // Check if current question already has an answer
            if (currentAnswer) {
                const navBtn = document.querySelector(`.nav-btn:nth-child(${currentQuestion})`);
                if (navBtn) {
                    navBtn.classList.add('answered');
                }
            }
            
            // Debug: Log current state
            console.log('Quiz initialized:', {
                timeRemaining: timeRemaining,
                currentAnswer: currentAnswer,
                hasUnsavedChanges: hasUnsavedChanges,
                totalQuestions: <?php echo $total_questions; ?>,
                answered: <?php echo $answered; ?>
            });
        });
    </script>
</body>
</html>