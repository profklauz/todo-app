<?php
require_once 'includes/functions.php';
require_once 'includes/file_upload.php';

// Check if user is logged in
if (!isLoggedIn()) {
    setFlash('danger', 'Please log in to download files.');
    redirect('login.php');
}

// Check if attachment ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    setFlash('danger', 'Invalid file request.');
    redirect('dashboard.php');
}

$attachment_id = (int)$_GET['id'];
$user_id = $_SESSION['user_id'];
$is_admin = isAdmin();

// Get attachment details
$sql = "SELECT a.*, t.id as task_id 
        FROM task_attachments a
        JOIN tasks t ON a.task_id = t.id
        WHERE a.id = ?";

$attachment = null;

if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("i", $attachment_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $attachment = $result->fetch_assoc();
    }
    
    $stmt->close();
}

// Check if attachment exists
if (!$attachment) {
    setFlash('danger', 'File not found.');
    redirect('dashboard.php');
}

// Check if user has permission to download this file
// User must be the uploader, assigned to the task, created the task, or be an admin
$has_permission = false;

if ($is_admin) {
    $has_permission = true;
} elseif ($attachment['user_id'] == $user_id) {
    // User is the uploader
    $has_permission = true;
} else {
    // Check if user is assigned to the task
    $sql = "SELECT 1 FROM user_tasks WHERE task_id = ? AND user_id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("ii", $attachment['task_id'], $user_id);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows > 0) {
            $has_permission = true;
        }
        
        $stmt->close();
    }
    
    // Check if user created the task
    if (!$has_permission) {
        $sql = "SELECT 1 FROM tasks WHERE id = ? AND created_by = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("ii", $attachment['task_id'], $user_id);
            $stmt->execute();
            $stmt->store_result();
            
            if ($stmt->num_rows > 0) {
                $has_permission = true;
            }
            
            $stmt->close();
        }
    }
}

if (!$has_permission) {
    setFlash('danger', 'You do not have permission to download this file.');
    redirect('dashboard.php');
}

// File path
$file_path = __DIR__ . '/uploads/' . $attachment['stored_filename'];

// Check if file exists
if (!file_exists($file_path)) {
    setFlash('danger', 'The requested file could not be found on the server.');
    
    // Log this issue for admin
    error_log("Missing file: " . $file_path);
    
    redirect('view_task.php?id=' . $attachment['task_id']);
}

// Set headers for file download
header('Content-Description: File Transfer');
header('Content-Type: ' . $attachment['file_type']);
header('Content-Disposition: attachment; filename="' . $attachment['original_filename'] . '"');
header('Content-Length: ' . $attachment['file_size']);
header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
header('Pragma: public');
header('Expires: 0');

// Clear output buffer
if (ob_get_level()) {
    ob_end_clean();
}

// Read the file and output it to the browser
readfile($file_path);

// Log the download for auditing
$sql = "INSERT INTO file_downloads (attachment_id, user_id, downloaded_at) VALUES (?, ?, NOW())";
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param("ii", $attachment_id, $user_id);
    $stmt->execute();
    $stmt->close();
}

exit;
