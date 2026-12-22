<?php
/**
 * Plugin Name: BookFlow
 * Description: Studio appointments, conflict-safe rescheduling and confirmation links. Add [bookflow] to a page.
 * Version: 1.0.1
 * Requires at least: 6.8
 * Requires PHP: 8.3
 * License: GPL-2.0-or-later
 * Text Domain: bookflow
 */
declare(strict_types=1);

namespace BookFlow;

defined('ABSPATH') || exit;
const VERSION = '1.0.1';
const SCHEMA_VERSION = '1';

foreach (['Schedule', 'Database', 'Diary', 'Mail', 'Api', 'Admin'] as $module) {
    require_once __DIR__ . '/includes/' . $module . '.php';
}
register_activation_hook(__FILE__, [Database::class, 'install']);
add_action('plugins_loaded', static function () {
    if (get_option('bookflow_schema') !== SCHEMA_VERSION) {
        Database::install();
    }
});
add_action('rest_api_init', [Api::class, 'register']);
add_action('admin_menu', [Admin::class, 'menu']);
add_action('admin_post_bookflow_save', [Admin::class, 'save']);
add_action('admin_post_bookflow_move', [Admin::class, 'move']);

function styles(): void
{
    wp_enqueue_style('bookflow', plugins_url('assets/bookflow.css', __FILE__), [], VERSION);
}
add_action('wp_enqueue_scripts', static function () {
    if (is_singular() && has_shortcode((string)get_post_field('post_content'), 'bookflow')) {
        styles();
    }
});
add_shortcode('bookflow', static function (): string {
    styles();
    wp_enqueue_script('bookflow', plugins_url('assets/bookflow.js', __FILE__), [], VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    ob_start();
    require __DIR__ . '/includes/booking.php';
    return (string)ob_get_clean();
});

// Keep the bearer secret in the fragment, away from access logs and theme scripts.
add_action('template_redirect', static function () {
    if (($_GET['bookflow_cancel'] ?? '') !== '1') {
        return;
    }
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'");
    require __DIR__ . '/includes/cancel.php';
    exit;
}, 0);
