<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - tries the e-document provider picked on the commerce settings card.
 *
 * Posted from the settings form (formaction), so it arrives with the form
 * token and everything typed on the card: the provider radio and that
 * provider's credential boxes. The boxes are tried as typed, a box left
 * empty falls back to what is stored, and nothing is saved here - saving is
 * the settings form's own button. The answer is a small page in the new tab
 * the button opened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
// The settings card posts format=json and prints the answer under its
// button. validate_user() would redirect it to the sign-in page (fetch follows
// that as a 200) and validate_token_field() prints an HTML error page, so the
// card read "Unexpected token '<'". An ended session or a stale token is
// answered here in the card's own shape instead.
pg_request_single_values(array('format'));

if (isset($_POST['format']) && is_string($_POST['format']) && ($_POST['format'] === 'json')) {

    $edoc_test_refuse = function ($message, $status, $code = '') {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: private, no-store');
        echo json_encode(array(
            'tone' => 'danger',
            'icon' => 'bi-x-circle',
            'lines' => array($message),
            'note' => '',
            'code' => $code,
        ), JSON_UNESCAPED_UNICODE);
        exit();
    };

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        $edoc_test_refuse(lang('Your session has expired. Reload the page and sign in again.'), 401);
    }

    $edoc_test_session_token = (string) ($_SESSION['software']['token'] ?? '');
    $edoc_test_post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

    if (($edoc_test_session_token === '') || !hash_equals($edoc_test_session_token, $edoc_test_post_token)) {
        // code 'token': the page renews its token and sends once more
        // (assets/js/pg_token_retry.js); nothing was asked or saved yet.
        $edoc_test_refuse(lang('Your session expired. Reload the page and try again.'), 403, 'token');
    }

    // The card is drawn on the accounting settings with the ERP module off
    // and for users without the ERP settings right too. validate_erp_access()
    // answers those with an HTML error page, which the card could only print
    // as "An error occurred.", so its refusal is caught (it still logs the
    // denial) and given in the card's own shape with its reason.
    $edoc_test_allowed = false;
    pg_error_throws(true);

    try {
        $user = validate_user();
        $edoc_test_allowed = validate_erp_access($user, 'settings');
    } catch (RuntimeException $e) {
        $edoc_test_allowed = false;
    }

    pg_error_throws(false);

    if (!$edoc_test_allowed) {
        if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
            $edoc_test_refuse(lang('The ERP module is not switched on.'), 403);
        }

        if (isset($user) && ((int) $user['role'] >= 3) && !empty($user['manage_erp_readonly'])) {
            $edoc_test_refuse(lang('Your account can read the ERP but not change anything in it.'), 403);
        }

        $edoc_test_refuse(lang('Access denied') . '.', 403);
    }
}

// A direct post (the HTML answer) meets the gate's own error page.
if (empty($edoc_test_allowed)) {
    $user = validate_user();

    if (!validate_erp_access($user, 'settings')) {
        exit();
    }
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

if (!$_POST) {
    output_error(lang('Use the button on the settings card.'));
    exit();
}

validate_token_field();

// The provider and the answer's format are one value each. One posted as an
// array counts as not given: (string) read it as "Array" with a notice.
pg_request_single_values(array('edoc_provider', 'format'));

$code = isset($_POST['edoc_provider']) ? (string) $_POST['edoc_provider'] : '';
$lines = array();
$ok = false;
$pending = false;

if ($code === '') {
    $lines[] = lang('No provider is selected; documents stay PDF.');
    $ok = true;
} elseif (!erp_edoc_load($code)) {
    $lines[] = lang('Unknown e-document provider.');
} else {
    $info = erp_edoc_info($code);

    // What was typed over what is stored, the way the save would merge them.
    $credentials = erp_edoc_credentials($code);
    $typed_any = false;

    foreach (erp_edoc_fields($code) as $field) {
        // A box is one value; one posted as an array is not typed. Read as
        // "Array" it went to the provider as the credential.
        $posted = $_POST['edoc_' . $code . '_' . $field['name']] ?? '';
        $typed = is_string($posted) ? trim($posted) : '';

        // A text box comes back filled with the stored value, so only a
        // changed value counts as typed.
        if (($typed !== '') && ($typed !== trim((string) ($credentials[$field['name']] ?? '')))) {
            $credentials[$field['name']] = $typed;
            $typed_any = true;
        }
    }

    // The browser's other requests do not wait for the provider. Nothing
    // below writes into the session.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
    pg_session_release();

    if (!erp_edoc_supports('ping', $code)) {
        $lines[] = lang('This driver has no connection test.');
    } else {
        // With nothing typed the stored credentials were tried, so the
        // "last checked" line on the card may record the answer; with typed
        // boxes the answer says nothing about what is stored.
        $result = $typed_any
            ? ((array) call_user_func('erp_edoc_' . $code . '_ping', $credentials)) + array('success' => false, 'message' => '', 'details' => array())
            : erp_edoc_test($code);
        $ok = !empty($result['success']);
        $pending = !empty($result['details']['pending']);
        $lines[] = $info['label'] . ': ' . (string) $result['message'];

        if (($code === 'parasut') && !$ok) {
            $lines[] = lang('The Paraşüt connection is set on its page of Connections.');
        }
    }
}

$tone = $ok ? 'success' : ($pending ? 'info' : 'danger');
$icon = $ok ? 'bi-check-circle' : ($pending ? 'bi-info-circle' : 'bi-x-circle');

// The settings card asks for the answer as data and prints it under the
// button. The page below is what a direct post gets - the card used to open
// it in a tab, and a browser that refuses to open one left the operator
// with no answer at all.
if ((string) ($_POST['format'] ?? '') === 'json') {

    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: private, no-store');

    echo json_encode(array(
        'tone' => $tone,
        'icon' => $icon,
        'lines' => array_values($lines),
        'note' => lang('The connection is kept on the provider\'s page of Connections.'),
    ), JSON_UNESCAPED_UNICODE);

    exit();
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');

echo '<!DOCTYPE html><html lang="' . h(defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : 'tr') . '"><head><meta charset="utf-8"><title>' . h(lang('Test the connection')) . '</title>'
    . '<link rel="stylesheet" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY) . '/assets/lib/bootstrap-6/css/bootstrap.min.css">'
    . '<link rel="stylesheet" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY) . '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css">'
    . '</head><body class="p-7"><div class="container" style="max-width:640px">'
    . '<div class="alert theme-' . $tone . ' d-flex align-items-start gap-3"><i class="bi ' . $icon . ' fs-xl"></i><div>';

foreach ($lines as $line) {
    echo '<div>' . h($line) . '</div>';
}

echo '</div></div>'
    . '<p class="fg-secondary small">' . h(lang('Nothing was saved; close this tab and use Save on the settings card to keep the credentials.')) . '</p>'
    . '<button type="button" class="btn btn-sm btn-outline theme-secondary" onclick="window.close()">' . h(lang('Close')) . '</button>'
    . '</div></body></html>';
