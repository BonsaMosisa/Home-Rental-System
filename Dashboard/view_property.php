<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'admin') {
  header("Location: admin_login.php");
  exit();
}

// Check if property ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
  header("Location: manage_properties.php");
  exit();
}

$property_id = $_GET['id'];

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

// Get admin information
$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare("SELECT username, email, last_login FROM admins WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Get property details
$stmt = $conn->prepare("SELECT p.*, h.first_name as homeowner_first_name, h.last_name as homeowner_last_name, 
                      h.email as homeowner_email, h.phone as homeowner_phone, h.homeowner_id,
                      p.image1, p.image2, p.image3, p.image4
                      FROM properties p
                      JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                      WHERE p.id = ?");
$stmt->bind_param("i", $property_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  header("Location: manage_properties.php");
  exit();
}

$property = $result->fetch_assoc();

// Get property images from properties table
$images = [];
if (!empty($property['image1'])) {
  $images[] = ['id' => 1, 'image_data' => $property['image1']];
}
if (!empty($property['image2'])) {
  $images[] = ['id' => 2, 'image_data' => $property['image2']];
}
if (!empty($property['image3'])) {
  $images[] = ['id' => 3, 'image_data' => $property['image3']];
}
if (!empty($property['image4'])) {
  $images[] = ['id' => 4, 'image_data' => $property['image4']];
}

// Get rental requests for this property
$stmt = $conn->prepare("SELECT r.id, r.tenant_id, r.request_date, r.status, r.message,
                      t.first_name as tenant_first_name, t.last_name as tenant_last_name,
                      t.email as tenant_email, t.phone as tenant_phone
                      FROM rental_requests r
                      JOIN tenants t ON r.tenant_id = t.tenant_id
                      WHERE r.property_id = ?
                      ORDER BY r.request_date DESC");
$stmt->bind_param("i", $property_id);
$stmt->execute();
$requests_result = $stmt->get_result();
$rental_requests = [];
while ($row = $requests_result->fetch_assoc()) {
  $rental_requests[] = $row;
}

// Handle property status toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_property'])) {
  $new_status = $_POST['new_status'];

  $update_stmt = $conn->prepare("UPDATE properties SET status = ?, approval_date = NOW() WHERE id = ?");
  $update_stmt->bind_param("si", $new_status, $property_id);

  if ($update_stmt->execute()) {
    $status_success = true;

    // Refresh property data
    $stmt = $conn->prepare("SELECT p.*, h.first_name as homeowner_first_name, h.last_name as homeowner_last_name, 
                              h.email as homeowner_email, h.phone as homeowner_phone, h.homeowner_id,
                              p.image1, p.image2, p.image3, p.image4
                              FROM properties p
                              JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                              WHERE p.id = ?");
    $stmt->bind_param("i", $property_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $property = $result->fetch_assoc();

    // Refresh images array
    $images = [];
    if (!empty($property['image1'])) {
      $images[] = ['id' => 1, 'image_data' => $property['image1']];
    }
    if (!empty($property['image2'])) {
      $images[] = ['id' => 2, 'image_data' => $property['image2']];
    }
    if (!empty($property['image3'])) {
      $images[] = ['id' => 3, 'image_data' => $property['image3']];
    }
    if (!empty($property['image4'])) {
      $images[] = ['id' => 4, 'image_data' => $property['image4']];
    }
  } else {
    $status_error = "Failed to update property status. Please try again.";
  }
}

// Handle property deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_property'])) {
  // Check if property has any rental requests
  $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM rental_requests WHERE property_id = ?");
  $check_stmt->bind_param("i", $property_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();
  $has_requests = $check_result->fetch_assoc()['count'] > 0;

  if ($has_requests) {
    $delete_error = "Cannot delete property with active rental requests. Please delete the requests first.";
  } else {
    // Delete property
    $delete_property = $conn->prepare("DELETE FROM properties WHERE id = ?");
    $delete_property->bind_param("i", $property_id);

    if ($delete_property->execute()) {
      // Redirect to manage_properties.php with success message
      $_SESSION['success_message'] = "Property deleted successfully.";
      header("Location: manage_properties.php");
      exit();
    } else {
      $delete_error = "Failed to delete property: " . $conn->error;
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Property Details - Admin Dashboard</title>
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

    /* Property Section */
    .property-section {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-bottom: 30px;
    }

    .property-images {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
    }

    .main-image {
      width: 100%;
      height: 300px;
      object-fit: cover;
      border-radius: 5px;
      margin-bottom: 10px;
    }

    .thumbnail-container {
      display: flex;
      gap: 10px;
      overflow-x: auto;
      padding-bottom: 10px;
    }

    .thumbnail {
      width: 80px;
      height: 60px;
      object-fit: cover;
      border-radius: 5px;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .thumbnail:hover {
      transform: scale(1.05);
    }

    .property-details {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
    }

    .property-title {
      font-size: 1.5rem;
      font-weight: 600;
      margin-bottom: 10px;
      color: var(--dark-color);
    }

    .property-price {
      font-size: 1.3rem;
      font-weight: 600;
      color: var(--primary-color);
      margin-bottom: 15px;
    }

    .property-status {
      display: inline-block;
      padding: 5px 15px;
      border-radius: 20px;
      font-size: 0.9rem;
      font-weight: 500;
      margin-bottom: 20px;
    }

    .property-status.active {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .property-status.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .property-status.rejected {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .property-status.rented {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
    }

    .property-info {
      margin-bottom: 20px;
    }

    .info-item {
      display: flex;
      margin-bottom: 10px;
    }

    .info-label {
      font-weight: 500;
      color: var(--secondary-color);
      width: 120px;
    }

    .info-value {
      font-weight: 500;
      color: var(--dark-color);
    }

    .property-description {
      margin-bottom: 20px;
    }

    .description-title {
      font-size: 1.1rem;
      font-weight: 600;
      margin-bottom: 10px;
      color: var(--dark-color);
    }

    .description-text {
      color: var(--secondary-color);
      line-height: 1.6;
    }

    .property-features {
      margin-bottom: 20px;
    }

    .features-title {
      font-size: 1.1rem;
      font-weight: 600;
      margin-bottom: 10px;
      color: var(--dark-color);
    }

    .features-list {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 10px;
    }

    .feature-item {
      display: flex;
      align-items: center;
    }

    .feature-item i {
      color: var(--primary-color);
      margin-right: 5px;
    }

    .property-actions {
      display: flex;
      gap: 10px;
      margin-top: 20px;
    }

    /* Homeowner Section */
    .homeowner-section {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 30px;
    }

    .section-title {
      font-size: 1.3rem;
      font-weight: 600;
      margin-bottom: 20px;
      color: var(--dark-color);
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border-color);
    }

    .homeowner-info {
      display: flex;
      align-items: center;
      gap: 20px;
    }

    .homeowner-avatar {
      width: 80px;
      height: 80px;
      border-radius: 50%;
      object-fit: cover;
    }

    .homeowner-details {
      flex: 1;
    }

    .homeowner-name {
      font-size: 1.2rem;
      font-weight: 600;
      margin-bottom: 5px;
      color: var(--dark-color);
    }

    .homeowner-contact {
      display: flex;
      flex-direction: column;
      gap: 5px;
      color: var(--secondary-color);
    }

    .homeowner-contact span {
      display: flex;
      align-items: center;
      gap: 5px;
    }

    .homeowner-actions {
      display: flex;
      gap: 10px;
    }

    /* Rental Requests Section */
    .requests-section {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 30px;
    }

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

      .property-section {
        grid-template-columns: 1fr;
      }

      .features-list {
        grid-template-columns: 1fr;
      }

      .homeowner-info {
        flex-direction: column;
        align-items: flex-start;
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
          <li class="active">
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
          <h1>Property Details</h1>
          <div class="actions">
            <a href="manage_properties.php" class="btn-primary">
              <i class="fas fa-arrow-left"></i> Back to Properties
            </a>
            <a href="edit_property.php?id=<?= $property_id ?>" class="btn-warning">
              <i class="fas fa-edit"></i> Edit Property
            </a>
            <button type="button" class="btn-danger" onclick="openDeleteModal()">
              <i class="fas fa-trash"></i> Delete Property
            </button>
          </div>
        </div>

        <?php if (isset($status_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Property status updated successfully.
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

        <!-- Property Section -->
        <div class="property-section">
          <div class="property-images">
            <?php if (!empty($images)): ?>
              <img src="data:image/jpeg;base64,<?= base64_encode($images[0]['image_data']) ?>" alt="<?= htmlspecialchars($property['title']) ?>" class="main-image" id="main-image">

              <?php if (count($images) > 1): ?>
                <div class="thumbnail-container">
                  <?php foreach ($images as $index => $image): ?>
                    <img src="data:image/jpeg;base64,<?= base64_encode($image['image_data']) ?>" alt="Thumbnail" class="thumbnail" onclick="changeMainImage(<?= $index ?>)">
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            <?php else: ?>
              <div class="empty-state">
                <i class="fas fa-image"></i>
                <p>No images available for this property.</p>
              </div>
            <?php endif; ?>
          </div>

          <div class="property-details">
            <h2 class="property-title"><?= htmlspecialchars($property['title']) ?></h2>
            <div class="property-price">$<?= number_format($property['price'], 2) ?> / month</div>
            <span class="property-status <?= strtolower($property['status']) ?>">
              <?= ucfirst($property['status']) ?>
            </span>

            <div class="property-info">
              <div class="info-item">
                <span class="info-label">Location:</span>
                <span class="info-value"><?= htmlspecialchars($property['city'] . ', ' . $property['address']) ?></span>
              </div>
              <div class="info-item">
                <span class="info-label">Property Type:</span>
                <span class="info-value"><?= htmlspecialchars($property['property_type']) ?></span>
              </div>
              <div class="info-item">
                <span class="info-label">Bedrooms:</span>
                <span class="info-value"><?= $property['bedrooms'] ?></span>
              </div>
              <div class="info-item">
                <span class="info-label">Bathrooms:</span>
                <span class="info-value"><?= $property['bathrooms'] ?></span>
              </div>
              <?php if (isset($property['area'])): ?>
                <div class="info-item">
                  <span class="info-label">Area:</span>
                  <span class="info-value"><?= $property['area'] ?> sq ft</span>
                </div>
              <?php endif; ?>
              <div class="info-item">
                <span class="info-label">Date Added:</span>
                <span class="info-value"><?= date('M d, Y', strtotime($property['date_uploaded'])) ?></span>
              </div>
              <?php if ($property['status'] !== 'pending'): ?>
                <div class="info-item">
                  <span class="info-label">Approval Date:</span>
                  <span class="info-value"><?= !empty($property['approval_date']) ? date('M d, Y', strtotime($property['approval_date'])) : 'N/A' ?></span>
                </div>
              <?php endif; ?>
            </div>

            <div class="property-description">
              <h3 class="description-title">Description</h3>
              <p class="description-text"><?= nl2br(htmlspecialchars($property['description'])) ?></p>
            </div>

            <div class="property-actions">
              <?php if ($property['status'] === 'pending'): ?>
                <form method="post" style="display: inline;">
                  <input type="hidden" name="new_status" value="active">
                  <button type="submit" name="toggle_property" class="btn-success">
                    <i class="fas fa-check"></i> Approve Property
                  </button>
                </form>
                <form method="post" style="display: inline;">
                  <input type="hidden" name="new_status" value="rejected">
                  <button type="submit" name="toggle_property" class="btn-danger">
                    <i class="fas fa-times"></i> Reject Property
                  </button>
                </form>
              <?php elseif ($property['status'] === 'active'): ?>
                <form method="post" style="display: inline;">
                  <input type="hidden" name="new_status" value="pending">
                  <button type="submit" name="toggle_property" class="btn-warning">
                    <i class="fas fa-ban"></i> Deactivate Property
                  </button>
                </form>
              <?php elseif ($property['status'] === 'rejected'): ?>
                <form method="post" style="display: inline;">
                  <input type="hidden" name="new_status" value="active">
                  <button type="submit" name="toggle_property" class="btn-success">
                    <i class="fas fa-check"></i> Approve Property
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Homeowner Section -->
        <div class="homeowner-section">
          <h3 class="section-title">Homeowner Information</h3>
          <div class="homeowner-info">
            <img src="Images/default-user.png" alt="Homeowner" class="homeowner-avatar">
            <div class="homeowner-details">
              <h4 class="homeowner-name"><?= htmlspecialchars($property['homeowner_first_name'] . ' ' . $property['homeowner_last_name']) ?></h4>
              <div class="homeowner-contact">
                <span><i class="fas fa-envelope"></i> <?= htmlspecialchars($property['homeowner_email']) ?></span>
                <span><i class="fas fa-phone"></i> <?= htmlspecialchars($property['homeowner_phone']) ?></span>
              </div>
            </div>
            <div class="homeowner-actions">
              <a href="view_homeowner.php?id=<?= $property['homeowner_id'] ?>" class="btn-primary btn-sm">
                <i class="fas fa-eye"></i> View Profile
              </a>
              <a href="mailto:<?= htmlspecialchars($property['homeowner_email']) ?>" class="btn-primary btn-sm">
                <i class="fas fa-envelope"></i> Contact
              </a>
            </div>
          </div>
        </div>

        <!-- Rental Requests Section -->
        <div class="requests-section">
          <h3 class="section-title">Rental Requests</h3>

          <?php if (empty($rental_requests)): ?>
            <div class="empty-state">
              <i class="fas fa-file-alt"></i>
              <p>No rental requests for this property yet.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Tenant</th>
                    <th>Contact</th>
                    <th>Request Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rental_requests as $request): ?>
                    <tr>
                      <td><?= htmlspecialchars($request['tenant_first_name'] . ' ' . $request['tenant_last_name']) ?></td>
                      <td><?= htmlspecialchars($request['tenant_email']) ?></td>
                      <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                      <td>
                        <span class="status-badge <?= strtolower($request['status']) ?>">
                          <?= ucfirst($request['status']) ?>
                        </span>
                      </td>
                      <td class="actions">
                        <a href="view_request.php?id=<?= $request['id'] ?>" class="btn-primary btn-sm">
                          <i class="fas fa-eye"></i> View
                        </a>
                        <a href="view_tenant.php?id=<?= $request['tenant_id'] ?>" class="btn-info btn-sm">
                          <i class="fas fa-user"></i> Tenant
                        </a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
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
        <h2>Delete Property</h2>
        <span class="close" onclick="closeModal()">&times;</span>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete this property? This action cannot be undone.</p>
        <p><strong>Note:</strong> Properties with active rental requests cannot be deleted.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-primary" onclick="closeModal()">Cancel</button>
        <form method="post">
          <button type="submit" name="delete_property" class="btn-danger">Delete</button>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar
    document.getElementById('menu-toggle').addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('active');
    });

    // Image gallery functionality
    function changeMainImage(index) {
      const images = document.querySelectorAll('.thumbnail');
      const mainImage = document.getElementById('main-image');
      mainImage.src = images[index].src;
    }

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