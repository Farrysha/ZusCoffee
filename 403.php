<?php
/**
 * 403 page. Reached through deny() in includes/rbac.php, which has already
 * written the attempt to auth_audit_log, and also served by Apache for a
 * forbidden path.
 */
declare(strict_types=1);
if (!function_exists('e')) {
    require_once __DIR__ . '/includes/bootstrap.php';
}
http_response_code(403);

$needed    = (string) ($GLOBALS['denied_requirement'] ?? '');
$pageTitle = 'Access denied';
require __DIR__ . '/partials/app_header.php';
?>
<section class="card u-narrow-lg">
  <p class="stat__icon stat__icon--warn u-icon-center"><?= icon('shield', '', 22) ?></p>
  <p class="kicker">Error 403</p>
  <h1 class="display">Access denied</h1>
  <p>
    Your account does not have permission to open that page. You are signed in as
    <span class="chip chip--<?= e(current_role()) ?>"><?= e(role_label(current_role())) ?></span>.
  </p>
  <?php if ($needed !== '' && APP_ENV !== 'production'): ?>
    <p class="small muted">Required: <code><?= e($needed) ?></code> &mdash; shown in development only.</p>
  <?php endif; ?>
  <p class="small muted">This attempt was recorded in the system access log.</p>
  <div class="actions u-center">
    <a class="btn btn--primary" href="<?= e(BASE_URL) ?>/<?= e(role_home(current_role())) ?>">Back to my dashboard</a>
    <a class="btn btn--ghost" href="<?= e(BASE_URL) ?>/index.php">Home</a>
  </div>
</section>
<?php require __DIR__ . '/partials/app_footer.php'; ?>
