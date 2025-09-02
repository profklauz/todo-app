# Todo List Application

A feature-rich Todo List application with user and admin roles, task management, and email reminders.

## Features

- User authentication (login/register)
- Role-based access control (Admin/User)
- Create, read, update, and delete tasks
- Assign tasks to users (Admin only)
- Task status tracking (Pending, In Progress, Completed)
- Due date tracking with email reminders
- Responsive design with Bootstrap 5

## Requirements

- PHP 7.4 or higher
- MySQL 5.7 or higher
- Web server (Apache/Nginx)
- SMTP server for email notifications (for reminders)

## Installation

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd todo_app
   ```

2. **Create a MySQL database**
   ```sql
   CREATE DATABASE todo_app;
   ```

3. **Import the database schema**
   ```bash
   mysql -u your_username -p todo_app < database.sql
   ```

4. **Configure the database connection**
   Edit `config/database.php` with your database credentials:
   ```php
   define('DB_SERVER', 'localhost');
   define('DB_USERNAME', 'your_username');
   define('DB_PASSWORD', 'your_password');
   define('DB_NAME', 'todo_app');
   ```

5. **Set up the web server**
   - Point your web server's document root to the `public` directory
   - Ensure `mod_rewrite` is enabled (for Apache)
   - Make sure the `storage` directory is writable by the web server

6. **Set up email configuration (for reminders)**
   - Configure your SMTP settings in `send_reminders.php`
   - Set up a cron job to run the reminder script:
     ```
     * * * * * php /path/to/todo_app/send_reminders.php >> /path/to/reminder.log 2>&1
     ```

## Default Admin Account

- **Username:** admin
- **Password:** admin123

## Directory Structure

```
todo_app/
├── admin/               # Admin panel files
├── assets/              # Static assets (CSS, JS, images)
│   ├── css/            # Stylesheets
│   ├── js/             # JavaScript files
│   └── img/            # Image files
├── config/             # Configuration files
│   └── database.php    # Database configuration
├── includes/           # Reusable PHP components
│   ├── functions.php   # Common functions
│   └── header.php      # Header template
├── database.sql        # Database schema
├── login.php           # Login page
├── register.php        # Registration page
├── dashboard.php       # User dashboard
└── send_reminders.php  # Email reminder script
```

## Security

- Password hashing using PHP's `password_hash()`
- Prepared statements to prevent SQL injection
- Input validation and sanitization
- CSRF protection (recommended to implement)
- Session management

## License

MIT License - Feel free to use this project for any purpose.
