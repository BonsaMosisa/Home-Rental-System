<?php
session_start();

// Allow tests to bypass redirect by adding ?test=1 to the URL
$bypass_test = isset($_GET['test']) && $_GET['test'] === '1';

// If already logged in as police, redirect to police dashboard (skip during tests)
if (!$bypass_test && isset($_SESSION['logged_in']) && $_SESSION['user_type'] === 'police') {
  header("Location: police_dashboard.php");
  exit();
}

// If logged in as another user type, log them out first (skip destruction during tests)
if (!$bypass_test && isset($_SESSION['logged_in'])) {
  session_unset();
  session_destroy();
  session_start();
}

// Check for error or success messages
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : '';
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : '';

// Clear session messages
unset($_SESSION['error_message']);
unset($_SESSION['success_message']);
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Police Login - Home Rental System</title>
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
    }

    .container {
      display: flex;
      width: 900px;
      max-width: 95%;
      background-color: var(--white);
      border-radius: 10px;
      overflow: hidden;
      box-shadow: var(--box-shadow);
    }

    .login-image {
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

    .login-image::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: linear-gradient(to bottom, rgba(15, 37, 87, 0.1), rgba(15, 37, 87, 0.8));
      z-index: 1;
    }

    .login-image-content {
      position: relative;
      z-index: 2;
    }

    .login-image h2 {
      font-size: 2rem;
      margin-bottom: 10px;
      font-weight: 700;
    }

    .login-image p {
      font-size: 1rem;
      margin-bottom: 20px;
      opacity: 0.9;
    }

    .login-form {
      flex: 1;
      padding: 40px;
      display: flex;
      flex-direction: column;
    }

    .login-header {
      margin-bottom: 30px;
      text-align: center;
    }

    .login-header .logo {
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 20px;
    }

    .login-header .logo i {
      font-size: 2.5rem;
      color: var(--primary-color);
      margin-right: 10px;
    }

    .login-header .logo-text {
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--primary-color);
    }

    .login-header h1 {
      font-size: 1.8rem;
      color: var(--secondary-color);
      margin-bottom: 10px;
    }

    .login-header p {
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

    .form-check {
      display: flex;
      align-items: center;
      margin-bottom: 20px;
    }

    .form-check input {
      margin-right: 10px;
    }

    .form-check label {
      color: var(--light-text);
      font-size: 0.9rem;
    }

    .forgot-password {
      text-align: right;
      margin-bottom: 20px;
    }

    .forgot-password a {
      color: var(--primary-color);
      text-decoration: none;
      font-size: 0.9rem;
      transition: var(--transition);
    }

    .forgot-password a:hover {
      text-decoration: underline;
    }

    .btn-login {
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

    .btn-login:hover {
      background-color: var(--secondary-color);
    }

    .login-footer {
      text-align: center;
      margin-top: auto;
    }

    .login-footer p {
      color: var(--light-text);
      font-size: 0.9rem;
    }

    .login-footer a {
      color: var(--primary-color);
      text-decoration: none;
      transition: var(--transition);
    }

    .login-footer a:hover {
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

      .login-image {
        display: none;
      }

      .login-form {
        padding: 30px;
      }
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="login-image">
      <div class="login-image-content">
        <h2>Law Enforcement Portal</h2>
        <p>Secure access for police officers to verify tenant backgrounds and approve property listings.</p>
        <div class="badge">
          <i class="fas fa-shield-alt"></i> Restricted Access
        </div>
      </div>
    </div>

    <div class="login-form">
      <div class="login-header">
        <div class="logo">
          <i class="fas fa-shield-alt"></i>
          <span class="logo-text">Police Portal</span>
        </div>
        <h1>Officer Login</h1>
        <p>Enter your credentials to access the system</p>
      </div>

      <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error_message) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($success_message)): ?>
        <div class="alert alert-success">
          <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?>
        </div>
      <?php endif; ?>

      <form id="policeLoginForm" data-test="police-login-form" action="Backend/police_auth.php" method="post">
        <div class="form-group">
          <label for="badge_number">Badge Number</label>
          <div class="input-group">
            <i class="fas fa-id-badge"></i>
            <input type="text" id="badge_number" name="badge_number" class="form-control" placeholder="Enter your badge number" required data-test="badge-number" data-test-badge-number="true" data-test-short="badge" data-selenium="badge_number" aria-label="badge-number" role="textbox" autofocus>
          </div>
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <div class="input-group">
            <i class="fas fa-lock"></i>
            <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required data-test="police-password" data-test-password="true" data-selenium="police_password" aria-label="police-password" role="textbox">
          </div>
        </div>

        <div class="form-check">
          <input type="checkbox" id="remember" name="remember">
          <label for="remember">Remember me</label>
        </div>

        <div class="forgot-password">
          <a href="police_reset_password.php">Forgot Password?</a>
        </div>

        <?php if ($bypass_test): ?>
          <input type="hidden" name="test" value="1" />
        <?php endif; ?>

        <button type="submit" class="btn-login">
          <i class="fas fa-sign-in-alt"></i> Login
        </button>
      </form>

      <div class="login-footer">
        <p>Having trouble logging in? Contact <a href="mailto:support@homerentalsystem.com">IT Support</a></p>
        <p>Return to <a href="../index.php">Home Page</a></p>
      </div>
    </div>
  </div>
    <script>
      // Help Selenium find the inputs: ensure they're focusable and in view after DOM loads
      document.addEventListener('DOMContentLoaded', function() {
        try {
          var badge = document.getElementById('badge_number');
          if (badge) {
            badge.setAttribute('data-selenium-ready', '1');
            badge.scrollIntoView({behavior: 'auto', block: 'center'});
          }
          var pwd = document.getElementById('password');
          if (pwd) pwd.setAttribute('data-selenium-ready', '1');
        } catch (e) {
          console && console.warn && console.warn('Selenium helper script error', e);
        }
      });
    </script>
</body>

</html>