<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A PHP setting and the time limit of one request, where the host may have
 * disabled ini_set(), set_time_limit() or ignore_user_abort().
 *
 * On PHP 8 a function named in disable_functions does not exist: calling it
 * ends the request, and @ does not silence that. The installer, the router
 * and init.php change settings before anything else runs, so they ask here,
 * and so do the screens and the jobs: tests/ini_set_test.php refuses a direct
 * call anywhere else.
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
        pg_time_limit((int) $value);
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

/**
 * set_time_limit(), or where the host disabled it the setting behind it.
 * Without both the request keeps the host's limit.
 *
 * @param int $seconds 0 for no limit
 * @return bool whether the request has that time now
 */
function pg_time_limit($seconds)
{
    if (function_exists('set_time_limit')) {
        return (bool) @set_time_limit((int) $seconds);
    }

    return function_exists('ini_set') && (@ini_set('max_execution_time', (string) (int) $seconds) !== false);
}

/**
 * ignore_user_abort(): the request goes on after the browser left. Where the
 * host disabled it PHP stops at the first output after that, as without it.
 *
 * @param bool $on
 * @return bool whether it was set
 */
function pg_ignore_user_abort($on = true)
{
    if (!function_exists('ignore_user_abort')) {
        return false;
    }

    @ignore_user_abort((bool) $on);

    return true;
}
