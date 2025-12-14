<?php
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
  $type = isset($_POST["t-first-name"]) ? "tenant" : "homeowner";

  // Common fields
  $first_name = $_POST[$type === "tenant" ? "t-first-name" : "h-first-name"];
  $last_name = $_POST[$type === "tenant" ? "t-last-name" : "h-last-name"];
  $dob = $_POST[$type === "tenant" ? "t-dob" : "h-dob"];
  $gender = $_POST[$type === "tenant" ? "t-gender" : "h-gender"];
  $phone = $_POST[$type === "tenant" ? "t-phone" : "h-phone"];
  $email = $_POST[$type === "tenant" ? "t-email" : "h-email"];
  $id_type = $_POST[$type === "tenant" ? "t-id-type" : "h-id-type"];
  $id_number = $_POST[$type === "tenant" ? "t-id-number" : "h-id-number"];
  $region = $_POST[$type === "tenant" ? "t-region" : "h-region"];
  $city = $_POST[$type === "tenant" ? "t-city" : "h-city"];
  $subcity = $_POST[$type === "tenant" ? "t-subcity" : "h-subcity"] ?? null;
  $kebele = $_POST[$type === "tenant" ? "t-kebele" : "h-kebele"] ?? null;
  $detailed_address = $_POST[$type === "tenant" ? "t-address" : "h-address"];
  $password = password_hash($_POST[$type === "tenant" ? "t-password" : "h-password"], PASSWORD_BCRYPT);

  // Process file uploads as binary data
  $id_front = processFileUpload($_FILES[$type === "tenant" ? "t-id-front" : "h-id-front"]);
  $id_back = processFileUpload($_FILES[$type === "tenant" ? "t-id-back" : "h-id-back"]);
  $photo = processFileUpload($_FILES[$type === "tenant" ? "t-photo" : "h-photo"]);

  if ($type === "tenant") {
    // Tenant-specific fields
    $budget = $_POST["t-budget"];
    $room_type = $_POST["t-room-type"];
    $preferred_locations = $_POST["t-preferred-locations"] ?? null;
    $occupation = $_POST["t-occupation"];

    // Insert tenant data
    $stmt = $conn->prepare("INSERT INTO tenants (first_name, last_name, dob, gender, phone, email, id_type, id_number, id_front, id_back, photo, region, city, subcity, kebele, detailed_address, budget, room_type, preferred_locations, occupation, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    // Bind parameters - note the 'b' for blob types
    $null = null;
    $stmt->bind_param(
      "sssssssssbbssssssssss",
      $first_name,
      $last_name,
      $dob,
      $gender,
      $phone,
      $email,
      $id_type,
      $id_number,
      $id_front,
      $id_back,
      $photo,
      $region,
      $city,
      $subcity,
      $kebele,
      $detailed_address,
      $budget,
      $room_type,
      $preferred_locations,
      $occupation,
      $password
    );

    // Send long data for blobs
    if ($id_front !== null) $stmt->send_long_data(8, $id_front);
    if ($id_back !== null) $stmt->send_long_data(9, $id_back);
    if ($photo !== null) $stmt->send_long_data(10, $photo);

    if ($stmt->execute()) {
      echo "Tenant registration successful!";
      header("Location:../success.php");
    } else {
      echo "Error: " . $stmt->error;
    }
    $stmt->close();
  } elseif ($type === "homeowner") {
    // Homeowner-specific fields
    $ownership_proof = $_POST["h-ownership-proof"];
    $ownership_doc = processFileUpload($_FILES["h-ownership-doc"]);

    // Insert homeowner data
    $stmt = $conn->prepare("INSERT INTO homeowners (first_name, last_name, dob, gender, phone, email, id_type, id_number, id_front, id_back, photo, ownership_proof, ownership_doc, region, city, subcity, kebele, detailed_address, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    // Bind parameters
    $null = null;
    $stmt->bind_param(
      "sssssssssbbssssssss",
      $first_name,
      $last_name,
      $dob,
      $gender,
      $phone,
      $email,
      $id_type,
      $id_number,
      $id_front,
      $id_back,
      $photo,
      $ownership_proof,
      $ownership_doc,
      $region,
      $city,
      $subcity,
      $kebele,
      $detailed_address,
      $password
    );

    // Send long data for blobs
    if ($id_front !== null) $stmt->send_long_data(8, $id_front);
    if ($id_back !== null) $stmt->send_long_data(9, $id_back);
    if ($photo !== null) $stmt->send_long_data(10, $photo);
    if ($ownership_doc !== null) $stmt->send_long_data(12, $ownership_doc);

    if ($stmt->execute()) {
      echo "Homeowner registration successful!";
      header("Location:../success.php");
    } else {
      echo "Error: " . $stmt->error;
    }
    $stmt->close();
  }
}

// Function to process file uploads as binary data
function processFileUpload($file)
{
  if ($file["error"] === UPLOAD_ERR_OK) {
    return file_get_contents($file["tmp_name"]);
  }
  return null;
}

$conn->close();
