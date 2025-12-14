<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: Login.php");
  exit();
}

// Get user type and ID
$user_type = $_SESSION['user_type'];
$user_id = $user_type === 'tenant' ? $_SESSION['tenant_id'] : $_SESSION['homeowner_id'];

// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);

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

// Get user information
if ($user_type === 'tenant') {
  $stmt = $conn->prepare("SELECT first_name, last_name, email, phone, photo FROM tenants WHERE tenant_id = ?");
} else {
  $stmt = $conn->prepare("SELECT first_name, last_name, email, phone, photo FROM homeowners WHERE homeowner_id = ?");
}

$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $page_title ?? 'Dashboard - Home Rental System' ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css?v=1.1">
  <?php if (isset($additional_css)): ?>
    <?= $additional_css ?>
  <?php endif; ?>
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
      width: 15px;
      height: 15px;
      font-size: 0.7rem;
      display: flex;
      align-items: center;
      justify-content: center;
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

    /* Responsive */
    @media (max-width: 768px) {
      .hamburger {
        display: block;
      }

      .sidebar {
        transform: translateX(-100%);
      }

      .sidebar.active {
        transform: translateX(0);
      }

      .main-content {
        margin-left: 0;
      }

      .dashboard-container.sidebar-collapsed .sidebar {
        transform: translateX(0);
        width: 100%;
      }
    }

    /* Sidebar Collapsed State */
    .dashboard-container.sidebar-collapsed .sidebar {
      width: var(--sidebar-collapsed-width);
    }

    .dashboard-container.sidebar-collapsed .logo span,
    .dashboard-container.sidebar-collapsed .sidebar-menu ul li a span {
      display: none;
    }

    .dashboard-container.sidebar-collapsed .main-content {
      margin-left: var(--sidebar-collapsed-width);
    }

    .dashboard-container.sidebar-collapsed .sidebar-menu ul li a {
      padding: 15px 0;
      justify-content: center;
    }

    .dashboard-container.sidebar-collapsed .sidebar-menu ul li a i {
      margin-right: 0;
    }

    <?php if (isset($additional_styles)): ?><?= $additional_styles ?><?php endif; ?>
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
          <?php if ($user_type === 'tenant'): ?>
            <li class="<?= $current_page === 'tenant_dashboard.php' ? 'active' : '' ?>">
              <a href="tenant_dashboard.php">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
              </a>
            </li>
            <li class="<?= $current_page === 'browse_properties.php' ? 'active' : '' ?>">
              <a href="browse_properties.php">
                <i class="fas fa-search"></i>
                <span>Browse Properties</span>
              </a>
            </li>
            <li class="<?= $current_page === 'my_rentals.php' ? 'active' : '' ?>">
              <a href="my_rentals.php">
                <i class="fas fa-key"></i>
                <span>My Rentals</span>
              </a>
            </li>
            <li class="<?= $current_page === 'saved_properties.php' ? 'active' : '' ?>">
              <a href="saved_properties.php">
                <i class="fas fa-heart"></i>
                <span>Saved Properties</span>
              </a>
            </li>
            <li class="<?= $current_page === 'maintenance.php' ? 'active' : '' ?>">
              <a href="maintenance.php">
                <i class="fas fa-tools"></i>
                <span>Maintenance</span>
              </a>
            </li>
            <li class="<?= $current_page === 'tenant_profile.php' ? 'active' : '' ?>">
              <a href="tenant_profile.php">
                <i class="fas fa-user"></i>
                <span>My Profile</span>
              </a>
            </li>
          <?php elseif ($user_type === 'homeowner'): ?>
            <li class="<?= $current_page === 'homeowner_dashboard.php' ? 'active' : '' ?>">
              <a href="homeowner_dashboard.php">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
              </a>
            </li>
            <li class="<?= $current_page === 'manage_properties.php' ? 'active' : '' ?>">
              <a href="manage_properties.php">
                <i class="fas fa-building"></i>
                <span>My Properties</span>
              </a>
            </li>
            <li class="<?= $current_page === 'upload_property.php' ? 'active' : '' ?>">
              <a href="upload_property.php">
                <i class="fas fa-upload"></i>
                <span>Add Property</span>
              </a>
            </li>
            <li class="<?= $current_page === 'rental_requests.php' ? 'active' : '' ?>">
              <a href="rental_requests.php">
                <i class="fas fa-clipboard-list"></i>
                <span>Rental Requests</span>
              </a>
            </li>
            <li class="<?= $current_page === 'maintenance_requests.php' ? 'active' : '' ?>">
              <a href="maintenance_requests.php">
                <i class="fas fa-tools"></i>
                <span>Maintenance</span>
              </a>
            </li>
            <li class="<?= $current_page === 'profile.php' ? 'active' : '' ?>">
              <a href="profile.php">
                <i class="fas fa-user"></i>
                <span>My Profile</span>
              </a>
            </li>
          <?php endif; ?>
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
            <?php if (!empty($user['photo'])): ?>
              <img src="data:image/jpeg;base64,<?= base64_encode($user['photo']) ?>" alt="User">
            <?php else: ?>
              <img src="Images/default-user.png" alt="User">
            <?php endif; ?>
            <span><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <!-- Page content will go here -->