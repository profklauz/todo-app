<?php
// Check if the installation is already completed
if (file_exists('config/database.php') && filesize('config/database.php') > 10) {
    die('Installation already completed. Please delete install.php for security reasons.');
}

// Handle form submission
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate input
    $db_host = trim($_POST['db_host']);
    $db_name = trim($_POST['db_name']);
    $db_user = trim($_POST['db_user']);
    $db_pass = $_POST['db_pass'];
    $admin_user = trim($_POST['admin_user']);
    $admin_email = trim($_POST['admin_email']);
    $admin_pass = $_POST['admin_pass'];
    $confirm_pass = $_POST['confirm_pass'];
    
    // Validate database connection
    try {
        $conn = new mysqli($db_host, $db_user, $db_pass);
        
        if ($conn->connect_error) {
            throw new Exception("Connection failed: " . $conn->connect_error);
        }
        
        // Create database if it doesn't exist
        if (!$conn->query("CREATE DATABASE IF NOT EXISTS `$db_name`")) {
            throw new Exception("Error creating database: " . $conn->error);
        }
        
        // Select the database
        $conn->select_db($db_name);
        
        // Read and execute SQL file
        $sql = file_get_contents('database.sql');
        if ($conn->multi_query($sql)) {
            do {
                // Store first result set
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->next_result());
        }
        
        if ($conn->error) {
            throw new Exception("Error executing SQL: " . $conn->error);
        }
        
        // Create database configuration file
        $config_content = "<?php\n";
        $config_content .= "define('DB_SERVER', '" . addslashes($db_host) . "');\n";
        $config_content .= "define('DB_USERNAME', '" . addslashes($db_user) . "');\n";
        $config_content .= "define('DB_PASSWORD', '" . addslashes($db_pass) . "');\n";
        $config_content .= "define('DB_NAME', '" . addslashes($db_name) . "');\n\n";
        $config_content .= "// Attempt to connect to MySQL database\n";
        $config_content .= "\$conn = mysqli_connect(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);\n\n";
        $config_content .= "// Check connection\n";
        $config_content .= "if(\$conn === false){\n    die(\"ERROR: Could not connect. \" . mysqli_connect_error());
}";
        
        if (!file_put_contents('config/database.php', $config_content)) {
            throw new Exception("Failed to write database configuration file. Please check directory permissions.");
        }
        
        // Update admin user
        $hashed_password = password_hash($admin_pass, PASSWORD_DEFAULT);
        $sql = "UPDATE users SET username = ?, email = ?, password = ? WHERE id = 1";
        if ($stmt = $conn->prepare($sql)) {
            $stmt->bind_param("sss", $admin_user, $admin_email, $hashed_password);
            if (!$stmt->execute()) {
                throw new Exception("Error updating admin user: " . $conn->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Error preparing statement: " . $conn->error);
        }
        
        $success = true;
        
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
    }
    
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Todo App - Installation</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .installation-container {
            max-width: 800px;
            margin: 50px auto;
            padding: 30px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        }
        .step {
            display: none;
        }
        .step.active {
            display: block;
        }
        .progress {
            height: 10px;
            margin-bottom: 30px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="installation-container">
            <h1 class="text-center mb-4">Todo App Installation</h1>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <h5 class="alert-heading">Installation Errors:</h5>
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <h4 class="alert-heading">Installation Completed Successfully!</h4>
                    <p>Your Todo App has been successfully installed. Please delete this installation file for security reasons.</p>
                    <hr>
                    <div class="mb-3">
                        <h5>Admin Login Details:</h5>
                        <p><strong>URL:</strong> <a href="login.php" target="_blank">Login Page</a></p>
                        <p><strong>Username:</strong> <?php echo htmlspecialchars($admin_user); ?></p>
                        <p><strong>Password:</strong> [The password you set during installation]</p>
                    </div>
                    <div class="d-flex justify-content-between">
                        <a href="login.php" class="btn btn-success">Go to Login Page</a>
                        <button onclick="deleteInstallFile()" class="btn btn-danger">Delete Installer</button>
                    </div>
                </div>
                
                <script>
                function deleteInstallFile() {
                    if (confirm('Are you sure you want to delete the installer? This action cannot be undone.')) {
                        fetch('delete_installer.php')
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    alert('Installer has been deleted successfully.');
                                    window.location.href = 'login.php';
                                } else {
                                    alert('Error deleting installer: ' + data.error);
                                }
                            })
                            .catch(error => {
                                console.error('Error:', error);
                                alert('An error occurred while trying to delete the installer.');
                            });
                    }
                }
                </script>
                
            <?php else: ?>
                <div class="progress">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 50%" aria-valuenow="50" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
                
                <form method="POST" action="install.php">
                    <div class="mb-4">
                        <h4>Database Configuration</h4>
                        <p>Please enter your database connection details.</p>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="db_host" class="form-label">Database Host</label>
                                <input type="text" class="form-control" id="db_host" name="db_host" value="localhost" required>
                            </div>
                            <div class="col-md-6">
                                <label for="db_name" class="form-label">Database Name</label>
                                <input type="text" class="form-control" id="db_name" name="db_name" value="todo_app" required>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="db_user" class="form-label">Database Username</label>
                                <input type="text" class="form-control" id="db_user" name="db_user" required>
                            </div>
                            <div class="col-md-6">
                                <label for="db_pass" class="form-label">Database Password</label>
                                <input type="password" class="form-control" id="db_pass" name="db_pass">
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <h4>Admin Account</h4>
                        <p>Create an admin account for the application.</p>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="admin_user" class="form-label">Admin Username</label>
                                <input type="text" class="form-control" id="admin_user" name="admin_user" value="admin" required>
                            </div>
                            <div class="col-md-6">
                                <label for="admin_email" class="form-label">Admin Email</label>
                                <input type="email" class="form-control" id="admin_email" name="admin_email" required>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="admin_pass" class="form-label">Password</label>
                                <input type="password" class="form-control" id="admin_pass" name="admin_pass" required>
                            </div>
                            <div class="col-md-6">
                                <label for="confirm_pass" class="form-label">Confirm Password</label>
                                <input type="password" class="form-control" id="confirm_pass" name="confirm_pass" required>
                            </div>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-lg">Install Now</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Form validation
    document.querySelector('form').addEventListener('submit', function(e) {
        const adminPass = document.getElementById('admin_pass').value;
        const confirmPass = document.getElementById('confirm_pass').value;
        
        if (adminPass !== confirmPass) {
            e.preventDefault();
            alert('Passwords do not match!');
            return false;
        }
        
        if (adminPass.length < 6) {
            e.preventDefault();
            alert('Password must be at least 6 characters long!');
            return false;
        }
    });
    </script>
</body>
</html>
