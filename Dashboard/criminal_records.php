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
$criminal_records = [];
$alert_count = 0;
$criminal_records_count = 0;

// Determine which criminal records table exists
$table_name = "";
$table_check = $conn->query("SHOW TABLES LIKE 'criminal_recordss'");
if ($table_check && $table_check->num_rows > 0) {
  $table_name = "criminal_recordss";
} else {
  $table_check = $conn->query("SHOW TABLES LIKE 'criminal_records'");
  if ($table_check && $table_check->num_rows > 0) {
    $table_name = "criminal_records";
  }
}

// Get criminal records with tenant information
if (!empty($table_name)) {
  $query = "SELECT cr.*, t.first_name, t.last_name, t.id_number, t.phone, t.email, t.photo 
            FROM $table_name cr
            JOIN tenants t ON cr.tenant_id = t.tenant_id
            WHERE cr.status = 'active'
            ORDER BY cr.date_reported DESC";

  $result = $conn->query($query);
  if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
      $criminal_records[] = $row;
      $criminal_records_count++;
    }
  }
}

// Get pending tenant verifications count for the badge
$query = "SELECT COUNT(*) as count FROM rental_requests WHERE police_status = 'pending'";
$result = $conn->query($query);
if ($result && $result->num_rows > 0) {
  $row = $result->fetch_assoc();
  $pending_verifications_count = $row['count'];
}

// Also update the flagged_cases count
$alert_count = 0;
$table_check = $conn->query("SHOW TABLES LIKE 'flagged_cases'");
if ($table_check && $table_check->num_rows > 0) {
  $result = $conn->query("SELECT COUNT(*) FROM flagged_cases WHERE status = 'pending'");
  if ($result && $result->num_rows > 0) {
    $alert_count = $result->fetch_row()[0];
  }
}

// Handle case status update
if (isset($_POST['update_case'])) {
  $case_id = $_POST['case_id'];
  $status = $_POST['status'];
  $notes = $_POST['notes'];

  $stmt = $conn->prepare("UPDATE $table_name SET status = ?, notes = ?, last_updated = NOW() WHERE id = ?");
  $stmt->bind_param("ssi", $status, $notes, $case_id);

  if ($stmt->execute()) {
    $_SESSION['success_message'] = "Criminal record updated successfully.";
  } else {
    $_SESSION['error_message'] = "Error updating criminal record: " . $conn->error;
  }

  $stmt->close();
  header("Location: criminal_records.php");
  exit();
}

// Handle logout
if (isset($_GET['logout'])) {
  session_unset();
  session_destroy();
  header("Location: police_login.php");
  exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Criminal Records - Home Rental System</title>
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

    .stat-card.danger .icon {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--error-color);
    }

    .stat-card.info .icon {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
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

    .status-badge.active {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--error-color);
    }

    .status-badge.closed {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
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

    .action-buttons .edit-btn {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .action-buttons .delete-btn {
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

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-control {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 5px;
      font-size: 1rem;
    }

    .form-control:focus {
      border-color: var(--primary-color);
      outline: none;
    }

    textarea.form-control {
      min-height: 100px;
      resize: vertical;
    }

    .form-check {
      display: flex;
      align-items: center;
      margin-bottom: 10px;
    }

    .form-check input {
      margin-right: 10px;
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

    .form-actions .cancel-btn {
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

    /* Criminal record details */
    .criminal-record-details {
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
      border: 3px solid var(--error-color);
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

    .case-details {
      grid-column: 1 / -1;
      margin-top: 15px;
      padding: 15px;
      border-radius: 5px;
      background-color: rgba(220, 53, 69, 0.05);
      border-left: 4px solid var(--error-color);
    }

    .case-details h4 {
      color: var(--error-color);
      margin-bottom: 10px;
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
      height: 40px;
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

      .criminal-record-details {
        grid-template-columns: 1fr;
      }

      .search-filter-form {
        grid-template-columns: 1fr;
      }

      .search-filter-form .form-actions {
        justify-content: flex-start;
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
              <?php if (isset($pending_verifications_count) && $pending_verifications_count > 0): ?>
                <span class="badge"><?= $pending_verifications_count ?></span>
              <?php endif; ?>
            </a>
          </li>
          <li>
            <a href="criminal_records.php" class="active">
              <i class="fas fa-exclamation-triangle"></i>
              <span>Criminal Records</span>
              <?php if ($criminal_records_count > 0): ?>
                <span class="badge"><?= $criminal_records_count ?></span>
              <?php endif; ?>
            </a>
          </li>

          <li>
            <a href="verification_history.php">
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
            <a href="notifications.php">
              <i class="fas fa-bell"></i>
              <span>Notifications</span>
              <?php if ($alert_count > 0): ?>
                <span class="badge"><?= $alert_count ?></span>
              <?php endif; ?>
            </a>
          </li>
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
        <h1>Criminal Records</h1>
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
        <div class="stat-card danger">
          <div class="icon">
            <i class="fas fa-exclamation-triangle"></i>
          </div>
          <div class="stat-content">
            <h3><?= $criminal_records_count ?></h3>
            <p>Active Criminal Records</p>
          </div>
        </div>
        <div class="stat-card warning">
          <div class="icon">
            <i class="fas fa-user-check"></i>
          </div>
          <div class="stat-content">
            <h3><?= isset($pending_verifications_count) ? $pending_verifications_count : 0 ?></h3>
            <p>Pending Verifications</p>
          </div>
        </div>
        <div class="stat-card info">
          <div class="icon">
            <i class="fas fa-calendar-alt"></i>
          </div>
          <div class="stat-content">
            <h3><?= date('M d') ?></h3>
            <p>Today's Date</p>
          </div>
        </div>
      </div>

      <!-- Search and Filter Section -->
      <div class="search-filter-section">
        <form class="search-filter-form" method="get" action="criminal_records.php">
          <div class="form-group">
            <label for="search">Search</label>
            <input type="text" id="search" name="search" class="form-control" placeholder="Name, ID, or Case Number">
          </div>
          <div class="form-group">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-control">
              <option value="">All Statuses</option>
              <option value="active">Active</option>
              <option value="closed">Closed</option>
              <option value="pending">Pending</option>
            </select>
          </div>
          <div class="form-group">
            <label for="date_from">From Date</label>
            <input type="date" id="date_from" name="date_from" class="form-control">
          </div>
          <div class="form-group">
            <label for="date_to">To Date</label>
            <input type="date" id="date_to" name="date_to" class="form-control">
          </div>
          <div class="form-actions">
            <button type="submit" class="action-btn">
              <i class="fas fa-search"></i> Search
            </button>
          </div>
        </form>
      </div>

      <!-- Criminal Records -->
      <div class="data-section">
        <div class="data-section-header">
          <h2><i class="fas fa-exclamation-triangle"></i> Criminal Records</h2>
          <button class="action-btn" onclick="refreshRecords()">
            <i class="fas fa-sync"></i> Refresh
          </button>
        </div>
        <div class="data-section-content">
          <?php if (count($criminal_records) > 0): ?>
            <table class="data-table">
              <thead>
                <tr>
                  <th>Name</th>
                  <th>ID Number</th>
                  <th>Case Number</th>
                  <th>Description</th>
                  <th>Status</th>
                  <th>Date Reported</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($criminal_records as $record): ?>
                  <tr>
                    <td><?= htmlspecialchars($record['first_name'] . ' ' . $record['last_name']) ?></td>
                    <td><?= htmlspecialchars($record['id_number']) ?></td>
                    <td><?= htmlspecialchars($record['case_number']) ?></td>
                    <td><?= htmlspecialchars(substr($record['description'], 0, 50)) . (strlen($record['description']) > 50 ? '...' : '') ?></td>
                    <td>
                      <span class="status-badge <?= strtolower($record['status']) ?>">
                        <?= htmlspecialchars(ucfirst($record['status'])) ?>
                      </span>
                    </td>
                    <td><?= date('M d, Y', strtotime($record['date_reported'])) ?></td>
                    <td>
                      <div class="action-buttons">
                        <button class="view-btn" onclick="viewRecord(<?= $record['id'] ?>)">
                          <i class="fas fa-eye"></i> View
                        </button>
                        <button class="edit-btn" onclick="editRecord(<?= $record['id'] ?>)">
                          <i class="fas fa-edit"></i> Edit
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php else: ?>
            <p style="padding: 20px 0; text-align: center; color: var(--light-text);">No criminal records found.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- View Record Modal -->
  <div class="modal" id="viewRecordModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Criminal Record Details</h3>
        <button class="close-btn" onclick="closeModal('viewRecordModal')">&times;</button>
      </div>
      <div class="modal-body" id="recordDetailsContent">
        <!-- Content will be loaded dynamically -->
        <div style="text-align: center;">
          <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: var(--primary-color);"></i>
          <p>Loading record details...</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Edit Record Modal -->
  <div class="modal" id="editRecordModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Update Criminal Record</h3>
        <button class="close-btn" onclick="closeModal('editRecordModal')">&times;</button>
      </div>
      <div class="modal-body">
        <form id="updateRecordForm" action="criminal_records.php" method="post">
          <input type="hidden" id="case_id" name="case_id">

          <div class="form-group">
            <label for="status">Status</label>
            <select id="status_update" name="status" class="form-control" required>
              <option value="active">Active</option>
              <option value="closed">Closed</option>
              <option value="pending">Pending</option>
            </select>
          </div>

          <div class="form-group">
            <label for="notes">Notes</label>
            <textarea id="notes" name="notes" class="form-control" placeholder="Enter additional notes..."></textarea>
          </div>

          <div class="form-actions">
            <button type="button" class="cancel-btn" onclick="closeModal('editRecordModal')">Cancel</button>
            <button type="submit" name="update_case" class="submit-btn">Update Record</button>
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

    // View record details
    function viewRecord(recordId) {
      // Show the modal with loading indicator
      document.getElementById('viewRecordModal').classList.add('show');

      // Fetch record details via AJAX
      fetch('get_criminal_record.php?record_id=' + recordId)
        .then(response => response.text())
        .then(data => {
          document.getElementById('recordDetailsContent').innerHTML = data;
        })
        .catch(error => {
          document.getElementById('recordDetailsContent').innerHTML = `
            <div class="alert alert-danger">
              <i class="fas fa-exclamation-circle"></i> Error loading record details: ${error}
            </div>
          `;
        });
    }

    // Edit record
    function editRecord(recordId) {
      document.getElementById('case_id').value = recordId;
      document.getElementById('editRecordModal').classList.add('show');

      // Fetch current record details to populate the form
      fetch('get_criminal_record.php?record_id=' + recordId + '&format=json')
        .then(response => response.json())
        .then(data => {
          document.getElementById('status_update').value = data.status;
          document.getElementById('notes').value = data.notes || '';
        })
        .catch(error => {
          console.error('Error fetching record details:', error);
        });
    }

    function closeModal(modalId) {
      document.getElementById(modalId).classList.remove('show');
    }

    function refreshRecords() {
      location.reload();
    }
  </script>
</body>

</html>