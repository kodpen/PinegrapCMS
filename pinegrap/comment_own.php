<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A signed-in member edits the words of a comment they wrote, or deletes it
 * (includes/fn/comment_own.php).
 *
 *   POST comment_id, action=edit | delete, token[, message][, send_to]
 *        edit:   {"comment_id": N, "held": bool}: held, it waits for
 *                approval again
 *        delete: {"comment_id": N, "deleted": true}
 *
 * A POST sent with X-Requested-With: XMLHttpRequest is answered in JSON; any
 * other POST (a form, without a script) is sent back to its send_to field, a
 * path on the site: to the comment (#c-<id>) after an edit, to the list
 * (#software_comments) after a delete. A refusal is {"error": <code>,
 * "message": <sentence>} with its status: method 405, request 400 or 413,
 * session 403 (the token), empty 400 (no words), sign_in 403, not_found
 * 404, off 403, not_own 403, locked 403, closed 403, failed 500.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

$comment_own_method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));

$comment_own_json = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

// From here on a failed query of a script's request is a JSON error, never
// the HTML error screen and never the database's own words.
if ($comment_own_json) {
    pg_error_throws(true);
}

/**
 * Sends one JSON answer and stops.
 *
 * @param array $data
 * @param int   $status
 */
function comment_own_answer($data, $status = 200)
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
function comment_own_refuse($error, $message, $status)
{
    if ($GLOBALS['comment_own_json']) {
        comment_own_answer(array('error' => $error, 'message' => $message), $status);
    }

    // output_error() reads a 404 as an address nobody answers (short links,
    // the 404 log); a comment refused here is not one.
    output_error(h($message) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.', ($status === 404) ? 400 : $status);
}

if ($comment_own_method !== 'POST') {
    header('Allow: POST');
    comment_own_refuse('method', lang('Method not allowed.'), 405);
}

// A body over post_max_size reaches PHP as an empty $_POST; without this it
// would read as a missing token.
if (pg_post_body_discarded()) {
    comment_own_refuse('request', lang('The request was too large.'), 413);
}

pg_request_single_values(array('comment_id', 'action', 'token', 'message', 'send_to'));

// The token check of validate_token_field(), answered the way the request
// was asked: that function always prints an HTML page.
$session_token = (string) ($_SESSION['software']['token'] ?? '');
$post_token = (string) ($_POST['token'] ?? '');

if (($session_token === '') || !hash_equals($session_token, $post_token)) {
    comment_own_refuse('session', lang('Your session has expired. Reload the page and try again.'), 403);
}

$action = pg_comment_own_action($_POST['action'] ?? '');
$comment_id = pg_comment_like_comment_id($_POST['comment_id'] ?? '');

if (($action === '') || ($comment_id <= 0)) {
    comment_own_refuse('request', lang('Invalid request.'), 400);
}

try {
    $facts = pg_comment_own_facts($comment_id);
} catch (Throwable $error) {
    comment_own_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

$refusal = pg_comment_own_refusal($facts);

$refusals = array(
    'sign_in' => array(lang('Please sign in to change your comment.'), 403),
    'not_found' => array(lang('Sorry, the item could not be found.'), 404),
    'off' => array(lang('Comments on this page cannot be changed.'), 403),
    'not_own' => array(lang('You can change only your own comments.'), 403),
    'locked' => array(lang('A review or a question keeps its words.'), 403),
    'closed' => array(lang("We're sorry. New comments are no longer being accepted."), 403),
);

if ($refusal !== '') {
    $answer = isset($refusals[$refusal]) ? $refusals[$refusal] : $refusals['not_found'];
    comment_own_refuse($refusal, $answer[0], $answer[1]);
}

$send_to = strtok(pg_safe_redirect_path($_POST['send_to'] ?? ''), '#');

if ($action === 'edit') {
    $message = pg_comment_own_message($_POST['message'] ?? '');

    if ($message === '') {
        $label = mb_strtolower(get_comment_label(array('label' => $facts['label'])));
        comment_own_refuse('empty', lang(array('string' => 'A {var:1} is required.', 'vars' => $label)), 400);
    }

    try {
        $done = pg_comment_own_save($facts, $message);
    } catch (Throwable $error) {
        $done = false;
    }

    if (!$done) {
        comment_own_refuse('failed', lang('Something went wrong. Please try again.'), 500);
    }

    // A comment held again stays in view for its writer, as their new one
    // does (pg_comments_viewer()).
    if ($facts['held']) {
        if (!isset($_SESSION['software']['added_comments']) || !is_array($_SESSION['software']['added_comments'])) {
            $_SESSION['software']['added_comments'] = array();
        }

        $_SESSION['software']['added_comments'][] = $comment_id;
    }

    if ($comment_own_json) {
        comment_own_answer(array('comment_id' => $comment_id, 'held' => (bool) $facts['held']));
    }

    session_write_close();
    header('Location: ' . URL_SCHEME . HOSTNAME . $send_to . '#c-' . $comment_id);
    exit();
}

try {
    $done = pg_comment_own_delete($facts);
} catch (Throwable $error) {
    $done = false;
}

if (!$done) {
    comment_own_refuse('failed', lang('Something went wrong. Please try again.'), 500);
}

if ($comment_own_json) {
    comment_own_answer(array('comment_id' => $comment_id, 'deleted' => true));
}

session_write_close();
header('Location: ' . URL_SCHEME . HOSTNAME . $send_to . '#software_comments');
exit();
