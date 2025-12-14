<?php
session_start();

// Check if user is logged in and is a homeowner
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'homeowner') {
  header("Location: login.php");
  exit();
}

// Database connection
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

// Check if tenant_id is provided
if (!isset($_GET['tenant_id']) || empty($_GET['tenant_id'])) {
  $_SESSION['error_message'] = "Tenant ID is required.";
  header("Location: rental_requests.php");
  exit();
}

$tenant_id = (int)$_GET['tenant_id'];

// Verify that the tenant has a rental request for one of this homeowner's properties
$check_stmt = $conn->prepare("SELECT r.id 
                             FROM rental_requests r
                             JOIN properties p ON r.property_id = p.id
                             WHERE r.tenant_id = ? AND p.homeowner_id = ?");
$check_stmt->bind_param("ii", $tenant_id, $homeowner_id);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

if ($check_result->num_rows === 0) {
  $_SESSION['error_message'] = "You don't have permission to view this tenant's details.";
  header("Location: rental_requests.php");
  exit();
}

// Get tenant details
$stmt = $conn->prepare("SELECT t.*, 
                       (SELECT COUNT(*) FROM rental_requests WHERE tenant_id = t.tenant_id) as total_requests,
                       (SELECT COUNT(*) FROM rental_requests WHERE tenant_id = t.tenant_id AND status = 'approved') as approved_requests
                       FROM tenants t
                       WHERE t.tenant_id = ?");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  $_SESSION['error_message'] = "Tenant not found.";
  header("Location: rental_requests.php");
  exit();
}

$tenant = $result->fetch_assoc();

// Check if tenant_documents table exists before querying it
$documents = [];
$table_exists = $conn->query("SHOW TABLES LIKE 'tenant_documents'");
if ($table_exists && $table_exists->num_rows > 0) {
  $docs_stmt = $conn->prepare("SELECT * FROM tenant_documents WHERE tenant_id = ?");
  $docs_stmt->bind_param("i", $tenant_id);
  $docs_stmt->execute();
  $docs_result = $docs_stmt->get_result();
  while ($doc = $docs_result->fetch_assoc()) {
    $documents[] = $doc;
  }
}

// Get rental history
$history_stmt = $conn->prepare("SELECT r.*, p.title as property_title, p.address, p.city
                               FROM rental_requests r
                               JOIN properties p ON r.property_id = p.id
                               WHERE r.tenant_id = ?
                               ORDER BY r.request_date DESC");
$history_stmt->bind_param("i", $tenant_id);
$history_stmt->execute();
$history_result = $history_stmt->get_result();
$rental_history = [];
while ($history = $history_result->fetch_assoc()) {
  $rental_history[] = $history;
}

// Check if there are any police verifications
$police_stmt = $conn->prepare("SELECT r.police_status, r.police_verification_date, r.police_notes
                              FROM rental_requests r
                              WHERE r.tenant_id = ? AND r.police_status IS NOT NULL
                              ORDER BY r.police_verification_date DESC
                              LIMIT 1");
$police_stmt->bind_param("i", $tenant_id);
$police_stmt->execute();
$police_result = $police_stmt->get_result();
$police_verification = $police_result->fetch_assoc();

// Check for criminal records
$criminal_records = [];
$table_name = "criminal_records";
$table_check = $conn->query("SHOW TABLES LIKE 'criminal_records'");
if (!($table_check && $table_check->num_rows > 0)) {
  $table_check = $conn->query("SHOW TABLES LIKE 'criminal_recordss'");
  if ($table_check && $table_check->num_rows > 0) {
    $table_name = "criminal_recordss";
  }
}

if ($table_name) {
  $criminal_stmt = $conn->prepare("SELECT * FROM $table_name WHERE tenant_id = ? ORDER BY date_reported DESC");
  $criminal_stmt->bind_param("i", $tenant_id);
  $criminal_stmt->execute();
  $criminal_result = $criminal_stmt->get_result();
  while ($record = $criminal_result->fetch_assoc()) {
    $criminal_records[] = $record;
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
  <title>Tenant Details - Homeowner Dashboard</title>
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
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark-color);
      margin-bottom: 5px;
    }

    .page-header p {
      color: var(--secondary-color);
    }

    .back-btn {
      display: inline-flex;
      align-items: center;
      padding: 8px 16px;
      background-color: var(--light-color);
      color: var(--secondary-color);
      border-radius: 4px;
      transition: all 0.3s ease;
    }

    .back-btn i {
      margin-right: 8px;
    }

    .back-btn:hover {
      background-color: var(--secondary-color);
      color: var(--white-color);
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

    .alert-warning {
      background-color: rgba(255, 193, 7, 0.1);
      border-left: 4px solid var(--warning-color);
      color: var(--warning-color);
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

    /* Tenant Profile */
    .tenant-profile {
      display: flex;
      flex-wrap: wrap;
      gap: 20px;
    }

    .tenant-photo {
      width: 150px;
      height: 150px;
      border-radius: 50%;
      overflow: hidden;
      border: 5px solid var(--light-color);
    }

    .tenant-photo img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .tenant-info {
      flex: 1;
      min-width: 300px;
    }

    .tenant-name {
      font-size: 1.5rem;
      font-weight: 600;
      margin-bottom: 5px;
      color: var(--dark-color);
    }

    .tenant-contact {
      margin-bottom: 15px;
      color: var(--secondary-color);
    }

    .tenant-contact i {
      margin-right: 8px;
      width: 20px;
      text-align: center;
    }

    .tenant-stats {
      display: flex;
      gap: 20px;
      margin-top: 15px;
    }

    .stat-item {
      background-color: var(--light-color);
      padding: 10px 15px;
      border-radius: 5px;
      text-align: center;
    }

    .stat-item .value {
      font-size: 1.2rem;
      font-weight: 600;
      color: var(--dark-color);
    }

    .stat-item .label {
      font-size: 0.8rem;
      color: var(--secondary-color);
    }

    /* Tenant Details */
    .tenant-details {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 15px;
    }

    .detail-item {
      margin-bottom: 10px;
    }

    .detail-item label {
      display: block;
      font-size: 0.8rem;
      color: var(--secondary-color);
      margin-bottom: 3px;
    }

    .detail-item p {
      font-weight: 500;
      margin: 0;
    }

    /* Documents */
    .documents {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 15px;
    }

    .document-item {
      border: 1px solid var(--border-color);
      border-radius: 5px;
      overflow: hidden;
    }

    .document-preview {
      height: 150px;
      background-color: var(--light-color);
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }

    .document-preview img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .document-preview i {
      font-size: 3rem;
      color: var(--secondary-color);
    }

    .document-info {
      padding: 10px;
    }

    .document-info h4 {
      margin: 0 0 5px;
      font-size: 0.9rem;
    }

    .document-info p {
      margin: 0;
      font-size: 0.8rem;
      color: var(--secondary-color);
    }

    .document-actions {
      display: flex;
      justify-content: space-between;
      padding: 10px;
      border-top: 1px solid var(--border-color);
    }

    .document-actions a {
      font-size: 0.8rem;
      color: var(--primary-color);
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

    .table .status.active {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .table .status.inactive {
      background-color: rgba(108, 117, 125, 0.1);
      color: var(--secondary-color);
    }

    /* Verification Status */
    .verification-status {
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
    }

    .verification-status.verified {
      background-color: rgba(40, 167, 69, 0.1);
      border-left: 4px solid var(--success-color);
    }

    .verification-status.rejected {
      background-color: rgba(220, 53, 69, 0.1);
      border-left: 4px solid var(--danger-color);
    }

    .verification-status.pending {
      background-color: rgba(255, 193, 7, 0.1);
      border-left: 4px solid var(--warning-color);
    }

    .verification-status h3 {
      margin-top: 0;
      margin-bottom: 10px;
      display: flex;
      align-items: center;
    }

    .verification-status h3 i {
      margin-right: 10px;
    }

    .verification-status p {
      margin: 5px 0;
    }

    .verification-status .date {
      font-size: 0.9rem;
      color: var(--secondary-color);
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

      .tenant-profile {
        flex-direction: column;
        align-items: center;
        text-align: center;
      }

      .tenant-stats {
        justify-content: center;
      }

      .tenant-details {
        grid-template-columns: 1fr;
      }
    }

    @media (max-width: 576px) {
      .card-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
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
            <a href="my_properties.php">
              <i class="fas fa-building"></i>
              <span>My Properties</span>
            </a>
          </li>
          <li>
            <a href="rental_requests.php">
              <i class="fas fa-envelope"></i>
              <span>Rental Requests</span>
            </a>
          </li>
          <li>
            <a href="tenants.php">
              <i class="fas fa-users"></i>
              <span>My Tenants</span>
            </a>
          </li>
          <li>
            <a href="tenant_payment.php">
              <i class="fas fa-money-bill-wave"></i>
              <span>Payments</span>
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
          <div>
            <h1>Tenant Details</h1>
            <p>View detailed information about the tenant</p>
          </div>
          <a href="rental_requests.php" class="back-btn">
            <i class="fas fa-arrow-left"></i> Back to Rental Requests
          </a>
        </div>

        <?php if (isset($_SESSION['success_message'])): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success_message']) ?>
          </div>
          <?php unset($_SESSION['success_message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error_message'])): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error_message']) ?>
          </div>
          <?php unset($_SESSION['error_message']); ?>
        <?php endif; ?>

        <!-- Tenant Profile Card -->
        <div class="card">
          <div class="card-header">
            <h2>Tenant Profile</h2>
          </div>
          <div class="card-body">
            <div class="tenant-profile">
              <div class="tenant-photo">
                <img src="<?= !empty($tenant['photo']) ? 'data:image/jpeg;base64,' . base64_encode($tenant['photo']) : 'https://via.placeholder.com/150' ?>" alt="Tenant Photo">
              </div>
              <div class="tenant-info">
                <h3 class="tenant-name"><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></h3>
                <div class="tenant-contact">
                  <p><i class="fas fa-phone"></i> <?= htmlspecialchars($tenant['phone']) ?></p>
                  <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($tenant['email']) ?></p>
                  <p><i class="fas fa-id-card"></i> <?= htmlspecialchars($tenant['id_number']) ?></p>
                </div>
                <div class="tenant-stats">
                  <div class="stat-item">
                    <div class="value"><?= $tenant['total_requests'] ?></div>
                    <div class="label">Total Requests</div>
                  </div>
                  <div class="stat-item">
                    <div class="value"><?= $tenant['approved_requests'] ?></div>
                    <div class="label">Approved Requests</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Police Verification Status -->
        <?php if ($police_verification): ?>
          <div class="verification-status <?= strtolower($police_verification['police_status']) ?>">
            <h3>
              <?php if ($police_verification['police_status'] === 'verified'): ?>
                <i class="fas fa-check-circle"></i> Police Verification: Verified
              <?php elseif ($police_verification['police_status'] === 'rejected'): ?>
                <i class="fas fa-times-circle"></i> Police Verification: Rejected
              <?php else: ?>
                <i class="fas fa-clock"></i> Police Verification: Pending
              <?php endif; ?>
            </h3>
            <?php if (!empty($police_verification['police_notes'])): ?>
              <p><strong>Notes:</strong> <?= htmlspecialchars($police_verification['police_notes']) ?></p>
            <?php endif; ?>
            <?php if (!empty($police_verification['police_verification_date'])): ?>
              <p class="date">Verified on: <?= date('F d, Y', strtotime($police_verification['police_verification_date'])) ?></p>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <!-- Criminal Records Warning -->
        <?php if (count($criminal_records) > 0): ?>
          <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> This tenant has <?= count($criminal_records) ?> criminal record(s) in the system. Please review carefully before approving any rental requests.
          </div>
        <?php endif; ?>

        <!-- Tenant Details Card -->
        <div class="card">
          <div class="card-header">
            <h2>Personal Information</h2>
          </div>
          <div class="card-body">
            <div class="tenant-details">
              <div class="detail-item">
                <label>Date of Birth</label>
                <p><?= !empty($tenant['dob']) ? date('F d, Y', strtotime($tenant['dob'])) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>Gender</label>
                <p><?= !empty($tenant['gender']) ? htmlspecialchars(ucfirst($tenant['gender'])) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>ID Type</label>
                <p><?= !empty($tenant['id_type']) ? htmlspecialchars(ucfirst($tenant['id_type'])) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>Occupation</label>
                <p><?= !empty($tenant['occupation']) ? htmlspecialchars($tenant['occupation']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>Budget</label>
                <p><?= !empty($tenant['budget']) ? '$' . number_format($tenant['budget'], 2) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>Current Address</label>
                <p><?= !empty($tenant['detailed_address']) ? htmlspecialchars($tenant['detailed_address']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>City</label>
                <p><?= !empty($tenant['city']) ? htmlspecialchars($tenant['city']) : 'Not provided' ?></p>
              </div>
              <div class="detail-item">
                <label>Region</label>
                <p><?= !empty($tenant['region']) ? htmlspecialchars($tenant['region']) : 'Not provided' ?></p>
              </div>
            </div>
          </div>
        </div>

        <!-- ID Documents Card -->
        <div class="card">
          <div class="card-header">
            <h2>ID Documents</h2>
          </div>
          <div class="card-body">
            <div class="documents">
              <?php if (!empty($tenant['id_front']) || !empty($tenant['id_back'])): ?>
                <?php if (!empty($tenant['id_front'])): ?>
                  <div class="document-item">
                    <div class="document-preview">
                      <img src="data:image/jpeg;base64,<?= base64_encode($tenant['id_front']) ?>" alt="ID Front">
                    </div>
                    <div class="document-info">
                      <h4>ID Front</h4>
                      <p>ID Type: <?= htmlspecialchars(ucfirst($tenant['id_type'])) ?></p>
                    </div>
                  </div>
                <?php endif; ?>

                <?php if (!empty($tenant['id_back'])): ?>
                  <div class="document-item">
                    <div class="document-preview">
                      <img src="data:image/jpeg;base64,<?= base64_encode($tenant['id_back']) ?>" alt="ID Back">
                    </div>
                    <div class="document-info">
                      <h4>ID Back</h4>
                      <p>ID Type: <?= htmlspecialchars(ucfirst($tenant['id_type'])) ?></p>
                    </div>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <p>No ID documents available for this tenant.</p>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Rental History Card -->
        <div class="card">
          <div class="card-header">
            <h2>Rental History</h2>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <?php if (count($rental_history) > 0): ?>
                <table class="table">
                  <thead>
                    <tr>
                      <th>Property</th>
                      <th>Request Date</th>
                      <th>Status</th>
                      <th>Police Verification</th>
                      <th>Response Date</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rental_history as $history): ?>
                      <tr>
                        <td><?= htmlspecialchars($history['property_title']) ?><br>
                          <small><?= htmlspecialchars($history['address'] . ', ' . $history['city']) ?></small>
                        </td>
                        <td><?= date('M d, Y', strtotime($history['request_date'])) ?></td>
                        <td>
                          <span class="status <?= strtolower($history['status']) ?>">
                            <?= ucfirst(htmlspecialchars($history['status'])) ?>
                          </span>
                        </td>
                        <td>
                          <?php if ($history['police_status']): ?>
                            <span class="status <?= strtolower($history['police_status']) ?>">
                              <?= ucfirst(htmlspecialchars($history['police_status'])) ?>
                            </span>
                          <?php else: ?>
                            <span>Not requested</span>
                          <?php endif; ?>
                        </td>
                        <td><?= $history['response_date'] ? date('M d, Y', strtotime($history['response_date'])) : 'Pending' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              <?php else: ?>
                <p>No rental history found for this tenant.</p>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Criminal Records Card -->
        <?php if (count($criminal_records) > 0): ?>
          <div class="card">
            <div class="card-header">
              <h2>Criminal Records</h2>
            </div>
            <div class="card-body">
              <div class="table-responsive">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Case Number</th>
                      <th>Description</th>
                      <th>Status</th>
                      <th>Reported By</th>
                      <th>Date Reported</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($criminal_records as $record): ?>
                      <tr>
                        <td><?= htmlspecialchars($record['case_number']) ?></td>
                        <td><?= htmlspecialchars($record['description']) ?></td>
                        <td>
                          <span class="status <?= strtolower($record['status']) ?>">
                            <?= ucfirst(htmlspecialchars($record['status'])) ?>
                          </span>
                        </td>
                        <td><?= htmlspecialchars($record['reported_by']) ?></td>
                        <td><?= date('M d, Y', strtotime($record['date_reported'])) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar on mobile
    document.getElementById('sidebar-toggle').addEventListener('click', function() {
      document.querySelector('.sidebar').classList.toggle('show');
    });

    // Close sidebar when clicking outside on mobile
    document.addEventListener('click', function(event) {
      const sidebar = document.querySelector('.sidebar');
      const hamburger = document.getElementById('sidebar-toggle');

      if (window.innerWidth <= 768 &&
        sidebar.classList.contains('show') &&
        !sidebar.contains(event.target) &&
        !hamburger.contains(event.target)) {
        sidebar.classList.remove('show');
      }
    });
  </script>
</body>

</html>