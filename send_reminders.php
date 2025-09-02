<?php
require_once 'config/database.php';
require_once 'includes/functions.php';

// Set timezone
date_default_timezone_set('UTC');

// This script should be run as a cron job
// Example: * * * * * php /path/to/send_reminders.php

// Function to send email notification
function sendReminderEmail($to, $task_title, $due_date, $days_until_due) {
    $subject = "Reminder: Task Due Soon - $task_title";
    $message = "
    <html>
    <head>
        <title>Task Reminder</title>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background-color: #f8f9fa; padding: 20px; text-align: center; }
            .content { padding: 20px; }
            .footer { margin-top: 20px; font-size: 12px; color: #6c757d; text-align: center; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>Task Reminder</h2>
            </div>
            <div class='content'>
                <p>Hello,</p>
                <p>This is a reminder that you have a task due soon:</p>
                <p><strong>Task:</strong> $task_title</p>
                <p><strong>Due Date:</strong> " . date('F j, Y \a\t g:i A', strtotime($due_date)) . "</p>
                <p><strong>Time Remaining:</strong> $days_until_due</p>
                <p>Please log in to your account to view and manage your tasks.</p>
                <p>Best regards,<br>Todo App Team</p>
            </div>
            <div class='footer'>
                <p>This is an automated message. Please do not reply to this email.</p>
            </div>
        </div>
    </body>
    </html>
    ";

    // Set content-type header for sending HTML email
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= 'From: Todo App <noreply@todoapp.com>' . "\r\n";

    // Send email
    return mail($to, $subject, $message, $headers);
}

// Get tasks that are due in the next 24 hours and haven't had a reminder sent yet
$now = date('Y-m-d H:i:s');
$one_day_later = date('Y-m-d H:i:s', strtotime('+24 hours'));

$sql = "SELECT t.id, t.title, t.due_date, u.email, u.username 
        FROM tasks t
        JOIN user_tasks ut ON t.id = ut.task_id
        JOIN users u ON ut.user_id = u.id
        WHERE t.due_date BETWEEN ? AND ? 
        AND t.status != 'completed'
        AND t.reminder_sent = 0";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $now, $one_day_later);
$stmt->execute();
$result = $stmt->get_result();
$tasks = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Process each task
foreach ($tasks as $task) {
    $due_date = new DateTime($task['due_date']);
    $now = new DateTime();
    $interval = $now->diff($due_date);
    
    // Format time remaining
    $days = $interval->format('%a');
    $hours = $interval->format('%h');
    $minutes = $interval->format('%i');
    
    $time_remaining = [];
    if ($days > 0) $time_remaining[] = "$days day" . ($days > 1 ? 's' : '');
    if ($hours > 0) $time_remaining[] = "$hours hour" . ($hours > 1 ? 's' : '');
    if ($minutes > 0) $time_remaining[] = "$minutes minute" . ($minutes > 1 ? 's' : '');
    
    $time_remaining_str = implode(', ', $time_remaining);
    
    // Send email
    $email_sent = sendReminderEmail(
        $task['email'],
        $task['title'],
        $task['due_date'],
        $time_remaining_str
    );
    
    // Update task to mark reminder as sent
    if ($email_sent) {
        $sql = "UPDATE tasks SET reminder_sent = 1 WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $task['id']);
        $stmt->execute();
        $stmt->close();
        
        echo "Reminder sent for task: {$task['title']} to {$task['email']}\n";
    } else {
        echo "Failed to send reminder for task: {$task['title']} to {$task['email']}\n";
    }
}

echo "Reminder process completed at " . date('Y-m-d H:i:s') . "\n";
?>
