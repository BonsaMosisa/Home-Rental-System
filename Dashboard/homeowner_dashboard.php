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
$stmt = $conn->prepare("SELECT id, title, price, status, date_uploaded, 
                      (SELECT COUNT(*) FROM rental_requests WHERE property_id = p.id AND status = 'pending') as pending_requests 
                      FROM properties p WHERE homeowner_id = ? ORDER BY date_uploaded DESC");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$properties_result = $stmt->get_result();
$properties = [];
while ($row = $properties_result->fetch_assoc()) {
  $properties[] = $row;
}

// Get property statistics
$stmt = $conn->prepare("SELECT 
                      COUNT(*) as total_properties,
                      SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_properties,
                      SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_properties,
                      SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END) as sold_properties
                      FROM properties WHERE homeowner_id = ?");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$stats_result = $stmt->get_result();
$stats = $stats_result->fetch_assoc();

// Get recent rental requests
$stmt = $conn->prepare("SELECT r.id, r.property_id, p.title as property_title, 
                      t.first_name, t.last_name, r.request_date, r.status
                      FROM rental_requests r
                      JOIN properties p ON r.property_id = p.id
                      JOIN tenants t ON r.tenant_id = t.tenant_id
                      WHERE p.homeowner_id = ?
                      ORDER BY r.request_date DESC LIMIT 5");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$requests_result = $stmt->get_result();
$rental_requests = [];
while ($row = $requests_result->fetch_assoc()) {
  $rental_requests[] = $row;
}

// Get maintenance requests
$stmt = $conn->prepare("SELECT m.id, m.property_id, p.title as property_title, 
                      t.first_name, t.last_name, m.request_date, m.status, m.description, m.priority
                      FROM maintenance_requests m
                      JOIN properties p ON m.property_id = p.id
                      JOIN tenants t ON m.tenant_id = t.tenant_id
                      WHERE p.homeowner_id = ?
                      ORDER BY 
                        CASE 
                          WHEN m.priority = 'high' THEN 1
                          WHEN m.priority = 'medium' THEN 2
                          WHEN m.priority = 'low' THEN 3
                        END,
                        m.request_date DESC LIMIT 5");
$stmt->bind_param("i", $homeowner_id);
$stmt->execute();
$maintenance_result = $stmt->get_result();
$maintenance_requests = [];
while ($row = $maintenance_result->fetch_assoc()) {
  $maintenance_requests[] = $row;
}

// Handle property deletion if requested
if (isset($_POST['delete_property']) && isset($_POST['property_id'])) {
  $property_id = $_POST['property_id'];

  // First check if the property belongs to this homeowner
  $stmt = $conn->prepare("SELECT id FROM properties WHERE id = ? AND homeowner_id = ?");
  $stmt->bind_param("ii", $property_id, $homeowner_id);
  $stmt->execute();
  $check_result = $stmt->get_result();

  if ($check_result->num_rows > 0) {
    // Delete the property
    $stmt = $conn->prepare("DELETE FROM properties WHERE id = ?");
    $stmt->bind_param("i", $property_id);
    if ($stmt->execute()) {
      $delete_success = true;
    } else {
      $delete_error = "Failed to delete property. Please try again.";
    }
  } else {
    $delete_error = "You don't have permission to delete this property.";
  }

  // Refresh the properties list
  $stmt = $conn->prepare("SELECT id, title, price, status, date_uploaded, 
                          (SELECT COUNT(*) FROM rental_requests WHERE property_id = p.id AND status = 'pending') as pending_requests 
                          FROM properties p WHERE homeowner_id = ? ORDER BY date_uploaded DESC");
  $stmt->bind_param("i", $homeowner_id);
  $stmt->execute();
  $properties_result = $stmt->get_result();
  $properties = [];
  while ($row = $properties_result->fetch_assoc()) {
    $properties[] = $row;
  }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Homeowner Dashboard</title>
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

    .card-icon.purple {
      background-color: #6f42c1;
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

    .status-badge.pending {
      background-color: rgba(255, 193, 7, 0.1);
      color: var(--warning-color);
    }

    .status-badge.sold {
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

    .delete-form {
      display: inline;
    }

    .view-all {
      text-align: center;
      margin-top: 20px;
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
          <li class="active">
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
          <li>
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
            <?php
            $notification_count = count($rental_requests) + count($maintenance_requests);
            if ($notification_count > 0):
            ?>
              <span class="badge"><?= $notification_count ?></span>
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
          <h1>Dashboard</h1>
          <p>Welcome back, <?= htmlspecialchars($homeowner['first_name']) ?>!</p>
        </div>

        <?php if (isset($delete_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Property deleted successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($delete_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $delete_error ?>
          </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-cards">
          <div class="card">
            <div class="card-icon blue">
              <i class="fas fa-home"></i>
            </div>
            <div class="card-info">
              <h3><?= $stats['total_properties'] ?? 0 ?></h3>
              <p>Total Properties</p>
            </div>
          </div>

          <div class="card">
            <div class="card-icon green">
              <i class="fas fa-check-circle"></i>
            </div>
            <div class="card-info">
              <h3><?= $stats['active_properties'] ?? 0 ?></h3>
              <p>Active Listings</p>
            </div>
          </div>

          <div class="card">
            <div class="card-icon orange">
              <i class="fas fa-clock"></i>
            </div>
            <div class="card-info">
              <h3><?= $stats['pending_properties'] ?? 0 ?></h3>
              <p>Pending Approval</p>
            </div>
          </div>

          <div class="card">
            <div class="card-icon purple">
              <i class="fas fa-handshake"></i>
            </div>
            <div class="card-info">
              <h3><?= $stats['sold_properties'] ?? 0 ?></h3>
              <p>Rented Properties</p>
            </div>
          </div>
        </div>

        <!-- Recent Properties -->
        <div class="recent-section">
          <div class="section-header">
            <h2>My Properties</h2>
            <a href="upload_property.php" class="btn-primary">
              <i class="fas fa-plus"></i> Add New Property
            </a>
          </div>

          <?php if (empty($properties)): ?>
            <div class="empty-state">
              <i class="fas fa-home"></i>
              <p>You haven't listed any properties yet.</p>
              <a href="upload_property.php" class="btn-primary">Add Your First Property</a>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Title</th>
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
                      <td><?= htmlspecialchars($property['title']) ?></td>
                      <td><?= number_format($property['price'], 2) ?></td>
                      <td>
                        <span class="status-badge <?= strtolower($property['status']) ?>">
                          <?= ucfirst($property['status']) ?>
                        </span>
                      </td>
                      <td><?= date('M d, Y', strtotime($property['date_uploaded'])) ?></td>
                      <td>
                        <?php if ($property['pending_requests'] > 0): ?>
                          <span class="badge"><?= $property['pending_requests'] ?></span>
                        <?php else: ?>
                          <span>None</span>
                        <?php endif; ?>
                      </td>
                      <td class="actions">
                        <a href="property_details.php?id=<?= $property['id'] ?>" class="btn-icon" title="View">
                          <i class="fas fa-eye"></i>
                        </a>
                        <a href="edit_property.php?id=<?= $property['id'] ?>" class="btn-icon" title="Edit">
                          <i class="fas fa-edit"></i>
                        </a>
                        <form method="post" class="delete-form" onsubmit="return confirm('Are you sure you want to delete this property?');">
                          <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                          <button type="submit" name="delete_property" class="btn-icon delete" title="Delete">
                            <i class="fas fa-trash"></i>
                          </button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <?php if (count($properties) > 5): ?>
              <div class="view-all">
                <a href="manage_properties.php" class="btn-text">View All Properties</a>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <!-- Recent Rental Requests -->
        <div class="recent-section">
          <div class="section-header">
            <h2>Recent Rental Requests</h2>
            <a href="rental_requests.php" class="btn-text">View All</a>
          </div>

          <?php if (empty($rental_requests)): ?>
            <div class="empty-state">
              <i class="fas fa-envelope-open"></i>
              <p>You don't have any rental requests yet.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Property</th>
                    <th>Tenant</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rental_requests as $request): ?>
                    <tr>
                      <td><?= htmlspecialchars($request['property_title']) ?></td>
                      <td><?= htmlspecialchars($request['first_name'] . ' ' . $request['last_name']) ?></td>
                      <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                      <td>
                        <span class="status-badge <?= strtolower($request['status']) ?>">
                          <?= ucfirst($request['status']) ?>
                        </span>
                      </td>
                      <td class="actions">
                        <a href="view_request.php?id=<?= $request['id'] ?>" class="btn-primary btn-sm">
                          View Details
                        </a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <!-- Maintenance Requests -->
        <div class="recent-section">
          <div class="section-header">
            <h2>Maintenance Requests</h2>
            <a href="maintenance_requests.php" class="btn-text">View All</a>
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
                          <?= ucfirst($request['status']) ?>
                        </span>
                      </td>
                      <td class="actions">
                        <a href="view_maintenance.php?id=<?= $request['id'] ?>" class="btn-primary btn-sm">
                          View Details
                        </a>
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
  </script>
</body>

</html>
<?php
include '../Footer/dashboard_footer.php';
?>