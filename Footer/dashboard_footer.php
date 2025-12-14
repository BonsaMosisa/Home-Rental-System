</div> <!-- End of dashboard-content -->
</div> <!-- End of main-content -->
</div> <!-- End of dashboard-container -->

<?php if (isset($additional_scripts)): ?>
  <?= $additional_scripts ?>
<?php endif; ?>

<script>
  // Toggle sidebar
  document.getElementById('menu-toggle').addEventListener('click', function() {
    document.querySelector('.dashboard-container').classList.toggle('sidebar-collapsed');
    document.querySelector('.sidebar').classList.toggle('active');
  });

  // Responsive behavior
  function checkWidth() {
    if (window.innerWidth < 768) {
      document.querySelector('.dashboard-container').classList.add('sidebar-collapsed');
    } else {
      document.querySelector('.dashboard-container').classList.remove('sidebar-collapsed');
    }
  }

  // Initial check
  checkWidth();

  // Check on resize
  window.addEventListener('resize', checkWidth);
</script>
</body>

</html>