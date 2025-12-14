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

// Check if property ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
  header("Location: manage_properties.php");
  exit();
}

$property_id = (int)$_GET['id'];

// Check if property belongs to this homeowner
$stmt = $conn->prepare("SELECT * FROM properties WHERE id = ? AND homeowner_id = ?");
$stmt->bind_param("ii", $property_id, $homeowner_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  // Property not found or doesn't belong to this homeowner
  header("Location: manage_properties.php");
  exit();
}

$property = $result->fetch_assoc();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Process and validate required fields
  $required = ['title', 'description', 'address', 'city', 'price', 'property_type'];
  $missing_fields = [];

  foreach ($required as $field) {
    if (empty($_POST[$field])) {
      $missing_fields[] = $field;
    }
  }

  if (!empty($missing_fields)) {
    $update_error = "Please fill in all required fields: " . implode(', ', $missing_fields);
  } else {
    // Process form data
    $title = $_POST['title'];
    $description = $_POST['description'];
    $address = $_POST['address'];
    $city = $_POST['city'];
    $subcity = $_POST['subcity'] ?? null;
    $kebele = $_POST['kebele'] ?? null;
    $price = $_POST['price'];
    $price_type = $_POST['price_type'];
    $bedrooms = $_POST['bedrooms'] ?? null;
    $bathrooms = $_POST['bathrooms'] ?? null;
    $property_type = $_POST['property_type'];

    // Update property
    $update_stmt = $conn->prepare("UPDATE properties SET 
                                  title = ?, 
                                  description = ?, 
                                  address = ?, 
                                  city = ?, 
                                  subcity = ?, 
                                  kebele = ?, 
                                  price = ?, 
                                  price_type = ?, 
                                  bedrooms = ?, 
                                  bathrooms = ?, 
                                  property_type = ? 
                                  WHERE id = ? AND homeowner_id = ?");
    $update_stmt->bind_param(
      "ssssssdsiisii",
      $title,
      $description,
      $address,
      $city,
      $subcity,
      $kebele,
      $price,
      $price_type,
      $bedrooms,
      $bathrooms,
      $property_type,
      $property_id,
      $homeowner_id
    );

    if ($update_stmt->execute()) {
      // Check if new images were uploaded
      $image_fields = ['image1', 'image2', 'image3', 'image4'];
      $image_updates = [];

      foreach ($image_fields as $index => $field) {
        $field_index = $index + 1;
        if (!empty($_FILES['images']['tmp_name'][$index])) {
          $check = getimagesize($_FILES['images']['tmp_name'][$index]);
          if ($check !== false) {
            $image_data = file_get_contents($_FILES['images']['tmp_name'][$index]);

            // Update specific image
            $image_stmt = $conn->prepare("UPDATE properties SET $field = ? WHERE id = ?");
            $image_stmt->bind_param("bi", $image_data, $property_id);
            $image_stmt->execute();

            $image_updates[] = $field_index;
          }
        }
      }

      $update_success = true;

      // Refresh property data
      $stmt->execute();
      $result = $stmt->get_result();
      $property = $result->fetch_assoc();
    } else {
      $update_error = "Failed to update property. Please try again.";
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Edit Property - Homeowner Dashboard</title>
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

    .btn-secondary {
      background-color: var(--secondary-color);
      color: var(--white-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-flex;
      align-items: center;
      border: none;
      cursor: pointer;
    }

    /* Form Styles */
    .form-section {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 30px;
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 20px;
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-group label {
      display: block;
      margin-bottom: 5px;
      font-weight: 500;
    }

    .form-control {
      width: 100%;
      padding: 10px;
      border-radius: 5px;
      border: 1px solid var(--border-color);
    }

    textarea.form-control {
      resize: vertical;
      min-height: 100px;
    }

    .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      margin-top: 20px;
    }

    /* Image Preview */
    .image-preview-container {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 15px;
      margin-top: 15px;
    }

    .image-preview {
      position: relative;
      width: 100%;
      height: 150px;
      border-radius: 5px;
      overflow: hidden;
      background-color: #f0f0f0;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .image-preview img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .image-preview i {
      font-size: 3rem;
      color: var(--secondary-color);
    }

    .image-upload {
      margin-top: 15px;
    }

    .image-upload-label {
      display: block;
      margin-bottom: 10px;
      font-weight: 500;
    }

    .file-input-container {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
    }

    .file-input-wrapper {
      position: relative;
      overflow: hidden;
      display: inline-block;
    }

    .file-input-wrapper input[type=file] {
      position: absolute;
      left: 0;
      top: 0;
      opacity: 0;
      width: 100%;
      height: 100%;
      cursor: pointer;
    }

    .file-input-button {
      background-color: var(--light-color);
      color: var(--dark-color);
      padding: 8px 15px;
      border-radius: 5px;
      display: inline-block;
      cursor: pointer;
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

      .form-grid {
        grid-template-columns: 1fr;
      }

      .image-preview-container {
        grid-template-columns: repeat(2, 1fr);
      }

      .form-actions {
        flex-direction: column;
      }

      .form-actions button {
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
          <h1>Edit Property</h1>
          <p>Update your property information</p>
        </div>

        <?php if (isset($update_success)): ?>
          <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Property updated successfully.
            <?php if (!empty($image_updates)): ?>
              Images <?= implode(', ', $image_updates) ?> were also updated.
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if (isset($update_error)): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $update_error ?>
          </div>
        <?php endif; ?>

        <div class="form-section">
          <form method="post" enctype="multipart/form-data">
            <div class="form-grid">
              <div class="form-group">
                <label for="title">Property Title*</label>
                <input type="text" id="title" name="title" class="form-control" value="<?= htmlspecialchars($property['title']) ?>" required>
              </div>

              <div class="form-group">
                <label for="property_type">Property Type*</label>
                <select id="property_type" name="property_type" class="form-control" required>
                  <option value="apartment" <?= $property['property_type'] === 'apartment' ? 'selected' : '' ?>>Apartment</option>
                  <option value="house" <?= $property['property_type'] === 'house' ? 'selected' : '' ?>>House</option>
                  <option value="villa" <?= $property['property_type'] === 'villa' ? 'selected' : '' ?>>Villa</option>
                  <option value="condominium" <?= $property['property_type'] === 'condominium' ? 'selected' : '' ?>>Condominium</option>
                  <option value="studio" <?= $property['property_type'] === 'studio' ? 'selected' : '' ?>>Studio</option>
                  <option value="office" <?= $property['property_type'] === 'office' ? 'selected' : '' ?>>Office Space</option>
                  <option value="commercial" <?= $property['property_type'] === 'commercial' ? 'selected' : '' ?>>Commercial Property</option>
                </select>
              </div>

              <div class="form-group">
                <label for="price">Price (ETB)*</label>
                <input type="number" id="price" name="price" class="form-control" value="<?= $property['price'] ?>" min="0" step="0.01" required>
              </div>

              <div class="form-group">
                <label for="price_type">Price Type*</label>
                <select id="price_type" name="price_type" class="form-control" required>
                  <option value="fixed" <?= $property['price_type'] === 'fixed' ? 'selected' : '' ?>>Fixed</option>
                  <option value="negotiable" <?= $property['price_type'] === 'negotiable' ? 'selected' : '' ?>>Negotiable</option>
                </select>
              </div>

              <div class="form-group">
                <label for="bedrooms">Bedrooms</label>
                <input type="number" id="bedrooms" name="bedrooms" class="form-control" value="<?= $property['bedrooms'] ?>" min="0">
              </div>

              <div class="form-group">
                <label for="bathrooms">Bathrooms</label>
                <input type="number" id="bathrooms" name="bathrooms" class="form-control" value="<?= $property['bathrooms'] ?>" min="0">
              </div>

              <div class="form-group">
                <label for="city">City*</label>
                <input type="text" id="city" name="city" class="form-control" value="<?= htmlspecialchars($property['city']) ?>" required>
              </div>

              <div class="form-group">
                <label for="subcity">Subcity</label>
                <input type="text" id="subcity" name="subcity" class="form-control" value="<?= htmlspecialchars($property['subcity'] ?? '') ?>">
              </div>

              <div class="form-group">
                <label for="kebele">Kebele</label>
                <input type="text" id="kebele" name="kebele" class="form-control" value="<?= htmlspecialchars($property['kebele'] ?? '') ?>">
              </div>
            </div>

            <div class="form-group">
              <label for="address">Address*</label>
              <input type="text" id="address" name="address" class="form-control" value="<?= htmlspecialchars($property['address']) ?>" required>
            </div>

            <div class="form-group">
              <label for="description">Description*</label>
              <textarea id="description" name="description" class="form-control" rows="5" required><?= htmlspecialchars($property['description']) ?></textarea>
            </div>

            <div class="form-group">
              <label>Current Images</label>
              <div class="image-preview-container">
                <?php for ($i = 1; $i <= 4; $i++): ?>
                  <div class="image-preview">
                    <?php if (!empty($property['image' . $i])): ?>
                      <img src="data:image/jpeg;base64,<?= base64_encode($property['image' . $i]) ?>" alt="Property Image <?= $i ?>">
                    <?php else: ?>
                      <i class="fas fa-image"></i>
                    <?php endif; ?>
                  </div>
                <?php endfor; ?>
              </div>
            </div>

            <div class="form-group">
              <div class="image-upload">
                <label class="image-upload-label">Update Images (Optional)</label>
                <p class="text-muted">Select new images to replace the current ones. Leave empty to keep the current images.</p>
                <div class="file-input-container">
                  <?php for ($i = 0; $i < 4; $i++): ?>
                    <div class="file-input-wrapper">
                      <div class="file-input-button">
                        <i class="fas fa-upload"></i> Image <?= $i + 1 ?>
                      </div>
                      <input type="file" name="images[]" accept="image/*">
                    </div>
                  <?php endfor; ?>
                </div>
              </div>
            </div>

            <div class="form-actions">
              <a href="manage_properties.php" class="btn-secondary">
                <i class="fas fa-arrow-left"></i> Cancel
              </a>
              <button type="submit" class="btn-primary">
                <i class="fas fa-save"></i> Update Property
              </button>
            </div>
          </form>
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