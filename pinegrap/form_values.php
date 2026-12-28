<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Hands the page's own request the values its forms need and a page of the
 * page cache cannot hold: the visitor's form token and, for a site form, the
 * time it counts as drawn at, its drawing's key and the CAPTCHA question. The
 * script of a kept page (assets/js/pg_form_values.js) posts here at the first
 * touch of a form, with the kinds of form on the page (forms=cart,form:12),
 * and the session starts here.
 *
 * It gives what drawing any page gives, and only to a page of the host it is
 * asked on (pg_request_same_origin()); no other site can read the answer.
 * What is refused by method or origin is refused without opening a session.
 * The firewall allows an address WAF_FORM_VALUES_RATE_LIMIT calls a minute.
 * Closed while the setting page_cache_forms or the page cache is off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    define('PG_FUNCTIONS_DIR', dirname(__FILE__));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php');

$form_values_status = 200;
$form_values_reply = array();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $form_values_status = 405;
    $form_values_reply = array('error' => 'method');
} elseif (!pg_request_same_origin($_SERVER)) {
    $form_values_status = 403;
    $form_values_reply = array('error' => 'origin');
}

if ($form_values_status !== 200) {
    define('PG_NO_SESSION', true);

    $_SESSION = array();
}

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');

if ($form_values_status === 405) {
    header('Allow: POST');
} elseif ($form_values_status === 200) {
    $form_values_kinds = pg_form_values_asked($_POST['forms'] ?? '');

    if (!pg_page_cache_forms_on()) {
        $form_values_status = 404;
        $form_values_reply = array('error' => 'off');
    } elseif ($form_values_kinds === null) {
        $form_values_status = 400;
        $form_values_reply = array('error' => 'forms');
    } else {
        $form_values_reply = array(
            'token' => (string) ($_SESSION['software']['token'] ?? ''),
            'forms' => array(),
        );

        // captcha[form:12] is the key of the question the form holds, or ''.
        $form_values_held = is_array($_POST['captcha'] ?? null) ? $_POST['captcha'] : array();

        foreach ($form_values_kinds as $form_values_kind) {
            $form_values_reply['forms'][$form_values_kind] = pg_form_values_given($form_values_kind, time(),
                isset($form_values_held[$form_values_kind]) ? (is_string($form_values_held[$form_values_kind]) ? $form_values_held[$form_values_kind] : '') : null);
        }
    }
}

http_response_code($form_values_status);
echo json_encode($form_values_reply);
