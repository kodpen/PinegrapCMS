<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel JavaScript error collector
 *
 * The panel's listeners (assets/js/backend.src.js) post a script error or an
 * unhandled promise rejection here as a small JSON document. It is folded
 * into a signature and counted in data/temp/js_errors.json
 * (includes/fn/js_errors.php); Site Log shows the counts to administrators.
 *
 * Unlike csp_report.php, which every visitor's browser may post to, only a
 * signed-in panel user is heard: the request must come from this site, carry
 * the session's token and come from an account with work in the panel, and a
 * session sends at most ten, three of the same fault. So it loads init.php
 * for the session; staff are exempt from the firewall's sensitive allowance,
 * everyone else is counted on it before reaching this file. Every refusal is
 * a bare status: the panel's listener never reads the answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

// One byte past the limit is read, so a larger body is told apart from one
// exactly at it, and nothing past that is read at all.
$raw = @file_get_contents('php://input', false, null, 0, 4097);

if (!is_string($raw) || ($raw === '') || (strlen($raw) > 4096)) {
    http_response_code(($raw === false || $raw === '') ? 400 : 413);
    exit;
}

require('init.php');

header('Cache-Control: no-store');

if (pg_request_cross_site($_SERVER)) {
    http_response_code(403);
    exit;
}

if (empty($_SESSION['sessionuserid']) || !function_exists('waf_user_is_staff') || !waf_user_is_staff()) {
    http_response_code(401);
    exit;
}

$data = json_decode($raw, true);
$session_token = (string) ($_SESSION['software']['token'] ?? '');

if (!is_array($data) || !isset($data['token']) || !is_string($data['token']) || ($session_token === '')
    || !hash_equals($session_token, $data['token'])) {
    http_response_code(403);
    exit;
}

$record = pg_js_error_record($data, PATH . SOFTWARE_DIRECTORY, HOSTNAME);

// What is not recorded (a browser's notice, an extension's script) takes no
// place of the session's ten: a cached older script still sends the notice.
if ($record === false) {
    http_response_code(204);
    exit;
}

$sent = (int) ($_SESSION['software']['js_error_sends'] ?? 0);

$sent_same = $_SESSION['software']['js_error_same'] ?? array();
$sent_same = is_array($sent_same) ? $sent_same : array();
$signature = pg_js_error_signature($record);

if (!pg_js_error_cap_allows($sent, pg_js_error_session_limit()) || !pg_js_error_same_allows($sent_same, $signature)) {
    http_response_code(429);
    exit;
}

$_SESSION['software']['js_error_sends'] = $sent + 1;
$_SESSION['software']['js_error_same'] = array($signature => (int) ($sent_same[$signature] ?? 0) + 1) + $sent_same;

// The counter is written; the session file need not stay locked while the
// report file is.
session_write_close();

pg_js_error_store($record);

http_response_code(204);
exit;
