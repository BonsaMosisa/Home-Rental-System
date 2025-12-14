<?php
session_start();

// Show all errors on screen
error_reporting(E_ALL);
ini_set('display_errors', 1);

// DB connection
$host = "localhost";
$username = "root";
$password = "";
$dbname = "home_rental_system";

$conn = new mysqli($host, $username, $password, $dbname);
if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  try {
    if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'homeowner') {
      throw new Exception("Homeowner not logged in.");
    }

    $homeowner_id = $_SESSION['homeowner_id'];

    // Gather form data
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

    // Validate and process images
    $imageData = [];
    $imageErrors = [];

    for ($i = 0; $i < 4; $i++) {
      if (
        !isset($_FILES['images']['tmp_name'][$i]) ||
        !file_exists($_FILES['images']['tmp_name'][$i]) ||
        $_FILES['images']['error'][$i] !== UPLOAD_ERR_OK
      ) {
        $imageErrors[] = "Image " . ($i + 1) . " upload failed or not provided";
        $imageData[$i] = null;
        continue;
      }

      // Verify it's an actual image
      $check = getimagesize($_FILES['images']['tmp_name'][$i]);
      if ($check === false) {
        $imageErrors[] = "File " . ($i + 1) . " is not a valid image";
        $imageData[$i] = null;
        continue;
      }

      // Read image file
      $imageData[$i] = file_get_contents($_FILES['images']['tmp_name'][$i]);
      if ($imageData[$i] === false) {
        $imageErrors[] = "Could not read image " . ($i + 1);
        $imageData[$i] = null;
      }
    }

    if (!empty($imageErrors)) {
      throw new Exception("Image errors: " . implode(", ", $imageErrors));
    }

    // Prepare statement
    $stmt = $conn->prepare("
      INSERT INTO properties (
        title, description, address, city, subcity, kebele,
        price, price_type, bedrooms, bathrooms, property_type,
        status, image1, image2, image3, image4, date_uploaded, homeowner_id
      ) VALUES (
        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
        'pending', ?, ?, ?, ?, NOW(), ?
      )
    ");

    if (!$stmt) {
      throw new Exception("Prepare failed: " . $conn->error);
    }

    // Bind parameters - note the types: s=string, i=integer, b=blob
    $stmt->bind_param(
      "ssssssdssisbbbbi",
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
      $imageData[0],
      $imageData[1],
      $imageData[2],
      $imageData[3],
      $homeowner_id
    );

    // For LONGBLOB data, we need to use send_long_data for each image
    $null = null;
    for ($i = 0; $i < 4; $i++) {
      if ($imageData[$i] !== null) {
        $stmt->send_long_data(11 + $i, $imageData[$i]);
      }
    }

    // Execute
    if ($stmt->execute()) {
      header("Location: ../post_success.html");
      exit;
    } else {
      throw new Exception("Execute failed: " . $stmt->error);
    }
  } catch (Exception $e) {
    echo "<h3>Error: " . $e->getMessage() . "</h3>";
    if (isset($conn->error)) {
      echo "<p>Database error: " . $conn->error . "</p>";
    }
  }
}

$conn->close();
