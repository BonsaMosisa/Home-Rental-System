<?php
session_start();

// Check if user is logged in and is a tenant
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'tenant') {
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

// Get tenant information
$tenant_id = $_SESSION['tenant_id'];
$stmt = $conn->prepare("SELECT first_name, last_name, email, phone, photo FROM tenants WHERE tenant_id = ?");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$result = $stmt->get_result();
$tenant = $result->fetch_assoc();

// Get all rental requests - FIXED QUERY by removing p.region
$stmt = $conn->prepare("SELECT r.id, r.property_id, p.title, p.price, p.bedrooms, p.bathrooms, 
                        p.property_type, p.city, p.image1,
                        r.request_date, r.status, r.message, r.response_message,
                        h.first_name as homeowner_first_name, h.last_name as homeowner_last_name,
                        h.phone as homeowner_phone, h.email as homeowner_email
                        FROM rental_requests r
                        JOIN properties p ON r.property_id = p.id
                        JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                        WHERE r.tenant_id = ?
                        ORDER BY 
                          CASE 
                            WHEN r.status = 'approved' THEN 1
                            WHEN r.status = 'pending' THEN 2
                            WHEN r.status = 'rejected' THEN 3
                            ELSE 4
                          END,
                          r.request_date DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$requests_result = $stmt->get_result();
$rental_requests = [];
while ($row = $requests_result->fetch_assoc()) {
  $rental_requests[] = $row;
}

// Separate requests by status
$active_rentals = array_filter($rental_requests, function ($request) {
  return $request['status'] === 'approved';
});

$pending_requests = array_filter($rental_requests, function ($request) {
  return $request['status'] === 'pending';
});

$rejected_requests = array_filter($rental_requests, function ($request) {
  return $request['status'] === 'rejected';
});

// Handle request cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_request'])) {
  $request_id = $_POST['request_id'];

  // Verify the request belongs to this tenant and is in pending status
  $check_stmt = $conn->prepare("SELECT id FROM rental_requests 
                               WHERE id = ? AND tenant_id = ? AND status = 'pending'");
  $check_stmt->bind_param("ii", $request_id, $tenant_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows > 0) {
    // Delete the request
    $delete_stmt = $conn->prepare("DELETE FROM rental_requests WHERE id = ?");
    $delete_stmt->bind_param("i", $request_id);

    if ($delete_stmt->execute()) {
      $cancel_success = true;

      // Refresh rental requests - FIXED QUERY by removing p.region
      $stmt = $conn->prepare("SELECT r.id, r.property_id, p.title, p.price, p.bedrooms, p.bathrooms, 
                              p.property_type, p.city, p.image1,
                              r.request_date, r.status, r.message, r.response_message,
                              h.first_name as homeowner_first_name, h.last_name as homeowner_last_name,
                              h.phone as homeowner_phone, h.email as homeowner_email
                              FROM rental_requests r
                              JOIN properties p ON r.property_id = p.id
                              JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                              WHERE r.tenant_id = ?
                              ORDER BY 
                                CASE 
                                  WHEN r.status = 'approved' THEN 1
                                  WHEN r.status = 'pending' THEN 2
                                  WHEN r.status = 'rejected' THEN 3
                                  ELSE 4
                                END,
                                r.request_date DESC");
      $stmt->bind_param("i", $tenant_id);
      $stmt->execute();
      $requests_result = $stmt->get_result();
      $rental_requests = [];
      while ($row = $requests_result->fetch_assoc()) {
        $rental_requests[] = $row;
      }

      // Recalculate filtered arrays
      $active_rentals = array_filter($rental_requests, function ($request) {
        return $request['status'] === 'approved';
      });

      $pending_requests = array_filter($rental_requests, function ($request) {
        return $request['status'] === 'pending';
      });

      $rejected_requests = array_filter($rental_requests, function ($request) {
        return $request['status'] === 'rejected';
      });
    } else {
      $cancel_error = "Failed to cancel rental request. Please try again.";
    }
  } else {
    $cancel_error = "You can only cancel pending rental requests.";
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Rentals - Tenant Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css?v=1.1">
  <style>
    /* Additional styles for my rentals page */
    .property-card {
      background-color: #fff;
      border-radius: 8px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
      overflow: hidden;
      transition: transform 0.2s;
      margin-bottom: 20px;
    }

    .property-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
    }

    .property-header {
      display: flex;
      position: relative;
    }

    .property-image {
      width: 200px;
      height: 150px;
      object-fit: cover;
    }

    .property-details {
      padding: 15px;
      flex: 1;
    }

    .property-title {
      font-size: 18px;
      font-weight: 600;
      margin-bottom: 5px;
      color: #333;
    }

    .property-location {
      font-size: 14px;
      color: #666;
      margin-bottom: 10px;
    }

    .property-price {
      font-size: 18px;
      font-weight: 700;
      color: #4a6cf7;
      margin-bottom: 10px;
    }

    .property-features {
      display: flex;
      gap: 15px;
      margin-bottom: 10px;
    }

    .property-feature {
      display: flex;
      align-items: center;
      font-size: 14px;
      color: #666;
    }

    .property-feature i {
      margin-right: 5px;
      color: #4a6cf7;
    }

    .property-status {
      position: absolute;
      top: 10px;
      right: 10px;
      display: inline-block;
      padding: 5px 10px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 500;
    }

    .property-status.approved {
      background-color: #d1e7dd;
      color: #198754;
    }

    .property-status.pending {
      background-color: #fff3cd;
      color: #ffc107;
    }

    .property-status.rejected {
      background-color: #f8d7da;
      color: #dc3545;
    }

    .property-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      padding: 10px 15px;
      border-top: 1px solid #eee;
    }

    .homeowner-info {
      background-color: #f8f9fa;
      padding: 15px;
      border-radius: 5px;
      margin-top: 10px;
    }

    .homeowner-info h4 {
      font-size: 16px;
      margin-bottom: 10px;
      color: #333;
    }

    .homeowner-info p {
      margin-bottom: 5px;
      font-size: 14px;
      color: #666;
    }

    .homeowner-info i {
      width: 20px;
      color: #4a6cf7;
    }

    .request-message {
      background-color: #f0f2f5;
      padding: 15px;
      border-radius: 5px;
      margin-top: 15px;
      font-style: italic;
      color: #666;
    }

    .response-message {
      background-color: #e8f4fd;
      padding: 15px;
      border-radius: 5px;
      margin-top: 10px;
      border-left: 3px solid #4a6cf7;
    }

    .tabs {
      display: flex;
      border-bottom: 1px solid #e9ecef;
      margin-bottom: 20px;
    }

    .tab {
      padding: 10px 20px;
      cursor: pointer;
      border-bottom: 2px solid transparent;
      font-weight: 500;
      color: #6c757d;
    }

    .tab.active {
      border-bottom-color: #4a6cf7;
      color: #4a6cf7;
    }

    .tab-content {
      display: none;
    }

    .tab-content.active {
      display: block;
    }

    .empty-state {
      text-align: center;
      padding: 40px 20px;
      background-color: #f8f9fa;
      border-radius: 8px;
      margin-top: 20px;
    }

    .empty-state i {
      font-size: 3rem;
      color: #6c757d;
      margin-bottom: 15px;
    }

    .empty-state p {
      font-size: 1.1rem;
      color: #6c757d;
      margin-bottom: 20px;
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.7);
    }

    .modal-content {
      background-color: #fff;
      margin: 10% auto;
      padding: 20px;
      border-radius: 8px;
      max-width: 500px;
      position: relative;
    }

    .close-modal {
      position: absolute;
      right: 20px;
      top: 15px;
      font-size: 24px;
      cursor: pointer;
    }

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
      width: 15px;
      height: 15px;
      font-size: 0.7rem;
      display: flex;
      align-items: center;
      justify-content: center;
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
      background-color: #3a5bd9;
    }

    .btn-secondary {
      background-color: var(--secondary-color);
      color: var(--white-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      transition: background-color 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-secondary:hover {
      background-color: #5a6268;
    }

    .btn-sm {
      padding: 5px 10px;
      font-size: 0.875rem;
    }

    .btn-icon {
      background-color: transparent;
      color: var(--secondary-color);
      width: 30px;
      height: 30px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
    }

    .btn-icon:hover {
      background-color: rgba(108, 117, 125, 0.1);
    }

    .btn-icon.delete {
      color: var(--danger-color);
    }

    .btn-icon.delete:hover {
      background-color: rgba(220, 53, 69, 0.1);
    }

    .btn-text {
      color: var(--primary-color);
      font-weight: 500;
      transition: color 0.3s ease;
    }

    .btn-text:hover {
      color: #3a5bd9;
    }

    /* Section Styles */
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
      font-size: 1.2rem;
      color: var(--dark-color);
    }

    /* Responsive */
    @media (max-width: 768px) {
      .hamburger {
        display: block;
      }

      .sidebar {
        transform: translateX(-100%);
      }

      .sidebar.active {
        transform: translateX(0);
      }

      .main-content {
        margin-left: 0;
      }

      .dashboard-container.sidebar-collapsed .sidebar {
        transform: translateX(0);
        width: 100%;
      }

      .property-header {
        flex-direction: column;
      }

      .property-image {
        width: 100%;
        height: 200px;
      }
    }

    /* Sidebar Collapsed State */
    .dashboard-container.sidebar-collapsed .sidebar {
      width: var(--sidebar-collapsed-width);
    }

    .dashboard-container.sidebar-collapsed .logo span,
    .dashboard-container.sidebar-collapsed .sidebar-menu ul li a span {
      display: none;
    }

    .dashboard-container.sidebar-collapsed .main-content {
      margin-left: var(--sidebar-collapsed-width);
    }

    .dashboard-container.sidebar-collapsed .sidebar-menu ul li a {
      padding: 15px 0;
      justify-content: center;
    }

    .dashboard-container.sidebar-collapsed .sidebar-menu ul li a i {
      margin-right: 0;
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
            <a href="tenant_dashboard.php">
              <i class="fas fa-tachometer-alt"></i>
              <span>Dashboard</span>
            </a>
          </li>
          <li>
            <a href="../index.php">
              <i class="fas fa-search"></i>
              <span>Browse Properties</span>
            </a>
          </li>
          <li class="active">
            <a href="my_rentals.php">
              <i class="fas fa-key"></i>
              <span>My Rentals</span>
            </a>
          </li>
          <li>
            <a href="saved_properties.php">
              <i class="fas fa-heart"></i>
              <span>Saved Properties</span>
            </a>
          </li>
          <li>
            <a href="maintenance.php">
              <i class="fas fa-tools"></i>
              <span>Maintenance</span>
            </a>
          </li>
          <li>
            <a href="tenant_payment.php">
              <i class="fas fa-credit-card"></i>
              <span>Payment</span>
            </a>
          </li>
          <li>
            <a href="tenant_profile.php">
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
            <?php if (!empty($tenant['photo'])): ?>
              <img src="data:image/jpeg;base64,<?= base64_encode($tenant['photo']) ?>" alt="User">
            <?php else: ?>
              <img src="Images/default-user.png" alt="User">
            <?php endif; ?>
            <span><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>My Rentals</h1>
          <p>View and manage your rental requests and active rentals</p>
        </div>

        <?php if (isset($cancel_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Rental request cancelled successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($cancel_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $cancel_error ?>
          </div>
        <?php endif; ?>

        <!-- Tabs -->
        <div class="recent-section">
          <div class="tabs">
            <div class="tab active" data-tab="active">Active Rentals (<?= count($active_rentals) ?>)</div>
            <div class="tab" data-tab="pending">Pending Requests (<?= count($pending_requests) ?>)</div>
            <div class="tab" data-tab="rejected">Rejected Requests (<?= count($rejected_requests) ?>)</div>
          </div>

          <!-- Active Rentals Tab -->
          <div class="tab-content active" id="active-tab">
            <?php if (empty($active_rentals)): ?>
              <div class="empty-state">
                <i class="fas fa-home"></i>
                <p>You don't have any active rentals yet.</p>
                <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
              </div>
            <?php else: ?>
              <?php foreach ($active_rentals as $rental): ?>
                <div class="property-card">
                  <div class="property-header">
                    <?php if (!empty($rental['image1'])): ?>
                      <img src="data:image/jpeg;base64,<?= base64_encode($rental['image1']) ?>" alt="<?= htmlspecialchars($rental['title']) ?>" class="property-image">
                    <?php else: ?>
                      <img src="Images/property-placeholder.jpg" alt="<?= htmlspecialchars($rental['title']) ?>" class="property-image">
                    <?php endif; ?>
                    <div class="property-details">
                      <h3 class="property-title"><?= htmlspecialchars($rental['title']) ?></h3>
                      <p class="property-location">
                        <i class="fas fa-map-marker-alt"></i>
                        <?= htmlspecialchars($rental['city']) ?>
                      </p>
                      <p class="property-price">ETB <?= number_format($rental['price'], 2) ?> / month</p>
                      <div class="property-features">
                        <span class="property-feature">
                          <i class="fas fa-bed"></i> <?= $rental['bedrooms'] ?> Bedrooms
                        </span>
                        <span class="property-feature">
                          <i class="fas fa-bath"></i> <?= $rental['bathrooms'] ?> Bathrooms
                        </span>
                        <span class="property-feature">
                          <i class="fas fa-home"></i> <?= ucfirst(str_replace('_', ' ', $rental['property_type'])) ?>
                        </span>
                      </div>
                      <span class="property-status approved">Approved</span>
                    </div>
                  </div>

                  <div class="homeowner-info">
                    <h4>Homeowner Contact Information</h4>
                    <p><i class="fas fa-user"></i> <?= htmlspecialchars($rental['homeowner_first_name'] . ' ' . $rental['homeowner_last_name']) ?></p>
                    <p><i class="fas fa-phone"></i> <?= htmlspecialchars($rental['homeowner_phone']) ?></p>
                    <p><i class="fas fa-envelope"></i> <?= htmlspecialchars($rental['homeowner_email']) ?></p>
                  </div>

                  <div class="property-actions">
                    <a href="property_details.php?id=<?= $rental['property_id'] ?>" class="btn-secondary btn-sm">
                      <i class="fas fa-eye"></i> View Property
                    </a>
                    <button class="btn-primary btn-sm" onclick="openMaintenanceModal(<?= $rental['property_id'] ?>, '<?= htmlspecialchars(addslashes($rental['title'])) ?>')">
                      <i class="fas fa-tools"></i> Report Issue
                    </button>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Pending Requests Tab -->
          <div class="tab-content" id="pending-tab">
            <?php if (empty($pending_requests)): ?>
              <div class="empty-state">
                <i class="fas fa-clock"></i>
                <p>You don't have any pending rental requests.</p>
                <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
              </div>
            <?php else: ?>
              <?php foreach ($pending_requests as $request): ?>
                <div class="property-card">
                  <div class="property-header">
                    <?php if (!empty($request['image1'])): ?>
                      <img src="data:image/jpeg;base64,<?= base64_encode($request['image1']) ?>" alt="<?= htmlspecialchars($request['title']) ?>" class="property-image">
                    <?php else: ?>
                      <img src="Images/property-placeholder.jpg" alt="<?= htmlspecialchars($request['title']) ?>" class="property-image">
                    <?php endif; ?>
                    <div class="property-details">
                      <h3 class="property-title"><?= htmlspecialchars($request['title']) ?></h3>
                      <p class="property-location">
                        <i class="fas fa-map-marker-alt"></i>
                        <?= htmlspecialchars($request['city']) ?>
                      </p>
                      <p class="property-price">ETB <?= number_format($request['price'], 2) ?> / month</p>
                      <div class="property-features">
                        <span class="property-feature">
                          <i class="fas fa-bed"></i> <?= $request['bedrooms'] ?> Bedrooms
                        </span>
                        <span class="property-feature">
                          <i class="fas fa-bath"></i> <?= $request['bathrooms'] ?> Bathrooms
                        </span>
                        <span class="property-feature">
                          <i class="fas fa-home"></i> <?= ucfirst(str_replace('_', ' ', $request['property_type'])) ?>
                        </span>
                      </div>
                      <span class="property-status pending">Pending</span>
                    </div>
                  </div>

                  <?php if (!empty($request['message'])): ?>
                    <div class="request-message">
                      <p><strong>Your message:</strong> <?= htmlspecialchars($request['message']) ?></p>
                    </div>
                  <?php endif; ?>

                  <div class="property-actions">
                    <a href="property_details.php?id=<?= $request['property_id'] ?>" class="btn-secondary btn-sm">
                      <i class="fas fa-eye"></i> View Property
                    </a>
                    <form method="post" style="display: inline;" onsubmit="return confirm('Are you sure you want to cancel this rental request?');">
                      <input type="hidden" name="request_id" value="<?= $request['id'] ?>">
                      <button type="submit" name="cancel_request" class="btn-primary btn-sm" style="background-color: #dc3545;">
                        <i class="fas fa-times"></i> Cancel Request
                      </button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Rejected Requests Tab -->
          <div class="tab-content" id="rejected-tab">
            <?php if (empty($rejected_requests)): ?>
              <div class="empty-state">
                <i class="fas fa-times-circle"></i>
                <p>You don't have any rejected rental requests.</p>
              </div>
            <?php else: ?>
              <?php foreach ($rejected_requests as $request): ?>
                <div class="property-card">
                  <div class="property-header">
                    <?php if (!empty($request['image1'])): ?>
                      <img src="data:image/jpeg;base64,<?= base64_encode($request['image1']) ?>" alt="<?= htmlspecialchars($request['title']) ?>" class="property-image">
                    <?php else: ?>
                      <img src="Images/property-placeholder.jpg" alt="<?= htmlspecialchars($request['title']) ?>" class="property-image">
                    <?php endif; ?>
                    <div class="property-details">
                      <h3 class="property-title"><?= htmlspecialchars($request['title']) ?></h3>
                      <p class="property-location">
                        <i class="fas fa-map-marker-alt"></i>
                        <?= htmlspecialchars($request['city']) ?>
                      </p>
                      <p class="property-price">ETB <?= number_format($request['price'], 2) ?> / month</p>
                      <div class="property-features">
                        <span class="property-feature">
                          <i class="fas fa-bed"></i> <?= $request['bedrooms'] ?> Bedrooms
                        </span>
                        <span class="property-feature">
                          <i class="fas fa-bath"></i> <?= $request['bathrooms'] ?> Bathrooms
                        </span>
                        <span class="property-feature">
                          <i class="fas fa-home"></i> <?= ucfirst(str_replace('_', ' ', $request['property_type'])) ?>
                        </span>
                      </div>
                      <span class="property-status rejected">Rejected</span>
                    </div>
                  </div>

                  <?php if (!empty($request['message'])): ?>
                    <div class="request-message">
                      <p><strong>Your message:</strong> <?= htmlspecialchars($request['message']) ?></p>
                    </div>
                  <?php endif; ?>

                  <?php if (!empty($request['response_message'])): ?>
                    <div class="response-message">
                      <p><strong>Homeowner response:</strong> <?= htmlspecialchars($request['response_message']) ?></p>
                    </div>
                  <?php endif; ?>

                  <div class="property-actions">
                    <a href="property_details.php?id=<?= $request['property_id'] ?>" class="btn-secondary btn-sm">
                      <i class="fas fa-eye"></i> View Property
                    </a>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Maintenance Request Modal -->
  <div id="maintenance-modal" class="modal">
    <div class="modal-content">
      <span class="close-modal" id="close-modal">&times;</span>
      <div class="modal-header">
        <h3>Report Maintenance Issue</h3>
        <p id="modal-property-title"></p>
      </div>

      <form method="post" action="maintenance.php">
        <input type="hidden" id="property-id" name="property_id">

        <div class="form-group">
          <label for="description">Describe the Issue</label>
          <textarea id="description" name="description" required placeholder="Please describe the maintenance issue in detail..." style="width: 100%; min-height: 120px; padding: 10px; border-radius: 5px; border: 1px solid #ddd;"></textarea>
        </div>

        <div class="form-group">
          <label for="priority">Priority</label>
          <select id="priority" name="priority" required style="width: 100%; padding: 10px; border-radius: 5px; border: 1px solid #ddd;">
            <option value="">Select Priority</option>
            <option value="low">Low - Not Urgent</option>
            <option value="medium">Medium - Needs Attention</option>
            <option value="high">High - Urgent Issue</option>
          </select>
        </div>

        <button type="submit" name="submit_maintenance" class="btn-primary" style="width: 100%; margin-top: 15px;">Submit Maintenance Request</button>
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

    // Tab switching
    document.querySelectorAll('.tab').forEach(tab => {
      tab.addEventListener('click', function() {
        // Remove active class from all tabs
        document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));

        // Add active class to clicked tab
        this.classList.add('active');
        document.getElementById(this.dataset.tab + '-tab').classList.add('active');
      });
    });

    // Maintenance modal functionality
    const maintenanceModal = document.getElementById('maintenance-modal');
    const closeMaintenanceModal = document.getElementById('close-modal');

    function openMaintenanceModal(propertyId, propertyTitle) {
      document.getElementById('property-id').value = propertyId;
      document.getElementById('modal-property-title').textContent = 'Property: ' + propertyTitle;
      maintenanceModal.style.display = 'block';
    }

    closeMaintenanceModal.addEventListener('click', function() {
      maintenanceModal.style.display = 'none';
    });

    window.addEventListener('click', function(event) {
      if (event.target === maintenanceModal) {
        maintenanceModal.style.display = 'none';
      }
    });
  </script>
</body>

</html>