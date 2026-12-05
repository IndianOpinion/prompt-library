<?php

// Bootstrap for the database suite (phpunit.database.xml.dist). It loads
// WordPress core's own wpdb class from a WordPress download instead of the
// fake in wpdb.php, so the plugin's SQL runs on a real MySQL or MariaDB and
// every return value comes from core's wpdb::query(). Set:
//
//   PROMPTLIB_TEST_WP_DIR   a WordPress directory (the one holding wp-includes)
//   PROMPTLIB_TEST_DB_HOST  host or host:port of a throwaway server
//   PROMPTLIB_TEST_DB_USER, PROMPTLIB_TEST_DB_PASS, PROMPTLIB_TEST_DB_NAME
//
// Without them every database test is skipped.

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (!defined('WP_DEBUG')) {
    define('WP_DEBUG', false);
}
if (!defined('WP_DEBUG_DISPLAY')) {
    define('WP_DEBUG_DISPLAY', false);
}
if (!defined('WP_CONTENT_DIR')) {
    // Read only on a failed connection, to look for a custom db-error.php.
    define('WP_CONTENT_DIR', __DIR__ . '/no-content-dir');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

$promptlibWpDir = (string) getenv('PROMPTLIB_TEST_WP_DIR');
$promptlibCoreWpdb = rtrim($promptlibWpDir, '/') . '/wp-includes/class-wpdb.php';
define('PROMPTLIB_TEST_CORE_WPDB', $promptlibWpDir !== '' && is_file($promptlibCoreWpdb));
if (PROMPTLIB_TEST_CORE_WPDB) {
    require $promptlibCoreWpdb;
}

require __DIR__ . '/State.php';
require __DIR__ . '/classes.php';
require __DIR__ . '/functions.php';

// The few core functions wpdb calls that the stub layer does not define.
if (!function_exists('wp_load_translations_early')) {
    function wp_load_translations_early(): void
    {
    }
}
if (!function_exists('_doing_it_wrong')) {
    function _doing_it_wrong(string $function, string $message, string $version): void
    {
        throw new \LogicException($function . ': ' . $message);
    }
}
if (!function_exists('_deprecated_function')) {
    function _deprecated_function(string $function, string $version, string $replacement = ''): void
    {
    }
}
if (!function_exists('wp_die')) {
    /** @param mixed $message */
    function wp_die($message = '', string $title = '', array $args = []): void
    {
        throw new \RuntimeException(is_string($message) ? $message : 'wp_die');
    }
}
if (!function_exists('dead_db')) {
    function dead_db(): void
    {
        throw new \RuntimeException('Database connection failed.');
    }
}
if (!function_exists('wp_debug_backtrace_summary')) {
    function wp_debug_backtrace_summary(): string
    {
        return '';
    }
}
if (!function_exists('mbstring_binary_safe_encoding')) {
    function mbstring_binary_safe_encoding(bool $reset = false): void
    {
    }
}
if (!function_exists('reset_mbstring_encoding')) {
    function reset_mbstring_encoding(): void
    {
    }
}
if (!function_exists('esc_sql')) {
    /**
     * @param string|array<mixed> $data
     * @return string|array<mixed>
     */
    function esc_sql($data)
    {
        return $GLOBALS['wpdb']->_escape($data);
    }
}

require dirname(__DIR__, 2) . '/src/functions.php';
