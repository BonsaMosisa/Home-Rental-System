<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if the user is logged in as police
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'police') {
  echo "<div class='alert alert-danger'><i class='fas fa-exclamation-circle'></i> Unauthorized access.</div>";
  exit();
}

// Check if tenant_id is provided
if (!isset($_GET['tenant_id']) || !is_numeric($_GET['tenant_id'])) {
  echo "<div class='alert alert-danger'><i class='fas fa-exclamation-circle'></i> Invalid tenant ID.</div>";
  exit();
}

$tenant_id = $_GET['tenant_id'];
$request_id = isset($_GET['request_id']) ? $_GET['request_id'] : 0;

// Database connection
$hostname = "localhost";
$username = "root";
$password = "";
$database = "home_rental_system";

// Create connection
$conn = new mysqli($hostname, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
  echo "<div class='alert alert-danger'><i class='fas fa-exclamation-circle'></i> Connection failed: " . $conn->connect_error . "</div>";
  exit();
}

// Set charset to ensure proper encoding
$conn->set_charset("utf8mb4");

// Get tenant details
$query = "SELECT t.*, r.id as request_id, r.message as request_message, r.request_date, 
          p.title as property_title, p.address as property_address, p.city as property_city, 
          h.first_name as homeowner_first_name, h.last_name as homeowner_last_name, h.phone as homeowner_phone, h.email as homeowner_email
          FROM tenants t
          LEFT JOIN rental_requests r ON t.tenant_id = r.tenant_id
          LEFT JOIN properties p ON r.property_id = p.id
          LEFT JOIN homeowners h ON p.homeowner_id = h.homeowner_id
          WHERE t.tenant_id = ? AND (r.id = ? OR ? = 0)";

$stmt = $conn->prepare($query);
$stmt->bind_param("iii", $tenant_id, $request_id, $request_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
  echo "<div class='alert alert-danger'><i class='fas fa-exclamation-circle'></i> Tenant not found.</div>";
  exit();
}

$tenant = $result->fetch_assoc();

// Check for criminal records
$criminal_query = "SELECT * FROM criminal_records WHERE tenant_id = ? ORDER BY date_reported DESC";
$criminal_stmt = $conn->prepare($criminal_query);
$criminal_stmt->bind_param("i", $tenant_id);
$criminal_stmt->execute();
$criminal_result = $criminal_stmt->get_result();
$criminal_records = [];

while ($record = $criminal_result->fetch_assoc()) {
  $criminal_records[] = $record;
}

// Function to convert BLOB to base64 image
function blobToImage($blob, $default = '')
{
  if ($blob) {
    return 'data:image/jpeg;base64,' . base64_encode($blob);
  }
  return $default;
}

// Format date of birth
$dob = new DateTime($tenant['dob']);
$now = new DateTime();
$age = $now->diff($dob)->y;

// Get tenant photo
$photo = blobToImage($tenant['photo'], 'https://via.placeholder.com/150?text=No+Photo');

// Get ID documents
$id_front = blobToImage($tenant['id_front'], 'https://via.placeholder.com/300x200?text=No+ID+Front');
$id_back = blobToImage($tenant['id_back'], 'https://via.placeholder.com/300x200?text=No+ID+Back');
?>

<div class="tenant-details">
  <div class="tenant-photo">
    <img src="<?= $photo ?>" alt="Tenant Photo">
    <h3><?= htmlspecialchars($tenant['first_name'] . ' ' . $tenant['last_name']) ?></h3>
  </div>

  <div class="detail-item">
    <label>Date of Birth</label>
    <p><?= htmlspecialchars($dob->format('M d, Y')) ?> (<?= $age ?> years)</p>
  </div>

  <div class="detail-item">
    <label>Gender</label>
    <p><?= htmlspecialchars(ucfirst($tenant['gender'])) ?></p>
  </div>

  <div class="detail-item">
    <label>ID Type</label>
    <p><?= htmlspecialchars(ucfirst($tenant['id_type'])) ?></p>
  </div>

  <div class="detail-item">
    <label>ID Number</label>
    <p><?= htmlspecialchars($tenant['id_number']) ?></p>
  </div>

  <div class="detail-item">
    <label>Phone</label>
    <p><?= htmlspecialchars($tenant['phone']) ?></p>
  </div>

  <div class="detail-item">
    <label>Email</label>
    <p><?= htmlspecialchars($tenant['email']) ?></p>
  </div>

  <div class="detail-item">
    <label>Address</label>
    <p><?= htmlspecialchars($tenant['detailed_address'] . ', ' . $tenant['kebele'] . ', ' . $tenant['subcity'] . ', ' . $tenant['city'] . ', ' . $tenant['region']) ?></p>
  </div>

  <div class="detail-item">
    <label>Occupation</label>
    <p><?= htmlspecialchars($tenant['occupation']) ?></p>
  </div>

  <div class="detail-item">
    <label>Budget</label>
    <p><?= htmlspecialchars(number_format($tenant['budget'], 2)) ?></p>
  </div>

  <div class="detail-item">
    <label>Preferred Room Type</label>
    <p><?= htmlspecialchars($tenant['room_type']) ?></p>
  </div>

  <div class="id-documents">
    <h4>Identification Documents</h4>
    <div class="document-images">
      <div>
        <p><strong>ID Front</strong></p>
        <img src="<?= $id_front ?>" alt="ID Front">
      </div>
      <div>
        <p><strong>ID Back</strong></p>
        <img src="<?= $id_back ?>" alt="ID Back">
      </div>
    </div>
  </div>

  <?php if ($request_id > 0 && isset($tenant['property_title'])): ?>
    <div class="detail-item" style="grid-column: 1 / -1;">
      <h4>Rental Request Details</h4>
      <div style="margin-top: 10px;">
        <div class="detail-item">
          <label>Property</label>
          <p><?= htmlspecialchars($tenant['property_title']) ?></p>
        </div>
        <div class="detail-item">
          <label>Property Address</label>
          <p><?= htmlspecialchars($tenant['property_address'] . ', ' . $tenant['property_city']) ?></p>
        </div>
        <div class="detail-item">
          <label>Homeowner</label>
          <p><?= htmlspecialchars($tenant['homeowner_first_name'] . ' ' . $tenant['homeowner_last_name']) ?></p>
        </div>
        <div class="detail-item">
          <label>Homeowner Contact</label>
          <p>Phone: <?= htmlspecialchars($tenant['homeowner_phone']) ?><br>
            Email: <?= htmlspecialchars($tenant['homeowner_email']) ?></p>
        </div>
        <div class="detail-item">
          <label>Request Date</label>
          <p><?= htmlspecialchars(date('M d, Y H:i', strtotime($tenant['request_date']))) ?></p>
        </div>
        <?php if (!empty($tenant['request_message'])): ?>
          <div class="detail-item">
            <label>Request Message</label>
            <p><?= htmlspecialchars($tenant['request_message']) ?></p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if (count($criminal_records) > 0): ?>
    <div class="criminal-check-result" style="background-color: rgba(220, 53, 69, 0.1); color: #dc3545;">
      <h4><i class="fas fa-exclamation-triangle"></i> Criminal Records Found</h4>
      <p>This tenant has <?= count($criminal_records) ?> criminal record(s) in the system:</p>
      <ul style="margin-top: 10px;">
        <?php foreach ($criminal_records as $record): ?>
          <li>
            <strong>Case #<?= htmlspecialchars($record['case_number']) ?></strong> (<?= htmlspecialchars(date('M d, Y', strtotime($record['date_reported']))) ?>)<br>
            Status: <span style="font-weight: bold;"><?= htmlspecialchars(ucfirst($record['status'])) ?></span><br>
            <?= htmlspecialchars($record['description']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php else: ?>
    <div class="criminal-check-result" style="background-color: rgba(40, 167, 69, 0.1); color: #28a745;">
      <h4><i class="fas fa-check-circle"></i> No Criminal Records</h4>
      <p>No criminal records found for this tenant in the system.</p>
    </div>
  <?php endif; ?>

  <div class="form-actions" style="grid-column: 1 / -1; margin-top: 20px;">
    <?php if ($request_id > 0): ?>
      <button type="button" class="cancel-btn" onclick="closeModal('tenantDetailsModal')">Close</button>
      <button type="button" class="submit-btn" style="background-color: #28a745;" onclick="verifyTenant(<?= $request_id ?>, <?= $tenant_id ?>, 'verified')">
        <i class="fas fa-check"></i> Approve Verification
      </button>
      <button type="button" class="submit-btn" style="background-color: #dc3545;" onclick="verifyTenant(<?= $request_id ?>, <?= $tenant_id ?>, 'rejected')">
        <i class="fas fa-times"></i> Reject Verification
      </button>
    <?php else: ?>
      <button type="button" class="cancel-btn" onclick="closeModal('tenantDetailsModal')">Close</button>
    <?php endif; ?>
  </div>
</div>