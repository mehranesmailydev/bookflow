<?php namespace BookFlow; defined('ABSPATH') || exit; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cancel your session · BookFlow</title>
<link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/bookflow.css', dirname(__DIR__) . '/bookflow.php')); ?>">
<script defer src="<?php echo esc_url(plugins_url('assets/cancel.js', dirname(__DIR__) . '/bookflow.php')); ?>"></script>
</head>
<body class="bf-cancel">
<main class="bf" data-cancel="<?php echo esc_url(rest_url('bookflow/v1/cancel')); ?>">
<p class="bf-brand"><span class="bf-aperture"></span>BookFlow</p>
<h1 tabindex="-1">Cancel your session?</h1>
<p role="status">Your appointment stays booked until you confirm. This action cannot be undone.</p>
<noscript>Enable JavaScript to confirm cancellation.</noscript>
<button hidden type="button" class="bf-primary">Confirm cancellation</button>
<a href="<?php echo esc_url(home_url('/')); ?>">Return to the studio</a>
</main></body></html>
