<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The window "Close this day" of the Calendars screen: its frame on
 * calendars.php, and what close_calendar_day.php puts in it (the day's
 * dates to tick, what closing them does, how far it is, its result), and the
 * line above the calendar for a day whose closing was left half done.
 * assets/js/pg_day_close.js moves it.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close.php');

/** The most orders a result shows before "N more". */
const PG_CALENDAR_DAY_CLOSE_SHOWN = 50;

/**
 * A day in words, in the site's order. Plain text.
 *
 * @param string $day YYYY-MM-DD
 * @return string
 */
function pg_calendar_day_close_day_text($day)
{
    return get_absolute_time(array('timestamp' => strtotime($day . ' 12:00:00'), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'));
}

/**
 * The hours of a date for staff, also those the event hides on the site. One
 * that ends on another day names it. Pure but for lang().
 *
 * @param array  $date        of pg_calendar_day_close_dates()
 * @param string $date_format
 * @param string $time_format
 * @return string plain text
 */
function pg_calendar_day_close_hours(array $date, $date_format, $time_format)
{
    list($start, $end) = $date['window'];
    $until = (date('Y-m-d', $start) !== date('Y-m-d', $end)) ? date($date_format, $end) : '';

    if ($date['all_day']) {
        return lang('All day') . (($until !== '') ? ' – ' . $until : '');
    }

    return date($time_format, $start) . (($end > $start) ? ' – ' . trim($until . ' ' . date($time_format, $end)) : '');
}

/**
 * One line of what closing the day does.
 *
 * @param string $kind keep, go or info
 * @param string $text plain text
 * @param string $line plain text, '' for none
 * @return string HTML
 */
function pg_calendar_day_close_effect_html($kind, $text, $line = '')
{
    $icons = array('keep' => 'bi-check-circle-fill', 'go' => 'bi-x-circle-fill', 'info' => 'bi-info-circle-fill');

    return '<li class="pg-effect pg-effect-' . $kind . '"><i class="bi ' . $icons[$kind] . '" aria-hidden="true"></i><div>' . h($text)
        . (($line !== '') ? '<span class="pg-effect-line">' . h($line) . '</span>' : '') . '</div></li>';
}

/**
 * What closing the ticked dates does, and what the people read.
 *
 * @param array $dates the ticked ones of pg_calendar_day_close_dates()
 * @return string HTML
 */
function pg_calendar_day_close_look_html(array $dates)
{
    if (!$dates) {
        return '<p class="pg-text-2 mb-0">' . h(lang('Tick the events that do not take place on this day.')) . '</p>';
    }

    $look = pg_calendar_day_close_look($dates);
    $people = $look['mails'] + $look['texts'];
    $html = pg_calendar_day_close_effect_html('go', lang(array('string' => 'Dates taken off the calendar: {var:1}', 'vars' => array(pg_format_number(count($dates), 0)))));

    if ($people > 0) {
        $line = lang('Each gets one message for all their dates of this day.');
        $line .= ($look['texts'] > 0) ? ' ' . lang(array('string' => 'By e-mail: {var:1}, by text message: {var:2}.', 'vars' => array(pg_format_number($look['mails'], 0), pg_format_number($look['texts'], 0)))) : '';
        $html .= pg_calendar_day_close_effect_html('info', lang(array('string' => 'Buyers written to: {var:1}', 'vars' => array(pg_format_number($people, 0)))), $line);
    }

    if ($look['calls'] > 0) {
        $html .= pg_calendar_day_close_effect_html('info', lang(array('string' => 'Buyers to call: {var:1}', 'vars' => array(pg_format_number($look['calls'], 0)))),
            lang('Their orders have no e-mail address and no number a text can go to. They are listed once the day is closed.'));
    }

    $html .= ($people + $look['calls'] > 0)
        ? pg_calendar_day_close_effect_html('keep', lang('Orders and payments stay as they are'), lang('Nothing is refunded. The orders are listed once the day is closed, for you to refund where needed.'))
        : pg_calendar_day_close_effect_html('keep', lang('Nobody has reserved these dates'));

    return '<ul class="pg-card-inner pg-effects">' . $html . '</ul>' . pg_calendar_day_close_samples_html($look['samples']);
}

/**
 * The messages as the buyers read them, a language at a time.
 *
 * @param array $samples pg_calendar_day_close_look()
 * @return string HTML, '' when nobody is written to
 */
function pg_calendar_day_close_samples_html(array $samples)
{
    if (!$samples) {
        return '';
    }

    pg_tr_load();
    $options = '';
    $panes = '';

    foreach (array_keys($samples) as $i => $language) {
        $sample = $samples[$language];
        $attributes = ' lang="' . h($language) . '" dir="auto"';
        $options .= '<option value="' . h($language) . '">' . h(pg_tr_language_label($language)) . '</option>';
        $panes .= '<div data-dc-sample="' . h($language) . '"' . (($i > 0) ? ' hidden' : '') . '>';

        if ($sample['mail']) {
            // A link of the preview leads nowhere: it would leave the window.
            $body = preg_replace('/<a [^>]*>(.*?)<\/a>/su', '<span class="text-decoration-underline">$1</span>', $sample['mail']['body']);
            $panes .= '<div class="pg-card-inner pg-dc-mail"' . $attributes . '><p><strong>' . h($sample['mail']['subject']) . '</strong></p>' . $body . '</div>';
        }

        if ($sample['text'] !== null) {
            $panes .= '<p class="pg-group-label mt-3">' . h(lang('Text message')) . '</p><div class="pg-card-inner pg-dc-mail"' . $attributes . '>' . h($sample['text']) . '</div>';
        }

        $panes .= '</div>';
    }

    return '<div class="d-flex align-items-center justify-content-between gap-3 mt-4 mb-2"><h3 class="pg-title-status mb-0">' . h(lang('The message')) . '</h3>'
        . ((count($samples) > 1) ? '<select class="pg-input pg-dc-language" data-dc-language aria-label="' . h(lang('Language')) . '">' . $options . '</select>' : '') . '</div>'
        . '<p class="pg-text-meta">' . h(lang('An example: each buyer reads their own dates, in the language of their order.')) . '</p>' . $panes;
}

/**
 * The events that began on an earlier day and still run on this one. Closing
 * the day leaves them as they are, so each is named with the way to it.
 *
 * @param array $running of pg_calendar_day_close_dates()
 * @return string HTML, '' for none
 */
function pg_calendar_day_close_running_html(array $running)
{
    $rows = '';
    $date_format = pg_sw_default_date_format('date');
    $time_format = pg_calendar_event_notice_time_format();

    foreach ($running as $date) {
        $line = date($date_format, $date['window'][0]) . ' ' . pg_calendar_day_close_hours($date, $date_format, $time_format)
            . ' · ' . lang(array('string' => 'Places reserved: {var:1}', 'vars' => array(pg_format_number(pg_calendar_event_places_reserved($date['event_id'], $date['number'], $date['shared']), 0))));
        $rows .= '<li class="pg-list-row pg-dc-row"><div class="pg-list-row-main"><span class="pg-list-row-title">' . h($date['name'])
            . ($date['published'] ? '' : pg_calendar_state_pills_html(array('unpublished' => lang('Not published')))) . '</span>'
            . '<span class="pg-list-row-text">' . h($line) . ' · <a href="edit_calendar_event.php?id=' . (int) $date['event_id'] . '">' . h(lang('Open the event')) . '</a></span></div></li>';
    }

    return ($rows === '') ? '' : '<div class="mt-4"><p class="pg-text-2 mb-2">' . h(lang('These began on an earlier day and still run on this one. Closing the day does not change them, and nobody is told.')) . '</p>'
        . '<ul class="pg-card-inner pg-dc-rows">' . $rows . '</ul></div>';
}

/**
 * The day's dates to tick, with what closing them does under them.
 *
 * @param array  $list     pg_calendar_day_close_dates()
 * @param string $calendar the calendar the list is limited to, '' for all
 * @return string HTML
 */
function pg_calendar_day_close_pick_html(array $list, $calendar = '')
{
    $rows = '';
    $open = array();
    $date_format = pg_sw_default_date_format('date');
    $time_format = pg_calendar_event_notice_time_format();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    pg_event_ticket_kind_rows(array_column(array_merge($list['dates'], $list['running']), 'event_id'));
    $running = pg_calendar_day_close_running_html($list['running']);

    foreach ($list['dates'] as $i => $date) {
        $line = pg_calendar_day_close_hours($date, $date_format, $time_format);
        $mark = $date['published'] ? '' : pg_calendar_state_pills_html(array('unpublished' => lang('Not published')));

        if ($date['state'] === 'open') {
            $open[] = $date;
            $line .= ' · ' . lang(array('string' => 'Places reserved: {var:1}', 'vars' => array(pg_format_number(pg_calendar_event_places_reserved($date['event_id'], $date['number'], $date['shared']), 0))));
            $rows .= '<li class="pg-list-row pg-dc-row"><input type="checkbox" class="pg-checkbox" id="pg_dc_' . $i . '" value="' . h($date['key']) . '" data-dc-date checked>'
                . '<label class="pg-list-row-main" for="pg_dc_' . $i . '"><span class="pg-list-row-title">' . h($date['name']) . $mark . '</span><span class="pg-list-row-text">' . h($line) . '</span></label></li>';
            continue;
        }

        $why = ($date['state'] === 'over')
            ? h(lang('Already over.'))
            : h(lang('It has only this one date, so it is not closed here.')) . ' <a href="edit_calendar_event.php?id=' . (int) $date['event_id'] . '">' . h(lang('Open the event')) . '</a>';
        $rows .= '<li class="pg-list-row pg-dc-row"><span class="pg-dc-none" aria-hidden="true"></span><div class="pg-list-row-main"><span class="pg-list-row-title">' . h($date['name']) . $mark . '</span>'
            . '<span class="pg-list-row-text">' . h($line) . ' · ' . $why . '</span></div></li>';
    }

    $notes = ($calendar !== '') ? '<p class="pg-text-meta">' . h(lang(array('string' => 'Only the events of the calendar "{var:1}" are listed.', 'vars' => array($calendar)))) . '</p>' : '';
    $notes .= $list['others'] ? '<p class="pg-text-meta">' . h(lang('This day has other events, which you may not change. They stay on the calendar.')) . '</p>' : '';

    if ($rows === '') {
        return '<p class="pg-text-2">' . h(lang('No event you can close begins on this day.')) . '</p>' . $running . $notes;
    }

    return ((count($open) > 1) ? '<div class="pg-dc-row pg-dc-all"><input type="checkbox" class="pg-checkbox" id="pg_dc_all" data-dc-all checked><label class="pg-text-2" for="pg_dc_all">' . h(lang('Select all')) . '</label></div>' : '')
        . '<ul class="pg-card-inner pg-dc-rows">' . $rows . '</ul>' . $running . $notes
        . ($open ? '<div class="mt-4" data-dc-look aria-live="polite">' . pg_calendar_day_close_look_html($open) . '</div>' : '');
}

/**
 * How far a closing is. Pure but for lang().
 *
 * @param array    $state
 * @param int|null $left_to_tell people still to be told, null when not counted yet
 * @return array text and percent
 */
function pg_calendar_day_close_progress(array $state, $left_to_tell = null)
{
    if ($state['plan']) {
        $done = count($state['off']);
        $all = $done + count($state['plan']);

        return array(
            'text'    => lang(array('string' => 'Dates taken off the calendar: {var:1} of {var:2}', 'vars' => array(pg_format_number($done, 0), pg_format_number($all, 0)))),
            'percent' => (int) floor(50 * $done / $all),
        );
    }

    $done = $state['told'] + $state['texted'] + $state['waiting'] + $state['failed'];

    if ($left_to_tell === null) {
        return array('text' => lang('All dates are off the calendar. The buyers are told next.'), 'percent' => 50);
    }

    return array(
        'text'    => lang(array('string' => 'Buyers told: {var:1} of {var:2}', 'vars' => array(pg_format_number($done, 0), pg_format_number($done + $left_to_tell, 0)))),
        'percent' => 50 + (int) floor(50 * $done / max(1, $done + $left_to_tell)),
    );
}

/**
 * The window's body while the day is being closed.
 *
 * @param array $progress pg_calendar_day_close_progress()
 * @return string HTML
 */
function pg_calendar_day_close_run_html(array $progress)
{
    return '<p class="pg-text-2" role="status" data-dc-text>' . h($progress['text']) . '</p>'
        . '<div class="progress" role="progressbar" aria-label="' . h(lang('Close this day')) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int) $progress['percent'] . '" data-dc-bar><div class="progress-bar" style="width: ' . (int) $progress['percent'] . '%"></div></div>'
        . '<p class="pg-text-meta mt-3 mb-0">' . h(lang('Keep this window open. If it is interrupted, open the day again and go on: no date goes twice and nobody is written to twice.')) . '</p>';
}

/**
 * A closing that was left half done.
 *
 * @param array $state
 * @return string HTML
 */
function pg_calendar_day_close_open_html(array $state)
{
    $by = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $state['user'] . "'");
    $told = $state['told'] + $state['texted'] + $state['waiting'] + $state['failed'];

    return '<p>' . h(($by !== '')
            ? lang(array('string' => 'The closing of this day is not finished. {var:1} started it.', 'vars' => array($by)))
            : lang('The closing of this day is not finished.')) . '</p>'
        . '<ul class="pg-card-inner pg-effects">'
        . pg_calendar_day_close_effect_html('keep', lang(array('string' => 'Dates taken off the calendar: {var:1}', 'vars' => array(pg_format_number(count($state['off']), 0)))))
        . ($state['plan'] ? pg_calendar_day_close_effect_html('go', lang(array('string' => 'Dates still on the calendar: {var:1}', 'vars' => array(pg_format_number(count($state['plan']), 0))))) : '')
        . pg_calendar_day_close_effect_html($told ? 'info' : 'go', $told
            ? lang(array('string' => 'Buyers told so far: {var:1}. The others do not know yet.', 'vars' => array(pg_format_number($told, 0))))
            : lang('The buyers have not been told yet.'))
        . '</ul>';
}

/**
 * The result: how many dates went, who was told, whom to call, the orders.
 * A person who may not open orders reads the counts.
 *
 * @param array $state
 * @param array $user
 * @return string HTML
 */
function pg_calendar_day_close_result_html(array $state, array $user)
{
    $sees = pg_calendar_event_text_sees_phones($user);
    $about = pg_calendar_day_close_orders($state);
    $words = pg_calendar_event_notice_words(0, true, true, array(
        'people' => $state['told'] + $state['texted'] + $state['waiting'] + $state['failed'],
        'told' => $state['told'], 'texted' => $state['texted'], 'waiting' => $state['waiting'], 'failed' => $state['failed']));
    $html = '<div class="pg-result" role="status"><span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span><div><span class="pg-result-title">' . h(lang('The day is closed')) . '</span>'
        . '<span class="pg-result-line">' . h(lang(array('string' => 'Dates taken off the calendar: {var:1}', 'vars' => array(pg_format_number(count($state['off']), 0))))) . '</span></div></div>';

    foreach ($words['notices'] as $text) {
        $html .= '<p class="mt-3 mb-0">' . h($text) . '</p>';
    }

    $last = count($words['warnings']) - 1;

    foreach ($words['warnings'] as $i => $text) {
        $html .= '<div class="alert theme-warning mt-3 mb-0">' . h($text) . ((($i === $last) && $sees) ? pg_calendar_event_text_left_html($about['left']) : '') . '</div>';
    }

    $count = count($about['orders']);

    if ($count === 0) {
        return $html;
    }

    $html .= '<h3 class="pg-title-status mt-4 mb-2">' . h(lang(array('string' => 'Orders with places on this day: {var:1}', 'vars' => array(pg_format_number($count, 0))))) . '</h3>';

    if (!$sees) {
        return $html;
    }

    $links = array();

    foreach ($about['orders'] as $order_id => $order_number) {
        $links[] = '<a href="view_order.php?id=' . (int) $order_id . '" target="_blank" rel="noopener">' . h(lang(array('string' => 'Order #{var:1}', 'vars' => array($order_number)))) . '</a>';
    }

    $rest = array_slice($links, PG_CALENDAR_DAY_CLOSE_SHOWN);

    return $html . '<div class="pg-dc-orders">' . implode('', array_slice($links, 0, PG_CALENDAR_DAY_CLOSE_SHOWN)) . '</div>'
        . ($rest ? '<details class="mt-2"><summary>' . h(lang(array('string' => '{var:1} more', 'vars' => array(pg_format_number(count($rest), 0))))) . '</summary><div class="pg-dc-orders">' . implode('', $rest) . '</div></details>' : '');
}

/**
 * How many bookings of the user's sight still stand on a day and are not
 * over: closing the day takes events off, never a booking.
 *
 * @param string $day YYYY-MM-DD
 * @param array  $user
 * @return int
 */
function pg_calendar_day_close_bookings($day, array $user)
{
    if (!pg_booking_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $scope = pg_booking_agenda_user_scope($user);

    if ($scope === false) {
        return 0;
    }

    $rows = pg_booking_agenda_rows(strtotime($day . ' 00:00:00'), strtotime($day . ' 00:00:00 +1 day'), (int) $scope, array('requested', 'confirmed'), true);

    return count(array_filter($rows, function ($row) {
        return (int) $row['end_at'] > time();
    }));
}

/**
 * The line that names the day's bookings, with the way to them. Pure but for
 * lang().
 *
 * @param string $day YYYY-MM-DD
 * @param int    $count
 * @return string HTML, '' for none
 */
function pg_calendar_day_close_bookings_html($day, $count)
{
    if ((int) $count < 1) {
        return '';
    }

    return '<div class="alert theme-warning mt-4 mb-0">' . h(lang(array('string' => 'Bookings on this day: {var:1}', 'vars' => array(pg_format_number((int) $count, 0))))) . '. '
        . h(lang('Closing the day does not cancel them, and their customers are not told.'))
        . ' <a href="view_bookings.php?view=day&amp;date=' . h($day) . '" target="_blank" rel="noopener">' . h(lang('Open the bookings')) . '</a></div>';
}

/**
 * What the window shows of a day.
 *
 * @param string $day
 * @param array  $user
 * @param int    $calendar_id the viewed calendar, 0 for all
 * @return array view ('pick', 'open', 'result' or 'blocked') and html
 */
function pg_calendar_day_close_window($day, array $user, $calendar_id = 0)
{
    $state = pg_calendar_day_close_read($day);
    $bookings = pg_calendar_day_close_bookings_html($day, pg_calendar_day_close_bookings($day, $user));

    if (!$state) {
        $calendar = ((int) $calendar_id > 0) ? (string) db_value("SELECT name FROM calendars WHERE id = '" . (int) $calendar_id . "'") : '';
        $list = pg_calendar_day_close_dates($day, $user, $calendar_id);

        return array('view' => in_array('open', array_column($list['dates'], 'state'), true) ? 'pick' : 'empty', 'html' => pg_calendar_day_close_pick_html($list, $calendar) . $bookings);
    }

    if (!pg_calendar_day_close_mine(pg_calendar_day_close_events($state), $user)) {
        return array('view' => 'blocked', 'html' => pg_calendar_day_close_blocked_html());
    }

    return ($state['done'] > 0)
        ? array('view' => 'result', 'html' => pg_calendar_day_close_result_html($state, $user) . $bookings)
        : array('view' => 'open', 'html' => pg_calendar_day_close_open_html($state));
}

/**
 * What a person reads who may not change every event of a closing.
 *
 * @return string HTML
 */
function pg_calendar_day_close_blocked_html()
{
    return '<p class="mb-0">' . h(lang('Somebody else is closing this day, with events you may not change. A manager can go on with it.')) . '</p>';
}

/**
 * The line above the calendar for each day whose closing is half done or
 * whose result nobody has closed, for who may go on with it.
 *
 * @param array $user
 * @return string HTML, '' for none
 */
function pg_calendar_day_close_notes_html(array $user)
{
    $html = '';

    foreach (pg_calendar_day_close_all() as $day => $state) {
        if (!pg_calendar_day_close_mine(pg_calendar_day_close_events($state), $user)) {
            continue;
        }

        $done = $state['done'] > 0;
        $text = array('string' => $done ? '{var:1} is closed. The orders to look after are listed in the result.' : 'The closing of {var:1} is not finished.', 'vars' => array(pg_calendar_day_close_day_text($day)));
        $html .= '<div class="alert ' . ($done ? 'theme-info' : 'theme-warning') . ' d-flex flex-wrap align-items-center gap-3"><span class="flex-grow-1">' . h(lang($text)) . '</span>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-day-close="' . h($day) . '">' . h($done ? lang('See the result') : lang('Go on')) . '</button></div>';
    }

    return $html;
}

/**
 * The window's frame and its script, once on the Calendars screen.
 *
 * @param int $calendar_id the viewed calendar, 0 for all
 * @return string HTML
 */
function pg_calendar_day_close_dialog_html($calendar_id)
{
    $button = function ($views, $action, $class, $label) {
        return '<button type="button" class="pg-button ' . $class . '" data-dc-views="' . $views . '" data-dc-action="' . $action . '" hidden>' . h($label) . '</button>';
    };

    return '<dialog class="dialog" id="pg_day_close" aria-labelledby="pg_day_close_title" data-bs-backdrop="static" data-calendar="' . (int) $calendar_id . '" data-token="' . h((string) ($_SESSION['software']['token'] ?? '')) . '"'
        . ' data-loading="' . h(lang('Loading…')) . '" data-lost="' . h(lang('The connection was lost. What is done stays done: go on when it is back.')) . '">'
        . '<div class="dialog-header"><div class="min-w-0"><h2 class="dialog-title h5 mb-0" id="pg_day_close_title">' . h(lang('Close this day')) . '</h2><p class="pg-card-sub mb-0" data-dc-day></p></div>'
        . '<button type="button" class="btn-close" data-dc-action="leave" aria-label="' . h(lang('Close')) . '"></button></div>'
        . '<div class="dialog-body"><div class="alert theme-danger" role="alert" data-dc-error hidden></div><div data-dc-body></div></div>'
        . '<div class="dialog-footer">'
        . $button('pick', 'leave', 'pg-button-quiet', lang('Cancel'))
        . $button('wait open blocked empty', 'leave', 'pg-button-quiet', lang('Close'))
        . $button('run', 'stop', 'pg-button-quiet', lang('Stop'))
        . $button('pick', 'start', 'pg-button-danger', lang('Close the day'))
        . $button('open', 'go', 'pg-button-fill', lang('Go on'))
        . $button('result', 'finish', 'pg-button-fill', lang('Done'))
        . '</div></dialog>'
        . '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_day_close.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_day_close.js') . '"></script>';
}
