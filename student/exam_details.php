<?php
require_once '../config/database.php';
requireRole(['student']);

$exam_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$student_id = $_SESSION['user_id'];

if (!$exam_id) {
    header('Location: available_exams.php');
    exit;
}

// Get exam details
$exam_sql = "SELECT 
    e.*, 
    qp.pool_name, 
    qp.subject,
    u.full_name as teacher_name,
    u.email as teacher_email,
    COUNT(DISTINCT q.question_id) as total_pool_questions
    FROM exams e
    JOIN question_pools qp ON e.pool_id = qp.pool_id
    JOIN users u ON e.created_by = u.user_id
    LEFT JOIN questions q ON qp.pool_id = q.pool_id
    WHERE e.exam_id = $exam_id
    AND e.status = 'active'";

$exam_result = mysqli_query($conn, $exam_sql);
$exam = mysqli_fetch_assoc($exam_result);

if (!$exam) {
    header('Location: available_exams.php?error=Exam not found');
    exit;
}

// Check if student is enrolled
$enrollment_sql = "SELECT * FROM enrollments 
                  WHERE student_id = $student_id 
                  AND exam_id = $exam_id";
$enrollment_result = mysqli_query($conn, $enrollment_sql);
$is_enrolled = mysqli_num_rows($enrollment_result) > 0;

// Get difficulty distribution
$difficulty_sql = "SELECT 
    difficulty, 
    COUNT(*) as count,
    SUM(marks) as total_marks
    FROM questions 
    WHERE pool_id = {$exam['pool_id']}
    GROUP BY difficulty";
$difficulty_result = mysqli_query($conn, $difficulty_sql);
$difficulty_stats = [];
while($row = mysqli_fetch_assoc($difficulty_result)) {
    $difficulty_stats[$row['difficulty']] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Exam Details: <?php echo htmlspecialchars($exam['exam_title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container mt-4">
        <nav aria-label="breadcrumb" class="mb-4">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="available_exams.php">Available Exams</a></li>
                <li class="breadcrumb-item active">Exam Details</li>
            </ol>
        </nav>
        
        <div class="row">
            <div class="col-lg-8">
                <div class="card shadow mb-4">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">
                            <i class="bi bi-info-circle me-2"></i>
                            <?php echo htmlspecialchars($exam['exam_title']); ?>
                        </h4>
                    </div>
                    <div class="card-body">
                        <?php if ($exam['exam_description']): ?>
                            <div class="mb-4">
                                <h5>Description</h5>
                                <p class="lead"><?php echo nl2br(htmlspecialchars($exam['exam_description'])); ?></p>
                            </div>
                        <?php endif; ?>
                        
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h5>Exam Information</h5>
                                <ul class="list-unstyled">
                                    <li class="mb-2">
                                        <i class="bi bi-book text-primary me-2"></i>
                                        <strong>Subject:</strong> <?php echo htmlspecialchars($exam['subject']); ?>
                                    </li>
                                    <li class="mb-2">
                                        <i class="bi bi-clock text-warning me-2"></i>
                                        <strong>Duration:</strong> <?php echo $exam['exam_duration']; ?> minutes
                                    </li>
                                    <li class="mb-2">
                                        <i class="bi bi-question-circle text-info me-2"></i>
                                        <strong>Questions:</strong> <?php echo $exam['total_questions']; ?> (from pool of <?php echo $exam['total_pool_questions']; ?>)
                                    </li>
                                    <li class="mb-2">
                                        <i class="bi bi-percent text-success me-2"></i>
                                        <strong>Passing Score:</strong> <?php echo $exam['passing_score']; ?>%
                                    </li>
                                </ul>
                            </div>
                            <div class="col-md-6">
                                <h5>Schedule</h5>
                                <ul class="list-unstyled">
                                    <li class="mb-2">
                                        <i class="bi bi-calendar-check text-success me-2"></i>
                                        <strong>Starts:</strong> <?php echo date('F j, Y, g:i a', strtotime($exam['start_date'])); ?>
                                    </li>
                                    <li class="mb-2">
                                        <i class="bi bi-calendar-x text-danger me-2"></i>
                                        <strong>Ends:</strong> <?php echo date('F j, Y, g:i a', strtotime($exam['end_date'])); ?>
                                    </li>
                                    <li class="mb-2">
                                        <i class="bi bi-person text-primary me-2"></i>
                                        <strong>Instructor:</strong> <?php echo htmlspecialchars($exam['teacher_name']); ?>
                                    </li>
                                    <?php if ($exam['teacher_email']): ?>
                                    <li>
                                        <i class="bi bi-envelope text-info me-2"></i>
                                        <strong>Contact:</strong> <?php echo htmlspecialchars($exam['teacher_email']); ?>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                        
                        <!-- Difficulty Stats -->
                        <div class="mb-4">
                            <h5>Question Difficulty Distribution</h5>
                            <div class="row">
                                <?php 
                                $difficulties = ['easy' => 'success', 'medium' => 'warning', 'hard' => 'danger'];
                                foreach($difficulties as $diff => $color): 
                                    $stats = $difficulty_stats[$diff] ?? ['count' => 0, 'total_marks' => 0];
                                ?>
                                <div class="col-md-4 mb-3">
                                    <div class="card border-<?php echo $color; ?>">
                                        <div class="card-body text-center">
                                            <span class="badge bg-<?php echo $color; ?> mb-2">
                                                <?php echo ucfirst($diff); ?>
                                            </span>
                                            <h3><?php echo $stats['count']; ?></h3>
                                            <small class="text-muted">Questions</small>
                                            <?php if ($stats['total_marks'] > 0): ?>
                                            <div class="mt-2">
                                                <small><strong><?php echo $stats['total_marks']; ?> marks</strong></small>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <!-- Instructions -->
                        <div class="alert alert-info">
                            <h5><i class="bi bi-exclamation-circle me-2"></i>Important Instructions</h5>
                            <ul class="mb-0">
                                <li>Ensure stable internet connection before starting</li>
                                <li>Allocate sufficient time to complete the exam</li>
                                <li>Read each question carefully before answering</li>
                                <li>Answers are auto-saved as you select them</li>
                                <li>Timer will continue even if you close the browser</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <!-- Action Card -->
                <div class="card shadow mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($is_enrolled): ?>
                            <div class="alert alert-success">
                                <i class="bi bi-check-circle me-2"></i>
                                You are enrolled in this exam
                            </div>
                            <a href="quiz.php?exam_id=<?php echo $exam_id; ?>" class="btn btn-primary btn-lg w-100 mb-3">
                                <i class="bi bi-play-circle me-2"></i> Start Exam Now
                            </a>
                        <?php else: ?>
                            <form method="POST" action="available_exams.php">
                                <input type="hidden" name="exam_id" value="<?php echo $exam_id; ?>">
                                <button type="submit" name="enroll_exam" class="btn btn-success btn-lg w-100 mb-3">
                                    <i class="bi bi-plus-circle me-2"></i> Enroll in Exam
                                </button>
                            </form>
                        <?php endif; ?>
                        
                        <a href="available_exams.php" class="btn btn-outline-secondary w-100 mb-3">
                            <i class="bi bi-arrow-left me-2"></i> Back to Exams
                        </a>
                        
                        <a href="active_exams.php" class="btn btn-outline-info w-100">
                            <i class="bi bi-file-earmark-text me-2"></i> View My Exams
                        </a>
                    </div>
                </div>
                
                <!-- Status Card -->
                <div class="card shadow">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Exam Status</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        $now = time();
                        $start = strtotime($exam['start_date']);
                        $end = strtotime($exam['end_date']);
                        
                        if ($now < $start) {
                            $days_left = ceil(($start - $now) / (60 * 60 * 24));
                            echo '<div class="alert alert-warning">';
                            echo '<i class="bi bi-calendar-week me-2"></i>';
                            echo "<strong>Upcoming Exam</strong><br>";
                            echo "Starts in $days_left day" . ($days_left != 1 ? 's' : '');
                            echo '</div>';
                        } elseif ($now > $end) {
                            echo '<div class="alert alert-danger">';
                            echo '<i class="bi bi-calendar-x me-2"></i>';
                            echo '<strong>Exam Ended</strong><br>';
                            echo 'This exam is no longer available';
                            echo '</div>';
                        } else {
                            $time_left = $end - $now;
                            $hours_left = floor($time_left / (60 * 60));
                            echo '<div class="alert alert-success">';
                            echo '<i class="bi bi-play-circle me-2"></i>';
                            echo '<strong>Active Now</strong><br>';
                            echo "Closes in $hours_left hour" . ($hours_left != 1 ? 's' : '');
                            echo '</div>';
                        }
                        ?>
                        
                        <div class="text-center mt-3">
                            <div class="mb-2">
                                <small class="text-muted">Exam Availability</small>
                            </div>
                            <div class="progress" style="height: 20px;">
                                <?php
                                $total_duration = $end - $start;
                                $elapsed = $now - $start;
                                $percentage = ($elapsed / $total_duration) * 100;
                                if ($percentage < 0) $percentage = 0;
                                if ($percentage > 100) $percentage = 100;
                                ?>
                                <div class="progress-bar" role="progressbar" 
                                     style="width: <?php echo $percentage; ?>%;"
                                     aria-valuenow="<?php echo $percentage; ?>" 
                                     aria-valuemin="0" 
                                     aria-valuemax="100">
                                    <?php echo round($percentage); ?>%
                                </div>
                            </div>
                            <small class="text-muted mt-2 d-block">
                                <?php echo date('M j', $start); ?> - <?php echo date('M j, Y', $end); ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>