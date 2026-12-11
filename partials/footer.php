</main>

<footer class="site-footer">
  <div class="shell shell--footer">
    <p>
      <?= e(APP_NAME) ?> e-commerce prototype &middot; TMF3973 Web Application
      Development, Group G03, UNIMAS. Payments are simulated (C-01).
    </p>
    <?php if (is_logged_in()): ?>
      <p class="muted">
        Session ends after <?= (int) floor(SESSION_IDLE_MAX / 60) ?> minutes of inactivity.
      </p>
    <?php endif; ?>
  </div>
</footer>

<script src="<?= e(BASE_URL) ?>/assets/js/validate.js" defer></script>
</body>
</html>
