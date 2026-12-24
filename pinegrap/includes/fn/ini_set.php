<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A PHP setting for one request, where the host may have disabled ini_set().
 *
 * On PHP 8 a function named in disable_functions does not exist: calling it
 * ends the request, and @ does not silence that. The installer, the router
 * and init.php change settings before anything else runs, so they ask here.
 *
 * Loaded by path before functions.php; reads no setting of the site and
 * calls no other module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * ini_set(), or where the host disabled it the other way PHP offers: the
 * error level and the time limit have a function of their own, and a
 * setting of the session is kept for pg_ini_session_options(). Any other
 * setting stays as the host has it.
 *
 * @param string          $name
 * @param string|int|bool $value
 * @return string|false the value before; false when ini_set() did not set it
 */
function pg_ini_set($name, $value)
{
    if (function_exists('ini_set')) {
        return ini_set($name, (string) $value);
    }

    if ($name === 'error_reporting') {
        error_reporting((int) $value);
    } elseif ($name === 'max_execution_time') {
        if (function_exists('set_time_limit')) {
            @set_time_limit((int) $value);
        }
    } elseif (strpos($name, 'session.') === 0) {
        pg_ini_session_options(substr($name, 8), (string) $value);
    }

    return false;
}

/**
 * The session settings ini_set() could not set, as the options every
 * session_start() is given: without them the cookie would lose Secure,
 * HttpOnly and SameSite on such a host. Empty where ini_set() works.
 *
 * @param string|null $name  a setting to keep, without "session."
 * @param string      $value
 * @return array
 */
function pg_ini_session_options($name = null, $value = '')
{
    static $options = array();

    if ($name !== null) {
        $options[$name] = $value;
    }

    return $options;
}
