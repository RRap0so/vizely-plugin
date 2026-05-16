<?php
/**
 * PHPUnit bootstrap file for WebPresser Plugin
 *
 * This bootstrap file is loaded before running tests and sets up the WordPress testing environment.
 * It works with wp-env and does not require manual installation of WordPress test libraries.
 */

// Composer autoloader
if (file_exists(dirname(__DIR__) . '/vendor/autoload.php')) {
    require_once dirname(__DIR__) . '/vendor/autoload.php';
}

// WordPress test environment setup
$_tests_dir = getenv('WP_TESTS_DIR');

// When running in wp-env, the tests directory is available at this path
if (!$_tests_dir) {
    $_tests_dir = '/wordpress-phpunit/includes';
    
    // Fallback for local development without wp-env
    if (!is_dir($_tests_dir)) {
        $_tests_dir = '/tmp/wordpress-tests-lib';
    }
}

// Additional fallback: check if we're in a wp-env container
if (!is_dir($_tests_dir) && getenv('WP_ROOT_FOLDER')) {
    $_tests_dir = getenv('WP_ROOT_FOLDER') . '/tests/phpunit/includes';
}

// Final fallback: try to find WordPress in common locations
if (!is_dir($_tests_dir)) {
    $possible_paths = [
        '/var/www/html/wp-tests-config.php',
        dirname(__DIR__, 4) . '/wp-tests-config.php',
        '/wordpress-phpunit',
    ];
    
    foreach ($possible_paths as $path) {
        if (file_exists($path) || is_dir(dirname($path))) {
            $_tests_dir = dirname($path);
            break;
        }
    }
}

// Load WordPress test functions
$functions_file = $_tests_dir . '/includes/functions.php';
if (!file_exists($functions_file)) {
    $functions_file = $_tests_dir . '/functions.php';
}

if (!file_exists($functions_file)) {
    echo "WordPress test functions not found. Please ensure you're running tests in wp-env or install wordpress-tests-lib.\n";
    echo "To start wp-env: npm run env:start\n";
    echo "To run tests: npm run test\n";
    exit(1);
}

require_once $functions_file;

/**
 * Manually load the plugin being tested.
 */
function _manually_load_plugin() {
    require dirname(__DIR__) . '/webpresser.php';
}

// Add the plugin to WordPress
tests_add_filter('muplugins_loaded', '_manually_load_plugin');

// Start up the WP testing environment
$bootstrap_file = $_tests_dir . '/includes/bootstrap.php';
if (!file_exists($bootstrap_file)) {
    $bootstrap_file = $_tests_dir . '/bootstrap.php';
}

if (file_exists($bootstrap_file)) {
    require $bootstrap_file;
} else {
    echo "WordPress test bootstrap not found at: $bootstrap_file\n";
    exit(1);
}