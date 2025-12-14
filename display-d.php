<?php
// display.php
session_start();

// Database connection
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'home_rental_system';

$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Get property ID from URL
$property_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Updated query with correct column names from your database
$query = "SELECT 
    p.id, 
    p.title, 
    p.description,
    p.address, 
    p.city, 
    p.subcity, 
    p.kebele, 
    p.price, 
    p.price_type, 
    p.status,
    p.bedrooms,
    p.bathrooms,
    p.property_type,
    p.image1,
    p.image2,
    p.image3,
    p.image4,
    h.homeowner_id,
    h.first_name,
    h.last_name,
    h.phone,          /* Correct column name from your database */
    h.email           /* Correct column name from your database */
FROM properties p
JOIN homeowners h ON p.homeowner_id = h.homeowner_id
WHERE p.id = ?";

$stmt = $conn->prepare($query);
if (!$stmt) {
  die("Prepare failed: " . $conn->error);
}

$stmt->bind_param("i", $property_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  die("Property not found");
}

$property = $result->fetch_assoc();

// Check if property is already saved by the current tenant
$is_saved = false;
if (isset($_SESSION['logged_in']) && $_SESSION['user_type'] === 'tenant') {
  $tenant_id = $_SESSION['tenant_id'];

  $saved_query = "SELECT id FROM saved_properties WHERE property_id = ? AND tenant_id = ?";
  $saved_stmt = $conn->prepare($saved_query);
  $saved_stmt->bind_param("ii", $property_id, $tenant_id);
  $saved_stmt->execute();
  $saved_result = $saved_stmt->get_result();

  $is_saved = ($saved_result->num_rows > 0);
}

// Check if recommended properties are saved
$saved_properties = [];
if (isset($_SESSION['logged_in']) && $_SESSION['user_type'] === 'tenant') {
  $tenant_id = $_SESSION['tenant_id'];

  $saved_query = "SELECT property_id FROM saved_properties WHERE tenant_id = ?";
  $saved_stmt = $conn->prepare($saved_query);
  $saved_stmt->bind_param("i", $tenant_id);
  $saved_stmt->execute();
  $saved_result = $saved_stmt->get_result();

  while ($row = $saved_result->fetch_assoc()) {
    $saved_properties[] = $row['property_id'];
  }
}

// Format data
$formattedPrice = number_format($property['price'], 2);
$locationParts = array_filter([$property['kebele'], $property['subcity'], $property['city']]);
$location = implode(', ', $locationParts);
$homeowner_name = htmlspecialchars($property['first_name'] . ' ' . htmlspecialchars($property['last_name']));
$phone_number = htmlspecialchars($property['phone']);
$email = htmlspecialchars($property['email']);
// Get all non-empty images
$images = [];
for ($i = 1; $i <= 4; $i++) {
  if (!empty($property['image' . $i])) {
    $images[] = 'data:image/jpeg;base64,' . base64_encode($property['image' . $i]);
  }
}

// If no images, use default
if (empty($images)) {
  $images[] = 'Images/default_property.jpg';
}

// Check if user is logged in as tenant
$is_logged_in = isset($_SESSION['logged_in']) && $_SESSION['logged_in'];
$is_tenant = $is_logged_in && isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'tenant';

// Handle rental application submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_rent'])) {
  if (!$is_tenant) {
    // Redirect to login if not logged in as tenant
    header("Location: Login.php?redirect=display-d.php?id=" . $property_id);
    exit();
  }

  $tenant_id = $_SESSION['tenant_id'];
  $message = isset($_POST['message']) ? $_POST['message'] : '';

  // Check if already applied
  $check_query = "SELECT id FROM rental_requests WHERE property_id = ? AND tenant_id = ? AND status != 'rejected'";
  $check_stmt = $conn->prepare($check_query);
  $check_stmt->bind_param("ii", $property_id, $tenant_id);
  $check_stmt->execute();
  $check_result = $check_stmt->get_result();

  if ($check_result->num_rows > 0) {
    $application_error = "You have already applied for this property.";
  } else {
    // Insert rental request with correct fields based on your database schema
    $insert_query = "INSERT INTO rental_requests (property_id, tenant_id, message, request_date, status) 
                     VALUES (?, ?, ?, NOW(), 'pending')";
    $insert_stmt = $conn->prepare($insert_query);
    $insert_stmt->bind_param("iis", $property_id, $tenant_id, $message);

    if ($insert_stmt->execute()) {
      $application_success = "Your rental application has been submitted successfully. The homeowner will review your application.";
    } else {
      $application_error = "Failed to submit your application. Please try again. Error: " . $conn->error;
    }
  }
}

// Query to fetch recommended properties
$recommendedQuery = "SELECT 
    id, 
    title, 
    city, 
    subcity, 
    kebele, 
    price, 
    price_type, 
    status,
    image1
FROM properties 
WHERE id != ? AND status = 'active'
ORDER BY RAND() 
LIMIT 4";

$stmtRec = $conn->prepare($recommendedQuery);
$stmtRec->bind_param("i", $property_id);
$stmtRec->execute();
$recommendedResult = $stmtRec->get_result();

$recommendedProperties = [];
if ($recommendedResult->num_rows > 0) {
  while ($row = $recommendedResult->fetch_assoc()) {
    $recommendedProperties[] = $row;
  }
}
include 'Header/header.php';
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($property['title']) ?> - Property Details</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.3/dist/leaflet.css" />
  <link rel="stylesheet" href="CSS/details.css" />
  <style>
    /* Additional styles for Apply Rent button */
    .apply-rent-btn {
      display: block;
      width: 100%;
      background-color: #1a237e;
      color: white;
      text-align: center;
      padding: 14px;
      border-radius: 8px;
      margin-top: 20px;
      font-weight: bold;
      transition: all 0.3s;
      border: none;
      cursor: pointer;
      font-size: 16px;
      box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    }

    .apply-rent-btn:hover {
      background-color: #3949ab;
      transform: translateY(-2px);
      box-shadow: 0 6px 8px rgba(0, 0, 0, 0.15);
    }

    .apply-rent-btn:active {
      transform: translateY(0);
      box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .apply-rent-btn i {
      margin-right: 8px;
      font-size: 18px;
    }

    .apply-rent-btn.disabled {
      background-color: #ccc;
      cursor: not-allowed;
    }

    .alert {
      padding: 15px;
      margin-bottom: 20px;
      border-radius: 5px;
    }

    .alert-success {
      background-color: rgba(40, 167, 69, 0.1);
      border-left: 4px solid #28a745;
      color: #28a745;
    }

    .alert-danger {
      background-color: rgba(220, 53, 69, 0.1);
      border-left: 4px solid #dc3545;
      color: #dc3545;
    }

    .message-textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid #ddd;
      border-radius: 5px;
      margin-top: 10px;
      resize: vertical;
      min-height: 80px;
      font-family: inherit;
    }

    .message-label {
      display: block;
      margin-top: 15px;
      font-weight: 600;
      color: #333;
    }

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
      border-radius: 8px;
      box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    }

    .close-modal {
      color: #aaa;
      float: right;
      font-size: 28px;
      font-weight: bold;
      cursor: pointer;
    }

    .close-modal:hover,
    .close-modal:focus {
      color: black;
      text-decoration: none;
    }

    .modal-title {
      margin-top: 0;
      color: #1a237e;
      font-size: 22px;
      margin-bottom: 15px;
      border-bottom: 2px solid #1a237e;
      padding-bottom: 10px;
    }

    .modal-buttons {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      margin-top: 25px;
    }

    .modal-btn {
      padding: 10px 20px;
      border-radius: 6px;
      cursor: pointer;
      font-weight: 600;
      border: none;
      transition: all 0.3s;
    }

    .modal-btn-primary {
      background-color: #1a237e;
      color: white;
    }

    .modal-btn-primary:hover {
      background-color: #3949ab;
      transform: translateY(-2px);
    }

    .modal-btn-secondary {
      background-color: #e0e0e0;
      color: #333;
    }

    .modal-btn-secondary:hover {
      background-color: #c0c0c0;
    }
  </style>
</head>

<body>
  <div class="property-container">
    <div class="property-header">
      <h1><?= htmlspecialchars($property['title']) ?></h1>
      <button class="bookmark-btn" id="bookmarkBtn" onclick="toggleBookmark()">
        <i class="<?= $is_saved ? 'fas' : 'far' ?> fa-bookmark"></i>
      </button>
      <div class="location">
        <i class="fas fa-map-marker-alt"></i>
        <span><?= htmlspecialchars($location) ?></span>
      </div>
      <div class="price">
        ETB <?= $formattedPrice ?>/month
        <div class="price-type"><?= ucfirst($property['price_type']) ?></div>
      </div>
    </div>

    <div class="main-content">
      <?php if (isset($application_success)): ?>
        <div class="alert alert-success">
          <i class="fas fa-check-circle"></i> <?= $application_success ?>
        </div>
      <?php endif; ?>

      <?php if (isset($application_error)): ?>
        <div class="alert alert-danger">
          <i class="fas fa-exclamation-circle"></i> <?= $application_error ?>
        </div>
      <?php endif; ?>

      <!-- Main Image -->
      <div class="main-image-container" id="mainImageContainer">
        <img id="mainImage" class="main-image" src="<?= $images[0] ?>" alt="Property Image" />
        <div class="zoom-area" id="zoomArea"></div>
      </div>

      <!-- Thumbnails -->
      <div class="thumbnail-container">
        <?php foreach ($images as $index => $image): ?>
          <div class="thumbnail <?= $index === 0 ? 'active' : '' ?>"
            onclick="changeMainImage('<?= $image ?>', this)">
            <img src="<?= $image ?>" alt="Thumbnail <?= $index + 1 ?>" />
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Property Details -->
      <div class="details-section">
        <h2>Property Details</h2>
        <div class="features">
          <?php if (!empty($property['bedrooms'])): ?>
            <div class="feature">
              <i class="fas fa-bed"></i>
              <span><?= $property['bedrooms'] ?> Bedroom<?= $property['bedrooms'] != 1 ? 's' : '' ?></span>
            </div>
          <?php endif; ?>

          <?php if (!empty($property['bathrooms'])): ?>
            <div class="feature">
              <i class="fas fa-bath"></i>
              <span><?= $property['bathrooms'] ?> Bathroom<?= $property['bathrooms'] != 1 ? 's' : '' ?></span>
            </div>
          <?php endif; ?>

          <div class="feature">
            <i class="fas fa-building"></i>
            <span><?= ucfirst($property['property_type']) ?></span>
          </div>

          <div class="feature">
            <i class="fas fa-home"></i>
            <span><?= ucfirst($property['status']) ?></span>
          </div>
        </div>
      </div>

      <!-- Description -->
      <div class="details-section">
        <h2>Description</h2>
        <p class="description">
          <?= nl2br(htmlspecialchars($property['description'])) ?>
        </p>
      </div>

      <!-- Recommended Properties -->
      <div class="recommended-section">
        <h2>Recommended Properties</h2>
        <div class="recommended-properties">
          <?php foreach ($recommendedProperties as $recProperty):
            $recImage = !empty($recProperty['image1']) ?
              'data:image/jpeg;base64,' . base64_encode($recProperty['image1']) :
              'Images/default_property.jpg';
            $recLocation = implode(', ', array_filter([
              $recProperty['kebele'],
              $recProperty['subcity'],
              $recProperty['city']
            ]));
            $recStatusClass = strtolower($recProperty['status']) === 'available' ? 'status-available' : 'status-pending';
          ?>
            <div class="recommended-property">
              <button class="property-bookmark" onclick="togglePropertyBookmark(this, <?= $recProperty['id'] ?>)">
                <i class="<?= in_array($recProperty['id'], $saved_properties) ? 'fas' : 'far' ?> fa-bookmark"></i>
              </button>
              <div class="property-image">
                <img src="<?= $recImage ?>" alt="<?= htmlspecialchars($recProperty['title']) ?>" />
                <span class="property-status <?= $recStatusClass ?>">
                  <?= ucfirst($recProperty['status']) ?>
                </span>
              </div>
              <div class="property-info">
                <h3 class="property-title" onclick="window.location.href='display-d.php?id=<?= $recProperty['id'] ?>'">
                  <?= htmlspecialchars($recProperty['title']) ?>
                </h3>
                <div class="property-location">
                  <i class="fas fa-map-marker-alt"></i>
                  <span><?= htmlspecialchars($recLocation) ?></span>
                </div>
                <div class="property-price">
                  ETB <?= number_format($recProperty['price'], 2) ?>/month
                  <span class="property-price-type"><?= ucfirst($recProperty['price_type']) ?></span>
                </div>
                <button class="view-details-btn">
                  <a href="display-d.php?id=<?= $recProperty['id'] ?>">View Details</a>
                </button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Sidebar Content -->
    <div class="sidebar-content">
      <div class="location-details">
        <h2>Location Details</h2>
        <p>
          <i class="fas fa-map-marker-alt"></i> <strong>Address:</strong>
          <?= htmlspecialchars($property['address']) ?>
        </p>
        <p>
          <i class="fas fa-compass"></i> <strong>Area:</strong>
          <?= htmlspecialchars($property['subcity'] ?? 'N/A') ?>
        </p>
      </div>

      <div class="contact-section">
        <h2>Contact Owner</h2>
        <div class="owner-info">
          <div class="owner-avatar">
            <i class="fas fa-user"></i>
          </div>
          <div>
            <div class="owner-name"><?= $homeowner_name ?></div>
            <div class="owner-status">Property Owner</div>
          </div>
        </div>
        <div class="contact-buttons">
          <a href="tel:<?= $phone_number ?>" class="contact-btn call-btn">
            <i class="fas fa-phone"></i> Call Now
          </a>
          <a href="mailto:<?= $email ?>?subject=Regarding%20Property%20<?= urlencode($property['title']) ?>"
            class="contact-btn message-btn">
            <i class="fas fa-envelope"></i> Send Message
          </a>
        </div>

        <!-- Apply Rent Button -->
        <?php if (strtolower($property['status']) === 'active'): ?>
          <button onclick="openApplyModal()" class="apply-rent-btn">
            <i class="fas fa-home"></i> Apply for Rent
          </button>
        <?php elseif (strtolower($property['status']) === 'pending'): ?>
          <button class="apply-rent-btn disabled" disabled>
            <i class="fas fa-clock"></i> Pending Approval
          </button>
        <?php elseif (strtolower($property['status']) === 'rented'): ?>
          <button class="apply-rent-btn disabled" disabled>
            <i class="fas fa-ban"></i> Already Rented
          </button>
        <?php endif; ?>
      </div>
    </div>
    <div class="map-container">
      <div id="propertyMap"></div>
    </div>
  </div>

  <!-- Apply Rent Modal -->
  <div id="applyModal" class="modal">
    <div class="modal-content">
      <span class="close-modal" onclick="closeApplyModal()">&times;</span>
      <h3 class="modal-title">Apply for Rent</h3>

      <?php if (!$is_tenant): ?>
        <p>You need to be logged in as a tenant to apply for this property.</p>
        <div class="modal-buttons">
          <button class="modal-btn modal-btn-secondary" onclick="closeApplyModal()">Cancel</button>
          <button class="modal-btn modal-btn-primary" onclick="window.location.href='Login.php?redirect=display-d.php?id=<?= $property_id ?>'">Login</button>
        </div>
      <?php else: ?>
        <form method="post" action="">
          <div style="margin-bottom: 15px;">
            <p><strong>Property:</strong> <?= htmlspecialchars($property['title']) ?></p>
            <p><strong>Location:</strong> <?= htmlspecialchars($location) ?></p>
            <p><strong>Price:</strong> ETB <?= $formattedPrice ?>/<?= $property['price_type'] ?></p>
          </div>

          <label for="message" class="message-label">Message to Homeowner:</label>
          <textarea name="message" id="message" class="message-textarea" placeholder="Introduce yourself and explain why you're interested in this property..." required></textarea>

          <div class="modal-buttons">
            <button type="button" class="modal-btn modal-btn-secondary" onclick="closeApplyModal()">Cancel</button>
            <button type="submit" name="apply_rent" class="modal-btn modal-btn-primary">Submit Application</button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.3/dist/leaflet.js"></script>
  <script>
    // Image gallery functionality
    function changeMainImage(src, element) {
      document.getElementById('mainImage').src = src;

      // Update active thumbnail
      const thumbnails = document.querySelectorAll('.thumbnail');
      thumbnails.forEach(thumb => thumb.classList.remove('active'));
      element.classList.add('active');
    }

    // Initialize map with precise location
    function initMap() {
      // Coordinates for Addis Ababa (example - you should use actual property coordinates)
      const propertyLocation = [9.0054, 38.7636];

      // Create map centered on property location
      const map = L.map('propertyMap').setView(propertyLocation, 13);

      // Add OpenStreetMap tiles
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
      }).addTo(map);

      // Add marker for property location
      L.marker(propertyLocation)
        .addTo(map)
        .bindPopup('<?= addslashes($property['title']) ?>')
        .openPopup();
    }

    // Toggle bookmark function
    function toggleBookmark() {
      <?php if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'tenant'): ?>
        window.location.href = 'Login.php?redirect=display-d.php?id=<?= $property_id ?>';
        return;
      <?php endif; ?>

      const bookmarkBtn = document.getElementById('bookmarkBtn');
      const icon = bookmarkBtn.querySelector('i');

      // Send AJAX request to save/remove bookmark
      const xhr = new XMLHttpRequest();
      xhr.open('POST', 'save_bookmark.php', true);
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

      xhr.onload = function() {
        if (this.status === 200) {
          const response = JSON.parse(this.responseText);

          if (response.success) {
            // Toggle icon based on response
            if (response.action === 'added') {
              icon.classList.remove('far');
              icon.classList.add('fas');
            } else {
              icon.classList.remove('fas');
              icon.classList.add('far');
            }
          } else {
            alert(response.message);
          }
        }
      };

      xhr.send('property_id=<?= $property_id ?>');
    }

    function togglePropertyBookmark(element, propertyId) {
      <?php if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'tenant'): ?>
        window.location.href = 'Login.php?redirect=display-d.php?id=<?= $property_id ?>';
        return;
      <?php endif; ?>

      const icon = element.querySelector('i');

      // Send AJAX request to save/remove bookmark
      const xhr = new XMLHttpRequest();
      xhr.open('POST', 'save_bookmark.php', true);
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

      xhr.onload = function() {
        if (this.status === 200) {
          const response = JSON.parse(this.responseText);

          if (response.success) {
            // Toggle icon based on response
            if (response.action === 'added') {
              icon.classList.remove('far');
              icon.classList.add('fas');
            } else {
              icon.classList.remove('fas');
              icon.classList.add('far');
            }
          } else {
            alert(response.message);
          }
        }
      };

      xhr.send('property_id=' + propertyId);
    }

    // Modal functions
    function openApplyModal() {
      document.getElementById('applyModal').style.display = 'block';
    }

    function closeApplyModal() {
      document.getElementById('applyModal').style.display = 'none';
    }

    // Close modal when clicking outside of it
    window.onclick = function(event) {
      const modal = document.getElementById('applyModal');
      if (event.target === modal) {
        closeApplyModal();
      }
    }

    // Initialize map when page loads
    document.addEventListener('DOMContentLoaded', function() {
      initMap();
    });
  </script>
</body>

</html>