<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A pre-order sold at the counter waits for its hand-over.
 *
 * A counter sale (orders.type 'local') hands its goods over as it is paid,
 * but those of a running pre-order are not here yet. Such a line is written
 * at the sale with a shipped quantity of 0 that counts as typed
 * (order_items.show_shipped_quantity), beside the day it was sold with. From
 * then on it reads like a site's line: its units are still to send, goods
 * that come in are kept for it, and "Hand over the goods" on the order
 * raises the shipped quantity. One sold past the pieces in the shop before its
 * day waits for the rest alone: the units its sale took are written as handed
 * over. A counter line without that mark was handed over with
 * its sale, one sold before the mark was written too.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * A condition on an order line and its order: a counter sale's pre-order that
 * was not handed over whole. Never NULL. For MySQL and SQLite both.
 *
 * @param string    $line  the order_items row's name in the query, trusted SQL
 * @param string    $order the orders row's
 * @param bool|null $ready null reads pg_order_item_preorder_ready()
 * @return string
 */
function pg_counter_line_waits_sql($line = 'order_items', $order = 'orders', $ready = null)
{
    if (!(($ready === null) ? pg_order_item_preorder_ready() : $ready)) {
        return '(1 = 0)';
    }

    return "(" . $order . ".type = 'local' AND " . $line . ".preorder_date IS NOT NULL AND " . $line . ".show_shipped_quantity = 1 AND "
        . $line . ".shipped_quantity < " . $line . ".quantity)";
}

/**
 * A condition on an order: a counter sale with a unit in the shop that
 * "Hand over the goods" offers now. pg_counter_handover_lines() with a line
 * ready above 0, in SQL: pg_pack_line_state() and pg_pack_lines_waiting() say
 * the same of one line, and a change of either is made in both.
 *
 * The orders are found from their pre-order lines, by the index on
 * order_items.preorder_date: a shop without any pays nothing, whatever the
 * number of its orders. Never NULL. For MySQL and SQLite both.
 *
 * @param string    $today YYYY-MM-DD in the site's time zone
 * @param string    $order the orders row's name in the query, trusted SQL
 * @param bool|null $ready null reads pg_order_item_preorder_ready()
 * @return string
 */
function pg_counter_order_ready_sql($today, $order = 'orders', $ready = null)
{
    $waits = pg_counter_line_waits_sql('order_items', 'held_sale', $ready);

    if ($waits === '(1 = 0)') {
        return $waits;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_sales.php');

    $advance = pg_preorder_address_ready();
    $taken = pg_stock_taken_ready('order_items');
    $parts = pg_schema_has('order_item_components');
    $parts_taken = $parts && pg_stock_taken_ready('order_item_components');

    // A line whose sale fell short has a unit here once it took more than was
    // handed over; any other is whole here unless its pre-order is not out.
    $line_out = $advance ? pg_preorder_line_waits_sql($today, false, $taken) : '(1 = 0)';
    $here = "NOT " . $line_out;

    if ($taken) {
        $here = "CASE WHEN products.inventory <> 0 AND order_items.stock_taken < order_items.quantity"
            . " THEN order_items.stock_taken > order_items.shipped_quantity ELSE " . $here . " END";
    }

    if ($parts) {
        // A set has a unit here once every component has enough for one more.
        // In the inner query products is the component's own product. A set
        // that is a pre-order itself holds back each component that did not
        // fall short.
        $from = "SELECT 1 FROM order_item_components AS part LEFT JOIN products ON products.id = part.product_id"
            . " WHERE part.order_item_id = order_items.id AND (products.shippable IS NULL OR products.shippable <> 0 OR products.inventory <> 0)";
        $part_out = $advance ? pg_preorder_line_waits_sql($today, false, false) : '(1 = 0)';
        $short = "(1 = 0)";
        $holds = $part_out;

        if ($parts_taken) {
            $tracked = "products.inventory <> 0 AND part.stock_taken IS NOT NULL";
            $short = "(" . $tracked . " AND part.stock_taken < part.quantity * order_items.quantity)";
            $holds = "CASE WHEN " . $tracked . " THEN part.stock_taken < part.quantity * (order_items.shipped_quantity + 1) ELSE " . $part_out . " END";
        }

        $here = "CASE WHEN EXISTS (" . $from . ")"
            . " THEN NOT EXISTS (" . $from . " AND " . $holds . ")"
            . " AND NOT (" . $line_out . " AND EXISTS (" . $from . " AND CASE WHEN " . $short . " THEN 0 ELSE 1 END = 1))"
            . " ELSE " . $here . " END";
    }

    return "(" . $order . ".id IN (SELECT order_items.order_id FROM order_items"
        . " INNER JOIN orders AS held_sale ON held_sale.id = order_items.order_id"
        . " LEFT JOIN products ON products.id = order_items.product_id"
        . " WHERE held_sale.status IN ('complete', 'exported') AND " . $waits . pg_order_item_active_sql()
        . " AND CASE WHEN " . $here . " THEN 1 ELSE 0 END = 1"
        . " AND " . pg_order_line_units_left_sql('order_items')
        . " AND NOT " . pg_order_proof_line_waits_sql('order_items', 'held_sale') . "))";
}

/**
 * Marks a counter sale's line that was just stored as a pre-order
 * (pg_preorder_line_store()) as not handed over. Only goods wait: a download,
 * a membership or an event ticket is given by its own rules
 * (pg_return_counter_goods()).
 *
 * @param int $order_item_id
 * @return void
 */
function pg_counter_line_wait($order_item_id)
{
    db("UPDATE order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        SET order_items.show_shipped_quantity = 1, order_items.shipped_quantity = 0
        WHERE order_items.id = '" . (int) $order_item_id . "'
            AND orders.type = 'local'
            AND order_items.ship_to_id = 0
            AND order_items.preorder_date IS NOT NULL
            AND " . pg_counter_line_goods_sql());
}

/**
 * The day a counter line waits for because it is a pre-order that fell short,
 * and how many of its units are in the buyer's hands: those it took. Of a
 * set, one is handed over when every tracked part of it was taken. Pure.
 *
 * @param array  $line  quantity, taken (units it took, null for not
 *                      recorded), and its product's inventory, preorder,
 *                      preorder_date
 * @param array  $parts what a set is made of: per_unit (units in one set),
 *                      taken and the part's product columns; none for a
 *                      plain product
 * @param string $today YYYY-MM-DD
 * @return array day (YYYY-MM-DD, '' when no unit on pre-order is missing),
 *               handed
 */
function pg_counter_line_short(array $line, array $parts, $today)
{
    $quantity = max(0, (int) $line['quantity']);
    $handed = $quantity;
    $missing = array();

    foreach ($parts ?: array(array('per_unit' => 1) + $line) as $row) {
        $per_unit = max(1, (int) $row['per_unit']);

        if (pg_stock_taken_short($row['taken'], $per_unit * $quantity, $row['inventory'])) {
            $handed = min($handed, intdiv(max(0, (int) $row['taken']), $per_unit));
            $missing[] = $row;
        }
    }

    // A set on pre-order itself waits with any part that is missing.
    $day = '';

    foreach ($missing ? array_merge($missing, array($line)) : array() as $row) {
        // What was missing is known: the stock left now says nothing.
        $day = max($day, pg_preorder_active_date(array('inventory' => 0, 'preorder' => $row['preorder'], 'preorder_date' => $row['preorder_date']), $today));
    }

    return array('day' => $day, 'handed' => $handed);
}

/** The goods a counter line can wait for, as a condition on order_items and products. */
function pg_counter_line_goods_sql()
{
    return "order_items.calendar_event_id = 0 AND " . pg_return_counter_goods_sql(defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true));
}

/**
 * Lets a counter sale's line wait for the units that were not in the shop,
 * when its product is on pre-order until a day ahead: with a piece in stock
 * the pre-order does not run, so the line was stored without a day. Called
 * once the line took its stock; what it took is the measure, not the stock
 * there now, which another location may hold.
 *
 * @param int    $order_item_id
 * @param string $today YYYY-MM-DD in the site's time zone
 * @return string the day the line waits for, '' when it does not wait
 */
function pg_counter_line_wait_short($order_item_id, $today)
{
    if (!pg_preorder_address_ready() || !pg_stock_taken_ready('order_items')) {
        return '';
    }

    $order_item_id = (int) $order_item_id;
    $line = db_item(
        "SELECT order_items.quantity, order_items.stock_taken AS taken, products.inventory, products.preorder, products.preorder_date
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.id = '" . $order_item_id . "'
            AND orders.type = 'local'
            AND order_items.ship_to_id = 0
            AND order_items.preorder_date IS NULL
            AND " . pg_counter_line_goods_sql());

    if (!$line) {
        return '';
    }

    $parts = (pg_bundles_ready() && pg_stock_taken_ready('order_item_components')) ? (array) db_items(
        "SELECT order_item_components.quantity AS per_unit, order_item_components.stock_taken AS taken,
            products.inventory, products.preorder, products.preorder_date
        FROM order_item_components
        INNER JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_item_id = '" . $order_item_id . "'") : array();
    $short = pg_counter_line_short($line, $parts, $today);

    if ($short['day'] === '') {
        return '';
    }

    db("UPDATE order_items
        SET preorder_date = '" . e($short['day']) . "', show_shipped_quantity = 1, shipped_quantity = " . $short['handed'] . "
        WHERE order_items.id = '" . $order_item_id . "'");
    pg_preorder_out_forget();

    return $short['day'];
}

/**
 * The pre-order notes of a counter cart's lines that ask more than the shop
 * has, as pg_counter_line_wait_short() will find them at the sale:
 * pg_preorder_labels() says nothing while a piece is in stock. A cart met
 * from the shelf reads nothing.
 *
 * @param array  $lines  cart lines: product_id, quantity, inventory
 * @param int[]  $stocks the same keys => units the counter can sell
 * @param string $today  YYYY-MM-DD in the site's time zone
 * @return array product id => plain text
 */
function pg_counter_cart_labels(array $lines, array $stocks, $today)
{
    $asked = array();
    $parts = array();
    $labels = array();

    foreach ($lines as $key => $line) {
        if (pg_stock_taken_short($stocks[$key] ?? null, $line['quantity'], $line['inventory'])) {
            $asked[(int) $line['product_id']] = array('quantity' => (int) $line['quantity'], 'taken' => (int) $stocks[$key], 'inventory' => 1);
        }
    }

    if (!$asked || !pg_preorder_address_ready()) {
        return array();
    }

    $ids = implode(', ', array_keys($asked));

    if (pg_bundles_ready()) {
        $rows = (array) db_items(
            "SELECT product_bundle_items.bundle_id, product_bundle_items.product_id, product_bundle_items.quantity AS per_unit,
                products.inventory, products.inventory_quantity, products.preorder, products.preorder_date
            FROM product_bundle_items
            INNER JOIN products ON products.id = product_bundle_items.product_id
            WHERE product_bundle_items.bundle_id IN (" . $ids . ")");
        $here = pg_stock_quantities_at(array_column($rows, 'inventory_quantity', 'product_id'), pg_stock_default_location());

        foreach ($rows as $row) {
            $parts[(int) $row['bundle_id']][] = array('taken' => $here[(int) $row['product_id']] ?? (int) $row['inventory_quantity']) + $row;
        }
    }

    foreach ((array) db_items(
        "SELECT products.id, products.preorder, products.preorder_date, " . pg_preorder_ships_sql('products') . " AS preorder_ships
        FROM products
        WHERE products.id IN (" . $ids . ") AND " . pg_return_counter_goods_sql(defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true))) as $product) {
        $id = (int) $product['id'];
        $day = pg_counter_line_short($asked[$id] + $product, $parts[$id] ?? array(), $today)['day'];

        if ($day !== '') {
            $labels[$id] = pg_preorder_text($day, pg_preorder_ships($product));
        }
    }

    return $labels;
}

/**
 * The lines that still wait for their hand-over: how many units are in the
 * shop and how many are not. A line with nothing left is not in the answer,
 * and one whose proof the buyer has not approved has none ready. Pure.
 *
 * @param array $lines   rows of id, proof_waits (not empty while the line
 *                       waits for a proof) and what the caller needs of them
 * @param array $units   pg_units_to_send() of the order
 * @param array $waiting pg_pack_lines_waiting()
 * @return array line id => the row with ready (units to hand over now) and
 *               waits (units not in the shop)
 */
function pg_counter_handover_of(array $lines, array $units, array $waiting)
{
    $out = array();

    foreach ($lines as $line) {
        $id = (int) $line['id'];
        $left = (int) ($units[$id]['to_send'] ?? 0);
        $waits = min($left, (int) ($waiting[$id] ?? 0));

        if ($left > 0) {
            $out[$id] = array('ready' => empty($line['proof_waits']) ? $left - $waits : 0, 'waits' => $waits) + $line;
        }
    }

    return $out;
}

/**
 * pg_counter_handover_of() of a stored order. Nothing for an order that is
 * not a counter sale, is cancelled or was handed over.
 *
 * @param int $order_id
 * @return array line id => id, name, shipped_quantity, proof_waits, ready, waits, pills
 *               (HTML: what View Order says of the line)
 */
function pg_counter_handover_lines($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    $order_id = (int) $order_id;
    $lines = (array) db_items(
        "SELECT order_items.id, order_items.shipped_quantity, order_items.product_name, " . pg_order_line_title_sql() . " AS title,
            " . pg_order_proof_line_waits_sql('order_items') . " AS proof_waits
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id AND orders.status IN ('complete', 'exported')
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "' AND " . pg_counter_line_waits_sql() . pg_order_item_active_sql() . "
        ORDER BY order_items.id");

    if (!$lines) {
        return array();
    }

    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $states = pg_pack_line_states(array(), array($order_id));
    $out = pg_counter_handover_of($lines, $units, pg_pack_lines_waiting($states, $units));

    foreach ($out as $id => $line) {
        $own = array_filter($states, function ($state) use ($id) {
            return $state['item_id'] === $id;
        });
        $out[$id]['name'] = (trim((string) $line['title']) !== '') ? trim((string) $line['title']) : (string) $line['product_name'];
        $out[$id]['pills'] = pg_pack_text_pills(pg_counter_handover_texts($line, pg_pack_state_texts(pg_pack_states_sum($own))));
    }

    return $out;
}

/**
 * What View Order says of such a line: what is here to be handed over, and
 * what is not in the shop. Pure.
 *
 * @param array $line  ready, waits
 * @param array $texts pg_pack_state_texts() of the line
 * @return array kind => plain text
 */
function pg_counter_handover_texts(array $line, array $texts)
{
    return (($line['ready'] > 0) ? array('ready' => lang(array('string' => 'To hand over: {var:1}', 'vars' => array($line['ready'])))) : array())
        + array_intersect_key($texts, array('waits' => true));
}

/**
 * Why nothing of a line can be handed over now. There is no "all the same"
 * here: the approval or a refund frees a counter sale's line.
 *
 * @param array|null $line a line of pg_counter_handover_lines()
 * @return string plain text
 */
function pg_counter_handover_none_text($line)
{
    return empty($line['proof_waits'])
        ? lang('Nothing of this line is waiting to be handed over now.')
        : lang(array('string' => 'Not handed over: the buyer has not approved the proof of {var:1} yet.', 'vars' => array($line['name'])));
}

/**
 * "Hand over the goods" under a line of View Order.
 *
 * @param array|null $line a line of pg_counter_handover_lines()
 * @return string HTML, '' for a line with nothing here to hand over
 */
function pg_counter_handover_button($line)
{
    if (empty($line['ready'])) {
        return '';
    }

    return '<a class="pg-button pg-button-quiet pg-button-sm pg-print-none mt-4 me-2" href="hand_over_goods.php?order_item_id=' . (int) $line['id'] . '&amp;send_to=' . urlencode(pg_send_to_url('')) . '"'
        . ' aria-label="' . h(lang('Hand over the goods') . ': ' . $line['name']) . '"><i class="bi bi-bag-check" aria-hidden="true"></i>' . h(lang('Hand over the goods')) . '</a>';
}

/**
 * The line a hand-over is asked for.
 *
 * @param int $order_item_id
 * @return array|null order (id, order_number), line (of
 *                    pg_counter_handover_lines(), null when nothing of it is
 *                    left); null when there is no such line
 */
function pg_counter_handover_read($order_item_id)
{
    $order = db_item("SELECT orders.id, orders.order_number FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.id = '" . (int) $order_item_id . "' AND orders.type = 'local'");

    return $order ? array('order' => $order, 'line' => pg_counter_handover_lines($order['id'])[(int) $order_item_id] ?? null) : null;
}

/**
 * Runs a change of a line's handed over units under its order's return and
 * refund locks: a return or a refund saved meanwhile would count on the same
 * units.
 *
 * @param int      $order_item_id
 * @param callable $change        given the order's id; answers why not
 * @return string what $change answered, or that a refund is being saved
 */
function pg_counter_locked($order_item_id, callable $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');

    $order_id = (int) db_value("SELECT order_id FROM order_items WHERE id = '" . (int) $order_item_id . "'");
    $locks = array();
    $refusal = null;

    foreach (pg_return_refund_lock_names($order_id) as $lock) {
        if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
            $refusal = lang('A return or a refund is being saved for this order. Try again in a moment.');
            break;
        }

        $locks[] = $lock;
    }

    $refusal = $refusal ?? $change($order_id);

    foreach (array_reverse($locks) as $lock) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    return $refusal;
}

/**
 * Hands units of a line over: they count as sent from now on. The line must
 * still stand where the screen read it, so two people at two tills hand a
 * unit over once.
 *
 * @param int    $order_item_id
 * @param int    $units
 * @param int    $was      the shipped quantity the screen read
 * @param string $log_user
 * @return string '' when it was done, else why not, plain text
 */
function pg_counter_hand_over($order_item_id, $units, $was, $log_user)
{
    return pg_counter_locked($order_item_id, function () use ($order_item_id, $units, $was, $log_user) {
        return _pg_counter_hand_over($order_item_id, $units, $was, $log_user);
    });
}

/** pg_counter_hand_over() under the order's locks. */
function _pg_counter_hand_over($order_item_id, $units, $was, $log_user)
{
    $order_item_id = (int) $order_item_id;
    $units = (int) $units;
    $read = pg_counter_handover_read($order_item_id);
    $line = $read['line'] ?? null;

    if (!$line || ((int) $line['shipped_quantity'] !== (int) $was)) {
        return lang('The order changed since the page was opened. Nothing was handed over; look at the line again.');
    }

    if ($line['ready'] < 1) {
        return pg_counter_handover_none_text($line);
    }

    if (($units < 1) || ($units > $line['ready'])) {
        return lang(array('string' => 'Only {var:1} can be handed over now.', 'vars' => array($line['ready'])));
    }

    db("UPDATE order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        SET order_items.shipped_quantity = order_items.shipped_quantity + " . $units . "
        WHERE order_items.id = '" . $order_item_id . "' AND orders.status IN ('complete', 'exported')
            AND order_items.shipped_quantity = '" . (int) $was . "' AND " . pg_counter_line_waits_sql());

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return lang('The order changed since the page was opened. Nothing was handed over; look at the line again.');
    }

    $number = (string) $read['order']['order_number'];
    log_activity(lang(array('string' => 'Order #{var:1}: {var:2} of {var:3} handed over at the counter.', 'vars' => array($number, $units, $line['name']))), $log_user);
    pg_audit('update', 'order', (int) $read['order']['id'], array('shipped_quantity' => (int) $was), array('shipped_quantity' => (int) $was + $units), $number);

    return '';
}

/**
 * How many handed over units of a line can go back to waiting: each must be
 * one that is to be handed over again, so not a unit a return holds and none
 * that was refunded. Pure.
 *
 * @param array $line order_items row (id, quantity, shipped_quantity,
 *                    show_shipped_quantity, preorder_date) with the refund
 *                    figures of pg_orders_units_refunded()
 * @param int   $held units the order's returns hold of the line
 * @return int
 */
function pg_counter_take_back_most(array $line, $held)
{
    $now = time();
    $to_send = function ($sent) use ($line, $now) {
        return pg_units_to_send(array('type' => 'local', 'order_date' => $now), array(array('shipped_quantity' => $sent) + $line), $now, 1)[(int) $line['id']]['to_send'];
    };
    $sent = (int) $line['shipped_quantity'];
    $left = $to_send($sent);

    for ($units = $sent - max(0, (int) $held); $units > 0; $units--) {
        if ($to_send($sent - $units) - $left === $units) {
            return $units;
        }
    }

    return 0;
}

/**
 * The pre-orders of a counter sale with units that were handed over, a line
 * handed over whole among them: pg_counter_line_waits_sql() knows it no more.
 *
 * @param int $order_id
 * @return array line id => id, name, quantity, shipped_quantity, most (units
 *               pg_counter_take_back_most() lets go back)
 */
function pg_counter_handed_lines($order_id)
{
    if (!pg_order_item_preorder_ready()) {
        return array();
    }

    $order_id = (int) $order_id;
    $lines = (array) db_items(
        "SELECT order_items.id, order_items.quantity, order_items.shipped_quantity, order_items.show_shipped_quantity, order_items.preorder_date,
            order_items.product_name, " . pg_order_line_title_sql() . " AS title
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id AND orders.status IN ('complete', 'exported')
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "' AND orders.type = 'local' AND order_items.preorder_date IS NOT NULL
            AND order_items.show_shipped_quantity = 1 AND order_items.shipped_quantity > 0" . pg_order_item_active_sql() . "
        ORDER BY order_items.id");

    if (!$lines) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');

    $refunds = pg_orders_units_refunded(array($order_id))[$order_id] ?? array();
    $held = pg_return_held($order_id);
    $out = array();

    foreach ($lines as $line) {
        $id = (int) $line['id'];
        $out[$id] = array(
            'id'               => $id,
            'name'             => (trim((string) $line['title']) !== '') ? trim((string) $line['title']) : (string) $line['product_name'],
            'quantity'         => (int) $line['quantity'],
            'shipped_quantity' => (int) $line['shipped_quantity'],
            'most'             => pg_counter_take_back_most($line + ($refunds[$id] ?? array()), $held[$id] ?? 0),
        );
    }

    return $out;
}

/**
 * "Take the hand-over back" under a line of View Order.
 *
 * @param array|null $line a line of pg_counter_handed_lines()
 * @return string HTML, '' for a line with no unit that can go back
 */
function pg_counter_take_back_button($line)
{
    if (empty($line['most'])) {
        return '';
    }

    return '<a class="pg-button pg-button-quiet pg-button-sm pg-print-none mt-4 me-2" href="hand_over_goods.php?take_back=1&amp;order_item_id=' . (int) $line['id'] . '&amp;send_to=' . urlencode(pg_send_to_url('')) . '"'
        . ' aria-label="' . h(lang('Take the hand-over back') . ': ' . $line['name']) . '"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Take the hand-over back')) . '</a>';
}

/**
 * Why no unit of a line can go back to waiting.
 *
 * @param int        $order_id
 * @param array|null $line a line of pg_counter_handed_lines()
 * @return string plain text, '' when units can go back
 */
function pg_counter_take_back_refusal($order_id, $line)
{
    if (!$line) {
        return lang('Nothing of this line was handed over at the counter.');
    }

    if ($line['most'] < 1) {
        return lang('This hand-over cannot be taken back: a return or a refund already counts on the units that were handed over.');
    }

    // An electronic delivery note that went out says the goods left, and
    // nothing here calls it back. One on paper is cancelled by the shop.
    $order_id = (int) $order_id;
    $sent = pg_schema_has('orders', 'parasut_shipment_id')
        ? trim((string) db_value("SELECT parasut_shipment_id FROM orders WHERE id = '" . $order_id . "'")) : '';

    if (($sent === '') && pg_schema_has('erp_waybills', 'edoc_external_id')) {
        $sent = trim((string) db_value("SELECT edoc_external_id FROM erp_waybills WHERE order_id = '" . $order_id . "' AND edoc_external_id <> '' AND status <> 'cancelled' LIMIT 1"));
    }

    return ($sent !== '')
        ? lang('This hand-over cannot be taken back: the electronic delivery note of this order was already sent to the provider, and it says that the goods left the shop.') : '';
}

/**
 * Takes a hand-over that was recorded by mistake back: the units wait for the
 * buyer again. They stay taken from the stock for this order, so the stock on
 * sale does not change. The line must still stand where the screen read it.
 *
 * @param int    $order_item_id
 * @param int    $units
 * @param int    $was      the shipped quantity the screen read
 * @param string $log_user
 * @return string '' when it was done, else why not, plain text
 */
function pg_counter_take_back($order_item_id, $units, $was, $log_user)
{
    return pg_counter_locked($order_item_id, function ($order_id) use ($order_item_id, $units, $was, $log_user) {
        return _pg_counter_take_back($order_id, (int) $order_item_id, (int) $units, (int) $was, $log_user);
    });
}

/** pg_counter_take_back() under the order's locks. */
function _pg_counter_take_back($order_id, $order_item_id, $units, $was, $log_user)
{
    $changed = lang('The order changed since the page was opened. Nothing was taken back; look at the line again.');
    $line = pg_counter_handed_lines($order_id)[$order_item_id] ?? null;

    if (!$line || ($line['shipped_quantity'] !== $was)) {
        return $changed;
    }

    $refusal = pg_counter_take_back_refusal($order_id, $line);

    if ($refusal !== '') {
        return $refusal;
    }

    if (($units < 1) || ($units > $line['most'])) {
        return lang(array('string' => 'Only {var:1} can be taken back.', 'vars' => array($line['most'])));
    }

    db("UPDATE order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        SET order_items.shipped_quantity = order_items.shipped_quantity - " . $units . "
        WHERE order_items.id = '" . $order_item_id . "' AND orders.status IN ('complete', 'exported')
            AND order_items.shipped_quantity = '" . $was . "' AND order_items.shipped_quantity >= " . $units);

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return $changed;
    }

    $number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");
    log_activity(lang(array('string' => 'Order #{var:1}: the hand-over of {var:2} of {var:3} at the counter was taken back.', 'vars' => array($number, $units, $line['name']))), $log_user);
    pg_audit('update', 'order', $order_id, array('shipped_quantity' => $was), array('shipped_quantity' => $was - $units), $number);

    return '';
}
