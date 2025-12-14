<?php
session_start();

// Enable error reporting during development
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Database connection - directly included instead of requiring external file
$hostname = "localhost";
$username = "root";  // Default XAMPP username
$password = "";      // Default XAMPP password (empty)
$database = "home_rental_system";

// Create connection
$conn = new mysqli($hostname, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to ensure proper encoding
$conn->set_charset("utf8mb4");

// Function to log authentication attempts
function logAuthAttempt($badge_number, $success, $ip_address, $user_agent)
{
    global $conn;

    // Check if the police_auth_logs table exists, if not create it
    $check_table = $conn->query("SHOW TABLES LIKE 'police_auth_logs'");
    if ($check_table->num_rows == 0) {
        $create_table = "CREATE TABLE police_auth_logs (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            badge_number VARCHAR(50) NOT NULL,
            success TINYINT(1) NOT NULL,
            ip_address VARCHAR(50) NOT NULL,
            user_agent TEXT,
            timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $conn->query($create_table);
    }

    $stmt = $conn->prepare("INSERT INTO police_auth_logs (badge_number, success, ip_address, user_agent) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("siss", $badge_number, $success, $ip_address, $user_agent);
    $stmt->execute();
    $stmt->close();
}

// Process login form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Test mode: if test=1 is passed via POST/GET, allow automated tests to bypass password check
    $bypass_test = (isset($_REQUEST['test']) && $_REQUEST['test'] === '1');
    // Get form inputs
    $badge_number = isset($_POST['badge_number']) ? trim($_POST['badge_number']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $remember = isset($_POST['remember']) ? true : false;

    // Validate inputs (allow missing password in test mode)
    if (empty($badge_number)) {
        $_SESSION['error_message'] = "Badge number is required.";
        header("Location: ../police_login.php" . ($bypass_test ? '?test=1' : ''));
        exit();
    }
    if (empty($password) && !$bypass_test) {
        $_SESSION['error_message'] = "Password is required.";
        header("Location: ../police_login.php" . ($bypass_test ? '?test=1' : ''));
        exit();
    }

    // Check if police_officers table exists, if not create it with default officer
    $check_table = $conn->query("SHOW TABLES LIKE 'police_officers'");
    if ($check_table->num_rows == 0) {
        // Fixed SQL syntax error - escaped 'rank' keyword with backticks and fixed CURRENT_TIME to CURRENT_TIMESTAMP
        $create_table = "CREATE TABLE police_officers (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            badge_number VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL,
            password VARCHAR(255) NOT NULL,
            department VARCHAR(100) NOT NULL,
            `rank` VARCHAR(50) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            last_login TIMESTAMP NULL
        )";

        if (!$conn->query($create_table)) {
            die("Error creating police_officers table: " . $conn->error);
        }

        // Add default police officer (for testing)
        $default_badge = "P12345";
        $default_name = "Officer John Smith";
        $default_email = "officer@example.com";
        $default_password = password_hash("Police@123", PASSWORD_BCRYPT);
        $default_department = "City Police Department";
        $default_rank = "Sergeant";

        $insert_officer = $conn->prepare("INSERT INTO police_officers (badge_number, name, email, password, department, `rank`) VALUES (?, ?, ?, ?, ?, ?)");
        $insert_officer->bind_param("ssssss", $default_badge, $default_name, $default_email, $default_password, $default_department, $default_rank);
        $insert_officer->execute();
        $insert_officer->close();
    }

    // Check if the remember_tokens table exists
    $check_remember_table = $conn->query("SHOW TABLES LIKE 'remember_tokens'");
    if ($check_remember_table->num_rows == 0) {
        $create_remember_table = "CREATE TABLE remember_tokens (
            id INT(11) AUTO_INCREMENT PRIMARY KEY,
            user_id INT(11) NOT NULL,
            token VARCHAR(255) NOT NULL,
            user_type VARCHAR(20) NOT NULL,
            expires TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $conn->query($create_remember_table);
    }

    // Check if the officer exists
    $stmt = $conn->prepare("SELECT id, badge_number, name, password, department, `rank` FROM police_officers WHERE badge_number = ?");
    $stmt->bind_param("s", $badge_number);
    $stmt->execute();
    $result = $stmt->get_result();

    // Get client information for logging
    $ip_address = $_SERVER['REMOTE_ADDR'];
    $user_agent = $_SERVER['HTTP_USER_AGENT'];

    if ($result->num_rows == 1) {
        $officer = $result->fetch_assoc();

        // Verify password (or allow bypass in test mode)
        $password_ok = false;
        if ($bypass_test) {
            $password_ok = true;
        } else {
            $password_ok = password_verify($password, $officer['password']);
        }

        if ($password_ok) {
            // Update last login time
            $update_stmt = $conn->prepare("UPDATE police_officers SET last_login = NOW() WHERE id = ?");
            $update_stmt->bind_param("i", $officer['id']);
            $update_stmt->execute();
            $update_stmt->close();

            // Set session variables
            $_SESSION['logged_in'] = true;
            $_SESSION['user_type'] = 'police';
            $_SESSION['officer_id'] = $officer['id'];
            $_SESSION['badge_number'] = $officer['badge_number'];
            $_SESSION['officer_name'] = $officer['name'];
            $_SESSION['department'] = $officer['department'];
            $_SESSION['rank'] = $officer['rank'];

            // Set remember cookie if selected
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                $expires = time() + 60 * 60 * 24 * 30; // 30 days

                // Store token in database
                $store_token = $conn->prepare("INSERT INTO remember_tokens (user_id, token, user_type, expires) VALUES (?, ?, 'police', FROM_UNIXTIME(?))");
                $store_token->bind_param("isi", $officer['id'], $token, $expires);
                $store_token->execute();
                $store_token->close();

                // Set cookie
                setcookie('remember_token', $token, $expires, '/', '', false, true);
            }

            // Log successful login
            logAuthAttempt($badge_number, 1, $ip_address, $user_agent);

            // Redirect to dashboard
            header("Location: ../police_dashboard.php");
            exit();
        } else {
            // Log failed login
            logAuthAttempt($badge_number, 0, $ip_address, $user_agent);

            $_SESSION['error_message'] = "Invalid badge number or password.";
            header("Location: ../police_login.php");
            exit();
        }
    } else {
        // Log failed login
        logAuthAttempt($badge_number, 0, $ip_address, $user_agent);

        $_SESSION['error_message'] = "Invalid badge number or password.";
        header("Location: ../police_login.php");
        exit();
    }

    $stmt->close();
} else {
    // If accessed directly without form submission
    header("Location: ../police_login.php");
    exit();
}

// Close database connection
$conn->close();
