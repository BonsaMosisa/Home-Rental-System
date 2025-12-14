<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'admin') {
  header("Location: admin_login.php");
  exit();
}

// Check if homeowner ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
  header("Location: manage_homeowners.php");
  exit();
}

$homeowner_id = $_GET['id'];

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

// Handle image requests - Integrated image handler
if (isset($_GET['get_image']) && $_GET['get_image'] === 'true') {
  $type = isset($_GET['type']) ? $_GET['type'] : '';
  $id = isset($_GET['image_id']) ? $_GET['image_id'] : 0;
  $field = isset($_GET['field']) ? $_GET['field'] : 'photo';

  if ($type === 'homeowner') {
    $stmt = $conn->prepare("SELECT $field FROM homeowners WHERE homeowner_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($image);
    $stmt->fetch();
  } elseif ($type === 'property') {
    $image_num = $id; // This is the image number (1-4)
    $property_id = isset($_GET['property_id']) ? $_GET['property_id'] : 0;
    $image_field = 'image' . $image_num;

    $stmt = $conn->prepare("SELECT $image_field FROM properties WHERE id = ?");
    $stmt->bind_param("i", $property_id);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($image);
    $stmt->fetch();
  } else {
    header("HTTP/1.0 404 Not Found");
    exit;
  }

  // Check if image exists
  if (!$stmt->num_rows || !$image) {
    header("HTTP/1.0 404 Not Found");
    exit;
  }

  // Set the content type header
  header("Content-Type: image/jpeg");

  // Output the image data
  echo $image;
  $stmt->close();
  $conn->close();
  exit;
}

// Get admin information
$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare("SELECT username, email, last_login FROM admins WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Get homeowner details
$stmt = $conn->prepare("SELECT * FROM homeowners WHERE homeowner_id = ?");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  header("Location: manage_homeowners.php");
  exit();
}

$homeowner = $result->fetch_assoc();

// Get homeowner's properties
$stmt = $conn->prepare("SELECT id, title, city, address, price, status, date_uploaded, 
                      (SELECT COUNT(*) FROM rental_requests WHERE property_id = properties.id) as request_count
                      FROM properties 
                      WHERE homeowner_id = ? 
                      ORDER BY date_uploaded DESC");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$properties_result = $stmt->get_result();
$properties = [];
while ($row = $properties_result->fetch_assoc()) {
  $properties[] = $row;
}

// Handle homeowner status toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
  $new_status = $_POST['new_status'];

  $update_stmt = $conn->prepare("UPDATE homeowners SET status = ? WHERE homeowner_id = ?");
  $update_stmt->bind_param("si", $new_status, $homeowner_id);

  if ($update_stmt->execute()) {
    $status_success = true;

    // Refresh homeowner data
    $stmt = $conn->prepare("SELECT * FROM homeowners WHERE homeowner_id = ?");
    $stmt->bind_param("i", $homeowner_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $homeowner = $result->fetch_assoc();
  } else {
    $status_error = "Failed to update homeowner status. Please try again.";
  }
}

// Handle homeowner deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_homeowner'])) {
  // Check if homeowner has any properties
  $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM properties WHERE homeowner_id = ?");
  $check_stmt->bind_param("i", $homeowner_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();
  $has_properties = $check_result->fetch_assoc()['count'] > 0;

  if ($has_properties) {
    $delete_error = "Cannot delete homeowner with active properties. Please delete or reassign the properties first.";
  } else {
    // Delete homeowner
    $delete_stmt = $conn->prepare("DELETE FROM homeowners WHERE homeowner_id = ?");
    $delete_stmt->bind_param("i", $homeowner_id);

    if ($delete_stmt->execute()) {
      // Redirect to manage_homeowners.php with success message
      $_SESSION['success_message'] = "Homeowner deleted successfully.";
      header("Location: manage_homeowners.php");
      exit();
    } else {
      $delete_error = "Failed to delete homeowner. Please try again.";
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Homeowner Profile - Admin Dashboard</title>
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
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark-color);
    }

    .page-header .actions {
      display: flex;
      gap: 10px;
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
      background-color: #1a252f;
    }

    .btn-success {
      background-color: var(--success-color);
      color: var(--white-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      transition: background-color 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-success i {
      margin-right: 5px;
    }

    .btn-success:hover {
      background-color: #218838;
    }

    .btn-danger {
      background-color: var(--danger-color);
      color: var(--white-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      transition: background-color 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-danger i {
      margin-right: 5px;
    }

    .btn-danger:hover {
      background-color: #c82333;
    }

    .btn-warning {
      background-color: var(--warning-color);
      color: #212529;
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      transition: background-color 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-warning i {
      margin-right: 5px;
    }

    .btn-warning:hover {
      background-color: #e0a800;
    }

    .btn-text {
      color: var(--primary-color);
      font-weight: 500;
      transition: color 0.3s ease;
    }

    .btn-text:hover {
      color: #1a252f;
      text-decoration: underline;
    }

    .btn-sm {
      padding: 5px 10px;
      font-size: 0.85rem;
    }

    /* Profile Section */
    .profile-section {
      display: grid;
      grid-template-columns: 1fr 2fr;
      gap: 20px;
      margin-bottom: 30px;
    }

    .profile-card {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      text-align: center;
    }

    .profile-image {
      width: 150px;
      height: 150px;
      border-radius: 50%;
      object-fit: cover;
      margin: 0 auto 20px;
      border: 5px solid #f5f7fb;
    }

    .profile-name {
      font-size: 1.5rem;
      font-weight: 600;
      margin-bottom: 5px;
      color: var(--dark-color);
    }

    .profile-email {
      color: var(--secondary-color);
      margin-bottom: 15px;
    }

    .profile-status {
      display: inline-block;
      padding: 5px 15px;
      border-radius: 20px;
      font-size: 0.9rem;
      font-weight: 500;
      margin-bottom: 20px;
    }

    .profile-status.active {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .profile-status.inactive {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .profile-status.suspended {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .profile-actions {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    .profile-details {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
    }

    .details-header {
      font-size: 1.3rem;
      font-weight: 600;
      margin-bottom: 20px;
      color: var(--dark-color);
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border-color);
    }

    .details-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 20px;
    }

    .detail-item {
      margin-bottom: 15px;
    }

    .detail-label {
      font-weight: 500;
      color: var(--secondary-color);
      margin-bottom: 5px;
      font-size: 0.9rem;
    }

    .detail-value {
      font-weight: 500;
      color: var(--dark-color);
    }

    /* Tabs */
    .tabs {
      display: flex;
      margin-bottom: 20px;
      background-color: var(--white-color);
      border-radius: 5px;
      overflow: hidden;
      box-shadow: var(--box-shadow);
    }

    .tab {
      padding: 12px 20px;
      cursor: pointer;
      transition: all 0.3s ease;
      font-weight: 500;
      color: var(--secondary-color);
      border-bottom: 2px solid transparent;
    }

    .tab.active {
      color: var(--primary-color);
      border-bottom: 2px solid var(--primary-color);
      background-color: rgba(44, 62, 80, 0.05);
    }

    .tab:hover {
      background-color: rgba(44, 62, 80, 0.05);
    }

    /* Tab Content */
    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
    }

    /* Property Card */
    .property-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
      gap: 20px;
    }

    .property-card {
      background-color: var(--white-color);
      border-radius: 10px;
      overflow: hidden;
      box-shadow: var(--box-shadow);
      transition: transform 0.3s ease;
    }

    .property-card:hover {
      transform: translateY(-5px);
    }

    .property-image {
      height: 200px;
      overflow: hidden;
      position: relative;
    }

    .property-image img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.3s ease;
    }

    .property-card:hover .property-image img {
      transform: scale(1.05);
    }

    .property-status-badge {
      position: absolute;
      top: 10px;
      right: 10px;
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 500;
      z-index: 1;
    }

    .property-status-badge.active {
      background-color: rgba(40, 167, 69, 0.8);
      color: var(--white-color);
    }

    .property-status-badge.pending {
      background-color: rgba(255, 193, 7, 0.8);
      color: #212529;
    }

    .property-status-badge.rejected {
      background-color: rgba(220, 53, 69, 0.8);
      color: var(--white-color);
    }

    .property-status-badge.rented {
      background-color: rgba(23, 162, 184, 0.8);
      color: var(--white-color);
    }

    .property-content {
      padding: 15px;
    }

    .property-title {
      font-size: 1.1rem;
      font-weight: 600;
      margin-bottom: 5px;
      color: var(--dark-color);
    }

    .property-location {
      color: var(--secondary-color);
      font-size: 0.9rem;
      margin-bottom: 10px;
    }

    .property-price {
      font-size: 1.1rem;
      font-weight: 600;
      color: var(--primary-color);
      margin-bottom: 15px;
    }

    .property-meta {
      display: flex;
      justify-content: space-between;
      padding-top: 10px;
      border-top: 1px solid var(--border-color);
    }

    .property-meta span {
      display: flex;
      align-items: center;
      gap: 5px;
      color: var(--secondary-color);
      font-size: 0.85rem;
    }

    .property-actions {
      display: flex;
      justify-content: space-between;
      margin-top: 15px;
    }

    /* Tables */
    .table-responsive {
      overflow-x: auto;
    }

    .data-table {
      width: 100%;
      border-collapse: collapse;
    }

    .data-table th,
    .data-table td {
      padding: 12px 15px;
      text-align: left;
      border-bottom: 1px solid var(--border-color);
    }

    .data-table th {
      font-weight: 600;
      color: var(--secondary-color);
      background-color: #f8f9fa;
    }

    .data-table tbody tr:hover {
      background-color: rgba(0, 0, 0, 0.02);
    }

    .status-badge {
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 500;
      display: inline-block;
    }

    .status-badge.active {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.inactive {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .status-badge.approved {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.rejected {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .status-badge.suspended {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .actions {
      display: flex;
      gap: 5px;
    }

    /* Empty State */
    .empty-state {
      text-align: center;
      padding: 40px 20px;
      color: var(--secondary-color);
    }

    .empty-state i {
      font-size: 3rem;
      margin-bottom: 15px;
      opacity: 0.5;
    }

    .empty-state p {
      margin-bottom: 20px;
    }

    /* Modal */
    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      overflow: auto;
      background-color: rgba(0, 0, 0, 0.4);
    }

    .modal-content {
      background-color: #fefefe;
      margin: 15% auto;
      padding: 20px;
      border: 1px solid #888;
      width: 80%;
      max-width: 500px;
      border-radius: 5px;
    }

    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
    }

    .modal-header h2 {
      margin: 0;
      color: var(--dark-color);
    }

    .close {
      color: #aaa;
      float: right;
      font-size: 28px;
      font-weight: bold;
      cursor: pointer;
    }

    .close:hover,
    .close:focus {
      color: black;
      text-decoration: none;
      cursor: pointer;
    }

    .modal-body {
      margin-bottom: 20px;
    }

    .modal-footer {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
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

      .profile-section {
        grid-template-columns: 1fr;
      }

      .details-grid {
        grid-template-columns: 1fr;
      }

      .tabs {
        flex-wrap: wrap;
      }

      .tab {
        flex: 1 0 auto;
        text-align: center;
      }

      .property-grid {
        grid-template-columns: 1fr;
      }

      .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .page-header .actions {
        flex-wrap: wrap;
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
          <li class="active">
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
          <li>
            <a href="rental_reports.php">
              <i class="fas fa-chart-bar"></i>
              <span>Reports</span>
            </a>
          </li>
          <li>
            <a href="system_settings.php">
              <i class="fas fa-cog"></i>
              <span>Settings</span>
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
            <span><?= htmlspecialchars($admin['username']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Homeowner Profile</h1>
          <div class="actions">
            <a href="manage_homeowners.php" class="btn-primary">
              <i class="fas fa-arrow-left"></i> Back to Homeowners
            </a>
            <a href="edit_homeowner.php?id=<?= $homeowner_id ?>" class="btn-warning">
              <i class="fas fa-edit"></i> Edit Profile
            </a>
            <button type="button" class="btn-danger" onclick="openDeleteModal()">
              <i class="fas fa-trash"></i> Delete Homeowner
            </button>
          </div>
        </div>

        <?php if (isset($status_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Homeowner status updated successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($status_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $status_error ?>
          </div>
        <?php endif; ?>

        <?php if (isset($delete_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $delete_error ?>
          </div>
        <?php endif; ?>

        <!-- Profile Section -->
        <div class="profile-section">
          <div class="profile-card">
            <?php if (!empty($homeowner['photo'])): ?>
              <img src="<?= $_SERVER['PHP_SELF'] ?>?id=<?= $homeowner_id ?>&get_image=true&type=homeowner&image_id=<?= $homeowner_id ?>" alt="Homeowner" class="profile-image">
            <?php else: ?>
              <img src="Images/default-user.png" alt="Homeowner" class="profile-image">
            <?php endif; ?>
            <h2 class="profile-name"><?= htmlspecialchars($homeowner['first_name'] . ' ' . $homeowner['last_name']) ?></h2>
            <p class="profile-email"><?= htmlspecialchars($homeowner['email']) ?></p>
            <span class="profile-status <?= isset($homeowner['status']) ? strtolower($homeowner['status']) : 'active' ?>">
              <?= isset($homeowner['status']) ? ucfirst($homeowner['status']) : 'Active' ?>
            </span>
            <div class="profile-actions">
              <?php if (isset($homeowner['status']) && $homeowner['status'] === 'active'): ?>
                <form method="post">
                  <input type="hidden" name="new_status" value="inactive">
                  <button type="submit" name="toggle_status" class="btn-danger">
                    <i class="fas fa-ban"></i> Deactivate Account
                  </button>
                </form>
              <?php elseif (isset($homeowner['status']) && $homeowner['status'] === 'inactive'): ?>
                <form method="post">
                  <input type="hidden" name="new_status" value="active">
                  <button type="submit" name="toggle_status" class="btn-success">
                    <i class="fas fa-check"></i> Activate Account
                  </button>
                </form>
              <?php elseif (isset($homeowner['status']) && $homeowner['status'] === 'suspended'): ?>
                <form method="post">
                  <input type="hidden" name="new_status" value="active">
                  <button type="submit" name="toggle_status" class="btn-success">
                    <i class="fas fa-check"></i> Unsuspend Account
                  </button>
                </form>
              <?php endif; ?>
              <a href="mailto:<?= htmlspecialchars($homeowner['email']) ?>" class="btn-primary">
                <i class="fas fa-envelope"></i> Send Email
              </a>
            </div>
          </div>

          <div class="profile-details">
            <h3 class="details-header">Personal Information</h3>
            <div class="details-grid">
              <div class="detail-item">
                <p class="detail-label">Phone Number</p>
                <p class="detail-value"><?= htmlspecialchars($homeowner['phone']) ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">Address</p>
                <p class="detail-value"><?= !empty($homeowner['detailed_address']) ? htmlspecialchars($homeowner['detailed_address']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">City</p>
                <p class="detail-value"><?= !empty($homeowner['city']) ? htmlspecialchars($homeowner['city']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">Subcity</p>
                <p class="detail-value"><?= !empty($homeowner['subcity']) ? htmlspecialchars($homeowner['subcity']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">Kebele</p>
                <p class="detail-value"><?= !empty($homeowner['kebele']) ? htmlspecialchars($homeowner['kebele']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">Detailed Address</p>
                <p class="detail-value"><?= !empty($homeowner['detailed_address']) ? htmlspecialchars($homeowner['detailed_address']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">Registration Date</p>
                <p class="detail-value"><?= date('M d, Y', strtotime($homeowner['created_at'])) ?></p>
              </div>
              <div class="detail-item">
                <p class="detail-label">Last Login</p>
                <p class="detail-value"><?= !empty($homeowner['last_login']) ? date('M d, Y H:i', strtotime($homeowner['last_login'])) : 'Never' ?></p>
              </div>
            </div>
          </div>
        </div>

        <!-- Properties Section -->
        <div class="tabs">
          <div class="tab active" data-tab="properties">Properties</div>
        </div>

        <div id="properties-tab" class="tab-content active">
          <?php if (empty($properties)): ?>
            <div class="empty-state">
              <i class="fas fa-home"></i>
              <p>This homeowner has not listed any properties yet.</p>
              <a href="add_property.php?homeowner_id=<?= $homeowner_id ?>" class="btn-primary">
                <i class="fas fa-plus"></i> Add Property
              </a>
            </div>
          <?php else: ?>
            <div class="property-grid">
              <?php foreach ($properties as $property): ?>
                <div class="property-card">
                  <div class="property-image">
                    <?php
                    // Check if property has image1
                    $img_stmt = $conn->prepare("SELECT image1 FROM properties WHERE id = ?");
                    $img_stmt->bind_param("i", $property['id']);
                    $img_stmt->execute();
                    $img_stmt->store_result();
                    $img_stmt->bind_result($property_image);
                    $img_stmt->fetch();
                    $has_image = !empty($property_image);
                    ?>
                    <?php if ($has_image): ?>
                      <img src="<?= $_SERVER['PHP_SELF'] ?>?id=<?= $homeowner_id ?>&get_image=true&type=property&image_id=1&property_id=<?= $property['id'] ?>" alt="<?= htmlspecialchars($property['title']) ?>">
                    <?php else: ?>
                      <img src="Images/default-property.jpg" alt="<?= htmlspecialchars($property['title']) ?>">
                    <?php endif; ?>
                    <span class="property-status-badge <?= strtolower($property['status']) ?>">
                      <?= ucfirst($property['status']) ?>
                    </span>
                  </div>
                  <div class="property-content">
                    <h3 class="property-title"><?= htmlspecialchars($property['title']) ?></h3>
                    <p class="property-location"><?= htmlspecialchars($property['city'] . ', ' . $property['address']) ?></p>
                    <div class="property-price">$<?= number_format($property['price'], 2) ?> / month</div>
                    <div class="property-meta">
                      <span><i class="fas fa-calendar-alt"></i> <?= date('M d, Y', strtotime($property['date_uploaded'])) ?></span>
                      <span><i class="fas fa-file-alt"></i> <?= $property['request_count'] ?> Requests</span>
                    </div>
                    <div class="property-actions">
                      <a href="view_property.php?id=<?= $property['id'] ?>" class="btn-primary btn-sm">
                        <i class="fas fa-eye"></i> View
                      </a>
                      <a href="edit_property.php?id=<?= $property['id'] ?>" class="btn-warning btn-sm">
                        <i class="fas fa-edit"></i> Edit
                      </a>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div id="deleteModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Delete Homeowner</h2>
        <span class="close" onclick="closeModal()">&times;</span>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete this homeowner? This action cannot be undone.</p>
        <p><strong>Note:</strong> Homeowners with active properties cannot be deleted.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-primary" onclick="closeModal()">Cancel</button>
        <form method="post">
          <button type="submit" name="delete_homeowner" class="btn-danger">Delete</button>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar
    document.getElementById('menu-toggle').addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Tab functionality
    const tabs = document.querySelectorAll('.tab');
    const tabContents = document.querySelectorAll('.tab-content');

    tabs.forEach(tab => {
      tab.addEventListener('click', () => {
        const tabId = tab.getAttribute('data-tab');

        // Remove active class from all tabs and contents
        tabs.forEach(t => t.classList.remove('active'));
        tabContents.forEach(content => content.classList.remove('active'));

        // Add active class to clicked tab and corresponding content
        tab.classList.add('active');
        document.getElementById(`${tabId}-tab`).classList.add('active');
      });
    });

    // Modal functionality
    function openDeleteModal() {
      document.getElementById('deleteModal').style.display = 'block';
    }

    function closeModal() {
      document.getElementById('deleteModal').style.display = 'none';
    }

    // Close modal when clicking outside of it
    window.onclick = function(event) {
      const modal = document.getElementById('deleteModal');
      if (event.target == modal) {
        modal.style.display = 'none';
      }
    }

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
  </script>
</body>

</html>