<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a kiosk session leaves in the shared browser: kiosk.php calls these
 * between two customers, when it signs the last one out and starts again.
 * Loaded by kiosk.php only.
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
 * The cookies a kiosk logout removes, out of those the browser sent. Every
 * cookie of the software goes, by its prefix, so one a later feature adds
 * does not have to be named here: the guest pass of a conversation, the
 * chosen language, the favourites, the partner and tracking codes, the
 * visitor journey's key. Three stay: the answer to the cookie notice, the
 * page cache's marker and the session cookie, both of which follow the
 * session by themselves. A cookie the software did not set is left alone (a
 * proxy or a load balancer in front of the site may need it). Pure.
 *
 * @param string $header the request's Cookie header
 * @param string $session_name
 * @return array cookie names as the browser knows them
 */
function pg_kiosk_cookies_to_clear($header, $session_name)
{
    $keep = array('pg_consent', 'pg_nc', (string) $session_name);
    $named = array('lsid', 'prefers-color-scheme');
    $names = array();

    foreach (explode(';', (string) $header) as $pair) {
        $name = trim((string) strtok($pair . '=', '='));

        // setcookie() refuses a name with other characters.
        if (!preg_match('/^[A-Za-z0-9_.\-\[\]]+$/', $name) || in_array($name, $keep, true)) {
            continue;
        }

        if ((strncmp($name, 'pg_', 3) === 0) || (strncmp($name, 'software[', 9) === 0) || in_array($name, $named, true)) {
            $names[$name] = $name;
        }
    }

    return array_values($names);
}

/**
 * Removes the last customer's cookies from the browser, on both paths the
 * software sets cookies on (the site's own and the host's root).
 *
 * @return void
 */
function pg_kiosk_cookies_clear()
{
    if (headers_sent()) {
        return;
    }

    foreach (pg_kiosk_cookies_to_clear($_SERVER['HTTP_COOKIE'] ?? '', (string) session_name()) as $name) {
        foreach (array_unique(array('/', PATH)) as $path) {
            setcookie($name, '', time() - 86400, $path);
        }
    }
}
