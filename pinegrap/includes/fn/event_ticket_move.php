<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Staff move an order's reservation line to another date of its event, or of
 * another event that sells the same kind of ticket, at the price paid: which
 * dates have the places, the move itself, and what follows it (the freed
 * date's waiting list, the reminders, the flows, the buyer's message, the
 * Site Log). The whole line moves: its tickets, their codes unchanged, and
 * the places of its pieces no refund took.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/** The dates the window shows at first, and how many "Later dates" adds. */
const PG_EVENT_TICKET_MOVE_PAGE = 50;

/** The most dates the window shows; a later day is picked in its date field. */
const PG_EVENT_TICKET_MOVE_MOST = 500;

/**
 * The reservation line of a placed order as it is now.
 *
 * @param int $order_item_id
 * @return array|null order_item_id, order_id, order_number, status,
 *                    contact_id, product_id, title, calendar_event_id,
 *                    recurrence_number, quantity, places_taken,
 *                    sold_places, refunded (units), pieces (those that
 *                    still stand), used (its tickets that were checked in);
 *                    null for a line that reserves no event
 */
function pg_event_ticket_move_line($order_item_id)
{
    $id = (int) $order_item_id;
    $line = ($id <= 0) ? null : db_item(
        "SELECT order_items.id AS order_item_id, order_items.order_id, orders.order_number, orders.status, orders.contact_id,
            order_items.product_id, " . pg_order_line_name_sql() . " AS title, order_items.calendar_event_id, order_items.recurrence_number,
            order_items.quantity, " . pg_order_places_taken_column() . ",
            " . pg_calendar_event_returned_sql("order_items.id = '" . $id . "'") . " AS refunded
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.id = '" . $id . "') AND (order_items.calendar_event_id > 0)" . pg_order_item_active_sql());

    if (!is_array($line) || !$line) {
        return null;
    }

    $line['pieces'] = max(0, (int) $line['quantity'] - (int) $line['refunded']);
    $line['used'] = pg_event_ticket_move_used($id);

    return $line;
}

/**
 * How many tickets of a line were checked in. A ticket of a series counts
 * once it was entered on one of its dates.
 *
 * @param int $order_item_id
 * @return int
 */
function pg_event_ticket_move_used($order_item_id)
{
    if (!pg_event_tickets_ready()) {
        return 0;
    }

    $entered = pg_event_ticket_checkins_ready()
        ? " OR EXISTS (SELECT 1 FROM event_ticket_checkins WHERE event_ticket_checkins.ticket_id = event_tickets.id)" : '';

    return (int) db_value("SELECT COUNT(*) FROM event_tickets
        WHERE (order_item_id = '" . (int) $order_item_id . "') AND (state <> 'void') AND ((state = 'used')" . $entered . ")");
}

/**
 * Why a line cannot be moved, whatever the date. Pure.
 *
 * @param array|null $line pg_event_ticket_move_line()
 * @return string missing, order (not placed, or cancelled), returned (every
 *                piece was refunded), used, '' for a line that can
 */
function pg_event_ticket_move_refusal($line)
{
    if (!is_array($line)) {
        return 'missing';
    }

    if (in_array((string) $line['status'], array('incomplete', 'cancelled'), true)) {
        return 'order';
    }

    if ((int) $line['pieces'] < 1) {
        return 'returned';
    }

    return ((int) $line['used'] > 0) ? 'used' : '';
}

/**
 * A refusal in words.
 *
 * @param string $refusal
 * @return string plain text
 */
function pg_event_ticket_move_refusal_text($refusal)
{
    switch ($refusal) {
        case 'missing':
            return lang('This reservation was not found.');
        case 'denied':
            return lang('You may not move reservations of this event.');
        case 'order':
            return lang('Only a reservation of a placed order that was not cancelled can be moved.');
        case 'returned':
            return lang('Every ticket of this reservation was refunded: there is nothing to move.');
        case 'used':
            return lang('A ticket of this reservation was already checked in, so it stays on its date. If that was a mistake, a manager can undo the check-in on Ticket check-in; then it can be moved.');
        case 'moved':
            return lang('This reservation was moved in the meantime. Close this window and look at its date.');
        case 'full':
            return lang('This date no longer has enough places. Pick another one.');
        case 'date':
            return lang('This date can no longer be picked. Pick another one.');
        default:
            return lang('The reservation was not moved. Try again in a moment.');
    }
}

/**
 * The kind a line's pieces are on an event. On its own event a product that
 * is no kind any more keeps the places a piece took when it was sold. Pure.
 *
 * @param array $line
 * @param int   $event_id
 * @param array $kinds    pg_event_ticket_kinds() of that event
 * @return array|null product_id, places, max_per_date; null where the event
 *                    does not sell it
 */
function pg_event_ticket_move_kind(array $line, $event_id, array $kinds)
{
    $kind = pg_event_ticket_kind($kinds, $line['product_id']);

    if (($kind === null) && ((int) $event_id === (int) $line['calendar_event_id'])) {
        $kind = array(
            'product_id'   => (int) $line['product_id'],
            'places'       => pg_reservation_piece_places($line['places_taken'], $line['quantity'], 1, $line['sold_places'] ?? null),
            'max_per_date' => 0);
    }

    return $kind;
}

/**
 * Whether a date has room for pieces of a kind. Pure.
 *
 * @param int      $pieces
 * @param array    $kind  places
 * @param int|null $spots the date's places left, null for no limit
 * @param int|null $left  pg_event_kind_left(), null for no most per date
 * @return bool
 */
function pg_event_ticket_move_fits($pieces, array $kind, $spots, $left)
{
    if (($left !== null) && ((int) $pieces > (int) $left)) {
        return false;
    }

    return ($spots === null) || ((int) $pieces * (int) $kind['places'] <= (int) $spots);
}

/**
 * Why a date has no room for pieces of a kind. Pure.
 *
 * @param int      $pieces
 * @param array    $kind  places
 * @param int|null $spots
 * @param int|null $left  pg_event_kind_left()
 * @return string full (no place for one piece), kind (the kind's most per
 *                date is sold), few (some, but not enough), '' with room
 */
function pg_event_ticket_move_full($pieces, array $kind, $spots, $left)
{
    if (pg_event_ticket_move_fits($pieces, $kind, $spots, $left)) {
        return '';
    }

    if (!pg_event_ticket_move_fits(1, $kind, $spots, null)) {
        return 'full';
    }

    return ($left === 0) ? 'kind' : 'few';
}

/**
 * The pieces of a kind a date still sells: its places, and the kind's most
 * per date. Pure.
 *
 * @param array    $kind  places
 * @param int|null $spots
 * @param int|null $left  pg_event_kind_left()
 * @return int|null null for no limit
 */
function pg_event_ticket_move_pieces_left(array $kind, $spots, $left)
{
    $fits = (($spots === null) || ((int) $kind['places'] < 1)) ? null : (int) floor(max(0, (int) $spots) / (int) $kind['places']);

    return (($fits === null) || ($left === null)) ? ($fits ?? $left) : min($fits, (int) $left);
}

/**
 * The dates of an event a place can be booked on, as the order line keeps
 * them: each date of a series that counts them apart, else date 0, which is
 * the whole of a series that shares its places. Dates that are over or off
 * the calendar are left out. Pure but for the site's zone.
 *
 * @param array $event a row of pg_check_in_events_read()
 * @param int   $now
 * @return array number => list of array(start, end): one, or every date of a
 *               series still to come
 */
function pg_event_ticket_move_windows(array $event, $now)
{
    $days = array();

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
        $days[$day] = $event['recurrence_day_' . $day];
    }

    $windows = array_filter(pg_calendar_event_notice_windows(array(
        'start_date_and_time' => $event['start_time'],
        'end_date_and_time'   => $event['end_time'],
        'recurrence_days'     => $days) + $event, $event['removed']), function ($window) use ($now) {
            return $window[1] >= $now;
        });

    if (pg_stock_notify_event_shared($event)) {
        return $windows ? array(0 => array_values($windows)) : array();
    }

    return array_map(function ($window) {
        return array($window);
    }, $windows);
}

/**
 * The events a line may move to: its own, and the published ones that sell
 * its product, all of which this member of staff may check in and that take
 * reservations.
 *
 * @param array $line
 * @param array $user validate_user()
 * @param int   $only one event asked about, 0 for all
 * @return array event id => the row of pg_check_in_events_read() with
 *               limit_reservations, number_of_initial_spots, product_id
 */
function pg_event_ticket_move_events(array $line, array $user, $only = 0)
{
    $product = (int) $line['product_id'];
    $sells = "(product_id = '" . $product . "')" . (pg_event_ticket_kinds_ready()
        ? " OR (id IN (SELECT calendar_event_id FROM calendar_event_products WHERE product_id = '" . $product . "'))" : '');
    $settings = array();

    foreach ((array) db_items(
        "SELECT id, product_id, limit_reservations, number_of_initial_spots
        FROM calendar_events
        WHERE (reservations = 1) AND ((recurrence = 1) OR (end_time >= '" . date('Y-m-d H:i:s') . "'))
            AND ((id = '" . (int) $line['calendar_event_id'] . "')" . (($product > 0) ? " OR ((published = 1) AND (" . $sells . "))" : '') . ")"
            . (((int) $only > 0) ? " AND (id = '" . (int) $only . "')" : '')) as $row) {
        $settings[(int) $row['id']] = $row;
    }

    $events = array();

    foreach (pg_check_in_events_read(pg_check_in_day_allowed($user, array_keys($settings))) as $event_id => $event) {
        $events[$event_id] = $event + $settings[$event_id];
    }

    return $events;
}

/**
 * What a cart's lines hold of an event's dates. Pure.
 *
 * @param array[] $lines      product_id, quantity, calendar_event_id,
 *                            recurrence_number
 * @param int     $event_id
 * @param array   $kinds      pg_event_ticket_kinds() of the event
 * @param int     $product_id the kind whose pieces are counted
 * @return array date number => array(places, pieces of the kind)
 */
function pg_event_ticket_move_held(array $lines, $event_id, array $kinds, $product_id)
{
    $held = array();

    foreach ($lines as $line) {
        $kind = ((int) $line['calendar_event_id'] === (int) $event_id) ? pg_event_ticket_kind($kinds, $line['product_id']) : null;

        if ($kind) {
            $number = (int) $line['recurrence_number'];
            $held += array($number => array(0, 0));
            $held[$number][0] += (int) $line['quantity'] * (int) $kind['places'];
            $held[$number][1] += ((int) $line['product_id'] === (int) $product_id) ? (int) $line['quantity'] : 0;
        }
    }

    return $held;
}

/**
 * The dates with enough places for a line, earliest first. What the other
 * lines of a cart that is not sold yet hold is taken off what is left.
 *
 * @param array  $line  with beside, where it stands in a cart: the cart's
 *                      other lines (product_id, quantity, calendar_event_id,
 *                      recurrence_number)
 * @param array  $user
 * @param string $from  YYYY-MM-DD: the first day asked for
 * @param int    $limit
 * @param int    $now
 * @param bool   $full  the dates without enough places too
 * @return array dates (list of event_id, number, windows, event, spots: null
 *               for no limit, full: pg_event_ticket_move_full(), pieces:
 *               pg_event_ticket_move_pieces_left()) and more
 */
function pg_event_ticket_move_dates(array $line, array $user, $from, $limit, $now, $full = false)
{
    $events = pg_event_ticket_move_events($line, $user);
    $first = max((int) strtotime($from . ' 00:00:00'), 0);
    $today = ($from <= date('Y-m-d', $now));
    $left = array();
    $dates = array();

    foreach ($events ? (array) db_items(
        "SELECT calendar_event_id, recurrence_number, MIN(number_of_remaining_spots) AS spots
        FROM remaining_reservation_spots
        WHERE calendar_event_id IN (" . implode(',', array_keys($events)) . ")
        GROUP BY calendar_event_id, recurrence_number") : array() as $row) {
        $left[(int) $row['calendar_event_id']][(int) $row['recurrence_number']] = (int) $row['spots'];
    }

    pg_event_ticket_kinds_prime(array_keys($events));

    foreach ($events as $event_id => $event) {
        $kinds = pg_event_ticket_kinds($event_id, $event['product_id']);
        $kind = pg_event_ticket_move_kind($line, $event_id, $kinds);

        if ($kind === null) {
            continue;
        }

        $held = pg_event_ticket_move_held($line['beside'] ?? array(), $event_id, $kinds, $kind['product_id']);

        foreach (pg_event_ticket_move_windows($event, $now) as $number => $windows) {
            $spots = ((int) $event['limit_reservations'] === 1) ? ($left[$event_id][$number] ?? (int) $event['number_of_initial_spots']) : null;
            $sold = pg_event_kind_left($kind, $event_id, $number);

            if (isset($held[$number])) {
                $spots = ($spots === null) ? null : max(0, $spots - $held[$number][0]);
                $sold = ($sold === null) ? null : max(0, $sold - $held[$number][1]);
            }

            // One that has begun and still runs is among today's.
            if ((($event_id === (int) $line['calendar_event_id']) && ($number === (int) $line['recurrence_number']))
                || (!$today && ($windows[0][0] < $first))) {
                continue;
            }

            $why = pg_event_ticket_move_full($line['pieces'], $kind, $spots, $sold);

            if ($full || ($why === '')) {
                $dates[] = array('event_id' => $event_id, 'number' => $number, 'windows' => $windows, 'spots' => $spots, 'full' => $why,
                    'pieces' => pg_event_ticket_move_pieces_left($kind, $spots, $sold));
            }
        }
    }

    usort($dates, function ($a, $b) {
        return array($a['windows'][0][0], $a['event_id'], $a['number']) <=> array($b['windows'][0][0], $b['event_id'], $b['number']);
    });

    $more = count($dates) > $limit;
    $dates = array_slice($dates, 0, $limit);

    foreach ($dates as $i => $date) {
        $dates[$i]['event'] = $events[$date['event_id']];
    }

    return array('dates' => $dates, 'more' => $more);
}

/**
 * The places a date has left, read under its lock and held until the move is
 * stored.
 *
 * @param array $event  a row of pg_event_ticket_move_events()
 * @param int   $number
 * @return int|null null for an event that does not limit them
 */
function pg_event_ticket_move_spots(array $event, $number)
{
    if ((int) $event['limit_reservations'] !== 1) {
        return null;
    }

    $rows = array_map('intval', (array) db_values(
        "SELECT number_of_remaining_spots FROM remaining_reservation_spots
        WHERE (calendar_event_id = '" . (int) $event['id'] . "') AND (recurrence_number = '" . (int) $number . "') FOR UPDATE"));

    return pg_reservation_spots_had($rows, $event['number_of_initial_spots'],
        (count($rows) > 1) ? pg_reservation_spots_recount($event['id'], $number, $event['number_of_initial_spots']) : null);
}

/**
 * Moves a line, everything or nothing: the new date's places are taken
 * before the old ones are given back, both under the dates' locks. The order
 * is held too, so that a cancel or a second press waits and then finds the
 * line where it went.
 *
 * @param int   $order_item_id
 * @param array $from array(event id, date): where the person saw the line
 * @param array $to   array(event id, date)
 * @param array $user
 * @param int   $now
 * @param bool  $try  only see whether it would go: nothing is kept
 * @return array refusal ('' when it moved), line (as it was), freed (the
 *               dates whose waiting list is told)
 */
function pg_event_ticket_move_write($order_item_id, array $from, array $to, array $user, $now, $try = false)
{
    $out = array('refusal' => 'busy', 'line' => null, 'freed' => array());
    $locks = array();

    foreach (array($from, $to) as $date) {
        $locks[] = pg_reservation_spots_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $date[0], $date[1]);
    }

    // Always in one order, so that two moves in opposite directions never
    // wait for each other.
    $locks = array_unique($locks);
    sort($locks);
    $held = array();

    foreach ($locks as $lock) {
        if ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . PG_RESERVATION_SPOTS_LOCK_WAIT . ")") === 1) {
            $held[] = $lock;
        }
    }

    $begun = false;
    $stored = false;

    try {
        if (count($held) === count($locks)) {
            $begun = (bool) db_q("START TRANSACTION");
            $out = pg_event_ticket_move_stored($order_item_id, $from, $to, $user, $now);
            $stored = ($out['refusal'] === '') && !$try && db_q("COMMIT");

            if (($out['refusal'] === '') && !$stored && !$try) {
                $out['refusal'] = 'failed';
            }
        }
    } finally {
        if ($begun && !$stored) {
            db_q("ROLLBACK");
        }

        foreach ($held as $lock) {
            db_value("SELECT RELEASE_LOCK('" . $lock . "')");
        }
    }

    return $out;
}

/**
 * The writes of pg_event_ticket_move_write(), inside its transaction.
 *
 * @return array the same
 */
function pg_event_ticket_move_stored($order_item_id, array $from, array $to, array $user, $now)
{
    $id = (int) $order_item_id;
    db_value("SELECT orders.id FROM orders INNER JOIN order_items ON order_items.order_id = orders.id WHERE order_items.id = '" . $id . "' FOR UPDATE");
    pg_event_ticket_kinds_cache(true);

    $line = pg_event_ticket_move_line($id);
    $out = array('refusal' => pg_event_ticket_move_refusal($line), 'line' => $line, 'freed' => array());
    $stop = function ($refusal) use ($out) {
        return array('refusal' => $refusal) + $out;
    };

    if ($out['refusal'] !== '') {
        return $out;
    }

    $was = array((int) $line['calendar_event_id'], (int) $line['recurrence_number']);

    if (!pg_check_in_day_allowed($user, array($was[0]))) {
        return $stop('denied');
    }

    if ($was !== $from) {
        return $stop('moved');
    }

    $event = pg_event_ticket_move_events($line, $user, $to[0])[$to[0]] ?? null;
    $kind = $event ? pg_event_ticket_move_kind($line, $to[0], pg_event_ticket_kinds($to[0], $event['product_id'])) : null;

    if (!$kind || ($to === $was) || !isset(pg_event_ticket_move_windows($event, $now)[$to[1]])) {
        return $stop('date');
    }

    $spots = pg_event_ticket_move_spots($event, $to[1]);

    if (!pg_event_ticket_move_fits($line['pieces'], $kind, $spots, pg_event_kind_left($kind, $to[0], $to[1]))) {
        return $stop('full');
    }

    // What the line holds on its old date, by the kind it is there.
    $old = (array) db_item("SELECT reservations, limit_reservations, recurrence, separate_reservations FROM calendar_events WHERE id = '" . $was[0] . "'");
    $open = pg_reservation_places_to_open($line['places_taken'], $line['quantity'], $line['refunded'], $line['pieces'],
        pg_event_ticket_piece_places($was[0], $line['product_id']), $line['sold_places'] ?? null);

    // The refunded units are counted in the places the line got, as on every
    // line (pg_order_places_taken_record()).
    $taken = pg_schema_has('order_items', 'places_taken')
        ? ", places_taken = " . (($spots === null) ? 'NULL' : (int) $line['quantity'] * (int) $kind['places']) : '';
    $taken .= pg_schema_has('order_items', 'piece_places') ? ", piece_places = " . (($spots === null) ? 'NULL' : (int) $kind['places']) : '';

    if (!db_q("UPDATE order_items SET calendar_event_id = ?, recurrence_number = ?" . $taken . " WHERE (id = ?) AND (calendar_event_id = ?) AND (recurrence_number = ?)",
        array((string) $to[0], (string) $to[1], (string) $id, (string) $was[0], (string) $was[1]))) {
        return $stop('failed');
    }

    // What a piece takes where it is now, for what is announced.
    $out['line']['piece_places'] = (int) $kind['places'];

    if (pg_event_tickets_ready()) {
        if (!db_q("UPDATE event_tickets SET calendar_event_id = ?, recurrence_number = ? WHERE (order_item_id = ?) AND (calendar_event_id > 0)",
            array((string) $to[0], (string) $to[1], (string) $id))) {
            return $stop('failed');
        }

        // The door may have let a guest in since the line was read.
        if (pg_event_ticket_move_used($id) > 0) {
            return $stop('used');
        }
    }

    $places = (int) $line['pieces'] * (int) $kind['places'];

    if (($spots !== null) && ($places > 0) && !pg_reservation_spots_write($to[0], $to[1], 'take', $places, (int) $event['number_of_initial_spots'])) {
        return $stop('failed');
    }

    $old_date = pg_stock_notify_event_date($old, $was[1]);

    if (((int) ($old['reservations'] ?? 0) === 1) && ((int) ($old['limit_reservations'] ?? 0) === 1) && ($open > 0)
        && pg_reservation_spots_write($was[0], $old_date, 'give', $open, 0, $had, $id)) {
        $out['freed'][] = array($was[0], $old_date);
    }

    // A kind with a most per date opens with its pieces.
    foreach (pg_event_kind_dates_freed(array($line + $old)) as $date) {
        if (!in_array($date, $out['freed'], true)) {
            $out['freed'][] = $date;
        }
    }

    return $out;
}

/**
 * Moves a reservation line and does what follows. The buyer, the waiting
 * list, the reminders and the flows come after the move is stored: a failure
 * there is logged and undoes nothing.
 *
 * @param int    $order_item_id
 * @param array  $from     array(event id, date)
 * @param array  $to       array(event id, date)
 * @param bool   $tell     whether the buyer is written to
 * @param array  $user     validate_user()
 * @param string $log_user
 * @param int    $now
 * @return array refusal, line, was and now (the dates in words), told ('' when
 *               not asked, else told, texted or failed)
 */
function pg_event_ticket_move($order_item_id, array $from, array $to, $tell, array $user, $log_user, $now)
{
    // As it is before the move: a date off the calendar is named too.
    $before = pg_calendar_event_notice_side($from[0], $from[1]);
    $moved = pg_event_ticket_move_write($order_item_id, $from, $to, $user, $now);
    $out = array('refusal' => $moved['refusal'], 'line' => $moved['line'], 'was' => '', 'now' => '', 'told' => '');

    if ($moved['refusal'] !== '') {
        return $out;
    }

    $line = $moved['line'];
    $after = pg_calendar_event_notice_side($to[0]);
    $out['was'] = pg_event_ticket_move_when($before, $from[1]);
    $out['now'] = pg_event_ticket_move_when($after, $to[1]);

    log_activity(lang(array(
        'string' => 'Order #{var:1}: {var:2} moved from {var:3} to {var:4}.',
        'vars'   => array($line['order_number'], $line['pieces'] . ' × ' . $line['title'], $out['was'], $out['now']))), $log_user);

    $steps = array(
        function () use ($line, $from, $to, $after) {
            pg_announce('calendar_event.reservation_moved', pg_event_ticket_line_event($line, $to[0], $to[1], $after) + array('from_id' => $from[0], 'from_recurrence_number' => $from[1]));
        },
        function () use ($line, $from, $to) {
            pg_event_ticket_move_reminders($line, $from, $to);
        },
        function () use ($line, $from, $to) {
            pg_event_ticket_move_flow_runs($line['order_item_id'], $from, $to);
        },
        function () use (&$out, $tell, $line, $from, $to, $before, $after) {
            $out['told'] = $tell ? 'failed' : '';
            $out['told'] = $tell ? pg_event_ticket_move_tell($line, $from, $to, $before, $after) : '';
        },
        function () use ($moved) {
            pg_stock_notify_event_freed($moved['freed']);
        });
    $throws = pg_error_throws();
    pg_error_throws(true);

    foreach ($steps as $step) {
        try {
            $step();
        } catch (Throwable $error) {
            error_log('Pinegrap ticket move: ' . $error->getMessage());
        }
    }

    pg_error_throws($throws);

    return $out;
}

/**
 * What an event about a changed reservation line carries of it, as
 * calendar_event.reserved does (pg_order_reservation_event()). Pure.
 *
 * @param array $line   pg_event_ticket_move_line(), with piece_places (1 when
 *                      left out)
 * @param int   $event_id the event it is on now
 * @param int   $number
 * @param array $side   pg_calendar_event_notice_side() of that event
 * @return array
 */
function pg_event_ticket_line_event(array $line, $event_id, $number, array $side)
{
    $window = current(pg_calendar_event_notice_held($side, $number));
    $at = function ($time) {
        return gmdate('Y-m-d\TH:i:s\Z', $time);
    };

    return array(
        'id'                => (int) $event_id,
        'recurrence_number' => (int) $number,
        'quantity'          => (int) $line['pieces'],
        'places'            => (int) $line['pieces'] * max(0, (int) ($line['piece_places'] ?? 1)),
        'order_item_id'     => (int) $line['order_item_id'],
        'order_id'          => (int) $line['order_id'],
        'order_number'      => pg_event_number($line['order_number']),
        'contact_id'        => ((int) $line['contact_id'] > 0) ? (int) $line['contact_id'] : null,
        'start_at'          => $window ? $at($window[0]) : null,
        'end_at'            => $window ? $at($window[1]) : null,
    );
}

/**
 * A line's date in words for staff: the event, then its day and hours, those
 * the event hides on the site too. A series that shares its places reads from
 * its first to its last date. Pure but for lang() and the site's formats.
 *
 * @param array $side   pg_calendar_event_notice_side()
 * @param int   $number
 * @return string plain text
 */
function pg_event_ticket_move_when(array $side, $number)
{
    $windows = pg_calendar_event_notice_held($side, $number);

    if (!$windows) {
        return ($side['name'] !== '') ? pg_calendar_event_notice_line($side['name']) : lang('This event date is no longer on the calendar.');
    }

    return pg_calendar_event_notice_line($side['name']) . ', ' . implode(', ', pg_calendar_event_notice_dates($windows, $side, count($windows) > 1,
        pg_sw_default_date_format('date'), pg_calendar_event_notice_time_format(), true, 1));
}

/**
 * The condition of the waiting messages about a date that are one person's,
 * where their contact number was somebody else's before.
 *
 * @param int[]  $from    event, number
 * @param int    $named   the contact number on the order
 * @param int    $contact the same, 0 for an earlier holder's order
 * @param string $address that order's own address
 * @return string
 */
function pg_event_ticket_move_campaigns(array $from, $named, $contact, $address)
{
    $ids = array(0);

    foreach ((array) db_items(
        "SELECT email_campaigns.id, email_campaigns.created_timestamp, email_recipients.contact_id
        FROM email_campaigns
        INNER JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
        WHERE (email_campaigns.action = 'calendar_event_reserved') AND (email_campaigns.action_item_id = '" . (int) $from[0] . "')
            AND (email_campaigns.calendar_event_recurrence_number = '" . (int) $from[1] . "') AND (email_campaigns.status IN ('ready', 'paused'))
            AND (email_recipients.contact_id " . (($contact > 0) ? "= '" . (int) $named . "'" : "IN (0, " . (int) $named . ")) AND (" . pg_email_address_sql('email_recipients.email_address', $address)) . ")") as $row) {
        $todays = ((int) $row['contact_id'] > 0) && pg_contact_since_holds($named, $row['created_timestamp']);

        if ($todays === ($contact > 0)) {
            $ids[] = (int) $row['id'];
        }
    }

    return '(email_campaigns.id IN (' . implode(', ', $ids) . '))';
}

/**
 * The reminders of a moved reservation. Those timed from the old date's start
 * or end are cancelled and made anew for the new date, by the profiles its
 * event has; any other message about the reservation that still waits speaks
 * of the new date. With another reservation of the same person on the old
 * date its messages stay.
 *
 * @param array $line
 * @param array $from
 * @param array $to
 */
function pg_event_ticket_move_reminders(array $line, array $from, array $to)
{
    $named = (int) $line['contact_id'];

    if ($named <= 0) {
        return;
    }

    // The orders of an earlier holder of the contact number are one person's
    // where they name one address, and never today's holder's.
    $contact = pg_contact_since_of('orders', $line['order_id'], $named);
    $since = pg_contact_since_sql('orders', $named);
    $address = ($contact > 0) ? '' : (string) db_value("SELECT billing_email_address FROM orders WHERE id = '" . (int) $line['order_id'] . "'");
    $orders_of = "(orders.contact_id = '" . $named . "')" . (($contact > 0) ? $since
        : " AND NOT ((1 = 1)" . $since . ") AND (" . pg_email_address_sql('orders.billing_email_address', $address) . ")");
    $of = "(order_items.calendar_event_id = '" . $from[0] . "') AND (order_items.recurrence_number = '" . $from[1] . "')";
    $stays = (int) db_value(
        "SELECT COUNT(*) FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE " . $of . " AND " . $orders_of . " AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . "
            AND (order_items.quantity > " . pg_calendar_event_returned_sql($of) . ")") > 0;

    if (!$stays) {
        $timed = "email_campaign_profiles.schedule_base IN ('calendar_event_start_time', 'calendar_event_end_time')";
        $waiting = " WHERE (email_campaigns.action = 'calendar_event_reserved') AND (email_campaigns.action_item_id = '" . $from[0] . "')
            AND (email_campaigns.calendar_event_recurrence_number = '" . $from[1] . "') AND (email_campaigns.status IN ('ready', 'paused'))
            AND " . (($since === '') ? "(email_recipients.contact_id = '" . $contact . "')" : pg_event_ticket_move_campaigns($from, $named, $contact, $address));
        $joins = "UPDATE email_campaigns
            INNER JOIN email_recipients ON email_recipients.email_campaign_id = email_campaigns.id
            LEFT JOIN email_campaign_profiles ON email_campaign_profiles.id = email_campaigns.email_campaign_profile_id";

        db_q($joins . " SET email_campaigns.status = 'cancelled', email_campaigns.last_modified_timestamp = UNIX_TIMESTAMP()" . $waiting . " AND (" . $timed . ")");
        db_q($joins . " SET email_campaigns.action_item_id = '" . $to[0] . "', email_campaigns.calendar_event_recurrence_number = '" . $to[1] . "'" . $waiting);
    }

    foreach ((array) db_values(
        "SELECT id FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = 'calendar_event_reserved') AND (action_item_id = '" . $to[0] . "')
            AND (schedule_base IN ('calendar_event_start_time', 'calendar_event_end_time'))
        ORDER BY id") as $profile) {
        create_auto_email_campaigns(array(
            'action'                           => 'calendar_event_reserved',
            'action_item_id'                   => $to[0],
            'calendar_event_recurrence_number' => $to[1],
            'contact_id'                       => $named,
            'record'                           => array('orders', (int) $line['order_id']),
            'email_address'                    => $address,
            'order_id'                         => (int) $line['order_id'],
            'profile_id'                       => (int) $profile));
    }
}

/**
 * Lets the open flow runs the reservation started go on for its new date: a
 * box that waits for the start or the end waits for the new one.
 *
 * @param int   $order_item_id
 * @param array $from
 * @param array $to
 */
function pg_event_ticket_move_flow_runs($order_item_id, array $from, array $to)
{
    if (!pg_schema_has('ws_flow_run_steps')) {
        return;
    }

    $moved = false;

    foreach ((array) db_items(
        "SELECT id, context FROM ws_flow_runs
        WHERE (status IN ('running', 'waiting')) AND (context LIKE '%\"event\":\"calendar_event.reserved\"%')
            AND (context LIKE '%\"order_item_id\":" . (int) $order_item_id . ",%')") as $run) {
        $context = json_decode((string) $run['context'], true);
        $payload = is_array($context['event_payload'] ?? null) ? $context['event_payload'] : array();

        if (((int) ($payload['order_item_id'] ?? 0) !== (int) $order_item_id) || ((int) ($payload['id'] ?? 0) !== $from[0])) {
            continue;
        }

        $context['event_payload'] = array('id' => $to[0], 'recurrence_number' => $to[1]) + $payload;
        $moved = (bool) db_q("UPDATE ws_flow_runs SET context = ? WHERE (id = ?) AND (status IN ('running', 'waiting'))",
            array((string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) (int) $run['id'])) || $moved;
    }

    if ($moved) {
        pg_calendar_event_flow_runs_follow($to[0]);
    }
}

/**
 * The change as pg_calendar_event_notice_mail() reads it: the old date and
 * the new one, whole for a series that shares its places. Pure.
 *
 * @param array $before pg_calendar_event_notice_side() of the old event
 * @param int   $was
 * @param array $after  the same of the new one
 * @param int   $now
 * @return array
 */
function pg_event_ticket_move_change(array $before, $was, array $after, $now)
{
    $old = array_values(pg_calendar_event_notice_held($before, $was));
    $new = array_values(pg_calendar_event_notice_held($after, $now));

    return array('kind' => 'moved', 'was' => $old, 'now' => $new, 'whole' => (count($old) > 1) || (count($new) > 1));
}

/**
 * Tells the buyer of the new day and hour, by e-mail or, where the order has
 * no address, by text: the message of an event that moved, with the kind and
 * the pieces in front.
 *
 * @param array $line
 * @param array $from
 * @param array $to
 * @param array $before pg_calendar_event_notice_side() of the old event
 * @param array $after  the same of the new one
 * @return string told, texted or failed
 */
function pg_event_ticket_move_tell(array $line, array $from, array $to, array $before, array $after)
{
    $holder = null;

    foreach (pg_calendar_event_notice_holders(0, array($to[0] => array($to[1]))) as $row) {
        $holder = ($row['order_id'] === (int) $line['order_id']) ? $row : $holder;
    }

    if (($holder === null) || (pg_calendar_event_text_key($holder) === '')) {
        return 'failed';
    }

    // An event that was deleted has no name and no date left to tell.
    if ($before['name'] === '') {
        $before = array('name' => $after['name'], 'place' => lang('This event date is no longer on the calendar.')) + $before;
    }

    $parts = array(array('changes' => array(pg_event_ticket_move_change($before, $from[1], $after, $to[1])), 'before' => $before, 'after' => $after));

    if ($holder['email'] === '') {
        return pg_calendar_event_notice_deliver_parts($holder + array('orders' => array((int) $line['order_id'])), $parts, true, 1);
    }

    return pg_calendar_event_notice_post($holder['email'], $holder['language'], function () use ($line, $parts) {
        $mail = pg_calendar_event_notice_mail_of($parts, pg_calendar_event_notice_tickets(array((int) $line['order_id'])));
        $mail['body'] = '<p>' . h(lang(array('string' => 'Order #{var:1}', 'vars' => array((string) $line['order_number'])))
            . ': ' . (int) $line['pieces'] . ' × ' . pg_calendar_event_notice_text($line['title'])) . '</p>' . $mail['body'];

        return $mail;
    }, pg_mail_job_alive(), false);
}
