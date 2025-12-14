<?php
session_start();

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

// Only allow super admins to access this page
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'admin' || !$_SESSION['is_super_admin']) {
  $_SESSION['error_message'] = "You don't have permission to access this page.";
  header("Location: ../admin_login.php");
  exit();
}

// Function to validate password strength
function isPasswordStrong($password)
{
  // Minimum 8 characters, at least one uppercase, one lowercase, one number and one special character
  return preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/', $password);
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Get form data
  $username = trim($_POST['username'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $password = $_POST['password'] ?? '';
  $confirm_password = $_POST['confirm_password'] ?? '';
  $first_name = trim($_POST['first_name'] ?? '');
  $last_name = trim($_POST['last_name'] ?? '');
  $phone = trim($_POST['phone'] ?? '');
  $is_super_admin = isset($_POST['is_super_admin']) ? 1 : 0;
  $status = $_POST['status'] ?? 'active';

  // Validate inputs
  $errors = [];

  if (empty($username)) {
    $errors[] = "Username is required.";
  } elseif (strlen($username) < 4) {
    $errors[] = "Username must be at least 4 characters long.";
  }

  if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Valid email is required.";
  }

  if (empty($password)) {
    $errors[] = "Password is required.";
  } elseif (!isPasswordStrong($password)) {
    $errors[] = "Password must be at least 8 characters long and contain at least one uppercase letter, one lowercase letter, one number, and one special character.";
  } elseif ($password !== $confirm_password) {
    $errors[] = "Passwords do not match.";
  }

  if (empty($first_name)) {
    $errors[] = "First name is required.";
  }

  if (empty($phone)) {
    $errors[] = "Phone number is required.";
  }

  // Check if username or email already exists
  if (empty($errors)) {
    $stmt = $conn->prepare("SELECT id FROM admins WHERE username = ? OR email = ?");
    $stmt->bind_param("ss", $username, $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
      $errors[] = "Username or email already exists.";
    }
  }

  // If no errors, create the admin
  if (empty($errors)) {
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $created_by = $_SESSION['admin_id'];

    $stmt = $conn->prepare("INSERT INTO admins (username, password, email, first_name, last_name, phone, is_super_admin, status, created_by, created_at) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("ssssssisi", $username, $hashed_password, $email, $first_name, $last_name, $phone, $is_super_admin, $status, $created_by);

    if ($stmt->execute()) {
      $new_admin_id = $stmt->insert_id;

      // Log the activity
      $action = "admin_created";
      $details = "Created new admin with ID: $new_admin_id, Username: $username";
      $ip_address = $_SERVER['REMOTE_ADDR'];

      $log_stmt = $conn->prepare("INSERT INTO admin_activity_logs (admin_id, action, details, ip_address, action_time) 
                                      VALUES (?, ?, ?, ?, NOW())");
      $log_stmt->bind_param("isss", $_SESSION['admin_id'], $action, $details, $ip_address);
      $log_stmt->execute();

      $_SESSION['success_message'] = "Admin account created successfully!";
      header("Location: admin_register.php");
      exit();
    } else {
      $errors[] = "Error creating admin account: " . $conn->error;
    }
  }

  if (!empty($errors)) {
    $_SESSION['error_message'] = implode("<br>", $errors);
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Registration - Home Rental System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
      background-color: #f5f5f5;
      padding: 20px;
    }

    .container {
      max-width: 1000px;
      margin: 0 auto;
      background: white;
      border-radius: 10px;
      box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
      padding: 30px;
    }

    .header {
      text-align: center;
      margin-bottom: 30px;
      padding-bottom: 20px;
      border-bottom: 1px solid #eee;
    }

    .header h1 {
      color: #2a5298;
      margin-bottom: 10px;
    }

    .header p {
      color: #666;
    }

    .alert {
      padding: 15px;
      margin-bottom: 20px;
      border-radius: 5px;
    }

    .alert-danger {
      background-color: #f8d7da;
      color: #721c24;
      border: 1px solid #f5c6cb;
    }

    .alert-success {
      background-color: #d4edda;
      color: #155724;
      border: 1px solid #c3e6cb;
    }

    .form-container {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-group label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: #555;
    }

    .form-group input,
    .form-group select {
      width: 100%;
      padding: 10px 15px;
      border: 1px solid #ddd;
      border-radius: 5px;
      font-size: 16px;
    }

    .form-group input:focus,
    .form-group select:focus {
      border-color: #2a5298;
      outline: none;
    }

    .full-width {
      grid-column: span 2;
    }

    .checkbox-group {
      display: flex;
      align-items: center;
    }

    .checkbox-group input {
      width: auto;
      margin-right: 10px;
    }

    .password-strength {
      margin-top: 5px;
      font-size: 14px;
      color: #666;
    }

    .password-strength.weak {
      color: #dc3545;
    }

    .password-strength.medium {
      color: #fd7e14;
    }

    .password-strength.strong {
      color: #28a745;
    }

    .btn {
      padding: 12px 20px;
      background: #2a5298;
      color: white;
      border: none;
      border-radius: 5px;
      font-size: 16px;
      cursor: pointer;
      transition: background 0.3s;
    }

    .btn:hover {
      background: #1e3c72;
    }

    .back-link {
      display: inline-block;
      margin-top: 20px;
      color: #2a5298;
      text-decoration: none;
    }

    .back-link:hover {
      text-decoration: underline;
    }

    @media (max-width: 768px) {
      .form-container {
        grid-template-columns: 1fr;
      }

      .full-width {
        grid-column: span 1;
      }
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="header">
      <h1>Admin Registration</h1>
      <p>Create a new administrator account</p>
    </div>

    <?php if (isset($_SESSION['error_message'])): ?>
      <div class="alert alert-danger">
        <?php
        echo $_SESSION['error_message'];
        unset($_SESSION['error_message']);
        ?>
      </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['success_message'])): ?>
      <div class="alert alert-success">
        <?php
        echo $_SESSION['success_message'];
        unset($_SESSION['success_message']);
        ?>
      </div>
    <?php endif; ?>

    <form action="admin_register.php" method="post">
      <div class="form-container">
        <div class="form-group">
          <label for="username">Username *</label>
          <input type="text" id="username" name="username" required>
        </div>

        <div class="form-group">
          <label for="email">Email *</label>
          <input type="email" id="email" name="email" required>
        </div>

        <div class="form-group">
          <label for="password">Password *</label>
          <input type="password" id="password" name="password" required>
          <div id="password-strength" class="password-strength"></div>
        </div>

        <div class="form-group">
          <label for="confirm_password">Confirm Password *</label>
          <input type="password" id="confirm_password" name="confirm_password" required>
        </div>

        <div class="form-group">
          <label for="first_name">First Name *</label>
          <input type="text" id="first_name" name="first_name" required>
        </div>

        <div class="form-group">
          <label for="last_name">Last Name *</label>
          <input type="text" id="last_name" name="last_name" required>
        </div>

        <div class="form-group">
          <label for="phone">Phone Number *</label>
          <input type="tel" id="phone" name="phone" required>
        </div>

        <div class="form-group">
          <label for="status">Status</label>
          <select id="status" name="status">
            <option value="active" selected>Active</option>
            <option value="inactive">Inactive</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>

        <div class="form-group checkbox-group">
          <input type="checkbox" id="is_super_admin" name="is_super_admin">
          <label for="is_super_admin">Super Admin Privileges</label>
        </div>
      </div>

      <div class="form-group full-width">
        <button type="submit" class="btn">Create Admin Account</button>
      </div>
    </form>

    <a href="admin_dashboard.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
  </div>

  <script>
    // Password strength indicator
    const passwordInput = document.getElementById('password');
    const passwordStrength = document.getElementById('password-strength');

    passwordInput.addEventListener('input', function() {
      const password = this.value;
      let strength = 0;

      // Check length
      if (password.length >= 8) strength++;

      // Check for uppercase
      if (/[A-Z]/.test(password)) strength++;

      // Check for lowercase
      if (/[a-z]/.test(password)) strength++;

      // Check for numbers
      if (/\d/.test(password)) strength++;

      // Check for special chars
      if (/[^A-Za-z0-9]/.test(password)) strength++;

      // Update display
      let strengthText = '';
      let strengthClass = '';

      if (password.length === 0) {
        strengthText = '';
      } else if (strength <= 2) {
        strengthText = 'Weak';
        strengthClass = 'weak';
      } else if (strength <= 4) {
        strengthText = 'Medium';
        strengthClass = 'medium';
      } else {
        strengthText = 'Strong';
        strengthClass = 'strong';
      }

      passwordStrength.textContent = strengthText;
      passwordStrength.className = 'password-strength ' + strengthClass;
    });
  </script>
</body>

</html>