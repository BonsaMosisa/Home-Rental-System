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

// Check if the tenants table has a status column
$check_status_column = $conn->query("SHOW COLUMNS FROM tenants LIKE 'status'");
$has_status_column = $check_status_column->num_rows > 0;

// Handle tenant deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_tenant'])) {
  $tenant_id = $_POST['tenant_id'];

  // Check if tenant has any rental requests
  $check_stmt = $conn->prepare("SELECT COUNT(*) as count FROM rental_requests WHERE tenant_id = ?");
  $check_stmt->bind_param("i", $tenant_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();
  $has_requests = $check_result->fetch_assoc()['count'] > 0;

  if ($has_requests) {
    $delete_error = "Cannot delete tenant with active rental requests. Please delete the requests first.";
  } else {
    // Delete tenant
    $delete_stmt = $conn->prepare("DELETE FROM tenants WHERE tenant_id = ?");
    $delete_stmt->bind_param("i", $tenant_id);

    if ($delete_stmt->execute()) {
      $delete_success = "Tenant deleted successfully.";
    } else {
      $delete_error = "Failed to delete tenant. Please try again.";
    }
  }
}

// Pagination setup
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Search functionality
$search = isset($_GET['search']) ? $_GET['search'] : '';
$search_condition = '';
if (!empty($search)) {
  $search_condition = " AND (t.first_name LIKE ? OR t.last_name LIKE ? OR t.email LIKE ? OR t.phone LIKE ?)";
}

// Get total number of tenants (for pagination)
$count_query = "SELECT COUNT(*) as total FROM tenants t WHERE 1=1" . $search_condition;
$stmt = $conn->prepare($count_query);
if (!empty($search)) {
  $search_param = "%$search%";
  $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
}
$stmt->execute();
$count_result = $stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Get tenants with pagination - Adjust query based on whether status column exists
if ($has_status_column) {
  $query = "SELECT t.tenant_id, t.first_name, t.last_name, t.email, t.phone, t.photo, t.created_at, t.status,
              (SELECT COUNT(*) FROM rental_requests WHERE tenant_id = t.tenant_id) as rental_requests
              FROM tenants t
              WHERE 1=1" . $search_condition . "
              ORDER BY t.created_at DESC
              LIMIT ? OFFSET ?";
} else {
  $query = "SELECT t.tenant_id, t.first_name, t.last_name, t.email, t.phone, t.photo, t.created_at, 
              'active' as status, /* Default status if column doesn't exist */
              (SELECT COUNT(*) FROM rental_requests WHERE tenant_id = t.tenant_id) as rental_requests
              FROM tenants t
              WHERE 1=1" . $search_condition . "
              ORDER BY t.created_at DESC
              LIMIT ? OFFSET ?";
}

$stmt = $conn->prepare($query);
if (!empty($search)) {
  $search_param = "%$search%";
  $stmt->bind_param("sssiii", $search_param, $search_param, $search_param, $search_param, $records_per_page, $offset);
} else {
  $stmt->bind_param("ii", $records_per_page, $offset);
}
$stmt->execute();
$tenants_result = $stmt->get_result();
$tenants = [];
while ($row = $tenants_result->fetch_assoc()) {
  $tenants[] = $row;
}

// Handle tenant status toggle (activate/deactivate) - Only if status column exists
if ($has_status_column && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
  $tenant_id = $_POST['tenant_id'];
  $new_status = $_POST['new_status'];

  $update_stmt = $conn->prepare("UPDATE tenants SET status = ? WHERE tenant_id = ?");
  $update_stmt->bind_param("si", $new_status, $tenant_id);

  if ($update_stmt->execute()) {
    $status_success = true;

    // Refresh the tenant list
    $stmt->execute();
    $tenants_result = $stmt->get_result();
    $tenants = [];
    while ($row = $tenants_result->fetch_assoc()) {
      $tenants[] = $row;
    }
  } else {
    $status_error = "Failed to update tenant status. Please try again.";
  }
}

// Check if tenant_posts table exists
$table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'tenant_posts'");
if ($check_table->num_rows > 0) {
  $table_exists = true;
}

// Initialize recent_posts as empty array
$recent_posts = [];

// Only try to get posts if the table exists
if ($table_exists) {
  try {
    // Get recent tenant posts
    $recent_posts_query = "SELECT tp.post_id, tp.tenant_id, t.first_name, t.last_name, tp.title, tp.content, 
                              tp.created_at, tp.status, 
                              (SELECT COUNT(*) FROM post_comments WHERE post_id = tp.post_id) as comments_count
                              FROM tenant_posts tp
                              JOIN tenants t ON tp.tenant_id = t.tenant_id
                              ORDER BY tp.created_at DESC
                              LIMIT 5";
    $recent_posts_result = $conn->query($recent_posts_query);
    if ($recent_posts_result) {
      while ($row = $recent_posts_result->fetch_assoc()) {
        $recent_posts[] = $row;
      }
    }

    // Handle post status toggle (approve/reject)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_post'])) {
      $post_id = $_POST['post_id'];
      $new_status = $_POST['post_status'];

      $update_stmt = $conn->prepare("UPDATE tenant_posts SET status = ? WHERE post_id = ?");
      $update_stmt->bind_param("si", $new_status, $post_id);

      if ($update_stmt->execute()) {
        $post_success = true;

        // Refresh the recent posts
        $recent_posts_result = $conn->query($recent_posts_query);
        $recent_posts = [];
        if ($recent_posts_result) {
          while ($row = $recent_posts_result->fetch_assoc()) {
            $recent_posts[] = $row;
          }
        }
      } else {
        $post_error = "Failed to update post status. Please try again.";
      }
    }
  } catch (Exception $e) {
    // If there's any error with the tenant_posts table, just set table_exists to false
    $table_exists = false;
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Tenants - Admin Dashboard</title>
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
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .page-header h1 {
      font-size: 1.8rem;
      color: var(--dark-color);
    }

    .search-box {
      display: flex;
      align-items: center;
      background-color: var(--white-color);
      border-radius: 5px;
      padding: 5px 15px;
      box-shadow: var(--box-shadow);
    }

    .search-box input {
      border: none;
      outline: none;
      padding: 8px;
      width: 250px;
    }

    .search-box button {
      background: none;
      border: none;
      cursor: pointer;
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

    /* Tenant Section */
    .tenant-section {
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

    .actions {
      display: flex;
      gap: 5px;
    }

    /* Pagination */
    .pagination {
      display: flex;
      justify-content: center;
      margin-top: 20px;
    }

    .pagination a,
    .pagination span {
      display: inline-block;
      padding: 8px 12px;
      margin: 0 5px;
      border-radius: 5px;
      background-color: var(--white-color);
      color: var(--secondary-color);
      box-shadow: var(--box-shadow);
      transition: all 0.3s ease;
    }

    .pagination a:hover {
      background-color: var(--primary-color);
      color: var(--white-color);
    }

    .pagination .active {
      background-color: var(--primary-color);
      color: var(--white-color);
    }

    /* Tenant Profile Card */
    .tenant-profile {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .tenant-profile img {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      object-fit: cover;
    }

    .tenant-profile .info {
      display: flex;
      flex-direction: column;
    }

    .tenant-profile .name {
      font-weight: 500;
      color: var(--dark-color);
    }

    .tenant-profile .email {
      font-size: 0.85rem;
      color: var(--secondary-color);
    }

    /* Post Card */
    .post-card {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 20px;
    }

    .post-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 15px;
    }

    .post-author {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .post-author img {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      object-fit: cover;
    }

    .post-author .info {
      display: flex;
      flex-direction: column;
    }

    .post-author .name {
      font-weight: 500;
      color: var(--dark-color);
    }

    .post-author .date {
      font-size: 0.85rem;
      color: var(--secondary-color);
    }

    .post-title {
      font-size: 1.2rem;
      font-weight: 600;
      margin-bottom: 10px;
      color: var(--dark-color);
    }

    .post-content {
      margin-bottom: 15px;
      color: var(--secondary-color);
    }

    .post-footer {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding-top: 15px;
      border-top: 1px solid var(--border-color);
    }

    .post-stats {
      display: flex;
      gap: 15px;
    }

    .post-stats span {
      display: flex;
      align-items: center;
      gap: 5px;
      color: var(--secondary-color);
      font-size: 0.9rem;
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

    /* Tab Content */
    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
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

      .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .search-box {
        width: 100%;
      }

      .search-box input {
        width: 100%;
      }

      .tabs {
        flex-wrap: wrap;
      }

      .tab {
        flex: 1 0 auto;
        text-align: center;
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
          <li class="active">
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
          <div class="user">
            <img src="Images/admin-default.png" alt="Admin">
            <span><?= htmlspecialchars($admin['username']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Manage Tenants</h1>
          <form action="" method="GET" class="search-box">
            <input type="text" name="search" placeholder="Search tenants..." value="<?= htmlspecialchars($search) ?>">
            <button type="submit"><i class="fas fa-search"></i></button>
          </form>
        </div>

        <?php if (isset($status_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Tenant status updated successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($status_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $status_error ?>
          </div>
        <?php endif; ?>

        <?php if (isset($post_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Post status updated successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($post_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $post_error ?>
          </div>
        <?php endif; ?>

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

        <!-- Tabs -->
        <div class="tabs">
          <div class="tab active" data-tab="tenants">All Tenants</div>
          <?php if ($table_exists): ?>
            <div class="tab" data-tab="posts">Tenant Posts</div>
          <?php endif; ?>
        </div>

        <!-- Tenants Tab Content -->
        <div id="tenants-tab" class="tab-content active">
          <div class="tenant-section">
            <div class="section-header">
              <h2>Registered Tenants</h2>
              <a href="export_tenants.php" class="btn-primary">
                <i class="fas fa-download"></i> Export Data
              </a>
            </div>

            <?php if (empty($tenants)): ?>
              <div class="empty-state">
                <i class="fas fa-users"></i>
                <p>No tenants found.</p>
              </div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>Tenant</th>
                      <th>Contact</th>
                      <th>Rental Requests</th>
                      <th>Joined Date</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($tenants as $tenant): ?>
                      <tr>
                        <td>
                          <div class="tenant-profile">
                            <?php if (!empty($tenant['photo'])): ?>
                              <img src="uploads/profile/<?= htmlspecialchars($tenant['photo']) ?>" alt="Tenant">
                            <?php else: ?>
                              <img src="Images/default-user.png" alt="Tenant">
                            <?php endif; ?>
                            <div class="info">
                              <span class="name"><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></span>
                              <span class="email"><?= htmlspecialchars($tenant['email']) ?></span>
                            </div>
                          </div>
                        </td>
                        <td><?= htmlspecialchars($tenant['phone']) ?></td>
                        <td><?= $tenant['rental_requests'] ?></td>
                        <td><?= date('M d, Y', strtotime($tenant['created_at'])) ?></td>
                        <td>
                          <span class="status-badge <?= $tenant['status'] === 'active' ? 'active' : 'inactive' ?>">
                            <?= ucfirst($tenant['status']) ?>
                          </span>
                        </td>
                        <td class="actions">
                          <a href="view_tenant.php?id=<?= $tenant['tenant_id'] ?>" class="btn-primary btn-sm">
                            <i class="fas fa-eye"></i> View
                          </a>

                          <?php if ($has_status_column): ?>
                            <?php if ($tenant['status'] === 'active'): ?>
                              <form method="post" style="display: inline;">
                                <input type="hidden" name="tenant_id" value="<?= $tenant['tenant_id'] ?>">
                                <input type="hidden" name="new_status" value="inactive">
                                <button type="submit" name="toggle_status" class="btn-danger btn-sm">
                                  <i class="fas fa-ban"></i> Deactivate
                                </button>
                              </form>
                            <?php else: ?>
                              <form method="post" style="display: inline;">
                                <input type="hidden" name="tenant_id" value="<?= $tenant['tenant_id'] ?>">
                                <input type="hidden" name="new_status" value="active">
                                <button type="submit" name="toggle_status" class="btn-success btn-sm">
                                  <i class="fas fa-check"></i> Activate
                                </button>
                              </form>
                            <?php endif; ?>
                          <?php endif; ?>

                          <button type="button" class="btn-danger btn-sm" onclick="openDeleteModal(<?= $tenant['tenant_id'] ?>)">
                            <i class="fas fa-trash"></i> Delete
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
                    <a href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>">Previous</a>
                  <?php endif; ?>

                  <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <?php if ($i == $page): ?>
                      <span class="active"><?= $i ?></span>
                    <?php else: ?>
                      <a href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>"><?= $i ?></a>
                    <?php endif; ?>
                  <?php endfor; ?>

                  <?php if ($page < $total_pages): ?>
                    <a href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>">Next</a>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- Posts Tab Content -->
        <?php if ($table_exists): ?>
          <div id="posts-tab" class="tab-content">
            <div class="tenant-section">
              <div class="section-header">
                <h2>Recent Tenant Posts</h2>
                <a href="all_tenant_posts.php" class="btn-text">View All Posts</a>
              </div>

              <?php if (empty($recent_posts)): ?>
                <div class="empty-state">
                  <i class="fas fa-comment-alt"></i>
                  <p>No tenant posts found.</p>
                </div>
              <?php else: ?>
                <?php foreach ($recent_posts as $post): ?>
                  <div class="post-card">
                    <div class="post-header">
                      <div class="post-author">
                        <img src="Images/default-user.png" alt="Tenant">
                        <div class="info">
                          <span class="name"><?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name']) ?></span>
                          <span class="date"><?= date('M d, Y', strtotime($post['created_at'])) ?></span>
                        </div>
                      </div>
                      <span class="status-badge <?= strtolower($post['status']) ?>">
                        <?= ucfirst($post['status']) ?>
                      </span>
                    </div>
                    <h3 class="post-title"><?= htmlspecialchars($post['title']) ?></h3>
                    <div class="post-content">
                      <?= nl2br(htmlspecialchars(substr($post['content'], 0, 200))) ?>
                      <?php if (strlen($post['content']) > 200): ?>
                        ... <a href="view_post.php?id=<?= $post['post_id'] ?>" class="btn-text">Read More</a>
                      <?php endif; ?>
                    </div>
                    <div class="post-footer">
                      <div class="post-stats">
                        <span><i class="fas fa-comment"></i> <?= $post['comments_count'] ?> Comments</span>
                      </div>
                      <div class="actions">
                        <a href="view_post.php?id=<?= $post['post_id'] ?>" class="btn-primary btn-sm">
                          <i class="fas fa-eye"></i> View
                        </a>

                        <?php if ($post['status'] === 'pending'): ?>
                          <form method="post" style="display: inline;">
                            <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                            <input type="hidden" name="post_status" value="approved">
                            <button type="submit" name="toggle_post" class="btn-success btn-sm">
                              <i class="fas fa-check"></i> Approve
                            </button>
                          </form>
                          <form method="post" style="display: inline;">
                            <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                            <input type="hidden" name="post_status" value="rejected">
                            <button type="submit" name="toggle_post" class="btn-danger btn-sm">
                              <i class="fas fa-times"></i> Reject
                            </button>
                          </form>
                        <?php elseif ($post['status'] === 'approved'): ?>
                          <form method="post" style="display: inline;">
                            <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                            <input type="hidden" name="post_status" value="rejected">
                            <button type="submit" name="toggle_post" class="btn-danger btn-sm">
                              <i class="fas fa-times"></i> Reject
                            </button>
                          </form>
                        <?php elseif ($post['status'] === 'rejected'): ?>
                          <form method="post" style="display: inline;">
                            <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                            <input type="hidden" name="post_status" value="approved">
                            <button type="submit" name="toggle_post" class="btn-success btn-sm">
                              <i class="fas fa-check"></i> Approve
                            </button>
                          </form>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div id="deleteModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Delete Tenant</h2>
        <span class="close" onclick="closeModal()">&times;</span>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete this tenant? This action cannot be undone.</p>
        <p><strong>Note:</strong> Tenants with active rental requests cannot be deleted.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-primary" onclick="closeModal()">Cancel</button>
        <form method="post">
          <input type="hidden" name="tenant_id" id="delete_tenant_id">
          <button type="submit" name="delete_tenant" class="btn-danger">Delete</button>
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
    function openDeleteModal(tenantId) {
      document.getElementById('delete_tenant_id').value = tenantId;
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