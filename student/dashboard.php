<?php
require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['full_name'];

// Get student statistics - FIXED QUERY
$stats = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT 
        (SELECT COUNT(*) FROM exam_attempts WHERE student_id = $student_id AND status = 'completed') as total_exams_taken,
        (SELECT COUNT(*) FROM exam_attempts ea 
         JOIN exams e ON ea.exam_id = e.exam_id 
         WHERE ea.student_id = $student_id 
         AND ea.status = 'completed' 
         AND ea.percentage >= e.passing_score) as exams_passed,
        (SELECT AVG(percentage) FROM exam_attempts WHERE student_id = $student_id AND status = 'completed') as average_score,
        (SELECT MAX(percentage) FROM exam_attempts WHERE student_id = $student_id AND status = 'completed') as best_score
"));

// Get available exams (not yet taken, active, and within date range)
$available_exams = mysqli_query($conn, "
    SELECT e.*, 
           p.pool_name,
           (SELECT COUNT(*) FROM questions WHERE pool_id = e.pool_id) as pool_questions,
           CASE 
               WHEN NOW() < e.start_date THEN 'upcoming'
               WHEN NOW() BETWEEN e.start_date AND e.end_date THEN 'active'
               ELSE 'expired'
           END as exam_status
    FROM exams e
    JOIN question_pools p ON e.pool_id = p.pool_id
    WHERE e.status = 'active'
    AND e.exam_id NOT IN (
        SELECT exam_id FROM exam_attempts 
        WHERE student_id = $student_id AND status = 'completed'
    )
    AND NOW() <= e.end_date
    ORDER BY e.start_date ASC
    LIMIT 5
");

// Get active exams (in progress)
$active_exams = mysqli_query($conn, "
    SELECT ea.*, e.exam_title, e.exam_duration,
           TIMESTAMPDIFF(MINUTE, ea.start_time, NOW()) as minutes_elapsed,
           e.exam_duration - TIMESTAMPDIFF(MINUTE, ea.start_time, NOW()) as minutes_remaining
    FROM exam_attempts ea
    JOIN exams e ON ea.exam_id = e.exam_id
    WHERE ea.student_id = $student_id 
    AND ea.status = 'in_progress'
    AND NOW() <= e.end_date
    ORDER BY ea.start_time DESC
");

// Get recent results - FIXED QUERY
$recent_results = mysqli_query($conn, "
    SELECT ea.*, e.exam_title, e.passing_score,
           (SELECT COUNT(*) FROM student_answers sa WHERE sa.attempt_id = ea.attempt_id AND sa.is_correct = 1) as correct_answers,
           (SELECT COUNT(*) FROM student_answers sa WHERE sa.attempt_id = ea.attempt_id) as total_questions
    FROM exam_attempts ea
    JOIN exams e ON ea.exam_id = e.exam_id
    WHERE ea.student_id = $student_id 
    AND ea.status = 'completed'
    ORDER BY ea.end_time DESC
    LIMIT 5
");

// Get upcoming exams (not started yet)
$upcoming_exams = mysqli_query($conn, "
    SELECT e.*, p.pool_name,
           DATEDIFF(e.start_date, CURDATE()) as days_until_start,
           TIMESTAMPDIFF(HOUR, NOW(), e.start_date) as hours_until_start
    FROM exams e
    JOIN question_pools p ON e.pool_id = p.pool_id
    WHERE e.status = 'active'
    AND e.start_date > NOW()
    AND e.exam_id NOT IN (
        SELECT exam_id FROM exam_attempts 
        WHERE student_id = $student_id
    )
    ORDER BY e.start_date ASC
    LIMIT 3
");

// Get performance by subject - FIXED QUERY
$performance_by_subject = mysqli_query($conn, "
    SELECT p.subject,
           COUNT(ea.attempt_id) as exams_taken,
           AVG(ea.percentage) as avg_percentage,
           MAX(ea.percentage) as max_percentage,
           SUM(CASE WHEN ea.percentage >= e.passing_score THEN 1 ELSE 0 END) as passed,
           SUM(CASE WHEN ea.percentage < e.passing_score THEN 1 ELSE 0 END) as failed
    FROM exam_attempts ea
    JOIN exams e ON ea.exam_id = e.exam_id
    JOIN question_pools p ON e.pool_id = p.pool_id
    WHERE ea.student_id = $student_id 
    AND ea.status = 'completed'
    GROUP BY p.subject
    ORDER BY avg_percentage DESC
");
?>

<?php require_once '../includes/header.php'; ?>

<!-- Welcome Banner -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card bg-gradient-primary text-white">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h4 class="mb-1">Welcome back, <?php echo $student_name; ?>! 👋</h4>
                        <p class="mb-0">Ready to ace your next exam? Check out available exams below.</p>
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="d-flex justify-content-end align-items-center">
                            <div class="me-3">
                                <small class="opacity-75">Student ID</small>
                                <h5 class="mb-0">STU-<?php echo str_pad($student_id, 5, '0', STR_PAD_LEFT); ?></h5>
                            </div>
                            <div class="user-avatar-lg">
                                <?php echo strtoupper(substr($student_name, 0, 1)); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Stats -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs fw-bold text-primary text-uppercase mb-1">
                            Exams Taken</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $stats['total_exams_taken'] ?? 0; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="bi bi-clipboard-data fa-2x text-gray-300"></i>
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
                        <div class="text-xs fw-bold text-success text-uppercase mb-1">
                            Exams Passed</div>
                        <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $stats['exams_passed'] ?? 0; ?></div>
                    </div>
                    <div class="col-auto">
                        <i class="bi bi-trophy fa-2x text-gray-300"></i>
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
                        <div class="text-xs fw-bold text-info text-uppercase mb-1">
                            Average Score</div>
                        <div class="h5 mb-0 fw-bold text-gray-800">
                            <?php echo number_format($stats['average_score'] ?? 0, 1); ?>%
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
                        <div class="text-xs fw-bold text-warning text-uppercase mb-1">
                            Best Score</div>
                        <div class="h5 mb-0 fw-bold text-gray-800">
                            <?php echo number_format($stats['best_score'] ?? 0, 1); ?>%
                        </div>
                    </div>
                    <div class="col-auto">
                        <i class="bi bi-star fa-2x text-gray-300"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Main Content Row -->
<div class="row">
    <!-- Available Exams -->
    <div class="col-xl-8 col-lg-7">
        <div class="card shadow mb-4">
            <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                <h6 class="m-0 fw-bold text-primary">Available Exams</h6>
                <a href="available_exam.php" class="btn btn-outline-primary">
                    <i class="bi bi-search me-1"></i> View all
                </a>
            </div>
            <div class="card-body">
                <?php if (mysqli_num_rows($available_exams) > 0): ?>
                    <div class="row">
                        <?php while($exam = mysqli_fetch_assoc($available_exams)): 
                            $status_class = $exam['exam_status'] == 'active' ? 'success' : ($exam['exam_status'] == 'upcoming' ? 'warning' : 'secondary');
                            $status_text = $exam['exam_status'] == 'active' ? 'Available Now' : ($exam['exam_status'] == 'upcoming' ? 'Upcoming' : 'Expired');
                        ?>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100 border-left-<?php echo $status_class; ?>">
                                <div class="card-body">
                                    <h6 class="card-title"><?php echo $exam['exam_title']; ?></h6>
                                    <p class="card-text text-muted small">
                                        <?php echo substr($exam['exam_description'], 0, 80); ?>...
                                    </p>
                                    
                                    <div class="mb-2">
                                        <span class="badge bg-<?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                                        <span class="badge bg-info"><?php echo $exam['total_questions']; ?> questions</span>
                                        <span class="badge bg-secondary"><?php echo $exam['exam_duration']; ?> mins</span>
                                    </div>
                                    
                                    <div class="small text-muted mb-2">
                                        <i class="bi bi-collection"></i> Pool: <?php echo $exam['pool_name']; ?><br>
                                        <i class="bi bi-calendar"></i> 
                                        <?php echo date('M d, Y', strtotime($exam['start_date'])); ?> 
                                        to <?php echo date('M d, Y', strtotime($exam['end_date'])); ?>
                                    </div>
                                    
                                    <?php if($exam['exam_status'] == 'active'): ?>
                                        <a href="take_exam.php?exam_id=<?php echo $exam['exam_id']; ?>" 
                                           class="btn btn-sm btn-success w-100">
                                            <i class="bi bi-play-circle"></i> Start Exam
                                        </a>
                                    <?php elseif($exam['exam_status'] == 'upcoming'): ?>
                                        <button class="btn btn-sm btn-outline-warning w-100" disabled>
                                            <i class="bi bi-clock"></i> Starts Soon
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary w-100" disabled>
                                            <i class="bi bi-x-circle"></i> Expired
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="bi bi-clipboard-x display-4 text-muted"></i>
                        <h5 class="mt-3 text-muted">No exams available</h5>
                        <p class="text-muted">Check back later for new exams.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Results -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Recent Results</h6>
            </div>
            <div class="card-body">
                <?php if (mysqli_num_rows($recent_results) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Exam</th>
                                    <th>Date</th>
                                    <th>Score</th>
                                    <th>Correct</th>
                                    <th>Result</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($result = mysqli_fetch_assoc($recent_results)): 
                                    $result_class = $result['percentage'] >= $result['passing_score'] ? 'success' : 'danger';
                                    $result_text = $result['percentage'] >= $result['passing_score'] ? 'Passed' : 'Failed';
                                ?>
                                <tr>
                                    <td><?php echo $result['exam_title']; ?></td>
                                    <td><?php echo date('M d, Y', strtotime($result['end_time'])); ?></td>
                                    <td>
                                        <strong><?php echo $result['score']; ?>/<?php echo $result['total_marks']; ?></strong>
                                        <br>
                                        <small><?php echo number_format($result['percentage'], 1); ?>%</small>
                                    </td>
                                    <td><?php echo $result['correct_answers']; ?>/<?php echo $result['total_questions']; ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $result_class; ?>">
                                            <?php echo $result_text; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="view_result.php?attempt_id=<?php echo $result['attempt_id']; ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye"></i> View
                                        </a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3">
                        <a href="results.php" class="btn btn-primary">View All Results</a>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="bi bi-clipboard-data display-4 text-muted"></i>
                        <h5 class="mt-3 text-muted">No results yet</h5>
                        <p class="text-muted">Take your first exam to see results here.</p>
                        <a href="exams.php" class="btn btn-primary">Browse Exams</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right Column -->
    <div class="col-xl-4 col-lg-5">
        <!-- Active Exams -->
        <?php if (mysqli_num_rows($active_exams) > 0): ?>
        <div class="card shadow mb-4 border-left-warning">
            <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                <h6 class="m-0 fw-bold text-warning">
                    <i class="bi bi-clock-history"></i> Exams in Progress
                </h6>
                <span class="badge bg-warning"><?php echo mysqli_num_rows($active_exams); ?></span>
            </div>
            <div class="card-body">
                <?php while($active = mysqli_fetch_assoc($active_exams)): 
                    $progress = min(100, ($active['minutes_elapsed'] / $active['exam_duration']) * 100);
                ?>
                <div class="mb-3">
                    <h6 class="fw-bold"><?php echo $active['exam_title']; ?></h6>
                    <div class="small text-muted mb-2">
                        Started: <?php echo date('h:i A', strtotime($active['start_time'])); ?>
                    </div>
                    <div class="progress mb-2" style="height: 10px;">
                        <div class="progress-bar bg-warning" role="progressbar" 
                             style="width: <?php echo $progress; ?>%">
                        </div>
                    </div>
                    <div class="d-flex justify-content-between small">
                        <span>Time used: <?php echo $active['minutes_elapsed']; ?>min</span>
                        <span>Remaining: <?php echo $active['minutes_remaining']; ?>min</span>
                    </div>
                    <a href="take_exam.php?exam_id=<?php echo $active['exam_id']; ?>" 
                       class="btn btn-sm btn-warning w-100 mt-2">
                        <i class="bi bi-play-fill"></i> Continue Exam
                    </a>
                </div>
                <hr>
                <?php endwhile; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Upcoming Exams -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Upcoming Exams</h6>
            </div>
            <div class="card-body">
                <?php if (mysqli_num_rows($upcoming_exams) > 0): ?>
                    <div class="list-group list-group-flush">
                        <?php while($upcoming = mysqli_fetch_assoc($upcoming_exams)): ?>
                        <div class="list-group-item border-0 px-0">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1"><?php echo $upcoming['exam_title']; ?></h6>
                                    <small class="text-muted">
                                        <i class="bi bi-calendar"></i> 
                                        <?php echo date('M d, Y h:i A', strtotime($upcoming['start_date'])); ?>
                                    </small>
                                </div>
                                <div class="text-end">
                                    <?php if($upcoming['hours_until_start'] > 24): ?>
                                        <span class="badge bg-info">
                                            <?php echo $upcoming['days_until_start']; ?> days
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">
                                            <?php echo $upcoming['hours_until_start']; ?> hours
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="mt-2">
                                <span class="badge bg-light text-dark">
                                    <i class="bi bi-collection"></i> <?php echo $upcoming['pool_name']; ?>
                                </span>
                                <span class="badge bg-light text-dark">
                                    <i class="bi bi-clock"></i> <?php echo $upcoming['exam_duration']; ?> mins
                                </span>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    <div class="text-center mt-3">
                        <a href="upcoming.php" class="btn btn-sm btn-outline-primary">View All Upcoming</a>
                    </div>
                <?php else: ?>
                    <div class="text-center py-3">
                        <i class="bi bi-calendar3 display-4 text-muted"></i>
                        <p class="text-muted mt-2">No upcoming exams scheduled</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Performance by Subject -->
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Performance by Subject</h6>
            </div>
            <div class="card-body">
                <?php if (mysqli_num_rows($performance_by_subject) > 0): ?>
                    <div class="chart-pie">
                        <canvas id="subjectPerformanceChart" height="200"></canvas>
                    </div>
                    <div class="mt-3 small">
                        <?php 
                        mysqli_data_seek($performance_by_subject, 0);
                        while($subject = mysqli_fetch_assoc($performance_by_subject)): 
                            $pass_rate = $subject['exams_taken'] > 0 ? 
                                round(($subject['passed'] / $subject['exams_taken']) * 100, 1) : 0;
                        ?>
                        <div class="d-flex justify-content-between mb-2">
                            <span><?php echo $subject['subject']; ?></span>
                            <span class="fw-bold"><?php echo number_format($subject['avg_percentage'], 1); ?>%</span>
                        </div>
                        <div class="progress mb-3" style="height: 8px;">
                            <div class="progress-bar bg-success" role="progressbar" 
                                 style="width: <?php echo $subject['avg_percentage']; ?>%">
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-3">
                        <i class="bi bi-bar-chart display-4 text-muted"></i>
                        <p class="text-muted mt-2">No performance data yet</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card shadow">
            <div class="card-header py-3">
                <h6 class="m-0 fw-bold text-primary">Quick Actions</h6>
            </div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-6">
                        <a href="exams.php" class="btn btn-outline-primary w-100 h-100 py-3">
                            <i class="bi bi-search display-6 d-block mb-2"></i>
                            Browse Exams
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="results.php" class="btn btn-outline-success w-100 h-100 py-3">
                            <i class="bi bi-clipboard-data display-6 d-block mb-2"></i>
                            View Results
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="profile.php" class="btn btn-outline-info w-100 h-100 py-3">
                            <i class="bi bi-person display-6 d-block mb-2"></i>
                            My Profile
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="leaderboard.php" class="btn btn-outline-warning w-100 h-100 py-3">
                            <i class="bi bi-trophy display-6 d-block mb-2"></i>
                            Leaderboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Additional CSS -->
<style>
.user-avatar-lg {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 1.5rem;
    text-transform: uppercase;
}

.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-info { border-left: 4px solid #36b9cc !important; }
.border-left-warning { border-left: 4px solid #f6c23e !important; }

.card:hover {
    transform: translateY(-2px);
    transition: transform 0.2s;
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}

.progress-bar {
    border-radius: 4px;
}
</style>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Subject Performance Chart
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('subjectPerformanceChart');
    if (ctx) {
        <?php
        mysqli_data_seek($performance_by_subject, 0);
        $labels = [];
        $data = [];
        $colors = ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74a3b', '#858796'];
        $i = 0;
        while($subject = mysqli_fetch_assoc($performance_by_subject)) {
            $labels[] = "'" . addslashes($subject['subject']) . "'";
            $data[] = $subject['avg_percentage'];
            $i++;
        }
        ?>
        
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: [<?php echo implode(', ', $labels); ?>],
                datasets: [{
                    data: [<?php echo implode(', ', $data); ?>],
                    backgroundColor: [
                        '#4e73df',
                        '#1cc88a',
                        '#36b9cc',
                        '#f6c23e',
                        '#e74a3b',
                        '#858796'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    }

    // Update active exam timers
    function updateActiveTimers() {
        document.querySelectorAll('.active-exam-timer').forEach(timer => {
            const remaining = parseInt(timer.dataset.remaining);
            if (remaining > 0) {
                timer.dataset.remaining = remaining - 1;
                const minutes = Math.floor((remaining - 1) / 60);
                const seconds = (remaining - 1) % 60;
                timer.textContent = `${minutes}:${seconds.toString().padStart(2, '0')}`;
            } else {
                timer.textContent = "Time's up!";
                timer.classList.add('text-danger');
            }
        });
    }
    setInterval(updateActiveTimers, 1000);
});

// Show notification function (for future use)
function showNotification(message) {
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-info alert-dismissible fade show';
    alertDiv.innerHTML = `
        <i class="bi bi-info-circle me-2"></i>${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    document.getElementById('alertsContainer').prepend(alertDiv);
    
    setTimeout(() => {
        alertDiv.remove();
    }, 5000);
}
</script>

<?php require_once '../includes/footer.php'; ?>