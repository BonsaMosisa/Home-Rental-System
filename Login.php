<?php
session_start();

// Allow tests to bypass redirect by adding `?test=1` to the URL.
$bypass_test = isset($_GET['test']) && $_GET['test'] === '1';

// Redirect if already logged in (skip when running automated tests)
if (!$bypass_test && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
  if ($_SESSION['user_type'] === 'admin') {
    header("Location: Dashboard/admin_dashboard.php");
  } elseif ($_SESSION['user_type'] === 'homeowner') {
    header("Location: Dashboard/homeowner_dashboard.php");
  } else {
    header("Location: Dashboard/tenant_dashboard.php");
  }
  exit();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Home Rental System - Login</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet" />
  <style>
    :root {
      --primary-color: #4a6bff;
      --secondary-color: #6b8cff;
      --admin-color: #8a2be2;
      --background-color: #f9fafb;
      --border-color: rgba(0, 0, 0, 0.1);
      --shadow-color: rgba(0, 0, 0, 0.08);
    }

    body {
      font-family: "Inter", sans-serif;
      background-color: #4a6bff;
      margin: 0;
      padding: 20px;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .login-container {
      max-width: 600px;
      width: 100%;
      background: white;
      border-radius: 12px;
      overflow: hidden;
      box-shadow: 0 8px 24px var(--shadow-color);
    }

    .login-header {
      padding: 2rem;
      background: linear-gradient(135deg, #f3f4f6 0%, white 100%);
      border-bottom: 1px solid var(--border-color);
    }

    .login-header h1 {
      text-align: center;
      font-size: 1.75rem;
      color: var(--primary-color);
      margin-bottom: 0.5rem;
    }

    .login-header p {
      color: #64748b;
      text-align: center;
      font-size: 0.875rem;
      margin-top: 0;
    }

    .login-form {
      padding: 2rem;
    }

    .user-type-selector {
      display: flex;
      gap: 2px;
      margin-bottom: 1.5rem;
      border-radius: 8px;
      overflow: hidden;
    }

    .user-type {
      flex: 1;
      text-align: center;
      padding: 1rem;
      cursor: pointer;
      background: #f3f4f6;
      transition: all 0.3s ease;
      border: none;
      font-weight: 500;
      color: #374151;
    }

    .user-type:hover:not(.active) {
      background: #e5e7eb;
    }

    .user-type.active[data-type="tenant"] {
      background: var(--primary-color);
      color: white;
    }

    .user-type.active[data-type="homeowner"] {
      background: var(--secondary-color);
      color: white;
    }



    .form-group {
      margin-bottom: 1.25rem;
    }

    label {
      display: block;
      margin-bottom: 0.5rem;
      color: #374151;
      font-weight: 500;
    }

    .required {
      color: var(--primary-color);
    }

    input[type="email"],
    input[type="password"] {
      width: 94%;
      padding: 0.75rem;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      font-size: 0.875rem;
      transition: all 0.2s ease;
    }

    input:focus {
      outline: none;
      border-color: var(--primary-color);
      box-shadow: 0 0 0 2px rgba(74, 107, 255, 0.2);
    }

    .error-message {
      display: none;
      color: #ef4444;
      font-size: 0.75rem;
      margin-top: 0.25rem;
      padding-left: 0.25rem;
    }

    .forgot-password {
      display: flex;
      justify-content: flex-end;
      margin-bottom: 1.5rem;
    }

    .forgot-password a {
      color: var(--primary-color);
      font-size: 0.875rem;
      text-decoration: none;
      font-weight: 500;
      transition: color 0.2s ease;
    }

    .forgot-password a:hover {
      color: var(--secondary-color);
    }

    .btn-primary {
      width: 100%;
      padding: 1rem;
      background: var(--primary-color);
      color: white;
      border: none;
      border-radius: 6px;
      font-weight: 500;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .btn-primary:hover {
      background: var(--secondary-color);
      transform: translateY(-1px);
      box-shadow: 0 2px 8px rgba(74, 107, 255, 0.3);
    }

    .register-link {
      text-align: center;
      margin-top: 1rem;
      font-size: 0.875rem;
    }

    .register-link a {
      color: var(--primary-color);
      text-decoration: none;
      font-weight: 500;
      transition: color 0.2s ease;
    }

    .register-link a:hover {
      color: var(--secondary-color);
    }

    .error-messages {
      background-color: #fee2e2;
      color: #b91c1c;
      padding: 1rem;
      border-radius: 6px;
      margin-bottom: 1.5rem;
      border-left: 4px solid #b91c1c;
    }

    @media (max-width: 768px) {
      .user-type-selector {
        flex-direction: column;
      }

      .login-container {
        max-width: 90%;
      }
    }
  </style>
</head>

<body>
  <div class="login-container">
    <div class="login-header">
      <h1>HOME RENTAL SYSTEM</h1>
      <p>Sign in to access your account</p>
    </div>

    <?php if (isset($_SESSION['login_errors'])) : ?>
      <div class="error-messages">
        <?php foreach ($_SESSION['login_errors'] as $error) : ?>
          <p><?php echo htmlspecialchars($error); ?></p>
        <?php endforeach; ?>
        <?php unset($_SESSION['login_errors']); ?>
      </div>
    <?php endif; ?>

    <div class="login-form">
      <form id="loginForm" data-test="login-form" method="post" action="Backend/login.php">
        <div class="user-type-selector">
          <button type="button" class="user-type active" data-type="tenant" onclick="switchUserType('tenant')">
            Tenant
          </button>
          <button type="button" class="user-type" data-type="homeowner" onclick="switchUserType('homeowner')">
            Homeowner
          </button>

        </div>

        <div class="form-group" id="form-email">
          <label for="email">Email Address <span class="required">*</span></label>
          <input type="email" id="email" name="email" required autofocus data-test="email" />
          <div class="error-message">Please enter a valid email address</div>
        </div>

        <div class="form-group" id="form-password">
          <label for="password">Password <span class="required">*</span></label>
          <input type="password" id="password" name="password" required minlength="8" data-test="password" />
          <div class="error-message">Password must be at least 8 characters</div>
        </div>

        <div class="forgot-password">
          <a href="forgot-password.php">Forgot Password?</a>
        </div>

        <input type="hidden" id="user-type" name="user_type" value="tenant" />

        <button type="submit" class="btn-primary">Sign In</button>
      </form>

      <div class="register-link">
        Don't have an account? <a href="registration.php">Register here</a>
      </div>
    </div>
  </div>

  <script>
    // Ensure user_type is set based on the active button on page load
    document.addEventListener("DOMContentLoaded", () => {
      const activeButton = document.querySelector(".user-type.active");
      if (activeButton) {
        document.getElementById("user-type").value = activeButton.getAttribute("data-type");
      }
    });

    function switchUserType(type) {
      // Remove active class from all buttons
      document.querySelectorAll(".user-type").forEach((tab) => {
        tab.classList.remove("active");
      });

      // Add active class to the button with matching data-type
      const activeBtn = document.querySelector('.user-type[data-type="' + type + '"]');
      if (activeBtn) activeBtn.classList.add('active');

      // Update the hidden input value
      document.getElementById("user-type").value = type;

      // Change button color based on active type
      const btn = document.querySelector(".btn-primary");
      if (btn) {
        if (type === "tenant") {
          btn.style.backgroundColor = "var(--primary-color)";
          btn.onmouseover = function() {
            this.style.backgroundColor = "var(--secondary-color)";
          };
        } else if (type === "homeowner") {
          btn.style.backgroundColor = "var(--secondary-color)";
          btn.onmouseover = function() {
            this.style.backgroundColor = "#5a7dff";
          };
        }
      }
    }

    document.getElementById("loginForm").addEventListener("submit", function(e) {
      let isValid = true;

      const email = document.getElementById("email");
      if (!email.value || !/^\S+@\S+\.\S+$/.test(email.value)) {
        email.nextElementSibling.style.display = "block";
        isValid = false;
      } else {
        email.nextElementSibling.style.display = "none";
      }

      const password = document.getElementById("password");
      if (!password.value || password.value.length < 8) {
        password.nextElementSibling.style.display = "block";
        isValid = false;
      } else {
        password.nextElementSibling.style.display = "none";
      }

      if (!isValid) {
        e.preventDefault();
      }
    });
  </script>
</body>

</html>