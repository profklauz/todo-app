<?php
require_once '../includes/functions.php';

// Ensure only admins can access this page
if (!isAdmin()) {
    setFlash('danger', 'Access denied. Admins only.');
    redirect('../login.php');}

// Handle task deletion
if (isset($_POST['delete_task'])) {
    $task_id = (int)$_POST['task_id'];
    
    $sql = "DELETE FROM tasks WHERE id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $task_id);
        if ($stmt->execute()) {
            // Also delete from user_tasks
            $sql = "DELETE FROM user_tasks WHERE task_id = ?";
            if ($stmt2 = $conn->prepare($sql)) {
                $stmt2->bind_param("i", $task_id);
                $stmt2->execute();
                $stmt2->close();
            }
            setFlash('success', 'Task deleted successfully.');
        } else {
            setFlash('danger', 'Error deleting task.');
        }
        $stmt->close();
    }
    header("Location: tasks.php");
    exit();
}

// Get all tasks with creator and assignee information
$tasks = [];
$sql = "SELECT t.*, u1.username as created_by_name, 
        GROUP_CONCAT(u2.username SEPARATOR ', ') as assigned_to_names
        FROM tasks t 
        JOIN users u1 ON t.created_by = u1.id 
        LEFT JOIN user_tasks ut ON t.id = ut.task_id 
        LEFT JOIN users u2 ON ut.user_id = u2.id 
        GROUP BY t.id 
        ORDER BY t.due_date ASC";

$result = $conn->query($sql);
if ($result) {
    $tasks = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Tasks - Todo App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Manage Tasks</h2>
            <a href="add_task.php" class="btn btn-primary">
                <i class="bi bi-plus-lg"></i> Add New Task
            </a>
        </div>

        <?php displayFlash(); ?>

        <div class="card">
            <div class="card-body">
                <?php if (empty($tasks)): ?>
                    <div class="alert alert-info mb-0">No tasks found.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                    <th>Due Date</th>
                                    <th>Created By</th>
                                    <th>Assigned To</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tasks as $task): 
                                    $due_date = new DateTime($task['due_date']);
                                    $now = new DateTime();
                                    $is_overdue = $due_date < $now && $task['status'] !== 'completed';
                                ?>
                                    <tr class="<?php echo $is_overdue ? 'table-danger' : ''; ?>">
                                        <td><?php echo htmlspecialchars($task['title']); ?></td>
                                        <td><?php echo nl2br(htmlspecialchars(substr($task['description'], 0, 50) . (strlen($task['description']) > 50 ? '...' : ''))); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $task['status'] === 'completed' ? 'success' : 
                                                    ($task['status'] === 'in_progress' ? 'primary' : 'warning');
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                                            </span>
                                        </td>
                                        <td class="<?php echo $is_overdue ? 'text-danger' : ''; ?>">
                                            <?php echo $due_date->format('M j, Y H:i'); ?>
                                            <?php if ($is_overdue): ?>
                                                <span class="badge bg-danger">Overdue</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($task['created_by_name']); ?></td>
                                        <td><?php echo $task['assigned_to_names'] ? htmlspecialchars($task['assigned_to_names']) : 'Unassigned'; ?></td>
                                        <td>
                                            <a href="edit_task.php?id=<?php echo $task['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this task? This action cannot be undone.');">
                                                <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                                <button type="submit" name="delete_task" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
