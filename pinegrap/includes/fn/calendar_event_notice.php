<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail to the people who reserved a calendar event when staff move it,
 * remove one of its dates or delete it, and ask for them to be told: what
 * was held is read before the change, compared with the event after it, and
 * each address gets one message about the dates it holds that changed. Whose
 * order has no address is told by text (calendar_event_text.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_text.php');

/** The most messages sent within the request when no scheduled job runs. */
const PG_CALENDAR_EVENT_NOTICE_INLINE = 10;

/** The most dates of a series one message lists. */
const PG_CALENDAR_EVENT_NOTICE_DATES = 10;

/**
 * The dates an event takes place on, by their numbers, those removed from
 * the calendar left out. Pure.
 *
 * @param array|false|null $event      get_calendar_event() of date 0
 * @param array            $exceptions the removed date numbers
 * @return array number => array(start, end) as timestamps
 */
function pg_calendar_event_notice_windows($event, array $exceptions)
{
    if (!is_array($event)) {
        return array();
    }

    $from = (string) ($event['start_date_and_time'] ?? '');
    $to = (string) ($event['end_date_and_time'] ?? '');
    $date = substr($from, 0, 10);

    if ((int) ($event['recurrence'] ?? 0) !== 1) {
        return array(0 => pg_calendar_occurrence_window($date, $from, $to));
    }

    $type = (string) ($event['recurrence_type'] ?? '');
    $month_type = (string) ($event['recurrence_month_type'] ?? '');
    $days = (array) ($event['recurrence_days'] ?? array());
    $removed = array_flip(array_map('intval', $exceptions));
    $total = max(0, (int) ($event['total_recurrence_number'] ?? 0));
    $daily = $date;
    $windows = array();

    for ($number = 0; $number <= $total; $number++) {
        // A daily repeat is walked day by day, so each date goes on from the
        // one before instead of from the first.
        if (($type === 'day') && ($number > 0)) {
            $daily = pg_calendar_occurrence_date($daily, $type, $month_type, $days, 1);
        }

        if (isset($removed[$number])) {
            continue;
        }

        $day = ($type === 'day') ? $daily : pg_calendar_occurrence_date($date, $type, $month_type, $days, $number);
        $windows[$number] = pg_calendar_occurrence_window($day, $from, $to);
    }

    return $windows;
}

/**
 * The dates a place reserved on one number is good for: that date, or every
 * date of a series that shares its places (they are held on date 0). Pure.
 *
 * @param array $side   pg_calendar_event_notice_side()
 * @param int   $number
 * @return array number => array(start, end)
 */
function pg_calendar_event_notice_held(array $side, $number)
{
    if ($side['shared'] && ((int) $number === 0)) {
        return $side['windows'];
    }

    return isset($side['windows'][(int) $number]) ? array((int) $number => $side['windows'][(int) $number]) : array();
}

/**
 * What a change did to one reserved number. Null when nothing its holder has
 * to know changed: only the start, the end, all day and the place count, and
 * a date already over tells nobody anything. Pure.
 *
 * @param array $before pg_calendar_event_notice_side() before the change
 * @param array $after  the same after it
 * @param int   $number the reserved date's number
 * @param int   $now
 * @return array|null kind 'gone' or 'moved', was and now (lists of
 *                    array(start, end)), and whole: every date still to come
 *                    is meant, not a few of a series
 */
function pg_calendar_event_notice_change(array $before, array $after, $number, $now)
{
    $coming = array_filter(pg_calendar_event_notice_held($before, $number), function ($window) use ($now) {
        return $window[1] >= $now;
    });

    if (!$coming) {
        return null;
    }

    $held = pg_calendar_event_notice_held($after, $number);

    if (!$held) {
        return array('kind' => 'gone', 'was' => array_values($coming), 'now' => array(), 'whole' => true);
    }

    $key = function ($window) {
        return $window[0] . '|' . $window[1];
    };
    $was_keys = array_flip(array_map($key, pg_calendar_event_notice_held($before, $number)));
    $now_keys = array_flip(array_map($key, $held));
    $missing = array();
    $added = array();

    foreach ($coming as $window) {
        if (!isset($now_keys[$key($window)])) {
            $missing[] = $window;
        }
    }

    foreach ($held as $window) {
        if (!isset($was_keys[$key($window)])) {
            $added[] = $window;
        }
    }

    if (($before['place'] !== $after['place']) || ($before['all_day'] !== $after['all_day'])) {
        $still = array_values(array_filter($held, function ($window) use ($now) {
            return $window[1] >= $now;
        }));

        return array('kind' => 'moved', 'was' => array_values($coming), 'now' => $still ? $still : array_values($held), 'whole' => true);
    }

    if (!$missing) {
        return null;
    }

    if (!$added) {
        return array('kind' => 'gone', 'was' => $missing, 'now' => array(), 'whole' => count($missing) === count($coming));
    }

    $ahead = array_values(array_filter($added, function ($window) use ($now) {
        return $window[1] >= $now;
    }));

    return array('kind' => 'moved', 'was' => $missing, 'now' => $ahead ? $ahead : $added, 'whole' => false);
}

/**
 * The people to tell, one entry an address, or a number where the order has
 * no address, however many orders and dates it holds, the letters' case
 * aside. The language is that of the newest order. Pure.
 *
 * @param array    $holders pg_calendar_event_notice_holders()
 * @param callable $change  function (int $number): array|null, the change of
 *                          one number (pg_calendar_event_notice_change())
 * @param bool     $several the lines are of several events: a date is known
 *                          by pg_calendar_event_notice_date_key(), not by its
 *                          number alone
 * @return array people (lists of email, number, language, orders, changes by
 *               number) and unreachable, the affected rows nobody can be told by
 */
function pg_calendar_event_notice_people(array $holders, $change, $several = false)
{
    $people = array();
    $unreachable = array();
    $changes = array();

    foreach ($holders as $holder) {
        $number = $several ? pg_calendar_event_notice_date_key($holder['event_id'], $holder['recurrence_number']) : (int) $holder['recurrence_number'];

        if (!array_key_exists($number, $changes)) {
            $changes[$number] = call_user_func($change, $number);
        }

        if ($changes[$number] === null) {
            continue;
        }

        $order_id = (int) $holder['order_id'];
        $key = pg_calendar_event_text_key($holder);

        if ($key === '') {
            $unreachable[] = $holder;
            continue;
        }

        if (!isset($people[$key])) {
            $people[$key] = array('email' => (string) $holder['email'], 'number' => (string) ($holder['number'] ?? ''), 'language' => '', 'orders' => array(), 'changes' => array());
        }

        if (!$people[$key]['orders'] || ($order_id >= max($people[$key]['orders']))) {
            $people[$key]['language'] = (string) $holder['language'];
        }

        if (!in_array($order_id, $people[$key]['orders'], true)) {
            $people[$key]['orders'][] = $order_id;
        }

        $people[$key]['changes'][$number] = $changes[$number];
    }

    foreach ($people as $key => $person) {
        ksort($people[$key]['changes']);
        sort($people[$key]['orders']);
    }

    return array('people' => array_values($people), 'unreachable' => $unreachable);
}

/**
 * A date of one of several events, as one key. Pure.
 *
 * @param int $event_id
 * @param int $number
 * @return string
 */
function pg_calendar_event_notice_date_key($event_id, $number)
{
    return (int) $event_id . ':' . (int) $number;
}

/**
 * Dates in words: each one up to the most a message lists, or the first and
 * the last of a longer whole series, the rest of a longer part as "…". Pure.
 *
 * @param array  $windows     lists of array(start, end)
 * @param array  $side        pg_calendar_event_notice_side(): all_day,
 *                            show_start, show_end
 * @param bool   $whole       every date still to come is meant
 * @param string $date_format
 * @param string $time_format
 * @param bool   $times       write the times even where the event hides them
 * @param int    $most        the most dates listed
 * @return string[]
 */
function pg_calendar_event_notice_dates(array $windows, array $side, $whole, $date_format, $time_format, $times = false, $most = PG_CALENDAR_EVENT_NOTICE_DATES)
{
    $event = function ($window) use ($side, $times) {
        return array(
            'start_date_and_time' => date('Y-m-d H:i:s', $window[0]),
            'end_date_and_time'   => date('Y-m-d H:i:s', $window[1]),
            'all_day'             => $side['all_day'] ? '1' : '0',
            'show_start_time'     => ($times || $side['show_start']) ? '1' : '0',
            'show_end_time'       => ($times || $side['show_end']) ? '1' : '0',
        );
    };

    if ($whole && (count($windows) > $most)) {
        return array(pg_event_ticket_series_when($event(reset($windows)), $event(end($windows)), $date_format, $time_format));
    }

    $lines = array();

    foreach (array_slice($windows, 0, $most) as $window) {
        $lines[] = pg_event_ticket_when($event($window), $date_format, $time_format);
    }

    if (count($windows) > $most) {
        $lines[] = '…';
    }

    return $lines;
}

/**
 * A name on one line. Pure.
 *
 * @param string $name
 * @return string
 */
function pg_calendar_event_notice_line($name)
{
    return trim((string) preg_replace('/[\r\n]+/', ' ', (string) $name));
}

/**
 * The name a change gave an event. Pure.
 *
 * @param array $before pg_calendar_event_notice_side() before the change
 * @param array $after  the same after it
 * @return string '' for the same name and for an event that is gone
 */
function pg_calendar_event_notice_new_name(array $before, array $after)
{
    $now = pg_calendar_event_notice_line($after['name']);

    return ($now !== pg_calendar_event_notice_line($before['name'])) ? $now : '';
}

/**
 * The message to one person, in the language held while it is called: the
 * old and the new dates and place of what moved, the dates that will not take
 * place, the tickets, and where to write. It promises no refund. Pure but
 * for lang().
 *
 * @param string $name        the event's name
 * @param array  $changes     pg_calendar_event_notice_change() by number
 * @param array  $before      pg_calendar_event_notice_side() before
 * @param array  $after       the same after
 * @param array  $tickets     the tickets page's address of each order
 * @param string $site        the site's address
 * @param string $date_format
 * @param string $time_format
 * @return array subject and body (HTML)
 */
function pg_calendar_event_notice_mail($name, array $changes, array $before, array $after, array $tickets, $site, $date_format, $time_format)
{
    $name = pg_calendar_event_notice_line($name);
    $new_name = pg_calendar_event_notice_new_name($before, $after);
    $with_place = function (array $lines, $place) {
        return h(implode("\n", $lines)) . (($place !== '') ? "\n" . h($place) : '');
    };
    $moved = '';
    $gone = array();

    foreach ($changes as $change) {
        if ($change['kind'] === 'gone') {
            $gone = array_merge($gone, pg_calendar_event_notice_dates($change['was'], $before, $change['whole'], $date_format, $time_format));
            continue;
        }

        $new_place = ($after['place'] === '') && ($before['place'] !== '') ? lang('Place: not given') : $after['place'];
        $was = $with_place(pg_calendar_event_notice_dates($change['was'], $before, $change['whole'], $date_format, $time_format), $before['place']);
        $now = $with_place(pg_calendar_event_notice_dates($change['now'], $after, $change['whole'], $date_format, $time_format), $new_place);

        // An event that hides its times and moved by an hour reads the same
        // on both lines without them.
        if ($was === $now) {
            $was = $with_place(pg_calendar_event_notice_dates($change['was'], $before, $change['whole'], $date_format, $time_format, true), $before['place']);
            $now = $with_place(pg_calendar_event_notice_dates($change['now'], $after, $change['whole'], $date_format, $time_format, true), $new_place);
        }

        // The save that moved it may have given it another name too, the only
        // one their tickets show from now on.
        if ($new_name !== '') {
            $was = h($name) . "\n" . $was;
            $now = h($new_name) . "\n" . $now;
        }

        $moved .= '<p>' . h(lang('Before')) . ':<br>' . nl2br($was) . '</p>'
            . '<p><strong>' . h(lang('Now')) . ':</strong><br>' . nl2br($now) . '</p>';
    }

    $label = array('<strong>' . h($name) . '</strong>');
    $body = '';

    if ($moved !== '') {
        $body .= '<p>' . lang(array('string' => 'The time or the place of {var:1}, which you reserved, has changed.', 'vars' => $label)) . '</p>' . $moved;
    }

    if ($gone) {
        $gone = array_values(array_unique($gone));
        $body .= '<p>' . lang(array(
                'string' => (count($gone) === 1)
                    ? 'This date of {var:1}, which you reserved, will not take place:'
                    : 'These dates of {var:1}, which you reserved, will not take place:',
                'vars' => $label)) . '</p>'
            . '<p>' . nl2br($with_place($gone, $before['place'])) . '</p>';
    }

    return array(
        'subject' => ($moved !== '')
            ? lang(array('string' => 'New time or place: {var:1}', 'vars' => array($name)))
            : lang(array('string' => 'Will not take place: {var:1}', 'vars' => array($name))),
        'body' => $body . pg_calendar_event_notice_mail_end($tickets, $site),
    );
}

/**
 * How a message about a reservation ends: the tickets and where to write.
 * Pure but for lang().
 *
 * @param array  $tickets the tickets page's address of each order
 * @param string $site    the site's address
 * @return string HTML
 */
function pg_calendar_event_notice_mail_end(array $tickets, $site)
{
    $end = '';

    foreach ($tickets as $url) {
        $end .= '<p><a href="' . h($url) . '">' . h(lang('See your tickets')) . '</a></p>';
    }

    return $end . '<p>' . h(lang('For any question about your reservation, write to us:'))
        . ' <a href="' . h($site) . '">' . h($site) . '</a></p>';
}

/**
 * The message to one person whose dates of several events on one day will not
 * take place, in the language held while it is called: each event with its
 * date and place. Pure but for lang().
 *
 * @param array  $parts       pg_calendar_event_notice_deliver_parts(), only
 *                            changes of kind 'gone'
 * @param array  $tickets     the tickets page's address of each order
 * @param string $site        the site's address
 * @param string $date_format
 * @param string $time_format
 * @return array subject and body (HTML)
 */
function pg_calendar_event_notice_mail_day(array $parts, array $tickets, $site, $date_format, $time_format)
{
    $list = '';

    foreach ($parts as $part) {
        $dates = array();

        foreach ($part['changes'] as $change) {
            $dates = array_merge($dates, pg_calendar_event_notice_dates($change['was'], $part['before'], $change['whole'], $date_format, $time_format));
        }

        $list .= '<p><strong>' . h(pg_calendar_event_notice_line($part['before']['name'])) . '</strong><br>'
            . nl2br(h(implode("\n", array_unique($dates)))) . (($part['before']['place'] !== '') ? '<br>' . h($part['before']['place']) : '') . '</p>';
    }

    return array(
        'subject' => lang(array('string' => 'Your reservations on {var:1} will not take place', 'vars' => array(pg_calendar_event_notice_day_of($parts, $date_format)))),
        'body'    => '<p>' . h(lang('These events, which you reserved, will not take place:')) . '</p>' . $list . pg_calendar_event_notice_mail_end($tickets, $site),
    );
}

/**
 * The day the first of several dates begins on. Pure.
 *
 * @param array  $parts       pg_calendar_event_notice_deliver_parts()
 * @param string $date_format
 * @return string
 */
function pg_calendar_event_notice_day_of(array $parts, $date_format)
{
    $part = reset($parts);
    $change = reset($part['changes']);

    return date($date_format, $change['was'][0][0]);
}

/**
 * An event as its holders know it, as stored now.
 *
 * @param int      $event_id
 * @param int|null $back     a removed date counted as if it were still on
 * @return array name, place, all_day, show_start, show_end, shared and
 *               windows (pg_calendar_event_notice_windows()), empty when the
 *               event is gone
 */
function pg_calendar_event_notice_side($event_id, $back = null)
{
    $event = get_calendar_event((int) $event_id, 0);

    if (is_array($event)) {
        // get_calendar_event() leaves these two out.
        $event += (array) db_item("SELECT show_start_time, show_end_time FROM calendar_events WHERE id = '" . (int) $event_id . "'");
    }

    $exceptions = array_column((array) db_items(
        "SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . (int) $event_id . "'"), 'recurrence_number');

    if ($back !== null) {
        $exceptions = array_diff($exceptions, array($back));
    }

    return array(
        'name'       => is_array($event) ? (string) $event['name'] : '',
        'place'      => is_array($event) ? (string) $event['location'] : '',
        'all_day'    => is_array($event) && ((int) $event['all_day'] === 1),
        'show_start' => is_array($event) && !empty($event['show_start_time']),
        'show_end'   => is_array($event) && !empty($event['show_end_time']),
        'shared'     => is_array($event) && ((int) $event['recurrence'] === 1) && ((int) $event['separate_reservations'] !== 1),
        'windows'    => pg_calendar_event_notice_windows($event, $exceptions),
    );
}

/**
 * The orders that hold a place of an event: those
 * pg_calendar_event_places_reserved() counts, on any date, each at the address
 * its e-mails go to (pg_order_mail_address()). An order without one is told at
 * its account's, never a counter sale's: its user_id is the cashier.
 *
 * @param int   $event_id
 * @param array $dates    in place of the event, dates of several: event id =>
 *                        the numbers places are held on
 * @return array rows of order_id, event_id, recurrence_number, email, language
 *               and what pg_calendar_event_text_contacts() adds
 */
function pg_calendar_event_notice_holders($event_id, array $dates = array())
{
    $where = "order_items.calendar_event_id = '" . (int) $event_id . "'";

    if ($dates) {
        $each = array();

        foreach ($dates as $id => $numbers) {
            $each[] = "((order_items.calendar_event_id = '" . (int) $id . "') AND (order_items.recurrence_number IN (" . implode(',', array_map('intval', $numbers)) . ")))";
        }

        $where = "(order_items.calendar_event_id IN (" . implode(',', array_map('intval', array_keys($dates))) . ")) AND (" . implode(' OR ', $each) . ")";
    }

    $counter = pg_schema_has('orders', 'type');
    $rows = (array) db_items(
        "SELECT
            orders.id AS order_id,
            order_items.calendar_event_id AS event_id,
            order_items.recurrence_number,
            orders.legal_acceptance,
            " . ($counter ? "IF(orders.type <=> 'local', contacts.email_address, user.user_email)" : "user.user_email") . " AS owner_email
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN user ON (orders.user_id > 0) AND (user.user_id = orders.user_id)
        " . ($counter ? "LEFT JOIN contacts ON (orders.contact_id > 0) AND (contacts.id = orders.contact_id)" . pg_contact_since_sql('orders', null) : "") . "
        WHERE (" . $where . ")
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . "
            AND (order_items.quantity > " . pg_calendar_event_returned_sql() . ")
        ORDER BY orders.id, order_items.id");
    $served = pg_tr_served_languages();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
    $addresses = pg_order_mail_addresses(array_column($rows, 'order_id'));
    $holders = array();

    foreach ($rows as $row) {
        $email = pg_stock_notify_email($addresses[(int) $row['order_id']] ?? '');

        $holders[] = array(
            'order_id'          => (int) $row['order_id'],
            'event_id'          => (int) $row['event_id'],
            'recurrence_number' => (int) $row['recurrence_number'],
            'email'             => ($email !== '') ? $email : pg_stock_notify_email((string) $row['owner_email']),
            'language'          => pg_order_legal_acceptance_read((string) $row['legal_acceptance'], '', 0, $served)['language'],
        );
    }

    return pg_calendar_event_text_contacts($holders);
}

/**
 * What the people who reserved know of an event, read before it is changed
 * and handed to pg_calendar_event_notice_send() after.
 *
 * @param int  $event_id
 * @param bool $asked whether staff asked for them to be told
 * @return array|null null when they are not to be told
 */
function pg_calendar_event_notice_before($event_id, $asked)
{
    if (!$asked || (defined('ECOMMERCE') && (ECOMMERCE != true))) {
        return null;
    }

    $holders = pg_calendar_event_notice_holders($event_id);

    return $holders ? array('event_id' => (int) $event_id, 'side' => pg_calendar_event_notice_side($event_id), 'holders' => $holders) : null;
}

/**
 * Tells the people whose reserved dates changed since $before was read, one
 * message a person, and logs how many were told. With a scheduled job
 * every message waits for it; without one a few go out in the request and
 * the rest wait in Communication › Sends. A failure is logged and never
 * reaches the change, which is already saved.
 *
 * @param array|null $before   pg_calendar_event_notice_before()
 * @param string     $log_user
 * @return array people (who had to be told), told (by e-mail), texted,
 *               waiting (e-mails kept for a job that does not run), failed
 *               and left (pg_calendar_event_text_left(), those staff have to call)
 */
function pg_calendar_event_notice_send($before, $log_user)
{
    $result = array('people' => 0, 'told' => 0, 'texted' => 0, 'waiting' => 0, 'failed' => 0, 'left' => array());

    if (!is_array($before)) {
        return $result;
    }

    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        $side = $before['side'];
        $after = pg_calendar_event_notice_side($before['event_id']);
        $now = time();
        $found = pg_calendar_event_notice_people($before['holders'], function ($number) use ($side, $after, $now) {
            return pg_calendar_event_notice_change($side, $after, $number, $now);
        });
        $result['failed'] = count(pg_calendar_event_text_left($found['unreachable']));
        $result['people'] = count($found['people']) + $result['failed'];
        $left = array_map('intval', array_column($found['unreachable'], 'order_id'));
        $job = pg_mail_job_alive();
        $mails = 0;

        foreach ($found['people'] as $person) {
            $mails += ($person['email'] !== '') ? 1 : 0;
            $went = pg_calendar_event_notice_deliver_parts($person, array(array('changes' => $person['changes'], 'before' => $side, 'after' => $after)), $job, $mails);
            $result[$went]++;

            if ($went === 'failed') {
                $left = array_merge($left, $person['orders']);
            }
        }

        $result['left'] = pg_calendar_event_text_left_of($before['holders'], $left);
    } catch (Throwable $error) {
        error_log('Pinegrap event notice: ' . $error->getMessage());
        $result['failed'] = max($result['failed'], $result['people'] - $result['told'] - $result['texted'] - $result['waiting'], 1);
        $result['people'] = max($result['people'], $result['failed']);
    } finally {
        pg_error_throws($throws);
    }

    if ($result['people'] > 0) {
        pg_calendar_event_notice_log($before['side']['name'], $result, $log_user);
    }

    return $result;
}

/**
 * The Site Log line of a notice: how many were told, nobody by name.
 *
 * @param string $name     the event's name
 * @param array  $result   told, texted, waiting and failed
 * @param string $log_user
 */
function pg_calendar_event_notice_log($name, array $result, $log_user)
{
    $mailed = $result['told'] + $result['waiting'];

    log_activity(lang(($result['texted'] > 0)
        ? array(
            'string' => 'Event ({var:1}): people who reserved told by e-mail: {var:2}, by text message: {var:3}, not told: {var:4}.',
            'vars'   => array($name, $mailed, $result['texted'], $result['failed']))
        : array(
            'string' => 'Event ({var:1}): people who reserved told by e-mail: {var:2}, not told: {var:3}.',
            'vars'   => array($name, $mailed, $result['failed']))), $log_user);
}

/**
 * Writes and sends one person's one message, in the language of their order.
 * A failure is logged and answered, never thrown.
 *
 * @param array $person one of pg_calendar_event_notice_people()
 * @param array $parts  an entry an event: changes (by number), before and
 *                      after (the event's side before and after the change);
 *                      several only for dates that are gone
 * @param bool  $job    whether a scheduled job sends queued mail
 * @param int   $mails  which e-mail of the action this is; without a job those
 *                      past the first few wait for Communication › Sends
 * @return string told, texted, waiting or failed
 */
function pg_calendar_event_notice_deliver_parts(array $person, array $parts, $job, $mails)
{
    try {
        if ($person['email'] !== '') {
            return pg_calendar_event_notice_post($person['email'], $person['language'], function () use ($person, $parts) {
                return pg_calendar_event_notice_mail_of($parts, pg_calendar_event_notice_tickets($person['orders']));
            }, $job, !$job && ($mails > PG_CALENDAR_EVENT_NOTICE_INLINE));
        }

        $until = 0;

        foreach ($parts as $part) {
            foreach ($part['changes'] as $change) {
                foreach (array_merge($change['was'], $change['now']) as $window) {
                    $until = max($until, $window[1]);
                }
            }
        }

        return pg_calendar_event_text_post($person['number'], $person['language'], function () use ($parts) {
            return pg_calendar_event_notice_text_of($parts);
        }, $until);
    } catch (Throwable $error) {
        error_log('Pinegrap event notice: ' . $error->getMessage());

        return 'failed';
    }
}

/**
 * The names and places of a message's events in the language held now.
 *
 * @param array $parts pg_calendar_event_notice_deliver_parts()
 * @return array the same
 */
function pg_calendar_event_notice_parts_read(array $parts)
{
    foreach ($parts as $i => $part) {
        foreach (array('before', 'after') as $side) {
            foreach (array('name', 'place') as $field) {
                $parts[$i][$side][$field] = pg_calendar_event_notice_text($part[$side][$field]);
            }
        }
    }

    return array_values($parts);
}

/**
 * The e-mail about one or several events, in the language held now.
 *
 * @param array    $parts   pg_calendar_event_notice_deliver_parts()
 * @param string[] $tickets the tickets page's address of each order
 * @return array subject and body (HTML)
 */
function pg_calendar_event_notice_mail_of(array $parts, array $tickets)
{
    $parts = pg_calendar_event_notice_parts_read($parts);
    $site = URL_SCHEME . HOSTNAME_SETTING . PATH;
    $date_format = pg_sw_default_date_format('date');
    $time_format = pg_calendar_event_notice_time_format();

    if (count($parts) > 1) {
        return pg_calendar_event_notice_mail_day($parts, $tickets, $site, $date_format, $time_format);
    }

    return pg_calendar_event_notice_mail($parts[0]['before']['name'], $parts[0]['changes'], $parts[0]['before'], $parts[0]['after'], $tickets, $site, $date_format, $time_format);
}

/**
 * The text message about one or several events, in the language held now.
 *
 * @param array $parts pg_calendar_event_notice_deliver_parts()
 * @return string
 */
function pg_calendar_event_notice_text_of(array $parts)
{
    $parts = pg_calendar_event_notice_parts_read($parts);
    $date_format = pg_sw_default_date_format('date');
    $time_format = pg_calendar_event_notice_time_format();

    if (count($parts) > 1) {
        return pg_calendar_event_text_day(ORGANIZATION_NAME, $parts, $date_format, $time_format);
    }

    return pg_calendar_event_text_changed(ORGANIZATION_NAME, $parts[0]['before']['name'], $parts[0]['changes'], $parts[0]['before'], $parts[0]['after'], $date_format, $time_format);
}

/**
 * An event's stored text as plain text in the language held now. It reads
 * the same translation as pg_tr_data_text(), which for a text without one
 * also loads the software's whole wording of the language, some 15 to 30 MB,
 * for a page's count of missing texts: a message has no such count.
 *
 * @param string $value
 * @return string
 */
function pg_calendar_event_notice_text($value)
{
    $value = (string) $value;

    if (pg_tr_active() && ($value !== '')) {
        pg_tr_load();
        $normalized = pg_tr_normalize($value, 'text');
        $found = (($normalized !== '') && pg_tr_translatable($normalized)) ? pg_tr_lookup(pg_tr_hash($normalized, 'text'), pg_tr_language()) : null;
        $value = ($found !== null) ? (string) $found['text'] : $value;
    }

    return trim(html_entity_decode(pg_text_without_tags($value), ENT_QUOTES, 'UTF-8'));
}

/**
 * The site's time format, for date().
 *
 * @return string
 */
function pg_calendar_event_notice_time_format()
{
    return (defined('TIME_FORMAT') && (TIME_FORMAT === 'twelve_hours')) ? 'g:i A' : 'H:i';
}

/**
 * The tickets pages of orders, while event tickets are on.
 *
 * @param int[] $order_ids
 * @return string[]
 */
function pg_calendar_event_notice_tickets(array $order_ids)
{
    $tickets = array();

    foreach (pg_event_tickets_on() ? $order_ids : array() as $order_id) {
        $url = pg_event_tickets_url($order_id);

        if ($url !== '') {
            $tickets[] = $url;
        }
    }

    return $tickets;
}

/**
 * Builds a message in the language of a person's order and sends it.
 *
 * @param string   $email
 * @param string   $language '' for the site's own
 * @param callable $build    returns subject and body (HTML)
 * @param bool     $job      whether a scheduled job sends queued mail
 * @param bool     $wait     keep it for Communication › Sends instead of sending
 * @return string told, waiting or failed
 */
function pg_calendar_event_notice_post($email, $language, $build, $job, $wait)
{
    $mail = pg_tr_hold_language(($language !== '') ? $language : pg_tr_source_language(), $build);

    $message = array(
        'to'                 => $email,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
    );

    if ($wait) {
        return (pg_mail_enqueue($message) > 0) ? 'waiting' : 'failed';
    }

    return email($message + array('queue' => true)) ? 'told' : 'failed';
}

/**
 * What staff read after a change of an event others have reserved. Plain
 * text; each list holds sentences.
 *
 * @param int        $places reserved places on the dates still to come
 * @param bool       $moved  whether a time or the place changed
 * @param bool       $asked  whether the people were to be told
 * @param array|null $sent   pg_calendar_event_notice_send()
 * @return array notices, warnings and, where somebody was not told, left:
 *               those the last warning is about (pg_calendar_event_text_left())
 */
function pg_calendar_event_notice_words($places, $moved, $asked, $sent)
{
    $words = array('notices' => array(), 'warnings' => array());

    if (!$asked) {
        if ($moved && ((int) $places > 0)) {
            $words['warnings'][] = pg_calendar_event_reserved_text($places);
        }

        return $words;
    }

    if (!is_array($sent) || ($sent['people'] <= 0)) {
        return $words;
    }

    $texted = (int) ($sent['texted'] ?? 0);

    if (($sent['told'] > 0) && ($texted > 0)) {
        $words['notices'][] = lang(array('string' => 'People who reserved told by e-mail: {var:1}, by text message: {var:2}. Refund their orders where needed.', 'vars' => array((int) $sent['told'], $texted)));
    } elseif ($texted > 0) {
        $words['notices'][] = lang(array('string' => 'People who reserved told by text message: {var:1}. Refund their orders where needed.', 'vars' => array($texted)));
    } elseif ($sent['told'] > 0) {
        $words['notices'][] = lang(array('string' => 'People who reserved told by e-mail: {var:1}. Refund their orders where needed.', 'vars' => array((int) $sent['told'])));
    }

    if ($sent['waiting'] > 0) {
        $words['warnings'][] = lang(array('string' => 'E-mails to people who reserved that wait to be sent: {var:1}. No scheduled job sends them on this site: run the queue on Communication › Sends.', 'vars' => array((int) $sent['waiting'])));
    }

    if ($sent['failed'] > 0) {
        $words['warnings'][] = lang(array('string' => 'People who reserved that could not be told: {var:1}. Call them, or write to them from their orders.', 'vars' => array((int) $sent['failed'])));

        if (!empty($sent['left'])) {
            $words['left'] = $sent['left'];
        }
    }

    return $words;
}

/**
 * Puts pg_calendar_event_notice_words() on a screen's messages. Those who
 * could not be told are listed under the last one with their phone numbers,
 * for a user who may open orders; anybody else reads how many they are.
 *
 * @param liveform   $liveform
 * @param array      $words
 * @param array|null $user     validate_user()
 */
function pg_calendar_event_notice_show($liveform, array $words, $user = null)
{
    foreach ($words['notices'] as $text) {
        $liveform->add_notice(h($text));
    }

    $list = pg_calendar_event_text_sees_phones($user) ? pg_calendar_event_text_left_html($words['left'] ?? array()) : '';
    $last = count($words['warnings']) - 1;

    foreach (array_values($words['warnings']) as $i => $text) {
        $liveform->add_warning(h($text) . (($i === $last) ? $list : ''));
    }
}

/**
 * The question Remove asks before it takes a reserved date off, with the
 * "Notify the people who reserved" switch, off at the start; the sentence
 * under it follows the switch.
 *
 * @param string $name    the event's name
 * @param string $when    the date in words
 * @param int    $places  reserved places on it
 * @param array  $request pg_calendar_event_exception_request()
 * @return string HTML
 */
function pg_calendar_event_notice_remove_question($name, $when, $places, array $request)
{
    return pg_calendar_event_notice_question($name, $when, 'create', $request,
        pg_calendar_event_reserved_text($places), pg_calendar_event_reserved_text($places, true, pg_calendar_event_texts_on()),
        lang('Remove'), 'pg-button-danger');
}

/**
 * The question asked before a date others have reserved is taken off or put
 * back, posted to the same address.
 *
 * @param string $name    the event's name
 * @param string $when    the date in words
 * @param string $action  create (take off) or delete (put back)
 * @param array  $request pg_calendar_event_exception_request()
 * @param string $off     the sentence while the switch is off
 * @param string $on      and while it is on
 * @param string $button  the submit button's label
 * @param string $class   and its class
 * @return string HTML
 */
function pg_calendar_event_notice_question($name, $when, $action, array $request, $off, $on, $button, $class)
{
    $url = 'update_calendar_event_exception.php?action=' . $action . '&calendar_event_id=' . (int) $request['calendar_event_id']
        . '&recurrence_number=' . (int) $request['recurrence_number'];

    return '<form class="pg-card p-4" action="' . h($url) . '" method="post">
        ' . get_token_field() . '
        <p class="mb-1"><strong>' . h($name) . '</strong></p>
        ' . (($when !== '') ? '<p class="mb-3">' . h($when) . '</p>' : '') . '
        <p class="mb-3" id="notify_reserved_text" aria-live="polite" data-off="' . h($off) . '" data-on="' . h($on) . '">' . h($off) . '</p>
        <label class="d-flex align-items-center gap-2 mb-4" for="notify_reserved">
            <input class="pg-switch" type="checkbox" id="notify_reserved" name="notify_reserved" value="1" autocomplete="off" aria-describedby="notify_reserved_text" onchange="var t = document.getElementById(\'notify_reserved_text\'); t.textContent = t.getAttribute(this.checked ? \'data-on\' : \'data-off\');">
            <span>' . h(lang('Notify the people who reserved')) . '</span>
        </label>
        <div class="d-flex justify-content-end gap-2">
            <a class="pg-button pg-button-quiet" href="calendars.php">' . h(lang('Cancel')) . '</a>
            <button type="submit" class="pg-button ' . h($class) . '">' . h($button) . '</button>
        </div>
    </form>';
}
