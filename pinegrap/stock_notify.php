<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A request to be told when an out-of-stock product is back
 * (includes/fn/stock_notify.php).
 *
 *   POST product_id, email_address, phone, push_secret, token, send_to,
 *        drawn_address
 *
 * email_address may be left empty by a signed-in visitor: the account's
 * address is used then. phone, a mobile number, is optional and kept only
 * while the notice can go out as a text message (pg_stock_notify_sms_on()).
 * push_secret, the visitor notification secret this browser holds, is
 * optional: that device is then told too (pg_stock_notify_push_watch()).
 * withdraw=1 takes a waiting request back instead: the product's, or with
 * calendar_event_id and recurrence_number an event date's (product_id 0);
 * the request of email_address (signed in with none typed, the account's
 * address), of phone, and the signed-in account's own requests. The
 * answer is "withdrawn" whether a request was there or not.
 * A POST sent with X-Requested-With: XMLHttpRequest is answered in JSON, {"status": <code>, "ok": bool, "message": <sentence>};
 * an added or already answer carries "withdraw": {"label", "name", "value"},
 * the field to post again with the same request to take it back;
 * any other POST is sent back to its send_to field (a path on the site, the
 * home page without one), with the sentence among the product page's
 * messages (the catalog_detail form). drawn_address, sent by the page of a
 * variant set, is the part of send_to that names the set or the variant the
 * page was drawn for: the visitor comes back to the variant asked for
 * (pg_stock_notify_return_to()). A request refused before it is read is
 * {"error": <code>, "message": <sentence>} with its status: method 405,
 * request 400 or 413, session 403 (the token), rate 429, failed 500.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

$stock_notify_json = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

// From here on a failed query of a script's request is a JSON error, never
// the HTML error screen and never the database's own words.
if ($stock_notify_json) {
    pg_error_throws(true);
}

/**
 * Sends one JSON answer and stops.
 *
 * @param array $data
 * @param int   $status
 */
function stock_notify_answer($data, $status = 200)
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
    }

    echo json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * Refuses the request: in JSON for a script, as the error screen for a form.
 *
 * @param string $error   the code a script reads
 * @param string $message the sentence the visitor reads
 * @param int    $status
 */
function stock_notify_refuse($error, $message, $status)
{
    if ($GLOBALS['stock_notify_json']) {
        stock_notify_answer(array('error' => $error, 'message' => $message), $status);
    }

    output_error(h($message), $status);
}

// A body over post_max_size reaches PHP as an empty $_POST; without this it
// would read as a missing token.
if (pg_post_body_discarded()) {
    stock_notify_refuse('request', lang('The request was too large.'), 413);
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    stock_notify_refuse('method', lang('Method not allowed.'), 405);
}

pg_request_single_values(array('product_id', 'email_address', 'phone', 'push_secret', 'token', 'send_to', 'drawn_address', 'withdraw', 'calendar_event_id', 'recurrence_number'));

/**
 * Where a form's visitor goes back to: the page it was sent from, at the
 * variant asked for (pg_stock_notify_return_to()).
 *
 * @param int $product_id
 * @return string
 */
function stock_notify_back($product_id)
{
    $send_to = (string) ($_POST['send_to'] ?? '');
    $drawn_address = (string) ($_POST['drawn_address'] ?? '');

    return ($drawn_address === '') ? $send_to : pg_stock_notify_return_to($send_to, $drawn_address,
        (string) db_value("SELECT address_name FROM products WHERE (id = '" . (int) $product_id . "') AND (enabled = '1')"));
}

// Sent from a kept page before the form had its token: nobody is signed up,
// and the page is drawn afresh with the address typed.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

if (!$stock_notify_json) {
    $again = pg_form_values_again('catalog_detail', stock_notify_back($_POST['product_id'] ?? 0));

    if ($again !== '') {
        header('Location: ' . $again);
        exit();
    }
}

// The token check of validate_token_field(), answered the way the request
// was asked: that function always prints an HTML page. Without it a page on
// another site could sign anybody's address up.
$session_token = (string) ($_SESSION['software']['token'] ?? '');
$post_token = (string) ($_POST['token'] ?? '');

if (($session_token === '') || !hash_equals($session_token, $post_token)) {
    stock_notify_refuse('session', pg_session_refusal_message($_COOKIE), 403);
}

$product_id = (int) ($_POST['product_id'] ?? 0);
$withdraw = ((string) ($_POST['withdraw'] ?? '') === '1');

// Only a withdraw names an event's date; a request for one goes through
// reserve_calendar_event.php.
$event_id = ($withdraw && ($product_id <= 0)) ? (int) ($_POST['calendar_event_id'] ?? 0) : 0;

if (($product_id <= 0) && ($event_id <= 0)) {
    stock_notify_refuse('request', lang('Invalid request.'), 400);
}

// Counted once the request is known to come from the site's own page.
if (pg_stock_notify_throttled()) {
    header('Retry-After: ' . PG_STOCK_NOTIFY_WRITE_WINDOW);
    stock_notify_refuse('rate', lang('Too many requests from your address. Please wait a moment and try again.'), 429);
}

$user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? (int) USER_ID : 0;

if ($withdraw) {
    $kind = ($event_id > 0) ? 'event' : 'product';

    try {
        $status = pg_stock_notify_withdraw($kind, ($kind === 'event') ? $event_id : $product_id, (int) ($_POST['recurrence_number'] ?? 0), (string) ($_POST['email_address'] ?? ''), $user_id, (string) ($_POST['phone'] ?? ''));
    } catch (Throwable $error) {
        stock_notify_refuse('failed', lang('Something went wrong. Please try again.'), 500);
    }

    $ok = ($status === 'withdrawn');

    if ($ok) {
        $message = pg_stock_notify_withdraw_message($kind);
    } else {
        $message = ($kind === 'event') ? pg_stock_notify_event_status_message($status) : pg_stock_notify_status_message($status);
    }

    if ($stock_notify_json) {
        stock_notify_answer(array('status' => $status, 'ok' => $ok, 'message' => $message));
    }

    include_once('liveform.class.php');
    $liveform = ($kind === 'event') ? new liveform('reserve_calendar_event', $event_id) : new liveform('catalog_detail');

    if ($ok) {
        pg_stock_notify_withdraw_forget();
        $liveform->add_notice(h($message));
    } else {
        $liveform->mark_error('email_address', h($message));
    }

    session_write_close();

    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_POST['send_to'] ?? ''));
    exit();
}

try {
    $phone = (string) ($_POST['phone'] ?? '');
    $status = pg_stock_notify_request($product_id, (string) ($_POST['email_address'] ?? ''), $user_id, $phone, (string) ($_POST['push_secret'] ?? ''));
} catch (Throwable $error) {
    stock_notify_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

$ok = pg_stock_notify_status_ok($status);

// A text message is promised only when the sender would send one; on a site
// whose general job does not run, the notice goes out as the mail.
$message = pg_stock_notify_status_message($status, (pg_stock_notify_phone($phone) !== '') && pg_stock_notify_sms_sends());

if ($stock_notify_json) {
    $answer = array('status' => $status, 'ok' => $ok, 'message' => $message);

    if ($ok) {
        $answer['withdraw'] = array('label' => lang('Stop waiting'), 'name' => 'withdraw', 'value' => '1');
    }

    stock_notify_answer($answer);
}

// A form goes back to the page it was sent from, the sentence among the
// product page's messages.
include_once('liveform.class.php');
$liveform = new liveform('catalog_detail');

if ($ok) {
    // The sentence carries "Stop waiting"; the product page prints the
    // hidden form it posts (pg_stock_notify_withdraw_form_once()).
    pg_stock_notify_withdraw_offer('product', $product_id, 0, (string) ($_POST['email_address'] ?? ''), $phone);
    $liveform->add_notice(h($message) . ' ' . pg_stock_notify_withdraw_button_html());
} else {
    $liveform->mark_error(($status === 'phone') ? 'phone' : 'email_address', h($message));
}

$send_to = stock_notify_back($product_id);

session_write_close();

header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
exit();
