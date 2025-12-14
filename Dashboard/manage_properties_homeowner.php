<?php
session_start();

// Check if user is logged in and is a homeowner
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'homeowner') {
  header("Location: login.php");
  exit();
}

// Database connection - directly included instead of requiring db_connection.php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "home_rental_system";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Get homeowner information
$homeowner_id = $_SESSION['homeowner_id'];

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
}

// Get homeowner's properties with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10; // Items per page
$offset = ($page - 1) * $limit;

// Get total count for pagination
$count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM properties WHERE homeowner_id = ?");
$count_stmt->bind_param("i", $homeowner_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_properties = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_properties / $limit);

// Get properties with pagination
$stmt = $conn->prepare("SELECT id, title, price, price_type, status, date_uploaded, 
                        (SELECT COUNT(*) FROM rental_requests WHERE property_id = p.id AND status = 'pending') as pending_requests 
                        FROM properties p WHERE homeowner_id = ? 
                        ORDER BY date_uploaded DESC LIMIT ? OFFSET ?");
$stmt->bind_param("iii", $homeowner_id, $limit, $offset);
$stmt->execute();
$properties_result = $stmt->get_result();
$properties = [];
while ($row = $properties_result->fetch_assoc()) {
  $properties[] = $row;
}

// Handle property status update if requested
if (isset($_POST['update_status']) && isset($_POST['property_id']) && isset($_POST['new_status'])) {
  $property_id = $_POST['property_id'];
  $new_status = $_POST['new_status'];

  // Check if valid status
  if (in_array($new_status, ['active', 'pending', 'rented'])) {
    // Check if property belongs to this homeowner
    $stmt = $conn->prepare("SELECT id FROM properties WHERE id = ? AND homeowner_id = ?");
    $stmt->bind_param("ii", $property_id, $homeowner_id);
    $stmt->execute();
    $check_result = $stmt->get_result();

    if ($check_result->num_rows > 0) {
      // Update the property status
      $update_stmt = $conn->prepare("UPDATE properties SET status = ? WHERE id = ?");
      $update_stmt->bind_param("si", $new_status, $property_id);
      if ($update_stmt->execute()) {
        $status_success = true;
        $update_stmt->close();

        // Refresh the properties list
        $refresh_stmt = $conn->prepare("SELECT id, title, price, price_type, status, date_uploaded, 
                                (SELECT COUNT(*) FROM rental_requests WHERE property_id = p.id AND status = 'pending') as pending_requests 
                                FROM properties p WHERE homeowner_id = ? 
                                ORDER BY date_uploaded DESC LIMIT ? OFFSET ?");
        $refresh_stmt->bind_param("iii", $homeowner_id, $limit, $offset);
        $refresh_stmt->execute();
        $properties_result = $refresh_stmt->get_result();

        $properties = [];
        while ($row = $properties_result->fetch_assoc()) {
          $properties[] = $row;
        }
        $refresh_stmt->close();
      } else {
        $status_error = "Failed to update property status. Please try again.";
      }
    } else {
      $status_error = "You don't have permission to update this property.";
    }
  } else {
    $status_error = "Invalid status selected.";
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Properties - Homeowner Dashboard</title>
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
      border: none;
      cursor: pointer;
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

    .actions {
      display: flex;
      gap: 5px;
    }

    .delete-form {
      display: inline;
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

    .modal-footer {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
    }

    /* Additional styles for manage properties page */
    .filter-bar {
      display: flex;
      align-items: center;
      margin-bottom: 20px;
      gap: 10px;
    }

    .filter-select {
      padding: 8px 12px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
      background-color: var(--white-color);
    }

    .status-select {
      padding: 8px 12px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
      background-color: var(--white-color);
      width: 100%;
    }

    .pagination {
      display: flex;
      justify-content: center;
      align-items: center;
      margin-top: 20px;
    }

    .pagination-btn {
      padding: 8px 15px;
      border-radius: 5px;
      background-color: var(--light-color);
      color: var(--dark-color);
      display: flex;
      align-items: center;
      gap: 5px;
    }

    .pagination-pages {
      display: flex;
      gap: 5px;
      margin: 0 10px;
    }

    .pagination-page {
      width: 35px;
      height: 35px;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 5px;
      background-color: var(--light-color);
      color: var(--dark-color);
    }

    .pagination-page.active {
      background-color: var(--primary-color);
      color: var(--white-color);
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

      .filter-bar {
        flex-direction: column;
        align-items: flex-start;
      }

      .filter-select {
        width: 100%;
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
          <li>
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
          <li class="active">
            <a href="manage_properties.php">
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
          <div class="user">
            <img src="images/default-user.png" alt="User">
            <span><?= htmlspecialchars($_SESSION['user_name']) ?></span>
          </div>
        </div>
      </div>

      <!-- Dashboard Content -->
      <div class="dashboard-content">
        <div class="page-header">
          <h1>Manage Properties</h1>
          <p>View and manage all your property listings</p>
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

        <?php if (isset($status_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Property status updated successfully.
          </div>
        <?php endif; ?>

        <?php if (isset($status_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $status_error ?>
          </div>
        <?php endif; ?>

        <div class="recent-section">
          <div class="section-header">
            <h2>My Properties</h2>
            <a href="upload_property.php" class="btn-primary">
              <i class="fas fa-plus"></i> Add New Property
            </a>
          </div>

          <div class="filter-bar">
            <label for="status-filter">Filter by status:</label>
            <select id="status-filter" class="filter-select">
              <option value="all">All Properties</option>
              <option value="active">Active</option>
              <option value="pending">Pending</option>
              <option value="sold">Rented</option>
            </select>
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
                    <th>Price Type</th>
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
                      <td><?= ucfirst($property['price_type']) ?></td>
                      <td>
                        <form method="post" class="status-form">
                          <input type="hidden" name="property_id" value="<?= $property['id'] ?>">
                          <select name="new_status" class="status-select" onchange="this.form.submit()">
                            <option value="active" <?= $property['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="pending" <?= $property['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="rented" <?= $property['status'] == 'rented' ? 'selected' : '' ?>>Rented</option>
                          </select>
                          <input type="hidden" name="update_status" value="1">
                        </form>
                      </td>
                      <td><?= date('M d, Y', strtotime($property['date_uploaded'])) ?></td>
                      <td>
                        <?php if ($property['pending_requests'] > 0): ?>
                          <a href="rental_requests.php?property_id=<?= $property['id'] ?>" class="badge-link">
                            <span class="badge"><?= $property['pending_requests'] ?></span>
                          </a>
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
                        <button class="btn-icon delete" title="Delete" onclick="confirmDelete(<?= $property['id'] ?>)">
                          <i class="fas fa-trash"></i>
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
              <div class="pagination">
                <?php if ($page > 1): ?>
                  <a href="?page=<?= $page - 1 ?>" class="pagination-btn">
                    <i class="fas fa-chevron-left"></i> Previous
                  </a>
                <?php endif; ?>

                <div class="pagination-pages">
                  <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?page=<?= $i ?>" class="pagination-page <?= $i == $page ? 'active' : '' ?>">
                      <?= $i ?>
                    </a>
                  <?php endfor; ?>
                </div>

                <?php if ($page < $total_pages): ?>
                  <a href="?page=<?= $page + 1 ?>" class="pagination-btn">
                    Next <i class="fas fa-chevron-right"></i>
                  </a>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div id="deleteModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3>Confirm Deletion</h3>
        <span class="close" onclick="closeModal()">&times;</span>
      </div>
      <div class="modal-body">
        <p>Are you sure you want to delete this property? This action cannot be undone.</p>
      </div>
      <div class="modal-footer">
        <form method="post" id="deleteForm">
          <input type="hidden" name="property_id" id="property_id_to_delete">
          <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
          <button type="submit" name="delete_property" class="btn-danger">Delete</button>
        </form>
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

    // Delete confirmation modal
    function confirmDelete(propertyId) {
      document.getElementById('property_id_to_delete').value = propertyId;
      document.getElementById('deleteModal').style.display = 'block';
    }

    function closeModal() {
      document.getElementById('deleteModal').style.display = 'none';
    }

    // Close modal when clicking outside
    window.onclick = function(event) {
      if (event.target == document.getElementById('deleteModal')) {
        closeModal();
      }
    }

    // Filter properties by status
    document.getElementById('status-filter').addEventListener('change', function() {
      const status = this.value;
      const rows = document.querySelectorAll('.data-table tbody tr');

      rows.forEach(row => {
        const statusSelect = row.querySelector('.status-select');
        if (status === 'all' || statusSelect.value === status) {
          row.style.display = '';
        } else {
          row.style.display = 'none';
        }
      });
    });
  </script>
</body>

</html>