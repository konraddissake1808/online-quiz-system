<?php
require_once '../config/database.php';
requireRole('teacher');

$teacher_id = $_SESSION['user_id'];

// Get teacher stats
$pools = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM question_pools WHERE created_by = $teacher_id"))['count'];
$questions = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM questions q 
     JOIN question_pools p ON q.pool_id = p.pool_id 
     WHERE p.created_by = $teacher_id"))['count'];
$exams = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM exams WHERE created_by = $teacher_id"))['count'];
$active_exams = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM exams WHERE created_by = $teacher_id AND status = 'active'"))['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Teacher Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3">
                <div class="card">
                    <div class="card-header bg-warning">
                        <h5 class="mb-0">Teacher Panel</h5>
                    </div>
                    <div class="list-group list-group-flush">
                        <a href="dashboard.php" class="list-group-item list-group-item-action active">
                            <i class="bi bi-speedometer2"></i> Dashboard
                        </a>
                        <a href="pools.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-collection"></i> Question Pools
                        </a>
                        <a href="questions.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-question-circle"></i> Manage Questions
                        </a>
                        <a href="exams.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-file-text"></i> Create Exams
                        </a>
                        <a href="results.php" class="list-group-item list-group-item-action">
                            <i class="bi bi-clipboard-data"></i> View Results
                        </a>
                    </div>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9">
                <h3>Teacher Dashboard <small class="text-muted">Welcome, <?php echo $_SESSION['full_name']; ?></small></h3>
                
                <!-- Stats Cards -->
                <div class="row mt-4">
                    <div class="col-md-3 mb-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <h6><i class="bi bi-collection"></i> Question Pools</h6>
                                <h2><?php echo $pools; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h6><i class="bi bi-question-circle"></i> Total Questions</h6>
                                <h2><?php echo $questions; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <h6><i class="bi bi-file-text"></i> Total Exams</h6>
                                <h2><?php echo $exams; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card bg-warning text-white">
                            <div class="card-body">
                                <h6><i class="bi bi-clock"></i> Active Exams</h6>
                                <h2><?php echo $active_exams; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5>Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4 text-center">
                                        <a href="pools.php?action=create" class="btn btn-outline-primary btn-lg w-100 py-3">
                                            <i class="bi bi-plus-circle display-6"></i><br>
                                            Create Question Pool
                                        </a>
                                    </div>
                                    <div class="col-md-4 text-center">
                                        <a href="questions.php?action=add" class="btn btn-outline-success btn-lg w-100 py-3">
                                            <i class="bi bi-question-circle display-6"></i><br>
                                            Add Questions
                                        </a>
                                    </div>
                                    <div class="col-md-4 text-center">
                                        <a href="exams.php?action=create" class="btn btn-outline-info btn-lg w-100 py-3">
                                            <i class="bi bi-file-earmark-plus display-6"></i><br>
                                            Create New Exam
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Exams -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5>Recent Exams</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                $recent_exams = mysqli_query($conn, 
                                    "SELECT e.*, p.pool_name, 
                                    (SELECT COUNT(*) FROM enrollments WHERE exam_id = e.exam_id) as enrolled
                                    FROM exams e 
                                    LEFT JOIN question_pools p ON e.pool_id = p.pool_id
                                    WHERE e.created_by = $teacher_id 
                                    ORDER BY e.created_at DESC 
                                    LIMIT 5");
                                
                                if (mysqli_num_rows($recent_exams) > 0): ?>
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Exam Title</th>
                                            <th>Question Pool</th>
                                            <th>Questions</th>
                                            <th>Enrolled</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($exam = mysqli_fetch_assoc($recent_exams)): ?>
                                        <tr>
                                            <td><?php echo $exam['exam_title']; ?></td>
                                            <td><?php echo $exam['pool_name']; ?></td>
                                            <td><?php echo $exam['total_questions']; ?></td>
                                            <td><?php echo $exam['enrolled']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $exam['status'] == 'active' ? 'success' : 
                                                           ($exam['status'] == 'draft' ? 'secondary' : 'info'); ?>">
                                                    <?php echo $exam['status']; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="exams.php?action=view&id=<?php echo $exam['exam_id']; ?>" class="btn btn-sm btn-info">View</a>
                                                <a href="results.php?exam_id=<?php echo $exam['exam_id']; ?>" class="btn btn-sm btn-success">Results</a>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                                <?php else: ?>
                                    <p class="text-center">No exams created yet. <a href="exams.php?action=create">Create your first exam</a></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>