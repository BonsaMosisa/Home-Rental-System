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

// Get rental requests
$stmt = $conn->prepare("SELECT r.id, r.property_id, p.title, p.price, r.request_date, r.status, 
                        h.first_name as homeowner_first_name, h.last_name as homeowner_last_name
                        FROM rental_requests r
                        JOIN properties p ON r.property_id = p.id
                        JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                        WHERE r.tenant_id = ?
                        ORDER BY r.request_date DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$requests_result = $stmt->get_result();
$rental_requests = [];
while ($row = $requests_result->fetch_assoc()) {
  $rental_requests[] = $row;
}

// Get active rentals (approved requests)
$active_rentals = array_filter($rental_requests, function ($request) {
  return $request['status'] === 'approved';
});

// Get saved properties
$stmt = $conn->prepare("SELECT s.id as saved_id, p.id as property_id, p.title, p.price, p.status, p.property_type, p.image1
                        FROM saved_properties s
                        JOIN properties p ON s.property_id = p.id
                        WHERE s.tenant_id = ?
                        ORDER BY s.saved_at DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$saved_result = $stmt->get_result();
$saved_properties = [];
while ($row = $saved_result->fetch_assoc()) {
  $saved_properties[] = $row;
}

// Get maintenance requests
$stmt = $conn->prepare("SELECT m.id, m.property_id, p.title, m.description, m.priority, m.request_date, m.status
                        FROM maintenance_requests m
                        JOIN properties p ON m.property_id = p.id
                        WHERE m.tenant_id = ?
                        ORDER BY m.request_date DESC");
$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$maintenance_result = $stmt->get_result();
$maintenance_requests = [];
while ($row = $maintenance_result->fetch_assoc()) {
  $maintenance_requests[] = $row;
}

// Handle maintenance request submission
$maintenance_submitted = false;
$maintenance_error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_maintenance'])) {
  $property_id = $_POST['property_id'];
  $description = $_POST['description'];
  $priority = $_POST['priority'];

  // Verify tenant has an approved rental for this property
  $check_stmt = $conn->prepare("SELECT r.id FROM rental_requests r 
                               WHERE r.property_id = ? AND r.tenant_id = ? AND r.status = 'approved'");
  $check_stmt->bind_param("ii", $property_id, $tenant_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows === 0) {
    $maintenance_error = "You can only submit maintenance requests for properties you are renting.";
  } else {
    // Insert maintenance request
    $insert_stmt = $conn->prepare("INSERT INTO maintenance_requests (property_id, tenant_id, description, priority, request_date, status) 
                                  VALUES (?, ?, ?, ?, NOW(), 'pending')");
    $insert_stmt->bind_param("iiss", $property_id, $tenant_id, $description, $priority);

    if ($insert_stmt->execute()) {
      $maintenance_submitted = true;

      // Refresh maintenance requests
      $stmt = $conn->prepare("SELECT m.id, m.property_id, p.title, m.description, m.priority, m.request_date, m.status
                              FROM maintenance_requests m
                              JOIN properties p ON m.property_id = p.id
                              WHERE m.tenant_id = ?
                              ORDER BY m.request_date DESC");
      $stmt->bind_param("i", $tenant_id);
      $stmt->execute();
      $maintenance_result = $stmt->get_result();
      $maintenance_requests = [];
      while ($row = $maintenance_result->fetch_assoc()) {
        $maintenance_requests[] = $row;
      }
    } else {
      $maintenance_error = "Failed to submit maintenance request. Please try again.";
    }
  }
}

// Handle saved property removal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_saved'])) {
  $saved_id = $_POST['saved_id'];

  $delete_stmt = $conn->prepare("DELETE FROM saved_properties WHERE id = ? AND tenant_id = ?");
  $delete_stmt->bind_param("ii", $saved_id, $tenant_id);

  if ($delete_stmt->execute()) {
    // Refresh saved properties
    $stmt = $conn->prepare("SELECT s.id as saved_id, p.id as property_id, p.title, p.price, p.status, p.property_type, p.image1
                            FROM saved_properties s
                            JOIN properties p ON s.property_id = p.id
                            WHERE s.tenant_id = ?
                            ORDER BY s.saved_at DESC");
    $stmt->bind_param("i", $tenant_id);
    $stmt->execute();
    $saved_result = $stmt->get_result();
    $saved_properties = [];
    while ($row = $saved_result->fetch_assoc()) {
      $saved_properties[] = $row;
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tenant Dashboard</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="../CSS/tenant_dashboard.css">
  <style>
    /* Additional styles for tenant dashboard */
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
      height: 180px;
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

    .property-status {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 500;
    }

    .property-status.active {
      background-color: #d1e7dd;
      color: #198754;
    }

    .property-status.pending {
      background-color: #fff3cd;
      color: #ffc107;
    }

    .property-status.sold {
      background-color: #f8d7da;
      color: #dc3545;
    }

    .property-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 20px;
      margin-top: 20px;
    }

    .property-actions {
      display: flex;
      justify-content: space-between;
      margin-top: 15px;
      padding-top: 15px;
      border-top: 1px solid #eee;
    }

    .priority-badge {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 4px;
      font-size: 12px;
      font-weight: 500;
    }

    .priority-badge.high {
      background-color: #f8d7da;
      color: #dc3545;
    }

    .priority-badge.medium {
      background-color: #fff3cd;
      color: #ffc107;
    }

    .priority-badge.low {
      background-color: #d1e7dd;
      color: #198754;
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

    .maintenance-form textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 4px;
      margin-bottom: 15px;
      resize: vertical;
      min-height: 100px;
    }

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-group select {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 4px;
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
          <div class="notification">
            <i class="fas fa-bell"></i>
            <?php
            $notification_count = count(array_filter($rental_requests, function ($req) {
              return $req['status'] === 'approved' || $req['status'] === 'rejected';
            }));
            if ($notification_count > 0):
            ?>
              <span class="badge"><?= $notification_count ?></span>
            <?php endif; ?>
          </div>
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
          <h1>Tenant Dashboard</h1>
          <p>Welcome back, <?= htmlspecialchars($tenant['first_name']) ?>!</p>
        </div>

        <?php if ($maintenance_submitted): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Maintenance request submitted successfully.
          </div>
        <?php endif; ?>

        <?php if ($maintenance_error): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $maintenance_error ?>
          </div>
        <?php endif; ?>

        <!-- Stats Cards -->
        <div class="stats-cards">
          <div class="card">
            <div class="card-icon blue">
              <i class="fas fa-home"></i>
            </div>
            <div class="card-info">
              <h3><?= count($active_rentals) ?></h3>
              <p>Active Rentals</p>
            </div>
          </div>

          <div class="card">
            <div class="card-icon green">
              <i class="fas fa-check-circle"></i>
            </div>
            <div class="card-info">
              <h3><?= count(array_filter($rental_requests, function ($r) {
                    return $r['status'] === 'approved';
                  })) ?></h3>
              <p>Approved Requests</p>
            </div>
          </div>

          <div class="card">
            <div class="card-icon orange">
              <i class="fas fa-clock"></i>
            </div>
            <div class="card-info">
              <h3><?= count(array_filter($rental_requests, function ($r) {
                    return $r['status'] === 'pending';
                  })) ?></h3>
              <p>Pending Requests</p>
            </div>
          </div>

          <div class="card">
            <div class="card-icon purple">
              <i class="fas fa-heart"></i>
            </div>
            <div class="card-info">
              <h3><?= count($saved_properties) ?></h3>
              <p>Saved Properties</p>
            </div>
          </div>
        </div>

        <!-- Active Rentals -->
        <div class="recent-section">
          <div class="section-header">
            <h2>My Active Rentals</h2>
            <a href="my_rentals.php" class="btn-text">View All</a>
          </div>

          <?php if (empty($active_rentals)): ?>
            <div class="empty-state">
              <i class="fas fa-home"></i>
              <p>You don't have any active rentals yet.</p>
              <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Property</th>
                    <th>Homeowner</th>
                    <th>Price (ETB)</th>
                    <th>Date Approved</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($active_rentals as $rental): ?>
                    <tr>
                      <td><?= htmlspecialchars($rental['title']) ?></td>
                      <td><?= htmlspecialchars($rental['homeowner_first_name'] . ' ' . $rental['homeowner_last_name']) ?></td>
                      <td><?= number_format($rental['price'], 2) ?></td>
                      <td><?= date('M d, Y', strtotime($rental['request_date'])) ?></td>
                      <td class="actions">
                        <a href="property_details.php?id=<?= $rental['property_id'] ?>" class="btn-icon" title="View Property">
                          <i class="fas fa-eye"></i>
                        </a>
                        <button class="btn-icon" onclick="openMaintenanceModal(<?= $rental['property_id'] ?>, '<?= htmlspecialchars(addslashes($rental['title'])) ?>')" title="Report Maintenance Issue">
                          <i class="fas fa-tools"></i>
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

        <!-- Recent Rental Requests -->
        <div class="recent-section">
          <div class="section-header">
            <h2>Recent Rental Requests</h2>
            <a href="my_rentals.php" class="btn-text">View All</a>
          </div>

          <?php if (empty($rental_requests)): ?>
            <div class="empty-state">
              <i class="fas fa-envelope-open"></i>
              <p>You haven't submitted any rental requests yet.</p>
              <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Property</th>
                    <th>Homeowner</th>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach (array_slice($rental_requests, 0, 5) as $request): ?>
                    <tr>
                      <td><?= htmlspecialchars($request['title']) ?></td>
                      <td><?= htmlspecialchars($request['homeowner_first_name'] . ' ' . $request['homeowner_last_name']) ?></td>
                      <td><?= date('M d, Y', strtotime($request['request_date'])) ?></td>
                      <td>
                        <span class="status-badge <?= strtolower($request['status']) ?>">
                          <?= ucfirst($request['status']) ?>
                        </span>
                      </td>
                      <td class="actions">
                        <a href="property_details.php?id=<?= $request['property_id'] ?>" class="btn-icon" title="View Property">
                          <i class="fas fa-eye"></i>
                        </a>
                        <?php if ($request['status'] === 'pending'): ?>
                          <a href="cancel_request.php?id=<?= $request['id'] ?>" class="btn-icon delete" title="Cancel Request" onclick="return confirm('Are you sure you want to cancel this rental request?');">
                            <i class="fas fa-times"></i>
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

        <!-- Saved Properties -->
        <div class="recent-section">
          <div class="section-header">
            <h2>Saved Properties</h2>
            <a href="saved_properties.php" class="btn-text">View All</a>
          </div>

          <?php if (empty($saved_properties)): ?>
            <div class="empty-state">
              <i class="fas fa-heart"></i>
              <p>You haven't saved any properties yet.</p>
              <a href="browse_properties.php" class="btn-primary">Browse Properties</a>
            </div>
          <?php else: ?>
            <div class="property-grid">
              <?php foreach (array_slice($saved_properties, 0, 3) as $property): ?>
                <div class="property-card">
                  <div class="property-image">
                    <?php if (!empty($property['image1'])): ?>
                      <img src="data:image/jpeg;base64,<?= base64_encode($property['image1']) ?>" alt="<?= htmlspecialchars($property['title']) ?>" class="property-image">
                    <?php else: ?>
                      <img src="Images/property-placeholder.jpg" alt="<?= htmlspecialchars($property['title']) ?>" class="property-image">
                    <?php endif; ?>
                  </div>
                  <div class="property-info">
                    <h3 class="property-title"><?= htmlspecialchars($property['title']) ?></h3>
                    <p class="property-price">ETB <?= number_format($property['price'], 2) ?></p>
                    <span class="property-status <?= strtolower($property['status']) ?>"><?= ucfirst($property['status']) ?></span>

                    <div class="property-actions">
                      <a href="property_details.php?id=<?= $property['property_id'] ?>" class="btn-secondary btn-sm">View Details</a>
                      <form method="post" class="delete-form" onsubmit="return confirm('Are you sure you want to remove this property from your saved list?');">
                        <input type="hidden" name="saved_id" value="<?= $property['saved_id'] ?>">
                        <button type="submit" name="remove_saved" class="btn-icon delete" title="Remove from Saved">
                          <i class="fas fa-trash"></i>
                        </button>
                      </form>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Recent Maintenance Requests -->
        <div class="recent-section">
          <div class="section-header">
            <h2>Recent Maintenance Requests</h2>
            <a href="maintenance.php" class="btn-text">View All</a>
          </div>

          <?php if (empty($maintenance_requests)): ?>
            <div class="empty-state">
              <i class="fas fa-tools"></i>
              <p>You haven't submitted any maintenance requests yet.</p>
              <?php if (!empty($active_rentals)): ?>
                <button class="btn-primary" onclick="openMaintenanceModal(<?= $active_rentals[0]['property_id'] ?>, '<?= htmlspecialchars(addslashes($active_rentals[0]['title'])) ?>')">
                  Report Maintenance Issue
                </button>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Property</th>
                    <th>Issue</th>
                    <th>Priority</th>
                    <th>Date</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach (array_slice($maintenance_requests, 0, 5) as $request): ?>
                    <tr>
                      <td><?= htmlspecialchars($request['title']) ?></td>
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

  <!-- Maintenance Request Modal -->
  <div id="maintenance-modal" class="modal">
    <div class="modal-content">
      <span class="close-modal" id="close-modal">&times;</span>
      <div class="modal-header">
        <h3>Report Maintenance Issue</h3>
        <p id="modal-property-title"></p>
      </div>

      <form method="post" action="tenant_dashboard.php">
        <input type="hidden" id="property-id" name="property_id">

        <div class="form-group">
          <label for="description">Describe the Issue</label>
          <textarea id="description" name="description" required placeholder="Please describe the maintenance issue in detail..."></textarea>
        </div>

        <div class="form-group">
          <label for="priority">Priority</label>
          <select id="priority" name="priority" required>
            <option value="">Select Priority</option>
            <option value="low">Low - Not Urgent</option>
            <option value="medium">Medium - Needs Attention</option>
            <option value="high">High - Urgent Issue</option>
          </select>
        </div>

        <button type="submit" name="submit_maintenance" class="btn-primary">Submit Maintenance Request</button>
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