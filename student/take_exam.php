<?php
require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$exam_id = intval($_GET['exam_id']);

// Check exam validity
$exam_query = mysqli_query($conn, "
    SELECT e.*, p.pool_name 
    FROM exams e 
    JOIN question_pools p ON e.pool_id = p.pool_id 
    WHERE e.exam_id = $exam_id 
    AND e.status = 'active'
    AND NOW() BETWEEN e.start_date AND e.end_date
");

if (mysqli_num_rows($exam_query) == 0) {
    header("Location: exams.php?error=invalid_exam");
    exit();
}

$exam = mysqli_fetch_assoc($exam_query);

// Check if already attempted
$attempt = mysqli_query($conn, "
    SELECT * FROM exam_attempts 
    WHERE student_id = $student_id AND exam_id = $exam_id 
    AND status = 'completed'
");

if (mysqli_num_rows($attempt) > 0) {
    header("Location: view_result.php?exam_id=$exam_id");
    exit();
}

// Check if enrolled
$enrolled = mysqli_query($conn, "
    SELECT * FROM enrollments 
    WHERE student_id = $student_id AND exam_id = $exam_id
");

if (mysqli_num_rows($enrolled) == 0) {
    // Auto-enroll student
    mysqli_query($conn, "INSERT INTO enrollments (student_id, exam_id) VALUES ($student_id, $exam_id)");
}

// Start new attempt or resume existing
$current_attempt = mysqli_query($conn, "
    SELECT * FROM exam_attempts 
    WHERE student_id = $student_id AND exam_id = $exam_id 
    AND status = 'in_progress'
");

if (mysqli_num_rows($current_attempt) == 0) {
    // Create new attempt
    mysqli_query($conn, "
        INSERT INTO exam_attempts (student_id, exam_id, start_time, status) 
        VALUES ($student_id, $exam_id, NOW(), 'in_progress')
    ");
    $attempt_id = mysqli_insert_id($conn);
    
    // Get random questions from pool
    $questions = mysqli_query($conn, "
        SELECT question_id FROM questions 
        WHERE pool_id = {$exam['pool_id']} 
        ORDER BY RAND() 
        LIMIT {$exam['total_questions']}
    ");
    
    // Initialize student answers
    while($q = mysqli_fetch_assoc($questions)) {
        mysqli_query($conn, "
            INSERT INTO student_answers (attempt_id, question_id) 
            VALUES ($attempt_id, {$q['question_id']})
        ");
    }
} else {
    $attempt = mysqli_fetch_assoc($current_attempt);
    $attempt_id = $attempt['attempt_id'];
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Save answers
    foreach ($_POST as $key => $value) {
        if (strpos($key, 'answer_') === 0) {
            $qid = str_replace('answer_', '', $key);
            $selected = mysqli_real_escape_string($conn, $value);
            
            // Update answer
            mysqli_query($conn, "
                UPDATE student_answers 
                SET selected_answer = '$selected' 
                WHERE attempt_id = $attempt_id AND question_id = $qid
            ");
        }
    }
    
    if (isset($_POST['submit_exam'])) {
        // Calculate score
        $result = mysqli_query($conn, "
            SELECT sa.*, q.correct_answer, q.marks 
            FROM student_answers sa 
            JOIN questions q ON sa.question_id = q.question_id 
            WHERE sa.attempt_id = $attempt_id
        ");
        
        $score = 0;
        $total_marks = 0;
        
        while($row = mysqli_fetch_assoc($result)) {
            $total_marks += $row['marks'];
            if ($row['selected_answer'] == $row['correct_answer']) {
                $score += $row['marks'];
                mysqli_query($conn, "
                    UPDATE student_answers 
                    SET is_correct = 1 
                    WHERE answer_id = {$row['answer_id']}
                ");
            }
        }
        
        $percentage = ($score / $total_marks) * 100;
        $status = $percentage >= $exam['passing_score'] ? 'passed' : 'failed';
        
        // Update attempt
        mysqli_query($conn, "
            UPDATE exam_attempts 
            SET end_time = NOW(), score = $score, total_marks = $total_marks, 
                percentage = $percentage, status = 'completed' 
            WHERE attempt_id = $attempt_id
        ");
        
        header("Location: view_result.php?attempt_id=$attempt_id");
        exit();
    }
}

// Get questions for this attempt
$questions = mysqli_query($conn, "
    SELECT q.*, sa.selected_answer 
    FROM questions q 
    JOIN student_answers sa ON q.question_id = sa.question_id 
    WHERE sa.attempt_id = $attempt_id 
    ORDER BY q.question_id
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Take Exam: <?php echo $exam['exam_title']; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .timer {
            position: fixed;
            top: 70px;
            right: 20px;
            background: #dc3545;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            font-size: 1.2em;
            font-weight: bold;
            z-index: 1000;
        }
        .question-navigation {
            position: fixed;
            left: 20px;
            top: 100px;
            background: white;
            padding: 15px;
            border-radius: 5px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            max-height: 80vh;
            overflow-y: auto;
        }
        .question-box {
            margin-bottom: 30px;
            padding: 20px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            background: #fff;
        }
        .answered {
            background-color: #d1e7dd !important;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="timer" id="timer">
        Time Remaining: <span id="time"><?php echo $exam['exam_duration']; ?>:00</span>
    </div>
    
    <div class="question-navigation">
        <h6>Questions</h6>
        <div class="d-flex flex-wrap" style="gap: 5px; max-width: 200px;">
            <?php 
            $qno = 1;
            mysqli_data_seek($questions, 0);
            while($question = mysqli_fetch_assoc($questions)): 
                $answered = !empty($question['selected_answer']) ? 'answered' : '';
            ?>
            <a href="#q<?php echo $qno; ?>" class="btn btn-sm btn-outline-primary <?php echo $answered; ?>" 
               style="width: 35px; height: 35px; padding: 0;">
                <?php echo $qno; ?>
            </a>
            <?php $qno++; endwhile; ?>
        </div>
        <div class="mt-3">
            <small><span class="badge bg-success">●</span> Answered</small><br>
            <small><span class="badge bg-secondary">●</span> Unanswered</small>
        </div>
    </div>
    
    <div class="container mt-5" style="max-width: 800px; margin-left: 250px;">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h3><?php echo $exam['exam_title']; ?></h3>
                <p class="mb-0">From pool: <?php echo $exam['pool_name']; ?> | 
                    Questions: <?php echo $exam['total_questions']; ?> | 
                    Duration: <?php echo $exam['exam_duration']; ?> minutes</p>
            </div>
            
            <form method="POST" id="examForm">
                <div class="card-body">
                    <?php 
                    $qno = 1;
                    mysqli_data_seek($questions, 0);
                    while($question = mysqli_fetch_assoc($questions)): 
                    ?>
                    <div class="question-box" id="q<?php echo $qno; ?>">
                        <h5>Question <?php echo $qno; ?> (<?php echo $question['marks']; ?> mark<?php echo $question['marks'] > 1 ? 's' : ''; ?>)</h5>
                        <p class="lead"><?php echo $question['question_text']; ?></p>
                        
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" 
                                   name="answer_<?php echo $question['question_id']; ?>" 
                                   id="q<?php echo $qno; ?>_a" value="a"
                                   <?php echo ($question['selected_answer'] == 'a') ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="q<?php echo $qno; ?>_a">
                                A. <?php echo $question['option_a']; ?>
                            </label>
                        </div>
                        
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" 
                                   name="answer_<?php echo $question['question_id']; ?>" 
                                   id="q<?php echo $qno; ?>_b" value="b"
                                   <?php echo ($question['selected_answer'] == 'b') ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="q<?php echo $qno; ?>_b">
                                B. <?php echo $question['option_b']; ?>
                            </label>
                        </div>
                        
                        <?php if(!empty($question['option_c'])): ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" 
                                   name="answer_<?php echo $question['question_id']; ?>" 
                                   id="q<?php echo $qno; ?>_c" value="c"
                                   <?php echo ($question['selected_answer'] == 'c') ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="q<?php echo $qno; ?>_c">
                                C. <?php echo $question['option_c']; ?>
                            </label>
                        </div>
                        <?php endif; ?>
                        
                        <?php if(!empty($question['option_d'])): ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" 
                                   name="answer_<?php echo $question['question_id']; ?>" 
                                   id="q<?php echo $qno; ?>_d" value="d"
                                   <?php echo ($question['selected_answer'] == 'd') ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="q<?php echo $qno; ?>_d">
                                D. <?php echo $question['option_d']; ?>
                            </label>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php $qno++; endwhile; ?>
                    
                    <div class="text-center mt-4">
                        <button type="submit" name="save_progress" class="btn btn-info">Save Progress</button>
                        <button type="submit" name="submit_exam" class="btn btn-success" 
                                onclick="return confirm('Are you sure you want to submit? You cannot retake this exam.')">
                            Submit Exam
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Timer functionality
        let totalMinutes = <?php echo $exam['exam_duration']; ?>;
        let timeRemaining = totalMinutes * 60; // in seconds
        
        function updateTimer() {
            let minutes = Math.floor(timeRemaining / 60);
            let seconds = timeRemaining % 60;
            
            document.getElementById('time').textContent = 
                minutes.toString().padStart(2, '0') + ':' + 
                seconds.toString().padStart(2, '0');
            
            if (timeRemaining <= 0) {
                document.getElementById('examForm').submit();
            } else {
                timeRemaining--;
                setTimeout(updateTimer, 1000);
            }
        }
        
        // Start timer
        updateTimer();
        
        // Update navigation when answers are selected
        document.querySelectorAll('input[type="radio"]').forEach(radio => {
            radio.addEventListener('change', function() {
                let questionNum = this.name.match(/\d+/)[0];
                let navBtn = document.querySelector(`a[href="#q${questionNum}"]`);
                navBtn.classList.add('answered');
                navBtn.classList.remove('btn-outline-primary');
                navBtn.classList.add('btn-success');
            });
        });
        
        // Auto-save every 30 seconds
        setInterval(() => {
            fetch('auto_save.php', {
                method: 'POST',
                body: new FormData(document.getElementById('examForm'))
            });
        }, 30000);
        
        // Prevent accidental navigation
        window.onbeforeunload = function(e) {
            return 'Your exam progress will be lost if you leave this page.';
        };
    </script>
</body>
</html>