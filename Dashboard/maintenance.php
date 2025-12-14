<?php
session_start();

// Check if user is logged in and is a tenant
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'tenant') {
  header("Location: login.php");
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

// Get tenant information
$tenant_id = $_SESSION['tenant_id'];
$stmt = $conn->prepare("SELECT first_name, last_name, email, phone, photo FROM tenants WHERE tenant_id = ?");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$result = $stmt->get_result();
$tenant = $result->fetch_assoc();

// Get active rentals (for maintenance request dropdown)
$stmt = $conn->prepare("SELECT r.property_id, p.title 
                        FROM rental_requests r
                        JOIN properties p ON r.property_id = p.id
                        WHERE r.tenant_id = ? AND r.status = 'approved'
                        ORDER BY p.title");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$rentals_result = $stmt->get_result();
$active_rentals = [];
while ($row = $rentals_result->fetch_assoc()) {
  $active_rentals[] = $row;
}

// Get maintenance requests
$stmt = $conn->prepare("SELECT m.id, m.property_id, p.title, m.description, m.priority, 
                        m.request_date, m.status, m.resolution_notes, m.resolution_date
                        FROM maintenance_requests m
                        JOIN properties p ON m.property_id = p.id
                        WHERE m.tenant_id = ?
                        ORDER BY 
                          CASE 
                            WHEN m.status = 'pending' THEN 1
                            WHEN m.status = 'in_progress' THEN 2
                            WHEN m.status = 'completed' THEN 3
                            ELSE 4
                          END,
                          CASE 
                            WHEN m.priority = 'high' THEN 1
                            WHEN m.priority = 'medium' THEN 2
                            WHEN m.priority = 'low' THEN 3
                          END,
                          m.request_date DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$maintenance_result = $stmt->get_result();
$maintenance_requests = [];
while ($row = $maintenance_result->fetch_assoc()) {
  $maintenance_requests[] = $row;
}

// Handle maintenance request submission
$maintenance_submitted = false;
$maintenance_error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_maintenance'])) {
  $property_id = $_POST['property_id'];
  $description = $_POST['description'];
  $priority = $_POST['priority'];

  // Verify tenant has an approved rental for this property
  $check_stmt = $conn->prepare("SELECT r.id FROM rental_requests r 
                               WHERE r.property_id = ? AND r.tenant_id = ? AND r.status = 'approved'");
  $check_stmt->bind_param("ii", $property_id, $tenant_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows === 0) {
    $maintenance_error = "You can only submit maintenance requests for properties you are renting.";
  } else {
    // Insert maintenance request
    $insert_stmt = $conn->prepare("INSERT INTO maintenance_requests (property_id, tenant_id, description, priority, request_date, status) 
                                  VALUES (?, ?, ?, ?, NOW(), 'pending')");
    $insert_stmt->bind_param("iiss", $property_id, $tenant_id, $description, $priority);

    if ($insert_stmt->execute()) {
      $maintenance_submitted = true;

      // Refresh maintenance requests
      $stmt = $conn->prepare("SELECT m.id, m.property_id, p.title, m.description, m.priority, 
                              m.request_date, m.status, m.resolution_notes, m.resolution_date
                              FROM maintenance_requests m
                              JOIN properties p ON m.property_id = p.id
                              WHERE m.tenant_id = ?
                              ORDER BY 
                                CASE 
                                  WHEN m.status = 'pending' THEN 1
                                  WHEN m.status = 'in_progress' THEN 2
                                  WHEN m.status = 'completed' THEN 3
                                  ELSE 4
                                END,
                                CASE 
                                  WHEN m.priority = 'high' THEN 1
                                  WHEN m.priority = 'medium' THEN 2
                                  WHEN m.priority = 'low' THEN 3
                                END,
                                m.request_date DESC");
      $stmt->bind_param("i", $tenant_id);
      $stmt->execute();
      $maintenance_result = $stmt->get_result();
      $maintenance_requests = [];
      while ($row = $maintenance_result->fetch_assoc()) {
        $maintenance_requests[] = $row;
      }
    } else {
      $maintenance_error = "Failed to submit maintenance request. Please try again.";
    }
  }
}

// Handle maintenance request cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_request'])) {
  $request_id = $_POST['request_id'];

  // Verify the request belongs to this tenant and is in pending status
  $check_stmt = $conn->prepare("SELECT id FROM maintenance_requests 
                               WHERE id = ? AND tenant_id = ? AND status = 'pending'");
  $check_stmt->bind_param("ii", $request_id, $tenant_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows > 0) {
    // Delete the request
    $delete_stmt = $conn->prepare("DELETE FROM maintenance_requests WHERE id = ?");
    $delete_stmt->bind_param("i", $request_id);

    if ($delete_stmt->execute()) {
      $cancel_success = true;

      // Refresh maintenance requests
      $stmt = $conn->prepare("SELECT m.id, m.property_id, p.title, m.description, m.priority, 
                              m.request_date, m.status, m.resolution_notes, m.resolution_date
                              FROM maintenance_requests m
                              JOIN properties p ON m.property_id = p.id
                              WHERE m.tenant_id = ?
                              ORDER BY 
                                CASE 
                                  WHEN m.status = 'pending' THEN 1
                                  WHEN m.status = 'in_progress' THEN 2
                                  WHEN m.status = 'completed' THEN 3
                                  ELSE 4
                                END,
                                CASE 
                                  WHEN m.priority = 'high' THEN 1
                                  WHEN m.priority = 'medium' THEN 2
                                  WHEN m.priority = 'low' THEN 3
                                END,
                                m.request_date DESC");
      $stmt->bind_param("i", $tenant_id);
      $stmt->execute();
      $maintenance_result = $stmt->get_result();
      $maintenance_requests = [];
      while ($row = $maintenance_result->fetch_assoc()) {
        $maintenance_requests[] = $row;
      }
    } else {
      $cancel_error = "Failed to cancel maintenance request. Please try again.";
    }
  } else {
    $cancel_error = "You can only cancel pending maintenance requests.";
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Maintenance Requests - Tenant Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css?v=1.1">
  <style>
    /* Additional styles for maintenance page */
    .priority-badge {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 500;
    }

    .priority-badge.high {
      background-color: #f8d7da;
      color: #dc3545;
    }

    .priority-badge.medium {
      background-color: #fff3cd;
      color: #ffc107;
    }

    .priority-badge.low {
      background-color: #d1e7dd;
      color: #198754;
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.7);
    }

    .modal-content {
      background-color: #fff;
      margin: 10% auto;
      padding: 20px;
      border-radius: 8px;
      max-width: 500px;
      position: relative;
    }

    .close-modal {
      position: absolute;
      right: 20px;
      top: 15px;
      font-size: 24px;
      cursor: pointer;
    }

    .maintenance-form textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 4px;
      margin-bottom: 15px;
      resize: vertical;
      min-height: 100px;
    }

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-group select {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 4px;
    }

    .maintenance-details {
      background-color: #f8f9fa;
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
    }

    .maintenance-details p {
      margin-bottom: 8px;
    }

    .maintenance-details .label {
      font-weight: 600;
      margin-right: 5px;
    }

    .resolution-notes {
      background-color: #e9ecef;
      padding: 10px;
      border-radius: 5px;
      margin-top: 10px;
      font-style: italic;
    }

    .status-badge {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 500;
    }

    .status-badge.pending {
      background-color: #fff3cd;
      color: #ffc107;
    }

    .status-badge.in_progress {
      background-color: #cfe2ff;
      color: #0d6efd;
    }

    .status-badge.completed {
      background-color: #d1e7dd;
      color: #198754;
    }

    .status-badge.cancelled {
      background-color: #f8f9fa;
      color: #6c757d;
    }

    .empty-state {
      text-align: center;
      padding: 40px 20px;
      background-color: #f8f9fa;
      border-radius: 8px;
      margin-top: 20px;
    }

    .empty-state i {
      font-size: 3rem;
      color: #6c757d;
      margin-bottom: 15px;
    }

    .empty-state p {
      font-size: 1.1rem;
      color: #6c757d;
      margin-bottom: 20px;
    }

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

    .btn-secondary {
      background-color: var(--secondary-color);
      color: var(--white-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      transition: background-color 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-secondary:hover {
      background-color: #5a6268;
    }

    .btn-sm {
      padding: 5px 10px;
      font-size: 0.875rem;
    }

    .btn-icon {
      background-color: transparent;
      color: var(--secondary-color);
      width: 30px;
      height: 30px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-icon:hover {
      background-color: rgba(108, 117, 125, 0.1);
    }

    .btn-icon.delete {
      color: var(--danger-color);
    }

    .btn-icon.delete:hover {
      background-color: rgba(220, 53, 69, 0.1);
    }

    .btn-text {
      color: var(--primary-color);
      font-weight: 500;
      transition: color 0.3s ease;
    }

    .btn-text:hover {
      color: #3a5bd9;
    }

    /* Section Styles */
    .recent-section {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 30px;
    }

    .section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
    }

    .section-header h2 {
      font-size: 1.2rem;
      color: var(--dark-color);
    }

    /* Table Styles */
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
    }

    .data-table th {
      background-color: #f8f9fa;
      color: var(--secondary-color);
      font-weight: 600;
      border-bottom: 1px solid var(--border-color);
    }

    .data-table tbody tr {
      border-bottom: 1px solid var(--border-color);
    }

    .data-table tbody tr:hover {
      background-color: #f8f9fa;
    }

    .data-table td.actions {
      display: flex;
      gap: 5px;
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

      .stats-cards {
        grid-template-columns: 1fr;
      }

      .property-grid {
        grid-template-columns: 1fr;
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
            <a href="tenant_dashboard.php">
              <i class="fas fa-tachometer-alt"></i>
              <span>Dashboard</span>
            </a>
          </li>
          <li>
            <a href="../index.php">
              <i class="fas fa-search"></i>
              <span>Browse Properties</span>
            </a>
          </li>
          <li>
            <a href="my_rentals.php">
              <i class="fas fa-key"></i>
              <span>My Rentals</span>
            </a>
          </li>
          <li>
            <a href="saved_properties.php">
              <i class="fas fa-heart"></i>
              <span>Saved Properties</span>
            </a>
          </li>
          <li class="active">
            <a href="maintenance.php">
              <i class="fas fa-tools"></i>
              <span>Maintenance</span>
            </a>
          </li>
          <li>
            <a href="tenant_payment.php">
              <i class="fas fa-credit-card"></i>
              <span>Payment</span>
            </a>
          </li>
          <li>
            <a href="tenant_profile.php">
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
            <?php if (!empty($tenant['photo'])): ?>
              <img src="data:image/jpeg;base64,<?= base64_encode($tenant['photo']) ?>" alt="User">
            <?php else: ?>
              <img src="Images/default-user.png" alt="User">
            <?php endif; ?>
            <span><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Maintenance Requests</h1>
          <p>Submit and track maintenance requests for your rented properties</p>
        </div>

        <?php if ($maintenance_submitted): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Maintenance request submitted successfully.
          </div>
        <?php endif; ?>

        <?php if ($maintenance_error): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $maintenance_error ?>
          </div>
        <?php endif; ?>

        <?php if (isset($cancel_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Maintenance request cancelled successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($cancel_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $cancel_error ?>
          </div>
        <?php endif; ?>

        <!-- New Maintenance Request Button -->
        <div class="recent-section">
          <div class="section-header">
            <h2>Submit a New Maintenance Request</h2>
          </div>

          <?php if (empty($active_rentals)): ?>
            <div class="empty-state">
              <i class="fas fa-exclamation-circle"></i>
              <p>You need to have an active rental to submit maintenance requests.</p>
              <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
            </div>
          <?php else: ?>
            <button class="btn-primary" onclick="openMaintenanceModal()">
              <i class="fas fa-plus"></i> New Maintenance Request
            </button>
          <?php endif; ?>
        </div>

        <!-- Maintenance Requests List -->
        <div class="recent-section">
          <div class="section-header">
            <h2>All Maintenance Requests</h2>
          </div>

          <?php if (empty($maintenance_requests)): ?>
            <div class="empty-state">
              <i class="fas fa-tools"></i>
              <p>You haven't submitted any maintenance requests yet.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Property</th>
                    <th>Issue</th>
                    <th>Priority</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($maintenance_requests as $request): ?>
                    <tr>
                      <td><?= htmlspecialchars($request['title']) ?></td>
                      <td><?= htmlspecialchars(substr($request['description'], 0, 30)) ?>...</td>
                      <td>
                        <span class="priority-badge <?= strtolower($request['priority']) ?>">
                          <?= ucfirst($request['priority']) ?>
                        </span>
                      </td>
                      <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                      <td>
                        <span class="status-badge <?= strtolower($request['status']) ?>">
                          <?= ucfirst(str_replace('_', ' ', $request['status'])) ?>
                        </span>
                      </td>
                      <td class="actions">
                        <button class="btn-icon" onclick="viewMaintenanceDetails(<?= $request['id'] ?>, '<?= htmlspecialchars(addslashes($request['title'])) ?>', '<?= htmlspecialchars(addslashes($request['description'])) ?>', '<?= htmlspecialchars($request['priority']) ?>', '<?= htmlspecialchars($request['status']) ?>', '<?= date('M d, Y', strtotime($request['request_date'])) ?>', '<?= htmlspecialchars(addslashes($request['resolution_notes'] ?? '')) ?>', '<?= !empty($request['resolution_date']) ? date('M d, Y', strtotime($request['resolution_date'])) : '' ?>')" title="View Details">
                          <i class="fas fa-eye"></i>
                        </button>
                        <?php if ($request['status'] === 'pending'): ?>
                          <form method="post" style="display: inline;" onsubmit="return confirm('Are you sure you want to cancel this maintenance request?');">
                            <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                            <button type="submit" name="cancel_request" class="btn-icon delete" title="Cancel Request">
                              <i class="fas fa-times"></i>
                            </button>
                          </form>
                        <?php endif; ?>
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

  <!-- New Maintenance Request Modal -->
  <div id="maintenance-modal" class="modal">
    <div class="modal-content">
      <span class="close-modal" id="close-modal">&times;</span>
      <div class="modal-header">
        <h3>Submit Maintenance Request</h3>
      </div>

      <form method="post" action="maintenance.php" class="maintenance-form">
        <div class="form-group">
          <label for="property_id">Select Property</label>
          <select id="property_id" name="property_id" required>
            <option value="">Select a property</option>
            <?php foreach ($active_rentals as $rental): ?>
              <option value="<?= $rental['property_id'] ?>"><?= htmlspecialchars($rental['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="description">Describe the Issue</label>
          <textarea id="description" name="description" required placeholder="Please describe the maintenance issue in detail..."></textarea>
        </div>

        <div class="form-group">
          <label for="priority">Priority</label>
          <select id="priority" name="priority" required>
            <option value="">Select Priority</option>
            <option value="low">Low - Not Urgent</option>
            <option value="medium">Medium - Needs Attention</option>
            <option value="high">High - Urgent Issue</option>
          </select>
        </div>

        <button type="submit" name="submit_maintenance" class="btn-primary">Submit Maintenance Request</button>
      </form>
    </div>
  </div>

  <!-- View Maintenance Details Modal -->
  <div id="view-details-modal" class="modal">
    <div class="modal-content">
      <span class="close-modal" id="close-details-modal">&times;</span>
      <div class="modal-header">
        <h3>Maintenance Request Details</h3>
      </div>

      <div class="maintenance-details">
        <p><span class="label">Property:</span> <span id="detail-property"></span></p>
        <p><span class="label">Date Submitted:</span> <span id="detail-date"></span></p>
        <p><span class="label">Priority:</span> <span id="detail-priority"></span></p>
        <p><span class="label">Status:</span> <span id="detail-status"></span></p>
        <p><span class="label">Description:</span></p>
        <p id="detail-description"></p>

        <div id="resolution-section" style="display: none;">
          <p><span class="label">Resolution Date:</span> <span id="detail-resolution-date"></span></p>
          <p><span class="label">Resolution Notes:</span></p>
          <div class="resolution-notes" id="detail-resolution-notes"></div>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar
    document.getElementById('menu-toggle').addEventListener('click', function() {
      document.querySelector('.dashboard-container').classList.toggle('sidebar-collapsed');
    });

    // Responsive behavior
    function checkWidth() {
      if (window.innerWidth < 768) {
        document.querySelector('.dashboard-container').classList.add('sidebar-collapsed');
      } else {
        document.querySelector('.dashboard-container').classList.remove('sidebar-collapsed');
      }
    }

    // Initial check
    checkWidth();

    // Check on resize
    window.addEventListener('resize', checkWidth);

    // Maintenance modal functionality
    const maintenanceModal = document.getElementById('maintenance-modal');
    const closeMaintenanceModal = document.getElementById('close-modal');
    const viewDetailsModal = document.getElementById('view-details-modal');
    const closeDetailsModal = document.getElementById('close-details-modal');

    function openMaintenanceModal() {
      maintenanceModal.style.display = 'block';
    }

    closeMaintenanceModal.addEventListener('click', function() {
      maintenanceModal.style.display = 'none';
    });

    function viewMaintenanceDetails(id, property, description, priority, status, date, resolutionNotes, resolutionDate) {
      document.getElementById('detail-property').textContent = property;
      document.getElementById('detail-description').textContent = description;

      const priorityElement = document.getElementById('detail-priority');
      priorityElement.textContent = priority.charAt(0).toUpperCase() + priority.slice(1);
      priorityElement.className = 'priority-badge ' + priority.toLowerCase();

      const statusElement = document.getElementById('detail-status');
      statusElement.textContent = status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');
      statusElement.className = 'status-badge ' + status.toLowerCase();

      document.getElementById('detail-date').textContent = date;

      const resolutionSection = document.getElementById('resolution-section');

      if (status === 'completed' && resolutionNotes) {
        document.getElementById('detail-resolution-date').textContent = resolutionDate;
        document.getElementById('detail-resolution-notes').textContent = resolutionNotes;
        resolutionSection.style.display = 'block';
      } else {
        resolutionSection.style.display = 'none';
      }

      viewDetailsModal.style.display = 'block';
    }

    closeDetailsModal.addEventListener('click', function() {
      viewDetailsModal.style.display = 'none';
    });

    window.addEventListener('click', function(event) {
      if (event.target === maintenanceModal) {
        maintenanceModal.style.display = 'none';
      }
      if (event.target === viewDetailsModal) {
        viewDetailsModal.style.display = 'none';
      }
    });
  </script>
</body>

</html>