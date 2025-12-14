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

// Get pending properties
$stmt = $conn->prepare("SELECT 
                      p.id, 
                      p.title, 
                      p.description,
                      p.city, 
                      p.subcity, 
                      p.price, 
                      p.date_uploaded,
                      h.first_name, 
                      h.last_name, 
                      h.email, 
                      h.phone
                    FROM properties p
                    JOIN homeowners h ON p.homeowner_id = h.homeowner_id
                    WHERE p.status = 'pending'
                    ORDER BY p.date_uploaded DESC");
$stmt->execute();
$result = $stmt->get_result();
$pending_properties = [];
while ($row = $result->fetch_assoc()) {
  $pending_properties[] = $row;
}

// Handle property approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['approve_property'])) {
    $property_id = $_POST['property_id'];

    // Update property status to active
    $update_stmt = $conn->prepare("UPDATE properties SET status = 'active', approval_date = NOW() WHERE id = ?");
    $update_stmt->bind_param("i", $property_id);

    if ($update_stmt->execute()) {
      $success_message = "Property has been approved successfully.";

      // Get property and homeowner details for notification
      $property_stmt = $conn->prepare("SELECT p.title, h.email, h.first_name 
                                     FROM properties p 
                                     JOIN homeowners h ON p.homeowner_id = h.homeowner_id 
                                     WHERE p.id = ?");
      $property_stmt->bind_param("i", $property_id);
      $property_stmt->execute();
      $property_result = $property_stmt->get_result();
      $property_info = $property_result->fetch_assoc();

      // Send email notification to homeowner (in a real system)
      // mail($property_info['email'], "Property Approved", "Dear {$property_info['first_name']}, your property '{$property_info['title']}' has been approved.");
    } else {
      $error_message = "Failed to approve property. Please try again.";
    }
  } elseif (isset($_POST['reject_property'])) {
    $property_id = $_POST['property_id'];
    $rejection_reason = $_POST['rejection_reason'];

    // Update property status to rejected with reason
    $update_stmt = $conn->prepare("UPDATE properties SET status = 'rejected', rejection_reason = ? WHERE id = ?");
    $update_stmt->bind_param("si", $rejection_reason, $property_id);

    if ($update_stmt->execute()) {
      $success_message = "Property has been rejected.";

      // Get property and homeowner details for notification
      $property_stmt = $conn->prepare("SELECT p.title, h.email, h.first_name 
                                     FROM properties p 
                                     JOIN homeowners h ON p.homeowner_id = h.homeowner_id 
                                     WHERE p.id = ?");
      $property_stmt->bind_param("i", $property_id);
      $property_stmt->execute();
      $property_result = $property_stmt->get_result();
      $property_info = $property_result->fetch_assoc();

      // Send email notification to homeowner (in a real system)
      // mail($property_info['email'], "Property Rejected", "Dear {$property_info['first_name']}, your property '{$property_info['title']}' has been rejected for the following reason: {$rejection_reason}");
    } else {
      $error_message = "Failed to reject property. Please try again.";
    }
  }

  // Refresh the pending properties list
  $stmt->execute();
  $result = $stmt->get_result();
  $pending_properties = [];
  while ($row = $result->fetch_assoc()) {
    $pending_properties[] = $row;
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Approve Properties - Admin Dashboard</title>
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
      padding: 20px;
    }

    /* Page Header */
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

    /* Property Cards */
    .approval-container {
      margin-top: 20px;
    }

    .approval-count {
      margin-bottom: 20px;
    }

    .property-card {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 20px;
    }

    .property-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 15px;
    }

    .property-header h3 {
      margin: 0;
      color: var(--dark-color);
    }

    .property-date {
      color: var(--secondary-color);
      font-size: 0.9rem;
    }

    .property-details {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-bottom: 20px;
    }

    .property-info,
    .homeowner-info {
      background-color: var(--light-color);
      padding: 15px;
      border-radius: 5px;
    }

    .homeowner-info h4 {
      margin-top: 0;
      margin-bottom: 10px;
      color: var(--dark-color);
    }

    .property-actions {
      display: flex;
      gap: 10px;
    }

    /* Buttons */
    .btn-primary,
    .btn-success,
    .btn-danger,
    .btn-secondary {
      padding: 8px 15px;
      border-radius: 5px;
      color: var(--white-color);
      border: none;
      cursor: pointer;
      font-weight: 500;
      display: inline-flex;
      align-items: center;
    }

    .btn-primary {
      background-color: var(--primary-color);
    }

    .btn-success {
      background-color: var(--success-color);
    }

    .btn-danger {
      background-color: var(--danger-color);
    }

    .btn-secondary {
      background-color: var(--secondary-color);
    }

    .btn-primary i,
    .btn-success i,
    .btn-danger i {
      margin-right: 8px;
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
      background-color: rgba(0, 0, 0, 0.5);
    }

    .modal-content {
      background-color: var(--white-color);
      margin: 10% auto;
      padding: 20px;
      border-radius: 10px;
      width: 90%;
      max-width: 500px;
    }

    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
    }

    .modal-header h3 {
      margin: 0;
    }

    .close {
      font-size: 1.5rem;
      cursor: pointer;
    }

    .modal-body {
      margin-bottom: 20px;
    }

    .form-group {
      margin-bottom: 15px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-group textarea {
      width: 100%;
      padding: 10px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
      resize: vertical;
      min-height: 100px;
    }

    .modal-footer {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .main-content {
        margin-left: 0;
      }

      .property-details {
        grid-template-columns: 1fr;
      }

      .property-actions {
        flex-direction: column;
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
          <li class="active">
            <a href="admin_approve_properties.php">
              <i class="fas fa-check-circle"></i>
              <span>Approve Properties</span>
            </a>
          </li>
          <li>
            <a href="manage_properties.php">
              <i class="fas fa-home"></i>
              <span>Properties</span>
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
            <a href="logout.php">
              <i class="fas fa-sign-out-alt"></i>
              <span>Logout</span>
            </a>
          </li>
        </ul>
      </div>
    </div>

    <div class="main-content">
      <div class="page-header">
        <h1>Property Approval</h1>
        <p>Review and approve property listings submitted by homeowners</p>
      </div>

      <?php if (isset($success_message)): ?>
        <div class="alert alert-success">
          <i class="fas fa-check-circle"></i> <?= $success_message ?>
        </div>
      <?php endif; ?>

      <?php if (isset($error_message)): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i> <?= $error_message ?>
        </div>
      <?php endif; ?>

      <div class="approval-container">
        <?php if (empty($pending_properties)): ?>
          <div class="empty-state">
            <i class="fas fa-check-circle"></i>
            <p>No pending properties to approve at this time.</p>
          </div>
        <?php else: ?>
          <div class="approval-count">
            <h3><?= count($pending_properties) ?> Properties Pending Approval</h3>
          </div>

          <?php foreach ($pending_properties as $property): ?>
            <div class="property-card">
              <div class="property-header">
                <h3><?= htmlspecialchars($property['title']) ?></h3>
                <span class="property-date">Submitted on <?= date('M d, Y', strtotime($property['date_uploaded'])) ?></span>
              </div>

              <div class="property-details">
                <div class="property-info">
                  <p><strong>Location:</strong> <?= htmlspecialchars($property['city'] . (isset($property['subcity']) ? ', ' . $property['subcity'] : '')) ?></p>
                  <p><strong>Price:</strong> ETB <?= number_format($property['price'], 2) ?></p>
                  <p><strong>Description:</strong> <?= htmlspecialchars(substr($property['description'], 0, 150)) ?>...</p>
                </div>

                <div class="homeowner-info">
                  <h4>Homeowner Details</h4>
                  <p><strong>Name:</strong> <?= htmlspecialchars($property['first_name'] . ' ' . $property['last_name']) ?></p>
                  <p><strong>Email:</strong> <?= htmlspecialchars($property['email']) ?></p>
                  <p><strong>Phone:</strong> <?= htmlspecialchars($property['phone']) ?></p>
                </div>
              </div>

              <div class="property-actions">
                <a href="view_property_details.php?id=<?= $property['id'] ?>" class="btn-primary">
                  <i class="fas fa-eye"></i> View Full Details
                </a>

                <form method="post" class="approve-form">
                  <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                  <button type="submit" name="approve_property" class="btn-success">
                    <i class="fas fa-check"></i> Approve Property
                  </button>
                </form>

                <button class="btn-danger" onclick="openRejectModal(<?= $property['id'] ?>)">
                  <i class="fas fa-times"></i> Reject Property
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Rejection Modal -->
  <div id="rejectModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Reject Property</h3>
        <span class="close" onclick="closeModal()">&times;</span>
      </div>
      <form method="post">
        <div class="modal-body">
          <input type="hidden" name="property_id" id="reject_property_id">
          <div class="form-group">
            <label for="rejection_reason">Reason for Rejection:</label>
            <textarea name="rejection_reason" id="rejection_reason" required></textarea>
            <small>This reason will be sent to the homeowner.</small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
          <button type="submit" name="reject_property" class="btn-danger">Reject Property</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    // Modal functions
    function openRejectModal(propertyId) {
      document.getElementById('reject_property_id').value = propertyId;
      document.getElementById('rejectModal').style.display = 'block';
    }

    function closeModal() {
      document.getElementById('rejectModal').style.display = 'none';
    }

    // Close modal when clicking outside
    window.onclick = function(event) {
      if (event.target == document.getElementById('rejectModal')) {
        closeModal();
      }
    }
  </script>
</body>

</html>