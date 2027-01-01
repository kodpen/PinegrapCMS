<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one write path of a calendar event date's remaining places
 * (remaining_reservation_spots): an order taking them, a cancel or a
 * refunded return giving them back, a restore taking them again and Edit
 * Event setting them. A place that comes back goes first to the date's orders
 * that were sold without one (pg_reservation_cover_plan()). Every write runs under a named lock for the date, so
 * two first reservations at once cannot leave two rows; a date that already
 * has several rows is reduced to one. get_calendar_event() reads the rows.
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
 * Seconds a write waits for the date's lock before it goes on without it.
 */
define('PG_RESERVATION_SPOTS_LOCK_WAIT', 10);

/**
 * The name of a date's lock. GET_LOCK names belong to the whole database
 * server, so the database is part of the name; hashed, so a long database
 * name never passes the 64 characters a name may have. Pure.
 *
 * @param string $database
 * @param int    $event_id
 * @param int    $date     the recurrence number the places are counted on
 * @return string
 */
function pg_reservation_spots_lock_name($database, $event_id, $date)
{
    return 'pg_spots_' . md5((string) $database . ':' . (int) $event_id . ':' . max(0, (int) $date));
}

/**
 * The places a date with several rows keeps: the smaller of the recount
 * (initial places less what placed orders hold) and the smallest row, since
 * Edit Event may have set the places by hand, which no order line records.
 * Never more than any row, so the merge never sells a place twice. Pure.
 *
 * @param array    $rows    the rows' number_of_remaining_spots
 * @param int|null $recount null when it could not be counted
 * @return int
 */
function pg_reservation_spots_merged(array $rows, $recount)
{
    $value = min(array_map('intval', $rows));

    if ($recount !== null) {
        $value = min($value, (int) $recount);
    }

    return max(0, $value);
}

/**
 * The places that come back on sale when places are given back: a date never
 * has more places left than its event has. A date that already has more
 * (Edit Event sets any number) keeps its number. Pure.
 *
 * @param int $current  the places the date has left
 * @param int $quantity the places given back
 * @param int $most     the event's places, 0 for no bound
 * @return int
 */
function pg_reservation_spots_given($current, $quantity, $most)
{
    $quantity = max(0, (int) $quantity);

    return ((int) $most > 0) ? min($quantity, max(0, (int) $most - (int) $current)) : $quantity;
}

/**
 * The statements one write of a date runs, from the rows the date has now.
 * Pure.
 *
 * @param int      $event_id
 * @param int      $date
 * @param array    $rows     the date's number_of_remaining_spots, one a row
 * @param string   $mode     take (an order), give (a cancel or a refunded
 *                           return), retake (a restore), set (Edit Event)
 * @param int      $quantity the places moved, or the value set
 * @param int      $initial  the event's initial places
 * @param int|null $recount  for several rows: the places the orders leave after
 *                           the write (pg_reservation_spots_recount_sides())
 * @param int      $most     a give: the places the event has, which the places
 *                           left never pass (pg_reservation_spots_given()); 0
 *                           for no bound
 * @return array sql (statements in order), changed (whether the places move)
 */
function pg_reservation_spots_plan($event_id, $date, array $rows, $mode, $quantity, $initial, $recount, $most = 0)
{
    $event_id = (int) $event_id;
    $date = max(0, (int) $date);
    $quantity = max(0, (int) $quantity);
    $where = " WHERE (calendar_event_id = '" . $event_id . "') AND (recurrence_number = '" . $date . "')";
    $plan = array('sql' => array(), 'changed' => false);

    if (($event_id <= 0) || !in_array($mode, array('take', 'give', 'retake', 'set'), true)) {
        return $plan;
    }

    $current = null;

    if (count($rows) > 1) {
        $plan['sql'][] = "DELETE FROM remaining_reservation_spots" . $where;
        $current = pg_reservation_spots_merged($rows, null);
    } elseif (count($rows) === 1) {
        $current = (int) reset($rows);

        // One row: a relative statement, still right should the lock have
        // been missed.
        if ($mode === 'set') {
            $plan['sql'][] = "UPDATE remaining_reservation_spots SET number_of_remaining_spots = '" . $quantity . "'" . $where;
            $plan['changed'] = true;
        } elseif (($mode === 'give') && ($most > 0) && ($current + $quantity > $most)) {
            $given = pg_reservation_spots_given($current, $quantity, $most);

            if ($given > 0) {
                $plan['sql'][] = "UPDATE remaining_reservation_spots SET number_of_remaining_spots = number_of_remaining_spots + " . $given . $where;
                $plan['changed'] = true;
            }
        } elseif ($quantity > 0) {
            $plan['sql'][] = "UPDATE remaining_reservation_spots SET number_of_remaining_spots = "
                . (($mode === 'give') ? "number_of_remaining_spots + " . $quantity : "IF(number_of_remaining_spots > " . $quantity . ", number_of_remaining_spots - " . $quantity . ", 0)")
                . $where;
            $plan['changed'] = true;
        }

        return $plan;
    }

    // No row (a date nobody reserved has its initial places) or the rows
    // just deleted: one row with the value after the write.
    if ($current === null) {
        if ($mode === 'take') {
            $value = max(0, (int) $initial - $quantity);
        } elseif ($mode === 'set') {
            $value = $quantity;
        } else {
            return $plan;
        }
    } elseif ($mode === 'set') {
        $value = $quantity;
    } elseif ($mode === 'give') {
        $value = $current + pg_reservation_spots_given($current, $quantity, $most);
    } else {
        $value = max(0, $current - $quantity);
    }

    // The recount has the places moved in it, so it bounds the new value.
    if (($current !== null) && ($mode !== 'set')) {
        $value = pg_reservation_spots_merged(array($value), $recount);
    }

    $plan['sql'][] = "INSERT INTO remaining_reservation_spots (calendar_event_id, recurrence_number, number_of_remaining_spots)"
        . " VALUES ('" . $event_id . "', '" . $date . "', '" . $value . "')";
    $plan['changed'] = true;

    return $plan;
}

/**
 * The places a date had before a write: its row, a merge's value for several
 * rows, the event's initial places for a date nobody reserved yet. Pure.
 *
 * @param array    $rows    the date's number_of_remaining_spots, one a row
 * @param int      $initial the event's initial places
 * @param int|null $recount for several rows: the places the orders left before
 *                          the write (pg_reservation_spots_recount_sides())
 * @return int
 */
function pg_reservation_spots_had(array $rows, $initial, $recount)
{
    if (count($rows) > 1) {
        return pg_reservation_spots_merged($rows, $recount);
    }

    return max(0, $rows ? (int) reset($rows) : (int) $initial);
}

/**
 * The places an order's lines asked beyond what their dates had left. A
 * date's first line says what it had; the lines after it found less because
 * of that line. Dates with enough places count for nothing. Pure.
 *
 * @param array $takes in line order: array(event id, date, places asked,
 *                     places the date had before the line)
 * @return array asked, had: summed over the short dates, 0 and 0 for none
 */
function pg_reservation_spots_short(array $takes)
{
    $dates = array();

    foreach ($takes as $take) {
        $key = (int) $take[0] . ':' . (int) $take[1];

        if (!isset($dates[$key])) {
            $dates[$key] = array(0, max(0, (int) $take[3]));
        }

        $dates[$key][0] += max(0, (int) $take[2]);
    }

    $short = array('asked' => 0, 'had' => 0);

    foreach ($dates as $date) {
        if ($date[0] > $date[1]) {
            $short['asked'] += $date[0];
            $short['had'] += $date[1];
        }
    }

    return $short;
}

/**
 * The places a line gets of what its date has left: the smaller of the
 * places left and the places asked. Pure.
 *
 * @param int $had   the places the date had before the line
 * @param int $asked
 * @return int
 */
function pg_reservation_spots_taken($had, $asked)
{
    return max(0, min((int) $had, (int) $asked));
}

/**
 * The places one piece of an order line took. What the line recorded counts
 * before what its kind takes today, so a kind changed or taken off the event
 * after the sale moves no sold place: a line that got its places holds a
 * whole number a piece. Only a line that got fewer than it asked, or recorded
 * none, is read by its kind. A size kept on the line at the sale counts before
 * all of this: it tells a line that got too few places. Pure.
 *
 * @param mixed $taken  the line's places_taken, null for not recorded
 * @param int   $asked  the line's quantity
 * @param int   $places the places a piece of its kind takes now
 *                      (pg_event_ticket_piece_places())
 * @param mixed $sold   the places a piece took when it was sold, null for not
 *                      recorded
 * @return int
 */
function pg_reservation_piece_places($taken, $asked, $places = 1, $sold = null)
{
    if (($sold !== null) && ($sold !== '')) {
        return max(0, (int) $sold);
    }

    $taken = max(0, (int) $taken);
    $asked = max(0, (int) $asked);
    $places = max(0, (int) $places);

    if (($taken === 0) || ($asked === 0)) {
        return $places;
    }

    return ($taken % $asked === 0) ? (int) ($taken / $asked) : max($places, (int) ceil($taken / $asked));
}

/**
 * The places a refund or a cancel of an order line opens. The units given
 * back use up the places the line got first, so the places opened over all
 * its refunds and its cancel are the places taken; a unit that got no place
 * opens none. A cancel passes the units no refund took. Pure.
 *
 * @param mixed $taken  the line's places_taken: null for not recorded, which
 *                      counts as every place asked
 * @param int   $asked  the line's quantity
 * @param int   $before units refunded before
 * @param int   $units  units given back now
 * @param int   $places the places a piece of its kind takes
 * @param mixed $sold   the places a piece took when it was sold, null for not
 *                      recorded
 * @return int
 */
function pg_reservation_places_to_open($taken, $asked, $before, $units, $places = 1, $sold = null)
{
    $asked = max(0, (int) $asked);
    $before = min($asked, max(0, (int) $before));
    $after = min($asked, $before + max(0, (int) $units));
    $piece = pg_reservation_piece_places($taken, $asked, $places, $sold);
    $taken = (($taken === null) || ($taken === '')) ? ($asked * $piece) : max(0, (int) $taken);

    return min($after * $piece, $taken) - min($before * $piece, $taken);
}

/**
 * An order's reservation lines, each quantity set to the places a cancel
 * opens: what the line got less what its refunds opened
 * (pg_reservation_places_to_open()). Pure.
 *
 * @param array $lines    rows with order_item_id, quantity, places_taken,
 *                        piece_places and sold_places
 * @param array $refunded order item id => units (pg_event_tickets_refunded_units())
 * @return array
 */
function pg_reservation_lines_to_open(array $lines, array $refunded)
{
    foreach ($lines as $index => $line) {
        $asked = max(0, (int) ($line['quantity'] ?? 0));
        $before = (int) ($refunded[(int) ($line['order_item_id'] ?? 0)] ?? 0);
        $lines[$index]['quantity'] = pg_reservation_places_to_open($line['places_taken'] ?? null, $asked, $before, $asked - $before, $line['piece_places'] ?? 1, $line['sold_places'] ?? null);
    }

    return $lines;
}

/**
 * The select columns of what an order line got when it was sold:
 * places_taken, and sold_places, the places a piece took then
 * (order_items.piece_places; piece_places of a row is what its kind takes
 * now). Each is NULL before its step.
 *
 * @return string
 */
function pg_order_places_taken_column()
{
    return (pg_schema_has('order_items', 'places_taken') ? 'order_items.places_taken' : 'NULL AS places_taken')
        . ', ' . (pg_schema_has('order_items', 'piece_places') ? 'order_items.piece_places AS sold_places' : 'NULL AS sold_places');
}

/**
 * Whether an order line already has the places it got recorded.
 *
 * @param int $order_item_id
 * @return bool
 */
function pg_order_places_taken_recorded($order_item_id)
{
    if (((int) $order_item_id <= 0) || !pg_schema_has('order_items', 'places_taken')) {
        return false;
    }

    return (int) db_value("SELECT COUNT(*) FROM order_items WHERE (id = '" . (int) $order_item_id . "') AND (places_taken IS NOT NULL)") > 0;
}

/**
 * Keeps on an order line the places it has got so far, those its refunds
 * gave back included, so that places_taken less what the refunds opened is
 * always what the line holds (pg_reservation_places_to_open()).
 *
 * @param int      $order_item_id
 * @param int      $taken 0 when it got none
 * @param int|null $piece the places a piece takes, kept at the sale; null
 *                        leaves what the line has
 * @return bool whether it was written
 */
function pg_order_places_taken_record($order_item_id, $taken, $piece = null)
{
    if (((int) $order_item_id <= 0) || !pg_schema_has('order_items', 'places_taken')) {
        return false;
    }

    $size = (($piece !== null) && pg_schema_has('order_items', 'piece_places')) ? ', piece_places = ' . max(0, (int) $piece) : '';

    return (bool) db_q("UPDATE order_items SET places_taken = ?" . $size . " WHERE id = ?", array((string) max(0, (int) $taken), (string) (int) $order_item_id));
}

/**
 * The places order lines hold: what each got (every place asked when that is
 * not recorded) less what its refunds opened
 * (pg_reservation_places_to_open()). Pure.
 *
 * @param array $lines rows with quantity, places_taken, refunded (units),
 *                     piece_places and sold_places
 * @return int
 */
function pg_reservation_spots_held(array $lines)
{
    $held = 0;

    foreach ($lines as $line) {
        $asked = max(0, (int) $line['quantity']);
        $refunded = max(0, (int) $line['refunded']);
        $held += pg_reservation_places_to_open($line['places_taken'], $asked, $refunded, $asked - $refunded, $line['piece_places'] ?? 1, $line['sold_places'] ?? null);
    }

    return $held;
}

/**
 * The units refunds took of each reservation line of orders that noted a
 * refund by lines. Pure; the read of an order's units is handed in.
 *
 * @param array    $rows  the lines: id and order_id
 * @param callable $units function (int $order_id): array order item id => units
 * @return array order item id => units, 0 for a line no refund took from
 */
function pg_calendar_event_noted_lines(array $rows, $units)
{
    $orders = array();
    $noted = array();

    foreach ($rows as $row) {
        $order_id = (int) $row['order_id'];

        if (!isset($orders[$order_id])) {
            $orders[$order_id] = (array) call_user_func($units, $order_id);
        }

        $noted[(int) $row['id']] = (int) ($orders[$order_id][(int) $row['id']] ?? 0);
    }

    return $noted;
}

/**
 * The reservation lines of orders the order screen refunded by lines, each
 * with the units its refunds took, refunded returns among them
 * (pg_event_tickets_refunded_units()). Those refunds stand in the notes of
 * order_refunds, which SQL cannot read.
 *
 * @param string $of a condition on order_items: the lines asked about, ''
 *                   for every reservation line
 * @return array order item id => units
 */
function pg_calendar_event_noted_units($of = '')
{
    if (!pg_schema_has('order_refunds', 'notes')) {
        return array();
    }

    $result = db_q(
        "SELECT order_items.id, order_items.order_id
        FROM order_items
        WHERE
            (order_items.calendar_event_id > 0)" . (($of !== '') ? " AND (" . $of . ")" : "") . "
            AND (order_items.order_id IN (
                SELECT order_refunds.order_id
                FROM order_refunds
                WHERE (order_refunds.refund_type = 'refund') AND (order_refunds.notes LIKE '%lines:%')))");
    $rows = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }

    return pg_calendar_event_noted_lines($rows, 'pg_event_tickets_refunded_units');
}

/**
 * The SQL of the units refunds took of an order line: its own figure for a
 * line of an order that noted refunds by lines, the refunded returns for
 * every other. Pure.
 *
 * @param array  $noted   order item id => units (pg_calendar_event_noted_units())
 * @param string $returns the SQL of the units refunded returns took
 * @return string
 */
function pg_calendar_event_returned_case(array $noted, $returns)
{
    if (!$noted) {
        return $returns;
    }

    $case = '';

    foreach ($noted as $order_item_id => $units) {
        $case .= ' WHEN ' . (int) $order_item_id . ' THEN ' . max(0, (int) $units);
    }

    return '(CASE order_items.id' . $case . ' ELSE ' . $returns . ' END)';
}

/**
 * How many units of an order line its refunds took, as SQL: refunded returns
 * and the order screen's refunds by lines, a unit both name once. The one
 * read of it for every question about who still holds a place.
 *
 * @param string $of a condition on order_items that names the lines the
 *                   query asks about, so only their orders' notes are read
 * @return string
 */
function pg_calendar_event_returned_sql($of = '')
{
    $returns = !pg_returns_ready() ? '0' : "(SELECT COALESCE(SUM(order_return_items.quantity), 0)
            FROM order_return_items
            INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
            WHERE (order_return_items.order_item_id = order_items.id) AND (order_returns.refunded_at > 0))";

    return pg_calendar_event_returned_case(pg_calendar_event_noted_units($of), $returns);
}

/**
 * A date's places recounted from its orders: the initial places less the
 * places the date's lines in placed orders that are not cancelled hold.
 *
 * @param int $event_id
 * @param int $date
 * @param int $initial
 * @param int $order_item_id a line whose order is left out: its places are
 *                           about to be taken, 0 for none
 * @param int $order_id      an order counted as standing whatever its status:
 *                           a cancelled one about to be restored, 0 for none
 * @return int|null null when the lines could not be read
 */
function pg_reservation_spots_recount($event_id, $date, $initial, $order_item_id = 0, $order_id = 0)
{
    $refunded = pg_calendar_event_returned_sql("(order_items.calendar_event_id = '" . (int) $event_id . "') AND (order_items.recurrence_number = '" . max(0, (int) $date) . "')");

    $result = db_q(
        "SELECT order_items.calendar_event_id, order_items.product_id, order_items.quantity, " . pg_order_places_taken_column() . ", " . $refunded . " AS refunded
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.calendar_event_id = ?)
            AND (order_items.recurrence_number = ?)
            AND (order_items.order_id <> COALESCE((SELECT taking.order_id FROM order_items AS taking WHERE taking.id = ?), 0))
            AND ((orders.status NOT IN ('incomplete', 'cancelled')) OR (orders.id = ?))" . pg_order_item_active_sql(),
        array((string) (int) $event_id, (string) max(0, (int) $date), (string) (int) $order_item_id, (string) (int) $order_id));

    if (!$result) {
        return null;
    }

    $lines = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $lines[] = $row;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    return max(0, (int) $initial - pg_reservation_spots_held(pg_reservation_lines_with_places($lines)));
}

/**
 * The places the orders leave before and after a write, from one recount.
 * An order's status, a refund and an event's new size are stored before the
 * places move, so the recount is the count after the write; only an order
 * taking its places is left out of it, which makes it the count before. Pure.
 *
 * @param int|null $recount  pg_reservation_spots_recount()
 * @param string   $mode     take, give, retake or set
 * @param int      $quantity the places moved
 * @param bool     $left_out whether the taking order was left out
 * @return array before, after; null and null without a recount
 */
function pg_reservation_spots_recount_sides($recount, $mode, $quantity, $left_out)
{
    if ($recount === null) {
        return array(null, null);
    }

    $recount = (int) $recount;
    $quantity = max(0, (int) $quantity);

    if ($mode === 'set') {
        return array($recount, $recount);
    }

    if ($left_out) {
        return array($recount, max(0, $recount - $quantity));
    }

    return array(max(0, ($mode === 'give') ? $recount - $quantity : $recount + $quantity), $recount);
}

/**
 * Shares places that come back out to the lines of their date that were sold
 * without one: in the order given, each up to what its units no refund took
 * ask; the rest is what goes on sale. A line whose places are not recorded
 * gets none. A piece's places are read as pg_reservation_piece_places() reads
 * them. Pure.
 *
 * @param array $lines  the date's standing lines, the oldest order first: rows
 *                      with order_item_id, order_id, order_number, quantity,
 *                      places_taken, refunded (units), piece_places and
 *                      sold_places
 * @param int   $places the places that come back
 * @return array covers: list of order_item_id, order_id, order_number, places
 *               (given now) and taken (the line's places_taken after); rest:
 *               the places left to sell
 */
function pg_reservation_cover_plan(array $lines, $places)
{
    $rest = max(0, (int) $places);
    $covers = array();

    foreach ($lines as $line) {
        if ($rest === 0) {
            break;
        }

        if (($line['places_taken'] === null) || ($line['places_taken'] === '')) {
            continue;
        }

        $asked = max(0, (int) $line['quantity']);
        $refunded = min($asked, max(0, (int) $line['refunded']));
        $piece = pg_reservation_piece_places($line['places_taken'], $asked, $line['piece_places'], $line['sold_places'] ?? null);
        $held = pg_reservation_places_to_open($line['places_taken'], $asked, $refunded, $asked - $refunded, $piece, $piece);
        $given = min($rest, (($asked - $refunded) * $piece) - $held);

        if ($given <= 0) {
            continue;
        }

        $rest -= $given;
        $covers[] = array(
            'order_item_id' => (int) $line['order_item_id'],
            'order_id'      => (int) $line['order_id'],
            'order_number'  => (string) $line['order_number'],
            'places'        => $given,
            // The places of the refunded units count as got, so that a later
            // cancel opens every place the line holds.
            'taken'         => ($refunded * $piece) + $held + $given,
        );
    }

    return array('covers' => $covers, 'rest' => $rest);
}

/**
 * The standing lines of a date whose places are recorded, for
 * pg_reservation_cover_plan(): placed orders that are not cancelled, the
 * oldest first.
 *
 * @param int $event_id
 * @param int $date
 * @param int $except   an order left out (one about to be cancelled), 0 for none
 * @param bool $all     also the lines whose places are not recorded
 * @return array
 */
function pg_reservation_cover_lines($event_id, $date, $except = 0, $all = false)
{
    if (!pg_schema_has('order_items', 'places_taken')) {
        return array();
    }

    $of = "(order_items.calendar_event_id = '" . (int) $event_id . "') AND (order_items.recurrence_number = '" . max(0, (int) $date) . "')";
    $result = db_q(
        "SELECT order_items.id AS order_item_id, order_items.order_id, orders.order_number, order_items.calendar_event_id, order_items.product_id,
            order_items.quantity, " . pg_order_places_taken_column() . ", " . pg_calendar_event_returned_sql($of) . " AS refunded
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE " . $of . ($all ? "" : "
            AND (order_items.places_taken IS NOT NULL)") . "
            AND (order_items.order_id <> ?)
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . "
        ORDER BY orders.order_date, orders.id, order_items.id",
        array((string) (int) $except));
    $lines = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $lines[] = $row;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    return pg_reservation_lines_with_places($lines);
}

/**
 * The order of an order line.
 *
 * @param int        $order_item_id
 * @param array|null $gone order_id and order_number of a line whose order is
 *                         being deleted, kept for the questions after it
 * @return array|null order_id, order_number
 */
function pg_reservation_line_order($order_item_id, $gone = null)
{
    static $kept = array();

    if ($gone !== null) {
        $kept[(int) $order_item_id] = $gone;
    }

    if (isset($kept[(int) $order_item_id])) {
        return $kept[(int) $order_item_id];
    }

    if ((int) $order_item_id <= 0) {
        return null;
    }

    $order = db_item("SELECT orders.id AS order_id, orders.order_number
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.id = '" . (int) $order_item_id . "'");

    return $order ? $order : null;
}

/**
 * Gives places that come back to the date's orders sold without one. Called
 * by pg_reservation_spots_write() alone, under the date's lock. View Order
 * reads where a place went from the audit trail
 * (pg_order_view_place_notes()); a line that keeps a place of its own order
 * writes nothing there.
 *
 * @param int $event_id
 * @param int $date
 * @param int $places        the places that come back
 * @param int $order_item_id the line they come from, 0 for none
 * @return int the places left to sell
 */
function pg_reservation_cover_write($event_id, $date, $places, $order_item_id)
{
    $plan = pg_reservation_cover_plan(pg_reservation_cover_lines($event_id, $date), $places);

    if (!$plan['covers']) {
        return $plan['rest'];
    }

    $from = pg_reservation_line_order($order_item_id);

    foreach ($plan['covers'] as $cover) {
        // Places that could not be written to the order stay for sale.
        if (!pg_order_places_taken_record($cover['order_item_id'], $cover['taken'])) {
            $plan['rest'] += $cover['places'];
            continue;
        }

        if ($from && ((int) $from['order_id'] === $cover['order_id'])) {
            continue;
        }

        pg_audit('place_covered', 'order', $cover['order_id'], array(), array(
            'order_item' => $cover['order_item_id'], 'places' => $cover['places'],
            'order' => $from ? (int) $from['order_id'] : 0, 'order_number' => $from ? (string) $from['order_number'] : ''), $cover['order_number']);

        if ($from) {
            pg_audit('place_passed', 'order', (int) $from['order_id'], array(), array(
                'order_item' => (int) $order_item_id, 'places' => $cover['places'],
                'order' => $cover['order_id'], 'order_number' => $cover['order_number']), (string) $from['order_number']);
        }
    }

    return $plan['rest'];
}

/**
 * The line of an order that gives places back on a date: the first one that
 * opens any there. Pure.
 *
 * @param array $lines the order's lines, each quantity the places it opens
 *                     (pg_reservation_lines_to_open())
 * @param array $place an entry of pg_order_event_places()
 * @return int 0 when none does
 */
function pg_reservation_giving_line(array $lines, array $place)
{
    foreach ($lines as $line) {
        foreach (pg_order_event_places(array($line), true) as $own) {
            if (($own[0] === (int) $place[0]) && ($own[1] === (int) $place[1])) {
                return (int) $line['order_item_id'];
            }
        }
    }

    return 0;
}

/**
 * Where a cancel of an order would take its event places, for the cancel box.
 *
 * @param int $order_id
 * @return array orders: list of order_number and places, the oldest first;
 *               rest: the places that would go on sale
 */
function pg_order_event_places_cover_preview($order_id)
{
    $order_id = (int) $order_id;
    $lines = pg_reservation_lines_to_open(pg_order_event_places_lines($order_id), pg_event_tickets_refunded_units($order_id));
    $orders = array();
    $rest = 0;

    foreach (pg_order_event_places($lines, pg_event_tickets_on()) as $place) {
        $plan = pg_reservation_cover_plan(pg_reservation_cover_lines($place[0], $place[1], $order_id), $place[2]);
        $rest += $plan['rest'];

        foreach ($plan['covers'] as $cover) {
            if (!isset($orders[$cover['order_id']])) {
                $orders[$cover['order_id']] = array('order_number' => $cover['order_number'], 'places' => 0);
            }

            $orders[$cover['order_id']]['places'] += $cover['places'];
        }
    }

    return array('orders' => array_values($orders), 'rest' => $rest);
}

/**
 * The rows a date's places are kept in: one, or none for a date nobody
 * reserved.
 *
 * @param int $event_id
 * @param int $date
 * @return int[]|null null when they could not be read
 */
function pg_reservation_spots_rows($event_id, $date)
{
    $result = db_q("SELECT number_of_remaining_spots FROM remaining_reservation_spots WHERE (calendar_event_id = ?) AND (recurrence_number = ?)", array((string) (int) $event_id, (string) max(0, (int) $date)));

    if (!$result) {
        return null;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = (int) $row['number_of_remaining_spots'];
    }

    return $rows;
}

/**
 * Writes a date's places under its lock (pg_reservation_spots_plan()). A
 * lock not had within PG_RESERVATION_SPOTS_LOCK_WAIT seconds stops nothing:
 * the write goes on and one Site Log line says so. Places given back go
 * first to the date's orders sold without one (pg_reservation_cover_write());
 * only the rest is on sale again.
 *
 * @param int    $event_id
 * @param int    $date     the recurrence number the places are counted on
 * @param string $mode     take, give, retake or set
 * @param int    $quantity the places moved, or the value set
 * @param int    $initial  the event's initial places, for a take of a
 *                         date with no row; several rows read them anew
 * @param int|null $had    set to the places the date had before the write
 *                         (pg_reservation_spots_had()), null when the write
 *                         failed
 * @param int    $order_item_id the order line that takes (take, retake): it
 *                         keeps the places it got (places_taken). A take of
 *                         a line that has them already takes none again; a
 *                         retake writes them anew. For a give, the line
 *                         the places come from, so that both orders can say
 *                         where they went; 0 for none (an event that grew)
 * @param int    $refunded a retake: the places of the line's units refunded
 *                         before, which came back with the refund
 * @param int|null $piece  a take of a sale: the places a piece of the line
 *                         takes, kept beside the places it got
 * @return bool whether the date's places moved; false for places given back
 *              that all went to orders, and when a query failed
 */
function pg_reservation_spots_write($event_id, $date, $mode, $quantity, $initial = 0, &$had = null, $order_item_id = 0, $refunded = 0, $piece = null)
{
    $had = null;
    $event_id = (int) $event_id;
    $date = max(0, (int) $date);

    if ($event_id <= 0) {
        return false;
    }

    $lock = pg_reservation_spots_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $event_id, $date);
    $locked = ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . PG_RESERVATION_SPOTS_LOCK_WAIT . ")") === 1);

    if (!$locked) {
        log_activity(pg_log_lang(array('string' => 'The places of calendar event {var:1}, date {var:2}, were written without their lock, which another request held.', 'vars' => array($event_id, $date))));
    }

    if (($mode === 'take') && pg_order_places_taken_recorded($order_item_id)) {
        if ($locked) {
            db_value("SELECT RELEASE_LOCK('" . $lock . "')");
        }

        return false;
    }

    $read = pg_reservation_spots_rows($event_id, $date);
    $rows = (array) $read;
    $before = null;
    $after = null;
    $sold = true;

    // Before the recount, which reads what the orders hold after it. A date
    // with no row has sold nothing.
    if (($mode === 'give') && $rows && ((int) $quantity > 0)) {
        $quantity = pg_reservation_cover_write($event_id, $date, $quantity, $order_item_id);
        $sold = ($quantity > 0);
    }

    $event = null;
    $most = 0;

    if ((count($rows) > 1) || (($mode === 'give') && $rows && ((int) $quantity > 0))) {
        $event = db_item("SELECT number_of_initial_spots FROM calendar_events WHERE id = '" . $event_id . "'");
        $most = (($mode === 'give') && is_array($event)) ? (int) $event['number_of_initial_spots'] : 0;
    }

    if (count($rows) > 1) {
        // Not every caller knows the initial places. An event that is gone
        // has none to count from: the smallest row counts then.
        $taking = in_array($mode, array('take', 'retake'), true) ? (int) $order_item_id : 0;
        $recount = is_array($event) ? pg_reservation_spots_recount($event_id, $date, $event['number_of_initial_spots'], $taking) : null;
        list($before, $after) = pg_reservation_spots_recount_sides($recount, $mode, $quantity, $taking > 0);
    }

    $plan = pg_reservation_spots_plan($event_id, $date, $rows, $mode, $quantity, $initial, $after, $most);
    $ok = ($read !== null);

    foreach ($plan['sql'] as $sql) {
        if (!db_q($sql)) {
            $ok = false;
            break;
        }
    }

    if ($ok) {
        $had = pg_reservation_spots_had($rows, $initial, $before);

        // A restore of a date with no row takes nothing from its count, so
        // the line keeps the figure it had.
        if (($mode === 'take') || (($mode === 'retake') && $plan['changed'])) {
            pg_order_places_taken_record($order_item_id, pg_reservation_spots_taken($had, $quantity) + (($mode === 'retake') ? max(0, (int) $refunded) : 0), $piece);
        }

        // The count was too high before: the places the date does not have are
        // left out, and the Site Log names the date for staff to look at.
        if (($mode === 'give') && $rows && (min($rows) + (int) $quantity > $most) && ($most > 0)) {
            $from = pg_reservation_line_order($order_item_id);
            log_activity(pg_log_lang(array(
                'string' => 'Calendar event {var:1}, date {var:2}: {var:3} places came back from order #{var:4} while {var:5} of the event\'s {var:6} places were already free, so the count stops there. Compare the remaining spots of this date with its orders.',
                'vars'   => array($event_id, $date, (int) $quantity, $from ? (string) $from['order_number'] : '-', min($rows), $most))));
        }

        // A date that is full now, or has a place again, says so on pages
        // the page cache keeps.
        if ($plan['changed']) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_sale.php');
            pg_page_cache_places_written($event_id, $date, $had);
        }
    }

    if ($locked) {
        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }

    return $ok && $sold && $plan['changed'];
}

/**
 * The config_text row that keeps, for a cancelled order, the units whose
 * event places the cancel gave back. The restore reads and removes it.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_event_places_back_name($order_id)
{
    return 'event_places_back_' . (int) $order_id;
}

/**
 * The units of an order's lines whose places a cancel gives back: those no
 * refund took before, of a line whose event limits its places. Pure.
 *
 * @param array    $lines    pg_order_event_places_lines()
 * @param array    $refunded order item id => units (pg_event_tickets_refunded_units())
 * @param bool     $gives    whether this cancel gives places back
 * @param callable $counted  function (int $event_id, int $date): bool, whether
 *                           the date's places are counted
 * @return array|null order item id => units, empty when the cancel gives
 *                    none; null for an order without such a line
 */
function pg_order_event_places_back_units(array $lines, array $refunded, $gives, $counted)
{
    $units = null;

    foreach (pg_event_tickets_places_left($lines, $refunded) as $line) {
        foreach (pg_order_event_places(array($line), true) as $place) {
            $units = (array) $units;

            if ($gives && call_user_func($counted, $place[0], $place[1])) {
                $units[(int) $line['order_item_id']] = (int) $line['quantity'];
            }
        }
    }

    return $units;
}

/**
 * Notes what a cancel does with the order's event places, given back or
 * kept, so that its restore can tell the two apart whether or not the order
 * has tickets.
 *
 * @param int  $order_id
 * @param bool $gives whether this cancel gives places back
 * @return bool whether a note was written
 */
function pg_order_event_places_back_note($order_id, $gives)
{
    $lines = pg_order_event_places_lines($order_id);

    if (!$lines) {
        return false;
    }

    $units = pg_order_event_places_back_units($lines, pg_event_tickets_refunded_units($order_id), $gives, 'pg_reservation_spots_counted');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    return ($units !== null) && pg_config_text_save(pg_order_event_places_back_name($order_id), (string) json_encode((object) $units));
}

/**
 * The note of an order's cancel. Read from the table: pg_config_text() keeps
 * what it read first, and one request may cancel and restore.
 *
 * @param int $order_id
 * @return array|null order item id => units; null without a note (an order
 *                    cancelled before notes were kept)
 */
function pg_order_event_places_back_read($order_id)
{
    if (((int) $order_id <= 0) || !pg_schema_has('config_text')) {
        return null;
    }

    $note = json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . pg_order_event_places_back_name($order_id) . "'"), true);

    return is_array($note) ? array_map('intval', $note) : null;
}

/**
 * Removes the note of an order's cancel: the order is restored or deleted.
 *
 * @param int $order_id
 */
function pg_order_event_places_back_forget($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    pg_config_text_save(pg_order_event_places_back_name($order_id), '');
}

/**
 * Whether a date's places are counted: nobody reserved a date with no row.
 *
 * @param int $event_id
 * @param int $date
 * @return bool
 */
function pg_reservation_spots_counted($event_id, $date)
{
    return (int) db_value("SELECT COUNT(*) FROM remaining_reservation_spots WHERE (calendar_event_id = '" . (int) $event_id . "') AND (recurrence_number = '" . max(0, (int) $date) . "')") > 0;
}

/**
 * How many places more a date has left than its standing orders leave: the
 * places a cancel gave back and the restored order has not taken yet.
 *
 * @param int $event_id
 * @param int $date
 * @param int $order_id the restored order, cancelled still or not
 * @return int 0 when it cannot be counted
 */
function pg_reservation_spots_over($event_id, $date, $order_id)
{
    $left = db_value("SELECT MIN(number_of_remaining_spots) FROM remaining_reservation_spots WHERE (calendar_event_id = '" . (int) $event_id . "') AND (recurrence_number = '" . max(0, (int) $date) . "')");
    $event = db_item("SELECT number_of_initial_spots FROM calendar_events WHERE id = '" . (int) $event_id . "'");
    $recount = is_array($event) ? pg_reservation_spots_recount($event_id, $date, $event['number_of_initial_spots'], 0, $order_id) : null;

    return (is_numeric($left) && ($recount !== null)) ? max(0, (int) $left - $recount) : 0;
}

/**
 * The units a restore takes places for when neither a note nor a ticket says
 * what the cancel did: as many as the date has places left beyond what its
 * standing orders, this one among them, leave. An order whose cancel kept its
 * places finds none beyond. Pure.
 *
 * @param array    $lines    pg_order_event_places_lines()
 * @param array    $refunded order item id => units
 * @param callable $over     function (int $event_id, int $date): int
 * @return array order item id => units
 */
function pg_order_event_places_over_units(array $lines, array $refunded, $over)
{
    $left = array();
    $units = array();

    foreach (pg_event_tickets_places_left($lines, $refunded) as $line) {
        $piece = pg_reservation_piece_places($line['places_taken'] ?? null, $line['quantity'] + ($refunded[(int) $line['order_item_id']] ?? 0), $line['piece_places'] ?? 1, $line['sold_places'] ?? null);

        foreach (pg_order_event_places(array($line), true) as $place) {
            $key = $place[0] . ':' . $place[1];

            if (!isset($left[$key])) {
                $left[$key] = (int) call_user_func($over, $place[0], $place[1]);
            }

            $take = ($piece > 0) ? min((int) $line['quantity'], (int) floor($left[$key] / $piece)) : 0;

            if ($take > 0) {
                $units[(int) $line['order_item_id']] = $take;
                $left[$key] -= $take * $piece;
            }
        }
    }

    return $units;
}

/**
 * The units a restore takes places for: those the cancel noted; without a
 * note those whose ticket comes back, else as many as the date's own count
 * says (pg_order_event_places_over_units()).
 *
 * @param int        $order_id
 * @param array|null $noted        pg_order_event_places_back_read()
 * @param array      $tickets_back order item id => units whose ticket comes back
 * @return array order item id => units
 */
function pg_order_event_places_restore_units($order_id, $noted, array $tickets_back)
{
    if ($noted !== null) {
        return $noted;
    }

    if ($tickets_back) {
        return $tickets_back;
    }

    return pg_order_event_places_over_units(pg_order_event_places_lines($order_id), pg_event_tickets_refunded_units($order_id), function ($event_id, $date) use ($order_id) {
        return pg_reservation_spots_over($event_id, $date, $order_id);
    });
}

/**
 * The places a restore asks of each date, line by line, as the completion
 * did. Read by the restore and by the question before it.
 *
 * @param int   $order_id
 * @param array $units    pg_order_event_places_restore_units()
 * @return array rows of order_item_id, event_id, date, places, and refunded:
 *               the places of the line's units its refunds took
 */
function pg_order_event_places_restore_takes($order_id, array $units)
{
    // Places a refund took came back with it: only the rest is taken.
    $refunded = pg_event_tickets_refunded_units($order_id);
    $lines = pg_order_event_places_lines($order_id);
    $takes = array();

    foreach (pg_order_event_places_ticketed_lines(pg_event_tickets_places_left($lines, $refunded), $units) as $index => $line) {
        $order_item_id = (int) $line['order_item_id'];
        $piece = pg_reservation_piece_places($line['places_taken'], $lines[$index]['quantity'], $line['piece_places'], $line['sold_places'] ?? null);
        $line['quantity'] *= $piece;

        foreach (pg_order_event_places(array($line), true) as $place) {
            $takes[] = array(
                'order_item_id' => $order_item_id,
                'event_id'      => $place[0],
                'date'          => $place[1],
                'places'        => $place[2],
                'refunded'      => (int) ($refunded[$order_item_id] ?? 0) * $piece,
            );
        }
    }

    return $takes;
}

/**
 * The places a restore of a cancelled order would ask of each date and what
 * the date has free now, for the question before it. Empty when the restore
 * takes none.
 *
 * @param int $order_id
 * @return array rows of event_id, date, asked and free
 */
function pg_order_event_places_restore_preview($order_id)
{
    if (!pg_order_event_places_on()) {
        return array();
    }

    $dates = array();
    $units = pg_order_event_places_restore_units($order_id, pg_order_event_places_back_read($order_id), pg_order_event_tickets_to_restore($order_id));

    foreach (pg_order_event_places_restore_takes($order_id, $units) as $take) {
        $key = $take['event_id'] . ':' . $take['date'];

        if (!isset($dates[$key])) {
            $rows = (array) pg_reservation_spots_rows($take['event_id'], $take['date']);

            // The restore takes nothing of a date nobody reserved.
            if (!$rows) {
                continue;
            }

            // The order is cancelled, so the recount leaves it out.
            $event = (count($rows) > 1) ? db_item("SELECT number_of_initial_spots FROM calendar_events WHERE id = '" . $take['event_id'] . "'") : null;
            $recount = is_array($event) ? pg_reservation_spots_recount($take['event_id'], $take['date'], $event['number_of_initial_spots']) : null;
            $dates[$key] = array('event_id' => $take['event_id'], 'date' => $take['date'], 'asked' => 0, 'free' => pg_reservation_spots_had($rows, 0, $recount));
        }

        $dates[$key]['asked'] += $take['places'];
    }

    return array_values($dates);
}

/**
 * The units of a cancelled order's lines whose ticket its restore brings
 * back (pg_event_tickets_order_restored()): the void ones still on their
 * line, less those refunds took.
 *
 * @param int $order_id
 * @return array order item id => units
 */
function pg_order_event_tickets_to_restore($order_id)
{
    if (!pg_event_tickets_ready()) {
        return array();
    }

    $refunded = pg_event_tickets_refunded_units($order_id);
    $units = array();

    foreach ((array) db_items("SELECT order_item_id, COUNT(*) AS units FROM event_tickets
        WHERE (order_id = '" . (int) $order_id . "') AND (state = 'void') AND " . pg_event_ticket_unit_stands_sql() . "
        GROUP BY order_item_id") as $row) {
        $units[(int) $row['order_item_id']] = max(0, (int) $row['units'] - (int) ($refunded[(int) $row['order_item_id']] ?? 0));
    }

    return array_filter($units);
}

/**
 * Writes on the lines whose places a cancel gave back that they hold none: a
 * restore with tickets off takes nothing, so the next cancel opens nothing,
 * View Order says so, and a place that comes back may cover them.
 *
 * @param int   $order_id
 * @param array $units    pg_order_event_places_back_read()
 */
function pg_order_event_places_none_held($order_id, array $units)
{
    $refunded = pg_event_tickets_refunded_units($order_id);

    foreach (pg_order_event_places_lines($order_id) as $line) {
        $id = (int) $line['order_item_id'];

        if (($units[$id] ?? 0) > 0) {
            pg_order_places_taken_record($id, (int) ($refunded[$id] ?? 0) * pg_reservation_piece_places($line['places_taken'], $line['quantity'], $line['piece_places'], $line['sold_places'] ?? null));
        }
    }
}
