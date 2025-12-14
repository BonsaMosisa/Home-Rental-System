<?php
session_start();

// Check if this is an image request
if (isset($_GET['get_photo']) && isset($_GET['id'])) {
  // Database connection for image request
  $servername = "localhost";
  $username = "root";
  $password = "";
  $dbname = "home_rental_system";

  // Create connection
  $conn = new mysqli($servername, $username, $password, $dbname);

  // Check connection
  if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
  }

  $homeowner_id = intval($_GET['id']);

  // Get the photo from database
  $stmt = $conn->prepare("SELECT photo FROM homeowners WHERE homeowner_id = ?");
  $stmt->bind_param("i", $homeowner_id);
  $stmt->execute();
  $stmt->store_result();

  if ($stmt->num_rows === 0) {
    header("HTTP/1.0 404 Not Found");
    exit;
  }

  $stmt->bind_result($photo);
  $stmt->fetch();

  // Output the image with proper headers
  header("Content-Type: image/jpeg");
  echo $photo;
  exit;
}

// Regular profile page processing starts here
// Check if user is logged in and is a homeowner
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'homeowner') {
  header("Location: login.php");
  exit();
}

// Database connection - directly included instead of requiring db_connection.php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "home_rental_system";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Get homeowner information
$homeowner_id = $_SESSION['homeowner_id'];
$stmt = $conn->prepare("SELECT * FROM homeowners WHERE homeowner_id = ?");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$result = $stmt->get_result();
$homeowner = $result->fetch_assoc();

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
  $first_name = $_POST['first_name'];
  $last_name = $_POST['last_name'];
  $phone = $_POST['phone'];
  $email = $_POST['email'];
  $region = $_POST['region'];
  $city = $_POST['city'];
  $subcity = $_POST['subcity'] ?? null;
  $kebele = $_POST['kebele'] ?? null;
  $detailed_address = $_POST['detailed_address'];

  // Check if email is already taken by another user
  $check_stmt = $conn->prepare("SELECT homeowner_id FROM homeowners WHERE email = ? AND homeowner_id != ?");
  $check_stmt->bind_param("si", $email, $homeowner_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows > 0) {
    $update_error = "Email address is already in use by another account.";
  } else {
    // Update profile
    $update_stmt = $conn->prepare("UPDATE homeowners SET 
                                  first_name = ?, 
                                  last_name = ?, 
                                  phone = ?, 
                                  email = ?, 
                                  region = ?, 
                                  city = ?, 
                                  subcity = ?, 
                                  kebele = ?, 
                                  detailed_address = ? 
                                  WHERE homeowner_id = ?");
    $update_stmt->bind_param(
      "sssssssssi",
      $first_name,
      $last_name,
      $phone,
      $email,
      $region,
      $city,
      $subcity,
      $kebele,
      $detailed_address,
      $homeowner_id
    );

    if ($update_stmt->execute()) {
      $update_success = true;

      // Update session variables
      $_SESSION['user_name'] = $first_name . ' ' . $last_name;
      $_SESSION['user_email'] = $email;

      // Refresh homeowner data
      $stmt->execute();
      $result = $stmt->get_result();
      $homeowner = $result->fetch_assoc();
    } else {
      $update_error = "Failed to update profile. Please try again.";
    }
  }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
  $current_password = $_POST['current_password'];
  $new_password = $_POST['new_password'];
  $confirm_password = $_POST['confirm_password'];

  // Verify current password
  if (!password_verify($current_password, $homeowner['password_hash'])) {
    $password_error = "Current password is incorrect.";
  } elseif ($new_password !== $confirm_password) {
    $password_error = "New passwords do not match.";
  } elseif (strlen($new_password) < 8) {
    $password_error = "New password must be at least 8 characters long.";
  } else {
    // Hash new password
    $password_hash = password_hash($new_password, PASSWORD_BCRYPT);

    // Update password
    $update_stmt = $conn->prepare("UPDATE homeowners SET password_hash = ? WHERE homeowner_id = ?");
    $update_stmt->bind_param("si", $password_hash, $homeowner_id);

    if ($update_stmt->execute()) {
      $password_success = true;
    } else {
      $password_error = "Failed to update password. Please try again.";
    }
  }
}

// Handle profile photo upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_photo'])) {
  if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
    $file_type = $_FILES['photo']['type'];

    if (!in_array($file_type, $allowed_types)) {
      $photo_error = "Only JPG, PNG, and GIF images are allowed.";
    } elseif ($_FILES['photo']['size'] > 5 * 1024 * 1024) { // 5MB limit
      $photo_error = "Image size should not exceed 5MB.";
    } else {
      // Read the image file content
      $photo_data = file_get_contents($_FILES['photo']['tmp_name']);

      // Create a prepared statement
      $update_stmt = $conn->prepare("UPDATE homeowners SET photo = ? WHERE homeowner_id = ?");

      // Need to use "b" parameter for BLOB data
      $null = NULL;
      $update_stmt->bind_param("bi", $null, $homeowner_id);

      // We need to send the data using send_long_data for BLOB
      $update_stmt->send_long_data(0, $photo_data);

      if ($update_stmt->execute()) {
        $photo_success = true;

        // Refresh homeowner data
        $stmt->execute();
        $result = $stmt->get_result();
        $homeowner = $result->fetch_assoc();
      } else {
        $photo_error = "Failed to upload photo: " . $conn->error;
      }
    }
  } else {
    $photo_error = "Please select a photo to upload.";
  }
}

// Check if homeowner has a photo
$has_photo = !empty($homeowner['photo']);

// Generate a cache-busting parameter for images
$cache_buster = time();
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile - Homeowner Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    /* Dashboard Styles */
    :root {
      --primary-color: #4a6cf7;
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
      background-color: var(--white-color);
      border-right: 1px solid var(--border-color);
      height: 100vh;
      position: fixed;
      top: 0;
      left: 0;
      z-index: 100;
      transition: width var(--transition-speed) ease;
      box-shadow: var(--box-shadow);
      overflow-y: auto;
    }

    .sidebar-header {
      height: var(--header-height);
      display: flex;
      align-items: center;
      padding: 0 20px;
      border-bottom: 1px solid var(--border-color);
    }

    .logo {
      display: flex;
      align-items: center;
      font-weight: 700;
      font-size: 1.2rem;
      color: var(--primary-color);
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
      color: var(--secondary-color);
      transition: all 0.3s ease;
    }

    .sidebar-menu ul li a i {
      font-size: 1.2rem;
      margin-right: 10px;
      width: 20px;
      text-align: center;
    }

    .sidebar-menu ul li a:hover {
      background-color: rgba(74, 108, 247, 0.1);
      color: var(--primary-color);
    }

    .sidebar-menu ul li.active a {
      background-color: rgba(74, 108, 247, 0.1);
      color: var(--primary-color);
      border-left: 3px solid var(--primary-color);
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

    /* Buttons */
    .btn-primary {
      background-color: var(--primary-color);
      color: var(--white-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      transition: background-color 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-primary i {
      margin-right: 5px;
    }

    .btn-primary:hover {
      background-color: #3a5bd9;
    }

    /* Additional styles for profile page */
    .profile-section {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 30px;
    }

    .profile-header {
      display: flex;
      align-items: center;
      margin-bottom: 20px;
    }

    .profile-photo {
      width: 100px;
      height: 100px;
      border-radius: 50%;
      overflow: hidden;
      margin-right: 20px;
      background-color: #f0f0f0;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .profile-photo img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .profile-photo i {
      font-size: 3rem;
      color: var(--secondary-color);
    }

    .profile-info h2 {
      margin-bottom: 5px;
    }

    .profile-info p {
      color: var(--secondary-color);
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 20px;
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-control {
      width: 100%;
      padding: 10px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
    }

    .form-actions {
      margin-top: 20px;
    }

    .tabs {
      display: flex;
      border-bottom: 1px solid var(--border-color);
      margin-bottom: 20px;
    }

    .tab {
      padding: 10px 20px;
      cursor: pointer;
      border-bottom: 2px solid transparent;
      font-weight: 500;
    }

    .tab.active {
      border-bottom-color: var(--primary-color);
      color: var(--primary-color);
    }

    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
    }

    .photo-upload-form {
      display: flex;
      align-items: center;
      gap: 20px;
      margin-top: 20px;
    }

    .file-input-wrapper {
      position: relative;
      overflow: hidden;
      display: inline-block;
    }

    .file-input-wrapper input[type=file] {
      position: absolute;
      left: 0;
      top: 0;
      opacity: 0;
      width: 100%;
      height: 100%;
      cursor: pointer;
    }

    .file-input-button {
      background-color: var(--light-color);
      color: var(--dark-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-block;
      cursor: pointer;
    }

    .file-name {
      margin-left: 10px;
      font-size: 0.9rem;
      color: var(--secondary-color);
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

      .profile-header {
        flex-direction: column;
        text-align: center;
      }

      .profile-photo {
        margin-right: 0;
        margin-bottom: 15px;
      }

      .form-grid {
        grid-template-columns: 1fr;
      }

      .photo-upload-form {
        flex-direction: column;
        align-items: flex-start;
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
          <i class="fas fa-home"></i>
          <span>Home Rental</span>
        </div>
      </div>

      <div class="sidebar-menu">
        <ul>
          <li>
            <a href="homeowner_dashboard.php">
              <i class="fas fa-tachometer-alt"></i>
              <span>Dashboard</span>
            </a>
          </li>
          <li>
            <a href="upload_property.php">
              <i class="fas fa-plus-circle"></i>
              <span>Add Property</span>
            </a>
          </li>
          <li>
            <a href="manage_properties_homeowner.php">
              <i class="fas fa-list"></i>
              <span>My Properties</span>
            </a>
          </li>
          <li>
            <a href="rental_requests.php">
              <i class="fas fa-envelope"></i>
              <span>Rental Requests</span>
            </a>
          </li>
          <li class="active">
            <a href="profile.php">
              <i class="fas fa-user"></i>
              <span>My Profile</span>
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
            <?php if ($has_photo): ?>
              <img src="profile.php?get_photo=1&id=<?= $homeowner_id ?>&cb=<?= $cache_buster ?>" alt="User">
            <?php else: ?>
              <img src="images/default-user.png" alt="User">
            <?php endif; ?>
            <span><?= htmlspecialchars($_SESSION['user_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>My Profile</h1>
          <p>View and update your profile information</p>
        </div>

        <div class="profile-section">
          <div class="profile-header">
            <div class="profile-photo">
              <?php if ($has_photo): ?>
                <img src="profile.php?get_photo=1&id=<?= $homeowner_id ?>&cb=<?= $cache_buster ?>" alt="Profile Photo">
              <?php else: ?>
                <i class="fas fa-user"></i>
              <?php endif; ?>
            </div>
            <div class="profile-info">
              <h2><?= htmlspecialchars($homeowner['first_name'] . ' ' . $homeowner['last_name']) ?></h2>
              <p><?= htmlspecialchars($homeowner['email']) ?></p>
              <p><i class="fas fa-phone"></i> <?= htmlspecialchars($homeowner['phone']) ?></p>
            </div>
          </div>

          <!-- Tabs -->
          <div class="tabs">
            <div class="tab active" data-tab="profile">Profile Information</div>
            <div class="tab" data-tab="password">Change Password</div>
            <div class="tab" data-tab="photo">Profile Photo</div>
          </div>

          <!-- Profile Tab -->
          <div class="tab-content active" id="profile-tab">
            <?php if (isset($update_success)): ?>
              <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> Profile updated successfully.
              </div>
            <?php endif; ?>

            <?php if (isset($update_error)): ?>
              <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= $update_error ?>
              </div>
            <?php endif; ?>

            <form method="post">
              <div class="form-grid">
                <div class="form-group">
                  <label for="first_name">First Name</label>
                  <input type="text" id="first_name" name="first_name" class="form-control" value="<?= htmlspecialchars($homeowner['first_name']) ?>" required>
                </div>

                <div class="form-group">
                  <label for="last_name">Last Name</label>
                  <input type="text" id="last_name" name="last_name" class="form-control" value="<?= htmlspecialchars($homeowner['last_name']) ?>" required>
                </div>

                <div class="form-group">
                  <label for="email">Email</label>
                  <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($homeowner['email']) ?>" required>
                </div>

                <div class="form-group">
                  <label for="phone">Phone</label>
                  <input type="tel" id="phone" name="phone" class="form-control" value="<?= htmlspecialchars($homeowner['phone']) ?>" required>
                </div>

                <div class="form-group">
                  <label for="region">Region</label>
                  <input type="text" id="region" name="region" class="form-control" value="<?= htmlspecialchars($homeowner['region']) ?>" required>
                </div>

                <div class="form-group">
                  <label for="city">City</label>
                  <input type="text" id="city" name="city" class="form-control" value="<?= htmlspecialchars($homeowner['city']) ?>" required>
                </div>

                <div class="form-group">
                  <label for="subcity">Subcity</label>
                  <input type="text" id="subcity" name="subcity" class="form-control" value="<?= htmlspecialchars($homeowner['subcity'] ?? '') ?>">
                </div>

                <div class="form-group">
                  <label for="kebele">Kebele</label>
                  <input type="text" id="kebele" name="kebele" class="form-control" value="<?= htmlspecialchars($homeowner['kebele'] ?? '') ?>">
                </div>
              </div>

              <div class="form-group">
                <label for="detailed_address">Detailed Address</label>
                <textarea id="detailed_address" name="detailed_address" class="form-control" rows="3" required><?= htmlspecialchars($homeowner['detailed_address']) ?></textarea>
              </div>

              <div class="form-actions">
                <button type="submit" name="update_profile" class="btn-primary">
                  <i class="fas fa-save"></i> Save Changes
                </button>
              </div>
            </form>
          </div>

          <!-- Password Tab -->
          <div class="tab-content" id="password-tab">
            <?php if (isset($password_success)): ?>
              <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> Password changed successfully.
              </div>
            <?php endif; ?>

            <?php if (isset($password_error)): ?>
              <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= $password_error ?>
              </div>
            <?php endif; ?>

            <form method="post">
              <div class="form-group">
                <label for="current_password">Current Password</label>
                <input type="password" id="current_password" name="current_password" class="form-control" required>
              </div>

              <div class="form-group">
                <label for="new_password">New Password</label>
                <input type="password" id="new_password" name="new_password" class="form-control" required>
              </div>

              <div class="form-group">
                <label for="confirm_password">Confirm New Password</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
              </div>

              <div class="form-actions">
                <button type="submit" name="change_password" class="btn-primary">
                  <i class="fas fa-key"></i> Change Password
                </button>
              </div>
            </form>
          </div>

          <!-- Photo Tab -->
          <div class="tab-content" id="photo-tab">
            <?php if (isset($photo_success)): ?>
              <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> Profile photo updated successfully.
              </div>
            <?php endif; ?>

            <?php if (isset($photo_error)): ?>
              <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= $photo_error ?>
              </div>
            <?php endif; ?>

            <div class="current-photo">
              <h3>Current Profile Photo</h3>
              <div class="profile-photo" style="margin-top: 10px;">
                <?php if ($has_photo): ?>
                  <img src="profile.php?get_photo=1&id=<?= $homeowner_id ?>&cb=<?= $cache_buster ?>" alt="Profile Photo">
                <?php else: ?>
                  <i class="fas fa-user"></i>
                  <p>No photo uploaded</p>
                <?php endif; ?>
              </div>
            </div>

            <form method="post" enctype="multipart/form-data" class="photo-upload-form">
              <div class="file-input-wrapper">
                <div class="file-input-button">
                  <i class="fas fa-upload"></i> Choose Photo
                </div>
                <input type="file" name="photo" id="photo" accept="image/*" onchange="updateFileName(this)">
              </div>
              <span id="file-name" class="file-name">No file chosen</span>
              <button type="submit" name="upload_photo" class="btn-primary">
                <i class="fas fa-save"></i> Upload Photo
              </button>
            </form>
          </div>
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

    // Tab switching
    document.querySelectorAll('.tab').forEach(tab => {
      tab.addEventListener('click', function() {
        // Remove active class from all tabs
        document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));

        // Add active class to clicked tab
        this.classList.add('active');
        document.getElementById(this.dataset.tab + '-tab').classList.add('active');
      });
    });

    // Update file name when selecting a file
    function updateFileName(input) {
      const fileName = input.files[0] ? input.files[0].name : 'No file chosen';
      document.getElementById('file-name').textContent = fileName;
    }
  </script>
</body>

</html>