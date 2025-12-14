<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// DB connection
$conn = new mysqli("localhost", "root", "", "home_rental_system");
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  try {
    // Verify homeowner is logged in
    if (!isset($_SESSION['homeowner_id'])) {
      throw new Exception("Homeowner authentication required. Please login again.");
    }

    $homeowner_id = $_SESSION['homeowner_id'];

    // Process and validate required fields
    $required = ['title', 'description', 'address', 'city', 'price', 'property_type'];
    foreach ($required as $field) {
      if (empty($_POST[$field])) {
        throw new Exception("$field is required");
      }
    }

    // Process images
    $imageData = [];
    $hasImages = false;
    for ($i = 0; $i < 4; $i++) {
      if (!empty($_FILES['images']['tmp_name'][$i])) {
        $check = getimagesize($_FILES['images']['tmp_name'][$i]);
        if ($check === false) {
          throw new Exception("File " . ($i + 1) . " is not a valid image");
        }
        $imageData[$i] = file_get_contents($_FILES['images']['tmp_name'][$i]);
        $hasImages = true;
      } else {
        $imageData[$i] = null;
      }
    }

    if (!$hasImages) {
      throw new Exception("At least one property image is required");
    }

    // Prepare statement
    $stmt = $conn->prepare("INSERT INTO properties (
            title, description, address, city, subcity, kebele,
            price, price_type, bedrooms, bathrooms, property_type,
            status, image1, image2, image3, image4, date_uploaded, homeowner_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, ?, NOW(), ?)");

    if (!$stmt) {
      throw new Exception("Prepare failed: " . $conn->error);
    }

    // Convert null values to empty strings for binding
    $subcity = $_POST['subcity'] ?? '';
    $kebele = $_POST['kebele'] ?? '';
    $bedrooms = $_POST['bedrooms'] ?? 0;
    $bathrooms = $_POST['bathrooms'] ?? 0;

    // Bind parameters
    $stmt->bind_param(
      "ssssssdssisbbbbi",
      $_POST['title'],
      $_POST['description'],
      $_POST['address'],
      $_POST['city'],
      $subcity,
      $kebele,
      $_POST['price'],
      $_POST['price_type'],
      $bedrooms,
      $bathrooms,
      $_POST['property_type'],
      $imageData[0],
      $imageData[1],
      $imageData[2],
      $imageData[3],
      $homeowner_id
    );

    // Send blob data for images
    for ($i = 0; $i < 4; $i++) {
      if ($imageData[$i] !== null) {
        $stmt->send_long_data(11 + $i, $imageData[$i]);
      }
    }

    if (!$stmt->execute()) {
      throw new Exception("Property upload failed: " . $stmt->error);
    }

    header("Location: ../post_success.html");
    exit;
  } catch (Exception $e) {
    $_SESSION['upload_error'] = $e->getMessage();
    header("Location: ../upload_property.php");
    exit;
  }
}

header("Location: ../upload_property.php");
exit;
