<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection
$hostname = "localhost";
$username = "root";
$password = "";
$database = "home_rental_system";

// Create connection
$conn = new mysqli($hostname, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Set charset to ensure proper encoding
$conn->set_charset("utf8mb4");

// Initialize variables
$badge_number = $name = $email = $department = $rank = $password = $confirm_password = "";
$errors = [];
$success_message = "";

// Process form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
  // Validate badge number
  if (empty($_POST['badge_number'])) {
    $errors[] = "Badge number is required";
  } else {
    $badge_number = trim($_POST['badge_number']);

    // Check if badge number already exists
    $stmt = $conn->prepare("SELECT id FROM police_officers WHERE badge_number = ?");
    $stmt->bind_param("s", $badge_number);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
      $errors[] = "Badge number already exists in the system";
    }
    $stmt->close();
  }

  // Validate name
  if (empty($_POST['name'])) {
    $errors[] = "Full name is required";
  } else {
    $name = trim($_POST['name']);
  }

  // Validate email
  if (empty($_POST['email'])) {
    $errors[] = "Email is required";
  } else {
    $email = trim($_POST['email']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $errors[] = "Invalid email format";
    } else {
      // Check if email already exists
      $stmt = $conn->prepare("SELECT id FROM police_officers WHERE email = ?");
      $stmt->bind_param("s", $email);
      $stmt->execute();
      $result = $stmt->get_result();

      if ($result->num_rows > 0) {
        $errors[] = "Email already exists in the system";
      }
      $stmt->close();
    }
  }

  // Validate department
  if (empty($_POST['department'])) {
    $errors[] = "Department is required";
  } else {
    $department = trim($_POST['department']);
  }

  // Validate rank
  if (empty($_POST['rank'])) {
    $errors[] = "Rank is required";
  } else {
    $rank = trim($_POST['rank']);
  }

  // Validate password
  if (empty($_POST['password'])) {
    $errors[] = "Password is required";
  } else {
    $password = $_POST['password'];
    if (strlen($password) < 8) {
      $errors[] = "Password must be at least 8 characters long";
    }
  }

  // Validate password confirmation
  if (empty($_POST['confirm_password'])) {
    $errors[] = "Please confirm your password";
  } else {
    $confirm_password = $_POST['confirm_password'];
    if ($password !== $confirm_password) {
      $errors[] = "Passwords do not match";
    }
  }

  // If no errors, proceed with registration
  if (empty($errors)) {
    // Hash the password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Insert new police officer
    $stmt = $conn->prepare("INSERT INTO police_officers (badge_number, name, email, password, department, `rank`) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssss", $badge_number, $name, $email, $password_hash, $department, $rank);

    if ($stmt->execute()) {
      $success_message = "Registration successful! You can now log in.";
      // Clear form data after successful registration
      $badge_number = $name = $email = $department = $rank = $password = $confirm_password = "";
    } else {
      $errors[] = "Registration failed: " . $conn->error;
    }

    $stmt->close();
  }
}

// Close connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Police Registration - Home Rental System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --primary-color: #1a3c8f;
      --secondary-color: #0f2557;
      --accent-color: #f0f3f8;
      --text-color: #333;
      --light-text: #6c757d;
      --white: #ffffff;
      --error-color: #dc3545;
      --success-color: #28a745;
      --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
      --transition: all 0.3s ease;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
      background-color: #f5f7fb;
      color: var(--text-color);
      line-height: 1.6;
      display: flex;
      justify-content: center;
      align-items: center;
      min-height: 100vh;
      background-image: linear-gradient(rgba(15, 37, 87, 0.8), rgba(15, 37, 87, 0.8)), url('Images/police-background.jpg');
      background-size: cover;
      background-position: center;
      background-repeat: no-repeat;
      padding: 20px;
    }

    .container {
      display: flex;
      width: 1000px;
      max-width: 95%;
      background-color: var(--white);
      border-radius: 10px;
      overflow: hidden;
      box-shadow: var(--box-shadow);
    }

    .registration-image {
      flex: 1;
      background-image: url('Images/police-login.jpg');
      background-size: cover;
      background-position: center;
      position: relative;
      display: flex;
      flex-direction: column;
      justify-content: flex-end;
      padding: 30px;
      color: var(--white);
    }

    .registration-image::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: linear-gradient(to bottom, rgba(15, 37, 87, 0.1), rgba(15, 37, 87, 0.8));
      z-index: 1;
    }

    .registration-image-content {
      position: relative;
      z-index: 2;
    }

    .registration-image h2 {
      font-size: 2rem;
      margin-bottom: 10px;
      font-weight: 700;
    }

    .registration-image p {
      font-size: 1rem;
      margin-bottom: 20px;
      opacity: 0.9;
    }

    .registration-form {
      flex: 1;
      padding: 40px;
      display: flex;
      flex-direction: column;
      overflow-y: auto;
      max-height: 100vh;
    }

    .registration-header {
      margin-bottom: 30px;
      text-align: center;
    }

    .registration-header .logo {
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 20px;
    }

    .registration-header .logo i {
      font-size: 2.5rem;
      color: var(--primary-color);
      margin-right: 10px;
    }

    .registration-header .logo-text {
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--primary-color);
    }

    .registration-header h1 {
      font-size: 1.8rem;
      color: var(--secondary-color);
      margin-bottom: 10px;
    }

    .registration-header p {
      color: var(--light-text);
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-group label {
      display: block;
      margin-bottom: 8px;
      font-weight: 500;
      color: var(--text-color);
    }

    .input-group {
      position: relative;
    }

    .input-group i {
      position: absolute;
      left: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--light-text);
    }

    .form-control {
      width: 100%;
      padding: 12px 15px 12px 45px;
      border: 1px solid #ddd;
      border-radius: 5px;
      font-size: 1rem;
      transition: var(--transition);
    }

    .form-control:focus {
      border-color: var(--primary-color);
      outline: none;
      box-shadow: 0 0 0 3px rgba(26, 60, 143, 0.2);
    }

    .form-row {
      display: flex;
      gap: 15px;
    }

    .form-row .form-group {
      flex: 1;
    }

    .btn-register {
      background-color: var(--primary-color);
      color: var(--white);
      border: none;
      padding: 12px;
      border-radius: 5px;
      font-size: 1rem;
      font-weight: 600;
      cursor: pointer;
      transition: var(--transition);
      width: 100%;
      margin-bottom: 20px;
    }

    .btn-register:hover {
      background-color: var(--secondary-color);
    }

    .registration-footer {
      text-align: center;
      margin-top: auto;
    }

    .registration-footer p {
      color: var(--light-text);
      font-size: 0.9rem;
    }

    .registration-footer a {
      color: var(--primary-color);
      text-decoration: none;
      transition: var(--transition);
    }

    .registration-footer a:hover {
      text-decoration: underline;
    }

    .alert {
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
      font-size: 0.9rem;
    }

    .alert-danger {
      background-color: rgba(220, 53, 69, 0.1);
      border-left: 4px solid var(--error-color);
      color: var(--error-color);
    }

    .alert-success {
      background-color: rgba(40, 167, 69, 0.1);
      border-left: 4px solid var(--success-color);
      color: var(--success-color);
    }

    .badge {
      display: inline-block;
      padding: 5px 10px;
      background-color: var(--primary-color);
      color: var(--white);
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
      margin-bottom: 20px;
    }

    @media (max-width: 768px) {
      .container {
        flex-direction: column;
      }

      .registration-image {
        display: none;
      }

      .registration-form {
        padding: 30px;
      }

      .form-row {
        flex-direction: column;
        gap: 0;
      }
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="registration-image">
      <div class="registration-image-content">
        <h2>Law Enforcement Portal</h2>
        <p>Register a police officer to let they monitor the tenant verification system and help ensure community safety.</p>
        <div class="badge">
          <i class="fas fa-shield-alt"></i> Secure Registration
        </div>
      </div>
    </div>

    <div class="registration-form">
      <div class="registration-header">
        <div class="logo">
          <i class="fas fa-shield-alt"></i>
          <span class="logo-text">Police Portal</span>
        </div>
        <h1>Officer Registration</h1>
        <p>Create your account to access the system</p>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i>
          <ul style="margin: 0; padding-left: 20px;">
            <?php foreach ($errors as $error): ?>
              <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if (!empty($success_message)): ?>
        <div class="alert alert-success">
          <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?>
        </div>
      <?php endif; ?>

      <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) ?>" method="post">
        <div class="form-group">
          <label for="badge_number">Badge Number</label>
          <div class="input-group">
            <i class="fas fa-id-badge"></i>
            <input type="text" id="badge_number" name="badge_number" class="form-control" placeholder="Enter your badge number" value="<?= htmlspecialchars($badge_number) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label for="name">Full Name</label>
          <div class="input-group">
            <i class="fas fa-user"></i>
            <input type="text" id="name" name="name" class="form-control" placeholder="Enter your full name" value="<?= htmlspecialchars($name) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label for="email">Email Address</label>
          <div class="input-group">
            <i class="fas fa-envelope"></i>
            <input type="email" id="email" name="email" class="form-control" placeholder="Enter your email address" value="<?= htmlspecialchars($email) ?>" required>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="department">Department</label>
            <div class="input-group">
              <i class="fas fa-building"></i>
              <input type="text" id="department" name="department" class="form-control" placeholder="Enter your department" value="<?= htmlspecialchars($department) ?>" required>
            </div>
          </div>

          <div class="form-group">
            <label for="rank">Rank</label>
            <div class="input-group">
              <i class="fas fa-star"></i>
              <input type="text" id="rank" name="rank" class="form-control" placeholder="Enter your rank" value="<?= htmlspecialchars($rank) ?>" required>
            </div>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="password">Password</label>
            <div class="input-group">
              <i class="fas fa-lock"></i>
              <input type="password" id="password" name="password" class="form-control" placeholder="Create a password" required>
            </div>
          </div>

          <div class="form-group">
            <label for="confirm_password">Confirm Password</label>
            <div class="input-group">
              <i class="fas fa-lock"></i>
              <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Confirm your password" required>
            </div>
          </div>
        </div>

        <button type="submit" class="btn-register">
          <i class="fas fa-user-plus"></i> Register
        </button>
      </form>

      <div class="registration-footer">
        <p>Already have an account? <a href="police_login.php">Login here</a></p>
        <p>Return to <a href="index.php">Home Page</a></p>
      </div>
    </div>
  </div>
</body>

</html>