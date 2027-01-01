<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ticket kinds of a calendar event: the products it sells, which share
 * the places of its dates (calendar_event_products). A piece of a kind takes
 * that kind's places, a kind may have a most per date, and the sale of a date
 * may close before it starts (calendar_events.reservations_close_minutes).
 * An event without rows sells its own product, one place a piece, and
 * calendar_events.product_id is always the first kind.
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

/** The most kinds one event sells. */
const PG_EVENT_TICKET_KINDS_MAX = 20;

/** The most places one piece takes (smallint unsigned). */
const PG_EVENT_TICKET_PLACES_MAX = 65535;

/** The longest time before a date's start its sale may close: a year. */
const PG_EVENT_SALE_CLOSE_MAX = 525600;

/**
 * Whether the table of the kinds is there (2026.11.0).
 *
 * @return bool
 */
function pg_event_ticket_kinds_ready()
{
    return pg_schema_has('calendar_event_products', 'max_per_date');
}

/**
 * An event's kinds from its rows in their order or, with none, from the
 * event's own product taking one place. Pure.
 *
 * @param array $rows       calendar_event_products rows: product_id, places,
 *                          max_per_date and sold (0 for a product that is
 *                          gone, switched off or in the Recycle Bin)
 * @param mixed $product_id calendar_events.product_id
 * @return array list of product_id, places, max_per_date, sold; empty for an
 *               event with no product
 */
function pg_event_ticket_kinds_of(array $rows, $product_id)
{
    $kinds = array();

    foreach ($rows as $row) {
        $kinds[] = array(
            'product_id'   => (int) $row['product_id'],
            'places'       => max(0, (int) $row['places']),
            'max_per_date' => max(0, (int) $row['max_per_date']),
            'sold'         => ((int) ($row['sold'] ?? 1) === 1));
    }

    if (!$kinds && ((int) $product_id > 0)) {
        $kinds[] = array('product_id' => (int) $product_id, 'places' => 1, 'max_per_date' => 0, 'sold' => true);
    }

    return $kinds;
}

/**
 * What was read in this request: rows by event id and, from
 * pg_event_ticket_kinds_prime() alone, sold by event id and products by
 * product id.
 *
 * @param bool $forget true empties it, after a write
 * @return array by reference
 */
function &pg_event_ticket_kinds_cache($forget = false)
{
    static $cache = array('any' => null, 'rows' => array(), 'sold' => array(), 'products' => array());

    if ($forget) {
        $cache = array('any' => null, 'rows' => array(), 'sold' => array(), 'products' => array());
    }

    return $cache;
}

/**
 * The stored rows of events, in their order: event id => rows. An event
 * without rows has an empty list. Read once a request, many events at once.
 *
 * @param int[] $event_ids
 * @return array
 */
function pg_event_ticket_kind_rows(array $event_ids)
{
    $cache = &pg_event_ticket_kinds_cache();
    $event_ids = array_values(array_unique(array_filter(array_map('intval', $event_ids))));

    // Most sites have no row at all: one question answers for every event.
    if ($cache['any'] === null) {
        $cache['any'] = pg_event_ticket_kinds_ready() && ((int) db_value("SELECT id FROM calendar_event_products LIMIT 1") > 0);
    }

    $wanted = $cache['any'] ? array_values(array_diff($event_ids, array_keys($cache['rows']))) : array();

    if ($wanted) {
        $cache['rows'] += array_fill_keys($wanted, array());
        $binned = pg_schema_has('products', 'recycled') ? " AND (products.recycled = '0')" : '';

        foreach ((array) db_items(
            "SELECT calendar_event_products.calendar_event_id, calendar_event_products.product_id, calendar_event_products.places,
                calendar_event_products.max_per_date, IF((products.enabled = '1')" . $binned . ", 1, 0) AS sold
            FROM calendar_event_products
            LEFT JOIN products ON products.id = calendar_event_products.product_id
            WHERE calendar_event_products.calendar_event_id IN (" . implode(',', $wanted) . ")
            ORDER BY calendar_event_products.sort_order, calendar_event_products.id") as $row) {
            $cache['rows'][(int) $row['calendar_event_id']][] = $row;
        }
    }

    return array_intersect_key($cache['rows'], array_flip($event_ids)) + array_fill_keys($event_ids, array());
}

/**
 * The ticket kinds an event sells, in their order. The one answer to that
 * question: nothing else reads calendar_events.product_id for it.
 *
 * @param int   $event_id
 * @param mixed $product_id calendar_events.product_id where the caller has it
 * @return array pg_event_ticket_kinds_of()
 */
function pg_event_ticket_kinds($event_id, $product_id = null)
{
    $rows = pg_event_ticket_kind_rows(array($event_id));
    $rows = $rows[(int) $event_id] ?? array();

    if (!$rows && ($product_id === null)) {
        $product_id = db_value("SELECT product_id FROM calendar_events WHERE id = '" . (int) $event_id . "'");
    }

    return pg_event_ticket_kinds_of($rows, $product_id);
}

/**
 * The kind a product is among an event's kinds. Pure.
 *
 * @param array $kinds pg_event_ticket_kinds()
 * @param mixed $product_id
 * @return array|null null for a product that is none of them
 */
function pg_event_ticket_kind(array $kinds, $product_id)
{
    foreach ($kinds as $kind) {
        if ($kind['product_id'] === (int) $product_id) {
            return $kind;
        }
    }

    return null;
}

/**
 * The kind an event is known by where one kind stands for it, such as its
 * price on a page: the first one on sale that takes a place, since a piece
 * that takes none is sold only beside one that does. With none on sale the
 * first that takes a place, which reads as switched off. Pure.
 *
 * @param array $kinds pg_event_ticket_kinds()
 * @return array|null
 */
function pg_event_ticket_kind_offered(array $kinds)
{
    $first = null;

    foreach ($kinds as $kind) {
        if ($kind['places'] < 1) {
            continue;
        }

        if ($kind['sold']) {
            return $kind;
        }

        $first = $first ?: $kind;
    }

    return $first;
}

/**
 * The places one piece of an order line takes now: its kind's, 1 for a
 * product that is no kind of the event any more. What a line took when it was
 * sold is on the line (pg_reservation_piece_places()).
 *
 * @param int $event_id
 * @param int $product_id
 * @return int
 */
function pg_event_ticket_piece_places($event_id, $product_id)
{
    // Nothing is asked of the event itself: without rows a piece takes one.
    $kind = pg_event_ticket_kind(pg_event_ticket_kinds($event_id, 0), $product_id);

    return $kind ? $kind['places'] : 1;
}

/**
 * The places a ticket stands for: those a piece of its order line took when
 * it was sold, else what its kind takes now.
 *
 * @param array $ticket order_item_id (0 or left out for a sample),
 *                      calendar_event_id, product_id
 * @return int
 */
function pg_event_ticket_sold_places(array $ticket)
{
    $id = (int) ($ticket['order_item_id'] ?? 0);
    $sold = (($id > 0) && pg_schema_has('order_items', 'piece_places')) ? db_value("SELECT piece_places FROM order_items WHERE id = '" . $id . "'") : null;

    return is_numeric($sold) ? (int) $sold : pg_event_ticket_piece_places($ticket['calendar_event_id'], $ticket['product_id']);
}

/**
 * Order lines with piece_places: the places a piece of each line's kind takes
 * now (pg_event_ticket_piece_places()).
 *
 * @param array $lines rows with calendar_event_id and product_id
 * @return array
 */
function pg_reservation_lines_with_places(array $lines)
{
    pg_event_ticket_kind_rows(array_column($lines, 'calendar_event_id'));

    foreach ($lines as $index => $line) {
        $lines[$index]['piece_places'] = pg_event_ticket_piece_places($line['calendar_event_id'], $line['product_id']);
    }

    return $lines;
}

/**
 * The places one piece of an order line takes, as SQL over order_items: those
 * kept at the sale, else its kind's; 1 for an event without rows.
 *
 * @param int $event_id
 * @return string
 */
function pg_event_ticket_places_sql($event_id)
{
    $case = '';

    foreach (pg_event_ticket_kinds($event_id, 0) as $kind) {
        $case .= ' WHEN ' . $kind['product_id'] . ' THEN ' . $kind['places'];
    }

    $now = ($case === '') ? '1' : '(CASE order_items.product_id' . $case . ' ELSE 1 END)';

    return pg_schema_has('order_items', 'piece_places') ? 'COALESCE(order_items.piece_places, ' . $now . ')' : $now;
}

/**
 * Whether an event sells the product, as SQL over products: as its own
 * product or as one of its kinds.
 *
 * @return string
 */
function pg_event_ticket_product_sql()
{
    $sql = 'EXISTS (SELECT 1 FROM calendar_events WHERE calendar_events.product_id = products.id)';

    if (pg_event_ticket_kinds_ready()) {
        $sql .= ' OR EXISTS (SELECT 1 FROM calendar_event_products WHERE calendar_event_products.product_id = products.id)';
    }

    return '(' . $sql . ')';
}

/**
 * The pieces of each kind placed orders hold on the dates of events:
 * cancelled orders and units a refund took hold none.
 *
 * @param int[] $event_ids
 * @param int   $except_order_id an order left out, 0 for none
 * @return array event id => date => product id => pieces
 */
function pg_event_kind_pieces_read(array $event_ids, $except_order_id = 0)
{
    $event_ids = array_map('intval', $event_ids);
    $of = "order_items.calendar_event_id IN (" . implode(',', $event_ids) . ")";
    $sold = array_fill_keys($event_ids, array());

    foreach ($event_ids ? (array) db_items(
        "SELECT order_items.calendar_event_id, order_items.recurrence_number, order_items.product_id,
            SUM(GREATEST(CAST(order_items.quantity AS SIGNED) - " . pg_calendar_event_returned_sql($of) . ", 0)) AS pieces
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (" . $of . ") AND (order_items.order_id <> '" . (int) $except_order_id . "')
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . "
        GROUP BY order_items.calendar_event_id, order_items.recurrence_number, order_items.product_id") : array() as $row) {
        $sold[(int) $row['calendar_event_id']][(int) $row['recurrence_number']][(int) $row['product_id']] = (int) $row['pieces'];
    }

    return $sold;
}

/**
 * pg_event_kind_pieces_read() for one event: as pg_event_ticket_kinds_prime()
 * read it, else read now, since one request may sell and cancel many orders.
 *
 * @param int $event_id
 * @param int $except_order_id such a question always reads the orders
 * @return array date => product id => pieces
 */
function pg_event_kind_pieces_sold($event_id, $except_order_id = 0)
{
    $cache = &pg_event_ticket_kinds_cache();
    $event_id = (int) $event_id;

    if (((int) $except_order_id === 0) && isset($cache['sold'][$event_id])) {
        return $cache['sold'][$event_id];
    }

    return pg_event_kind_pieces_read(array($event_id), $except_order_id)[$event_id];
}

/**
 * Reads at once what a list of events asks of their kinds one by one: the
 * rows, the pieces sold of those with a most per date, and the products of
 * their kinds.
 *
 * @param int[] $event_ids
 * @return void
 */
function pg_event_ticket_kinds_prime(array $event_ids)
{
    $cache = &pg_event_ticket_kinds_cache();
    $limited = array();
    $offered = array();

    foreach (pg_event_ticket_kind_rows($event_ids) as $event_id => $rows) {
        $offered += pg_event_ticket_offer_products(pg_event_ticket_kinds_of($rows, 0));

        if ($rows && (max(array_map('intval', array_column($rows, 'max_per_date'))) > 0) && !isset($cache['sold'][$event_id])) {
            $limited[] = $event_id;
        }
    }

    if ($limited) {
        $cache['sold'] += pg_event_kind_pieces_read($limited);
    }

    if ($offered) {
        $cache['products'] = pg_event_ticket_products_read($offered) + array_fill_keys($offered, null) + $cache['products'];
    }
}

/**
 * How many more pieces of a kind a date may sell by the kind's most per date.
 *
 * @param array $kind     one of pg_event_ticket_kinds()
 * @param int   $event_id
 * @param int   $date     the date the places are counted on
 *                        (pg_stock_notify_event_date())
 * @param int   $except_order_id
 * @return int|null null for a kind without one
 */
function pg_event_kind_left(array $kind, $event_id, $date, $except_order_id = 0)
{
    if ($kind['max_per_date'] < 1) {
        return null;
    }

    $sold = pg_event_kind_pieces_sold($event_id, $except_order_id);

    return max(0, $kind['max_per_date'] - (int) ($sold[(int) $date][$kind['product_id']] ?? 0));
}

/**
 * How many pieces of a kind a cart line gets on a date, after the lines
 * before it took theirs. What it gets is added to $taken and $pieces. Pure.
 *
 * @param array      $taken   date key => places taken by the lines before
 * @param array      $pieces  date and product key => pieces taken before
 * @param string     $key     the event and its date
 * @param array      $kind    one of pg_event_ticket_kinds()
 * @param int        $wanted
 * @param int|null   $spots   the date's places left before any line, null for
 *                            an event that does not limit them
 * @param int|null   $left    pg_event_kind_left()
 * @return int
 */
function pg_event_kind_take(array &$taken, array &$pieces, $key, array $kind, $wanted, $spots, $left)
{
    $piece_key = $key . ':' . $kind['product_id'];
    $allowed = max(0, (int) $wanted);

    if (($spots !== null) && ($kind['places'] > 0)) {
        $allowed = min($allowed, (int) floor(max(0, (int) $spots - ($taken[$key] ?? 0)) / $kind['places']));
    }

    if ($left !== null) {
        $allowed = min($allowed, max(0, $left - ($pieces[$piece_key] ?? 0)));
    }

    $taken[$key] = ($taken[$key] ?? 0) + ($allowed * $kind['places']);
    $pieces[$piece_key] = ($pieces[$piece_key] ?? 0) + $allowed;

    return $allowed;
}

/**
 * The lines of a cart whose piece takes no place and stands beside no piece
 * of the same date that takes one. Pure.
 *
 * @param array $lines order item id => array(date key, places a piece takes,
 *                     pieces)
 * @return int[] order item ids
 */
function pg_event_kind_lines_alone(array $lines)
{
    $beside = array();
    $alone = array();

    foreach ($lines as $line) {
        if (($line[1] > 0) && ($line[2] > 0)) {
            $beside[$line[0]] = true;
        }
    }

    foreach ($lines as $id => $line) {
        if (($line[1] < 1) && !isset($beside[$line[0]])) {
            $alone[] = (int) $id;
        }
    }

    return $alone;
}

/**
 * The kinds an order took past their most per date, while others were paying
 * at the same time: the pieces it asked and the pieces that were left, as
 * pg_reservation_spots_short() counts places.
 *
 * @param int $order_id
 * @return array asked, had: 0 and 0 for none
 */
function pg_event_kinds_short($order_id)
{
    $short = array('asked' => 0, 'had' => 0);

    if (!pg_event_ticket_kinds_ready()) {
        return $short;
    }

    foreach ((array) db_items(
        "SELECT order_items.calendar_event_id, order_items.recurrence_number, order_items.product_id, SUM(order_items.quantity) AS pieces
        FROM order_items
        INNER JOIN calendar_event_products ON (calendar_event_products.calendar_event_id = order_items.calendar_event_id)
            AND (calendar_event_products.product_id = order_items.product_id) AND (calendar_event_products.max_per_date > 0)
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        GROUP BY order_items.calendar_event_id, order_items.recurrence_number, order_items.product_id") as $row) {
        $kind = pg_event_ticket_kind(pg_event_ticket_kinds($row['calendar_event_id'], 0), $row['product_id']);
        $left = $kind ? pg_event_kind_left($kind, $row['calendar_event_id'], $row['recurrence_number'], $order_id) : null;

        if (($left !== null) && ((int) $row['pieces'] > $left)) {
            $short['asked'] += (int) $row['pieces'];
            $short['had'] += $left;
        }
    }

    return $short;
}

/**
 * The dates where pieces given back open a kind that has a most per date,
 * whether or not the date's own places moved. What was read of the pieces
 * sold is dropped, as one request may cancel many orders.
 *
 * @param array $lines rows with calendar_event_id, recurrence_number,
 *                     product_id, recurrence and separate_reservations
 * @return array list of array(calendar_event_id, recurrence_number)
 */
function pg_event_kind_dates_freed(array $lines)
{
    $dates = array();
    $cache = &pg_event_ticket_kinds_cache();
    $cache['sold'] = array();

    foreach ($lines as $line) {
        $kind = pg_event_ticket_kind(pg_event_ticket_kinds($line['calendar_event_id'], 0), $line['product_id'] ?? 0);

        if ($kind && ($kind['max_per_date'] > 0)) {
            $dates[] = array((int) $line['calendar_event_id'], pg_stock_notify_event_date($line, (int) $line['recurrence_number']));
        }
    }

    return array_values(array_unique($dates, SORT_REGULAR));
}

/**
 * The product fields of get_calendar_event()'s row, for some products.
 *
 * @param int[] $product_ids
 * @return array product id => fields
 */
function pg_event_ticket_products_read(array $product_ids)
{
    $products = array();

    foreach ((array) db_items(
        "SELECT products.id AS product_id, products.enabled AS product_enabled, products.inventory,
            " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder, products.out_of_stock_message
        FROM products
        WHERE products.id IN (" . implode(',', array_map('intval', $product_ids)) . ")") as $row) {
        $products[(int) $row['product_id']] = $row;
    }

    return $products;
}

/**
 * How many units of a product the site can sell. Pure.
 *
 * @param array $product inventory, inventory_quantity, backorder
 * @return int|null null for no limit
 */
function pg_event_ticket_product_stock(array $product)
{
    return (((int) $product['inventory'] === 1) && ((int) $product['backorder'] !== 1)) ? max(0, (int) $product['inventory_quantity']) : null;
}

/**
 * The products an event may be offered by: its kinds that take a place. Pure.
 *
 * @param array $kinds pg_event_ticket_kinds()
 * @return array product id => product id
 */
function pg_event_ticket_offer_products(array $kinds)
{
    $products = array();

    foreach ($kinds as $kind) {
        if ($kind['places'] > 0) {
            $products[$kind['product_id']] = $kind['product_id'];
        }
    }

    return $products;
}

/**
 * get_calendar_event()'s row with the kind that answers for the date in place
 * of the event's own product, for an event with rows; as it is without. That
 * is the first kind that can still be bought, so a date reads full only when
 * every kind is; with none left the first one offered.
 *
 * @param array    $row   id, product_id, product_enabled, inventory,
 *                        inventory_quantity, backorder, out_of_stock_message
 * @param int|null $spots the date's places left, null for no limit
 * @param int      $date  the date the places are counted on
 * @return array the row with kind: the kind that answers, null for none
 */
function pg_event_ticket_offer_row(array $row, $spots = null, $date = 0)
{
    $rows = pg_event_ticket_kind_rows(array($row['id']));
    $rows = $rows[(int) $row['id']] ?? array();
    $row['kind'] = null;

    if (!$rows) {
        return $row;
    }

    $kinds = pg_event_ticket_kinds_of($rows, 0);
    $kind = pg_event_ticket_kind_offered($kinds);
    $wanted = pg_event_ticket_offer_products($kinds);
    $products = array_intersect_key(pg_event_ticket_kinds_cache()['products'], $wanted);

    if (array_diff_key($wanted, $products)) {
        $products = pg_event_ticket_products_read($wanted);
    }

    foreach ($kinds as $one) {
        if ($one['sold'] && ($one['places'] > 0) && isset($products[$one['product_id']]) && (pg_event_ticket_product_stock($products[$one['product_id']]) !== 0)
            && (($spots === null) || ((int) $spots >= $one['places'])) && (pg_event_kind_left($one, $row['id'], $date) !== 0)) {
            $kind = $one;
            break;
        }
    }

    if ($kind) {
        $row = array_merge($row, $products[$kind['product_id']] ?? array('product_id' => null, 'product_enabled' => null));
    }

    $row['kind'] = $kind;

    return $row;
}

/**
 * Whether an event's date is full for the kind that answers for it
 * (pg_event_ticket_offer_row()): fewer places are left than one piece takes,
 * or the kind has sold its most per date. Pure.
 *
 * @param array $event get_calendar_event(): limit_reservations,
 *                     number_of_remaining_spots, piece_places, kind_left
 * @return bool
 */
function pg_event_date_full(array $event)
{
    if (isset($event['kind_left']) && ((int) $event['kind_left'] < 1)) {
        return true;
    }

    return ((int) ($event['limit_reservations'] ?? 0) === 1)
        && ((int) ($event['number_of_remaining_spots'] ?? 0) < max(1, (int) ($event['piece_places'] ?? 1)));
}

/**
 * Whether the sale of a date has closed before the date starts. Pure.
 *
 * @param mixed $start   the date's start in the site's zone, Y-m-d H:i:s
 * @param mixed $minutes calendar_events.reservations_close_minutes, 0 for a
 *                       sale that runs until the date ends
 * @param int   $now
 * @return bool
 */
function pg_event_sale_closed($start, $minutes, $now)
{
    $start = ((int) $minutes > 0) ? strtotime((string) $start) : false;

    return ($start !== false) && ($start - ((int) $minutes * 60) <= (int) $now);
}

/**
 * Whether the sale has closed for a reservation line. A line of a repeating
 * event whose dates share their places is good for each of them, so its sale
 * is open as long as one date still sells. Pure but for the site's zone.
 *
 * @param array $event   get_calendar_event() of the line's date
 * @param int[] $removed the dates taken off the calendar
 * @param int   $now
 * @return bool
 */
function pg_event_sale_closed_for_line(array $event, array $removed, $now)
{
    $minutes = (int) ($event['reservations_close_minutes'] ?? 0);

    if (!pg_event_sale_closed($event['start_date_and_time'], $minutes, $now)) {
        return false;
    }

    if (!pg_stock_notify_event_shared($event)) {
        return true;
    }

    // A date still sells when its start is further away than the closing time.
    $series = array(
        'recurrence' => $event['recurrence'],
        'recurrence_number' => $event['total_recurrence_number'],
        'recurrence_type' => $event['recurrence_type'],
        'recurrence_month_type' => $event['recurrence_month_type'],
        'start_time' => $event['start_date_and_time'],
        'end_time' => $event['start_date_and_time']);

    foreach ((array) $event['recurrence_days'] as $day => $on) {
        $series['recurrence_day_' . $day] = $on;
    }

    return !pg_calendar_event_repeat_left($series, $removed, (int) $now + ($minutes * 60) + 1);
}

/**
 * What a visitor reads for a date whose sale has closed.
 *
 * @return string plain text
 */
function pg_event_sale_closed_text()
{
    return lang('Closed: reservations for this date have ended.');
}

/**
 * Minutes before the start as a person writes them: the largest unit that
 * holds them whole. Pure.
 *
 * @param mixed $minutes
 * @return array number ('' for none), unit (minutes, hours or days)
 */
function pg_event_sale_close_parts($minutes)
{
    $minutes = max(0, (int) $minutes);

    if ($minutes === 0) {
        return array('', 'minutes');
    }

    foreach (array('days' => 1440, 'hours' => 60) as $unit => $size) {
        if ($minutes % $size === 0) {
            return array((string) ($minutes / $size), $unit);
        }
    }

    return array((string) $minutes, 'minutes');
}

/**
 * The reverse of pg_event_sale_close_parts(). Pure.
 *
 * @param mixed $number
 * @param mixed $unit
 * @return int|null null for a number that is none or is too large
 */
function pg_event_sale_close_minutes($number, $unit)
{
    $sizes = array('minutes' => 1, 'hours' => 60, 'days' => 1440);
    $number = is_scalar($number) ? trim((string) $number) : 'x';

    if ($number === '') {
        return 0;
    }

    if (!preg_match('/^\d{1,9}$/', $number) || !is_string($unit) || !isset($sizes[$unit])) {
        return null;
    }

    $minutes = (int) $number * $sizes[$unit];

    return ($minutes <= PG_EVENT_SALE_CLOSE_MAX) ? $minutes : null;
}

/**
 * Whether kinds are what an event without rows sells: one product, one place
 * a piece, no most per date. Pure.
 *
 * @param array $kinds
 * @return bool
 */
function pg_event_ticket_kinds_plain(array $kinds)
{
    $kinds = array_values($kinds);

    return !$kinds || ((count($kinds) === 1) && ((int) $kinds[0]['places'] === 1) && ((int) $kinds[0]['max_per_date'] === 0));
}

/**
 * Stores an event's kinds in the order given and keeps
 * calendar_events.product_id the first of them. One plain product needs no
 * row, so such an event stays as it was.
 *
 * @param int   $event_id
 * @param array $kinds    product_id, places, max_per_date
 * @return bool
 */
function pg_event_ticket_kinds_save($event_id, array $kinds)
{
    $event_id = (int) $event_id;
    $kinds = array_values($kinds);

    if (($event_id <= 0) || !pg_event_ticket_kinds_ready()) {
        return false;
    }

    // One save at a time, whatever its event: the DELETE of an event without
    // rows locks the gap its neighbours insert into, so two events made at
    // the same moment met in a deadlock and one was left half made.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');
    $turn = pg_turn_take('calendar_event_products');

    db_q("START TRANSACTION");
    $ok = (bool) db_q("DELETE FROM calendar_event_products WHERE calendar_event_id = ?", array((string) $event_id));

    foreach (pg_event_ticket_kinds_plain($kinds) ? array() : $kinds as $place => $kind) {
        $ok = $ok && db_q(
            "INSERT INTO calendar_event_products (calendar_event_id, product_id, places, sort_order, max_per_date) VALUES (?, ?, ?, ?, ?)",
            array((string) $event_id, (string) (int) $kind['product_id'], (string) (int) $kind['places'], (string) ($place + 1), (string) (int) $kind['max_per_date']));
    }

    if ($kinds) {
        $ok = $ok && db_q("UPDATE calendar_events SET product_id = ? WHERE id = ?", array((string) (int) $kinds[0]['product_id'], (string) $event_id));
    }

    $ok = db_q($ok ? "COMMIT" : "ROLLBACK") && $ok;
    pg_turn_give($turn);
    pg_event_ticket_kinds_cache(true);

    return $ok;
}

/**
 * Stores when an event's sale closes, once its column is there.
 *
 * @param int $event_id
 * @param int $minutes
 * @return void
 */
function pg_event_sale_close_save($event_id, $minutes)
{
    if (pg_schema_has('calendar_events', 'reservations_close_minutes')) {
        db_q("UPDATE calendar_events SET reservations_close_minutes = ? WHERE id = ?", array((string) max(0, (int) $minutes), (string) (int) $event_id));
    }
}

/**
 * An event's closing time as stored, 0 before its column is there.
 *
 * @param int $event_id
 * @return int
 */
function pg_event_sale_close_stored($event_id)
{
    return pg_schema_has('calendar_events', 'reservations_close_minutes')
        ? (int) db_value("SELECT reservations_close_minutes FROM calendar_events WHERE id = '" . (int) $event_id . "'") : 0;
}

/**
 * Gives a duplicated event the kinds and the closing time of the original.
 *
 * @param int $from
 * @param int $to
 * @return bool
 */
function pg_event_ticket_kinds_copy($from, $to)
{
    pg_event_sale_close_save($to, pg_event_sale_close_stored($from));

    $kinds = pg_event_ticket_kinds($from);

    return !$kinds || !pg_event_ticket_kinds_ready() || pg_event_ticket_kinds_save($to, $kinds);
}

/**
 * Tells those waiting for a date of an event whose kinds or closing time were
 * changed: only a date that can be reserved now mails anybody.
 *
 * @param int $event_id
 * @return void
 */
function pg_event_ticket_kinds_told($event_id)
{
    if (!pg_stock_notify_event_on()) {
        return;
    }

    pg_stock_notify_event_freed(array_map(function ($date) use ($event_id) {
        return array((int) $event_id, (int) $date);
    }, (array) db_values("SELECT DISTINCT recurrence_number FROM stock_notify
        WHERE (calendar_event_id = '" . (int) $event_id . "') AND (sent_at = 0)")));
}

/**
 * Removes a deleted event's kinds.
 *
 * @param int $event_id
 * @return void
 */
function pg_event_ticket_kinds_forget_event($event_id)
{
    if (pg_event_ticket_kinds_ready()) {
        db_q("DELETE FROM calendar_event_products WHERE calendar_event_id = ?", array((string) (int) $event_id));
        pg_event_ticket_kinds_cache(true);
    }
}

/**
 * Takes a deleted product out of the events that sold it as one of their
 * kinds; the first kind left becomes the event's product. Tickets already
 * sold stay as they are.
 *
 * @param int $product_id
 * @return void
 */
function pg_event_ticket_kinds_forget_product($product_id)
{
    if (((int) $product_id <= 0) || !pg_event_ticket_kinds_ready()) {
        return;
    }

    $events = (array) db_values("SELECT calendar_event_id FROM calendar_event_products WHERE product_id = '" . (int) $product_id . "'");

    foreach ($events as $event_id) {
        $left = array_values(array_filter(pg_event_ticket_kinds($event_id), function ($kind) use ($product_id) {
            return $kind['product_id'] !== (int) $product_id;
        }));

        if ($left) {
            pg_event_ticket_kinds_save($event_id, $left);
        } else {
            pg_event_ticket_kinds_forget_event($event_id);
        }
    }
}
