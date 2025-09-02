<?php
require_once '../includes/functions.php';

// Ensure only admins can access this page
if (!isAdmin()) {
    setFlash('danger', 'Access denied. Admins only.');
    redirect('../login.php');
}

// Get counts for dashboard
$stats = [
    'total_users' => 0,
    'total_tasks' => 0,
    'pending_tasks' => 0,
    'completed_tasks' => 0,
    'overdue_tasks' => 0
];

// Get user count
$result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'user'");
$stats['total_users'] = $result->fetch_assoc()['count'];

// Get task counts
$result = $conn->query("SELECT COUNT(*) as count FROM tasks");
$stats['total_tasks'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM tasks WHERE status = 'completed'");
$stats['completed_tasks'] = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM tasks WHERE status = 'pending'");
$stats['pending_tasks'] = $result->fetch_assoc()['count'];

$now = date('Y-m-d H:i:s');
$result = $conn->query("SELECT COUNT(*) as count FROM tasks WHERE due_date < '$now' AND status != 'completed'");
$stats['overdue_tasks'] = $result->fetch_assoc()['count'];

// Get recent tasks
$recent_tasks = [];
$sql = "SELECT t.*, u1.username as created_by_name, u2.username as assigned_to_name 
        FROM tasks t 
        JOIN users u1 ON t.created_by = u1.id 
        LEFT JOIN user_tasks ut ON t.id = ut.task_id 
        LEFT JOIN users u2 ON ut.user_id = u2.id 
        ORDER BY t.created_at DESC 
        LIMIT 5";
$result = $conn->query($sql);
if ($result) {
    $recent_tasks = $result->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Todo App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container mt-4">
        <h2>Admin Dashboard</h2>
        
        <?php displayFlash(); ?>
        
        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="card text-white bg-primary">
                    <div class="card-body">
                        <h5 class="card-title">Total Users</h5>
                        <h2><?php echo $stats['total_users']; ?></h2>
                        <a href="users.php" class="text-white">View Users <i class="bi bi-arrow-right"></i></a>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card text-white bg-success">
                    <div class="card-body">
                        <h5 class="card-title">Total Tasks</h5>
                        <h2><?php echo $stats['total_tasks']; ?></h2>
                        <a href="tasks.php" class="text-white">View Tasks <i class="bi bi-arrow-right"></i></a>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card text-white bg-warning">
                    <div class="card-body">
                        <h5 class="card-title">Pending Tasks</h5>
                        <h2><?php echo $stats['pending_tasks']; ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card text-white bg-danger">
                    <div class="card-body">
                        <h5 class="card-title">Overdue Tasks</h5>
                        <h2><?php echo $stats['overdue_tasks']; ?></h2>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Recent Tasks -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Recent Tasks</h5>
                <a href="tasks.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body">
                <?php if (empty($recent_tasks)): ?>
                    <div class="alert alert-info mb-0">No tasks found.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Title</th>
                                    <th>Assigned To</th>
                                    <th>Status</th>
                                    <th>Due Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_tasks as $task): 
                                    $due_date = new DateTime($task['due_date']);
                                    $now = new DateTime();
                                    $is_overdue = $due_date < $now && $task['status'] !== 'completed';
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($task['title']); ?></td>
                                        <td><?php echo $task['assigned_to_name'] ?? 'Unassigned'; ?></td>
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
                                        <td>
                                            <a href="edit_task.php?id=<?php echo $task['id']; ?>" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil"></i>
                                            </a>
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
