<?php
session_start();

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

// Check if user is logged in and is a homeowner
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'homeowner') {
  header("Location: login.php");
  exit();
}

// Get homeowner information
$homeowner_id = $_SESSION['homeowner_id'];
$stmt = $conn->prepare("SELECT first_name, last_name, email, phone, photo FROM homeowners WHERE homeowner_id = ?");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$result = $stmt->get_result();
$homeowner = $result->fetch_assoc();

// Get maintenance requests
$stmt = $conn->prepare("SELECT m.id, m.property_id, p.title as property_title, 
                        t.first_name, t.last_name, t.phone, t.email,
                        m.description, m.priority, m.request_date, m.status,
                        m.resolution_notes, m.resolution_date
                        FROM maintenance_requests m
                        JOIN properties p ON m.property_id = p.id
                        JOIN tenants t ON m.tenant_id = t.tenant_id
                        WHERE p.homeowner_id = ?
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
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$maintenance_result = $stmt->get_result();
$maintenance_requests = [];
while ($row = $maintenance_result->fetch_assoc()) {
  $maintenance_requests[] = $row;
}

// Handle status update
if (isset($_POST['update_status']) && isset($_POST['request_id']) && isset($_POST['status'])) {
  $request_id = $_POST['request_id'];
  $status = $_POST['status'];
  $resolution_notes = $_POST['resolution_notes'] ?? '';

  // First check if the maintenance request belongs to this homeowner's property
  $stmt = $conn->prepare("SELECT m.id 
                         FROM maintenance_requests m 
                         JOIN properties p ON m.property_id = p.id 
                         WHERE m.id = ? AND p.homeowner_id = ?");
  $stmt->bind_param("ii", $request_id, $homeowner_id);
  $stmt->execute();
  $check_result = $stmt->get_result();

  if ($check_result->num_rows > 0) {
    // Update the status
    if ($status === 'completed') {
      $stmt = $conn->prepare("UPDATE maintenance_requests 
                             SET status = ?, resolution_notes = ?, resolution_date = NOW() 
                             WHERE id = ?");
      $stmt->bind_param("ssi", $status, $resolution_notes, $request_id);
    } else {
      $stmt = $conn->prepare("UPDATE maintenance_requests 
                             SET status = ? 
                             WHERE id = ?");
      $stmt->bind_param("si", $status, $request_id);
    }

    if ($stmt->execute()) {
      $update_success = true;
    } else {
      $update_error = "Failed to update status. Please try again.";
    }
  } else {
    $update_error = "You don't have permission to update this maintenance request.";
  }

  // Refresh the maintenance requests
  $stmt = $conn->prepare("SELECT m.id, m.property_id, p.title as property_title, 
                          t.first_name, t.last_name, t.phone, t.email,
                          m.description, m.priority, m.request_date, m.status,
                          m.resolution_notes, m.resolution_date
                          FROM maintenance_requests m
                          JOIN properties p ON m.property_id = p.id
                          JOIN tenants t ON m.tenant_id = t.tenant_id
                          WHERE p.homeowner_id = ?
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
  $stmt->bind_param("i", $homeowner_id);
  $stmt->execute();
  $maintenance_result = $stmt->get_result();
  $maintenance_requests = [];
  while ($row = $maintenance_result->fetch_assoc()) {
    $maintenance_requests[] = $row;
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Maintenance Requests</title>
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

    .btn-text {
      color: var(--primary-color);
      font-weight: 500;
      transition: color 0.3s ease;
    }

    .btn-text:hover {
      color: #3a5bd9;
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

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .status-badge.in_progress {
      background-color: rgba(23, 162, 184, 0.1);
      color: var(--info-color);
    }

    .status-badge.completed {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
    }

    .status-badge.cancelled {
      background-color: rgba(108, 117, 125, 0.1);
      color: var(--secondary-color);
    }

    .priority-badge {
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 500;
      display: inline-block;
    }

    .priority-badge.high {
      background-color: rgba(220, 53, 69, 0.1);
      color: var(--danger-color);
    }

    .priority-badge.medium {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .priority-badge.low {
      background-color: rgba(40, 167, 69, 0.1);
      color: var(--success-color);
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

    /* Modal styles */
    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.7);
      overflow-y: auto;
    }

    .modal-content {
      background-color: var(--white-color);
      margin: 10% auto;
      padding: 20px;
      border-radius: 10px;
      max-width: 500px;
      position: relative;
      box-shadow: var(--box-shadow);
    }

    .close-modal {
      position: absolute;
      right: 20px;
      top: 15px;
      font-size: 24px;
      cursor: pointer;
      color: var(--secondary-color);
    }

    .close-modal:hover {
      color: var(--dark-color);
    }

    .maintenance-details {
      margin-bottom: 20px;
    }

    .maintenance-details p {
      margin-bottom: 10px;
    }

    .maintenance-details .label {
      font-weight: 600;
      margin-right: 5px;
      color: var(--dark-color);
    }

    .status-form {
      margin-top: 20px;
    }

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
      color: var(--dark-color);
    }

    .form-group select {
      width: 100%;
      padding: 10px;
      border: 1px solid var(--border-color);
      border-radius: 5px;
      font-size: 14px;
    }

    .form-group textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid var(--border-color);
      border-radius: 5px;
      margin-bottom: 15px;
      resize: vertical;
      min-height: 100px;
      font-size: 14px;
      font-family: inherit;
    }

    /* Sidebar overlay for mobile */
    .sidebar-overlay {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background-color: rgba(0, 0, 0, 0.5);
      z-index: 99;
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

      .sidebar-collapsed .sidebar-overlay {
        display: block;
      }

      .modal-content {
        margin: 5% auto;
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
    <!-- Sidebar overlay for mobile -->
    <div class="sidebar-overlay" id="sidebar-overlay"></div>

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
            <a href="manage_properties.php">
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
          <li class="active">
            <a href="maintenance_requests.php">
              <i class="fas fa-tools"></i>
              <span>Maintenance</span>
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
          <div class="user">
            <?php if (!empty($homeowner['photo'])): ?>
              <img src="uploads/profile/<?= htmlspecialchars($homeowner['photo']) ?>" alt="User">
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
          <h1>Maintenance Requests</h1>
          <p>Manage maintenance requests for your properties</p>
        </div>

        <?php if (isset($update_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Maintenance request status updated successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($update_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $update_error ?>
          </div>
        <?php endif; ?>

        <!-- Maintenance Requests -->
        <div class="recent-section">
          <div class="section-header">
            <h2>All Maintenance Requests</h2>
          </div>

          <?php if (empty($maintenance_requests)): ?>
            <div class="empty-state">
              <i class="fas fa-tools"></i>
              <p>You don't have any maintenance requests yet.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Property</th>
                    <th>Tenant</th>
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
                      <td><?= htmlspecialchars($request['property_title']) ?></td>
                      <td><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></td>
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
                        <button class="btn-primary btn-sm" onclick="openMaintenanceModal(<?= $request['id'] ?>, '<?= htmlspecialchars(addslashes($request['property_title'])) ?>', '<?= htmlspecialchars(addslashes($request['first_name'] . ' ' . $request['last_name'])) ?>', '<?= htmlspecialchars(addslashes($request['description'])) ?>', '<?= htmlspecialchars($request['priority']) ?>', '<?= htmlspecialchars($request['status']) ?>', '<?= htmlspecialchars(addslashes($request['resolution_notes'] ?? '')) ?>')">
                          View/Update
                        </button>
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

  <!-- Maintenance Modal -->
  <div id="maintenance-modal" class="modal">
    <div class="modal-content">
      <span class="close-modal">&times;</span>
      <h2>Maintenance Request Details</h2>

      <div class="maintenance-details">
        <p><span class="label">Property:</span> <span id="modal-property"></span></p>
        <p><span class="label">Tenant:</span> <span id="modal-tenant"></span></p>
        <p><span class="label">Priority:</span> <span id="modal-priority"></span></p>
        <p><span class="label">Date Submitted:</span> <span id="modal-date"></span></p>
        <p><span class="label">Status:</span> <span id="modal-status"></span></p>
        <p><span class="label">Description:</span></p>
        <p id="modal-description"></p>
      </div>

      <form method="post" class="status-form">
        <input type="hidden" id="request-id" name="request_id">

        <div class="form-group">
          <label for="status">Update Status</label>
          <select id="status" name="status">
            <option value="pending">Pending</option>
            <option value="in_progress">In Progress</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>

        <div class="form-group" id="resolution-notes-group" style="display: none;">
          <label for="resolution-notes">Resolution Notes</label>
          <textarea id="resolution-notes" name="resolution_notes" placeholder="Describe how the issue was resolved..."></textarea>
        </div>

        <button type="submit" name="update_status" class="btn-primary">Update Status</button>
      </form>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Get DOM elements
      const dashboardContainer = document.querySelector('.dashboard-container');
      const menuToggle = document.getElementById('menu-toggle');
      const sidebarOverlay = document.getElementById('sidebar-overlay');

      // Function to check window width and apply appropriate classes
      function checkWidth() {
        if (window.innerWidth < 768) {
          dashboardContainer.classList.add('sidebar-collapsed');
        } else {
          dashboardContainer.classList.remove('sidebar-collapsed');
        }
      }

      // Run on page load
      checkWidth();

      // Toggle sidebar when menu button is clicked
      menuToggle.addEventListener('click', function() {
        dashboardContainer.classList.toggle('sidebar-collapsed');
      });

      // Close sidebar when overlay is clicked (mobile only)
      sidebarOverlay.addEventListener('click', function() {
        dashboardContainer.classList.add('sidebar-collapsed');
      });

      // Handle window resize with debounce
      let resizeTimer;
      window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(checkWidth, 250);
      });

      // Maintenance modal functionality
      const maintenanceModal = document.getElementById('maintenance-modal');
      const closeMaintenanceModal = maintenanceModal.querySelector('.close-modal');

      closeMaintenanceModal.addEventListener('click', function() {
        maintenanceModal.style.display = 'none';
      });

      window.addEventListener('click', function(event) {
        if (event.target === maintenanceModal) {
          maintenanceModal.style.display = 'none';
        }
      });
    });

    // Maintenance modal function
    function openMaintenanceModal(requestId, property, tenant, description, priority, status, resolutionNotes) {
      document.getElementById('request-id').value = requestId;
      document.getElementById('modal-property').textContent = property;
      document.getElementById('modal-tenant').textContent = tenant;
      document.getElementById('modal-description').textContent = description;

      const priorityElement = document.getElementById('modal-priority');
      priorityElement.textContent = priority.charAt(0).toUpperCase() + priority.slice(1);
      priorityElement.className = 'priority-badge ' + priority;

      const statusElement = document.getElementById('modal-status');
      statusElement.textContent = status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');
      statusElement.className = 'status-badge ' + status;

      document.getElementById('modal-date').textContent = new Date().toLocaleDateString();

      const statusSelect = document.getElementById('status');
      statusSelect.value = status;

      const resolutionNotesGroup = document.getElementById('resolution-notes-group');
      const resolutionNotesInput = document.getElementById('resolution-notes');

      if (resolutionNotes) {
        resolutionNotesInput.value = resolutionNotes;
      } else {
        resolutionNotesInput.value = '';
      }

      // Show resolution notes field if status is completed
      if (status === 'completed') {
        resolutionNotesGroup.style.display = 'block';
      } else {
        resolutionNotesGroup.style.display = 'none';
      }

      // Show/hide resolution notes based on status selection
      statusSelect.addEventListener('change', function() {
        if (this.value === 'completed') {
          resolutionNotesGroup.style.display = 'block';
        } else {
          resolutionNotesGroup.style.display = 'none';
        }
      });

      document.getElementById('maintenance-modal').style.display = 'block';
    }
  </script>
</body>

</html>