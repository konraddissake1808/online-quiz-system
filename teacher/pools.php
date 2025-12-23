<?php
require_once '../config/database.php';
requireRole('teacher');

$teacher_id = $_SESSION['user_id'];

// Create new pool
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_pool'])) {
    $pool_name = mysqli_real_escape_string($conn, $_POST['pool_name']);
    $subject = mysqli_real_escape_string($conn, $_POST['subject']);
    
    $sql = "INSERT INTO question_pools (pool_name, subject, created_by) VALUES (?, ?, ?)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "ssi", $pool_name, $subject, $teacher_id);
    
    if (mysqli_stmt_execute($stmt)) {
        $success = "Question pool created successfully!";
    } else {
        $error = "Error creating pool: " . mysqli_error($conn);
    }
}

// Get teacher's pools
$pools = mysqli_query($conn, 
    "SELECT * FROM question_pools WHERE created_by = $teacher_id ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Question Pools</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid mt-4">
        <div class="row">
            <?php include 'sidebar.php'; ?>
            
            <div class="col-md-9">
                <h3>Manage Question Pools</h3>
                
                <!-- Create Pool Form -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Create New Question Pool</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Pool Name</label>
                                        <input type="text" name="pool_name" class="form-control" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Subject</label>
                                        <input type="text" name="subject" class="form-control" required>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" name="create_pool" class="btn btn-primary">Create Pool</button>
                        </form>
                    </div>
                </div>
                
                <!-- Existing Pools -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Your Question Pools</h5>
                    </div>
                    <div class="card-body">
                        <?php if (mysqli_num_rows($pools) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Pool Name</th>
                                            <th>Subject</th>
                                            <th>Questions</th>
                                            <th>Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while($pool = mysqli_fetch_assoc($pools)): 
                                            $question_count = mysqli_fetch_assoc(mysqli_query($conn, 
                                                "SELECT COUNT(*) as count FROM questions WHERE pool_id = " . $pool['pool_id']))['count'];
                                        ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo $pool['pool_name']; ?></strong>
                                                <?php if($question_count >= 50): ?>
                                                    <span class="badge bg-success">Rich</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $pool['subject']; ?></td>
                                            <td>
                                                <span class="badge bg-info"><?php echo $question_count; ?> questions</span>
                                            </td>
                                            <td><?php echo date('d M Y', strtotime($pool['created_at'])); ?></td>
                                            <td>
                                                <a href="questions.php?pool_id=<?php echo $pool['pool_id']; ?>" class="btn btn-sm btn-primary">Add Questions</a>
                                                <a href="exams.php?pool_id=<?php echo $pool['pool_id']; ?>" class="btn btn-sm btn-success">Create Exam</a>
                                                <a href="?delete=<?php echo $pool['pool_id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Delete this pool?')">Delete</a>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-center">No question pools yet. Create your first pool above.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>