<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Event ticket check-in at the door (event_check_in.php): staff pick an
 * event's date or a ticket product, then scan a ticket's QR code with the
 * phone's camera or type its code. A valid ticket is marked used by one
 * conditional UPDATE on its row, so two phones scanning the same ticket at
 * once mark it once and the second gets "used before". Another event or
 * date, a void ticket and an unknown code each get their own answer. The
 * screen counts checked in against sold for the pick, lists its guests
 * (event_check_in_list.php), and lets a manager undo a check-in.
 *
 * A series ticket (a repeating event whose dates share their places, kept
 * on date 0) is good on every date of the series: it is entered once on
 * each date as an event_ticket_checkins row, and its own row stays valid.
 *
 * No new right: an event's tickets are checked in by whoever may manage
 * that calendar (validate_calendar_event_access()), a product's by whoever
 * manages commerce. Loaded by the screen only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The guest's name follows the tickets page's rule
// (pg_event_ticket_guest_name()), so the door names whom the ticket names.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_day.php');

/** The most dates of one series the pick list holds, the soonest first. */
define('PG_CHECK_IN_SERIES_PICKS', 60);

/**
 * Reads a pick as the screen posts it: "e-<event>-<date number>" for an
 * event's date, "p-<product>" for a ticket product, "d-<YYYY-MM-DD>" for
 * every event date that begins on a day. Pure.
 *
 * @param mixed $value
 * @return array|null kind (event, product or day), event_id,
 *                    recurrence_number, product_id, and for a day its day
 *                    and entries (pg_check_in_pick_with_day() fills them);
 *                    null when it is not a pick
 */
function pg_check_in_pick_parse($value)
{
    if (!is_string($value)) {
        return null;
    }

    if (preg_match('/^e-([1-9][0-9]{0,9})-([0-9]{1,9})$/', $value, $m) === 1) {
        return array('kind' => 'event', 'event_id' => (int) $m[1], 'recurrence_number' => (int) $m[2], 'product_id' => 0);
    }

    if (preg_match('/^p-([1-9][0-9]{0,9})$/', $value, $m) === 1) {
        return array('kind' => 'product', 'event_id' => 0, 'recurrence_number' => 0, 'product_id' => (int) $m[1]);
    }

    if ((preg_match('/^d-(([0-9]{4})-([0-9]{2})-([0-9]{2}))$/D', $value, $m) === 1) && checkdate((int) $m[3], (int) $m[4], (int) $m[2])) {
        return array('kind' => 'day', 'event_id' => 0, 'recurrence_number' => 0, 'product_id' => 0, 'day' => $m[1], 'entries' => array());
    }

    return null;
}

/**
 * A pick written back as the screen posts it. Pure.
 *
 * @param array $pick pg_check_in_pick_parse()
 * @return string
 */
function pg_check_in_pick_value(array $pick)
{
    if ($pick['kind'] === 'day') {
        return 'd-' . $pick['day'];
    }

    return ($pick['kind'] === 'event')
        ? 'e-' . (int) $pick['event_id'] . '-' . (int) $pick['recurrence_number']
        : 'p-' . (int) $pick['product_id'];
}

/**
 * The date number a pick has for an event: its own for an event's date, the
 * one that begins on the day for a day. Pure.
 *
 * @param array $pick
 * @param int   $event_id
 * @return int|null null when the pick has none of that event
 */
function pg_check_in_pick_date(array $pick, $event_id)
{
    if ($pick['kind'] === 'day') {
        $entry = pg_check_in_day_entry($pick, $event_id);

        return ($entry === null) ? null : (int) $entry['number'];
    }

    return (($pick['kind'] === 'event') && ((int) $pick['event_id'] === (int) $event_id)) ? (int) $pick['recurrence_number'] : null;
}

/**
 * Whether a ticket belongs to the pick: an event's ticket to its event and
 * date, a series ticket to its event and any date of the series, a
 * product's ticket (no event) to its product. Pure.
 *
 * @param array $ticket the event_tickets row; a series ticket carries
 *                      series_dates (pg_check_in_series_state())
 * @param array $pick   pg_check_in_pick_parse()
 * @return bool
 */
function pg_check_in_ticket_matches(array $ticket, array $pick)
{
    $event_id = (int) ($ticket['calendar_event_id'] ?? 0);

    if ($pick['kind'] !== 'product') {
        $date = pg_check_in_pick_date($pick, $event_id);

        if ($date === null) {
            return false;
        }

        if (isset($ticket['series_dates']) && is_array($ticket['series_dates'])) {
            return in_array($date, array_map('intval', $ticket['series_dates']), true);
        }

        return (int) ($ticket['recurrence_number'] ?? 0) === $date;
    }

    return ($event_id === 0) && ((int) ($ticket['product_id'] ?? 0) === (int) $pick['product_id']);
}

/**
 * Whether a user may check in a ticket or work on a pick: an event's for
 * whoever may manage that calendar, a product's for whoever manages
 * commerce. Pure; the calendar check is handed in.
 *
 * @param int           $event_id     0 for a product's ticket
 * @param array         $user         role, manage_ecommerce, manage_calendars
 * @param callable|null $event_access function (int $event_id): bool, the
 *                                    calendar right on that event; not asked
 *                                    for a product, so null will do there
 * @return bool
 */
function pg_check_in_allowed($event_id, array $user, $event_access)
{
    $role = (int) ($user['role'] ?? 3);

    if ((int) $event_id > 0) {
        return ($role < 3) || (!empty($user['manage_calendars']) && (bool) call_user_func($event_access, (int) $event_id));
    }

    return ($role < 3) || !empty($user['manage_ecommerce']);
}

/**
 * Whether a user may undo a check-in: a manager (role 2) or above, who
 * also may check that ticket in. Pure.
 *
 * @param array $user role
 * @return bool
 */
function pg_check_in_may_undo(array $user)
{
    return (int) ($user['role'] ?? 3) <= 2;
}

/**
 * The answer a ticket gets at the door, before anything is written: unknown
 * (no ticket has the code), denied (the user may not check it in), void,
 * other (another event, date or product), used (checked in before) or
 * valid. Pure.
 *
 * @param array|null $ticket  the row, null for an unknown code
 * @param array      $pick    pg_check_in_pick_parse()
 * @param bool       $allowed pg_check_in_allowed() for the ticket
 * @return string
 */
function pg_check_in_answer($ticket, array $pick, $allowed)
{
    if (!is_array($ticket)) {
        return 'unknown';
    }

    if (!$allowed) {
        return 'denied';
    }

    if ((string) ($ticket['state'] ?? '') === 'void') {
        return 'void';
    }

    if (!pg_check_in_ticket_matches($ticket, $pick)) {
        return 'other';
    }

    return ((string) ($ticket['state'] ?? '') === 'used') ? 'used' : 'valid';
}

/**
 * Marks a valid ticket used: one conditional UPDATE, so of two scans at
 * once only one changes the row; the other changes none and is told the
 * ticket was used before. A series ticket is entered on the date instead:
 * one INSERT IGNORE of its entry, taken from the row only while it is
 * valid, so a second scan on that date and a void ticket write nothing.
 *
 * @param int           $ticket_id
 * @param int           $user_id
 * @param callable|null $query pg_event_tickets_query() by default
 * @param int|null      $date  a series ticket's date, null for any other
 * @return bool whether this call marked it
 */
function pg_check_in_mark_used($ticket_id, $user_id, $query = null, $date = null)
{
    if ((int) $ticket_id <= 0) {
        return false;
    }

    if ($date !== null) {
        $changed = call_user_func(($query === null) ? 'pg_event_tickets_query' : $query,
            "INSERT IGNORE INTO event_ticket_checkins (ticket_id, calendar_event_id, recurrence_number, checked_at, checked_by)
            SELECT id, calendar_event_id, ?, UNIX_TIMESTAMP(), ? FROM event_tickets
            WHERE (id = ?) AND (state = 'valid')",
            array((int) $date, (int) $user_id, (int) $ticket_id));
    } else {
        $changed = call_user_func(($query === null) ? 'pg_event_tickets_query' : $query,
            "UPDATE event_tickets
            SET state = 'used', used_at = UNIX_TIMESTAMP(), used_by = ?
            WHERE (id = ?) AND (state = 'valid')",
            array((int) $user_id, (int) $ticket_id));
    }

    return ($changed !== false) && ((int) $changed === 1);
}

/**
 * Undoes a check-in: a used ticket becomes valid again, by one conditional
 * UPDATE, so a void ticket stays void. A series ticket loses its entry on
 * the date.
 *
 * @param int           $ticket_id
 * @param callable|null $query pg_event_tickets_query() by default
 * @param int|null      $date  a series ticket's date, null for any other
 * @return bool whether this call changed it
 */
function pg_check_in_undo($ticket_id, $query = null, $date = null)
{
    if ((int) $ticket_id <= 0) {
        return false;
    }

    if ($date !== null) {
        $changed = call_user_func(($query === null) ? 'pg_event_tickets_query' : $query,
            "DELETE FROM event_ticket_checkins WHERE (ticket_id = ?) AND (recurrence_number = ?)",
            array((int) $ticket_id, (int) $date));
    } else {
        $changed = call_user_func(($query === null) ? 'pg_event_tickets_query' : $query,
            "UPDATE event_tickets
            SET state = 'valid', used_at = 0, used_by = 0
            WHERE (id = ?) AND (state = 'used')",
            array((int) $ticket_id));
    }

    return ($changed !== false) && ((int) $changed === 1);
}

/**
 * Whether an undo cancels the satisfaction survey a check-in queued for the
 * ticket: one survey waits per ticket, so a series ticket still entered on
 * another date keeps it; the guest came then. Pure.
 *
 * @param int|null $date    the series date undone, null for any other ticket
 * @param int      $entries the series ticket's entries left after the undo
 * @return bool
 */
function pg_check_in_undo_cancels_survey($date, $entries)
{
    return ($date === null) || ((int) $entries <= 0);
}

/**
 * The satisfaction survey after a check-in was undone: the one waiting for
 * the ticket is not sent, as its guest was not there. One survey waits per
 * person, on the first ticket of the order that came in, so when another
 * ticket of the order is in for the same event, the survey is queued for
 * that one instead.
 *
 * @param array         $ticket  id, order_id, calendar_event_id
 * @param callable|null $waiting function (int $id): bool, a survey waits
 * @param callable|null $other   function (array $ticket): int, another
 *                               ticket of the order that is in, 0 for none
 * @param callable|null $write   function (string $what, int $id), $what
 *                               cancel or queue
 */
function pg_check_in_survey_after_undo(array $ticket, $waiting = null, $other = null, $write = null)
{
    if ($waiting === null) {
        if (!function_exists('pg_feedback_cancel_record') || !pg_feedback_sends_ready()) {
            return;
        }

        $waiting = function ($id) {
            return (bool) db_value("SELECT id FROM feedback_responses
                WHERE (record_type = 'ticket') AND (record_id = '" . (int) $id . "') AND (status = " . PG_FEEDBACK_QUEUED . ") LIMIT 1");
        };
        $other = 'pg_check_in_other_ticket_in';
        $write = function ($what, $id) {
            if ($what === 'cancel') {
                pg_feedback_cancel_record('ticket', $id);
            } else {
                pg_feedback_heard('ticket.checked_in', array('id' => $id));
            }
        };
    }

    $id = (int) $ticket['id'];

    if (!call_user_func($waiting, $id)) {
        return;
    }

    call_user_func($write, 'cancel', $id);

    $other_id = (int) call_user_func($other, $ticket);

    if ($other_id > 0) {
        call_user_func($write, 'queue', $other_id);
    }
}

/**
 * Another ticket of the same order and event that is checked in, a series
 * ticket on any date.
 *
 * @param array $ticket id, order_id, calendar_event_id
 * @return int 0 when there is none
 */
function pg_check_in_other_ticket_in(array $ticket)
{
    return (int) db_value("SELECT t.id FROM event_tickets AS t
        WHERE (t.order_id = '" . (int) $ticket['order_id'] . "') AND (t.calendar_event_id = '" . (int) $ticket['calendar_event_id'] . "')
            AND (t.id <> '" . (int) $ticket['id'] . "')
            AND ((t.state = 'used')" . (pg_event_ticket_checkins_ready()
                ? " OR ((t.state = 'valid') AND EXISTS (SELECT 1 FROM event_ticket_checkins AS c WHERE c.ticket_id = t.id))" : '') . ")
        ORDER BY t.id LIMIT 1");
}

/**
 * The date a check-in or an undo writes for a ticket: the pick's date for a
 * series ticket, null for any other (its own row is written). Pure.
 *
 * @param array|null $ticket
 * @param array      $pick
 * @return int|null
 */
function pg_check_in_series_date($ticket, array $pick)
{
    return (is_array($ticket) && isset($ticket['series_date']) && ($pick['kind'] !== 'product'))
        ? (int) $ticket['series_date']
        : null;
}

/**
 * A series ticket as the door reads it on one date: the dates it is good
 * for, and, unless it is void, used with when and by whom when it was
 * entered on that date, else valid. Its own row stays valid. Pure.
 *
 * @param array      $ticket the row
 * @param int[]      $dates  pg_event_ticket_series_numbers()
 * @param int|null   $date   the pick's date, null for another event's pick
 * @param array|null $entry  its event_ticket_checkins row on that date
 * @return array
 */
function pg_check_in_series_state(array $ticket, array $dates, $date, $entry)
{
    $ticket['series_dates'] = array_values(array_map('intval', $dates));

    if ($date === null) {
        return $ticket;
    }

    $ticket['series_date'] = (int) $date;

    if ((string) ($ticket['state'] ?? '') !== 'void') {
        $ticket['state'] = is_array($entry) ? 'used' : 'valid';
        $ticket['used_at'] = is_array($entry) ? (int) $entry['checked_at'] : 0;
        $ticket['used_by'] = is_array($entry) ? (int) $entry['checked_by'] : 0;
        $ticket['used_by_name'] = is_array($entry) ? (string) ($entry['checked_by_name'] ?? '') : '';
    }

    return $ticket;
}

/**
 * The series tickets among rows read for a pick, each as the door reads it
 * on the pick's date (pg_check_in_series_state()): one query for their
 * entries on that date.
 *
 * @param array      $tickets
 * @param array|null $pick
 * @return array
 */
function pg_check_in_series_overlay(array $tickets, $pick)
{
    $series = array();

    foreach ($tickets as $i => $ticket) {
        if (pg_event_ticket_row_is_series($ticket)) {
            $series[$i] = (int) $ticket['id'];
        }
    }

    if (!$series) {
        return $tickets;
    }

    $dates = array();
    $entries = array();

    foreach ($series as $i => $id) {
        $dates[$i] = is_array($pick) ? pg_check_in_pick_date($pick, (int) $tickets[$i]['calendar_event_id']) : null;
    }

    $asked = array_values(array_unique(array_filter($dates, 'is_int')));

    // On a day the events of a page may each stand at another date: their
    // entries are read at once and told apart by the date.
    if ($asked) {
        foreach (pg_event_ticket_checkins(array_values($series), (count($asked) === 1) ? $asked[0] : null) as $entry) {
            $entries[(int) $entry['ticket_id']][(int) $entry['recurrence_number']] = $entry;
        }
    }

    foreach ($series as $i => $id) {
        $of = pg_event_ticket_series((int) $tickets[$i]['calendar_event_id']);
        $tickets[$i] = pg_check_in_series_state($tickets[$i], $of['dates'], $dates[$i], ($dates[$i] === null) ? null : ($entries[$id][$dates[$i]] ?? null));
    }

    return $tickets;
}

/**
 * Checks a ticket in: finds it, answers it, and marks a valid one used.
 * When the UPDATE changes no row, the row is read again and answered as it
 * is then: "used" after a scan on another phone, "void" after a cancel,
 * "unknown" after a deletion, "failed" when the write itself failed.
 *
 * @param callable $find   function (): array|null, the ticket row
 * @param array    $pick   pg_check_in_pick_parse()
 * @param array    $user   id, role, manage_ecommerce, manage_calendars
 * @param callable $event_access function (int $event_id): bool
 * @param callable|null $query pg_event_tickets_query() by default
 * @return array answer (pg_check_in_answer() or failed), ticket (the row as
 *               read after the write, or null)
 */
function pg_check_in_run($find, array $pick, array $user, $event_access, $query = null)
{
    $ticket = call_user_func($find);
    $allowed = is_array($ticket) && pg_check_in_allowed((int) ($ticket['calendar_event_id'] ?? 0), $user, $event_access);
    $answer = pg_check_in_answer($ticket, $pick, $allowed);

    if ($answer === 'valid') {
        $marked = pg_check_in_mark_used((int) $ticket['id'], (int) ($user['id'] ?? 0), $query, pg_check_in_series_date($ticket, $pick));
        $ticket = call_user_func($find);

        // The write lost: the row changed after it was read (another phone
        // checked it in, its order was cancelled or deleted), so the answer
        // is the row's as read again. A row that still reads valid was not
        // marked because the write failed: "failed", never "used".
        if (!$marked) {
            $answer = pg_check_in_answer($ticket, $pick, $allowed);
            $answer = ($answer === 'valid') ? 'failed' : $answer;
        }
    }

    if (($answer === 'unknown') || ($answer === 'denied')) {
        $ticket = null;
    }

    return array('answer' => $answer, 'ticket' => $ticket);
}

/**
 * What ticket.checked_in carries for a ticket just marked used: the ticket,
 * its order and line, what it is for, and when and by whom it was checked
 * in. Never its code nor the code's hash. Pure.
 *
 * @param array $ticket the row as read after the check-in
 * @return array
 */
function pg_check_in_ticket_event(array $ticket)
{
    $used_at = (int) ($ticket['used_at'] ?? 0);
    $product_id = (int) ($ticket['product_id'] ?? 0);

    return array(
        'id'                => (int) ($ticket['id'] ?? 0),
        'order_id'          => (int) ($ticket['order_id'] ?? 0),
        'order_number'      => (int) ($ticket['order_number'] ?? 0),
        'order_item_id'     => (int) ($ticket['order_item_id'] ?? 0),
        'unit'              => (int) ($ticket['unit'] ?? 0),
        'product_id'        => ($product_id > 0) ? $product_id : null,
        'calendar_event_id' => (int) ($ticket['calendar_event_id'] ?? 0),
        'recurrence_number' => (int) ($ticket['series_date'] ?? ($ticket['recurrence_number'] ?? 0)),
        'checked_in_at'     => ($used_at > 0) ? gmdate('Y-m-d\TH:i:s\Z', $used_at) : null,
        'checked_in_by'     => (int) ($ticket['used_by'] ?? 0),
    );
}

/**
 * The guest's name on a ticket: the first and last name the product form
 * asked for that unit, else the buyer's. Pure.
 *
 * @param array $form  contact_field => value of the unit's form
 * @param array $buyer billing_first_name, billing_last_name, billing_country
 * @return string
 */
function pg_check_in_guest_name(array $form, array $buyer)
{
    $name = pg_person_name($form['first_name'] ?? '', $form['last_name'] ?? '', $buyer['billing_country'] ?? '');

    if ($name !== '') {
        return $name;
    }

    return pg_person_name($buyer['billing_first_name'] ?? '', $buyer['billing_last_name'] ?? '', $buyer['billing_country'] ?? '');
}

/**
 * Checked in against sold from the state counts of a pick: void tickets
 * are not sold. Pure.
 *
 * @param array $rows state, n
 * @return array checked_in, sold
 */
function pg_check_in_counts_from_rows(array $rows)
{
    $by_state = array('valid' => 0, 'used' => 0);

    foreach ($rows as $row) {
        $state = (string) ($row['state'] ?? '');

        if (isset($by_state[$state])) {
            $by_state[$state] += (int) ($row['n'] ?? 0);
        }
    }

    return array('checked_in' => $by_state['used'], 'sold' => $by_state['used'] + $by_state['valid']);
}

/**
 * The SQL condition and values of a pick on event_tickets as t: a date of
 * a series reads the series tickets, on date 0. Pure.
 *
 * @param array $pick
 * @param bool  $series the pick is a date of a series
 * @return array sql, params
 */
function pg_check_in_pick_where(array $pick, $series = false)
{
    if ($pick['kind'] === 'day') {
        $sql = array();
        $params = array();

        foreach (pg_check_in_pick_lines($pick) as $line) {
            $sql[] = '((t.calendar_event_id = ?) AND (t.recurrence_number = ?))';
            array_push($params, $line['event_id'], $line['number']);
        }

        return array('sql' => $sql ? '(' . implode(' OR ', $sql) . ')' : '(1 = 0)', 'params' => $params);
    }

    if ($pick['kind'] === 'event') {
        return array('sql' => '(t.calendar_event_id = ?) AND (t.recurrence_number = ?)',
            'params' => array((int) $pick['event_id'], $series ? 0 : (int) $pick['recurrence_number']));
    }

    return array('sql' => '(t.calendar_event_id = 0) AND (t.product_id = ?)', 'params' => array((int) $pick['product_id']));
}

/**
 * The events of a pick with the date number their tickets and reservations
 * are kept on: 0 for a series. Pure.
 *
 * @param array $pick
 * @param bool  $series the pick, an event's date, is a date of a series
 * @return array rows of event_id, number
 */
function pg_check_in_pick_lines(array $pick, $series = false)
{
    if ($pick['kind'] === 'event') {
        return array(array('event_id' => (int) $pick['event_id'], 'number' => $series ? 0 : (int) $pick['recurrence_number']));
    }

    $lines = array();

    foreach (($pick['kind'] === 'day') ? $pick['entries'] : array() as $entry) {
        $lines[] = array('event_id' => (int) $entry['event_id'], 'number' => $entry['series'] ? 0 : (int) $entry['number']);
    }

    return $lines;
}

/**
 * How a statement on event_tickets as t reads who came: by the ticket's own
 * state, or for a series by its entry on the pick's date, joined as c. Pure.
 *
 * @param array $pick
 * @param bool  $series pg_check_in_pick_is_series()
 * @return array join ('' for none), params (the join's), used (a condition,
 *               for a ticket that is not void)
 */
function pg_check_in_series_read(array $pick, $series)
{
    if (!$series) {
        return array('join' => '', 'params' => array(), 'used' => "(t.state = 'used')");
    }

    $join = "
            LEFT JOIN event_ticket_checkins AS c ON (c.ticket_id = t.id) AND (c.recurrence_number = ";

    if ($pick['kind'] === 'event') {
        return array('join' => $join . '?)', 'params' => array((int) $pick['recurrence_number']), 'used' => '(c.id IS NOT NULL)');
    }

    $when = '';
    $params = array();
    $events = array();

    foreach ($pick['entries'] as $entry) {
        if ($entry['series']) {
            $when .= ' WHEN ? THEN ?';
            array_push($params, (int) $entry['event_id'], (int) $entry['number']);
            $events[] = (int) $entry['event_id'];
        }
    }

    return array(
        'join'   => $join . 'CASE t.calendar_event_id' . $when . ' END)',
        'params' => $params,
        'used'   => "(CASE WHEN t.calendar_event_id IN (" . implode(', ', $events) . ") THEN c.id IS NOT NULL ELSE t.state = 'used' END)",
    );
}

/**
 * Reads the rows of a statement with values.
 *
 * @param string $sql
 * @param array  $params
 * @return array
 */
function pg_check_in_rows($sql, array $params)
{
    $result = db_q($sql, $params);
    $rows = array();

    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The columns a ticket is read with, its order's and its checker's: how many
 * tickets its line holds now, and whether its own unit is still one of them.
 */
define('PG_CHECK_IN_TICKET_COLUMNS', "t.id, t.order_id, t.order_item_id, t.unit, t.product_id, t.calendar_event_id,
    t.recurrence_number, t.state, t.used_at, t.used_by, orders.order_number, orders.status AS order_status, orders.billing_first_name,
    orders.billing_last_name, orders.billing_country, user.user_username AS used_by_name,
    (SELECT COUNT(*) FROM event_tickets AS s WHERE (s.order_item_id = t.order_item_id) AND " . pg_event_ticket_unit_stands_sql('s') . ") AS line_tickets,
    " . pg_event_ticket_unit_stands_sql('t') . " AS unit_stands");

/**
 * Whether a pick is a date of a series: an event that gives series
 * tickets, on one of its dates; for a day, whether one of its entries is.
 *
 * @param array $pick
 * @return bool
 */
function pg_check_in_pick_is_series(array $pick)
{
    if ($pick['kind'] === 'day') {
        return in_array(true, array_column($pick['entries'], 'series'), true);
    }

    $series = ($pick['kind'] === 'event') ? pg_event_ticket_series((int) $pick['event_id']) : null;

    return ($series !== null) && in_array((int) $pick['recurrence_number'], $series['dates'], true);
}

/**
 * A ticket by the hash of its code, or by its id; a series ticket as the
 * door reads it on the pick's date.
 *
 * @param string     $column code_hash or id
 * @param mixed      $value
 * @param array|null $pick
 * @return array|null
 */
function pg_check_in_ticket_find($column, $value, $pick = null)
{
    $column = ($column === 'id') ? 't.id' : 't.code_hash';

    if (($column === 't.code_hash') && ((string) $value === '')) {
        return null;
    }

    $rows = pg_check_in_rows(
        "SELECT " . PG_CHECK_IN_TICKET_COLUMNS . ", " . pg_check_in_payment_columns_sql() . "
        FROM event_tickets AS t
        LEFT JOIN orders ON orders.id = t.order_id
        LEFT JOIN user ON user.user_id = t.used_by
        WHERE " . $column . " = ?
        LIMIT 1",
        array(($column === 't.id') ? (int) $value : (string) $value));

    return $rows ? pg_check_in_series_overlay(pg_check_in_with_names($rows), $pick)[0] : null;
}

/**
 * Adds each ticket's guest name: one query for the units' product forms.
 *
 * @param array $tickets
 * @return array
 */
function pg_check_in_with_names(array $tickets)
{
    $line_ids = array();

    foreach ($tickets as $ticket) {
        $line_ids[(int) $ticket['order_item_id']] = true;
    }

    $rows = array();

    if ($line_ids) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

        $ids = array_keys($line_ids);
        $rows = pg_check_in_rows(
            "SELECT form_data.order_item_id, form_data.quantity_number, form_data.name, form_data.data, form_fields.contact_field
            FROM form_data
            LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
            WHERE form_data.order_item_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")" . pg_form_data_part_sql(0) . "
            ORDER BY form_data.id",
            $ids);
    }

    return pg_check_in_names_from_forms($tickets, $rows);
}

/**
 * Each ticket with its guest name: the one the tickets page shows
 * (pg_event_ticket_guest_name() on the unit's product form), else the
 * buyer's. Pure.
 *
 * @param array $tickets   rows with order_item_id, unit, billing_first_name,
 *                         billing_last_name, billing_country
 * @param array $form_rows the lines' form_data rows with contact_field
 * @return array the tickets with guest_name
 */
function pg_check_in_names_from_forms(array $tickets, array $form_rows)
{
    $guests = pg_event_tickets_guest_names_from_rows($form_rows);

    foreach ($tickets as $i => $ticket) {
        $guest = (string) ($guests[(int) $ticket['order_item_id']][(int) $ticket['unit']] ?? '');
        $tickets[$i]['guest_name'] = ($guest !== '') ? $guest : pg_check_in_guest_name(array(), $ticket);
    }

    return $tickets;
}

/**
 * Checked in against sold for a pick.
 *
 * @param array $pick
 * @return array checked_in, sold
 */
function pg_check_in_counts(array $pick)
{
    $counts = pg_check_in_counts_sql($pick, pg_check_in_pick_is_series($pick));

    return pg_check_in_counts_from_rows(pg_check_in_rows($counts['sql'], $counts['params']));
}

/**
 * The statement of a pick's counts by state: for a date of a series, a
 * ticket not void is used when it was entered on that date. Pure.
 *
 * @param array $pick
 * @param bool  $series
 * @return array sql, params
 */
function pg_check_in_counts_sql(array $pick, $series)
{
    $where = pg_check_in_pick_where($pick, $series);

    if (!$series) {
        return array('sql' => "SELECT t.state, COUNT(*) AS n FROM event_tickets AS t WHERE " . $where['sql'] . " GROUP BY t.state", 'params' => $where['params']);
    }

    return array(
        'sql'    => "SELECT CASE WHEN t.state = 'void' THEN 'void' WHEN c.id IS NULL THEN 'valid' ELSE 'used' END AS state, COUNT(*) AS n
            FROM event_tickets AS t
            LEFT JOIN event_ticket_checkins AS c ON (c.ticket_id = t.id) AND (c.recurrence_number = ?)
            WHERE " . $where['sql'] . "
            GROUP BY 1",
        'params' => array_merge(array((int) $pick['recurrence_number']), $where['params']),
    );
}

/**
 * The order number a search text is: "1001", "#1001" or "Order #1001", as
 * the screen writes it. Pure.
 *
 * @param string $text
 * @return int 0 when it is none
 */
function pg_check_in_search_order_number($text)
{
    return (preg_match('/^(?:\D*#\s*)?(\d{1,18})$/u', trim((string) $text), $match) === 1) ? (int) $match[1] : 0;
}

/**
 * The digits a phone number is looked for by: its national part
 * (pg_phone_search_national()), of which the last ten digits are enough, so
 * a calling code typed without its + (442079460958) does no harm. Pure.
 *
 * @param string $text
 * @return string '' when the text is not a phone number (seven digits or
 *                more, and no letters)
 */
function pg_check_in_search_phone($text)
{
    return substr(pg_phone_search_national($text), -10);
}

// The dates the pick list holds at most.
define('PG_CHECK_IN_PICKS_CAP', 500);

// The events the pick list reads with one query.
define('PG_CHECK_IN_EVENTS_PART', 200);

/**
 * The query of the event dates that hold tickets, each with what its day and
 * hour are counted from. No cap here: which dates are over is known only once
 * they are counted (pg_check_in_picks_nearest()). Pure.
 *
 * @return string
 */
function pg_check_in_picks_groups_sql()
{
    return "SELECT sold.calendar_event_id, sold.recurrence_number, calendar_events.start_time, calendar_events.end_time,
            calendar_events.recurrence, calendar_events.separate_reservations, calendar_events.recurrence_type,
            calendar_events.recurrence_month_type, calendar_events.recurrence_day_sun, calendar_events.recurrence_day_mon,
            calendar_events.recurrence_day_tue, calendar_events.recurrence_day_wed, calendar_events.recurrence_day_thu,
            calendar_events.recurrence_day_fri, calendar_events.recurrence_day_sat
        FROM (
            SELECT DISTINCT calendar_event_id, recurrence_number
            FROM event_tickets
            WHERE (calendar_event_id > 0) AND (state <> 'void')
        ) AS sold
        INNER JOIN calendar_events ON calendar_events.id = sold.calendar_event_id
        ORDER BY sold.calendar_event_id, sold.recurrence_number";
}

/**
 * The dates that hold tickets and are not over since more than a day, the
 * nearest first and 500 at most. A museum with an entry every half hour sells
 * more dates than that at once, and today's must be among those kept. A
 * series whose dates share their places is one row and always kept: its dates
 * are read later. Pure.
 *
 * @param array $rows  pg_check_in_picks_groups_sql(), by event and date
 * @param int   $since a date that ended before this is left out
 * @param int   $cap
 * @return array the rows kept
 */
function pg_check_in_picks_nearest(array $rows, $since, $cap = PG_CHECK_IN_PICKS_CAP)
{
    $kept = array();
    $before = array('event' => 0, 'number' => 0, 'date' => '');

    foreach ($rows as $i => $row) {
        $event_id = (int) $row['calendar_event_id'];
        $number = (int) $row['recurrence_number'];
        $repeats = ((int) $row['recurrence'] === 1) && in_array((string) $row['recurrence_type'], array('day', 'week', 'month', 'year'), true);

        if ($repeats && ((int) $row['separate_reservations'] !== 1)) {
            $kept[] = array('start' => 0, 'order' => $i, 'row' => $row);
            continue;
        }

        $date = substr((string) $row['start_time'], 0, 10);

        if ($repeats && ($number > 0)) {
            $days = array();

            foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
                $days[$day] = $row['recurrence_day_' . $day];
            }

            // Days are counted one by one, so a daily event goes on from the
            // date before instead of from its first day each time.
            $on = ($row['recurrence_type'] === 'day') && ($before['event'] === $event_id) && ($before['number'] <= $number);
            $date = pg_calendar_occurrence_date($on ? $before['date'] : $date, $row['recurrence_type'], $row['recurrence_month_type'], $days, $on ? $number - $before['number'] : $number);
        }

        $before = array('event' => $event_id, 'number' => $repeats ? $number : 0, 'date' => $date);
        list($start, $end) = pg_calendar_occurrence_window($date, $row['start_time'], $row['end_time']);

        if ($end >= (int) $since) {
            $kept[] = array('start' => $start, 'order' => $i, 'row' => $row);
        }
    }

    usort($kept, function ($a, $b) {
        return ($a['start'] - $b['start']) ?: ($a['order'] - $b['order']);
    });

    return array_column(array_slice($kept, 0, max(0, (int) $cap)), 'row');
}

/**
 * The first of a series' dates that has not ended before a moment: its
 * dates follow each other, so it is found by halving, reading a few dates
 * of a long series rather than every one. Pure; the end of a date is
 * handed in.
 *
 * @param int[]    $numbers the series' dates, in order
 * @param callable $end_of  function (int $number): int, the date's end
 *                          (0 when it cannot be read)
 * @param int      $since
 * @return int the index in $numbers, count($numbers) when all have ended
 */
function pg_check_in_series_first_open(array $numbers, $end_of, $since)
{
    $numbers = array_values($numbers);
    $low = 0;
    $high = count($numbers);

    while ($low < $high) {
        $middle = intdiv($low + $high, 2);

        if ((int) call_user_func($end_of, (int) $numbers[$middle]) < (int) $since) {
            $low = $middle + 1;
        } else {
            $high = $middle;
        }
    }

    return $low;
}

/**
 * Whether an event's date is over. One with no end time shown, or an all-day
 * one, runs until six in the morning after its last day. Pure.
 *
 * @param array $event get_calendar_event() of the date
 * @param int   $now
 * @return bool
 */
function pg_check_in_date_ended(array $event, $now)
{
    $end = pg_check_in_date_ends($event);

    return ($end !== 0) && ($end < (int) $now);
}

/**
 * When an event's date is over, as pg_check_in_date_ended() reads it. Pure.
 *
 * @param array $event end_date_and_time, all_day, show_end_time
 * @return int 0 when its end cannot be read
 */
function pg_check_in_date_ends(array $event)
{
    $end = (int) strtotime((string) ($event['end_date_and_time'] ?? ''));

    if ($end && (!empty($event['all_day']) || empty($event['show_end_time']))) {
        $end = (int) strtotime(date('Y-m-d', $end) . ' +1 day 06:00');
    }

    return $end;
}

/**
 * Whether nobody is checked in on a pick any more: a date taken off the
 * calendar, one of a series too.
 *
 * @param array $pick
 * @return bool
 */
function pg_check_in_pick_closed(array $pick)
{
    if ($pick['kind'] !== 'event') {
        return false;
    }

    $series = pg_event_ticket_series((int) $pick['event_id']);

    return (($series !== null) && !in_array((int) $pick['recurrence_number'], $series['dates'], true))
        || pg_calendar_event_date_gone_now((int) $pick['event_id'], (int) $pick['recurrence_number']);
}

/**
 * The dates to pick from, by their start; those that are over come last, so
 * a series' first day does not stand above today. Pure.
 *
 * @param array $rows start, ended
 * @return array
 */
function pg_check_in_picks_sorted(array $rows)
{
    usort($rows, function ($a, $b) {
        if ($a['ended'] !== $b['ended']) {
            return $a['ended'] ? 1 : -1;
        }

        return strcmp($a['start'], $b['start']);
    });

    return $rows;
}

/**
 * What the pick list needs of its events, read together: three queries for
 * each part of ids, however many dates the events have.
 *
 * @param int[]         $event_ids
 * @param callable|null $read pg_check_in_rows() by default
 * @return array event id => the event as get_calendar_event() names its
 *               fields, with removed (its dates off the calendar, as
 *               numbers). No show_end_time, as there: "Ended" then comes at
 *               the same hour in the list and in the door's answers.
 */
function pg_check_in_events_read(array $event_ids, $read = null)
{
    $read = ($read === null) ? 'pg_check_in_rows' : $read;
    $events = array();

    foreach (array_chunk(array_values($event_ids), PG_CHECK_IN_EVENTS_PART) as $ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rooms = array();

        foreach (call_user_func($read, "SELECT places.calendar_event_id, calendar_event_locations.name
            FROM calendar_events_calendar_event_locations_xref AS places
            INNER JOIN calendar_event_locations ON calendar_event_locations.id = places.calendar_event_location_id
            WHERE places.calendar_event_id IN (" . $marks . ")
            ORDER BY calendar_event_locations.name", $ids) as $row) {
            $rooms[(int) $row['calendar_event_id']][] = $row['name'];
        }

        foreach (call_user_func($read, "SELECT id, name, location, all_day, start_time, end_time, recurrence,
                recurrence_number AS total_recurrence_number, separate_reservations, recurrence_type, recurrence_month_type,
                recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu,
                recurrence_day_fri, recurrence_day_sat
            FROM calendar_events
            WHERE id IN (" . $marks . ")", $ids) as $row) {
            $event_id = (int) $row['id'];

            // An unknown repeat type is no repeat, as get_calendar_event() has it.
            if (!in_array((string) $row['recurrence_type'], array('day', 'week', 'month', 'year'), true)) {
                $row['recurrence'] = 0;
            }

            $row['location'] = pg_calendar_event_place($rooms[$event_id] ?? array(), $row['location']);
            $events[$event_id] = $row + array('removed' => array());
        }

        foreach (call_user_func($read, "SELECT calendar_event_id, recurrence_number
            FROM calendar_event_exceptions
            WHERE calendar_event_id IN (" . $marks . ")", $ids) as $row) {
            if (isset($events[(int) $row['calendar_event_id']])) {
                $events[(int) $row['calendar_event_id']]['removed'][] = (int) $row['recurrence_number'];
            }
        }
    }

    return $events;
}

/**
 * The day an event's date falls on. A daily event's days are counted one by
 * one, so each is kept and the next goes on from the last one counted. Pure.
 *
 * @param array $event  a row of pg_check_in_events_read()
 * @param int   $number
 * @param array $days   the days counted so far, for this event only
 * @return string YYYY-MM-DD
 */
function pg_check_in_event_day(array $event, $number, array &$days)
{
    $first = substr((string) $event['start_time'], 0, 10);
    $chosen = array();

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
        $chosen[$day] = $event['recurrence_day_' . $day];
    }

    if ($event['recurrence_type'] !== 'day') {
        return pg_calendar_occurrence_date($first, $event['recurrence_type'], $event['recurrence_month_type'], $chosen, $number);
    }

    if (!$days) {
        $days[] = $first;
    }

    for ($i = count($days); $i <= $number; $i++) {
        $days[] = pg_calendar_occurrence_date($days[$i - 1], 'day', $event['recurrence_month_type'], $chosen, 1);
    }

    return $days[$number];
}

/**
 * One date of an event: the event with the date's own start and end, as
 * get_calendar_event() gives them. Pure.
 *
 * @param array $event  a row of pg_check_in_events_read()
 * @param int   $number
 * @param array $days   pg_check_in_event_day()
 * @return array the event with start_date_and_time, end_date_and_time
 */
function pg_check_in_event_on(array $event, $number, array &$days)
{
    $event['start_date_and_time'] = $event['start_time'];
    $event['end_date_and_time'] = $event['end_time'];

    if (((int) $event['recurrence'] === 1) && ((int) $number > 0)) {
        $day = pg_check_in_event_day($event, (int) $number, $days);
        list(, $end) = pg_calendar_occurrence_window($day, $event['start_time'], $event['end_time']);
        $event['start_date_and_time'] = $day . substr((string) $event['start_time'], 10);
        $event['end_date_and_time'] = date('Y-m-d H:i:s', $end);
    }

    return $event;
}

/**
 * The dates of the pick list, from the dates that hold tickets: one that is
 * no longer on the calendar left out, a series ticket's date 0 opened into
 * the dates of its series until a day after each one's end.
 *
 * @param array $groups       pg_check_in_picks_nearest()
 * @param array $events       pg_check_in_events_read(), only those the user
 *                            may check in
 * @param int   $now
 * @param bool  $series_ready whether series entries can be kept
 *                            (pg_event_ticket_checkins_ready())
 * @return array rows of value, label, detail, start, ended
 */
function pg_check_in_picks_dated(array $groups, array $events, $now, $series_ready)
{
    $dated = array();
    $days = array();

    // The ticket kinds of all the dates are read at once.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    pg_event_ticket_kinds_prime(array_column($groups, 'calendar_event_id'));

    foreach ($groups as $group) {
        $event_id = (int) $group['calendar_event_id'];
        $group_number = (int) $group['recurrence_number'];
        $event = $events[$event_id] ?? null;

        if (($event === null) || pg_calendar_event_date_gone($event, $group_number, $event['removed'])) {
            continue;
        }

        $days[$event_id] = $days[$event_id] ?? array();
        $numbers = array($group_number);
        $open = 0;

        // A series ticket is good on each date of its series: every date is
        // a pick until a day after its own end.
        if ($series_ready && ($group_number === 0) && pg_event_ticket_is_series($event)) {
            $numbers = pg_event_ticket_series_numbers($event['total_recurrence_number'], $event['removed']);
            $first = pg_check_in_series_first_open($numbers, function ($number) use ($event, $event_id, &$days) {
                return (int) strtotime(pg_check_in_event_on($event, $number, $days[$event_id])['end_date_and_time']);
            }, $now - 86400);
            $numbers = array_slice($numbers, $first);
        }

        foreach ($numbers as $number) {
            $value = pg_check_in_pick_value(array('kind' => 'event', 'event_id' => $event_id, 'recurrence_number' => $number));

            if (isset($dated[$value])) {
                continue;
            }

            $date = pg_check_in_event_on($event, $number, $days[$event_id]);

            if (strtotime((string) $date['end_date_and_time']) < $now - 86400) {
                continue;
            }

            $dated[$value] = array(
                'value'  => $value,
                'label'  => (string) $date['name'],
                'detail' => trim(pg_check_in_event_date($date) . (((string) $date['location'] !== '') ? ' · ' . pg_text_without_tags($date['location']) : '')),
                'start'  => (string) $date['start_date_and_time'],
                'ended'  => pg_check_in_date_ended($date, $now),
            );

            if (++$open >= PG_CHECK_IN_SERIES_PICKS) {
                break;
            }
        }
    }

    return array_values($dated);
}

/**
 * The event dates and products a user may check tickets in for, from the
 * tickets sold: an event's date with its name, date and place, a product
 * with its name. An event that ended more than a day ago is left out, and so
 * is a date that is no longer on the calendar. First of all stands the whole
 * of today, when an entry begins today. The rights and the events are read
 * together (pg_check_in_day_allowed(), pg_check_in_events_read()), so the
 * number of queries does not grow with the dates.
 *
 * @param array $user id, role, manage_calendars, manage_ecommerce
 * @return array rows of value, label, detail
 */
function pg_check_in_picks(array $user)
{
    $now = time();
    $today = pg_check_in_day_pick(date('Y-m-d', $now), $user);
    $picks = ($today === null) ? array() : array($today);
    $groups = pg_check_in_picks_nearest(pg_check_in_rows(pg_check_in_picks_groups_sql(), array()), $now - 86400);
    $event_ids = array_values(array_unique(array_map('intval', array_column($groups, 'calendar_event_id'))));
    $allowed = array();

    foreach (array_chunk($event_ids, PG_CHECK_IN_EVENTS_PART) as $ids) {
        $allowed = array_merge($allowed, pg_check_in_day_allowed($user, $ids));
    }

    $dated = pg_check_in_picks_dated($groups, pg_check_in_events_read($allowed), $now, pg_event_ticket_checkins_ready());

    foreach (pg_check_in_picks_sorted($dated) as $row) {
        if ($row['ended']) {
            $row['detail'] .= ' · ' . lang('Ended');
        }

        unset($row['start'], $row['ended']);
        $picks[] = $row;
    }

    if (pg_check_in_allowed(0, $user, null)) {
        $products = pg_check_in_rows(
            "SELECT t.product_id, products.short_description, products.name
            FROM event_tickets AS t
            LEFT JOIN products ON products.id = t.product_id
            WHERE (t.calendar_event_id = 0) AND (t.product_id > 0) AND (t.state <> 'void')
            GROUP BY t.product_id, products.short_description, products.name
            ORDER BY products.short_description
            LIMIT 200", array());

        foreach ($products as $row) {
            $picks[] = array(
                'value'  => pg_check_in_pick_value(array('kind' => 'product', 'event_id' => 0, 'recurrence_number' => 0, 'product_id' => (int) $row['product_id'])),
                'label'  => pg_check_in_product_label($row),
                'detail' => lang('Ticket product'),
            );
        }
    }

    return $picks;
}

/**
 * An answer's line: its parts that are not empty, joined by a middle dot.
 * An empty name left "· ·" in the line, and trim() with the dot in its
 * character list cut bytes, so a name ending in Greek η or Cyrillic з lost
 * half a letter and the answer's JSON failed. Pure.
 *
 * @param string[] $parts
 * @return string
 */
function pg_check_in_detail_join(array $parts)
{
    $kept = array();

    foreach ($parts as $part) {
        $part = trim((string) $part);

        if ($part !== '') {
            $kept[] = $part;
        }
    }

    return implode(' · ', $kept);
}

/**
 * The words an answer is shown with: a title, a line under it and a tone.
 *
 * @param string     $answer pg_check_in_answer()
 * @param array|null $ticket the row with guest_name, and its kind where the
 *                           event sells several (pg_check_in_with_kinds())
 * @param string     $for    for another event: the event or product the
 *                           ticket is for
 * @return array pill, title, detail, tone; an answer that names the guest
 *               has awaiting too (pg_check_in_awaiting_text())
 */
function pg_check_in_answer_text($answer, $ticket, $for = '')
{
    $name = is_array($ticket) ? (string) ($ticket['guest_name'] ?? '') : '';
    $of = is_array($ticket) ? pg_check_in_detail_join(array($ticket['kind'] ?? '', pg_check_in_ticket_of($ticket))) : '';
    $order = is_array($ticket) ? lang(array('string' => 'Order #{var:1}', 'vars' => array((string) ($ticket['order_number'] ?? '')))) : '';

    $awaiting = pg_check_in_awaiting_text($ticket);

    switch ($answer) {
        case 'valid':
            return array('pill' => lang('Checked in'), 'title' => lang('Valid ticket'), 'detail' => pg_check_in_detail_join(array($name, $of, $order)), 'tone' => 'teal', 'awaiting' => $awaiting);

        case 'used':
            return array(
                'pill'   => lang('Used'),
                'title'  => lang('Already checked in'),
                'detail' => pg_check_in_detail_join(array($name, $of, pg_check_in_used_text($ticket))),
                'tone'   => 'amber',
                'awaiting' => $awaiting,
            );

        case 'other':
            return array('pill' => lang('Other event'), 'title' => lang('Ticket for another event or date'), 'detail' => pg_check_in_detail_join(array($for, $name, $order)), 'tone' => 'rose', 'awaiting' => $awaiting);

        case 'void':
            return array('pill' => lang('Voided'), 'title' => lang('Void ticket'), 'detail' => trim(pg_check_in_void_text($ticket) . ' ' . $order), 'tone' => 'rose');

        case 'failed':
            return array('pill' => lang('Not checked in'), 'title' => lang('The ticket could not be checked in'), 'detail' => lang('Scan it again.'), 'tone' => 'rose');

        case 'denied':
            return array('pill' => lang('Not allowed'), 'title' => lang('You may not check in this ticket'), 'detail' => lang('Its event or product is not one you manage.'), 'tone' => 'rose');
    }

    return array('pill' => lang('Unknown'), 'title' => lang('Unknown code'), 'detail' => lang('No ticket has this code. Check it and type it again.'), 'tone' => 'rose');
}

/**
 * An event date's start in the panel's language, day and month names
 * translated (get_absolute_time()), on the site's clock as the event page and
 * the ticket have it.
 *
 * @param array $event get_calendar_event()
 * @return string
 */
function pg_check_in_event_date(array $event)
{
    $start = strtotime((string) ($event['start_date_and_time'] ?? ''));

    if (!$start) {
        return '';
    }

    return trim(strip_tags((string) get_absolute_time(array('timestamp' => $start, 'size' => 'long', 'timezone_type' => 'site'))));
}

/**
 * The dates a wrong-event answer names a ticket by: a series ticket's first
 * and last date of its series (its own date 0 may be past or removed), any
 * other ticket's own date. Pure.
 *
 * @param array      $ticket recurrence_number
 * @param array|null $series pg_event_ticket_series() of a series ticket's
 *                           event, null for any other ticket
 * @return int[]
 */
function pg_check_in_ticket_for_dates(array $ticket, $series)
{
    $dates = (is_array($series) && !empty($series['dates'])) ? array_values(array_map('intval', $series['dates'])) : array();

    if (!$dates) {
        return array((int) ($ticket['recurrence_number'] ?? 0));
    }

    return array_values(array_unique(array($dates[0], $dates[count($dates) - 1])));
}

/**
 * What a ticket is for, as a wrong-event answer names it: the event's name
 * and date (a series ticket's first and last date), or the product's name.
 *
 * @param array $ticket
 * @return string
 */
function pg_check_in_ticket_for(array $ticket)
{
    $event_id = (int) ($ticket['calendar_event_id'] ?? 0);

    if ($event_id > 0) {
        if (!function_exists('get_calendar_event')) {
            return '';
        }

        $series = pg_event_ticket_row_is_series($ticket) ? pg_event_ticket_series($event_id) : null;
        $name = '';
        $when = array();

        foreach (pg_check_in_ticket_for_dates($ticket, $series) as $number) {
            $event = get_calendar_event($event_id, $number);

            if (is_array($event)) {
                $name = (string) $event['name'];
                $when[] = pg_check_in_event_date($event);
            }
        }

        return trim($name . ', ' . implode(' – ', array_filter($when)), ', ');
    }

    return pg_check_in_product_label(db_item("SELECT short_description, name FROM products WHERE id = '" . (int) ($ticket['product_id'] ?? 0) . "'"));
}

/**
 * A ticket product as the screen names it: its short description, else its
 * name. Pure.
 *
 * @param array|null $product short_description, name; null when it is gone
 * @return string
 */
function pg_check_in_product_label($product)
{
    if (!is_array($product)) {
        return '';
    }

    $label = trim((string) ($product['short_description'] ?? ''));

    return ($label !== '') ? $label : trim((string) ($product['name'] ?? ''));
}
