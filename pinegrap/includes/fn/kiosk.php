<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a kiosk session leaves in the shared browser: kiosk.php calls these
 * between two customers, when it signs the last one out and starts again.
 * Loaded by kiosk.php and by a kiosk's pages (get_page_content.php).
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

/**
 * The page between two customers: it empties what the last one left in the
 * browser's own storage (the draft of a form, the closed pop-ups, the light
 * or dark choice) and goes on to the address that starts the kiosk again. A
 * redirect alone cannot: over plain http, and in a browser without
 * Clear-Site-Data, only a script reaches that storage. The page replaces
 * itself, so Back does not return to it; without scripts it goes on by
 * itself. Pure.
 *
 * @param string $url
 * @return string
 */
function pg_kiosk_reset_page($url)
{
    $script_url = json_encode((string) $url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

    return '<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title></title>
<script>
try { window.localStorage.clear(); } catch (e) {}
try { window.sessionStorage.clear(); } catch (e) {}
window.location.replace(' . $script_url . ');
</script>
<noscript><meta http-equiv="refresh" content="0;url=' . htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8') . '"></noscript>
</head>
<body></body>
</html>';
}

/**
 * The settings a kiosk has when its start address names none.
 *
 * @return array
 */
function pg_kiosk_defaults()
{
    return array(
        'url' => '',
        'inactivity_time' => 30,
        'dialog_time' => 15,
        'dialog_message' => lang('Do you want to continue?'),
        'continue_button_label' => lang('Continue'),
        'logout_button_label' => lang('Exit'),
    );
}

/**
 * A kiosk's word as a page writes it: the start address's own, else the
 * default in the language of the page, so a visitor who changed the language
 * reads the warning in it. Pure.
 *
 * @param array $settings $_SESSION['software']['kiosk']
 * @param string $name
 * @param array $defaults pg_kiosk_defaults()
 * @return string
 */
function pg_kiosk_text($settings, $name, $defaults)
{
    $text = isset($settings[$name]) ? (string) $settings[$name] : '';

    return ($text !== '') ? $text : (string) $defaults[$name];
}

/**
 * The address that starts the same kiosk again: only the settings that differ
 * from the defaults are in it. Pure.
 *
 * @param string $kiosk_url the address of kiosk.php
 * @param array $settings $_SESSION['software']['kiosk']
 * @param array $defaults pg_kiosk_defaults()
 * @return string
 */
function pg_kiosk_start_url($kiosk_url, $settings, $defaults)
{
    $parameters = array();

    foreach ($defaults as $name => $default) {
        $value = isset($settings[$name]) ? $settings[$name] : '';

        if (($value !== '') && ($value != $default)) {
            $parameters[$name] = $value;
        }
    }

    return build_url(array(
        'url' => $kiosk_url,
        'parameters' => $parameters));
}

/**
 * The part of the page script that keeps a waiting kiosk a kiosk. Kiosk mode
 * lives in the session, which the server removes once nothing used it for
 * session.gc_maxlifetime: after a quiet night the next customers got a page
 * without the timer, and nothing reset the browser between them. The page
 * asks often enough to keep the session; when it is gone all the same (the
 * computer slept, the server was cleaned), the kiosk starts again. Pure.
 *
 * @param string $keep_alive_url
 * @param string $start_url
 * @param int $session_lifetime seconds
 * @return string JavaScript
 */
function pg_kiosk_keep_alive_script($keep_alive_url, $start_url, $session_lifetime)
{
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES;
    $seconds = max(10, min(300, (int) floor((int) $session_lifetime / 3)));

    return '
            setInterval(function () {
                fetch(' . json_encode((string) $keep_alive_url, $flags) . ', {cache: "no-store", credentials: "same-origin"}).then(function (response) {
                    return response.ok ? response.text() : "";
                }).then(function (text) {
                    if (text === "restart") { window.location.replace(' . json_encode((string) $start_url, $flags) . '); }
                }).catch(function () {});
            }, ' . ($seconds * 1000) . ');';
}

/**
 * The part of the page script that lets the reset leave the page. A form that
 * asks before its text is lost (a comment being written) also stopped the
 * kiosk's own way out: the browser's question had nobody to answer it, and the
 * text stayed on the screen for the next customer. This listener is on the
 * window before any other and holds them back while the time-out warning is
 * open or after the Exit button; a link the customer follows still asks. Pure.
 *
 * @return string JavaScript
 */
function pg_kiosk_leave_script()
{
    return '
            (function () {
                var leaving = false;
                document.addEventListener("click", function (event) {
                    leaving = !!(event.target && event.target.id === "software_kiosk_logout_button");
                }, true);
                window.addEventListener("beforeunload", function (event) {
                    if (leaving || document.getElementById("software_kiosk_dialog")) { event.stopImmediatePropagation(); }
                });
            })();';
}
