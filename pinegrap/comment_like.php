<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A signed-in member likes a comment, or takes the like back
 * (includes/fn/comment_likes.php).
 *
 *   POST comment_id, action=like | unlike, token[, send_to]
 *        {"comment_id": N, "liked": bool, "count": "N"}: the member's like
 *        and the comment's count after the change. A like already there, or
 *        an unlike of none, changes nothing and answers the same.
 *
 * A POST sent with X-Requested-With: XMLHttpRequest is answered in JSON; any
 * other POST (a form, without a script) is sent back to the comment on its
 * send_to field, a path on the site (#c-<id> on the thread's page). A refusal
 * is {"error": <code>, "message": <sentence>} with its status: method 405,
 * request 400 or 413, session 403 (the token), sign_in 403, not_found 404,
 * off 403, not_published 403, own 403, rate 429, unavailable 503 (no table
 * yet), failed 500.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

$comment_like_method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));

$comment_like_json = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

// From here on a failed query of a script's request is a JSON error, never
// the HTML error screen and never the database's own words.
if ($comment_like_json) {
    pg_error_throws(true);
}

/**
 * Sends one JSON answer and stops.
 *
 * @param array $data
 * @param int   $status
 */
function comment_like_answer($data, $status = 200)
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
function comment_like_refuse($error, $message, $status)
{
    if ($GLOBALS['comment_like_json']) {
        comment_like_answer(array('error' => $error, 'message' => $message), $status);
    }

    // output_error() reads a 404 as an address nobody answers (short links,
    // the 404 log); a comment refused here is not one.
    output_error(h($message), ($status === 404) ? 400 : $status);
}

if ($comment_like_method !== 'POST') {
    header('Allow: POST');
    comment_like_refuse('method', lang('Method not allowed.'), 405);
}

// A body over post_max_size reaches PHP as an empty $_POST; without this it
// would read as a missing token.
if (pg_post_body_discarded()) {
    comment_like_refuse('request', lang('The request was too large.'), 413);
}

pg_request_single_values(array('comment_id', 'action', 'token', 'send_to'));

// The token check of validate_token_field(), answered the way the request
// was asked: that function always prints an HTML page. Without it a page on
// another site could like comments in the member's name.
$session_token = (string) ($_SESSION['software']['token'] ?? '');
$post_token = (string) ($_POST['token'] ?? '');

if (($session_token === '') || !hash_equals($session_token, $post_token)) {
    comment_like_refuse('session', lang('Your session has expired. Reload the page and try again.'), 403);
}

$action = pg_comment_like_action($_POST['action'] ?? '');
$comment_id = pg_comment_like_comment_id($_POST['comment_id'] ?? '');

if (($action === '') || ($comment_id <= 0)) {
    comment_like_refuse('request', lang('Invalid request.'), 400);
}

if (!pg_comment_likes_ready()) {
    comment_like_refuse('unavailable', lang('Likes are not available on this site yet.'), 503);
}

try {
    $facts = pg_comment_like_facts($comment_id);
} catch (Throwable $error) {
    comment_like_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

$refusal = pg_comment_like_refusal($facts);

$refusals = array(
    'sign_in' => array(lang('Please sign in to like comments.'), 403),
    'not_found' => array(lang('Sorry, the item could not be found.'), 404),
    'off' => array(lang('Comments on this page cannot be liked.'), 403),
    'not_published' => array(lang('This comment cannot be liked until it is published.'), 403),
    'own' => array(lang('You cannot like your own comment.'), 403),
);

if ($refusal !== '') {
    $answer = isset($refusals[$refusal]) ? $refusals[$refusal] : $refusals['not_found'];
    comment_like_refuse($refusal, $answer[0], $answer[1]);
}

// Counted once the request is known to come from a member on the site's own
// page.
if (pg_comment_like_throttled($facts['user_id'])) {
    header('Retry-After: ' . PG_COMMENT_LIKE_WINDOW);
    comment_like_refuse('rate', lang('You have liked too many comments in a short time. Please wait a minute and try again.'), 429);
}

$liked = ($action === 'like');

try {
    $count = pg_comment_like_set($comment_id, $facts['user_id'], $liked);
} catch (Throwable $error) {
    $count = null;
}

if ($count === null) {
    comment_like_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

if ($comment_like_json) {
    comment_like_answer(array(
        'comment_id' => $comment_id,
        'liked' => $liked,
        'count' => pg_comment_like_count_text($count),
    ));
}

// A form without a script goes back to the comment on the page it was sent
// from.
session_write_close();

header('Location: ' . URL_SCHEME . HOSTNAME . strtok(pg_safe_redirect_path($_POST['send_to'] ?? ''), '#') . '#c-' . $comment_id);
exit();
