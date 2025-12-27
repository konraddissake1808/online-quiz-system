<?php
require_once '../config/database.php';
requireRole('admin');

$success = '';
$error = '';

// Get report type
$report_type = $_GET['type'] ?? 'overview';
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$user_type = $_GET['user_type'] ?? 'all';
$format = $_GET['format'] ?? 'html';

// Handle export
if (isset($_GET['export'])) {
    generateReportExport();
    exit;
}

// Get overview statistics
// Get overview statistics - FIXED VERSION
$overview_stats = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT 
        (SELECT COUNT(*) FROM users) as total_users,
        (SELECT COUNT(*) FROM users WHERE user_type = 'admin') as admin_users,
        (SELECT COUNT(*) FROM users WHERE user_type = 'teacher') as teacher_users,
        (SELECT COUNT(*) FROM users WHERE user_type = 'student') as student_users,
        (SELECT COUNT(*) FROM exams) as total_exams,
        (SELECT COUNT(*) FROM exams WHERE status = 'active') as active_exams,
        (SELECT COUNT(*) FROM question_pools) as total_pools,
        (SELECT COUNT(*) FROM questions) as total_questions,
        (SELECT COUNT(*) FROM exam_attempts WHERE status = 'completed') as exam_attempts,
        (SELECT COUNT(*) FROM exam_attempts ea 
         JOIN exams e ON ea.exam_id = e.exam_id 
         WHERE ea.status = 'completed' AND ea.percentage >= e.passing_score) as passed_attempts,
        (SELECT AVG(percentage) FROM exam_attempts WHERE status = 'completed') as avg_score
"));

// Get daily activity for chart
$daily_activity = mysqli_query($conn, "
    SELECT DATE(sl.created_at) as date, 
           COUNT(*) as activity_count,
           COUNT(DISTINCT sl.user_id) as unique_users
    FROM system_logs sl
    WHERE sl.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
    GROUP BY DATE(sl.created_at)
    ORDER BY date
");

// Get user growth
$user_growth = mysqli_query($conn, "
    SELECT DATE(created_at) as date, 
           COUNT(*) as new_users,
           SUM(COUNT(*)) OVER (ORDER BY DATE(created_at)) as total_users
    FROM users
    WHERE created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
    GROUP BY DATE(created_at)
    ORDER BY date
");

// Get exam statistics
$exam_stats = mysqli_query($conn, "
    SELECT 
        e.exam_title,
        COUNT(ea.attempt_id) as attempts,
        AVG(ea.percentage) as avg_score,
        MIN(ea.percentage) as min_score,
        MAX(ea.percentage) as max_score,
        SUM(CASE WHEN ea.percentage >= e.passing_score THEN 1 ELSE 0 END) as passed,
        SUM(CASE WHEN ea.percentage < e.passing_score THEN 1 ELSE 0 END) as failed
    FROM exams e
    LEFT JOIN exam_attempts ea ON e.exam_id = ea.exam_id AND ea.status = 'completed'
    WHERE e.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
    GROUP BY e.exam_id, e.exam_title
    ORDER BY attempts DESC
");

// Get teacher performance
$teacher_performance = mysqli_query($conn, "
    SELECT 
        u.user_id,
        u.username,
        u.full_name,
        COUNT(DISTINCT e.exam_id) as exams_created,
        COUNT(DISTINCT q.pool_id) as pools_created,
        COUNT(DISTINCT q.question_id) as questions_added,
        COUNT(DISTINCT ea.attempt_id) as student_attempts,
        AVG(ea.percentage) as avg_student_score
    FROM users u
    LEFT JOIN exams e ON u.user_id = e.created_by
    LEFT JOIN question_pools p ON u.user_id = p.created_by
    LEFT JOIN questions q ON p.pool_id = q.pool_id
    LEFT JOIN exam_attempts ea ON e.exam_id = ea.exam_id AND ea.status = 'completed'
    WHERE u.user_type = 'teacher'
    AND (u.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
         OR e.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59')
    GROUP BY u.user_id, u.username, u.full_name
    ORDER BY exams_created DESC
");

// Get student performance
$student_performance = mysqli_query($conn, "
    SELECT 
        u.user_id,
        u.username,
        u.full_name,
        u.department,
        COUNT(ea.attempt_id) as exams_taken,
        AVG(ea.percentage) as avg_score,
        MAX(ea.percentage) as best_score,
        MIN(ea.percentage) as worst_score,
        SUM(CASE WHEN ea.percentage >= e.passing_score THEN 1 ELSE 0 END) as passed,
        SUM(CASE WHEN ea.percentage < e.passing_score THEN 1 ELSE 0 END) as failed
    FROM users u
    LEFT JOIN exam_attempts ea ON u.user_id = ea.student_id AND ea.status = 'completed'
    LEFT JOIN exams e ON ea.exam_id = e.exam_id
    WHERE u.user_type = 'student'
    AND (u.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
        OR ea.start_time BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59')
    GROUP BY u.user_id, u.username, u.full_name, u.department
    HAVING exams_taken > 0
    ORDER BY avg_score DESC
    LIMIT 20
");

// Get system logs summary - FIXED AMBIGUOUS COLUMN
$system_logs_summary = mysqli_query($conn, "
    SELECT 
        sl.action_type,
        COUNT(*) as count,
        COUNT(DISTINCT sl.user_id) as unique_users
    FROM system_logs sl
    WHERE sl.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
    GROUP BY sl.action_type
    ORDER BY count DESC
");

// Get top performing students by subject
$subject_performance = mysqli_query($conn, "
    SELECT 
        p.subject,
        COUNT(DISTINCT ea.attempt_id) as total_attempts,
        AVG(ea.percentage) as avg_score,
        COUNT(DISTINCT ea.student_id) as unique_students,
        (SELECT u.username 
         FROM exam_attempts ea2 
         JOIN exams e2 ON ea2.exam_id = e2.exam_id 
         JOIN question_pools p2 ON e2.pool_id = p2.pool_id
         JOIN users u ON ea2.student_id = u.user_id
         WHERE p2.subject = p.subject 
         AND ea2.status = 'completed'
         ORDER BY ea2.percentage DESC 
         LIMIT 1) as top_student,
        (SELECT MAX(ea2.percentage)
         FROM exam_attempts ea2 
         JOIN exams e2 ON ea2.exam_id = e2.exam_id 
         JOIN question_pools p2 ON e2.pool_id = p2.pool_id
         WHERE p2.subject = p.subject 
         AND ea2.status = 'completed') as top_score
    FROM question_pools p
    LEFT JOIN exams e ON p.pool_id = e.pool_id
    LEFT JOIN exam_attempts ea ON e.exam_id = ea.exam_id AND ea.status = 'completed'
    WHERE p.subject IS NOT NULL AND p.subject != ''
    AND (ea.start_time BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
        OR ea.start_time IS NULL)
    GROUP BY p.subject
    HAVING total_attempts > 0
    ORDER BY avg_score DESC
");

// Generate report export
function generateReportExport() {
    global $conn, $report_type, $date_from, $date_to, $user_type;
    
    $filename = "report_" . $report_type . "_" . date('Y-m-d_H-i') . ".csv";
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    
    switch($report_type) {
        case 'users':
            fputcsv($output, ['User ID', 'Username', 'Full Name', 'Email', 'User Type', 'Department', 'Created Date']);
            $query = "SELECT user_id, username, full_name, email, user_type, department, created_at 
                      FROM users 
                      WHERE created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
                      " . ($user_type != 'all' ? "AND user_type = '$user_type'" : "") . "
                      ORDER BY created_at DESC";
            $result = mysqli_query($conn, $query);
            while($row = mysqli_fetch_assoc($result)) {
                fputcsv($output, $row);
            }
            break;
            
        case 'exams':
            fputcsv($output, ['Exam ID', 'Exam Title', 'Creator', 'Questions', 'Duration', 'Passing Score', 'Status', 'Created Date']);
            $query = "SELECT e.exam_id, e.exam_title, u.username as creator, e.total_questions, 
                             e.exam_duration, e.passing_score, e.status, e.created_at
                      FROM exams e
                      LEFT JOIN users u ON e.created_by = u.user_id
                      WHERE e.created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
                      ORDER BY e.created_at DESC";
            $result = mysqli_query($conn, $query);
            while($row = mysqli_fetch_assoc($result)) {
                fputcsv($output, $row);
            }
            break;
            
        case 'results':
            fputcsv($output, ['Attempt ID', 'Student', 'Exam', 'Score', 'Total', 'Percentage', 'Result', 'Completed Date']);
            $query = "SELECT ea.attempt_id, u.username as student, e.exam_title, ea.score, 
                             ea.total_marks, ea.percentage, ea.status, ea.end_time
                      FROM exam_attempts ea
                      JOIN users u ON ea.student_id = u.user_id
                      JOIN exams e ON ea.exam_id = e.exam_id
                      WHERE ea.status = 'completed'
                      AND ea.end_time BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
                      ORDER BY ea.end_time DESC";
            $result = mysqli_query($conn, $query);
            while($row = mysqli_fetch_assoc($result)) {
                fputcsv($output, $row);
            }
            break;
    }
    
    fclose($output);
    exit;
}
?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">System Reports & Analytics</h1>
        <div class="btn-group">
            <a href="?export=1&type=<?php echo $report_type; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>&user_type=<?php echo $user_type; ?>" 
               class="btn btn-success">
                <i class="bi bi-download"></i> Export Report
            </a>
            <button class="btn btn-primary" onclick="window.print()">
                <i class="bi bi-printer"></i> Print Report
            </button>
        </div>
    </div>

    <!-- Report Filters -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Report Filters</h6>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Report Type</label>
                    <select name="type" class="form-select" onchange="this.form.submit()">
                        <option value="overview" <?php echo $report_type == 'overview' ? 'selected' : ''; ?>>Overview</option>
                        <option value="users" <?php echo $report_type == 'users' ? 'selected' : ''; ?>>User Reports</option>
                        <option value="exams" <?php echo $report_type == 'exams' ? 'selected' : ''; ?>>Exam Reports</option>
                        <option value="results" <?php echo $report_type == 'results' ? 'selected' : ''; ?>>Result Reports</option>
                        <option value="teachers" <?php echo $report_type == 'teachers' ? 'selected' : ''; ?>>Teacher Performance</option>
                        <option value="students" <?php echo $report_type == 'students' ? 'selected' : ''; ?>>Student Performance</option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Date From</label>
                    <input type="date" name="date_from" class="form-control" 
                           value="<?php echo htmlspecialchars($date_from); ?>" 
                           onchange="this.form.submit()">
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Date To</label>
                    <input type="date" name="date_to" class="form-control" 
                           value="<?php echo htmlspecialchars($date_to); ?>" 
                           onchange="this.form.submit()">
                </div>
                
                <?php if ($report_type == 'users'): ?>
                <div class="col-md-2">
                    <label class="form-label">User Type</label>
                    <select name="user_type" class="form-select" onchange="this.form.submit()">
                        <option value="all" <?php echo $user_type == 'all' ? 'selected' : ''; ?>>All Users</option>
                        <option value="admin" <?php echo $user_type == 'admin' ? 'selected' : ''; ?>>Admins</option>
                        <option value="teacher" <?php echo $user_type == 'teacher' ? 'selected' : ''; ?>>Teachers</option>
                        <option value="student" <?php echo $user_type == 'student' ? 'selected' : ''; ?>>Students</option>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <div class="btn-group w-100">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-filter"></i> Apply Filters
                        </button>
                        <a href="reports.php" class="btn btn-outline-secondary">
                            <i class="bi bi-x-circle"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
            
            <div class="mt-3 text-muted small">
                <i class="bi bi-info-circle"></i> Reporting period: 
                <?php echo date('F d, Y', strtotime($date_from)); ?> to <?php echo date('F d, Y', strtotime($date_to)); ?>
            </div>
        </div>
    </div>

    <!-- Overview Report -->
    <?php if ($report_type == 'overview'): ?>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $overview_stats['total_users']; ?></div>
                            <div class="mt-2 mb-0 text-muted text-xs">
                                <span class="text-success mr-2"><?php echo $overview_stats['admin_users']; ?> admins</span>
                                <span class="text-warning mr-2"><?php echo $overview_stats['teacher_users']; ?> teachers</span>
                                <span class="text-info"><?php echo $overview_stats['student_users']; ?> students</span>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-people fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Exams & Questions</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $overview_stats['total_exams']; ?> exams</div>
                            <div class="mt-2 mb-0 text-muted text-xs">
                                <span class="text-success mr-2"><?php echo $overview_stats['active_exams']; ?> active</span>
                                <span class="text-info"><?php echo $overview_stats['total_questions']; ?> questions</span>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-file-text fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Exam Performance</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($overview_stats['avg_score'], 1); ?>% avg
                            </div>
                            <div class="mt-2 mb-0 text-muted text-xs">
                                <span class="text-success mr-2"><?php echo $overview_stats['passed_attempts']; ?> passed</span>
                                <span class="text-danger"><?php echo $overview_stats['exam_attempts'] - $overview_stats['passed_attempts']; ?> failed</span>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-graph-up fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Question Pools</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $overview_stats['total_pools']; ?> pools</div>
                            <div class="mt-2 mb-0 text-muted text-xs">
                                <span class="text-info">Avg <?php echo $overview_stats['total_pools'] > 0 ? round($overview_stats['total_questions'] / $overview_stats['total_pools']) : 0; ?> questions/pool</span>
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

    <div class="row">
        <!-- Daily Activity Chart -->
        <div class="col-xl-8 col-lg-7">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Daily Activity (Last 30 Days)</h6>
                </div>
                <div class="card-body">
                    <canvas id="activityChart" height="100"></canvas>
                </div>
            </div>
        </div>

        <!-- System Logs Summary -->
        <div class="col-xl-4 col-lg-5">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">System Activity Summary</h6>
                </div>
                <div class="card-body">
                    <?php if (mysqli_num_rows($system_logs_summary) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Action Type</th>
                                        <th>Count</th>
                                        <th>Unique Users</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($log = mysqli_fetch_assoc($system_logs_summary)): ?>
                                    <tr>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $log['action_type'] == 'login' ? 'success' : 
                                                     ($log['action_type'] == 'login_failed' ? 'danger' : 
                                                     ($log['action_type'] == 'exam_taken' ? 'info' : 'secondary')); 
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $log['action_type'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo $log['count']; ?></td>
                                        <td><?php echo $log['unique_users']; ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <i class="bi bi-activity display-4 text-muted"></i>
                            <p class="text-muted mt-2">No system activity in selected period</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Exam Statistics -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Exam Performance Statistics</h6>
                </div>
                <div class="card-body">
                    <?php if (mysqli_num_rows($exam_stats) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Exam Title</th>
                                        <th>Attempts</th>
                                        <th>Avg Score</th>
                                        <th>Min Score</th>
                                        <th>Max Score</th>
                                        <th>Passed</th>
                                        <th>Failed</th>
                                        <th>Pass Rate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($exam = mysqli_fetch_assoc($exam_stats)): 
                                        $pass_rate = $exam['attempts'] > 0 ? round(($exam['passed'] / $exam['attempts']) * 100, 1) : 0;
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($exam['exam_title']); ?></td>
                                        <td><?php echo $exam['attempts']; ?></td>
                                        <td>
                                            <span class="fw-bold <?php echo $exam['avg_score'] >= 50 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo number_format($exam['avg_score'], 1); ?>%
                                            </span>
                                        </td>
                                        <td><?php echo number_format($exam['min_score'], 1); ?>%</td>
                                        <td><?php echo number_format($exam['max_score'], 1); ?>%</td>
                                        <td>
                                            <span class="badge bg-success"><?php echo $exam['passed']; ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-danger"><?php echo $exam['failed']; ?></span>
                                        </td>
                                        <td>
                                            <div class="progress" style="height: 20px;">
                                                <div class="progress-bar bg-success" role="progressbar" 
                                                     style="width: <?php echo $pass_rate; ?>%">
                                                    <?php echo $pass_rate; ?>%
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="bi bi-clipboard-data display-4 text-muted"></i>
                            <h5 class="mt-3 text-muted">No exam data available</h5>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Subject Performance -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Subject Performance Analysis</h6>
                </div>
                <div class="card-body">
                    <?php if (mysqli_num_rows($subject_performance) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Total Attempts</th>
                                        <th>Unique Students</th>
                                        <th>Average Score</th>
                                        <th>Top Score</th>
                                        <th>Top Student</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while($subject = mysqli_fetch_assoc($subject_performance)): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($subject['subject']); ?></strong>
                                        </td>
                                        <td><?php echo $subject['total_attempts']; ?></td>
                                        <td><?php echo $subject['unique_students']; ?></td>
                                        <td>
                                            <span class="fw-bold <?php echo $subject['avg_score'] >= 50 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo number_format($subject['avg_score'], 1); ?>%
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-warning"><?php echo number_format($subject['top_score'], 1); ?>%</span>
                                        </td>
                                        <td><?php echo $subject['top_student'] ?: 'N/A'; ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="bi bi-journals display-4 text-muted"></i>
                            <h5 class="mt-3 text-muted">No subject performance data</h5>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($report_type == 'users'): ?>
    <!-- User Reports -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">User Registration Report</h6>
            <div class="text-muted">
                <?php echo $user_type == 'all' ? 'All Users' : ucfirst($user_type) . 's'; ?> | 
                <?php echo date('F d, Y', strtotime($date_from)); ?> to <?php echo date('F d, Y', strtotime($date_to)); ?>
            </div>
        </div>
        <div class="card-body">
            <?php
            $user_query = "SELECT * FROM users 
                          WHERE created_at BETWEEN '$date_from 00:00:00' AND '$date_to 23:59:59'
                          " . ($user_type != 'all' ? "AND user_type = '$user_type'" : "") . "
                          ORDER BY created_at DESC";
            $users = mysqli_query($conn, $user_query);
            ?>
            
            <?php if (mysqli_num_rows($users) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>User Info</th>
                                <th>Type</th>
                                <th>Department</th>
                                <th>Registered</th>
                                <th>Last Login</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($user = mysqli_fetch_assoc($users)): 
                                $type_class = $user['user_type'] == 'admin' ? 'danger' : 
                                            ($user['user_type'] == 'teacher' ? 'warning' : 'success');
                            ?>
                            <tr>
                                <td>#<?php echo $user['user_id']; ?></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="user-avatar-sm me-3">
                                            <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></strong>
                                            <div class="small text-muted"><?php echo $user['username']; ?></div>
                                            <div class="small"><?php echo $user['email']; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-<?php echo $type_class; ?>">
                                        <?php echo ucfirst($user['user_type']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($user['department'] ?: 'Not set'); ?></td>
                                <td>
                                    <small class="text-muted">
                                        <?php echo date('M d, Y', strtotime($user['created_at'])); ?><br>
                                        <?php echo date('H:i', strtotime($user['created_at'])); ?>
                                    </small>
                                </td>
                                <td>
                                    <?php 
                                    $last_login = mysqli_fetch_assoc(mysqli_query($conn, 
                                        "SELECT MAX(created_at) as last_login FROM system_logs 
                                         WHERE user_id = {$user['user_id']} AND action_type = 'login'"));
                                    echo $last_login['last_login'] ? date('M d, H:i', strtotime($last_login['last_login'])) : 'Never';
                                    ?>
                                </td>
                                <td>
                                    <span class="badge bg-success">Active</span>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="mt-3 text-center">
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        Showing <?php echo mysqli_num_rows($users); ?> users registered in selected period
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="bi bi-people display-4 text-muted"></i>
                    <h5 class="mt-3 text-muted">No users found</h5>
                    <p class="text-muted">Try changing the date range or user type filter.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif ($report_type == 'teachers'): ?>
    <!-- Teacher Performance Report -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Teacher Performance Report</h6>
        </div>
        <div class="card-body">
            <?php if (mysqli_num_rows($teacher_performance) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Teacher</th>
                                <th>Exams Created</th>
                                <th>Question Pools</th>
                                <th>Questions Added</th>
                                <th>Student Attempts</th>
                                <th>Avg Student Score</th>
                                <th>Performance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while($teacher = mysqli_fetch_assoc($teacher_performance)): 
                                $performance = $teacher['avg_student_score'] ? number_format($teacher['avg_student_score'], 1) . '%' : 'N/A';
                                $performance_class = $teacher['avg_student_score'] >= 50 ? 'success' : 'danger';
                            ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="user-avatar-sm me-3">
                                            <?php echo strtoupper(substr($teacher['username'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($teacher['full_name'] ?: $teacher['username']); ?></strong>
                                            <div class="small text-muted">ID: <?php echo $teacher['user_id']; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-primary"><?php echo $teacher['exams_created']; ?></span>
                                </td>
                                <td><?php echo $teacher['pools_created']; ?></td>
                                <td><?php echo $teacher['questions_added']; ?></td>
                                <td><?php echo $teacher['student_attempts']; ?></td>
                                <td>
                                    <?php if ($teacher['avg_student_score']): ?>
                                        <span class="fw-bold text-<?php echo $performance_class; ?>">
                                            <?php echo $performance; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">No data</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($teacher['avg_student_score']): ?>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-<?php echo $performance_class; ?>" 
                                                 role="progressbar" 
                                                 style="width: <?php echo min(100, $teacher['avg_student_score']); ?>%">
                                                <?php echo number_format($teacher['avg_student_score'], 1); ?>%
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="bi bi-person-badge display-4 text-muted"></i>
                    <h5 class="mt-3 text-muted">No teacher performance data</h5>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif ($report_type == 'students'): ?>
    <!-- Student Performance Report -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Top Performing Students</h6>
        </div>
        <div class="card-body">
            <?php if (mysqli_num_rows($student_performance) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Student</th>
                                <th>Department</th>
                                <th>Exams Taken</th>
                                <th>Average Score</th>
                                <th>Best Score</th>
                                <th>Passed/Failed</th>
                                <th>Performance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rank = 1;
                            while($student = mysqli_fetch_assoc($student_performance)): 
                                $pass_rate = $student['exams_taken'] > 0 ? 
                                    round(($student['passed'] / $student['exams_taken']) * 100, 1) : 0;
                            ?>
                            <tr>
                                <td>
                                    <?php if ($rank <= 3): ?>
                                        <span class="badge bg-warning">#<?php echo $rank; ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">#<?php echo $rank; ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="user-avatar-sm me-3">
                                            <?php echo strtoupper(substr($student['username'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($student['full_name'] ?: $student['username']); ?></strong>
                                            <div class="small text-muted"><?php echo $student['username']; ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($student['department'] ?: 'Not set'); ?></td>
                                <td><?php echo $student['exams_taken']; ?></td>
                                <td>
                                    <span class="fw-bold <?php echo $student['avg_score'] >= 50 ? 'text-success' : 'text-danger'; ?>">
                                        <?php echo number_format($student['avg_score'], 1); ?>%
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-warning"><?php echo number_format($student['best_score'], 1); ?>%</span>
                                </td>
                                <td>
                                    <span class="badge bg-success"><?php echo $student['passed']; ?> passed</span><br>
                                    <span class="badge bg-danger"><?php echo $student['failed']; ?> failed</span>
                                </td>
                                <td>
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar bg-success" role="progressbar" 
                                             style="width: <?php echo $pass_rate; ?>%">
                                            <?php echo $pass_rate; ?>% pass rate
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php $rank++; endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="bi bi-person display-4 text-muted"></i>
                    <h5 class="mt-3 text-muted">No student performance data</h5>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php else: ?>
    <!-- Generic Report Template -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo ucfirst($report_type); ?> Report</h6>
        </div>
        <div class="card-body">
            <div class="text-center py-4">
                <i class="bi bi-clipboard-data display-4 text-muted"></i>
                <h5 class="mt-3 text-muted">Report Type: <?php echo ucfirst($report_type); ?></h5>
                <p class="text-muted">Use the export feature to download detailed reports.</p>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Daily Activity Chart
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('activityChart');
    if (ctx) {
        <?php
        $dates = [];
        $activity_counts = [];
        $unique_users = [];
        
        mysqli_data_seek($daily_activity, 0);
        while($day = mysqli_fetch_assoc($daily_activity)) {
            $dates[] = "'" . date('M d', strtotime($day['date'])) . "'";
            $activity_counts[] = $day['activity_count'];
            $unique_users[] = $day['unique_users'];
        }
        ?>
        
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: [<?php echo implode(', ', $dates); ?>],
                datasets: [{
                    label: 'Activity Count',
                    data: [<?php echo implode(', ', $activity_counts); ?>],
                    borderColor: '#4e73df',
                    backgroundColor: 'rgba(78, 115, 223, 0.05)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Unique Users',
                    data: [<?php echo implode(', ', $unique_users); ?>],
                    borderColor: '#1cc88a',
                    backgroundColor: 'rgba(28, 200, 138, 0.05)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                }
            }
        });
    }
    
    // User Growth Chart
    const growthCtx = document.getElementById('userGrowthChart');
    if (growthCtx) {
        <?php
        $growth_dates = [];
        $new_users = [];
        $total_users = [];
        
        mysqli_data_seek($user_growth, 0);
        while($growth = mysqli_fetch_assoc($user_growth)) {
            $growth_dates[] = "'" . date('M d', strtotime($growth['date'])) . "'";
            $new_users[] = $growth['new_users'];
            $total_users[] = $growth['total_users'];
        }
        ?>
        
        new Chart(growthCtx, {
            type: 'bar',
            data: {
                labels: [<?php echo implode(', ', $growth_dates); ?>],
                datasets: [{
                    label: 'New Users',
                    data: [<?php echo implode(', ', $new_users); ?>],
                    backgroundColor: '#36b9cc',
                    borderColor: '#2c9faf',
                    borderWidth: 1
                }, {
                    label: 'Total Users',
                    data: [<?php echo implode(', ', $total_users); ?>],
                    type: 'line',
                    borderColor: '#e74a3b',
                    backgroundColor: 'transparent',
                    tension: 0.4
                }]
            },
            options: {
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                }
            }
        });
    }
});

// Print report function
function printReport() {
    window.print();
}

// Download report function
function downloadReport(format) {
    const params = new URLSearchParams(window.location.search);
    params.set('format', format);
    params.set('export', '1');
    window.location.href = 'reports.php?' + params.toString();
}

// Auto-refresh report data
let autoRefreshReport = false;
function toggleReportRefresh() {
    autoRefreshReport = !autoRefreshReport;
    const btn = document.getElementById('toggleRefreshBtn');
    if (autoRefreshReport) {
        btn.innerHTML = '<i class="bi bi-pause-circle"></i> Pause Auto-refresh';
        btn.classList.remove('btn-success');
        btn.classList.add('btn-warning');
        startReportRefresh();
    } else {
        btn.innerHTML = '<i class="bi bi-play-circle"></i> Auto-refresh (30s)';
        btn.classList.remove('btn-warning');
        btn.classList.add('btn-success');
        stopReportRefresh();
    }
}

let refreshReportInterval;
function startReportRefresh() {
    refreshReportInterval = setInterval(() => {
        if (autoRefreshReport && !document.querySelector('.modal.show')) {
            window.location.reload();
        }
    }, 30000);
}

function stopReportRefresh() {
    clearInterval(refreshReportInterval);
}

// Initialize auto-refresh button
document.addEventListener('DOMContentLoaded', function() {
    const refreshBtn = document.getElementById('toggleRefreshBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', toggleReportRefresh);
    }
});
</script>

<style>
.user-avatar-sm {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 1rem;
    text-transform: uppercase;
}

.table-hover tbody tr:hover {
    background-color: rgba(0, 0, 0, 0.02);
}

.progress {
    border-radius: 10px;
}

.badge {
    font-size: 0.75em;
    padding: 4px 8px;
}

@media print {
    .btn, .card-header .btn-group, .form-control, .form-select {
        display: none !important;
    }
    
    .card {
        border: 1px solid #ddd !important;
        box-shadow: none !important;
    }
    
    .card-header {
        background-color: #f8f9fa !important;
        color: #000 !important;
    }
}
</style>

<?php require_once '../includes/footer.php'; ?>