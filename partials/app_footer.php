</main>

<footer class="site-footer">
  <div class="site-footer__inner">
    <span><?= e(APP_NAME) ?> e-commerce prototype &middot; TMF3973 Web Application Development, Group G03, UNIMAS</span>
    <span>
      Payments are simulated (C-01).
      <?php if (is_logged_in()): ?>
        &middot; Session ends after <?= (int) floor(SESSION_IDLE_MAX / 60) ?> min of inactivity
      <?php endif; ?>
    </span>
  </div>
</footer>

<script src="<?= e(BASE_URL) ?>/assets/js/validate.js" defer></script>
</body>
</html>
