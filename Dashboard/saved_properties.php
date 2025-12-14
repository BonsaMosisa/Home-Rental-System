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

// Get saved properties - FIXED QUERY by removing p.region
$stmt = $conn->prepare("SELECT s.id as saved_id, p.id as property_id, p.title, p.price, p.status, 
                        p.property_type, p.bedrooms, p.bathrooms, p.city, p.image1,
                        s.saved_at, h.first_name as homeowner_first_name, h.last_name as homeowner_last_name
                        FROM saved_properties s
                        JOIN properties p ON s.property_id = p.id
                        JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                        WHERE s.tenant_id = ?
                        ORDER BY s.saved_at DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$saved_result = $stmt->get_result();
$saved_properties = [];
while ($row = $saved_result->fetch_assoc()) {
  $saved_properties[] = $row;
}

// Handle saved property removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_saved'])) {
  $saved_id = $_POST['saved_id'];

  $delete_stmt = $conn->prepare("DELETE FROM saved_properties WHERE id = ? AND tenant_id = ?");
  $delete_stmt->bind_param("ii", $saved_id, $tenant_id);

  if ($delete_stmt->execute()) {
    $remove_success = true;

    // Refresh saved properties - FIXED QUERY by removing p.region
    $stmt = $conn->prepare("SELECT s.id as saved_id, p.id as property_id, p.title, p.price, p.status, 
                            p.property_type, p.bedrooms, p.bathrooms, p.city, p.image1,
                            s.saved_at, h.first_name as homeowner_first_name, h.last_name as homeowner_last_name
                            FROM saved_properties s
                            JOIN properties p ON s.property_id = p.id
                            JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                            WHERE s.tenant_id = ?
                            ORDER BY s.saved_at DESC");
    $stmt->bind_param("i", $tenant_id);
    $stmt->execute();
    $saved_result = $stmt->get_result();
    $saved_properties = [];
    while ($row = $saved_result->fetch_assoc()) {
      $saved_properties[] = $row;
    }
  } else {
    $remove_error = "Failed to remove property from saved list. Please try again.";
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Saved Properties - Tenant Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css?v=1.1">
  <style>
    /* Additional styles for saved properties page */
    .property-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
      gap: 20px;
      margin-top: 20px;
    }

    .property-card {
      background-color: #fff;
      border-radius: 8px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
      overflow: hidden;
      transition: transform 0.2s;
    }

    .property-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
    }

    .property-image {
      height: 200px;
      width: 100%;
      object-fit: cover;
    }

    .property-info {
      padding: 15px;
    }

    .property-title {
      font-size: 16px;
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
      flex-wrap: wrap;
      gap: 10px;
      margin-bottom: 10px;
    }

    .property-feature {
      display: flex;
      align-items: center;
      font-size: 13px;
      color: #666;
    }

    .property-feature i {
      margin-right: 5px;
      color: #4a6cf7;
    }

    .property-status {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 500;
      margin-bottom: 10px;
    }

    .property-status.available {
      background-color: #d1e7dd;
      color: #198754;
    }

    .property-status.pending {
      background-color: #fff3cd;
      color: #ffc107;
    }

    .property-status.rented {
      background-color: #f8d7da;
      color: #dc3545;
    }

    .property-actions {
      display: flex;
      justify-content: space-between;
      margin-top: 15px;
      padding-top: 15px;
      border-top: 1px solid #eee;
    }

    .saved-date {
      font-size: 12px;
      color: #6c757d;
      margin-top: 10px;
      text-align: right;
    }

    .homeowner {
      font-size: 13px;
      color: #6c757d;
      margin-bottom: 10px;
    }

    .homeowner i {
      margin-right: 5px;
      color: #4a6cf7;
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

      .property-grid {
        grid-template-columns: 1fr;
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
          <li>
            <a href="my_rentals.php">
              <i class="fas fa-key"></i>
              <span>My Rentals</span>
            </a>
          </li>
          <li class="active">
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
          <h1>Saved Properties</h1>
          <p>View and manage your saved properties</p>
        </div>

        <?php if (isset($remove_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Property removed from saved list successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($remove_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $remove_error ?>
          </div>
        <?php endif; ?>

        <!-- Saved Properties -->
        <div class="recent-section">
          <div class="section-header">
            <h2>All Saved Properties</h2>
            <a href="browse_properties.php" class="btn-text">Browse More Properties</a>
          </div>

          <?php if (empty($saved_properties)): ?>
            <div class="empty-state">
              <i class="fas fa-heart"></i>
              <p>You haven't saved any properties yet.</p>
              <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
            </div>
          <?php else: ?>
            <div class="property-grid">
              <?php foreach ($saved_properties as $property): ?>
                <div class="property-card">
                  <?php if (!empty($property['image1'])): ?>
                    <img src="data:image/jpeg;base64,<?= base64_encode($property['image1']) ?>" alt="<?= htmlspecialchars($property['title']) ?>" class="property-image">
                  <?php else: ?>
                    <img src="Images/property-placeholder.jpg" alt="<?= htmlspecialchars($property['title']) ?>" class="property-image">
                  <?php endif; ?>

                  <div class="property-info">
                    <h3 class="property-title"><?= htmlspecialchars($property['title']) ?></h3>
                    <p class="property-location">
                      <i class="fas fa-map-marker-alt"></i>
                      <?= htmlspecialchars($property['city']) ?>
                    </p>
                    <p class="property-price">ETB <?= number_format($property['price'], 2) ?> / month</p>

                    <div class="property-features">
                      <span class="property-feature">
                        <i class="fas fa-bed"></i> <?= $property['bedrooms'] ?> Beds
                      </span>
                      <span class="property-feature">
                        <i class="fas fa-bath"></i> <?= $property['bathrooms'] ?> Baths
                      </span>
                      <span class="property-feature">
                        <i class="fas fa-home"></i> <?= ucfirst(str_replace('_', ' ', $property['property_type'])) ?>
                      </span>
                    </div>

                    <span class="property-status <?= strtolower($property['status']) ?>">
                      <?= ucfirst($property['status']) ?>
                    </span>

                    <p class="homeowner">
                      <i class="fas fa-user"></i>
                      <?= htmlspecialchars($property['homeowner_first_name'] . ' ' . $property['homeowner_last_name']) ?>
                    </p>

                    <div class="property-actions">
                      <a href="property_details.php?id=<?= $property['property_id'] ?>" class="btn-secondary btn-sm">
                        <i class="fas fa-eye"></i> View Details
                      </a>
                      <form method="post" class="delete-form" onsubmit="return confirm('Are you sure you want to remove this property from your saved list?');">
                        <input type="hidden" name="saved_id" value="<?= $property['saved_id'] ?>">
                        <button type="submit" name="remove_saved" class="btn-icon delete" title="Remove from Saved">
                          <i class="fas fa-trash"></i>
                        </button>
                      </form>
                    </div>

                    <p class="saved-date">
                      Saved on <?= date('M d, Y', strtotime($property['saved_at'])) ?>
                    </p>
                  </div>
                </div>
              <?php endforeach; ?>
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