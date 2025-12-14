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
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Upload Property - Homeowner Dashboard</title>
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

    /* Form Styles */
    .form-section {
      background-color: var(--white-color);
      border-radius: 10px;
      padding: 20px;
      box-shadow: var(--box-shadow);
      margin-bottom: 30px;
    }

    .form-body {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 20px;
    }

    .form-column {
      display: flex;
      flex-direction: column;
      gap: 15px;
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
      border-radius: 5px;
      border: 1px solid var(--border-color);
    }

    textarea.form-control {
      resize: vertical;
      min-height: 100px;
    }

    .price-type-container {
      display: flex;
      gap: 20px;
    }

    .price-type-option {
      display: flex;
      align-items: center;
      gap: 5px;
    }

    /* Image Upload Styles */
    .image-upload-container {
      margin-top: 20px;
      margin-bottom: 20px;
    }

    .image-upload {
      border: 2px dashed var(--border-color);
      border-radius: 10px;
      padding: 30px;
      text-align: center;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .image-upload:hover {
      border-color: var(--primary-color);
    }

    .upload-icon i {
      font-size: 3rem;
      color: var(--primary-color);
      margin-bottom: 10px;
    }

    .upload-text {
      font-size: 1.2rem;
      margin-bottom: 5px;
    }

    .upload-hint {
      color: var(--secondary-color);
      font-size: 0.9rem;
    }

    .image-counter {
      margin-top: 10px;
      text-align: center;
      font-weight: 500;
    }

    .preview-container {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
      gap: 15px;
      margin-top: 15px;
    }

    .preview-item {
      position: relative;
      height: 150px;
      border-radius: 5px;
      overflow: hidden;
    }

    .preview-item img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .remove-btn {
      position: absolute;
      top: 5px;
      right: 5px;
      width: 25px;
      height: 25px;
      border-radius: 50%;
      background-color: rgba(0, 0, 0, 0.5);
      color: white;
      border: none;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }

    .remove-btn:hover {
      background-color: rgba(220, 53, 69, 0.8);
    }

    /* Submit Button */
    .submit-btn {
      background-color: var(--primary-color);
      color: var(--white-color);
      padding: 12px 20px;
      border-radius: 5px;
      border: none;
      font-size: 1rem;
      font-weight: 500;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      transition: background-color 0.3s ease;
      margin-top: 20px;
    }

    .submit-btn:hover {
      background-color: #3a5bd9;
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

      .form-body {
        grid-template-columns: 1fr;
      }

      .preview-container {
        grid-template-columns: repeat(2, 1fr);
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
          <li class="active">
            <a href="upload_property.php">
              <i class="fas fa-plus-circle"></i>
              <span>Add Property</span>
            </a>
          </li>

          <li>
            <a href="manage_properties_homeowner.php">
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
              <i class="fas fa-money-bill-wave"></i>
              <span>Payments</span>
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
          <h1>List Your Property</h1>
          <p>Fill out the form to add your property to our rental system</p>
        </div>

        <?php if (isset($_SESSION['upload_error'])): ?>
          <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i> <?= $_SESSION['upload_error'] ?>
          </div>
          <?php unset($_SESSION['upload_error']); ?>
        <?php endif; ?>

        <div class="form-section">
          <form id="propertyForm" method="post" action="Backend/property_post.php" enctype="multipart/form-data">
            <div class="form-body">
              <div class="form-column">
                <div class="form-group">
                  <label for="title">Property Title*</label>
                  <input type="text" id="title" name="title" class="form-control" required placeholder="e.g. Beautiful 3-Bedroom Apartment">
                </div>

                <div class="form-group">
                  <label for="description">Description*</label>
                  <textarea id="description" name="description" class="form-control" rows="5" required placeholder="Describe your property in detail..."></textarea>
                </div>

                <div class="form-group">
                  <label for="address">Full Address*</label>
                  <input type="text" id="address" name="address" class="form-control" required placeholder="Street address">
                </div>

                <div class="form-group">
                  <label for="city">City*</label>
                  <input type="text" id="city" name="city" class="form-control" required placeholder="e.g. Addis Ababa">
                </div>
              </div>

              <div class="form-column">
                <div class="form-group">
                  <label for="subcity">Subcity/Woreda</label>
                  <input type="text" id="subcity" name="subcity" class="form-control" placeholder="e.g. Bole">
                </div>

                <div class="form-group">
                  <label for="kebele">Kebele</label>
                  <input type="text" id="kebele" name="kebele" class="form-control" placeholder="Kebele number">
                </div>

                <div class="form-group">
                  <label for="price">Monthly Rent (ETB)*</label>
                  <input type="number" id="price" name="price" class="form-control" min="0" step="100" required placeholder="e.g. 5000">
                </div>

                <div class="form-group">
                  <label>Price Type*</label>
                  <div class="price-type-container">
                    <div class="price-type-option">
                      <input type="radio" id="fixed_price" name="price_type" value="fixed" checked>
                      <label for="fixed_price">Fixed Price</label>
                    </div>
                    <div class="price-type-option">
                      <input type="radio" id="negotiable_price" name="price_type" value="negotiable">
                      <label for="negotiable_price">Negotiable</label>
                    </div>
                  </div>
                </div>

                <div class="form-group">
                  <label for="bedrooms">Bedrooms</label>
                  <input type="number" id="bedrooms" name="bedrooms" class="form-control" min="0" placeholder="Number of bedrooms">
                </div>

                <div class="form-group">
                  <label for="bathrooms">Bathrooms</label>
                  <input type="number" id="bathrooms" name="bathrooms" class="form-control" min="0" placeholder="Number of bathrooms">
                </div>

                <div class="form-group">
                  <label for="property_type">Property Type*</label>
                  <select id="property_type" name="property_type" class="form-control" required>
                    <option value="">Select Property Type</option>
                    <option value="apartment">Apartment</option>
                    <option value="house">House</option>
                    <option value="villa">Villa</option>
                    <option value="condominium">Condominium</option>
                    <option value="studio">Studio</option>
                    <option value="office">Office Space</option>
                    <option value="commercial">Commercial Property</option>
                  </select>
                </div>
              </div>
            </div>

            <div class="image-upload-container">
              <div class="form-column">
                <label>Property Images (Exactly 4 Required)*</label>
                <div class="image-upload" id="uploadArea">
                  <div class="upload-icon">
                    <i class="fas fa-cloud-upload-alt"></i>
                  </div>
                  <div class="upload-text">Click to upload or drag and drop</div>
                  <div class="upload-hint">Upload exactly 4 high-quality images (JPG, PNG)</div>
                  <input type="file" id="images" name="images[]" multiple accept="image/*" required style="display: none">
                </div>
                <div class="image-counter" id="imageCounter">0/4 images selected</div>
                <div class="preview-container" id="imagePreview"></div>
              </div>
            </div>

            <div class="form-column">
              <button type="submit" class="submit-btn" id="submitBtn">
                <i class="fas fa-home"></i> List My Property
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

    // Image upload functionality
    const uploadArea = document.getElementById("uploadArea");
    const fileInput = document.getElementById("images");
    const previewContainer = document.getElementById("imagePreview");
    const submitBtn = document.getElementById("submitBtn");
    const imageCounter = document.getElementById("imageCounter");
    const propertyForm = document.getElementById("propertyForm");

    // Handle click on upload area
    uploadArea.addEventListener("click", () => {
      fileInput.click();
    });

    // Handle drag and drop
    uploadArea.addEventListener("dragover", (e) => {
      e.preventDefault();
      uploadArea.style.borderColor = "var(--primary-color)";
    });

    uploadArea.addEventListener("dragleave", () => {
      uploadArea.style.borderColor = "var(--border-color)";
    });

    uploadArea.addEventListener("drop", (e) => {
      e.preventDefault();
      uploadArea.style.borderColor = "var(--border-color)";

      if (e.dataTransfer.files.length > 0) {
        if (e.dataTransfer.files.length > 4) {
          alert("Maximum 4 images allowed. Only the first 4 will be selected.");
          const files = Array.from(e.dataTransfer.files).slice(0, 4);
          const dataTransfer = new DataTransfer();
          files.forEach((file) => dataTransfer.items.add(file));
          fileInput.files = dataTransfer.files;
        } else {
          fileInput.files = e.dataTransfer.files;
        }
        updatePreview();
      }
    });

    // Handle file selection - enforce exactly 4 images
    fileInput.addEventListener("change", () => {
      if (fileInput.files.length > 4) {
        alert("Maximum 4 images allowed. Only the first 4 will be selected.");
        const files = Array.from(fileInput.files).slice(0, 4);
        const dataTransfer = new DataTransfer();
        files.forEach((file) => dataTransfer.items.add(file));
        fileInput.files = dataTransfer.files;
      }
      updatePreview();
    });

    // Update image preview and counter
    function updatePreview() {
      previewContainer.innerHTML = "";
      const files = Array.from(fileInput.files);

      // Update counter
      imageCounter.textContent = `${files.length}/4 images selected`;
      imageCounter.style.color = files.length === 4 ? "var(--success-color)" : "var(--danger-color)";

      if (files.length === 0) {
        previewContainer.innerHTML = '<div style="grid-column: 1/-1; text-align: center; color: #666;">No images selected</div>';
        return;
      }

      files.forEach((file, index) => {
        if (!file.type.match("image.*")) return;

        const reader = new FileReader();
        reader.onload = (e) => {
          const previewItem = document.createElement("div");
          previewItem.className = "preview-item";

          const img = document.createElement("img");
          img.src = e.target.result;
          img.alt = `Property image ${index + 1}`;

          const removeBtn = document.createElement("button");
          removeBtn.className = "remove-btn";
          removeBtn.innerHTML = '<i class="fas fa-times"></i>';
          removeBtn.onclick = (e) => {
            e.stopPropagation();

            // Create new FileList without the removed file
            const newFiles = Array.from(fileInput.files).filter((_, i) => i !== index);
            const dataTransfer = new DataTransfer();
            newFiles.forEach((file) => dataTransfer.items.add(file));
            fileInput.files = dataTransfer.files;

            updatePreview();
          };

          previewItem.appendChild(img);
          previewItem.appendChild(removeBtn);
          previewContainer.appendChild(previewItem);
        };
        reader.readAsDataURL(file);
      });
    }

    // Form validation before submit
    propertyForm.addEventListener("submit", (e) => {
      if (fileInput.files.length !== 4) {
        e.preventDefault();
        alert("Please select exactly 4 images for your property.");
        return false;
      }
      return true;
    });
  </script>
</body>

</html>