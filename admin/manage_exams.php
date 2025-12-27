<?php
require_once '../config/database.php';
requireRole('admin');

$success = '';
$error = '';

// Handle exam actions
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    $exam_id = intval($_GET['id'] ?? 0);
    
    switch ($action) {
        case 'delete':
            if ($exam_id > 0) {
                // Check if exam has attempts
                $attempts = mysqli_fetch_assoc(mysqli_query($conn, 
                    "SELECT COUNT(*) as count FROM exam_attempts WHERE exam_id = $exam_id"));
                
                if ($attempts['count'] > 0) {
                    $error = "Cannot delete exam that has attempts. Archive it instead.";
                } else {
                    $delete = mysqli_query($conn, "DELETE FROM exams WHERE exam_id = $exam_id");
                    if ($delete) {
                        $success = "Exam deleted successfully!";
                        // Also delete related records (enrollments will cascade)
                        mysqli_query($conn, "DELETE FROM enrollments WHERE exam_id = $exam_id");
                    } else {
                        $error = "Error deleting exam: " . mysqli_error($conn);
                    }
                }
            }
            break;
            
        case 'toggle_status':
            if ($exam_id > 0) {
                $current = mysqli_fetch_assoc(mysqli_query($conn, 
                    "SELECT status FROM exams WHERE exam_id = $exam_id"));
                
                $new_status = $current['status'] == 'active' ? 'inactive' : 'active';
                $update = mysqli_query($conn, 
                    "UPDATE exams SET status = '$new_status' WHERE exam_id = $exam_id");
                
                if ($update) {
                    $success = "Exam status changed to $new_status!";
                } else {
                    $error = "Error updating exam status: " . mysqli_error($conn);
                }
            }
            break;
            
        case 'archive':
            if ($exam_id > 0) {
                $archive = mysqli_query($conn, 
                    "UPDATE exams SET status = 'archived' WHERE exam_id = $exam_id");
                
                if ($archive) {
                    $success = "Exam archived successfully!";
                } else {
                    $error = "Error archiving exam: " . mysqli_error($conn);
                }
            }
            break;
            
        case 'clone':
            if ($exam_id > 0) {
                // Clone exam
                $exam = mysqli_fetch_assoc(mysqli_query($conn, 
                    "SELECT * FROM exams WHERE exam_id = $exam_id"));
                
                if ($exam) {
                    unset($exam['exam_id']);
                    $exam['exam_title'] = $exam['exam_title'] . ' (Copy)';
                    $exam['status'] = 'draft';
                    $exam['created_at'] = date('Y-m-d H:i:s');
                    
                    $columns = implode(', ', array_keys($exam));
                    $values = "'" . implode("', '", array_map('mysqli_real_escape_string', array_fill(0, count($exam), $conn), $exam)) . "'";
                    
                    $clone = mysqli_query($conn, "INSERT INTO exams ($columns) VALUES ($values)");
                    
                    if ($clone) {
                        $new_exam_id = mysqli_insert_id($conn);
                        $success = "Exam cloned successfully! New Exam ID: $new_exam_id";
                    } else {
                        $error = "Error cloning exam: " . mysqli_error($conn);
                    }
                }
            }
            break;
    }
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_action'])) {
    $bulk_action = $_POST['bulk_action'];
    $selected_exams = $_POST['selected_exams'] ?? [];
    
    if (empty($selected_exams)) {
        $error = "No exams selected!";
    } else {
        $exam_ids = implode(',', array_map('intval', $selected_exams));
        
        switch ($bulk_action) {
            case 'activate':
                $update = mysqli_query($conn, 
                    "UPDATE exams SET status = 'active' WHERE exam_id IN ($exam_ids)");
                $affected = mysqli_affected_rows($conn);
                $success = "Activated $affected exam(s)!";
                break;
                
            case 'deactivate':
                $update = mysqli_query($conn, 
                    "UPDATE exams SET status = 'inactive' WHERE exam_id IN ($exam_ids)");
                $affected = mysqli_affected_rows($conn);
                $success = "Deactivated $affected exam(s)!";
                break;
                
            case 'archive':
                $update = mysqli_query($conn, 
                    "UPDATE exams SET status = 'archived' WHERE exam_id IN ($exam_ids)");
                $affected = mysqli_affected_rows($conn);
                $success = "Archived $affected exam(s)!";
                break;
                
            case 'delete':
                // Check for attempts first
                $attempts = mysqli_fetch_assoc(mysqli_query($conn, 
                    "SELECT COUNT(*) as count FROM exam_attempts WHERE exam_id IN ($exam_ids)"));
                
                if ($attempts['count'] > 0) {
                    $error = "Cannot delete exams that have attempts. Please archive them instead.";
                } else {
                    $delete = mysqli_query($conn, 
                        "DELETE FROM exams WHERE exam_id IN ($exam_ids)");
                    $affected = mysqli_affected_rows($conn);
                    $success = "Deleted $affected exam(s)!";
                }
                break;
        }
    }
}

// Get filter parameters
$filter_status = $_GET['status'] ?? 'all';
$filter_teacher = $_GET['teacher'] ?? '';
$filter_subject = $_GET['subject'] ?? '';
$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$search = $_GET['search'] ?? '';

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build query with filters
$where_conditions = ["1=1"];
$params = [];

if ($filter_status != 'all') {
    $where_conditions[] = "e.status = '" . mysqli_real_escape_string($conn, $filter_status) . "'";
}

if (!empty($filter_teacher)) {
    $where_conditions[] = "e.created_by = " . intval($filter_teacher);
}

if (!empty($filter_subject)) {
    $where_conditions[] = "p.subject = '" . mysqli_real_escape_string($conn, $filter_subject) . "'";
}

if (!empty($filter_date_from)) {
    $where_conditions[] = "DATE(e.created_at) >= '" . mysqli_real_escape_string($conn, $filter_date_from) . "'";
}

if (!empty($filter_date_to)) {
    $where_conditions[] = "DATE(e.created_at) <= '" . mysqli_real_escape_string($conn, $filter_date_to) . "'";
}

if (!empty($search)) {
    $search_term = mysqli_real_escape_string($conn, $search);
    $where_conditions[] = "(e.exam_title LIKE '%$search_term%' OR 
                          e.exam_description LIKE '%$search_term%' OR
                          p.pool_name LIKE '%$search_term%')";
}

$where_clause = implode(' AND ', $where_conditions);

// Get total count for pagination
$count_result = mysqli_query($conn, 
    "SELECT COUNT(*) as total 
     FROM exams e
     JOIN question_pools p ON e.pool_id = p.pool_id
     WHERE $where_clause");
$total_exams = mysqli_fetch_assoc($count_result)['total'];
$total_pages = ceil($total_exams / $limit);

// Get exams with pagination and statistics
$exams = mysqli_query($conn, 
    "SELECT e.*, 
            p.pool_name,
            p.subject,
            u.username as teacher_username,
            u.full_name as teacher_name,
            (SELECT COUNT(*) FROM enrollments WHERE exam_id = e.exam_id) as enrolled_students,
            (SELECT COUNT(*) FROM exam_attempts WHERE exam_id = e.exam_id AND status = 'completed') as attempts_completed,
            (SELECT COUNT(*) FROM exam_attempts WHERE exam_id = e.exam_id AND status = 'in_progress') as attempts_in_progress,
            (SELECT COUNT(*) FROM exam_attempts WHERE exam_id = e.exam_id AND status = 'completed' AND percentage >= e.passing_score) as passed_attempts,
            (SELECT AVG(percentage) FROM exam_attempts WHERE exam_id = e.exam_id AND status = 'completed') as avg_score
     FROM exams e
     JOIN question_pools p ON e.pool_id = p.pool_id
     JOIN users u ON e.created_by = u.user_id
     WHERE $where_clause 
     ORDER BY e.created_at DESC 
     LIMIT $limit OFFSET $offset");

// Get exam statistics
$stats = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT 
        COUNT(*) as total_exams,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_exams,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_exams,
        SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_exams,
        SUM(CASE WHEN status = 'archived' THEN 1 ELSE 0 END) as archived_exams,
        SUM(CASE WHEN NOW() BETWEEN start_date AND end_date THEN 1 ELSE 0 END) as currently_running,
        SUM(CASE WHEN start_date > NOW() THEN 1 ELSE 0 END) as upcoming_exams,
        SUM(CASE WHEN end_date < NOW() THEN 1 ELSE 0 END) as expired_exams
    FROM exams
"));

// Get all teachers for filter dropdown
$teachers = mysqli_query($conn, 
    "SELECT user_id, username, full_name 
     FROM users 
     WHERE user_type = 'teacher' 
     ORDER BY full_name");

// Get all subjects for filter dropdown
$subjects = mysqli_query($conn, 
    "SELECT DISTINCT subject 
     FROM question_pools 
     WHERE subject IS NOT NULL AND subject != '' 
     ORDER BY subject");
?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Manage Exams</h1>
        <div>
            <a href="exam_analytics.php" class="btn btn-info">
                <i class="bi bi-graph-up"></i> Analytics
            </a>
            <a href="create_exam.php" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Create New Exam
            </a>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Exams</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_exams']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-files fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                Active Exams</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['active_exams']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-play-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                Currently Running</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['currently_running']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-clock fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                Upcoming</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['upcoming_exams']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-calendar-plus fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                Draft Exams</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['draft_exams']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-pencil-square fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-secondary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">
                                Archived</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['archived_exams']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-archive fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters and Search -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Filter Exams</h6>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="all" <?php echo $filter_status == 'all' ? 'selected' : ''; ?>>All Status</option>
                        <option value="active" <?php echo $filter_status == 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="draft" <?php echo $filter_status == 'draft' ? 'selected' : ''; ?>>Draft</option>
                        <option value="inactive" <?php echo $filter_status == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        <option value="archived" <?php echo $filter_status == 'archived' ? 'selected' : ''; ?>>Archived</option>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Teacher</label>
                    <select name="teacher" class="form-select">
                        <option value="">All Teachers</option>
                        <?php while($teacher = mysqli_fetch_assoc($teachers)): ?>
                        <option value="<?php echo $teacher['user_id']; ?>" 
                            <?php echo $filter_teacher == $teacher['user_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($teacher['full_name'] ?: $teacher['username']); ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Subject</label>
                    <select name="subject" class="form-select">
                        <option value="">All Subjects</option>
                        <?php while($subject = mysqli_fetch_assoc($subjects)): ?>
                        <option value="<?php echo $subject['subject']; ?>" 
                            <?php echo $filter_subject == $subject['subject'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($subject['subject']); ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">From Date</label>
                    <input type="date" name="date_from" class="form-control" 
                           value="<?php echo htmlspecialchars($filter_date_from); ?>">
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">To Date</label>
                    <input type="date" name="date_to" class="form-control" 
                           value="<?php echo htmlspecialchars($filter_date_to); ?>">
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search exams..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                
                <div class="col-12">
                    <div class="btn-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search"></i> Apply Filters
                        </button>
                        <a href="manage_exams.php" class="btn btn-outline-secondary">
                            <i class="bi bi-x-circle"></i> Clear All
                        </a>
                        <button type="button" class="btn btn-info" onclick="toggleAdvancedFilters()">
                            <i class="bi bi-funnel"></i> Advanced
                        </button>
                    </div>
                </div>
                
                <!-- Advanced Filters (Hidden by default) -->
                <div id="advancedFilters" class="row mt-3" style="display: none;">
                    <div class="col-md-3">
                        <label class="form-label">Min Questions</label>
                        <input type="number" name="min_questions" class="form-control" min="1" 
                               value="<?php echo $_GET['min_questions'] ?? ''; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Max Questions</label>
                        <input type="number" name="max_questions" class="form-control" min="1" 
                               value="<?php echo $_GET['max_questions'] ?? ''; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Min Duration (mins)</label>
                        <input type="number" name="min_duration" class="form-control" min="1" 
                               value="<?php echo $_GET['min_duration'] ?? ''; ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Max Duration (mins)</label>
                        <input type="number" name="max_duration" class="form-control" min="1" 
                               value="<?php echo $_GET['max_duration'] ?? ''; ?>">
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Exams Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                All Exams (<?php echo number_format($total_exams); ?> found)
            </h6>
            <div class="btn-group">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllExams()">
                    <i class="bi bi-check-all"></i> Select All
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#bulkActionModal">
                    <i class="bi bi-gear"></i> Bulk Actions
                </button>
                <a href="export_exams.php?<?php echo http_build_query($_GET); ?>" class="btn btn-sm btn-outline-success">
                    <i class="bi bi-download"></i> Export
                </a>
            </div>
        </div>
        <div class="card-body">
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
            
            <form id="examsForm" method="POST">
                <div class="table-responsive">
                    <table class="table table-hover" id="examsTable">
                        <thead>
                            <tr>
                                <th width="50">
                                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                                </th>
                                <th>Exam Details</th>
                                <th>Status</th>
                                <th>Statistics</th>
                                <th>Schedule</th>
                                <th>Teacher</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($exams) > 0): ?>
                                <?php while($exam = mysqli_fetch_assoc($exams)): 
                                    $status_class = $exam['status'] == 'active' ? 'success' : 
                                                   ($exam['status'] == 'draft' ? 'warning' : 
                                                   ($exam['status'] == 'inactive' ? 'secondary' : 'danger'));
                                    $status_text = ucfirst($exam['status']);
                                    
                                    // Determine exam time status
                                    $now = time();
                                    $start = strtotime($exam['start_date']);
                                    $end = strtotime($exam['end_date']);
                                    
                                    if ($now < $start) {
                                        $time_status = 'upcoming';
                                        $time_class = 'info';
                                        $time_text = 'Upcoming';
                                    } elseif ($now > $end) {
                                        $time_status = 'expired';
                                        $time_class = 'secondary';
                                        $time_text = 'Expired';
                                    } else {
                                        $time_status = 'running';
                                        $time_class = 'success';
                                        $time_text = 'Running';
                                    }
                                    
                                    // Calculate pass rate
                                    $pass_rate = $exam['attempts_completed'] > 0 ? 
                                        round(($exam['passed_attempts'] / $exam['attempts_completed']) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_exams[]" 
                                               value="<?php echo $exam['exam_id']; ?>"
                                               class="exam-checkbox">
                                    </td>
                                    <td>
                                        <div>
                                            <strong><?php echo htmlspecialchars($exam['exam_title']); ?></strong>
                                            <div class="small text-muted">
                                                <?php echo substr(htmlspecialchars($exam['exam_description']), 0, 100); ?>...
                                            </div>
                                            <div class="mt-1">
                                                <span class="badge bg-info">
                                                    <i class="bi bi-collection"></i> <?php echo $exam['pool_name']; ?>
                                                </span>
                                                <span class="badge bg-secondary">
                                                    <i class="bi bi-question-circle"></i> <?php echo $exam['total_questions']; ?> questions
                                                </span>
                                                <span class="badge bg-secondary">
                                                    <i class="bi bi-clock"></i> <?php echo $exam['exam_duration']; ?> mins
                                                </span>
                                                <span class="badge bg-dark">
                                                    Pass: <?php echo $exam['passing_score']; ?>%
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $status_class; ?>">
                                            <?php echo $status_text; ?>
                                        </span>
                                        <br>
                                        <span class="badge bg-<?php echo $time_class; ?> mt-1">
                                            <?php echo $time_text; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="small">
                                            <div>
                                                <i class="bi bi-people"></i> 
                                                <?php echo $exam['enrolled_students']; ?> enrolled
                                            </div>
                                            <div>
                                                <i class="bi bi-clipboard-data"></i> 
                                                <?php echo $exam['attempts_completed']; ?> completed
                                            </div>
                                            <div>
                                                <i class="bi bi-clock-history"></i> 
                                                <?php echo $exam['attempts_in_progress']; ?> in progress
                                            </div>
                                            <div>
                                                <i class="bi bi-graph-up"></i> 
                                                <?php echo number_format($exam['avg_score'], 1); ?>% avg
                                            </div>
                                            <div class="progress mt-1" style="height: 5px;">
                                                <div class="progress-bar bg-success" 
                                                     style="width: <?php echo $pass_rate; ?>%"></div>
                                            </div>
                                            <small><?php echo $pass_rate; ?>% pass rate</small>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="small">
                                            <div>
                                                <i class="bi bi-calendar-check"></i> 
                                                <?php echo date('M d, Y', strtotime($exam['start_date'])); ?>
                                            </div>
                                            <div>
                                                <i class="bi bi-calendar-x"></i> 
                                                <?php echo date('M d, Y', strtotime($exam['end_date'])); ?>
                                            </div>
                                            <div class="mt-1">
                                                <?php if ($time_status == 'upcoming'): ?>
                                                    <span class="text-info">
                                                        Starts in <?php echo date_diff(date_create(), date_create($exam['start_date']))->format('%a days'); ?>
                                                    </span>
                                                <?php elseif ($time_status == 'running'): ?>
                                                    <span class="text-success">
                                                        Ends in <?php echo date_diff(date_create(), date_create($exam['end_date']))->format('%a days'); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">
                                                        Ended <?php echo date_diff(date_create($exam['end_date']), date_create())->format('%a days ago'); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="user-avatar-xs me-2">
                                                <?php echo strtoupper(substr($exam['teacher_username'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="small fw-bold"><?php echo htmlspecialchars($exam['teacher_name']); ?></div>
                                                <div class="small text-muted"><?php echo $exam['teacher_username']; ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?php echo date('M d, Y', strtotime($exam['created_at'])); ?><br>
                                            <?php echo date('H:i', strtotime($exam['created_at'])); ?>
                                        </small>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <a href="view_exam.php?id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-primary" title="View">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <a href="edit_exam.php?id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-warning" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <a href="exam_results.php?exam_id=<?php echo $exam['exam_id']; ?>" 
                                               class="btn btn-outline-info" title="Results">
                                                <i class="bi bi-clipboard-data"></i>
                                            </a>
                                            <div class="dropdown">
                                                <button class="btn btn-outline-secondary dropdown-toggle" 
                                                        type="button" data-bs-toggle="dropdown">
                                                    <i class="bi bi-three-dots"></i>
                                                </button>
                                                <ul class="dropdown-menu">
                                                    <li>
                                                        <a class="dropdown-item" href="?action=clone&id=<?php echo $exam['exam_id']; ?>">
                                                            <i class="bi bi-copy"></i> Clone Exam
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="?action=toggle_status&id=<?php echo $exam['exam_id']; ?>">
                                                            <i class="bi bi-power"></i> Toggle Status
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <a class="dropdown-item" href="?action=archive&id=<?php echo $exam['exam_id']; ?>">
                                                            <i class="bi bi-archive"></i> Archive
                                                        </a>
                                                    </li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <a class="dropdown-item text-danger" 
                                                           href="?action=delete&id=<?php echo $exam['exam_id']; ?>" 
                                                           onclick="return confirm('Delete exam: <?php echo addslashes($exam['exam_title']); ?>?')">
                                                            <i class="bi bi-trash"></i> Delete
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4">
                                        <i class="bi bi-file-text display-4 text-muted"></i>
                                        <h5 class="mt-3 text-muted">No exams found</h5>
                                        <p class="text-muted">Try changing your filters or create a new exam.</p>
                                        <a href="create_exam.php" class="btn btn-primary">Create New Exam</a>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="Page navigation">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" 
                               href="?page=<?php echo $page-1; ?>&status=<?php echo $filter_status; ?>&teacher=<?php echo $filter_teacher; ?>&subject=<?php echo urlencode($filter_subject); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>&search=<?php echo urlencode($search); ?>">
                                Previous
                            </a>
                        </li>
                        
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        if ($start_page > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?page=1&status=' . $filter_status . '&teacher=' . $filter_teacher . '&subject=' . urlencode($filter_subject) . '&date_from=' . urlencode($filter_date_from) . '&date_to=' . urlencode($filter_date_to) . '&search=' . urlencode($search) . '">1</a></li>';
                            if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" 
                                   href="?page=<?php echo $i; ?>&status=<?php echo $filter_status; ?>&teacher=<?php echo $filter_teacher; ?>&subject=<?php echo urlencode($filter_subject); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>&search=<?php echo urlencode($search); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        if ($end_page < $total_pages) {
                            if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&status=' . $filter_status . '&teacher=' . $filter_teacher . '&subject=' . urlencode($filter_subject) . '&date_from=' . urlencode($filter_date_from) . '&date_to=' . urlencode($filter_date_to) . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
                        }
                        ?>
                        
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" 
                               href="?page=<?php echo $page+1; ?>&status=<?php echo $filter_status; ?>&teacher=<?php echo $filter_teacher; ?>&subject=<?php echo urlencode($filter_subject); ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>&search=<?php echo urlencode($search); ?>">
                                Next
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Action Modal -->
<div class="modal fade" id="bulkActionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="bulkActionForm">
                <div class="modal-header">
                    <h5 class="modal-title">Bulk Actions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Action</label>
                        <select name="bulk_action" class="form-select" onchange="toggleBulkOptions(this.value)">
                            <option value="">Select action...</option>
                            <option value="activate">Activate Exams</option>
                            <option value="deactivate">Deactivate Exams</option>
                            <option value="archive">Archive Exams</option>
                            <option value="delete">Delete Exams</option>
                        </select>
                    </div>
                    
                    <div id="bulkOptions" style="display: none;">
                        <div id="deleteWarning" style="display: none;">
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle"></i>
                                <strong>Warning:</strong> This will permanently delete selected exams!
                                Exams with student attempts cannot be deleted.
                            </div>
                        </div>
                        
                        <div id="archiveInfo" style="display: none;">
                            <div class="alert alert-warning">
                                <i class="bi bi-archive"></i>
                                Archived exams will be hidden from normal views but preserved for records.
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <label class="form-check-label">
                            <input type="checkbox" class="form-check-input" name="confirm_action" required>
                            I confirm I want to perform this action on selected exams
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="bulkActionBtn" disabled>Apply Action</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Quick Stats Modal -->
<div class="modal fade" id="quickStatsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Exam Statistics Summary</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6>Status Distribution</h6>
                        <canvas id="statusChart" height="200"></canvas>
                    </div>
                    <div class="col-md-6">
                        <h6>Time Status</h6>
                        <canvas id="timeChart" height="200"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.user-avatar-xs {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 0.8rem;
    text-transform: uppercase;
}

.badge {
    font-size: 0.7rem;
    padding: 3px 6px;
}

.table-hover tbody tr:hover {
    background-color: rgba(0, 0, 0, 0.02);
}

.progress {
    border-radius: 3px;
}

.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}

.dropdown-menu {
    min-width: 200px;
}
</style>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Select all checkboxes
function toggleSelectAll(source) {
    const checkboxes = document.querySelectorAll('.exam-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = source.checked;
    });
    updateBulkButton();
}

function selectAllExams() {
    document.getElementById('selectAll').click();
}

// Toggle advanced filters
function toggleAdvancedFilters() {
    const filters = document.getElementById('advancedFilters');
    filters.style.display = filters.style.display === 'none' ? 'block' : 'none';
}

// Bulk actions
function toggleBulkOptions(action) {
    const bulkOptions = document.getElementById('bulkOptions');
    const deleteWarning = document.getElementById('deleteWarning');
    const archiveInfo = document.getElementById('archiveInfo');
    const bulkBtn = document.getElementById('bulkActionBtn');
    
    if (action) {
        bulkOptions.style.display = 'block';
        bulkBtn.disabled = false;
    } else {
        bulkOptions.style.display = 'none';
        bulkBtn.disabled = true;
    }
    
    // Hide all options first
    deleteWarning.style.display = 'none';
    archiveInfo.style.display = 'none';
    
    // Show relevant option
    if (action === 'delete') {
        deleteWarning.style.display = 'block';
    } else if (action === 'archive') {
        archiveInfo.style.display = 'block';
    }
}

// Update bulk action button state
function updateBulkButton() {
    const checked = document.querySelectorAll('.exam-checkbox:checked').length;
    const bulkBtn = document.getElementById('bulkActionBtn');
    
    if (bulkBtn) {
        bulkBtn.disabled = checked === 0;
    }
}

// Check for selected checkboxes
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.exam-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateBulkButton);
    });
    
    // Bulk form submission
    document.getElementById('bulkActionForm')?.addEventListener('submit', function(e) {
        const action = this.querySelector('select[name="bulk_action"]').value;
        const checked = document.querySelectorAll('.exam-checkbox:checked').length;
        
        if (checked === 0) {
            e.preventDefault();
            alert('Please select at least one exam!');
            return false;
        }
        
        if (action === 'delete') {
            if (!confirm(`Are you sure you want to delete ${checked} exam(s)? This action cannot be undone.`)) {
                e.preventDefault();
                return false;
            }
        }
    });
    
    // Quick stats charts
    const statusCtx = document.getElementById('statusChart');
    const timeCtx = document.getElementById('timeChart');
    
    if (statusCtx) {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Active', 'Draft', 'Inactive', 'Archived'],
                datasets: [{
                    data: [
                        <?php echo $stats['active_exams']; ?>,
                        <?php echo $stats['draft_exams']; ?>,
                        <?php echo $stats['inactive_exams']; ?>,
                        <?php echo $stats['archived_exams']; ?>
                    ],
                    backgroundColor: ['#1cc88a', '#f6c23e', '#858796', '#e74a3b'],
                    borderWidth: 1
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }
    
    if (timeCtx) {
        new Chart(timeCtx, {
            type: 'pie',
            data: {
                labels: ['Currently Running', 'Upcoming', 'Expired'],
                datasets: [{
                    data: [
                        <?php echo $stats['currently_running']; ?>,
                        <?php echo $stats['upcoming_exams']; ?>,
                        <?php echo $stats['expired_exams']; ?>
                    ],
                    backgroundColor: ['#4e73df', '#36b9cc', '#858796'],
                    borderWidth: 1
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }
});

// Quick search in table
function quickSearch() {
    const input = document.getElementById('quickSearch');
    const filter = input.value.toLowerCase();
    const table = document.getElementById('examsTable');
    const tr = table.getElementsByTagName('tr');
    
    for (let i = 1; i < tr.length; i++) {
        const td = tr[i].getElementsByTagName('td')[1]; // Exam details column
        if (td) {
            const txtValue = td.textContent || td.innerText;
            if (txtValue.toLowerCase().indexOf(filter) > -1) {
                tr[i].style.display = '';
            } else {
                tr[i].style.display = 'none';
            }
        }
    }
}

// Show quick stats
function showQuickStats() {
    const modal = new bootstrap.Modal(document.getElementById('quickStatsModal'));
    modal.show();
}

// Export filtered exams
function exportExams(format) {
    const params = new URLSearchParams(window.location.search);
    params.set('format', format);
    window.location.href = 'export_exams.php?' + params.toString();
}
</script>

<?php require_once '../includes/footer.php'; ?>