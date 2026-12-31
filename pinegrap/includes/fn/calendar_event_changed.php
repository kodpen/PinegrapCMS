<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A calendar event that changes after places on it were reserved: whether a
 * reserved date still takes place, the messages that wait for it (the
 * campaign profiles of the "calendar event reserved" action, and the flows
 * a reservation starts), which move with the event and are not sent when
 * their date no longer takes place or its place was given back,
 * the places left on each date when the event is made larger or smaller, and
 * what staff read of those who reserved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_schedule.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/reservation_spots.php');

/**
 * Whether a reserved date of an event no longer takes place: the event is
 * deleted, the date was removed from the calendar, or the series was cut
 * short before it or no longer repeats. Whole series, reserved on date 0,
 * are gone when no date is left. An event that is only unpublished is not
 * gone: the general job unpublishes every old event. Pure.
 *
 * @param array|false|null $event      get_calendar_event() of the date
 * @param int              $number     the reserved date's number
 * @param array            $exceptions the event's removed date numbers
 * @return bool
 */
function pg_calendar_event_date_gone($event, $number, array $exceptions)
{
    if (!is_array($event)) {
        return true;
    }

    $number = max(0, (int) $number);

    if ((int) ($event['recurrence'] ?? 0) !== 1) {
        return $number > 0;
    }

    $dates = pg_event_ticket_series_numbers($event['total_recurrence_number'] ?? 0, $exceptions);

    if (($number === 0) && ((int) ($event['separate_reservations'] ?? 0) !== 1)) {
        return !$dates;
    }

    return !in_array($number, $dates, true);
}

/**
 * pg_calendar_event_date_gone() with the event and its removed dates read.
 *
 * @param int $event_id
 * @param int $number
 * @return bool
 */
function pg_calendar_event_date_gone_now($event_id, $number)
{
    $exceptions = array_map('intval', array_column(
        (array) db_items("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . (int) $event_id . "'"),
        'recurrence_number'));

    return pg_calendar_event_date_gone(get_calendar_event((int) $event_id, (int) $number), $number, $exceptions);
}

/**
 * The event a placed order's line prints, as get_calendar_event() gives it.
 * Once its date is no longer on the calendar the line says so: after the
 * time of a date taken out of a series, in place of the name of a deleted
 * event, of which the order keeps only the id. Pure but for lang().
 *
 * @param array|false $event get_calendar_event(), false for a deleted event
 * @param bool        $gone  pg_calendar_event_date_gone_now()
 * @return array name (plain text) and date_and_time_range (HTML) at least
 */
function pg_calendar_event_order_line_event($event, $gone)
{
    $text = lang('This event date is no longer on the calendar.');

    if (!is_array($event)) {
        return array('name' => $text, 'date_and_time_range' => '');
    }

    if ($gone) {
        $event['date_and_time_range'] .= ' - ' . h($text);
    }

    return $event;
}

/**
 * pg_calendar_event_order_line_event() of an order line's event and date.
 *
 * @param int $event_id
 * @param int $number
 * @return array
 */
function pg_calendar_event_order_line($event_id, $number)
{
    return pg_calendar_event_order_line_event(
        pg_calendar_event_reserved((int) $event_id, (int) $number),
        pg_calendar_event_date_gone_now($event_id, $number)
    );
}

/**
 * When a message set from an event's start or end goes, as
 * create_auto_email_campaigns() works it out: the length before or after
 * that moment, then on to the profile's time of day in the same direction. Pure.
 *
 * @param array $profile schedule_period, schedule_length, schedule_unit,
 *                       schedule_time ('00:00:00' for none)
 * @param int   $base    the event's start or end
 * @return int
 */
function pg_calendar_event_message_start(array $profile, $base)
{
    $before = ((string) ($profile['schedule_period'] ?? 'before') !== 'after');
    $length = (int) ($profile['schedule_length'] ?? 0);
    $unit = ((string) ($profile['schedule_unit'] ?? 'days') === 'hours') ? 'hours' : 'days';
    $time = (string) ($profile['schedule_time'] ?? '00:00:00');
    $start = ($length > 0) ? (int) strtotime(($before ? '-' : '+') . $length . ' ' . $unit, (int) $base) : (int) $base;

    if (($time === '00:00:00') || ($time === date('H:i:s', $start))) {
        return $start;
    }

    if ($before && ($time > date('H:i:s', $start))) {
        $start = (int) strtotime('-1 day', $start);
    } elseif (!$before && ($time < date('H:i:s', $start))) {
        $start = (int) strtotime('+1 day', $start);
    }

    return (int) strtotime(date('Y-m-d', $start) . ' ' . $time);
}

/**
 * A waiting message's time once its event has moved. One that stands where
 * its profile put it is worked out again from the new moment; one a person
 * gave another time, or whose profile changed since, moves by as many days
 * as the event did. Pure.
 *
 * @param int   $stored    the message's time
 * @param int   $was       the event's start before, or its end, as the profile counts
 * @param int   $now_start the same moment now
 * @param array $profile
 * @return int
 */
function pg_calendar_event_message_moved_start($stored, $was, $now_start, array $profile)
{
    if (((int) $stored <= 0) || ((int) $was <= 0) || ((int) $now_start <= 0) || ((int) $was === (int) $now_start)) {
        return (int) $stored;
    }

    if (pg_calendar_event_message_start($profile, $was) === (int) $stored) {
        return pg_calendar_event_message_start($profile, $now_start);
    }

    $days = (int) (new DateTime(date('Y-m-d', (int) $was)))->diff(new DateTime(date('Y-m-d', (int) $now_start)))->format('%r%a');

    return (int) strtotime(sprintf('%+d days', $days), (int) $stored);
}

/**
 * What finds the message a person already waits for about a reserved date,
 * made of the same profile: a second place taken on that date, by another
 * line or another order, brings no second "your event is tomorrow". Only a
 * message timed from the event is one for the date; one timed from the
 * reservation goes for each. The contact is part of it, as the message is
 * closed by the contact's own orders. Pure.
 *
 * @param array  $profile    id, schedule_base
 * @param int    $event_id
 * @param int    $number     the recurrence number
 * @param int    $contact_id 0 for none
 * @param string $email_address
 * @return string '' when the message is not timed from the event
 */
function pg_calendar_event_message_waits_sql(array $profile, $event_id, $number, $contact_id, $email_address)
{
    if (!in_array($profile['schedule_base'] ?? '', array('calendar_event_start_time', 'calendar_event_end_time'), true)) {
        return '';
    }

    return "SELECT email_campaigns.id
        FROM email_campaigns
        INNER JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
        WHERE
            (email_campaigns.action = 'calendar_event_reserved')
            AND (email_campaigns.email_campaign_profile_id = '" . (int) $profile['id'] . "')
            AND (email_campaigns.action_item_id = '" . (int) $event_id . "')
            AND (email_campaigns.calendar_event_recurrence_number = '" . (int) $number . "')
            AND (email_campaigns.status IN ('ready', 'paused'))
            AND (email_recipients.contact_id = '" . (int) $contact_id . "')
            AND (" . pg_email_address_sql('email_recipients.email_address', $email_address) . ")
        LIMIT 1";
}

/**
 * Whether the person already waits for this message about the date.
 *
 * @return bool
 */
function pg_calendar_event_message_waits(array $profile, $event_id, $number, $contact_id, $email_address)
{
    $sql = pg_calendar_event_message_waits_sql($profile, $event_id, $number, $contact_id, $email_address);

    return ($sql !== '') && ((int) db_value($sql) > 0);
}

/**
 * The messages that wait for an event and are timed from its start or its
 * end, each with that moment of its date as it is now. Read before the event is saved and
 * handed to pg_calendar_event_messages_follow() after.
 *
 * @param int $event_id
 * @return array email_campaigns rows with their profile's schedule and event_moment
 */
function pg_calendar_event_messages_waiting($event_id)
{
    $rows = (array) db_items(
        "SELECT
            email_campaigns.id,
            email_campaigns.start_time,
            email_campaigns.calendar_event_recurrence_number,
            email_campaign_profiles.schedule_period,
            email_campaign_profiles.schedule_length,
            email_campaign_profiles.schedule_unit,
            email_campaign_profiles.schedule_time,
            email_campaign_profiles.schedule_base
        FROM email_campaigns
        INNER JOIN email_campaign_profiles ON email_campaign_profiles.id = email_campaigns.email_campaign_profile_id
        WHERE
            (email_campaigns.action = 'calendar_event_reserved')
            AND (email_campaigns.action_item_id = '" . (int) $event_id . "')
            AND (email_campaigns.status IN ('ready', 'paused'))
            AND (email_campaign_profiles.schedule_base IN ('calendar_event_start_time', 'calendar_event_end_time'))");

    foreach ($rows as $i => $row) {
        $rows[$i]['event_moment'] = pg_calendar_event_date_moment($event_id, $row['calendar_event_recurrence_number'], $row['schedule_base']);
    }

    return $rows;
}

/**
 * The start or the end of one date of an event as stored now, read once for each of
 * the messages of a date. A whole series starts with its first date that
 * takes place.
 *
 * @param int    $event_id
 * @param int    $number
 * @param string $base     schedule_base: the event's start or its end
 * @param bool   $forget   whether to read the event again (it was saved)
 * @return int 0 when the event is gone
 */
function pg_calendar_event_date_moment($event_id, $number, $base, $forget = false)
{
    static $events = array();

    if ($forget) {
        $events = array();
    }

    $key = (int) $event_id . ':' . (int) $number;

    if (!isset($events[$key])) {
        $events[$key] = pg_calendar_event_reserved((int) $event_id, (int) $number, $forget);
    }

    return pg_calendar_event_base_time($events[$key], $base);
}

/**
 * Moves the waiting messages of a saved event with it.
 *
 * @param int   $event_id
 * @param array $waiting  pg_calendar_event_messages_waiting(), read before the save
 * @return int how many moved
 */
function pg_calendar_event_messages_follow($event_id, array $waiting)
{
    $moved = 0;
    $forget = true;

    foreach ($waiting as $row) {
        $moment = pg_calendar_event_date_moment($event_id, $row['calendar_event_recurrence_number'], $row['schedule_base'], $forget);
        $forget = false;
        $stored = pg_messages_campaign_start_time($row['start_time']);
        $moved_start = pg_calendar_event_message_moved_start($stored, $row['event_moment'], $moment, $row);

        if ($moved_start === $stored) {
            continue;
        }

        // One sent or changed since it was read keeps its time.
        $result = db_q(
            "UPDATE email_campaigns SET start_time = ?
            WHERE (id = ?) AND (start_time = ?) AND (status IN ('ready', 'paused'))",
            array(date('Y-m-d H:i:s', $moved_start), (string) (int) $row['id'], (string) $row['start_time']));

        if ($result && (mysqli_affected_rows(db::$con) === 1)) {
            $moved++;
        }
    }

    pg_calendar_event_flow_runs_follow($event_id);

    return $moved;
}

/**
 * When a flow's Wait box that counts from the reserved start or end waits
 * until once its event has moved: its time before or after the new moment, on
 * to its time of day. A moment that has passed is now, as a waiting campaign
 * goes at once: for a time before, while the event is still to come (a wait
 * whose start or end has passed too is left alone), for a time after, always.
 * Null for a box that waits on anything else. Pure but for the site's zone.
 *
 * @param array $config the box's settings
 * @param int[] $moments the moments that moved: start_at, end_at => unix time now
 * @param int   $now
 * @return int|null unix time
 */
function pg_calendar_event_flow_wait_moved($config, array $moments, $now)
{
    $config = ws_flow_delay_normalize($config);

    if (($config['mode'] !== 'until') || !preg_match('/^\{\{\s*trigger\.(start_at|end_at)\s*\}\}$/', $config['at'], $match) || !isset($moments[$match[1]])) {
        return null;
    }

    $moment = (int) $moments[$match[1]];

    $until = ws_flow_delay_side_moment($config, $moment);

    if ($until > (int) $now) {
        return $until;
    }

    $after = ($config['side'] === 'after') && (ws_flow_delay_minutes($config) > 0);

    return ($after || ($moment > (int) $now)) ? (int) $now : null;
}

/**
 * Moves the open flow runs a reservation started with the event: the start
 * and the end they carry, which their later boxes write, and a Wait box that
 * counts from one of them.
 *
 * @param int $event_id
 * @return int how many runs took a new start or end
 */
function pg_calendar_event_flow_runs_follow($event_id)
{
    if (!pg_schema_has('ws_flow_run_steps')) {
        return 0;
    }

    $moved = 0;
    $forget = true;
    $now = time();

    $runs = (array) db_items(
        "SELECT * FROM ws_flow_runs
        WHERE (status IN ('running', 'waiting')) AND (context LIKE '%\"event\":\"calendar_event.reserved\"%')");

    foreach ($runs as $run) {
        $context = json_decode((string) $run['context'], true);
        $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : array();

        if ((int) ($payload['id'] ?? 0) !== (int) $event_id) {
            continue;
        }

        $moments = array();

        foreach (array('start_at' => 'calendar_event_start_time', 'end_at' => 'calendar_event_end_time') as $key => $base) {
            $moment = pg_calendar_event_date_moment($event_id, $payload['recurrence_number'] ?? 0, $base, $forget);
            $forget = false;

            // A run begun before the event carried its end has none to move.
            if (($moment > 0) && (($key === 'start_at') || isset($payload[$key])) && ((string) ($payload[$key] ?? '') !== gmdate('Y-m-d\TH:i:s\Z', $moment))) {
                $moments[$key] = $moment;
            }
        }

        if (!$moments) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        foreach ($moments as $key => $moment) {
            $context['event_payload'][$key] = gmdate('Y-m-d\TH:i:s\Z', $moment);
        }

        db_q(
            "UPDATE ws_flow_runs SET context = ? WHERE (id = ?) AND (status IN ('running', 'waiting'))",
            array((string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) (int) $run['id']));

        $moved++;
        $graph = ws_flow_run_graph($run);

        foreach (ws_flow_run_steps($run['id']) as $step) {
            if (((string) $step['status'] !== 'waiting') || (ws_flow_delay_key_until($step['wait_key']) <= 0)) {
                continue;
            }

            $node = ws_flow_graph_node($graph, $step['node_id']);
            $until = $node ? pg_calendar_event_flow_wait_moved($node['config'] ?? array(), $moments, $now) : null;

            if ($until === null) {
                continue;
            }

            $key = ws_flow_delay_key($until);
            $text = lang(array('string' => 'Waits until {var:1}.', 'vars' => pg_short_time_text($until)));

            // One whose wait ended since it was read keeps its time.
            db_q(
                "UPDATE ws_flow_run_steps SET effect = ?, wait_key = ?, wake_at = ?, result = ?
                WHERE (id = ?) AND (status = 'waiting') AND (wait_key = ?)",
                array($key, $key, (string) $until, ws_flow_result_pack($text, array('waited_until' => ws_flow_time($until))),
                    (string) (int) $step['id'], (string) $step['wait_key']));
        }
    }

    return $moved;
}

/**
 * Why the person of a reservation a flow run started from is written to no
 * more: the reserved date no longer takes place, or its place was given
 * back.
 *
 * @param array $payload the calendar_event.reserved event's payload
 * @return string gone | given_back | '' for a reservation that stands
 */
function pg_calendar_event_reservation_over(array $payload)
{
    $event_id = (int) ($payload['id'] ?? 0);
    $line_id = (int) ($payload['order_item_id'] ?? 0);

    if (($event_id > 0) && pg_calendar_event_date_gone_now($event_id, $payload['recurrence_number'] ?? 0)) {
        return 'gone';
    }

    $lines = ($line_id <= 0) ? array() : (array) db_items(
        "SELECT orders.status, order_items.quantity, " . pg_calendar_event_returned_sql("order_items.id = '" . $line_id . "'") . " AS returned
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (order_items.id = '" . $line_id . "')" . pg_order_item_active_sql());

    return pg_calendar_event_place_given_back($lines) ? 'given_back' : '';
}

/**
 * Cancels the messages that are due for a reserved date that no longer
 * takes place. Asked by the campaign job before it picks recipients, so a
 * date put back before its message is due loses nothing.
 *
 * @param string $log_user
 * @return int how many were cancelled
 */
function pg_calendar_event_messages_cancel_gone($log_user)
{
    $cancelled = 0;

    $dates = (array) db_items(
        "SELECT DISTINCT action_item_id, calendar_event_recurrence_number
        FROM email_campaigns
        WHERE
            (status = 'ready')
            AND (action = 'calendar_event_reserved')
            AND (start_time <= NOW())");

    foreach ($dates as $date) {
        $event_id = (int) $date['action_item_id'];
        $number = (int) $date['calendar_event_recurrence_number'];

        if (!pg_calendar_event_date_gone_now($event_id, $number)) {
            continue;
        }

        $result = db_q(
            "UPDATE email_campaigns
            SET status = 'cancelled', last_modified_user_id = '', last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE
                (status = 'ready')
                AND (action = 'calendar_event_reserved')
                AND (action_item_id = ?)
                AND (calendar_event_recurrence_number = ?)
                AND (start_time <= NOW())",
            array((string) $event_id, (string) $number));
        $count = $result ? (int) mysqli_affected_rows(db::$con) : 0;

        if ($count > 0) {
            $cancelled += $count;
            $name = (string) db_value("SELECT name FROM calendar_events WHERE id = '" . $event_id . "'");

            log_activity(lang(array(
                'string' => '{var:1} message{suffix:1} about the event "{var:2}" cancelled: the reserved date no longer takes place.',
                'vars'   => array($count, ($name !== '') ? $name : lang('Deleted')),
                'suffix' => array(($count === 1) ? '' : 's'),
            )), $log_user);
        }
    }

    return $cancelled;
}

/**
 * The due messages of a reservation that no longer stands: the person had a
 * placed order of the date, and every one of them was cancelled or refunded
 * whole. A person without any such order (one written by hand, an order
 * deleted since) is left as it is.
 *
 * @param string $of      a condition of the orders, ' AND …'
 * @param string $address the messages under no contact number to this
 *                        address, held against the orders that name it
 * @return string SELECT id, name, contact_id, created_timestamp
 */
function pg_calendar_event_messages_unreserved_sql($of = '', $address = '')
{
    $recipient = ($address === '') ? '(email_recipients.contact_id > 0)'
        : '(email_recipients.contact_id = 0) AND (' . pg_email_address_sql('email_recipients.email_address', $address) . ')';
    $person = ($address === '') ? '(orders.contact_id = email_recipients.contact_id)' . $of
        : '(' . pg_email_address_sql('orders.billing_email_address', $address) . ')';

    $due = "order_items.calendar_event_id IN (
                SELECT due.action_item_id
                FROM email_campaigns AS due
                WHERE (due.status = 'ready') AND (due.action = 'calendar_event_reserved') AND (due.start_time <= NOW()))";

    $line = "
            SELECT 1
            FROM order_items
            INNER JOIN orders ON orders.id = order_items.order_id
            WHERE
                (order_items.calendar_event_id = email_campaigns.action_item_id)
                AND (order_items.recurrence_number = email_campaigns.calendar_event_recurrence_number)
                AND " . $person . pg_order_item_active_sql();

    return "SELECT DISTINCT email_campaigns.id, calendar_events.name, email_recipients.contact_id, email_campaigns.created_timestamp
        FROM email_campaigns
        INNER JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
        LEFT JOIN calendar_events ON calendar_events.id = email_campaigns.action_item_id
        WHERE
            (email_campaigns.status = 'ready')
            AND (email_campaigns.action = 'calendar_event_reserved')
            AND (email_campaigns.start_time <= NOW())
            AND " . $recipient . "
            AND EXISTS (" . $line . (($address === '') ? '' : $of) . "
                AND (orders.status <> 'incomplete'))
            AND NOT EXISTS (" . $line . "
                AND (orders.status NOT IN ('incomplete', 'cancelled'))
                AND (order_items.quantity > " . pg_calendar_event_returned_sql($due) . "))";
}

/**
 * The rows of pg_calendar_event_messages_unreserved_sql(). Where a contact
 * number was somebody else's before, a message is held against the orders of
 * the holder it was made for. One made for an earlier holder after the day is
 * under no contact number and goes by the address of their order.
 *
 * @return array[]
 */
function pg_calendar_event_messages_unreserved()
{
    $since = pg_contact_since_sql('orders', null);

    if ($since === '') {
        return (array) db_items(pg_calendar_event_messages_unreserved_sql());
    }

    $rows = array();
    $earlier = ' AND NOT ((1 = 1)' . $since . ')';

    foreach (array(array(true, $since), array(false, $earlier)) as list($todays, $of)) {
        foreach ((array) db_items(pg_calendar_event_messages_unreserved_sql($of)) as $row) {
            if (pg_contact_since_holds($row['contact_id'], $row['created_timestamp']) === $todays) {
                $rows[] = $row;
            }
        }
    }

    foreach ((array) db_values("SELECT DISTINCT email_recipients.email_address
        FROM email_campaigns
        INNER JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
        WHERE (email_campaigns.status = 'ready') AND (email_campaigns.action = 'calendar_event_reserved') AND (email_campaigns.start_time <= NOW())
            AND (email_recipients.contact_id = 0) AND (email_recipients.email_address <> '')") as $address) {
        $rows = array_merge($rows, (array) db_items(pg_calendar_event_messages_unreserved_sql($earlier, $address)));
    }

    return $rows;
}

/**
 * Cancels the messages that are due for a reservation whose order was
 * cancelled or refunded whole: "your event is tomorrow" went to somebody who
 * holds no place. Asked by the campaign job before it picks recipients, so
 * an order restored before its message is due loses nothing.
 *
 * @param string $log_user
 * @return int how many were cancelled
 */
function pg_calendar_event_messages_cancel_unreserved($log_user)
{
    $cancelled = 0;

    foreach (pg_calendar_event_messages_unreserved() as $campaign) {
        $result = db_q(
            "UPDATE email_campaigns
            SET status = 'cancelled', last_modified_user_id = '', last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE (id = ?) AND (status = 'ready')",
            array((string) (int) $campaign['id']));

        if (!$result || (mysqli_affected_rows(db::$con) !== 1)) {
            continue;
        }

        $cancelled++;

        log_activity(lang(array(
            'string' => 'A message about the event "{var:1}" cancelled: its reservation was cancelled or refunded.',
            'vars'   => array(((string) $campaign['name'] !== '') ? (string) $campaign['name'] : lang('Deleted')),
        )), $log_user);
    }

    return $cancelled;
}

/**
 * Whether a person gave back every place they had on an event's date
 * (pure). A cart holds no place and gave none back, and with no order known
 * nothing is said.
 *
 * @param array $lines rows of status (orders.status), quantity and returned
 *                     (units its refunds took), the person's order lines
 *                     of that date
 * @return bool
 */
function pg_calendar_event_place_given_back(array $lines)
{
    $given_back = false;

    foreach ($lines as $line) {
        if ((string) $line['status'] === 'incomplete') {
            continue;
        }

        if (((string) $line['status'] !== 'cancelled') && ((int) $line['quantity'] > (int) $line['returned'])) {
            return false;
        }

        $given_back = true;
    }

    return $given_back;
}

/**
 * Whether an event counts its places on each of its dates: a repeating event
 * with separate, limited reservations. Pure.
 *
 * @param array $event recurrence, separate_reservations, reservations,
 *                     limit_reservations
 * @return bool
 */
function pg_calendar_event_spots_by_date(array $event)
{
    foreach (array('recurrence', 'separate_reservations', 'reservations', 'limit_reservations') as $flag) {
        if ((int) ($event[$flag] ?? 0) !== 1) {
            return false;
        }
    }

    return true;
}

/**
 * How many places a date gains (or loses, below 0) when its event's initial
 * places change. Fewer places take the whole difference off. More places add
 * the difference, but never more than the orders leave free: a date sold
 * past its smaller size first fills up again. Pure.
 *
 * @param int      $current the date's places left
 * @param int|null $free    the new initial places less those sold on the date
 *                          (pg_reservation_spots_recount()), null when unknown
 * @param int      $was     the initial places before
 * @param int      $now     the initial places after
 * @return int
 */
function pg_calendar_event_spots_shift($current, $free, $was, $now)
{
    $shift = (int) $now - (int) $was;

    if (($shift <= 0) || ($free === null)) {
        return $shift;
    }

    return max(0, min($shift, (int) $free - (int) $current));
}

/**
 * How an event counts its places, as stored now.
 *
 * @param int $event_id
 * @return array
 */
function pg_calendar_event_spots_settings($event_id)
{
    return (array) db_item(
        "SELECT recurrence, separate_reservations, reservations, limit_reservations, number_of_initial_spots
        FROM calendar_events
        WHERE id = '" . (int) $event_id . "'");
}

/**
 * Moves the places left on the dates of a series by the difference its
 * initial places changed by. A date nobody reserved has no row and reads the
 * new number by itself. Read the settings before the event is saved, call
 * this after.
 *
 * @param int      $event_id
 * @param array    $before pg_calendar_event_spots_settings() before the save
 * @param int|null $except a date whose places were typed in the same save
 * @return int[] the dates that gained places and still take place
 */
function pg_calendar_event_spots_follow($event_id, array $before, $except = null)
{
    $event_id = (int) $event_id;
    $after = pg_calendar_event_spots_settings($event_id);
    $was = (int) ($before['number_of_initial_spots'] ?? 0);
    $now = (int) ($after['number_of_initial_spots'] ?? 0);
    $gained = array();

    if (($was === $now) || !pg_calendar_event_spots_by_date($before) || !pg_calendar_event_spots_by_date($after)) {
        return $gained;
    }

    $rows = (array) db_items(
        "SELECT recurrence_number, MIN(number_of_remaining_spots) AS spots
        FROM remaining_reservation_spots
        WHERE calendar_event_id = '" . $event_id . "'
        GROUP BY recurrence_number");

    foreach ($rows as $row) {
        $date = (int) $row['recurrence_number'];

        if (($except !== null) && ($date === (int) $except)) {
            continue;
        }

        $free = ($now > $was) ? pg_reservation_spots_recount($event_id, $date, $now) : null;
        $shift = pg_calendar_event_spots_shift((int) $row['spots'], $free, $was, $now);

        if (($shift !== 0) && pg_reservation_spots_write($event_id, $date, ($shift > 0) ? 'give' : 'take', abs($shift), $now)
            && ($shift > 0) && !pg_calendar_event_date_gone_now($event_id, $date)) {
            $gained[] = $date;
        }
    }

    return $gained;
}

/**
 * The places reserved on the dates that are still to come. Pure; whether a
 * date is still to come is handed in.
 *
 * @param array    $groups  rows of recurrence_number and places
 * @param callable $to_come function (int $number): bool
 * @return int
 */
function pg_calendar_event_places_to_come(array $groups, $to_come)
{
    $places = 0;

    foreach ($groups as $group) {
        if (((int) $group['places'] > 0) && call_user_func($to_come, (int) $group['recurrence_number'])) {
            $places += (int) $group['places'];
        }
    }

    return $places;
}

/**
 * Whether the places held on one number of an event are for a date still to
 * come, asked of the event and its removed dates read once for every number.
 * Places a series shares are held for all of its dates. Pure.
 *
 * @param array $event      get_calendar_event() of date 0
 * @param array $exceptions the event's removed date numbers
 * @param int   $number     the number the places are held on
 * @param array $windows    pg_calendar_event_notice_windows()
 * @param int   $now
 * @return bool
 */
function pg_calendar_event_date_to_come(array $event, array $exceptions, $number, array $windows, $now)
{
    if (pg_calendar_event_date_gone($event, $number, $exceptions)) {
        return false;
    }

    $shared = ((int) ($event['recurrence'] ?? 0) === 1) && ((int) ($event['separate_reservations'] ?? 0) !== 1);
    $held = $shared ? $windows : array_intersect_key($windows, array((int) $number => true));

    foreach ($held as $window) {
        if ($window[1] >= $now) {
            return true;
        }
    }

    return false;
}

/**
 * How many places placed orders hold on an event's dates that are still to
 * come, or on one of them. Shared places are held on date 0 for every date
 * of the series, so they count for any date of it. Places given back by a
 * refunded return or a refund by lines are nobody's.
 *
 * @param int       $event_id
 * @param int|null  $number one date only
 * @param bool|null $shares given by a caller that has read the event and
 *                          knows the date is on the calendar and to come:
 *                          whether the series shares its places
 * @return int
 */
function pg_calendar_event_places_reserved($event_id, $number = null, $shares = null)
{
    $event_id = (int) $event_id;
    $event = ($shares === null) ? get_calendar_event($event_id, 0) : array('recurrence' => 1, 'separate_reservations' => $shares ? 0 : 1);

    if (!is_array($event) || (defined('ECOMMERCE') && (ECOMMERCE != true))) {
        return 0;
    }

    $shared = ((int) ($event['recurrence'] ?? 0) === 1) && ((int) ($event['separate_reservations'] ?? 0) !== 1);

    if (($number !== null) && !$shared) {
        $where = " AND (order_items.recurrence_number = '" . max(0, (int) $number) . "')";
    } else {
        $where = '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    $groups = (array) db_items(
        "SELECT order_items.recurrence_number, SUM(GREATEST(CAST(order_items.quantity AS SIGNED) - " . pg_calendar_event_returned_sql("order_items.calendar_event_id = '" . $event_id . "'") . ", 0) * " . pg_event_ticket_places_sql($event_id) . ") AS places
        FROM order_items
        JOIN orders ON orders.id = order_items.order_id
        WHERE (order_items.calendar_event_id = '" . $event_id . "')
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . $where . "
        GROUP BY order_items.recurrence_number");

    // The whole event: its dates are worked out once, not read a held date at
    // a time, or a long series would cost several queries for each of them.
    if (($number === null) && ($shares === null)) {
        if (!$groups) {
            return 0;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

        $exceptions = array_map('intval', array_column((array) db_items(
            "SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . $event_id . "'"), 'recurrence_number'));
        $windows = pg_calendar_event_notice_windows($event, $exceptions);
        $now = time();

        return pg_calendar_event_places_to_come($groups, function ($date) use ($event, $exceptions, $windows, $now) {
            return pg_calendar_event_date_to_come($event, $exceptions, $date, $windows, $now);
        });
    }

    return pg_calendar_event_places_to_come($groups, function ($date) use ($event_id, $event, $shared, $number, $shares) {
        if ($shares !== null) {
            return true;
        }

        if (pg_calendar_event_date_gone_now($event_id, $date)) {
            return false;
        }

        $asked = ($shared && ($number !== null)) ? (int) $number : ($shared ? (int) $event['total_recurrence_number'] : $date);
        $row = get_calendar_event($event_id, $asked);

        return is_array($row) && ((int) strtotime((string) $row['end_date_and_time']) >= time());
    });
}

/**
 * Whether an order holds a place of an event, on any date, past ones too:
 * the lines pg_reservation_spots_recount() counts, less those whose refunds
 * took every unit. A failed read answers yes, so nothing that waits
 * for "no" goes ahead on it.
 *
 * @param int $event_id
 * @return bool
 */
function pg_calendar_event_places_sold($event_id)
{
    $result = db_q(
        "SELECT order_items.id
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.calendar_event_id = ?)
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . "
            AND (order_items.quantity > " . pg_calendar_event_returned_sql("order_items.calendar_event_id = '" . (int) $event_id . "'") . ")
        LIMIT 1",
        array((string) (int) $event_id));

    return !$result || (mysqli_num_rows($result) > 0);
}

/**
 * What staff read when an event others have reserved is moved, removed or
 * deleted. Plain text.
 *
 * @param int  $places
 * @param bool $told   whether they are to be told
 * @param bool $texts  whether those without an address are told by text
 * @return string '' when nobody reserved
 */
function pg_calendar_event_reserved_text($places, $told = false, $texts = false)
{
    if ((int) $places <= 0) {
        return '';
    }

    if ($told) {
        return lang(array(
            'string' => $texts
                ? 'Places reserved here: {var:1}. Those who reserved will be told by e-mail, or by text message where their order has no e-mail address. Refund their orders where needed.'
                : 'Places reserved here: {var:1}. Those who reserved will be told by e-mail. Refund their orders where needed.',
            'vars'   => array((int) $places)));
    }

    return lang(array(
        'string' => 'Places reserved here: {var:1}. Those who reserved are not told of the change by themselves: write to them, and refund their orders where needed.',
        'vars'   => array((int) $places)));
}

/**
 * When and where an event takes place, its rooms among them, as stored now: two of these that
 * differ mean the event was moved.
 *
 * @param int $event_id
 * @return string
 */
function pg_calendar_event_when_and_where($event_id)
{
    $row = db_item(
        "SELECT start_time, end_time, all_day, location, recurrence, recurrence_number, recurrence_type,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed,
            recurrence_day_thu, recurrence_day_fri, recurrence_day_sat, recurrence_month_type
        FROM calendar_events
        WHERE id = '" . (int) $event_id . "'");
    $rooms = array_column((array) db_items(
        "SELECT calendar_event_location_id
        FROM calendar_events_calendar_event_locations_xref
        WHERE calendar_event_id = '" . (int) $event_id . "'
        ORDER BY calendar_event_location_id"), 'calendar_event_location_id');

    return (string) json_encode(array($row, $rooms));
}

/**
 * Whether a save moved an event for those who hold a place of it:
 * pg_calendar_event_when_and_where() before and after. A series that only
 * got longer moved nobody. Pure.
 *
 * @param string $was
 * @param string $now
 * @return bool
 */
function pg_calendar_event_moved($was, $now)
{
    $old = json_decode((string) $was, true);
    $new = json_decode((string) $now, true);

    if (is_array($old[0] ?? null) && is_array($new[0] ?? null)
        && ((int) $old[0]['recurrence'] === 1) && ((int) $new[0]['recurrence_number'] >= (int) $old[0]['recurrence_number'])) {
        $new[0]['recurrence_number'] = $old[0]['recurrence_number'];
    }

    return $old !== $new;
}
