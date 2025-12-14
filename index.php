<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Find Your Dream Home</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="CSS/index.css">
  <style>
    /* Dropdown styles */
    .dropdown {
      position: relative;
      display: inline-block;
    }

    .dropdown-menu {
      display: none;
      position: absolute;
      background-color: white;
      min-width: 130px;
      box-shadow: 0px 8px 16px 0px rgba(0, 0, 0, 0.2);
      z-index: 1;
      border-radius: 8px;
    }

    .dropdown-menu a {
      color: black;
      padding: 8px 12px;
      text-decoration: none;
      display: block;
    }

    .dropdown-menu a:hover {
      background-color: #1a237e;
      border-radius: 4px;

    }

    .dropdown-menu a:hover {
      color: #fff;
    }

    .dropdown:hover .dropdown-menu {
      display: block;
      border-radius: 8px;

    }

    .property-card {
      display: flex;
      flex-direction: column;
      height: 100%;
      /* Ensures equal height */
      overflow: hidden;
      /* Prevents content from breaking layout */
    }

    .signup-btn-1 {
      color: #fff;
      text-decoration: none;
    }

    /* .dropdown-toggle::after {
      content: "≡";
      font-size: 0.6em;
      margin-left: 5px;
    } */
  </style>
</head>

<body>
  <?php
  // Start session if not already started
  if (session_status() === PHP_SESSION_NONE) {
    session_start();
  }
  ?>
  <header class="main-header">
    <div class="container">
      <div class="logo">
        <i class="fas fa-home"></i>
        <span>Home Rental System</span>
      </div>
      <nav class="main-nav">
        <ul>
          <li><a href="#" class="active">Buy</a></li>
          <li><a href="#">Home </a></li>
          <li><a href="#">New</a></li>
          <li><a href="#">About</a></li>
        </ul>
      </nav>
      <div class="auth-buttons">
        <div class="dropdown">
          <button class="btn btn-outline dropdown-toggle" type="button" id="loginDropdown" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            Login
          </button>
          <div class="dropdown-menu" aria-labelledby="loginDropdown">
            <a class="dropdown-item" href="Login.php">Tenant/Owner Login</a>
            <a class="dropdown-item" href="Dashboard/admin_login.php">Admin Login</a>
            <a class="dropdown-item" href="Dashboard/police_login.php">Police Login</a>
          </div>
        </div>
        <button class="btn btn-primary">
          <a class="signup-btn-1" href="registeration.php">
            Sign Up
          </a>
        </button>
      </div>
    </div>
  </header>

  <div class="search-bar">
    <div class="container">
      <div class="search-container">
        <div class="search-input">
          <i class="fas fa-search"></i>
          <input type="text" placeholder="Search by location, property type, or keyword...">
        </div>
        <button class="btn btn-primary">Search</button>
      </div>
    </div>
  </div>

  <main class="container main-content">
    <!-- Filter Sidebar -->
    <aside class="filter-sidebar">
      <div class="filter-header">
        <h3>Filters</h3>
        <button class="btn-reset">Reset All</button>
      </div>

      <div class="filter-section">
        <h4>Property Type</h4>
        <div class="filter-options">
          <label class="filter-checkbox">
            <input type="checkbox" checked> Apartment
          </label>
          <label class="filter-checkbox">
            <input type="checkbox"> House
          </label>
          <label class="filter-checkbox">
            <input type="checkbox"> Villa
          </label>
          <label class="filter-checkbox">
            <input type="checkbox"> Condo
          </label>
          <label class="filter-checkbox">
            <input type="checkbox"> Office
          </label>
        </div>
      </div>

      <div class="filter-section">
        <h4>Price Range</h4>
        <div class="price-range">
          <div class="range-inputs">
            <input type="number" placeholder="Min" value="5000">
            <span>to</span>
            <input type="number" placeholder="Max" value="50000">
          </div>
          <div class="range-slider">
            <input type="range" min="0" max="100000" value="5000" class="min-price">
            <input type="range" min="0" max="100000" value="50000" class="max-price">
          </div>
        </div>
      </div>

      <div class="filter-section">
        <h4>Bedrooms</h4>
        <div class="bedroom-buttons">
          <button class="btn-bedroom active">Any</button>
          <button class="btn-bedroom">1+</button>
          <button class="btn-bedroom">2+</button>
          <button class="btn-bedroom">3+</button>
          <button class="btn-bedroom">4+</button>
        </div>
      </div>


      <div class="filter-section">
        <h4>Location</h4>
        <div class="location-search">
          <i class="fas fa-map-marker-alt"></i>
          <input type="text" placeholder="Search area...">
        </div>
        <div class="popular-locations">
          <span>Bole</span>
          <span>Kazanchis</span>
          <span>Piassa</span>
          <span>Megenagna</span>
          <span>CMC</span>
        </div>
      </div>

      <button class="btn-apply-filters">Apply Filters</button>
    </aside>

    <!-- Property Listings -->
    <section class="property-listings">
      <div class="listings-header">
        <h2>Available Properties</h2>
        <div class="sort-options">
          <span>Sort by:</span>
          <select>
            <option>Newest</option>
            <option>Price: Low to High</option>
            <option>Price: High to Low</option>
            <option>Popular</option>
          </select>
        </div>
      </div>

      <div class="properties-grid">

        <?php
        // Database connection
        $host = 'localhost';
        $user = 'root'; // Replace with your database username
        $pass = ''; // Replace with your database password
        $db = 'home_rental_system';

        $conn = new mysqli($host, $user, $pass, $db);

        // Check connection
        if ($conn->connect_error) {
          die("Connection failed: " . $conn->connect_error);
        }

        // Query to fetch properties - only show active properties approved by admin
        $query = "SELECT 
            p.id, 
            p.title, 
            p.city, 
            p.subcity, 
            p.kebele, 
            p.price, 
            p.price_type, 
            p.status,
            p.image1,
            p.image2,
            p.image3,
            p.image4
          FROM properties p
          WHERE p.status = 'active'
          ORDER BY p.date_uploaded DESC
          LIMIT 6"; // Limit to 6 properties for example

        $result = $conn->query($query);

        $properties = array();

        // Get saved properties for the current tenant if logged in
        $saved_properties = [];
        if (isset($_SESSION['logged_in']) && $_SESSION['user_type'] === 'tenant') {
          $tenant_id = $_SESSION['tenant_id'];

          // Create a new connection for this query
          $conn_saved = new mysqli($host, $user, $pass, $db);

          if ($conn_saved->connect_error) {
            die("Connection failed: " . $conn_saved->connect_error);
          }

          $saved_query = "SELECT property_id FROM saved_properties WHERE tenant_id = ?";
          $saved_stmt = $conn_saved->prepare($saved_query);
          $saved_stmt->bind_param("i", $tenant_id);
          $saved_stmt->execute();
          $saved_result = $saved_stmt->get_result();

          while ($row = $saved_result->fetch_assoc()) {
            $saved_properties[] = $row['property_id'];
          }

          $conn_saved->close();
        }

        if ($result->num_rows > 0) {
          while ($row = $result->fetch_assoc()) {
            $properties[] = $row;
          }
        }
        $conn->close();
        ?>

        <!-- HTML/PHP to display properties -->
        <?php foreach ($properties as $property):
          // Format the price with commas
          $formattedPrice = number_format($property['price'], 2);

          // Determine status class
          $statusClass = strtolower($property['status']) === 'available' ? 'status-available' : 'status-pending';

          // Create location string
          $locationParts = array_filter([$property['kebele'], $property['subcity'], $property['city']]);
          $location = implode(', ', $locationParts);

          // Handle image - use first available image
          $imageSrc = 'Images/default_property.jpg'; // default image
          if (!empty($property['image1'])) {
            $imageSrc = 'data:image/jpeg;base64,' . base64_encode($property['image1']);
          } elseif (!empty($property['image2'])) {
            $imageSrc = 'data:image/jpeg;base64,' . base64_encode($property['image2']);
          } elseif (!empty($property['image3'])) {
            $imageSrc = 'data:image/jpeg;base64,' . base64_encode($property['image3']);
          } elseif (!empty($property['image4'])) {
            $imageSrc = 'data:image/jpeg;base64,' . base64_encode($property['image4']);
          }
        ?>
          <a href="display-d.php?id=<?= $property['id'] ?>" class="recommended-property">
            <button class="property-bookmark" onclick="togglePropertyBookmark(this, <?= $property['id'] ?>); event.preventDefault();">
              <i class="<?= in_array($property['id'], $saved_properties) ? 'fas' : 'far' ?> fa-bookmark"></i>
            </button>
            <div class="property-image">
              <img src="<?= $imageSrc ?>" alt="<?= htmlspecialchars($property['title']) ?>" />
              <span class="property-status <?= $statusClass ?>">
                <?= ucfirst($property['status']) ?>
              </span>
            </div>
            <div class="property-info">
              <h3 class="property-title">
                <?= htmlspecialchars($property['title']) ?>
              </h3>

              <div class="property-location">
                <i class="fas fa-map-marker-alt"></i>
                <span><?= htmlspecialchars($location) ?></span>
              </div>
              <div class="property-price">
                ETB <?= $formattedPrice ?>/month
                <span class="property-price-type"><?= ucfirst($property['price_type']) ?></span>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
        <!-- Property Card 1 -->

        <!--  -->
        <div class="pagination">
          <button class="btn-pagination active">1</button>
          <button class="btn-pagination">2</button>
          <button class="btn-pagination">3</button>
          <button class="btn-pagination">Next <i class="fas fa-chevron-right"></i></button>
        </div>
      </div>
    </section>
  </main>

  <footer class="main-footer">
    <div class="container">
      <div class="footer-content">
        <div class="footer-section">
          <h4>EthioHomes</h4>
          <p>Find your dream home with Ethiopia's leading real estate platform. We connect buyers, renters, and sellers across the country.</p>
        </div>
        <div class="footer-section">
          <h4>Quick Links</h4>
          <ul>
            <li><a href="#">Buy Property</a></li>
            <li><a href="#">Rent Property</a></li>
            <li><a href="#">List Your Property</a></li>
            <li><a href="#">Agents</a></li>
          </ul>
        </div>
        <div class="footer-section">
          <h4>Contact Us</h4>
          <ul>
            <li><i class="fas fa-phone"></i> +251 911 234 567</li>
            <li><i class="fas fa-envelope"></i> info@ethiohomes.com</li>
            <li><i class="fas fa-map-marker-alt"></i> Bole, Addis Ababa, Ethiopia</li>
          </ul>
        </div>
        <div class="footer-section">
          <h4>Follow Us</h4>
          <div class="social-icons">
            <a href="#"><i class="fab fa-facebook-f"></i></a>
            <a href="#"><i class="fab fa-twitter"></i></a>
            <a href="#"><i class="fab fa-instagram"></i></a>
            <a href="#"><i class="fab fa-linkedin-in"></i></a>
          </div>
        </div>
      </div>
      <div class="footer-bottom">
        <p>&copy; 2023 EthioHomes. All rights reserved.</p>
        <div class="footer-links">
          <a href="#">Privacy Policy</a>
          <a href="#">Terms of Service</a>
          <a href="#">Sitemap</a>
        </div>
      </div>
    </div>
  </footer>

  <script src="Javascript/script.js"></script>
  <script>
    // Add this function to handle bookmark toggling
    function togglePropertyBookmark(element, propertyId) {
      // Check if user is logged in
      <?php if (!isset($_SESSION['logged_in']) || $_SESSION['user_type'] !== 'tenant'): ?>
        window.location.href = 'Login.php?redirect=index.php';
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
  </script>
</body>

</html>