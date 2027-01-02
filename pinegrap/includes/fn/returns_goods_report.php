<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What returns brought back: the units found fit for sale, the ones that
 * were not (kept at a stock location closed to sale, or kept nowhere), the
 * ones nobody has said anything of, and what the unfit ones cost the shop,
 * apart from the money given back. For the Returns screen, the Performance
 * card of a product and the goods lost in Profit and loss.
 *
 * Units are pieces: a set counts by its parts, which their own rows
 * (order_return_item_parts) say were fit, kept by the buyer or neither; of a
 * set received before the rows the stock moves (pg_return_stock_ref()) do. A
 * kept part did not come back: it counts nowhere. Read are the
 * returns whose goods are here (pg_return_stock_open()) and the products the
 * return's own screen asks about. Goods refunded without coming back
 * (pg_return_without_goods()) are counted apart, all of them as lost.
 *
 * Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');

/**
 * The figures of the goods that came back.
 *
 * @param int    $from  goods received from this moment on, 0 for all
 * @param bool   $costs read what the unfit units cost
 * @param string $where more conditions over order_returns, order_items and
 *                      orders, without a leading AND
 * @param int    $to    goods received up to this moment, 0 without an end
 * @return array pg_return_goods_fold()
 */
function pg_return_goods_figures($from, $costs, $where = '', $to = 0)
{
    if (!pg_return_stock_ready()) {
        return pg_return_goods_fold(array(), array(), array());
    }

    $sets = pg_bundles_ready();
    $rows = pg_return_stock_parts_ready();
    $came = "FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.order_id
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_items ON order_items.id = order_return_items.order_item_id";
    $open = "WHERE (order_returns.status IN ('received', 'refunded', 'closed')) AND (order_returns.received_at > " . max(0, (int) $from - 1) . ")"
        . (((int) $to > 0) ? ' AND (order_returns.received_at <= ' . (int) $to . ')' : '')
        . (($where !== '') ? ' AND (' . $where . ')' : '');
    $live = "(products.inventory = '1')" . pg_catalog_bin_live_sql('products') . ($sets ? " AND (products.bundle <> '1')" : '');
    if ($costs) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    $costs = $costs && erp_stock_ready();
    $cost = $costs ? 'COALESCE(' . pg_stock_cost_sql('avg_cost', 'erp_product_costs') . ', 0)' : '0';
    $cost_join = $costs ? " LEFT JOIN erp_product_costs ON erp_product_costs.product_id = products.id" : '';

    // What is asked: never a product whose stock is not tracked, one that is
    // gone, a line whose cancel put its goods back, or one whose goods never
    // left the shop.
    $here = pg_schema_has('order_return_items', 'unsent_quantity') ? "((order_return_items.fit_quantity IS NULL) AND (COALESCE(order_return_items.unsent_quantity, 0) >= order_return_items.quantity))" : '';
    $asked = "(" . $live . (($here !== '') ? " AND NOT " . $here : '') . (pg_stock_returned_ready('order_items') ? " AND NOT " . pg_return_stock_cancelled_sql('order_items', 'order_return_items.quantity', pg_return_stock_settled_sql('order_items.id', 'order_returns.id')) : '') . ")";
    $unfit = "(order_return_items.quantity - LEAST(order_return_items.quantity, order_return_items.fit_quantity))";
    $no_rows = "NOT EXISTS (SELECT 1 FROM order_return_item_parts WHERE order_return_item_parts.return_item_id = order_return_items.id)";
    $plain = $came . "
        LEFT JOIN products ON products.id = order_items.product_id" . $cost_join . ($sets ? "
        LEFT JOIN order_item_components ON order_item_components.order_item_id = order_items.id" : '') . "
        " . $open . ($sets ? " AND (order_item_components.id IS NULL)" : '') . ($rows ? " AND " . $no_rows : '');

    $sums = db_item("SELECT SUM(order_return_items.quantity) AS came,
            SUM(IF(order_return_items.fit_quantity IS NULL, order_return_items.quantity, 0)) AS unsaid
        " . $plain . " AND ((order_return_items.fit_quantity IS NOT NULL) OR " . $asked . ")");
    $lines = (array) db_items("SELECT order_returns.id AS return_id, order_returns.order_id, order_returns.received_at, order_items.id AS item_id, order_items.product_id,
            " . $unfit . " AS units, " . $cost . " AS cost
        " . $plain . " AND (order_return_items.fit_quantity < order_return_items.quantity)
        ORDER BY order_returns.received_at, order_return_items.id");

    $head = "SELECT order_returns.id AS return_id, order_returns.order_id, order_returns.received_at, order_items.id AS item_id, ";
    $parts = !$sets ? array() : (array) db_items($head . "order_item_components.product_id,
            order_return_items.quantity, order_return_items.fit_quantity, SUM(GREATEST(1, order_item_components.quantity)) AS each_set, MAX(" . $cost . ") AS cost
        " . $came . "
        INNER JOIN order_item_components ON order_item_components.order_item_id = order_items.id
        INNER JOIN products ON products.id = order_item_components.product_id" . $cost_join . "
        " . $open . " AND " . $live . (($here !== '') ? " AND NOT " . $here : '') . ($rows ? " AND " . $no_rows : '') . (pg_stock_returned_ready('order_item_components')
            ? " AND ((order_return_items.fit_quantity IS NOT NULL) OR NOT " . pg_return_stock_cancelled_sql('order_item_components', 'order_return_items.quantity * GREATEST(1, order_item_components.quantity)', pg_return_stock_settled_sql('order_items.id', 'order_returns.id') . ' * GREATEST(1, order_item_components.quantity)') . ")" : '') . "
        GROUP BY order_returns.id, order_returns.order_id, order_returns.received_at, order_items.id, order_item_components.product_id, order_return_items.quantity, order_return_items.fit_quantity");

    // A set with rows says it itself, also once its line lost its contents.
    if ($rows) {
        $parts = array_merge($parts, (array) db_items($head . "order_return_item_parts.product_id,
                order_return_item_parts.quantity, order_return_item_parts.kept_quantity, order_return_item_parts.fit_quantity AS row_fit, " . $cost . " AS cost
            " . $came . "
            INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
            INNER JOIN products ON products.id = order_return_item_parts.product_id" . $cost_join . "
            " . $open . " AND (order_return_item_parts.fit_quantity IS NOT NULL) AND " . $live));
    }

    // Where the unfit ones are, and which parts of a set were fit, stands in
    // the stock moves alone. Their reference has no index, so the products
    // that need it are named first.
    $moves = array();

    if (pg_stock_has_locations() && ($lines || $parts)) {
        $ids = array_unique(array_map('intval', array_merge(array_column($lines, 'product_id'), array_column($parts, 'product_id'))));
        $said = array();

        foreach ((array) db_items("SELECT order_returns.id, order_return_items.order_item_id " . $came . " " . $open . " AND (order_return_items.fit_quantity IS NOT NULL)") as $row) {
            $said[(int) $row['id'] . ':' . (int) $row['order_item_id']] = true;
        }

        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ((array) db_items("SELECT product_id, ref, SUM(delta) AS units FROM stock_moves
                WHERE (product_id IN (" . implode(',', $chunk) . ")) AND (created_at >= " . max(0, (int) $from) . ") AND (reason = 'return')
                GROUP BY product_id, ref") as $row) {
                $ref = pg_return_stock_ref_read($row['ref']);

                if (($ref !== null) && isset($said[$ref['return_id'] . ':' . $ref['item_id']])) {
                    $moves[] = $ref + array('product_id' => (int) $row['product_id'], 'units' => (int) $row['units']);
                }
            }
        }
    }

    return pg_return_goods_fold((array) $sums, $parts, $moves, $lines, pg_currency_minor_step(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));
}

/**
 * The units refunded without the goods (pg_return_without_goods()): the shop
 * sold them and did not want them back, so each one is lost, but for those that
 * had never left it. The products a return's screen would ask about, a set by
 * its parts.
 *
 * @param int    $from  refunded from this moment on, 0 for all
 * @param bool   $costs read what the units cost
 * @param string $where as pg_return_goods_figures() takes it
 * @param int    $to    refunded up to this moment, 0 without an end
 * @return array units, lost (minor units, at the average cost), uncosted
 *               (units without a cost), lines (as pg_return_goods_fold() gives
 *               them, received_at being the day of the refund, and
 *               without_goods true)
 */
function pg_return_goods_not_back($from, $costs, $where = '', $to = 0)
{
    if (!pg_return_stock_ready()) {
        return array('units' => 0, 'lost' => 0, 'uncosted' => 0, 'lines' => array());
    }

    $sets = pg_bundles_ready();
    if ($costs) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    $cost = ($costs && erp_stock_ready()) ? 'COALESCE(' . pg_stock_cost_sql('avg_cost', 'erp_product_costs') . ', 0)' : '0';
    $join = ($cost !== '0') ? " LEFT JOIN erp_product_costs ON erp_product_costs.product_id = products.id" : '';
    $units = pg_schema_has('order_return_items', 'unsent_quantity') ? "(order_return_items.quantity - COALESCE(order_return_items.unsent_quantity, 0))" : "order_return_items.quantity";
    $head = "SELECT order_returns.id AS return_id, order_returns.order_id, order_returns.refunded_at AS received_at, products.id AS product_id, ";
    $came = "
        FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.order_id
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_items ON order_items.id = order_return_items.order_item_id";
    $open = "
        WHERE (order_returns.received_at = 0) AND (order_returns.refunded_at > " . max(0, (int) $from - 1) . ")"
        . (((int) $to > 0) ? ' AND (order_returns.refunded_at <= ' . (int) $to . ')' : '')
        . (($where !== '') ? ' AND (' . $where . ')' : '')
        . " AND (" . $units . " > 0) AND (products.inventory = '1')" . pg_catalog_bin_live_sql('products') . ($sets ? " AND (products.bundle <> '1')" : '');

    $rows = (array) db_items($head . $units . " AS units, " . $cost . " AS cost" . $came . "
        INNER JOIN products ON products.id = order_items.product_id" . $join . ($sets ? "
        LEFT JOIN order_item_components ON order_item_components.order_item_id = order_items.id" : '') . $open . ($sets ? " AND (order_item_components.id IS NULL)" : ''));

    if ($sets) {
        $rows = array_merge($rows, (array) db_items($head . $units . " * GREATEST(1, order_item_components.quantity) AS units, 1 AS part, " . $cost . " AS cost" . $came . "
        INNER JOIN order_item_components ON order_item_components.order_item_id = order_items.id
        INNER JOIN products ON products.id = order_item_components.product_id" . $join . $open));
    }

    // Kept parts of a set returned later stand on a line of no units.
    if (pg_return_stock_parts_ready()) {
        $rows = array_merge($rows, (array) db_items($head . "(order_return_item_parts.quantity - order_return_item_parts.kept_quantity) AS units, 1 AS part, " . $cost . " AS cost" . $came . "
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        INNER JOIN products ON products.id = order_return_item_parts.product_id" . $join
            . str_replace("(" . $units . " > 0)", "(order_return_items.quantity = 0) AND (order_return_item_parts.quantity > order_return_item_parts.kept_quantity)", $open)));
    }

    $goods = pg_return_goods_fold(array(), array(), array(), $rows, pg_currency_minor_step(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));

    return array(
        'units' => $goods['unfit'],
        'lost' => $goods['lost'],
        'uncosted' => $goods['uncosted'],
        'lines' => array_map(function ($line) {
            return $line + array('without_goods' => true);
        }, $goods['lines']),
    );
}

/**
 * The figures out of what pg_return_goods_figures() read. Pure.
 *
 * @param array $sums  the lines that are no set, summed: came, unsaid
 * @param array $parts the parts of the sets: return_id, order_id,
 *                     received_at, item_id, product_id, quantity and
 *                     fit_quantity (sets), each_set, cost; one with a row
 *                     of its own: quantity, kept_quantity and row_fit
 *                     (units) in place of the sets
 * @param array $moves return_id, item_id, fit, product_id, units
 * @param array $plain the lines that are no set and have unfit units:
 *                     return_id, order_id, received_at, product_id, units, cost,
 *                     part (it is a set's part)
 * @param int   $step  the smallest amount of the base currency in minor units
 * @return array came, fit, unfit, kept (the unfit ones that went to a
 *               location closed to sale), unsaid, lost (minor units, at the
 *               average cost), uncosted (unfit units without a cost), sets (some of
 *               it came back in sets, counted by their parts), lines (what
 *               unfit, lost and uncosted add up, one entry a product of a
 *               return's line: return_id, order_id, received_at, product_id,
 *               units, cost of a unit (pg_stock_cost_number()), lost, part
 *               (true, of a set's part alone))
 */
function pg_return_goods_fold(array $sums, array $parts, array $moves, array $plain = array(), $step = 1)
{
    $figures = array('came' => 0, 'fit' => 0, 'unfit' => 0, 'kept' => 0, 'unsaid' => 0, 'lost' => 0, 'uncosted' => 0, 'sets' => ($parts !== array()), 'lines' => array());

    foreach (array('came', 'unsaid') as $key) {
        $figures[$key] = (int) round((float) ($sums[$key] ?? 0));
    }

    $lose = function (array $row, $units) use (&$figures, $step) {
        $cost = pg_stock_cost_number($row['cost']);
        $lost = (int) pg_round_to_step(pg_stock_cost_total($cost, $units), $step);
        $figures['unfit'] += (int) $units;
        $figures['lost'] += $lost;
        $figures['uncosted'] += ($cost > 0) ? 0 : (int) $units;
        $figures['lines'][] = array(
            'return_id' => (int) $row['return_id'],
            'order_id' => (int) ($row['order_id'] ?? 0),
            'received_at' => (int) ($row['received_at'] ?? 0),
            'product_id' => (int) $row['product_id'],
            'units' => (int) $units,
            'cost' => $cost,
            'lost' => $lost,
        ) + (empty($row['part']) ? array() : array('part' => true));
    };

    foreach ($plain as $row) {
        $lose($row, (int) $row['units']);
    }

    $fit = array();
    $moved = array();

    foreach ($moves as $move) {
        $line = $move['return_id'] . ':' . $move['item_id'];
        $moved[$line] = true;

        if ($move['fit']) {
            $fit[$line][$move['product_id']] = ($fit[$line][$move['product_id']] ?? 0) + (int) $move['units'];
        } else {
            $figures['kept'] += (int) $move['units'];
        }
    }

    foreach ($parts as $part) {
        $line = (int) $part['return_id'] . ':' . (int) $part['item_id'];
        $row = isset($part['row_fit']);
        $units = $row ? max(0, (int) $part['quantity'] - (int) $part['kept_quantity']) : (int) $part['quantity'] * (int) $part['each_set'];
        $figures['came'] += $units;

        if (!$row && ($part['fit_quantity'] === null)) {
            $figures['unsaid'] += $units;
            continue;
        }

        // A set that went into a stock without locations left no moves: its
        // complete sets are all that is known.
        $good = $row ? (int) $part['row_fit'] : (isset($moved[$line]) ? ($fit[$line][(int) $part['product_id']] ?? 0) : (int) $part['fit_quantity'] * (int) $part['each_set']);
        $bad = $units - max(0, min($units, $good));

        if ($bad > 0) {
            $lose($part + array('part' => true), $bad);
        }
    }

    $figures['kept'] = max(0, min($figures['unfit'], $figures['kept']));
    $figures['fit'] = $figures['came'] - $figures['unfit'] - $figures['unsaid'];

    return $figures;
}

/**
 * A lost line of a product without an average cost, at the buy price a supplier
 * feed gives today, as its sale is costed. A set's part stays without one: so
 * does the sale of its set. Pure.
 *
 * @param array $line      one of pg_return_goods_fold()'s lines
 * @param array $suppliers erp_profit_supplier_units()
 * @param int   $step      the smallest amount of the base currency in minor units
 * @return array the line, supplier (true) on it when it took the price
 */
function pg_return_goods_line_fed(array $line, array $suppliers, $step)
{
    if (($line['cost'] > 0) || !empty($line['part']) || !isset($suppliers[$line['product_id'] ?? 0])) {
        return $line;
    }

    $cost = pg_stock_cost_number($suppliers[$line['product_id']] / 10000);

    return array('cost' => $cost, 'lost' => (int) pg_round_to_step(pg_stock_cost_total($cost, $line['units']), $step), 'supplier' => true) + $line;
}

/**
 * The goods that came back with the lost ones priced as Profit and loss does,
 * for the screens that show them: the feeds are read once for both groups.
 *
 * @param array $goods pg_return_goods_figures() read with costs, not_back
 *                     (pg_return_goods_not_back()) in it
 * @return array $goods, lost and uncosted corrected, supplier (units at a
 *               supplier's price) on each group that has some
 */
function pg_return_goods_fed(array $goods)
{
    if (($goods['uncosted'] + $goods['not_back']['uncosted'] === 0) || !function_exists('erp_stock_ready') || !erp_stock_ready()) {
        return $goods;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

    $suppliers = erp_profit_supplier_units(erp_profit_goods_without_cost(array_merge($goods['lines'], $goods['not_back']['lines']), array()));
    $step = pg_currency_minor_step(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    $price = function ($group) use ($suppliers, $step) {
        foreach ($group['lines'] as $key => $line) {
            $line = pg_return_goods_line_fed($line, $suppliers, $step);

            if (!empty($line['supplier'])) {
                $group['lines'][$key] = $line;
                $group['lost'] += $line['lost'];
                $group['uncosted'] -= $line['units'];
                $group['supplier'] = ($group['supplier'] ?? 0) + $line['units'];
            }
        }

        return $group;
    };

    return array('not_back' => $price($goods['not_back'])) + $price($goods);
}

/**
 * The money given back in the returns whose goods were received from a
 * moment on, or that were refunded without them since, in the base currency.
 *
 * @param int $from
 * @return int minor units
 */
function pg_return_goods_refunded($from)
{
    return !pg_schema_has('order_returns', 'refund_amount') ? 0 : (int) round((float) db_value("SELECT SUM(" . pg_order_base_sql('order_returns.refund_amount') . ")
        FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.order_id
        WHERE (order_returns.status IN ('received', 'refunded', 'closed')) AND ((order_returns.received_at >= " . max(1, (int) $from) . ")
            OR ((order_returns.received_at = 0) AND (order_returns.refunded_at >= " . max(1, (int) $from) . ")))"));
}

/**
 * Whether this person sees what goods cost: the right to the ERP, which
 * keeps the costs.
 *
 * @param array $user
 * @return bool
 */
function pg_return_goods_costs_shown($user)
{
    if (!(defined('ERP_ENABLED') && ERP_ENABLED) || !(((int) $user['role'] < 3) || !empty($user['manage_erp']))) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return erp_stock_ready();
}

/**
 * The cells of the figure grid: fit, not fit, not said and, for who sees
 * costs, what the unfit units cost; then the units refunded without coming
 * back, when there are any. Pure but for the texts.
 *
 * @param array  $goods  pg_return_goods_fold(), not_back
 *                       (pg_return_goods_not_back()) beside it where it was read
 * @param bool   $costs
 * @param string $symbol the store's currency symbol as stored (HTML)
 * @return string
 */
function pg_return_goods_cells(array $goods, $costs, $symbol)
{
    $number = function ($units) {
        return pg_format_number((int) $units, 0);
    };
    $gone = $goods['unfit'] - $goods['kept'];
    $where = array();

    if ($goods['kept'] > 0) {
        $where[] = lang(array('string' => '{var:1} at a location closed to sale', 'vars' => array($number($goods['kept']))));
    }

    if ($gone > 0) {
        $where[] = lang(array('string' => '{var:1} not put into stock', 'vars' => array($number($gone))));
    }

    return pg_figure_grid_cell(lang('Came back fit for sale'), h($number($goods['fit'])), lang(array('string' => 'of {var:1} units received', 'vars' => array($number($goods['came']))))
            . ($goods['sets'] ? ', ' . lang('sets counted by their parts') : ''))
        . pg_figure_grid_cell(lang('Came back not fit'), h($number($goods['unfit'])), implode(', ', $where))
        . (($goods['unsaid'] > 0) ? pg_figure_grid_cell(lang('Not said yet'), h($number($goods['unsaid'])), lang('Fit or not is said on the return')) : '')
        . ($costs ? pg_figure_grid_cell(lang('Lost on unfit goods'), pg_format_money($goods['lost'] / 100, $symbol), !empty($goods['supplier'])
            ? lang('At average cost or a supplier\'s list price') . (($goods['uncosted'] > 0) ? '; ' . lang(array('string' => '{var:1} without a cost', 'vars' => array($number($goods['uncosted'])))) : '')
            : (($goods['uncosted'] > 0) ? lang(array('string' => 'At average cost; {var:1} without a cost', 'vars' => array($number($goods['uncosted'])))) : lang('At average cost'))) : '')
        . pg_return_goods_not_back_cell($goods['not_back'] ?? array(), $costs, $symbol);
}

/**
 * The cell of the units refunded without the goods. '' without any.
 *
 * @param array  $not_back pg_return_goods_not_back()
 * @param bool   $costs
 * @param string $symbol
 * @return string
 */
function pg_return_goods_not_back_cell(array $not_back, $costs, $symbol)
{
    if (empty($not_back['units'])) {
        return '';
    }

    return pg_figure_grid_cell(lang('Refunded without the goods'), h(pg_format_number((int) $not_back['units'], 0)), !$costs ? lang('Never sent back')
        : lang(array('string' => 'Cost {var:1}', 'vars' => array(pg_format_money($not_back['lost'] / 100, $symbol))))
            . (($not_back['uncosted'] > 0) ? '; ' . lang(array('string' => '{var:1} without a cost', 'vars' => array(pg_format_number((int) $not_back['uncosted'], 0)))) : ''));
}

/**
 * The card above the list of returns: what came back in the last twelve
 * months. '' while nothing did.
 *
 * @param array $user
 * @param int   $now
 * @return string HTML
 */
function pg_return_goods_card($user, $now)
{
    $from = (int) strtotime('-12 months', (int) $now);
    $costs = pg_return_goods_costs_shown($user);
    $goods = pg_return_goods_figures($from, $costs) + array('not_back' => pg_return_goods_not_back($from, $costs));
    $goods = $costs ? pg_return_goods_fed($goods) : $goods;

    if (($goods['came'] <= 0) && ($goods['not_back']['units'] <= 0)) {
        return '';
    }

    return '
            <section class="card my-7" aria-labelledby="pg_return_goods_title">
                <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-baseline gap-3">
                    <h2 class="pg-title-section mb-0" id="pg_return_goods_title">' . h(lang('Goods that came back')) . '</h2>
                    <span class="pg-text-meta">' . h(lang('Received in the last 12 months')) . '</span>
                </div>
                <div class="pg-figure-grid">' . pg_return_goods_cells($goods, $costs, BASE_CURRENCY_SYMBOL)
                    . pg_figure_grid_cell(lang('Money given back'), pg_format_money(pg_return_goods_refunded($from) / 100, BASE_CURRENCY_SYMBOL), lang('To the customers, in the same returns')) . '</div>
            </section>';
}
