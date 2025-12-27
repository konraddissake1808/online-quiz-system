<?php
require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if (!$exam_id) {
    header('Location: active_exams.php');
    exit;
}

// Check if student is enrolled in this exam
$enrollment_sql = "SELECT * FROM enrollments 
                  WHERE student_id = $student_id 
                  AND exam_id = $exam_id";
$enrollment_result = mysqli_query($conn, $enrollment_sql);

if (mysqli_num_rows($enrollment_result) == 0) {
    header('Location: active_exams.php?error=You are not enrolled in this exam');
    exit;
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

// If no in-progress attempt, check if max attempts reached
if (!$attempt) {
    // Check max attempts
    $attempt_count_sql = "SELECT COUNT(*) as attempt_count 
                         FROM exam_attempts 
                         WHERE student_id = $student_id 
                         AND exam_id = $exam_id";
    $attempt_count_result = mysqli_query($conn, $attempt_count_sql);
    $attempt_count_data = mysqli_fetch_assoc($attempt_count_result);
    $attempt_count = $attempt_count_data['attempt_count'];
    
    // Default max attempts is 1 (no retake unless specified)
    $max_attempts = 1;
    
    if ($attempt_count >= $max_attempts) {
        header('Location: active_exams.php?error=You have reached the maximum attempts for this exam');
        exit;
    }
    
    // Create new attempt
    $start_time = date('Y-m-d H:i:s');
    $insert_sql = "INSERT INTO exam_attempts (student_id, exam_id, start_time, status) 
                  VALUES ($student_id, $exam_id, '$start_time', 'in_progress')";
    
    if (mysqli_query($conn, $insert_sql)) {
        $attempt_id = mysqli_insert_id($conn);
        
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
    header("Location: submit_exam.php?attempt_id=$attempt_id");
    exit;
}

// Get current question number
$current_question = isset($_GET['question']) ? intval($_GET['question']) : 1;
$offset = $current_question - 1;

// Get the question for this position in the attempt
$question_sql = "SELECT q.*, sa.selected_answer, sa.answer_id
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

// Handle answer submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['save_answer'])) {
        $answer_id = intval($_POST['answer_id']);
        $selected_answer = isset($_POST['answer']) ? mysqli_real_escape_string($conn, $_POST['answer']) : null;
        
        $update_sql = "UPDATE student_answers SET 
                      selected_answer = " . ($selected_answer ? "'$selected_answer'" : "NULL") . ",
                      answered_at = NOW()
                      WHERE answer_id = $answer_id";
        
        mysqli_query($conn, $update_sql);
        
        // Determine next action
        if (isset($_POST['next_question']) && $current_question < $total_questions) {
            $next_question = $current_question + 1;
            header("Location: take_exam.php?exam_id=$exam_id&question=$next_question");
        } elseif (isset($_POST['prev_question']) && $current_question > 1) {
            $prev_question = $current_question - 1;
            header("Location: take_exam.php?exam_id=$exam_id&question=$prev_question");
        } else {
            // Stay on same question
            header("Location: take_exam.php?exam_id=$exam_id&question=$current_question");
        }
        exit;
    }
    
    if (isset($_POST['submit_exam'])) {
        header("Location: submit_exam.php?attempt_id=$attempt_id");
        exit;
    }
    
    if (isset($_POST['mark_review'])) {
        // You can implement marking for review if you add that column
        header("Location: take_exam.php?exam_id=$exam_id&question=$current_question");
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
$all_questions_sql = "SELECT sa.answer_id, sa.selected_answer
                     FROM student_answers sa
                     WHERE sa.attempt_id = $attempt_id
                     ORDER BY sa.answer_id";
$all_questions_result = mysqli_query($conn, $all_questions_sql);
$question_statuses = [];
while($status = mysqli_fetch_assoc($all_questions_result)) {
    $question_statuses[] = $status;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Taking Exam: <?php echo htmlspecialchars($exam['exam_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .exam-header {
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        .question-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            padding: 30px;
            margin-bottom: 20px;
        }
        .option-label {
            display: block;
            padding: 15px;
            margin: 10px 0;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 16px;
        }
        .option-label:hover {
            background-color: #f8f9fa;
            border-color: #4e73df;
        }
        .option-label.selected {
            background-color: #e7f1ff;
            border-color: #4e73df;
            font-weight: bold;
        }
        .option-input {
            margin-right: 15px;
            transform: scale(1.2);
        }
        .timer {
            font-family: 'Courier New', monospace;
            font-size: 1.8rem;
            font-weight: bold;
            padding: 10px 20px;
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            border-radius: 8px;
            text-align: center;
            min-width: 140px;
        }
        .timer.warning {
            background: linear-gradient(135deg, #f6c23e 0%, #dda20a 100%);
        }
        .timer.danger {
            background: linear-gradient(135deg, #e74a3b 0%, #be2617 100%);
        }
        .question-nav-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(40px, 1fr));
            gap: 8px;
            margin-top: 15px;
        }
        .question-nav-btn {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid #dee2e6;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
            color: #495057;
            transition: all 0.3s;
        }
        .question-nav-btn:hover {
            background-color: #f8f9fa;
            transform: translateY(-2px);
        }
        .question-nav-btn.current {
            background-color: #4e73df;
            color: white;
            border-color: #4e73df;
        }
        .question-nav-btn.answered {
            background-color: #1cc88a;
            color: white;
            border-color: #1cc88a;
        }
        .question-nav-btn.review {
            background-color: #f6c23e;
            color: white;
            border-color: #f6c23e;
        }
        .exam-footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: white;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
            padding: 15px 0;
            z-index: 1000;
        }
        .progress-bar-custom {
            height: 10px;
            border-radius: 5px;
        }
        .difficulty-badge {
            font-size: 12px;
            padding: 4px 8px;
        }
    </style>
</head>
<body>
    <!-- Exam Header -->
    <div class="exam-header py-3">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <h4 class="mb-0">
                        <i class="bi bi-file-earmark-text text-primary me-2"></i>
                        <?php echo htmlspecialchars($exam['exam_title']); ?>
                    </h4>
                    <small class="text-muted">
                        <i class="bi bi-book me-1"></i><?php echo htmlspecialchars($exam['subject']); ?>
                    </small>
                </div>
                <div class="col-md-4 text-center">
                    <div class="timer <?php echo $time_remaining < 300 ? 'danger' : ($time_remaining < 600 ? 'warning' : ''); ?>" 
                         id="timer">
                        <!-- Timer will be updated by JavaScript -->
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <div class="d-flex align-items-center justify-content-end">
                        <div class="me-3">
                            <small class="text-muted d-block">Progress</small>
                            <div class="progress progress-bar-custom" style="width: 150px;">
                                <div class="progress-bar" role="progressbar" 
                                     style="width: <?php echo ($answered / $total_questions) * 100; ?>%;"
                                     aria-valuenow="<?php echo $answered; ?>" 
                                     aria-valuemin="0" 
                                     aria-valuemax="<?php echo $total_questions; ?>">
                                </div>
                            </div>
                            <small class="text-muted">
                                <?php echo $answered; ?>/<?php echo $total_questions; ?> answered
                            </small>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Question Navigation -->
            <div class="row mt-3">
                <div class="col-12">
                    <div class="question-nav-grid">
                        <?php for($i = 1; $i <= $total_questions; $i++): 
                            $is_answered = !empty($question_statuses[$i-1]['selected_answer']);
                            $is_current = $i == $current_question;
                            $classes = 'question-nav-btn';
                            if ($is_current) $classes .= ' current';
                            if ($is_answered) $classes .= ' answered';
                        ?>
                        <a href="?exam_id=<?php echo $exam_id; ?>&question=<?php echo $i; ?>" 
                           class="<?php echo $classes; ?>"
                           title="Question <?php echo $i; ?>">
                            <?php echo $i; ?>
                        </a>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="container mt-4" style="padding-bottom: 150px;">
        <?php if ($question): ?>
        <form method="POST" id="answerForm">
            <input type="hidden" name="answer_id" value="<?php echo $question['answer_id']; ?>">
            
            <div class="question-container">
                <!-- Question Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="mb-0">
                        Question <?php echo $current_question; ?> of <?php echo $total_questions; ?>
                        <span class="badge bg-secondary ms-2"><?php echo $question['marks']; ?> marks</span>
                    </h4>
                    <span class="badge difficulty-badge bg-<?php 
                        echo $question['difficulty'] == 'easy' ? 'success' : 
                             ($question['difficulty'] == 'medium' ? 'warning' : 'danger'); 
                    ?>">
                        <?php echo ucfirst($question['difficulty']); ?>
                    </span>
                </div>
                
                <!-- Question Text -->
                <div class="mb-4">
                    <div class="bg-light p-4 rounded">
                        <h5><?php echo nl2br(htmlspecialchars($question['question_text'])); ?></h5>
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
                    <label class="option-label <?php echo $is_selected ? 'selected' : ''; ?>" 
                           for="option_<?php echo $letter; ?>">
                        <input type="radio" class="option-input" name="answer" 
                               id="option_<?php echo $letter; ?>"
                               value="<?php echo $letter; ?>" 
                               <?php echo $is_selected ? 'checked' : ''; ?>
                               onchange="saveAnswer()">
                        <strong><?php echo strtoupper($letter); ?>.</strong> 
                        <?php echo htmlspecialchars($option); ?>
                    </label>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                </div>
                
                <?php if (!empty($question['question_image'])): ?>
                <div class="mt-4 text-center">
                    <img src="../uploads/<?php echo $question['question_image']; ?>" 
                         class="img-fluid rounded" style="max-width: 300px;">
                    <p class="text-muted mt-2">
                        <i class="bi bi-image"></i> Click to enlarge
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </form>
        <?php else: ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle"></i>
                Question not found. Please contact your instructor.
            </div>
        <?php endif; ?>
        
        <!-- Exam Instructions -->
        <div class="card mt-4">
            <div class="card-header bg-light">
                <h6 class="mb-0">
                    <i class="bi bi-info-circle me-2"></i>Exam Instructions
                </h6>
            </div>
            <div class="card-body">
                <ul class="mb-0">
                    <li>Select an answer by clicking on the option</li>
                    <li>Answers are auto-saved when you select an option</li>
                    <li>Use the number grid above to navigate between questions</li>
                    <li>You can change your answer at any time before submitting</li>
                    <li>Submit only when you're sure you've answered all questions</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Exam Footer -->
    <div class="exam-footer">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <a href="active_exams.php" class="btn btn-outline-secondary"
                       onclick="return confirm('Are you sure you want to leave? Your progress will be saved.')">
                        <i class="bi bi-arrow-left me-1"></i> Exit Exam
                    </a>
                </div>
                <div class="col-md-4 text-center">
                    <div class="btn-group">
                        <?php if ($current_question > 1): ?>
                        <button type="submit" form="answerForm" name="prev_question" value="1" 
                                class="btn btn-outline-primary">
                            <i class="bi bi-chevron-left me-1"></i> Previous
                        </button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-primary" onclick="saveAnswer()">
                            <i class="bi bi-save me-1"></i> Save Answer
                        </button>
                        
                        <?php if ($current_question < $total_questions): ?>
                        <button type="submit" form="answerForm" name="next_question" value="1" 
                                class="btn btn-outline-primary">
                            Next <i class="bi bi-chevron-right ms-1"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4 text-end">
                    <button type="button" class="btn btn-warning me-2" onclick="markForReview()">
                        <i class="bi bi-flag me-1"></i> Mark for Review
                    </button>
                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#submitModal">
                        <i class="bi bi-send-check me-1"></i> Submit Exam
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Submit Exam Modal -->
    <div class="modal fade" id="submitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle me-2"></i>Submit Exam
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-shield-exclamation"></i>
                        <strong>Final Warning!</strong> Once submitted, you cannot change your answers.
                    </div>
                    
                    <p><strong>Exam Summary:</strong></p>
                    <div class="row text-center mb-3">
                        <div class="col-4">
                            <div class="card">
                                <div class="card-body py-2">
                                    <h5 class="mb-0"><?php echo $answered; ?></h5>
                                    <small class="text-muted">Answered</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="card">
                                <div class="card-body py-2">
                                    <h5 class="mb-0"><?php echo $total_questions - $answered; ?></h5>
                                    <small class="text-muted">Unanswered</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="card">
                                <div class="card-body py-2">
                                    <h5 class="mb-0" id="timeRemainingText"></h5>
                                    <small class="text-muted">Time Left</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <form id="submitForm" method="POST">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="confirm_submit" id="confirmSubmit" required>
                            <label class="form-check-label" for="confirmSubmit">
                                I confirm that I want to submit my exam answers
                            </label>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="submitExam()">
                        <i class="bi bi-send-check me-1"></i> Submit Exam
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Timer functionality
        let timeRemaining = <?php echo $time_remaining; ?>; // in seconds
        
        function updateTimer() {
            if (timeRemaining <= 0) {
                document.getElementById('timer').innerHTML = 'TIME EXPIRED';
                submitExam();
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
                timerElement.className = 'timer danger';
            } else if (timeRemaining < 600) { // Less than 10 minutes
                timerElement.className = 'timer warning';
            }
            
            // Update modal text
            const timeRemainingText = document.getElementById('timeRemainingText');
            if (timeRemainingText) {
                timeRemainingText.textContent = timerText;
            }
            
            timeRemaining--;
        }
        
        // Update timer every second
        setInterval(updateTimer, 1000);
        updateTimer(); // Initial call
        
        // Save answer function
        function saveAnswer() {
            const form = document.getElementById('answerForm');
            const formData = new FormData(form);
            formData.append('save_answer', '1');
            
            fetch('', {
                method: 'POST',
                body: formData
            }).then(response => {
                console.log('Answer saved at ' + new Date().toLocaleTimeString());
                
                // Update progress bar
                const answered = <?php echo $answered; ?> + 1;
                const total = <?php echo $total_questions; ?>;
                const progress = (answered / total) * 100;
                
                document.querySelector('.progress-bar').style.width = progress + '%';
                document.querySelector('.progress-bar').setAttribute('aria-valuenow', answered);
                document.querySelector('.progress-bar').nextElementSibling.textContent = 
                    answered + '/' + total + ' answered';
                
                // Update question status in navigation
                const currentBtn = document.querySelector('.question-nav-btn.current');
                currentBtn.classList.add('answered');
                
            }).catch(error => {
                console.error('Error saving answer:', error);
            });
        }
        
        // Auto-save on option selection
        document.querySelectorAll('input[name="answer"]').forEach(radio => {
            radio.addEventListener('change', function() {
                // Update visual selection
                document.querySelectorAll('.option-label').forEach(label => {
                    label.classList.remove('selected');
                });
                this.closest('.option-label').classList.add('selected');
                
                // Auto-save after a short delay
                setTimeout(saveAnswer, 500);
            });
        });
        
        // Mark for review function
        function markForReview() {
            const form = document.getElementById('answerForm');
            const formData = new FormData(form);
            formData.append('mark_review', '1');
            
            fetch('', {
                method: 'POST',
                body: formData
            }).then(response => {
                // Update question status in navigation
                const currentBtn = document.querySelector('.question-nav-btn.current');
                currentBtn.classList.add('review');
                alert('Question marked for review');
            });
        }
        
        // Submit exam function
        function submitExam() {
            if (!document.getElementById('confirmSubmit').checked) {
                alert('Please confirm that you want to submit the exam');
                return;
            }
            
            if (confirm('Are you sure you want to submit the exam?\n\nYou will not be able to change your answers after submission.')) {
                const form = document.getElementById('answerForm');
                const formData = new FormData(form);
                formData.append('submit_exam', '1');
                
                fetch('', {
                    method: 'POST',
                    body: formData
                }).then(response => {
                    window.location.href = 'submit_exam.php?attempt_id=<?php echo $attempt_id; ?>';
                });
            }
        }
        
        // Prevent accidental navigation
        window.onbeforeunload = function(e) {
            return 'You have unsaved changes. Are you sure you want to leave the exam?';
        };
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Number keys 1-4 for options A-D
            if (e.key >= '1' && e.key <= '4') {
                const optionIndex = parseInt(e.key) - 1;
                const options = document.querySelectorAll('input[name="answer"]');
                if (options[optionIndex]) {
                    options[optionIndex].checked = true;
                    options[optionIndex].dispatchEvent(new Event('change'));
                }
            }
            
            // Arrow keys for navigation
            if (e.key === 'ArrowLeft' && <?php echo $current_question; ?> > 1) {
                document.querySelector('button[name="prev_question"]').click();
            }
            
            if (e.key === 'ArrowRight' && <?php echo $current_question; ?> < <?php echo $total_questions; ?>) {
                document.querySelector('button[name="next_question"]').click();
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
                document.querySelector('[data-bs-target="#submitModal"]').click();
            }
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Highlight current question in navigation
            const currentQuestion = <?php echo $current_question; ?>;
            const navButtons = document.querySelectorAll('.question-nav-btn');
            navButtons.forEach((btn, index) => {
                if (index + 1 === currentQuestion) {
                    btn.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
            
            // Auto-save every 30 seconds
            setInterval(() => {
                if (document.querySelector('input[name="answer"]:checked')) {
                    saveAnswer();
                }
            }, 30000);
        });
    </script>
</body>
</html>