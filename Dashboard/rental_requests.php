<?php
session_start();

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

// Filter by property if specified
$property_filter = isset($_GET['property_id']) ? (int)$_GET['property_id'] : null;

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10; // Items per page
$offset = ($page - 1) * $limit;

// Build query based on filters
$query_params = [];
$query_types = "";
$base_query = "FROM rental_requests r
               JOIN properties p ON r.property_id = p.id
               JOIN tenants t ON r.tenant_id = t.tenant_id
               WHERE p.homeowner_id = ?";
$query_params[] = $homeowner_id;
$query_types .= "i";

if ($property_filter) {
  $base_query .= " AND p.id = ?";
  $query_params[] = $property_filter;
  $query_types .= "i";
}

// Get total count for pagination
$count_stmt = $conn->prepare("SELECT COUNT(*) as total " . $base_query);
$count_stmt->bind_param($query_types, ...$query_params);
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_requests = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_requests / $limit);

// Get rental requests with pagination
$query = "SELECT r.id, r.property_id, p.title as property_title, 
          t.first_name, t.last_name, t.phone, t.email, t.tenant_id,
          r.message, r.request_date, r.status, r.response_date,
          r.police_status, r.police_verification_date, r.police_notes
          " . $base_query . "
          ORDER BY r.request_date DESC LIMIT ? OFFSET ?";
$query_params[] = $limit;
$query_params[] = $offset;
$query_types .= "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($query_types, ...$query_params);
$stmt->execute();
$requests_result = $stmt->get_result();
$rental_requests = [];
while ($row = $requests_result->fetch_assoc()) {
  $rental_requests[] = $row;
}

// Get properties for filter dropdown
$stmt = $conn->prepare("SELECT id, title FROM properties WHERE homeowner_id = ? ORDER BY title");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$properties_result = $stmt->get_result();
$properties = [];
while ($row = $properties_result->fetch_assoc()) {
  $properties[] = $row;
}

// Handle request status update
if (isset($_POST['update_request']) && isset($_POST['request_id']) && isset($_POST['status'])) {
  $request_id = $_POST['request_id'];
  $status = $_POST['status'];
  $response_message = $_POST['response_message'] ?? '';

  // Verify the request belongs to this homeowner's property
  $check_stmt = $conn->prepare("SELECT r.id 
                               FROM rental_requests r
                               JOIN properties p ON r.property_id = p.id
                               WHERE r.id = ? AND p.homeowner_id = ?");
  $check_stmt->bind_param("ii", $request_id, $homeowner_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows > 0) {
    // Update the request
    $update_stmt = $conn->prepare("UPDATE rental_requests 
                                  SET status = ?, response_message = ?, response_date = NOW() 
                                  WHERE id = ?");
    $update_stmt->bind_param("ssi", $status, $response_message, $request_id);

    if ($update_stmt->execute()) {
      $update_success = true;

      // If approved, update property status to rented
      if ($status === 'approved') {
        $property_id = $_POST['property_id'];
        $update_property_stmt = $conn->prepare("UPDATE properties SET status = 'rented' WHERE id = ?");
        $update_property_stmt->bind_param("i", $property_id);
        $update_property_stmt->execute();
      }

      // Refresh the rental requests
      $stmt = $conn->prepare($query);
      $stmt->bind_param($query_types, ...$query_params);
      $stmt->execute();
      $requests_result = $stmt->get_result();
      $rental_requests = [];
      while ($row = $requests_result->fetch_assoc()) {
        $rental_requests[] = $row;
      }
    } else {
      $update_error = "Failed to update request. Please try again.";
    }
  } else {
    $update_error = "You don't have permission to update this request.";
  }
}

// Handle police verification request
if (isset($_POST['request_verification']) && isset($_POST['request_id'])) {
  $request_id = $_POST['request_id'];

  // Get property and tenant IDs
  $info_stmt = $conn->prepare("SELECT property_id, tenant_id FROM rental_requests WHERE id = ?");
  $info_stmt->bind_param("i", $request_id);
  $info_stmt->execute();
  $info_result = $info_stmt->get_result();
  $request_info = $info_result->fetch_assoc();

  if ($request_info) {
    // Update the police_status to 'pending' in rental_requests table
    $update_stmt = $conn->prepare("UPDATE rental_requests SET police_status = 'pending' WHERE id = ?");
    $update_stmt->bind_param("i", $request_id);

    if ($update_stmt->execute()) {
      $verification_success = "Police verification request has been submitted.";

      // Refresh the rental requests
      $stmt = $conn->prepare($query);
      $stmt->bind_param($query_types, ...$query_params);
      $stmt->execute();
      $requests_result = $stmt->get_result();
      $rental_requests = [];
      while ($row = $requests_result->fetch_assoc()) {
        $rental_requests[] = $row;
      }
    } else {
      $verification_error = "Failed to request police verification. Please try again.";
    }
  } else {
    $verification_error = "Invalid request.";
  }
}

// Get user information for the header
$user_first_name = isset($_SESSION['first_name']) ? $_SESSION['first_name'] : 'User';
$user_last_name = isset($_SESSION['last_name']) ? $_SESSION['last_name'] : '';
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rental Requests - Homeowner Dashboard</title>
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

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 8px 16px;
      border-radius: 4px;
      font-weight: 500;
      cursor: pointer;
      transition: all 0.3s ease;
      border: none;
    }

    .btn i {
      margin-right: 8px;
    }

    .btn-primary {
      background-color: var(--primary-color);
      color: var(--white-color);
    }

    .btn-primary:hover {
      background-color: #3a5bd9;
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

    .btn-info {
      background-color: var(--info-color);
      color: var(--white-color);
    }

    .btn-info:hover {
      background-color: #138496;
    }

    .btn-sm {
      padding: 5px 10px;
      font-size: 0.875rem;
    }

    /* Cards */
    .card {
      background-color: var(--white-color);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      margin-bottom: 20px;
    }

    .card-header {
      padding: 15px 20px;
      border-bottom: 1px solid var(--border-color);
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .card-header h2 {
      font-size: 1.2rem;
      margin: 0;
      color: var(--dark-color);
    }

    .card-body {
      padding: 20px;
    }

    /* Filter Section */
    .filter-section {
      display: flex;
      align-items: center;
      gap: 15px;
      margin-bottom: 20px;
      flex-wrap: wrap;
    }

    .filter-section select {
      padding: 8px 12px;
      border: 1px solid var(--border-color);
      border-radius: 4px;
      background-color: var(--white-color);
      min-width: 200px;
    }

    /* Table Styles */
    .table-responsive {
      overflow-x: auto;
    }

    .table {
      width: 100%;
      border-collapse: collapse;
    }

    .table th,
    .table td {
      padding: 12px 15px;
      text-align: left;
      border-bottom: 1px solid var(--border-color);
    }

    .table th {
      background-color: var(--light-color);
      font-weight: 600;
      color: var(--dark-color);
    }

    .table tbody tr:hover {
      background-color: rgba(0, 0, 0, 0.02);
    }

    .table .status {
      display: inline-block;
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: 600;
      text-align: center;
      min-width: 80px;
    }

    .table .status.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .table .status.approved {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .table .status.rejected {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .table .status.verified {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
    }

    .table .actions {
      display: flex;
      gap: 5px;
    }

    /* Pagination */
    .pagination {
      display: flex;
      justify-content: center;
      margin-top: 20px;
    }

    .pagination .page-item {
      margin: 0 5px;
    }

    .pagination .page-link {
      display: block;
      padding: 8px 12px;
      border-radius: 4px;
      background-color: var(--white-color);
      color: var(--primary-color);
      border: 1px solid var(--border-color);
      transition: all 0.3s ease;
    }

    .pagination .page-link:hover {
      background-color: var(--primary-color);
      color: var(--white-color);
      border-color: var(--primary-color);
    }

    .pagination .page-item.active .page-link {
      background-color: var(--primary-color);
      color: var(--white-color);
      border-color: var(--primary-color);
    }

    .pagination .page-item.disabled .page-link {
      color: var(--secondary-color);
      pointer-events: none;
      background-color: var(--light-color);
      border-color: var(--border-color);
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
      background-color: rgba(0, 0, 0, 0.5);
    }

    .modal-content {
      background-color: var(--white-color);
      margin: 10% auto;
      padding: 0;
      border-radius: 5px;
      box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
      width: 500px;
      max-width: 90%;
      position: relative;
    }

    .modal-header {
      padding: 15px 20px;
      border-bottom: 1px solid var(--border-color);
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .modal-header h3 {
      margin: 0;
      font-size: 1.2rem;
      color: var(--dark-color);
    }

    .close {
      color: var(--secondary-color);
      font-size: 1.5rem;
      font-weight: bold;
      cursor: pointer;
    }

    .close:hover {
      color: var(--dark-color);
    }

    .modal-body {
      padding: 20px;
    }

    .modal-footer {
      padding: 15px 20px;
      border-top: 1px solid var(--border-color);
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }

    /* Form Styles */
    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
      color: var(--dark-color);
    }

    .form-control {
      width: 100%;
      padding: 10px;
      border: 1px solid var(--border-color);
      border-radius: 4px;
      font-size: 1rem;
    }

    .form-control:focus {
      outline: none;
      border-color: var(--primary-color);
    }

    textarea.form-control {
      min-height: 100px;
      resize: vertical;
    }

    /* Responsive Styles */
    @media (max-width: 992px) {
      .sidebar {
        width: var(--sidebar-collapsed-width);
      }

      .sidebar .logo span,
      .sidebar-menu ul li a span {
        display: none;
      }

      .sidebar-menu ul li a {
        justify-content: center;
        padding: 12px;
      }

      .sidebar-menu ul li a i {
        margin-right: 0;
      }

      .main-content {
        margin-left: var(--sidebar-collapsed-width);
      }

      .hamburger {
        display: block;
      }
    }

    @media (max-width: 768px) {
      .main-content {
        margin-left: 0;
      }

      .sidebar {
        transform: translateX(-100%);
      }

      .sidebar.show {
        transform: translateX(0);
      }

      .top-navbar {
        position: fixed;
        width: 100%;
      }

      .dashboard-content {
        padding-top: 80px;
      }

      .filter-section {
        flex-direction: column;
        align-items: flex-start;
      }

      .filter-section select {
        width: 100%;
      }
    }

    @media (max-width: 576px) {
      .card-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .modal-content {
        margin: 20% auto;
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
            <a href="manage_properties_homeowner.php">
              <i class="fas fa-building"></i>
              <span>My Properties</span>
            </a>
          </li>
          <li class="active">
            <a href="rental_requests.php">
              <i class="fas fa-envelope"></i>
              <span>Rental Requests</span>
            </a>
          </li>

          <li>
            <a href="homeowner_payment.php">
              <i class="fas fa-credit-card"></i>
              <span>Payment</span>
            </a>
          </li>
          <li>
            <a href="profile.php">
              <i class="fas fa-user-circle"></i>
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
      <!-- Top Navbar -->
      <div class="top-navbar">
        <div class="hamburger" id="sidebar-toggle">
          <i class="fas fa-bars"></i>
        </div>
        <div class="user-info">
          <div class="notification">
            <i class="fas fa-bell"></i>
            <?php if (isset($notification_count) && $notification_count > 0): ?>
              <span class="badge"><?= $notification_count ?></span>
            <?php endif; ?>
          </div>
          <div class="user">
            <img src="https://via.placeholder.com/35" alt="User Avatar">
            <span><?= htmlspecialchars($user_first_name . ' ' . $user_last_name) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Rental Requests</h1>
          <p>Manage rental requests for your properties</p>
        </div>

        <?php if (isset($update_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Request status updated successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($update_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($update_error) ?>
          </div>
        <?php endif; ?>

        <?php if (isset($verification_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($verification_success) ?>
          </div>
        <?php endif; ?>

        <?php if (isset($verification_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($verification_error) ?>
          </div>
        <?php endif; ?>

        <!-- Filter Section -->
        <div class="filter-section">
          <form action="rental_requests.php" method="get" class="filter-form">
            <select name="property_id" id="property_filter" onchange="this.form.submit()">
              <option value="">All Properties</option>
              <?php foreach ($properties as $property): ?>
                <option value="<?= $property['id'] ?>" <?= $property_filter == $property['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($property['title']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>

        <!-- Rental Requests Card -->
        <div class="card">
          <div class="card-header">
            <h2>Rental Requests</h2>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <?php if (count($rental_requests) > 0): ?>
                <table class="table">
                  <thead>
                    <tr>
                      <th>Tenant</th>
                      <th>Property</th>
                      <th>Request Date</th>
                      <th>Status</th>
                      <th>Police Verification</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rental_requests as $request): ?>
                      <tr>
                        <td>
                          <div><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></div>
                          <small><?= htmlspecialchars($request['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($request['property_title']) ?></td>
                        <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                        <td>
                          <span class="status <?= strtolower($request['status']) ?>">
                            <?= ucfirst(htmlspecialchars($request['status'])) ?>
                          </span>
                        </td>
                        <td>
                          <?php if ($request['police_status'] === 'verified'): ?>
                            <span class="status verified">Verified</span>
                          <?php elseif ($request['police_status'] === 'rejected'): ?>
                            <span class="status rejected">Rejected</span>
                          <?php elseif ($request['police_status'] === 'pending'): ?>
                            <span class="status pending">Pending</span>
                          <?php else: ?>
                            <form action="rental_requests.php" method="post">
                              <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                              <button type="submit" name="request_verification" class="btn btn-sm btn-info">
                                <i class="fas fa-shield-alt"></i> Request Verification
                              </button>
                            </form>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="actions">
                            <button class="btn btn-sm btn-primary" onclick="viewRequest(<?= $request['id'] ?>)">
                              <i class="fas fa-eye"></i> View
                            </button>
                            <?php if ($request['status'] === 'pending'): ?>
                              <button class="btn btn-sm btn-success" onclick="approveRequest(<?= $request['id'] ?>, <?= $request['property_id'] ?>)">
                                <i class="fas fa-check"></i> Approve
                              </button>
                              <button class="btn btn-sm btn-danger" onclick="rejectRequest(<?= $request['id'] ?>)">
                                <i class="fas fa-times"></i> Reject
                              </button>
                            <?php endif; ?>
                            <a href="view_tenant_details.php?tenant_id=<?= $request['tenant_id'] ?>" class="btn btn-sm btn-info">
                              <i class="fas fa-user"></i> Tenant Details
                            </a>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php else: ?>
                <p class="text-center">No rental requests found.</p>
              <?php endif; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
              <div class="pagination">
                <div class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                  <a class="page-link" href="?page=<?= $page - 1 ?><?= $property_filter ? '&property_id=' . $property_filter : '' ?>">
                    Previous
                  </a>
                </div>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                  <div class="page-item <?= $page == $i ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?><?= $property_filter ? '&property_id=' . $property_filter : '' ?>">
                      <?= $i ?>
                    </a>
                  </div>
                <?php endfor; ?>
                <div class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                  <a class="page-link" href="?page=<?= $page + 1 ?><?= $property_filter ? '&property_id=' . $property_filter : '' ?>">
                    Next
                  </a>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- View Request Modal -->
  <div id="viewRequestModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Request Details</h3>
        <span class="close" onclick="closeModal('viewRequestModal')">&times;</span>
      </div>
      <div class="modal-body" id="requestDetails">
        <!-- Content will be loaded dynamically -->
      </div>
    </div>
  </div>

  <!-- Approve Request Modal -->
  <div id="approveRequestModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Approve Rental Request</h3>
        <span class="close" onclick="closeModal('approveRequestModal')">&times;</span>
      </div>
      <div class="modal-body">
        <form id="approveForm" action="rental_requests.php" method="post">
          <input type="hidden" name="request_id" id="approve_request_id">
          <input type="hidden" name="property_id" id="approve_property_id">
          <input type="hidden" name="status" value="approved">

          <div class="form-group">
            <label for="response_message">Message to Tenant</label>
            <textarea name="response_message" id="response_message" class="form-control" placeholder="Enter a message for the tenant..."></textarea>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('approveRequestModal')">Cancel</button>
            <button type="submit" name="update_request" class="btn btn-success">Approve Request</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Reject Request Modal -->
  <div id="rejectRequestModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Reject Rental Request</h3>
        <span class="close" onclick="closeModal('rejectRequestModal')">&times;</span>
      </div>
      <div class="modal-body">
        <form id="rejectForm" action="rental_requests.php" method="post">
          <input type="hidden" name="request_id" id="reject_request_id">
          <input type="hidden" name="status" value="rejected">

          <div class="form-group">
            <label for="reject_response_message">Reason for Rejection</label>
            <textarea name="response_message" id="reject_response_message" class="form-control" placeholder="Enter the reason for rejection..." required></textarea>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeModal('rejectRequestModal')">Cancel</button>
            <button type="submit" name="update_request" class="btn btn-danger">Reject Request</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar on mobile
    document.getElementById('sidebar-toggle').addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('show');
    });

    // Modal functions
    function viewRequest(requestId) {
      // Show modal
      document.getElementById('viewRequestModal').style.display = 'block';

      // Load request details via AJAX
      fetch('get_request_details.php?request_id=' + requestId)
        .then(response => response.text())
        .then(data => {
          document.getElementById('requestDetails').innerHTML = data;
        })
        .catch(error => {
          document.getElementById('requestDetails').innerHTML = '<p class="text-danger">Error loading request details.</p>';
        });
    }

    function approveRequest(requestId, propertyId) {
      document.getElementById('approve_request_id').value = requestId;
      document.getElementById('approve_property_id').value = propertyId;
      document.getElementById('approveRequestModal').style.display = 'block';
    }

    function rejectRequest(requestId) {
      document.getElementById('reject_request_id').value = requestId;
      document.getElementById('rejectRequestModal').style.display = 'block';
    }

    function closeModal(modalId) {
      document.getElementById(modalId).style.display = 'none';
    }

    // Close modal when clicking outside
    window.onclick = function(event) {
      if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
      }
    }
  </script>
</body>

</html>