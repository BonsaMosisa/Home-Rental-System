<?php
session_start();

// Check if user is logged in as tenant
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['user_type'] !== 'tenant') {
  header("Location: ../login.php");
  exit();
}

// Database connection
$host = 'localhost';
$dbname = 'home_rental_system';
$username = 'root';
$password = '';
$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
  die("Database connection failed: " . $conn->connect_error);
}

// Handle rental request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['property_id'])) {
  $propertyId = (int)$_POST['property_id'];
  $tenantId = (int)$_SESSION['user_id'];
  $message = $conn->real_escape_string(trim($_POST['message'] ?? ''));
  $requestDate = date('Y-m-d H:i:s');

  // Check if property exists
  $stmt = $conn->prepare("SELECT id FROM properties WHERE id = ?");
  $stmt->bind_param("i", $propertyId);
  $stmt->execute();
  $result = $stmt->get_result();

  if ($result->num_rows === 1) {
    // Insert rental request
    $insertStmt = $conn->prepare("INSERT INTO rental_requests (property_id, tenant_id, message, request_date, status) VALUES (?, ?, ?, ?, 'pending')");
    $insertStmt->bind_param("iiss", $propertyId, $tenantId, $message, $requestDate);

    if ($insertStmt->execute()) {
      $successMsg = "Rental request sent successfully!";
    } else {
      $errorMsg = "Failed to send rental request. Please try again.";
    }
  } else {
    $errorMsg = "Property not found!";
  }
}

// Get saved properties for this tenant
$tenantId = (int)$_SESSION['user_id'];
$savedProperties = [];
$stmt = $conn->prepare("
    SELECT p.* 
    FROM properties p
    JOIN saved_properties sp ON p.id = sp.property_id
    WHERE sp.tenant_id = ?
");
$stmt->bind_param("i", $tenantId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
  $savedProperties[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tenant Dashboard</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      background-color: #f8f9fa;
      padding-top: 20px;
    }

    .dashboard-header {
      background-color: #4a6bff;
      color: white;
      padding: 20px;
      border-radius: 5px;
      margin-bottom: 30px;
    }

    .property-card {
      margin-bottom: 20px;
      transition: transform 0.3s;
    }

    .property-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
    }

    .property-image {
      height: 200px;
      object-fit: cover;
    }

    .request-form {
      display: none;
      margin-top: 15px;
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="dashboard-header">
      <div class="row">
        <div class="col-md-8">
          <h2>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?></h2>
          <p class="mb-0">Tenant Dashboard</p>
        </div>
        <div class="col-md-4 text-end">
          <a href="logout.php" class="btn btn-light">Logout</a>
        </div>
      </div>
    </div>

    <?php if (isset($successMsg)): ?>
      <div class="alert alert-success"><?php echo $successMsg; ?></div>
    <?php endif; ?>
    <?php if (isset($errorMsg)): ?>
      <div class="alert alert-danger"><?php echo $errorMsg; ?></div>
    <?php endif; ?>

    <div class="row mb-4">
      <div class="col-12">
        <div class="card">
          <div class="card-header">
            <h4 class="mb-0">Saved Properties</h4>
          </div>
          <div class="card-body">
            <?php if (empty($savedProperties)): ?>
              <p class="text-muted">You haven't saved any properties yet.</p>
            <?php else: ?>
              <div class="row">
                <?php foreach ($savedProperties as $property): ?>
                  <div class="col-md-6 col-lg-4">
                    <div class="card property-card">
                      <?php if (!empty($property['image1'])): ?>
                        <img src="data:image/jpeg;base64,<?php echo base64_encode($property['image1']); ?>" class="card-img-top property-image" alt="Property Image">
                      <?php else: ?>
                        <img src="https://via.placeholder.com/300x200?text=No+Image" class="card-img-top property-image" alt="No Image">
                      <?php endif; ?>
                      <div class="card-body">
                        <h5 class="card-title"><?php echo htmlspecialchars($property['title']); ?></h5>
                        <p class="card-text">
                          <strong>Price:</strong> $<?php echo number_format($property['price'], 2); ?><br>
                          <strong>Type:</strong> <?php echo ucfirst($property['property_type']); ?><br>
                          <strong>Bedrooms:</strong> <?php echo $property['bedrooms']; ?><br>
                          <strong>Location:</strong> <?php echo htmlspecialchars($property['city']); ?>
                        </p>
                        <button class="btn btn-primary btn-sm request-btn" data-property-id="<?php echo $property['id']; ?>">
                          Send Rental Request
                        </button>

                        <div class="request-form" id="request-form-<?php echo $property['id']; ?>">
                          <form method="post" action="">
                            <input type="hidden" name="property_id" value="<?php echo $property['id']; ?>">
                            <div class="mb-3">
                              <label for="message-<?php echo $property['id']; ?>" class="form-label">Message to Homeowner</label>
                              <textarea class="form-control" id="message-<?php echo $property['id']; ?>" name="message" rows="3" required></textarea>
                            </div>
                            <button type="submit" class="btn btn-success btn-sm">Submit Request</button>
                          </form>
                        </div>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Show request form when button is clicked
    document.querySelectorAll('.request-btn').forEach(button => {
      button.addEventListener('click', function() {
        const propertyId = this.getAttribute('data-property-id');
        const form = document.getElementById(`request-form-${propertyId}`);

        // Toggle form visibility
        if (form.style.display === 'block') {
          form.style.display = 'none';
          this.textContent = 'Send Rental Request';
        } else {
          // Hide all other forms first
          document.querySelectorAll('.request-form').forEach(f => {
            f.style.display = 'none';
            const btn = f.parentElement.querySelector('.request-btn');
            if (btn) btn.textContent = 'Send Rental Request';
          });

          // Show this form
          form.style.display = 'block';
          this.textContent = 'Cancel Request';
        }
      });
    });
  </script>
</body>

</html>