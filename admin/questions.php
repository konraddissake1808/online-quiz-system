<?php
require_once '../config/database.php';
requireRole("admin");

// Add logSystemActivity function if it doesn't exist
if (!function_exists('logSystemActivity')) {
    function logSystemActivity($action_type, $description, $user_id = null, $severity = 'info', $related_id = null, $related_table = null) {
        global $conn;
        
        $user_id = $user_id ?? ($_SESSION['user_id'] ?? null);
        $username = $_SESSION['username'] ?? 'system';
        $user_type = $_SESSION['user_type'] ?? 'system';
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        $stmt = mysqli_prepare($conn, 
            "INSERT INTO system_logs (user_id, user_type, username, action_type, action_description, 
             ip_address, user_agent, related_id, related_table, severity) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'issssssiss', 
                $user_id, $user_type, $username, $action_type, $description, 
                $ip_address, $user_agent, $related_id, $related_table, $severity);
            mysqli_stmt_execute($stmt);
            return mysqli_insert_id($conn);
        }
        return false;
    }
}

$success = '';
$error = '';
$question_id = isset($_GET['question_id']) ? intval($_GET['question_id']) : 0;
$pool_id = isset($_GET['pool_id']) ? intval($_GET['pool_id']) : 0;

// Check if pool_id is provided
if (!$pool_id) {
    header('Location: pool.php');
    exit;
}

// Get pool information and verify ownership
$pool_sql = "SELECT qp.*, u.username as creator_name 
             FROM question_pools qp 
             LEFT JOIN users u ON qp.created_by = u.user_id 
             WHERE qp.pool_id = $pool_id";
$pool_result = mysqli_query($conn, $pool_sql);
$pool = mysqli_fetch_assoc($pool_result);

if (!$pool) {
    $error = "Question pool not found!";
} elseif ($_SESSION['user_type'] != 'admin' && $pool['created_by'] != $_SESSION['user_id']) {
    $error = "You don't have permission to manage questions in this pool!";
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && empty($error)) {
    if (isset($_POST['add_question'])) {
        // Add new question
        $question_text = mysqli_real_escape_string($conn, $_POST['question_text']);
        $option_a = mysqli_real_escape_string($conn, $_POST['option_a']);
        $option_b = mysqli_real_escape_string($conn, $_POST['option_b']);
        $option_c = mysqli_real_escape_string($conn, $_POST['option_c'] ?? '');
        $option_d = mysqli_real_escape_string($conn, $_POST['option_d'] ?? '');
        $correct_answer = mysqli_real_escape_string($conn, $_POST['correct_answer']);
        $marks = intval($_POST['marks']);
        $difficulty = mysqli_real_escape_string($conn, $_POST['difficulty']);
        $explanation = mysqli_real_escape_string($conn, $_POST['explanation'] ?? '');
        
        $insert_sql = "INSERT INTO questions (pool_id, question_text, option_a, option_b, option_c, option_d, 
                      correct_answer, marks, difficulty, explanation) 
                      VALUES ($pool_id, '$question_text', '$option_a', '$option_b', '$option_c', '$option_d', 
                      '$correct_answer', $marks, '$difficulty', '$explanation')";
        
        if (mysqli_query($conn, $insert_sql)) {
            $new_question_id = mysqli_insert_id($conn);
            $success = "Question added successfully! Question ID: $new_question_id";
            logSystemActivity('question_added', "Added question to pool: {$pool['pool_name']}", $_SESSION['user_id'], 'info', $new_question_id, 'questions');
        } else {
            $error = "Error adding question: " . mysqli_error($conn);
        }
    } elseif (isset($_POST['update_question'])) {
        // Update existing question
        $question_id = intval($_POST['question_id']);
        $question_text = mysqli_real_escape_string($conn, $_POST['question_text']);
        $option_a = mysqli_real_escape_string($conn, $_POST['option_a']);
        $option_b = mysqli_real_escape_string($conn, $_POST['option_b']);
        $option_c = mysqli_real_escape_string($conn, $_POST['option_c'] ?? '');
        $option_d = mysqli_real_escape_string($conn, $_POST['option_d'] ?? '');
        $correct_answer = mysqli_real_escape_string($conn, $_POST['correct_answer']);
        $marks = intval($_POST['marks']);
        $difficulty = mysqli_real_escape_string($conn, $_POST['difficulty']);
        $explanation = mysqli_real_escape_string($conn, $_POST['explanation'] ?? '');
        
        $update_sql = "UPDATE questions SET 
                      question_text = '$question_text',
                      option_a = '$option_a',
                      option_b = '$option_b',
                      option_c = '$option_c',
                      option_d = '$option_d',
                      correct_answer = '$correct_answer',
                      marks = $marks,
                      difficulty = '$difficulty',
                      explanation = '$explanation'
                      WHERE question_id = $question_id AND pool_id = $pool_id";
        
        if (mysqli_query($conn, $update_sql)) {
            $success = "Question updated successfully!";
            logSystemActivity('question_updated', "Updated question in pool: {$pool['pool_name']}", $_SESSION['user_id'], 'info', $question_id, 'questions');
        } else {
            $error = "Error updating question: " . mysqli_error($conn);
        }
    } elseif (isset($_POST['delete_question'])) {
        // Delete question
        $question_id = intval($_POST['question_id']);
        
        $delete_sql = "DELETE FROM questions WHERE question_id = $question_id AND pool_id = $pool_id";
        
        if (mysqli_query($conn, $delete_sql)) {
            $success = "Question deleted successfully!";
            logSystemActivity('question_deleted', "Deleted question from pool: {$pool['pool_name']}", $_SESSION['user_id'], 'warning', $question_id, 'questions');
        } else {
            $error = "Error deleting question: " . mysqli_error($conn);
        }
    } elseif (isset($_POST['bulk_delete'])) {
        // Bulk delete questions
        $selected_questions = $_POST['selected_questions'] ?? [];
        
        if (empty($selected_questions)) {
            $error = "No questions selected for deletion!";
        } else {
            $question_ids = implode(',', array_map('intval', $selected_questions));
            $delete_sql = "DELETE FROM questions WHERE question_id IN ($question_ids) AND pool_id = $pool_id";
            
            if (mysqli_query($conn, $delete_sql)) {
                $deleted_count = mysqli_affected_rows($conn);
                $success = "Successfully deleted $deleted_count questions!";
                logSystemActivity('questions_bulk_deleted', "Bulk deleted $deleted_count questions from pool: {$pool['pool_name']}", $_SESSION['user_id'], 'warning', $pool_id, 'question_pools');
            } else {
                $error = "Error deleting questions: " . mysqli_error($conn);
            }
        }
    } elseif (isset($_POST['import_questions'])) {
        // Import questions from CSV
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == UPLOAD_ERR_OK) {
            $tmp_name = $_FILES['csv_file']['tmp_name'];
            $handle = fopen($tmp_name, 'r');
            
            // Skip header row if exists
            $first_row = fgetcsv($handle);
            $has_header = (strtolower($first_row[0]) == 'question' || strtolower($first_row[0]) == 'question_text');
            
            if (!$has_header) {
                rewind($handle);
            }
            
            $imported = 0;
            $errors = 0;
            
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (count($data) >= 7) {
                    $question_text = mysqli_real_escape_string($conn, $data[0]);
                    $option_a = mysqli_real_escape_string($conn, $data[1]);
                    $option_b = mysqli_real_escape_string($conn, $data[2]);
                    $option_c = mysqli_real_escape_string($conn, $data[3] ?? '');
                    $option_d = mysqli_real_escape_string($conn, $data[4] ?? '');
                    $correct_answer = mysqli_real_escape_string($conn, strtolower($data[5]));
                    $marks = intval($data[6]);
                    $difficulty = isset($data[7]) ? mysqli_real_escape_string($conn, $data[7]) : 'medium';
                    $explanation = isset($data[8]) ? mysqli_real_escape_string($conn, $data[8]) : '';
                    
                    // Validate correct answer
                    if (!in_array($correct_answer, ['a', 'b', 'c', 'd'])) {
                        $errors++;
                        continue;
                    }
                    
                    $insert_sql = "INSERT INTO questions (pool_id, question_text, option_a, option_b, option_c, option_d, 
                                  correct_answer, marks, difficulty, explanation) 
                                  VALUES ($pool_id, '$question_text', '$option_a', '$option_b', '$option_c', '$option_d', 
                                  '$correct_answer', $marks, '$difficulty', '$explanation')";
                    
                    if (mysqli_query($conn, $insert_sql)) {
                        $imported++;
                    } else {
                        $errors++;
                    }
                }
            }
            
            fclose($handle);
            
            if ($imported > 0) {
                $success = "Successfully imported $imported questions. Failed: $errors";
                logSystemActivity('questions_imported', "Imported $imported questions to pool: {$pool['pool_name']}", $_SESSION['user_id'], 'info', $pool_id, 'question_pools');
            } else {
                $error = "Failed to import questions. Please check CSV format.";
            }
        } else {
            $error = "Please select a valid CSV file!";
        }
    }
}

// Get question count for this pool
$count_sql = "SELECT COUNT(*) as total FROM questions WHERE pool_id = $pool_id";
$count_result = mysqli_query($conn, $count_sql);
$question_count = mysqli_fetch_assoc($count_result)['total'];

// Get all questions for this pool
$questions_sql = "SELECT * FROM questions WHERE pool_id = $pool_id ORDER BY question_id";
$questions = mysqli_query($conn, $questions_sql);

// Get difficulty distribution
$difficulty_sql = "SELECT difficulty, COUNT(*) as count FROM questions WHERE pool_id = $pool_id GROUP BY difficulty";
$difficulty_result = mysqli_query($conn, $difficulty_sql);
$difficulty_stats = [];
while ($row = mysqli_fetch_assoc($difficulty_result)) {
    $difficulty_stats[$row['difficulty']] = $row['count'];
}

// If editing a specific question, get its details
$edit_question = null;
if ($question_id > 0) {
    $edit_sql = "SELECT * FROM questions WHERE question_id = $question_id AND pool_id = $pool_id";
    $edit_result = mysqli_query($conn, $edit_sql);
    $edit_question = mysqli_fetch_assoc($edit_result);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Questions - <?php echo htmlspecialchars($pool['pool_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        .question-card {
            border-left: 4px solid #4e73df;
            margin-bottom: 15px;
        }
        .correct-option {
            background-color: #d4edda;
            border-left: 4px solid #28a745 !important;
        }
        .difficulty-easy { color: #28a745; }
        .difficulty-medium { color: #ffc107; }
        .difficulty-hard { color: #dc3545; }
        .table-hover tbody tr:hover {
            background-color: rgba(78, 115, 223, 0.05);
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
        
        <?php if (empty($error)): ?>
        <div class="row">
            <div class="col-md-12">
                <!-- Page Header -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <div>
                        <h1 class="h3 mb-0 text-gray-800">
                            <i class="bi bi-question-circle me-2"></i>
                            Manage Questions
                        </h1>
                        <p class="text-muted">
                            Pool: <strong><?php echo htmlspecialchars($pool['pool_name']); ?></strong> | 
                            Subject: <strong><?php echo htmlspecialchars($pool['subject']); ?></strong> | 
                            Questions: <span class="badge bg-primary"><?php echo $question_count; ?></span>
                        </p>
                    </div>
                    <div class="btn-group">
                        <a href="pool.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i> Back to Pools
                        </a>
                        <button id="addQuestionBtn" type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                            <i class="bi bi-plus-circle me-1"></i> Add Question
                        </button>
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importModal">
                            <i class="bi bi-upload me-1"></i> Import CSV
                        </button>
                    </div>
                </div>
                
                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                            Total Questions</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $question_count; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-question-circle fa-2x text-gray-300"></i>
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
                                            Easy Questions</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $difficulty_stats['easy'] ?? 0; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-check-circle fa-2x text-gray-300"></i>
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
                                            Medium Questions</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $difficulty_stats['medium'] ?? 0; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-exclamation-circle fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card border-left-danger shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                            Hard Questions</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $difficulty_stats['hard'] ?? 0; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="bi bi-x-circle fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Questions Table -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-primary">Questions List</h6>
                        <div class="btn-group">
                            <button class="btn btn-sm btn-outline-primary" onclick="selectAllQuestions()">
                                <i class="bi bi-check-all"></i> Select All
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#bulkDeleteModal">
                                <i class="bi bi-trash"></i> Bulk Delete
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if ($question_count > 0): ?>
                            <form id="bulkForm" method="POST">
                                <div class="table-responsive">
                                    <table class="table table-hover" id="questionsTable">
                                        <thead>
                                            <tr>
                                                <th width="50">
                                                    <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)">
                                                </th>
                                                <th width="60">#</th>
                                                <th>Question</th>
                                                <th>Options</th>
                                                <th>Answer</th>
                                                <th>Marks</th>
                                                <th>Difficulty</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $counter = 1; ?>
                                            <?php while($question = mysqli_fetch_assoc($questions)): 
                                                $difficulty_class = "difficulty-" . $question['difficulty'];
                                            ?>
                                            <tr>
                                                <td>
                                                    <input type="checkbox" name="selected_questions[]" 
                                                           value="<?php echo $question['question_id']; ?>"
                                                           class="question-checkbox">
                                                </td>
                                                <td><?php echo $counter; ?></td>
                                                <td>
                                                    <div class="fw-bold"><?php echo substr(htmlspecialchars($question['question_text']), 0, 100); ?>...</div>
                                                    <?php if (!empty($question['explanation'])): ?>
                                                        <small class="text-muted"><i class="bi bi-info-circle"></i> Has explanation</small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <small>
                                                        <div>A. <?php echo substr(htmlspecialchars($question['option_a']), 0, 30); ?></div>
                                                        <div>B. <?php echo substr(htmlspecialchars($question['option_b']), 0, 30); ?></div>
                                                        <?php if (!empty($question['option_c'])): ?>
                                                            <div>C. <?php echo substr(htmlspecialchars($question['option_c']), 0, 30); ?></div>
                                                        <?php endif; ?>
                                                        <?php if (!empty($question['option_d'])): ?>
                                                            <div>D. <?php echo substr(htmlspecialchars($question['option_d']), 0, 30); ?></div>
                                                        <?php endif; ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-success"><?php echo strtoupper($question['correct_answer']); ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge bg-secondary"><?php echo $question['marks']; ?></span>
                                                </td>
                                                <td>
                                                    <span class="<?php echo $difficulty_class; ?>">
                                                        <i class="bi bi-circle-fill"></i> <?php echo ucfirst($question['difficulty']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <button type="button" class="btn btn-outline-info" 
                                                                onclick="viewQuestion(<?php echo $question['question_id']; ?>)">
                                                            <i class="bi bi-eye"></i>
                                                        </button>
                                                        <a href="?pool_id=<?php echo $pool_id; ?>&question_id=<?php echo $question['question_id']; ?>" 
                                                           class="btn btn-outline-warning">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                        <form method="POST" style="display: inline;" 
                                                              onsubmit="return confirm('Are you sure you want to delete this question?')">
                                                            <input type="hidden" name="question_id" value="<?php echo $question['question_id']; ?>">
                                                            <button type="submit" name="delete_question" class="btn btn-outline-danger">
                                                                <i class="bi bi-trash"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php $counter++; ?>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </form>
                        <?php else: ?>
                            <div class="text-center py-5">
                                <i class="bi bi-question-circle display-1 text-muted"></i>
                                <h5 class="mt-3 text-muted">No questions yet</h5>
                                <p class="text-muted">Add your first question to get started.</p>
                                <button class="btn btn-primary mt-2" data-bs-toggle="modal" data-bs-target="#addQuestionModal">
                                    <i class="bi bi-plus-circle me-1"></i> Add First Question
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Add/Edit Question Modal -->
    <div class="modal fade" id="addQuestionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="question_id" value="<?php echo $edit_question ? $edit_question['question_id'] : ''; ?>">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-plus-circle me-2"></i>
                            <?php echo $edit_question ? 'Edit Question' : 'Add New Question'; ?>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Question Text *</label>
                            <textarea class="form-control" name="question_text" rows="3" required 
                                      placeholder="Enter your question here..."><?php echo $edit_question ? htmlspecialchars($edit_question['question_text']) : ''; ?></textarea>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Option A *</label>
                                <input type="text" class="form-control" name="option_a" required 
                                       value="<?php echo $edit_question ? htmlspecialchars($edit_question['option_a']) : ''; ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Option B *</label>
                                <input type="text" class="form-control" name="option_b" required 
                                       value="<?php echo $edit_question ? htmlspecialchars($edit_question['option_b']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Option C (Optional)</label>
                                <input type="text" class="form-control" name="option_c" 
                                       value="<?php echo $edit_question ? htmlspecialchars($edit_question['option_c']) : ''; ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Option D (Optional)</label>
                                <input type="text" class="form-control" name="option_d" 
                                       value="<?php echo $edit_question ? htmlspecialchars($edit_question['option_d']) : ''; ?>">
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Correct Answer *</label>
                                <select class="form-select" name="correct_answer" required>
                                    <option value="a" <?php echo ($edit_question && $edit_question['correct_answer'] == 'a') ? 'selected' : ''; ?>>A</option>
                                    <option value="b" <?php echo ($edit_question && $edit_question['correct_answer'] == 'b') ? 'selected' : ''; ?>>B</option>
                                    <option value="c" <?php echo ($edit_question && $edit_question['correct_answer'] == 'c') ? 'selected' : ''; ?>>C</option>
                                    <option value="d" <?php echo ($edit_question && $edit_question['correct_answer'] == 'd') ? 'selected' : ''; ?>>D</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Marks *</label>
                                <input type="number" class="form-control" name="marks" required 
                                       min="1" max="10" value="<?php echo $edit_question ? $edit_question['marks'] : 1; ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Difficulty *</label>
                                <select class="form-select" name="difficulty" required>
                                    <option value="easy" <?php echo ($edit_question && $edit_question['difficulty'] == 'easy') ? 'selected' : ''; ?>>Easy</option>
                                    <option value="medium" <?php echo ($edit_question && $edit_question['difficulty'] == 'medium') ? 'selected' : ''; ?>>Medium</option>
                                    <option value="hard" <?php echo ($edit_question && $edit_question['difficulty'] == 'hard') ? 'selected' : ''; ?>>Hard</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Explanation (Optional)</label>
                            <textarea class="form-control" name="explanation" rows="2" 
                                      placeholder="Explain why this is the correct answer..."><?php echo $edit_question ? htmlspecialchars($edit_question['explanation']) : ''; ?></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="<?php echo $edit_question ? 'update_question' : 'add_question'; ?>" 
                                class="btn btn-primary">
                            <?php echo $edit_question ? 'Update Question' : 'Add Question'; ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Import CSV Modal -->
    <div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="bi bi-upload me-2"></i>Import Questions from CSV
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i>
                            <strong>CSV Format:</strong> question_text,option_a,option_b,option_c,option_d,correct_answer,marks,difficulty,explanation
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Select CSV File *</label>
                            <input type="file" class="form-control" name="csv_file" accept=".csv" required>
                            <small class="text-muted">File must be in CSV format with UTF-8 encoding</small>
                        </div>
                        
                        <div class="mb-3">
                            <a href="download_csv_template.php" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-download"></i> Download CSV Template
                            </a>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="import_questions" class="btn btn-primary">Import Questions</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Bulk Delete Modal -->
    <div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" id="bulkDeleteForm">
                    <div class="modal-header">
                        <h5 class="modal-title text-danger">
                            <i class="bi bi-trash me-2"></i>Bulk Delete Questions
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i>
                            This will permanently delete selected questions!
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-check-label">
                                <input type="checkbox" class="form-check-input" name="confirm_bulk_delete" required>
                                I confirm I want to delete selected questions
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="bulk_delete" class="btn btn-danger">Delete Selected</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- View Question Modal (will be populated via JavaScript) -->
    <div class="modal fade" id="viewQuestionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Question Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="questionDetailsContent">
                    <!-- Content will be loaded via JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // If editing a question, show the modal automatically
        <?php if ($edit_question): ?>
        document.addEventListener('DOMContentLoaded', function() {
            var editModal = new bootstrap.Modal(document.getElementById('addQuestionModal'));
            editModal.show();
        });
        <?php endif; ?>
        
        // Select all checkboxes
        function toggleSelectAll(source) {
            const checkboxes = document.querySelectorAll('.question-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = source.checked;
            });
        }
        
        function selectAllQuestions() {
            document.getElementById('selectAll').click();
        }
        
        // View question details
        function viewQuestion(questionId) {
            fetch(`get_question_details.php?id=${questionId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('questionDetailsContent').innerHTML = html;
                    const modal = new bootstrap.Modal(document.getElementById('viewQuestionModal'));
                    modal.show();
                })
                .catch(error => {
                    document.getElementById('questionDetailsContent').innerHTML = `
                        <div class="alert alert-danger">
                            Error loading question details. Please try again.
                        </div>
                    `;
                    const modal = new bootstrap.Modal(document.getElementById('viewQuestionModal'));
                    modal.show();
                });
        }
        
        // Search functionality
        function searchQuestions() {
            const input = document.getElementById('questionSearch');
            const filter = input.value.toLowerCase();
            const table = document.getElementById('questionsTable');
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
        
                // Add search input dynamically
        document.addEventListener('DOMContentLoaded', function() {
            const tableHeader = document.querySelector('#questionsTable thead');
            if (tableHeader) {
                const searchRow = document.createElement('tr');
                searchRow.innerHTML = `
                    <td colspan="8">
                        <div class="input-group mb-3">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" 
                                   placeholder="Search questions..." 
                                   id="questionSearch" onkeyup="searchQuestions()">
                        </div>
                    </td>
                `;
                tableHeader.querySelector('tr').after(searchRow);
            }

            // Reset Add Question modal when 'Add Question' is clicked
            const addBtn = document.getElementById('addQuestionBtn');
            const modalEl = document.getElementById('addQuestionModal');

            function resetModalToAdd() {
                if (!modalEl) return;
                const form = modalEl.querySelector('form');
                if (!form) return;

                const setVal = (sel, val) => {
                    const el = form.querySelector(sel);
                    if (!el) return;
                    if (el.tagName === 'SELECT') {
                        el.value = val;
                    } else {
                        el.value = val;
                    }
                };

                setVal('input[name="question_id"]', '');
                setVal('textarea[name="question_text"]', '');
                setVal('input[name="option_a"]', '');
                setVal('input[name="option_b"]', '');
                setVal('input[name="option_c"]', '');
                setVal('input[name="option_d"]', '');
                setVal('select[name="correct_answer"]', 'a');
                setVal('input[name="marks"]', '1');
                setVal('select[name="difficulty"]', 'medium');
                setVal('textarea[name="explanation"]', '');

                const title = modalEl.querySelector('.modal-title');
                if (title) title.innerHTML = '<i class="bi bi-plus-circle me-2"></i> Add New Question';
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.name = 'add_question';
                    submitBtn.textContent = 'Add Question';
                }
            }

            if (addBtn) {
                addBtn.addEventListener('click', function() {
                    // If modal already visible, hide then reset and re-show to ensure add-mode
                    if (modalEl && modalEl.classList.contains('show')) {
                        const instance = bootstrap.Modal.getInstance(modalEl);
                        const onHidden = function() {
                            modalEl.removeEventListener('hidden.bs.modal', onHidden);
                            resetModalToAdd();
                            // show modal after reset
                            const inst = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                            inst.show();
                        };
                        modalEl.addEventListener('hidden.bs.modal', onHidden);
                        if (instance) instance.hide(); else {
                            // fallback
                            resetModalToAdd();
                        }
                    } else {
                        // ensure fields are reset for add mode (modal will be shown by data-bs-toggle)
                        resetModalToAdd();
                    }
                });
            }

            // Initialize tooltips
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        });
        
        // Export to CSV
        function exportQuestions() {
            const table = document.getElementById('questionsTable');
            const rows = table.querySelectorAll('tbody tr');
            let csv = ['Question Text,Option A,Option B,Option C,Option D,Correct Answer,Marks,Difficulty,Explanation'];
            
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    const cells = row.querySelectorAll('td');
                    if (cells.length >= 8) {
                        // Extract data (this is simplified - in real implementation you'd need proper data extraction)
                        const questionText = cells[2].querySelector('.fw-bold')?.textContent || '';
                        const options = cells[3].querySelectorAll('div');
                        const answer = cells[4].textContent.trim();
                        const marks = cells[5].textContent.trim();
                        const difficulty = cells[6].textContent.trim().toLowerCase();
                        
                        const csvRow = [
                            `"${questionText.replace(/"/g, '""')}"`,
                            `"${options[0]?.textContent.replace('A. ', '').replace(/"/g, '""') || ''}"`,
                            `"${options[1]?.textContent.replace('B. ', '').replace(/"/g, '""') || ''}"`,
                            `"${options[2]?.textContent.replace('C. ', '').replace(/"/g, '""') || ''}"`,
                            `"${options[3]?.textContent.replace('D. ', '').replace(/"/g, '""') || ''}"`,
                            answer.toLowerCase(),
                            marks,
                            difficulty,
                            ''
                        ].join(',');
                        
                        csv.push(csvRow);
                    }
                }
            });
            
            const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `questions_pool_${<?php echo $pool_id; ?>}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
        
        // Quick add shortcut
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'n') {
                e.preventDefault();
                const addModal = new bootstrap.Modal(document.getElementById('addQuestionModal'));
                addModal.show();
            }
        });
    </script>
</body>
</html>