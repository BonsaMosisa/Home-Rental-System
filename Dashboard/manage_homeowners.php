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

// Function to log admin activity
function logAdminActivity($conn, $admin_id, $action, $details)
{
    $ip_address = $_SERVER['REMOTE_ADDR'];

    $stmt = $conn->prepare("INSERT INTO admin_activity_logs (admin_id, action, details, ip_address, action_time) 
                           VALUES (?, ?, ?, ?, NOW())");
    $stmt->bind_param("isss", $admin_id, $action, $details, $ip_address);
    $stmt->execute();
}

// Check if required tables exist and create them if they don't
function ensureTablesExist($conn)
{
    // Check if homeowners table exists
    $result = $conn->query("SHOW TABLES LIKE 'homeowners'");
    if ($result->num_rows == 0) {
        // Create homeowners table
        $conn->query("CREATE TABLE `homeowners` (
            `homeowner_id` int(11) NOT NULL AUTO_INCREMENT,
            `first_name` varchar(50) NOT NULL,
            `last_name` varchar(50) NOT NULL,
            `email` varchar(100) NOT NULL,
            `password` varchar(255) NOT NULL,
            `phone` varchar(20) NOT NULL,
            `address` text DEFAULT NULL,
            `city` varchar(50) DEFAULT NULL,
            `subcity` varchar(50) DEFAULT NULL,
            `kebele` varchar(50) DEFAULT NULL,
            `detailed_address` text DEFAULT NULL,
            `id_document` longblob DEFAULT NULL,
            `photo` longblob DEFAULT NULL,
            `status` enum('active','inactive','suspended') NOT NULL DEFAULT 'active',
            `created_at` datetime NOT NULL,
            `last_login` datetime DEFAULT NULL,
            PRIMARY KEY (`homeowner_id`),
            UNIQUE KEY `email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // Check if admin_activity_logs table exists
    $result = $conn->query("SHOW TABLES LIKE 'admin_activity_logs'");
    if ($result->num_rows == 0) {
        // Create admin_activity_logs table
        $conn->query("CREATE TABLE `admin_activity_logs` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `admin_id` int(11) NOT NULL,
            `action` varchar(50) NOT NULL,
            `details` text NOT NULL,
            `ip_address` varchar(45) NOT NULL,
            `action_time` datetime NOT NULL,
            PRIMARY KEY (`id`),
            KEY `admin_id` (`admin_id`),
            KEY `action_time` (`action_time`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

// Ensure all required tables exist
ensureTablesExist($conn);

// Handle homeowner status toggle
if (isset($_POST['toggle_status'])) {
    $homeowner_id = $_POST['homeowner_id'];
    $new_status = $_POST['new_status'];

    $stmt = $conn->prepare("UPDATE homeowners SET status = ? WHERE homeowner_id = ?");
    $stmt->bind_param("si", $new_status, $homeowner_id);

    if ($stmt->execute()) {
        // Get homeowner details for logging
        $stmt = $conn->prepare("SELECT first_name, last_name, email FROM homeowners WHERE homeowner_id = ?");
        $stmt->bind_param("i", $homeowner_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $homeowner = $result->fetch_assoc();

        // Log the activity
        $action = $new_status === 'active' ? 'ACTIVATE_HOMEOWNER' : 'DEACTIVATE_HOMEOWNER';
        $details = "Changed status of homeowner {$homeowner['first_name']} {$homeowner['last_name']} ({$homeowner['email']}) to $new_status";
        logAdminActivity($conn, $_SESSION['admin_id'], $action, $details);

        $_SESSION['success_message'] = "Homeowner status updated successfully.";
    } else {
        $_SESSION['error_message'] = "Error updating homeowner status: " . $conn->error;
    }

    // Redirect to prevent form resubmission
    header("Location: manage_homeowners.php");
    exit();
}

// Handle homeowner deletion
if (isset($_POST['delete_homeowner'])) {
    $homeowner_id = $_POST['homeowner_id'];

    // Get homeowner details for logging
    $stmt = $conn->prepare("SELECT first_name, last_name, email FROM homeowners WHERE homeowner_id = ?");
    $stmt->bind_param("i", $homeowner_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $homeowner = $result->fetch_assoc();

    // Check if homeowner has properties
    $stmt = $conn->prepare("SELECT COUNT(*) as property_count FROM properties WHERE homeowner_id = ?");
    $stmt->bind_param("i", $homeowner_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $property_count = $result->fetch_assoc()['property_count'];

    if ($property_count > 0) {
        $_SESSION['error_message'] = "Cannot delete homeowner with active properties. Please delete or reassign the properties first.";
        header("Location: manage_homeowners.php");
        exit();
    }

    // Delete the homeowner
    $stmt = $conn->prepare("DELETE FROM homeowners WHERE homeowner_id = ?");
    $stmt->bind_param("i", $homeowner_id);

    if ($stmt->execute()) {
        // Log the activity
        $details = "Deleted homeowner {$homeowner['first_name']} {$homeowner['last_name']} ({$homeowner['email']})";
        logAdminActivity($conn, $_SESSION['admin_id'], 'DELETE_HOMEOWNER', $details);

        $_SESSION['success_message'] = "Homeowner deleted successfully.";
    } else {
        $_SESSION['error_message'] = "Error deleting homeowner: " . $conn->error;
    }

    // Redirect to prevent form resubmission
    header("Location: manage_homeowners.php");
    exit();
}

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Search functionality
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? $conn->real_escape_string($_GET['status']) : '';
$city_filter = isset($_GET['city']) ? $conn->real_escape_string($_GET['city']) : '';

// Build the query
$query = "SELECT * FROM homeowners WHERE 1=1";
$count_query = "SELECT COUNT(*) as total FROM homeowners WHERE 1=1";

if (!empty($search)) {
    $search_condition = " AND (first_name LIKE '%$search%' OR last_name LIKE '%$search%' OR email LIKE '%$search%' OR phone LIKE '%$search%')";
    $query .= $search_condition;
    $count_query .= $search_condition;
}

if (!empty($status_filter)) {
    $status_condition = " AND status = '$status_filter'";
    $query .= $status_condition;
    $count_query .= $status_condition;
}

if (!empty($city_filter)) {
    $city_condition = " AND city = '$city_filter'";
    $query .= $city_condition;
    $count_query .= $city_condition;
}

// Add sorting and pagination
$query .= " ORDER BY created_at DESC LIMIT $offset, $records_per_page";

// Execute the queries
$result = $conn->query($query);
$count_result = $conn->query($count_query);
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Get cities for filter
$cities_query = "SELECT DISTINCT city FROM homeowners WHERE city IS NOT NULL AND city != '' ORDER BY city";
$cities_result = $conn->query($cities_query);
$cities = [];
while ($row = $cities_result->fetch_assoc()) {
    $cities[] = $row['city'];
}

// Get property counts for each homeowner
$homeowner_property_counts = [];
$property_count_query = "SELECT homeowner_id, COUNT(*) as property_count FROM properties GROUP BY homeowner_id";
$property_count_result = $conn->query($property_count_query);
while ($row = $property_count_result->fetch_assoc()) {
    $homeowner_property_counts[$row['homeowner_id']] = $row['property_count'];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Homeowners - Home Rental System</title>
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

        /* Filter and Search */
        .filters {
            background-color: var(--white-color);
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            box-shadow: var(--box-shadow);
        }

        .filter-row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: var(--dark-color);
        }

        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            font-size: 0.9rem;
        }

        .filter-buttons {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        /* Data Table */
        .data-container {
            background-color: var(--white-color);
            border-radius: 5px;
            box-shadow: var(--box-shadow);
            overflow: hidden;
            margin-bottom: 20px;
        }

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
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--secondary-color);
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

        .status-active {
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
        }

        .status-inactive {
            background-color: rgba(108, 117, 125, 0.1);
            color: var(--secondary-color);
        }

        .status-suspended {
            background-color: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
        }

        .actions {
            display: flex;
            gap: 5px;
        }

        /* Buttons */
        .btn {
            padding: 8px 15px;
            border-radius: 4px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            border: none;
        }

        .btn i {
            margin-right: 5px;
        }

        .btn-primary {
            background-color: var(--primary-color);
            color: var(--white-color);
        }

        .btn-primary:hover {
            background-color: #1a252f;
        }

        .btn-success {
            background-color: var(--success-color);
            color: var(--white-color);
        }

        .btn-success:hover {
            background-color: #218838;
        }

        .btn-danger {
            background-color: var(--danger-color);
            color: var(--white-color);
        }

        .btn-danger:hover {
            background-color: #c82333;
        }

        .btn-warning {
            background-color: var(--warning-color);
            color: #212529;
        }

        .btn-warning:hover {
            background-color: #e0a800;
        }

        .btn-info {
            background-color: var(--info-color);
            color: var(--white-color);
        }

        .btn-info:hover {
            background-color: #138496;
        }

        .btn-sm {
            padding: 5px 10px;
            font-size: 0.8rem;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
        }

        .pagination-list {
            display: flex;
            list-style: none;
            gap: 5px;
        }

        .pagination-item a,
        .pagination-item span {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 35px;
            height: 35px;
            border-radius: 4px;
            background-color: var(--white-color);
            color: var(--dark-color);
            font-size: 0.9rem;
            transition: all 0.3s ease;
            border: 1px solid var(--border-color);
        }

        .pagination-item.active a {
            background-color: var(--primary-color);
            color: var(--white-color);
            border-color: var(--primary-color);
        }

        .pagination-item a:hover {
            background-color: #f8f9fa;
        }

        .pagination-item.disabled span {
            color: var(--secondary-color);
            cursor: not-allowed;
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
            border-radius: 5px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
        }

        .modal-header h3 {
            margin: 0;
            color: var(--dark-color);
        }

        .close {
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--secondary-color);
        }

        .close:hover {
            color: var(--dark-color);
        }

        .modal-body {
            margin-bottom: 20px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--border-color);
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
                transform: translateX(-100%);
                transition: transform var(--transition-speed) ease;
            }

            .sidebar.active {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .filter-row {
                flex-direction: column;
                gap: 10px;
            }

            .filter-group {
                min-width: 100%;
            }

            .filter-buttons {
                justify-content: flex-start;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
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
                    <li>
                        <a href="manage_tenants.php">
                            <i class="fas fa-users"></i>
                            <span>Tenants</span>
                        </a>
                    </li>
                    <li class="active">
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
                        <span><?= htmlspecialchars($_SESSION['first_name'] . ' ' . $_SESSION['last_name']) ?></span>
                    </div>
                </div>
            </div>

            <!-- Dashboard Content -->
            <div class="dashboard-content">
                <div class="page-header">
                    <h1>Manage Homeowners</h1>
                    <a href="add_homeowner.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add New Homeowner
                    </a>
                </div>

                <?php if (isset($_SESSION['success_message'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success_message']) ?>
                        <?php unset($_SESSION['success_message']); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error_message'])): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error_message']) ?>
                        <?php unset($_SESSION['error_message']); ?>
                    </div>
                <?php endif; ?>

                <!-- Filters -->
                <div class="filters">
                    <form action="" method="get">
                        <div class="filter-row">
                            <div class="filter-group">
                                <label for="search">Search</label>
                                <input type="text" id="search" name="search" placeholder="Search by name, email, phone..." value="<?= htmlspecialchars($search) ?>">
                            </div>

                            <div class="filter-group">
                                <label for="status">Status</label>
                                <select id="status" name="status">
                                    <option value="">All Statuses</option>
                                    <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                    <option value="suspended" <?= $status_filter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                                </select>
                            </div>

                            <div class="filter-group">
                                <label for="city">City</label>
                                <select id="city" name="city">
                                    <option value="">All Cities</option>
                                    <?php foreach ($cities as $city): ?>
                                        <option value="<?= htmlspecialchars($city) ?>" <?= $city_filter === $city ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($city) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="filter-buttons">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search"></i> Filter
                                </button>
                                <a href="manage_homeowners.php" class="btn btn-warning">
                                    <i class="fas fa-sync-alt"></i> Reset
                                </a>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Homeowners Table -->
                <div class="data-container">
                    <div class="table-responsive">
                        <?php if ($result->num_rows > 0): ?>
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Location</th>
                                        <th>Properties</th>
                                        <th>Status</th>
                                        <th>Registered</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($row = $result->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></td>
                                            <td><?= htmlspecialchars($row['email']) ?></td>
                                            <td><?= htmlspecialchars($row['phone']) ?></td>
                                            <td>
                                                <?php
                                                $location_parts = [];
                                                if (!empty($row['kebele'])) $location_parts[] = $row['kebele'];
                                                if (!empty($row['subcity'])) $location_parts[] = $row['subcity'];
                                                if (!empty($row['city'])) $location_parts[] = $row['city'];
                                                echo !empty($location_parts) ? htmlspecialchars(implode(', ', $location_parts)) : 'N/A';
                                                ?>
                                            </td>
                                            <td>
                                                <?= isset($homeowner_property_counts[$row['homeowner_id']]) ? $homeowner_property_counts[$row['homeowner_id']] : 0 ?>
                                                <?php if (isset($homeowner_property_counts[$row['homeowner_id']]) && $homeowner_property_counts[$row['homeowner_id']] > 0): ?>
                                                    <a href="manage_properties.php?homeowner_id=<?= $row['homeowner_id'] ?>" class="btn-text">
                                                        <i class="fas fa-external-link-alt"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                // Fix for the deprecated warning - ensure status is not null
                                                $status = isset($row['status']) ? $row['status'] : 'unknown';
                                                ?>
                                                <span class="status-badge status-<?= strtolower($status) ?>">
                                                    <?= ucfirst($status) ?>
                                                </span>
                                            </td>
                                            <td><?= date('M d, Y', strtotime($row['created_at'])) ?></td>
                                            <td class="actions">
                                                <a href="view_homeowner.php?id=<?= $row['homeowner_id'] ?>" class="btn btn-info btn-sm">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="edit_homeowner.php?id=<?= $row['homeowner_id'] ?>" class="btn btn-warning btn-sm">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <?php if (isset($row['status']) && $row['status'] === 'active'): ?>
                                                    <button type="button" class="btn btn-danger btn-sm" onclick="confirmStatusChange(<?= $row['homeowner_id'] ?>, 'inactive')">
                                                        <i class="fas fa-ban"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button type="button" class="btn btn-success btn-sm" onclick="confirmStatusChange(<?= $row['homeowner_id'] ?>, 'active')">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete(<?= $row['homeowner_id'] ?>, '<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>', <?= isset($homeowner_property_counts[$row['homeowner_id']]) ? $homeowner_property_counts[$row['homeowner_id']] : 0 ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-user-tie"></i>
                                <p>No homeowners found.</p>
                                <a href="add_homeowner.php" class="btn btn-primary">
                                    <i class="fas fa-plus"></i> Add New Homeowner
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <ul class="pagination-list">
                            <?php if ($page > 1): ?>
                                <li class="pagination-item">
                                    <a href="?page=1<?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($status_filter) ? '&status=' . urlencode($status_filter) : '' ?><?= !empty($city_filter) ? '&city=' . urlencode($city_filter) : '' ?>">
                                        <i class="fas fa-angle-double-left"></i>
                                    </a>
                                </li>
                                <li class="pagination-item">
                                    <a href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($status_filter) ? '&status=' . urlencode($status_filter) : '' ?><?= !empty($city_filter) ? '&city=' . urlencode($city_filter) : '' ?>">
                                        <i class="fas fa-angle-left"></i>
                                    </a>
                                </li>
                            <?php else: ?>
                                <li class="pagination-item disabled">
                                    <span><i class="fas fa-angle-double-left"></i></span>
                                </li>
                                <li class="pagination-item disabled">
                                    <span><i class="fas fa-angle-left"></i></span>
                                </li>
                            <?php endif; ?>

                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $start_page + 4);
                            if ($end_page - $start_page < 4 && $start_page > 1) {
                                $start_page = max(1, $end_page - 4);
                            }

                            for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                                <li class="pagination-item <?= $i === $page ? 'active' : '' ?>">
                                    <a href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($status_filter) ? '&status=' . urlencode($status_filter) : '' ?><?= !empty($city_filter) ? '&city=' . urlencode($city_filter) : '' ?>">
                                        <?= $i ?>
                                    </a>
                                </li>
                            <?php endfor; ?>

                            <?php if ($page < $total_pages): ?>
                                <li class="pagination-item">
                                    <a href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($status_filter) ? '&status=' . urlencode($status_filter) : '' ?><?= !empty($city_filter) ? '&city=' . urlencode($city_filter) : '' ?>">
                                        <i class="fas fa-angle-right"></i>
                                    </a>
                                </li>
                                <li class="pagination-item">
                                    <a href="?page=<?= $total_pages ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($status_filter) ? '&status=' . urlencode($status_filter) : '' ?><?= !empty($city_filter) ? '&city=' . urlencode($city_filter) : '' ?>">
                                        <i class="fas fa-angle-double-right"></i>
                                    </a>
                                </li>
                            <?php else: ?>
                                <li class="pagination-item disabled">
                                    <span><i class="fas fa-angle-right"></i></span>
                                </li>
                                <li class="pagination-item disabled">
                                    <span><i class="fas fa-angle-double-right"></i></span>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Status Change Modal -->
    <div id="statusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Change Homeowner Status</h3>
                <span class="close" onclick="closeModal('statusModal')">&times;</span>
            </div>
            <form method="post">
                <div class="modal-body">
                    <input type="hidden" name="homeowner_id" id="status_homeowner_id">
                    <input type="hidden" name="new_status" id="new_status">

                    <p id="status_message"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-warning" onclick="closeModal('statusModal')">Cancel</button>
                    <button type="submit" name="toggle_status" class="btn btn-primary">Confirm</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Delete Homeowner</h3>
                <span class="close" onclick="closeModal('deleteModal')">&times;</span>
            </div>
            <form method="post">
                <div class="modal-body">
                    <input type="hidden" name="homeowner_id" id="delete_homeowner_id">

                    <p>Are you sure you want to delete the homeowner <strong id="delete_name"></strong>?</p>
                    <div id="property_warning" style="display: none; margin-top: 10px; padding: 10px; background-color: #fff3cd; border-left: 4px solid #ffc107; color: #856404;">
                        <i class="fas fa-exclamation-triangle"></i> This homeowner has <span id="property_count"></span> properties. You must delete or reassign these properties before deleting the homeowner.
                    </div>
                    <p class="text-danger" style="margin-top: 10px;">This action cannot be undone.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-warning" onclick="closeModal('deleteModal')">Cancel</button>
                    <button type="submit" name="delete_homeowner" id="delete_button" class="btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>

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

        // Modal functions
        function confirmStatusChange(homeownerId, newStatus) {
            document.getElementById('status_homeowner_id').value = homeownerId;
            document.getElementById('new_status').value = newStatus;

            const message = newStatus === 'active' ?
                'Are you sure you want to activate this homeowner?' :
                'Are you sure you want to deactivate this homeowner?';

            document.getElementById('status_message').textContent = message;
            document.getElementById('statusModal').style.display = 'block';
        }

        function confirmDelete(homeownerId, homeownerName, propertyCount) {
            document.getElementById('delete_homeowner_id').value = homeownerId;
            document.getElementById('delete_name').textContent = homeownerName;

            // Check if homeowner has properties
            if (propertyCount > 0) {
                document.getElementById('property_count').textContent = propertyCount;
                document.getElementById('property_warning').style.display = 'block';
                document.getElementById('delete_button').disabled = true;
            } else {
                document.getElementById('property_warning').style.display = 'none';
                document.getElementById('delete_button').disabled = false;
            }

            document.getElementById('deleteModal').style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target.className === 'modal') {
                event.target.style.display = 'none';
            }
        }
    </script>
</body>

</html>