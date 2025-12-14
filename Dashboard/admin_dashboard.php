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

// Get admin information
$admin_id = $_SESSION['admin_id'];
$stmt = $conn->prepare("SELECT username, email, last_login FROM admins WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// Get pending properties count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM properties WHERE status = 'pending'");
$stmt->execute();
$result = $stmt->get_result();
$pending_properties_count = $result->fetch_assoc()['count'];

// Get active properties count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM properties WHERE status = 'active'");
$stmt->execute();
$result = $stmt->get_result();
$active_properties_count = $result->fetch_assoc()['count'];

// Get total tenants count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM tenants");
$stmt->execute();
$result = $stmt->get_result();
$tenants_count = $result->fetch_assoc()['count'];

// Get total homeowners count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM homeowners");
$stmt->execute();
$result = $stmt->get_result();
$homeowners_count = $result->fetch_assoc()['count'];

// Get total police officers count
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM police_officers");
$stmt->execute();
$result = $stmt->get_result();
$police_count = $result->fetch_assoc()['count'];

// Get recent properties
$stmt = $conn->prepare("SELECT 
                        p.id, 
                        p.title, 
                        p.city,
                        p.status,
                        p.date_uploaded,
                        h.first_name as homeowner_first_name,
                        h.last_name as homeowner_last_name
                      FROM properties p
                      JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                      ORDER BY p.date_uploaded DESC
                      LIMIT 5");
$stmt->execute();
$recent_properties_result = $stmt->get_result();
$recent_properties = [];
while ($row = $recent_properties_result->fetch_assoc()) {
    $recent_properties[] = $row;
}

// Get recent users - FIXED QUERY with explicit collation
$stmt = $conn->prepare("(SELECT 
                          'tenant' as user_type,
                          t.tenant_id as id,
                          t.first_name COLLATE utf8mb4_general_ci as first_name,
                          t.last_name COLLATE utf8mb4_general_ci as last_name,
                          t.email COLLATE utf8mb4_general_ci as email,
                          t.created_at
                        FROM tenants t
                        ORDER BY t.created_at DESC
                        LIMIT 3)
                        UNION
                        (SELECT 
                          'homeowner' as user_type,
                          h.homeowner_id as id,
                          h.first_name COLLATE utf8mb4_general_ci as first_name,
                          h.last_name COLLATE utf8mb4_general_ci as last_name,
                          h.email COLLATE utf8mb4_general_ci as email,
                          h.created_at
                        FROM homeowners h
                        ORDER BY h.created_at DESC
                        LIMIT 3)
                        UNION
                        (SELECT 
                          'police' as user_type,
                          p.id,
                          p.name COLLATE utf8mb4_general_ci as first_name,
                          '' COLLATE utf8mb4_general_ci as last_name,
                          p.email COLLATE utf8mb4_general_ci as email,
                          p.created_at
                        FROM police_officers p
                        ORDER BY p.created_at DESC
                        LIMIT 3)
                        ORDER BY created_at DESC
                        LIMIT 5");
$stmt->execute();
$recent_users_result = $stmt->get_result();
$recent_users = [];
while ($row = $recent_users_result->fetch_assoc()) {
    $recent_users[] = $row;
}

// Handle property activation/deactivation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_property'])) {
    $property_id = $_POST['property_id'];
    $new_status = $_POST['new_status'];

    $update_stmt = $conn->prepare("UPDATE properties SET status = ?, approval_date = NOW() WHERE id = ?");
    $update_stmt->bind_param("si", $new_status, $property_id);

    if ($update_stmt->execute()) {
        $property_success = true;
    } else {
        $property_error = "Failed to update property status. Please try again.";
    }

    // Refresh recent properties
    $stmt = $conn->prepare("SELECT 
                          p.id, 
                          p.title, 
                          p.city,
                          p.status,
                          p.date_uploaded,
                          h.first_name as homeowner_first_name,
                          h.last_name as homeowner_last_name
                        FROM properties p
                        JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                        ORDER BY p.date_uploaded DESC
                        LIMIT 5");
    $stmt->execute();
    $recent_properties_result = $stmt->get_result();
    $recent_properties = [];
    while ($row = $recent_properties_result->fetch_assoc()) {
        $recent_properties[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Home Rental System</title>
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

        .card-icon.dark {
            background-color: var(--dark-color);
        }

        .card-icon.green {
            background-color: var(--success-color);
        }

        .card-icon.orange {
            background-color: var(--warning-color);
        }

        .card-icon.blue {
            background-color: var(--info-color);
        }

        .card-icon.red {
            background-color: var(--danger-color);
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

        .status-badge.active {
            background-color: rgba(40, 167, 69, 0.1);
            color: var(--success-color);
        }

        .status-badge.rejected {
            background-color: rgba(220, 53, 69, 0.1);
            color: var(--danger-color);
        }

        .status-badge.rented {
            background-color: rgba(23, 162, 184, 0.1);
            color: var(--info-color);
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
                    <i class="fas fa-user-shield"></i>
                    <span>Admin Panel</span>
                </div>
            </div>

            <div class="sidebar-menu">
                <ul>
                    <li class="active">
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
                        <a href="admin_approve_properties.php">
                            <i class="fas fa-home"></i>
                            <span>Approvals</span>
                        </a>
                    </li>
                    <li>
                        <a href="view_tenants.php">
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
                        <a href="../Registeration/police_register.php">
                            <i class="fas fa-user-shield"></i>
                            <span>Add Police</span>
                        </a>
                    </li>
                    <li>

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
                        <?php if ($pending_properties_count > 0): ?>
                            <span class="badge"><?= $pending_properties_count ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="user">
                        <img src="Images/admin-default.png" alt="Admin">
                        <span><?= htmlspecialchars($admin['username']) ?></span>
                    </div>
                </div>
            </div>

            <!-- Dashboard Content -->
            <div class="dashboard-content">
                <div class="page-header">
                    <h1>Admin Dashboard</h1>
                    <p>Welcome back, Admin! Here's what's happening with your rental system.</p>
                </div>

                <?php if (isset($property_success)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> Property status updated successfully.
                    </div>
                <?php endif; ?>

                <?php if (isset($property_error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?= $property_error ?>
                    </div>
                <?php endif; ?>

                <!-- Stats Cards -->
                <div class="stats-cards">
                    <div class="card">
                        <div class="card-icon orange">
                            <i class="fas fa-home"></i>
                        </div>
                        <div class="card-info">
                            <h3><?= $pending_properties_count ?></h3>
                            <p>Pending Properties</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-icon green">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="card-info">
                            <h3><?= $active_properties_count ?></h3>
                            <p>Active Properties</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-icon blue">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="card-info">
                            <h3><?= $tenants_count ?></h3>
                            <p>Registered Tenants</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-icon dark">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <div class="card-info">
                            <h3><?= $homeowners_count ?></h3>
                            <p>Registered Homeowners</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-icon red">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <div class="card-info">
                            <h3><?= $police_count ?></h3>
                            <p>Police Officers</p>
                        </div>
                    </div>
                </div>

                <!-- Recent Properties -->
                <div class="recent-section">
                    <div class="section-header">
                        <h2>Recent Properties</h2>
                        <a href="manage_properties.php" class="btn-text">View All Properties</a>
                    </div>

                    <?php if (empty($recent_properties)): ?>
                        <div class="empty-state">
                            <i class="fas fa-home"></i>
                            <p>No properties have been added yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Property Title</th>
                                        <th>Location</th>
                                        <th>Homeowner</th>
                                        <th>Date Added</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_properties as $property): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($property['title']) ?></td>
                                            <td><?= htmlspecialchars($property['city']) ?></td>
                                            <td><?= htmlspecialchars($property['homeowner_first_name'] . ' ' . $property['homeowner_last_name']) ?></td>
                                            <td><?= date('M d, Y', strtotime($property['date_uploaded'])) ?></td>
                                            <td>
                                                <span class="status-badge <?= strtolower($property['status']) ?>">
                                                    <?= ucfirst($property['status']) ?>
                                                </span>
                                            </td>
                                            <td class="actions">
                                                <a href="view_property.php?id=<?= $property['id'] ?>" class="btn-primary btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>

                                                <?php if ($property['status'] === 'pending'): ?>
                                                    <form method="post" style="display: inline;">
                                                        <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                                                        <input type="hidden" name="new_status" value="active">
                                                        <button type="submit" name="toggle_property" class="btn-success btn-sm">
                                                            <i class="fas fa-check"></i> Activate
                                                        </button>
                                                    </form>
                                                <?php elseif ($property['status'] === 'active'): ?>
                                                    <form method="post" style="display: inline;">
                                                        <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                                                        <input type="hidden" name="new_status" value="pending">
                                                        <button type="submit" name="toggle_property" class="btn-danger btn-sm">
                                                            <i class="fas fa-times"></i> Deactivate
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Recent Users -->
                <div class="recent-section">
                    <div class="section-header">
                        <h2>Recent Users</h2>
                        <a href="manage_users.php" class="btn-text">View All Users</a>
                    </div>

                    <?php if (empty($recent_users)): ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <p>No users have registered yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>User Type</th>
                                        <th>Registration Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_users as $user): ?>
                                        <tr>
                                            <td>
                                                <?php if ($user['user_type'] === 'police'): ?>
                                                    <?= htmlspecialchars($user['first_name']) ?>
                                                <?php else: ?>
                                                    <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($user['email']) ?></td>
                                            <td>
                                                <?php if ($user['user_type'] === 'tenant'): ?>
                                                    <span class="status-badge active">Tenant</span>
                                                <?php elseif ($user['user_type'] === 'homeowner'): ?>
                                                    <span class="status-badge pending">Homeowner</span>
                                                <?php elseif ($user['user_type'] === 'police'): ?>
                                                    <span class="status-badge rejected">Police</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= date('M d, Y', strtotime($user['created_at'])) ?></td>
                                            <td class="actions">
                                                <?php if ($user['user_type'] === 'tenant'): ?>
                                                    <a href="view_tenant.php?id=<?= $user['id'] ?>" class="btn-primary btn-sm">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                <?php elseif ($user['user_type'] === 'homeowner'): ?>
                                                    <a href="view_homeowner.php?id=<?= $user['id'] ?>" class="btn-primary btn-sm">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                <?php elseif ($user['user_type'] === 'police'): ?>
                                                    <a href="view_police.php?id=<?= $user['id'] ?>" class="btn-primary btn-sm">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                <?php endif; ?>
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
    </script>
</body>

</html>