<?php
require_once '../config/database.php';
requireRole('teacher');

$teacher_id = $_SESSION['user_id'];

// Create exam
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_exam'])) {
    $exam_title = mysqli_real_escape_string($conn, $_POST['exam_title']);
    $exam_description = mysqli_real_escape_string($conn, $_POST['exam_description']);
    $pool_id = intval($_POST['pool_id']);
    $total_questions = intval($_POST['total_questions']);
    $exam_duration = intval($_POST['exam_duration']);
    $passing_score = intval($_POST['passing_score']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    
    // Check if pool has enough questions
    $pool_questions = mysqli_fetch_assoc(mysqli_query($conn, 
        "SELECT COUNT(*) as count FROM questions WHERE pool_id = $pool_id"))['count'];
    
    if ($total_questions > $pool_questions) {
        $error = "Pool only has $pool_questions questions. You requested $total_questions.";
    } else {
        $sql = "INSERT INTO exams (exam_title, exam_description, pool_id, total_questions, 
                exam_duration, passing_score, start_date, end_date, created_by, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "ssiiiissi", 
            $exam_title, $exam_description, $pool_id, $total_questions, 
            $exam_duration, $passing_score, $start_date, $end_date, $teacher_id);
        
        if (mysqli_stmt_execute($stmt)) {
            $exam_id = mysqli_insert_id($conn);
            $success = "Exam created successfully! Exam ID: $exam_id";
        } else {
            $error = "Error creating exam: " . mysqli_error($conn);
        }
    }
}

// Get teacher's pools for dropdown
$pools = mysqli_query($conn, 
    "SELECT * FROM question_pools WHERE created_by = $teacher_id ORDER BY pool_name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Create Exam</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <?php include 'sidebar.php'; ?>
            
            <div class="col-md-9">
                <h3>Create New Exam</h3>
                
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Exam Details</h5>
                    </div>
                    <div class="card-body">
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <?php if (isset($success)): ?>
                            <div class="alert alert-success"><?php echo $success; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Exam Title</label>
                                        <input type="text" name="exam_title" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Question Pool</label>
                                        <select name="pool_id" class="form-select" required onchange="updateQuestionCount(this.value)">
                                            <option value="">Select a pool</option>
                                            <?php while($pool = mysqli_fetch_assoc($pools)): 
                                                mysqli_data_seek($pools, 0);
                                            ?>
                                            <option value="<?php echo $pool['pool_id']; ?>">
                                                <?php echo $pool['pool_name']; ?> (<?php echo $pool['subject']; ?>)
                                            </option>
                                            <?php endwhile; ?>
                                        </select>
                                        <small id="poolInfo" class="text-muted"></small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Exam Description</label>
                                <textarea name="exam_description" class="form-control" rows="3"></textarea>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Number of Questions</label>
                                        <input type="number" name="total_questions" class="form-control" min="1" max="100" value="20" required>
                                        <small>Randomly selected from pool</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Duration (minutes)</label>
                                        <input type="number" name="exam_duration" class="form-control" min="5" max="180" value="60" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label class="form-label">Passing Score (%)</label>
                                        <input type="number" name="passing_score" class="form-control" min="0" max="100" value="50" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Start Date & Time</label>
                                        <input type="datetime-local" name="start_date" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">End Date & Time</label>
                                        <input type="datetime-local" name="end_date" class="form-control" required>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" name="create_exam" class="btn btn-primary">Create Exam</button>
                        </form>
                    </div>
                </div>
                
                <!-- Existing Exams -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0">Your Exams</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        $exams = mysqli_query($conn, 
                            "SELECT e.*, p.pool_name, 
                            (SELECT COUNT(*) FROM enrollments WHERE exam_id = e.exam_id) as enrolled
                            FROM exams e 
                            LEFT JOIN question_pools p ON e.pool_id = p.pool_id
                            WHERE e.created_by = $teacher_id 
                            ORDER BY e.start_date DESC");
                        
                        if (mysqli_num_rows($exams) > 0): ?>
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Pool</th>
                                    <th>Questions</th>
                                    <th>Duration</th>
                                    <th>Schedule</th>
                                    <th>Enrolled</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($exam = mysqli_fetch_assoc($exams)): ?>
                                <tr>
                                    <td><?php echo $exam['exam_title']; ?></td>
                                    <td><?php echo $exam['pool_name']; ?></td>
                                    <td><?php echo $exam['total_questions']; ?></td>
                                    <td><?php echo $exam['exam_duration']; ?> mins</td>
                                    <td>
                                        <?php echo date('d M H:i', strtotime($exam['start_date'])); ?><br>
                                        to <?php echo date('d M H:i', strtotime($exam['end_date'])); ?>
                                    </td>
                                    <td><?php echo $exam['enrolled']; ?> students</td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $exam['status'] == 'active' ? 'success' : 
                                                   ($exam['status'] == 'draft' ? 'secondary' : 'info'); ?>">
                                            <?php echo $exam['status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="results.php?exam_id=<?php echo $exam['exam_id']; ?>" class="btn btn-sm btn-success">Results</a>
                                        <a href="?edit=<?php echo $exam['exam_id']; ?>" class="btn btn-sm btn-primary">Edit</a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                            <p class="text-center">No exams created yet.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    function updateQuestionCount(poolId) {
        if (!poolId) return;
        
        fetch(`get_pool_info.php?pool_id=${poolId}`)
            .then(response => response.json())
            .then(data => {
                document.getElementById('poolInfo').innerHTML = 
                    `Contains ${data.total_questions} questions | ${data.easy} easy, ${data.medium} medium, ${data.hard} hard`;
            });
    }
    </script>
</body>
</html>