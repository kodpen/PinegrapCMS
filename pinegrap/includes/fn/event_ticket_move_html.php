<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The window "Move to another date" of View Order and of Ticket check-in:
 * its button and its frame, which those screens print, and what
 * move_event_ticket.php puts in it (assets/js/pg_ticket_move.js).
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

/**
 * The button on a reservation line of View Order, for who may check in the
 * event's tickets. A line that cannot move for another reason keeps it: the
 * window says why.
 *
 * @param int    $order_item_id
 * @param mixed  $event_id the line's
 * @param string $status   orders.status
 * @param array  $user     validate_user()
 * @param string $name     the line's product, plain text
 * @return string HTML, '' for a line without it
 */
function pg_event_ticket_move_button($order_item_id, $event_id, $status, array $user, $name)
{
    if (!defined('CALENDARS') || !CALENDARS || ((int) $event_id <= 0) || in_array((string) $status, array('incomplete', 'cancelled'), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

    if (!pg_check_in_allowed((int) $event_id, $user, 'validate_calendar_event_access')) {
        return '';
    }

    return '<button type="button" class="pg-button pg-button-quiet pg-button-sm pg-print-none mt-4 me-2" data-pg-ticket-move="' . (int) $order_item_id . '"'
        . ' aria-label="' . h(lang('Move to another date') . ': ' . $name) . '"><i class="bi bi-calendar-event" aria-hidden="true"></i>' . h(lang('Move to another date')) . '</button>';
}

/**
 * "Fewer pieces" beside it, on a line of an order that awaits its payment. A
 * line that cannot take fewer for another reason keeps it: the page it opens
 * says why (event_ticket_fewer.php).
 *
 * @param int    $order_item_id
 * @param mixed  $event_id the line's
 * @param mixed  $quantity the line's
 * @param bool   $awaiting pg_order_awaiting_payment()
 * @param string $name     the line's product, plain text
 * @return string HTML, '' for a line without it
 */
function pg_event_ticket_fewer_button($order_item_id, $event_id, $quantity, $awaiting, $name)
{
    if (!defined('CALENDARS') || !CALENDARS || ((int) $event_id <= 0) || ((int) $quantity < 2) || !$awaiting) {
        return '';
    }

    return '<a class="pg-button pg-button-quiet pg-button-sm pg-print-none mt-4 me-2" href="fewer_event_tickets.php?order_item_id=' . (int) $order_item_id . '&amp;send_to=' . urlencode(pg_send_to_url('')) . '"'
        . ' aria-label="' . h(lang('Fewer pieces') . ': ' . $name) . '"><i class="bi bi-dash-circle" aria-hidden="true"></i>' . h(lang('Fewer pieces')) . '</a>';
}

/**
 * The window's frame and its script, once on a screen that has the button.
 *
 * @return string HTML
 */
function pg_event_ticket_move_dialog()
{
    $button = function ($views, $action, $class, $label) {
        return '<button type="button" class="pg-button ' . $class . '" data-tm-views="' . $views . '" data-tm-action="' . $action . '" hidden>' . h($label) . '</button>';
    };

    return '<dialog class="dialog" id="pg_ticket_move" aria-labelledby="pg_ticket_move_title" data-bs-backdrop="static" data-token="' . h((string) ($_SESSION['software']['token'] ?? '')) . '"'
        . ' data-loading="' . h(lang('Loading…')) . '" data-lost="' . h(lang('No answer came. Check the connection and try again: a reservation is never moved twice.')) . '">'
        . '<div class="dialog-header"><h2 class="dialog-title h5 mb-0" id="pg_ticket_move_title">' . h(lang('Move to another date')) . '</h2>'
        . '<button type="button" class="btn-close" data-tm-action="leave" aria-label="' . h(lang('Close')) . '"></button></div>'
        . '<div class="dialog-body"><div class="alert theme-danger" role="alert" data-tm-error hidden></div><div data-tm-body></div></div>'
        . '<div class="dialog-footer">'
        . $button('pick', 'leave', 'pg-button-quiet', lang('Cancel'))
        . $button('wait stop', 'leave', 'pg-button-quiet', lang('Close'))
        . $button('pick', 'move', 'pg-button-fill', lang('Move'))
        . $button('done', 'leave', 'pg-button-fill', lang('Done'))
        . '</div></dialog>'
        . pg_fields_script()
        . '<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_ticket_move.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_ticket_move.js') . '"></script>';
}

/**
 * The day the list of dates begins with, as it was asked. A day before today
 * reads as today. Pure.
 *
 * @param mixed  $value
 * @param string $today YYYY-MM-DD
 * @return string YYYY-MM-DD
 */
function pg_event_ticket_move_from($value, $today)
{
    $day = is_string($value) ? $value : '';

    return ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $part) === 1) && checkdate((int) $part[2], (int) $part[3], (int) $part[1])
        && ($day > $today)) ? $day : $today;
}

/**
 * A date as the window posts it, "event-number". Pure.
 *
 * @param mixed $value
 * @return array|null array(event id, number)
 */
function pg_event_ticket_move_date($value)
{
    return (is_string($value) && (preg_match('/^([1-9]\d{0,9})-(\d{1,9})$/D', $value, $part) === 1)) ? array((int) $part[1], (int) $part[2]) : null;
}

/**
 * The window for a line: what moves, from where, the dates and the switch.
 *
 * @param array  $line pg_event_ticket_move_line(), one that can move
 * @param array  $user
 * @param string $from pg_event_ticket_move_from()
 * @param int    $now
 * @return string HTML
 */
function pg_event_ticket_move_pick_html(array $line, array $user, $from, $now)
{
    $number = (int) $line['recurrence_number'];
    $side = pg_calendar_event_notice_side((int) $line['calendar_event_id'], $number);
    $row = function ($label, $text) {
        return '<div class="pg-card-inner-row"><div class="min-w-0"><div class="pg-text-meta">' . h($label) . '</div><div class="text-break">' . h($text) . '</div></div></div>';
    };

    return '<input type="hidden" data-tm-was value="' . (int) $line['calendar_event_id'] . '-' . $number . '">'
        . '<div class="pg-card-inner mb-5">'
        . $row(lang(array('string' => 'Order #{var:1}', 'vars' => array($line['order_number']))), (int) $line['pieces'] . ' × ' . $line['title'])
        . $row(lang('Date now'), pg_event_ticket_move_when($side, $number))
        . '</div>'
        . '<p class="pg-text-2 mb-5">' . h(((int) $line['pieces'] === 1)
            ? lang('One ticket moves.')
            : lang(array('string' => 'All {var:1} tickets of this reservation move together.', 'vars' => array((int) $line['pieces'])))) . '</p>'
        . '<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3"><h3 class="pg-title-status mb-0" id="pg_ticket_move_dates">' . h(lang('New date')) . '</h3>'
        . '<div><label class="pg-field-label" for="pg_ticket_move_from">' . h(lang('From day')) . '</label>'
        . '<input type="date" class="pg-input" id="pg_ticket_move_from" min="' . h(date('Y-m-d', $now)) . '" value="' . h($from) . '" autocomplete="off" data-tm-from data-pg-date></div></div>'
        . '<div data-tm-dates role="radiogroup" aria-labelledby="pg_ticket_move_dates">' . pg_event_ticket_move_dates_html($line, $user, $from, PG_EVENT_TICKET_MOVE_PAGE, $now) . '</div>'
        . '<label class="d-flex align-items-center gap-2 mt-5" for="pg_ticket_move_tell"><input type="checkbox" class="pg-switch" id="pg_ticket_move_tell" data-tm-tell checked><span>' . h(lang('Tell the buyer by e-mail')) . '</span></label>'
        . '<p class="pg-text-meta mt-3 mb-0">' . h(lang('The price paid stays as it is, and the tickets keep their codes.')) . '</p>';
}

/**
 * The dates to choose from, under their days, each with its places left.
 *
 * @param array  $line
 * @param array  $user
 * @param string $from
 * @param int    $limit
 * @param int    $now
 * @param bool   $full  the dates without enough places too, which cannot be
 *                      picked and say why
 * @return string HTML
 */
function pg_event_ticket_move_dates_html(array $line, array $user, $from, $limit, $now, $full = false)
{
    $found = pg_event_ticket_move_dates($line, $user, $from, $limit, $now, $full);
    $time_format = pg_calendar_event_notice_time_format();
    $date_format = pg_sw_default_date_format('date');
    $html = '';
    $day = '';

    if (!$found['dates']) {
        return '<p class="pg-text-2 mb-0" role="status">' . h(lang('No date from this day on has enough places for this reservation.')) . '</p>';
    }

    foreach ($found['dates'] as $i => $date) {
        list($start, $end) = $date['windows'][0];
        $event = $date['event'];
        $many = count($date['windows']) > 1;

        if (date('Y-m-d', $start) !== $day) {
            $day = date('Y-m-d', $start);
            $html .= '<li class="pg-group-label px-3 pt-3">' . h(get_absolute_time(array('timestamp' => $start, 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'))) . '</li>';
        }

        $hours = ((int) $event['all_day'] === 1) ? lang('All day')
            : date($time_format, $start) . (($end > $start) ? ' – ' . trim(((date('Y-m-d', $end) !== $day) ? date($date_format, $end) : '') . ' ' . date($time_format, $end)) : '');
        $series = $many ? lang(array('string' => 'Every date until {var:1}', 'vars' => array(date($date_format, end($date['windows'])[0])))) : '';
        $spots = ($date['spots'] === null) ? '' : lang(array('string' => '{var:1} left', 'vars' => array(pg_format_number($date['spots'], 0))));
        $words = array('full' => lang(array('string' => 'Full (no places left)', 'if_known' => true)) ?? lang('Full'), 'kind' => lang('Sold out for this kind'), 'few' => lang('Not enough left'));
        // Too few: what is left of this kind, which may be less than the places.
        $spots = ($date['full'] === '') ? $spots : $words[$date['full']]
            . ((($date['full'] === 'few') && ($date['pieces'] !== null)) ? ' · ' . lang(array('string' => '{var:1} left', 'vars' => array(pg_format_number($date['pieces'], 0)))) : '');
        $html .= '<li class="pg-list-row pg-dc-row"><input type="radio" class="radio" name="pg_ticket_move_to" id="pg_tm_' . $i . '" value="' . $date['event_id'] . '-' . $date['number'] . '" data-tm-date' . (($date['full'] === '') ? '' : ' disabled') . '>'
            . '<label class="pg-list-row-main" for="pg_tm_' . $i . '"><span class="pg-list-row-title">' . h($hours) . '</span><span class="pg-list-row-text">'
            . h(implode(' · ', array_filter(array(pg_calendar_event_notice_line($event['name']), $series, trim(strip_tags((string) $event['location']))), 'strlen'))) . '</span></label>'
            . (($spots !== '') ? '<span class="pg-text-2 pg-tabular flex-shrink-0">' . h($spots) . '</span>' : '') . '</li>';
    }

    return '<ul class="pg-card-inner pg-dc-rows">' . $html . '</ul>'
        . (($found['more'] && ($limit < PG_EVENT_TICKET_MOVE_MOST)) ? '<button type="button" class="pg-button pg-button-ghost pg-button-sm" data-tm-action="later" data-tm-limit="' . ($limit + PG_EVENT_TICKET_MOVE_PAGE) . '">' . h(lang('Later dates')) . '</button>' : '');
}

/**
 * What the window says once a line has moved.
 *
 * @param array $moved pg_event_ticket_move()
 * @return string HTML
 */
function pg_event_ticket_move_done_html(array $moved)
{
    $told = array(
        'told'   => lang('The buyer is told by e-mail.'),
        'texted' => lang('The order has no e-mail address: the buyer is told by text message.'),
        ''       => lang('The buyer was not told.'));

    return '<div class="pg-result" role="status"><span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span><div class="min-w-0"><span class="pg-result-title">' . h(lang('The reservation was moved')) . '</span>'
        . '<span class="pg-result-line text-break">' . h($moved['now']) . '</span></div></div>'
        . (($moved['told'] === 'failed')
            ? '<div class="alert theme-warning mt-4 mb-0">' . h(lang('The buyer could not be told. Call them, or write to them from the order.')) . '</div>'
            : '<p class="mt-4 mb-0">' . h($told[$moved['told']]) . '</p>');
}
