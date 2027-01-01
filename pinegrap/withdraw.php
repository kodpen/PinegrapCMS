<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page where a buyer withdraws from an order online, with no account
 * (includes/fn/withdrawal_page.php): the statement, the same read-only with
 * "Confirm withdrawal", and the receipt.
 *
 *   GET          order, token (the signed link of a mail) or, without it, the
 *                order's own account signed in or the order this session
 *                proved; receipt, the statement whose receipt is shown;
 *                nothing, the form that asks for an order
 *   POST         to the page alone: order_number, email_address, token
 *                to an order's address: token (the form's), step (check,
 *                confirm, edit), name, email, what (whole, some), pieces[line
 *                id], note, once
 *
 * An order that is not there and one that is not the visitor's read the same:
 * the form that asks for the order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

if (!pg_withdrawal_online_on()) {
    output_error(lang('This page is not available.'), 404);
}

// The page is the buyer's own: never kept by a cache, and its signed address
// is given to no other site.
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

initialize_token();
pg_request_single_values(array('order', 'receipt', 'token', 'order_number', 'email_address', 'step', 'name', 'email', 'what', 'note', 'once'));

$now = time();
$go = function ($address) {
    header('Location: ' . URL_SCHEME . HOSTNAME . $address, true, 303);
    exit();
};

$link_token = (string) ($_GET['token'] ?? '');
$held = pg_withdrawal_session($_SESSION['software']['withdrawals'] ?? null, $now);
$order = pg_withdrawal_order((int) ($_GET['order'] ?? 0));
$user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN) ? (int) USER_ID : 0;
$owner_id = ($order && ($user_id > 0)) ? pg_order_rights_user_id($order) : 0;
$opened_by = pg_withdrawal_opened_by($order, $link_token, pg_encryption_key_own(), $user_id, $owner_id, $order && isset($held['orders'][(int) $order['id']]));
$address = ($opened_by !== '') ? pg_withdrawal_page_url($order['id'], ($opened_by === 'link') ? $link_token : '') : '';

$posted = (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST');
$typed = ($opened_by === '') ? null : ($posted ? pg_withdrawal_posted($_POST) : pg_withdrawal_first_words($order, $opened_by));
$answer = null;
$error = '';

if ($posted) {

    // A body over post_max_size reaches PHP as an empty $_POST; without this
    // it would read as a missing token.
    if (pg_post_body_discarded()) {
        output_error(lang('The request was too large.'), 413);
    }

    $session_token = (string) ($_SESSION['software']['token'] ?? '');

    if (($session_token === '') || !hash_equals($session_token, (string) ($_POST['token'] ?? ''))) {
        http_response_code(403);
        $error = pg_session_refusal_message($_COOKIE);

    } elseif ($opened_by !== '') {
        $answer = pg_withdrawal_page_step($order, $typed, (string) ($_POST['step'] ?? ''), $held['made'], array(
            'source' => $opened_by, 'user_id' => (($owner_id > 0) && ($owner_id === $user_id)) ? $user_id : 0, 'language' => pg_tr_language()), $now);

        if ($answer['view'] === 'receipt') {
            $mark = ($typed['once'] !== '') ? $typed['once'] : bin2hex(random_bytes(16));
            $_SESSION['software']['withdrawals'] = pg_withdrawal_session_with($held, 'made', $mark, $answer['id']);

            if ($answer['new']) {
                pg_withdrawal_receipt_send($answer['id']);
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
                pg_withdrawal_tell_staff($answer['id']);
            }

            // A page loaded again sends nothing twice.
            $go(pg_withdrawal_page_url($order['id'], ($opened_by === 'link') ? $link_token : '', $answer['id']));
        }

        if ($answer['checked'] && !$answer['checked']['ok']) {
            http_response_code(pg_withdrawal_page_status($answer['checked']['code']));
            $error = $answer['checked']['error'];
        }

    } elseif (isset($_POST['order_number'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/guest_order_lookup.php');
        $lookup = pg_guest_order_lookup($_POST['order_number'], pg_email_address_pasted(trim((string) ($_POST['email_address'] ?? ''))), pg_withdrawal_lookup_many_text());

        if ($lookup['order_id'] > 0) {
            $_SESSION['software']['withdrawals'] = pg_withdrawal_session_with($held, 'orders', $lookup['order_id'], $now);
            $go(pg_withdrawal_page_url($lookup['order_id']));
        }

        if ($lookup['retry_after'] > 0) {
            http_response_code(429);
            header('Retry-After: ' . $lookup['retry_after']);
        }

        $error = $lookup['error'];

    } else {
        // The session that had proved the order has ended.
        http_response_code(403);
        $error = lang('Please enter your order number and e-mail address again.');
    }
}

$title = pg_withdrawal_online_label();
$receipt = (!$posted && ($opened_by !== '') && ((int) ($_GET['receipt'] ?? 0) > 0)) ? pg_withdrawal_load($_GET['receipt']) : null;

if ($receipt && !pg_withdrawal_receipt_shown($receipt, $order, $opened_by, $held['made'])) {
    $receipt = null;
}

if ($opened_by === '') {
    $body = pg_withdrawal_door_html(
        mb_substr(trim((string) ($_POST['order_number'] ?? '')), 0, 40, 'UTF-8'),
        mb_substr(trim((string) ($_POST['email_address'] ?? '')), 0, 100, 'UTF-8'),
        $error);

} elseif ($receipt) {
    $title = lang('We received your withdrawal');
    $body = pg_withdrawal_receipt_html(
        pg_withdrawal_receipt_rows($receipt, $order['order_number'], pg_withdrawal_lines_text($receipt['lines'], pg_withdrawal_line_names(array_keys($receipt['lines']), true)), pg_withdrawal_time_text($receipt['submitted_at'])),
        $receipt['email'], (int) $receipt['receipt_sent_at'] > 0);

} elseif ($answer && ($answer['view'] === 'confirm')) {
    $title = lang('Check your withdrawal');
    $checked = $answer['checked'];
    $body = pg_withdrawal_confirm_html(
        pg_withdrawal_receipt_rows($checked['statement'], $order['order_number'], pg_withdrawal_lines_text($checked['lines'], pg_withdrawal_line_names(array_keys($checked['lines']), true)), ''),
        $checked['statement'], bin2hex(random_bytes(16)), $address);

} else {
    $state = $answer['checked']['state'] ?? pg_withdrawal_order_state($order['id'], date('Y-m-d', $now));

    if ($state['open']) {
        $body = pg_withdrawal_form_html($order, $state, pg_withdrawal_line_names(array_keys($state['lines']), true), $typed, $error, $address);
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');
        $body = '<p>' . h(lang('Order Number')) . ': <strong>' . h($order['order_number']) . '</strong></p>'
            . pg_withdrawal_note_html(pg_withdrawal_refusal($state['code'])) . pg_mail_link_way_on_html();
    }
}

session_write_close();

echo pg_withdrawal_page_html($title, $body, pg_shipment_lookup_home(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING, PATH, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : ''));
