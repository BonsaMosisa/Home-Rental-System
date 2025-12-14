<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'admin') {
  header("Location: admin_login.php");
  exit();
}

// Check if the logged-in admin is a super admin
if (!isset($_SESSION['is_super_admin']) || $_SESSION['is_super_admin'] != 1) {
  $_SESSION['error_message'] = "You do not have permission to access this page. Only super admins can register new admins.";
  header("Location: admin_dashboard.php");
  exit();
}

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

// Function to log admin activity
function logAdminActivity($conn, $admin_id, $action, $details)
{
  $ip_address = $_SERVER['REMOTE_ADDR'];

  $stmt = $conn->prepare("INSERT INTO admin_activity_logs (admin_id, action, details, ip_address, action_time) 
                           VALUES (?, ?, ?, ?, NOW())");
  $stmt->bind_param("isss", $admin_id, $action, $details, $ip_address);
  $stmt->execute();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Get form data
  $username = trim($_POST['username']);
  $email = trim($_POST['email']);
  $first_name = trim($_POST['first_name']);
  $last_name = trim($_POST['last_name']);
  $phone = trim($_POST['phone']);
  $password = $_POST['password'];
  $confirm_password = $_POST['confirm_password'];
  $is_super_admin = isset($_POST['is_super_admin']) ? 1 : 0;
  $status = $_POST['status'];
  $permissions = isset($_POST['permissions']) ? $_POST['permissions'] : [];

  // Validate form data
  $errors = [];

  if (empty($username)) {
    $errors[] = "Username is required";
  } else {
    // Check if username already exists
    $stmt = $conn->prepare("SELECT id FROM admins WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
      $errors[] = "Username already exists";
    }
  }

  if (empty($email)) {
    $errors[] = "Email is required";
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Invalid email format";
  } else {
    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM admins WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
      $errors[] = "Email already exists";
    }
  }

  if (empty($first_name)) {
    $errors[] = "First name is required";
  }

  if (empty($last_name)) {
    $errors[] = "Last name is required";
  }

  if (empty($phone)) {
    $errors[] = "Phone number is required";
  }

  if (empty($password)) {
    $errors[] = "Password is required";
  } elseif (strlen($password) < 8) {
    $errors[] = "Password must be at least 8 characters long";
  }

  if ($password !== $confirm_password) {
    $errors[] = "Passwords do not match";
  }

  // If no errors, insert new admin
  if (empty($errors)) {
    // Hash password
    $password_hash = password_hash($password, PASSWORD_DEFAULT);

    // Prepare permissions
    $can_manage_tenants = in_array('manage_tenants', $permissions) ? 1 : 0;
    $can_manage_homeowners = in_array('manage_homeowners', $permissions) ? 1 : 0;
    $can_manage_properties = in_array('manage_properties', $permissions) ? 1 : 0;
    $can_approve_properties = in_array('approve_properties', $permissions) ? 1 : 0;

    // Insert new admin
    $stmt = $conn->prepare("INSERT INTO admins (username, password, email, first_name, last_name, phone, is_super_admin, status, created_by, created_at) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("ssssssssi", $username, $password_hash, $email, $first_name, $last_name, $phone, $is_super_admin, $status, $_SESSION['admin_id']);

    if ($stmt->execute()) {
      $new_admin_id = $conn->insert_id;

      // Insert admin permissions
      $stmt = $conn->prepare("INSERT INTO admin_permissions (admin_id, can_manage_tenants, can_manage_homeowners, can_manage_properties, can_approve_properties) 
                                   VALUES (?, ?, ?, ?, ?)");
      $stmt->bind_param("iiiii", $new_admin_id, $can_manage_tenants, $can_manage_homeowners, $can_manage_properties, $can_approve_properties);
      $stmt->execute();

      // Log the activity
      $details = "Created new admin account for $first_name $last_name ($username)";
      logAdminActivity($conn, $_SESSION['admin_id'], 'CREATE_ADMIN', $details);

      $_SESSION['success_message'] = "Admin account created successfully.";
      header("Location: manage_admins.php");
      exit();
    } else {
      $errors[] = "Error creating admin account: " . $conn->error;
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register New Admin - Home Rental System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    /* Dashboard Styles */
    :root {
      --primary-color: #2c3e50;
      --secondary-color: #6c757d;
      --success-color: #28a745;
      --danger-color: #dc3545;
      --warning-color: #ffc107;
      --info-color: #17a2b8;
      --light-color: #f8f9fa;
      --dark-color: #343a40;
      --white-color: #ffffff;
      --sidebar-width: 250px;
      --sidebar-collapsed-width: 70px;
      --header-height: 60px;
      --border-color: #e9ecef;
      --box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
      --transition-speed: 0.3s;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
      background-color: #f5f7fb;
      color: #333;
      line-height: 1.6;
    }

    a {
      text-decoration: none;
      color: inherit;
    }

    ul {
      list-style: none;
    }

    /* Dashboard Container */
    .dashboard-container {
      display: flex;
      min-height: 100vh;
      position: relative;
    }

    /* Sidebar */
    .sidebar {
      width: var(--sidebar-width);
      background-color: var(--dark-color);
      height: 100vh;
      position: fixed;
      top: 0;
      left: 0;
      z-index: 100;
      transition: width var(--transition-speed) ease;
      box-shadow: var(--box-shadow);
      overflow-y: auto;
      color: var(--light-color);
    }

    .sidebar-header {
      height: var(--header-height);
      display: flex;
      align-items: center;
      padding: 0 20px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }

    .logo {
      display: flex;
      align-items: center;
      font-weight: 700;
      font-size: 1.2rem;
      color: var(--white-color);
    }

    .logo i {
      margin-right: 10px;
      font-size: 1.5rem;
    }

    .sidebar-menu {
      padding: 20px 0;
    }

    .sidebar-menu ul li {
      margin-bottom: 5px;
    }

    .sidebar-menu ul li a {
      display: flex;
      align-items: center;
      padding: 12px 20px;
      color: rgba(255, 255, 255, 0.7);
      transition: all 0.3s ease;
    }

    .sidebar-menu ul li a i {
      font-size: 1.2rem;
      margin-right: 10px;
      width: 20px;
      text-align: center;
    }

    .sidebar-menu ul li a:hover {
      background-color: rgba(255, 255, 255, 0.1);
      color: var(--white-color);
    }

    .sidebar-menu ul li.active a {
      background-color: rgba(255, 255, 255, 0.1);
      color: var(--white-color);
      border-left: 3px solid var(--white-color);
    }

    /* Main Content */
    .main-content {
      flex: 1;
      margin-left: var(--sidebar-width);
      transition: margin-left var(--transition-speed) ease;
    }

    /* Top Navbar */
    .top-navbar {
      height: var(--header-height);
      background-color: var(--white-color);
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 20px;
      box-shadow: var(--box-shadow);
      position: sticky;
      top: 0;
      z-index: 99;
    }

    .hamburger {
      display: none;
      cursor: pointer;
      font-size: 1.2rem;
    }

    .user-info {
      display: flex;
      align-items: center;
    }

    .notification {
      position: relative;
      margin-right: 20px;
      cursor: pointer;
    }

    .notification i {
      font-size: 1.2rem;
      color: var(--secondary-color);
    }

    .badge {
      position: absolute;
      top: -5px;
      right: -5px;
      background-color: var(--danger-color);
      color: var(--white-color);
      border-radius: 50%;
      width: 18px;
      height: 18px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 0.7rem;
    }

    .user {
      display: flex;
      align-items: center;
      cursor: pointer;
    }

    .user img {
      width: 35px;
      height: 35px;
      border-radius: 50%;
      margin-right: 10px;
      object-fit: cover;
    }

    /* Dashboard Content */
    .dashboard-content {
      padding: 20px;
    }

    .page-header {
      margin-bottom: 20px;
    }

    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark-color);
      margin-bottom: 5px;
    }

    .page-header p {
      color: var(--secondary-color);
    }

    /* Alert Messages */
    .alert {
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
    }

    .alert i {
      margin-right: 10px;
      font-size: 1.2rem;
    }

    .alert-success {
      background-color: rgba(40, 167, 69, 0.1);
      border-left: 4px solid var(--success-color);
      color: var(--success-color);
    }

    .alert-danger {
      background-color: rgba(220, 53, 69, 0.1);
      border-left: 4px solid var(--danger-color);
      color: var(--danger-color);
    }

    /* Form Styles */
    .form-container {
      background-color: var(--white-color);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      padding: 20px;
      margin-bottom: 20px;
    }

    .form-section {
      margin-bottom: 20px;
    }

    .form-section h2 {
      font-size: 1.2rem;
      color: var(--dark-color);
      margin-bottom: 15px;
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border-color);
    }

    .form-row {
      display: flex;
      flex-wrap: wrap;
      margin: -10px;
    }

    .form-group {
      flex: 1;
      min-width: 250px;
      padding: 10px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
      color: var(--dark-color);
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid var(--border-color);
      border-radius: 4px;
      font-size: 0.9rem;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
      outline: none;
      border-color: var(--primary-color);
      box-shadow: 0 0 0 2px rgba(44, 62, 80, 0.1);
    }

    .form-group .help-text {
      font-size: 0.8rem;
      color: var(--secondary-color);
      margin-top: 5px;
    }

    .form-group .error-text {
      font-size: 0.8rem;
      color: var(--danger-color);
      margin-top: 5px;
    }

    .checkbox-group {
      margin-top: 10px;
    }

    .checkbox-item {
      display: flex;
      align-items: center;
      margin-bottom: 10px;
    }

    .checkbox-item input[type="checkbox"] {
      width: auto;
      margin-right: 10px;
    }

    .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      margin-top: 20px;
      padding-top: 20px;
      border-top: 1px solid var(--border-color);
    }

    /* Buttons */
    .btn {
      padding: 10px 15px;
      border-radius: 4px;
      font-size: 0.9rem;
      font-weight: 500;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.3s ease;
      border: none;
    }

    .btn i {
      margin-right: 5px;
    }

    .btn-primary {
      background-color: var(--primary-color);
      color: var(--white-color);
    }

    .btn-primary:hover {
      background-color: #1a252f;
    }

    .btn-success {
      background-color: var(--success-color);
      color: var(--white-color);
    }

    .btn-success:hover {
      background-color: #218838;
    }

    .btn-danger {
      background-color: var(--danger-color);
      color: var(--white-color);
    }

    .btn-danger:hover {
      background-color: #c82333;
    }

    .btn-warning {
      background-color: var(--warning-color);
      color: #212529;
    }

    .btn-warning:hover {
      background-color: #e0a800;
    }

    .btn-secondary {
      background-color: var(--secondary-color);
      color: var(--white-color);
    }

    .btn-secondary:hover {
      background-color: #5a6268;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .hamburger {
        display: block;
      }

      .sidebar {
        transform: translateX(-100%);
        transition: transform var(--transition-speed) ease;
      }

      .sidebar.active {
        transform: translateX(0);
      }

      .main-content {
        margin-left: 0;
      }

      .form-group {
        min-width: 100%;
      }
    }

    @media (min-width: 769px) {
      .sidebar-collapsed .sidebar {
        width: var(--sidebar-collapsed-width);
      }

      .sidebar-collapsed .logo span,
      .sidebar-collapsed .sidebar-menu ul li a span {
        display: none;
      }

      .sidebar-collapsed .sidebar-menu ul li a {
        justify-content: center;
        padding: 12px;
      }

      .sidebar-collapsed .sidebar-menu ul li a i {
        margin-right: 0;
      }

      .sidebar-collapsed .main-content {
        margin-left: var(--sidebar-collapsed-width);
      }
    }
  </style>
</head>

<body>
  <div class="dashboard-container">
    <!-- Sidebar -->
    <div class="sidebar">
      <div class="sidebar-header">
        <div class="logo">
          <i class="fas fa-user-shield"></i>
          <span>Admin Panel</span>
        </div>
      </div>

      <div class="sidebar-menu">
        <ul>
          <li>
            <a href="admin_dashboard.php">
              <i class="fas fa-tachometer-alt"></i>
              <span>Dashboard</span>
            </a>
          </li>
          <li>
            <a href="manage_properties.php">
              <i class="fas fa-home"></i>
              <span>Properties</span>
            </a>
          </li>
          <li>
            <a href="manage_tenants.php">
              <i class="fas fa-users"></i>
              <span>Tenants</span>
            </a>
          </li>
          <li>
            <a href="manage_homeowners.php">
              <i class="fas fa-user-tie"></i>
              <span>Homeowners</span>
            </a>
          </li>
          <li>
            <a href="manage_police.php">
              <i class="fas fa-shield-alt"></i>
              <span>Police Officers</span>
            </a>
          </li>
          <li class="active">
            <a href="admin_register.php">
              <i class="fas fa-user-plus"></i>
              <span>Add Admin</span>
            </a>
          </li>
          <li>
            <a href="rental_reports.php">
              <i class="fas fa-chart-bar"></i>
              <span>Reports</span>
            </a>
          </li>

          <li>
            <a href="logout.php">
              <i class="fas fa-sign-out-alt"></i>
              <span>Logout</span>
            </a>
          </li>
        </ul>
      </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
      <!-- Top Navigation -->
      <div class="top-navbar">
        <div class="hamburger">
          <i class="fas fa-bars" id="menu-toggle"></i>
        </div>

        <div class="user-info">
          <div class="user">
            <img src="Images/admin-default.png" alt="Admin">
            <span><?= htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Register New Admin</h1>
          <p>Create a new administrator account for the Home Rental System.</p>
        </div>

        <?php if (isset($errors) && !empty($errors)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <div>
              <strong>Please fix the following errors:</strong>
              <ul style="margin-top: 5px; margin-bottom: 0;">
                <?php foreach ($errors as $error): ?>
                  <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <div class="form-container">
          <form method="post" action="">
            <div class="form-section">
              <h2>Account Information</h2>
              <div class="form-row">
                <div class="form-group">
                  <label for="username">Username <span style="color: var(--danger-color);">*</span></label>
                  <input type="text" id="username" name="username" value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>" required>
                  <div class="help-text">Username must be unique and will be used for login.</div>
                </div>
                <div class="form-group">
                  <label for="email">Email <span style="color: var(--danger-color);">*</span></label>
                  <input type="email" id="email" name="email" value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required>
                </div>
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label for="password">Password <span style="color: var(--danger-color);">*</span></label>
                  <input type="password" id="password" name="password" required>
                  <div class="help-text">Password must be at least 8 characters long.</div>
                </div>
                <div class="form-group">
                  <label for="confirm_password">Confirm Password <span style="color: var(--danger-color);">*</span></label>
                  <input type="password" id="confirm_password" name="confirm_password" required>
                </div>
              </div>
            </div>

            <div class="form-section">
              <h2>Personal Information</h2>
              <div class="form-row">
                <div class="form-group">
                  <label for="first_name">First Name <span style="color: var(--danger-color);">*</span></label>
                  <input type="text" id="first_name" name="first_name" value="<?= isset($_POST['first_name']) ? htmlspecialchars($_POST['first_name']) : '' ?>" required>
                </div>
                <div class="form-group">
                  <label for="last_name">Last Name <span style="color: var(--danger-color);">*</span></label>
                  <input type="text" id="last_name" name="last_name" value="<?= isset($_POST['last_name']) ? htmlspecialchars($_POST['last_name']) : '' ?>" required>
                </div>
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label for="phone">Phone Number <span style="color: var(--danger-color);">*</span></label>
                  <input type="tel" id="phone" name="phone" value="<?= isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : '' ?>" required>
                </div>
              </div>
            </div>

            <div class="form-section">
              <h2>Admin Permissions</h2>
              <div class="form-row">
                <div class="form-group">
                  <label for="status">Status <span style="color: var(--danger-color);">*</span></label>
                  <select id="status" name="status" required>
                    <option value="active" <?= isset($_POST['status']) && $_POST['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= isset($_POST['status']) && $_POST['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                  </select>
                </div>
                <div class="form-group">
                  <label>Admin Type</label>
                  <div class="checkbox-item">
                    <input type="checkbox" id="is_super_admin" name="is_super_admin" value="1" <?= isset($_POST['is_super_admin']) ? 'checked' : '' ?>>
                    <label for="is_super_admin">Super Admin (has all permissions)</label>
                  </div>
                  <div class="help-text">Super admins have full access to all system features, including adding new admins.</div>
                </div>
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label>Permissions</label>
                  <div class="checkbox-group">
                    <div class="checkbox-item">
                      <input type="checkbox" id="manage_tenants" name="permissions[]" value="manage_tenants" <?= isset($_POST['permissions']) && in_array('manage_tenants', $_POST['permissions']) ? 'checked' : '' ?>>
                      <label for="manage_tenants">Manage Tenants</label>
                    </div>
                    <div class="checkbox-item">
                      <input type="checkbox" id="manage_homeowners" name="permissions[]" value="manage_homeowners" <?= isset($_POST['permissions']) && in_array('manage_homeowners', $_POST['permissions']) ? 'checked' : '' ?>>
                      <label for="manage_homeowners">Manage Homeowners</label>
                    </div>
                    <div class="checkbox-item">
                      <input type="checkbox" id="manage_properties" name="permissions[]" value="manage_properties" <?= isset($_POST['permissions']) && in_array('manage_properties', $_POST['permissions']) ? 'checked' : '' ?>>
                      <label for="manage_properties">Manage Properties</label>
                    </div>
                    <div class="checkbox-item">
                      <input type="checkbox" id="approve_properties" name="permissions[]" value="approve_properties" <?= isset($_POST['permissions']) && in_array('approve_properties', $_POST['permissions']) ? 'checked' : '' ?>>
                      <label for="approve_properties">Approve Properties</label>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="form-actions">
              <a href="manage_admins.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Cancel
              </a>
              <button type="submit" class="btn btn-primary">
                <i class="fas fa-user-plus"></i> Register Admin
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar
    document.getElementById('menu-toggle').addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Responsive behavior
    function checkWidth() {
      if (window.innerWidth < 768) {
        document.querySelector('.sidebar').classList.remove('active');
      }
    }

    // Initial check
    checkWidth();

    // Check on resize
    window.addEventListener('resize', checkWidth);

    // Toggle super admin checkbox
    document.getElementById('is_super_admin').addEventListener('change', function() {
      const permissionCheckboxes = document.querySelectorAll('input[name="permissions[]"]');
      permissionCheckboxes.forEach(checkbox => {
        checkbox.disabled = this.checked;
        if (this.checked) {
          checkbox.checked = true;
        }
      });
    });

    // Check if super admin is already checked on page load
    window.addEventListener('load', function() {
      const superAdminCheckbox = document.getElementById('is_super_admin');
      if (superAdminCheckbox.checked) {
        const permissionCheckboxes = document.querySelectorAll('input[name="permissions[]"]');
        permissionCheckboxes.forEach(checkbox => {
          checkbox.disabled = true;
          checkbox.checked = true;
        });
      }
    });
  </script>
</body>

</html>