<?php
/** Email verification landing page (used when REQUIRE_EMAIL_VERIFICATION is true). */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$token  = clean($_GET['token'] ?? '', 64);
$result = verify_email_token($token);

$panel = [
    'kicker'     => 'Almost there',
    'title'      => 'One tap<br>from your first cup.',
    'lead'       => 'Verifying your email keeps your orders and receipts tied to the right account.',
    'art'        => 'hot-latte.svg',
    'caption'    => 'A little more rewarding, every day.',
    'foot'       => 'A necessity. Not a luxury.',
];
$crumb = ['label' => 'ACCOUNT / VERIFY', 'link' => ['href' => BASE_URL . '/index.php', 'text' => 'Back to store']];

$pageTitle = 'Email verification';
require __DIR__ . '/partials/auth_header.php';
?>
<p class="pill-badge">Email verification</p>
<h1><?= $result['ok'] ? 'Your email is verified' : 'We could not verify that link' ?></h1>

<?= alert_box($result['ok'] ? 'success' : 'error', $result['message']) ?>

<div class="actions u-mt-1">
  <a class="btn btn--primary" href="login.php">Go to log in <?= icon('arrow-right', 'btn__arrow', 18) ?></a>
  <?php if (!$result['ok']): ?>
    <a class="btn btn--ghost" href="register.php">Register again</a>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/partials/auth_footer.php'; ?>
