<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the window "Close this day" of the Calendars screen asks for, in JSON
 * (assets/js/pg_day_close.js). GET ?day= shows the day. POST, with the
 * session's token, takes action: look (what closing the ticked dates does),
 * start, step (one slice of the work) and finish (the result was read).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close_html.php');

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

if (!validate_calendars_access($user, true)) {
    $answer(403, array('error' => lang('Access denied.')));
}

$posted = ($_SERVER['REQUEST_METHOD'] === 'POST');
$sent = $posted ? $_POST : $_GET;
$token = (string) ($_SESSION['software']['token'] ?? '');

if ($posted && (($token === '') || !is_string($sent['token'] ?? null) || !hash_equals($token, $sent['token']))) {
    $answer(403, array('error' => lang('Your session expired. Reload the page and try again.')));
}

$day = pg_calendar_day_close_day($sent['day'] ?? '');
$action = $posted ? (is_string($sent['action'] ?? null) ? $sent['action'] : '') : 'show';

if (($day === '') || !in_array($action, array('show', 'look', 'start', 'step', 'finish'), true)) {
    $answer(400, array('error' => lang('Record not found.')));
}

$calendar_id = (is_string($sent['calendar_id'] ?? null) && ctype_digit($sent['calendar_id'])) ? (int) $sent['calendar_id'] : 0;
$log_user = (string) $_SESSION['sessionusername'];

// A slice takes seconds: the panel's other requests need not wait for it.
session_write_close();

$result = pg_error_json_action(function () use ($day, $action, $sent, $user, $calendar_id, $log_user) {
    $keys = pg_calendar_day_close_keys($sent['dates'] ?? null);

    if ($action === 'look') {
        return array('html' => pg_calendar_day_close_look_html(array_values(array_filter(pg_calendar_day_close_dates($day, $user, $calendar_id)['dates'], function ($date) use ($keys) {
            return ($date['state'] === 'open') && in_array($date['key'], $keys, true);
        }))));
    }

    if (($action === 'start') || ($action === 'step')) {
        $went = ($action === 'start') ? pg_calendar_day_close_start($day, $keys, $user, $calendar_id) : pg_calendar_day_close_step($day, $user, $log_user);

        if ($went['view'] === 'busy') {
            return $went;
        }

        if ($went['view'] === 'run') {
            $progress = pg_calendar_day_close_progress($went['state'], $went['left_to_tell'] ?? null);

            return array('view' => 'run', 'progress' => $progress, 'html' => pg_calendar_day_close_run_html($progress));
        }
    }

    if ($action === 'finish') {
        pg_calendar_day_close_finish($day, $user);

        return array('view' => 'left');
    }

    return pg_calendar_day_close_window($day, $user, $calendar_id) + array('day' => pg_calendar_day_close_day_text($day));
}, array('error' => lang('It did not work this time. What is done stays done: try again.')));

$answer(isset($result['error']) ? 500 : 200, $result);
