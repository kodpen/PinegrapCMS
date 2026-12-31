<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A signed-in member likes a record on its record page, or takes the like
 * back (includes/fn/record_likes.php).
 *
 *   POST page_id, record_id, action=like | unlike, token[, send_to]
 *        {"record_id": N, "liked": bool, "count": "N", "shown": "N"}: the
 *        member's like and the record's likes after the change, also as
 *        the page writes them ('' at none). A like already there, or an
 *        unlike of none, changes nothing and answers the same.
 *
 * A POST sent with X-Requested-With: XMLHttpRequest is answered in JSON; any
 * other POST (a form, without a script) is sent back to its send_to field, a
 * path on the site. A refusal is {"error": <code>, "message": <sentence>}
 * with its status: method 405, request 400 or 413, session 403 (the token),
 * sign_in 403, not_found 404, off 403, ended 403, own 403, rate 429, unavailable 503 (no
 * table yet), failed 500.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// Only pages of the site ask: the number in the answer is written as they
// write it, in the language of the page and not of the panel.
pg_visitor_request(true);

$record_like_method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));

$record_like_json = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

// From here on a failed query of a script's request is a JSON error, never
// the HTML error screen and never the database's own words.
if ($record_like_json) {
    pg_error_throws(true);
}

/**
 * Sends one JSON answer and stops.
 *
 * @param array $data
 * @param int   $status
 */
function record_like_answer($data, $status = 200)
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
function record_like_refuse($error, $message, $status)
{
    if ($GLOBALS['record_like_json']) {
        record_like_answer(array('error' => $error, 'message' => $message), $status);
    }

    // output_error() reads a 404 as an address nobody answers (short links,
    // the 404 log); a record refused here is not one.
    output_error(h($message), ($status === 404) ? 400 : $status);
}

if ($record_like_method !== 'POST') {
    header('Allow: POST');
    record_like_refuse('method', lang('Method not allowed.'), 405);
}

// A body over post_max_size reaches PHP as an empty $_POST; without this it
// would read as a missing token.
if (pg_post_body_discarded()) {
    record_like_refuse('request', lang('The request was too large.'), 413);
}

pg_request_single_values(array('page_id', 'record_id', 'action', 'token', 'send_to'));

// The token check of validate_token_field(), answered the way the request
// was asked: that function always prints an HTML page. Without it a page on
// another site could like records in the member's name.
$session_token = (string) ($_SESSION['software']['token'] ?? '');
$post_token = (string) ($_POST['token'] ?? '');

if (($session_token === '') || !hash_equals($session_token, $post_token)) {
    record_like_refuse('session', pg_session_refusal_message($_COOKIE), 403);
}

$action = pg_comment_like_action($_POST['action'] ?? '');
$page_id = pg_comment_like_comment_id($_POST['page_id'] ?? '');
$record_id = pg_comment_like_comment_id($_POST['record_id'] ?? '');

if (($action === '') || ($page_id <= 0) || ($record_id <= 0)) {
    record_like_refuse('request', lang('Invalid request.'), 400);
}

if (!pg_record_likes_ready()) {
    record_like_refuse('unavailable', lang('Likes are not available on this site yet.'), 503);
}

try {
    $facts = pg_record_like_facts($page_id, $record_id);
} catch (Throwable $error) {
    record_like_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

$refusal = pg_record_like_refusal($facts);

$refusals = array(
    'sign_in' => array(lang('Please sign in to like this.'), 403),
    'not_found' => array(lang('Sorry, the item could not be found.'), 404),
    'off' => array(lang('Records on this page cannot be liked.'), 403),
    'ended' => array(lang('Voting has ended.'), 403),
    'own' => array(lang('You cannot like your own record.'), 403),
);

// A page left open past the last day goes back to the record, which says that
// the voting has ended where its control stood.
if (($refusal === 'ended') && !$record_like_json) {
    session_write_close();
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_POST['send_to'] ?? ''));
    exit();
}

if ($refusal !== '') {
    $answer = isset($refusals[$refusal]) ? $refusals[$refusal] : $refusals['not_found'];
    record_like_refuse($refusal, $answer[0], $answer[1]);
}

// Counted once the request is known to come from a member on the site's own
// page.
if (pg_record_like_throttled($facts['user_id'])) {
    header('Retry-After: ' . PG_COMMENT_LIKE_WINDOW);
    record_like_refuse('rate', lang('You have liked too many records in a short time. Please wait a minute and try again.'), 429);
}

$liked = ($action === 'like');

try {
    $count = pg_record_like_set($record_id, $facts['user_id'], $liked);
} catch (Throwable $error) {
    $count = null;
}

if ($count === null) {
    record_like_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

if ($record_like_json) {
    record_like_answer(array(
        'record_id' => $record_id,
        'liked' => $liked,
        'count' => pg_comment_like_count_text($count),
        'shown' => pg_record_like_count_shown($count),
    ));
}

// A form without a script goes back to the page it was sent from.
session_write_close();

header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($_POST['send_to'] ?? ''));
exit();
