<?php
declare(strict_types=1);

PHP_SAPI === 'cli' || exit;
$base = dirname(__DIR__) . '/work';
$root = "$base/wordpress";
$url = 'http://127.0.0.1:18472';
$_SERVER['HTTP_HOST'] = '127.0.0.1:18472';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
chdir($root);

if (!file_exists('wp-config.php')) {
    $settings = parse_ini_file("$base/client.ini");
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli('127.0.0.1', 'root', $settings['password'], '', 13472);
    $pass = bin2hex(random_bytes(24));
    $db->query("CREATE DATABASE IF NOT EXISTS bookflow CHARACTER SET utf8mb4");
    $db->query("CREATE OR REPLACE USER 'bookflow'@'127.0.0.1' IDENTIFIED BY '$pass'");
    $db->query("GRANT ALL ON bookflow.* TO 'bookflow'@'127.0.0.1'");
    $db->close();
    $values = [
        'DB_NAME' => 'bookflow', 'DB_HOST' => '127.0.0.1:13472', 'DB_USER' => 'bookflow',
        'DB_PASSWORD' => $pass, 'DB_CHARSET' => 'utf8mb4', 'DB_COLLATE' => '',
        'WP_HOME' => $url, 'WP_SITEURL' => $url, 'WP_ENVIRONMENT_TYPE' => 'local',
        'WP_HTTP_BLOCK_EXTERNAL' => true, 'DISABLE_WP_CRON' => true, 'AUTOMATIC_UPDATER_DISABLED' => true,
        'WP_DEBUG' => false, 'FS_METHOD' => 'direct', 'BOOKFLOW_PREVIEW' => true,
    ];
    foreach (['AUTH','SECURE_AUTH','LOGGED_IN','NONCE'] as $name) {
        $values[$name . '_KEY'] = bin2hex(random_bytes(48));
        $values[$name . '_SALT'] = bin2hex(random_bytes(48));
    }
    $config = "<?php\n";
    foreach ($values as $key => $value) {
        $config .= "define('$key', " . var_export($value, true) . ");\n";
    }
    file_put_contents('wp-config.php', $config . <<<'PHP'
$table_prefix = 'studio_';
defined('ABSPATH') || define('ABSPATH', __DIR__ . '/');
require_once ABSPATH . 'wp-settings.php';
PHP);
}
if (!is_dir('wp-content/mu-plugins')) {
    mkdir('wp-content/mu-plugins');
}
file_put_contents('wp-content/mu-plugins/local-only.php', <<<'PHP'
<?php
add_filter('pre_wp_mail', '__return_true');
add_filter('show_admin_bar', '__return_false');
add_filter('pre_http_request', static fn() => new WP_Error('offline', 'Local demo only.'));
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('wp_head', 'wp_resource_hints', 2);
PHP);
$theme = 'wp-content/themes/bookflow-canvas';
if (!is_dir($theme)) {
    mkdir($theme);
}
foreach (['index.php', 'style.css'] as $file) {
    copy(__DIR__ . '/demo-theme/' . $file, "$theme/$file");
}
mysqli_report(MYSQLI_REPORT_OFF);
define('WP_INSTALLING', true);
require 'wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
if (!is_blog_installed()) {
    wp_install('BookFlow Studio', 'studio', 'studio@example.test', false, '', trim(file_get_contents("$base/admin.txt")));
    update_option('timezone_string', 'America/New_York');
    update_option('permalink_structure', '');
    update_option('blog_public', '0');
    echo "Installed clean WordPress $wp_version.\n";
}
wp_installing(false);
wp_set_current_user(get_user_by('login', 'studio')->ID);
switch_theme('bookflow-canvas');
$plugin = 'bookflow/bookflow.php';
$archive = dirname(__DIR__) . '/dist/bookflow-1.0.1.zip';
if (get_option('bookflow_demo_build') !== hash_file('sha256', $archive) || !file_exists(WP_PLUGIN_DIR . '/' . $plugin)) {
    if (is_plugin_active($plugin)) {
        deactivate_plugins($plugin, true);
    }
    $skin = new Automatic_Upgrader_Skin();
    $ok = (new Plugin_Upgrader($skin))->install($archive, ['overwrite_package' => true]);
    if ($ok !== true) {
        fwrite(STDERR, is_wp_error($ok) ? $ok->get_error_message() : 'ZIP installation failed.');
        exit(1);
    }
    update_option('bookflow_demo_build', hash_file('sha256', $archive));
    echo "Installed plugin via WordPress Plugin_Upgrader.\n";
}
$result = activate_plugin($plugin);
if (is_wp_error($result)) {
    fwrite(STDERR, $result->get_error_message());
    exit(1);
}
if (!get_option('page_on_front')) {
    $page = wp_insert_post([
        'post_title' => 'Studio appointments', 'post_status' => 'publish',
        'post_type' => 'page', 'post_content' => '[bookflow]',
    ], true);
    if (is_wp_error($page)) {
        throw new RuntimeException('Page creation failed.');
    }
    update_option('page_on_front', $page);
    update_option('show_on_front', 'page');
}
