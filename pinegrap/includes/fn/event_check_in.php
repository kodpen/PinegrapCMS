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
 * screen counts checked in against sold for the pick, finds a guest by
 * name when the code is missing, and lets a manager undo a check-in.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');

/** The most rows a name search answers. */
define('PG_CHECK_IN_SEARCH_LIMIT', 30);

/** The most dates of one series the pick list holds, the soonest first. */
define('PG_CHECK_IN_SERIES_PICKS', 60);

/**
 * Reads a pick as the screen posts it: "e-<event>-<date number>" for an
 * event's date, "p-<product>" for a ticket product. Pure.
 *
 * @param mixed $value
 * @return array|null kind (event or product), event_id, recurrence_number,
 *                    product_id; null when it is not a pick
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
    return ($pick['kind'] === 'event')
        ? 'e-' . (int) $pick['event_id'] . '-' . (int) $pick['recurrence_number']
        : 'p-' . (int) $pick['product_id'];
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

    if ($pick['kind'] === 'event') {
        if ($event_id !== (int) $pick['event_id']) {
            return false;
        }

        if (isset($ticket['series_dates']) && is_array($ticket['series_dates'])) {
            return in_array((int) $pick['recurrence_number'], array_map('intval', $ticket['series_dates']), true);
        }

        return (int) ($ticket['recurrence_number'] ?? 0) === (int) $pick['recurrence_number'];
    }

    return ($event_id === 0) && ((int) ($ticket['product_id'] ?? 0) === (int) $pick['product_id']);
}

/**
 * Whether a user may check in a ticket or work on a pick: an event's for
 * whoever may manage that calendar, a product's for whoever manages
 * commerce. Pure; the calendar check is handed in.
 *
 * @param int      $event_id       0 for a product's ticket
 * @param array    $user           role, manage_ecommerce, manage_calendars
 * @param callable $event_access   function (int $event_id): bool, the
 *                                 calendar right on that event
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
    return (is_array($ticket) && isset($ticket['series_date']) && ($pick['kind'] === 'event'))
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

    $date = (is_array($pick) && ($pick['kind'] === 'event')) ? (int) $pick['recurrence_number'] : null;
    $entries = array();

    if ($date !== null) {
        foreach (pg_event_ticket_checkins(array_values($series), $date) as $entry) {
            $entries[(int) $entry['ticket_id']] = $entry;
        }
    }

    foreach ($series as $i => $id) {
        $event_id = (int) $tickets[$i]['calendar_event_id'];
        $same = ($date !== null) && ((int) $pick['event_id'] === $event_id);

        $tickets[$i] = pg_check_in_series_state($tickets[$i], pg_event_ticket_series($event_id)['dates'], $same ? $date : null, $entries[$id] ?? null);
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
 * @param array $buyer billing_first_name, billing_last_name
 * @return string
 */
function pg_check_in_guest_name(array $form, array $buyer)
{
    $name = trim(trim((string) ($form['first_name'] ?? '')) . ' ' . trim((string) ($form['last_name'] ?? '')));

    if ($name !== '') {
        return $name;
    }

    return trim(trim((string) ($buyer['billing_first_name'] ?? '')) . ' ' . trim((string) ($buyer['billing_last_name'] ?? '')));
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
    if ($pick['kind'] === 'event') {
        return array('sql' => '(t.calendar_event_id = ?) AND (t.recurrence_number = ?)',
            'params' => array((int) $pick['event_id'], $series ? 0 : (int) $pick['recurrence_number']));
    }

    return array('sql' => '(t.calendar_event_id = 0) AND (t.product_id = ?)', 'params' => array((int) $pick['product_id']));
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

/** The columns a ticket is read with, its order's and its checker's. */
define('PG_CHECK_IN_TICKET_COLUMNS', "t.id, t.order_id, t.order_item_id, t.unit, t.product_id, t.calendar_event_id,
    t.recurrence_number, t.state, t.used_at, t.used_by, orders.order_number, orders.status AS order_status, orders.billing_first_name,
    orders.billing_last_name, user.user_username AS used_by_name,
    (SELECT COUNT(*) FROM event_tickets AS s WHERE s.order_item_id = t.order_item_id) AS line_tickets");

/**
 * Whether a pick is a date of a series: an event that gives series
 * tickets, on one of its dates.
 *
 * @param array $pick
 * @return bool
 */
function pg_check_in_pick_is_series(array $pick)
{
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
        "SELECT " . PG_CHECK_IN_TICKET_COLUMNS . "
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
        $ids = array_keys($line_ids);
        $rows = pg_check_in_rows(
            "SELECT form_data.order_item_id, form_data.quantity_number, form_data.name, form_data.data, form_fields.contact_field
            FROM form_data
            LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
            WHERE form_data.order_item_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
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
 *                         billing_last_name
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
 * The pick's tickets a guest without a code is found by: name, phone or
 * order number; void tickets left out. One row more than the screen shows
 * (PG_CHECK_IN_SEARCH_LIMIT) tells it that there are more.
 *
 * @param array  $pick
 * @param string $text
 * @return array
 */
function pg_check_in_search(array $pick, $text)
{
    $text = trim((string) $text);

    if (mb_strlen($text) < 2) {
        return array();
    }

    $search = pg_check_in_search_sql($pick, $text, pg_check_in_pick_is_series($pick));

    return pg_check_in_series_overlay(pg_check_in_with_names(pg_check_in_rows($search['sql'], $search['params'])), $pick);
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
 * The digits a phone number is looked for by: without its separators, the
 * leading zeros and what stands before the last ten digits, so "0532 …",
 * "532 …" and "+90 532 …" are one number. Pure.
 *
 * @param string $text
 * @return string '' when the text is not a phone number (seven digits or
 *                more, and no letters)
 */
function pg_check_in_search_phone($text)
{
    if (preg_match('/^[\d\s()+.\/\-]+$/u', (string) $text) !== 1) {
        return '';
    }

    $digits = ltrim(preg_replace('/\D+/', '', (string) $text), '0');

    return (strlen($digits) >= 7) ? substr($digits, -10) : '';
}

/**
 * A phone column without its separators. Pure.
 *
 * @param string $column
 * @return string
 */
function pg_check_in_phone_column($column)
{
    foreach (array(' ', '-', '(', ')', '.', '/') as $separator) {
        $column = "REPLACE(" . $column . ", '" . $separator . "', '')";
    }

    return $column;
}

/**
 * The guest search's statement and values. A name: every word of it in the
 * buyer's name, or every word in the unit's product form, read by the
 * tickets page's rule (the contact's name fields, or a field named for the
 * guest, PG_EVENT_TICKET_GUEST_FIELD_PATTERN); first and last name are two
 * rows there, so each word is looked for on its own. A phone: the buyer's
 * or the one on the unit's form. An order number. Pure but for asking the
 * panel's language when $turkish is null.
 *
 * @param array       $pick
 * @param string      $text    the trimmed search text
 * @param bool        $series  the pick is a date of a series
 * @param string|null $turkish pg_list_search_where()'s
 * @return array sql, params
 */
function pg_check_in_search_sql(array $pick, $text = '', $series = false, $turkish = null)
{
    $text = mb_substr((string) $text, 0, 100);
    $words = array_slice(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: array($text), 0, 6);
    $order_number = pg_check_in_search_order_number($text);
    $phone = pg_check_in_search_phone($text);
    $where = pg_check_in_pick_where($pick, $series);
    $form = "EXISTS (
                    SELECT 1 FROM form_data
                    LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
                    WHERE
                        (form_data.order_item_id = t.order_item_id)
                        AND (form_data.quantity_number = t.unit)
                        AND ";

    $buyer = pg_list_search_where($words, array("CONCAT_WS(' ', orders.billing_first_name, orders.billing_last_name)"), array(), $turkish);
    $found = array($buyer['sql']);
    $params = $buyer['params'];
    $guest = array();

    foreach ($words as $word) {
        $match = pg_list_search_where(array($word), array('form_data.data'), array(), $turkish);
        $guest[] = $form . "((form_fields.contact_field IN ('first_name', 'last_name')) OR (LOWER(form_data.name) REGEXP ?))
                        AND " . $match['sql'] . ')';
        $params = array_merge($params, array(PG_EVENT_TICKET_GUEST_FIELD_PATTERN), $match['params']);
    }

    $found[] = '(' . implode(' AND ', $guest) . ')';

    if ($order_number > 0) {
        $found[] = '(orders.order_number = ?)';
        $params[] = $order_number;
    }

    if ($phone !== '') {
        $found[] = '(' . pg_check_in_phone_column('orders.billing_phone_number') . ' LIKE ?)';
        $found[] = $form . "(form_fields.contact_field IN ('mobile_phone', 'business_phone', 'home_phone'))
                        AND (" . pg_check_in_phone_column('form_data.data') . ' LIKE ?))';
        array_push($params, '%' . $phone . '%', '%' . $phone . '%');
    }

    return array(
        'sql'    => "SELECT " . PG_CHECK_IN_TICKET_COLUMNS . "
        FROM event_tickets AS t
        LEFT JOIN orders ON orders.id = t.order_id
        LEFT JOIN user ON user.user_id = t.used_by
        WHERE
            " . $where['sql'] . "
            AND (t.state <> 'void')
            AND (
                " . implode("
                OR ", $found) . ")
        ORDER BY orders.billing_last_name, orders.billing_first_name, t.order_item_id, t.unit
        LIMIT " . (PG_CHECK_IN_SEARCH_LIMIT + 1),
        'params' => array_merge($where['params'], $params),
    );
}

/**
 * The query of the event dates that hold tickets, 500 at most. The dates
 * whose tickets were sold last come first: the ended ones are dropped only
 * after the cap, so without an order the oldest dates filled it and a new
 * event never reached the pick list. Pure.
 *
 * @return string
 */
function pg_check_in_picks_groups_sql()
{
    return "SELECT calendar_event_id, recurrence_number
        FROM event_tickets
        WHERE (calendar_event_id > 0) AND (state <> 'void')
        GROUP BY calendar_event_id, recurrence_number
        ORDER BY MAX(id) DESC
        LIMIT 500";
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
    $end = strtotime((string) ($event['end_date_and_time'] ?? ''));

    if (!$end) {
        return false;
    }

    if (!empty($event['all_day']) || empty($event['show_end_time'])) {
        $end = strtotime(date('Y-m-d', $end) . ' +1 day 06:00');
    }

    return $end < (int) $now;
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
 * The event dates and products a user may check tickets in for, from the
 * tickets sold: an event's date with its name, date and place, a product
 * with its name. An event that ended more than a day ago is left out, and so
 * is a date that is no longer on the calendar.
 *
 * @param array    $user
 * @param callable $event_access function (int $event_id): bool
 * @return array rows of value, label, detail
 */
function pg_check_in_picks(array $user, $event_access)
{
    $picks = array();
    $dated = array();

    $groups = pg_check_in_rows(pg_check_in_picks_groups_sql(), array());

    foreach ($groups as $group) {
        $event_id = (int) $group['calendar_event_id'];

        if (!pg_check_in_allowed($event_id, $user, $event_access) || !function_exists('get_calendar_event')) {
            continue;
        }

        if (pg_calendar_event_date_gone_now($event_id, (int) $group['recurrence_number'])) {
            continue;
        }

        // A series ticket is good on each date of its series: every date is
        // a pick until a day after its own end.
        $series = ((int) $group['recurrence_number'] === 0) ? pg_event_ticket_series($event_id) : null;
        $numbers = array((int) $group['recurrence_number']);
        $open = 0;

        if ($series !== null) {
            $first = pg_check_in_series_first_open($series['dates'], function ($number) use ($event_id) {
                $date = get_calendar_event($event_id, $number);

                return is_array($date) ? (int) strtotime((string) $date['end_date_and_time']) : 0;
            }, time() - 86400);
            $numbers = array_slice($series['dates'], $first);
        }

        foreach ($numbers as $number) {
            $event = get_calendar_event($event_id, $number);
            $value = pg_check_in_pick_value(array('kind' => 'event', 'event_id' => $event_id, 'recurrence_number' => $number));

            if (isset($dated[$value]) || !is_array($event) || (strtotime((string) $event['end_date_and_time']) < time() - 86400)) {
                continue;
            }

            $dated[$value] = array(
                'value'  => $value,
                'label'  => (string) $event['name'],
                'detail' => trim(pg_check_in_event_date($event) . (((string) $event['location'] !== '') ? ' · ' . strip_tags((string) $event['location']) : '')),
                'start'  => (string) $event['start_date_and_time'],
                'ended'  => pg_check_in_date_ended($event, time()),
            );

            if (++$open >= PG_CHECK_IN_SERIES_PICKS) {
                break;
            }
        }
    }

    foreach (pg_check_in_picks_sorted(array_values($dated)) as $row) {
        if ($row['ended']) {
            $row['detail'] .= ' · ' . lang('Ended');
        }

        unset($row['start'], $row['ended']);
        $picks[] = $row;
    }

    if (pg_check_in_allowed(0, $user, $event_access)) {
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
 * @param array|null $ticket the row with guest_name
 * @param string     $for    for another event: the event or product the
 *                           ticket is for
 * @return array pill, title, detail, tone
 */
function pg_check_in_answer_text($answer, $ticket, $for = '')
{
    $name = is_array($ticket) ? (string) ($ticket['guest_name'] ?? '') : '';
    $of = is_array($ticket) ? lang(array('string' => 'ticket {var:1} of {var:2}', 'vars' => array((int) $ticket['unit'], max((int) $ticket['unit'], (int) ($ticket['line_tickets'] ?? 0))))) : '';
    $order = is_array($ticket) ? lang(array('string' => 'Order #{var:1}', 'vars' => array((string) ($ticket['order_number'] ?? '')))) : '';

    switch ($answer) {
        case 'valid':
            return array('pill' => lang('Checked in'), 'title' => lang('Valid ticket'), 'detail' => pg_check_in_detail_join(array($name, $of, $order)), 'tone' => 'teal');

        case 'used':
            $when = ((int) ($ticket['used_at'] ?? 0) > 0) ? strip_tags((string) get_absolute_time(array('timestamp' => (int) $ticket['used_at']))) : '';
            $by = (string) ($ticket['used_by_name'] ?? '');

            return array(
                'pill'   => lang('Used'),
                'title'  => lang('Already checked in'),
                'detail' => pg_check_in_detail_join(array($name, $of, ($by !== '')
                    ? lang(array('string' => 'checked in {var:1} by {var:2}', 'vars' => array($when, $by)))
                    : lang(array('string' => 'checked in {var:1}', 'vars' => array($when))))),
                'tone'   => 'amber',
            );

        case 'other':
            return array('pill' => lang('Other event'), 'title' => lang('Ticket for another event or date'), 'detail' => pg_check_in_detail_join(array($for, $name, $order)), 'tone' => 'rose');

        case 'void':
            // A refunded return voids its units while the order stands.
            $why = (is_array($ticket) && isset($ticket['order_status']) && ((string) $ticket['order_status'] !== 'cancelled'))
                ? lang('It was returned.')
                : lang('Its order was cancelled.');

            return array('pill' => lang('Voided'), 'title' => lang('Void ticket'), 'detail' => trim($why . ' ' . $order), 'tone' => 'rose');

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

/**
 * A ticket as the screen lists it after a name search.
 *
 * @param array $ticket
 * @return array
 */
function pg_check_in_ticket_out(array $ticket)
{
    return array(
        'id'     => (int) $ticket['id'],
        'name'   => (string) ($ticket['guest_name'] ?? ''),
        'of'     => lang(array('string' => 'ticket {var:1} of {var:2}', 'vars' => array((int) $ticket['unit'], max((int) $ticket['unit'], (int) ($ticket['line_tickets'] ?? 0))))),
        'order'  => lang(array('string' => 'Order #{var:1}', 'vars' => array((string) ($ticket['order_number'] ?? '')))),
        'state'  => (string) $ticket['state'],
    );
}
