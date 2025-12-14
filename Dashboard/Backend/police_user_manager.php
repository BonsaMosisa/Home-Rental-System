<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Database connection
$hostname = "localhost";
$username = "root";  // Default XAMPP username
$password = "";      // Default XAMPP password (empty)
$database = "home_rental_system";

// Create connection
$conn = new mysqli($hostname, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to ensure proper encoding
$conn->set_charset("utf8mb4");

// Function to create a new police officer
function createOfficer($conn, $badge, $firstName, $lastName, $email, $phone, $plainPassword, $department, $rank)
{
    $hashedPassword = password_hash($plainPassword, PASSWORD_BCRYPT);

    $stmt = $conn->prepare("INSERT INTO police_officers (badge_number, first_name, last_name, email, phone, password, department, `rank`, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param("ssssssss", $badge, $firstName, $lastName, $email, $phone, $hashedPassword, $department, $rank);

    $result = $stmt->execute();
    $stmt->close();

    return $result;
}

// Process form submission to add a new officer
if (isset($_POST['add_officer'])) {
    $badge = $_POST['badge_number'];
    $firstName = $_POST['first_name'];
    $lastName = $_POST['last_name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $plainPassword = $_POST['password'];
    $department = $_POST['department'];
    $rank = $_POST['rank'];

    if (createOfficer($conn, $badge, $firstName, $lastName, $email, $phone, $plainPassword, $department, $rank)) {
        $success_message = "Officer added successfully!";
    } else {
        $error_message = "Error adding officer: " . $conn->error;
    }
}

// Process direct login request
if (isset($_GET['direct_login']) && isset($_GET['id'])) {
    $officer_id = $_GET['id'];

    // Get officer details
    $stmt = $conn->prepare("SELECT id, badge_number, first_name, last_name, department, `rank` FROM police_officers WHERE id = ?");
    $stmt->bind_param("i", $officer_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $officer = $result->fetch_assoc();

        // Start session and set session variables
        session_start();
        $_SESSION['logged_in'] = true;
        $_SESSION['user_type'] = 'police';
        $_SESSION['officer_id'] = $officer['id'];
        $_SESSION['badge_number'] = $officer['badge_number'];
        $_SESSION['first_name'] = $officer['first_name'];
        $_SESSION['last_name'] = $officer['last_name'];
        $_SESSION['department'] = $officer['department'];
        $_SESSION['rank'] = $officer['rank'];

        // Update last login time
        $update_stmt = $conn->prepare("UPDATE police_officers SET last_login = NOW() WHERE id = ?");
        $update_stmt->bind_param("i", $officer['id']);
        $update_stmt->execute();

        // Redirect to dashboard
        header("Location: police_dashboard.php");
        exit();
    }
}

// Check if police_officers table exists
$tableExists = $conn->query("SHOW TABLES LIKE 'police_officers'")->num_rows > 0;

// If table doesn't exist, create it
if (!$tableExists) {
    $create_table = "CREATE TABLE `police_officers` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `badge_number` varchar(20) NOT NULL,
        `password` varchar(255) NOT NULL,
        `first_name` varchar(50) NOT NULL,
        `last_name` varchar(50) NOT NULL,
        `email` varchar(100) NOT NULL,
        `phone` varchar(20) DEFAULT NULL,
        `department` varchar(100) NOT NULL,
        `rank` varchar(50) DEFAULT NULL,
        `profile_image` varchar(255) DEFAULT NULL,
        `status` enum('active','inactive','suspended') NOT NULL DEFAULT 'active',
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `last_login` timestamp NULL DEFAULT NULL,
        `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `badge_number` (`badge_number`),
        UNIQUE KEY `email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

    if ($conn->query($create_table)) {
        // Add a test officer
        createOfficer(
            $conn,
            "TEST123",
            "Test",
            "Officer",
            "test@example.com",
            "123-456-7890",
            "test123",
            "Test Department",
            "Officer"
        );

        $success_message = "Police officers table created with a test user.";
    } else {
        $error_message = "Error creating table: " . $conn->error;
    }
}

// Get all officers
$officers = [];
$result = $conn->query("SELECT * FROM police_officers ORDER BY id DESC");
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $officers[] = $row;
    }
}

// Close connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Police User Manager</title>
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
            background-color: #f5f7fb;
            color: var(--text-color);
            line-height: 1.6;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        h1 {
            color: var(--secondary-color);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }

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

        .card {
            background-color: var(--white);
            border-radius: 5px;
            box-shadow: var(--box-shadow);
            margin-bottom: 20px;
            overflow: hidden;
        }

        .card-header {
            background-color: var(--accent-color);
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
        }

        .card-header h2 {
            color: var(--secondary-color);
            font-size: 1.3rem;
            margin: 0;
        }

        .card-body {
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
            box-shadow: 0 0 0 3px rgba(26, 60, 143, 0.2);
        }

        .btn {
            display: inline-block;
            padding: 10px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            text-decoration: none;
            transition: var(--transition);
        }

        .btn-primary {
            background-color: var(--primary-color);
            color: var(--white);
        }

        .btn-success {
            background-color: var(--success-color);
            color: var(--white);
        }

        .btn-danger {
            background-color: var(--error-color);
            color: var(--white);
        }

        .btn:hover {
            opacity: 0.9;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        table th,
        table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        table th {
            background-color: var(--accent-color);
            font-weight: 600;
            color: var(--secondary-color);
        }

        table tr:last-child td {
            border-bottom: none;
        }

        table tr:hover {
            background-color: var(--accent-color);
        }

        .action-buttons {
            display: flex;
            gap: 5px;
        }

        .password-display {
            font-family: monospace;
            background-color: #f8f9fa;
            padding: 5px 10px;
            border-radius: 3px;
            border: 1px solid #ddd;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        @media (max-width: 768px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <h1><i class="fas fa-shield-alt"></i> Police User Manager</h1>

        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>

        <div class="grid">
            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-user-plus"></i> Add New Police Officer</h2>
                </div>
                <div class="card-body">
                    <form method="post" action="">
                        <div class="form-group">
                            <label for="badge_number">Badge Number</label>
                            <input type="text" id="badge_number" name="badge_number" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="first_name">First Name</label>
                            <input type="text" id="first_name" name="first_name" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="last_name">Last Name</label>
                            <input type="text" id="last_name" name="last_name" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone</label>
                            <input type="text" id="phone" name="phone" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="password">Password</label>
                            <input type="text" id="password" name="password" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="department">Department</label>
                            <input type="text" id="department" name="department" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label for="rank">Rank</label>
                            <input type="text" id="rank" name="rank" class="form-control" required>
                        </div>

                        <button type="submit" name="add_officer" class="btn btn-primary">
                            <i class="fas fa-save"></i> Add Officer
                        </button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2><i class="fas fa-info-circle"></i> Quick Login Instructions</h2>
                </div>
                <div class="card-body">
                    <p>If you're having trouble logging in, you can:</p>
                    <ol>
                        <li>Add a new officer using the form on the left</li>
                        <li>Use the "Direct Login" button next to any officer in the table below</li>
                        <li>Try the default credentials:
                            <ul>
                                <li><strong>Badge Number:</strong> <span class="password-display">TEST123</span></li>
                                <li><strong>Password:</strong> <span class="password-display">test123</span></li>
                            </ul>
                        </li>
                    </ol>
                    <p>The direct login bypasses password verification and logs you in directly as the selected officer.</p>
                    <p><a href="police_login.php" class="btn btn-primary"><i class="fas fa-sign-in-alt"></i> Go to Login Page</a></p>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2><i class="fas fa-users"></i> Existing Police Officers</h2>
            </div>
            <div class="card-body">
                <?php if (count($officers) > 0): ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Badge Number</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Department</th>
                                <th>Rank</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($officers as $officer): ?>
                                <tr>
                                    <td><?= $officer['id'] ?></td>
                                    <td><?= htmlspecialchars($officer['badge_number']) ?></td>
                                    <td><?= htmlspecialchars($officer['first_name'] . ' ' . $officer['last_name']) ?></td>
                                    <td><?= htmlspecialchars($officer['email']) ?></td>
                                    <td><?= htmlspecialchars($officer['phone']) ?></td>
                                    <td><?= htmlspecialchars($officer['department']) ?></td>
                                    <td><?= htmlspecialchars($officer['rank']) ?></td>
                                    <td><?= htmlspecialchars($officer['status']) ?></td>
                                    <td><?= htmlspecialchars($officer['created_at']) ?></td>
                                    <td><?= $officer['last_login'] ? htmlspecialchars($officer['last_login']) : 'Never' ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="?direct_login=1&id=<?= $officer['id'] ?>" class="btn btn-success btn-sm">
                                                <i class="fas fa-sign-in-alt"></i> Direct Login
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p>No police officers found in the database.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>

</html>