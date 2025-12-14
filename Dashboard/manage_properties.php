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

// Get admin information
$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare("SELECT username, email, last_login FROM admins WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Handle property deletion if requested
if (isset($_POST['delete_property']) && isset($_POST['property_id'])) {
  $property_id = $_POST['property_id'];

  // Check if property has any rental requests
  $check_requests = $conn->prepare("SELECT COUNT(*) as count FROM rental_requests WHERE property_id = ?");
  $check_requests->bind_param("i", $property_id);
  $check_requests->execute();
  $request_result = $check_requests->get_result();
  $has_requests = $request_result->fetch_assoc()['count'] > 0;

  if ($has_requests) {
    $delete_error = "Cannot delete property with active rental requests. Please handle the requests first.";
  } else {
    // Delete the property
    $stmt = $conn->prepare("DELETE FROM properties WHERE id = ?");
    $stmt->bind_param("i", $property_id);
    if ($stmt->execute()) {
      $delete_success = "Property deleted successfully.";
    } else {
      $delete_error = "Failed to delete property. Please try again.";
    }
  }
}

// Get filter values
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';
$sort_by = isset($_GET['sort']) ? $_GET['sort'] : 'date_desc';
$homeowner_filter = isset($_GET['homeowner']) ? (int)$_GET['homeowner'] : 0;
$search_query = isset($_GET['search']) ? $_GET['search'] : '';

// Build the WHERE clause for filtering
$where_clause = "WHERE 1=1"; // Always true condition to start
$params = [];
$param_types = "";

if ($status_filter != 'all') {
  $where_clause .= " AND p.status = ?";
  $params[] = $status_filter;
  $param_types .= "s";
}

if ($homeowner_filter > 0) {
  $where_clause .= " AND p.homeowner_id = ?";
  $params[] = $homeowner_filter;
  $param_types .= "i";
}

if (!empty($search_query)) {
  $search_term = "%$search_query%";
  $where_clause .= " AND (p.title LIKE ? OR p.city LIKE ? OR p.address LIKE ? OR h.first_name LIKE ? OR h.last_name LIKE ?)";
  $params[] = $search_term;
  $params[] = $search_term;
  $params[] = $search_term;
  $params[] = $search_term;
  $params[] = $search_term;
  $param_types .= "sssss";
}

// Build the ORDER BY clause for sorting
switch ($sort_by) {
  case 'price_asc':
    $order_clause = "ORDER BY p.price ASC";
    break;
  case 'price_desc':
    $order_clause = "ORDER BY p.price DESC";
    break;
  case 'date_asc':
    $order_clause = "ORDER BY p.date_uploaded ASC";
    break;
  case 'title_asc':
    $order_clause = "ORDER BY p.title ASC";
    break;
  default:
    $order_clause = "ORDER BY p.date_uploaded DESC";
    break;
}

// Get properties with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10; // Items per page
$offset = ($page - 1) * $limit;

// Get total count for pagination
$count_sql = "SELECT COUNT(*) as total FROM properties p 
              JOIN homeowners h ON p.homeowner_id = h.homeowner_id 
              $where_clause";
$count_stmt = $conn->prepare($count_sql);

if (!empty($param_types)) {
  $count_stmt->bind_param($param_types, ...$params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_properties = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_properties / $limit);

// Get properties with pagination
$sql = "SELECT p.id, p.title, p.price, p.price_type, p.status, p.date_uploaded, p.city, p.address, 
        h.first_name, h.last_name, h.homeowner_id,
        (SELECT COUNT(*) FROM rental_requests WHERE property_id = p.id AND status = 'pending') as pending_requests 
        FROM properties p 
        JOIN homeowners h ON p.homeowner_id = h.homeowner_id
        $where_clause 
        $order_clause 
        LIMIT ? OFFSET ?";

// Add limit and offset to params
$params[] = $limit;
$params[] = $offset;
$param_types .= "ii";

$stmt = $conn->prepare($sql);

if (!empty($param_types)) {
  $stmt->bind_param($param_types, ...$params);
}

$stmt->execute();
$properties_result = $stmt->get_result();
$properties = [];
while ($row = $properties_result->fetch_assoc()) {
  $properties[] = $row;
}

// Handle property status update if requested
if (isset($_POST['update_status']) && isset($_POST['property_id']) && isset($_POST['new_status'])) {
  $property_id = $_POST['property_id'];
  $new_status = $_POST['new_status'];

  // Check if valid status
  if (in_array($new_status, ['active', 'pending', 'rejected'])) {
    // Update the property status
    $stmt = $conn->prepare("UPDATE properties SET status = ?, approval_date = NOW() WHERE id = ?");
    $stmt->bind_param("si", $new_status, $property_id);
    if ($stmt->execute()) {
      $status_success = "Property status updated successfully.";

      // Refresh the properties list
      $stmt = $conn->prepare($sql);

      if (!empty($param_types)) {
        $stmt->bind_param($param_types, ...$params);
      }

      $stmt->execute();
      $properties_result = $stmt->get_result();
      $properties = [];
      while ($row = $properties_result->fetch_assoc()) {
        $properties[] = $row;
      }
    } else {
      $status_error = "Failed to update property status. Please try again.";
    }
  } else {
    $status_error = "Invalid status selected.";
  }
}

// Get homeowners for filter
$homeowners_sql = "SELECT homeowner_id, first_name, last_name FROM homeowners ORDER BY first_name, last_name";
$homeowners_result = $conn->query($homeowners_sql);
$homeowners = [];
while ($row = $homeowners_result->fetch_assoc()) {
  $homeowners[] = $row;
}

// Get property types for filter
$types_sql = "SELECT DISTINCT property_type FROM properties ORDER BY property_type";
$types_result = $conn->query($types_sql);
$property_types = [];
while ($type = $types_result->fetch_assoc()) {
  if (!empty($type['property_type'])) {
    $property_types[] = $type['property_type'];
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Properties - Admin Dashboard</title>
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

    .btn-icon {
      width: 32px;
      height: 32px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: var(--secondary-color);
      background-color: rgba(108, 117, 125, 0.1);
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-icon:hover {
      background-color: rgba(108, 117, 125, 0.2);
    }

    .btn-icon.delete {
      color: var(--danger-color);
      background-color: rgba(220, 53, 69, 0.1);
    }

    .btn-icon.delete:hover {
      background-color: rgba(220, 53, 69, 0.2);
    }

    .btn-icon.view {
      color: var(--primary-color);
      background-color: rgba(44, 62, 80, 0.1);
    }

    .btn-icon.view:hover {
      background-color: rgba(44, 62, 80, 0.2);
    }

    .btn-icon.edit {
      color: var(--warning-color);
      background-color: rgba(255, 193, 7, 0.1);
    }

    .btn-icon.edit:hover {
      background-color: rgba(255, 193, 7, 0.2);
    }

    /* Recent Sections */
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
      font-size: 1.3rem;
      color: var(--dark-color);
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

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .status-badge.active {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.rejected {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .status-badge.rented {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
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
      background-color: rgba(0, 0, 0, 0.5);
    }

    .modal-content {
      background-color: var(--white-color);
      margin: 10% auto;
      padding: 20px;
      border-radius: 10px;
      width: 90%;
      max-width: 500px;
    }

    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
    }

    .modal-header h3 {
      margin: 0;
    }

    .close {
      font-size: 1.5rem;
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

    /* Additional styles for manage properties page */
    .filter-bar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      margin-bottom: 20px;
      gap: 15px;
    }

    .filter-group {
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .filter-select {
      padding: 8px 12px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
      background-color: var(--white-color);
      min-width: 150px;
    }

    .status-select {
      padding: 8px 12px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
      background-color: var(--white-color);
      width: 100%;
    }

    .search-bar {
      display: flex;
      align-items: center;
      margin-bottom: 20px;
      width: 100%;
    }

    .search-input {
      flex-grow: 1;
      padding: 10px 15px;
      border: 1px solid var(--border-color);
      border-radius: 5px 0 0 5px;
      font-size: 1rem;
    }

    .search-btn {
      background-color: var(--primary-color);
      color: var(--white-color);
      border: none;
      padding: 10px 15px;
      border-radius: 0 5px 5px 0;
      cursor: pointer;
    }

    .search-btn:hover {
      background-color: #1a252f;
    }

    .pagination {
      display: flex;
      justify-content: center;
      align-items: center;
      margin-top: 20px;
    }

    .pagination-btn {
      padding: 8px 15px;
      border-radius: 5px;
      background-color: var(--light-color);
      color: var(--dark-color);
      display: flex;
      align-items: center;
      gap: 5px;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .pagination-btn:hover {
      background-color: var(--primary-color);
      color: var(--white-color);
    }

    .pagination-btn.disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }

    .pagination-btn.disabled:hover {
      background-color: var(--light-color);
      color: var(--dark-color);
    }

    .pagination-pages {
      display: flex;
      gap: 5px;
      margin: 0 10px;
    }

    .pagination-page {
      width: 35px;
      height: 35px;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 5px;
      background-color: var(--light-color);
      color: var(--dark-color);
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .pagination-page:hover {
      background-color: rgba(44, 62, 80, 0.1);
    }

    .pagination-page.active {
      background-color: var(--primary-color);
      color: var(--white-color);
    }

    .request-badge {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 50%;
      background-color: var(--danger-color);
      color: var(--white-color);
      font-size: 0.8rem;
      font-weight: 600;
    }

    .badge-link {
      text-decoration: none;
    }

    .property-location {
      color: var(--secondary-color);
      font-size: 0.9rem;
    }

    .homeowner-name {
      font-weight: 500;
    }

    .stats-summary {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 15px;
      margin-bottom: 20px;
    }

    .stat-card {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 15px;
      box-shadow: var(--box-shadow);
      text-align: center;
    }

    .stat-card h3 {
      font-size: 1.8rem;
      margin-bottom: 5px;
      color: var(--primary-color);
    }

    .stat-card p {
      color: var(--secondary-color);
      font-size: 0.9rem;
    }

    .batch-actions {
      margin-bottom: 20px;
      display: flex;
      gap: 10px;
    }

    /* Responsive */
    @media (max-width: 992px) {

      .data-table th:nth-child(3),
      .data-table td:nth-child(3),
      .data-table th:nth-child(4),
      .data-table td:nth-child(4) {
        display: none;
      }
    }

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

      .filter-bar {
        flex-direction: column;
        align-items: flex-start;
      }

      .filter-select {
        width: 100%;
      }

      .section-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .data-table th:nth-child(5),
      .data-table td:nth-child(5) {
        display: none;
      }
    }

    @media (max-width: 576px) {

      .data-table th:nth-child(6),
      .data-table td:nth-child(6) {
        display: none;
      }

      .pagination-pages {
        display: none;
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
          <div class="notification">
            <i class="fas fa-bell"></i>
            <?php
            // Get pending properties count for notification badge
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM properties WHERE status = 'pending'");
            $stmt->execute();
            $result = $stmt->get_result();
            $pending_count = $result->fetch_assoc()['count'];

            if ($pending_count > 0):
            ?>
              <span class="badge"><?= $pending_count ?></span>
            <?php endif; ?>
          </div>
          <div class="user">
            <img src="Images/admin-default.png" alt="Admin">
            <span><?= htmlspecialchars($admin['username']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Manage Properties</h1>
          <p>View, edit, and manage all property listings in the system</p>
        </div>

        <?php if (isset($delete_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= $delete_success ?>
          </div>
        <?php endif; ?>

        <?php if (isset($delete_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $delete_error ?>
          </div>
        <?php endif; ?>

        <?php if (isset($status_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= $status_success ?>
          </div>
        <?php endif; ?>

        <?php if (isset($status_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $status_error ?>
          </div>
        <?php endif; ?>

        <!-- Stats Summary -->
        <div class="stats-summary">
          <?php
          // Get property statistics
          $stats_sql = "SELECT 
                                    COUNT(*) as total,
                                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                                    SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
                                FROM properties";
          $stats_result = $conn->query($stats_sql);
          $stats = $stats_result->fetch_assoc();
          ?>
          <div class="stat-card">
            <h3><?= $stats['total'] ?></h3>
            <p>Total Properties</p>
          </div>
          <div class="stat-card">
            <h3><?= $stats['active'] ?></h3>
            <p>Active Properties</p>
          </div>
          <div class="stat-card">
            <h3><?= $stats['pending'] ?></h3>
            <p>Pending Approval</p>
          </div>
          <div class="stat-card">
            <h3><?= $stats['rejected'] ?></h3>
            <p>Rejected Properties</p>
          </div>
        </div>

        <div class="recent-section">
          <div class="section-header">
            <h2>Property Management</h2>
          </div>

          <!-- Search Bar -->
          <form method="get" action="">
            <div class="search-bar">
              <input type="text" name="search" class="search-input" placeholder="Search by title, location, or homeowner..." value="<?= htmlspecialchars($search_query) ?>">
              <button type="submit" class="search-btn">
                <i class="fas fa-search"></i>
              </button>
            </div>
          </form>

          <div class="filter-bar">
            <div class="filter-group">
              <label for="status-filter">Status:</label>
              <select id="status-filter" class="filter-select" onchange="applyFilters()">
                <option value="all" <?= $status_filter == 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="active" <?= $status_filter == 'active' ? 'selected' : '' ?>>Active</option>
                <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="rejected" <?= $status_filter == 'rejected' ? 'selected' : '' ?>>Rejected</option>
              </select>
            </div>

            <div class="filter-group">
              <label for="homeowner-filter">Homeowner:</label>
              <select id="homeowner-filter" class="filter-select" onchange="applyFilters()">
                <option value="0">All Homeowners</option>
                <?php foreach ($homeowners as $homeowner): ?>
                  <option value="<?= $homeowner['homeowner_id'] ?>" <?= $homeowner_filter == $homeowner['homeowner_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($homeowner['first_name'] . ' ' . $homeowner['last_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="filter-group">
              <label for="sort-by">Sort by:</label>
              <select id="sort-by" class="filter-select" onchange="applyFilters()">
                <option value="date_desc" <?= $sort_by == 'date_desc' ? 'selected' : '' ?>>Newest First</option>
                <option value="date_asc" <?= $sort_by == 'date_asc' ? 'selected' : '' ?>>Oldest First</option>
                <option value="price_asc" <?= $sort_by == 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                <option value="price_desc" <?= $sort_by == 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                <option value="title_asc" <?= $sort_by == 'title_asc' ? 'selected' : '' ?>>Title (A-Z)</option>
              </select>
            </div>
          </div>

          <!-- Batch Actions -->
          <div class="batch-actions">
            <button id="approve-selected" class="btn-success" disabled>
              <i class="fas fa-check"></i> Approve Selected
            </button>
            <button id="reject-selected" class="btn-danger" disabled>
              <i class="fas fa-times"></i> Reject Selected
            </button>
          </div>

          <?php if (empty($properties)): ?>
            <div class="empty-state">
              <i class="fas fa-home"></i>
              <p>No properties found matching your criteria.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th><input type="checkbox" id="select-all"></th>
                    <th>Title</th>
                    <th>Homeowner</th>
                    <th>Location</th>
                    <th>Price (ETB)</th>
                    <th>Status</th>
                    <th>Date Listed</th>
                    <th>Requests</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($properties as $property): ?>
                    <tr>
                      <td><input type="checkbox" class="property-checkbox" data-id="<?= $property['id'] ?>"></td>
                      <td><?= htmlspecialchars($property['title']) ?></td>
                      <td>
                        <a href="view_homeowner.php?id=<?= $property['homeowner_id'] ?>" class="homeowner-name">
                          <?= htmlspecialchars($property['first_name'] . ' ' . $property['last_name']) ?>
                        </a>
                      </td>
                      <td>
                        <div class="property-location">
                          <?= htmlspecialchars($property['city'] . ', ' . $property['address']) ?>
                        </div>
                      </td>
                      <td><?= number_format($property['price'], 2) ?></td>
                      <td>
                        <form method="post" class="status-form">
                          <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                          <select name="new_status" class="status-select" onchange="this.form.submit()">
                            <option value="active" <?= $property['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="pending" <?= $property['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="rejected" <?= $property['status'] == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                          </select>
                          <input type="hidden" name="update_status" value="1">
                        </form>
                      </td>
                      <td><?= date('M d, Y', strtotime($property['date_uploaded'])) ?></td>
                      <td>
                        <?php if ($property['pending_requests'] > 0): ?>
                          <a href="view_requests.php?property_id=<?= $property['id'] ?>" class="badge-link">
                            <span class="request-badge"><?= $property['pending_requests'] ?></span>
                          </a>
                        <?php else: ?>
                          <span>None</span>
                        <?php endif; ?>
                      </td>
                      <td class="actions">
                        <a href="view_property.php?id=<?= $property['id'] ?>" class="btn-icon view" title="View">
                          <i class="fas fa-eye"></i>
                        </a>
                        <a href="edit_property.php?id=<?= $property['id'] ?>" class="btn-icon edit" title="Edit">
                          <i class="fas fa-edit"></i>
                        </a>
                        <button class="btn-icon delete" title="Delete" onclick="confirmDelete(<?= $property['id'] ?>)">
                          <i class="fas fa-trash"></i>
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
              <div class="pagination">
                <?php if ($page > 1): ?>
                  <a href="?page=<?= $page - 1 ?>&status=<?= $status_filter ?>&sort=<?= $sort_by ?>&homeowner=<?= $homeowner_filter ?>&search=<?= urlencode($search_query) ?>" class="pagination-btn">
                    <i class="fas fa-chevron-left"></i> Previous
                  </a>
                <?php else: ?>
                  <span class="pagination-btn disabled">
                    <i class="fas fa-chevron-left"></i> Previous
                  </span>
                <?php endif; ?>

                <div class="pagination-pages">
                  <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?page=<?= $i ?>&status=<?= $status_filter ?>&sort=<?= $sort_by ?>&homeowner=<?= $homeowner_filter ?>&search=<?= urlencode($search_query) ?>" class="pagination-page <?= $i == $page ? 'active' : '' ?>">
                      <?= $i ?>
                    </a>
                  <?php endfor; ?>
                </div>

                <?php if ($page < $total_pages): ?>
                  <a href="?page=<?= $page + 1 ?>&status=<?= $status_filter ?>&sort=<?= $sort_by ?>&homeowner=<?= $homeowner_filter ?>&search=<?= urlencode($search_query) ?>" class="pagination-btn">
                    Next <i class="fas fa-chevron-right"></i>
                  </a>
                <?php else: ?>
                  <span class="pagination-btn disabled">
                    Next <i class="fas fa-chevron-right"></i>
                  </span>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div id="deleteModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Confirm Deletion</h3>
        <span class="close" onclick="closeModal()">&times;</span>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete this property? This action cannot be undone.</p>
        <p><strong>Note:</strong> Properties with active rental requests cannot be deleted.</p>
      </div>
      <div class="modal-footer">
        <form method="post" id="deleteForm">
          <input type="hidden" name="property_id" id="property_id_to_delete">
          <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
          <button type="submit" name="delete_property" class="btn-danger">Delete</button>
        </form>
      </div>
    </div>
  </div>

  <!-- Batch Action Forms -->
  <form id="batch-approve-form" method="post" style="display: none;">
    <input type="hidden" name="batch_action" value="approve">
    <input type="hidden" name="property_ids" id="approve-property-ids">
  </form>

  <form id="batch-reject-form" method="post" style="display: none;">
    <input type="hidden" name="batch_action" value="reject">
    <input type="hidden" name="property_ids" id="reject-property-ids">
  </form>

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

    // Delete confirmation modal
    function confirmDelete(propertyId) {
      document.getElementById('property_id_to_delete').value = propertyId;
      document.getElementById('deleteModal').style.display = 'block';
    }

    function closeModal() {
      document.getElementById('deleteModal').style.display = 'none';
    }

    // Close modal when clicking outside
    window.onclick = function(event) {
      if (event.target == document.getElementById('deleteModal')) {
        closeModal();
      }
    }

    // Apply filters
    function applyFilters() {
      const statusFilter = document.getElementById('status-filter').value;
      const homeownerFilter = document.getElementById('homeowner-filter').value;
      const sortBy = document.getElementById('sort-by').value;
      const searchQuery = '<?= addslashes($search_query) ?>';

      let url = `manage_properties.php?status=${statusFilter}&sort=${sortBy}&homeowner=${homeownerFilter}`;

      if (searchQuery) {
        url += `&search=${encodeURIComponent(searchQuery)}`;
      }

      window.location.href = url;
    }

    // Highlight rows with pending requests
    document.addEventListener('DOMContentLoaded', function() {
      const rows = document.querySelectorAll('.data-table tbody tr');

      rows.forEach(row => {
        const requestsCell = row.querySelector('td:nth-child(8)');
        if (requestsCell && requestsCell.querySelector('.request-badge')) {
          row.style.backgroundColor = 'rgba(255, 193, 7, 0.05)';
        }
      });

      // Select all checkbox functionality
      const selectAllCheckbox = document.getElementById('select-all');
      const propertyCheckboxes = document.querySelectorAll('.property-checkbox');
      const approveSelectedBtn = document.getElementById('approve-selected');
      const rejectSelectedBtn = document.getElementById('reject-selected');

      selectAllCheckbox.addEventListener('change', function() {
        propertyCheckboxes.forEach(checkbox => {
          checkbox.checked = selectAllCheckbox.checked;
        });
        updateBatchButtons();
      });

      propertyCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', updateBatchButtons);
      });

      function updateBatchButtons() {
        const checkedBoxes = document.querySelectorAll('.property-checkbox:checked');
        const isAnyChecked = checkedBoxes.length > 0;

        approveSelectedBtn.disabled = !isAnyChecked;
        rejectSelectedBtn.disabled = !isAnyChecked;
      }

      // Batch approve action
      approveSelectedBtn.addEventListener('click', function() {
        const checkedBoxes = document.querySelectorAll('.property-checkbox:checked');
        const propertyIds = Array.from(checkedBoxes).map(checkbox => checkbox.dataset.id);

        if (propertyIds.length > 0) {
          if (confirm(`Are you sure you want to approve ${propertyIds.length} selected properties?`)) {
            document.getElementById('approve-property-ids').value = propertyIds.join(',');
            document.getElementById('batch-approve-form').submit();
          }
        }
      });

      // Batch reject action
      rejectSelectedBtn.addEventListener('click', function() {
        const checkedBoxes = document.querySelectorAll('.property-checkbox:checked');
        const propertyIds = Array.from(checkedBoxes).map(checkbox => checkbox.dataset.id);

        if (propertyIds.length > 0) {
          if (confirm(`Are you sure you want to reject ${propertyIds.length} selected properties?`)) {
            document.getElementById('reject-property-ids').value = propertyIds.join(',');
            document.getElementById('batch-reject-form').submit();
          }
        }
      });
    });
  </script>
</body>

</html>