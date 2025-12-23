<?php
require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$attempt_id = intval($_GET['attempt_id']);

// Get attempt details
$attempt = mysqli_query($conn, "
    SELECT ea.*, e.exam_title, e.passing_score, e.exam_duration
    FROM exam_attempts ea 
    JOIN exams e ON ea.exam_id = e.exam_id 
    WHERE ea.attempt_id = $attempt_id 
    AND ea.student_id = $student_id
");

if (mysqli_num_rows($attempt) == 0) {
    header("Location: dashboard.php");
    exit();
}

$attempt_data = mysqli_fetch_assoc($attempt);

// Get answers with correct/incorrect status
$answers = mysqli_query($conn, "
    SELECT sa.*, q.question_text, q.option_a, q.option_b, q.option_c, q.option_d, 
           q.correct_answer, q.marks 
    FROM student_answers sa 
    JOIN questions q ON sa.question_id = q.question_id 
    WHERE sa.attempt_id = $attempt_id 
    ORDER BY sa.answer_id
");

$correct = 0;
$incorrect = 0;
$unanswered = 0;
$total_questions = mysqli_num_rows($answers);

while($answer = mysqli_fetch_assoc($answers)) {
    if ($answer['is_correct']) $correct++;
    elseif ($answer['selected_answer']) $incorrect++;
    else $unanswered++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Exam Result</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container mt-4">
        <div class="card">
            <div class="card-header bg-<?php echo $attempt_data['status'] == 'passed' ? 'success' : 'danger'; ?> text-white">
                <h3 class="mb-0">Exam Result: <?php echo $attempt_data['exam_title']; ?></h3>
            </div>
            <div class="card-body">
                <!-- Score Summary -->
                <div class="row mb-4">
                    <div class="col-md-3 text-center">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6>Score</h6>
                                <h2><?php echo $attempt_data['score']; ?>/<?php echo $attempt_data['total_marks']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6>Percentage</h6>
                                <h2 class="<?php echo $attempt_data['percentage'] >= $attempt_data['passing_score'] ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo number_format($attempt_data['percentage'], 2); ?>%
                                </h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6>Result</h6>
                                <h2>
                                    <span class="badge bg-<?php echo $attempt_data['status'] == 'passed' ? 'success' : 'danger'; ?>">
                                        <?php echo strtoupper($attempt_data['status']); ?>
                                    </span>
                                </h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 text-center">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6>Passing Score</h6>
                                <h2><?php echo $attempt_data['passing_score']; ?>%</h2>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Detailed Breakdown -->
                <div class="row mb-4">
                    <div class="col-md-12">
                        <h5>Question Breakdown</h5>
                        <div class="progress" style="height: 30px;">
                            <div class="progress-bar bg-success" style="width: <?php echo ($correct/$total_questions)*100; ?>%">
                                Correct: <?php echo $correct; ?>
                            </div>
                            <div class="progress-bar bg-danger" style="width: <?php echo ($incorrect/$total_questions)*100; ?>%">
                                Incorrect: <?php echo $incorrect; ?>
                            </div>
                            <div class="progress-bar bg-secondary" style="width: <?php echo ($unanswered/$total_questions)*100; ?>%">
                                Unanswered: <?php echo $unanswered; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Review Answers -->
                <h5>Review Your Answers</h5>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Question</th>
                                <th>Your Answer</th>
                                <th>Correct Answer</th>
                                <th>Result</th>
                                <th>Marks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            mysqli_data_seek($answers, 0);
                            $qno = 1;
                            while($answer = mysqli_fetch_assoc($answers)): 
                                $result_class = $answer['is_correct'] ? 'success' : ($answer['selected_answer'] ? 'danger' : 'secondary');
                                $result_text = $answer['is_correct'] ? 'Correct' : ($answer['selected_answer'] ? 'Wrong' : 'Not Answered');
                            ?>
                            <tr>
                                <td>Q<?php echo $qno; ?>: <?php echo substr($answer['question_text'], 0, 50); ?>...</td>
                                <td><?php echo strtoupper($answer['selected_answer'] ?: '-'); ?></td>
                                <td><?php echo strtoupper($answer['correct_answer']); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $result_class; ?>">
                                        <?php echo $result_text; ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if($answer['is_correct']): ?>
                                        <span class="text-success">+<?php echo $answer['marks']; ?></span>
                                    <?php else: ?>
                                        <span class="text-danger">0</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php $qno++; endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="text-center mt-4">
                    <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                    <a href="print_result.php?attempt_id=<?php echo $attempt_id; ?>" class="btn btn-info" target="_blank">Print Result</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>