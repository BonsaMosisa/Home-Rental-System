<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'admin') {
  header("Location: admin_login.php");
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

// Get report type from query string
$report_type = isset($_GET['type']) ? $_GET['type'] : 'property_summary';

// Get date range from query string
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// Function to generate property summary report
function generatePropertySummaryReport($conn, $start_date, $end_date)
{
  $query = "SELECT 
                COUNT(*) as total_properties,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_properties,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_properties,
                SUM(CASE WHEN status = 'rented' THEN 1 ELSE 0 END) as rented_properties,
                AVG(price) as average_price,
                MIN(price) as min_price,
                MAX(price) as max_price
              FROM properties
              WHERE date_uploaded BETWEEN ? AND ?";

  $stmt = $conn->prepare($query);
  $stmt->bind_param("ss", $start_date, $end_date);
  $stmt->execute();
  $result = $stmt->get_result();
  return $result->fetch_assoc();
}

// Function to generate property by city report
function generatePropertyByCityReport($conn, $start_date, $end_date)
{
  $query = "SELECT 
                city,
                COUNT(*) as total_properties,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_properties,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_properties,
                SUM(CASE WHEN status = 'rented' THEN 1 ELSE 0 END) as rented_properties,
                AVG(price) as average_price
              FROM properties
              WHERE date_uploaded BETWEEN ? AND ?
              GROUP BY city
              ORDER BY total_properties DESC";

  $stmt = $conn->prepare($query);
  $stmt->bind_param("ss", $start_date, $end_date);
  $stmt->execute();
  return $stmt->get_result();
}

// Function to generate property by type report
function generatePropertyByTypeReport($conn, $start_date, $end_date)
{
  $query = "SELECT 
                property_type,
                COUNT(*) as total_properties,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_properties,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_properties,
                SUM(CASE WHEN status = 'rented' THEN 1 ELSE 0 END) as rented_properties,
                AVG(price) as average_price
              FROM properties
              WHERE date_uploaded BETWEEN ? AND ?
              GROUP BY property_type
              ORDER BY total_properties DESC";

  $stmt = $conn->prepare($query);
  $stmt->bind_param("ss", $start_date, $end_date);
  $stmt->execute();
  return $stmt->get_result();
}

// Function to generate user registration report
function generateUserRegistrationReport($conn, $start_date, $end_date)
{
  $query = "SELECT 
                DATE_FORMAT(created_at, '%Y-%m-%d') as registration_date,
                SUM(CASE WHEN user_type = 'tenant' THEN 1 ELSE 0 END) as tenants,
                SUM(CASE WHEN user_type = 'homeowner' THEN 1 ELSE 0 END) as homeowners
              FROM (
                SELECT created_at, 'tenant' as user_type FROM tenants WHERE created_at BETWEEN ? AND ?
                UNION ALL
                SELECT created_at, 'homeowner' as user_type FROM homeowners WHERE created_at BETWEEN ? AND ?
              ) as users
              GROUP BY registration_date
              ORDER BY registration_date";

  $stmt = $conn->prepare($query);
  $stmt->bind_param("ssss", $start_date, $end_date, $start_date, $end_date);
  $stmt->execute();
  return $stmt->get_result();
}

// Function to generate top homeowners report
function generateTopHomeownersReport($conn, $start_date, $end_date)
{
  $query = "SELECT 
                h.homeowner_id,
                h.first_name,
                h.last_name,
                h.email,
                COUNT(p.property_id) as total_properties,
                SUM(CASE WHEN p.status = 'active' THEN 1 ELSE 0 END) as active_properties,
                SUM(CASE WHEN p.status = 'rented' THEN 1 ELSE 0 END) as rented_properties
              FROM homeowners h
              JOIN properties p ON h.homeowner_id = p.homeowner_id
              WHERE p.date_uploaded BETWEEN ? AND ?
              GROUP BY h.homeowner_id, h.first_name, h.last_name, h.email
              ORDER BY total_properties DESC
              LIMIT 10";

  $stmt = $conn->prepare($query);
  $stmt->bind_param("ss", $start_date, $end_date);
  $stmt->execute();
  return $stmt->get_result();
}

// Function to generate monthly rental activity report
function generateMonthlyRentalReport($conn, $start_date, $end_date)
{
  $query = "SELECT 
                DATE_FORMAT(rental_date, '%Y-%m') as month,
                COUNT(*) as total_rentals,
                AVG(rental_price) as average_rental_price,
                SUM(rental_price) as total_revenue
              FROM rentals
              WHERE rental_date BETWEEN ? AND ?
              GROUP BY month
              ORDER BY month";

  $stmt = $conn->prepare($query);
  $stmt->bind_param("ss", $start_date, $end_date);
  $stmt->execute();
  return $stmt->get_result();
}

// Generate the requested report
$report_data = [];
$chart_data = [];

switch ($report_type) {
  case 'property_summary':
    $report_data = generatePropertySummaryReport($conn, $start_date, $end_date);
    // Prepare chart data for property summary
    $chart_data = [
      'labels' => ['Active', 'Pending', 'Rented'],
      'data' => [
        $report_data['active_properties'] ?? 0,
        $report_data['pending_properties'] ?? 0,
        $report_data['rented_properties'] ?? 0
      ]
    ];
    break;

  case 'property_by_city':
    $result = generatePropertyByCityReport($conn, $start_date, $end_date);
    $report_data = [];
    $chart_labels = [];
    $chart_values = [];

    while ($row = $result->fetch_assoc()) {
      $report_data[] = $row;
      $chart_labels[] = $row['city'];
      $chart_values[] = $row['total_properties'];
    }

    $chart_data = [
      'labels' => $chart_labels,
      'data' => $chart_values
    ];
    break;

  case 'property_by_type':
    $result = generatePropertyByTypeReport($conn, $start_date, $end_date);
    $report_data = [];
    $chart_labels = [];
    $chart_values = [];

    while ($row = $result->fetch_assoc()) {
      $report_data[] = $row;
      $chart_labels[] = $row['property_type'];
      $chart_values[] = $row['total_properties'];
    }

    $chart_data = [
      'labels' => $chart_labels,
      'data' => $chart_values
    ];
    break;

  case 'user_registration':
    $result = generateUserRegistrationReport($conn, $start_date, $end_date);
    $report_data = [];
    $chart_dates = [];
    $chart_tenants = [];
    $chart_homeowners = [];

    while ($row = $result->fetch_assoc()) {
      $report_data[] = $row;
      $chart_dates[] = $row['registration_date'];
      $chart_tenants[] = $row['tenants'];
      $chart_homeowners[] = $row['homeowners'];
    }

    $chart_data = [
      'labels' => $chart_dates,
      'datasets' => [
        [
          'label' => 'Tenants',
          'data' => $chart_tenants,
          'backgroundColor' => 'rgba(54, 162, 235, 0.5)'
        ],
        [
          'label' => 'Homeowners',
          'data' => $chart_homeowners,
          'backgroundColor' => 'rgba(255, 99, 132, 0.5)'
        ]
      ]
    ];
    break;

  case 'top_homeowners':
    $result = generateTopHomeownersReport($conn, $start_date, $end_date);
    $report_data = [];
    $chart_labels = [];
    $chart_values = [];

    while ($row = $result->fetch_assoc()) {
      $report_data[] = $row;
      $chart_labels[] = $row['first_name'] . ' ' . $row['last_name'];
      $chart_values[] = $row['total_properties'];
    }

    $chart_data = [
      'labels' => $chart_labels,
      'data' => $chart_values
    ];
    break;

  case 'monthly_rental':
    $result = generateMonthlyRentalReport($conn, $start_date, $end_date);
    $report_data = [];
    $chart_months = [];
    $chart_rentals = [];
    $chart_revenue = [];

    while ($row = $result->fetch_assoc()) {
      $report_data[] = $row;
      $chart_months[] = $row['month'];
      $chart_rentals[] = $row['total_rentals'];
      $chart_revenue[] = $row['total_revenue'];
    }

    $chart_data = [
      'labels' => $chart_months,
      'datasets' => [
        [
          'label' => 'Total Rentals',
          'data' => $chart_rentals,
          'backgroundColor' => 'rgba(54, 162, 235, 0.5)',
          'yAxisID' => 'y-axis-1'
        ],
        [
          'label' => 'Revenue',
          'data' => $chart_revenue,
          'backgroundColor' => 'rgba(75, 192, 192, 0.5)',
          'yAxisID' => 'y-axis-2'
        ]
      ]
    ];
    break;

  default:
    $report_data = generatePropertySummaryReport($conn, $start_date, $end_date);
    break;
}

// Convert chart data to JSON for JavaScript
$chart_json = json_encode($chart_data);
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Rental Reports - Home Rental System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark-color);
    }

    /* Report Controls */
    .report-controls {
      background-color: var(--white-color);
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
      box-shadow: var(--box-shadow);
    }

    .control-row {
      display: flex;
      flex-wrap: wrap;
      gap: 15px;
      margin-bottom: 15px;
    }

    .control-group {
      flex: 1;
      min-width: 200px;
    }

    .control-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
      color: var(--dark-color);
    }

    .control-group select,
    .control-group input {
      width: 100%;
      padding: 8px 12px;
      border: 1px solid var(--border-color);
      border-radius: 4px;
      font-size: 0.9rem;
    }

    .control-buttons {
      display: flex;
      gap: 10px;
      align-items: flex-end;
    }

    /* Report Container */
    .report-container {
      background-color: var(--white-color);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      margin-bottom: 20px;
      overflow: hidden;
    }

    .report-header {
      padding: 15px;
      border-bottom: 1px solid var(--border-color);
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .report-header h2 {
      font-size: 1.2rem;
      color: var(--dark-color);
      margin: 0;
    }

    .report-actions {
      display: flex;
      gap: 10px;
    }

    .report-content {
      padding: 20px;
    }

    /* Chart Container */
    .chart-container {
      width: 100%;
      height: 400px;
      margin-bottom: 20px;
    }

    /* Data Table */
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
      background-color: #f8f9fa;
      font-weight: 600;
      color: var(--secondary-color);
    }

    .data-table tbody tr:hover {
      background-color: rgba(0, 0, 0, 0.02);
    }

    /* Summary Cards */
    .summary-cards {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 20px;
      margin-bottom: 20px;
    }

    .summary-card {
      background-color: var(--white-color);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      padding: 20px;
      display: flex;
      flex-direction: column;
    }

    .summary-card-title {
      font-size: 0.9rem;
      color: var(--secondary-color);
      margin-bottom: 10px;
    }

    .summary-card-value {
      font-size: 1.8rem;
      font-weight: 700;
      color: var(--dark-color);
      margin-bottom: 5px;
    }

    .summary-card-change {
      font-size: 0.8rem;
      display: flex;
      align-items: center;
    }

    .summary-card-change.positive {
      color: var(--success-color);
    }

    .summary-card-change.negative {
      color: var(--danger-color);
    }

    .summary-card-change i {
      margin-right: 5px;
    }

    /* Buttons */
    .btn {
      padding: 8px 15px;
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

    .btn-info {
      background-color: var(--info-color);
      color: var(--white-color);
    }

    .btn-info:hover {
      background-color: #138496;
    }

    .btn-secondary {
      background-color: var(--secondary-color);
      color: var(--white-color);
    }

    .btn-secondary:hover {
      background-color: #5a6268;
    }

    /* Print Styles */
    @media print {
      body {
        background-color: white;
        font-size: 12pt;
      }

      .sidebar,
      .top-navbar,
      .report-controls,
      .report-actions,
      .no-print {
        display: none !important;
      }

      .main-content {
        margin-left: 0;
        width: 100%;
      }

      .dashboard-content {
        padding: 0;
      }

      .report-container {
        box-shadow: none;
        margin-bottom: 20px;
        page-break-inside: avoid;
      }

      .report-header {
        border-bottom: 2px solid #000;
      }

      .data-table {
        width: 100%;
        border-collapse: collapse;
      }

      .data-table th {
        background-color: #f0f0f0 !important;
        color: #000 !important;
      }

      .data-table th,
      .data-table td {
        border: 1px solid #ddd;
      }

      .chart-container {
        page-break-inside: avoid;
        height: 300px;
      }

      @page {
        size: landscape;
        margin: 1cm;
      }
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

      .control-row {
        flex-direction: column;
        gap: 10px;
      }

      .control-group {
        min-width: 100%;
      }

      .control-buttons {
        justify-content: flex-start;
      }

      .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .summary-cards {
        grid-template-columns: 1fr;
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
            <a href="manage_properties_homeowner.php">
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
            <a href="admin_register.php">
              <i class="fas fa-user-plus"></i>
              <span>Add Admin</span>
            </a>
          </li>
          <li class="active">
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
            <span><?= htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Rental System Reports</h1>
          <div class="no-print">
            <button class="btn btn-primary" onclick="window.print()">
              <i class="fas fa-print"></i> Print Report
            </button>
            <button class="btn btn-success" onclick="exportToExcel()">
              <i class="fas fa-file-excel"></i> Export to Excel
            </button>
          </div>
        </div>

        <!-- Report Controls -->
        <div class="report-controls no-print">
          <form action="" method="get">
            <div class="control-row">
              <div class="control-group">
                <label for="type">Report Type</label>
                <select id="type" name="type" onchange="this.form.submit()">
                  <option value="property_summary" <?= $report_type === 'property_summary' ? 'selected' : '' ?>>Property Summary</option>
                  <option value="property_by_city" <?= $report_type === 'property_by_city' ? 'selected' : '' ?>>Properties by City</option>
                  <option value="property_by_type" <?= $report_type === 'property_by_type' ? 'selected' : '' ?>>Properties by Type</option>
                  <option value="user_registration" <?= $report_type === 'user_registration' ? 'selected' : '' ?>>User Registration</option>
                  <option value="top_homeowners" <?= $report_type === 'top_homeowners' ? 'selected' : '' ?>>Top Homeowners</option>
                  <option value="monthly_rental" <?= $report_type === 'monthly_rental' ? 'selected' : '' ?>>Monthly Rental Activity</option>
                </select>
              </div>

              <div class="control-group">
                <label for="start_date">Start Date</label>
                <input type="date" id="start_date" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
              </div>

              <div class="control-group">
                <label for="end_date">End Date</label>
                <input type="date" id="end_date" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
              </div>

              <div class="control-buttons">
                <button type="submit" class="btn btn-primary">
                  <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="rental_reports.php" class="btn btn-secondary">
                  <i class="fas fa-sync-alt"></i> Reset
                </a>
              </div>
            </div>
          </form>
        </div>

        <!-- Report Content -->
        <div class="report-container">
          <div class="report-header">
            <h2>
              <?php
              switch ($report_type) {
                case 'property_summary':
                  echo 'Property Summary Report';
                  break;
                case 'property_by_city':
                  echo 'Properties by City Report';
                  break;
                case 'property_by_type':
                  echo 'Properties by Type Report';
                  break;
                case 'user_registration':
                  echo 'User Registration Report';
                  break;
                case 'top_homeowners':
                  echo 'Top Homeowners Report';
                  break;
                case 'monthly_rental':
                  echo 'Monthly Rental Activity Report';
                  break;
                default:
                  echo 'Property Summary Report';
              }
              ?>
            </h2>
            <div class="report-period">
              <span>Period: <?= date('M d, Y', strtotime($start_date)) ?> - <?= date('M d, Y', strtotime($end_date)) ?></span>
            </div>
          </div>

          <div class="report-content">
            <?php if ($report_type === 'property_summary' && !empty($report_data)): ?>
              <!-- Property Summary Report -->
              <div class="summary-cards">
                <div class="summary-card">
                  <div class="summary-card-title">Total Properties</div>
                  <div class="summary-card-value"><?= number_format($report_data['total_properties'] ?? 0) ?></div>
                </div>
                <div class="summary-card">
                  <div class="summary-card-title">Active Properties</div>
                  <div class="summary-card-value"><?= number_format($report_data['active_properties'] ?? 0) ?></div>
                  <div class="summary-card-change positive">
                    <i class="fas fa-percentage"></i>
                    <?= number_format((($report_data['active_properties'] ?? 0) / max(1, $report_data['total_properties'] ?? 1)) * 100, 1) ?>% of total
                  </div>
                </div>
                <div class="summary-card">
                  <div class="summary-card-title">Pending Properties</div>
                  <div class="summary-card-value"><?= number_format($report_data['pending_properties'] ?? 0) ?></div>
                  <div class="summary-card-change">
                    <i class="fas fa-percentage"></i>
                    <?= number_format((($report_data['pending_properties'] ?? 0) / max(1, $report_data['total_properties'] ?? 1)) * 100, 1) ?>% of total
                  </div>
                </div>
                <div class="summary-card">
                  <div class="summary-card-title">Rented Properties</div>
                  <div class="summary-card-value"><?= number_format($report_data['rented_properties'] ?? 0) ?></div>
                  <div class="summary-card-change positive">
                    <i class="fas fa-percentage"></i>
                    <?= number_format((($report_data['rented_properties'] ?? 0) / max(1, $report_data['total_properties'] ?? 1)) * 100, 1) ?>% of total
                  </div>
                </div>
              </div>

              <div class="summary-cards">
                <div class="summary-card">
                  <div class="summary-card-title">Average Price</div>
                  <div class="summary-card-value">$<?= number_format($report_data['average_price'] ?? 0, 2) ?></div>
                </div>
                <div class="summary-card">
                  <div class="summary-card-title">Minimum Price</div>
                  <div class="summary-card-value">$<?= number_format($report_data['min_price'] ?? 0, 2) ?></div>
                </div>
                <div class="summary-card">
                  <div class="summary-card-title">Maximum Price</div>
                  <div class="summary-card-value">$<?= number_format($report_data['max_price'] ?? 0, 2) ?></div>
                </div>
              </div>

              <div class="chart-container">
                <canvas id="propertySummaryChart"></canvas>
              </div>

            <?php elseif ($report_type === 'property_by_city' && !empty($report_data)): ?>
              <!-- Properties by City Report -->
              <div class="chart-container">
                <canvas id="propertyByCityChart"></canvas>
              </div>

              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>City</th>
                      <th>Total Properties</th>
                      <th>Active</th>
                      <th>Pending</th>
                      <th>Rented</th>
                      <th>Average Price</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($report_data as $row): ?>
                      <tr>
                        <td><?= htmlspecialchars($row['city']) ?></td>
                        <td><?= number_format($row['total_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['active_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['pending_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['rented_properties'] ?? 0) ?></td>
                        <td>$<?= number_format($row['average_price'] ?? 0, 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            <?php elseif ($report_type === 'property_by_type' && !empty($report_data)): ?>
              <!-- Properties by Type Report -->
              <div class="chart-container">
                <canvas id="propertyByTypeChart"></canvas>
              </div>

              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Property Type</th>
                      <th>Total Properties</th>
                      <th>Active</th>
                      <th>Pending</th>
                      <th>Rented</th>
                      <th>Average Price</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($report_data as $row): ?>
                      <tr>
                        <td><?= htmlspecialchars($row['property_type']) ?></td>
                        <td><?= number_format($row['total_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['active_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['pending_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['rented_properties'] ?? 0) ?></td>
                        <td>$<?= number_format($row['average_price'] ?? 0, 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            <?php elseif ($report_type === 'user_registration' && !empty($report_data)): ?>
              <!-- User Registration Report -->
              <div class="chart-container">
                <canvas id="userRegistrationChart"></canvas>
              </div>

              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Date</th>
                      <th>Tenants</th>
                      <th>Homeowners</th>
                      <th>Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($report_data as $row): ?>
                      <tr>
                        <td><?= date('M d, Y', strtotime($row['registration_date'])) ?></td>
                        <td><?= number_format($row['tenants'] ?? 0) ?></td>
                        <td><?= number_format($row['homeowners'] ?? 0) ?></td>
                        <td><?= number_format(($row['tenants'] ?? 0) + ($row['homeowners'] ?? 0)) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            <?php elseif ($report_type === 'top_homeowners' && !empty($report_data)): ?>
              <!-- Top Homeowners Report -->
              <div class="chart-container">
                <canvas id="topHomeownersChart"></canvas>
              </div>

              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Name</th>
                      <th>Email</th>
                      <th>Total Properties</th>
                      <th>Active Properties</th>
                      <th>Rented Properties</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($report_data as $row): ?>
                      <tr>
                        <td><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></td>
                        <td><?= htmlspecialchars($row['email']) ?></td>
                        <td><?= number_format($row['total_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['active_properties'] ?? 0) ?></td>
                        <td><?= number_format($row['rented_properties'] ?? 0) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            <?php elseif ($report_type === 'monthly_rental' && !empty($report_data)): ?>
              <!-- Monthly Rental Activity Report -->
              <div class="chart-container">
                <canvas id="monthlyRentalChart"></canvas>
              </div>

              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Month</th>
                      <th>Total Rentals</th>
                      <th>Average Rental Price</th>
                      <th>Total Revenue</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($report_data as $row): ?>
                      <tr>
                        <td><?= date('F Y', strtotime($row['month'] . '-01')) ?></td>
                        <td><?= number_format($row['total_rentals'] ?? 0) ?></td>
                        <td>$<?= number_format($row['average_rental_price'] ?? 0, 2) ?></td>
                        <td>$<?= number_format($row['total_revenue'] ?? 0, 2) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            <?php else: ?>
              <div class="empty-state">
                <i class="fas fa-chart-bar"></i>
                <p>No data available for the selected report type and date range.</p>
              </div>
            <?php endif; ?>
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

    // Chart initialization
    document.addEventListener('DOMContentLoaded', function() {
      const chartData = <?= $chart_json ?>;
      const reportType = '<?= $report_type ?>';

      // Initialize charts based on report type
      switch (reportType) {
        case 'property_summary':
          initPropertySummaryChart(chartData);
          break;
        case 'property_by_city':
          initPropertyByCityChart(chartData);
          break;
        case 'property_by_type':
          initPropertyByTypeChart(chartData);
          break;
        case 'user_registration':
          initUserRegistrationChart(chartData);
          break;
        case 'top_homeowners':
          initTopHomeownersChart(chartData);
          break;
        case 'monthly_rental':
          initMonthlyRentalChart(chartData);
          break;
      }
    });

    // Property Summary Chart
    function initPropertySummaryChart(chartData) {
      const ctx = document.getElementById('propertySummaryChart').getContext('2d');
      new Chart(ctx, {
        type: 'pie',
        data: {
          labels: chartData.labels,
          datasets: [{
            data: chartData.data,
            backgroundColor: [
              'rgba(75, 192, 192, 0.7)',
              'rgba(255, 206, 86, 0.7)',
              'rgba(54, 162, 235, 0.7)'
            ],
            borderColor: [
              'rgba(75, 192, 192, 1)',
              'rgba(255, 206, 86, 1)',
              'rgba(54, 162, 235, 1)'
            ],
            borderWidth: 1
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'right',
            },
            title: {
              display: true,
              text: 'Property Status Distribution'
            }
          }
        }
      });
    }

    // Property By City Chart
    function initPropertyByCityChart(chartData) {
      const ctx = document.getElementById('propertyByCityChart').getContext('2d');
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: chartData.labels,
          datasets: [{
            label: 'Number of Properties',
            data: chartData.data,
            backgroundColor: 'rgba(54, 162, 235, 0.7)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 1
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            y: {
              beginAtZero: true,
              title: {
                display: true,
                text: 'Number of Properties'
              }
            },
            x: {
              title: {
                display: true,
                text: 'City'
              }
            }
          },
          plugins: {
            title: {
              display: true,
              text: 'Properties by City'
            }
          }
        }
      });
    }

    // Property By Type Chart
    function initPropertyByTypeChart(chartData) {
      const ctx = document.getElementById('propertyByTypeChart').getContext('2d');
      new Chart(ctx, {
        type: 'doughnut',
        data: {
          labels: chartData.labels,
          datasets: [{
            data: chartData.data,
            backgroundColor: [
              'rgba(255, 99, 132, 0.7)',
              'rgba(54, 162, 235, 0.7)',
              'rgba(255, 206, 86, 0.7)',
              'rgba(75, 192, 192, 0.7)',
              'rgba(153, 102, 255, 0.7)',
              'rgba(255, 159, 64, 0.7)'
            ],
            borderColor: [
              'rgba(255, 99, 132, 1)',
              'rgba(54, 162, 235, 1)',
              'rgba(255, 206, 86, 1)',
              'rgba(75, 192, 192, 1)',
              'rgba(153, 102, 255, 1)',
              'rgba(255, 159, 64, 1)'
            ],
            borderWidth: 1
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'right',
            },
            title: {
              display: true,
              text: 'Properties by Type'
            }
          }
        }
      });
    }

    // User Registration Chart
    function initUserRegistrationChart(chartData) {
      const ctx = document.getElementById('userRegistrationChart').getContext('2d');
      new Chart(ctx, {
        type: 'line',
        data: {
          labels: chartData.labels,
          datasets: chartData.datasets
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            y: {
              beginAtZero: true,
              title: {
                display: true,
                text: 'Number of Registrations'
              }
            },
            x: {
              title: {
                display: true,
                text: 'Date'
              }
            }
          },
          plugins: {
            title: {
              display: true,
              text: 'User Registration Trend'
            }
          }
        }
      });
    }

    // Top Homeowners Chart
    function initTopHomeownersChart(chartData) {
      const ctx = document.getElementById('topHomeownersChart').getContext('2d');
      new Chart(ctx, {
        type: 'bar',
        indexAxis: 'y',
        data: {
          labels: chartData.labels,
          datasets: [{
            label: 'Number of Properties',
            data: chartData.data,
            backgroundColor: 'rgba(75, 192, 192, 0.7)',
            borderColor: 'rgba(75, 192, 192, 1)',
            borderWidth: 1
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            x: {
              beginAtZero: true,
              title: {
                display: true,
                text: 'Number of Properties'
              }
            }
          },
          plugins: {
            title: {
              display: true,
              text: 'Top Homeowners by Property Count'
            }
          }
        }
      });
    }

    // Monthly Rental Chart
    function initMonthlyRentalChart(chartData) {
      const ctx = document.getElementById('monthlyRentalChart').getContext('2d');
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: chartData.labels,
          datasets: chartData.datasets
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            'y-axis-1': {
              type: 'linear',
              position: 'left',
              title: {
                display: true,
                text: 'Number of Rentals'
              }
            },
            'y-axis-2': {
              type: 'linear',
              position: 'right',
              title: {
                display: true,
                text: 'Revenue ($)'
              },
              grid: {
                drawOnChartArea: false
              }
            }
          },
          plugins: {
            title: {
              display: true,
              text: 'Monthly Rental Activity'
            }
          }
        }
      });
    }

    // Export to Excel function
    function exportToExcel() {
      // Get the table
      const table = document.querySelector('.data-table');
      if (!table) {
        alert('No data to export');
        return;
      }

      // Get report title
      const reportTitle = document.querySelector('.report-header h2').textContent;
      const reportPeriod = document.querySelector('.report-period span').textContent;

      // Create a workbook
      let csv = reportTitle + '\n';
      csv += reportPeriod + '\n\n';

      // Add headers
      const headers = [];
      const headerCells = table.querySelectorAll('thead th');
      headerCells.forEach(cell => {
        headers.push('"' + cell.textContent.trim() + '"');
      });
      csv += headers.join(',') + '\n';

      // Add rows
      const rows = table.querySelectorAll('tbody tr');
      rows.forEach(row => {
        const rowData = [];
        const cells = row.querySelectorAll('td');
        cells.forEach(cell => {
          rowData.push('"' + cell.textContent.trim() + '"');
        });
        csv += rowData.join(',') + '\n';
      });

      // Create download link
      const blob = new Blob([csv], {
        type: 'text/csv;charset=utf-8;'
      });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.setAttribute('href', url);
      link.setAttribute('download', reportTitle.replace(/\s+/g, '_') + '.csv');
      link.style.visibility = 'hidden';
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    }
  </script>
</body>

</html>