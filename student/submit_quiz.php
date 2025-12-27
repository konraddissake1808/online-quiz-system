<?php
require_once '../config/database.php';
requireRole('student');

$attempt_id = isset($_GET['attempt_id']) ? intval($_GET['attempt_id']) : 0;

if (!$attempt_id) {
    header('Location: active_exams.php');
    exit;
}

$student_id = $_SESSION['user_id'];

// Verify attempt belongs to student
$attempt_sql = "SELECT ea.*, e.exam_title, e.passing_score
                FROM exam_attempts ea
                JOIN exams e ON ea.exam_id = e.exam_id
                WHERE ea.attempt_id = $attempt_id
                AND ea.student_id = $student_id";

$attempt_result = mysqli_query($conn, $attempt_sql);
$attempt = mysqli_fetch_assoc($attempt_result);

if (!$attempt) {
    header('Location: active_exams.php');
    exit;
}

// Calculate final score if not already calculated
if ($attempt['status'] == 'in_progress') {
    // Calculate score
    $score_sql = "SELECT 
        SUM(CASE WHEN sa.selected_answer = q.correct_answer THEN q.marks ELSE 0 END) as score,
        SUM(q.marks) as total_marks,
        COUNT(*) as total_questions
        FROM student_answers sa
        JOIN questions q ON sa.question_id = q.question_id
        WHERE sa.attempt_id = $attempt_id";

    $score_result = mysqli_query($conn, $score_sql);
    $score_data = mysqli_fetch_assoc($score_result);

    $score = $score_data['score'] ?? 0;
    $total_marks = $score_data['total_marks'] ?? 0;
    $total_questions = $score_data['total_questions'] ?? 0;
    $percentage = $total_marks > 0 ? ($score / $total_marks) * 100 : 0;

    // Update attempt
    $end_time = date('Y-m-d H:i:s');
    $update_sql = "UPDATE exam_attempts SET 
                   score = $score,
                   total_marks = $total_marks,
                   percentage = $percentage,
                   status = 'completed',
                   end_time = '$end_time'
                   WHERE attempt_id = $attempt_id";

    mysqli_query($conn, $update_sql);
    
    // Refresh attempt data
    $attempt_result = mysqli_query($conn, $attempt_sql);
    $attempt = mysqli_fetch_assoc($attempt_result);
}

$passed = $attempt['percentage'] >= $attempt['passing_score'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Quiz Results</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .result-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            max-width: 800px;
            width: 100%;
            animation: slideUp 0.5s ease;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .result-header {
            background: linear-gradient(135deg, <?php echo $passed ? '#1cc88a' : '#e74a3b'; ?> 0%, <?php echo $passed ? '#17a673' : '#be2617'; ?> 100%);
            color: white;
            padding: 40px;
            text-align: center;
        }
        
        .percentage-circle {
            width: 180px;
            height: 180px;
            border-radius: 50%;
            border: 10px solid rgba(255,255,255,0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
            font-size: 3rem;
            font-weight: bold;
            background: rgba(255,255,255,0.1);
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            padding: 30px;
        }
        
        .stat-card {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            border: 1px solid #e9ecef;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        
        .stat-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }
        
        .stat-card h3 {
            font-size: 2.2rem;
            margin: 10px 0;
        }
        
        .result-footer {
            padding: 30px;
            background: #f8f9fa;
            border-top: 1px solid #e9ecef;
            text-align: center;
        }
        
        .btn-custom {
            padding: 12px 30px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1.1rem;
            transition: all 0.3s;
        }
        
        .btn-custom:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .result-header {
                padding: 30px 20px;
            }
            
            .percentage-circle {
                width: 150px;
                height: 150px;
                font-size: 2.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="result-card">
        <div class="result-header">
            <div class="percentage-circle">
                <?php echo number_format($attempt['percentage'], 1); ?>%
            </div>
            <h1 class="mb-3">
                <i class="bi bi-<?php echo $passed ? 'check-circle' : 'x-circle'; ?> me-2"></i>
                <?php echo $passed ? 'Congratulations!' : 'Keep Trying!' ?>
            </h1>
            <p class="lead mb-0">
                You <?php echo $passed ? 'passed' : 'did not pass'; ?> the quiz: 
                <strong><?php echo htmlspecialchars($attempt['exam_title']); ?></strong>
            </p>
        </div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <i class="bi bi-check-circle-fill text-success"></i>
                <h3><?php echo $attempt['score']; ?>/<?php echo $attempt['total_marks']; ?></h3>
                <p class="text-muted mb-0">Marks Obtained</p>
            </div>
            
            <div class="stat-card">
                <i class="bi bi-percent text-primary"></i>
                <h3><?php echo $attempt['passing_score']; ?>%</h3>
                <p class="text-muted mb-0">Passing Score</p>
            </div>
            
            <div class="stat-card">
                <i class="bi bi-clock-fill text-warning"></i>
                <h3>
                    <?php 
                    $duration = strtotime($attempt['end_time']) - strtotime($attempt['start_time']);
                    echo floor($duration / 60) . ':' . str_pad($duration % 60, 2, '0', STR_PAD_LEFT);
                    ?>
                </h3>
                <p class="text-muted mb-0">Time Taken</p>
            </div>
            
            <div class="stat-card">
                <i class="bi bi-calendar-check-fill text-info"></i>
                <h3><?php echo date('M j, Y', strtotime($attempt['end_time'])); ?></h3>
                <p class="text-muted mb-0">Date Submitted</p>
            </div>
        </div>
        
        <div class="result-footer">
            <div class="row g-3">
                <div class="col-md-6">
                    <a href="active_exams.php" class="btn btn-primary btn-custom w-100">
                        <i class="bi bi-arrow-left me-2"></i> Back to Exams
                    </a>
                </div>
                <div class="col-md-6">
                    <a href="quiz_review.php?attempt_id=<?php echo $attempt_id; ?>" class="btn btn-outline-info btn-custom w-100">
                        <i class="bi bi-eye me-2"></i> Review Answers
                    </a>
                </div>
            </div>
            
            <div class="mt-4">
                <?php if ($passed): ?>
                    <div class="alert alert-success mb-0">
                        <i class="bi bi-trophy me-2"></i>
                        <strong>Well done!</strong> You successfully passed this quiz. Keep up the great work!
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-lightbulb me-2"></i>
                        <strong>Don't give up!</strong> Review your answers to learn from your mistakes.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Confetti effect for passing grade
        <?php if ($passed): ?>
        setTimeout(() => {
            createConfetti();
        }, 1000);
        
        function createConfetti() {
            const colors = ['#1cc88a', '#4e73df', '#f6c23e', '#e74a3b', '#36b9cc'];
            const confettiCount = 100;
            
            for (let i = 0; i < confettiCount; i++) {
                const confetti = document.createElement('div');
                confetti.style.position = 'fixed';
                confetti.style.width = '10px';
                confetti.style.height = '10px';
                confetti.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.borderRadius = '50%';
                confetti.style.left = Math.random() * 100 + 'vw';
                confetti.style.top = '-20px';
                confetti.style.opacity = '0.8';
                confetti.style.zIndex = '9999';
                document.body.appendChild(confetti);
                
                // Animation
                const animation = confetti.animate([
                    { transform: 'translateY(0) rotate(0deg)', opacity: 1 },
                    { transform: `translateY(${window.innerHeight + 20}px) rotate(${Math.random() * 360}deg)`, opacity: 0 }
                ], {
                    duration: 2000 + Math.random() * 3000,
                    easing: 'cubic-bezier(0.215, 0.610, 0.355, 1)'
                });
                
                animation.onfinish = () => confetti.remove();
            }
        }
        <?php endif; ?>
        
        // Auto-redirect after 15 seconds
        setTimeout(() => {
            window.location.href = 'active_exams.php?success=Quiz submitted successfully!';
        }, 15000);
    </script>
</body>
</html>