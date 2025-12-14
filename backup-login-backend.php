<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database configuration
$host = 'localhost';
$dbname = 'home_rental_system';
$username = 'root';
$password = '';

// Connect to database
$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
  die("Database connection failed: " . $conn->connect_error);
}

// Redirect to dashboard if already logged in
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
  redirectToDashboard();
}

// Process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';
  $userType = $_POST['user_type'] ?? '';

  $errors = [];

  // Validate inputs
  if (empty($email)) {
    $errors[] = "Email is required";
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Invalid email format";
  }

  if (empty($password)) {
    $errors[] = "Password is required";
  }

  if (!in_array($userType, ['tenant', 'homeowner', 'admin'])) {
    $errors[] = "Invalid user type";
  }

  if (empty($errors)) {
    // Determine table and fields based on user type
    $table = '';
    $idField = '';
    $nameField = '';

    switch ($userType) {
      case 'tenant':
        $table = 'tenants';
        $idField = 'tenant_id';
        $nameField = 'first_name';
        break;
      case 'homeowner':
        $table = 'homeowners';
        $idField = 'homeowner_id';
        $nameField = 'first_name';
        break;
    }

    $stmt = $conn->prepare("SELECT $idField, $nameField, email, password_hash FROM $table WHERE email = ?");

    if ($stmt) {
      $stmt->bind_param("s", $email);
      $stmt->execute();
      $result = $stmt->get_result();

      if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password_hash'])) {
          // Set session variables
          $_SESSION['user_id'] = $user[$idField];
          $_SESSION['user_type'] = $userType;
          $_SESSION['user_email'] = $user['email'];
          $_SESSION['user_name'] = $user[$nameField];
          $_SESSION['logged_in'] = true;

          // Set specific ID for homeowners
          if ($userType === 'homeowner') {
            $_SESSION['homeowner_id'] = $user[$idField];
          }

          // Regenerate session ID for security
          session_regenerate_id(true);

          redirectToDashboard();
        }
      }

      // Generic error message to prevent user enumeration
      $errors[] = "Invalid email or password";
      $stmt->close();
    } else {
      $errors[] = "Database error: " . $conn->error;
    }
  }

  $_SESSION['login_errors'] = $errors;
  header("Location: ../login.php");
  exit();
}

// Redirect to login page if accessed directly
header("Location: ../login.php");
exit();

function redirectToDashboard()
{
  if (!isset($_SESSION['user_type'])) {
    header("Location: ../login.php");
    exit();
  }

  switch ($_SESSION['user_type']) {
    case 'homeowner':
      header("Location: ../upload_property.php");
      break;
    case 'tenant':
      header("Location: ../tenant_dashboard.php");
      break;
    default:
      echo "Invalid User Type or Login Error";
  }
  exit();
}
