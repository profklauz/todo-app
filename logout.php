<?php
require_once 'includes/functions.php';

// Unset all session variables
$_SESSION = array();

// Destroy the session
session_destroy();

// Redirect to login page
setFlash('success', 'You have been logged out successfully.');
redirect('login.php');
?>
