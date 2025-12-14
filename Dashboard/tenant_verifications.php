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
$pending_verifications = [];
$completed_verifications = [];
$approved_verifications = [];
$alert_count = 0;
$criminal_records_count = 0;

// Get pending tenant verifications
$query = "SELECT r.id, t.tenant_id, t.first_name, t.last_name, t.id_number, t.phone, t.email, 
          p.title, p.address, p.city, p.subcity, p.kebele, h.homeowner_id, h.first_name as homeowner_first_name, 
          h.last_name as homeowner_last_name, r.request_date
          FROM rental_requests r
          JOIN tenants t ON r.tenant_id = t.tenant_id
          JOIN properties p ON r.property_id = p.id
          JOIN homeowners h ON p.homeowner_id = h.homeowner_id
          WHERE r.police_status = 'pending'
          ORDER BY r.request_date DESC";

$result = $conn->query($query);
if ($result && $result->num_rows > 0) {
  while ($row = $result->fetch_assoc()) {
    $pending_verifications[] = $row;
  }
}

// Get approved tenant verifications
$query = "SELECT r.id, t.tenant_id, t.first_name, t.last_name, t.id_number, t.phone, t.email, 
          p.title, p.address, p.city, p.subcity, p.kebele, h.homeowner_id, h.first_name as homeowner_first_name, 
          h.last_name as homeowner_last_name, r.request_date, r.police_verification_date,
          po.badge_number as verified_by
          FROM rental_requests r
          JOIN tenants t ON r.tenant_id = t.tenant_id
          JOIN properties p ON r.property_id = p.id
          JOIN homeowners h ON p.homeowner_id = h.homeowner_id
          LEFT JOIN police_officers po ON po.id = r.police_verified_by
          WHERE r.police_status = 'verified'
          ORDER BY r.police_verification_date DESC
          LIMIT 20";

$result = $conn->query($query);
if ($result && $result->num_rows > 0) {
  while ($row = $result->fetch_assoc()) {
    $approved_verifications[] = $row;
  }
}

// Get recently completed verifications (both approved and rejected)
$query = "SELECT r.id, t.tenant_id, t.first_name, t.last_name, t.id_number, t.phone, t.email, 
          p.title, p.address, p.city, r.police_status, r.police_verification_date,
          po.badge_number as verified_by
          FROM rental_requests r
          JOIN tenants t ON r.tenant_id = t.tenant_id
          JOIN properties p ON r.property_id = p.id
          LEFT JOIN police_officers po ON po.id = r.police_verified_by
          WHERE r.police_status != 'pending' AND r.police_verification_date IS NOT NULL
          ORDER BY r.police_verification_date DESC
          LIMIT 10";

$result = $conn->query($query);
if ($result && $result->num_rows > 0) {
  while ($row = $result->fetch_assoc()) {
    $completed_verifications[] = $row;
  }
}

// Count criminal records - check if table exists first and handle results carefully
$criminal_records_count = 0;

// Try with 'criminal_recordss' table (with double 's')
$table_check = $conn->query("SHOW TABLES LIKE 'criminal_recordss'");
if ($table_check && $table_check->num_rows > 0) {
  // Table exists, try to count records
  $result = $conn->query("SELECT COUNT(*) FROM criminal_recordss WHERE status = 'active'");
  if ($result && $result->num_rows > 0) {
    // Fetch the first column of the first row directly (no column name needed)
    $criminal_records_count = $result->fetch_row()[0];
  }
} else {
  // Try with 'criminal_records' table
  $table_check = $conn->query("SHOW TABLES LIKE 'criminal_records'");
  if ($table_check && $table_check->num_rows > 0) {
    // Table exists, try to count records
    $result = $conn->query("SELECT COUNT(*) FROM criminal_records WHERE status = 'active'");
    if ($result && $result->num_rows > 0) {
      // Fetch the first column of the first row directly (no column name needed)
      $criminal_records_count = $result->fetch_row()[0];
    }
  }
}

// Also update the flagged_cases count to use the same approach
$alert_count = 0;
$table_check = $conn->query("SHOW TABLES LIKE 'flagged_cases'");
if ($table_check && $table_check->num_rows > 0) {
  $result = $conn->query("SELECT COUNT(*) FROM flagged_cases WHERE status = 'pending'");
  if ($result && $result->num_rows > 0) {
    $alert_count = $result->fetch_row()[0];
  }
}

// Process tenant verification
if (isset($_POST['verify_tenant'])) {
  $request_id = $_POST['request_id'];
  $status = $_POST['status'];
  $notes = $_POST['notes'];
  $tenant_id = $_POST['tenant_id'];

  // Make sure status matches the enum values in the database
  if ($status !== 'pending' && $status !== 'verified' && $status !== 'rejected') {
    // Default to 'pending' if an invalid status is provided
    $status = 'pending';
  }

  // Get the police officer ID
  $police_id = null;
  if (isset($_SESSION['police_id'])) {
    $police_id = $_SESSION['police_id'];
  }

  // Update rental request verification status
  $stmt = $conn->prepare("UPDATE rental_requests SET police_status = ?, police_notes = ?, police_verified_by = ?, police_verification_date = NOW() WHERE id = ?");
  $stmt->bind_param("ssii", $status, $notes, $police_id, $request_id);

  if ($stmt->execute()) {
    // If rejected and reason is criminal record, add to criminal_records table
    if ($status === 'rejected' && isset($_POST['add_criminal_record']) && $_POST['add_criminal_record'] === 'yes') {
      $case_number = "CR" . date("YmdHis") . rand(100, 999);
      $description = $notes;
      $reported_by = isset($_SESSION['badge_number']) ? $_SESSION['badge_number'] : 'System';

      // Debug information
      error_log("Adding criminal record for tenant ID: $tenant_id");
      error_log("Case number: $case_number");
      error_log("Description: $description");
      error_log("Reported by: $reported_by");

      // Check which table exists and create it if it doesn't exist
      $table_exists = false;

      // Check for criminal_recordss table
      $table_check = $conn->query("SHOW TABLES LIKE 'criminal_recordss'");
      if ($table_check && $table_check->num_rows > 0) {
        $table_exists = true;
        $table_name = "criminal_recordss";
      } else {
        // Check for criminal_records table
        $table_check = $conn->query("SHOW TABLES LIKE 'criminal_records'");
        if ($table_check && $table_check->num_rows > 0) {
          $table_exists = true;
          $table_name = "criminal_records";
        }
      }

      // If neither table exists, create the criminal_recordss table
      if (!$table_exists) {
        $create_table_sql = "CREATE TABLE criminal_recordss (
          id INT(11) NOT NULL AUTO_INCREMENT,
          tenant_id INT(11) NOT NULL,
          case_number VARCHAR(50) NOT NULL,
          description TEXT NOT NULL,
          status ENUM('active', 'closed', 'pending') NOT NULL DEFAULT 'active',
          date_reported DATETIME NOT NULL,
          reported_by VARCHAR(50) NOT NULL,
          notes TEXT NULL,
          last_updated DATETIME NULL,
          PRIMARY KEY (id),
          KEY tenant_id (tenant_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        if ($conn->query($create_table_sql) === TRUE) {
          error_log("Table criminal_recordss created successfully");
          $table_name = "criminal_recordss";
          $table_exists = true;
        } else {
          error_log("Error creating table: " . $conn->error);
        }
      }

      if ($table_exists) {
        // Insert into the criminal records table
        $criminal_stmt = $conn->prepare("INSERT INTO $table_name (tenant_id, case_number, description, status, date_reported, reported_by) VALUES (?, ?, ?, 'active', NOW(), ?)");
        $criminal_stmt->bind_param("isss", $tenant_id, $case_number, $description, $reported_by);

        if ($criminal_stmt->execute()) {
          $_SESSION['success_message'] = "Tenant verification updated and criminal record added successfully.";
          error_log("Criminal record added successfully");
        } else {
          $_SESSION['error_message'] = "Tenant verification updated but failed to add criminal record: " . $conn->error;
          error_log("Failed to add criminal record: " . $conn->error);
        }
        $criminal_stmt->close();
      } else {
        $_SESSION['error_message'] = "Tenant verification updated but failed to add criminal record: No valid table found";
        error_log("Failed to add criminal record: No valid table found");
      }
    } else {
      $_SESSION['success_message'] = "Tenant verification updated successfully.";
    }
  } else {
    $_SESSION['error_message'] = "Error updating tenant verification: " . $conn->error;
  }

  $stmt->close();
  header("Location: tenant_verifications.php");
  exit();
}

// Handle logout
if (isset($_GET['logout'])) {
  session_unset();
  session_destroy();
  header("Location: police_login.php");
  exit();
}

// Active tab handling
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'pending';
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tenant Verifications - Home Rental System</title>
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

    .action-buttons .approve-btn {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .action-buttons .reject-btn {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--error-color);
    }

    .action-buttons .view-btn {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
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

    .id-documents {
      grid-column: 1 / -1;
      margin-top: 15px;
    }

    .id-documents h4 {
      margin-bottom: 10px;
      color: var(--secondary-color);
      border-bottom: 1px solid #eee;
      padding-bottom: 5px;
    }

    .document-images {
      display: flex;
      gap: 10px;
      margin-bottom: 15px;
    }

    .document-images img {
      max-width: 100%;
      height: auto;
      border: 1px solid #ddd;
      border-radius: 5px;
    }

    .criminal-check-result {
      grid-column: 1 / -1;
      margin-top: 15px;
      padding: 15px;
      border-radius: 5px;
      background-color: var(--accent-color);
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

    /* Tab navigation */
    .tab-navigation {
      display: flex;
      margin-bottom: 20px;
      border-bottom: 1px solid #eee;
    }

    .tab-navigation a {
      padding: 10px 20px;
      text-decoration: none;
      color: var(--text-color);
      font-weight: 500;
      border-bottom: 3px solid transparent;
      transition: var(--transition);
    }

    .tab-navigation a:hover {
      color: var(--primary-color);
    }

    .tab-navigation a.active {
      color: var(--primary-color);
      border-bottom-color: var(--primary-color);
    }

    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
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

      .tab-navigation {
        overflow-x: auto;
        white-space: nowrap;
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
            <a href="tenant_verifications.php" class="active">
              <i class="fas fa-user-check"></i>
              <span>Tenant Verifications</span>
              <?php if (count($pending_verifications) > 0): ?>
                <span class="badge"><?= count($pending_verifications) ?></span>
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
        <h1>Tenant Verifications</h1>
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
            <i class="fas fa-user-check"></i>
          </div>
          <div class="stat-content">
            <h3><?= count($pending_verifications) ?></h3>
            <p>Pending Verifications</p>
          </div>
        </div>
        <div class="stat-card success">
          <div class="icon">
            <i class="fas fa-check-circle"></i>
          </div>
          <div class="stat-content">
            <h3><?= count($approved_verifications) ?></h3>
            <p>Approved Verifications</p>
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

      <!-- Tab Navigation -->
      <div class="tab-navigation">
        <a href="?tab=pending" class="<?= $active_tab === 'pending' ? 'active' : '' ?>">Pending Verifications</a>
        <a href="?tab=approved" class="<?= $active_tab === 'approved' ? 'active' : '' ?>">Approved Verifications</a>
        <a href="?tab=history" class="<?= $active_tab === 'history' ? 'active' : '' ?>">Verification History</a>
      </div>

      <!-- Search and Filter Section -->
      <div class="search-filter-section">
        <form class="search-filter-form" method="get" action="tenant_verifications.php">
          <input type="hidden" name="tab" value="<?= $active_tab ?>">
          <div class="form-group">
            <label for="search">Search</label>
            <input type="text" id="search" name="search" class="form-control" placeholder="Name, ID, or Property">
          </div>
          <?php if ($active_tab === 'history'): ?>
            <div class="form-group">
              <label for="status">Status</label>
              <select id="status" name="status" class="form-control">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="verified">Verified</option>
                <option value="rejected">Rejected</option>
              </select>
            </div>
          <?php endif; ?>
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

      <!-- Pending Tenant Verifications Tab -->
      <div class="tab-content <?= $active_tab === 'pending' ? 'active' : '' ?>" id="pending-tab">
        <div class="data-section">
          <div class="data-section-header">
            <h2><i class="fas fa-user-check"></i> Pending Tenant Verifications</h2>
            <button class="action-btn" onclick="refreshVerifications()">
              <i class="fas fa-sync"></i> Refresh
            </button>
          </div>
          <div class="data-section-content">
            <?php if (count($pending_verifications) > 0): ?>
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>ID Number</th>
                    <th>Property</th>
                    <th>Request Date</th>
                    <th>Contact</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($pending_verifications as $verification): ?>
                    <tr>
                      <td><?= htmlspecialchars($verification['first_name'] . ' ' . $verification['last_name']) ?></td>
                      <td><?= htmlspecialchars($verification['id_number']) ?></td>
                      <td><?= htmlspecialchars($verification['title'] . ' in ' . $verification['city']) ?></td>
                      <td><?= date('M d, Y', strtotime($verification['request_date'])) ?></td>
                      <td>
                        <div><?= htmlspecialchars($verification['phone']) ?></div>
                        <div><?= htmlspecialchars($verification['email']) ?></div>
                      </td>
                      <td>
                        <div class="action-buttons">
                          <button class="view-btn" onclick="viewTenant(<?= $verification['tenant_id'] ?>, <?= $verification['id'] ?>)">
                            <i class="fas fa-eye"></i> View
                          </button>
                          <button class="approve-btn" onclick="verifyTenant(<?= $verification['id'] ?>, <?= $verification['tenant_id'] ?>, 'verified')">
                            <i class="fas fa-check"></i> Approve
                          </button>
                          <button class="reject-btn" onclick="verifyTenant(<?= $verification['id'] ?>, <?= $verification['tenant_id'] ?>, 'rejected')">
                            <i class="fas fa-times"></i> Reject
                          </button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php else: ?>
              <p style="padding: 20px 0; text-align: center; color: var(--light-text);">No pending verifications found.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Approved Tenant Verifications Tab -->
      <div class="tab-content <?= $active_tab === 'approved' ? 'active' : '' ?>" id="approved-tab">
        <div class="data-section">
          <div class="data-section-header">
            <h2><i class="fas fa-check-circle"></i> Approved Tenant Verifications</h2>
            <button class="action-btn" onclick="refreshVerifications()">
              <i class="fas fa-sync"></i> Refresh
            </button>
          </div>
          <div class="data-section-content">
            <?php if (count($approved_verifications) > 0): ?>
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>ID Number</th>
                    <th>Property</th>
                    <th>Homeowner</th>
                    <th>Verification Date</th>
                    <th>Verified By</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($approved_verifications as $verification): ?>
                    <tr>
                      <td><?= htmlspecialchars($verification['first_name'] . ' ' . $verification['last_name']) ?></td>
                      <td><?= htmlspecialchars($verification['id_number']) ?></td>
                      <td><?= htmlspecialchars($verification['title'] . ' in ' . $verification['city']) ?></td>
                      <td><?= htmlspecialchars($verification['homeowner_first_name'] . ' ' . $verification['homeowner_last_name']) ?></td>
                      <td><?= date('M d, Y', strtotime($verification['police_verification_date'])) ?></td>
                      <td><?= htmlspecialchars($verification['verified_by'] ?? 'System') ?></td>
                      <td>
                        <div class="action-buttons">
                          <button class="view-btn" onclick="viewTenant(<?= $verification['tenant_id'] ?>, <?= $verification['id'] ?>)">
                            <i class="fas fa-eye"></i> View
                          </button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php else: ?>
              <p style="padding: 20px 0; text-align: center; color: var(--light-text);">No approved verifications found.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Verification History Tab -->
      <div class="tab-content <?= $active_tab === 'history' ? 'active' : '' ?>" id="history-tab">
        <div class="data-section">
          <div class="data-section-header">
            <h2><i class="fas fa-history"></i> Verification History</h2>
          </div>
          <div class="data-section-content">
            <?php if (count($completed_verifications) > 0): ?>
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
                  <?php foreach ($completed_verifications as $verification): ?>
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
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php else: ?>
              <p style="padding: 20px 0; text-align: center; color: var(--light-text);">No verification history found.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Verification Modal -->
  <div class="modal" id="verificationModal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Tenant Verification</h3>
        <button class="close-btn" onclick="closeModal('verificationModal')">&times;</button>
      </div>
      <div class="modal-body">
        <form id="verificationForm" action="tenant_verifications.php" method="post">
          <input type="hidden" id="request_id" name="request_id">
          <input type="hidden" id="tenant_id" name="tenant_id">
          <input type="hidden" id="status" name="status">

          <div class="form-group">
            <label for="notes">Verification Notes</label>
            <textarea id="notes" name="notes" class="form-control" placeholder="Enter your notes regarding this verification..." required></textarea>
          </div>

          <div id="criminal_record_section" style="display: none;">
            <div class="form-check">
              <input type="checkbox" id="add_criminal_record" name="add_criminal_record" value="yes" checked>
              <label for="add_criminal_record">Add to criminal records database</label>
            </div>
          </div>

          <div class="form-actions">
            <button type="button" class="cancel-btn" onclick="closeModal('verificationModal')">Cancel</button>
            <button type="submit" name="verify_tenant" class="submit-btn">Submit Verification</button>
          </div>
        </form>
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

    // Verification modal functions
    function verifyTenant(requestId, tenantId, status) {
      document.getElementById('request_id').value = requestId;
      document.getElementById('tenant_id').value = tenantId;
      document.getElementById('status').value = status;

      // Set modal title based on status
      const modalTitle = document.querySelector('#verificationModal .modal-header h3');
      if (status === 'verified') {
        modalTitle.textContent = 'Approve Tenant Verification';
        document.getElementById('criminal_record_section').style.display = 'none';
      } else if (status === 'rejected') {
        modalTitle.textContent = 'Reject Tenant Verification';
        document.getElementById('criminal_record_section').style.display = 'block';
        // Make sure the checkbox is checked by default for rejections
        document.getElementById('add_criminal_record').checked = true;
      } else {
        modalTitle.textContent = 'Update Tenant Verification';
        document.getElementById('criminal_record_section').style.display = 'none';
      }

      // Show modal
      document.getElementById('verificationModal').classList.add('show');
    }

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

    function closeModal(modalId) {
      document.getElementById(modalId).classList.remove('show');
    }

    function refreshVerifications() {
      location.reload();
    }
  </script>
</body>

</html>