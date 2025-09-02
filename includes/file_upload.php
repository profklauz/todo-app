<?php
/**
 * File Upload Handler for Task Attachments
 * 
 * This file contains functions to handle file uploads for task attachments.
 */

// Maximum file size (5MB)
define('MAX_FILE_SIZE', 5 * 1024 * 1024);

// Allowed file types
$allowed_types = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'application/pdf' => 'pdf',
    'application/msword' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.ms-excel' => 'xls',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'text/plain' => 'txt',
    'text/csv' => 'csv',
    'application/zip' => 'zip',
    'application/x-rar-compressed' => 'rar'
];

/**
 * Handle file upload for a task
 * 
 * @param array $file The $_FILES array element
 * @param int $task_id The ID of the task
 * @param int $user_id The ID of the user uploading the file
 * @return array Result array with status and message/data
 */
function handleFileUpload($file, $task_id, $user_id) {
    global $conn, $allowed_types;
    
    // Check for errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [
            'status' => 'error',
            'message' => getUploadErrorMessage($file['error'])
        ];
    }
    
    // Validate file size
    if ($file['size'] > MAX_FILE_SIZE) {
        return [
            'status' => 'error',
            'message' => 'File is too large. Maximum size is ' . (MAX_FILE_SIZE / (1024 * 1024)) . 'MB.'
        ];
    }
    
    // Validate file type
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!array_key_exists($mime_type, $allowed_types)) {
        return [
            'status' => 'error',
            'message' => 'File type not allowed.'
        ];
    }
    
    // Generate a unique filename
    $extension = $allowed_types[$mime_type];
    $stored_filename = uniqid('', true) . '.' . $extension;
    $upload_dir = __DIR__ . '/../uploads/';
    $upload_path = $upload_dir . $stored_filename;
    
    // Create uploads directory if it doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    // Move the uploaded file
    if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
        return [
            'status' => 'error',
            'message' => 'Failed to save the uploaded file.'
        ];
    }
    
    // Save file info to database
    $sql = "INSERT INTO task_attachments 
            (task_id, user_id, original_filename, stored_filename, file_type, file_size) 
            VALUES (?, ?, ?, ?, ?, ?)";
    
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param(
            "iisssi",
            $task_id,
            $user_id,
            $file['name'],
            $stored_filename,
            $mime_type,
            $file['size']
        );
        
        if ($stmt->execute()) {
            $attachment_id = $conn->insert_id;
            $stmt->close();
            
            return [
                'status' => 'success',
                'message' => 'File uploaded successfully.',
                'attachment_id' => $attachment_id,
                'original_filename' => $file['name'],
                'stored_filename' => $stored_filename,
                'file_size' => formatFileSize($file['size']),
                'file_type' => $mime_type,
                'download_url' => 'download.php?id=' . $attachment_id
            ];
        } else {
            // Delete the uploaded file if database insert fails
            @unlink($upload_path);
            return [
                'status' => 'error',
                'message' => 'Failed to save file information to database.'
            ];
        }
    } else {
        // Delete the uploaded file if database preparation fails
        @unlink($upload_path);
        return [
            'status' => 'error',
            'message' => 'Database error.'
        ];
    }
}

/**
 * Get upload error message from error code
 * 
 * @param int $error_code The error code from $_FILES['error']
 * @return string Error message
 */
function getUploadErrorMessage($error_code) {
    switch ($error_code) {
        case UPLOAD_ERR_INI_SIZE:
            return 'The uploaded file exceeds the upload_max_filesize directive in php.ini';
        case UPLOAD_ERR_FORM_SIZE:
            return 'The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form';
        case UPLOAD_ERR_PARTIAL:
            return 'The uploaded file was only partially uploaded';
        case UPLOAD_ERR_NO_FILE:
            return 'No file was uploaded';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Missing a temporary folder';
        case UPLOAD_ERR_CANT_WRITE:
            return 'Failed to write file to disk';
        case UPLOAD_ERR_EXTENSION:
            return 'A PHP extension stopped the file upload';
        default:
            return 'Unknown upload error';
    }
}

/**
 * Format file size in a human-readable format
 * 
 * @param int $bytes File size in bytes
 * @param int $precision Number of decimal places
 * @return string Formatted file size
 */
function formatFileSize($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    
    return round($bytes, $precision) . ' ' . $units[$pow];
}

/**
 * Get all attachments for a task
 * 
 * @param int $task_id The ID of the task
 * @return array Array of attachments
 */
function getTaskAttachments($task_id) {
    global $conn;
    
    $sql = "SELECT a.*, u.username 
            FROM task_attachments a 
            JOIN users u ON a.user_id = u.id 
            WHERE a.task_id = ? 
            ORDER BY a.created_at DESC";
    
    $attachments = [];
    
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $task_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $row['file_size_formatted'] = formatFileSize($row['file_size']);
            $row['file_icon'] = getFileIcon($row['file_type']);
            $row['created_at_formatted'] = date('M j, Y g:i A', strtotime($row['created_at']));
            $row['download_url'] = 'download.php?id=' . $row['id'];
            $attachments[] = $row;
        }
        
        $stmt->close();
    }
    
    return $attachments;
}

/**
 * Delete an attachment
 * 
 * @param int $attachment_id The ID of the attachment
 * @param int $user_id The ID of the user performing the action
 * @return array Result array with status and message
 */
function deleteAttachment($attachment_id, $user_id) {
    global $conn;
    
    // First, get the attachment info
    $sql = "SELECT * FROM task_attachments WHERE id = ?";
    
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $attachment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $stmt->close();
            return [
                'status' => 'error',
                'message' => 'Attachment not found.'
            ];
        }
        
        $attachment = $result->fetch_assoc();
        $stmt->close();
        
        // Check if the user has permission to delete this attachment
        // (user must be the uploader or an admin)
        $is_admin = isAdmin();
        if (!$is_admin && $attachment['user_id'] != $user_id) {
            return [
                'status' => 'error',
                'message' => 'You do not have permission to delete this attachment.'
            ];
        }
        
        // Delete the file
        $file_path = __DIR__ . '/../uploads/' . $attachment['stored_filename'];
        if (file_exists($file_path)) {
            @unlink($file_path);
        }
        
        // Delete the database record
        $sql = "DELETE FROM task_attachments WHERE id = ?";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("i", $attachment_id);
            $stmt->execute();
            $stmt->close();
            
            return [
                'status' => 'success',
                'message' => 'Attachment deleted successfully.'
            ];
        } else {
            return [
                'status' => 'error',
                'message' => 'Database error.'
            ];
        }
    } else {
        return [
            'status' => 'error',
            'message' => 'Database error.'
        ];
    }
}

/**
 * Get a Font Awesome icon for a file type
 * 
 * @param string $mime_type The MIME type of the file
 * @return string Font Awesome icon class
 */
function getFileIcon($mime_type) {
    $icon_map = [
        // Images
        'image/' => 'fa-file-image',
        // Documents
        'application/pdf' => 'fa-file-pdf',
        'application/msword' => 'fa-file-word',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'fa-file-word',
        'application/vnd.ms-excel' => 'fa-file-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'fa-file-excel',
        'application/vnd.ms-powerpoint' => 'fa-file-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'fa-file-powerpoint',
        // Archives
        'application/zip' => 'fa-file-archive',
        'application/x-rar-compressed' => 'fa-file-archive',
        'application/x-7z-compressed' => 'fa-file-archive',
        // Text
        'text/plain' => 'fa-file-alt',
        'text/csv' => 'fa-file-csv',
        'text/html' => 'fa-file-code',
        // Audio/Video
        'audio/' => 'fa-file-audio',
        'video/' => 'fa-file-video',
    ];
    
    // Check for exact matches first
    if (isset($icon_map[$mime_type])) {
        return $icon_map[$mime_type];
    }
    
    // Check for partial matches (e.g., image/*)
    foreach ($icon_map as $key => $icon) {
        if (substr($key, -1) === '/' && strpos($mime_type, substr($key, 0, -1)) === 0) {
            return $icon;
        }
    }
    
    // Default icon
    return 'fa-file';
}
