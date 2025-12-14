<?php
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// Check if tenant ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: manage_tenants.php");
    exit();
}

$tenant_id = $_GET['id'];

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

// Handle image requests - Integrated image handler
if (isset($_GET['get_image']) && $_GET['get_image'] === 'true') {
    $type = isset($_GET['type']) ? $_GET['type'] : '';
    $id = isset($_GET['image_id']) ? $_GET['image_id'] : 0;
    $field = isset($_GET['field']) ? $_GET['field'] : 'photo';

    if ($type === 'tenant') {
        $stmt = $conn->prepare("SELECT $field FROM tenants WHERE tenant_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($image);
        $stmt->fetch();
    } else {
        header("HTTP/1.0 404 Not Found");
        exit;
    }

    // Check if image exists
    if (!$stmt->num_rows || !$image) {
        header("HTTP/1.0 404 Not Found");
        exit;
    }

    // Set the content type header
    header("Content-Type: image/jpeg");

    // Output the image data
    echo $image;
    $stmt->close();
    $conn->close();
    exit;
}

// Get admin information
$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare("SELECT username, email, last_login FROM admins WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Get tenant details
$stmt = $conn->prepare("SELECT t.*, p.title as property_title, p.id as property_id 
                        FROM tenants t 
                        LEFT JOIN properties p ON t.property_id = p.id 
                        WHERE t.tenant_id = ?");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: manage_tenants.php");
    exit();
}

$tenant = $result->fetch_assoc();

// Get tenant's rental requests
$stmt = $conn->prepare("SELECT r.*, p.title as property_title, p.address, p.city, p.price 
                        FROM rental_requests r 
                        JOIN properties p ON r.property_id = p.id 
                        WHERE r.tenant_id = ? 
                        ORDER BY r.request_date DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$requests_result = $stmt->get_result();
$rental_requests = [];
while ($row = $requests_result->fetch_assoc()) {
    $rental_requests[] = $row;
}

// Get tenant's criminal records if any
$stmt = $conn->prepare("SELECT * FROM criminal_records WHERE tenant_id = ? ORDER BY date_reported DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$records_result = $stmt->get_result();
$criminal_records = [];
while ($row = $records_result->fetch_assoc()) {
    $criminal_records[] = $row;
}

// Handle tenant status toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
    $new_status = $_POST['new_status'];

    $update_stmt = $conn->prepare("UPDATE tenants SET status = ? WHERE tenant_id = ?");
    $update_stmt->bind_param("si", $new_status, $tenant_id);

    if ($update_stmt->execute()) {
        $status_success = true;

        // Refresh tenant data
        $stmt = $conn->prepare("SELECT t.*, p.title as property_title, p.id as property_id 
                                FROM tenants t 
                                LEFT JOIN properties p ON t.property_id = p.id 
                                WHERE t.tenant_id = ?");
        $stmt->bind_param("i", $tenant_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $tenant = $result->fetch_assoc();
    } else {
        $status_error = "Failed to update tenant status. Please try again.";
    }
}

// Handle tenant deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_tenant'])) {
    // Check if tenant has active rental
    if (!empty($tenant['property_id'])) {
        $delete_error = "Cannot delete tenant with active rental. Please end the rental first.";
    } else {
        // Delete tenant
        $delete_stmt = $conn->prepare("DELETE FROM tenants WHERE tenant_id = ?");
        $delete_stmt->bind_param("i", $tenant_id);

        if ($delete_stmt->execute()) {
            // Redirect to manage_tenants.php with success message
            $_SESSION['success_message'] = "Tenant deleted successfully.";
            header("Location: manage_tenants.php");
            exit();
        } else {
            $delete_error = "Failed to delete tenant. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tenant Profile - Admin Dashboard</title>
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

        .page-header .actions {
            display: flex;
            gap: 10px;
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

        .btn-warning {
            background-color: var(--warning-color);
            color: #212529;
            padding: 8px 15px;
            border-radius: 5px;
            display: inline-flex;
            align-items: center;
            transition: background-color 0.3s ease;
            border: none;
            cursor: pointer;
        }

        .btn-warning i {
            margin-right: 5px;
        }

        .btn-warning:hover {
            background-color: #e0a800;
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

        /* Profile Section */
        .profile-section {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .profile-card {
            background-color: var(--white-color);
            border-radius: 10px;
            padding: 20px;
            box-shadow: var(--box-shadow);
            text-align: center;
        }

        .profile-image {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            margin: 0 auto 20px;
            border: 5px solid #f5f7fb;
        }

        .profile-name {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark-color);
        }

        .profile-email {
            color: var(--secondary-color);
            margin-bottom: 15px;
        }

        .profile-status {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 500;
            margin-bottom: 20px;
        }

        .profile-status.active {
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
        }

        .profile-status.inactive {
            background-color: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
        }

        .profile-status.suspended {
            background-color: rgba(255, 193, 7, 0.1);
            color: var(--warning-color);
        }

        .profile-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .profile-details {
            background-color: var(--white-color);
            border-radius: 10px;
            padding: 20px;
            box-shadow: var(--box-shadow);
        }

        .details-header {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--dark-color);
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border-color);
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .detail-item {
            margin-bottom: 15px;
        }

        .detail-label {
            font-weight: 500;
            color: var(--secondary-color);
            margin-bottom: 5px;
            font-size: 0.9rem;
        }

        .detail-value {
            font-weight: 500;
            color: var(--dark-color);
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

        /* Tab Content */
        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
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

            .profile-section {
                grid-template-columns: 1fr;
            }

            .details-grid {
                grid-template-columns: 1fr;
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
                        <a href="rental_reports.php">
                            <i class="fas fa-chart-bar"></i>
                            <span>Reports</span>
                        </a>
                    </li>
                    <li>
                        <a href="system_settings.php">
                            <i class="fas fa-cog"></i>
                            <span>Settings</span>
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
                    <h1>Tenant Profile</h1>
                    <div class="actions">
                        <a href="manage_tenants.php" class="btn-primary">
                            <i class="fas fa-arrow-left"></i> Back to Tenants
                        </a>
                        <a href="edit_tenant.php?id=<?= $tenant_id ?>" class="btn-warning">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                        <button type="button" class="btn-danger" onclick="openDeleteModal()">
                            <i class="fas fa-trash"></i> Delete Tenant
                        </button>
                    </div>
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

                <?php if (isset($delete_error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?= $delete_error ?>
                    </div>
                <?php endif; ?>

                <!-- Profile Section -->
                <div class="profile-section">
                    <div class="profile-card">
                        <?php if (!empty($tenant['photo'])): ?>
                            <img src="<?= $_SERVER['PHP_SELF'] ?>?id=<?= $tenant_id ?>&get_image=true&type=tenant&image_id=<?= $tenant_id ?>" alt="Tenant" class="profile-image">
                        <?php else: ?>
                            <img src="Images/default-user.png" alt="Tenant" class="profile-image">
                        <?php endif; ?>
                        <h2 class="profile-name"><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></h2>
                        <p class="profile-email"><?= htmlspecialchars($tenant['email']) ?></p>
                        <span class="profile-status <?= isset($tenant['status']) ? strtolower($tenant['status']) : 'active' ?>">
                            <?= isset($tenant['status']) ? ucfirst($tenant['status']) : 'Active' ?>
                        </span>
                        <div class="profile-actions">
                            <?php if (isset($tenant['status']) && $tenant['status'] === 'active'): ?>
                                <form method="post">
                                    <input type="hidden" name="new_status" value="inactive">
                                    <button type="submit" name="toggle_status" class="btn-danger">
                                        <i class="fas fa-ban"></i> Deactivate Account
                                    </button>
                                </form>
                            <?php elseif (isset($tenant['status']) && $tenant['status'] === 'inactive'): ?>
                                <form method="post">
                                    <input type="hidden" name="new_status" value="active">
                                    <button type="submit" name="toggle_status" class="btn-success">
                                        <i class="fas fa-check"></i> Activate Account
                                    </button>
                                </form>
                            <?php elseif (isset($tenant['status']) && $tenant['status'] === 'suspended'): ?>
                                <form method="post">
                                    <input type="hidden" name="new_status" value="active">
                                    <button type="submit" name="toggle_status" class="btn-success">
                                        <i class="fas fa-check"></i> Unsuspend Account
                                    </button>
                                </form>
                            <?php endif; ?>
                            <a href="mailto:<?= htmlspecialchars($tenant['email']) ?>" class="btn-primary">
                                <i class="fas fa-envelope"></i> Send Email
                            </a>
                        </div>
                    </div>

                    <div class="profile-details">
                        <h3 class="details-header">Personal Information</h3>
                        <div class="details-grid">
                            <div class="detail-item">
                                <p class="detail-label">Phone Number</p>
                                <p class="detail-value"><?= htmlspecialchars($tenant['phone']) ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Date of Birth</p>
                                <p class="detail-value"><?= date('M d, Y', strtotime($tenant['dob'])) ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Gender</p>
                                <p class="detail-value"><?= ucfirst($tenant['gender']) ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Occupation</p>
                                <p class="detail-value"><?= htmlspecialchars($tenant['occupation']) ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">City</p>
                                <p class="detail-value"><?= !empty($tenant['city']) ? htmlspecialchars($tenant['city']) : 'Not provided' ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Region</p>
                                <p class="detail-value"><?= !empty($tenant['region']) ? htmlspecialchars($tenant['region']) : 'Not provided' ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Subcity</p>
                                <p class="detail-value"><?= !empty($tenant['subcity']) ? htmlspecialchars($tenant['subcity']) : 'Not provided' ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Kebele</p>
                                <p class="detail-value"><?= !empty($tenant['kebele']) ? htmlspecialchars($tenant['kebele']) : 'Not provided' ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Detailed Address</p>
                                <p class="detail-value"><?= !empty($tenant['detailed_address']) ? htmlspecialchars($tenant['detailed_address']) : 'Not provided' ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">ID Type</p>
                                <p class="detail-value"><?= ucfirst($tenant['id_type']) ?> ID</p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">ID Number</p>
                                <p class="detail-value"><?= htmlspecialchars($tenant['id_number']) ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Current Rental</p>
                                <p class="detail-value">
                                    <?php if (!empty($tenant['property_id'])): ?>
                                        <a href="view_property.php?id=<?= $tenant['property_id'] ?>" class="btn-text">
                                            <?= htmlspecialchars($tenant['property_title']) ?>
                                        </a>
                                    <?php else: ?>
                                        No active rental
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Registration Date</p>
                                <p class="detail-value"><?= date('M d, Y', strtotime($tenant['created_at'])) ?></p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">Last Login</p>
                                <p class="detail-value"><?= !empty($tenant['last_login']) ? date('M d, Y H:i', strtotime($tenant['last_login'])) : 'Never' ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabs Section -->
                <div class="tabs">
                    <div class="tab active" data-tab="rental-requests">Rental Requests</div>
                    <div class="tab" data-tab="criminal-records">Criminal Records</div>
                    <div class="tab" data-tab="id-documents">ID Documents</div>
                </div>

                <!-- Rental Requests Tab -->
                <div id="rental-requests-tab" class="tab-content active">
                    <?php if (empty($rental_requests)): ?>
                        <div class="empty-state">
                            <i class="fas fa-file-alt"></i>
                            <p>This tenant has not made any rental requests yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Property</th>
                                        <th>Location</th>
                                        <th>Price</th>
                                        <th>Request Date</th>
                                        <th>Status</th>
                                        <th>Police Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rental_requests as $request): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($request['property_title']) ?></td>
                                            <td><?= htmlspecialchars($request['city'] . ', ' . $request['address']) ?></td>
                                            <td>$<?= number_format($request['price'], 2) ?></td>
                                            <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                                            <td>
                                                <span class="status-badge <?= strtolower($request['status']) ?>">
                                                    <?= ucfirst($request['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="status-badge <?= strtolower($request['police_status']) ?>">
                                                    <?= ucfirst($request['police_status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="actions">
                                                    <a href="view_rental_request.php?id=<?= $request['id'] ?>" class="btn-primary btn-sm">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Criminal Records Tab -->
                <div id="criminal-records-tab" class="tab-content">
                    <?php if (empty($criminal_records)): ?>
                        <div class="empty-state">
                            <i class="fas fa-shield-alt"></i>
                            <p>No criminal records found for this tenant.</p>
                            <a href="add_criminal_record.php?tenant_id=<?= $tenant_id ?>" class="btn-primary">
                                <i class="fas fa-plus"></i> Add Record
                            </a>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Case Number</th>
                                        <th>Description</th>
                                        <th>Date Reported</th>
                                        <th>Reported By</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($criminal_records as $record): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($record['case_number']) ?></td>
                                            <td><?= htmlspecialchars(substr($record['description'], 0, 100)) . (strlen($record['description']) > 100 ? '...' : '') ?></td>
                                            <td><?= date('M d, Y', strtotime($record['date_reported'])) ?></td>
                                            <td><?= htmlspecialchars($record['reported_by']) ?></td>
                                            <td>
                                                <span class="status-badge <?= strtolower($record['status']) ?>">
                                                    <?= ucfirst($record['status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="actions">
                                                    <a href="view_criminal_record.php?id=<?= $record['record_id'] ?>" class="btn-primary btn-sm">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                    <a href="edit_criminal_record.php?id=<?= $record['record_id'] ?>" class="btn-warning btn-sm">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- ID Documents Tab -->
                <div id="id-documents-tab" class="tab-content">
                    <div class="profile-details">
                        <h3 class="details-header">ID Documents</h3>
                        <div class="details-grid">
                            <div class="detail-item">
                                <p class="detail-label">ID Type</p>
                                <p class="detail-value"><?= ucfirst($tenant['id_type']) ?> ID</p>
                            </div>
                            <div class="detail-item">
                                <p class="detail-label">ID Number</p>
                                <p class="detail-value"><?= htmlspecialchars($tenant['id_number']) ?></p>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                            <div>
                                <h4 style="margin-bottom: 10px;">ID Front</h4>
                                <?php if (!empty($tenant['id_front'])): ?>
                                    <img src="<?= $_SERVER['PHP_SELF'] ?>?id=<?= $tenant_id ?>&get_image=true&type=tenant&image_id=<?= $tenant_id ?>&field=id_front" alt="ID Front" style="width: 100%; max-width: 400px; border-radius: 5px; border: 1px solid #ddd;">
                                <?php else: ?>
                                    <div style="background-color: #f8f9fa; padding: 20px; text-align: center; border-radius: 5px;">
                                        <i class="fas fa-id-card" style="font-size: 2rem; color: #ccc;"></i>
                                        <p style="margin-top: 10px; color: #6c757d;">ID Front not uploaded</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4 style="margin-bottom: 10px;">ID Back</h4>
                                <?php if (!empty($tenant['id_back'])): ?>
                                    <img src="<?= $_SERVER['PHP_SELF'] ?>?id=<?= $tenant_id ?>&get_image=true&type=tenant&image_id=<?= $tenant_id ?>&field=id_back" alt="ID Back" style="width: 100%; max-width: 400px; border-radius: 5px; border: 1px solid #ddd;">
                                <?php else: ?>
                                    <div style="background-color: #f8f9fa; padding: 20px; text-align: center; border-radius: 5px;">
                                        <i class="fas fa-id-card" style="font-size: 2rem; color: #ccc;"></i>
                                        <p style="margin-top: 10px; color: #6c757d;">ID Back not uploaded</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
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
                <p><strong>Note:</strong> Tenants with active rentals cannot be deleted.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-primary" onclick="closeModal()">Cancel</button>
                <form method="post">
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
        function openDeleteModal() {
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