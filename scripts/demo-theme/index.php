<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html(get_bloginfo('name')); ?></title>
<?php wp_enqueue_style('bookflow-canvas', get_stylesheet_uri()); wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<main><h1 class="screen-reader-text">Studio appointments</h1><?php while (have_posts()) { the_post(); the_content(); } ?></main>
<?php wp_footer(); ?>
</body>
</html>
