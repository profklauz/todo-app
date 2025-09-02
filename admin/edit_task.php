<?php
require_once '../includes/functions.php';

// Ensure only admins can access this page
if (!isAdmin()) {
    setFlash('danger', 'Access denied. Admins only.');
    redirect('../login.php');
}

// Check if task ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    setFlash('danger', 'Invalid task ID.');
    redirect('tasks.php');
}

$task_id = (int)$_GET['id'];
$task = [];
$assigned_users = [];

// Get task details
$sql = "SELECT * FROM tasks WHERE id = ?";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $stmt->close();
        setFlash('danger', 'Task not found.');
        redirect('tasks.php');
    }
    
    $task = $result->fetch_assoc();
    $stmt->close();
}

// Get assigned users
$sql = "SELECT user_id FROM user_tasks WHERE task_id = ?";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $assigned_users = array_column($result->fetch_all(MYSQLI_ASSOC), 'user_id');
    $stmt->close();
}

// Get all users for assignment
$users = [];
$sql = "SELECT id, username FROM users WHERE id != ? ORDER BY username";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $users = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate and sanitize input
    $task['title'] = trim($_POST['title']);
    $task['description'] = trim($_POST['description']);
    $task['status'] = $_POST['status'];
    $task['due_date'] = $_POST['due_date'];
    $assigned_to = isset($_POST['assigned_to']) ? $_POST['assigned_to'] : [];
    
    // Validate title
    if (empty($task['title'])) {
        $errors[] = 'Title is required.';
    }
    
    // Validate due date
    $due_date = new DateTime($task['due_date']);
    $now = new DateTime();
    
    // Only validate future date if task is not completed
    if ($task['status'] !== 'completed' && $due_date < $now) {
        $errors[] = 'Due date must be in the future for pending or in-progress tasks.';
    }
    
    // Validate assigned users
    if (empty($assigned_to)) {
        $errors[] = 'At least one user must be assigned to the task.';
    } else {
        // Verify all user IDs are valid
        $valid_user_ids = array_column($users, 'id');
        foreach ($assigned_to as $user_id) {
            if (!in_array($user_id, $valid_user_ids)) {
                $errors[] = 'Invalid user selected.';
                break;
            }
        }
    }
    
    // If no errors, update the task
    if (empty($errors)) {
        $conn->begin_transaction();
        
        try {
            // Update the task
            $sql = "UPDATE tasks SET title = ?, description = ?, status = ?, due_date = ? WHERE id = ?";
            if ($stmt = $conn->prepare($sql)) {
                $stmt->bind_param(
                    "ssssi",
                    $task['title'],
                    $task['description'],
                    $task['status'],
                    $task['due_date'],
                    $task_id
                );
                
                if ($stmt->execute()) {
                    // Update assigned users
                    // First, remove existing assignments
                    $sql = "DELETE FROM user_tasks WHERE task_id = ?";
                    if ($stmt = $conn->prepare($sql)) {
                        $stmt->bind_param("i", $task_id);
                        $stmt->execute();
                        $stmt->close();
                    }
                    
                    // Add new assignments
                    $sql = "INSERT INTO user_tasks (user_id, task_id, assigned_by) VALUES (?, ?, ?)";
                    if ($stmt = $conn->prepare($sql)) {
                        $assigned_by = $_SESSION['user_id'];
                        foreach ($assigned_to as $user_id) {
                            $stmt->bind_param("iii", $user_id, $task_id, $assigned_by);
                            $stmt->execute();
                        }
                        $stmt->close();
                    }
                    
                    $conn->commit();
                    setFlash('success', 'Task updated successfully!');
                    redirect('tasks.php');
                } else {
                    throw new Exception('Error updating task: ' . $conn->error);
                }
            }
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = 'An error occurred while updating the task. Please try again.';
            error_log($e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Task - Todo App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h2 class="h4 mb-0">Edit Task</h2>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="edit_task.php?id=<?php echo $task_id; ?>">
                            <div class="mb-3">
                                <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="title" name="title" 
                                       value="<?php echo htmlspecialchars($task['title']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" 
                                          rows="3"><?php echo htmlspecialchars($task['description']); ?></textarea>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="due_date" class="form-label">Due Date <span class="text-danger">*</span></label>
                                    <input type="datetime-local" class="form-control" id="due_date" name="due_date" 
                                           value="<?php echo date('Y-m-d\TH:i', strtotime($task['due_date'])); ?>" required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="status" class="form-label">Status</label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="pending" <?php echo $task['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="in_progress" <?php echo $task['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                        <option value="completed" <?php echo $task['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Assign To <span class="text-danger">*</span></label>
                                <div class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                                    <?php if (empty($users)): ?>
                                        <div class="text-muted">No users available for assignment.</div>
                                    <?php else: ?>
                                        <?php foreach ($users as $user): ?>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" 
                                                       name="assigned_to[]" 
                                                       value="<?php echo $user['id']; ?>"
                                                       id="user_<?php echo $user['id']; ?>"
                                                       <?php echo in_array($user['id'], $assigned_users) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="user_<?php echo $user['id']; ?>">
                                                    <?php echo htmlspecialchars($user['username']); ?>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="d-flex justify-content-between">
                                <a href="tasks.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-left"></i> Back to Tasks
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save"></i> Update Task
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
