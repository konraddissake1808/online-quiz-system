<?php
require_once '../config/database.php';
requireRole('student');

$student_id = $_SESSION['user_id'];
$success = isset($_GET['success']) ? $_GET['success'] : '';
$error = isset($_GET['error']) ? $_GET['error'] : '';

// Handle enrollment
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['enroll_exam'])) {
    $exam_id = intval($_POST['exam_id']);
    
    // Check if already enrolled
    $check_sql = "SELECT * FROM enrollments 
                  WHERE student_id = $student_id 
                  AND exam_id = $exam_id";
    $check_result = mysqli_query($conn, $check_sql);
    
    if (mysqli_num_rows($check_result) > 0) {
        $error = "You are already enrolled in this exam!";
    } else {
        // Check exam availability
        $exam_sql = "SELECT * FROM exams 
                     WHERE exam_id = $exam_id 
                     AND status = 'active'
                     AND start_date <= NOW()
                     AND end_date >= NOW()";
        $exam_result = mysqli_query($conn, $exam_sql);
        
        if (mysqli_num_rows($exam_result) > 0) {
            $enroll_sql = "INSERT INTO enrollments (student_id, exam_id, enrolled_at) 
                           VALUES ($student_id, $exam_id, NOW())";
            
            if (mysqli_query($conn, $enroll_sql)) {
                $success = "Successfully enrolled in exam!";
                // You can add logSystemActivity function if needed
            } else {
                $error = "Error enrolling in exam: " . mysqli_error($conn);
            }
        } else {
            $error = "Exam is no longer available for enrollment!";
        }
    }
}

// Get search parameters
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$subject = isset($_GET['subject']) ? mysqli_real_escape_string($conn, $_GET['subject']) : '';
$difficulty = isset($_GET['difficulty']) ? mysqli_real_escape_string($conn, $_GET['difficulty']) : '';

// Build query for available exams - SIMPLIFIED VERSION
$available_exams_sql = "SELECT 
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
    (SELECT COUNT(*) FROM enrollments en WHERE en.exam_id = e.exam_id) as enrolled_count,
    (SELECT COUNT(*) FROM questions q WHERE q.pool_id = qp.pool_id) as total_pool_questions,
    CASE 
        WHEN e.start_date > NOW() THEN 'upcoming'
        WHEN e.end_date < NOW() THEN 'ended'
        ELSE 'active'
    END as availability_status
FROM exams e
JOIN question_pools qp ON e.pool_id = qp.pool_id
JOIN users u ON e.created_by = u.user_id
WHERE e.status = 'active'
AND e.end_date >= NOW()";

// Add search filters
$where_conditions = [];
if (!empty($search)) {
    $where_conditions[] = "(e.exam_title LIKE '%$search%' OR e.exam_description LIKE '%$search%' OR qp.subject LIKE '%$search%')";
}

if (!empty($subject)) {
    $where_conditions[] = "qp.subject = '$subject'";
}

if (count($where_conditions) > 0) {
    $available_exams_sql .= " AND " . implode(" AND ", $where_conditions);
}

$available_exams_sql .= " ORDER BY e.start_date ASC, e.exam_title ASC";

$available_exams_result = mysqli_query($conn, $available_exams_sql);

// Check for query error
if (!$available_exams_result) {
    die("SQL Error: " . mysqli_error($conn));
}

// Get enrolled exams for comparison
$enrolled_exams_sql = "SELECT exam_id FROM enrollments WHERE student_id = $student_id";
$enrolled_result = mysqli_query($conn, $enrolled_exams_sql);
$enrolled_exam_ids = [];
while($row = mysqli_fetch_assoc($enrolled_result)) {
    $enrolled_exam_ids[] = $row['exam_id'];
}

// Get distinct subjects for filter
$subjects_sql = "SELECT DISTINCT subject FROM question_pools WHERE subject IS NOT NULL ORDER BY subject";
$subjects_result = mysqli_query($conn, $subjects_sql);

// Get statistics
$stats_sql = "SELECT 
    COUNT(DISTINCT e.exam_id) as total_available,
    SUM(CASE WHEN e.start_date > NOW() THEN 1 ELSE 0 END) as upcoming,
    SUM(CASE WHEN NOW() BETWEEN e.start_date AND e.end_date THEN 1 ELSE 0 END) as active_now
FROM exams e
WHERE e.status = 'active'
AND e.end_date >= NOW()";

$stats_result = mysqli_query($conn, $stats_sql);
$stats = mysqli_fetch_assoc($stats_result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Available Exams - Browse & Enroll</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        .exam-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            overflow: hidden;
            margin-bottom: 25px;
        }
        .exam-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.15);
        }
        .exam-card.active {
            border-left: 5px solid #1cc88a;
        }
        .exam-card.upcoming {
            border-left: 5px solid #f6c23e;
        }
        .exam-card.ended {
            border-left: 5px solid #e74a3b;
        }
        .exam-header {
            background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
            color: white;
            padding: 20px;
        }
        .subject-badge {
            background: rgba(255,255,255,0.2);
            color: white;
            border-radius: 20px;
            padding: 5px 15px;
            font-size: 14px;
        }
        .enrolled-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #1cc88a;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .stats-card {
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            height: 100%;
            transition: transform 0.3s;
        }
        .stats-card:hover {
            transform: translateY(-5px);
        }
        .filter-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .search-box {
            position: relative;
        }
        .search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        .exam-meta {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            margin: 15px 0;
        }
        .meta-item {
            display: flex;
            align-items: center;
            color: #6c757d;
            font-size: 14px;
        }
        .meta-item i {
            margin-right: 5px;
        }
        .no-exams {
            text-align: center;
            padding: 60px 20px;
        }
        .no-exams-icon {
            font-size: 4rem;
            color: #dee2e6;
            margin-bottom: 20px;
        }
        .availability-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 5px;
        }
        .availability-active {
            background-color: #1cc88a;
        }
        .availability-upcoming {
            background-color: #f6c23e;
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
        
        <!-- Page Header -->
        <div class="d-sm-flex align-items-center justify-content-between mb-4">
            <div>
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="bi bi-search me-2"></i>
                    Available Exams
                </h1>
                <p class="text-muted">Browse and enroll in available exams</p>
            </div>
            <div>
                <a href="active_exams.php" class="btn btn-outline-primary">
                    <i class="bi bi-file-earmark-text me-1"></i> My Enrolled Exams
                </a>
            </div>
        </div>
        
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stats-card border-left-primary shadow">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Available Exams</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_available'] ?? 0; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-file-earmark-text fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stats-card border-left-success shadow">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Active Now</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['active_now'] ?? 0; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-play-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stats-card border-left-warning shadow">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Upcoming</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['upcoming'] ?? 0; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-calendar-week fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="stats-card border-left-info shadow">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Already Enrolled</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo count($enrolled_exam_ids); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-check-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <!-- Filters Sidebar -->
            <div class="col-lg-3 mb-4">
                <div class="filter-card">
                    <h5 class="mb-3">
                        <i class="bi bi-funnel me-2"></i>Filters
                    </h5>
                    
                    <form method="GET" id="filterForm">
                        <!-- Search -->
                        <div class="mb-3">
                            <label class="form-label">Search Exams</label>
                            <div class="search-box">
                                <i class="bi bi-search search-icon"></i>
                                <input type="text" class="form-control ps-4" name="search" 
                                       placeholder="Search by title or subject..." 
                                       value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        
                        <!-- Subject Filter -->
                        <div class="mb-3">
                            <label class="form-label">Subject</label>
                            <select class="form-select" name="subject" onchange="this.form.submit()">
                                <option value="">All Subjects</option>
                                <?php while($subject_row = mysqli_fetch_assoc($subjects_result)): ?>
                                <option value="<?php echo htmlspecialchars($subject_row['subject']); ?>"
                                    <?php echo $subject == $subject_row['subject'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($subject_row['subject']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <!-- Status Filter -->
                        <div class="mb-3">
                            <label class="form-label">Availability</label>
                            <select class="form-select" name="availability" onchange="this.form.submit()">
                                <option value="">All Exams</option>
                                <option value="active" <?php echo isset($_GET['availability']) && $_GET['availability'] == 'active' ? 'selected' : ''; ?>>Active Now</option>
                                <option value="upcoming" <?php echo isset($_GET['availability']) && $_GET['availability'] == 'upcoming' ? 'selected' : ''; ?>>Upcoming</option>
                            </select>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-filter me-1"></i> Apply Filters
                            </button>
                            <a href="available_exams.php" class="btn btn-outline-secondary">
                                <i class="bi bi-x-circle me-1"></i> Clear Filters
                            </a>
                        </div>
                    </form>
                    
                    <hr class="my-4">
                    
                    <!-- Quick Tips -->
                    <div class="mt-3">
                        <h6 class="mb-3">
                            <i class="bi bi-lightbulb me-2"></i>Quick Tips
                        </h6>
                        <ul class="list-unstyled small text-muted">
                            <li class="mb-2">
                                <i class="bi bi-check-circle text-success me-2"></i>
                                Enroll early to secure your spot
                            </li>
                            <li class="mb-2">
                                <i class="bi bi-clock text-warning me-2"></i>
                                Check exam dates before enrolling
                            </li>
                            <li class="mb-2">
                                <i class="bi bi-book text-info me-2"></i>
                                Review subject before taking exam
                            </li>
                            <li>
                                <i class="bi bi-people text-primary me-2"></i>
                                Popular exams fill up quickly
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            
            <!-- Exams List -->
            <div class="col-lg-9">
                <!-- Results Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h5 class="mb-0">
                            <?php 
                            $exam_count = mysqli_num_rows($available_exams_result);
                            echo "Found $exam_count " . ($exam_count == 1 ? 'exam' : 'exams');
                            ?>
                        </h5>
                        <?php if (!empty($search) || !empty($subject)): ?>
                            <small class="text-muted">
                                <?php if (!empty($search)) echo "Search: \"$search\" "; ?>
                                <?php if (!empty($subject)) echo "Subject: $subject"; ?>
                            </small>
                        <?php endif; ?>
                    </div>
                    <div>
                        <button class="btn btn-outline-secondary" onclick="toggleView()">
                            <i class="bi bi-grid" id="viewIcon"></i>
                            <span id="viewText">Grid View</span>
                        </button>
                    </div>
                </div>
                
                <?php if (mysqli_num_rows($available_exams_result) > 0): ?>
                    <div class="row" id="examsGrid">
                        <?php while($exam = mysqli_fetch_assoc($available_exams_result)): 
                            $is_enrolled = in_array($exam['exam_id'], $enrolled_exam_ids);
                            $is_active = $exam['availability_status'] == 'active';
                            $is_upcoming = $exam['availability_status'] == 'upcoming';
                            $card_class = $is_active ? 'active' : ($is_upcoming ? 'upcoming' : 'ended');
                        ?>
                        <div class="col-md-6 mb-4">
                            <div class="exam-card card <?php echo $card_class; ?>">
                                <?php if ($is_enrolled): ?>
                                    <div class="enrolled-badge">
                                        <i class="bi bi-check-circle me-1"></i> Enrolled
                                    </div>
                                <?php endif; ?>
                                
                                <div class="exam-header">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h5 class="card-title mb-2"><?php echo htmlspecialchars($exam['exam_title']); ?></h5>
                                            <span class="subject-badge"><?php echo htmlspecialchars($exam['subject']); ?></span>
                                        </div>
                                        <div class="text-end">
                                            <span class="availability-indicator <?php echo 'availability-' . $exam['availability_status']; ?>"></span>
                                            <small class="d-block">
                                                <?php echo ucfirst($exam['availability_status']); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card-body">
                                    <?php if ($exam['exam_description']): ?>
                                        <p class="card-text mb-3">
                                            <?php echo htmlspecialchars(substr($exam['exam_description'], 0, 120)); ?>
                                            <?php if (strlen($exam['exam_description']) > 120): ?>...<?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <div class="exam-meta">
                                        <span class="meta-item">
                                            <i class="bi bi-person"></i>
                                            <?php echo htmlspecialchars($exam['teacher_name']); ?>
                                        </span>
                                        <span class="meta-item">
                                            <i class="bi bi-question-circle"></i>
                                            <?php echo $exam['total_questions']; ?> questions
                                        </span>
                                        <span class="meta-item">
                                            <i class="bi bi-clock"></i>
                                            <?php echo $exam['exam_duration']; ?> min
                                        </span>
                                        <span class="meta-item">
                                            <i class="bi bi-percent"></i>
                                            Pass: <?php echo $exam['passing_score']; ?>%
                                        </span>
                                    </div>
                                    
                                    <div class="row align-items-center mt-3">
                                        <div class="col-6">
                                            <small class="text-muted">
                                                <i class="bi bi-calendar-check me-1"></i>
                                                <?php echo date('M d', strtotime($exam['start_date'])); ?> - 
                                                <?php echo date('M d', strtotime($exam['end_date'])); ?>
                                            </small>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">
                                                <i class="bi bi-people me-1"></i>
                                                <?php echo $exam['enrolled_count']; ?> enrolled
                                            </small>
                                        </div>
                                    </div>
                                    
                                    <div class="mt-4">
                                        <?php if ($is_enrolled): ?>
                                            <a href="quiz.php?exam_id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-success btn-sm w-100">
                                                <i class="bi bi-play-circle me-1"></i> Take Exam
                                            </a>
                                        <?php elseif ($is_active || $is_upcoming): ?>
                                            <form method="POST" class="mb-2">
                                                <input type="hidden" name="exam_id" value="<?php echo $exam['exam_id']; ?>">
                                                <button type="submit" name="enroll_exam" 
                                                        class="btn btn-primary btn-sm w-100"
                                                        onclick="return confirm('Enroll in <?php echo htmlspecialchars(addslashes($exam['exam_title'])); ?>?')">
                                                    <i class="bi bi-plus-circle me-1"></i> Enroll Now
                                                </button>
                                            </form>
                                            <a href="exam_details.php?id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-info btn-sm w-100">
                                                <i class="bi bi-info-circle me-1"></i> View Details
                                            </a>
                                        <?php else: ?>
                                            <button class="btn btn-secondary btn-sm w-100" disabled>
                                                <i class="bi bi-calendar-x me-1"></i> Exam Ended
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                <?php else: ?>
                    <div class="no-exams">
                        <div class="no-exams-icon">
                            <i class="bi bi-search"></i>
                        </div>
                        <h4 class="text-muted mb-3">No Exams Found</h4>
                        <p class="text-muted mb-4">
                            <?php if (!empty($search) || !empty($subject)): ?>
                                No exams match your search criteria. Try different filters.
                            <?php else: ?>
                                There are no exams available for enrollment at the moment.
                            <?php endif; ?>
                        </p>
                        <div class="d-flex justify-content-center gap-3">
                            <a href="available_exams.php" class="btn btn-primary">
                                <i class="bi bi-arrow-clockwise me-1"></i> Show All Exams
                            </a>
                            <a href="active_exams.php" class="btn btn-outline-secondary">
                                <i class="bi bi-file-earmark-text me-1"></i> View My Exams
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle between grid and table view
        let isGridView = true;
        
        function toggleView() {
            const gridView = document.getElementById('examsGrid');
            const tableView = document.getElementById('examsTable');
            const viewIcon = document.getElementById('viewIcon');
            const viewText = document.getElementById('viewText');
            
            if (isGridView) {
                // Switch to table view
                if (tableView) {
                    gridView.classList.add('d-none');
                    tableView.classList.remove('d-none');
                    viewIcon.className = 'bi bi-list';
                    viewText.textContent = 'List View';
                    isGridView = false;
                }
            } else {
                // Switch to grid view
                if (tableView) {
                    tableView.classList.add('d-none');
                    gridView.classList.remove('d-none');
                    viewIcon.className = 'bi bi-grid';
                    viewText.textContent = 'Grid View';
                    isGridView = true;
                }
            }
        }
        
        // Auto-submit filter form on search input after delay
        let searchTimeout;
        document.querySelector('input[name="search"]')?.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500);
        });
    </script>
</body>
</html>