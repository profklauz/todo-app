<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/functions.php';
require_once 'includes/file_upload.php';

// Check if user is logged in
if (!isLoggedIn()) {
    setFlash('danger', 'Please log in to view this task.');
    redirect('login.php');
}

// Check if task ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    setFlash('danger', 'Invalid task ID.');
    redirect('dashboard.php');
}

$task_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];
$is_admin = isAdmin();

// Get task details
$sql = "SELECT t.*, u.username as creator_name 
        FROM tasks t 
        JOIN users u ON t.created_by = u.id 
        WHERE t.id = ?";

$task = null;
$assigned_users = [];

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $task = $result->fetch_assoc();
    }
    
    $stmt->close();
}

// If task not found, redirect to dashboard
if (!$task) {
    setFlash('danger', 'Task not found.');
    redirect('dashboard.php');
}

// Check if user has permission to view this task
$has_permission = false;

if ($is_admin) {
    $has_permission = true;
} elseif ($task['created_by'] == $user_id) {
    // User created the task
    $has_permission = true;
} else {
    // Check if user is assigned to the task
    $sql = "SELECT 1 FROM user_tasks WHERE task_id = ? AND user_id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ii", $task_id, $user_id);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows > 0) {
            $has_permission = true;
        }
        
        $stmt->close();
    }
}

if (!$has_permission) {
    setFlash('danger', 'You do not have permission to view this task.');
    redirect('dashboard.php');
}

// Get assigned users
$sql = "SELECT u.id, u.username, u.email 
        FROM users u 
        JOIN user_tasks ut ON u.id = ut.user_id 
        WHERE ut.task_id = ?";

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $task_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $assigned_users[] = $row;
    }
    
    $stmt->close();
}

// Get task attachments
$attachments = getTaskAttachments($task_id);

// Handle file upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['attachment'])) {
    $upload_result = handleFileUpload($_FILES['attachment'], $task_id, $user_id);
    
    if ($upload_result['status'] === 'success') {
        setFlash('success', 'File uploaded successfully!');
        // Refresh the page to show the new attachment
        redirect('view_task.php?id=' . $task_id);
    } else {
        setFlash('danger', $upload_result['message']);
    }
}

// Handle attachment deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_attachment'])) {
    $attachment_id = (int)$_POST['attachment_id'];
    $delete_result = deleteAttachment($attachment_id, $user_id);
    
    if ($delete_result['status'] === 'success') {
        setFlash('success', $delete_result['message']);
    } else {
        setFlash('danger', $delete_result['message']);
    }
    
    // Refresh the page
    redirect('view_task.php?id=' . $task_id);
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    
    // Validate status
    $valid_statuses = ['pending', 'in_progress', 'completed'];
    if (in_array($new_status, $valid_statuses)) {
        $sql = "UPDATE tasks SET status = ? WHERE id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("si", $new_status, $task_id);
            
            if ($stmt->execute()) {
                setFlash('success', 'Task status updated successfully!');
                // Update the task status in the current view
                $task['status'] = $new_status;
            } else {
                setFlash('danger', 'Failed to update task status.');
            }
            
            $stmt->close();
        }
    } else {
        setFlash('danger', 'Invalid status.');
    }
    
    // Refresh the page
    redirect('view_task.php?id=' . $task_id);
}

// Format due date
$due_date = new DateTime($task['due_date']);
$now = new DateTime();
$is_overdue = $due_date < $now && $task['status'] !== 'completed';
$due_date_formatted = $due_date->format('F j, Y \a\t g:i A');
$created_at = new DateTime($task['created_at']);
$created_at_formatted = $created_at->format('F j, Y \a\t g:i A');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Task: <?php echo htmlspecialchars($task['title']); ?> - Todo App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .task-card {
            border-left: 4px solid #0d6efd;
            margin-bottom: 2rem;
        }
        .task-status {
            font-weight: 600;
            text-transform: capitalize;
        }
        .status-pending { color: #6c757d; }
        .status-in_progress { color: #0d6efd; }
        .status-completed { color: #198754; }
        .due-date {
            font-weight: 500;
        }
        .overdue {
            color: #dc3545;
            font-weight: 600;
        }
        .file-icon {
            font-size: 1.5rem;
            margin-right: 0.5rem;
            color: #6c757d;
        }
        .file-card {
            transition: transform 0.2s;
        }
        .file-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.05);
        }
        .file-actions {
            opacity: 0;
            transition: opacity 0.2s;
        }
        .file-card:hover .file-actions {
            opacity: 1;
        }
        .assigned-user {
            display: inline-block;
            background-color: #f8f9fa;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            line-height: 40px;
            text-align: center;
            font-weight: 600;
            color: #495057;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
        }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3 mb-0">Task Details</h1>
            <div>
                <a href="dashboard.php" class="btn btn-outline-secondary me-2">
                    <i class="bi bi-arrow-left"></i> Back to Dashboard
                </a>
                <?php if ($is_admin || $task['created_by'] == $user_id): ?>
                    <a href="admin/edit_task.php?id=<?php echo $task_id; ?>" class="btn btn-primary">
                        <i class="bi bi-pencil"></i> Edit Task
                    </a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="card task-card mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h2 class="h4 mb-2"><?php echo htmlspecialchars($task['title']); ?></h2>
                        <p class="text-muted mb-3">
                            Created by <?php echo htmlspecialchars($task['creator_name']); ?> on 
                            <?php echo $created_at_formatted; ?>
                        </p>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" id="taskStatusDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            Status: <span class="task-status status-<?php echo $task['status']; ?>">
                                <?php echo str_replace('_', ' ', $task['status']); ?>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="taskStatusDropdown">
                            <li>
                                <form method="POST" action="view_task.php?id=<?php echo $task_id; ?>" class="d-inline">
                                    <input type="hidden" name="status" value="pending">
                                    <button type="submit" name="update_status" class="dropdown-item <?php echo $task['status'] === 'pending' ? 'active' : ''; ?>">
                                        <i class="bi bi-circle me-2"></i> Pending
                                    </button>
                                </form>
                            </li>
                            <li>
                                <form method="POST" action="view_task.php?id=<?php echo $task_id; ?>" class="d-inline">
                                    <input type="hidden" name="status" value="in_progress">
                                    <button type="submit" name="update_status" class="dropdown-item <?php echo $task['status'] === 'in_progress' ? 'active' : ''; ?>">
                                        <i class="bi bi-arrow-repeat me-2"></i> In Progress
                                    </button>
                                </form>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="view_task.php?id=<?php echo $task_id; ?>" class="d-inline">
                                    <input type="hidden" name="status" value="completed">
                                    <button type="submit" name="update_status" class="dropdown-item <?php echo $task['status'] === 'completed' ? 'active' : ''; ?>">
                                        <i class="bi bi-check-circle me-2"></i> Completed
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
                
                <div class="mb-4">
                    <h5 class="mb-2">Description</h5>
                    <div class="p-3 bg-light rounded">
                        <?php echo nl2br(htmlspecialchars($task['description'] ?: 'No description provided.')); ?>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <h5 class="mb-2">Due Date</h5>
                            <p class="mb-0 due-date <?php echo $is_overdue ? 'overdue' : ''; ?>">
                                <i class="bi bi-calendar-event me-2"></i>
                                <?php echo $due_date_formatted; ?>
                                <?php if ($is_overdue): ?>
                                    <span class="badge bg-danger ms-2">Overdue</span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <h5 class="mb-2">Assigned To</h5>
                            <div>
                                <?php if (!empty($assigned_users)): ?>
                                    <?php foreach ($assigned_users as $user): ?>
                                        <span class="assigned-user" title="<?php echo htmlspecialchars($user['username']); ?>">
                                            <?php echo strtoupper(substr($user['username'], 0, 2)); ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-muted">No one assigned</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Attachments Section -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Attachments</h5>
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#uploadModal">
                    <i class="bi bi-upload"></i> Upload File
                </button>
            </div>
            <div class="card-body">
                <?php if (!empty($attachments)): ?>
                    <div class="row g-3">
                        <?php foreach ($attachments as $attachment): ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="card file-card h-100">
                                    <div class="card-body">
                                        <div class="d-flex align-items-start">
                                            <div class="flex-shrink-0">
                                                <i class="bi <?php echo getFileIcon($attachment['file_type']); ?> file-icon"></i>
                                            </div>
                                            <div class="flex-grow-1 ms-2 overflow-hidden">
                                                <h6 class="card-title text-truncate mb-1" title="<?php echo htmlspecialchars($attachment['original_filename']); ?>">
                                                    <?php echo htmlspecialchars($attachment['original_filename']); ?>
                                                </h6>
                                                <p class="card-text small text-muted mb-1">
                                                    <?php echo $attachment['file_size_formatted']; ?> • 
                                                    <?php echo $attachment['created_at_formatted']; ?>
                                                </p>
                                                <p class="card-text small text-muted mb-0">
                                                    Uploaded by <?php echo htmlspecialchars($attachment['username']); ?>
                                                </p>
                                            </div>
                                            <div class="file-actions">
                                                <a href="download.php?id=<?php echo $attachment['id']; ?>" class="btn btn-sm btn-outline-primary me-1" title="Download">
                                                    <i class="bi bi-download"></i>
                                                </a>
                                                <?php if ($is_admin || $attachment['user_id'] == $user_id): ?>
                                                    <form method="POST" action="view_task.php?id=<?php echo $task_id; ?>" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this file? This action cannot be undone.');">
                                                        <input type="hidden" name="attachment_id" value="<?php echo $attachment['id']; ?>">
                                                        <button type="submit" name="delete_attachment" class="btn btn-sm btn-outline-danger" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-4">
                        <i class="bi bi-folder-x display-4 text-muted mb-3"></i>
                        <p class="text-muted mb-0">No attachments yet. Upload a file to get started.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Comments Section -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Comments</h5>
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <form>
                        <div class="mb-3">
                            <label for="comment" class="form-label">Add a comment</label>
                            <textarea class="form-control" id="comment" rows="3" placeholder="Write a comment..."></textarea>
                        </div>
                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary">Post Comment</button>
                        </div>
                    </form>
                </div>
                
                <div class="text-center py-4">
                    <i class="bi bi-chat-square-text display-4 text-muted mb-3"></i>
                    <p class="text-muted mb-0">No comments yet. Be the first to comment!</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Upload Modal -->
    <div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="view_task.php?id=<?php echo $task_id; ?>" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title" id="uploadModalLabel">Upload File</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="attachment" class="form-label">Choose file to upload</label>
                            <input class="form-control" type="file" id="attachment" name="attachment" required>
                            <div class="form-text">
                                Maximum file size: 5MB. Allowed file types: JPG, PNG, GIF, PDF, DOC, DOCX, XLS, XLSX, TXT, CSV, ZIP, RAR.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Upload</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enable tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    </script>
</body>
</html>
