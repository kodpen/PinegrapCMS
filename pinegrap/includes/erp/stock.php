<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - stock and cost from documents.
 *
 * A purchase invoice brings goods in and a typed sales invoice takes them
 * out; a return and a cancellation move them back. Every such movement is a
 * row in erp_stock_moves, written in the same transaction as the document,
 * so a document and its effect on stock cannot part company. A sales invoice
 * raised from an order changes no count: the order took the goods out of
 * stock when it was placed, and a second movement would count them twice. Its
 * lines still get a move, marked as not wanting to change stock, so what the
 * goods cost is known for the margins (includes/erp/profit.php).
 *
 * products is a MyISAM table, so its quantity cannot be changed inside the
 * document's transaction - a rollback would leave the stock changed and the
 * document gone. The move is therefore written first, marked as wanting to
 * change stock, and applied once the transaction has committed
 * (erp_stock_apply_pending()). A move that was never applied, because the
 * request died between the two, is applied by the next caller.
 *
 * Cost is kept per product in erp_product_costs: the weighted average of what
 * the goods on hand were bought for, and the last purchase price. The average
 * moves only with the purchase side - purchases, returns to the supplier and
 * their cancellations. A sale takes goods out at the average, which leaves
 * the average where it was, so the sales side records its cost on the move
 * (for margins later) and leaves the product's cost alone. For a product that
 * tracks stock the average is taken over the quantity on hand; for one that
 * does not, over everything bought and not returned. Stock that was on hand
 * before the product's first purchase invoice has no cost of its own and is
 * valued at that first purchase. A purchase cancelled, or given back whole,
 * takes its part out of the average again; when no other purchase stands and
 * no cost was typed, no cost is known.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// The two columns of a cost in a query.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

// The sales read for what their rounded costs leave open
// (erp_stock_sale_cost()).
if (!defined('ERP_STOCK_REST_MOVES')) {
    define('ERP_STOCK_REST_MOVES', 500);
}

/**
 * Whether the stock tables are there (2026.4.4, 4.77).
 *
 * @return bool
 */
function erp_stock_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('erp_stock_moves', 'stock_applied')
            && waf_table_has_column('erp_product_costs', 'avg_cost');
    }

    return $ready;
}

/**
 * Whether documents change the stock count (config.erp_stock_documents).
 * Off, moves are still written with their cost, and nothing is counted.
 *
 * @return bool
 */
function erp_stock_documents_on()
{
    static $on = null;

    if ($on === null) {
        $on = erp_stock_ready() && waf_table_has_column('config', 'erp_stock_documents')
            && ((int) db_value("SELECT erp_stock_documents FROM config LIMIT 1") === 1);
    }

    return $on;
}

/**
 * The kinds of movement, as the screens name them.
 *
 * @return array  kind => label
 */
function erp_stock_kinds()
{
    return array(
        'purchase' => lang('Purchase'),
        'sale' => lang('Sale'),
        'purchase_return' => lang('Return to supplier'),
        'sales_return' => lang('Sales return'),
        'cancel' => lang('Cancellation'),
        'make_out' => lang('Used in a make'),
        'make_in' => lang('Came out of a make'),
        'make_undo' => lang('Make undone'),
    );
}

/**
 * Whether a move changes the average cost: one that brings goods in at a cost
 * of their own, or takes such goods out again. A make's goods come in as a
 * purchase's do; what goes into a make leaves at the average, as a sale does,
 * and comes back at the cost it left with. Pure.
 *
 * @param array $move  as erp_stock_record() takes it
 * @return bool
 */
function erp_stock_moves_average($move)
{
    switch ((string) $move['kind']) {
        case 'make_in':
            return true;
        case 'make_out':
            return false;
        case 'make_undo':
            return ((string) $move['direction'] === 'out');
    }

    return !empty($move['purchase_side']);
}

/**
 * The moves of a purchase or a make among a product's: it, its returns and
 * what undoes them. A make's rows (erp_make_items) and an invoice's lines are
 * numbered apart, so a make's move is known by its own id and never by the
 * number of its line. Reads the aliases m (erp_stock_moves) and i
 * (erp_invoice_items on m.line_id).
 *
 * @param array $source  erp_stock_purchase_of()
 * @return string  SQL condition
 */
function erp_stock_own_sql($source)
{
    if ((string) $source['kind'] === 'make_in') {
        return "(m.id = '" . (int) $source['id'] . "' OR m.reverses_id = '" . (int) $source['id'] . "')";
    }

    $line_id = (int) $source['line_id'];

    return "(m.kind NOT IN ('make_out', 'make_in', 'make_undo') AND (m.line_id = '" . $line_id . "' OR (i.parent_line_id IS NOT NULL AND i.parent_line_id = '" . $line_id . "')))";
}

/**
 * Whether a quantity can change a stock count: Pinegrap counts whole units.
 *
 * @param float $quantity
 * @return bool
 */
function erp_stock_whole($quantity)
{
    $quantity = (float) $quantity;

    return ($quantity > 0) && (abs($quantity - round($quantity)) < 0.00005);
}

/**
 * A product's cost row, or null before the upgrade or before its first
 * purchase. Read once per request and product.
 *
 * @param int $product_id
 * @return array|null  avg_cost and last_cost, each with its fine column
 *                     (erp_price_exact() reads the two), last_cost_date,
 *                     costed_quantity
 */
function erp_stock_cost($product_id)
{
    static $cache = array();

    $product_id = (int) $product_id;

    if (($product_id <= 0) || !erp_stock_ready()) {
        return null;
    }

    if (!array_key_exists($product_id, $cache)) {
        $row = db_item("SELECT " . pg_stock_cost_columns('avg_cost') . ", " . pg_stock_cost_columns('last_cost') . ", last_cost_date, costed_quantity FROM erp_product_costs
            WHERE product_id = '" . $product_id . "' LIMIT 1");
        $cache[$product_id] = is_array($row) ? $row : null;
    }

    return $cache[$product_id];
}

/**
 * A row's cost as a whole number of millionths, which the arithmetic of this
 * file runs on. Pure.
 *
 * @param array|null $row
 * @param string     $column  avg_cost, last_cost or unit_cost
 * @return int|float
 */
function erp_stock_cost_millionths($row, $column)
{
    return is_array($row) ? erp_price_millionths(erp_price_exact($row, $column)) : 0;
}

/**
 * A worked-out cost as the columns can keep it: whole millionths, or whole
 * hundredths before the site's update has added the fine columns and for a
 * cost past their reach.
 *
 * @param int|float $cost  millionths
 * @return int|float
 */
function erp_stock_cost_kept($cost)
{
    $kept = (pg_stock_cost_fine('avg_cost') && pg_stock_cost_fine('unit_cost') && (abs($cost) < ERP_MAX_FINE_PRICE * 1000000))
        ? round($cost) : round($cost / 10000) * 10000;

    return (abs($kept) < PHP_INT_MAX) ? (int) $kept : $kept;
}

/**
 * A cost's columns for an INSERT or an UPDATE.
 *
 * @param string    $column  avg_cost, last_cost or unit_cost
 * @param int|float $cost    erp_stock_cost_kept()
 * @return string  SQL
 */
function erp_stock_cost_set_sql($column, $cost)
{
    $pair = erp_price_pair(erp_price_from_units($cost, 6));

    return $column . " = '" . $pair['price'] . "'" . (pg_stock_cost_fine($column) ? ", " . $column . "_fine = '" . $pair['fine'] . "'" : '');
}

/**
 * A row's cost as the screens and the files show it: an exact price with as
 * many decimals as a price is typed with. An average is a quotient and has
 * six, which are kept for the value of the stock alone; a cost smaller than
 * the last decimal shown keeps them. Pure.
 *
 * @param array  $row
 * @param string $column  avg_cost, last_cost or unit_cost
 * @return string
 */
function erp_stock_cost_shown($row, $column)
{
    $exact = erp_price_exact($row, $column);
    $scale = pow(10, 6 - ERP_PRICE_DECIMALS);
    $shown = erp_price_from_units(round(erp_price_millionths($exact) / $scale), ERP_PRICE_DECIMALS);

    return ($shown === '0') ? $exact : $shown;
}

/**
 * The same with the base currency's sign: with more than its decimals only
 * where the cost has them.
 *
 * @param array  $row
 * @param string $column
 * @return string  Plain text
 */
function erp_stock_cost_text($row, $column)
{
    return erp_price_out(erp_stock_cost_shown($row, $column), defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
}

/**
 * What a sale's goods cost: its units at the average, rounded once, with what
 * the roundings of the product's sales before it left open. 10,000 screws at
 * 0.0085 cost 85.00 whether they leave in one sale or one by one, where each
 * sale rounded on its own would take 0.01 and 100.00 in all. A sale's cost is
 * never more than one hundredth from its own exact figure. What goes into a
 * make leaves at the average too and is counted among the sales here.
 *
 * @param int       $product_id
 * @param int|float $average   millionths
 * @param float     $quantity
 * @return int  hundredths
 */
function erp_stock_sale_cost($product_id, $average, $quantity)
{
    $cost = (int) erp_price_line_total(erp_price_from_units($average, 6), $quantity);

    if (($average <= 0) || !pg_stock_cost_fine('unit_cost') || ((fmod($average, 10000) == 0) && erp_stock_whole($quantity))) {
        return $cost;
    }

    $rest = (float) db_value("SELECT SUM(CASE WHEN sold.direction = 'out' THEN sold.rest ELSE -sold.rest END) FROM (
        SELECT m.direction, m.quantity * " . pg_stock_cost_sql('unit_cost', 'm') . " - m.cost_total AS rest
        FROM erp_stock_moves m
        LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
        WHERE m.product_id = '" . (int) $product_id . "'
          AND (m.kind IN ('sale', 'sales_return', 'make_out')
            OR (m.kind IN ('cancel', 'make_undo') AND undone.kind IN ('sale', 'sales_return', 'make_out')))
        ORDER BY m.id DESC
        LIMIT " . (int) ERP_STOCK_REST_MOVES . ") sold");

    // Sales from before the fine columns can leave more than one sale makes
    // good; each later one then takes its half.
    $rest = max(-0.5, min(0.5, round($rest, 6)));

    return ($rest == 0) ? $cost : (int) max(0, round(round($average * $quantity / 10000 + $rest, 6)));
}

/**
 * The units of a product that were bought or made and are not sold yet, by the
 * documents: its purchase moves and those of its makes, what went into one
 * among them, less what orders and typed invoices sold.
 * An invoice raised from an order says what the order says, so only the order
 * is read. A unit that came back, or was refunded before it left, is not
 * sold. Never below 0: a shop that only passes orders on has none.
 *
 * @param int $product_id
 * @return float
 */
function erp_stock_unsold_units($product_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $id = (int) $product_id;
    $signed = "COALESCE(SUM(CASE WHEN m.direction = 'in' THEN m.quantity ELSE -m.quantity END), 0)";
    $bought = (float) db_value("SELECT " . $signed . " FROM erp_stock_moves m
        LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
        WHERE m.product_id = '" . $id . "'
          AND (m.kind IN ('purchase', 'purchase_return', 'make_out', 'make_in')
            OR (m.kind IN ('cancel', 'make_undo') AND undone.kind IN ('purchase', 'purchase_return', 'make_out', 'make_in')))");

    if ($bought <= 0) {
        return 0.0;
    }

    $left = $bought + (float) db_value("SELECT " . $signed . " FROM erp_stock_moves m
        INNER JOIN erp_invoices i ON i.id = m.invoice_id AND " . erp_invoice_typed_sql('i') . "
        LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
        WHERE m.product_id = '" . $id . "'
          AND (m.kind IN ('sale', 'sales_return')
            OR (m.kind = 'cancel' AND undone.kind IN ('sale', 'sales_return')))");

    // The order lines of the product, and of the bundles it was sold in.
    $placed = "INNER JOIN orders o ON o.id = l.order_id AND o.status IN ('complete', 'exported')";
    $active = pg_order_item_active_sql('l');
    $sources = array(array('per_line' => '1', 'from' => "order_items l " . $placed . " WHERE l.product_id = '" . $id . "'" . $active));

    if (erp_stock_bundles_ready()) {
        $sources[] = array('per_line' => 'c.quantity', 'from' => "order_item_components c INNER JOIN order_items l ON l.id = c.order_item_id " . $placed . " WHERE c.product_id = '" . $id . "'" . $active);
    }

    // Money went back on these orders alone; the others sold what they say.
    $given_back = array_merge(
        pg_schema_has('order_refunds') ? array("l.order_id IN (SELECT order_id FROM order_refunds)") : array(),
        pg_returns_ready() ? array("l.order_id IN (SELECT order_id FROM order_returns)") : array()
    );

    foreach ($sources as $source) {
        $left -= (float) db_value("SELECT COALESCE(SUM(l.quantity * " . $source['per_line'] . "), 0) FROM " . $source['from']);

        $lines = empty($given_back) ? array() : (array) db_items("SELECT l.id, l.order_id, " . $source['per_line'] . " AS per_line FROM " . $source['from'] . " AND (" . implode(' OR ', $given_back) . ")");

        foreach (array_chunk($lines, 200) as $chunk) {
            $order_ids = array_values(array_unique(array_map('intval', array_column($chunk, 'order_id'))));
            $back = pg_orders_units_refunded($order_ids);
            $units = pg_orders_units_to_send($order_ids);

            foreach ($chunk as $line) {
                $given = $back[(int) $line['order_id']][(int) $line['id']] ?? array();

                // A returned unit that never left is among the refunded ones.
                $left += (int) $line['per_line'] * ((int) ($units[(int) $line['order_id']][(int) $line['id']]['refunded'] ?? 0)
                    + max(0, (int) ($given['returned'] ?? 0) - (int) ($given['unsent'] ?? 0)));
            }
        }
    }

    return max(0.0, $left);
}

/**
 * The quantity the average is taken over, as it stands in this transaction:
 * the count on hand for a product that tracks stock (with the units at
 * locations closed to sale, which are worth the same average, and the moves
 * written but not yet applied), everything costed for one that does not.
 * A product whose count a supplier feed writes is averaged over what was
 * bought and is not sold yet, or over the shop's own units at the locations
 * the feed does not write when they are more: the supplier's own units were
 * never paid for. The larger, not the sum: goods bought by a document and put
 * at another location are in both.
 *
 * @param array $product  products row: id, inventory, inventory_quantity
 * @param array $cost     erp_product_costs row
 * @return float
 */
function erp_stock_basis($product, $cost)
{
    if ((int) $product['inventory'] !== 1) {
        return max(0.0, (float) $cost['costed_quantity']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
    $held = pg_stock_supplier_held(array((int) $product['id']));
    $closed = pg_stock_closed_units(array((int) $product['id']))[(int) $product['id']] ?? 0;

    if ($held) {
        return max(erp_stock_unsold_units((int) $product['id']), (float) (reset($held) + $closed));
    }

    $pending = (float) db_value("SELECT COALESCE(SUM(IF(direction = 'in', quantity, -quantity)), 0)
        FROM erp_stock_moves
        WHERE product_id = '" . (int) $product['id'] . "' AND stock_wanted = 1 AND stock_applied = 0");

    return max(0.0, (float) $product['inventory_quantity'] + $closed + $pending);
}

/**
 * The last purchase price again, from the purchases that were not cancelled.
 * One given back to the supplier still says what the goods are bought for.
 *
 * @param int $product_id
 * @return array  last_cost, last_cost_fine, last_cost_date, last_move_id
 */
function erp_stock_last_purchase($product_id)
{
    $row = db_item("SELECT m.id, " . pg_stock_cost_columns('unit_cost', 'm') . ", m.doc_date FROM erp_stock_moves m
        WHERE m.product_id = '" . (int) $product_id . "' AND m.kind = 'purchase'
          AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = m.id)
        ORDER BY m.doc_date DESC, m.id DESC
        LIMIT 1");

    return is_array($row)
        ? array('last_cost' => (int) $row['unit_cost'], 'last_cost_fine' => (int) ($row['unit_cost_fine'] ?? 0), 'last_cost_date' => (string) $row['doc_date'], 'last_move_id' => (int) $row['id'])
        : array('last_cost' => 0, 'last_cost_fine' => 0, 'last_cost_date' => '0000-00-00', 'last_move_id' => 0);
}

/**
 * What the product is bought for, for the line of a new purchase: its cost
 * row, with the last purchase price read from the moves when the row has none
 * because that purchase was given back whole. A hint, never a cost.
 *
 * @param int $product_id
 * @return array|null  as erp_stock_cost() gives it
 */
function erp_stock_price_hint($product_id)
{
    $cost = erp_stock_cost($product_id);

    if (!erp_stock_ready() || ((int) $product_id <= 0) || (is_array($cost) && ((string) $cost['last_cost_date'] > '0000-00-00'))) {
        return $cost;
    }

    $last = erp_stock_last_purchase($product_id);

    return ($last['last_move_id'] > 0) ? $last + (is_array($cost) ? $cost : array('avg_cost' => 0)) : $cost;
}

/**
 * The purchases and makes of a product that still hold goods: not undone, and
 * not given back whole. Returns still standing are taken off their quantity.
 *
 * @param int $product_id
 * @return array  move id => array(unit_cost in millionths, left), oldest first
 */
function erp_stock_standing_purchases($product_id)
{
    $id = (int) $product_id;
    $standing = array();

    foreach ((array) db_items("SELECT m.id, " . pg_stock_cost_columns('unit_cost', 'm') . ", m.quantity - COALESCE(back.quantity, 0) AS units_left
        FROM erp_stock_moves m
        LEFT JOIN (SELECT i.parent_line_id, SUM(b.quantity) AS quantity
            FROM erp_stock_moves b
            INNER JOIN erp_invoice_items i ON i.id = b.line_id
            WHERE b.product_id = '" . $id . "' AND b.kind = 'purchase_return'
              AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = b.id)
            GROUP BY i.parent_line_id) back ON back.parent_line_id = m.line_id AND m.kind = 'purchase'
        WHERE m.product_id = '" . $id . "' AND m.kind IN ('purchase', 'make_in')
          AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = m.id)
        ORDER BY m.id ASC") as $row) {
        // A bundle's part of a third comes back in ten-thousandths.
        if ((float) $row['units_left'] > 0.00005) {
            $standing[(int) $row['id']] = array('unit_cost' => erp_stock_cost_millionths($row, 'unit_cost'), 'left' => (float) $row['units_left']);
        }
    }

    return $standing;
}

/**
 * The purchase a move takes goods out of, or puts them back into: the one of
 * the returned line for a return and its cancellation, the cancelled one
 * itself otherwise. A make that is undone stands here as a purchase does.
 *
 * @param array $move  as erp_stock_record() takes it
 * @param bool  $in
 * @return array|null  id, kind, line_id, quantity, cost_total, stock_wanted,
 *                     created_at and unit_cost, in millionths
 */
function erp_stock_purchase_of($move, $in)
{
    if ((string) $move['kind'] === 'make_undo') {
        $where = "id = '" . (int) $move['reverses_id'] . "' AND kind = 'make_in'";
    } else {
        $line_id = (int) $move['line_id'];

        if (((string) $move['kind'] === 'purchase_return') || $in) {
            $line_id = (int) db_value("SELECT parent_line_id FROM erp_invoice_items WHERE id = '" . $line_id . "' LIMIT 1");
        }

        $where = "kind = 'purchase' AND line_id = '" . $line_id . "'";
    }

    $row = db_item("SELECT id, kind, line_id, quantity, cost_total, stock_wanted, created_at, " . pg_stock_cost_columns('unit_cost') . " FROM erp_stock_moves
        WHERE " . $where . " AND product_id = '" . (int) $move['product_id'] . "' LIMIT 1");

    return is_array($row) ? array('unit_cost' => erp_stock_cost_millionths($row, 'unit_cost')) + $row : null;
}

/**
 * Whether another purchase or make of the product, or a return of one, has
 * moved the average since this one did.
 *
 * @param array $purchase    erp_stock_purchase_of()
 * @param int   $product_id
 * @return bool
 */
function erp_stock_average_moved_since($purchase, $product_id)
{
    return ((int) db_value("SELECT COUNT(*) FROM erp_stock_moves m
        LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
        LEFT JOIN erp_invoice_items i ON i.id = m.line_id
        WHERE m.product_id = '" . (int) $product_id . "' AND m.id > '" . (int) $purchase['id'] . "'
          AND (m.kind IN ('purchase', 'purchase_return', 'make_in') OR undone.kind IN ('purchase', 'purchase_return', 'make_in'))
          AND NOT " . erp_stock_own_sql($purchase)) > 0);
}

/**
 * What a purchase brought, less what went back of it, that the stock count
 * never showed: the count takes whole units alone (erp_stock_whole()), and
 * none while documents do not change it. Below zero where a part of a unit
 * went back from goods that were counted in.
 *
 * @param array $purchase    erp_stock_purchase_of()
 * @param int   $product_id
 * @param int   $move_id     the move being written: its goods are still there
 * @return array  units (float), parts (bool: a part of a unit is among the moves)
 */
function erp_stock_purchase_uncounted($purchase, $product_id, $move_id)
{
    $row = db_item("SELECT
            COALESCE(SUM(CASE WHEN m.stock_wanted = 1 OR m.id = '" . (int) $move_id . "' THEN 0
                WHEN m.direction = 'in' THEN m.quantity ELSE -m.quantity END), 0) AS units,
            COALESCE(MAX(CASE WHEN ABS(m.quantity - ROUND(m.quantity)) >= 0.00005 THEN 1 ELSE 0 END), 0) AS parts
        FROM erp_stock_moves m
        LEFT JOIN erp_invoice_items i ON i.id = m.line_id
        WHERE m.product_id = '" . (int) $product_id . "' AND " . erp_stock_own_sql($purchase));

    return array('units' => round((float) ($row['units'] ?? 0), 4), 'parts' => ((int) ($row['parts'] ?? 0) === 1));
}

/**
 * Whether the average that is left once a purchase is undone was nothing but
 * that purchase's own price: no other purchase stands, and the average stood
 * at its unit cost. The stock on hand took it from the document alone
 * (erp_stock_record()), so with the document undone it has no known cost. An
 * opening cost was averaged with the purchase and comes back when it is taken
 * out. Pure.
 *
 * @param int $average    the average before the purchase is undone
 * @param int $unit_cost  of that purchase
 * @param int $standing   how many purchases still hold goods
 * @return bool
 */
function erp_stock_cost_was_the_purchase($average, $unit_cost, $standing)
{
    return ((int) $standing === 0) && ($average > 0) && ($average == $unit_cost);
}

/**
 * The average once goods of a purchase go back, or come in again. The
 * arithmetic is only as good as the units it is given, and pieces are sold and
 * counted in between, so without a typed cost in it the average stays between
 * the prices of the purchases still standing. Every cost is in millionths. Pure.
 *
 * @param int   $average   the average now
 * @param float $units     the units it runs over, the goods that go back among them
 * @param float $quantity  what goes back; below zero what comes in again
 * @param int   $cost      its cost, with the same sign
 * @param int   $unit_cost of the purchase it belongs to
 * @param int[] $prices    unit costs of the purchases still standing
 * @param bool  $exact     $units are the ones the purchase was averaged over
 * @return int
 */
function erp_stock_average_without($average, $units, $quantity, $cost, $unit_cost, array $prices, $exact)
{
    $average = $average + 0;
    $after = (float) $units - (float) $quantity;
    $result = ($after > 0) ? round(($units * $average - $cost) / $after) : $average;
    $result = (abs($result) < PHP_INT_MAX) ? (int) $result : $result;
    $all = array_merge($prices, array($unit_cost + 0));
    // An average of whole hundredths may have been rounded to one, before the
    // fine columns; any other was rounded to a millionth.
    $step = (fmod($average, 10000) == 0) ? 10000 : 1;

    // An average no purchase explains holds a cost that was typed.
    $typed = ($average < min($all) - $step) || ($average > max($all) + $step);

    if (!$prices || ($typed && ($result <= 0))) {
        return ($result > 0) ? $result : $average;
    }

    // What rounding the average can have moved the result by.
    $slack = (($typed || $exact) && ($after > 0)) ? (int) ceil(max(1, $units / $after) / 2) * $step : null;
    $low = min($prices);
    $high = max($prices);

    if (($result < $low) && (($slack === null) || ($result >= $low - $slack) || ($result <= 0))) {
        return $low;
    }

    return (($result > $high) && (($slack === null) || ($result <= $high + $slack))) ? $high : $result;
}

/**
 * The same for a purchase with a part of a unit in it, of a product that
 * tracks stock. The count never held those goods, so the units it is worked
 * out over can be far from the ones it was averaged over: a result that no
 * known cost bounds is not taken. Where nothing else was on hand the average
 * was this purchase's price alone, and the one before it is the price of the
 * newest purchase that stands. Pure.
 *
 * @param int   $average   as erp_stock_average_without() takes them
 * @param float $units
 * @param float $quantity
 * @param int   $cost
 * @param int   $unit_cost
 * @param int[] $prices    oldest first
 * @param bool  $exact
 * @return int
 */
function erp_stock_average_without_parts($average, $units, $quantity, $cost, $unit_cost, array $prices, $exact)
{
    if ($exact && $prices && ((float) $units - (float) $quantity <= 0.00005)) {
        return end($prices);
    }

    $result = erp_stock_average_without($average, $units, $quantity, $cost, $unit_cost, $prices, $exact);

    if ($exact) {
        return $result;
    }

    $known = array_merge($prices, array($average + 0));

    return max(min($known), min(max($known), $result));
}

/**
 * Whether the stock count of a product may have changed since a purchase by
 * anything but a purchase or a make of it: a sale on an order or a typed
 * invoice, goods used in a make, a stock count, any change the stock history
 * holds, or a figure other than the one the last purchase left. A figure written by hand before that purchase, on a
 * store without stock locations, leaves no trace.
 *
 * @param array $purchase  erp_stock_purchase_of()
 * @param array $product   products row: id, inventory_quantity
 * @return bool
 */
function erp_stock_count_touched_since($purchase, $product)
{
    $id = (int) $product['id'];
    $since = (int) $purchase['created_at'];
    $found = function ($sql) {
        return ((int) db_value($sql . " LIMIT 1") > 0);
    };

    if ($found("SELECT m.id FROM erp_stock_moves m
            LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
            WHERE m.product_id = '" . $id . "' AND m.id > '" . (int) $purchase['id'] . "' AND m.stock_wanted = 1
              AND (m.kind IN ('sale', 'sales_return', 'make_out') OR undone.kind IN ('sale', 'sales_return', 'make_out') OR m.stock_applied <> 1)")
        || $found("SELECT c.id FROM erp_stock_counts c INNER JOIN erp_stock_count_items i ON i.count_id = c.id
            WHERE i.product_id = '" . $id . "' AND c.status = 'applied' AND c.applied_at >= '" . $since . "'")
        || $found("SELECT o.id FROM order_items l INNER JOIN orders o ON o.id = l.order_id
            WHERE l.product_id = '" . $id . "' AND o.order_date >= '" . $since . "' AND o.status <> 'incomplete'")
        || (erp_stock_bundles_ready() && $found("SELECT o.id FROM order_item_components c
            INNER JOIN order_items l ON l.id = c.order_item_id INNER JOIN orders o ON o.id = l.order_id
            WHERE c.product_id = '" . $id . "' AND o.order_date >= '" . $since . "' AND o.status <> 'incomplete'"))
        || (pg_stock_has_locations() && $found("SELECT id FROM stock_moves
            WHERE product_id = '" . $id . "' AND created_at >= '" . $since . "' AND reason <> 'erp'"))) {
        return true;
    }

    $last = db_item("SELECT stock_after FROM erp_stock_moves
        WHERE product_id = '" . $id . "' AND id >= '" . (int) $purchase['id'] . "' AND stock_wanted = 1 AND stock_applied = 1
        ORDER BY id DESC LIMIT 1");

    return is_array($last) && ((int) $last['stock_after'] !== (int) $product['inventory_quantity']);
}

/**
 * The moves of a product's purchases and makes since one of them, oldest first.
 *
 * @param array $purchase    erp_stock_purchase_of()
 * @param int   $product_id
 * @param int   $move_id     the move being written, left out
 * @return array  id, kind, reverses_id, own, quantity, cost_total, stock_wanted, direction,
 *                undone_kind and undone_at of the move it undoes
 */
function erp_stock_purchase_side_since($purchase, $product_id, $move_id)
{
    return (array) db_items("SELECT m.id, m.kind, m.reverses_id, m.quantity, m.cost_total, m.stock_wanted, m.direction,
            undone.kind AS undone_kind, undone.created_at AS undone_at,
            CASE WHEN " . erp_stock_own_sql($purchase) . " THEN 1 ELSE 0 END AS own
        FROM erp_stock_moves m
        LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
        LEFT JOIN erp_invoice_items i ON i.id = m.line_id
        WHERE m.product_id = '" . (int) $product_id . "' AND m.id > '" . (int) $purchase['id'] . "' AND m.id <> '" . (int) $move_id . "'
          AND (m.kind IN ('purchase', 'purchase_return', 'make_in') OR undone.kind IN ('purchase', 'purchase_return', 'make_in'))
        ORDER BY m.id ASC");
}

/**
 * The average as if a purchase had brought only what is left of it, where
 * nothing but purchases changed the count since. Today's count less what
 * they brought is the count before the purchase, so the average before it is
 * worked back through them, and forward again without the goods that go. What
 * comes out is an average of the costs that took part. Null where the moves
 * do not say enough. Pure.
 *
 * @param int   $average   the average now, in millionths
 * @param float $count     the count now, without the move being written
 * @param array $purchase  quantity, cost_total, stock_wanted, and unit_cost in millionths
 * @param array $since     erp_stock_purchase_side_since()
 * @param float $quantity  what goes back; below zero what comes in again
 * @param bool  $earlier   an older purchase stands
 * @return int|float|null
 */
function erp_stock_average_replayed($average, $count, $purchase, array $since, $quantity, $earlier)
{
    $held = (float) $purchase['quantity'];
    // The exact share of the line's total, in millionths, as erp_stock_record() takes it.
    $price = ($held > 0) ? (int) $purchase['cost_total'] * 10000 / $held : 0;
    $counted = ((int) $purchase['stock_wanted'] === 1);
    $later = array();

    foreach ($since as $move) {
        $sign = ((string) $move['direction'] === 'in') ? 1 : -1;
        $last = end($later);

        if ((int) $move['own'] === 1) {
            // Whole units that went back from counted goods left the count at
            // a moment of their own.
            if ($counted) {
                return null;
            }

            $held += $sign * (float) $move['quantity'];
        } elseif (in_array((string) $move['kind'], array('purchase', 'make_in'), true)) {
            $later[] = $move;
        } elseif ($last && ((int) $move['reverses_id'] === (int) $last['id'])) {
            // Undone while it was the last one: the average went back.
            array_pop($later);
        } elseif (in_array((string) $move['undone_kind'], array('purchase', 'make_in'), true) && !erp_stock_whole($move['quantity'])) {
            // One in parts was worked out of the average as if it had never
            // been, wherever it stood; an older one is no longer in it.
            $later = array_filter($later, function ($bought) use ($move) {
                return ((int) $bought['id'] !== (int) $move['reverses_id']);
            });
        } else {
            return null;
        }
    }

    $before = (float) $count - ($counted ? $held : 0);

    foreach ($later as $move) {
        $before -= ((int) $move['stock_wanted'] === 1) ? (float) $move['quantity'] : 0;
    }

    $left = $held - (float) $quantity;

    if (($before < -0.00005) || ($held < -0.00005) || ($left < -0.00005)) {
        return null;
    }

    // Back: the count each later purchase was averaged over.
    $units = $before + ($counted ? $held : 0);
    $over = array();

    foreach ($later as $key => $move) {
        $over[$key] = $units;
        $units += ((int) $move['stock_wanted'] === 1) ? (float) $move['quantity'] : 0;
    }

    $value = (float) $average;

    foreach (array_reverse($later, true) as $key => $move) {
        // It was averaged over nothing, so nothing older is in the average.
        if ($over[$key] <= 0.00005) {
            return $average + 0;
        }

        $value = ((($over[$key] + (float) $move['quantity']) * $value) - (int) $move['cost_total'] * 10000) / $over[$key];
    }

    $first = ($before > 0.00005) ? ((($before + $held) * $value) - $held * $price) / $before : 0.0;
    $known = ($before > 0.00005);

    // Goods without a cost took the price of the purchase; without it they
    // take the next one's.
    $step = (fmod($average, 10000) == 0) ? 10000 : 1;

    if ($known && !$earlier && (abs($first - $purchase['unit_cost']) <= ceil(($before + $held) / $before / 2) * $step)) {
        $known = false;
    }

    if ($known && ($first <= 0)) {
        return null;
    }

    // Forward, with what is left of the purchase.
    $value = $known ? $first : null;

    if ($left > 0.00005) {
        $value = $known ? (($before * $first) + $left * $price) / ($before + $left) : $price;
    }

    foreach ($later as $key => $move) {
        $pool = $over[$key] - ($counted ? $held - $left : 0);
        $value = ($value === null) || ($pool <= 0.00005) ? (int) $move['cost_total'] * 10000 / (float) $move['quantity']
            : (($pool * $value) + (int) $move['cost_total'] * 10000) / ($pool + (float) $move['quantity']);
    }

    if ($value === null) {
        return null;
    }

    $value = round($value);

    return (abs($value) < PHP_INT_MAX) ? (int) $value : $value;
}

/**
 * The average a product had before a return to the supplier, and the units it
 * ran over, for the cancellation of that return: both stand on the return's
 * move. Only where no other purchase, make, return of one or cancellation of
 * any stands between the two: one that was undone in between does not. A sale
 * and a stock count never move the average and are not asked. Of two returns
 * cancelled in either order the last cancellation finds the average
 * from before both.
 *
 * @param int $product_id
 * @param int $return_id  the move of the return
 * @param int $move_id    the move of its cancellation
 * @return array|null  average (millionths), units; null where another move
 *                     stands, or for a return made before the columns
 */
function erp_stock_average_before($product_id, $return_id, $move_id)
{
    if (((int) $return_id <= 0) || !pg_schema_has('erp_stock_moves', 'average_before_fine')) {
        return null;
    }

    $undone = array((int) $return_id => true);

    do {
        $from = min(array_keys($undone));
        $undone = array((int) $return_id => true);

        foreach ((array) db_items("SELECT m.id, m.reverses_id, m.average_before_fine, m.average_before_units
            FROM erp_stock_moves m
            LEFT JOIN erp_stock_moves undone ON undone.id = m.reverses_id
            WHERE m.product_id = '" . (int) $product_id . "' AND m.id >= '" . $from . "' AND m.id < '" . (int) $move_id . "'
              AND (m.kind IN ('purchase', 'purchase_return', 'make_in') OR undone.kind IN ('purchase', 'purchase_return', 'make_in'))
            ORDER BY m.id DESC") as $row) {
            if ((int) $row['reverses_id'] > 0) {
                $undone[(int) $row['reverses_id']] = true;
                continue;
            }

            if (!isset($undone[(int) $row['id']])) {
                return null;
            }

            unset($undone[(int) $row['id']]);

            if (!$undone) {
                return ($row['average_before_fine'] === null) || ($row['average_before_units'] === null) ? null
                    : array('average' => $row['average_before_fine'] + 0, 'units' => (float) $row['average_before_units']);
            }
        }

        // What was undone in between is older than the return: read from there.
    } while (min(array_keys($undone)) < $from);

    return null;
}

/**
 * Write one movement and move the product's cost with it. Runs inside the
 * caller's transaction; the stock count itself changes later, in
 * erp_stock_apply_pending().
 *
 * A second write of the same line under the same kind is not an error and
 * changes nothing: the move is already there.
 *
 * A make is written as make_out for what went in (cost_total null: it leaves
 * at the average, which does not move), make_in for what came out with its
 * share of the sum of those, and make_undo with reverses_id for either.
 * line_id is the row in erp_make_items and invoice_id 0; whether such a move
 * changes the average is known from its kind, not from purchase_side.
 *
 * @param array $move  product_id, invoice_id, line_id, kind, direction (in|out),
 *                     quantity, cost_total (base kurus; null for a sale, which
 *                     leaves at the average), stock_wanted, reverses_id,
 *                     doc_date, created_by, purchase_side (bool), unit_cost
 *                     (an exact price, for a move that takes back another at
 *                     the cost of one unit there)
 * @return bool  false on a database error
 */
function erp_stock_record($move)
{
    $product_id = (int) $move['product_id'];
    $quantity = (float) $move['quantity'];

    if (($product_id <= 0) || ($quantity <= 0)) {
        return true;
    }

    $product = db_item("SELECT id, inventory, inventory_quantity FROM products WHERE id = '" . $product_id . "' LIMIT 1");

    if (!is_array($product)) {
        return true;
    }

    $in = ((string) $move['direction'] === 'in');
    $purchase_side = erp_stock_moves_average($move);

    // Only the purchase side keeps a cost row; a sale reads the average and
    // leaves it, so a product sold but never bought gets no row of zeros.
    if ($purchase_side) {
        if (erp_query("INSERT IGNORE INTO erp_product_costs (product_id, updated_at) VALUES ('" . $product_id . "', '" . time() . "')") === false) {
            return false;
        }

        $cost = db_item("SELECT product_id, " . pg_stock_cost_columns('avg_cost') . ", costed_quantity, last_cost_date, last_move_id
            FROM erp_product_costs WHERE product_id = '" . $product_id . "' LIMIT 1 FOR UPDATE");

        if (!is_array($cost)) {
            return false;
        }

        // Read before this move is written: the moves still waiting to be
        // counted are part of the quantity on hand, this one is not yet.
        $basis = erp_stock_basis($product, $cost);
    } else {
        $cost = db_item("SELECT " . pg_stock_cost_columns('avg_cost') . " FROM erp_product_costs WHERE product_id = '" . $product_id . "' LIMIT 1");
        $basis = 0.0;
    }

    // From here on the average and every unit cost are counted in millionths.
    $cost = array('avg_cost' => erp_stock_cost_millionths($cost, 'avg_cost')) + (is_array($cost) ? $cost : array());

    if ($move['cost_total'] === null) {
        $unit_cost = $cost['avg_cost'];
        $cost_total = erp_stock_sale_cost($product_id, $unit_cost, $quantity);
    } else {
        $cost_total = (int) $move['cost_total'];
        $unit_cost = isset($move['unit_cost']) ? erp_price_millionths($move['unit_cost']) : erp_stock_cost_kept($cost_total * 10000 / $quantity);
    }

    $wanted = !empty($move['stock_wanted']) ? 1 : 0;
    $doc_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($move['doc_date'] ?? '')) ? (string) $move['doc_date'] : date('Y-m-d');
    $tracked = ((int) $product['inventory'] === 1);
    $before_sql = '';

    // What a return to the supplier finds is kept on its move, for the day it
    // is cancelled (erp_stock_average_before()).
    if (((string) $move['kind'] === 'purchase_return') && pg_schema_has('erp_stock_moves', 'average_before_fine')) {
        $before_sql = "
            average_before_fine = '" . number_format($cost['avg_cost'], 0, '.', '') . "',
            average_before_units = '" . number_format((float) $cost['costed_quantity'], 4, '.', '') . "',";
    }

    $ok = erp_query("INSERT IGNORE INTO erp_stock_moves SET
            product_id = '" . $product_id . "',
            invoice_id = '" . (int) $move['invoice_id'] . "',
            line_id = '" . (int) $move['line_id'] . "',
            kind = '" . escape((string) $move['kind']) . "',
            direction = '" . ($in ? 'in' : 'out') . "',
            quantity = '" . number_format($quantity, 4, '.', '') . "',
            cost_total = '" . $cost_total . "',
            " . erp_stock_cost_set_sql('unit_cost', $unit_cost) . "," . $before_sql . "
            stock_wanted = '" . $wanted . "',
            stock_applied = 0,
            reverses_id = '" . (int) ($move['reverses_id'] ?? 0) . "',
            doc_date = '" . escape($doc_date) . "',
            created_by = '" . (int) ($move['created_by'] ?? 0) . "',
            created_at = '" . time() . "'");

    if ($ok === false) {
        return false;
    }

    if (mysqli_affected_rows(db::$con) !== 1) {
        return true;
    }

    $move_id = (int) mysqli_insert_id(db::$con);

    if (!$purchase_side) {
        return true;
    }

    $purchase = !in_array((string) $move['kind'], array('purchase', 'make_in'), true) ? erp_stock_purchase_of($move, $in) : null;
    $standing = ($purchase !== null) ? erp_stock_standing_purchases($product_id) : array();

    // The last purchase or make of the product is undone, or given back whole:
    // the row goes, so the screens say that no cost is known and Opening costs
    // takes one, whether or not the goods were in the count.
    if (($purchase !== null) && !$in
        && erp_stock_cost_was_the_purchase($cost['avg_cost'], $purchase['unit_cost'], count($standing))) {
        return (erp_query("DELETE FROM erp_product_costs WHERE product_id = '" . $product_id . "'") !== false);
    }

    // The average over what is on hand. Taken out of a quantity that goes
    // to nothing, it is left as it was: there is nothing left to average.
    $average = $cost['avg_cost'];
    $uncosted = ($average <= 0) && ((int) $cost['last_move_id'] === 0);

    // What the move brings or takes, in millionths too: of a purchase undone
    // its exact share, not the hundredths the move was rounded to.
    $cost_total = (($purchase !== null) && ((float) $purchase['quantity'] > 0))
        ? (int) $purchase['cost_total'] * 10000 * ($quantity / (float) $purchase['quantity'])
        : $cost_total * 10000;

    // A cost typed in Opening costs since the return took the row away stays.
    $before = ($in && ((string) $move['kind'] === 'cancel') && (($average <= 0) || ((int) $cost['last_move_id'] !== 0)))
        ? erp_stock_average_before($product_id, (int) ($move['reverses_id'] ?? 0), $move_id) : null;

    if ($before !== null) {
        $average = $before['average'];
        $after = $before['units'];
    } elseif ($purchase !== null) {
        $signed = $in ? -$quantity : $quantity;
        $after = $basis - $signed;

        if ($uncosted) {
            $average = $in ? $purchase['unit_cost'] : 0;
        } else {
            // The cost row keeps the units its average was worked out over.
            // They hold while no other purchase came after this one, whatever
            // was sold or counted since. Otherwise the count of now is taken,
            // with the goods on top of it that never reached it. The units of
            // a supplier's product are read from the documents, which hold the
            // goods whether or not documents change the count.
            $exact = $tracked && ((float) $cost['costed_quantity'] > 0) && !erp_stock_average_moved_since($purchase, $product_id);
            $uncounted = $tracked ? erp_stock_purchase_uncounted($purchase, $product_id, $move_id) : array('units' => 0.0, 'parts' => false);

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');
            $held = $tracked && (bool) pg_stock_supplier_held(array($product_id));

            if ($held) {
                $uncounted['units'] = 0.0;
            }

            $units = $exact ? (float) $cost['costed_quantity'] : $basis + $uncounted['units'];
            $after = $units - $signed;
            $without = $uncounted['parts'] ? 'erp_stock_average_without_parts' : 'erp_stock_average_without';
            $replayed = null;

            if (!$exact && $uncounted['parts'] && !$held) {
                $since = erp_stock_purchase_side_since($purchase, $product_id, $move_id);
                $oldest = $purchase;

                // An older purchase undone since was worked out over the count
                // of its own time.
                foreach ($since as $undoing) {
                    if (((int) $undoing['reverses_id'] > 0) && ((int) $undoing['reverses_id'] < (int) $oldest['id'])) {
                        $oldest = array('id' => (int) $undoing['reverses_id'], 'created_at' => (int) $undoing['undone_at']);
                    }
                }

                $replayed = erp_stock_count_touched_since($oldest, $product) ? null : erp_stock_average_replayed($average, $basis, $purchase, $since,
                    $signed, !empty($standing) && ((int) min(array_keys($standing)) < (int) $purchase['id']));
            }

            $average = ($replayed !== null) ? $replayed : $without($average, $units, $signed, $in ? -$cost_total : $cost_total,
                $purchase['unit_cost'], array_column($standing, 'unit_cost'), $exact);
        }
    } elseif ($in) {
        $after = $basis + $quantity;

        // Goods counted in before any document gave them a cost take the
        // cost of the first purchase, rather than being averaged in at nothing.
        if ($uncosted) {
            $average = $unit_cost;
        } else {
            $average = ($after > 0) ? (($basis * $average) + $cost_total) / $after : $average;
        }
    } else {
        $after = $basis - $quantity;
        if ($after > 0) {
            $average = max(0, (($basis * $average) - $cost_total) / $after);
        }
    }

    $sets = erp_stock_cost_set_sql('avg_cost', erp_stock_cost_kept($average)) . ",
            costed_quantity = '" . number_format(max(0, $after), 4, '.', '') . "',";

    // The last purchase price: a purchase dated on or after the one that set
    // it, or - once that one is cancelled, or a return that took the row away
    // is - the latest purchase that was not.
    if (((string) $move['kind'] === 'purchase') && ($doc_date >= (string) $cost['last_cost_date'])) {
        $sets .= "
            " . erp_stock_cost_set_sql('last_cost', $unit_cost) . ",
            last_cost_date = '" . escape($doc_date) . "',
            last_move_id = '" . $move_id . "',";
    } elseif (((int) ($move['reverses_id'] ?? 0) > 0)
        && (((int) $move['reverses_id'] === (int) $cost['last_move_id']) || ($in && ((int) $cost['last_move_id'] === 0)))) {
        $last = erp_stock_last_purchase($product_id);
        $sets .= "
            " . erp_stock_cost_set_sql('last_cost', erp_stock_cost_millionths($last, 'last_cost')) . ",
            last_cost_date = '" . escape($last['last_cost_date']) . "',
            last_move_id = '" . (int) $last['last_move_id'] . "',";
    }

    return (erp_query("UPDATE erp_product_costs SET " . $sets . "
            updated_at = '" . time() . "'
        WHERE product_id = '" . $product_id . "'") !== false);
}

/**
 * Whether a bundle line can be followed into its components: the bundle
 * schema with its snapshot table (2026.11.0, 11.0.54), which also widened
 * the ledger's key to one move per component of a line.
 *
 * @return bool
 */
function erp_stock_bundles_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_bundles_ready') && pg_bundles_ready()
            && pg_schema_has('erp_invoice_item_components');
    }

    return $ready;
}

/**
 * The contents an invoice's bundle lines were issued with.
 *
 * @param int $invoice_id
 * @return array  line_id => array(product_id => quantity in one bundle)
 */
function erp_stock_invoice_components($invoice_id)
{
    $out = array();

    foreach ((array) db_items("SELECT line_id, product_id, quantity FROM erp_invoice_item_components
        WHERE invoice_id = '" . (int) $invoice_id . "'
        ORDER BY id ASC") as $row) {
        $out[(int) $row['line_id']][(int) $row['product_id']] = (int) $row['quantity'];
    }

    return $out;
}

/**
 * Keep the contents of a bundle line on the invoice, so a later edit of the
 * bundle never changes what an issued document moved: the components the
 * order line was sold with when $order_item_id is given and has them, the
 * bundle's contents as they stand now otherwise. Runs inside the caller's
 * transaction.
 *
 * @param int $invoice_id
 * @param int $line_id
 * @param int $product_id     the bundle on the line
 * @param int $order_item_id
 * @return array|false  product_id => quantity in one bundle (empty for a
 *                      line that is not a bundle); false on a database error
 */
function erp_stock_snapshot_components($invoice_id, $line_id, $product_id, $order_item_id = 0)
{
    if (!erp_stock_bundles_ready()) {
        return array();
    }

    $components = array();

    if ((int) $order_item_id > 0) {
        foreach ((array) db_items("SELECT product_id, quantity FROM order_item_components
            WHERE order_item_id = '" . (int) $order_item_id . "'
            ORDER BY id ASC") as $row) {
            $components[(int) $row['product_id']] = ($components[(int) $row['product_id']] ?? 0) + max(1, (int) $row['quantity']);
        }
    }

    // A line sold before its components were recorded (or typed on a manual
    // invoice) takes the bundle's contents at the moment of issue.
    if (empty($components) && ((int) $product_id > 0)
        && ((int) db_value("SELECT bundle FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1") === 1)) {
        foreach (pg_bundle_items((int) $product_id) as $item) {
            $components[(int) $item['product_id']] = ($components[(int) $item['product_id']] ?? 0) + max(1, (int) $item['quantity']);
        }
    }

    foreach ($components as $component_id => $quantity) {
        if (erp_query("INSERT INTO erp_invoice_item_components SET
                invoice_id = '" . (int) $invoice_id . "',
                line_id = '" . (int) $line_id . "',
                product_id = '" . (int) $component_id . "',
                quantity = '" . (int) $quantity . "'") === false) {
            return false;
        }
    }

    return $components;
}

/**
 * A bundle line's cost shared over its components, in proportion to what
 * each costs (unit cost × quantity); when none has a cost yet, in proportion
 * to the quantities. The shares add up to the total.
 *
 * @param int   $total       the line's cost
 * @param array $components  key => array('quantity' => float, 'unit_cost' => a
 *                           whole number, in the same unit for all of them)
 * @return array  key => share
 */
function erp_stock_split_by_cost($total, $components)
{
    $weights = array();
    $costed = false;

    foreach ($components as $key => $component) {
        $weights[$key] = (int) round(max(0, $component['unit_cost']) * (float) $component['quantity']);
        $costed = $costed || ($weights[$key] > 0);
    }

    if (!$costed) {
        foreach ($components as $key => $component) {
            $weights[$key] = (int) round((float) $component['quantity'] * 10000);
        }
    }

    return erp_allocate((int) $total, $weights);
}

/**
 * The moves a returned line makes from the moves its invoice line made: each
 * one (one per component of a bundle line) takes back the returned share of
 * its quantity and cost, and changes the stock only if the original did and
 * the share is whole.
 *
 * @param array $parent_moves     erp_stock_moves rows of the invoice line:
 *                                product_id, kind, quantity, cost_total,
 *                                stock_wanted and unit_cost, which the
 *                                returned units keep
 * Each share is the rounded running total after this return less the one
 * before it, so a line returned in parts gives back exactly the cost and
 * quantity it moved: three single returns of a 3-unit line costed 200 take
 * back 67, 66 and 67, where three rounded thirds would take back 201.
 *
 * @param float $parent_quantity  the invoice line's quantity
 * @param float $returned         the quantity returned
 * @param float $returned_before  the line's quantity already returned by
 *                                returns still standing
 * @param array $kept             product id => units of a returned set the buyer
 *                                kept: they come off this return's move with
 *                                their part of its cost
 * @return array  list of product_id, kind, direction, quantity, cost_total,
 *                stock_wanted, purchase_side, unit_cost where the move has one
 */
function erp_stock_return_moves($parent_moves, $parent_quantity, $returned, $returned_before = 0.0, array $kept = array())
{
    $parent_quantity = (float) $parent_quantity;
    $returned = (float) $returned;
    $before = max(0.0, (float) $returned_before);
    $out = array();

    if (($parent_quantity <= 0) || ($returned <= 0)) {
        return $out;
    }

    $share_before = $before / $parent_quantity;
    $share_after = ($before + $returned) / $parent_quantity;

    foreach ($parent_moves as $parent) {
        if ((float) $parent['quantity'] <= 0) {
            continue;
        }

        $purchase = ((string) $parent['kind'] === 'purchase');
        $quantity = round(round((float) $parent['quantity'] * $share_after, 4) - round((float) $parent['quantity'] * $share_before, 4), 4);
        $cost = (int) round((int) $parent['cost_total'] * $share_after) - (int) round((int) $parent['cost_total'] * $share_before);
        $left_out = min($quantity, max(0, (float) ($kept[(int) $parent['product_id']] ?? 0)));

        if (($left_out > 0) && ($quantity > 0)) {
            $cost -= (int) round($cost * $left_out / $quantity);
            $kept[(int) $parent['product_id']] -= $left_out;
            $quantity = round($quantity - $left_out, 4);

            if ($quantity <= 0) {
                continue;
            }
        }

        $out[] = array(
            'product_id' => (int) $parent['product_id'],
            'kind' => $purchase ? 'purchase_return' : 'sales_return',
            'direction' => $purchase ? 'out' : 'in',
            'quantity' => $quantity,
            'cost_total' => $cost,
            'stock_wanted' => ((int) $parent['stock_wanted'] === 1) && erp_stock_whole($quantity),
            'purchase_side' => $purchase,
        ) + (isset($parent['unit_cost']) ? array('unit_cost' => erp_price_exact($parent, 'unit_cost')) : array());
    }

    return $out;
}

/**
 * The lines of an invoice that move stock: those of a product that is still
 * there, and those of a bundle deleted since the sale, whose components the
 * order kept (erp_stock_snapshot_components()). Pure.
 *
 * @param int  $invoice_id
 * @param bool $bundles    erp_stock_bundles_ready()
 * @return string
 */
function erp_stock_invoice_lines_sql($invoice_id, $bundles)
{
    return "SELECT i.id, i.product_id, i.quantity, i.line_total, i.discount_amount, p.inventory,
            " . ($bundles ? "p.bundle" : "0 AS bundle") . "
        FROM erp_invoice_items i
        LEFT JOIN products p ON p.id = i.product_id
        WHERE i.invoice_id = '" . (int) $invoice_id . "' AND i.product_id > 0 AND i.quantity > 0
            AND (p.id IS NOT NULL" . ($bundles ? "
                OR EXISTS (SELECT 1 FROM erp_invoice_item_components c WHERE c.line_id = i.id)" : '') . ")
        ORDER BY i.line_no ASC, i.id ASC";
}

/**
 * The moves an issued invoice makes: goods in on a purchase invoice, out on a
 * sales invoice. The moves of an invoice raised from an order record the cost
 * and change no count (the order moved the stock); a line with no product
 * behind it makes none. A bundle line moves its components, one move each,
 * and never the bundle, whose stock is a cache of theirs; on a purchase the
 * line's net is shared over them by their cost. Runs inside the caller's
 * transaction.
 *
 * @param int $invoice_id
 * @param int $created_by
 * @return bool  false on a database error
 */
function erp_stock_post_invoice($invoice_id, $created_by = 0)
{
    if (!erp_stock_ready()) {
        return true;
    }

    $invoice = db_item("SELECT id, direction, doc_type, order_id, currency, exchange_rate, issue_date
        FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice) || ((string) $invoice['doc_type'] !== 'invoice')) {
        return true;
    }

    $purchase = ((string) $invoice['direction'] === 'purchase');
    $from_order = !erp_invoice_is_typed($invoice);
    $foreign = !erp_document_in_base($invoice);
    $bundles = erp_stock_bundles_ready();
    $snapshots = $bundles ? erp_stock_invoice_components((int) $invoice['id']) : array();
    $bought = array();

    foreach ((array) db_items(erp_stock_invoice_lines_sql($invoice['id'], $bundles)) as $line) {

        $net = (int) $line['line_total'] - (int) $line['discount_amount'];
        // What the goods cost the store, in its own currency and without the
        // VAT it takes back; a sale leaves at the average.
        $cost = $purchase ? ($foreign ? erp_to_base($net, (float) $invoice['exchange_rate']) : $net) : null;
        $moves = array();

        if ($bundles && (isset($snapshots[(int) $line['id']]) || ((int) $line['bundle'] === 1))) {
            $components = $snapshots[(int) $line['id']]
                ?? erp_stock_snapshot_components((int) $invoice['id'], (int) $line['id'], (int) $line['product_id']);

            if ($components === false) {
                return false;
            }

            $products = empty($components) ? array() : (array) db_items("SELECT id, inventory FROM products
                WHERE id IN (" . implode(',', array_map('intval', array_keys($components))) . ")");
            $tracked = array();
            foreach ($products as $product) {
                $tracked[(int) $product['id']] = ((int) $product['inventory'] === 1);
            }

            $shares = array();
            foreach ($components as $component_id => $per_bundle) {
                $known = erp_stock_price_hint($component_id);
                $unit = erp_stock_cost_millionths($known, 'avg_cost');
                $shares[$component_id] = array(
                    'quantity' => (float) $line['quantity'] * $per_bundle,
                    'unit_cost' => ($unit > 0) ? $unit : erp_stock_cost_millionths($known, 'last_cost'),
                );
            }

            $split = $purchase ? erp_stock_split_by_cost($cost, $shares) : array();

            foreach ($shares as $component_id => $share) {
                $moves[] = array(
                    'product_id' => $component_id,
                    'quantity' => $share['quantity'],
                    'cost_total' => $purchase ? (int) $split[$component_id] : null,
                    'tracked' => !empty($tracked[$component_id]),
                );
            }
        } else {
            $moves[] = array(
                'product_id' => (int) $line['product_id'],
                'quantity' => (float) $line['quantity'],
                'cost_total' => $cost,
                'tracked' => ((int) $line['inventory'] === 1),
            );
        }

        foreach ($moves as $move) {
            $ok = erp_stock_record(array(
                'product_id' => $move['product_id'],
                'invoice_id' => (int) $invoice['id'],
                'line_id' => (int) $line['id'],
                'kind' => $purchase ? 'purchase' : 'sale',
                'direction' => $purchase ? 'in' : 'out',
                'quantity' => $move['quantity'],
                'cost_total' => $move['cost_total'],
                'stock_wanted' => !$from_order && erp_stock_documents_on() && $move['tracked'] && erp_stock_whole($move['quantity']),
                'doc_date' => (string) $invoice['issue_date'],
                'created_by' => (int) $created_by,
                'purchase_side' => $purchase,
            ));

            if (!$ok) {
                return false;
            }

            if ($purchase) {
                $bought[] = (int) $move['product_id'];
            }
        }
    }

    return erp_stock_incomplete_orders_mark($bought);
}

/**
 * The orders whose profit is incomplete and that sold one of these products,
 * on a line of its own or as a component of a bundle. Pure.
 *
 * @param array $product_ids
 * @param bool  $components  order_item_components is there
 * @return string  '' when no product is asked
 */
function erp_stock_incomplete_orders_sql(array $product_ids, $components)
{
    $ids = array();

    foreach ($product_ids as $id) {
        if ((int) $id > 0) {
            $ids[(int) $id] = (int) $id;
        }
    }

    if (empty($ids)) {
        return '';
    }

    $in = implode(',', $ids);

    $sql = "SELECT order_items.order_id
        FROM order_items
        INNER JOIN erp_order_profit ON erp_order_profit.order_id = order_items.order_id
        WHERE order_items.product_id IN (" . $in . ") AND erp_order_profit.state = 'incomplete'";

    if ($components) {
        $sql .= "
        UNION
        SELECT order_item_components.order_id
        FROM erp_order_profit
        INNER JOIN order_item_components ON order_item_components.order_id = erp_order_profit.order_id
        WHERE erp_order_profit.state = 'incomplete' AND order_item_components.product_id IN (" . $in . ")";
    }

    return $sql;
}

/**
 * Have the profit of the orders that waited for a cost worked out again: an
 * order sold before its goods were first bought is incomplete, and nothing
 * on the order itself changes when a purchase invoice gives them a cost, so
 * the hourly pass (erp_order_profit_run()) would never look at it again.
 *
 * The orders are read first and marked by their ids: an UPDATE that searched
 * for them would lock every profit row until the invoice is committed.
 *
 * @param array $product_ids  the products a purchase invoice brought in
 * @return bool  false on a database error
 */
function erp_stock_incomplete_orders_mark(array $product_ids)
{
    if (empty($product_ids) || !pg_schema_has('erp_order_profit')) {
        return true;
    }

    $sql = erp_stock_incomplete_orders_sql($product_ids, pg_schema_has('order_item_components'));

    if ($sql === '') {
        return true;
    }

    foreach (array_chunk(array_map('intval', (array) db_values($sql)), 500) as $chunk) {
        if (erp_query("UPDATE erp_order_profit SET stale = 1 WHERE order_id IN (" . implode(',', $chunk) . ")") === false) {
            return false;
        }
    }

    return true;
}

/**
 * The moves a return makes: each returned line takes back its share of the
 * moves the invoice line made (one per component of a bundle line), at their
 * cost, and changes the stock only where they did. A line of an invoice that
 * made no move (issued before stock was kept) makes none when it comes back.
 * Runs inside the caller's transaction.
 *
 * @param int   $return_id
 * @param int   $created_by
 * @param array $kept       invoice line id => product id => units of the
 *                          returned sets the buyer kept
 * @return bool  false on a database error
 */
function erp_stock_post_return($return_id, $created_by = 0, array $kept = array())
{
    if (!erp_stock_ready()) {
        return true;
    }

    $return = db_item("SELECT id, issue_date FROM erp_invoices WHERE id = '" . (int) $return_id . "' LIMIT 1");

    if (!is_array($return)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept_later.php');

    foreach ((array) db_items("SELECT back.id, back.parent_line_id, back.product_id, back.quantity, " . erp_return_part_exists_sql('back') . " AS part
        FROM erp_invoice_items back
        WHERE back.invoice_id = '" . (int) $return['id'] . "' AND back.parent_line_id > 0 AND back.quantity > 0") as $line) {

        $parents = (array) db_items("SELECT id, product_id, kind, quantity, cost_total, stock_wanted, " . pg_stock_cost_columns('unit_cost') . " FROM erp_stock_moves
            WHERE line_id = '" . (int) $line['parent_line_id'] . "' AND kind IN ('purchase', 'sale')
            ORDER BY id ASC");

        if (empty($parents)) {
            continue;
        }

        $parent_quantity = (float) db_value("SELECT quantity FROM erp_invoice_items WHERE id = '" . (int) $line['parent_line_id'] . "' LIMIT 1");

        // What earlier returns of the same line took back and still stand
        // (a cancelled return's moves are turned round), so this one's cost
        // share is taken from the running total.
        $returned_before = (float) db_value("SELECT COALESCE(SUM(i.quantity), 0) FROM erp_invoice_items i
            WHERE i.parent_line_id = '" . (int) $line['parent_line_id'] . "' AND i.id <> '" . (int) $line['id'] . "'
              AND NOT " . erp_return_part_exists_sql('i') . "
              AND EXISTS (SELECT 1 FROM erp_stock_moves m
                  WHERE m.line_id = i.id AND m.kind IN ('purchase_return', 'sales_return')
                    AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = m.id))");

        if ((int) $line['part'] === 1) {
            // A kept part that comes back later: its own units alone.
            $moves = erp_return_part_moves($parents, (int) $line['product_id'], (float) $line['quantity'],
                (float) db_value("SELECT COALESCE(SUM(m.quantity), 0) FROM erp_stock_moves m
                    WHERE m.product_id = '" . (int) $line['product_id'] . "' AND m.kind = 'sales_return'
                      AND m.line_id IN (SELECT i.id FROM erp_invoice_items i WHERE i.parent_line_id = '" . (int) $line['parent_line_id'] . "')
                      AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = m.id)"));
        } else {
            $moves = erp_stock_return_moves($parents, $parent_quantity, (float) $line['quantity'], $returned_before, $kept[(int) $line['parent_line_id']] ?? array());
        }

        foreach ($moves as $move) {
            $ok = erp_stock_record(array_merge($move, array(
                'invoice_id' => (int) $return['id'],
                'line_id' => (int) $line['id'],
                'doc_date' => (string) $return['issue_date'],
                'created_by' => (int) $created_by,
            )));

            if (!$ok) {
                return false;
            }
        }
    }

    return true;
}

/**
 * The moves a cancellation makes: every move the document made, turned
 * round, at the same quantity and cost, each paired with the move it turns
 * round by reverses_id (a bundle line's components one by one). Runs inside
 * the caller's transaction.
 *
 * @param int $invoice_id  The invoice or return being cancelled
 * @param int $created_by
 * @return bool  false on a database error
 */
function erp_stock_post_cancel($invoice_id, $created_by = 0)
{
    // The moves of a make name no invoice.
    if (!erp_stock_ready() || ((int) $invoice_id <= 0)) {
        return true;
    }

    foreach ((array) db_items("SELECT m.* FROM erp_stock_moves m
        WHERE m.invoice_id = '" . (int) $invoice_id . "' AND m.kind <> 'cancel'
          AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = m.id)
        ORDER BY m.id ASC") as $move) {

        $ok = erp_stock_record(array(
            'product_id' => (int) $move['product_id'],
            'invoice_id' => (int) $move['invoice_id'],
            'line_id' => (int) $move['line_id'],
            'kind' => 'cancel',
            'direction' => ((string) $move['direction'] === 'in') ? 'out' : 'in',
            'quantity' => (float) $move['quantity'],
            'cost_total' => (int) $move['cost_total'],
            'unit_cost' => erp_price_exact($move, 'unit_cost'),
            'stock_wanted' => ((int) $move['stock_wanted'] === 1),
            'reverses_id' => (int) $move['id'],
            'doc_date' => date('Y-m-d'),
            'created_by' => (int) $created_by,
            'purchase_side' => in_array((string) $move['kind'], array('purchase', 'purchase_return'), true),
        ));

        if (!$ok) {
            return false;
        }
    }

    return true;
}

/**
 * What a claimed move really did to the count, signed, or null when nobody
 * wrote it down. With stock locations every change the ERP makes has its row
 * in the stock history (reason erp, ref erp:<move id>), and a move with no
 * row there changed nothing: the location held none. A move from before the
 * first location was added, or of a site without locations, keeps the figure
 * itself (stock_changed); an older one, with NULL there, is not known. A
 * product that tracked no stock when the move was applied (stock_applied 2)
 * was left alone on any site.
 *
 * @param array $move  erp_stock_moves row: id, product_id, stock_applied,
 *                     created_at and, where the column is there, stock_changed
 * @return int|null
 */
function erp_stock_move_counted($move)
{
    if ((int) $move['stock_applied'] === 2) {
        return 0;
    }

    if ((int) $move['stock_applied'] !== 1) {
        return null;
    }

    if (!pg_stock_has_locations()
        || ((int) $move['created_at'] < (int) db_value("SELECT MIN(created_at) FROM stock_locations"))) {
        return isset($move['stock_changed']) ? (int) $move['stock_changed'] : null;
    }

    return (int) db_value("SELECT COALESCE(SUM(delta), 0) FROM stock_moves
        WHERE product_id = '" . (int) $move['product_id'] . "' AND reason = 'erp' AND ref = 'erp:" . (int) $move['id'] . "'");
}

/**
 * How much of a move that undoes another reaches the count: no more than the
 * undone moves changed it by. Pieces that never left cannot come back, and
 * pieces that never came in cannot leave. Pure.
 *
 * @param int   $delta    the move's own change, signed
 * @param array $counted  what each move it undoes did (erp_stock_move_counted()),
 *                        and what was undone of them so far; one null: not known
 * @return int
 */
function erp_stock_undo_delta($delta, array $counted)
{
    $delta = (int) $delta;

    if (!$counted || in_array(null, $counted, true)) {
        return $delta;
    }

    $sum = (int) array_sum($counted);

    return ($delta > 0) ? min($delta, max(0, -$sum)) : max($delta, min(0, -$sum));
}

/**
 * What the moves a pending move undoes did to the count, for
 * erp_stock_undo_delta(): a cancellation undoes the move it turns round, as
 * the undoing of a make does; a customer's return undoes the sale of its line,
 * less what the line's other returns, and their cancellations, already moved.
 * Empty for any other move.
 *
 * @param array $move  erp_stock_moves row
 * @return array
 */
function erp_stock_undone_counts($move)
{
    $columns = 'm.id, m.product_id, m.stock_applied, m.created_at'
        . (pg_schema_has('erp_stock_moves', 'stock_changed') ? ', m.stock_changed' : '');
    $undone = array();

    if (in_array((string) $move['kind'], array('cancel', 'make_undo'), true)) {
        $undone = (array) db_items("SELECT " . $columns . " FROM erp_stock_moves m WHERE m.id = '" . (int) $move['reverses_id'] . "'");
    } elseif ((string) $move['kind'] === 'sales_return') {
        $parent_line = (int) db_value("SELECT parent_line_id FROM erp_invoice_items WHERE id = '" . (int) $move['line_id'] . "'");

        if ($parent_line > 0) {
            $undone = (array) db_items("SELECT " . $columns . " FROM erp_stock_moves m
                WHERE m.product_id = '" . (int) $move['product_id'] . "' AND m.stock_wanted = 1 AND m.stock_applied > 0
                  AND m.id <> '" . (int) $move['id'] . "'
                  AND ((m.kind = 'sale' AND m.line_id = '" . $parent_line . "')
                    OR (m.kind IN ('sales_return', 'cancel')
                        AND m.line_id IN (SELECT i.id FROM erp_invoice_items i WHERE i.parent_line_id = '" . $parent_line . "')))");
        }
    }

    return array_map('erp_stock_move_counted', $undone);
}

/**
 * Change the stock counts the committed moves ask for. Does nothing inside a
 * transaction: products is MyISAM, and a count changed there would survive
 * a rollback of the document it belongs to.
 *
 * Each move is claimed before its count is changed, so two requests cannot
 * apply the same move. The count moves in the statement itself and stops at
 * zero, the way the API writes stock; a product that has stopped tracking
 * stock since is left alone and the move says so (stock_applied 2). A move
 * that undoes another changes the count by no more than that one did
 * (erp_stock_undo_delta()), so what each move really changed is kept on it
 * (stock_changed).
 *
 * @param int $limit
 * @return int  Moves applied
 */
function erp_stock_apply_pending($limit = 200)
{
    if (!erp_stock_ready() || (erp_tx_depth() > 0)) {
        return 0;
    }

    $applied = 0;
    $touched = array();
    $before_moves = array();
    $last_moves = array();
    $keeps_changed = pg_schema_has('erp_stock_moves', 'stock_changed');

    foreach ((array) db_items("SELECT id, product_id, line_id, kind, direction, quantity, reverses_id FROM erp_stock_moves
        WHERE stock_wanted = 1 AND stock_applied = 0
        ORDER BY id ASC
        LIMIT " . max(1, (int) $limit)) as $move) {

        if ((erp_query("UPDATE erp_stock_moves SET stock_applied = 1 WHERE id = '" . (int) $move['id'] . "' AND stock_applied = 0") === false)
            || (mysqli_affected_rows(db::$con) !== 1)) {
            continue;
        }

        if ((int) db_value("SELECT inventory FROM products WHERE id = '" . (int) $move['product_id'] . "' LIMIT 1") !== 1) {
            erp_query("UPDATE erp_stock_moves SET stock_applied = 2" . ($keeps_changed ? ', stock_changed = 0' : '') . " WHERE id = '" . (int) $move['id'] . "'");
            continue;
        }

        $delta = (int) round((float) $move['quantity']) * (((string) $move['direction'] === 'in') ? 1 : -1);

        // A sale past what the default location held took fewer pieces than
        // its invoice names: its cancellation and its returns give back those.
        $delta = erp_stock_undo_delta($delta, erp_stock_undone_counts($move));

        // With stock locations the move lands at the default location
        // through the writer (a decrease takes what it holds there), then
        // the flag follows the total it wrote.
        $written = pg_stock_total_write((int) $move['product_id'], 'adjust', $delta, 0, 'erp', 'erp:' . (int) $move['id']);
        $changed = !empty($written['ok']) ? (int) $written['delta'] : 0;

        // Without locations the count is written against the quantity that was
        // read, so what the move changed is known beside a checkout that sells
        // the same product; the last try writes whatever the quantity is by
        // then. out_of_stock first: MySQL applies the assignments left to
        // right, and the flag has to read the quantity as it stands.
        if ($written === null) {
            $quantity_sql = "GREATEST(0, CAST(inventory_quantity AS SIGNED) + (" . $delta . "))";

            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $before = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $move['product_id'] . "' LIMIT 1");

                $ok = erp_query("UPDATE products
                    SET " . pg_stock_out_flag_sql($quantity_sql) . ",
                        inventory_quantity = " . $quantity_sql . ",
                        timestamp = UNIX_TIMESTAMP()
                    WHERE id = '" . (int) $move['product_id'] . "' AND inventory = '1'"
                        . (($attempt < 3) ? " AND inventory_quantity = '" . $before . "'" : '') . "
                    LIMIT 1");

                // A decrease takes no more than is there.
                if (($ok !== false) && (mysqli_affected_rows(db::$con) > 0)) {
                    $changed = max($delta, -$before);
                    break;
                }
            }
        } else {
            erp_query("UPDATE products
                SET " . pg_stock_out_flag_sql('inventory_quantity') . ",
                    timestamp = UNIX_TIMESTAMP()
                WHERE id = '" . (int) $move['product_id'] . "'
                LIMIT 1");
        }

        erp_stock_changed_note((int) $move['id'], $delta, $changed);

        $stock = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $move['product_id'] . "' LIMIT 1");
        erp_query("UPDATE erp_stock_moves SET stock_after = '" . $stock . "'" . ($keeps_changed ? ", stock_changed = '" . $changed . "'" : '') . " WHERE id = '" . (int) $move['id'] . "'");

        $applied++;
        $touched[(int) $move['product_id']] = $stock;
        $last_moves[(int) $move['product_id']] = (int) $move['id'];
        $before_moves[(int) $move['product_id']] = $before_moves[(int) $move['product_id']] ?? ($stock - $changed);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    // The same announcements the stock API makes, so a marketplace and a
    // webhook subscriber hear of a purchase the way they hear of an API write.
    foreach ($touched as $product_id => $stock) {
        // The orders that already wait take their units of the goods first.
        if (pg_stock_give_waiting((int) $product_id, $before_moves[$product_id]) > 0) {
            $stock = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");
            // The document's Stock card shows the stock these goods left.
            erp_query("UPDATE erp_stock_moves SET stock_after = '" . $stock . "' WHERE id = '" . $last_moves[$product_id] . "'");
        }

        if (function_exists('pg_marketplace_product_changed')) {
            pg_marketplace_product_changed((int) $product_id);
        }

        if (function_exists('pg_announce')) {
            pg_announce('inventory.changed', array(
                'product_id' => (int) $product_id,
                'quantity' => (int) $stock,
                'out_of_stock' => ((int) $stock <= 0),
            ));

            // Low in stock, once on the crossing, as every other writer says it.
            $line = pg_product_stock_low_line_of((int) $product_id);

            if (pg_product_stock_low_crossed($line, $before_moves[$product_id], (int) $stock)) {
                pg_announce('stock.low', array(
                    'product_id' => (int) $product_id,
                    'name' => (string) db_value("SELECT name FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1"),
                    'quantity' => (int) $stock,
                    'threshold' => $line,
                ));
            }
        }
    }

    return $applied;
}

/**
 * What a screen says after it issued a document: the units of the goods that
 * came in that went to orders that already waited, and what is on sale.
 *
 * @return array  HTML lines for liveform's notices, empty when none were given
 */
function erp_stock_waiting_notices()
{
    // One pass applies a limited number of moves; a long document has more.
    while (erp_stock_apply_pending() > 0) {
        continue;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    return array_map('h', pg_stock_waiting_texts());
}

/**
 * Keep what a move this request applied asked of the count and what it
 * changed, both signed. They differ when a decrease met fewer pieces than it
 * takes out.
 *
 * @param int $move_id
 * @param int $asked
 * @param int $changed
 * @return void
 */
function erp_stock_changed_note($move_id, $asked, $changed)
{
    $GLOBALS['erp_stock_changed'][(int) $move_id] = array('asked' => (int) $asked, 'changed' => (int) $changed);
}

/**
 * What erp_stock_changed_note() kept for these moves. A move applied by
 * another request is not known and is left out.
 *
 * @param array $move_ids
 * @return array  move id => array(asked, changed)
 */
function erp_stock_changed(array $move_ids)
{
    return array_intersect_key((array) ($GLOBALS['erp_stock_changed'] ?? array()), array_flip(array_map('intval', $move_ids)));
}

/**
 * The products whose stock gave fewer pieces than the moves took out, the
 * lines of one product added up. Pure.
 *
 * @param array $moves    rows with id, product_id, product_name, product_sku
 * @param array $changed  erp_stock_changed()
 * @return array  product id => array(name, asked, taken)
 */
function erp_stock_shortage_rows(array $moves, array $changed)
{
    $rows = array();

    foreach ($moves as $move) {
        $known = $changed[(int) $move['id']] ?? null;

        if (($known === null) || ($known['asked'] >= 0)) {
            continue;
        }

        $product_id = (int) $move['product_id'];

        if (!isset($rows[$product_id])) {
            $name = trim((string) $move['product_name']);
            $rows[$product_id] = array('name' => ($name !== '') ? $name : (string) $move['product_sku'], 'asked' => 0, 'taken' => 0);
        }

        $rows[$product_id]['asked'] -= $known['asked'];
        $rows[$product_id]['taken'] -= $known['changed'];
    }

    return array_filter($rows, function ($row) {
        return $row['taken'] < $row['asked'];
    });
}

/**
 * The shortage in words, escaped for the page: a line per product, then
 * what is left to do. The stock is not corrected here: nothing tells which
 * later purchase brings the same goods in again.
 *
 * @param array  $rows        erp_stock_shortage_rows()
 * @param string $place       the stock location the goods left, '' without locations
 * @param string $counts_url  the Stock counts screen
 * @param string $after       what took the goods out: '' a document returned or
 *                            cancelled, 'make_undone', or 'make_saved' for the
 *                            goods a new make used
 * @return array  HTML, empty when nothing was short
 */
function erp_stock_shortage_texts(array $rows, $place, $counts_url, $after = '')
{
    if (!$rows) {
        return array();
    }

    $texts = array();

    foreach ($rows as $row) {
        $asked = erp_quantity_text($row['asked']);
        $taken = erp_quantity_text($row['taken']);
        $missing = erp_quantity_text($row['asked'] - $row['taken']);

        // The pieces missing at one location may stand at another one.
        $texts[] = h(((string) $place !== '')
            ? lang(array('string' => '{var:1}: {var:2} of {var:3} pieces were no longer at {var:4}, {var:5} were taken from the stock there.',
                'vars' => array($row['name'], $missing, $asked, (string) $place, $taken)))
            : lang(array('string' => '{var:1}: {var:2} of {var:3} pieces were already sold, {var:4} were taken from the stock.',
                'vars' => array($row['name'], $missing, $asked, $taken))));
    }

    if ($after === 'make_saved') {
        $todo = lang('The make keeps the quantities you entered. Count these goods and correct their stock with a stock count.');
    } elseif ($after === 'make_undone') {
        $todo = lang('If you enter this make again, the stock will be too high by the missing pieces. Correct it with a stock count.');
    } else {
        $todo = lang('If you enter these goods again on a new invoice, the stock will be too high by the missing pieces. Correct it with a stock count.');
    }

    $texts[] = h($todo) . ' <a href="' . h($counts_url) . '">' . h(lang('Stock counts')) . '</a>';

    return $texts;
}

/**
 * What a screen says after it returned or cancelled a document: the pieces
 * the stock no longer held. Asked in the request that wrote the document.
 *
 * @param int $invoice_id  the return, or the cancelled document
 * @return array  HTML lines for liveform's warnings, empty when nothing was short
 */
function erp_stock_shortage_warnings($invoice_id)
{
    // One pass applies a limited number of moves; a long document has more.
    while (erp_stock_apply_pending() > 0) {
        continue;
    }

    $moves = erp_stock_document_moves($invoice_id);
    $rows = erp_stock_shortage_rows($moves, erp_stock_changed(array_column($moves, 'id')));

    return erp_stock_shortage_texts($rows,
        ($rows && pg_stock_has_locations()) ? pg_stock_location_name(pg_stock_default_location()) : '',
        'erp_stock_counts.php');
}

/**
 * The products a sales invoice sold past the stock: the pieces its moves
 * asked for and the ones the stock gave. A product that takes back orders is
 * sold past its stock on purpose and is left out. Pure.
 *
 * @param array $moves    erp_stock_document_moves()
 * @param array $changed  erp_stock_changed()
 * @return array  product id => array(name, asked, taken)
 */
function erp_stock_sale_short_rows(array $moves, array $changed)
{
    return erp_stock_shortage_rows(array_filter($moves, function ($move) {
        return (int) ($move['backorder'] ?? 0) !== 1;
    }), $changed);
}

/**
 * The same of a draft's lines against the stock now, the lines of one product
 * added up. Only what issuing it would count: tracked products in whole
 * units; a bundle by its parts, which erp_stock_draft_part_lines() puts in its
 * place. Pure.
 *
 * @param array $lines  product_id, product_name, product_sku, quantity,
 *                      inventory, inventory_quantity, backorder, bundle
 * @return array  product id => array(name, asked, taken)
 */
function erp_stock_draft_short_rows(array $lines)
{
    $rows = array();

    foreach ($lines as $line) {
        $product_id = (int) $line['product_id'];

        if (($product_id <= 0) || ((int) $line['inventory'] !== 1) || ((int) $line['backorder'] === 1)
            || ((int) ($line['bundle'] ?? 0) === 1) || !erp_stock_whole($line['quantity'])) {
            continue;
        }

        if (!isset($rows[$product_id])) {
            $name = trim((string) $line['product_name']);
            $rows[$product_id] = array('name' => ($name !== '') ? $name : (string) $line['product_sku'], 'asked' => 0, 'taken' => max(0, (int) $line['inventory_quantity']));
        }

        $rows[$product_id]['asked'] += (int) round((float) $line['quantity']);
    }

    return array_filter($rows, function ($row) {
        return $row['taken'] < $row['asked'];
    });
}

/**
 * A draft's lines with each bundle line replaced by its parts, as issuing the
 * draft would move them. A bundle with no contents moves nothing. Pure.
 *
 * @param array $lines     see erp_stock_draft_short_rows()
 * @param array $contents  pg_bundle_items_of() of the bundles on the lines
 * @return array
 */
function erp_stock_draft_part_lines(array $lines, array $contents)
{
    $out = array();

    foreach ($lines as $line) {
        if ((int) ($line['bundle'] ?? 0) !== 1) {
            $out[] = $line;
            continue;
        }

        foreach ($contents[(int) $line['product_id']] ?? array() as $part) {
            $out[] = array(
                'product_id' => $part['product_id'],
                'product_name' => $part['short_description'],
                'product_sku' => $part['name'],
                'quantity' => (float) $line['quantity'] * max(1, (int) $part['quantity']),
                'inventory' => $part['inventory'],
                'inventory_quantity' => $part['inventory_quantity'],
                'backorder' => $part['backorder'],
                'bundle' => 0,
            );
        }
    }

    return $out;
}

/**
 * Those products in words, escaped for the page: a line per product, the
 * place counted when there are stock locations, then what is left to do.
 *
 * @param array  $rows        erp_stock_sale_short_rows() or erp_stock_draft_short_rows()
 * @param string $place       the stock location, '' without locations
 * @param string $counts_url  the Stock counts screen
 * @param bool   $issued      the invoice is issued, else still a draft
 * @return array  HTML, empty when there is none
 */
function erp_stock_sale_short_texts(array $rows, $place, $counts_url, $issued)
{
    if (!$rows) {
        return array();
    }

    $texts = array();

    foreach ($rows as $row) {
        $vars = array($row['name'], erp_quantity_text($row['asked']), erp_quantity_text($row['taken']));
        $texts[] = h($issued
            ? lang(array('string' => 'This invoice sells {var:2} × {var:1}, the stock gave {var:3}.', 'vars' => $vars))
            : lang(array('string' => 'This draft sells {var:2} × {var:1}, the stock holds {var:3}.', 'vars' => $vars)));
    }

    if ((string) $place !== '') {
        $texts[] = h(lang(array('string' => 'Counted at the stock location {var:1}.', 'vars' => (string) $place)));
    }

    $texts[] = h(lang('The missing pieces may already be sold in an order or at the counter: check before you hand the goods over. If they are in the shop, correct the stock with a stock count.'))
        . ' <a href="' . h($counts_url) . '">' . h(lang('Stock counts')) . '</a>';

    return $texts;
}

/**
 * What a screen says after it issued a typed invoice: the products it sold
 * past the stock. An order's invoice moves no count and a purchase brings
 * goods in, so neither says anything.
 *
 * @param int $invoice_id
 * @return array  HTML lines for liveform's warnings
 */
function erp_stock_sale_short_warnings($invoice_id)
{
    // One pass applies a limited number of moves; a long document has more.
    while (erp_stock_apply_pending() > 0) {
        continue;
    }

    $moves = erp_stock_document_moves($invoice_id);
    $rows = erp_stock_sale_short_rows($moves, erp_stock_changed(array_column($moves, 'id')));

    return erp_stock_sale_short_texts($rows,
        ($rows && pg_stock_has_locations()) ? pg_stock_location_name(pg_stock_default_location()) : '',
        'erp_stock_counts.php', true);
}

/**
 * What a sales invoice draft says while it is open: the products the stock
 * holds too few of, sold since the draft or its quote was written.
 *
 * @param array $invoice  erp_invoices row
 * @return array  HTML lines
 */
function erp_stock_draft_short_warnings($invoice)
{
    if (((string) $invoice['direction'] !== 'sales') || ((string) $invoice['doc_type'] !== 'invoice')
        || !erp_stock_documents_on() || !erp_invoice_is_typed($invoice)) {
        return array();
    }

    $lines = (array) db_items("SELECT l.product_id, l.quantity, p.name AS product_sku, p.short_description AS product_name,
            p.inventory, p.inventory_quantity, p.backorder" . (erp_stock_bundles_ready() ? ', p.bundle' : '') . "
        FROM erp_invoice_items l
        INNER JOIN products p ON p.id = l.product_id
        WHERE l.invoice_id = '" . (int) $invoice['id'] . "'
        ORDER BY l.line_no ASC, l.id ASC");
    $bundle_ids = array_column(array_filter($lines, function ($line) {
        return (int) ($line['bundle'] ?? 0) === 1;
    }), 'product_id');
    $lines = $bundle_ids ? erp_stock_draft_part_lines($lines, pg_bundle_items_of($bundle_ids)) : $lines;
    $place = '';

    // The invoice takes its goods from the default location.
    if ($lines && pg_stock_has_locations()) {
        $default = pg_stock_default_location();
        $place = pg_stock_location_name($default);

        foreach ($lines as $key => $line) {
            $here = pg_stock_quantity_at((int) $line['product_id'], $default, (int) $line['inventory_quantity']);
            $lines[$key]['inventory_quantity'] = ($here === null) ? $line['inventory_quantity'] : $here;
        }
    }

    return erp_stock_sale_short_texts(erp_stock_draft_short_rows($lines), $place, 'erp_stock_counts.php', false);
}

/**
 * Whether a move left the count as it was because it carries a part of a
 * unit (erp_stock_whole()) of a product that tracks stock. Pure.
 *
 * @param array $move  erp_stock_moves row with the product's inventory
 * @return bool
 */
function erp_stock_move_fraction($move)
{
    return ((int) $move['stock_wanted'] !== 1)
        && ((int) ($move['inventory'] ?? 0) === 1)
        && ((float) $move['quantity'] > 0)
        && !erp_stock_whole($move['quantity']);
}

/**
 * The products a document moved by a part of a unit, the lines of one
 * product added up. Pure.
 *
 * @param array $moves  erp_stock_document_moves()
 * @return array  product id => array(name, quantity)
 */
function erp_stock_fraction_rows(array $moves)
{
    $rows = array();

    foreach ($moves as $move) {
        if (!erp_stock_move_fraction($move)) {
            continue;
        }

        $product_id = (int) $move['product_id'];

        if (!isset($rows[$product_id])) {
            $name = trim((string) $move['product_name']);
            $rows[$product_id] = array('name' => ($name !== '') ? $name : (string) $move['product_sku'], 'quantity' => 0.0);
        }

        $rows[$product_id]['quantity'] = round($rows[$product_id]['quantity'] + (float) $move['quantity'], 4);
    }

    return $rows;
}

/**
 * Those products in words, escaped for the page: a line per product, then
 * what is left to do.
 *
 * @param array  $rows        erp_stock_fraction_rows()
 * @param string $counts_url  the Stock counts screen
 * @return array  HTML, empty when there is none
 */
function erp_stock_fraction_texts(array $rows, $counts_url)
{
    if (!$rows) {
        return array();
    }

    $texts = array();

    foreach ($rows as $row) {
        $texts[] = h(lang(array('string' => '{var:1}: the quantity {var:2} did not change the stock, which is counted in whole units.',
            'vars' => array($row['name'], erp_quantity_text($row['quantity'])))));
    }

    $texts[] = h(lang('Correct the stock with a stock count, or switch stock tracking off for a product sold by weight.'))
        . ' <a href="' . h($counts_url) . '">' . h(lang('Stock counts')) . '</a>';

    return $texts;
}

/**
 * What a screen says after it issued a document: the products whose stock
 * stayed as it was because the quantity is not a whole number. An order's
 * documents say nothing (the order moved the stock), and neither does a shop
 * whose documents move no stock.
 *
 * @param int $invoice_id
 * @return array  HTML lines for liveform's warnings
 */
function erp_stock_fraction_warnings($invoice_id)
{
    if (!erp_stock_ready() || !erp_stock_documents_on()) {
        return array();
    }

    $invoice = db_item("SELECT id, order_id FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (is_array($invoice) && !erp_invoice_is_typed($invoice)) {
        return array();
    }

    return erp_stock_fraction_texts(erp_stock_fraction_rows(erp_stock_document_moves($invoice_id)), 'erp_stock_counts.php');
}

/**
 * The moves a document made, with the product each one moved.
 *
 * @param int $invoice_id
 * @return array
 */
function erp_stock_document_moves($invoice_id)
{
    if (!erp_stock_ready()) {
        return array();
    }

    return (array) db_items("SELECT m.*, p.name AS product_sku, p.short_description AS product_name, p.inventory, p.backorder
        FROM erp_stock_moves m
        LEFT JOIN products p ON p.id = m.product_id
        WHERE m.invoice_id = '" . (int) $invoice_id . "'
        ORDER BY m.id ASC");
}

/**
 * What a move did to the count, in words for the screens.
 *
 * @param array $move  erp_stock_moves row
 * @return string
 */
function erp_stock_effect_text($move)
{
    $sign = ((string) $move['direction'] === 'in') ? '+' : '−';
    $quantity = $sign . erp_quantity_text($move['quantity']);

    if ((int) $move['stock_wanted'] !== 1) {
        return erp_stock_move_fraction($move)
            ? lang(array('string' => '{var:1}, stock not changed: it is counted in whole units', 'vars' => $quantity))
            : lang(array('string' => '{var:1}, stock count not changed', 'vars' => $quantity));
    }

    switch ((int) $move['stock_applied']) {
        case 1:
            return lang(array('string' => '{var:1}, stock now {var:2}', 'vars' => array($quantity, erp_quantity_text($move['stock_after']))));
        case 2:
            return lang(array('string' => '{var:1}, the product no longer tracks stock', 'vars' => $quantity));
    }

    return lang(array('string' => '{var:1}, waiting to be counted', 'vars' => $quantity));
}

/**
 * A movement's unit cost and cost as the screens show them. A sale, or its
 * return, written while its product had no cost says so: its 0 is not known,
 * not nothing (erp_profit_move_costs()). A service or a donation costs nothing.
 * Pure but for the language.
 *
 * @param array $move      erp_stock_moves row
 * @param array $costless  erp_profit_costless_products() of the moves' products
 * @return array  unit, total
 */
function erp_stock_move_cost_texts($move, array $costless = array())
{
    if (!pg_stock_move_costed($move) && !isset($costless[(int) $move['product_id']]) && in_array((string) $move['kind'], array('sale', 'sales_return'), true)) {
        return array('unit' => '—', 'total' => lang('Cost not known'));
    }

    return array('unit' => erp_stock_cost_text($move, 'unit_cost'), 'total' => erp_money_out(pg_round_to_step((int) $move['cost_total'], erp_home_unit())));
}

/**
 * The products that have a cost, with their stock, for the stock screen. A
 * bundle with a cost from before it became one is left out: its stock is
 * worked out from its parts, which are listed themselves.
 *
 * @return array rows; closed_quantity: the units at locations closed to sale;
 *               supplier_held, own_quantity: pg_stock_supplier_attach()
 */
function erp_stock_costed_products()
{
    if (!erp_stock_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');

    return pg_stock_supplier_attach(pg_stock_closed_attach((array) db_items("SELECT c.product_id, " . pg_stock_cost_columns('avg_cost', 'c') . ", c.costed_quantity, " . pg_stock_cost_columns('last_cost', 'c') . ", c.last_cost_date,
            p.name AS product_sku, p.short_description AS product_name, p.inventory, p.inventory_quantity, p.enabled
        FROM erp_product_costs c
        INNER JOIN products p ON p.id = c.product_id"
        . (pg_bundles_ready() ? ' WHERE p.bundle = 0' : '') . "
        ORDER BY COALESCE(NULLIF(p.short_description, ''), p.name) ASC, p.id ASC")));
}

/**
 * The line that says of how many products the stock value leaves the
 * supplier's units out, on the stock screen and in the accountant's pack.
 * Pure but for the language.
 *
 * @param int $count
 * @return string
 */
function erp_stock_supplier_note($count)
{
    return lang(array('string' => 'Left out of the stock value: the units of {var:1} product(s) that are at the supplier', 'vars' => (int) $count));
}

/**
 * A stock value as it is printed: a unit cost may hold a fraction, an amount in
 * a currency without decimals does not. The two parts add up to the total. For
 * one product, and for the exact sums of several. As it is for a unit of 1. Pure.
 *
 * @param array $worth  erp_stock_worth(), or total and closed
 * @param int   $unit   the base currency's smallest unit (erp_home_unit())
 * @return array the same, with sale
 */
function erp_stock_worth_whole(array $worth, $unit)
{
    $worth['total'] = pg_round_to_step($worth['total'], $unit);
    $worth['closed'] = pg_round_to_step($worth['closed'], $unit);
    $worth['sale'] = $worth['total'] - $worth['closed'];

    return $worth;
}

/**
 * What a costed product's stock is worth at its average cost: the units for
 * sale, the ones at locations closed to sale, and both. Nothing for a
 * product that does not track stock, nor for units that are a supplier's:
 * of such a product the shop's own units alone count.
 * All the units are multiplied and rounded once, and the ones for sale are
 * what the closed ones leave of it. Pure.
 *
 * @param array $row a row of erp_stock_costed_products()
 * @return array units, closed_units, sale, closed, total (minor units)
 */
function erp_stock_worth(array $row)
{
    $tracked = ((int) $row['inventory'] === 1);
    $units = $tracked ? max(0, (int) (empty($row['supplier_held']) ? $row['inventory_quantity'] : ($row['own_quantity'] ?? 0))) : 0;
    $closed_units = $tracked ? max(0, (int) ($row['closed_quantity'] ?? 0)) : 0;
    $average = erp_price_exact($row, 'avg_cost');
    $total = (int) erp_price_line_total($average, $units + $closed_units);
    $closed = (int) erp_price_line_total($average, $closed_units);

    return array('units' => $units, 'closed_units' => $closed_units, 'sale' => $total - $closed, 'closed' => $closed, 'total' => $total);
}

/**
 * How many products count stock but have no cost yet: nothing has been bought
 * for them on a purchase invoice.
 *
 * @return int
 */
function erp_stock_uncosted_count()
{
    if (!erp_stock_ready()) {
        return 0;
    }

    // A product in the catalogue's Recycle Bin is left out: no purchase
    // invoice can take it, so it can never be given the cost the note asks for.
    // So is a bundle: its parts carry the cost.
    return (int) db_value("SELECT COUNT(*) FROM products p
        LEFT JOIN erp_product_costs c ON c.product_id = p.id
        WHERE p.inventory = '1'" . pg_catalog_bin_live_sql('p') . " AND c.product_id IS NULL"
        . (pg_bundles_ready() ? ' AND p.bundle = 0' : ''));
}

/**
 * The latest movements, newest first, with their product and document.
 *
 * @param int $product_id  0 for every product
 * @param int $limit
 * @return array
 */
function erp_stock_recent_moves($product_id = 0, $limit = 200)
{
    if (!erp_stock_ready()) {
        return array();
    }

    return (array) db_items("SELECT m.*, p.name AS product_sku, p.short_description AS product_name, p.inventory,
            i.full_number, i.direction AS document_direction, i.doc_type AS document_type
        FROM erp_stock_moves m
        LEFT JOIN products p ON p.id = m.product_id
        LEFT JOIN erp_invoices i ON i.id = m.invoice_id
        " . (((int) $product_id > 0) ? "WHERE m.product_id = '" . (int) $product_id . "'" : "") . "
        ORDER BY m.id DESC
        LIMIT " . max(1, (int) $limit));
}
