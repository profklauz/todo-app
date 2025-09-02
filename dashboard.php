<?php
require_once 'includes/functions.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = $_SESSION['user_id'];
$tasks = [];
$status_filter = $_GET['status'] ?? 'all';

// Get tasks assigned to the user
$sql = "SELECT t.*, u.username as created_by_name 
        FROM tasks t 
        JOIN user_tasks ut ON t.id = ut.task_id 
        JOIN users u ON t.created_by = u.id 
        WHERE ut.user_id = ?";

if ($status_filter !== 'all') {
    $sql .= " AND t.status = ?";
    $sql .= " ORDER BY t.due_date ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("is", $user_id, $status_filter);
} else {
    $sql .= " ORDER BY t.due_date ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
}

$stmt->execute();
$result = $stmt->get_result();
$tasks = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Handle task status update
if (isset($_POST['update_status'])) {
    $task_id = (int)$_POST['task_id'];
    $new_status = sanitize($_POST['status']);
    
    $sql = "UPDATE tasks SET status = ? WHERE id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("si", $new_status, $task_id);
        if ($stmt->execute()) {
            setFlash('success', 'Task status updated successfully!');
            header("Location: dashboard.php");
            exit();
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Todo App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>My Tasks</h2>
            <div class="dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" id="statusFilter" data-bs-toggle="dropdown" aria-expanded="false">
                    Filter: <?php echo ucfirst(str_replace('_', ' ', $status_filter)); ?>
                </button>
                <ul class="dropdown-menu" aria-labelledby="statusFilter">
                    <li><a class="dropdown-item" href="?status=all">All Tasks</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="?status=pending">Pending</a></li>
                    <li><a class="dropdown-item" href="?status=in_progress">In Progress</a></li>
                    <li><a class="dropdown-item" href="?status=completed">Completed</a></li>
                </ul>
            </div>
        </div>

        <?php displayFlash(); ?>

        <div class="row">
            <?php if (empty($tasks)): ?>
                <div class="col-12">
                    <div class="alert alert-info">No tasks found.</div>
                </div>
            <?php else: ?>
                <?php foreach ($tasks as $task): 
                    $due_date = new DateTime($task['due_date']);
                    $now = new DateTime();
                    $is_overdue = $due_date < $now && $task['status'] !== 'completed';
                    $card_class = $is_overdue ? 'border-danger' : '';
                ?>
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="card h-100 <?php echo $card_class; ?>">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><?php echo htmlspecialchars($task['title']); ?></h5>
                                <span class="badge bg-<?php 
                                    echo $task['status'] === 'completed' ? 'success' : 
                                         ($task['status'] === 'in_progress' ? 'primary' : 'warning');
                                ?>">
                                    <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                                </span>
                            </div>
                            <div class="card-body">
                                <p class="card-text"><?php echo nl2br(htmlspecialchars($task['description'])); ?></p>
                                <p class="card-text">
                                    <small class="text-muted">
                                        <i class="bi bi-person"></i> Assigned by: <?php echo htmlspecialchars($task['created_by_name']); ?>
                                    </small>
                                </p>
                                <p class="card-text">
                                    <i class="bi bi-calendar"></i> 
                                    <strong>Due:</strong> 
                                    <span class="<?php echo $is_overdue ? 'text-danger' : ''; ?>">
                                        <?php echo $due_date->format('M j, Y H:i'); ?>
                                        <?php if ($is_overdue): ?>
                                            <span class="badge bg-danger">Overdue</span>
                                        <?php endif; ?>
                                    </span>
                                </p>
                            </div>
                            <div class="card-footer bg-transparent">
                                <form method="POST" class="d-flex">
                                    <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                    <select name="status" class="form-select me-2" onchange="this.form.submit()" <?php echo $task['status'] === 'completed' ? 'disabled' : ''; ?>>
                                        <option value="pending" <?php echo $task['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                        <option value="in_progress" <?php echo $task['status'] === 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                        <option value="completed" <?php echo $task['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    </select>
                                    <button type="submit" name="update_status" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-check2"></i> Update
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
