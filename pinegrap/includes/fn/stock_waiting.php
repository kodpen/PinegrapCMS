<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Goods that come in go to the orders that already wait for them.
 *
 * An order sold on back order, before its day or beyond the stock took fewer
 * units than it asked (order_items.stock_taken below the quantity, a bundle's
 * component rows the same). Whatever raises a product's stock afterwards
 * calls pg_stock_give_waiting() once its own write is done: the waiting lines
 * take their units, the oldest first and a part when no more is there, and
 * what is left is on sale and announced.
 *
 * A line that takes is written as a sale's take writes it, so a cancel puts
 * its units back, Pack counts them as held and Stock Planning no longer
 * counts them as owed, each by its own reader.
 *
 * Loaded with require_once where it is needed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

/**
 * The read of the lines whose sale took fewer units than it asked: active
 * lines with a delivery, of complete or exported orders since $since, and a
 * counter sale's pre-orders not handed over yet. A bundle line asks and takes on its component rows. Lines
 * with no record (stock_taken NULL) are left out. Pure.
 *
 * @param int[]  $product_ids
 * @param int|string $since  unix time, or the condition itself on o and oi
 * @param string $active_sql pg_order_item_active_sql('oi')
 * @param bool   $components order_item_components has stock_taken
 * @param bool   $locations  orders has stock_location_id
 * @param string $counter    pg_counter_line_waits_sql('oi', 'o')
 * @return string '' when no product is asked
 */
function pg_stock_waiting_sql(array $product_ids, $since, $active_sql, $components, $locations = false, $counter = '(1 = 0)')
{
    $ids = array();

    foreach ($product_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    if (!$ids) {
        return '';
    }

    $in = implode(',', $ids);
    $order = "oi.id AS order_item_id, oi.order_id, o.order_number, o.order_date, "
        . ($locations ? 'o.stock_location_id' : '0') . " AS stock_location_id";
    $orders = "JOIN orders o ON o.id = oi.order_id
        WHERE o.status IN ('complete', 'exported')
        AND ((o.type <> 'local' AND oi.ship_to_id > 0) OR " . $counter . ")
        AND " . (is_int($since) ? 'o.order_date >= ' . $since : $since) . (string) $active_sql;

    $sql = "SELECT 'order_items' AS row_table, oi.id AS row_id, " . $order . ",
            oi.product_id, 1 AS per_unit, oi.quantity AS asked, oi.stock_taken AS taken
        FROM order_items oi
        " . $orders . "
        AND oi.product_id IN (" . $in . ")
        AND oi.stock_taken IS NOT NULL AND oi.stock_taken < oi.quantity";

    if ($components) {
        $sql .= "
        UNION ALL
        SELECT 'order_item_components' AS row_table, c.id AS row_id, " . $order . ",
            c.product_id, c.quantity AS per_unit, c.quantity * oi.quantity AS asked, c.stock_taken AS taken
        FROM order_item_components c
        JOIN order_items oi ON oi.id = c.order_item_id
        " . $orders . "
        AND c.product_id IN (" . $in . ")
        AND c.stock_taken IS NOT NULL AND c.stock_taken < c.quantity * oi.quantity";
    }

    return $sql;
}

/**
 * How many units a line still waits for: what is still to send less what its
 * sale took and has not been sent yet, never more than the sale fell short
 * of. Pure.
 *
 * @param int   $asked    units the line asked of the product
 * @param int   $taken    units it took from the stock
 * @param int   $per_unit units of the product in one unit of the line
 * @param array $state    the line in pg_units_to_send(): sent, to_send (0
 *                        when nothing is known of an old order)
 * @return int
 */
function pg_stock_waiting_owed($asked, $taken, $per_unit, array $state)
{
    $per_unit = max(1, (int) $per_unit);
    $taken = max(0, (int) $taken);
    $here = max(0, $taken - $per_unit * max(0, (int) ($state['sent'] ?? 0)));

    return max(0, min((int) $asked - $taken, $per_unit * max(0, (int) ($state['to_send'] ?? 0)) - $here));
}

/**
 * The lines that wait, the oldest first, from the read's rows. Pure.
 *
 * @param array $rows  pg_stock_waiting_sql()
 * @param array $units pg_orders_units_to_send() of their orders
 * @return array rows with whole numbers and owed (above 0)
 */
function pg_stock_waiting_of(array $rows, array $units)
{
    $lines = array();

    foreach ($rows as $row) {
        foreach (array('row_id', 'order_item_id', 'order_id', 'order_date', 'stock_location_id', 'product_id', 'per_unit', 'asked', 'taken') as $column) {
            $row[$column] = (int) $row[$column];
        }

        $row['owed'] = pg_stock_waiting_owed($row['asked'], $row['taken'], $row['per_unit'],
            $units[$row['order_id']][$row['order_item_id']] ?? array());

        if ($row['owed'] > 0) {
            $lines[] = $row;
        }
    }

    usort($lines, function ($a, $b) {
        foreach (array('order_date', 'order_id', 'order_item_id', 'row_id') as $column) {
            if ($a[$column] !== $b[$column]) {
                return ($a[$column] < $b[$column]) ? -1 : 1;
            }
        }

        return 0;
    });

    return $lines;
}

/**
 * The order that is being deleted: its lines still stand while its units go
 * back, and would take what they give. With an id it is kept, 0 ends it.
 *
 * @param int|null $order_id null only asks
 * @return int 0 for none
 */
function pg_stock_waiting_leaving($order_id = null)
{
    static $leaving = 0;

    if ($order_id !== null) {
        $leaving = max(0, (int) $order_id);
    }

    return $leaving;
}

/**
 * The lines that wait for units of the products, the oldest first.
 *
 * @param int[]         $product_ids
 * @param callable|null $select      reads an SQL statement's rows, false when
 *                                   it failed; db_items() when null
 * @return array|false pg_stock_waiting_of(); false when the read failed
 */
function pg_stock_waiting_lines(array $product_ids, $select = null)
{
    if (!pg_stock_taken_ready('order_items')) {
        return array();
    }

    $sql = pg_stock_waiting_sql(
        $product_ids,
        pg_preorder_line_recent_sql(PG_PICK_WAITING_DAYS, time(), 'o', 'oi'),
        pg_order_item_active_sql('oi'),
        pg_bundles_ready() && pg_stock_taken_ready('order_item_components'),
        pg_schema_has('orders', 'stock_location_id'),
        pg_counter_line_waits_sql('oi', 'o'));

    if ($sql === '') {
        return array();
    }

    $rows = ($select === null) ? db_items($sql) : $select($sql);

    if ($rows === false) {
        return false;
    }

    $leaving = pg_stock_waiting_leaving();

    if ($leaving > 0) {
        $rows = array_filter((array) $rows, function ($row) use ($leaving) {
            return (int) $row['order_id'] !== $leaving;
        });
    }

    return $rows ? pg_stock_waiting_of((array) $rows, pg_orders_units_to_send(array_column($rows, 'order_id'))) : array();
}

/**
 * Who takes what of the units that are there: each line in turn at its
 * order's location, a part when no more is left. Nothing is taken from
 * another location. Pure.
 *
 * @param array $lines     pg_stock_waiting_of() rows of one product, each with
 *                         location_id
 * @param array $available location id => units (0 => the stock without
 *                         locations)
 * @return array list of 'line' (the row) and 'units' (above 0)
 */
function pg_stock_waiting_plan(array $lines, array $available)
{
    $plan = array();

    foreach ($lines as $line) {
        $location_id = (int) $line['location_id'];
        $units = min((int) $line['owed'], (int) ($available[$location_id] ?? 0));

        if ($units > 0) {
            $available[$location_id] -= $units;
            $plan[] = array('line' => $line, 'units' => $units);
        }
    }

    return $plan;
}

/**
 * The plan for a product as it stands, or as it would stand with $total.
 *
 * @param int           $product_id
 * @param int|null      $total  the stock to plan with; the difference to the
 *                              stock now lands at the default location
 * @return array pg_stock_waiting_plan()
 */
function pg_stock_waiting_plan_now($product_id, $total = null)
{
    $lines = pg_stock_waiting_lines(array((int) $product_id));

    if (!$lines) {
        return array();
    }

    $now = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");
    $rows = pg_stock_rows($product_id);
    $default_id = pg_stock_default_location();
    $available = $rows ? $rows : array($default_id => $now);

    if ($total !== null) {
        $available[$default_id] = max(0, (int) ($available[$default_id] ?? 0) + (int) $total - $now);
    }

    $locations = pg_stock_has_locations() ? pg_stock_locations() : array();

    // Units at a location closed to sale are nobody's, also when the order's
    // own location was closed since: its line waits.
    $available = array_diff_key($available, array_flip(pg_stock_closed_ids($locations)));

    foreach ($lines as $index => $line) {
        $lines[$index]['location_id'] = $locations ? (int) pg_stock_resolve_location($locations, $line['stock_location_id']) : 0;

        // An order whose location no longer exists is sent from the default.
        if ($locations && !$lines[$index]['location_id']) {
            $lines[$index]['location_id'] = $default_id;
        }
    }

    return pg_stock_waiting_plan($lines, $available);
}

/**
 * One line's take: the line is locked first, so it still holds the figure it
 * was read with and its order still stands, then the units leave the stock by
 * the guarded writer and the line is raised. All in one transaction: a server
 * that stops in between leaves no unit that is neither in the stock nor on
 * the line, and none is taken twice when the line is served again.
 *
 * @param int   $product_id
 * @param array $line  pg_stock_waiting_plan()'s line
 * @param int   $units above 0
 * @return int the units the line took
 */
function pg_stock_waiting_take($product_id, array $line, $units)
{
    $table = ($line['row_table'] === 'order_item_components') ? 'order_item_components' : 'order_items';

    db("START TRANSACTION");

    $waits = db_value("SELECT " . $table . ".id FROM " . $table . "
        INNER JOIN orders ON orders.id = " . $table . ".order_id
        WHERE (" . $table . ".id = '" . (int) $line['row_id'] . "')
            AND (" . $table . ".stock_taken = '" . (int) $line['taken'] . "')
            AND (orders.status IN ('complete', 'exported'))
        FOR UPDATE");

    $taken = $waits ? pg_stock_change_from_row($product_id, $line['location_id'],
        function ($at_location) use ($units) {
            return -pg_stock_sale_amount($units, $at_location);
        },
        'checkout', (string) $line['order_number'],
        array('note' => pg_log_lang(array('string' => 'Taken for an order that waited for the goods.')), 'transaction' => false)) : array('ok' => false);

    $got = $taken['ok'] ? -(int) $taken['delta'] : 0;

    if ($got <= 0) {
        db("ROLLBACK");

        return 0;
    }

    db("UPDATE " . $table . " SET stock_taken = '" . ((int) $line['taken'] + $got) . "'" . (pg_stock_returned_ready($table) ? ', ' . pg_stock_returned_taken_sql($got) : '') . " WHERE id = '" . (int) $line['row_id'] . "'");
    db("COMMIT");

    return $got;
}

/**
 * The SQL of a product's lock name: one request at a time works out what the
 * lines of the product still need and gives it. Pure.
 *
 * @param int $product_id
 * @return string
 */
function pg_stock_waiting_lock_sql($product_id)
{
    return "CONCAT('pg_stock_waiting_', MD5(CONCAT(DATABASE(), ':" . (int) $product_id . "')))";
}

/**
 * @param int $product_id
 * @return bool false when another request held it for ten seconds
 */
function pg_stock_waiting_lock($product_id)
{
    return (int) db_value("SELECT GET_LOCK(" . pg_stock_waiting_lock_sql($product_id) . ", 10)") === 1;
}

/**
 * @param int $product_id
 * @return void
 */
function pg_stock_waiting_unlock($product_id)
{
    db_value("SELECT RELEASE_LOCK(" . pg_stock_waiting_lock_sql($product_id) . ")");
}

/**
 * Give a product's waiting orders their units of the stock that is there.
 * One product is served by one request at a time, so of two deliveries at
 * the same moment the second reads what the first gave; a sale or a cancel
 * beside it is met by the guards of pg_stock_waiting_take().
 *
 * The caller announces the product with the stock that is left. A product
 * that had none before and has none left was sold out all along, so it keeps
 * the day it ran out.
 *
 * @param int  $product_id
 * @param bool $was_out    the stock was 0 before the goods came in
 * @return int the units given
 */
function pg_stock_waiting_serve($product_id, $was_out)
{
    $product_id = (int) $product_id;

    if (!pg_stock_waiting_lines(array($product_id)) || pg_bundle_ids_among(array($product_id))) {
        return 0;
    }

    $locked = pg_stock_waiting_lock($product_id);
    $given = 0;
    $orders = array();

    // Another pass only when a line was lost to another writer: the next line
    // may take its units.
    for ($pass = 0; $pass < 3; $pass++) {
        $lost = false;

        foreach (pg_stock_waiting_plan_now($product_id) as $step) {
            $got = pg_stock_waiting_take($product_id, $step['line'], $step['units']);
            $lost = $lost || ($got < $step['units']);

            if ($got > 0) {
                $given += $got;
                $orders[(int) $step['line']['order_id']] = (string) $step['line']['order_number'];
            }
        }

        if (!$lost) {
            break;
        }
    }

    if ($locked) {
        pg_stock_waiting_unlock($product_id);
    }

    if ($given === 0) {
        return 0;
    }

    db("UPDATE products
        SET " . ($was_out ? '' : "out_of_stock_timestamp = IF(inventory_quantity <= 0 AND out_of_stock <> '1', UNIX_TIMESTAMP(), out_of_stock_timestamp), ") . "
            out_of_stock = IF(inventory_quantity <= 0, '1', '0'),
            timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $product_id . "'");

    $product = db_item("SELECT name, short_description, inventory_quantity FROM products WHERE id = '" . $product_id . "'");
    $note = array(
        'name'   => pg_product_pair_name($product['name'], $product['short_description']),
        'given'  => $given,
        'orders' => array_values($orders),
        'left'   => (int) $product['inventory_quantity'],
    );

    pg_stock_waiting_given($note);
    log_activity(pg_staff_lang(function () use ($note) {
        return lang(pg_stock_waiting_sentence($note));
    }));

    return $given;
}

/**
 * Goods came in: the orders that already wait take their units, the rest is
 * on sale. Every writer that raises a product's stock calls it after its own
 * write (and its commit) and before it announces the product, and announces
 * the stock that is left. Nothing happens when the stock did not rise, unless
 * the writer says that one of the product's locations got units while others
 * lost as many or more ($raised).
 *
 * A product that starts to be tracked gives nothing: a line sold while it was
 * not tracked records 0 taken as well, and its units may have left long ago.
 *
 * @param int      $product_id
 * @param int|null $before     the stock before the write, null when the
 *                             product was not tracked
 * @param bool     $raised     a location open to sale got units, whatever the
 *                             total did
 * @return int the units given to waiting orders
 */
function pg_stock_give_waiting($product_id, $before, $raised = false)
{
    if (((int) $product_id <= 0) || ($before === null) || !defined('DB_CONNECTED') || !pg_stock_taken_ready('order_items')) {
        return 0;
    }

    $product = db_item("SELECT inventory, inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");

    if (!$product || ((string) $product['inventory'] !== '1') || (!$raised && ((int) $product['inventory_quantity'] <= (int) $before))) {
        return 0;
    }

    return pg_stock_waiting_serve($product_id, (int) $before <= 0);
}

/**
 * One save moved units from one location of a product to another and its total
 * did not rise: the orders that wait at the location that got them take theirs,
 * and with the same total left the bundles, pages and marketplaces that count
 * by location are told, as after a transfer (pg_stock_transfer()). Called
 * after the writer's own commit; another total is the caller's to announce.
 *
 * @param int $product_id
 * @param int $before     the total before the save
 * @return int the total now
 */
function pg_stock_moved_between($product_id, $before)
{
    pg_stock_give_waiting($product_id, $before, true);
    $after = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "'");

    if ($after === (int) $before) {
        pg_stock_web_moved($product_id);
    }

    return $after;
}

/**
 * What this request gave to waiting orders, for the screens to say. With a
 * note it is kept, without one the kept notes are answered.
 *
 * @param array|null $note name, given, orders (numbers), left (on sale)
 * @return array
 */
function pg_stock_waiting_given($note = null)
{
    static $notes = array();

    if ($note !== null) {
        $notes[] = $note;
    }

    return $notes;
}

/**
 * A note as lang()'s array: the units the waiting orders took, their numbers
 * (the first ten) and what is on sale. Pure.
 *
 * @param array $note pg_stock_waiting_given()
 * @return array
 */
function pg_stock_waiting_sentence(array $note)
{
    $orders = array_slice($note['orders'], 0, 10);

    return array(
        'string' => '{var:1}: of the units that came in, {var:2} went to orders that already waited ({var:3}). Now on sale: {var:4}.',
        'vars' => array(
            (string) $note['name'],
            pg_format_number((int) $note['given'], 0),
            '#' . implode(', #', $orders) . ((count($note['orders']) > 10) ? ', …' : ''),
            pg_format_number((int) $note['left'], 0),
        ),
    );
}

/**
 * The sentences a screen shows after its save, plain text.
 *
 * @return string[]
 */
function pg_stock_waiting_texts()
{
    return array_map(function ($note) {
        return lang(pg_stock_waiting_sentence($note));
    }, pg_stock_waiting_given());
}
