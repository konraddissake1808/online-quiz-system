<?php
require_once '../config/database.php';
requireRole('admin');

$teacher_id = $_SESSION['user_id'];

// Get all courses for the dropdown (teachers can see courses they teach, admins see all)
if ($_SESSION['user_type'] == 'admin') {
    $courses_sql = "SELECT course_id, course_code, course_name FROM courses ORDER BY course_code";
} else {
    // For teachers, show courses they teach
    $courses_sql = "SELECT course_id, course_code, course_name FROM courses 
                   WHERE instructor_id = $teacher_id ORDER BY course_code";
}
$courses = mysqli_query($conn, $courses_sql);

// Create new pool
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_pool'])) {
    $pool_name = mysqli_real_escape_string($conn, $_POST['pool_name']);
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    $course_id = isset($_POST['course_id']) ? intval($_POST['course_id']) : null;
    $description = mysqli_real_escape_string($conn, $_POST['description'] ?? '');
    
    // Check if pool name already exists for this user
    $check_sql = "SELECT pool_id FROM question_pools WHERE pool_name = '$pool_name' AND created_by = $teacher_id";
    $check_result = mysqli_query($conn, $check_sql);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error = "You already have a question pool with this name!";
    } else {
        $sql = "INSERT INTO question_pools (pool_name, subject, created_by, description) VALUES (?, ?, ?, ?)";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssis", $pool_name, $subject, $teacher_id, $description);
        
        if (mysqli_stmt_execute($stmt)) {
            $pool_id = mysqli_insert_id($conn);
            
            // Link to course if selected
            if ($course_id) {
                // Check if course_pools table exists, create if not
                $check_table = mysqli_query($conn, "SHOW TABLES LIKE 'course_pools'");
                if (mysqli_num_rows($check_table) == 0) {
                    $create_table_sql = "CREATE TABLE IF NOT EXISTS course_pools (
                        course_pool_id INT PRIMARY KEY AUTO_INCREMENT,
                        course_id INT NOT NULL,
                        pool_id INT NOT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        UNIQUE KEY unique_course_pool (course_id, pool_id),
                        FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE,
                        FOREIGN KEY (pool_id) REFERENCES question_pools(pool_id) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
                    mysqli_query($conn, $create_table_sql);
                }
                
                // Link pool to course
                $link_sql = "INSERT INTO course_pools (course_id, pool_id) VALUES ($course_id, $pool_id)";
                mysqli_query($conn, $link_sql);
            }
            
            $success = "Question pool created successfully!";
            
            // Log the action
            if (function_exists('logSystemActivity')) {
                logSystemActivity('pool_created', "Created question pool: $pool_name", $_SESSION['user_id'], 'info', $pool_id, 'question_pools');
            }
        } else {
            $error = "Error creating pool: " . mysqli_error($conn);
        }
    }
}

// Handle pool deletion
if (isset($_GET['delete'])) {
    $pool_id = intval($_GET['delete']);
    
    // Check if user owns this pool (unless admin)
    $check_owner_sql = "SELECT created_by FROM question_pools WHERE pool_id = $pool_id";
    $owner_result = mysqli_query($conn, $check_owner_sql);
    $owner = mysqli_fetch_assoc($owner_result);
    
    if ($_SESSION['user_type'] != 'admin' && $owner['created_by'] != $teacher_id) {
        $error = "You don't have permission to delete this question pool!";
    } else {
        // Check if pool is used in any exams
        $check_exams_sql = "SELECT COUNT(*) as count FROM exams WHERE pool_id = $pool_id";
        $exams_result = mysqli_query($conn, $check_exams_sql);
        $exams_data = mysqli_fetch_assoc($exams_result);
        
        if ($exams_data['count'] > 0) {
            $error = "Cannot delete question pool that is being used in exams!";
        } else {
            $delete_sql = "DELETE FROM question_pools WHERE pool_id = $pool_id";
            
            if (mysqli_query($conn, $delete_sql)) {
                $success = "Question pool deleted successfully!";
                
                // Log the action
                if (function_exists('logSystemActivity')) {
                    logSystemActivity('pool_deleted', "Deleted question pool ID: $pool_id", $_SESSION['user_id'], 'warning', $pool_id, 'question_pools');
                }
            } else {
                $error = "Error deleting pool: " . mysqli_error($conn);
            }
        }
    }
}

// Get pools with course information: admin sees all, teachers see only their own
$isAdmin = (isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'admin');
if ($isAdmin) {
    $pools_sql = "SELECT qp.*, 
                 (SELECT COUNT(*) FROM questions q WHERE q.pool_id = qp.pool_id) as question_count,
                 GROUP_CONCAT(DISTINCT c.course_code SEPARATOR ', ') as linked_courses,
                 u.user_id as creator_id, u.username as creator_username, u.full_name as creator_name
                 FROM question_pools qp
                 LEFT JOIN users u ON qp.created_by = u.user_id
                 LEFT JOIN course_pools cp ON qp.pool_id = cp.pool_id
                 LEFT JOIN courses c ON cp.course_id = c.course_id
                 GROUP BY qp.pool_id
                 ORDER BY qp.created_at DESC";
} else {
    $pools_sql = "SELECT qp.*, 
                 (SELECT COUNT(*) FROM questions q WHERE q.pool_id = qp.pool_id) as question_count,
                 GROUP_CONCAT(DISTINCT c.course_code SEPARATOR ', ') as linked_courses,
                 u.user_id as creator_id, u.username as creator_username, u.full_name as creator_name
                 FROM question_pools qp
                 LEFT JOIN users u ON qp.created_by = u.user_id
                 LEFT JOIN course_pools cp ON qp.pool_id = cp.pool_id
                 LEFT JOIN courses c ON cp.course_id = c.course_id
                 WHERE qp.created_by = $teacher_id 
                 GROUP BY qp.pool_id
                 ORDER BY qp.created_at DESC";
} 
$pools = mysqli_query($conn, $pools_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Question Pools</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid mt-4">
        <!-- Messages -->
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <div class="row">
            <div class="col-md-12">
                <h3>Manage Question Pools</h3>
                
                <!-- Create Pool Form -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">
                            <i class="bi bi-plus-circle me-2"></i>Create New Question Pool
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Pool Name *</label>
                                        <input type="text" name="pool_name" class="form-control" required
                                               placeholder="e.g., Programming Fundamentals">
                                        <small class="text-muted">Give your question pool a descriptive name</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Subject *</label>
                                        <input type="text" name="subject" class="form-control" required
                                               placeholder="e.g., Computer Science">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Description (Optional)</label>
                                <textarea name="description" class="form-control" rows="2"
                                          placeholder="Describe what this question pool covers..."></textarea>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Link to Course (Optional)</label>
                                        <select name="course_id" class="form-select">
                                            <option value="">Select a course</option>
                                            <?php if (mysqli_num_rows($courses) > 0): ?>
                                                <?php while($course = mysqli_fetch_assoc($courses)): ?>
                                                    <option value="<?php echo $course['course_id']; ?>">
                                                        <?php echo htmlspecialchars($course['course_code']); ?> - <?php echo htmlspecialchars($course['course_name']); ?>
                                                    </option>
                                                <?php endwhile; ?>
                                            <?php endif; ?>
                                        </select>
                                        <small class="text-muted">You can link this pool to a course for easy access</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between">
                                <button type="submit" name="create_pool" class="btn btn-primary">
                                    <i class="bi bi-plus-circle me-1"></i> Create Pool
                                </button>
                                <a href="pool.php?view=all" class="btn btn-outline-secondary">
                                    <i class="bi bi-grid me-1"></i> View All Pools
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                
                <!-- Existing Pools -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="bi bi-collection me-2"></i><?php echo $isAdmin ? 'All Question Pools' : 'Your Question Pools'; ?>
                        </h5>
                        <span class="badge bg-primary">
                            <?php echo mysqli_num_rows($pools); ?> pools
                        </span>
                    </div>
                    <div class="card-body">
                        <?php if (mysqli_num_rows($pools) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Pool Name</th>
                                            <th>Owner</th>
                                            <th>Subject</th>
                                            <th>Linked Courses</th>
                                            <th>Questions</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead> 
                                    <tbody>
                                        <?php while($pool = mysqli_fetch_assoc($pools)): 
                                            $question_count = $pool['question_count'];
                                            $pool_rich = $question_count >= 50;
                                            $has_questions = $question_count > 0;
                                            
                                            // Get exams using this pool
                                            $exams_count = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT COUNT(*) as count FROM exams WHERE pool_id = " . $pool['pool_id']))['count'];
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="me-2">
                                                        <i class="bi bi-collection text-primary"></i>
                                                    </div>
                                                    <div>
                                                        <strong><?php echo htmlspecialchars($pool['pool_name']); ?></strong>
                                                        <?php if($pool_rich): ?>
                                                            <span class="badge bg-success ms-2">Rich Pool</span>
                                                        <?php endif; ?>
                                                        <?php if(!empty($pool['description'])): ?>
                                                            <div class="small text-muted mt-1">
                                                                <?php echo substr(htmlspecialchars($pool['description']), 0, 60); ?>...
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($pool['creator_name'] ?: $pool['creator_username']); ?></strong>
                                                <div class="small text-muted"><?php echo htmlspecialchars($pool['creator_username']); ?></div>
                                            </td>
                                            <td>
                                                <span class="badge bg-info"><?php echo htmlspecialchars($pool['subject']); ?></span>
                                            </td>
                                            <td>
                                                <?php if (!empty($pool['linked_courses'])): ?>
                                                    <?php 
                                                    $courses_list = explode(', ', $pool['linked_courses']);
                                                    foreach ($courses_list as $course_code): 
                                                    ?>
                                                        <span class="badge bg-secondary me-1 mb-1"><?php echo htmlspecialchars($course_code); ?></span>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <span class="text-muted small">Not linked</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <span class="badge <?php echo $question_count > 0 ? 'bg-success' : 'bg-warning'; ?>">
                                                        <?php echo $question_count; ?> questions
                                                    </span>
                                                    <?php if ($exams_count > 0): ?>
                                                        <span class="badge bg-danger ms-1" title="Used in <?php echo $exams_count; ?> exam(s)">
                                                            <i class="bi bi-file-earmark-text"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo date('d M Y', strtotime($pool['created_at'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="questions.php?pool_id=<?php echo $pool['pool_id']; ?>" 
                                                       class="btn btn-outline-primary" 
                                                       title="Manage Questions">
                                                        <i class="bi bi-question-circle"></i>
                                                    </a>
                                                    <a href="exams.php?pool_id=<?php echo $pool['pool_id']; ?>" 
                                                       class="btn btn-outline-success"
                                                       title="Create Exam">
                                                        <i class="bi bi-file-earmark-plus"></i>
                                                    </a>
                                                    <a href="?delete=<?php echo $pool['pool_id']; ?>" 
                                                       class="btn btn-outline-danger" 
                                                       onclick="return confirm('Are you sure you want to delete this pool? This action cannot be undone.')"
                                                       title="Delete Pool">
                                                        <i class="bi bi-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="bi bi-collection display-1 text-muted"></i>
                                <h5 class="mt-3 text-muted">No question pools yet</h5>
                                <p class="text-muted">Create your first question pool using the form above.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Statistics -->
                <div class="row mt-4">
                    <div class="col-md-4">
                        <div class="card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                            Total Questions</div>
                                        <?php 
                                        if ($isAdmin) {
                                            $total_questions = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT SUM(q_count) as total FROM (
                                                    SELECT COUNT(*) as q_count FROM questions q
                                                    JOIN question_pools qp ON q.pool_id = qp.pool_id
                                                    GROUP BY q.pool_id
                                                ) as counts"))['total'];
                                        } else {
                                            $total_questions = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT SUM(q_count) as total FROM (
                                                    SELECT COUNT(*) as q_count FROM questions q
                                                    JOIN question_pools qp ON q.pool_id = qp.pool_id
                                                    WHERE qp.created_by = $teacher_id
                                                    GROUP BY q.pool_id
                                                ) as counts"))['total'];
                                        }
                                        ?>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $total_questions ?: 0; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-question-circle fa-2x text-gray-300"></i>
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
                                            Average Questions/Pool</div>
                                        <?php 
                                        if ($isAdmin) {
                                            $avg_questions = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT AVG(q_count) as avg FROM (
                                                    SELECT COUNT(*) as q_count FROM questions q
                                                    JOIN question_pools qp ON q.pool_id = qp.pool_id
                                                    GROUP BY q.pool_id
                                                ) as counts"))['avg'];
                                        } else {
                                            $avg_questions = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT AVG(q_count) as avg FROM (
                                                    SELECT COUNT(*) as q_count FROM questions q
                                                    JOIN question_pools qp ON q.pool_id = qp.pool_id
                                                    WHERE qp.created_by = $teacher_id
                                                    GROUP BY q.pool_id
                                                ) as counts"))['avg'];
                                        }
                                        ?>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $avg_questions ? round($avg_questions, 1) : 0; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-bar-chart fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                            Linked Courses</div>
                                        <?php 
                                        if ($isAdmin) {
                                            $linked_courses = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT COUNT(DISTINCT cp.course_id) as count 
                                                 FROM course_pools cp
                                                 JOIN question_pools qp ON cp.pool_id = qp.pool_id"))['count'];
                                        } else {
                                            $linked_courses = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT COUNT(DISTINCT cp.course_id) as count 
                                                 FROM course_pools cp
                                                 JOIN question_pools qp ON cp.pool_id = qp.pool_id
                                                 WHERE qp.created_by = $teacher_id"))['count'];
                                        }
                                        ?>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $linked_courses ?: 0; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-link-45deg fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>