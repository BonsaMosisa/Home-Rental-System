<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection
$host = 'localhost';
$dbname = 'home_rental_system';
$username = 'root';
$password = '';

// Create connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Log authentication attempt for debugging
function logDebug($message)
{
    $logFile = __DIR__ . '/auth_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND);
}

// Check if required tables exist and create them if they don't
function ensureTablesExist($conn)
{
    // Check if admins table exists
    $result = $conn->query("SHOW TABLES LIKE 'admins'");
    if ($result->num_rows == 0) {
        // Create admins table
        $conn->query("CREATE TABLE `admins` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `username` varchar(50) NOT NULL,
            `password` varchar(255) NOT NULL,
            `email` varchar(100) NOT NULL,
            `first_name` varchar(50) NOT NULL,
            `last_name` varchar(50) NOT NULL,
            `phone` varchar(20) NOT NULL,
            `is_super_admin` tinyint(1) NOT NULL DEFAULT 0,
            `status` enum('active','inactive','suspended') NOT NULL DEFAULT 'active',
            `created_by` int(11) DEFAULT NULL,
            `created_at` datetime NOT NULL,
            `last_login` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `username` (`username`),
            UNIQUE KEY `email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Insert default super admin
        $default_password = password_hash('Admin@123', PASSWORD_DEFAULT);
        $conn->query("INSERT INTO `admins` (`username`, `password`, `email`, `first_name`, `last_name`, `phone`, `is_super_admin`, `status`, `created_at`)
            VALUES ('superadmin', '$default_password', 'admin@homerentalsystem.com', 'Super', 'Admin', '1234567890', 1, 'active', NOW())");

        logDebug("Created admins table and default superadmin account");
    }

    // Check if admin_auth_logs table exists
    $result = $conn->query("SHOW TABLES LIKE 'admin_auth_logs'");
    if ($result->num_rows == 0) {
        // Create admin_auth_logs table
        $conn->query("CREATE TABLE `admin_auth_logs` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `username` varchar(50) NOT NULL,
            `success` tinyint(1) NOT NULL,
            `ip_address` varchar(45) NOT NULL,
            `user_agent` text NOT NULL,
            `attempt_time` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `username` (`username`),
            KEY `attempt_time` (`attempt_time`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        logDebug("Created admin_auth_logs table");
    }

    // Check if admin_remember_tokens table exists
    $result = $conn->query("SHOW TABLES LIKE 'admin_remember_tokens'");
    if ($result->num_rows == 0) {
        // Create admin_remember_tokens table
        $conn->query("CREATE TABLE `admin_remember_tokens` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `admin_id` int(11) NOT NULL,
            `token` varchar(64) NOT NULL,
            `expires` datetime NOT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `token` (`token`),
            KEY `admin_id` (`admin_id`),
            KEY `expires` (`expires`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        logDebug("Created admin_remember_tokens table");
    }
}

// Ensure all required tables exist
ensureTablesExist($conn);

// Function to log authentication attempts
function logAuthAttempt($conn, $username, $success, $ip_address, $user_agent)
{
    $stmt = $conn->prepare("INSERT INTO admin_auth_logs (username, success, ip_address, user_agent, attempt_time) 
                           VALUES (?, ?, ?, ?, NOW())");
    $stmt->bind_param("siss", $username, $success, $ip_address, $user_agent);
    $stmt->execute();

    logDebug("Auth attempt: username=$username, success=$success, ip=$ip_address");
}

// Function to check if account is locked
function isAccountLocked($conn, $username)
{
    $stmt = $conn->prepare("SELECT COUNT(*) as failed_attempts FROM admin_auth_logs 
                           WHERE username = ? AND success = 0 AND attempt_time > DATE_SUB(NOW(), INTERVAL 30 MINUTE)");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    // Lock account after 5 failed attempts within 30 minutes
    return $row['failed_attempts'] >= 5;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get form data
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);

    logDebug("Login attempt for username: $username");

    // Get client information for logging
    $ip_address = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];

    // Validate input
    if (empty($username) || empty($password)) {
        $_SESSION['error_message'] = "Username and password are required.";
        header("Location: ../admin_login.php");
        exit();
    }

    // Check if account is locked
    if (isAccountLocked($conn, $username)) {
        $_SESSION['error_message'] = "Your account has been temporarily locked due to multiple failed login attempts. Please try again later or contact IT support.";
        header("Location: ../admin_login.php");
        exit();
    }

    // Prepare SQL statement to prevent SQL injection
    $stmt = $conn->prepare("SELECT id, username, password, email, first_name, last_name, is_super_admin, status 
                           FROM admins WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    // Check if user exists
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        logDebug("User found: " . json_encode($user));

        // Check if account is active
        if ($user['status'] !== 'active') {
            $_SESSION['error_message'] = "Your account is not active. Please contact your administrator.";
            logAuthAttempt($conn, $username, 0, $ip_address, $user_agent);
            header("Location: ../admin_login.php");
            exit();
        }

        // Verify password
        if (password_verify($password, $user['password'])) {
            logDebug("Password verified successfully");

            // Password is correct, create session
            $_SESSION['logged_in'] = true;
            $_SESSION['user_type'] = 'admin';
            $_SESSION['admin_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['first_name'] = $user['first_name'];
            $_SESSION['last_name'] = $user['last_name'];
            $_SESSION['is_super_admin'] = $user['is_super_admin'];

            // Set remember me cookie if requested
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                $expires = time() + (30 * 24 * 60 * 60); // 30 days

                // Store token in database
                $stmt = $conn->prepare("INSERT INTO admin_remember_tokens (admin_id, token, expires) VALUES (?, ?, FROM_UNIXTIME(?))");
                $stmt->bind_param("isi", $user['id'], $token, $expires);
                $stmt->execute();

                // Set cookie
                setcookie('admin_remember', $token, $expires, '/', '', true, true);
            }

            // Log successful login
            logAuthAttempt($conn, $username, 1, $ip_address, $user_agent);

            // Update last login time
            $update_stmt = $conn->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
            $update_stmt->bind_param("i", $user['id']);
            $update_stmt->execute();

            // Redirect to dashboard
            header("Location: ../admin_dashboard.php");
            exit();
        } else {
            logDebug("Password verification failed");

            // Password is incorrect
            $_SESSION['error_message'] = "Invalid username or password.";
            logAuthAttempt($conn, $username, 0, $ip_address, $user_agent);
        }
    } else {
        logDebug("User not found");

        // User does not exist
        $_SESSION['error_message'] = "Invalid username or password.";
        logAuthAttempt($conn, $username, 0, $ip_address, $user_agent);
    }

    // Redirect back to login page
    header("Location: ../admin_login.php");
    exit();
} else {
    // If not a POST request, redirect to login page
    header("Location: ../admin_login.php");
    exit();
}
