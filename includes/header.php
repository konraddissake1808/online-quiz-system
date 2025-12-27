<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);
$userType = $_SESSION['user_type'] ?? '';
$fullName = $_SESSION['full_name'] ?? 'Guest';
$username = $_SESSION['username'] ?? '';

// Compute project root (e.g. /online-quiz-system) so links work from any page
$scriptParts = explode('/', trim($_SERVER['SCRIPT_NAME'], '/'));
if (!empty($scriptParts[0])) {
    $root = '/' . $scriptParts[0];
} else {
    $root = '';
} 
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Online Exam System</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #4e73df;
            --secondary-color: #858796;
            --success-color: #1cc88a;
            --danger-color: #e74a3b;
            --warning-color: #f6c23e;
            --info-color: #36b9cc;
        }
        
        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .badge-role {
            font-size: 0.7rem;
            padding: 2px 8px;
        }
        
        .badge-admin { background: var(--danger-color); }
        .badge-teacher { background: var(--warning-color); }
        .badge-student { background: var(--success-color); }
        
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(180deg, #4e73df 10%, #224abe 100%);
            position: fixed;
            left: 0;
            top: 0;
            z-index: 0;
            padding-top: 56px;
            width: 250px;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            transition: all 0.3s;
        }
        
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 0.75rem 1rem;
            margin: 0.2rem 0;
            border-left: 3px solid transparent;
            transition: all 0.3s;
        }
        
        .sidebar .nav-link:hover {
            color: #fff;
            background: rgba(255, 255, 255, 0.1);
            border-left-color: #fff;
        }
        
        .sidebar .nav-link.active {
            color: #fff;
            background: rgba(255, 255, 255, 0.2);
            border-left-color: #fff;
        }
        
        .sidebar .nav-link i {
            margin-right: 10px;
            font-size: 1.1rem;
        }
        
        .sidebar-heading {
            color: rgba(255, 255, 255, 0.4);
            padding: 1rem 1rem 0.5rem;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .main-content {
            margin-left: 250px;
            padding-top: 56px;
            transition: all 0.3s;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                margin-left: -250px;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .sidebar.active {
                margin-left: 0;
            }
            
            .main-content.active {
                margin-left: 250px;
            }
            
            #sidebarToggle {
                display: block !important;
            }
        }
        
        .navbar {
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            z-index: 1;
        }
        
        .page-header {
            border-bottom: 1px solid #e3e6f0;
            padding-bottom: 1rem;
            margin-bottom: 2rem;
        }
        
        .notification-badge {
            position: absolute;
            top: 5px;
            right: 5px;
            font-size: 0.6rem;
            padding: 2px 5px;
        }
    </style>
    
    <!-- JavaScript for toggle functionality -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle sidebar on mobile
            const sidebarToggle = document.getElementById('sidebarToggle');
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', function() {
                    document.querySelector('.sidebar').classList.toggle('active');
                    document.querySelector('.main-content').classList.toggle('active');
                });
            }
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const sidebar = document.querySelector('.sidebar');
                const mainContent = document.querySelector('.main-content');
                const sidebarToggle = document.getElementById('sidebarToggle');
                
                if (window.innerWidth <= 768 && 
                    sidebar.classList.contains('active') && 
                    !sidebar.contains(event.target) && 
                    !sidebarToggle.contains(event.target)) {
                    sidebar.classList.remove('active');
                    mainContent.classList.remove('active');
                }
            });
            
            // Update notifications count (example)
            function updateNotifications() {
                fetch('<?php echo $root; ?>/get_notifications.php')
                        const badge = document.querySelector('.notification-count');
                        if (badge && data.count > 0) {
                            badge.textContent = data.count;
                            badge.style.display = 'block';
                        }
                    });
            }
            
            // Update every 30 seconds
            setInterval(updateNotifications, 30000);
        });
    </script>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-light bg-white fixed-top">
        <div class="container-fluid">
            <!-- Sidebar Toggle (for mobile) -->
            <button class="btn btn-link d-md-none" id="sidebarToggle">
                <i class="bi bi-list" style="font-size: 1.5rem;"></i>
            </button>
            
            <!-- Brand/Logo -->
            <a class="navbar-brand ms-2" href="<?php echo $userType ? $root . '/' . $userType . '/dashboard.php' : $root . '/index.php'; ?>">
                <i class="bi bi-mortarboard-fill text-primary"></i>
                <span class="d-none d-md-inline">Online Exam System</span>
                <span class="d-md-none">OES</span>
            </a> 
            
            <!-- Mobile Navigation Toggle -->
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            
            <!-- Navigation Items -->
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    
                    <!-- Notifications (for logged-in users) -->
                    <?php if ($isLoggedIn): ?>
                    <li class="nav-item dropdown me-3">
                        <a class="nav-link position-relative" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-bell" style="font-size: 1.2rem;"></i>
                            <span class="notification-count badge bg-danger rounded-pill notification-badge" 
                                  style="display: none;">0</span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><h6 class="dropdown-header">Notifications</h6></li>
                            <li><a class="dropdown-item" href="#"><i class="bi bi-calendar-check"></i> New exam available</a></li>
                            <li><a class="dropdown-item" href="#"><i class="bi bi-check-circle"></i> Exam result published</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-center" href="notifications.php">View All</a></li>
                        </ul>
                    </li>
                    <?php endif; ?>
                    
                    <!-- User Profile Dropdown -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" 
                           role="button" data-bs-toggle="dropdown">
                            <div class="user-avatar me-2">
                                <?php echo strtoupper(substr($fullName, 0, 1)); ?>
                            </div>
                            <div class="d-none d-md-block">
                                <div class="fw-bold"><?php echo $fullName; ?></div>
                                <div>
                                    <span class="badge badge-role badge-<?php echo $userType; ?>">
                                        <?php echo ucfirst($userType); ?>
                                    </span>
                                </div>
                            </div>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <?php if ($isLoggedIn): ?>
                                <li><h6 class="dropdown-header">Logged in as</h6></li>
                                <li><div class="dropdown-item-text">
                                    <div class="fw-bold"><?php echo $fullName; ?></div>
                                    <small class="text-muted"><?php echo $username; ?></small>
                                </div></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="profile.php">
                                    <i class="bi bi-person-circle"></i> My Profile
                                </a></li>
                                <li><a class="dropdown-item" href="settings.php">
                                    <i class="bi bi-gear"></i> Settings
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <?php if ($userType == 'teacher'): ?>
                                    <li><a class="dropdown-item" href="<?php echo $root . '/teacher/dashboard.php'; ?>">
                                        <i class="bi bi-speedometer2"></i> Teacher Dashboard
                                    </a></li>
                                <?php elseif ($userType == 'admin'): ?>
                                    <li><a class="dropdown-item" href="<?php echo $root . '/admin/dashboard.php'; ?>">
                                        <i class="bi bi-speedometer2"></i> Admin Dashboard
                                    </a></li>
                                <?php else: ?>
                                    <li><a class="dropdown-item" href="<?php echo $root . '/student/dashboard.php'; ?>">
                                        <i class="bi bi-speedometer2"></i> Student Dashboard
                                    </a></li>
                                <?php endif; ?> 
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="<?php echo $root . '/logout.php'; ?>">
                                    <i class="bi bi-box-arrow-right"></i> Logout
                                </a></li>
                            <?php else: ?>
                                <li><a class="dropdown-item" href="<?php echo $root . '/index.php'; ?>">
                                    <i class="bi bi-box-arrow-in-right"></i> Login
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $root . '/register.php'; ?>">
                                    <i class="bi bi-person-plus"></i> Register
                                </a></li>
                            <?php endif; ?> 
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Sidebar -->
    <?php if ($isLoggedIn): ?>
    <div class="sidebar">
        <div class="px-3 py-4 mt-4">
            <!-- User Info in Sidebar 
            <div class="d-flex align-items-center mb-4">
                <div class="user-avatar me-3">
                    <?php echo strtoupper(substr($fullName, 0, 1)); ?>
                </div>
                <div>
                    <div class="text-white fw-bold"><?php echo $fullName; ?></div>
                    <small class="text-white-50"><?php echo ucfirst($userType); ?></small>
                </div>
            </div>-->
            
            <!-- Navigation Links -->
            <ul class="nav flex-column">
                <!-- Common Links for All Users 
                <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>" 
                       href="<?php echo $root . '/' . $userType . '/dashboard.php'; ?>">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
                
                <li class="sidebar-heading">Main Menu</li>--> 
                
                <?php if ($userType == 'admin'): ?>
                    <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>" 
                       href="<?php echo $root . '/' . $userType . '/dashboard.php'; ?>">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    </li> 
                    
                    <li class="sidebar-heading">Main Menu</li>
                    <!-- Admin Navigation -->
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/admin/manage_users.php'; ?>">
                            <i class="bi bi-people"></i> Manage Users
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/admin/manage_exams.php'; ?>">
                            <i class="bi bi-file-text"></i> All Exams
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/admin/courses.php'; ?>">
                            <i class="bi bi-mortarboard"></i> Courses
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/admin/pool.php'; ?>">
                            <i class="bi bi-collection"></i> Question Pools
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/admin/system_logs.php'; ?>">
                            <i class="bi bi-clipboard-data"></i> System Logs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/admin/reports.php'; ?>">
                            <i class="bi bi-bar-chart"></i> Reports
                        </a>
                    </li> 
                    
                <?php elseif ($userType == 'teacher'): ?>
                    <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>" 
                       href="<?php echo $root . '/' . $userType . '/dashboard.php'; ?>">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    </li> 
                    
                    <li class="sidebar-heading">Main Menu</li>
                    <!-- Teacher Navigation -->
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/teacher/pools.php'; ?>">
                            <i class="bi bi-collection"></i> Question Pools
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/teacher/questions.php'; ?>">
                            <i class="bi bi-question-circle"></i> Questions
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/teacher/exams.php'; ?>">
                            <i class="bi bi-file-earmark-plus"></i> Create Exam
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/teacher/results.php'; ?>">
                            <i class="bi bi-clipboard-check"></i> View Results
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/teacher/enrollments.php'; ?>">
                            <i class="bi bi-person-check"></i> Enrollments
                        </a>
                    </li> 
                    
                <?php elseif ($userType == 'student'): ?>
                    <li class="nav-item">
                    <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>" 
                       href="<?php echo $root . '/' . $userType . '/dashboard.php'; ?>">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    </li> 
                    
                    <li class="sidebar-heading">Main Menu</li>
                    <!-- Student Navigation -->
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/student/exams.php'; ?>">
                            <i class="bi bi-list-task"></i> Available Exams
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/student/active_exams.php'; ?>">
                            <i class="bi bi-clock"></i> Active Exams
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/student/results.php'; ?>">
                            <i class="bi bi-card-checklist"></i> My Results
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/student/upcoming.php'; ?>">
                            <i class="bi bi-calendar-event"></i> Upcoming
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $root . '/student/leaderboard.php'; ?>">
                            <i class="bi bi-trophy"></i> Leaderboard
                        </a>
                    </li> 
                <?php endif; ?>
                
                <!-- Common Links for All Logged-in Users -->
                <li class="sidebar-heading">Account</li>
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo $root . '/profile.php'; ?>">
                        <i class="bi bi-person"></i> My Profile
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo $root . '/settings.php'; ?>">
                        <i class="bi bi-gear"></i> Settings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?php echo $root . '/help.php'; ?>">
                        <i class="bi bi-question-circle"></i> Help & Support
                    </a>
                </li> 
                <li class="nav-item">
                    <a class="nav-link text-warning" href="<?php echo $root . '/logout.php'; ?>">
                        <i class="bi bi-box-arrow-right"></i> Logout
                    </a>
                </li> 
            </ul>
            
            <!-- System Status -->
            <div class="mt-5 pt-4 border-top border-white-10">
                <small class="text-white-50">
                    <i class="bi bi-server me-1"></i> System Status: 
                    <span class="text-success">Online</span>
                </small>
                <div class="mt-2">
                    <small class="text-white-50">
                        <i class="bi bi-clock me-1"></i> 
                        <?php echo date('l, F j, Y'); ?>
                    </small>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Content -->
    <div class="main-content <?php echo $isLoggedIn ? '' : 'no-sidebar'; ?>">
        <div class="container-fluid p-4">
            <!-- Page Header -->
            <div class="page-header">
                <div class="row align-items-center">
                    <div class="col">
                        <h1 class="h3 mb-0">
                            <?php 
                            // Set page title based on current page
                            $pageTitle = '';
                            $page = basename($_SERVER['PHP_SELF']);
                            
                            switch($page) {
                                case 'dashboard.php':
                                    $pageTitle = 'Dashboard';
                                    break;
                                case 'profile.php':
                                    $pageTitle = 'My Profile';
                                    break;
                                case 'exams.php':
                                    $pageTitle = ($userType == 'teacher') ? 'Create Exam' : 'Available Exams';
                                    break;
                                case 'results.php':
                                    $pageTitle = ($userType == 'teacher') ? 'Exam Results' : 'My Results';
                                    break;
                                case 'pools.php':
                                    $pageTitle = 'Question Pools';
                                    break;
                                case 'questions.php':
                                    $pageTitle = 'Manage Questions';
                                    break;
                                default:
                                    $pageTitle = ucfirst(str_replace('.php', '', $page));
                            }
                            echo $pageTitle;
                            ?>
                        </h1>
                        <p class="text-muted mb-0">
                            <?php 
                            $breadcrumb = '';
                            if ($userType) {
                                $breadcrumb .= ucfirst($userType) . ' Panel';
                                if ($page != 'dashboard.php') {
                                    $breadcrumb .= ' / ' . $pageTitle;
                                }
                            }
                            echo $breadcrumb;
                            ?>
                        </p>
                    </div>
                    <div class="col-auto">
                        <?php if ($isLoggedIn): ?>
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="refreshBtn">
                                    <i class="bi bi-arrow-clockwise"></i> Refresh
                                </button>
                                <?php if ($userType == 'teacher' && $page == 'exams.php'): ?>
                                    <a href="<?php echo $root . '/teacher/exams.php?action=create'; ?>" class="btn btn-sm btn-success">
                                        <i class="bi bi-plus-circle"></i> New Exam
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Alerts Section -->
            <div id="alertsContainer">
                <?php
                // Display session messages
                if (isset($_SESSION['success'])) {
                    echo '<div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle me-2"></i>' . $_SESSION['success'] . '
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                          </div>';
                    unset($_SESSION['success']);
                }
                
                if (isset($_SESSION['error'])) {
                    echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle me-2"></i>' . $_SESSION['error'] . '
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                          </div>';
                    unset($_SESSION['error']);
                }
                
                if (isset($_SESSION['info'])) {
                    echo '<div class="alert alert-info alert-dismissible fade show" role="alert">
                            <i class="bi bi-info-circle me-2"></i>' . $_SESSION['info'] . '
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                          </div>';
                    unset($_SESSION['info']);
                }
                ?>
            </div>
            
            <!-- Main Content will be inserted here by individual pages -->
            <div id="mainContent">