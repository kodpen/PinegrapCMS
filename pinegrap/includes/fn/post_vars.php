<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form with more fields than PHP takes in one request (max_input_vars, 1,000
 * by default). PHP drops the fields past the limit without telling the form's
 * reader: the token, which forms print last, is lost, and a cart of a hundred
 * lines with a product form on each could be neither updated nor bought.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by init.php, never called on its own.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most fields a form is completed with. PHP's own limit keeps a request
// from filling the memory; this one does the same, above any form of ours.
define('PG_POST_VARS_MAX', 10000);

/**
 * The fields of a URL-encoded body, as PHP writes them into $_POST, without
 * PHP's limit on their number. parse_str() is under the same limit, so each
 * pair is read by itself and put in its place.
 *
 * @param string $body
 * @return array
 */
function pg_post_vars_parse($body)
{
    $vars = array();

    foreach (explode('&', $body) as $pair) {
        $one = array();
        parse_str($pair, $one);

        if (empty($one)) {
            continue;
        }

        // Which levels of the name are "[]", the next free key.
        $parts = explode('=', $pair, 2);
        preg_match_all('/\[([^\]]*)\]/', urldecode($parts[0]), $levels);

        $target = &$vars;
        $level = 0;

        while (true) {
            $key = key($one);
            $value = $one[$key];

            if (($level > 0) && isset($levels[1][$level - 1]) && (trim($levels[1][$level - 1]) === '')) {
                $target[] = '';
                end($target);
                $key = key($target);
            }

            if (!is_array($value)) {
                $target[$key] = $value;
                break;
            }

            if (!isset($target[$key]) || !is_array($target[$key])) {
                $target[$key] = array();
            }

            $target = &$target[$key];
            $one = $value;
            $level++;
        }

        unset($target);
    }

    return $vars;
}

/**
 * How many single values a posted array holds, lists within it included.
 *
 * @param array $vars
 * @return int
 */
function pg_post_vars_count($vars)
{
    $count = 0;

    array_walk_recursive($vars, function () use (&$count) {
        $count++;
    });

    return $count;
}

/**
 * The whole form of a body PHP cut at its limit, or null when there is nothing
 * to complete: the body fits, holds more than PG_POST_VARS_MAX fields, or does
 * not carry the session's token. Only a form this site printed for this
 * visitor is completed; any other request keeps PHP's own limit.
 *
 * @param string $body          the raw URL-encoded body
 * @param int    $limit         max_input_vars
 * @param string $session_token
 * @return array|null
 */
function pg_post_vars_complete($body, $limit, $session_token)
{
    $pairs = substr_count($body, '&') + 1;

    if (($limit <= 0) || ($pairs <= $limit) || ($pairs > PG_POST_VARS_MAX) || ($session_token === '')) {
        return null;
    }

    // The token is looked for first, so that a stranger's body is not parsed.
    if (!preg_match_all('/(?:^|&)token=([^&]*)/', $body, $found)
        || !hash_equals($session_token, urldecode(end($found[1])))) {
        return null;
    }

    return pg_post_vars_parse($body);
}

/**
 * Whether a multipart form lost its last fields at the limit. PHP keeps no raw
 * body for one, so it cannot be completed: the visitor is told the reason
 * instead of the "session expired" notice a lost token gives. PHP's own warning
 * says so even when the token came before the lost fields; without it, a full
 * form that has no token does.
 *
 * @param array  $post          $_POST
 * @param array  $get           $_GET
 * @param string $content_type
 * @param int    $limit         max_input_vars
 * @param array|null $error     error_get_last() of the request's start
 * @return bool
 */
function pg_post_vars_lost($post, $get, $content_type, $limit, $error = null)
{
    if (($limit <= 0) || (stripos($content_type, 'multipart/form-data') !== 0)) {
        return false;
    }

    if (isset($error['message']) && (strpos($error['message'], 'Input variables exceeded') !== false)) {
        return true;
    }

    return !isset($post['token'])
        && !isset($get['token'])
        && (pg_post_vars_count($post) >= $limit);
}

/**
 * Complete this request's form. init.php calls it once the visitor's session
 * is known and before the firewall reads the fields, so the completed ones are
 * inspected like the rest.
 *
 * @return void
 */
function pg_post_vars_restore()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || ($_SERVER['REQUEST_METHOD'] !== 'POST')) {
        return;
    }

    $limit = (int) ini_get('max_input_vars');
    $type = isset($_SERVER['CONTENT_TYPE']) ? (string) $_SERVER['CONTENT_TYPE'] : '';

    if ((stripos($type, 'application/x-www-form-urlencoded') !== 0) || (count($_POST, COUNT_RECURSIVE) === 0)) {
        return;
    }

    // A pair takes two characters at least: most forms are answered here.
    if (isset($_SERVER['CONTENT_LENGTH']) && ((int) $_SERVER['CONTENT_LENGTH'] < $limit * 2)) {
        return;
    }

    $token = isset($_SESSION['software']['token']) ? (string) $_SESSION['software']['token'] : '';
    $vars = pg_post_vars_complete((string) file_get_contents('php://input'), $limit, $token);

    if ($vars === null) {
        return;
    }

    $_POST = $vars;

    foreach ($vars as $name => $value) {
        $_REQUEST[$name] = $value;
    }

    // As init.php leaves them for every other request.
    pg_request_single_values(array('send_to', 'from'));
}

/**
 * Stop a multipart form that lost fields at the limit, with the reason.
 *
 * @param array|null $error error_get_last() of the request's start
 * @return void
 */
function pg_post_vars_refuse_lost($error = null)
{
    $type = isset($_SERVER['CONTENT_TYPE']) ? (string) $_SERVER['CONTENT_TYPE'] : '';

    if (isset($_COOKIE[session_name()]) && pg_post_vars_lost($_POST, $_GET, $type, (int) ini_get('max_input_vars'), $error)) {
        output_error(lang(array(
            'string' => 'Sorry, this form has more fields than the server accepts at once, so nothing was saved. Please {var:1} and send fewer items at a time, or ask the site administrator to raise the max_input_vars setting of PHP.',
            'vars' => '<a href="javascript:history.go(-1)">' . lang('go back') . '</a>',
        )));
    }
}
