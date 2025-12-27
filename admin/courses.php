<?php
require_once '../config/database.php';
requireRole('admin');

// Check if courses table exists, create if not
$check_table = mysqli_query($conn, "SHOW TABLES LIKE 'courses'");
if (mysqli_num_rows($check_table) == 0) {
    // Create courses table
    $create_courses_sql = "CREATE TABLE IF NOT EXISTS courses (
        course_id INT PRIMARY KEY AUTO_INCREMENT,
        course_code VARCHAR(20) NOT NULL UNIQUE,
        course_name VARCHAR(100) NOT NULL,
        description TEXT,
        credits INT DEFAULT 3,
        semester INT DEFAULT 1,
        department VARCHAR(100),
        instructor_id INT NULL,
        max_students INT DEFAULT 30,
        status ENUM('active', 'inactive', 'draft') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_course_code (course_code),
        INDEX idx_department (department),
        INDEX idx_semester (semester),
        INDEX idx_status (status),
        INDEX idx_instructor (instructor_id),
        FOREIGN KEY (instructor_id) REFERENCES users(user_id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    if (mysqli_query($conn, $create_courses_sql)) {
        // Create course_enrollments table
        $create_enrollments_sql = "CREATE TABLE IF NOT EXISTS course_enrollments (
            course_enrollment_id INT PRIMARY KEY AUTO_INCREMENT,
            course_id INT NOT NULL,
            student_id INT NOT NULL,
            enrollment_date DATE NOT NULL,
            status ENUM('enrolled', 'completed', 'dropped', 'failed') DEFAULT 'enrolled',
            grade DECIMAL(5,2) NULL,
            grade_letter VARCHAR(2) NULL,
            completed_date DATE NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_course_enrollment (course_id, student_id),
            INDEX idx_course (course_id),
            INDEX idx_student (student_id),
            INDEX idx_status (status),
            FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE,
            FOREIGN KEY (student_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        mysqli_query($conn, $create_enrollments_sql);
        
        // Insert sample courses
        $sample_courses = [
            ['CS101', 'Introduction to Programming', 'Fundamentals of programming using Python', 3, 1, 'Computer Science', 40],
            ['CS102', 'Data Structures and Algorithms', 'Introduction to fundamental data structures', 4, 2, 'Computer Science', 35],
            ['CS201', 'Database Management Systems', 'Introduction to database concepts and SQL', 3, 3, 'Computer Science', 40],
            ['MATH101', 'Discrete Mathematics', 'Mathematical foundations for computer science', 3, 1, 'Mathematics', 35],
            ['ENGL101', 'Technical Communication', 'Writing skills for technical professionals', 3, 1, 'English', 50]
        ];
        
        foreach ($sample_courses as $course) {
            $course_code = mysqli_real_escape_string($conn, $course[0]);
            $course_name = mysqli_real_escape_string($conn, $course[1]);
            $description = mysqli_real_escape_string($conn, $course[2]);
            $department = mysqli_real_escape_string($conn, $course[5]);
            
            $insert_sql = "INSERT INTO courses (course_code, course_name, description, credits, semester, department, max_students) 
                          VALUES ('$course_code', '$course_name', '$description', {$course[3]}, {$course[4]}, '$department', {$course[6]})";
            mysqli_query($conn, $insert_sql);
        }
        
        $success = "Courses and course enrollments tables created successfully with sample data!";
    }
}

$success = isset($success) ? $success : '';
$error = '';


// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_course'])) {
        // Add new course
        $course_code = mysqli_real_escape_string($conn, $_POST['course_code']);
        $course_name = mysqli_real_escape_string($conn, $_POST['course_name']);
        $description = mysqli_real_escape_string($conn, $_POST['description']);
        $credits = intval($_POST['credits']);
        $semester = intval($_POST['semester']);
        $department = mysqli_real_escape_string($conn, $_POST['department']);
        $instructor_id = !empty($_POST['instructor_id']) ? intval($_POST['instructor_id']) : 'NULL';
        $max_students = intval($_POST['max_students']);
        $status = mysqli_real_escape_string($conn, $_POST['status']);
        
        // Check if course code already exists
        $check_sql = "SELECT course_id FROM courses WHERE course_code = '$course_code'";
        $check_result = mysqli_query($conn, $check_sql);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error = "Course with code '$course_code' already exists!";
        } else {
            if ($instructor_id === 'NULL') {
                $insert_sql = "INSERT INTO courses (course_code, course_name, description, credits, semester, department, max_students, status) 
                              VALUES ('$course_code', '$course_name', '$description', $credits, $semester, '$department', $max_students, '$status')";
            } else {
                $insert_sql = "INSERT INTO courses (course_code, course_name, description, credits, semester, department, instructor_id, max_students, status) 
                              VALUES ('$course_code', '$course_name', '$description', $credits, $semester, '$department', $instructor_id, $max_students, '$status')";
            }
            
            if (mysqli_query($conn, $insert_sql)) {
                $course_id = mysqli_insert_id($conn);
                $success = "Course added successfully! Course ID: $course_id";
                
                // Log the action
                //logSystemActivity('course_added', "Added new course: $course_name ($course_code)", $_SESSION['user_id']);
            } else {
                $error = "Error adding course: " . mysqli_error($conn);
            }
        }
    } elseif (isset($_POST['update_course'])) {
        // Update existing course
        $course_id = intval($_POST['course_id']);
        $course_code = mysqli_real_escape_string($conn, $_POST['course_code']);
        $course_name = mysqli_real_escape_string($conn, $_POST['course_name']);
        $description = mysqli_real_escape_string($conn, $_POST['description']);
        $credits = intval($_POST['credits']);
        $semester = intval($_POST['semester']);
        $department = mysqli_real_escape_string($conn, $_POST['department']);
        $instructor_id = !empty($_POST['instructor_id']) ? intval($_POST['instructor_id']) : 'NULL';
        $max_students = intval($_POST['max_students']);
        $status = mysqli_real_escape_string($conn, $_POST['status']);
        
        // Check if course code already exists (excluding current course)
        $check_sql = "SELECT course_id FROM courses WHERE course_code = '$course_code' AND course_id != $course_id";
        $check_result = mysqli_query($conn, $check_sql);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error = "Course with code '$course_code' already exists!";
        } else {
            if ($instructor_id === 'NULL') {
                $update_sql = "UPDATE courses SET 
                              course_code = '$course_code',
                              course_name = '$course_name',
                              description = '$description',
                              credits = $credits,
                              semester = $semester,
                              department = '$department',
                              instructor_id = NULL,
                              max_students = $max_students,
                              status = '$status',
                              updated_at = NOW()
                              WHERE course_id = $course_id";
            } else {
                $update_sql = "UPDATE courses SET 
                              course_code = '$course_code',
                              course_name = '$course_name',
                              description = '$description',
                              credits = $credits,
                              semester = $semester,
                              department = '$department',
                              instructor_id = $instructor_id,
                              max_students = $max_students,
                              status = '$status',
                              updated_at = NOW()
                              WHERE course_id = $course_id";
            }
            
            if (mysqli_query($conn, $update_sql)) {
                $success = "Course updated successfully!";
                
                // Log the action
                logSystemActivity('course_updated', "Updated course: $course_name ($course_code)", $_SESSION['user_id']);
            } else {
                $error = "Error updating course: " . mysqli_error($conn);
            }
        }
    } elseif (isset($_POST['delete_course'])) {
        // Delete course
        $course_id = intval($_POST['course_id']);
        
        // Check if course has enrolled students
        $check_enrollment = mysqli_query($conn, "SELECT COUNT(*) as count FROM course_enrollments WHERE course_id = $course_id");
        $enrollment_data = mysqli_fetch_assoc($check_enrollment);
        
        if ($enrollment_data['count'] > 0) {
            $error = "Cannot delete course with enrolled students! Remove students first.";
        } else {
            // Get course info for logging
            $course_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT course_code, course_name FROM courses WHERE course_id = $course_id"));
            
            $delete_sql = "DELETE FROM courses WHERE course_id = $course_id";
            
            if (mysqli_query($conn, $delete_sql)) {
                $success = "Course deleted successfully!";
                
                // Log the action
                logSystemActivity('course_deleted', "Deleted course: {$course_info['course_name']} ({$course_info['course_code']})", $_SESSION['user_id']);
            } else {
                $error = "Error deleting course: " . mysqli_error($conn);
            }
        }
    } elseif (isset($_POST['enroll_student'])) {
        // Enroll student in course
        $course_id = intval($_POST['course_id']);
        $student_id = intval($_POST['student_id']);
        $enrollment_date = date('Y-m-d');
        
        // Check if student is already enrolled
        $check_sql = "SELECT course_enrollment_id FROM course_enrollments WHERE course_id = $course_id AND student_id = $student_id";
        $check_result = mysqli_query($conn, $check_sql);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error = "Student is already enrolled in this course!";
        } else {
            // Check if course has capacity
            $course_sql = "SELECT max_students, (SELECT COUNT(*) FROM course_enrollments WHERE course_id = $course_id AND status = 'enrolled') as enrolled_count 
                          FROM courses WHERE course_id = $course_id";
            $course_result = mysqli_query($conn, $course_sql);
            $course_data = mysqli_fetch_assoc($course_result);
            
            if ($course_data['enrolled_count'] >= $course_data['max_students']) {
                $error = "Course has reached maximum capacity!";
            } else {
                $insert_sql = "INSERT INTO course_enrollments (course_id, student_id, enrollment_date, status) 
                              VALUES ($course_id, $student_id, '$enrollment_date', 'enrolled')";
                
                if (mysqli_query($conn, $insert_sql)) {
                    $enrollment_id = mysqli_insert_id($conn);
                    $success = "Student enrolled successfully! Enrollment ID: $enrollment_id";
                    
                    // Log the action
                    $student_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT username FROM users WHERE user_id = $student_id"));
                    $course_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT course_code FROM courses WHERE course_id = $course_id"));
                   // logSystemActivity('student_enrolled', "Enrolled student {$student_info['username']} in course {$course_info['course_code']}", $_SESSION['user_id']);
                } else {
                    $error = "Error enrolling student: " . mysqli_error($conn);
                }
            }
        }
    }
}

// Get all courses - UPDATED TO USE course_enrollments
$courses_sql = "SELECT c.*, u.username as instructor_name, 
               (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.course_id AND ce.status = 'enrolled') as enrolled_count
               FROM courses c
               LEFT JOIN users u ON c.instructor_id = u.user_id
               ORDER BY c.semester, c.course_code";
$courses = mysqli_query($conn, $courses_sql);

// Get all active students for enrollment - REMOVED status check since it doesn't exist
$students_sql = "SELECT user_id, username, full_name, email FROM users WHERE user_type = 'student' ORDER BY full_name";
$students = mysqli_query($conn, $students_sql);

// Get all instructors for dropdown
$instructors_sql = "SELECT user_id, username, full_name FROM users WHERE user_type = 'teacher' OR user_type = 'admin' ORDER BY full_name";
$instructors = mysqli_query($conn, $instructors_sql);

// Get departments
$departments_sql = "SELECT DISTINCT department FROM courses WHERE department IS NOT NULL AND department != '' ORDER BY department";
$departments = mysqli_query($conn, $departments_sql);

// Get course statistics - UPDATED TO USE course_enrollments
$stats_sql = "SELECT 
    COUNT(*) as total_courses,
    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_courses,
    SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive_courses,
    SUM(max_students) as total_capacity,
    (SELECT COUNT(DISTINCT student_id) FROM course_enrollments WHERE status = 'enrolled') as enrolled_students,
    (SELECT COUNT(DISTINCT department) FROM courses WHERE department IS NOT NULL) as total_departments
    FROM courses";
$stats_result = mysqli_query($conn, $stats_sql);
$stats = $stats_result ? mysqli_fetch_assoc($stats_result) : [
    'total_courses' => 0,
    'active_courses' => 0,
    'inactive_courses' => 0,
    'total_capacity' => 0,
    'enrolled_students' => 0,
    'total_departments' => 0
];

// Get popular courses (most enrolled) - UPDATED
$popular_courses_sql = "SELECT c.course_code, c.course_name, COUNT(ce.course_enrollment_id) as enrollment_count
                       FROM courses c
                       LEFT JOIN course_enrollments ce ON c.course_id = ce.course_id
                       GROUP BY c.course_id
                       ORDER BY enrollment_count DESC
                       LIMIT 5";
$popular_courses = mysqli_query($conn, $popular_courses_sql);
?>

<!-- REST OF YOUR HTML CODE FROM THE PREVIOUS courses.php FILE GOES HERE -->
 <?php require_once '../includes/header.php'; ?>

<?php require_once '../includes/header.php'; ?>

<div class="container-fluid">
    <!-- Page Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Course Management</h1>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCourseModal">
            <i class="bi bi-plus-circle"></i> Add New Course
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
                                Total Courses</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['total_courses']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-journal-bookmark fa-2x text-gray-300"></i>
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
                                Active Courses</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['active_courses']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-check-circle fa-2x text-gray-300"></i>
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
                                Enrolled Students</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['enrolled_students']); ?></div>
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
                                Total Capacity</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['total_capacity']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-person-badge fa-2x text-gray-300"></i>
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
                                Departments</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['total_departments']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-building fa-2x text-gray-300"></i>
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
                                Inactive Courses</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['inactive_courses']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="bi bi-x-circle fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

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

    <div class="row">
        <!-- Courses Table -->
        <div class="col-xl-8 col-lg-7">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">All Courses</h6>
                    <div class="btn-group">
                        <button class="btn btn-sm btn-outline-primary" onclick="exportCourses()">
                            <i class="bi bi-download"></i> Export
                        </button>
                        <button class="btn btn-sm btn-outline-info" onclick="showFilters()">
                            <i class="bi bi-funnel"></i> Filter
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover" id="coursesTable">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Course Name</th>
                                    <th>Department</th>
                                    <th>Semester</th>
                                    <th>Credits</th>
                                    <th>Instructor</th>
                                    <th>Enrolled</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($courses && mysqli_num_rows($courses) > 0): ?>
                                    <?php while($course = mysqli_fetch_assoc($courses)): 
                                        $enrollment_percentage = $course['max_students'] > 0 ? 
                                            round(($course['enrolled_count'] / $course['max_students']) * 100) : 0;
                                        $status_class = $course['status'] == 'active' ? 'success' : 
                                                       ($course['status'] == 'inactive' ? 'danger' : 'warning');
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="fw-bold"><?php echo htmlspecialchars($course['course_code']); ?></span>
                                        </td>
                                        <td>
                                            <div class="fw-bold"><?php echo htmlspecialchars($course['course_name']); ?></div>
                                            <small class="text-muted"><?php echo substr(htmlspecialchars($course['description'] ?? ''), 0, 50); ?>...</small>
                                        </td>
                                        <td><?php echo htmlspecialchars($course['department']); ?></td>
                                        <td>
                                            <span class="badge bg-info">Sem <?php echo $course['semester']; ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?php echo $course['credits']; ?> Credits</span>
                                        </td>
                                        <td>
                                            <?php if (!empty($course['instructor_name'])): ?>
                                                <div class="small"><?php echo htmlspecialchars($course['instructor_name']); ?></div>
                                            <?php else: ?>
                                                <span class="text-muted small">Not assigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="me-2"><?php echo $course['enrolled_count']; ?>/<?php echo $course['max_students']; ?></div>
                                                <div class="progress flex-grow-1" style="height: 6px;">
                                                    <div class="progress-bar <?php echo $enrollment_percentage > 90 ? 'bg-danger' : ($enrollment_percentage > 70 ? 'bg-warning' : 'bg-success'); ?>" 
                                                         role="progressbar" 
                                                         style="width: <?php echo $enrollment_percentage; ?>%">
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $status_class; ?>">
                                                <?php echo ucfirst($course['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <button class="btn btn-outline-info" 
                                                        onclick="viewCourseDetails(<?php echo $course['course_id']; ?>)">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                                <button class="btn btn-outline-warning" 
                                                        onclick="editCourse(<?php echo htmlspecialchars(json_encode($course)); ?>)">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button class="btn btn-outline-success" 
                                                        data-bs-toggle="modal" data-bs-target="#enrollStudentModal"
                                                        onclick="setCourseForEnrollment(<?php echo $course['course_id']; ?>)">
                                                    <i class="bi bi-person-plus"></i>
                                                </button>
                                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this course?')">
                                                    <input type="hidden" name="course_id" value="<?php echo $course['course_id']; ?>">
                                                    <button type="submit" name="delete_course" class="btn btn-outline-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-4">
                                            <i class="bi bi-journal-x display-4 text-muted"></i>
                                            <h5 class="mt-3 text-muted">No courses found</h5>
                                            <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#addCourseModal">
                                                Add Your First Course
                                            </button>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Popular Courses -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Most Popular Courses</h6>
                </div>
                <div class="card-body">
                    <?php if ($popular_courses && mysqli_num_rows($popular_courses) > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php $rank = 1; ?>
                            <?php while($popular = mysqli_fetch_assoc($popular_courses)): ?>
                                <div class="list-group-item border-0 px-0 py-2">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="d-flex align-items-center">
                                            <div class="rank-circle me-3">
                                                <span class="badge bg-primary rounded-circle" style="width: 30px; height: 30px; display: flex; align-items: center; justify-content: center;">
                                                    <?php echo $rank; ?>
                                                </span>
                                            </div>
                                            <div>
                                                <div class="fw-bold"><?php echo htmlspecialchars($popular['course_name']); ?></div>
                                                <div class="small text-muted"><?php echo htmlspecialchars($popular['course_code']); ?></div>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="badge bg-info">
                                                <?php echo $popular['enrollment_count']; ?> students
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <?php $rank++; ?>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <p class="text-muted">No enrollment data available</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column - Stats and Actions -->
        <div class="col-xl-4 col-lg-5">
            <!-- Quick Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <button class="btn btn-primary mb-2" data-bs-toggle="modal" data-bs-target="#addCourseModal">
                            <i class="bi bi-plus-circle me-2"></i>Add New Course
                        </button>
                        <button class="btn btn-success mb-2" data-bs-toggle="modal" data-bs-target="#bulkEnrollModal">
                            <i class="bi bi-people me-2"></i>Bulk Enroll Students
                        </button>
                        <button class="btn btn-info mb-2" onclick="generateCourseReport()">
                            <i class="bi bi-file-earmark-text me-2"></i>Generate Report
                        </button>
                        <button class="btn btn-warning mb-2" data-bs-toggle="modal" data-bs-target="#importCoursesModal">
                            <i class="bi bi-upload me-2"></i>Import Courses
                        </button>
                    </div>
                </div>
            </div>

            <!-- Department Distribution -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Department Distribution</h6>
                </div>
                <div class="card-body">
                    <?php if ($departments && mysqli_num_rows($departments) > 0): ?>
                        <canvas id="departmentChart" height="200"></canvas>
                        <div class="mt-3 small">
                            <?php mysqli_data_seek($departments, 0); ?>
                            <?php while($dept = mysqli_fetch_assoc($departments)): 
                                $dept_count_result = mysqli_query($conn, 
                                    "SELECT COUNT(*) as count FROM courses WHERE department = '" . mysqli_real_escape_string($conn, $dept['department']) . "'");
                                $dept_count = $dept_count_result ? mysqli_fetch_assoc($dept_count_result) : ['count' => 0];
                            ?>
                                <div class="d-flex justify-content-between mb-1">
                                    <span><?php echo htmlspecialchars($dept['department']); ?></span>
                                    <span class="fw-bold"><?php echo $dept_count['count']; ?></span>
                                </div>
                                <div class="progress mb-2" style="height: 6px;">
                                    <div class="progress-bar" 
                                         role="progressbar" 
                                         style="width: <?php echo $stats['total_courses'] > 0 ? min(100, ($dept_count['count'] / $stats['total_courses']) * 100) : 0; ?>%">
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3">
                            <p class="text-muted">No department data available</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Course Activity</h6>
                    <a href="system_logs.php?type=course" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php
                    $recent_activity = mysqli_query($conn, 
                        "SELECT * FROM system_logs 
                         WHERE action_type LIKE '%course%' 
                         ORDER BY created_at DESC 
                         LIMIT 5");
                    ?>
                    
                    <?php if ($recent_activity && mysqli_num_rows($recent_activity) > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while($activity = mysqli_fetch_assoc($recent_activity)): ?>
                                <div class="list-group-item border-0 px-0 py-2">
                                    <div class="small">
                                        <div class="fw-bold"><?php echo ucfirst(str_replace('_', ' ', $activity['action_type'])); ?></div>
                                        <div class="text-muted"><?php echo substr(htmlspecialchars($activity['action_description'] ?? ''), 0, 50); ?>...</div>
                                        <div class="d-flex justify-content-between mt-1">
                                            <small><?php echo date('H:i', strtotime($activity['created_at'])); ?></small>
                                            <small class="text-muted"><?php echo $activity['username'] ?? 'System'; ?></small>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-2">
                            <p class="text-muted">No recent activity</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Course Modal -->
<div class="modal fade" id="addCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle me-2"></i>Add New Course
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Course Code *</label>
                            <input type="text" class="form-control" name="course_code" required 
                                   placeholder="e.g., CS101" maxlength="20">
                            <small class="text-muted">Unique identifier for the course</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Course Name *</label>
                            <input type="text" class="form-control" name="course_name" required 
                                   placeholder="e.g., Introduction to Programming">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" 
                                  placeholder="Course description, objectives, etc."></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Credits *</label>
                            <input type="number" class="form-control" name="credits" required 
                                   min="1" max="10" value="3">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Semester *</label>
                            <select class="form-select" name="semester" required>
                                <?php for($i = 1; $i <= 8; $i++): ?>
                                    <option value="<?php echo $i; ?>">Semester <?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Department *</label>
                            <input type="text" class="form-control" name="department" required 
                                   placeholder="e.g., Computer Science">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Instructor</label>
                            <select class="form-select" name="instructor_id">
                                <option value="">Select Instructor</option>
                                <?php if ($instructors): ?>
                                    <?php mysqli_data_seek($instructors, 0); ?>
                                    <?php while($instructor = mysqli_fetch_assoc($instructors)): ?>
                                        <option value="<?php echo $instructor['user_id']; ?>">
                                            <?php echo htmlspecialchars($instructor['full_name']); ?> (<?php echo htmlspecialchars($instructor['username']); ?>)
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Max Students *</label>
                            <input type="number" class="form-control" name="max_students" required 
                                   min="1" max="500" value="30">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Status *</label>
                            <select class="form-select" name="status" required>
                                <option value="active" selected>Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="draft">Draft</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_course" class="btn btn-primary">Add Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Course Modal -->
<div class="modal fade" id="editCourseModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="edit_course_id" name="course_id">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil me-2"></i>Edit Course
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Course Code *</label>
                            <input type="text" class="form-control" id="edit_course_code" name="course_code" required 
                                   placeholder="e.g., CS101" maxlength="20">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Course Name *</label>
                            <input type="text" class="form-control" id="edit_course_name" name="course_name" required 
                                   placeholder="e.g., Introduction to Programming">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Credits *</label>
                            <input type="number" class="form-control" id="edit_credits" name="credits" required 
                                   min="1" max="10">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Semester *</label>
                            <select class="form-select" id="edit_semester" name="semester" required>
                                <?php for($i = 1; $i <= 8; $i++): ?>
                                    <option value="<?php echo $i; ?>">Semester <?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Department *</label>
                            <input type="text" class="form-control" id="edit_department" name="department" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Instructor</label>
                            <select class="form-select" id="edit_instructor_id" name="instructor_id">
                                <option value="">Select Instructor</option>
                                <?php if ($instructors): ?>
                                    <?php mysqli_data_seek($instructors, 0); ?>
                                    <?php while($instructor = mysqli_fetch_assoc($instructors)): ?>
                                        <option value="<?php echo $instructor['user_id']; ?>">
                                            <?php echo htmlspecialchars($instructor['full_name']); ?> (<?php echo htmlspecialchars($instructor['username']); ?>)
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Max Students *</label>
                            <input type="number" class="form-control" id="edit_max_students" name="max_students" required 
                                   min="1" max="500">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Status *</label>
                            <select class="form-select" id="edit_status" name="status" required>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="draft">Draft</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_course" class="btn btn-primary">Update Course</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Enroll Student Modal -->
<div class="modal fade" id="enrollStudentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" id="enroll_course_id" name="course_id">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-person-plus me-2"></i>Enroll Student
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Select Student *</label>
                        <select class="form-select" name="student_id" required>
                            <option value="">Select Student</option>
                            <?php if ($students): ?>
                                <?php mysqli_data_seek($students, 0); ?>
                                <?php while($student = mysqli_fetch_assoc($students)): ?>
                                    <option value="<?php echo $student['user_id']; ?>">
                                        <?php echo htmlspecialchars($student['full_name']); ?> (<?php echo htmlspecialchars($student['username']); ?>)
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i>
                        Enrollment date will be set to today automatically.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="enroll_student" class="btn btn-primary">Enroll Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Course Details Modal -->
<div class="modal fade" id="courseDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Course Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="courseDetailsContent">
                <!-- Content will be loaded via JavaScript -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Enroll Modal (Basic Version) -->
<div class="modal fade" id="bulkEnrollModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-people me-2"></i>Bulk Enrollment
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i>
                    Bulk enrollment feature will be available in the next update.
                </div>
                <p>For now, please enroll students one by one using the "Enroll Student" button.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Import Courses Modal (Basic Version) -->
<div class="modal fade" id="importCoursesModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-upload me-2"></i>Import Courses
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i>
                    Import feature will be available in the next update.
                </div>
                <p>For now, please add courses manually using the "Add New Course" button.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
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

.rank-circle {
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
}
</style>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Department Distribution Chart
/*document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('departmentChart');
    if (ctx) {
        // Simple department chart
        const departments = [];
        const counts = [];
        
        <?php
        if ($departments) {
            mysqli_data_seek($departments, 0);
            while($dept = mysqli_fetch_assoc($departments)) {
                $dept_count_result = mysqli_query($conn, 
                    "SELECT COUNT(*) as count FROM courses WHERE department = '" . mysqli_real_escape_string($conn, $dept['department']) . "'");
                $dept_count = $dept_count_result ? mysqli_fetch_assoc($dept_count_result) : ['count' => 0];
                echo "departments.push('" . addslashes($dept['department']) . "');";
                echo "counts.push(" . $dept_count['count'] . ");";
            }
        }
        ?>
        
        if (departments.length > 0) {
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: departments,
                    datasets: [{
                        label: 'Number of Courses',
                        data: counts,
                        backgroundColor: [
                            '#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', 
                            '#e74a3b', '#858796', '#6f42c1', '#e83e8c'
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
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1
                            }
                        }
                    }
                }
            });
        }
    }
});*/

// Edit Course Function
function editCourse(course) {
    document.getElementById('edit_course_id').value = course.course_id;
    document.getElementById('edit_course_code').value = course.course_code;
    document.getElementById('edit_course_name').value = course.course_name;
    document.getElementById('edit_description').value = course.description || '';
    document.getElementById('edit_credits').value = course.credits;
    document.getElementById('edit_semester').value = course.semester;
    document.getElementById('edit_department').value = course.department;
    document.getElementById('edit_instructor_id').value = course.instructor_id || '';
    document.getElementById('edit_max_students').value = course.max_students;
    document.getElementById('edit_status').value = course.status;
    
    const modal = new bootstrap.Modal(document.getElementById('editCourseModal'));
    modal.show();
}

// View Course Details
function viewCourseDetails(courseId) {
    fetch(`get_course_details.php?id=${courseId}`)
        .then(response => response.text())
        .then(html => {
            document.getElementById('courseDetailsContent').innerHTML = html;
            const modal = new bootstrap.Modal(document.getElementById('courseDetailsModal'));
            modal.show();
        })
        .catch(error => {
            document.getElementById('courseDetailsContent').innerHTML = `
                <div class="alert alert-danger">
                    Error loading course details. Please try again.
                </div>
            `;
            const modal = new bootstrap.Modal(document.getElementById('courseDetailsModal'));
            modal.show();
        });
}

// Set Course for Enrollment
function setCourseForEnrollment(courseId) {
    document.getElementById('enroll_course_id').value = courseId;
}

// Export Courses
function exportCourses() {
    // Simple CSV export
    let csv = 'Course Code,Course Name,Department,Semester,Credits,Instructor,Enrolled,Max Students,Status\n';
    
    document.querySelectorAll('#coursesTable tbody tr').forEach(row => {
        const cells = row.querySelectorAll('td');
        if (cells.length >= 8) {
            const courseCode = cells[0].textContent.trim();
            const courseName = cells[1].querySelector('.fw-bold').textContent.trim();
            const department = cells[2].textContent.trim();
            const semester = cells[3].textContent.replace('Sem', '').trim();
            const credits = cells[4].textContent.replace('Credits', '').trim();
            const instructor = cells[5].textContent.trim();
            const enrolled = cells[6].querySelector('.me-2').textContent.split('/')[0].trim();
            const maxStudents = cells[6].querySelector('.me-2').textContent.split('/')[1].trim();
            const status = cells[7].textContent.trim();
            
            csv += `"${courseCode}","${courseName}","${department}",${semester},${credits},"${instructor}",${enrolled},${maxStudents},"${status}"\n`;
        }
    });
    
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `courses_export_${new Date().toISOString().slice(0,10)}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
}

// Generate Course Report
function generateCourseReport() {
    alert('Report generation feature will be available in the next update.');
}

// Show/Hide Filters
function showFilters() {
    alert('Advanced filters will be available in the next update.');
}

// Search Functionality
function searchCourses() {
    const input = document.getElementById('courseSearch');
    const filter = input.value.toLowerCase();
    const table = document.getElementById('coursesTable');
    const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
    
    for (let i = 0; i < rows.length; i++) {
        const cells = rows[i].getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length; j++) {
            if (cells[j]) {
                const text = cells[j].textContent || cells[j].innerText;
                if (text.toLowerCase().indexOf(filter) > -1) {
                    found = true;
                    break;
                }
            }
        }
        
        rows[i].style.display = found ? '' : 'none';
    }
}

// Add search input to page
document.addEventListener('DOMContentLoaded', function() {
    // Add search box to the table header
    const tableHeader = document.querySelector('#coursesTable thead');
    if (tableHeader) {
        const searchRow = document.createElement('tr');
        searchRow.innerHTML = `
            <td colspan="9">
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="courseSearch" placeholder="Search courses..." onkeyup="searchCourses()">
                    <button class="btn btn-outline-secondary" type="button" onclick="searchCourses()">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </td>
        `;
        tableHeader.appendChild(searchRow);
    }
});
</script>

<?php require_once '../includes/footer.php'; ?>

<!-- Keep all the HTML from your original courses.php file -->