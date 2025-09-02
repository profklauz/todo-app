<?php
// This file is called by the installation script to delete itself
header('Content-Type: application/json');

// Only allow this to be called from the local server
if ($_SERVER['REMOTE_ADDR'] !== $_SERVER['SERVER_ADDR'] && $_SERVER['REMOTE_ADDR'] !== '127.0.0.1') {
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit;
}

// Files to delete
$files_to_delete = [
    __FILE__, // This file
    __DIR__ . '/install.php',
    __DIR__ . '/database.sql' // Optional: delete the SQL file after installation
];

$deleted = [];
$errors = [];

foreach ($files_to_delete as $file) {
    if (file_exists($file)) {
        if (@unlink($file)) {
            $deleted[] = $file;
        } else {
            $errors[] = "Could not delete $file";
        }
    }
}

if (empty($errors)) {
    echo json_encode(['success' => true, 'deleted' => $deleted]);
} else {
    echo json_encode(['success' => false, 'error' => implode("\n", $errors)]);
}
