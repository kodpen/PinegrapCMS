<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a file's visitor who has to sign in first is sent: the site's
 * designed sign-in page, or the classic screen.
 *
 * Loaded by get_file_sign_in_redirect() of get_file.php, and only for a
 * request it is about to redirect. The answer is pg_sw_sign_in_url()'s, the
 * one the pages use. get_file.php never loads functions.php and cannot: it
 * has its own db(), escape() and output_error(), so includes/fn/core.php
 * would declare them a second time. The modules the lookup lives in are
 * loaded here, and the three functions of core.php it calls are carried
 * below. tests/file_designed_sign_in_test.php runs the lookup with nothing
 * else loaded, so a function it starts to call shows there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_mode.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widget_load.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_preview_render.php');

if (!function_exists('e')) {
    function e($string)
    {
        return escape($string);
    }
}

if (!function_exists('encode_url_path')) {
    function encode_url_path($path)
    {
        return str_replace('%2F', '/', rawurlencode((string) $path));
    }
}

// The reads core.php works out once a drawn page (pg_page_read()). No page is
// drawn here, so each asks the database.
if (!function_exists('db_page_value')) {
    function db_page_value($query)
    {
        return db_value($query);
    }
}

if (!function_exists('db_page_items')) {
    function db_page_items($query)
    {
        return db_items($query);
    }
}

// Asks the database each time, without core.php's schema cache: one redirect
// asks a handful of times. It does not go through pg_auth_column_exists(),
// which itself calls this function once it exists.
if (!function_exists('pg_schema_has')) {
    function pg_schema_has($table, $column = null)
    {
        return (int) db_value("SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = '" . e($table) . "'"
            . (($column === null) ? '' : " AND COLUMN_NAME = '" . e($column) . "'")) > 0;
    }
}

/**
 * The address a file's signed-out visitor is redirected to, without the host.
 *
 * The classic screen stays for a guest folder, whose screen offers going on
 * as a guest; for a site whose classic page of the type is live or that has
 * no designed sign-in page the visitor may open; and while maintenance mode
 * holds. Files are served then and pages are not, so the designed page would
 * answer 503, while the classic screens keep to the panel's own form.
 *
 * @param string     $screen  the classic screen's file name, with its query
 * @param string     $send_to the file's own address
 * @param string     $classic the classic screen's address
 * @param array|null $config  the site's config row
 * @return string
 */
function pg_file_sign_in_url($screen, $send_to, $classic, $config = null)
{
    $types = array(
        'index.php'                 => 'login',
        'registration_entrance.php' => 'registration entrance',
        'membership_entrance.php'   => 'membership entrance',
    );

    if (!isset($types[$screen])) {
        return $classic;
    }

    if (pg_maintenance_holds($config['maintenance_mode'] ?? false, $config['maintenance_until'] ?? 0, time())) {
        return $classic;
    }

    return pg_sw_sign_in_url($send_to, $classic, $types[$screen]);
}
