<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The buyer's page of an order line's proof
 * (includes/fn/order_proofs_buyer.php): the newest version, the shop's note
 * and the answer, "Approve" or "Ask for changes".
 *
 *   GET          line, token (the signed link of the mails) or, without it,
 *                the order's own account signed in; version, the one the mail
 *                was about
 *   POST         to the same address: token (the form's), proof, answer,
 *                answer_name, answer_note
 *
 * A wrong link and a line that is not there read the same. The link ends when
 * the order is cancelled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');

if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
    output_error(lang('This page is not available.'), 404);
}

// The page is the buyer's own: never kept by a cache, and its signed address
// is given to no other site.
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

initialize_token();

$link_token = $_GET['token'] ?? '';
$line_id = (isset($_GET['line']) && is_string($_GET['line'])) ? (int) $_GET['line'] : 0;
$asked = (isset($_GET['version']) && is_string($_GET['version'])) ? (int) $_GET['version'] : 0;
$line = pg_order_proof_line($line_id);
$user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN) ? (int) USER_ID : 0;
$owner_id = 0;

if (($line !== null) && ($user_id > 0)) {
    $order = db_item("SELECT id, user_id FROM orders WHERE id = '" . (int) $line['order_id'] . "'");
    $owner_id = $order ? pg_order_rights_user_id($order) : 0;
}

$opened_by = pg_order_proof_opened_by($line, $link_token, pg_encryption_key_own(), $user_id, $owner_id);
$home = pg_shipment_lookup_home(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING, PATH, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : '');

if (($opened_by === 'sign_in') && ($line_id > 0)) {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', pg_visitor_return_url())));
    exit();
}

if (!in_array($opened_by, array('link', 'owner'), true)) {
    http_response_code(($opened_by === 'cancelled') ? 410 : 404);
    echo pg_order_proof_page_html('<p class="pg-proof-note">' . h(($opened_by === 'cancelled')
        ? pg_order_proof_refusal('cancelled')
        : lang('This link is not valid. Check that the whole address from the e-mail was opened, or ask the shop for a new one.')) . '</p>', $home);
    exit();
}

if ($opened_by === 'link') {
    pg_order_proof_session_keep($line['id'], $link_token);
}

$address = pg_order_proof_page_url($line, $opened_by === 'link');
$rows = pg_order_proof_page_rows($line);
$typed = array('name' => '', 'note' => '');
$error = '';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {

    // A body over post_max_size reaches PHP as an empty $_POST; without this
    // it would read as a missing token.
    if (pg_post_body_discarded()) {
        output_error(lang('The request was too large.'), 413);
    }

    pg_request_single_values(array('token', 'proof', 'answer', 'answer_name', 'answer_note'));

    $typed = array('name' => trim((string) ($_POST['answer_name'] ?? '')), 'note' => trim((string) ($_POST['answer_note'] ?? '')));
    $session_token = (string) ($_SESSION['software']['token'] ?? '');

    if (($session_token === '') || !hash_equals($session_token, (string) ($_POST['token'] ?? ''))) {
        http_response_code(403);
        $error = pg_session_refusal_message($_COOKIE);

    } else {
        $result = pg_order_proof_buyer_answer($rows, (int) ($_POST['proof'] ?? 0), (string) ($_POST['answer'] ?? ''), $typed['name'], $typed['note']);

        if ($result['ok']) {
            // A page loaded again sends nothing twice.
            header('Location: ' . URL_SCHEME . HOSTNAME . $address, true, 303);
            exit();
        }

        http_response_code(($result['code'] === 'often') ? 429 : (in_array($result['code'], array('newer', 'answered'), true) ? 409 : 422));
        $error = $result['error'];
        $rows = pg_order_proof_page_rows($line);
    }
}

// The picture or the PDF asks for the session right after this page.
session_write_close();

echo pg_order_proof_page_html($rows ? pg_order_proof_body_html($rows, array(
    'order_number' => (string) $line['order_number'],
    'open' => pg_order_proof_order_open($line['order_status']),
    'asked' => $asked,
    'action' => $address,
    'typed' => $typed,
    'error' => $error,
)) : '<p class="pg-proof-note">' . h(lang('This order line has no proof.')) . '</p>', $home);
