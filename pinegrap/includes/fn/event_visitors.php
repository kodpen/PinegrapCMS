<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Visitors by kind": for a month of visits, how many pieces of each kind of
 * ticket were sold for the events' dates, how many of them were refunded and
 * how many people were checked in. A piece belongs to the month of the date
 * it was sold for, not to the day of its order.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_names.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The month asked for. Pure.
 *
 * @param mixed  $value YYYY-MM
 * @param string $today YYYY-MM-DD
 * @return array value (YYYY-MM), from and to (its first and last day), read
 *               (false when the value was no month and today's is taken)
 */
function pg_event_visitors_month($value, $today)
{
    $read = is_string($value) && (preg_match('/^(?:19|20)\d{2}-(?:0[1-9]|1[0-2])$/D', $value) === 1);
    $month = $read ? $value : substr((string) $today, 0, 7);

    return array('value' => $month, 'from' => $month . '-01', 'to' => date('Y-m-t', (int) strtotime($month . '-01 12:00:00')), 'read' => $read);
}

/**
 * The months offered in the picker, from a year ahead to two years back, with
 * the one on the screen. Pure.
 *
 * @param string $chosen YYYY-MM
 * @param string $today  YYYY-MM-DD
 * @return string[] the latest first
 */
function pg_event_visitors_months($chosen, $today)
{
    $count = (int) substr((string) $today, 0, 4) * 12 + (int) substr((string) $today, 5, 2) - 1;
    $months = array_map(function ($month) {
        return sprintf('%04d-%02d', intdiv($month, 12), $month % 12 + 1);
    }, range($count + 12, $count - 24));

    if (!in_array($chosen, $months, true)) {
        $months[] = $chosen;
        rsort($months);
    }

    return $months;
}

/**
 * The events that may hold a date of a month and were reserved: the ones this
 * person may check in, by name.
 *
 * @param array $month pg_event_visitors_month()
 * @param array $user  id, role, manage_calendars
 * @return array event id => row, as pg_check_in_event_day() reads it
 */
function pg_event_visitors_events(array $month, array $user)
{
    $events = array();

    foreach (pg_check_in_rows(
        "SELECT id, name, start_time, end_time, all_day, recurrence, recurrence_type, recurrence_month_type, recurrence_number, separate_reservations,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
        FROM calendar_events
        WHERE (start_time <= ?) AND ((recurrence = 1) OR (start_time >= ?))
            AND EXISTS (SELECT 1 FROM order_items WHERE order_items.calendar_event_id = calendar_events.id)
        ORDER BY name, id",
        array($month['to'] . ' 23:59:59', $month['from'] . ' 00:00:00')) as $row) {
        // An unknown repeat type is no repeat, as get_calendar_event() has it.
        if (!in_array((string) $row['recurrence_type'], array('day', 'week', 'month', 'year'), true)) {
            $row['recurrence'] = 0;
        }

        $events[(int) $row['id']] = $row;
    }

    return array_intersect_key($events, array_flip(pg_check_in_day_allowed($user, array_keys($events))));
}

/**
 * The pieces of events by date and kind, and the tickets checked in: a query
 * each, however many events there are. A series ticket was in on each date it
 * was entered on. Orders that were cancelled are no visit.
 *
 * @param int[] $event_ids
 * @return array sold (rows of calendar_event_id, recurrence_number,
 *               product_id, sold, refunded) and came (the same with came and
 *               sold_places, the places a piece took at the sale or null)
 */
function pg_event_visitors_rows(array $event_ids)
{
    $rows = array('sold' => array(), 'came' => array());

    if (!$event_ids) {
        return $rows;
    }

    $ids = implode(',', array_map('intval', $event_ids));
    $of = "order_items.calendar_event_id IN (" . $ids . ")";
    $rows['sold'] = pg_check_in_rows(
        "SELECT order_items.calendar_event_id, order_items.recurrence_number, order_items.product_id,
            SUM(order_items.quantity) AS sold, SUM(" . pg_calendar_event_returned_sql($of) . ") AS refunded
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (" . $of . ") AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_item_active_sql() . "
        GROUP BY order_items.calendar_event_id, order_items.recurrence_number, order_items.product_id", array());

    if (!pg_event_tickets_ready()) {
        return $rows;
    }

    $series = pg_event_ticket_checkins_ready();
    $entered = $series ? " AND NOT EXISTS (SELECT 1 FROM event_ticket_checkins WHERE (event_ticket_checkins.ticket_id = event_tickets.id) AND (event_ticket_checkins.recurrence_number = event_tickets.recurrence_number))" : '';
    $kept = pg_schema_has('order_items', 'piece_places');
    $size = $kept ? 'order_items.piece_places' : 'NULL';
    $line = $kept ? "
        LEFT JOIN order_items ON order_items.id = event_tickets.order_item_id" : '';
    $by = $kept ? ', order_items.piece_places' : '';
    $rows['came'] = pg_check_in_rows(
        "SELECT event_tickets.calendar_event_id, event_tickets.recurrence_number, event_tickets.product_id, " . $size . " AS sold_places, COUNT(*) AS came
        FROM event_tickets" . $line . "
        WHERE (event_tickets.calendar_event_id IN (" . $ids . ")) AND (event_tickets.state = 'used')" . $entered . "
        GROUP BY event_tickets.calendar_event_id, event_tickets.recurrence_number, event_tickets.product_id" . $by
        . ($series ? "
        UNION ALL
        SELECT event_tickets.calendar_event_id, event_ticket_checkins.recurrence_number, event_tickets.product_id, " . $size . " AS sold_places, COUNT(*) AS came
        FROM event_ticket_checkins
        INNER JOIN event_tickets ON event_tickets.id = event_ticket_checkins.ticket_id" . $line . "
        WHERE (event_tickets.calendar_event_id IN (" . $ids . ")) AND (event_tickets.state <> 'void')
        GROUP BY event_tickets.calendar_event_id, event_ticket_checkins.recurrence_number, event_tickets.product_id" . $by : ''), array());

    return $rows;
}

/**
 * The month's figures by event and kind. A ticket admits the places a piece
 * took at the sale, else those its kind takes, and one person where it takes none, as the door says
 * (pg_check_in_admits_text()). A series whose dates share their places is
 * sold as a whole: its pieces stand in the month of its first date, the
 * people in the month they came. Pure.
 *
 * @param array    $events pg_event_visitors_events()
 * @param array    $rows   pg_event_visitors_rows()
 * @param array    $month  pg_event_visitors_month()
 * @param callable $places (event id, product id) => places a piece takes
 * @return array rows of event_id, product_id, sold, refunded, people, in the
 *               order of the events
 */
function pg_event_visitors_by_event(array $events, array $rows, array $month, $places)
{
    $found = array();
    $inside = array();
    $days = array();

    foreach (array('sold', 'came') as $block) {
        foreach ($rows[$block] as $row) {
            $event_id = (int) $row['calendar_event_id'];
            $number = (int) $row['recurrence_number'];
            $key = $event_id . '-' . $number;

            if (!isset($events[$event_id])) {
                continue;
            }

            if (!isset($inside[$key])) {
                $days[$event_id] = $days[$event_id] ?? array();
                $day = (((int) $events[$event_id]['recurrence'] === 1) && ($number > 0))
                    ? pg_check_in_event_day($events[$event_id], $number, $days[$event_id])
                    : substr((string) $events[$event_id]['start_time'], 0, 10);
                $inside[$key] = ($day >= $month['from']) && ($day <= $month['to']);
            }

            if (!$inside[$key]) {
                continue;
            }

            $product_id = (int) $row['product_id'];
            $line = $found[$event_id][$product_id] ?? array('event_id' => $event_id, 'product_id' => $product_id, 'sold' => 0, 'refunded' => 0, 'people' => 0);
            $line['sold'] += (int) ($row['sold'] ?? 0);
            $line['refunded'] += (int) ($row['refunded'] ?? 0);
            $line['people'] += (int) ($row['came'] ?? 0) * max(1, (int) ($row['sold_places'] ?? call_user_func($places, $event_id, $product_id)));
            $found[$event_id][$product_id] = $line;
        }
    }

    $out = array();

    foreach (array_keys($events) as $event_id) {
        $out = array_merge($out, array_values($found[$event_id] ?? array()));
    }

    return $out;
}

/**
 * The same figures a row a kind, the most sold first. Pure.
 *
 * @param array $lines pg_event_visitors_by_event()
 * @param array $names product id => name
 * @return array rows of product_id, name, sold, refunded, people
 */
function pg_event_visitors_by_kind(array $lines, array $names)
{
    $kinds = array();

    foreach ($lines as $line) {
        $id = $line['product_id'];
        $kinds[$id] = $kinds[$id] ?? array('product_id' => $id, 'name' => (string) ($names[$id] ?? ''), 'sold' => 0, 'refunded' => 0, 'people' => 0);

        foreach (array('sold', 'refunded', 'people') as $figure) {
            $kinds[$id][$figure] += $line[$figure];
        }
    }

    usort($kinds, function ($a, $b) {
        return array($b['sold'], $a['name'], $a['product_id']) <=> array($a['sold'], $b['name'], $b['product_id']);
    });

    return $kinds;
}

/**
 * A line as the CSV has it: a name that a spreadsheet would read as a formula
 * is shown as text; fputcsv() does the quoting. Pure.
 *
 * @param array $line a line of pg_event_visitors_read()
 * @return array event, kind, sold, refunded, people
 */
function pg_event_visitors_csv_row(array $line)
{
    return array(pg_csv_formula_guard($line['event_label']), pg_csv_formula_guard($line['kind']), $line['sold'], $line['refunded'], $line['people']);
}

/**
 * The report of a month.
 *
 * @param array $month    pg_event_visitors_month()
 * @param array $user     id, role, manage_calendars
 * @param int   $event_id one event, 0 for all
 * @return array events (id => pg_calendar_event_names_apart(): those to choose
 *               from), lines (pg_event_visitors_by_event() with event and
 *               kind, their names, and event_label), kinds (pg_event_visitors_by_kind()), total (sold,
 *               refunded, people)
 */
function pg_event_visitors_read(array $month, array $user, $event_id = 0)
{
    $events = pg_event_visitors_events($month, $user);
    $asked = ((int) $event_id > 0) ? array_intersect_key($events, array((int) $event_id => true)) : $events;
    pg_event_ticket_kinds_prime(array_keys($asked));
    $lines = pg_event_visitors_by_event($asked, pg_event_visitors_rows(array_keys($asked)), $month, 'pg_event_ticket_piece_places');
    $products = array_unique(array_column($lines, 'product_id'));
    $names = array();

    $plain = function ($text) {
        return trim(html_entity_decode(pg_text_without_tags((string) $text), ENT_QUOTES, 'UTF-8'));
    };

    foreach ($products ? pg_check_in_rows("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', array_map('intval', $products)) . ")", array()) : array() as $row) {
        $names[(int) $row['id']] = $plain($row['short_description']);
        $names[(int) $row['id']] = ($names[(int) $row['id']] !== '') ? $names[(int) $row['id']] : (string) $row['name'];
    }

    $gone = array_diff($products, array_keys($names));

    // A product deleted since is named as its last order line has it.
    foreach ($gone ? pg_check_in_rows(
        "SELECT order_items.product_id, " . pg_order_line_name_sql() . " AS name
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (
            SELECT MAX(id) FROM order_items
            WHERE (calendar_event_id IN (" . implode(',', array_map('intval', array_keys($asked))) . ")) AND (product_id IN (" . implode(',', array_map('intval', $gone)) . "))
            GROUP BY product_id)", array()) : array() as $row) {
        $names[(int) $row['product_id']] = $plain($row['name']);
    }

    $labels = pg_calendar_event_names_apart($events);

    foreach ($lines as $i => $line) {
        $lines[$i]['event_label'] = $labels[$line['event_id']];
        $lines[$i]['event'] = (string) $asked[$line['event_id']]['name'];
        $lines[$i]['kind'] = $names[$line['product_id']] ?? '';
    }

    return array(
        'events' => $labels,
        'lines'  => $lines,
        'kinds'  => pg_event_visitors_by_kind($lines, $names),
        'total'  => array('sold' => array_sum(array_column($lines, 'sold')), 'refunded' => array_sum(array_column($lines, 'refunded')), 'people' => array_sum(array_column($lines, 'people'))),
    );
}
