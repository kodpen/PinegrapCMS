<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The lines an exchange took back, for the figures by product. The exchange
 * order names its new goods at their full price; the goods given back for
 * them come off here, on the exchange order's day, by the return's own rows.
 * With pg_order_revenue() taking orders.return_paid off the order's total,
 * a figure by product and a figure by order say the same.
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

/**
 * The amounts of one line given back: as the figures by product count a line
 * (price times quantity without the tax inside it, before the discount), and
 * after its share of the order's discount, a share of the same amount: under
 * prices with tax the discount holds tax too. What a buyer paid for the parts
 * of a set they kept stays sold, in proportion. Pure.
 *
 * @param array $row price, sold, tax_total, units, subtotal, discount,
 *                   prices_include_tax, kept_amount (minor units, tax included),
 *                   later (what kept parts that came back later gave back, as
 *                   kept_amount; the line then has no units)
 * @return int[] line, net: minor units of the order's currency
 */
function pg_order_exchange_line_amounts(array $row)
{
    $later = (int) ($row['later'] ?? 0);
    $units = ($later > 0) ? (int) $row['sold'] : (int) $row['units'];
    $goods = (int) $row['price'] * $units;
    $tax = (int) $row['tax_total'] * $units / max(1, (int) $row['sold']);
    $inside = !empty($row['prices_include_tax']);
    $share = ((int) $row['subtotal'] > 0) ? min(1, max(0, (int) $row['discount']) / (int) $row['subtotal']) : 0;
    $worth = ($goods + ($inside ? 0 : $tax)) * (1 - $share);
    $back = ($worth > 0) ? 1 - min(1, max(0, (int) $row['kept_amount']) / $worth) : 1;

    if ($later > 0) {
        $back = ($worth > 0) ? min(1, $later / $worth) : 0;
    }

    $line = $goods - ($inside ? $tax : 0);

    return array('line' => (int) round($line * $back), 'net' => (int) round($line * (1 - $share) * $back));
}

/**
 * The lines given back for the exchange orders a condition picks. A set of
 * which every part was kept did not come back and is left out.
 *
 * @param string $where SQL over orders (the exchange order) and order_items
 *                      (the first order's line that came back)
 * @return array[] order_id, order_date, order_item_id, product_id, units,
 *                 line and net (pg_order_exchange_line_amounts(), base minor
 *                 units; 0 for a line its order took no money for), and
 *                 net_charged in the exchange order's currency
 */
function pg_order_exchange_lines($where)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (!pg_order_return_paid_ready() || !pg_schema_has('order_returns', 'exchange_order_id')) {
        return array();
    }

    $kept = pg_schema_has('order_return_item_parts', 'kept_amount');
    $parts = "FROM order_return_item_parts AS parts WHERE parts.return_item_id = back.id";
    $rows = (array) db_items(
        "SELECT orders.id AS order_id, orders.order_date, back.return_id, order_items.id AS order_item_id, order_items.product_id,
            back.quantity AS units, order_items.quantity AS sold, order_items.price, order_items.tax_total,
            sold_order.subtotal, sold_order.discount,
            " . (pg_schema_has('orders', 'prices_include_tax') ? 'sold_order.prices_include_tax' : '0') . " AS prices_include_tax,
            " . (pg_order_charged_ready() ? 'orders.charged_currency, orders.charged_rate,' : '') . "
            " . pg_order_line_charged_sql('1', 0, 'order_items', 'sold_order') . " AS charged,
            " . ($kept ? "(SELECT COALESCE(SUM(parts.kept_amount), 0) " . $parts . ")" : '0') . " AS kept_amount
        FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.exchange_order_id
        INNER JOIN order_return_items AS back ON back.return_id = order_returns.id
        INNER JOIN order_items ON order_items.id = back.order_item_id
        INNER JOIN orders AS sold_order ON sold_order.id = order_items.order_id
        WHERE (order_returns.exchange_order_id > 0) AND (orders.follows_kind = 'exchange')
            AND (orders.status IN ('complete', 'exported')) AND (" . $where . ")"
            . ($kept ? "
            AND NOT ((SELECT COALESCE(SUM(parts.quantity), 0) " . $parts . ") > 0
                AND NOT EXISTS (SELECT 1 " . $parts . " AND parts.kept_quantity < parts.quantity))" : ''));
    $lines = array();
    $later = array();

    // Kept parts that came back later stand on a line of no units.
    if ($kept && in_array(0, array_map('intval', array_column($rows, 'units')), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
        $later = pg_return_later_amounts(array_column($rows, 'return_id'));
    }

    foreach ($rows as $row) {
        $row['later'] = $later[(int) $row['return_id']][(int) $row['order_item_id']] ?? 0;
        $amounts = ((int) $row['charged'] === 1) ? pg_order_exchange_line_amounts($row) : array('line' => 0, 'net' => 0);
        $lines[] = array(
            'order_id'      => (int) $row['order_id'],
            'order_date'    => (int) $row['order_date'],
            'order_item_id' => (int) $row['order_item_id'],
            'product_id'    => (int) $row['product_id'],
            'units'         => (int) $row['units'],
            'line'          => pg_order_base_amount($amounts['line'], $row),
            'net'           => pg_order_base_amount($amounts['net'], $row),
            'net_charged'   => $amounts['net'],
        );
    }

    return $lines;
}

/**
 * How many pieces of a product came back for exchange orders inside sets:
 * what each set held of it (order_item_components) less the pieces kept, and
 * those of them that came back later.
 *
 * @param int    $product_id
 * @param string $where      SQL over orders, the exchange order
 * @return int
 */
function pg_order_exchange_pieces($product_id, $where)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if (!pg_order_return_paid_ready() || !pg_schema_has('order_returns', 'exchange_order_id')) {
        return 0;
    }

    return (int) db_value(
        "SELECT COALESCE(SUM(CAST(held.quantity * back.quantity AS SIGNED)" . (pg_schema_has('order_return_item_parts', 'kept_quantity')
            ? " + COALESCE((SELECT SUM(CASE WHEN back.quantity = 0 THEN CAST(parts.quantity AS SIGNED) ELSE 0 END - CAST(parts.kept_quantity AS SIGNED)) FROM order_return_item_parts AS parts WHERE parts.return_item_id = back.id AND parts.product_id = held.product_id), 0)" : '') . "), 0)
        FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.exchange_order_id
        INNER JOIN order_return_items AS back ON back.return_id = order_returns.id
        INNER JOIN order_item_components AS held ON held.order_item_id = back.order_item_id
        WHERE (order_returns.exchange_order_id > 0) AND (held.product_id = '" . (int) $product_id . "')
            AND (orders.follows_kind = 'exchange') AND (orders.status IN ('complete', 'exported')) AND (" . $where . ")");
}

/**
 * A figure of the lines given back, summed by order or by product. Pure.
 *
 * @param array[] $lines  pg_order_exchange_lines()
 * @param string  $by     order_id or product_id
 * @param string  $figure units, line or net
 * @return int[] id => sum
 */
function pg_order_exchange_lines_sum(array $lines, $by, $figure)
{
    $sums = array();

    foreach ($lines as $line) {
        $sums[$line[$by]] = ($sums[$line[$by]] ?? 0) + $line[$figure];
    }

    return $sums;
}

/**
 * A ranking of products by units with the lines given back taken off. The
 * rows are read with as many places more as products came back, so the ones
 * that move up are among them; a product all of whose units came back is no
 * seller. Pure.
 *
 * @param array[] $rows   product rows, the most units first
 * @param array[] $lines  pg_order_exchange_lines()
 * @param int     $limit
 * @param string  $id     the product id's key in a row
 * @param string  $units  the units' key
 * @param string  $amount the amount's key, '' for a ranking without one
 * @return array[]
 */
function pg_order_exchange_lines_rank(array $rows, array $lines, $limit, $id, $units, $amount = '')
{
    if ($lines) {
        $back = pg_order_exchange_lines_sum($lines, 'product_id', 'units');
        $money = pg_order_exchange_lines_sum($lines, 'product_id', 'line');

        foreach ($rows as $key => $row) {
            $product_id = (int) $row[$id];

            if (!isset($back[$product_id])) {
                continue;
            }

            $rows[$key][$units] = $row[$units] - $back[$product_id];

            if ($amount !== '') {
                $rows[$key][$amount] = $row[$amount] - $money[$product_id];
            }

            if ($rows[$key][$units] <= 0) {
                unset($rows[$key]);
            }
        }

        usort($rows, function ($a, $b) use ($id, $units) {
            return ($b[$units] <=> $a[$units]) ?: ((int) $a[$id] - (int) $b[$id]);
        });
    }

    return array_slice($rows, 0, max(0, (int) $limit));
}
