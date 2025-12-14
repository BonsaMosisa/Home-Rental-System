<?php
session_start();

// Check if user is logged in and is a homeowner
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'homeowner') {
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

// Get homeowner information
$homeowner_id = $_SESSION['homeowner_id'];
$stmt = $conn->prepare("SELECT first_name, last_name, email, phone, photo FROM homeowners WHERE homeowner_id = ?");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$result = $stmt->get_result();
$homeowner = $result->fetch_assoc();

// Get homeowner's properties
$stmt = $conn->prepare("SELECT id, title, price, status FROM properties WHERE homeowner_id = ?");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$properties_result = $stmt->get_result();
$properties = [];
while ($row = $properties_result->fetch_assoc()) {
  $properties[] = $row;
}

// Mock payment data - in a real app, this would come from the database
$payment_history = [
  [
    'id' => 1,
    'property_title' => 'Luxury Apartment in Bole',
    'tenant_name' => 'John Doe',
    'amount' => 15000,
    'payment_date' => '2023-04-15',
    'payment_method' => 'TeleBirr',
    'status' => 'completed',
    'payment_for' => 'April 2023 Rent'
  ],
  [
    'id' => 2,
    'property_title' => 'Luxury Apartment in Bole',
    'tenant_name' => 'John Doe',
    'amount' => 15000,
    'payment_date' => '2023-05-14',
    'payment_method' => 'TeleBirr',
    'status' => 'completed',
    'payment_for' => 'May 2023 Rent'
  ],
  [
    'id' => 3,
    'property_title' => 'Luxury Apartment in Bole',
    'tenant_name' => 'John Doe',
    'amount' => 15000,
    'payment_date' => '2023-06-16',
    'payment_method' => 'MPesa',
    'status' => 'completed',
    'payment_for' => 'June 2023 Rent'
  ],
  [
    'id' => 4,
    'property_title' => 'Luxury Apartment in Bole',
    'tenant_name' => 'John Doe',
    'amount' => 15000,
    'payment_date' => '2023-07-15',
    'payment_method' => 'MPesa',
    'status' => 'pending',
    'payment_for' => 'July 2023 Rent'
  ]
];

// Mock upcoming payments
$upcoming_payments = [
  [
    'id' => 5,
    'property_title' => 'Luxury Apartment in Bole',
    'tenant_name' => 'John Doe',
    'amount' => 15000,
    'due_date' => '2023-08-15',
    'status' => 'pending',
    'payment_for' => 'August 2023 Rent'
  ],
  [
    'id' => 6,
    'property_title' => 'Luxury Apartment in Bole',
    'tenant_name' => 'John Doe',
    'amount' => 15000,
    'due_date' => '2023-09-15',
    'status' => 'pending',
    'payment_for' => 'September 2023 Rent'
  ]
];

// Mock payment methods
$payment_methods = [
  [
    'id' => 1,
    'method_type' => 'TeleBirr',
    'account_number' => '0912345678',
    'is_default' => 1
  ],
  [
    'id' => 2,
    'method_type' => 'MPesa',
    'account_number' => '0987654321',
    'is_default' => 0
  ]
];

// Calculate payment statistics
$total_received = array_sum(array_map(function ($payment) {
  return $payment['status'] === 'completed' ? $payment['amount'] : 0;
}, $payment_history));

$pending_count = count(array_filter($upcoming_payments, function ($payment) {
  return $payment['status'] === 'pending';
}));

$overdue_count = 0; // In a real app, you would calculate this

// Handle payment method submission (just for UI demonstration)
$method_success = false;
$method_error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_payment_method'])) {
  // This is just for demonstration - no actual saving
  $method_success = true;
}

// Handle payment confirmation (just for UI demonstration)
$confirm_success = false;
$confirm_error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_payment'])) {
  // This is just for demonstration - no actual confirmation
  $confirm_success = true;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Payment Management - Homeowner Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

    /* Stats Cards */
    .stats-cards {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
      gap: 20px;
      margin-bottom: 30px;
    }

    .card {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
    }

    .stats-card {
      display: flex;
      align-items: center;
    }

    .card-icon {
      width: 50px;
      height: 50px;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-right: 15px;
      font-size: 1.5rem;
      color: var(--white-color);
    }

    .card-icon.blue {
      background-color: var(--primary-color);
    }

    .card-icon.green {
      background-color: var(--success-color);
    }

    .card-icon.orange {
      background-color: var(--warning-color);
    }

    .card-icon.red {
      background-color: var(--danger-color);
    }

    .card-info h3 {
      font-size: 1.8rem;
      margin-bottom: 5px;
      color: var(--dark-color);
    }

    .card-info p {
      color: var(--secondary-color);
      font-size: 0.9rem;
    }

    /* Section Styles */
    .section {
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
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border-color);
    }

    .section-header h2 {
      font-size: 1.3rem;
      color: var(--dark-color);
    }

    /* Tabs */
    .tabs {
      display: flex;
      border-bottom: 1px solid var(--border-color);
      margin-bottom: 20px;
    }

    .tab {
      padding: 10px 20px;
      cursor: pointer;
      border-bottom: 2px solid transparent;
      transition: all 0.3s ease;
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

    /* Forms */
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
      border: 1px solid var(--border-color);
      border-radius: 5px;
      font-size: 1rem;
    }

    .form-control:focus {
      outline: none;
      border-color: var(--primary-color);
    }

    .form-check {
      display: flex;
      align-items: center;
      margin-bottom: 10px;
    }

    .form-check input {
      margin-right: 10px;
    }

    /* Buttons */
    .btn {
      padding: 10px 20px;
      border-radius: 5px;
      border: none;
      cursor: pointer;
      font-size: 1rem;
      transition: all 0.3s ease;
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

    /* Tables */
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
      font-weight: 600;
      color: var(--secondary-color);
      background-color: #f8f9fa;
    }

    .table tbody tr:hover {
      background-color: rgba(0, 0, 0, 0.02);
    }

    /* Status Badges */
    .status-badge {
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 500;
      display: inline-block;
    }

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .status-badge.completed {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.failed {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .status-badge.overdue {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .status-badge.paid {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    /* Payment Methods */
    .payment-methods {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 20px;
      margin-top: 20px;
    }

    .payment-method-card {
      border: 1px solid var(--border-color);
      border-radius: 10px;
      padding: 15px;
      position: relative;
    }

    .payment-method-card.default {
      border-color: var(--primary-color);
    }

    .default-badge {
      position: absolute;
      top: 10px;
      right: 10px;
      background-color: var(--primary-color);
      color: var(--white-color);
      padding: 3px 8px;
      border-radius: 20px;
      font-size: 0.7rem;
    }

    .payment-method-icon {
      font-size: 2rem;
      margin-bottom: 10px;
      color: var(--primary-color);
    }

    .payment-method-details h4 {
      margin-bottom: 5px;
    }

    .payment-method-details p {
      color: var(--secondary-color);
      margin-bottom: 10px;
    }

    /* Payment Progress */
    .payment-progress {
      margin-top: 20px;
    }

    .progress-container {
      margin-bottom: 20px;
    }

    .progress-label {
      display: flex;
      justify-content: space-between;
      margin-bottom: 5px;
    }

    .progress-bar-container {
      height: 10px;
      background-color: #e9ecef;
      border-radius: 5px;
      overflow: hidden;
    }

    .progress-bar {
      height: 100%;
      background-color: var(--primary-color);
      border-radius: 5px;
    }

    /* Charts */
    .chart-container {
      position: relative;
      margin: auto;
      height: 300px;
      width: 100%;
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
      margin: 10% auto;
      padding: 20px;
      border: 1px solid #888;
      width: 50%;
      border-radius: 10px;
      box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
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
    }

    .modal-header {
      padding-bottom: 10px;
      margin-bottom: 20px;
      border-bottom: 1px solid var(--border-color);
    }

    .modal-footer {
      padding-top: 10px;
      margin-top: 20px;
      border-top: 1px solid var(--border-color);
      display: flex;
      justify-content: flex-end;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .hamburger {
        display: block;
      }

      .sidebar {
        width: var(--sidebar-width);
        transform: translateX(-100%);
      }

      .main-content {
        margin-left: 0;
      }

      .sidebar-collapsed .sidebar {
        transform: translateX(0);
        width: var(--sidebar-width);
      }

      .stats-cards {
        grid-template-columns: 1fr;
      }

      .modal-content {
        width: 90%;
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
          <li>
            <a href="maintenance_requests.php">
              <i class="fas fa-tools"></i>
              <span>Maintenance</span>
            </a>
          </li>
          <li class="active">
            <a href="homeowner_payment.php">
              <i class="fas fa-credit-card"></i>
              <span>Payment</span>
            </a>
          </li>
          <li>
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
          <div class="notification">
            <i class="fas fa-bell"></i>
            <?php if ($pending_count > 0): ?>
              <span class="badge"><?= $pending_count ?></span>
            <?php endif; ?>
          </div>
          <div class="user">
            <?php if (!empty($homeowner['photo'])): ?>
              <img src="data:image/jpeg;base64,<?= base64_encode($homeowner['photo']) ?>" alt="User">
            <?php else: ?>
              <img src="Images/default-user.png" alt="User">
            <?php endif; ?>
            <span><?= htmlspecialchars($homeowner['first_name'] . ' ' . $homeowner['last_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Payment Management</h1>
          <p>Track and manage rental payments from your tenants</p>
        </div>

        <?php if ($confirm_success): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Payment confirmed successfully.
          </div>
        <?php endif; ?>

        <?php if ($confirm_error): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $confirm_error ?>
          </div>
        <?php endif; ?>

        <?php if ($method_success): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Payment method saved successfully.
          </div>
        <?php endif; ?>

        <?php if ($method_error): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $method_error ?>
          </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-cards">
          <div class="card stats-card">
            <div class="card-icon blue">
              <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="card-info">
              <h3>ETB <?= number_format($total_received, 2) ?></h3>
              <p>Total Received</p>
            </div>
          </div>

          <div class="card stats-card">
            <div class="card-icon green">
              <i class="fas fa-calendar-check"></i>
            </div>
            <div class="card-info">
              <h3><?= count($payment_history) ?></h3>
              <p>Payments Received</p>
            </div>
          </div>

          <div class="card stats-card">
            <div class="card-icon orange">
              <i class="fas fa-clock"></i>
            </div>
            <div class="card-info">
              <h3><?= $pending_count ?></h3>
              <p>Pending Payments</p>
            </div>
          </div>

          <div class="card stats-card">
            <div class="card-icon red">
              <i class="fas fa-exclamation-circle"></i>
            </div>
            <div class="card-info">
              <h3><?= $overdue_count ?></h3>
              <p>Overdue Payments</p>
            </div>
          </div>
        </div>

        <!-- Payment Overview -->
        <div class="section">
          <div class="section-header">
            <h2>Payment Overview</h2>
          </div>

          <div class="row">
            <div class="col-md-6">
              <div class="chart-container">
                <canvas id="paymentChart"></canvas>
              </div>
            </div>
            <div class="col-md-6">
              <div class="payment-progress">
                <h3>Payment Collection Progress</h3>
                <div class="progress-container">
                  <div class="progress-label">
                    <span>Received Payments</span>
                    <span>75%</span>
                  </div>
                  <div class="progress-bar-container">
                    <div class="progress-bar" style="width: 75%"></div>
                  </div>
                </div>
                <div class="progress-container">
                  <div class="progress-label">
                    <span>Pending Payments</span>
                    <span>25%</span>
                  </div>
                  <div class="progress-bar-container">
                    <div class="progress-bar" style="width: 25%; background-color: var(--warning-color);"></div>
                  </div>
                </div>
                <div class="progress-container">
                  <div class="progress-label">
                    <span>Overdue Payments</span>
                    <span>0%</span>
                  </div>
                  <div class="progress-bar-container">
                    <div class="progress-bar" style="width: 0%; background-color: var(--danger-color);"></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Tabs Section -->
        <div class="section">
          <div class="tabs">
            <div class="tab active" data-tab="pending">Pending Payments</div>
            <div class="tab" data-tab="history">Payment History</div>
            <div class="tab" data-tab="settings">Payment Settings</div>
          </div>

          <!-- Pending Payments Tab -->
          <div class="tab-content active" id="pending-tab">
            <?php if (empty($upcoming_payments)): ?>
              <div class="empty-state">
                <i class="fas fa-calendar-check"></i>
                <p>You don't have any pending payments to confirm.</p>
              </div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Property</th>
                      <th>Tenant</th>
                      <th>Amount (ETB)</th>
                      <th>Due Date</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($upcoming_payments as $payment): ?>
                      <tr>
                        <td><?= htmlspecialchars($payment['property_title']) ?></td>
                        <td><?= htmlspecialchars($payment['tenant_name']) ?></td>
                        <td><?= number_format($payment['amount'], 2) ?></td>
                        <td><?= date('M d, Y', strtotime($payment['due_date'])) ?></td>
                        <td>
                          <span class="status-badge <?= strtolower($payment['status']) ?>">
                            <?= ucfirst($payment['status']) ?>
                          </span>
                        </td>
                        <td>
                          <button class="btn btn-primary btn-sm" onclick="openConfirmModal(<?= $payment['id'] ?>, '<?= htmlspecialchars($payment['property_title']) ?>', '<?= htmlspecialchars($payment['tenant_name']) ?>', <?= $payment['amount'] ?>, '<?= $payment['payment_for'] ?>')">
                            Confirm Payment
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <!-- Payment History Tab -->
          <div class="tab-content" id="history-tab">
            <?php if (empty($payment_history)): ?>
              <div class="empty-state">
                <i class="fas fa-history"></i>
                <p>You haven't received any payments yet.</p>
              </div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Property</th>
                      <th>Tenant</th>
                      <th>Amount (ETB)</th>
                      <th>Date</th>
                      <th>Method</th>
                      <th>Status</th>
                      <th>Details</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($payment_history as $payment): ?>
                      <tr>
                        <td><?= htmlspecialchars($payment['property_title']) ?></td>
                        <td><?= htmlspecialchars($payment['tenant_name']) ?></td>
                        <td><?= number_format($payment['amount'], 2) ?></td>
                        <td><?= date('M d, Y', strtotime($payment['payment_date'])) ?></td>
                        <td><?= $payment['payment_method'] ?></td>
                        <td>
                          <span class="status-badge <?= strtolower($payment['status']) ?>">
                            <?= ucfirst($payment['status']) ?>
                          </span>
                        </td>
                        <td>
                          <button class="btn btn-sm btn-primary" onclick="viewPaymentDetails(<?= $payment['id'] ?>)">
                            View
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <!-- Payment Settings Tab -->
          <div class="tab-content" id="settings-tab">
            <div class="section-header">
              <h3>Your Payment Methods</h3>
              <button class="btn btn-primary" onclick="openAddMethodModal()">
                <i class="fas fa-plus"></i> Add Payment Method
              </button>
            </div>

            <?php if (empty($payment_methods)): ?>
              <div class="empty-state">
                <i class="fas fa-credit-card"></i>
                <p>You haven't added any payment methods yet.</p>
                <button class="btn btn-primary" onclick="openAddMethodModal()">
                  Add Your First Payment Method
                </button>
              </div>
            <?php else: ?>
              <div class="payment-methods">
                <?php foreach ($payment_methods as $method): ?>
                  <div class="payment-method-card <?= $method['is_default'] ? 'default' : '' ?>">
                    <?php if ($method['is_default']): ?>
                      <span class="default-badge">Default</span>
                    <?php endif; ?>

                    <div class="payment-method-icon">
                      <?php if ($method['method_type'] === 'TeleBirr'): ?>
                        <i class="fas fa-mobile-alt"></i>
                      <?php elseif ($method['method_type'] === 'MPesa'): ?>
                        <i class="fas fa-money-bill-wave"></i>
                      <?php else: ?>
                        <i class="fas fa-credit-card"></i>
                      <?php endif; ?>
                    </div>

                    <div class="payment-method-details">
                      <h4><?= $method['method_type'] ?></h4>
                      <p>Account: <?= substr($method['account_number'], 0, 4) . '****' . substr($method['account_number'], -4) ?></p>
                      <div class="actions">
                        <button class="btn btn-sm btn-primary" onclick="setDefaultMethod(<?= $method['id'] ?>)">
                          Set as Default
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="removeMethod(<?= $method['id'] ?>)">
                          Remove
                        </button>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <div class="section-header" style="margin-top: 30px;">
              <h3>Payment Schedule Settings</h3>
            </div>

            <form method="post" action="homeowner_payment.php">
              <div class="form-group">
                <label>Default Payment Day</label>
                <select class="form-control" name="default_payment_day">
                  <?php for ($i = 1; $i <= 28; $i++): ?>
                    <option value="<?= $i ?>" <?= $i === 15 ? 'selected' : '' ?>><?= $i ?></option>
                  <?php endfor; ?>
                </select>
                <small class="text-muted">This is the day of the month when rent payments are due.</small>
              </div>

              <div class="form-group">
                <label>Grace Period (Days)</label>
                <input type="number" class="form-control" name="grace_period" value="5" min="0" max="15">
                <small class="text-muted">Number of days after the due date before a payment is marked as overdue.</small>
              </div>

              <div class="form-group">
                <label>Late Fee</label>
                <div class="input-group">
                  <input type="number" class="form-control" name="late_fee" value="500" min="0">
                  <div class="input-group-append">
                    <span class="input-group-text">ETB</span>
                  </div>
                </div>
                <small class="text-muted">Fee charged for late payments.</small>
              </div>

              <button type="submit" class="btn btn-primary" name="save_payment_settings">
                Save Settings
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Confirm Payment Modal -->
  <div id="confirm-modal" class="modal">
    <div class="modal-content">
      <span class="close" id="close-confirm-modal">&times;</span>
      <div class="modal-header">
        <h2>Confirm Payment</h2>
      </div>
      <form method="post" action="homeowner_payment.php">
        <input type="hidden" id="confirm-payment-id" name="payment_id">

        <div class="form-group">
          <label>Property</label>
          <p id="confirm-property-title"></p>
        </div>

        <div class="form-group">
          <label>Tenant</label>
          <p id="confirm-tenant-name"></p>
        </div>

        <div class="form-group">
          <label>Amount (ETB)</label>
          <input type="text" class="form-control" id="confirm-amount" name="amount" readonly>
        </div>

        <div class="form-group">
          <label>Payment For</label>
          <input type="text" class="form-control" id="confirm-payment-for" name="payment_for" readonly>
        </div>

        <div class="form-group">
          <label>Confirmation Notes (Optional)</label>
          <textarea class="form-control" name="notes" rows="3"></textarea>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-danger" id="cancel-confirm">Cancel</button>
          <button type="submit" class="btn btn-primary" name="confirm_payment">Confirm Payment</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Add Payment Method Modal -->
  <div id="add-method-modal" class="modal">
    <div class="modal-content">
      <span class="close" id="close-method-modal">&times;</span>
      <div class="modal-header">
        <h2>Add Payment Method</h2>
      </div>
      <form method="post" action="homeowner_payment.php">
        <div class="form-group">
          <label>Payment Method Type</label>
          <select class="form-control" name="method_type" required>
            <option value="">Select Method Type</option>
            <option value="TeleBirr">TeleBirr</option>
            <option value="MPesa">MPesa</option>
            <option value="Bank Account">Bank Account</option>
          </select>
        </div>

        <div class="form-group">
          <label>Account Number</label>
          <input type="text" class="form-control" name="account_number" required>
        </div>

        <div class="form-group">
          <label>Account Name (Optional)</label>
          <input type="text" class="form-control" name="account_name">
        </div>

        <div class="form-check">
          <input type="checkbox" id="default-method" name="is_default">
          <label for="default-method">Set as default payment method</label>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-danger" id="cancel-method">Cancel</button>
          <button type="submit" class="btn btn-primary" name="save_payment_method">Save Payment Method</button>
        </div>
      </form>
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

    // Tabs functionality
    const tabs = document.querySelectorAll('.tab');
    tabs.forEach(tab => {
      tab.addEventListener('click', () => {
        // Remove active class from all tabs
        tabs.forEach(t => t.classList.remove('active'));
        // Add active class to clicked tab
        tab.classList.add('active');

        // Hide all tab contents
        document.querySelectorAll('.tab-content').forEach(content => {
          content.classList.remove('active');
        });

        // Show the corresponding tab content
        const tabId = tab.getAttribute('data-tab');
        document.getElementById(tabId + '-tab').classList.add('active');
      });
    });

    // Confirm Payment Modal
    const confirmModal = document.getElementById('confirm-modal');
    const closeConfirmModal = document.getElementById('close-confirm-modal');
    const cancelConfirm = document.getElementById('cancel-confirm');

    function openConfirmModal(id, propertyTitle, tenantName, amount, paymentFor) {
      document.getElementById('confirm-payment-id').value = id;
      document.getElementById('confirm-property-title').textContent = propertyTitle;
      document.getElementById('confirm-tenant-name').textContent = tenantName;
      document.getElementById('confirm-amount').value = amount;
      document.getElementById('confirm-payment-for').value = paymentFor;
      confirmModal.style.display = 'block';
    }

    closeConfirmModal.addEventListener('click', () => {
      confirmModal.style.display = 'none';
    });

    cancelConfirm.addEventListener('click', () => {
      confirmModal.style.display = 'none';
    });

    // Add Payment Method Modal
    const methodModal = document.getElementById('add-method-modal');
    const closeMethodModal = document.getElementById('close-method-modal');
    const cancelMethod = document.getElementById('cancel-method');

    function openAddMethodModal() {
      methodModal.style.display = 'block';
    }

    closeMethodModal.addEventListener('click', () => {
      methodModal.style.display = 'none';
    });

    cancelMethod.addEventListener('click', () => {
      methodModal.style.display = 'none';
    });

    // Close modals when clicking outside
    window.addEventListener('click', (event) => {
      if (event.target === confirmModal) {
        confirmModal.style.display = 'none';
      }
      if (event.target === methodModal) {
        methodModal.style.display = 'none';
      }
    });

    // View payment details (placeholder function)
    function viewPaymentDetails(id) {
      alert('Viewing payment details for ID: ' + id);
    }

    // Set default method (placeholder function)
    function setDefaultMethod(id) {
      alert('Setting payment method ID: ' + id + ' as default');
    }

    // Remove method (placeholder function)
    function removeMethod(id) {
      if (confirm('Are you sure you want to remove this payment method?')) {
        alert('Removing payment method ID: ' + id);
      }
    }

    // Payment Chart
    const ctx = document.getElementById('paymentChart').getContext('2d');
    const paymentChart = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        datasets: [{
          label: 'Monthly Payments Received (ETB)',
          data: [0, 0, 0, 15000, 15000, 15000, 15000, 0, 0, 0, 0, 0],
          backgroundColor: 'rgba(74, 108, 247, 0.5)',
          borderColor: 'rgba(74, 108, 247, 1)',
          borderWidth: 1
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true
          }
        }
      }
    });
  </script>
</body>

</html>