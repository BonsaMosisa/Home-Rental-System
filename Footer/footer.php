<!-- Footer starts here -->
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
          <li><a href="properties.php">Browse Properties</a></li>
          <li><a href="signup.php">Register</a></li>
          <li><a href="Login.php">Login</a></li>
          <li><a href="contact.php">Contact Us</a></li>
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
      <p>&copy; <?= date('Y') ?> EthioHomes. All rights reserved.</p>
      <div class="footer-links">
        <a href="privacy.php">Privacy Policy</a>
        <a href="terms.php">Terms of Service</a>
        <a href="sitemap.php">Sitemap</a>
      </div>
    </div>
  </div>
</footer>

<?php if (isset($additional_scripts)): ?>
  <?= $additional_scripts ?>
<?php endif; ?>

<script>
  // Common JavaScript functionality
  document.addEventListener('DOMContentLoaded', function() {
    // Add any common JavaScript functionality here
  });
</script>
</body>

</html>