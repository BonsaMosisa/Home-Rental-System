<?php
session_start();

// Check if user is logged in and is a tenant
if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'tenant') {
  echo json_encode([
    'success' => false,
    'message' => 'You must be logged in as a tenant to save properties'
  ]);
  exit();
}

// Check if property_id is provided
if (!isset($_POST['property_id']) || empty($_POST['property_id'])) {
  echo json_encode([
    'success' => false,
    'message' => 'Property ID is required'
  ]);
  exit();
}

// Database connection
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'home_rental_system';

$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
  echo json_encode([
    'success' => false,
    'message' => 'Database connection failed'
  ]);
  exit();
}

$tenant_id = $_SESSION['tenant_id'];
$property_id = intval($_POST['property_id']);

// Check if property exists
$check_property = $conn->prepare("SELECT id FROM properties WHERE id = ?");
$check_property->bind_param("i", $property_id);
$check_property->execute();
$property_result = $check_property->get_result();

if ($property_result->num_rows === 0) {
  echo json_encode([
    'success' => false,
    'message' => 'Property not found'
  ]);
  exit();
}

// Check if property is already saved
$check_saved = $conn->prepare("SELECT id FROM saved_properties WHERE tenant_id = ? AND property_id = ?");
$check_saved->bind_param("ii", $tenant_id, $property_id);
$check_saved->execute();
$saved_result = $check_saved->get_result();

if ($saved_result->num_rows > 0) {
  // Property is already saved, so remove it
  $delete = $conn->prepare("DELETE FROM saved_properties WHERE tenant_id = ? AND property_id = ?");
  $delete->bind_param("ii", $tenant_id, $property_id);

  if ($delete->execute()) {
    echo json_encode([
      'success' => true,
      'action' => 'removed',
      'message' => 'Property removed from saved list'
    ]);
  } else {
    echo json_encode([
      'success' => false,
      'message' => 'Failed to remove property from saved list'
    ]);
  }
} else {
  // Property is not saved, so add it
  $insert = $conn->prepare("INSERT INTO saved_properties (tenant_id, property_id, saved_at) VALUES (?, ?, NOW())");
  $insert->bind_param("ii", $tenant_id, $property_id);

  if ($insert->execute()) {
    echo json_encode([
      'success' => true,
      'action' => 'added',
      'message' => 'Property added to saved list'
    ]);
  } else {
    echo json_encode([
      'success' => false,
      'message' => 'Failed to add property to saved list'
    ]);
  }
}

$conn->close();
