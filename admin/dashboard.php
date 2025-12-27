<?php
require_once '../config/database.php';
requireRole('admin');

// Get system statistics
$total_students = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM users WHERE user_type='student'"))['count'];
$total_teachers = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM users WHERE user_type='teacher'"))['count'];
$total_exams = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM exams"))['count'];
$total_results = mysqli_fetch_assoc(mysqli_query($conn, 
    "SELECT COUNT(*) as count FROM exam_attempts WHERE status='completed'"))['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <!--<div class="col-md-3">
                <div class="card">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0">Admin Panel</h5>
                    </div>
                    <div class="list-group list-group-flush">
                        <a href="dashboard.php" class="list-group-item list-group-item-action active">
                            Dashboard
                        </a>
                        <a href="manage_users.php" class="list-group-item list-group-item-action">
                            Manage Users
                        </a>
                        <a href="system_logs.php" class="list-group-item list-group-item-action">
                            System Logs
                        </a>
                        <a href="backup.php" class="list-group-item list-group-item-action">
                            Backup System
                        </a>
                    </div>
                </div>
            </div>-->
            
            <div class="col-md-9">
                <h3>Admin Dashboard <small class="text-muted">System Overview</small></h3>
                
                <!-- Stats -->
                <div class="row mt-4">
                    <div class="col-md-3 mb-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <h6>Total Students</h6>
                                <h2><?php echo $total_students; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card bg-warning text-white">
                            <div class="card-body">
                                <h6>Total Teachers</h6>
                                <h2><?php echo $total_teachers; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h6>Total Exams</h6>
                                <h2><?php echo $total_exams; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="card bg-info text-white">
                            <div class="card-body">
                                <h6>Exam Attempts</h6>
                                <h2><?php echo $total_results; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Activity -->
                <div class="row mt-4">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Recent Exam Activity</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                $recent_attempts = mysqli_query($conn, "
                                    SELECT ea.*, u.full_name as student_name, e.exam_title 
                                    FROM exam_attempts ea 
                                    JOIN users u ON ea.student_id = u.user_id 
                                    JOIN exams e ON ea.exam_id = e.exam_id 
                                    WHERE ea.status = 'completed' 
                                    ORDER BY ea.end_time DESC 
                                    LIMIT 10
                                ");
                                
                                if (mysqli_num_rows($recent_attempts) > 0): ?>
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Student</th>
                                            <th>Exam</th>
                                            <th>Score</th>
                                            <th>Percentage</th>
                                            <th>Result</th>
                                            <th>Completed</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($attempt = mysqli_fetch_assoc($recent_attempts)): ?>
                                        <tr>
                                            <td><?php echo $attempt['student_name']; ?></td>
                                            <td><?php echo $attempt['exam_title']; ?></td>
                                            <td><?php echo $attempt['score']; ?>/<?php echo $attempt['total_marks']; ?></td>
                                            <td><?php echo number_format($attempt['percentage'], 2); ?>%</td>
                                            <td>
                                                <span class="badge bg-<?php echo $attempt['status'] == 'passed' ? 'success' : 'danger'; ?>">
                                                    <?php echo ucfirst($attempt['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('d M H:i', strtotime($attempt['end_time'])); ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                                <?php else: ?>
                                    <p class="text-center">No exam activity yet.</p>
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