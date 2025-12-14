<?php
// Database configuration
$host = 'localhost';
$username = 'root';
$password = '';
$dbname = 'home_rental_system';

// Initialize variables
$error = '';
$success = '';
$input_username = '';

// Create database connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  // Get form data
  $input_username = trim($conn->real_escape_string($_POST['username']));
  $input_password = $_POST['password'];
  $confirm_password = $_POST['confirm_password'];
  $role = $conn->real_escape_string($_POST['role']);

  // Validate inputs
  if (empty($input_username)) {
    $error = 'Username is required!';
  } elseif (empty($input_password)) {
    $error = 'Password is required!';
  } elseif (empty($confirm_password)) {
    $error = 'Please confirm your password!';
  } elseif ($input_password !== $confirm_password) {
    $error = 'Passwords do not match!';
  } elseif (strlen($input_password) < 8) {
    $error = 'Password must be at least 8 characters!';
  } else {
    // Check if username exists
    $stmt = $conn->prepare("SELECT admin_id FROM admin WHERE username = ?");
    $stmt->bind_param("s", $input_username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
      $error = 'Username already exists!';
    } else {
      // Handle profile image upload
      $profile_image = null;
      if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $profile_image = file_get_contents($_FILES['profile_image']['tmp_name']);
      }

      // Hash password
      $password_hash = password_hash($input_password, PASSWORD_DEFAULT);

      // Set default permissions based on role
      $can_manage_tenants = ($role === 'super_admin') ? 1 : 0;
      $can_manage_homeowners = ($role === 'super_admin') ? 1 : 0;
      $can_manage_properties = 1; // All admins can manage properties
      $can_approve_properties = ($role === 'super_admin' || $role === 'content_admin') ? 1 : 0;

      // Insert into database
      $stmt = $conn->prepare("INSERT INTO admin (username, password_hash, profile_image, role, can_manage_tenants, can_manage_homeowners, can_manage_properties, can_approve_properties) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

      // Bind parameters
      $null = null; // For blob binding
      if ($profile_image) {
        $stmt->bind_param("ssbsiiii", $input_username, $password_hash, $null, $role, $can_manage_tenants, $can_manage_homeowners, $can_manage_properties, $can_approve_properties);
        $stmt->send_long_data(2, $profile_image);
      } else {
        $stmt->bind_param("ssbsiiii", $input_username, $password_hash, $null, $role, $can_manage_tenants, $can_manage_homeowners, $can_manage_properties, $can_approve_properties);
      }

      if ($stmt->execute()) {
        $success = 'Admin registered successfully!';
        $input_username = ''; // Clear form
      } else {
        $error = 'Registration failed: ' . $conn->error;
      }
    }
    $stmt->close();
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Registration</title>
  <style>
    :root {
      --primary-color: #4361ee;
      --primary-hover: #3a56d4;
      --secondary-color: #3f37c9;
      --light-color: #f8f9fa;
      --dark-color: #212529;
      --success-color: #4bb543;
      --error-color: #ff3333;
      --border-radius: 12px;
      --box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
      --transition: all 0.3s ease;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background: linear-gradient(135deg, rgb(25, 19, 126) 0%, #4361ee 100%);
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: center;
      padding: 20px;
    }

    .container {
      background: white;
      padding: 2.5rem;
      border-radius: var(--border-radius);
      box-shadow: var(--box-shadow);
      width: 100%;
      max-width: 800px;
    }

    h2 {
      text-align: center;
      color: var(--dark-color);
      margin-bottom: 1.5rem;
      font-size: 2rem;
      position: relative;
      padding-bottom: 0.5rem;
    }

    h2::after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 50%;
      transform: translateX(-50%);
      width: 80px;
      height: 4px;
      background: var(--primary-color);
      border-radius: 2px;
    }

    .form-row {
      display: flex;
      gap: 20px;
      margin-bottom: 1.5rem;
    }

    .form-col {
      flex: 1;
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    label {
      display: block;
      margin-bottom: 0.5rem;
      font-weight: 600;
      color: var(--dark-color);
    }

    input[type="text"],
    input[type="password"],
    select {
      width: 100%;
      padding: 12px 15px;
      border: 2px solid #e9ecef;
      border-radius: var(--border-radius);
      font-size: 1rem;
      transition: var(--transition);
    }

    input[type="text"]:focus,
    input[type="password"]:focus,
    select:focus {
      outline: none;
      border-color: var(--primary-color);
      box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
    }

    input[type="file"] {
      width: 100%;
      padding: 10px;
      border: 2px dashed #e9ecef;
      border-radius: var(--border-radius);
      transition: var(--transition);
    }

    input[type="file"]:hover {
      border-color: var(--primary-color);
    }

    .btn {
      background-color: rgb(26, 51, 161);
      color: white;
      padding: 14px 20px;
      border: none;
      border-radius: var(--border-radius);
      cursor: pointer;
      width: 100%;
      font-size: 1rem;
      font-weight: 600;
      transition: var(--transition);
    }

    .btn:hover {
      background-color: var(--primary-hover);
      transform: translateY(-2px);
    }

    .error {
      color: var(--error-color);
      margin-bottom: 1.5rem;
      text-align: center;
      padding: 12px;
      background-color: rgba(255, 51, 51, 0.1);
      border-radius: var(--border-radius);
      border-left: 4px solid var(--error-color);
    }

    .success {
      color: var(--success-color);
      margin-bottom: 1.5rem;
      text-align: center;
      padding: 12px;
      background-color: rgba(75, 181, 67, 0.1);
      border-radius: var(--border-radius);
      border-left: 4px solid var(--success-color);
    }

    .login-link {
      text-align: center;
      margin-top: 1.5rem;
      color: #6c757d;
    }

    .login-link a {
      color: var(--primary-color);
      text-decoration: none;
      font-weight: 600;
    }

    /* Custom select arrow */
    select {
      appearance: none;
      background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
      background-repeat: no-repeat;
      background-position: right 15px center;
      background-size: 1rem;
    }

    @media (max-width: 768px) {
      .form-row {
        flex-direction: column;
        gap: 0;
      }

      .container {
        padding: 1.5rem;
        max-width: 500px;
      }

      h2 {
        font-size: 1.5rem;
      }
    }
  </style>
</head>

<body>
  <div class="container">
    <h2>Admin Registration</h2>

    <?php if ($error): ?>
      <div class="error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" enctype="multipart/form-data">
      <div class="form-row">
        <div class="form-col">
          <div class="form-group">
            <label for="username">Username*</label>
            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($input_username); ?>" required>
          </div>

          <div class="form-group">
            <label for="password">Password*</label>
            <input type="password" id="password" name="password" required>
          </div>
        </div>

        <div class="form-col">
          <div class="form-group">
            <label for="confirm_password">Confirm Password*</label>
            <input type="password" id="confirm_password" name="confirm_password" required>
          </div>

          <div class="form-group">
            <label for="role">Role*</label>
            <select id="role" name="role" required>
              <option value="content_admin" selected>Content Admin</option>
              <option value="super_admin">Super Admin</option>
              <option value="support_admin">Support Admin</option>
            </select>
          </div>
        </div>
      </div>

      <div class="form-group">
        <label for="profile_image">Profile Image</label>
        <input type="file" id="profile_image" name="profile_image" accept="image/*">
      </div>

      <div class="form-group">
        <button type="submit" class="btn">Register</button>
      </div>
    </form>

    <div class="login-link">
      Already have an account? <a href="admin_login.php">Login here</a>
    </div>
  </div>
</body>

</html>

<?php
// Close database connection
$conn->close();
?>