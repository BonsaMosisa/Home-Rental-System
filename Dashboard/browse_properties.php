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

// Get property types for filter
$property_types_query = "SELECT DISTINCT property_type FROM properties";
$property_types_result = $conn->query($property_types_query);
$property_types = [];
while ($row = $property_types_result->fetch_assoc()) {
  $property_types[] = $row['property_type'];
}

// Get cities for filter
$cities_query = "SELECT DISTINCT city FROM properties";
$cities_result = $conn->query($cities_query);
$cities = [];
while ($row = $cities_result->fetch_assoc()) {
  $cities[] = $row['city'];
}

// Set up pagination
$properties_per_page = 9;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $properties_per_page;

// Build the query based on filters
$where_clauses = ["p.status = 'available'"];
$params = [];
$types = "";

// Apply filters if set
if (isset($_GET['search']) && !empty($_GET['search'])) {
  $search = "%" . $_GET['search'] . "%";
  $where_clauses[] = "(p.title LIKE ? OR p.description LIKE ? OR p.city LIKE ?)";
  $params[] = $search;
  $params[] = $search;
  $params[] = $search;
  $types .= "sss";
}

if (isset($_GET['min_price']) && !empty($_GET['min_price'])) {
  $where_clauses[] = "p.price >= ?";
  $params[] = $_GET['min_price'];
  $types .= "d";
}

if (isset($_GET['max_price']) && !empty($_GET['max_price'])) {
  $where_clauses[] = "p.price <= ?";
  $params[] = $_GET['max_price'];
  $types .= "d";
}

if (isset($_GET['bedrooms']) && !empty($_GET['bedrooms'])) {
  $where_clauses[] = "p.bedrooms >= ?";
  $params[] = $_GET['bedrooms'];
  $types .= "i";
}

if (isset($_GET['bathrooms']) && !empty($_GET['bathrooms'])) {
  $where_clauses[] = "p.bathrooms >= ?";
  $params[] = $_GET['bathrooms'];
  $types .= "i";
}

if (isset($_GET['property_type']) && !empty($_GET['property_type'])) {
  $where_clauses[] = "p.property_type = ?";
  $params[] = $_GET['property_type'];
  $types .= "s";
}

if (isset($_GET['city']) && !empty($_GET['city'])) {
  $where_clauses[] = "p.city = ?";
  $params[] = $_GET['city'];
  $types .= "s";
}

// Combine where clauses
$where_sql = implode(" AND ", $where_clauses);

// Count total properties for pagination
$count_sql = "SELECT COUNT(*) as total FROM properties p WHERE $where_sql";
$count_stmt = $conn->prepare($count_sql);

if (!empty($params)) {
  $count_stmt->bind_param($types, ...$params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_properties = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_properties / $properties_per_page);

// Get properties with pagination
$sql = "SELECT p.*, 
        h.first_name as homeowner_first_name, h.last_name as homeowner_last_name,
        (SELECT COUNT(*) FROM saved_properties sp WHERE sp.property_id = p.id AND sp.tenant_id = ?) as is_saved
        FROM properties p
        JOIN homeowners h ON p.homeowner_id = h.homeowner_id
        WHERE $where_sql
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);

// Add tenant_id, limit and offset to params
$params = array_merge([$tenant_id], $params, [$properties_per_page, $offset]);
$types = "i" . $types . "ii";

$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$properties = [];
while ($row = $result->fetch_assoc()) {
  $properties[] = $row;
}

// Handle save/unsave property
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['save_property'])) {
    $property_id = $_POST['property_id'];
    
    // Check if already saved
    $check_stmt = $conn->prepare("SELECT id FROM saved_properties WHERE property_id = ? AND tenant_id = ?");
    $check_stmt->bind_param("ii", $property_id, $tenant_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
      // Save property
      $save_stmt = $conn->prepare("INSERT INTO saved_properties (property_id, tenant_id, saved_at) VALUES (?, ?, NOW())");
      $save_stmt->bind_param("ii", $property_id, $tenant_id);
      
      if ($save_stmt->execute()) {
        $save_success = "Property saved successfully.";
      } else {
        $save_error = "Failed to save property. Please try again.";
      }
    } else {
      $save_error = "Property is already saved.";
    }
  } elseif (isset($_POST['unsave_property'])) {
    $property_id = $_POST['property_id'];
    
    // Remove from saved
    $unsave_stmt = $conn->prepare("DELETE FROM saved_properties WHERE property_id = ? AND tenant_id = ?");
    $unsave_stmt->bind_param("ii", $property_id, $tenant_id);
    
    if ($unsave_stmt->execute()) {
      $unsave_success = "Property removed from saved list.";
    } else {
      $unsave_error = "Failed to remove property from saved list. Please try again.";
    }
  }
  
  // Refresh the page to update the saved status
  header("Location: " . $_SERVER['REQUEST_URI']);
  exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Browse Properties - Tenant Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="css/dashboard.css?v=1.1">
  <style>
    /* Additional styles for browse properties page */
    .filters-section {
      background-color: #fff;
      border-radius: 10px;
      padding: 20px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
      margin-bottom: 20px;
    }

    .filters-form {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 15px;
    }

    .filter-group {
      margin-bottom: 15px;
    }

    .filter-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
      font-size: 14px;
      color: #333;
    }

    .filter-group select,
    .filter-group input {
      width: 100%;
      padding: 8px 10px;
      border-radius: 5px;
      border: 1px solid #ddd;
      font-size: 14px;
    }

    .filter-actions {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-top: 15px;
      grid-column: 1 / -1;
    }

    .search-box {
      display: flex;
      grid-column: 1 / -1;
    }

    .search-box input {
      flex: 1;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 5px 0 0 5px;
      font-size: 14px;
    }

    .search-box button {
      padding: 10px 15px;
      background-color: var(--primary-color);
      color: white;
      border: none;
      border-radius: 0 5px 5px 0;
      cursor: pointer;
    }

    .property-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
      gap: 20px;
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
      position: relative;
    }

    .property-save {
      position: absolute;
      top: 10px;
      right: 10px;
      background-color: rgba(255, 255, 255, 0.8);
      width: 35px;
      height: 35px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      border: none;
      font-size: 16px;
    }

    .property-save i {
      color: #dc3545;
    }

    .property-save i.far {
      color: #6c757d;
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

    .property-actions {
      display: flex;
      justify-content: space-between;
      margin-top: 15px;
      padding-top: 15px;
      border-top: 1px solid #eee;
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

    .pagination {
      display: flex;
      justify-content: center;
      margin-top: 30px;
    }

    .pagination-item {
      margin: 0 5px;
    }

    .pagination-link {
      display: flex;
      align-items: center;
      justify-content: center;
      width: 35px;
      height: 35px;
      border-radius: 5px;
      background-color: #fff;
      color: #333;
      text-decoration: none;
      transition: all 0.3s ease;
    }

    .pagination-link:hover {
      background-color: #f0f0f0;
    }

    .pagination-link.active {
      background-color: var(--primary-color);
      color: #fff;
    }

    .pagination-link.disabled {
      color: #ccc;
      pointer-events: none;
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

      .filters-form {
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
          <li class="active">
            <a href="browse_properties.php">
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
          <h1>Browse Properties</h1>
          <p>Find your perfect rental property</p>
        </div>

        <?php if (isset($save_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= $save_success ?>
          </div>
        <?php endif; ?>

        <?php if (isset($save_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $save_error ?>
          </div>
        <?php endif; ?>

        <?php if (isset($unsave_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> <?= $unsave_success ?>
          </div>
        <?php endif; ?>

        <?php if (isset($unsave_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $unsave_error ?>
          </div>
        <?php endif; ?>

        <!-- Filters Section -->
        <div class="filters-section">
          <form action="" method="get" class="filters-form">
            <div class="search-box">
              <input type="text" name="search" placeholder="Search by title, description, or location..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
              <button type="submit"><i class="fas fa-search"></i></button>
            </div>

            <div class="filter-group">
              <label for="min_price">Min Price (ETB)</label>
              <input type="number" id="min_price" name="min_price" placeholder="Min Price" value="<?= htmlspecialchars($_GET['min_price'] ?? '') ?>">
            </div>

            <div class="filter-group">
              <label for="max_price">Max Price (ETB)</label>
              <input type="number" id="max_price" name="max_price" placeholder="Max Price" value="<?= htmlspecialchars($_GET['max_price'] ?? '') ?>">
            </div>

            <div class="filter-group">
              <label for="bedrooms">Bedrooms</label>
              <select id="bedrooms" name="bedrooms">
                <option value="">Any</option>
                <option value="1" <?= (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '1') ? 'selected' : '' ?>>1+</option>
                <option value="2" <?= (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '2') ? 'selected' : '' ?>>2+</option>
                <option value="3" <?= (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '3') ? 'selected' : '' ?>>3+</option>
                <option value="4" <?= (isset($_GET['bedrooms']) && $_GET['bedrooms'] == '4') ? 'selected' : '' ?>>4+</option>
              </select>
            </div>

            <div class="filter-group">
              <label for="bathrooms">Bathrooms</label>
              <select id="bathrooms" name="bathrooms">
                <option value="">Any</option>
                <option value="1" <?= (isset($_GET['bathrooms']) && $_GET['bathrooms'] == '1') ? 'selected' : '' ?>>1+</option>
                <option value="2" <?= (isset($_GET['bathrooms']) && $_GET['bathrooms'] == '2') ? 'selected' : '' ?>>2+</option>
                <option value="3" <?= (isset($_GET['bathrooms']) && $_GET['bathrooms'] == '3') ? 'selected' : '' ?>>3+</option>
              </select>
            </div>

            <div class="filter-group">
              <label for="property_type">Property Type</label>
              <select id="property_type" name="property_type">
                <option value="">Any</option>
                <?php foreach ($property_types as $type): ?>
                  <option value="<?= htmlspecialchars($type) ?>" <?= (isset($_GET['property_type']) && $_GET['property_type'] == $type) ? 'selected' : '' ?>>
                    <?= htmlspecialchars(ucfirst($type)) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="filter-group">
              <label for="city">City</label>
              <select id="city" name="city">
                <option value="">Any</option>
                <?php foreach ($cities as $city): ?>
                  <option value="<?= htmlspecialchars($city) ?>" <?= (isset($_GET['city']) && $_GET['city'] == $city) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($city) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="filter-actions">
              <button type="submit" class="btn-primary">
                <i class="fas fa-filter"></i> Apply Filters
              </button>
              <a href="browse_properties.php" class="btn-secondary">
                <i class="fas fa-redo"></i> Reset
              </a>
            </div>
          </form>
        </div>

        <!-- Properties Grid -->
        <div class="property-grid">
          <?php if (count($properties) > 0): ?>
            <?php foreach ($properties as $property): 
              // Format price
              $formattedPrice = number_format($property['price'], 2);
              
              // Get location
              $locationParts = array_filter([
                $property['kebele'] ?? null,
                $property['subcity'] ?? null,
                $property['city'] ?? null
              ]);
              $location = implode(', ', $locationParts);
              
              // Get image
              $imageSrc = 'Images/default_property.jpg';
              if (!empty($property['image1'])) {
                $imageSrc = 'data:image/jpeg;base64,' . base64_encode($property['image1']);
              }
            ?>
              <div class="property-card">
                <div class="property-image" style="background-image: url('<?= $imageSrc ?>'); background-size: cover; background-position: center;">
                  <form method="post" action="">
                    <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                    <?php if ($property['is_saved']): ?>
                      <button type="submit" name="unsave_property" class="property-save">
                        <i class="fas fa-heart"></i>
                      </button>
                    <?php else: ?>
                      <button type="submit" name="save_property" class="property-save">
                        <i class="far fa-heart"></i>
                      </button>
                    <?php endif; ?>
                  </form>
                </div>
                
                <div class="property-info">
                  <h3 class="property-title"><?= htmlspecialchars($property['title']) ?></h3>
                  
                  <div class="property-location">
                    <i class="fas fa-map-marker-alt"></i>
                    <span><?= htmlspecialchars($location) ?></span>
                  </div>
                  
                  <div class="property-price">
                    ETB <?= $formattedPrice ?>/<?= $property['price_type'] ?>
                  </div>
                  
                  <div class="property-features">
                    <?php if (!empty($property['bedrooms'])): ?>
                      <div class="property-feature">
                        <i class="fas fa-bed"></i>
                        <span><?= $property['bedrooms'] ?> Bed<?= $property['bedrooms'] > 1 ? 's' : '' ?></span>
                      </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($property['bathrooms'])): ?>
                      <div class="property-feature">
                        <i class="fas fa-bath"></i>
                        <span><?= $property['bathrooms'] ?> Bath<?= $property['bathrooms'] > 1 ? 's' : '' ?></span>
                      </div>
                    <?php endif; ?>
                    
                    <div class="property-feature">
                      <i class="fas fa-building"></i>
                      <span><?= ucfirst($property['property_type']) ?></span>
                    </div>
                  </div>
                  
                  <div class="homeowner">
                    <i class="fas fa-user"></i>
                    <span>Owner: <?= htmlspecialchars($property['homeowner_first_name'] . ' ' . $property['homeowner_last_name']) ?></span>
                  </div>
                  
                  <div class="property-actions">
                    <a href="property_details.php?id=<?= $property['id'] ?>" class="btn-primary btn-sm">
                      <i class="fas fa-info-circle"></i> View Details
                    </a>
                    <a href="apply_rental.php?id=<?= $property['id'] ?>" class="btn-secondary btn-sm">
                      <i class="fas fa-paper-plane"></i> Apply for Rental
                    </a>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty-state">
              <i class="fas fa-search"></i>
              <p>No properties found matching your criteria.</p>
              <a href="browse_properties.php" class="btn-primary">
                <i class="fas fa-redo"></i> Reset Filters
              </a>
            </div>
          <?php endif; ?>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
          <div class="pagination">
            <?php if ($page > 1): ?>
              <a href="?page=<?= $page - 1 ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['min_price']) ? '&min_price=' . urlencode($_GET['min_price']) : '' ?><?= isset($_GET['max_price']) ? '&max_price=' . urlencode($_GET['max_price']) : '' ?><?= isset($_GET['bedrooms']) ? '&bedrooms=' . urlencode($_GET['bedrooms']) : '' ?><?= isset($_GET['bathrooms']) ? '&bathrooms=' . urlencode($_GET['bathrooms']) : '' ?><?= isset($_GET['property_type']) ? '&property_type=' . urlencode($_GET['property_type']) : '' ?><?= isset($_GET['city']) ? '&city=' . urlencode($_GET['city']) : '' ?>" class="pagination-link">
                <i class="fas fa-chevron-left"></i>
              </a>
            <?php else: ?>
              <span class="pagination-link disabled">
                <i class="fas fa-chevron-left"></i>
              </span>
            <?php endif; ?>

            <?php
            $start_page = max(1, $page - 2);
            $end_page = min($total_pages, $start_page + 4);
            if ($end_page - $start_page < 4 && $start_page > 1) {
              $start_page = max(1, $end_page - 4);
            }
            ?>

            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
              <a href="?page=<?= $i ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['min_price']) ? '&min_price=' . urlencode($_GET['min_price']) : '' ?><?= isset($_GET['max_price']) ? '&max_price=' . urlencode($_GET['max_price']) : '' ?><?= isset($_GET['bedrooms']) ? '&bedrooms=' . urlencode($_GET['bedrooms']) : '' ?><?= isset($_GET['bathrooms']) ? '&bathrooms=' . urlencode($_GET['bathrooms']) : '' ?><?= isset($_GET['property_type']) ? '&property_type=' . urlencode($_GET['property_type']) : '' ?><?= isset($_GET['city']) ? '&city=' . urlencode($_GET['city']) : '' ?>" class="pagination-link <?= $i === $page ? 'active' : '' ?>">
                <?= $i ?>
              </a>
            <?php endfor; ?>

            <?php if ($page < $total_pages): ?>
              <a href="?page=<?= $page + 1 ?><?= isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : '' ?><?= isset($_GET['min_price']) ? '&min_price=' . urlencode($_GET['min_price']) : '' ?><?= isset($_GET['max_price']) ? '&max_price=' . urlencode($_GET['max_price']) : '' ?><?= isset($_GET['bedrooms']) ? '&bedrooms=' . urlencode($_GET['bedrooms']) : '' ?><?= isset($_GET['bathrooms']) ? '&bathrooms=' . urlencode($_GET['bathrooms']) : '' ?><?= isset($_GET['property_type']) ? '&property_type=' . urlencode($_GET['property_type']) : '' ?><?= isset($_GET['city']) ? '&city=' . urlencode($_GET['city']) : '' ?>" class="pagination-link">
                <i class="fas fa-chevron-right"></i>
              </a>
            <?php else: ?>
              <span class="pagination-link disabled">
                <i class="fas fa-chevron-right"></i>
              </span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <script>
    // Toggle sidebar
    document.getElementById('menu-toggle').addEventListener('click', function() {
      document.querySelector('.dashboard-container').classList.toggle('sidebar-collapsed');
      document.querySelector('.sidebar').classList.toggle('active');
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
