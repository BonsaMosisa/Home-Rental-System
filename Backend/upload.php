<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection
$host = "localhost";
$username = "root";
$password = "";
$dbname = "home_rental_system";

$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  // Check which form was submitted
  if (!isset($_POST['form_type'])) {
    die("Form type not specified");
  }

  $type = $_POST['form_type']; // Should be 'tenant' or 'homeowner'

  // Validate form type
  if (!in_array($type, ['tenant', 'homeowner'])) {
    die("Invalid form type");
  }

  // Common fields - with basic validation
  $requiredFields = [
    'first_name' => $_POST[$type === "tenant" ? "t-first-name" : "h-first-name"] ?? null,
    'last_name' => $_POST[$type === "tenant" ? "t-last-name" : "h-last-name"] ?? null,
    'dob' => $_POST[$type === "tenant" ? "t-dob" : "h-dob"] ?? null,
    'gender' => $_POST[$type === "tenant" ? "t-gender" : "h-gender"] ?? null,
    'phone' => $_POST[$type === "tenant" ? "t-phone" : "h-phone"] ?? null,
    'email' => filter_var($_POST[$type === "tenant" ? "t-email" : "h-email"] ?? null, FILTER_VALIDATE_EMAIL),
    'id_type' => $_POST[$type === "tenant" ? "t-id-type" : "h-id-type"] ?? null,
    'id_number' => $_POST[$type === "tenant" ? "t-id-number" : "h-id-number"] ?? null,
    'region' => $_POST[$type === "tenant" ? "t-region" : "h-region"] ?? null,
    'city' => $_POST[$type === "tenant" ? "t-city" : "h-city"] ?? null,
    'detailed_address' => $_POST[$type === "tenant" ? "t-address" : "h-address"] ?? null,
    'password' => $_POST[$type === "tenant" ? "t-password" : "h-password"] ?? null,
    'confirm_password' => $_POST[$type === "tenant" ? "t-confirm-password" : "h-confirm-password"] ?? null
  ];

  // Check required fields
  foreach ($requiredFields as $field => $value) {
    if (empty($value)) {
      die("Missing required field: " . $field);
    }
  }

  // Validate email
  if ($requiredFields['email'] === false) {
    die("Invalid email address");
  }

  // Validate password match
  if ($requiredFields['password'] !== $requiredFields['confirm_password']) {
    die("Passwords do not match");
  }

  // Hash password
  $password_hash = password_hash($requiredFields['password'], PASSWORD_BCRYPT);
  if ($password_hash === false) {
    die("Password hashing failed");
  }

  // Optional fields
  $subcity = $_POST[$type === "tenant" ? "t-subcity" : "h-subcity"] ?? null;
  $kebele = $_POST[$type === "tenant" ? "t-kebele" : "h-kebele"] ?? null;

  // File uploads with error handling
  try {
    $id_front = uploadFile($_FILES[$type === "tenant" ? "t-id-front" : "h-id-front"], "uploads/id_documents/");
    $id_back = uploadFile($_FILES[$type === "tenant" ? "t-id-back" : "h-id-back"], "uploads/id_documents/");
    $photo = uploadFile($_FILES[$type === "tenant" ? "t-photo" : "h-photo"], "uploads/photos/");

    if ($type === "homeowner") {
      $ownership_doc = uploadFile($_FILES["h-ownership-doc"], "uploads/ownership_documents/");
      if (!$ownership_doc) {
        die("Ownership document upload failed");
      }
    }
  } catch (Exception $e) {
    die("File upload error: " . $e->getMessage());
  }

  if ($type === "tenant") {
    // Tenant-specific fields
    $budget = $_POST["t-budget"] ?? null;
    $room_type = $_POST["t-room-type"] ?? null;
    $preferred_locations = $_POST["t-preferred-locations"] ?? null;
    $occupation = $_POST["t-occupation"] ?? null;

    // Insert tenant data
    $stmt = $conn->prepare("INSERT INTO tenants (first_name, last_name, dob, gender, phone, email, id_type, id_number, id_front, id_back, photo, region, city, subcity, kebele, detailed_address, budget, room_type, preferred_locations, occupation, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param(
      "ssssssssssssssssssss",
      $requiredFields['first_name'],
      $requiredFields['last_name'],
      $requiredFields['dob'],
      $requiredFields['gender'],
      $requiredFields['phone'],
      $requiredFields['email'],
      $requiredFields['id_type'],
      $requiredFields['id_number'],
      $id_front,
      $id_back,
      $photo,
      $requiredFields['region'],
      $requiredFields['city'],
      $subcity,
      $kebele,
      $requiredFields['detailed_address'],
      $budget,
      $room_type,
      $preferred_locations,
      $occupation,
      $password_hash
    );
  } else {
    // Homeowner-specific fields
    $ownership_proof = $_POST["h-ownership-proof"] ?? null;

    // Insert homeowner data
    $stmt = $conn->prepare("INSERT INTO homeowners (first_name, last_name, dob, gender, phone, email, id_type, id_number, id_front, id_back, photo, ownership_proof, ownership_doc, region, city, subcity, kebele, detailed_address, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param(
      "sssssssssssssssssss",
      $requiredFields['first_name'],
      $requiredFields['last_name'],
      $requiredFields['dob'],
      $requiredFields['gender'],
      $requiredFields['phone'],
      $requiredFields['email'],
      $requiredFields['id_type'],
      $requiredFields['id_number'],
      $id_front,
      $id_back,
      $photo,
      $ownership_proof,
      $ownership_doc,
      $requiredFields['region'],
      $requiredFields['city'],
      $subcity,
      $kebele,
      $requiredFields['detailed_address'],
      $password_hash
    );
  }

  if ($stmt->execute()) {
    // Successful registration
    header("Location: success.php?type=" . urlencode($type));
    exit();
  } else {
    die("Database error: " . $stmt->error);
  }

  $stmt->close();
}

// Improved file upload function
function uploadFile($file, $uploadDir)
{
  if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
    return null;
  }

  // Check for upload errors
  if ($file['error'] !== UPLOAD_ERR_OK) {
    throw new Exception("File upload error: " . $file['error']);
  }

  // Validate file size (5MB max)
  if ($file['size'] > 5 * 1024 * 1024) {
    throw new Exception("File too large (max 5MB)");
  }

  // Validate file type
  $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
  $fileType = mime_content_type($file['tmp_name']);
  if (!in_array($fileType, $allowedTypes)) {
    throw new Exception("Invalid file type. Only JPG, PNG, and PDF are allowed");
  }

  // Create upload directory if it doesn't exist
  if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true)) {
      throw new Exception("Failed to create upload directory");
    }
  }

  // Generate unique filename
  $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
  $filename = uniqid() . '.' . $extension;
  $destination = $uploadDir . $filename;

  // Move the file
  if (!move_uploaded_file($file['tmp_name'], $destination)) {
    throw new Exception("Failed to move uploaded file");
  }

  return $destination;
}

$conn->close();
