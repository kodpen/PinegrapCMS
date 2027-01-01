<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the kind calendar_day: "Close this day" of the Calendars screen
 * proposed on a card by an assistant or an application. A person with the
 * right to the day's events applies it; it is written as the window writes it
 * (includes/fn/calendar_day_close.php), with that person's rights.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How long an apply goes on with a closing; the Calendars screen ends a longer one. */
const WS_CALENDAR_DAY_SECONDS = 20;

/**
 * The kind, as ws_change_types() holds one. A closing mails everybody who
 * reserved and has no way back, so its fields are tier 3 and it asks a
 * person every time.
 *
 * @return array kind => row
 */
function ws_change_calendar_day_kinds()
{
    return array('calendar_day' => array(
        'label'      => lang('Day closing'),
        'area'       => 'calendar', 'hint' => 'cancel one day\'s events',
        // On the card, where another kind says "New record".
        'action_label' => lang('Close'),
        // How a request names it (ws_ai_change_kinds_named()).
        'words'      => array('günü kapat', 'close day'),
        'right'      => 'calendars',
        'tag'        => '',
        'scope'      => 'calendars:read',
        'table'      => 'calendar_events',
        'actions'    => array('create'),
        'required'   => array('day'),
        'fields'     => array(
            'day' => array('date', 0, lang('Day'), ''),
        ),
        'tier3'      => array('day'),
        'ask_always' => true,
        'guide'      => 'Closes one day: every date of a repeating event that begins that day comes off the calendar, and everybody who reserved is told once by e-mail or text message. No money is given back. day is today or later. Propose it only when the person named the day; it cannot be undone. An event with a single date is not taken off',
    ));
}

/**
 * The person as the closing asks for them (validate_user()).
 *
 * @param array $viewer
 * @return array id, role, publish_calendar_events
 */
function ws_change_calendar_day_user($viewer)
{
    return array('id' => (int) $viewer['id']) + ws_change_event_saver($viewer);
}

/**
 * The dates a person may take off a day now.
 *
 * @param array  $viewer
 * @param string $day
 * @return array[] of pg_calendar_day_close_dates()
 */
function ws_change_calendar_day_open($viewer, $day)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close.php');

    return array_values(array_filter(pg_calendar_day_close_dates($day, ws_change_calendar_day_user($viewer))['dates'], function ($date) {
        return $date['state'] === 'open';
    }));
}

/**
 * Why a day cannot be closed. Pure but for lang().
 *
 * @param string     $day
 * @param string     $today
 * @param int        $open  how many dates can be taken off
 * @param array|null $state a closing of the day that was begun
 * @return string why not, or ''
 */
function ws_change_calendar_day_refusal($day, $today, $open, $state)
{
    if (($day === '') || ($day < $today)) {
        return lang('Choose today or a day to come.');
    }

    // One left half done is gone on with.
    if (is_array($state) && ((int) $state['done'] === 0)) {
        return '';
    }

    return ($open < 1) ? lang('No date of this day can be taken off the calendar by you.') : '';
}

/**
 * Asked when the day is proposed and again when it is applied.
 *
 * @param array $viewer
 * @param array $values day
 * @return string why not, or ''
 */
function ws_change_calendar_day_check($viewer, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close.php');
    $day = pg_calendar_day_close_day($values['day'] ?? '');

    return ws_change_calendar_day_refusal($day, date('Y-m-d'), ($day === '') ? 0 : count(ws_change_calendar_day_open($viewer, $day)), ($day === '') ? null : pg_calendar_day_close_read($day));
}

/**
 * Closes the day. A closing longer than an apply lasts is left as it stands,
 * and the card says where it is gone on with.
 *
 * @param array      $viewer
 * @param string     $action create
 * @param array|null $record
 * @param array      $values day
 * @return array ok, error, id, notice
 */
function ws_change_write_calendar_day($viewer, $action, $record, $values)
{
    $refusal = ws_change_calendar_day_check($viewer, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $day = pg_calendar_day_close_day($values['day']);
    $user = ws_change_calendar_day_user($viewer);
    $state = pg_calendar_day_close_read($day);

    // The result of an earlier closing nobody has read makes room.
    if ($state && ($state['done'] > 0)) {
        pg_calendar_day_close_finish($day, $user);
    }

    $went = pg_calendar_day_close_start($day, array_column(ws_change_calendar_day_open($viewer, $day), 'key'), $user);
    $until = microtime(true) + WS_CALENDAR_DAY_SECONDS;

    while (($went['view'] === 'run') && (microtime(true) < $until)) {
        $went = pg_calendar_day_close_step($day, $user, $user['username']);
    }

    // Dates may be off though the closing is not through.
    pg_page_cache_mark_dirty();

    if ($went['view'] !== 'result') {
        return array('ok' => false, 'id' => 0, 'error' => ($went['view'] === 'run')
            ? lang('The day is being closed, but not everybody has been told yet. Go on with it under Calendars, Close this day.')
            : lang('The day could not be closed now. Look at it under Calendars, Close this day.'));
    }

    $notice = ws_change_calendar_day_done_text($went['state']);

    // The dates of every calendar the person closed: for who opens them all.
    return array('ok' => true, 'error' => '', 'id' => 0, 'notice' => $notice, 'kinds' => ws_change_said_kinds($notice, array('calendar_event' => 0)));
}

/**
 * What the closing did. Pure but for lang().
 *
 * @param array $state pg_calendar_day_close_parse()
 * @return string
 */
function ws_change_calendar_day_done_text(array $state)
{
    return lang(array(
        'string' => 'Dates taken off the calendar: {var:1}. People told by e-mail: {var:2}, by text message: {var:3}, not told: {var:4}.',
        'vars'   => array(count($state['off']), $state['told'] + $state['waiting'], $state['texted'], $state['failed'])));
}

/**
 * What a waiting card says it will do; '' for any other kind.
 *
 * @param string $type
 * @param array  $viewer
 * @param array  $values day
 * @return string
 */
function ws_change_calendar_day_warning($type, $viewer, $values)
{
    if ((string) $type !== 'calendar_day') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close.php');
    $day = pg_calendar_day_close_day($values['day'] ?? '');
    $dates = ($day === '') ? array() : ws_change_calendar_day_open($viewer, $day);

    return $dates ? ws_change_calendar_day_told_text($dates, pg_calendar_day_close_look($dates)) : '';
}

/**
 * Its words. Pure but for lang().
 *
 * @param array[] $dates name
 * @param array   $look  mails, texts, calls
 * @return string
 */
function ws_change_calendar_day_told_text(array $dates, array $look)
{
    $names = array_values(array_unique(array_column($dates, 'name')));
    $shown = implode(', ', array_slice($names, 0, 5)) . ((count($names) > 5) ? '…' : '');

    return lang(array(
        'string' => 'Dates that come off the calendar: {var:1} ({var:2}). People told by e-mail: {var:3}, by text message: {var:4}, to be called by you: {var:5}. No money is given back, and it cannot be undone.',
        'vars'   => array(count($dates), $shown, $look['mails'], $look['texts'], $look['calls'])));
}
