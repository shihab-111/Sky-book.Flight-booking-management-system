  </main>
  <footer class="site-footer">
    <div class="container footer-row">
      <p>SkyBook Flight Ticket Booking System</p>
      <div class="footer-links">
        <?php $footerUser = current_user(); ?>
        <?php if ($footerUser && ($footerUser['role'] ?? '') === 'admin' && strtolower((string)($footerUser['email'] ?? '')) === 'admin@skybook.com'): ?>
          <a href="admin.php">Admin Dashboard</a>
        <?php else: ?>
          <a href="login.php?redirect=admin.php">Admin Login</a>
        <?php endif; ?>
      </div>
    </div>
  </footer>
</body>
</html>
