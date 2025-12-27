<?php
require_once '../config/database.php';
requireRole('admin');

// Define the logSystemActivity function BEFORE it's called
function logSystemActivity($action_type, $description, $user_id = null, $severity = 'info', $related_id = null, $related_table = null) {
    global $conn;
    
    $user_id = $user_id ?? ($_SESSION['user_id'] ?? null);
    $username = $_SESSION['username'] ?? 'system';
    $user_type = $_SESSION['user_type'] ?? 'system';
    $ip_address = getClientIP();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    // Check if table exists and create it if it doesn't
    $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'system_logs'");
    if (mysqli_num_rows($table_check) == 0) {
        createSystemLogsTable();
    }
    
    $stmt = mysqli_prepare($conn, 
        "INSERT INTO system_logs (user_id, user_type, username, action_type, action_description, 
         ip_address, user_agent, related_id, related_table, severity) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    
    if (!$stmt) {
        error_log("Prepare failed: " . mysqli_error($conn));
        return false;
    }
    
    mysqli_stmt_bind_param($stmt, 'issssssiss', 
        $user_id, $user_type, $username, $action_type, $description, 
        $ip_address, $user_agent, $related_id, $related_table, $severity);
    
    $result = mysqli_stmt_execute($stmt);
    if (!$result) {
        error_log("Execute failed: " . mysqli_error($conn));
        return false;
    }
    
    $insert_id = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    return $insert_id;
}

// Helper function to create the system_logs table
function createSystemLogsTable() {
    global $conn;
    
    $create_table_sql = "CREATE TABLE IF NOT EXISTS system_logs (
        log_id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NULL,
        user_type VARCHAR(20),
        username VARCHAR(50),
        action_type VARCHAR(50) NOT NULL,
        action_description TEXT NOT NULL,
        ip_address VARCHAR(45),
        user_agent TEXT,
        related_id INT NULL,
        related_table VARCHAR(50),
        old_data JSON,
        new_data JSON,
        severity ENUM('info', 'warning', 'error', 'critical') DEFAULT 'info',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created_at (created_at),
        INDEX idx_action_type (action_type),
        INDEX idx_user_id (user_id),
        INDEX idx_severity (severity),
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if (!mysqli_query($conn, $create_table_sql)) {
        error_log("Error creating system_logs table: " . mysqli_error($conn));
        return false;
    }
    
    return true;
}

// Helper function to get client IP
function getClientIP() {
    $ipaddress = '';
    if (isset($_SERVER['HTTP_CLIENT_IP']))
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_X_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    else if(isset($_SERVER['REMOTE_ADDR']))
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    else
        $ipaddress = 'UNKNOWN';
    return $ipaddress;
}

// Function to get action type color
function getActionColor($action_type) {
    $colors = [
        // Authentication
        'login' => 'success',
        'login_failed' => 'danger',
        'logout' => 'secondary',
        'password_reset' => 'info',
        
        // User Management
        'user_create' => 'primary',
        'user_update' => 'warning',
        'user_delete' => 'danger',
        
        // Exam Actions
        'exam_created' => 'success',
        'exam_updated' => 'warning',
        'exam_deleted' => 'danger',
        'exam_started' => 'info',
        'exam_submitted' => 'success',
        
        // Question Pool
        'question_added' => 'info',
        'question_updated' => 'warning',
        
        // System
        'system_backup' => 'info',
        'log_cleanup' => 'warning',
        'system_error' => 'danger',
        'system_log_view' => 'info',
        'log_bulk_delete' => 'warning',
    ];
    
    return $colors[$action_type] ?? 'secondary';
}

// Function to get severity badge
function getSeverityBadge($severity) {
    $badges = [
        'info' => 'bg-info',
        'warning' => 'bg-warning',
        'error' => 'bg-danger',
        'critical' => 'bg-dark'
    ];
    
    return $badges[$severity] ?? 'bg-secondary';
}

// Create system_logs table if not exists
// Function to ensure system_logs table has correct structure
// Drop and recreate the table with all required columns
$drop_table_sql = "DROP TABLE IF EXISTS system_logs";
mysqli_query($conn, $drop_table_sql);

// Create system_logs table with all required columns
$create_table_sql = "CREATE TABLE system_logs (
    log_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NULL,
    user_type VARCHAR(20),
    username VARCHAR(50),
    action_type VARCHAR(50) NOT NULL,
    action_description TEXT NOT NULL,
    severity ENUM('info', 'warning', 'error', 'critical') DEFAULT 'info',
    ip_address VARCHAR(45),
    user_agent TEXT,
    related_id INT NULL,
    related_table VARCHAR(50),
    old_data JSON,
    new_data JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_created_at (created_at),
    INDEX idx_action_type (action_type),
    INDEX idx_user_id (user_id),
    INDEX idx_severity (severity),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (mysqli_query($conn, $create_table_sql)) {
    error_log("System logs table created successfully");
} else {
    error_log("Error creating system_logs table: " . mysqli_error($conn));
    // Try without foreign key if that's causing issues
    $create_table_sql2 = "CREATE TABLE system_logs (
        log_id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NULL,
        user_type VARCHAR(20),
        username VARCHAR(50),
        action_type VARCHAR(50) NOT NULL,
        action_description TEXT NOT NULL,
        severity ENUM('info', 'warning', 'error', 'critical') DEFAULT 'info',
        ip_address VARCHAR(45),
        user_agent TEXT,
        related_id INT NULL,
        related_table VARCHAR(50),
        old_data JSON,
        new_data JSON,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created_at (created_at),
        INDEX idx_action_type (action_type),
        INDEX idx_user_id (user_id),
        INDEX idx_severity (severity)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    mysqli_query($conn, $create_table_sql2);
}

// Create audit_logs table
$create_audit_table = "CREATE TABLE IF NOT EXISTS audit_logs (
    audit_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NULL,
    table_name VARCHAR(50) NOT NULL,
    record_id INT NOT NULL,
    action ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
    old_data JSON,
    new_data JSON,
    changes TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $create_audit_table);

// Create audit_logs table for important changes
$create_audit_table = "CREATE TABLE IF NOT EXISTS audit_logs (
    audit_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NULL,
    table_name VARCHAR(50) NOT NULL,
    record_id INT NOT NULL,
    action ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
    old_data JSON,
    new_data JSON,
    changes TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
mysqli_query($conn, $create_audit_table);

// Log viewing action - with error handling
try {
    logSystemActivity('system_log_view', 'Admin viewed system logs', $_SESSION['user_id']);
} catch (Exception $e) {
    error_log("Error logging system activity: " . $e->getMessage());
}

$success = '';
$error = '';

// Handle log actions
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    $log_id = intval($_GET['id'] ?? 0);
    
    switch ($action) {
        case 'clear_logs':
            $days = intval($_GET['days'] ?? 30);
            $clear = mysqli_query($conn, 
                "DELETE FROM system_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL $days DAY)");
            
            if ($clear) {
                $deleted = mysqli_affected_rows($conn);
                $success = "Cleared $deleted log entries older than $days days!";
                logSystemActivity('log_cleanup', "Cleared $deleted old log entries", $_SESSION['user_id']);
            } else {
                $error = "Error clearing logs: " . mysqli_error($conn);
            }
            break;
            
        case 'delete_log':
            if ($log_id > 0) {
                $delete = mysqli_query($conn, "DELETE FROM system_logs WHERE log_id = $log_id");
                if ($delete) {
                    $success = "Log entry deleted successfully!";
                } else {
                    $error = "Error deleting log entry: " . mysqli_error($conn);
                }
            }
            break;
            
        case 'export':
            exportLogs();
            exit;
    }
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_action'])) {
    $bulk_action = $_POST['bulk_action'];
    $selected_logs = $_POST['selected_logs'] ?? [];
    
    if (empty($selected_logs)) {
        $error = "No logs selected!";
    } else {
        $log_ids = implode(',', array_map('intval', $selected_logs));
        
        switch ($bulk_action) {
            case 'delete':
                $delete = mysqli_query($conn, 
                    "DELETE FROM system_logs WHERE log_id IN ($log_ids)");
                $affected = mysqli_affected_rows($conn);
                $success = "Deleted $affected log entries!";
                logSystemActivity('log_bulk_delete', "Deleted $affected log entries", $_SESSION['user_id']);
                break;
                
            case 'export_selected':
                exportSelectedLogs($log_ids);
                exit;
        }
    }
}

// Get filter parameters
$filter_type = $_GET['type'] ?? 'all';
$filter_user = $_GET['user'] ?? '';
$filter_severity = $_GET['severity'] ?? 'all';
$filter_date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$filter_date_to = $_GET['date_to'] ?? date('Y-m-d');
$filter_action = $_GET['action_search'] ?? '';
$filter_ip = $_GET['ip'] ?? '';

$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

// Build query with filters
$where_conditions = ["1=1"];

if ($filter_type != 'all') {
    $where_conditions[] = "sl.action_type = '" . mysqli_real_escape_string($conn, $filter_type) . "'";
}

if (!empty($filter_user)) {
    if (is_numeric($filter_user)) {
        $where_conditions[] = "sl.user_id = " . intval($filter_user);
    } else {
        $where_conditions[] = "sl.username LIKE '%" . mysqli_real_escape_string($conn, $filter_user) . "%'";
    }
}

if ($filter_severity != 'all') {
    $where_conditions[] = "sl.severity = '" . mysqli_real_escape_string($conn, $filter_severity) . "'";
}

if (!empty($filter_date_from)) {
    $where_conditions[] = "DATE(sl.created_at) >= '" . mysqli_real_escape_string($conn, $filter_date_from) . "'";
}

if (!empty($filter_date_to)) {
    $where_conditions[] = "DATE(sl.created_at) <= '" . mysqli_real_escape_string($conn, $filter_date_to) . "'";
}

if (!empty($filter_action)) {
    $where_conditions[] = "sl.action_description LIKE '%" . mysqli_real_escape_string($conn, $filter_action) . "%'";
}

if (!empty($filter_ip)) {
    $where_conditions[] = "sl.ip_address LIKE '%" . mysqli_real_escape_string($conn, $filter_ip) . "%'";
}

$where_clause = implode(' AND ', $where_conditions);

// Get total count for pagination
$count_result = mysqli_query($conn, "SELECT COUNT(*) as total FROM system_logs sl WHERE $where_clause");
$total_logs = 0;
if ($count_result) {
    $count_data = mysqli_fetch_assoc($count_result);
    $total_logs = $count_data['total'];
}
$total_pages = ceil($total_logs / $limit);

// Get logs with pagination
$logs_query = "SELECT sl.*, u.full_name, u.user_type as user_role
     FROM system_logs sl
     LEFT JOIN users u ON sl.user_id = u.user_id
     WHERE $where_clause 
     ORDER BY sl.created_at DESC 
     LIMIT $limit OFFSET $offset";
$logs = mysqli_query($conn, $logs_query);

// Get log statistics - updated to handle missing severity column
$stats_query = "
    SELECT 
        COUNT(*) as total_logs,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as logs_today,
        SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as logs_this_week,
        COUNT(DISTINCT user_id) as active_users,
        COUNT(DISTINCT ip_address) as unique_ips,
        0 as error_logs, -- Placeholder if severity column doesn't exist
        (SELECT action_type FROM system_logs GROUP BY action_type ORDER BY COUNT(*) DESC LIMIT 1) as most_common_action
    FROM system_logs
    WHERE $where_clause
";
$stats_result = mysqli_query($conn, $stats_query);
$stats = ['total_logs' => 0, 'logs_today' => 0, 'logs_this_week' => 0, 'active_users' => 0, 
          'unique_ips' => 0, 'error_logs' => 0, 'most_common_action' => 'N/A'];
if ($stats_result) {
    $stats = mysqli_fetch_assoc($stats_result);
    if (!$stats) $stats = ['total_logs' => 0, 'logs_today' => 0, 'logs_this_week' => 0, 'active_users' => 0, 
                          'unique_ips' => 0, 'error_logs' => 0, 'most_common_action' => 'N/A'];
}

// Get action type distribution
$action_types = mysqli_query($conn, "
    SELECT action_type, severity, COUNT(*) as count
    FROM system_logs
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY action_type, severity
    ORDER BY count DESC
    LIMIT 15
");

// Get recent user activity
$recent_users = mysqli_query($conn, "
    SELECT u.user_id, u.username, u.full_name, u.user_type,
           MAX(sl.created_at) as last_activity,
           COUNT(sl.log_id) as total_actions,
           COUNT(CASE WHEN sl.severity = 'error' THEN 1 END) as error_count
    FROM users u
    LEFT JOIN system_logs sl ON u.user_id = sl.user_id
    WHERE sl.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY u.user_id, u.username, u.full_name, u.user_type
    HAVING total_actions > 0
    ORDER BY last_activity DESC
    LIMIT 10
");

// Get error logs
$error_logs = mysqli_query($conn, "
    SELECT * FROM system_logs 
    WHERE (severity = 'error' OR severity = 'critical')
    AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    ORDER BY created_at DESC 
    LIMIT 10
");

// Function to export logs
function exportLogs() {
    global $conn, $where_clause;
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="system_logs_' . date('Y-m-d_H-i') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    
    // Headers
    fputcsv($output, ['ID', 'Timestamp', 'User ID', 'Username', 'User Type', 'Action Type', 
                      'Description', 'Severity', 'IP Address', 'Related ID', 'Related Table']);
    
    $export_logs = mysqli_query($conn, 
        "SELECT * FROM system_logs 
         WHERE $where_clause 
         ORDER BY created_at DESC");
    
    if ($export_logs) {
        while ($log = mysqli_fetch_assoc($export_logs)) {
            fputcsv($output, [
                $log['log_id'],
                $log['created_at'],
                $log['user_id'],
                $log['username'],
                $log['user_type'],
                $log['action_type'],
                $log['action_description'],
                $log['severity'],
                $log['ip_address'],
                $log['related_id'],
                $log['related_table']
            ]);
        }
    }
    
    fclose($output);
    exit;
}

// Function to export selected logs
function exportSelectedLogs($log_ids) {
    global $conn;
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="selected_logs_' . date('Y-m-d_H-i') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    
    // Headers
    fputcsv($output, ['ID', 'Timestamp', 'User ID', 'Username', 'User Type', 'Action Type', 
                      'Description', 'Severity', 'IP Address', 'Related ID', 'Related Table']);
    
    $export_logs = mysqli_query($conn, 
        "SELECT * FROM system_logs 
         WHERE log_id IN ($log_ids) 
         ORDER BY created_at DESC");
    
    if ($export_logs) {
        while ($log = mysqli_fetch_assoc($export_logs)) {
            fputcsv($output, [
                $log['log_id'],
                $log['created_at'],
                $log['user_id'],
                $log['username'],
                $log['user_type'],
                $log['action_type'],
                $log['action_description'],
                $log['severity'],
                $log['ip_address'],
                $log['related_id'],
                $log['related_table']
            ]);
        }
    }
    
    fclose($output);
    exit;
}

// Function to get time ago string
function timeAgo($datetime) {
    if (!$datetime) return 'Never';
    
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) {
        return 'just now';
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return $mins . ' min' . ($mins > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . ' hour' . ($hours > 1 ? 's' : '') . ' ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . ' day' . ($days > 1 ? 's' : '') . ' ago';
    } else {
        return date('M d, Y', $time);
    }
}
?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">System Logs & Audit Trail</h1>
        <div class="btn-group">
            <a href="?action=export" class="btn btn-success">
                <i class="bi bi-download"></i> Export All
            </a>
            <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#clearLogsModal">
                <i class="bi bi-trash"></i> Clear Logs
            </button>
            <button class="btn btn-primary" onclick="showLiveLogs()">
                <i class="bi bi-play-circle"></i> Live View
            </button>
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
                                Total Logs</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['total_logs']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-journal-text fa-2x text-gray-300"></i>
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
                                Today</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['logs_today']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-calendar-day fa-2x text-gray-300"></i>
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
                                Error Logs</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['error_logs']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-exclamation-triangle fa-2x text-gray-300"></i>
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
                                Active Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['active_users']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-people fa-2x text-gray-300"></i>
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
                                Unique IPs</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['unique_ips']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-globe fa-2x text-gray-300"></i>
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
                                Common Action</div>
                            <div class="h6 mb-0 font-weight-bold text-gray-800" style="font-size: 0.9rem;">
                                <?php echo $stats['most_common_action'] ?: 'N/A'; ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-activity fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Main Logs Table -->
        <div class="col-xl-8 col-lg-7">
            <!-- Filters -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Filter Logs</h6>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Action Type</label>
                            <select name="type" class="form-select form-select-sm">
                                <option value="all">All Actions</option>
                                <optgroup label="Authentication">
                                    <option value="login" <?php echo $filter_type == 'login' ? 'selected' : ''; ?>>Login</option>
                                    <option value="login_failed" <?php echo $filter_type == 'login_failed' ? 'selected' : ''; ?>>Failed Login</option>
                                    <option value="logout" <?php echo $filter_type == 'logout' ? 'selected' : ''; ?>>Logout</option>
                                </optgroup>
                                <optgroup label="User Management">
                                    <option value="user_create" <?php echo $filter_type == 'user_create' ? 'selected' : ''; ?>>User Create</option>
                                    <option value="user_update" <?php echo $filter_type == 'user_update' ? 'selected' : ''; ?>>User Update</option>
                                    <option value="user_delete" <?php echo $filter_type == 'user_delete' ? 'selected' : ''; ?>>User Delete</option>
                                </optgroup>
                                <optgroup label="Exams">
                                    <option value="exam_created" <?php echo $filter_type == 'exam_created' ? 'selected' : ''; ?>>Exam Created</option>
                                    <option value="exam_updated" <?php echo $filter_type == 'exam_updated' ? 'selected' : ''; ?>>Exam Updated</option>
                                    <option value="exam_started" <?php echo $filter_type == 'exam_started' ? 'selected' : ''; ?>>Exam Started</option>
                                    <option value="exam_submitted" <?php echo $filter_type == 'exam_submitted' ? 'selected' : ''; ?>>Exam Submitted</option>
                                </optgroup>
                                <optgroup label="System">
                                    <option value="system_error" <?php echo $filter_type == 'system_error' ? 'selected' : ''; ?>>System Error</option>
                                    <option value="log_cleanup" <?php echo $filter_type == 'log_cleanup' ? 'selected' : ''; ?>>Log Cleanup</option>
                                    <option value="system_log_view" <?php echo $filter_type == 'system_log_view' ? 'selected' : ''; ?>>Log View</option>
                                    <option value="log_bulk_delete" <?php echo $filter_type == 'log_bulk_delete' ? 'selected' : ''; ?>>Bulk Delete</option>
                                </optgroup>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label">Severity</label>
                            <select name="severity" class="form-select form-select-sm">
                                <option value="all">All</option>
                                <option value="info" <?php echo $filter_severity == 'info' ? 'selected' : ''; ?>>Info</option>
                                <option value="warning" <?php echo $filter_severity == 'warning' ? 'selected' : ''; ?>>Warning</option>
                                <option value="error" <?php echo $filter_severity == 'error' ? 'selected' : ''; ?>>Error</option>
                                <option value="critical" <?php echo $filter_severity == 'critical' ? 'selected' : ''; ?>>Critical</option>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label">From Date</label>
                            <input type="date" name="date_from" class="form-control form-control-sm" 
                                   value="<?php echo htmlspecialchars($filter_date_from); ?>">
                        </div>
                        
                        <div class="col-md-2">
                            <label class="form-label">To Date</label>
                            <input type="date" name="date_to" class="form-control form-control-sm" 
                                   value="<?php echo htmlspecialchars($filter_date_to); ?>">
                        </div>
                        
                        <div class="col-md-3">
                            <label class="form-label">User/IP Search</label>
                            <input type="text" name="user" class="form-control form-control-sm" 
                                   placeholder="Username or IP or User ID" value="<?php echo htmlspecialchars($filter_user); ?>">
                        </div>
                        
                        <div class="col-md-12">
                            <div class="btn-group">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-search"></i> Filter
                                </button>
                                <a href="system_logs.php" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-x-circle"></i> Clear
                                </a>
                                <button type="button" class="btn btn-info btn-sm" onclick="toggleAdvancedFilters()">
                                    <i class="bi bi-funnel"></i> Advanced
                                </button>
                            </div>
                        </div>
                        
                        <!-- Advanced Filters -->
                        <div id="advancedFilters" class="row mt-3" style="display: none;">
                            <div class="col-md-4">
                                <label class="form-label">Action Description</label>
                                <input type="text" name="action_search" class="form-control form-control-sm" 
                                       placeholder="Search in description" value="<?php echo htmlspecialchars($filter_action); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">IP Address</label>
                                <input type="text" name="ip" class="form-control form-control-sm" 
                                       placeholder="Search by IP" value="<?php echo htmlspecialchars($filter_ip); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">User ID</label>
                                <input type="number" name="user_id" class="form-control form-control-sm" 
                                       placeholder="Exact User ID" value="<?php echo htmlspecialchars($_GET['user_id'] ?? ''); ?>">
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Logs Table -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">
                        System Logs (<?php echo number_format($total_logs); ?> entries)
                    </h6>
                    <div class="btn-group">
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllLogs()">
                            <i class="bi bi-check-all"></i> Select All
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#bulkActionModal">
                            <i class="bi bi-trash"></i> Bulk Delete
                        </button>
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
                    
                    <form id="logsForm" method="POST">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm" id="logsTable">
                                <thead>
                                    <tr>
                                        <th width="50">
                                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                                        </th>
                                        <th width="80">ID</th>
                                        <th>Timestamp</th>
                                        <th>User</th>
                                        <th>Action</th>
                                        <th>Description</th>
                                        <th>Severity</th>
                                        <th>IP</th>
                                        <th>Details</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($logs && mysqli_num_rows($logs) > 0): ?>
                                        <?php while($log = mysqli_fetch_assoc($logs)): 
                                            $action_color = getActionColor($log['action_type']);
                                            $severity_badge = getSeverityBadge($log['severity']);
                                            $user_type_class = $log['user_type'] == 'admin' ? 'danger' : 
                                                              ($log['user_type'] == 'teacher' ? 'warning' : 'success');
                                        ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" name="selected_logs[]" 
                                                       value="<?php echo $log['log_id']; ?>"
                                                       class="log-checkbox">
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary">#<?php echo $log['log_id']; ?></span>
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    <?php echo date('M d, Y', strtotime($log['created_at'])); ?><br>
                                                    <?php echo date('H:i:s', strtotime($log['created_at'])); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if ($log['user_id']): ?>
                                                    <div class="d-flex align-items-center">
                                                        <div class="user-avatar-xs me-2">
                                                            <?php echo strtoupper(substr($log['username'] ?? 'S', 0, 1)); ?>
                                                        </div>
                                                        <div>
                                                            <div class="small">
                                                                <?php echo htmlspecialchars($log['username']); ?>
                                                            </div>
                                                            <span class="badge badge-sm bg-<?php echo $user_type_class; ?>">
                                                                <?php echo $log['user_type']; ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted small">System</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $action_color; ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $log['action_type'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($log['action_description']); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge <?php echo $severity_badge; ?>">
                                                    <?php echo ucfirst($log['severity']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <code class="small"><?php echo $log['ip_address']; ?></code>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-info" 
                                                            onclick="showLogDetails(<?php echo htmlspecialchars(json_encode($log)); ?>)">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <a href="?action=delete_log&id=<?php echo $log['log_id']; ?>" 
                                                       class="btn btn-outline-danger"
                                                       onclick="return confirm('Delete this log entry?')">
                                                        <i class="bi bi-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-4">
                                                <i class="bi bi-journal-x display-4 text-muted"></i>
                                                <h5 class="mt-3 text-muted">No logs found</h5>
                                                <p class="text-muted">Try changing your filters.</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination justify-content-center pagination-sm">
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" 
                                       href="?page=<?php echo $page-1; ?>&type=<?php echo $filter_type; ?>&user=<?php echo urlencode($filter_user); ?>&severity=<?php echo $filter_severity; ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>">
                                        Previous
                                    </a>
                                </li>
                                
                                <?php 
                                $start_page = max(1, $page - 2);
                                $end_page = min($total_pages, $page + 2);
                                
                                if ($start_page > 1) {
                                    echo '<li class="page-item"><a class="page-link" href="?page=1&type=' . $filter_type . '&user=' . urlencode($filter_user) . '&severity=' . $filter_severity . '&date_from=' . urlencode($filter_date_from) . '&date_to=' . urlencode($filter_date_to) . '">1</a></li>';
                                    if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                                
                                for ($i = $start_page; $i <= $end_page; $i++):
                                ?>
                                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                        <a class="page-link" 
                                           href="?page=<?php echo $i; ?>&type=<?php echo $filter_type; ?>&user=<?php echo urlencode($filter_user); ?>&severity=<?php echo $filter_severity; ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                
                                <?php
                                if ($end_page < $total_pages) {
                                    if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                    echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&type=' . $filter_type . '&user=' . urlencode($filter_user) . '&severity=' . $filter_severity . '&date_from=' . urlencode($filter_date_from) . '&date_to=' . urlencode($filter_date_to) . '">' . $total_pages . '</a></li>';
                                }
                                ?>
                                
                                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                    <a class="page-link" 
                                       href="?page=<?php echo $page+1; ?>&type=<?php echo $filter_type; ?>&user=<?php echo urlencode($filter_user); ?>&severity=<?php echo $filter_severity; ?>&date_from=<?php echo urlencode($filter_date_from); ?>&date_to=<?php echo urlencode($filter_date_to); ?>">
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

        <!-- Right Column - Stats and Info -->
        <div class="col-xl-4 col-lg-5">
            <!-- Action Type Distribution -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Activity Distribution</h6>
                </div>
                <div class="card-body">
                    <?php if ($action_types && mysqli_num_rows($action_types) > 0): ?>
                        <canvas id="actionChart" height="200"></canvas>
                        <div class="mt-3 small">
                            <?php mysqli_data_seek($action_types, 0); ?>
                            <?php while($type = mysqli_fetch_assoc($action_types)): ?>
                                <div class="d-flex justify-content-between mb-1">
                                    <span><?php echo ucfirst(str_replace('_', ' ', $type['action_type'])); ?></span>
                                    <span class="fw-bold"><?php echo $type['count']; ?></span>
                                </div>
                                <div class="progress mb-2" style="height: 6px;">
                                    <div class="progress-bar bg-<?php echo getActionColor($type['action_type']); ?>" 
                                         role="progressbar" 
                                         style="width: <?php echo min(100, ($type['count'] / 50) * 100); ?>%">
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <i class="bi bi-pie-chart display-4 text-muted"></i>
                            <p class="text-muted mt-2">No recent activity</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent User Activity -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Recent User Activity</h6>
                </div>
                <div class="card-body">
                    <?php if ($recent_users && mysqli_num_rows($recent_users) > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while($user = mysqli_fetch_assoc($recent_users)): 
                                $time_ago = timeAgo($user['last_activity']);
                            ?>
                            <div class="list-group-item border-0 px-0 py-2">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center">
                                        <div class="user-avatar-xs me-2">
                                            <?php echo strtoupper(substr($user['username'], 0, 1)); ?>
                                        </div>
                                        <div>
                                            <div class="small fw-bold"><?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></div>
                                            <div class="small text-muted"><?php echo ucfirst($user['user_type']); ?></div>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <div class="small text-muted"><?php echo $time_ago; ?></div>
                                        <div class="small">
                                            <span class="badge bg-info"><?php echo $user['total_actions']; ?> actions</span>
                                            <?php if ($user['error_count'] > 0): ?>
                                                <span class="badge bg-danger"><?php echo $user['error_count']; ?> errors</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <i class="bi bi-people display-4 text-muted"></i>
                            <p class="text-muted mt-2">No recent user activity</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Error Logs -->
            <div class="card shadow mb-4 border-left-danger">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-danger">
                        <i class="bi bi-shield-exclamation"></i> Recent Errors
                    </h6>
                    <span class="badge bg-danger"><?php echo $error_logs ? mysqli_num_rows($error_logs) : 0; ?></span>
                </div>
                <div class="card-body">
                    <?php if ($error_logs && mysqli_num_rows($error_logs) > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while($error = mysqli_fetch_assoc($error_logs)): ?>
                            <div class="list-group-item border-0 px-0 py-2">
                                <div class="small">
                                    <div class="fw-bold"><?php echo htmlspecialchars($error['action_type']); ?></div>
                                    <div class="text-muted"><?php echo substr(htmlspecialchars($error['action_description']), 0, 60); ?>...</div>
                                    <div class="d-flex justify-content-between mt-1">
                                        <small><?php echo date('H:i', strtotime($error['created_at'])); ?></small>
                                        <small class="text-muted"><?php echo $error['username'] ?: 'System'; ?></small>
                                    </div>
                                </div>
                            </div>
                            <?php endwhile; ?>
                        </div>
                        <div class="text-center mt-3">
                            <a href="?severity=error" class="btn btn-sm btn-outline-danger">View All Errors</a>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-2">
                            <i class="bi bi-shield-check text-success"></i>
                            <p class="text-muted mt-2">No errors in last 7 days</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Log Details Modal -->
<div class="modal fade" id="logDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Log Entry Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr>
                                <th width="150">Log ID:</th>
                                <td id="detail_id"></td>
                            </tr>
                            <tr>
                                <th>Timestamp:</th>
                                <td id="detail_timestamp"></td>
                            </tr>
                            <tr>
                                <th>User:</th>
                                <td id="detail_user"></td>
                            </tr>
                            <tr>
                                <th>User Type:</th>
                                <td id="detail_user_type"></td>
                            </tr>
                            <tr>
                                <th>Action Type:</th>
                                <td id="detail_action_type"></td>
                            </tr>
                            <tr>
                                <th>Severity:</th>
                                <td id="detail_severity"></td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr>
                                <th width="150">IP Address:</th>
                                <td id="detail_ip"></td>
                            </tr>
                            <tr>
                                <th>Related ID:</th>
                                <td id="detail_related_id"></td>
                            </tr>
                            <tr>
                                <th>Related Table:</th>
                                <td id="detail_related_table"></td>
                            </tr>
                            <tr>
                                <th>User Agent:</th>
                                <td id="detail_agent"></td>
                            </tr>
                        </table>
                    </div>
                </div>
                <div class="mt-3">
                    <h6>Description:</h6>
                    <div class="card">
                        <div class="card-body">
                            <p id="detail_description" class="mb-0"></p>
                        </div>
                    </div>
                </div>
                <div class="mt-3">
                    <h6>Raw Data:</h6>
                    <pre class="bg-light p-3 rounded" id="detail_raw" style="max-height: 200px; overflow: auto;"></pre>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Clear Logs Modal -->
<div class="modal fade" id="clearLogsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="GET">
                <div class="modal-header">
                    <h5 class="modal-title text-warning">
                        <i class="bi bi-exclamation-triangle"></i> Clear Old Logs
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle"></i>
                        <strong>Warning:</strong> This action cannot be undone!
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Keep logs newer than:</label>
                        <select name="days" class="form-select">
                            <option value="7">7 days</option>
                            <option value="30" selected>30 days</option>
                            <option value="90">90 days</option>
                            <option value="180">180 days</option>
                            <option value="365">1 year</option>
                        </select>
                        <small class="text-muted">Older logs will be permanently deleted.</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-check-label">
                            <input type="checkbox" class="form-check-input" name="confirm_delete" required>
                            I understand this will permanently delete log entries
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="action" value="clear_logs" class="btn btn-warning">Clear Logs</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Action Modal -->
<div class="modal fade" id="bulkActionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="bulkActionForm">
                <input type="hidden" name="bulk_action" value="delete">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">
                        <i class="bi bi-trash"></i> Bulk Delete Logs
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle"></i>
                        This will permanently delete selected log entries!
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-check-label">
                            <input type="checkbox" class="form-check-input" name="confirm_bulk_delete" required>
                            I confirm I want to delete selected log entries
                        </label>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Export selected logs before deleting?</label>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" name="export_before_delete" value="1">
                            <label class="form-check-label">Yes, export to CSV first</label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="bulkDeleteBtn">Delete Selected</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Live Logs Modal -->
<div class="modal fade" id="liveLogsModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-play-circle"></i> Live System Logs
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="liveLogsContainer" style="height: 500px; overflow-y: auto; font-family: monospace; font-size: 12px;">
                    <!-- Live logs will appear here -->
                </div>
                <div class="mt-3">
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="autoScroll" checked>
                        <label class="form-check-label" for="autoScroll">Auto-scroll</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="showInfo" checked>
                        <label class="form-check-label" for="showInfo">Show Info</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="showWarnings" checked>
                        <label class="form-check-label" for="showWarnings">Show Warnings</label>
                    </div>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="showErrors" checked>
                        <label class="form-check-label" for="showErrors">Show Errors</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="clearLiveLogs()">Clear</button>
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

.table-sm th, .table-sm td {
    padding: 0.5rem;
}

.progress {
    border-radius: 3px;
}

.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}

/* Live logs styling */
.log-entry {
    padding: 5px;
    border-bottom: 1px solid #eee;
    font-family: monospace;
    font-size: 12px;
}

.log-info { color: #17a2b8; }
.log-warning { color: #ffc107; }
.log-error { color: #dc3545; }
.log-critical { color: #721c24; background-color: #f8d7da; }
</style>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Action Distribution Chart
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('actionChart');
    if (ctx) {
        <?php
        if ($action_types) {
            mysqli_data_seek($action_types, 0);
            $labels = [];
            $data = [];
            $colors = [];
            $i = 0;
            $colorPalette = ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74a3b', '#858796', '#6f42c1', '#e83e8c', '#20c9a6', '#fd7e14'];
            
            while($type = mysqli_fetch_assoc($action_types)) {
                $labels[] = "'" . addslashes(ucfirst(str_replace('_', ' ', $type['action_type']))) . "'";
                $data[] = $type['count'];
                $colors[] = "'" . $colorPalette[$i % count($colorPalette)] . "'";
                $i++;
            }
        } else {
            $labels = ["'No Data'"];
            $data = [1];
            $colors = ["'#cccccc'"];
        }
        ?>
        
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: [<?php echo implode(', ', $labels); ?>],
                datasets: [{
                    data: [<?php echo implode(', ', $data); ?>],
                    backgroundColor: [<?php echo implode(', ', $colors); ?>],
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
    
    // Update bulk delete button state
    updateBulkButton();
});

// Select all checkboxes
function toggleSelectAll(source) {
    const checkboxes = document.querySelectorAll('.log-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.checked = source.checked;
    });
    updateBulkButton();
}

function selectAllLogs() {
    document.getElementById('selectAll').click();
}

// Update bulk delete button state
function updateBulkButton() {
    const checked = document.querySelectorAll('.log-checkbox:checked').length;
    const bulkBtn = document.getElementById('bulkDeleteBtn');
    
    if (bulkBtn) {
        bulkBtn.disabled = checked === 0;
    }
}

// Check for selected checkboxes
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.log-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateBulkButton);
    });
    
    // Bulk form submission
    document.getElementById('bulkActionForm')?.addEventListener('submit', function(e) {
        const checked = document.querySelectorAll('.log-checkbox:checked').length;
        
        if (checked === 0) {
            e.preventDefault();
            alert('Please select at least one log entry!');
            return false;
        }
        
        if (!confirm(`Are you sure you want to delete ${checked} log entries?`)) {
            e.preventDefault();
            return false;
        }
    });
});

// Show log details
function showLogDetails(log) {
    document.getElementById('detail_id').textContent = log.log_id;
    document.getElementById('detail_timestamp').textContent = 
        new Date(log.created_at).toLocaleString();
    document.getElementById('detail_user').textContent = 
        log.username ? log.username + (log.user_id ? ' (ID: ' + log.user_id + ')' : '') : 'System';
    document.getElementById('detail_user_type').innerHTML = 
        '<span class="badge bg-' + (log.user_type == 'admin' ? 'danger' : (log.user_type == 'teacher' ? 'warning' : 'success')) + '">' + 
        (log.user_type || 'System') + '</span>';
    document.getElementById('detail_action_type').innerHTML = 
        '<span class="badge bg-' + getActionColor(log.action_type) + '">' + 
        log.action_type.replace(/_/g, ' ') + '</span>';
    document.getElementById('detail_severity').innerHTML = 
        '<span class="badge ' + getSeverityBadge(log.severity) + '">' + 
        log.severity + '</span>';
    document.getElementById('detail_ip').textContent = log.ip_address;
    document.getElementById('detail_related_id').textContent = log.related_id || 'N/A';
    document.getElementById('detail_related_table').textContent = log.related_table || 'N/A';
    document.getElementById('detail_agent').textContent = log.user_agent || 'N/A';
    document.getElementById('detail_description').textContent = log.action_description;
    document.getElementById('detail_raw').textContent = JSON.stringify(log, null, 2);
    
    const modal = new bootstrap.Modal(document.getElementById('logDetailsModal'));
    modal.show();
}

function getActionColor(actionType) {
    const colors = {
        'login': 'success',
        'login_failed': 'danger',
        'logout': 'secondary',
        'password_reset': 'info',
        'user_create': 'primary',
        'user_update': 'warning',
        'user_delete': 'danger',
        'exam_created': 'success',
        'exam_updated': 'warning',
        'exam_deleted': 'danger',
        'exam_started': 'info',
        'exam_submitted': 'success',
        'question_added': 'info',
        'question_updated': 'warning',
        'system_error': 'danger',
        'log_cleanup': 'warning',
        'system_log_view': 'info',
        'log_bulk_delete': 'warning'
    };
    
    return colors[actionType] || 'secondary';
}

function getSeverityBadge(severity) {
    const badges = {
        'info': 'bg-info',
        'warning': 'bg-warning',
        'error': 'bg-danger',
        'critical': 'bg-dark'
    };
    
    return badges[severity] || 'bg-secondary';
}

// Toggle advanced filters
function toggleAdvancedFilters() {
    const filters = document.getElementById('advancedFilters');
    filters.style.display = filters.style.display === 'none' ? 'block' : 'none';
}

// Live logs functionality
let liveLogsInterval;
let liveLogsEnabled = false;

function showLiveLogs() {
    const modal = new bootstrap.Modal(document.getElementById('liveLogsModal'));
    modal.show();
    startLiveLogs();
}

function startLiveLogs() {
    liveLogsEnabled = true;
    liveLogsInterval = setInterval(fetchLiveLogs, 2000); // Update every 2 seconds
    fetchLiveLogs(); // Initial fetch
}

function stopLiveLogs() {
    liveLogsEnabled = false;
    if (liveLogsInterval) {
        clearInterval(liveLogsInterval);
    }
}

function fetchLiveLogs() {
    if (!liveLogsEnabled) return;
    
    fetch('get_live_logs.php?last_id=' + (window.lastLogId || 0))
        .then(response => response.json())
        .then(data => {
            if (data.logs && data.logs.length > 0) {
                window.lastLogId = data.last_id;
                appendLiveLogs(data.logs);
            }
        })
        .catch(error => console.error('Error fetching live logs:', error));
}

function appendLiveLogs(logs) {
    const container = document.getElementById('liveLogsContainer');
    const autoScroll = document.getElementById('autoScroll').checked;
    
    logs.forEach(log => {
        const logElement = document.createElement('div');
        logElement.className = 'log-entry';
        
        // Filter by severity
        const showInfo = document.getElementById('showInfo').checked;
        const showWarnings = document.getElementById('showWarnings').checked;
        const showErrors = document.getElementById('showErrors').checked;
        
        if ((log.severity === 'info' && !showInfo) ||
            (log.severity === 'warning' && !showWarnings) ||
            ((log.severity === 'error' || log.severity === 'critical') && !showErrors)) {
            return;
        }
        
        const time = new Date(log.created_at).toLocaleTimeString();
        const severityClass = 'log-' + log.severity;
        
        logElement.innerHTML = `
            <span class="text-muted">[${time}]</span>
            <span class="${severityClass}">[${log.severity.toUpperCase()}]</span>
            <span class="fw-bold">${log.action_type}:</span>
            <span>${log.action_description}</span>
            <span class="text-muted">- ${log.username || 'System'}</span>
        `;
        
        container.appendChild(logElement);
    });
    
    if (autoScroll) {
        container.scrollTop = container.scrollHeight;
    }
}

function clearLiveLogs() {
    const container = document.getElementById('liveLogsContainer');
    container.innerHTML = '';
    window.lastLogId = 0;
}

// Close live logs when modal is hidden
document.getElementById('liveLogsModal').addEventListener('hidden.bs.modal', function() {
    stopLiveLogs();
});

// Quick search in table
function quickSearch() {
    const input = document.getElementById('quickSearch');
    const filter = input.value.toLowerCase();
    const table = document.getElementById('logsTable');
    const tr = table.getElementsByTagName('tr');
    
    for (let i = 1; i < tr.length; i++) {
        const td = tr[i].getElementsByTagName('td')[4]; // Action description column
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

// Auto-refresh logs (optional)
let autoRefreshLogs = false;
function toggleAutoRefresh() {
    autoRefreshLogs = !autoRefreshLogs;
    if (autoRefreshLogs) {
        setInterval(() => {
            if (!document.querySelector('.modal.show')) {
                window.location.reload();
            }
        }, 30000); // Refresh every 30 seconds
    }
}
</script>

<?php require_once '../includes/footer.php'; ?>