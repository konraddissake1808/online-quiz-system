<?php
require_once '../config/database.php';
requireRole('admin');

$success = '';
$error = '';

// Handle user actions
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    $user_id = intval($_GET['id'] ?? 0);
    
    switch ($action) {
        case 'delete':
            if ($user_id > 0 && $user_id != $_SESSION['user_id']) {
                $delete = mysqli_query($conn, "DELETE FROM users WHERE user_id = $user_id");
                if ($delete) {
                    $success = "User deleted successfully!";
                } else {
                    $error = "Error deleting user: " . mysqli_error($conn);
                }
            } else {
                $error = "Cannot delete your own account or invalid user!";
            }
            break;
            
        case 'toggle_status':
            // You might want to add an 'is_active' column to users table
            $current = mysqli_fetch_assoc(mysqli_query($conn, 
                "SELECT user_type FROM users WHERE user_id = $user_id"));
            if ($current['user_type'] != 'admin') {
                // Toggle active status logic here
                $success = "User status updated!";
            } else {
                $error = "Cannot change admin user status!";
            }
            break;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_user'])) {
        // Add new user
        $username = mysqli_real_escape_string($conn, $_POST['username']);
        $password = mysqli_real_escape_string($conn, $_POST['password']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $user_type = mysqli_real_escape_string($conn, $_POST['user_type']);
        $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
        $department = mysqli_real_escape_string($conn, $_POST['department']);
        
        // Check if username or email exists
        $check = mysqli_query($conn, 
            "SELECT user_id FROM users WHERE username = '$username' OR email = '$email'");
        
        if (mysqli_num_rows($check) > 0) {
            $error = "Username or email already exists!";
        } else {
            $insert = mysqli_query($conn, 
                "INSERT INTO users (username, password, email, user_type, full_name, department) 
                 VALUES ('$username', '$password', '$email', '$user_type', '$full_name', '$department')");
            
            if ($insert) {
                $success = "User added successfully!";
                // Clear form
                $_POST = [];
            } else {
                $error = "Error adding user: " . mysqli_error($conn);
            }
        }
    }
    
    if (isset($_POST['update_user'])) {
        // Update existing user
        $user_id = intval($_POST['user_id']);
        $username = mysqli_real_escape_string($conn, $_POST['username']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $user_type = mysqli_real_escape_string($conn, $_POST['user_type']);
        $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
        $department = mysqli_real_escape_string($conn, $_POST['department']);
        
        // Don't allow changing admin's own type
        if ($user_id == $_SESSION['user_id'] && $user_type != 'admin') {
            $error = "Cannot change your own user type!";
        } else {
            $update = mysqli_query($conn, 
                "UPDATE users SET 
                 username = '$username',
                 email = '$email',
                 user_type = '$user_type',
                 full_name = '$full_name',
                 department = '$department'
                 WHERE user_id = $user_id");
            
            if ($update) {
                $success = "User updated successfully!";
            } else {
                $error = "Error updating user: " . mysqli_error($conn);
            }
        }
    }
    
    if (isset($_POST['reset_password'])) {
        // Reset user password
        $user_id = intval($_POST['user_id']);
        $new_password = mysqli_real_escape_string($conn, $_POST['new_password']);
        
        $reset = mysqli_query($conn, 
            "UPDATE users SET password = '$new_password' WHERE user_id = $user_id");
        
        if ($reset) {
            $success = "Password reset successfully!";
        } else {
            $error = "Error resetting password: " . mysqli_error($conn);
        }
    }
    
    if (isset($_POST['bulk_action'])) {
        // Handle bulk actions
        $bulk_action = $_POST['bulk_action'];
        $selected_users = $_POST['selected_users'] ?? [];
        
        if (empty($selected_users)) {
            $error = "No users selected!";
        } else {
            $user_ids = implode(',', array_map('intval', $selected_users));
            
            switch ($bulk_action) {
                case 'delete':
                    // Exclude current admin from deletion
                    $delete = mysqli_query($conn, 
                        "DELETE FROM users WHERE user_id IN ($user_ids) AND user_id != " . $_SESSION['user_id']);
                    $affected = mysqli_affected_rows($conn);
                    $success = "Deleted $affected user(s) successfully!";
                    break;
                    
                case 'change_type':
                    $new_type = mysqli_real_escape_string($conn, $_POST['new_type']);
                    $update = mysqli_query($conn, 
                        "UPDATE users SET user_type = '$new_type' 
                         WHERE user_id IN ($user_ids) AND user_id != " . $_SESSION['user_id']);
                    $affected = mysqli_affected_rows($conn);
                    $success = "Updated $affected user(s) to $new_type!";
                    break;
                    
                case 'export':
                    // Export selected users to CSV
                    header('Content-Type: text/csv');
                    header('Content-Disposition: attachment; filename="users_export.csv"');
                    $output = fopen('php://output', 'w');
                    fputcsv($output, ['ID', 'Username', 'Email', 'User Type', 'Full Name', 'Department', 'Created At']);
                    
                    $export_users = mysqli_query($conn, 
                        "SELECT user_id, username, email, user_type, full_name, department, created_at 
                         FROM users WHERE user_id IN ($user_ids)");
                    
                    while ($user = mysqli_fetch_assoc($export_users)) {
                        fputcsv($output, $user);
                    }
                    fclose($output);
                    exit;
            }
        }
    }
}

// Get filter parameters
$filter_type = $_GET['type'] ?? 'all';
$filter_search = $_GET['search'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

// Build query with filters
$where_conditions = ["1=1"];
$query_params = [];

if ($filter_type != 'all') {
    $where_conditions[] = "user_type = '" . mysqli_real_escape_string($conn, $filter_type) . "'";
}

if (!empty($filter_search)) {
    $search_term = mysqli_real_escape_string($conn, $filter_search);
    $where_conditions[] = "(username LIKE '%$search_term%' OR 
                          email LIKE '%$search_term%' OR 
                          full_name LIKE '%$search_term%' OR 
                          department LIKE '%$search_term%')";
}

$where_clause = implode(' AND ', $where_conditions);

// Get total count for pagination
$count_result = mysqli_query($conn, "SELECT COUNT(*) as total FROM users WHERE $where_clause");
$total_users = mysqli_fetch_assoc($count_result)['total'];
$total_pages = ceil($total_users / $limit);

// Get users with pagination
$users = mysqli_query($conn, 
    "SELECT u.*, 
     (SELECT COUNT(*) FROM exam_attempts WHERE student_id = u.user_id) as exam_count,
     (SELECT COUNT(*) FROM exams WHERE created_by = u.user_id) as created_exams,
     (SELECT COUNT(*) FROM question_pools WHERE created_by = u.user_id) as pools_created
     FROM users u 
     WHERE $where_clause 
     ORDER BY u.created_at DESC 
     LIMIT $limit OFFSET $offset");

// Get user statistics
$stats = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN user_type = 'admin' THEN 1 ELSE 0 END) as total_admins,
        SUM(CASE WHEN user_type = 'teacher' THEN 1 ELSE 0 END) as total_teachers,
        SUM(CASE WHEN user_type = 'student' THEN 1 ELSE 0 END) as total_students,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as new_today,
        SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_this_week
    FROM users
"));
?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Manage Users</h1>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
            <i class="bi bi-person-plus"></i> Add New User
        </button>
    </div>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                Total Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_users']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-people fa-2x text-gray-300"></i>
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
                                Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_students']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-person fa-2x text-gray-300"></i>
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
                                Teachers</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_teachers']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-person-badge fa-2x text-gray-300"></i>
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
                                Admins</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_admins']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-shield-check fa-2x text-gray-300"></i>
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
                                New Today</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['new_today']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-calendar-day fa-2x text-gray-300"></i>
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
                                This Week</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['new_this_week']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-calendar-week fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters and Search -->
    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Filters</h6>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">User Type</label>
                    <select name="type" class="form-select">
                        <option value="all" <?php echo $filter_type == 'all' ? 'selected' : ''; ?>>All Users</option>
                        <option value="admin" <?php echo $filter_type == 'admin' ? 'selected' : ''; ?>>Admins</option>
                        <option value="teacher" <?php echo $filter_type == 'teacher' ? 'selected' : ''; ?>>Teachers</option>
                        <option value="student" <?php echo $filter_type == 'student' ? 'selected' : ''; ?>>Students</option>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search by name, email, username, or department" 
                           value="<?php echo htmlspecialchars($filter_search); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search"></i> Search
                    </button>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <a href="manage_users.php" class="btn btn-outline-secondary w-100">
                        <i class="bi bi-x-circle"></i> Clear
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Users Table -->
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">User List (<?php echo $total_users; ?> users)</h6>
            <div class="btn-group">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllUsers()">
                    <i class="bi bi-check-all"></i> Select All
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#bulkActionModal">
                    <i class="bi bi-gear"></i> Bulk Actions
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
            
            <form id="usersForm" method="POST">
                <div class="table-responsive">
                    <table class="table table-hover" id="usersTable">
                        <thead>
                            <tr>
                                <th width="50">
                                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                                </th>
                                <th>User</th>
                                <th>Type</th>
                                <th>Department</th>
                                <th>Activity</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($users) > 0): ?>
                                <?php while($user = mysqli_fetch_assoc($users)): 
                                    $is_current_user = $user['user_id'] == $_SESSION['user_id'];
                                    $type_badge = $user['user_type'] == 'admin' ? 'danger' : 
                                                 ($user['user_type'] == 'teacher' ? 'warning' : 'success');
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" name="selected_users[]" 
                                               value="<?php echo $user['user_id']; ?>"
                                               class="user-checkbox"
                                               <?php echo $is_current_user ? 'disabled' : ''; ?>>
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="user-avatar-sm me-3">
                                                <?php echo strtoupper(substr($user['full_name'] ?: $user['username'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <strong><?php echo htmlspecialchars($user['full_name'] ?: 'No Name'); ?></strong>
                                                <div class="small text-muted">
                                                    <?php echo htmlspecialchars($user['username']); ?>
                                                </div>
                                                <div class="small">
                                                    <i class="bi bi-envelope"></i> <?php echo htmlspecialchars($user['email']); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $type_badge; ?>">
                                            <?php echo ucfirst($user['user_type']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($user['department'] ?: 'Not set'); ?></td>
                                    <td>
                                        <?php if ($user['user_type'] == 'student'): ?>
                                            <small class="text-muted">
                                                <i class="bi bi-clipboard-data"></i> 
                                                <?php echo $user['exam_count']; ?> exams
                                            </small>
                                        <?php elseif ($user['user_type'] == 'teacher'): ?>
                                            <small class="text-muted">
                                                <i class="bi bi-collection"></i> 
                                                <?php echo $user['pools_created']; ?> pools<br>
                                                <i class="bi bi-file-text"></i> 
                                                <?php echo $user['created_exams']; ?> exams
                                            </small>
                                        <?php else: ?>
                                            <small class="text-muted">System Admin</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?php echo date('M d, Y', strtotime($user['created_at'])); ?><br>
                                            <span class="text-muted">ID: <?php echo $user['user_id']; ?></span>
                                        </small>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-outline-primary" 
                                                    onclick="editUser(<?php echo htmlspecialchars(json_encode($user)); ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button type="button" class="btn btn-outline-info" 
                                                    onclick="resetPassword(<?php echo $user['user_id']; ?>, '<?php echo $user['username']; ?>')">
                                                <i class="bi bi-key"></i>
                                            </button>
                                            <?php if (!$is_current_user): ?>
                                                <a href="?action=delete&id=<?php echo $user['user_id']; ?>" 
                                                   class="btn btn-outline-danger"
                                                   onclick="return confirm('Are you sure you want to delete <?php echo addslashes($user['full_name'] ?: $user['username']); ?>?')">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            <?php else: ?>
                                                <button class="btn btn-outline-secondary" disabled title="Cannot delete yourself">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-4">
                                        <i class="bi bi-people display-4 text-muted"></i>
                                        <h5 class="mt-3 text-muted">No users found</h5>
                                        <p class="text-muted">Try changing your filters or add new users.</p>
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
                            <a class="page-link" href="?page=<?php echo $page-1; ?>&type=<?php echo $filter_type; ?>&search=<?php echo urlencode($filter_search); ?>">
                                Previous
                            </a>
                        </li>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&type=<?php echo $filter_type; ?>&search=<?php echo urlencode($filter_search); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page+1; ?>&type=<?php echo $filter_type; ?>&search=<?php echo urlencode($filter_search); ?>">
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

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" class="form-control" required>
                            <small class="text-muted">Unique username for login</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password *</label>
                            <input type="password" name="password" class="form-control" required>
                            <small class="text-muted">Minimum 6 characters</small>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">User Type *</label>
                            <select name="user_type" class="form-select" required>
                                <option value="student">Student</option>
                                <option value="teacher">Teacher</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Department</label>
                            <input type="text" name="department" class="form-control">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                        <small class="text-muted">Internal notes about this user</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_user" class="btn btn-primary">Add User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="user_id" id="edit_user_id">
                <div class="modal-header">
                    <h5 class="modal-title">Edit User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username *</label>
                            <input type="text" name="username" id="edit_username" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" id="edit_full_name" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">User Type *</label>
                            <select name="user_type" id="edit_user_type" class="form-select" required>
                                <option value="student">Student</option>
                                <option value="teacher">Teacher</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Department</label>
                            <input type="text" name="department" id="edit_department" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_user" class="btn btn-primary">Update User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="user_id" id="reset_user_id">
                <div class="modal-header">
                    <h5 class="modal-title">Reset Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Reset password for: <strong id="reset_username"></strong></p>
                    <div class="mb-3">
                        <label class="form-label">New Password *</label>
                        <input type="password" name="new_password" class="form-control" required>
                        <small class="text-muted">Enter new password for this user</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm Password *</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="reset_password" class="btn btn-primary" onclick="return validatePassword()">Reset Password</button>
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
                <div class="modal-header">
                    <h5 class="modal-title">Bulk Actions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Action</label>
                        <select name="bulk_action" class="form-select" onchange="toggleBulkOptions(this.value)">
                            <option value="">Select action...</option>
                            <option value="change_type">Change User Type</option>
                            <option value="delete">Delete Users</option>
                            <option value="export">Export to CSV</option>
                        </select>
                    </div>
                    
                    <div id="bulkOptions" style="display: none;">
                        <div class="mb-3" id="typeChangeOption" style="display: none;">
                            <label class="form-label">Change to:</label>
                            <select name="new_type" class="form-select">
                                <option value="student">Student</option>
                                <option value="teacher">Teacher</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                        
                        <div id="deleteWarning" style="display: none;">
                            <div class="alert alert-danger">
                                <i class="bi bi-exclamation-triangle"></i>
                                This will permanently delete selected users!
                            </div>
                        </div>
                        
                        <div id="exportInfo" style="display: none;">
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle"></i>
                                Export selected users to CSV file
                            </div>
                        </div>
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
    text-transform: uppercase;
}

.table-hover tbody tr:hover {
    background-color: rgba(0, 0, 0, 0.02);
}

.badge {
    font-size: 0.75em;
    padding: 4px 8px;
}

.page-item.active .page-link {
    background-color: #4e73df;
    border-color: #4e73df;
}
</style>

<script>
// Select all checkboxes
function toggleSelectAll(source) {
    const checkboxes = document.querySelectorAll('.user-checkbox:not(:disabled)');
    checkboxes.forEach(checkbox => {
        checkbox.checked = source.checked;
    });
    updateBulkButton();
}

function selectAllUsers() {
    document.getElementById('selectAll').click();
}

// Edit user function
function editUser(user) {
    document.getElementById('edit_user_id').value = user.user_id;
    document.getElementById('edit_username').value = user.username;
    document.getElementById('edit_email').value = user.email;
    document.getElementById('edit_full_name').value = user.full_name || '';
    document.getElementById('edit_user_type').value = user.user_type;
    document.getElementById('edit_department').value = user.department || '';
    
    const modal = new bootstrap.Modal(document.getElementById('editUserModal'));
    modal.show();
}

// Reset password function
function resetPassword(userId, username) {
    document.getElementById('reset_user_id').value = userId;
    document.getElementById('reset_username').textContent = username;
    
    const modal = new bootstrap.Modal(document.getElementById('resetPasswordModal'));
    modal.show();
}

// Validate password match
function validatePassword() {
    const password = document.querySelector('input[name="new_password"]').value;
    const confirm = document.querySelector('input[name="confirm_password"]').value;
    
    if (password !== confirm) {
        alert('Passwords do not match!');
        return false;
    }
    
    if (password.length < 6) {
        alert('Password must be at least 6 characters!');
        return false;
    }
    
    return true;
}

// Bulk actions
function toggleBulkOptions(action) {
    const bulkOptions = document.getElementById('bulkOptions');
    const typeChange = document.getElementById('typeChangeOption');
    const deleteWarning = document.getElementById('deleteWarning');
    const exportInfo = document.getElementById('exportInfo');
    const bulkBtn = document.getElementById('bulkActionBtn');
    
    if (action) {
        bulkOptions.style.display = 'block';
        bulkBtn.disabled = false;
    } else {
        bulkOptions.style.display = 'none';
        bulkBtn.disabled = true;
    }
    
    // Hide all options first
    typeChange.style.display = 'none';
    deleteWarning.style.display = 'none';
    exportInfo.style.display = 'none';
    
    // Show relevant option
    switch(action) {
        case 'change_type':
            typeChange.style.display = 'block';
            break;
        case 'delete':
            deleteWarning.style.display = 'block';
            break;
        case 'export':
            exportInfo.style.display = 'block';
            break;
    }
}

// Update bulk action button state
function updateBulkButton() {
    const checked = document.querySelectorAll('.user-checkbox:checked').length;
    const bulkBtn = document.getElementById('bulkActionBtn');
    
    if (bulkBtn) {
        bulkBtn.disabled = checked === 0;
    }
}

// Check for selected checkboxes
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.user-checkbox');
    checkboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateBulkButton);
    });
    
    // Bulk form submission
    document.getElementById('bulkActionForm')?.addEventListener('submit', function(e) {
        const action = this.querySelector('select[name="bulk_action"]').value;
        const checked = document.querySelectorAll('.user-checkbox:checked').length;
        
        if (checked === 0) {
            e.preventDefault();
            alert('Please select at least one user!');
            return false;
        }
        
        if (action === 'delete') {
            if (!confirm(`Are you sure you want to delete ${checked} user(s)? This action cannot be undone.`)) {
                e.preventDefault();
                return false;
            }
        }
    });
});

// Quick search functionality
function quickSearch() {
    const input = document.getElementById('quickSearch');
    const filter = input.value.toUpperCase();
    const table = document.getElementById('usersTable');
    const tr = table.getElementsByTagName('tr');
    
    for (let i = 1; i < tr.length; i++) {
        const td = tr[i].getElementsByTagName('td')[1];
        if (td) {
            const txtValue = td.textContent || td.innerText;
            if (txtValue.toUpperCase().indexOf(filter) > -1) {
                tr[i].style.display = '';
            } else {
                tr[i].style.display = 'none';
            }
        }
    }
}

// Export users function
function exportUsers(format) {
    const selected = [];
    document.querySelectorAll('.user-checkbox:checked').forEach(cb => {
        selected.push(cb.value);
    });
    
    if (selected.length === 0) {
        alert('Please select users to export!');
        return;
    }
    
    window.location.href = `export_users.php?format=${format}&ids=${selected.join(',')}`;
}
</script>

<?php require_once '../includes/footer.php'; ?>