<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the window "Move to another date" asks for, in JSON
 * (assets/js/pg_ticket_move.js), on View Order and on Ticket check-in.
 * GET ?item= shows an order's reservation line and the dates it can go to
 * (?from= the first day, ?limit= how many, ?part=dates the list alone).
 * POST, with the session's token, moves it: item, was, to, tell.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move_html.php');

$answer = function ($status, array $body) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
};

// validate_user() prints the sign-in page, which the script cannot read.
if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
    $answer(401, array('error' => lang('Your session has expired. Reload the page and sign in again.')));
}

$user = validate_user();
$posted = ($_SERVER['REQUEST_METHOD'] === 'POST');
$sent = $posted ? $_POST : $_GET;
$token = (string) ($_SESSION['software']['token'] ?? '');

if ($posted && (($token === '') || !is_string($sent['token'] ?? null) || !hash_equals($token, $sent['token']))) {
    $answer(403, array('error' => lang('Your session expired. Reload the page and try again.')));
}

$item = (is_string($sent['item'] ?? null) && ctype_digit($sent['item'])) ? (int) $sent['item'] : 0;
$line = (defined('CALENDARS') && CALENDARS) ? pg_event_ticket_move_line($item) : null;

// Nothing of an order is said to who may not check in its event: an order
// that is not theirs reads as one that is not there.
if (($line !== null) && !pg_check_in_allowed((int) $line['calendar_event_id'], $user, 'validate_calendar_event_access')) {
    log_activity(lang('access denied to move an event reservation'), $_SESSION['sessionusername'] ?? '');
    $line = null;
}

if ($line === null) {
    $answer(404, array('error' => pg_event_ticket_move_refusal_text('missing')));
}

$log_user = (string) $_SESSION['sessionusername'];
$now = time();

session_write_close();

if ($posted) {
    $from = pg_event_ticket_move_date($sent['was'] ?? null);
    $to = pg_event_ticket_move_date($sent['to'] ?? null);

    if (($from === null) || ($to === null)) {
        $answer(400, array('error' => lang('Pick the new date first.')));
    }

    $result = pg_error_json_action(function () use ($item, $from, $to, $sent, $user, $log_user, $now) {
        $moved = pg_event_ticket_move($item, $from, $to, ($sent['tell'] ?? '') === '1', $user, $log_user, $now);

        return ($moved['refusal'] === '')
            ? array('view' => 'done', 'html' => pg_event_ticket_move_done_html($moved))
            : array('refused' => $moved['refusal'], 'error' => pg_event_ticket_move_refusal_text($moved['refusal']));
    }, array('error' => lang('The server ran into an error. Close this window and look at the date before you try again.')));

    $answer(!isset($result['error']) ? 200 : (isset($result['refused']) ? 409 : 500), $result);
}

$from = pg_event_ticket_move_from($sent['from'] ?? null, date('Y-m-d', $now));
$limit = (is_string($sent['limit'] ?? null) && ctype_digit($sent['limit'])) ? max(PG_EVENT_TICKET_MOVE_PAGE, min(PG_EVENT_TICKET_MOVE_MOST, (int) $sent['limit'])) : PG_EVENT_TICKET_MOVE_PAGE;
$refusal = pg_event_ticket_move_refusal($line);

if ($refusal !== '') {
    $answer(200, array('view' => 'stop', 'html' => '<p class="mb-0">' . h(pg_event_ticket_move_refusal_text($refusal)) . '</p>'));
}

$result = pg_error_json_action(function () use ($line, $user, $from, $limit, $now, $sent) {
    return array('view' => 'pick', 'html' => (($sent['part'] ?? '') === 'dates')
        ? pg_event_ticket_move_dates_html($line, $user, $from, $limit, $now)
        : pg_event_ticket_move_pick_html($line, $user, $from, $now));
}, array('error' => lang('The dates did not load. Try again in a moment.')));

$answer(isset($result['error']) ? 500 : 200, $result);
