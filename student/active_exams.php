<?php
require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Check if student is taking an exam
$current_attempt_id = isset($_GET['attempt_id']) ? intval($_GET['attempt_id']) : 0;

// Handle exam start
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['start_exam'])) {
        $exam_id = intval($_POST['exam_id']);
        
        // Check if already enrolled
        $enrollment_sql = "SELECT * FROM enrollments 
                          WHERE student_id = $student_id 
                          AND exam_id = $exam_id 
                          AND status = 'enrolled'";
        $enrollment_result = mysqli_query($conn, $enrollment_sql);
        
        if (mysqli_num_rows($enrollment_result) == 0) {
            $error = "You are not enrolled in this exam!";
        } else {
            // Check max attempts
            $exam_sql = "SELECT e.*, 
                        (SELECT COUNT(*) FROM exam_attempts 
                         WHERE exam_id = e.exam_id AND student_id = $student_id) as previous_attempts
                        FROM exams e WHERE e.exam_id = $exam_id";
            $exam_result = mysqli_query($conn, $exam_sql);
            $exam = mysqli_fetch_assoc($exam_result);
            
            $max_attempts = 1; // Default
            if ($exam['allow_retake'] ?? 0) {
                $max_attempts = $exam['max_attempts'] ?? 3;
            }
            
            if ($exam['previous_attempts'] >= $max_attempts) {
                $error = "You have reached the maximum attempts for this exam!";
            } else {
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
                } else {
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
                        $error = "Error starting exam: " . mysqli_error($conn);
                    }
                }
            }
        }
    }
    
    // Handle quick actions
    if (isset($_POST['enroll_exam'])) {
        $exam_id = intval($_POST['exam_id']);
        // Check for existing enrollment
        $check_sql = "SELECT * FROM enrollments WHERE student_id = $student_id AND exam_id = $exam_id";
        $check_res = mysqli_query($conn, $check_sql);
        if (mysqli_num_rows($check_res) == 0) {
            $insert_sql = "INSERT INTO enrollments (student_id, exam_id, enrolled_at, status) 
                           VALUES ($student_id, $exam_id, NOW(), 'enrolled')";
            if (mysqli_query($conn, $insert_sql)) {
                $success = "Successfully enrolled in exam!";
            } else {
                $error = "Error enrolling: " . mysqli_error($conn);
            }
        } else {
            $row = mysqli_fetch_assoc($check_res);
            if ($row['status'] !== 'enrolled') {
                $update_sql = "UPDATE enrollments SET status = 'enrolled', enrolled_at = NOW() 
                               WHERE student_id = $student_id AND exam_id = $exam_id";
                if (mysqli_query($conn, $update_sql)) {
                    $success = "Successfully re-enrolled in exam!";
                } else {
                    $error = "Error re-enrolling: " . mysqli_error($conn);
                }
            } else {
                $error = "You are already enrolled in this exam!";
            }
        }
    }

    // Handle quick actions
    if (isset($_POST['unenroll_exam'])) {
        $exam_id = intval($_POST['exam_id']);
        $delete_sql = "DELETE FROM enrollments 
                      WHERE student_id = $student_id 
                      AND exam_id = $exam_id";
        
        if (mysqli_query($conn, $delete_sql)) {
            $success = "Successfully unenrolled from exam!";
        } else {
            $error = "Error unenrolling: " . mysqli_error($conn);
        }
    }
}

// Get active exams for this student (enrolled and active)
$active_exams_sql = "SELECT 
    e.exam_id,
    e.exam_title,
    e.exam_description,
    e.exam_duration,
    e.passing_score,
    e.start_date,
    e.end_date,
    e.total_questions,
    qp.pool_name,
    qp.subject,
    u.full_name as teacher_name,
    en.enrolled_at,
    en.status as enrollment_status,
    (SELECT COUNT(*) FROM exam_attempts ea 
     WHERE ea.exam_id = e.exam_id AND ea.student_id = $student_id) as attempt_count,
    (SELECT status FROM exam_attempts ea 
     WHERE ea.exam_id = e.exam_id AND ea.student_id = $student_id 
     ORDER BY ea.start_time DESC LIMIT 1) as last_attempt_status,
    (SELECT percentage FROM exam_attempts ea 
     WHERE ea.exam_id = e.exam_id AND ea.student_id = $student_id 
     ORDER BY ea.start_time DESC LIMIT 1) as last_score
FROM exams e
LEFT JOIN question_pools qp ON e.pool_id = qp.pool_id
LEFT JOIN users u ON e.created_by = u.user_id
LEFT JOIN enrollments en ON e.exam_id = en.exam_id AND en.student_id = $student_id
WHERE e.status = 'active'
AND e.start_date <= NOW()
AND e.end_date >= NOW()
ORDER BY e.start_date ASC";

$active_exams_result = mysqli_query($conn, $active_exams_sql);

// Get upcoming exams
$upcoming_exams_sql = "SELECT 
    e.exam_id,
    e.exam_title,
    e.exam_duration,
    e.start_date,
    e.end_date,
    qp.subject,
    u.full_name as teacher_name,
    en.enrolled_at
FROM exams e
LEFT JOIN question_pools qp ON e.pool_id = qp.pool_id
LEFT JOIN users u ON e.created_by = u.user_id
LEFT JOIN enrollments en ON e.exam_id = en.exam_id AND en.student_id = $student_id
WHERE e.status = 'active'
AND e.start_date > NOW()
AND en.status = 'enrolled'
ORDER BY e.start_date ASC";

$upcoming_exams_result = mysqli_query($conn, $upcoming_exams_sql);

// Get completed exams
$completed_exams_sql = "SELECT 
    e.exam_id,
    e.exam_title,
    e.exam_duration,
    e.start_date,
    e.end_date,
    e.passing_score,
    qp.subject,
    u.full_name as teacher_name,
    ea.score,
    ea.total_marks,
    ea.percentage,
    ea.status as attempt_status,
    ea.end_time as submitted_at
FROM exam_attempts ea
JOIN exams e ON ea.exam_id = e.exam_id
LEFT JOIN question_pools qp ON e.pool_id = qp.pool_id
LEFT JOIN users u ON e.created_by = u.user_id
WHERE ea.student_id = $student_id
AND ea.status = 'completed'
ORDER BY ea.end_time DESC
LIMIT 10";

$completed_exams_result = mysqli_query($conn, $completed_exams_sql);

// Check for in-progress exams
$in_progress_sql = "SELECT 
    ea.attempt_id,
    e.exam_id,
    e.exam_title,
    e.exam_duration,
    ea.start_time,
    TIMESTAMPDIFF(MINUTE, ea.start_time, NOW()) as minutes_elapsed
FROM exam_attempts ea
JOIN exams e ON ea.exam_id = e.exam_id
WHERE ea.student_id = $student_id
AND ea.status = 'in_progress'
LIMIT 1";

$in_progress_result = mysqli_query($conn, $in_progress_sql);
$in_progress_exam = mysqli_fetch_assoc($in_progress_result);

// Get exam statistics
$stats_sql = "SELECT 
    COUNT(DISTINCT ea.exam_id) as total_exams_taken,
    COUNT(*) as total_attempts,
    AVG(ea.percentage) as average_score,
    MAX(ea.percentage) as highest_score,
    SUM(CASE WHEN ea.percentage >= e.passing_score THEN 1 ELSE 0 END) as passed_exams
FROM exam_attempts ea
JOIN exams e ON ea.exam_id = e.exam_id
WHERE ea.student_id = $student_id
AND ea.status = 'completed'";

$stats_result = mysqli_query($conn, $stats_sql);
$stats = mysqli_fetch_assoc($stats_result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Exams - Student Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        .exam-card {
            border-left: 4px solid #4e73df;
            transition: all 0.3s;
        }
        .exam-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .exam-card.active {
            border-left-color: #28a745;
        }
        .exam-card.upcoming {
            border-left-color: #ffc107;
        }
        .exam-card.completed {
            border-left-color: #6c757d;
        }
        .status-badge {
            position: absolute;
            top: -10px;
            right: 10px;
        }
        .progress-circle {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 14px;
            position: relative;
        }
        .progress-circle.passed {
            background: #d4edda;
            color: #155724;
        }
        .progress-circle.failed {
            background: #f8d7da;
            color: #721c24;
        }
        .countdown-timer {
            font-family: monospace;
            font-size: 1.5rem;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 5px;
            text-align: center;
        }
        .quick-stats {
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .stat-card {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid mt-4">
        <!-- Messages -->
        <?php if (!empty($success)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- In-progress Exam Warning -->
        <?php if ($in_progress_exam): 
            $remaining_time = $in_progress_exam['exam_duration'] - $in_progress_exam['minutes_elapsed'];
            if ($remaining_time > 0):
        ?>
            <div class="alert alert-warning alert-dismissible fade show">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-clock-history me-2"></i>
                        <strong>Exam in Progress!</strong> You have an ongoing exam: 
                        <strong><?php echo htmlspecialchars($in_progress_exam['exam_title']); ?></strong>
                        <br>
                        <small>Time remaining: <?php echo $remaining_time; ?> minutes</small>
                    </div>
                    <div>
                        <a href="take_exam.php?attempt_id=<?php echo $in_progress_exam['attempt_id']; ?>" 
                           class="btn btn-sm btn-warning">
                            <i class="bi bi-play-circle me-1"></i> Resume Exam
                        </a>
                    </div>
                </div>
            </div>
        <?php 
            endif;
        endif; 
        ?>
        
        <!-- Page Header -->
        <div class="d-sm-flex align-items-center justify-content-between mb-4">
            <div>
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="bi bi-file-earmark-text me-2"></i>
                    My Exams
                </h1>
                <p class="text-muted">View and take your assigned exams</p>
            </div>
            <div>
                <a href="exam_results.php" class="btn btn-outline-primary">
                    <i class="bi bi-bar-chart me-1"></i> View Results
                </a>
                <a href="enrolled_courses.php" class="btn btn-outline-secondary">
                    <i class="bi bi-book me-1"></i> My Courses
                </a>
            </div>
        </div>
        
        <!-- Quick Statistics -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card border-left-primary">
                    <div class="stat-icon text-primary">
                        <i class="bi bi-file-earmark-text"></i>
                    </div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                        <?php echo mysqli_num_rows($active_exams_result); ?>
                    </div>
                    <div class="text-xs font-weight-bold text-primary text-uppercase">
                        Active Exams
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card border-left-success">
                    <div class="stat-icon text-success">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                        <?php echo $stats['passed_exams'] ?? 0; ?>
                    </div>
                    <div class="text-xs font-weight-bold text-success text-uppercase">
                        Exams Passed
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card border-left-info">
                    <div class="stat-icon text-info">
                        <i class="bi bi-graph-up"></i>
                    </div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                        <?php echo number_format($stats['average_score'] ?? 0, 1); ?>%
                    </div>
                    <div class="text-xs font-weight-bold text-info text-uppercase">
                        Average Score
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stat-card border-left-warning">
                    <div class="stat-icon text-warning">
                        <i class="bi bi-trophy"></i>
                    </div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                        <?php echo number_format($stats['highest_score'] ?? 0, 1); ?>%
                    </div>
                    <div class="text-xs font-weight-bold text-warning text-uppercase">
                        Highest Score
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <!-- Active Exams Section -->
            <div class="col-lg-8">
                <!-- Active Exams -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-play-circle me-2"></i>Active Exams
                        </h6>
                        <span class="badge bg-primary">
                            <?php echo mysqli_num_rows($active_exams_result); ?> Available
                        </span>
                    </div>
                    <div class="card-body">
                        <?php if (mysqli_num_rows($active_exams_result) > 0): ?>
                            <?php while($exam = mysqli_fetch_assoc($active_exams_result)): 
                                $attempt_count = $exam['attempt_count'] ?? 0;
                                $last_score = $exam['last_score'] ?? 0;
                                $last_status = $exam['last_attempt_status'] ?? '';
                                $can_retake = $attempt_count == 0 || $last_status == 'completed';
                            ?>
                            <div class="exam-card active card mb-3">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <h5 class="card-title mb-1">
                                                <?php echo htmlspecialchars($exam['exam_title']); ?>
                                                <small class="text-muted">(<?php echo htmlspecialchars($exam['subject']); ?>)</small>
                                            </h5>
                                            <p class="card-text text-muted mb-2">
                                                <i class="bi bi-person me-1"></i><?php echo htmlspecialchars($exam['teacher_name']); ?> |
                                                <i class="bi bi-question-circle me-1"></i><?php echo $exam['total_questions']; ?> Questions |
                                                <i class="bi bi-clock me-1"></i><?php echo $exam['exam_duration']; ?> minutes
                                            </p>
                                            <div class="row">
                                                <div class="col-md-4">
                                                    <small class="text-muted">
                                                        <i class="bi bi-calendar-check me-1"></i>
                                                        Starts: <?php echo date('M d, Y H:i', strtotime($exam['start_date'])); ?>
                                                    </small>
                                                </div>
                                                <div class="col-md-4">
                                                    <small class="text-muted">
                                                        <i class="bi bi-calendar-x me-1"></i>
                                                        Ends: <?php echo date('M d, Y H:i', strtotime($exam['end_date'])); ?>
                                                    </small>
                                                </div>
                                                <div class="col-md-4">
                                                    <small class="text-muted">
                                                        <i class="bi bi-percent me-1"></i>
                                                        Passing: <?php echo $exam['passing_score']; ?>%
                                                    </small>
                                                </div>
                                            </div>
                                            
                                            <?php if ($exam['exam_description']): ?>
                                                <div class="mt-2">
                                                    <small class="text-muted">
                                                        <i class="bi bi-info-circle me-1"></i>
                                                        <?php echo htmlspecialchars(substr($exam['exam_description'], 0, 150)); ?>
                                                        <?php if (strlen($exam['exam_description']) > 150): ?>...<?php endif; ?>
                                                    </small>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <!-- Attempt History -->
                                            <?php if ($attempt_count > 0): ?>
                                                <div class="mt-3">
                                                    <small class="text-muted">
                                                        <i class="bi bi-history me-1"></i>
                                                        Previous Attempts: <?php echo $attempt_count; ?>
                                                        <?php if ($last_status == 'completed'): ?>
                                                            | Last Score: 
                                                            <span class="<?php echo $last_score >= $exam['passing_score'] ? 'text-success' : 'text-danger'; ?>">
                                                                <?php echo number_format($last_score, 1); ?>%
                                                            </span>
                                                        <?php endif; ?>
                                                    </small>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end ms-3">
                                            <?php $is_enrolled = ($exam['enrollment_status'] === 'enrolled'); ?>
                                            <?php if ($is_enrolled): ?>
                                                <?php if ($can_retake): ?>
                                                    <form method="POST" class="mb-2">
                                                        <input type="hidden" name="exam_id" value="<?php echo $exam['exam_id']; ?>">
                                                        <button type="submit" name="start_exam" class="btn btn-primary btn-sm">
                                                            <i class="bi bi-play-fill me-1"></i>
                                                            <?php echo $attempt_count > 0 ? 'Retake Exam' : 'Start Exam'; ?>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">
                                                        <i class="bi bi-hourglass-split"></i> In Progress
                                                    </span>
                                                <?php endif; ?>                                  
                                                <form method="POST" onsubmit="return confirm('Are you sure you want to unenroll from this exam?');">
                                                    <input type="hidden" name="exam_id" value="<?php echo $exam['exam_id']; ?>">
                                                    <button type="submit" name="unenroll_exam" class="btn btn-outline-danger btn-sm mt-2">
                                                        <i class="bi bi-x-circle"></i> Unenroll
                                                    </button>
                                                </form>
                                                <div class="mt-2">
                                                    <small class="text-muted">
                                                        <i class="bi bi-calendar-event"></i>
                                                        Enrolled: <?php echo date('M d', strtotime($exam['enrolled_at'])); ?>
                                                    </small>
                                                </div>
                                            <?php else: ?>
                                                <!-- In active_exams.php, replace the Start Exam button with: -->
                                            <a href="quiz.php?exam_id=<?php echo $exam['exam_id']; ?>" 
                                            class="btn btn-primary btn-sm mb-2"
                                            onclick="return confirm('Start <?php echo htmlspecialchars($exam['exam_title']); ?>?')">
                                                <i class="bi bi-play-fill me-1"></i>
                                                <?php echo $attempt_count > 0 ? 'Retake Quiz' : 'Start Quiz'; ?>
                                            </a>
                                                <div class="mt-2">
                                                    <small class="text-muted">Not enrolled</small>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="bi bi-file-earmark-text display-1 text-muted"></i>
                                <h5 class="mt-3 text-muted">No Active Exams</h5>
                                <p class="text-muted">You don't have any active exams at the moment.</p>
                                <a href="available_exams.php" class="btn btn-primary">
                                    <i class="bi bi-search me-1"></i> Browse Available Exams
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Completed Exams -->
                <div class="card shadow">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-check-circle me-2"></i>Recently Completed Exams
                        </h6>
                    </div>
                    <div class="card-body">
                        <?php if (mysqli_num_rows($completed_exams_result) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Exam</th>
                                            <th>Subject</th>
                                            <th>Score</th>
                                            <th>Status</th>
                                            <th>Submitted</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($exam = mysqli_fetch_assoc($completed_exams_result)): 
                                            $passing_score = isset($exam['passing_score']) ? floatval($exam['passing_score']) : 0;
                                            $passed = (floatval($exam['percentage']) >= $passing_score);
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($exam['exam_title']); ?></strong>
                                                <br>
                                                <small class="text-muted">by <?php echo htmlspecialchars($exam['teacher_name']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($exam['subject']); ?></td>
                                            <td>
                                                <div class="progress-circle <?php echo $passed ? 'passed' : 'failed'; ?>">
                                                    <?php echo number_format($exam['percentage'], 1); ?>%
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $passed ? 'success' : 'danger'; ?>">
                                                    <?php echo $passed ? 'Passed' : 'Failed'; ?>
                                                </span>
                                                <br>
                                                <small><?php echo $exam['score']; ?>/<?php echo $exam['total_marks']; ?> marks</small>
                                            </td>
                                            <td>
                                                <small>
                                                    <?php echo date('M d, Y', strtotime($exam['submitted_at'])); ?><br>
                                                    <?php echo date('H:i', strtotime($exam['submitted_at'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <a href="exam_review.php?attempt_id=<?php 
                                                    // Need to get attempt_id - for now, we'll pass exam_id
                                                    echo $exam['exam_id']; ?>" 
                                                   class="btn btn-sm btn-outline-info">
                                                    <i class="bi bi-eye"></i> Review
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="text-center mt-3">
                                <a href="exam_results.php" class="btn btn-outline-primary">
                                    <i class="bi bi-bar-chart me-1"></i> View All Results
                                </a>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-check-circle display-4 text-muted"></i>
                                <p class="text-muted mt-3">No completed exams yet</p>
                                <p class="text-muted">Complete an exam to see your results here</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Sidebar -->
            <div class="col-lg-4">
                <!-- Upcoming Exams -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-calendar-week me-2"></i>Upcoming Exams
                        </h6>
                    </div>
                    <div class="card-body" style="max-height: 300px; overflow-y: auto;">
                        <?php if (mysqli_num_rows($upcoming_exams_result) > 0): ?>
                            <?php while($exam = mysqli_fetch_assoc($upcoming_exams_result)): 
                                $days_left = floor((strtotime($exam['start_date']) - time()) / (60 * 60 * 24));
                            ?>
                            <div class="exam-card upcoming mb-3 p-3 border rounded">
                                <h6 class="mb-1"><?php echo htmlspecialchars($exam['exam_title']); ?></h6>
                                <p class="mb-1 text-muted">
                                    <small>
                                        <i class="bi bi-clock me-1"></i><?php echo $exam['exam_duration']; ?> min |
                                        <i class="bi bi-book me-1"></i><?php echo htmlspecialchars($exam['subject']); ?>
                                    </small>
                                </p>
                                <div class="d-flex justify-content-between align-items-center">
                                    <small class="text-muted">
                                        <i class="bi bi-calendar-event me-1"></i>
                                        <?php echo date('M d, H:i', strtotime($exam['start_date'])); ?>
                                    </small>
                                    <span class="badge bg-<?php echo $days_left <= 1 ? 'danger' : ($days_left <= 3 ? 'warning' : 'info'); ?>">
                                        <?php echo $days_left == 0 ? 'Tomorrow' : ($days_left == 1 ? '1 day' : "$days_left days"); ?>
                                    </span>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-calendar-week display-4 text-muted"></i>
                                <p class="text-muted mt-3">No upcoming exams</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-lightning me-2"></i>Quick Actions
                        </h6>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="available_exams.php" class="btn btn-outline-primary">
                                <i class="bi bi-search me-2"></i> Browse Available Exams
                            </a>
                            <a href="enrolled_courses.php" class="btn btn-outline-success">
                                <i class="bi bi-book me-2"></i> My Courses
                            </a>
                            <a href="exam_results.php" class="btn btn-outline-info">
                                <i class="bi bi-bar-chart me-2"></i> Performance Analytics
                            </a>
                            <button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#instructionsModal">
                                <i class="bi bi-info-circle me-2"></i> Exam Instructions
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Exam Tips -->
                <div class="card shadow">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-lightbulb me-2"></i>Exam Tips
                        </h6>
                    </div>
                    <div class="card-body">
                        <ul class="list-unstyled mb-0">
                            <li class="mb-2">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                <small>Read all questions carefully before answering</small>
                            </li>
                            <li class="mb-2">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                <small>Manage your time - don't spend too long on one question</small>
                            </li>
                            <li class="mb-2">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                <small>Review your answers before submitting</small>
                            </li>
                            <li class="mb-2">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                <small>Ensure stable internet connection during exam</small>
                            </li>
                            <li class="mb-2">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                <small>Don't refresh or close the browser during exam</small>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Instructions Modal -->
    <div class="modal fade" id="instructionsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-info-circle me-2"></i>Exam Instructions
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="bi bi-exclamation-triangle"></i>
                        Please read these instructions carefully before starting any exam.
                    </div>
                    
                    <h6>General Guidelines:</h6>
                    <ul>
                        <li>Ensure you have a stable internet connection</li>
                        <li>Use a supported browser (Chrome, Firefox, Edge)</li>
                        <li>Do not refresh or close the browser during exam</li>
                        <li>Time will continue to count even if you close the browser</li>
                    </ul>
                    
                    <h6>During Exam:</h6>
                    <ul>
                        <li>Read each question carefully before answering</li>
                        <li>You can navigate between questions using next/previous buttons</li>
                        <li>Mark questions for review if unsure</li>
                        <li>Timer will show remaining time</li>
                        <li>Exam auto-submits when time expires</li>
                    </ul>
                    
                    <h6>After Exam:</h6>
                    <ul>
                        <li>Review your answers before submitting</li>
                        <li>Once submitted, you cannot change answers</li>
                        <li>Results may be shown immediately or later, depending on exam settings</li>
                        <li>You can review completed exams from "Recently Completed" section</li>
                    </ul>
                    
                    <div class="alert alert-warning">
                        <i class="bi bi-shield-exclamation"></i>
                        <strong>Warning:</strong> Any attempt to cheat or violate exam rules will result in immediate disqualification.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-refresh page every 60 seconds to check for new exams
        setTimeout(function() {
            location.reload();
        }, 60000);
        
        // Check for in-progress exams and show warning
        function checkInProgressExams() {
            fetch('check_in_progress.php')
                .then(response => response.json())
                .then(data => {
                    if (data.has_in_progress) {
                        const warningDiv = document.createElement('div');
                        warningDiv.className = 'alert alert-warning alert-dismissible fade show';
                        warningDiv.innerHTML = `
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <i class="bi bi-clock-history me-2"></i>
                                    <strong>Exam in Progress!</strong> You have an ongoing exam.
                                </div>
                                <div>
                                    <a href="take_exam.php?attempt_id=${data.attempt_id}" 
                                       class="btn btn-sm btn-warning">
                                        <i class="bi bi-play-circle me-1"></i> Resume Exam
                                    </a>
                                </div>
                            </div>
                        `;
                        document.querySelector('.container-fluid').prepend(warningDiv);
                    }
                });
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Check for in-progress exams
            checkInProgressExams();
            
            // Add countdown to upcoming exams
            const upcomingCards = document.querySelectorAll('.exam-card.upcoming');
            upcomingCards.forEach(card => {
                const startDateStr = card.querySelector('small.text-muted')?.textContent;
                if (startDateStr) {
                    // Parse date and add countdown
                    // Implementation depends on date format
                }
            });
            
            // Add exam search functionality
            const searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'form-control mb-3';
            searchInput.placeholder = 'Search active exams...';
            searchInput.onkeyup = function() {
                const filter = this.value.toLowerCase();
                const exams = document.querySelectorAll('.exam-card.active');
                
                exams.forEach(exam => {
                    const text = exam.textContent.toLowerCase();
                    exam.style.display = text.includes(filter) ? '' : 'none';
                });
            };
            
            // Insert search bar
            const activeExamsSection = document.querySelector('.card.shadow.mb-4 .card-body');
            if (activeExamsSection && activeExamsSection.querySelector('.exam-card')) {
                activeExamsSection.prepend(searchInput);
            }
        });
        
        // Confirm before unenrolling
        document.querySelectorAll('form[onsubmit*="unenroll"]').forEach(form => {
            form.onsubmit = function(e) {
                if (!confirm('Are you sure you want to unenroll from this exam?\n\nYou will need to be re-enrolled by your teacher to take it again.')) {
                    e.preventDefault();
                    return false;
                }
                return true;
            };
        });
        
        // Confirm before starting exam
        document.querySelectorAll('button[name="start_exam"]').forEach(button => {
            button.onclick = function(e) {
                const examTitle = this.closest('.exam-card').querySelector('.card-title')?.textContent;
                const attemptCount = this.closest('.exam-card').querySelector('.text-muted')?.textContent.match(/Previous Attempts: (\d+)/);
                
                let message = `Start "${examTitle.trim()}"?`;
                if (attemptCount && attemptCount[1] > 0) {
                    message += `\n\nThis will be attempt ${parseInt(attemptCount[1]) + 1}.`;
                }
                
                message += '\n\nEnsure you have:\n• Stable internet connection\n• Enough time to complete\n• No interruptions';
                
                if (!confirm(message)) {
                    e.preventDefault();
                    return false;
                }
                return true;
            };
        });
    </script>
</body>
</html>