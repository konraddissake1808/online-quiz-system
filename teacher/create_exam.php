<?php
require_once '../config/database.php';
requireRole('teacher');

// Add logSystemActivity function if it doesn't exist
if (!function_exists('logSystemActivity')) {
    function logSystemActivity($action_type, $description, $user_id = null, $severity = 'info', $related_id = null, $related_table = null) {
        global $conn;
        
        $user_id = $user_id ?? ($_SESSION['user_id'] ?? null);
        $username = $_SESSION['username'] ?? 'system';
        $user_type = $_SESSION['user_type'] ?? 'system';
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        $stmt = mysqli_prepare($conn, 
            "INSERT INTO system_logs (user_id, user_type, username, action_type, action_description, 
             ip_address, user_agent, related_id, related_table, severity) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'issssssiss', 
                $user_id, $user_type, $username, $action_type, $description, 
                $ip_address, $user_agent, $related_id, $related_table, $severity);
            mysqli_stmt_execute($stmt);
            return mysqli_insert_id($conn);
        }
        return false;
    }
}

$success = '';
$error = '';
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

// Get user's question pools (only show pools created by this teacher/admin)
if ($_SESSION['user_type'] == 'admin') {
    $pools_sql = "SELECT qp.*, u.username as creator_name, 
                  COUNT(q.question_id) as question_count
                  FROM question_pools qp 
                  LEFT JOIN users u ON qp.created_by = u.user_id 
                  LEFT JOIN questions q ON qp.pool_id = q.pool_id
                  GROUP BY qp.pool_id
                  ORDER BY qp.created_at DESC";
} else {
    $pools_sql = "SELECT qp.*, u.username as creator_name,
                  COUNT(q.question_id) as question_count
                  FROM question_pools qp 
                  LEFT JOIN users u ON qp.created_by = u.user_id 
                  LEFT JOIN questions q ON qp.pool_id = q.pool_id
                  WHERE qp.created_by = {$_SESSION['user_id']}
                  GROUP BY qp.pool_id
                  ORDER BY qp.created_at DESC";
}

$pools_result = mysqli_query($conn, $pools_sql);
$all_pools = []; // Store pools in array to avoid infinite loops
while($pool = mysqli_fetch_assoc($pools_result)) {
    $all_pools[] = $pool;
}

// Get courses for exam assignment (only if teacher/admin)
$courses_sql = "SELECT c.*, u.full_name as instructor_name 
                FROM courses c 
                LEFT JOIN users u ON c.instructor_id = u.user_id 
                WHERE c.status = 'active'";
if ($_SESSION['user_type'] != 'admin') {
    $courses_sql .= " AND (c.instructor_id = {$_SESSION['user_id']} OR c.instructor_id IS NULL)";
}
$courses_result = mysqli_query($conn, $courses_sql);
$all_courses = [];
while($course = mysqli_fetch_assoc($courses_result)) {
    $all_courses[] = $course;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['create_exam']) || isset($_POST['update_exam'])) {
        $exam_title = mysqli_real_escape_string($conn, $_POST['exam_title']);
        $exam_description = mysqli_real_escape_string($conn, $_POST['exam_description']);
        $pool_id = intval($_POST['pool_id']);
        $total_questions = intval($_POST['total_questions']);
        $exam_duration = intval($_POST['exam_duration']);
        $passing_score = intval($_POST['passing_score']);
        $start_date = mysqli_real_escape_string($conn, $_POST['start_date']);
        $end_date = mysqli_real_escape_string($conn, $_POST['end_date']);
        $status = mysqli_real_escape_string($conn, $_POST['status']);
        $course_id = !empty($_POST['course_id']) ? intval($_POST['course_id']) : NULL;
        $randomize_questions = isset($_POST['randomize_questions']) ? 1 : 0;
        $show_results_immediately = isset($_POST['show_results_immediately']) ? 1 : 0;
        $allow_retake = isset($_POST['allow_retake']) ? 1 : 0;
        $max_attempts = isset($_POST['allow_retake']) ? intval($_POST['max_attempts']) : 1;
        
        // Get question count in the pool
        $pool_count_sql = "SELECT COUNT(*) as count FROM questions WHERE pool_id = $pool_id";
        $pool_count_result = mysqli_query($conn, $pool_count_sql);
        $pool_count = mysqli_fetch_assoc($pool_count_result)['count'];
        
        if ($total_questions > $pool_count) {
            $error = "Cannot select more questions ($total_questions) than available in pool ($pool_count)";
        } else {
            // Check if we're updating or creating
            if ($exam_id > 0 && isset($_POST['update_exam'])) {
                // Update existing exam
                $update_sql = "UPDATE exams SET 
                              exam_title = '$exam_title',
                              exam_description = '$exam_description',
                              pool_id = $pool_id,
                              total_questions = $total_questions,
                              exam_duration = $exam_duration,
                              passing_score = $passing_score,
                              start_date = '$start_date',
                              end_date = '$end_date',
                              status = '$status',
                              updated_at = NOW()
                              WHERE exam_id = $exam_id";
                
                if (mysqli_query($conn, $update_sql)) {
                    $success = "Exam updated successfully!";
                    logSystemActivity('exam_updated', "Updated exam: $exam_title", $_SESSION['user_id'], 'info', $exam_id, 'exams');
                } else {
                    $error = "Error updating exam: " . mysqli_error($conn);
                }
            } else {
                // Create new exam
                $insert_sql = "INSERT INTO exams (exam_title, exam_description, pool_id, total_questions, 
                              exam_duration, passing_score, start_date, end_date, status, created_by) 
                              VALUES ('$exam_title', '$exam_description', $pool_id, $total_questions, 
                              $exam_duration, $passing_score, '$start_date', '$end_date', '$status', {$_SESSION['user_id']})";
                
                if (mysqli_query($conn, $insert_sql)) {
                    $exam_id = mysqli_insert_id($conn);
                    $success = "Exam created successfully! Exam ID: $exam_id";
                    logSystemActivity('exam_created', "Created new exam: $exam_title", $_SESSION['user_id'], 'info', $exam_id, 'exams');
                    
                    // Link exam to course if specified
                    if ($course_id) {
                        $link_sql = "UPDATE exams SET course_id = $course_id WHERE exam_id = $exam_id";
                        mysqli_query($conn, $link_sql);
                    }
                } else {
                    $error = "Error creating exam: " . mysqli_error($conn);
                }
            }
        }
    } elseif (isset($_POST['delete_exam'])) {
        $exam_id_to_delete = intval($_POST['exam_id']);
        
        // Check if exam has attempts
        $attempts_sql = "SELECT COUNT(*) as attempts FROM exam_attempts WHERE exam_id = $exam_id_to_delete";
        $attempts_result = mysqli_query($conn, $attempts_sql);
        $attempts = mysqli_fetch_assoc($attempts_result)['attempts'];
        
        if ($attempts > 0) {
            $error = "Cannot delete exam that has attempts. Please archive it instead.";
        } else {
            $delete_sql = "DELETE FROM exams WHERE exam_id = $exam_id_to_delete";
            if (mysqli_query($conn, $delete_sql)) {
                $success = "Exam deleted successfully!";
                logSystemActivity('exam_deleted', "Deleted exam ID: $exam_id_to_delete", $_SESSION['user_id'], 'warning', $exam_id_to_delete, 'exams');
                header("Location: create_exam.php");
                exit;
            } else {
                $error = "Error deleting exam: " . mysqli_error($conn);
            }
        }
    } elseif (isset($_POST['duplicate_exam'])) {
        // Duplicate an existing exam
        $source_exam_id = intval($_POST['exam_id']);
        $new_title = mysqli_real_escape_string($conn, $_POST['duplicate_title']);
        
        // Get source exam details
        $source_sql = "SELECT * FROM exams WHERE exam_id = $source_exam_id";
        $source_result = mysqli_query($conn, $source_sql);
        $source_exam = mysqli_fetch_assoc($source_result);
        
        if ($source_exam) {
            $insert_sql = "INSERT INTO exams (exam_title, exam_description, pool_id, total_questions, 
                          exam_duration, passing_score, start_date, end_date, status, created_by) 
                          VALUES ('$new_title', '{$source_exam['exam_description']}', {$source_exam['pool_id']}, 
                          {$source_exam['total_questions']}, {$source_exam['exam_duration']}, 
                          {$source_exam['passing_score']}, 
                          DATE_ADD(NOW(), INTERVAL 7 DAY), 
                          DATE_ADD(NOW(), INTERVAL 14 DAY), 
                          'draft', {$_SESSION['user_id']})";
            
            if (mysqli_query($conn, $insert_sql)) {
                $new_exam_id = mysqli_insert_id($conn);
                $success = "Exam duplicated successfully! New Exam ID: $new_exam_id";
                logSystemActivity('exam_duplicated', "Duplicated exam from ID: $source_exam_id to ID: $new_exam_id", $_SESSION['user_id'], 'info', $new_exam_id, 'exams');
                header("Location: create_exam.php?exam_id=$new_exam_id");
                exit;
            } else {
                $error = "Error duplicating exam: " . mysqli_error($conn);
            }
        }
    }
}

// Get exam details if editing
$edit_exam = null;
if ($exam_id > 0) {
    $edit_sql = "SELECT e.*, qp.pool_name, qp.subject, u.username as creator_name, 
                 COUNT(q.question_id) as pool_question_count
                 FROM exams e
                 LEFT JOIN question_pools qp ON e.pool_id = qp.pool_id
                 LEFT JOIN users u ON e.created_by = u.user_id
                 LEFT JOIN questions q ON qp.pool_id = q.pool_id
                 WHERE e.exam_id = $exam_id";
    
    if ($_SESSION['user_type'] != 'admin') {
        $edit_sql .= " AND e.created_by = {$_SESSION['user_id']}";
    }
    $edit_sql .= " GROUP BY e.exam_id";
    
    $edit_result = mysqli_query($conn, $edit_sql);
    $edit_exam = mysqli_fetch_assoc($edit_result);
    
    if (!$edit_exam && $exam_id > 0) {
        $error = "Exam not found or you don't have permission to edit it!";
    }
}

// Get all exams for listing
if ($_SESSION['user_type'] == 'admin') {
    $exams_sql = "SELECT e.*, qp.pool_name, u.username as creator_name, 
                  COUNT(DISTINCT ea.attempt_id) as attempt_count,
                  COUNT(DISTINCT en.enrollment_id) as enrollment_count
                  FROM exams e
                  LEFT JOIN question_pools qp ON e.pool_id = qp.pool_id
                  LEFT JOIN users u ON e.created_by = u.user_id
                  LEFT JOIN exam_attempts ea ON e.exam_id = ea.exam_id
                  LEFT JOIN enrollments en ON e.exam_id = en.exam_id
                  GROUP BY e.exam_id
                  ORDER BY e.created_at DESC";
} else {
    $exams_sql = "SELECT e.*, qp.pool_name, u.username as creator_name,
                  COUNT(DISTINCT ea.attempt_id) as attempt_count,
                  COUNT(DISTINCT en.enrollment_id) as enrollment_count
                  FROM exams e
                  LEFT JOIN question_pools qp ON e.pool_id = qp.pool_id
                  LEFT JOIN users u ON e.created_by = u.user_id
                  LEFT JOIN exam_attempts ea ON e.exam_id = ea.exam_id
                  LEFT JOIN enrollments en ON e.exam_id = en.exam_id
                  WHERE e.created_by = {$_SESSION['user_id']}
                  GROUP BY e.exam_id
                  ORDER BY e.created_at DESC";
}

$exams_result = mysqli_query($conn, $exams_sql);
$all_exams = [];
while($exam = mysqli_fetch_assoc($exams_result)) {
    $all_exams[] = $exam;
}

// Get statistics
if ($_SESSION['user_type'] == 'admin') {
    $total_exams_sql = "SELECT COUNT(*) as count FROM exams";
    $active_exams_sql = "SELECT COUNT(*) as count FROM exams WHERE status = 'active'";
} else {
    $total_exams_sql = "SELECT COUNT(*) as count FROM exams WHERE created_by = {$_SESSION['user_id']}";
    $active_exams_sql = "SELECT COUNT(*) as count FROM exams WHERE status = 'active' AND created_by = {$_SESSION['user_id']}";
}

$total_result = mysqli_query($conn, $total_exams_sql);
$total_exams = mysqli_fetch_assoc($total_result)['count'];

$active_result = mysqli_query($conn, $active_exams_sql);
$active_exams = mysqli_fetch_assoc($active_result)['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo $edit_exam ? 'Edit Exam' : 'Create New Exam'; ?> - Online Exam System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        .exam-card {
            border-left: 4px solid #4e73df;
            transition: transform 0.2s;
        }
        .exam-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .status-draft { border-left-color: #6c757d; }
        .status-active { border-left-color: #28a745; }
        .status-completed { border-left-color: #dc3545; }
        .pool-option {
            padding: 10px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            margin-bottom: 10px;
            cursor: pointer;
        }
        .pool-option:hover {
            background-color: #f8f9fa;
        }
        .pool-option.selected {
            background-color: #e7f1ff;
            border-color: #4e73df;
        }
        .question-counter {
            position: absolute;
            top: -10px;
            right: -10px;
            background: #4e73df;
            color: white;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }
        .table-hover tbody tr:hover {
            background-color: rgba(78, 115, 223, 0.05);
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
        
        <div class="row">
            <div class="col-lg-8">
                <!-- Exam Form -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-file-earmark-text me-2"></i>
                            <?php echo $edit_exam ? 'Edit Exam' : 'Create New Exam'; ?>
                        </h6>
                        <?php if ($edit_exam): ?>
                            <span class="badge bg-<?php echo $edit_exam['status'] == 'active' ? 'success' : ($edit_exam['status'] == 'draft' ? 'secondary' : 'danger'); ?>">
                                <?php echo ucfirst($edit_exam['status']); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="examForm">
                            <input type="hidden" name="exam_id" value="<?php echo $exam_id; ?>">
                            
                            <div class="row">
                                <div class="col-md-8 mb-3">
                                    <label class="form-label">Exam Title *</label>
                                    <input type="text" class="form-control" name="exam_title" required 
                                           value="<?php echo $edit_exam ? htmlspecialchars($edit_exam['exam_title']) : ''; ?>"
                                           placeholder="Enter exam title">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Status *</label>
                                    <select class="form-select" name="status" required>
                                        <option value="draft" <?php echo ($edit_exam && $edit_exam['status'] == 'draft') ? 'selected' : ''; ?>>Draft</option>
                                        <option value="active" <?php echo ($edit_exam && $edit_exam['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                                        <option value="completed" <?php echo ($edit_exam && $edit_exam['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Exam Description</label>
                                <textarea class="form-control" name="exam_description" rows="2" 
                                          placeholder="Describe the exam objectives, topics covered, etc."><?php echo $edit_exam ? htmlspecialchars($edit_exam['exam_description']) : ''; ?></textarea>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Select Question Pool *</label>
                                    <select class="form-select" name="pool_id" id="poolSelect" required onchange="updateQuestionCount()">
                                        <option value="">-- Select Question Pool --</option>
                                        <?php foreach($all_pools as $pool): 
                                            $selected = ($edit_exam && $edit_exam['pool_id'] == $pool['pool_id']) ? 'selected' : '';
                                        ?>
                                            <option value="<?php echo $pool['pool_id']; ?>" 
                                                    data-question-count="<?php echo $pool['question_count']; ?>"
                                                    <?php echo $selected; ?>>
                                                <?php echo htmlspecialchars($pool['pool_name']); ?> 
                                                (<?php echo htmlspecialchars($pool['subject']); ?>)
                                                - <?php echo $pool['question_count']; ?> questions
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="poolInfo" class="form-text mt-2" style="display: none;">
                                        Pool contains <span id="questionCount">0</span> questions
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Number of Questions *</label>
                                    <input type="number" class="form-control" name="total_questions" id="totalQuestions" 
                                           min="1" max="100" required 
                                           value="<?php echo $edit_exam ? $edit_exam['total_questions'] : 10; ?>">
                                    <div class="form-text" id="questionWarning" style="color: #dc3545; display: none;">
                                        Exceeds pool capacity!
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Exam Duration (minutes) *</label>
                                    <input type="number" class="form-control" name="exam_duration" 
                                           min="5" max="300" required 
                                           value="<?php echo $edit_exam ? $edit_exam['exam_duration'] : 60; ?>">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Passing Score (%) *</label>
                                    <input type="number" class="form-control" name="passing_score" 
                                           min="0" max="100" required 
                                           value="<?php echo $edit_exam ? $edit_exam['passing_score'] : 50; ?>">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Course (Optional)</label>
                                    <select class="form-select" name="course_id">
                                        <option value="">-- Not linked to course --</option>
                                        <?php foreach($all_courses as $course): 
                                            $selected = ($edit_exam && isset($edit_exam['course_id']) && $edit_exam['course_id'] == $course['course_id']) ? 'selected' : '';
                                        ?>
                                            <option value="<?php echo $course['course_id']; ?>" <?php echo $selected; ?>>
                                                <?php echo htmlspecialchars($course['course_code']); ?> - 
                                                <?php echo htmlspecialchars($course['course_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Start Date & Time *</label>
                                    <input type="datetime-local" class="form-control" name="start_date" required 
                                           value="<?php echo $edit_exam ? date('Y-m-d\TH:i', strtotime($edit_exam['start_date'])) : date('Y-m-d\TH:i', strtotime('+1 hour')); ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">End Date & Time *</label>
                                    <input type="datetime-local" class="form-control" name="end_date" required 
                                           value="<?php echo $edit_exam ? date('Y-m-d\TH:i', strtotime($edit_exam['end_date'])) : date('Y-m-d\TH:i', strtotime('+1 week')); ?>">
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="randomize_questions" id="randomizeQuestions"
                                           <?php echo $edit_exam && isset($edit_exam['randomize_questions']) && $edit_exam['randomize_questions'] ? 'checked' : 'checked'; ?>>
                                    <label class="form-check-label" for="randomizeQuestions">
                                        Randomize question order for each student
                                    </label>
                                </div>
                                
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="show_results_immediately" id="showResults"
                                           <?php echo $edit_exam && isset($edit_exam['show_results_immediately']) && $edit_exam['show_results_immediately'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="showResults">
                                        Show results immediately after submission
                                    </label>
                                </div>
                                
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="allow_retake" id="allowRetake"
                                           <?php echo $edit_exam && isset($edit_exam['allow_retake']) && $edit_exam['allow_retake'] ? 'checked' : ''; ?>
                                           onchange="toggleMaxAttempts()">
                                    <label class="form-check-label" for="allowRetake">
                                        Allow students to retake exam
                                    </label>
                                </div>
                                
                                <div id="maxAttemptsContainer" style="display: none; margin-top: 10px; margin-left: 20px;">
                                    <label class="form-label">Maximum Attempts</label>
                                    <input type="number" class="form-control w-50" name="max_attempts" min="1" max="10" value="3">
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between mt-4">
                                <div>
                                    <a href="create_exam.php" class="btn btn-secondary">
                                        <i class="bi bi-x-circle me-1"></i> Cancel
                                    </a>
                                    <?php if ($edit_exam): ?>
                                        <button type="button" class="btn btn-warning ms-2" data-bs-toggle="modal" data-bs-target="#duplicateModal">
                                            <i class="bi bi-copy me-1"></i> Duplicate
                                        </button>
                                        <button type="button" class="btn btn-danger ms-2" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                            <i class="bi bi-trash me-1"></i> Delete
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <?php if ($edit_exam): ?>
                                        <button type="submit" name="update_exam" class="btn btn-primary">
                                            <i class="bi bi-save me-1"></i> Update Exam
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="create_exam" class="btn btn-primary">
                                            <i class="bi bi-plus-circle me-1"></i> Create Exam
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Quick Stats -->
                <div class="row">
                    <div class="col-md-4">
                        <div class="card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                            Total Exams</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_exams; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-file-earmark-text fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card border-left-success shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                            Active Exams</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $active_exams; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-play-circle fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card border-left-warning shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                            Available Pools</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                                            <?php echo count($all_pools); ?>
                                        </div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-collection fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <!-- Available Question Pools -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-collection me-2"></i>Available Question Pools
                        </h6>
                    </div>
                    <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                        <?php if (count($all_pools) > 0): ?>
                            <?php foreach($all_pools as $pool): ?>
                                <div class="pool-option <?php echo ($edit_exam && $edit_exam['pool_id'] == $pool['pool_id']) ? 'selected' : ''; ?>" 
                                     onclick="selectPool(<?php echo $pool['pool_id']; ?>, <?php echo $pool['question_count']; ?>)">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($pool['pool_name']); ?></h6>
                                            <p class="text-muted mb-1">
                                                <small>
                                                    <i class="bi bi-book me-1"></i><?php echo htmlspecialchars($pool['subject']); ?> |
                                                    <i class="bi bi-person me-1"></i><?php echo htmlspecialchars($pool['creator_name']); ?>
                                                </small>
                                            </p>
                                        </div>
                                        <div class="position-relative">
                                            <span class="badge bg-<?php echo $pool['question_count'] > 0 ? 'success' : 'danger'; ?>">
                                                <?php echo $pool['question_count']; ?> Q
                                            </span>
                                        </div>
                                    </div>
                                    <small class="text-muted">
                                        Created: <?php echo date('M d, Y', strtotime($pool['created_at'])); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-collection display-4 text-muted"></i>
                                <p class="text-muted mt-3">No question pools available</p>
                                <a href="pool.php" class="btn btn-sm btn-primary">
                                    <i class="bi bi-plus-circle me-1"></i> Create Pool
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer">
                        <a href="pool.php" class="btn btn-sm btn-outline-primary w-100">
                            <i class="bi bi-plus-circle me-1"></i> Manage All Pools
                        </a>
                    </div>
                </div>
                
                <!-- Recent Exams -->
                <div class="card shadow">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <i class="bi bi-clock-history me-2"></i>Recent Exams
                        </h6>
                    </div>
                    <div class="card-body" style="max-height: 300px; overflow-y: auto;">
                        <?php if (count($all_exams) > 0): ?>
                            <?php 
                            $recent_exams = array_slice($all_exams, 0, 5); // Get first 5 exams
                            foreach($recent_exams as $exam): 
                                $status_class = $exam['status'] == 'active' ? 'text-success' : 
                                              ($exam['status'] == 'draft' ? 'text-secondary' : 'text-danger');
                            ?>
                                <div class="mb-3 pb-3 border-bottom">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1">
                                                <a href="?exam_id=<?php echo $exam['exam_id']; ?>" class="text-decoration-none">
                                                    <?php echo htmlspecialchars(substr($exam['exam_title'], 0, 30)); ?>
                                                    <?php echo strlen($exam['exam_title']) > 30 ? '...' : ''; ?>
                                                </a>
                                            </h6>
                                            <p class="mb-1">
                                                <small class="text-muted">
                                                    <i class="bi bi-collection me-1"></i><?php echo htmlspecialchars($exam['pool_name']); ?>
                                                </small>
                                            </p>
                                        </div>
                                        <div class="text-end">
                                            <small class="<?php echo $status_class; ?>">
                                                <?php echo ucfirst($exam['status']); ?>
                                            </small>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo $exam['attempt_count']; ?> attempts
                                            </small>
                                        </div>
                                    </div>
                                    <small class="text-muted">
                                        <i class="bi bi-calendar me-1"></i>
                                        <?php echo date('M d', strtotime($exam['start_date'])); ?> - 
                                        <?php echo date('M d', strtotime($exam['end_date'])); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-file-earmark-text display-4 text-muted"></i>
                                <p class="text-muted mt-3">No exams created yet</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- All Exams Table -->
        <div class="card shadow mt-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">
                    <i class="bi bi-list-ul me-2"></i>All Exams
                </h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="examsTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Title</th>
                                <th>Pool</th>
                                <th>Questions</th>
                                <th>Duration</th>
                                <th>Dates</th>
                                <th>Status</th>
                                <th>Attempts</th>
                                <th>Created By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($all_exams) > 0): ?>
                                <?php foreach($all_exams as $exam): 
                                    $status_badge = $exam['status'] == 'active' ? 'success' : 
                                                  ($exam['status'] == 'draft' ? 'secondary' : 'danger');
                                ?>
                                <tr>
                                    <td><?php echo $exam['exam_id']; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars(substr($exam['exam_title'], 0, 30)); ?></strong>
                                        <?php if (strlen($exam['exam_title']) > 30): ?>
                                            <span title="<?php echo htmlspecialchars($exam['exam_title']); ?>">...</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($exam['pool_name']); ?></td>
                                    <td><?php echo $exam['total_questions']; ?></td>
                                    <td><?php echo $exam['exam_duration']; ?> min</td>
                                    <td>
                                        <small>
                                            <?php echo date('M d', strtotime($exam['start_date'])); ?><br>
                                            to <?php echo date('M d', strtotime($exam['end_date'])); ?>
                                        </small>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $status_badge; ?>">
                                            <?php echo ucfirst($exam['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-info"><?php echo $exam['attempt_count']; ?></span>
                                        <small class="text-muted d-block"><?php echo $exam['enrollment_count']; ?> enrolled</small>
                                    </td>
                                    <td><?php echo htmlspecialchars($exam['creator_name']); ?></td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <a href="?exam_id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-warning" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="exam_results.php?exam_id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-info" title="View Results">
                                                <i class="bi bi-bar-chart"></i>
                                            </a>
                                            <a href="enroll_students.php?exam_id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-success" title="Enroll Students">
                                                <i class="bi bi-people"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="text-center py-4">
                                        <i class="bi bi-file-earmark-text display-4 text-muted"></i>
                                        <p class="text-muted mt-3">No exams found</p>
                                        <a href="create_exam.php" class="btn btn-primary">
                                            <i class="bi bi-plus-circle me-1"></i> Create Your First Exam
                                        </a>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="exam_id" value="<?php echo $exam_id; ?>">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger">
                            <i class="bi bi-exclamation-triangle me-2"></i>Confirm Delete
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger">
                            <i class="bi bi-trash"></i>
                            <strong>Warning!</strong> This will permanently delete the exam:
                            <br><br>
                            <strong><?php echo htmlspecialchars($edit_exam['exam_title'] ?? ''); ?></strong>
                            <br><br>
                            This action cannot be undone!
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_exam" class="btn btn-danger">Delete Exam</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Duplicate Exam Modal -->
    <div class="modal fade" id="duplicateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="exam_id" value="<?php echo $exam_id; ?>">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-copy me-2"></i>Duplicate Exam
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i>
                            This will create a copy of the current exam with a new title.
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">New Exam Title *</label>
                            <input type="text" class="form-control" name="duplicate_title" required 
                                   value="<?php echo $edit_exam ? 'Copy of ' . htmlspecialchars($edit_exam['exam_title']) : ''; ?>">
                        </div>
                        
                        <p class="text-muted">
                            The duplicated exam will be set to "Draft" status with dates set to one week from now.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="duplicate_exam" class="btn btn-primary">Duplicate Exam</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        // Initialize date pickers
        flatpickr("input[type=datetime-local]", {
            enableTime: true,
            dateFormat: "Y-m-d H:i",
            minDate: "today",
            time_24hr: true
        });
        
        // Update question count when pool is selected
        function updateQuestionCount() {
            const poolSelect = document.getElementById('poolSelect');
            const selectedOption = poolSelect.options[poolSelect.selectedIndex];
            const questionCount = selectedOption.dataset.questionCount || 0;
            const totalQuestions = document.getElementById('totalQuestions');
            
            document.getElementById('poolInfo').style.display = 'block';
            document.getElementById('questionCount').textContent = questionCount;
            
            // Set max attribute
            totalQuestions.max = questionCount;
            
            // Show warning if needed
            if (parseInt(totalQuestions.value) > parseInt(questionCount)) {
                document.getElementById('questionWarning').style.display = 'block';
            } else {
                document.getElementById('questionWarning').style.display = 'none';
            }
        }
        
        // Select pool from cards
        function selectPool(poolId, questionCount) {
            document.getElementById('poolSelect').value = poolId;
            
            // Update question count display
            document.getElementById('poolInfo').style.display = 'block';
            document.getElementById('questionCount').textContent = questionCount;
            
            // Update question input max
            const totalQuestions = document.getElementById('totalQuestions');
            totalQuestions.max = questionCount;
            
            // Show warning if needed
            if (parseInt(totalQuestions.value) > parseInt(questionCount)) {
                document.getElementById('questionWarning').style.display = 'block';
            } else {
                document.getElementById('questionWarning').style.display = 'none';
            }
            
            // Update card selection
            document.querySelectorAll('.pool-option').forEach(card => {
                card.classList.remove('selected');
            });
            event.currentTarget.classList.add('selected');
        }
        
        // Toggle max attempts field
        function toggleMaxAttempts() {
            const allowRetake = document.getElementById('allowRetake');
            const maxAttemptsContainer = document.getElementById('maxAttemptsContainer');
            maxAttemptsContainer.style.display = allowRetake.checked ? 'block' : 'none';
        }
        
        // Validate form
        document.getElementById('examForm').addEventListener('submit', function(e) {
            const startDate = new Date(document.querySelector('input[name="start_date"]').value);
            const endDate = new Date(document.querySelector('input[name="end_date"]').value);
            
            if (endDate <= startDate) {
                e.preventDefault();
                alert('End date must be after start date!');
                return false;
            }
            
            const totalQuestions = parseInt(document.getElementById('totalQuestions').value);
            const maxQuestions = parseInt(document.getElementById('totalQuestions').max);
            
            if (totalQuestions > maxQuestions) {
                e.preventDefault();
                alert(`Cannot select more than ${maxQuestions} questions from this pool!`);
                return false;
            }
            
            return true;
        });
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            if (document.getElementById('poolSelect').value) {
                updateQuestionCount();
            }
            toggleMaxAttempts();
            
            // Add search to exams table
            const examsTable = document.getElementById('examsTable');
            if (examsTable) {
                const thead = examsTable.querySelector('thead');
                const searchRow = document.createElement('tr');
                searchRow.innerHTML = `
                    <td colspan="10">
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" 
                                   placeholder="Search exams..." 
                                   id="examSearch" onkeyup="searchExams()">
                        </div>
                    </td>
                `;
                thead.appendChild(searchRow);
            }
        });
        
        // Search exams
        function searchExams() {
            const input = document.getElementById('examSearch');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('examsTable');
            const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            
            for (let i = 0; i < rows.length; i++) {
                const cells = rows[i].getElementsByTagName('td');
                let found = false;
                
                for (let j = 0; j < cells.length; j++) {
                    if (cells[j]) {
                        const text = cells[j].textContent || cells[j].innerText;
                        if (text.toLowerCase().indexOf(filter) > -1) {
                            found = true;
                            break;
                        }
                    }
                }
                
                rows[i].style.display = found ? '' : 'none';
            }
        }
        
        // Export exams to CSV
        function exportExams() {
            const table = document.getElementById('examsTable');
            const rows = table.querySelectorAll('tbody tr:not([style*="display: none"])');
            let csv = ['ID,Title,Pool,Questions,Duration,Start Date,End Date,Status,Attempts,Created By'];
            
            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                const rowData = Array.from(cells).slice(0, 9).map(cell => {
                    // Clean up the text
                    let text = cell.textContent.trim();
                    // Remove badge HTML if present
                    text = text.replace(/\n/g, ' ').replace(/\s+/g, ' ');
                    // Escape quotes
                    return `"${text.replace(/"/g, '""')}"`;
                });
                csv.push(rowData.join(','));
            });
            
            const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `exams_export_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
    </script>
</body>
</html>