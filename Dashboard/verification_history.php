<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection
$hostname = "localhost";
$username = "root";
$password = "";
$database = "home_rental_system";

// Create connection
$conn = new mysqli($hostname, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Set charset to ensure proper encoding
$conn->set_charset("utf8mb4");

// Check if the user is logged in as police
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'police') {
  $_SESSION['error_message'] = "You must log in to access the police dashboard.";
  header("Location: police_login.php");
  exit();
}

// Initialize variables
$verification_history = [];
$alert_count = 0;
$criminal_records_count = 0;
$total_records = 0;
$records_per_page = 20;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $records_per_page;

// Build the query based on search and filter parameters
$where_clauses = ["r.police_verification_date IS NOT NULL"];
$params = [];
$param_types = "";

// Search functionality
if (isset($_GET['search']) && !empty($_GET['search'])) {
  $search = $_GET['search'];
  $where_clauses[] = "(t.first_name LIKE ? OR t.last_name LIKE ? OR t.id_number LIKE ? OR p.title LIKE ? OR p.address LIKE ?)";
  $params[] = "%$search%";
  $params[] = "%$search%";
  $params[] = "%$search%";
  $params[] = "%$search%";
  $params[] = "%$search%";
  $param_types .= "sssss";
}

// Status filter
if (isset($_GET['status']) && !empty($_GET['status'])) {
  $status = $_GET['status'];
  $where_clauses[] = "r.police_status = ?";
  $params[] = $status;
  $param_types .= "s";
}

// Date range filter
if (isset($_GET['date_from']) && !empty($_GET['date_from'])) {
  $date_from = $_GET['date_from'];
  $where_clauses[] = "r.police_verification_date >= ?";
  $params[] = $date_from . " 00:00:00";
  $param_types .= "s";
}

if (isset($_GET['date_to']) && !empty($_GET['date_to'])) {
  $date_to = $_GET['date_to'];
  $where_clauses[] = "r.police_verification_date <= ?";
  $params[] = $date_to . " 23:59:59";
  $param_types .= "s";
}

// Officer filter
if (isset($_GET['officer']) && !empty($_GET['officer'])) {
  $officer = $_GET['officer'];
  $where_clauses[] = "po.badge_number = ?";
  $params[] = $officer;
  $param_types .= "s";
}

// Combine where clauses
$where_sql = implode(" AND ", $where_clauses);

// Count total records for pagination
$count_sql = "SELECT COUNT(*) FROM rental_requests r 
              JOIN tenants t ON r.tenant_id = t.tenant_id 
              JOIN properties p ON r.property_id = p.id 
              LEFT JOIN police_officers po ON po.id = r.police_verified_by
              WHERE $where_sql";

if (!empty($params)) {
  $count_stmt = $conn->prepare($count_sql);
  $count_stmt->bind_param($param_types, ...$params);
  $count_stmt->execute();
  $count_result = $count_stmt->get_result();
  $total_records = $count_result->fetch_row()[0];
  $count_stmt->close();
} else {
  $count_result = $conn->query($count_sql);
  $total_records = $count_result->fetch_row()[0];
}

$total_pages = ceil($total_records / $records_per_page);

// Get verification history with pagination
// FIXED: Changed po.first_name, po.last_name to po.name
$query = "SELECT r.id, t.tenant_id, t.first_name, t.last_name, t.id_number, t.phone, t.email, 
          p.title, p.address, p.city, p.subcity, p.kebele, r.police_status, r.police_verification_date,
          r.police_notes, po.badge_number as verified_by, po.name as officer_name, 
          h.first_name as homeowner_first_name, h.last_name as homeowner_last_name
          FROM rental_requests r
          JOIN tenants t ON r.tenant_id = t.tenant_id
          JOIN properties p ON r.property_id = p.id
          JOIN homeowners h ON p.homeowner_id = h.homeowner_id
          LEFT JOIN police_officers po ON po.id = r.police_verified_by
          WHERE $where_sql
          ORDER BY r.police_verification_date DESC
          LIMIT ?, ?";

$params[] = $offset;
$params[] = $records_per_page;
$param_types .= "ii";

$stmt = $conn->prepare($query);
$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
  while ($row = $result->fetch_assoc()) {
    $verification_history[] = $row;
  }
}
$stmt->close();

// Get list of officers for filter dropdown
$officers = [];
$officer_query = "SELECT DISTINCT po.badge_number, po.name 
                 FROM police_officers po 
                 JOIN rental_requests r ON po.id = r.police_verified_by 
                 WHERE r.police_verification_date IS NOT NULL
                 ORDER BY po.name";
$officer_result = $conn->query($officer_query);
if ($officer_result && $officer_result->num_rows > 0) {
  while ($row = $officer_result->fetch_assoc()) {
    $officers[] = $row;
  }
}

// Count criminal records
$criminal_records_count = 0;
$table_check = $conn->query("SHOW TABLES LIKE 'criminal_recordss'");
if ($table_check && $table_check->num_rows > 0) {
  $result = $conn->query("SELECT COUNT(*) FROM criminal_recordss WHERE status = 'active'");
  if ($result && $result->num_rows > 0) {
    $criminal_records_count = $result->fetch_row()[0];
  }
} else {
  $table_check = $conn->query("SHOW TABLES LIKE 'criminal_records'");
  if ($table_check && $table_check->num_rows > 0) {
    $result = $conn->query("SELECT COUNT(*) FROM criminal_records WHERE status = 'active'");
    if ($result && $result->num_rows > 0) {
      $criminal_records_count = $result->fetch_row()[0];
    }
  }
}

// Count alerts/notifications
$alert_count = 0;
$table_check = $conn->query("SHOW TABLES LIKE 'flagged_cases'");
if ($table_check && $table_check->num_rows > 0) {
  $result = $conn->query("SELECT COUNT(*) FROM flagged_cases WHERE status = 'pending'");
  if ($result && $result->num_rows > 0) {
    $alert_count = $result->fetch_row()[0];
  }
}

// Handle logout
if (isset($_GET['logout'])) {
  session_unset();
  session_destroy();
  header("Location: police_login.php");
  exit();
}

// Get pending verifications count for badge
$pending_count = 0;
$pending_query = "SELECT COUNT(*) FROM rental_requests WHERE police_status = 'pending'";
$pending_result = $conn->query($pending_query);
if ($pending_result && $pending_result->num_rows > 0) {
  $pending_count = $pending_result->fetch_row()[0];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verification History - Home Rental System</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --primary-color: #1a3c8f;
      --secondary-color: #0f2557;
      --accent-color: #f0f3f8;
      --text-color: #333;
      --light-text: #6c757d;
      --white: #ffffff;
      --error-color: #dc3545;
      --success-color: #28a745;
      --warning-color: #ffc107;
      --info-color: #17a2b8;
      --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
      --transition: all 0.3s ease;
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
      background-color: #f8f9fa;
      color: var(--text-color);
      line-height: 1.6;
    }

    .dashboard-container {
      display: flex;
      min-height: 100vh;
    }

    /* Sidebar styles */
    .sidebar {
      width: 250px;
      background-color: var(--secondary-color);
      color: var(--white);
      padding: 20px 0;
      position: fixed;
      height: 100vh;
      overflow-y: auto;
      transition: var(--transition);
      z-index: 100;
    }

    .sidebar-header {
      padding: 0 20px 20px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.1);
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .sidebar-header .logo {
      font-size: 1.5rem;
      font-weight: 700;
    }

    .sidebar-header .logo i {
      margin-right: 10px;
    }

    .main-menu-title {
      font-size: 0.8rem;
      text-transform: uppercase;
      padding: 20px 20px 10px;
      color: rgba(255, 255, 255, 0.5);
      letter-spacing: 1px;
    }

    .sidebar-menu {
      padding: 0;
    }

    .menu-title {
      font-size: 0.8rem;
      text-transform: uppercase;
      padding: 20px 20px 10px;
      color: rgba(255, 255, 255, 0.5);
      letter-spacing: 1px;
    }

    .sidebar-menu ul {
      list-style: none;
    }

    .sidebar-menu ul li {
      position: relative;
    }

    .sidebar-menu ul li a {
      display: flex;
      align-items: center;
      padding: 12px 20px;
      color: rgba(255, 255, 255, 0.7);
      text-decoration: none;
      transition: var(--transition);
    }

    .sidebar-menu ul li a:hover,
    .sidebar-menu ul li a.active {
      color: var(--white);
      background-color: rgba(255, 255, 255, 0.1);
      border-left: 4px solid var(--primary-color);
    }

    .sidebar-menu ul li a i {
      margin-right: 10px;
      width: 20px;
      text-align: center;
    }

    .badge {
      position: absolute;
      right: 20px;
      top: 50%;
      transform: translateY(-50%);
      background-color: var(--error-color);
      color: var(--white);
      font-size: 0.7rem;
      padding: 2px 6px;
      border-radius: 10px;
    }

    /* Main content styles */
    .main-content {
      flex: 1;
      margin-left: 250px;
      padding: 20px;
      transition: var(--transition);
    }

    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
      padding-bottom: 20px;
      border-bottom: 1px solid #eee;
    }

    .header h1 {
      font-size: 1.8rem;
      color: var(--secondary-color);
    }

    .user-dropdown {
      position: relative;
      display: inline-block;
    }

    .user-dropdown-btn {
      display: flex;
      align-items: center;
      background-color: transparent;
      border: none;
      cursor: pointer;
      padding: 5px 10px;
      border-radius: 5px;
      transition: var(--transition);
    }

    .user-dropdown-btn:hover {
      background-color: var(--accent-color);
    }

    .user-dropdown-btn .avatar {
      width: 36px;
      height: 36px;
      background-color: var(--primary-color);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--white);
      font-weight: 600;
      margin-right: 10px;
    }

    .user-dropdown-btn .user-info {
      text-align: left;
    }

    .user-dropdown-btn .user-name {
      font-weight: 500;
    }

    .user-dropdown-btn .user-role {
      font-size: 0.8rem;
      color: var(--light-text);
    }

    .user-dropdown-btn i {
      margin-left: 10px;
    }

    .user-dropdown-content {
      position: absolute;
      top: 100%;
      right: 0;
      background-color: var(--white);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      min-width: 200px;
      z-index: 10;
      display: none;
    }

    .user-dropdown-content a {
      display: block;
      padding: 10px 15px;
      text-decoration: none;
      color: var(--text-color);
      transition: var(--transition);
    }

    .user-dropdown-content a:hover {
      background-color: var(--accent-color);
    }

    .user-dropdown-content a i {
      margin-right: 10px;
      width: 20px;
      text-align: center;
    }

    .user-dropdown.active .user-dropdown-content {
      display: block;
    }

    /* Dashboard grid */
    .dashboard-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 20px;
      margin-bottom: 20px;
    }

    .stat-card {
      background-color: var(--white);
      border-radius: 5px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      display: flex;
      align-items: center;
    }

    .stat-card .icon {
      width: 60px;
      height: 60px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.5rem;
      margin-right: 15px;
    }

    .stat-card.primary .icon {
      background-color: rgba(26, 60, 143, 0.1);
      color: var(--primary-color);
    }

    .stat-card.warning .icon {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .stat-card.success .icon {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .stat-card.info .icon {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
    }

    .stat-card.danger .icon {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--error-color);
    }

    .stat-card .stat-content h3 {
      font-size: 1.5rem;
      margin-bottom: 5px;
    }

    .stat-card .stat-content p {
      color: var(--light-text);
      font-size: 0.9rem;
    }

    /* Data section styles */
    .data-section {
      background-color: var(--white);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      margin-bottom: 20px;
      overflow: hidden;
    }

    .data-section-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 20px;
      border-bottom: 1px solid #eee;
    }

    .data-section-header h2 {
      font-size: 1.3rem;
      color: var(--secondary-color);
      display: flex;
      align-items: center;
    }

    .data-section-header h2 i {
      margin-right: 10px;
    }

    .data-section-header .action-btn {
      background-color: var(--primary-color);
      color: var(--white);
      border: none;
      padding: 8px 15px;
      border-radius: 5px;
      cursor: pointer;
      font-size: 0.9rem;
      transition: var(--transition);
      display: flex;
      align-items: center;
    }

    .data-section-header .action-btn i {
      margin-right: 5px;
    }

    .data-section-header .action-btn:hover {
      background-color: var(--secondary-color);
    }

    .data-section-content {
      padding: 0 20px 20px;
    }

    .data-table {
      width: 100%;
      border-collapse: collapse;
    }

    .data-table th,
    .data-table td {
      padding: 12px 15px;
      text-align: left;
      border-bottom: 1px solid #eee;
    }

    .data-table th {
      background-color: var(--accent-color);
      font-weight: 600;
      color: var(--secondary-color);
    }

    .data-table tr:last-child td {
      border-bottom: none;
    }

    .data-table tr:hover {
      background-color: var(--accent-color);
    }

    .status-badge {
      display: inline-block;
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
    }

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .status-badge.verified {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.rejected {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--error-color);
    }

    .action-buttons {
      display: flex;
      gap: 5px;
    }

    .action-buttons button {
      border: none;
      padding: 5px 10px;
      border-radius: 5px;
      cursor: pointer;
      font-size: 0.8rem;
      transition: var(--transition);
      display: flex;
      align-items: center;
    }

    .action-buttons button i {
      margin-right: 5px;
    }

    .action-buttons .view-btn {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
    }

    .action-buttons .report-btn {
      background-color: rgba(26, 60, 143, 0.1);
      color: var(--primary-color);
    }

    .action-buttons .print-btn {
      background-color: rgba(108, 117, 125, 0.1);
      color: var(--light-text);
    }

    .action-buttons .flag-btn {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--error-color);
    }

    .action-buttons button:hover {
      filter: brightness(0.9);
    }

    /* Modal styles */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.5);
      z-index: 1000;
      align-items: center;
      justify-content: center;
    }

    .modal.show {
      display: flex;
    }

    .modal-content {
      background-color: var(--white);
      border-radius: 5px;
      width: 500px;
      max-width: 95%;
      box-shadow: var(--box-shadow);
      max-height: 90vh;
      overflow-y: auto;
    }

    .modal-header {
      padding: 15px 20px;
      border-bottom: 1px solid #eee;
      display: flex;
      justify-content: space-between;
      align-items: center;
      position: sticky;
      top: 0;
      background-color: var(--white);
      z-index: 1;
    }

    .modal-header h3 {
      font-size: 1.2rem;
      color: var(--secondary-color);
    }

    .modal-header .close-btn {
      background: transparent;
      border: none;
      font-size: 1.5rem;
      cursor: pointer;
      color: var(--light-text);
    }

    .modal-body {
      padding: 20px;
    }

    /* Search and filter section */
    .search-filter-section {
      background-color: var(--white);
      border-radius: 5px;
      box-shadow: var(--box-shadow);
      margin-bottom: 20px;
      padding: 20px;
    }

    .search-filter-form {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 15px;
    }

    .search-filter-form .form-group {
      margin-bottom: 0;
    }

    .search-filter-form .form-actions {
      margin-top: 0;
      align-items: flex-end;
    }

    .search-filter-form .form-control {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 5px;
      font-size: 1rem;
      height: 40px;
    }

    .search-filter-form .form-control:focus {
      border-color: var(--primary-color);
      outline: none;
    }

    .search-filter-form select.form-control {
      padding-right: 30px;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24' viewBox='0 0 24 24' fill='none' stroke='%236c757d' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
      background-repeat: no-repeat;
      background-position: right 10px center;
      background-size: 16px;
      -webkit-appearance: none;
      -moz-appearance: none;
      appearance: none;
    }

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      margin-top: 20px;
    }

    .form-actions button {
      padding: 10px 15px;
      border: none;
      border-radius: 5px;
      cursor: pointer;
      font-weight: 500;
      transition: var(--transition);
    }

    .form-actions .reset-btn {
      background-color: #f0f0f0;
      color: var(--text-color);
    }

    .form-actions .submit-btn {
      background-color: var(--primary-color);
      color: var(--white);
    }

    .form-actions button:hover {
      filter: brightness(0.9);
    }

    /* Alert styles */
    .alert {
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
      font-size: 0.9rem;
    }

    .alert-danger {
      background-color: rgba(220, 53, 69, 0.1);
      border-left: 4px solid var(--error-color);
      color: var(--error-color);
    }

    .alert-success {
      background-color: rgba(40, 167, 69, 0.1);
      border-left: 4px solid var(--success-color);
      color: var(--success-color);
    }

    /* Pagination */
    .pagination {
      display: flex;
      justify-content: center;
      margin-top: 20px;
      gap: 5px;
    }

    .pagination a,
    .pagination span {
      display: inline-block;
      padding: 8px 12px;
      border-radius: 5px;
      text-decoration: none;
      transition: var(--transition);
    }

    .pagination a {
      background-color: var(--white);
      color: var(--text-color);
      border: 1px solid #ddd;
    }

    .pagination a:hover {
      background-color: var(--accent-color);
    }

    .pagination span.current {
      background-color: var(--primary-color);
      color: var(--white);
      border: 1px solid var(--primary-color);
    }

    .pagination .disabled {
      color: var(--light-text);
      cursor: not-allowed;
      background-color: #f5f5f5;
      border: 1px solid #ddd;
    }

    /* Export buttons */
    .export-buttons {
      display: flex;
      gap: 10px;
    }

    .export-btn {
      background-color: var(--white);
      border: 1px solid #ddd;
      padding: 8px 15px;
      border-radius: 5px;
      cursor: pointer;
      font-size: 0.9rem;
      transition: var(--transition);
      display: flex;
      align-items: center;
    }

    .export-btn i {
      margin-right: 5px;
    }

    .export-btn:hover {
      background-color: var(--accent-color);
    }

    .export-btn.excel {
      color: #1D6F42;
    }

    .export-btn.pdf {
      color: #F40F02;
    }

    .export-btn.print {
      color: var(--secondary-color);
    }

    /* Tenant details modal */
    .tenant-details {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 15px;
    }

    .tenant-photo {
      grid-column: 1 / -1;
      text-align: center;
      margin-bottom: 15px;
    }

    .tenant-photo img {
      max-width: 150px;
      max-height: 150px;
      border-radius: 50%;
      object-fit: cover;
      border: 3px solid var(--primary-color);
    }

    .detail-item {
      margin-bottom: 10px;
    }

    .detail-item label {
      display: block;
      font-size: 0.8rem;
      color: var(--light-text);
      margin-bottom: 3px;
    }

    .detail-item p {
      font-weight: 500;
      margin: 0;
    }

    .verification-notes {
      grid-column: 1 / -1;
      margin-top: 15px;
      padding: 15px;
      border-radius: 5px;
      background-color: var(--accent-color);
    }

    .verification-notes h4 {
      margin-bottom: 10px;
      color: var(--secondary-color);
    }

    /* Responsive styles */
    @media (max-width: 992px) {
      .sidebar {
        width: 70px;
        padding: 10px 0;
      }

      .sidebar-header {
        padding: 0 10px 10px;
        justify-content: center;
      }

      .sidebar-header .logo span {
        display: none;
      }

      .sidebar-header .logo i {
        margin-right: 0;
      }

      .menu-title {
        text-align: center;
        padding: 10px;
      }

      .sidebar-menu ul li a {
        padding: 10px;
        justify-content: center;
      }

      .sidebar-menu ul li a span {
        display: none;
      }

      .sidebar-menu ul li a i {
        margin-right: 0;
      }

      .badge {
        position: absolute;
        right: 5px;
        top: 5px;
      }

      .main-content {
        margin-left: 70px;
      }
    }

    @media (max-width: 768px) {
      .dashboard-grid {
        grid-template-columns: 1fr;
      }

      .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .data-section-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
      }

      .data-table {
        display: block;
        overflow-x: auto;
      }

      .tenant-details {
        grid-template-columns: 1fr;
      }

      .search-filter-form {
        grid-template-columns: 1fr;
      }

      .search-filter-form .form-actions {
        justify-content: flex-start;
      }

      .export-buttons {
        margin-top: 10px;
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
          <i class="fas fa-shield-alt"></i>
          <span>Police Portal</span>
        </div>
      </div>

      <div class="main-menu-title">MAIN MENU</div>
      <div class="sidebar-menu">
        <ul>
          <li>
            <a href="police_dashboard.php">
              <i class="fas fa-tachometer-alt"></i>
              <span>Dashboard</span>
            </a>
          </li>
          <li>
            <a href="tenant_verifications.php">
              <i class="fas fa-user-check"></i>
              <span>Tenant Verifications</span>
              <?php if ($pending_count > 0): ?>
                <span class="badge"><?= $pending_count ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li>
            <a href="criminal_records.php">
              <i class="fas fa-exclamation-triangle"></i>
              <span>Criminal Records</span>
              <?php if ($criminal_records_count > 0): ?>
                <span class="badge"><?= $criminal_records_count ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li>
            <a href="verification_history.php" class="active">
              <i class="fas fa-history"></i>
              <span>Verification History</span>
            </a>
          </li>
        </ul>
      </div>

      <div class="menu-title">SETTINGS</div>
      <div class="sidebar-menu">
        <ul>

          <li>
            <a href="my_profile.php">
              <i class="fas fa-user-circle"></i>
              <span>My Profile</span>
            </a>
          </li>
          <li>
            <a href="police_dashboard.php?logout=1">
              <i class="fas fa-sign-out-alt"></i>
              <span>Logout</span>
            </a>
          </li>
        </ul>
      </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
      <div class="header">
        <h1>Verification History</h1>
        <div class="user-dropdown" id="userDropdown">
          <button class="user-dropdown-btn" onclick="toggleDropdown()">
            <div class="avatar">
              <?php
              if (isset($_SESSION['first_name']) && !empty($_SESSION['first_name'])) {
                echo substr($_SESSION['first_name'], 0, 1);
              } else {
                echo "P";
              }
              ?>
            </div>
            <div class="user-info">
              <div class="user-name">
                <?php
                if (isset($_SESSION['first_name']) && isset($_SESSION['last_name'])) {
                  echo htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']);
                } else {
                  echo "Police Officer";
                }
                ?>
              </div>
              <div class="user-role">
                <?php
                if (isset($_SESSION['rank']) && isset($_SESSION['badge_number'])) {
                  echo htmlspecialchars($_SESSION['rank'] . ' - ' . $_SESSION['badge_number']);
                } else {
                  echo "Officer - " . (isset($_SESSION['badge_number']) ? $_SESSION['badge_number'] : "Unknown");
                }
                ?>
              </div>
            </div>
            <i class="fas fa-chevron-down"></i>
          </button>
          <div class="user-dropdown-content">
            <a href="my_profile.php"><i class="fas fa-user-circle"></i> My Profile</a>
            <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
            <a href="police_dashboard.php?logout=1"><i class="fas fa-sign-out-alt"></i> Logout</a>
          </div>
        </div>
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

      <!-- Dashboard Stats -->
      <div class="dashboard-grid">
        <div class="stat-card primary">
          <div class="icon">
            <i class="fas fa-history"></i>
          </div>
          <div class="stat-content">
            <h3><?= $total_records ?></h3>
            <p>Total Verifications</p>
          </div>
        </div>
        <div class="stat-card success">
          <div class="icon">
            <i class="fas fa-check-circle"></i>
          </div>
          <div class="stat-content">
            <?php
            $verified_count = 0;
            $stmt = $conn->prepare("SELECT COUNT(*) FROM rental_requests WHERE police_status = 'verified'");
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
              $verified_count = $result->fetch_row()[0];
            }
            $stmt->close();
            ?>
            <h3><?= $verified_count ?></h3>
            <p>Approved Verifications</p>
          </div>
        </div>
        <div class="stat-card danger">
          <div class="icon">
            <i class="fas fa-times-circle"></i>
          </div>
          <div class="stat-content">
            <?php
            $rejected_count = 0;
            $stmt = $conn->prepare("SELECT COUNT(*) FROM rental_requests WHERE police_status = 'rejected'");
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
              $rejected_count = $result->fetch_row()[0];
            }
            $stmt->close();
            ?>
            <h3><?= $rejected_count ?></h3>
            <p>Rejected Verifications</p>
          </div>
        </div>
      </div>

      <!-- Search and Filter Section -->
      <div class="search-filter-section">
        <form class="search-filter-form" method="get" action="verification_history.php">
          <div class="form-group">
            <label for="search">Search</label>
            <input type="text" id="search" name="search" class="form-control" placeholder="Name, ID, or Property" value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
          </div>
          <div class="form-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
              <option value="">All Statuses</option>
              <option value="pending" <?= (isset($_GET['status']) && $_GET['status'] === 'pending') ? 'selected' : '' ?>>Pending</option>
              <option value="verified" <?= (isset($_GET['status']) && $_GET['status'] === 'verified') ? 'selected' : '' ?>>Verified</option>
              <option value="rejected" <?= (isset($_GET['status']) && $_GET['status'] === 'rejected') ? 'selected' : '' ?>>Rejected</option>
            </select>
          </div>
          <div class="form-group">
            <label for="officer">Verified By</label>
            <select id="officer" name="officer" class="form-control">
              <option value="">All Officers</option>
              <?php foreach ($officers as $officer): ?>
                <option value="<?= htmlspecialchars($officer['badge_number']) ?>" <?= (isset($_GET['officer']) && $_GET['officer'] === $officer['badge_number']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($officer['name'] . ' (' . $officer['badge_number'] . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="date_from">From Date</label>
            <input type="date" id="date_from" name="date_from" class="form-control" value="<?= isset($_GET['date_from']) ? htmlspecialchars($_GET['date_from']) : '' ?>">
          </div>
          <div class="form-group">
            <label for="date_to">To Date</label>
            <input type="date" id="date_to" name="date_to" class="form-control" value="<?= isset($_GET['date_to']) ? htmlspecialchars($_GET['date_to']) : '' ?>">
          </div>
          <div class="form-actions">
            <button type="button" class="reset-btn" onclick="resetFilters()">
              <i class="fas fa-undo"></i> Reset
            </button>
            <button type="submit" class="submit-btn">
              <i class="fas fa-search"></i> Search
            </button>
          </div>
        </form>
      </div>

      <!-- Verification History Section -->
      <div class="data-section">
        <div class="data-section-header">
          <h2><i class="fas fa-history"></i> Verification Records</h2>
          <div class="export-buttons">
            <button class="export-btn excel" onclick="exportToExcel()">
              <i class="fas fa-file-excel"></i> Export to Excel
            </button>
            <button class="export-btn pdf" onclick="exportToPDF()">
              <i class="fas fa-file-pdf"></i> Export to PDF
            </button>
            <button class="export-btn print" onclick="printRecords()">
              <i class="fas fa-print"></i> Print
            </button>
          </div>
        </div>
        <div class="data-section-content">
          <?php if (count($verification_history) > 0): ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>Name</th>
                  <th>ID Number</th>
                  <th>Property</th>
                  <th>Status</th>
                  <th>Verified By</th>
                  <th>Date</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($verification_history as $verification): ?>
                  <tr>
                    <td><?= htmlspecialchars($verification['first_name'] . ' ' . $verification['last_name']) ?></td>
                    <td><?= htmlspecialchars($verification['id_number']) ?></td>
                    <td><?= htmlspecialchars($verification['title'] . ' in ' . $verification['city']) ?></td>
                    <td>
                      <span class="status-badge <?= strtolower($verification['police_status']) ?>">
                        <?= htmlspecialchars(ucfirst($verification['police_status'])) ?>
                      </span>
                    </td>
                    <td><?= htmlspecialchars($verification['verified_by'] ?? 'System') ?></td>
                    <td><?= date('M d, Y H:i', strtotime($verification['police_verification_date'])) ?></td>
                    <td>
                      <div class="action-buttons">
                        <button class="view-btn" onclick="viewTenant(<?= $verification['tenant_id'] ?>, <?= $verification['id'] ?>)">
                          <i class="fas fa-eye"></i> View
                        </button>
                        <button class="report-btn" onclick="viewReport(<?= $verification['id'] ?>)">
                          <i class="fas fa-file-alt"></i> Report
                        </button>
                        <?php if ($verification['police_status'] === 'verified'): ?>
                          <button class="flag-btn" onclick="flagCase(<?= $verification['id'] ?>)">
                            <i class="fas fa-flag"></i> Flag
                          </button>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
              <div class="pagination">
                <?php if ($current_page > 1): ?>
                  <a href="?page=1<?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?><?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>">
                    <i class="fas fa-angle-double-left"></i>
                  </a>
                  <a href="?page=<?= $current_page - 1 ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?><?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>">
                    <i class="fas fa-angle-left"></i>
                  </a>
                <?php else: ?>
                  <span class="disabled"><i class="fas fa-angle-double-left"></i></span>
                  <span class="disabled"><i class="fas fa-angle-left"></i></span>
                <?php endif; ?>

                <?php
                $start_page = max(1, $current_page - 2);
                $end_page = min($total_pages, $current_page + 2);

                for ($i = $start_page; $i <= $end_page; $i++):
                ?>
                  <?php if ($i == $current_page): ?>
                    <span class="current"><?= $i ?></span>
                  <?php else: ?>
                    <a href="?page=<?= $i ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?><?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>">
                      <?= $i ?>
                    </a>
                  <?php endif; ?>
                <?php endfor; ?>

                <?php if ($current_page < $total_pages): ?>
                  <a href="?page=<?= $current_page + 1 ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?><?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>">
                    <i class="fas fa-angle-right"></i>
                  </a>
                  <a href="?page=<?= $total_pages ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?><?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?><?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?><?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>">
                    <i class="fas fa-angle-double-right"></i>
                  </a>
                <?php else: ?>
                  <span class="disabled"><i class="fas fa-angle-right"></i></span>
                  <span class="disabled"><i class="fas fa-angle-double-right"></i></span>
                <?php endif; ?>
              </div>
            <?php endif; ?>

          <?php else: ?>
            <p style="padding: 20px 0; text-align: center; color: var(--light-text);">No verification records found.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Tenant Details Modal -->
  <div class="modal" id="tenantDetailsModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Tenant Details</h3>
        <button class="close-btn" onclick="closeModal('tenantDetailsModal')">&times;</button>
      </div>
      <div class="modal-body" id="tenantDetailsContent">
        <!-- Content will be loaded dynamically -->
        <div style="text-align: center;">
          <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: var(--primary-color);"></i>
          <p>Loading tenant details...</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Flag Case Modal -->
  <div class="modal" id="flagCaseModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Flag Case for Review</h3>
        <button class="close-btn" onclick="closeModal('flagCaseModal')">&times;</button>
      </div>
      <div class="modal-body">
        <form id="flagCaseForm" action="flag_case.php" method="post">
          <input type="hidden" id="flag_verification_id" name="verification_id">

          <div class="form-group">
            <label for="flag_reason">Reason for Flagging</label>
            <select id="flag_reason" name="flag_reason" class="form-control" required>
              <option value="">Select a reason</option>
              <option value="suspicious_information">Suspicious Information</option>
              <option value="document_concerns">Document Concerns</option>
              <option value="identity_verification">Identity Verification Issues</option>
              <option value="criminal_history">Potential Criminal History</option>
              <option value="other">Other (Please specify)</option>
            </select>
          </div>

          <div class="form-group">
            <label for="flag_notes">Additional Notes</label>
            <textarea id="flag_notes" name="flag_notes" class="form-control" rows="4" placeholder="Provide details about why this case should be reviewed..." required></textarea>
          </div>

          <div class="form-group">
            <label for="flag_priority">Priority</label>
            <select id="flag_priority" name="flag_priority" class="form-control" required>
              <option value="low">Low</option>
              <option value="medium" selected>Medium</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
            </select>
          </div>

          <div class="form-actions">
            <button type="button" class="reset-btn" onclick="closeModal('flagCaseModal')">Cancel</button>
            <button type="submit" class="submit-btn">Submit Flag</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script>
    // Toggle user dropdown
    function toggleDropdown() {
      document.getElementById('userDropdown').classList.toggle('active');
    }

    // Close dropdown when clicking outside
    window.onclick = function(event) {
      if (!event.target.matches('.user-dropdown-btn') && !event.target.closest('.user-dropdown-btn')) {
        var dropdowns = document.getElementsByClassName('user-dropdown');
        for (var i = 0; i < dropdowns.length; i++) {
          var openDropdown = dropdowns[i];
          if (openDropdown.classList.contains('active')) {
            openDropdown.classList.remove('active');
          }
        }
      }
    }

    // View tenant details
    function viewTenant(tenantId, requestId) {
      // Show the modal with loading indicator
      document.getElementById('tenantDetailsModal').classList.add('show');

      // Fetch tenant details via AJAX
      fetch('get_tenant_details.php?tenant_id=' + tenantId + '&request_id=' + requestId)
        .then(response => response.text())
        .then(data => {
          document.getElementById('tenantDetailsContent').innerHTML = data;
        })
        .catch(error => {
          document.getElementById('tenantDetailsContent').innerHTML = `
            <div class="alert alert-danger">
              <i class="fas fa-exclamation-circle"></i> Error loading tenant details: ${error}
            </div>
          `;
        });
    }

    // View verification report
    function viewReport(verificationId) {
      window.open('verification_report.php?id=' + verificationId, '_blank');
    }

    // Flag a case for review
    function flagCase(verificationId) {
      document.getElementById('flag_verification_id').value = verificationId;
      document.getElementById('flagCaseModal').classList.add('show');
    }

    // Close modal
    function closeModal(modalId) {
      document.getElementById(modalId).classList.remove('show');
    }

    // Reset filters
    function resetFilters() {
      document.getElementById('search').value = '';
      document.getElementById('status').selectedIndex = 0;
      document.getElementById('officer').selectedIndex = 0;
      document.getElementById('date_from').value = '';
      document.getElementById('date_to').value = '';
    }

    // Export to Excel
    function exportToExcel() {
      window.location.href = 'export_verification.php?format=excel' +
        '<?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?>' +
        '<?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?>' +
        '<?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?>' +
        '<?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>' +
        '<?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>';
    }

    // Export to PDF
    function exportToPDF() {
      window.location.href = 'export_verification.php?format=pdf' +
        '<?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?>' +
        '<?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?>' +
        '<?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?>' +
        '<?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>' +
        '<?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>';
    }

    // Print records
    function printRecords() {
      window.open('print_verification_history.php' +
        '<?= isset($_GET['search']) ? '?search=' . urlencode($_GET['search']) : '?' ?>' +
        '<?= isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : '' ?>' +
        '<?= isset($_GET['date_from']) ? '&date_from=' . urlencode($_GET['date_from']) : '' ?>' +
        '<?= isset($_GET['date_to']) ? '&date_to=' . urlencode($_GET['date_to']) : '' ?>' +
        '<?= isset($_GET['officer']) ? '&officer=' . urlencode($_GET['officer']) : '' ?>', '_blank');
    }
  </script>
</body>

</html>