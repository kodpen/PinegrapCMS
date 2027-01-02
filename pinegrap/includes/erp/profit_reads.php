<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what Profit and loss (profit.php) reads beside its documents: their
 * lines, the stock moves and bundle contents of the lines, the products, and
 * the costs an estimate needs. Every read takes a list of ids, ERP_PROFIT_READ_IDS
 * at a time, so a year of many documents asks few queries.
 *
 * A list is used and not a join to the documents of the period: no index
 * leads with the date alone, so the database cannot tell a day from a year
 * and goes through every stock move of the shop for either.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * How many ids one query names. Longer lists save little time and would pass
 * the memory MySQL gives to such a list (range_optimizer_max_mem_size).
 */
const ERP_PROFIT_READ_IDS = 5000;

/**
 * The ids a query can name: whole numbers above zero, each once, in lists of
 * ERP_PROFIT_READ_IDS. Pure.
 *
 * @param array $ids
 * @return array  comma separated lists
 */
function erp_profit_id_lists($ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $ids), function ($id) {
        return $id > 0;
    }));

    return array_map(function ($chunk) {
        return implode(',', $chunk);
    }, array_chunk($ids, ERP_PROFIT_READ_IDS));
}

/**
 * The ids of the documents in the order the report goes through them: by day,
 * 500 at a time, and by id within those. What rounding an estimated cost
 * leaves open is carried to the product's next line, so another order would
 * move a month's cost by a minor unit. Pure.
 *
 * @param int[] $ids  by day, then id
 * @return int[]
 */
function erp_profit_document_order($ids)
{
    $ordered = array();

    foreach (array_chunk(array_values($ids), 500) as $chunk) {
        sort($chunk);
        $ordered[] = $chunk;
    }

    return $ordered ? array_merge(...$ordered) : array();
}

/**
 * The lines of documents, by document.
 *
 * @param int[] $document_ids
 * @return array  document id => its lines, in their order
 */
function erp_profit_document_lines($document_ids)
{
    $lines = array();

    foreach (erp_profit_id_lists($document_ids) as $list) {
        foreach ((array) db_items("SELECT id, invoice_id, product_id, quantity, line_total, discount_amount, parent_line_id" . erp_home_tax_columns() . erp_profit_on_behalf_column() . "
            FROM erp_invoice_items WHERE invoice_id IN (" . $list . ")
            ORDER BY invoice_id ASC, line_no ASC, id ASC") as $line) {
            $lines[(int) $line['invoice_id']][] = $line;
        }
    }

    return $lines;
}

/**
 * The stock moves of one kind of some lines. The kind is one value and not a
 * list: with two lists in the query MariaDB leaves the index of the lines.
 *
 * @param string $kind      sale | sales_return
 * @param int[]  $line_ids
 * @return array  erp_stock_moves rows
 */
function erp_profit_line_moves($kind, $line_ids)
{
    $moves = array();

    foreach (erp_profit_id_lists($line_ids) as $list) {
        $moves[] = (array) db_items("SELECT line_id, product_id, kind, cost_total, " . pg_stock_cost_columns('unit_cost') . " FROM erp_stock_moves
            WHERE kind = '" . escape($kind) . "' AND line_id IN (" . $list . ")");
    }

    return $moves ? array_merge(...$moves) : array();
}

/**
 * What each bundle line was sold with.
 *
 * @param int[] $line_ids
 * @return array  line id => component rows: line_id, product_id, quantity
 */
function erp_profit_line_contents($line_ids)
{
    $contents = array();

    foreach (erp_profit_id_lists($line_ids) as $list) {
        foreach ((array) db_items("SELECT line_id, product_id, quantity FROM erp_invoice_item_components
            WHERE line_id IN (" . $list . ")") as $part) {
            $contents[(int) $part['line_id']][] = $part;
        }
    }

    return $contents;
}

/**
 * The products as they are now: their names, and whether each is a gift card.
 *
 * @param int[] $product_ids
 * @return array  product id => id, name, short_description, gift_card
 */
function erp_profit_products($product_ids)
{
    $products = array();

    foreach (erp_profit_id_lists($product_ids) as $list) {
        foreach ((array) db_items("SELECT id, name, short_description, gift_card FROM products WHERE id IN (" . $list . ")") as $product) {
            $products[(int) $product['id']] = $product;
        }
    }

    return $products;
}

/**
 * The products of the completed orders the report counts without an invoice
 * (erp_profit_orders_where()).
 *
 * @param string $from
 * @param string $to
 * @return int[]  product ids
 */
function erp_profit_order_products($from, $to)
{
    return array_map('intval', (array) db_values("SELECT DISTINCT order_items.product_id FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        WHERE " . erp_profit_orders_where($from, $to) . " AND order_items.saved_for_later = 0 AND order_items.product_id > 0"));
}

/**
 * What a unit of each of these products costs at the buy price of a supplier
 * feed today, in millionths. The order's Profit card picks the item and turns
 * its currency (erp_order_profit_supplier_costs()), so the two reports cannot
 * disagree. A product whose cost is its contents' has none.
 *
 * @param int[] $product_ids  products without an average cost
 * @return array  product id => millionths, only for those with a price
 */
function erp_profit_supplier_units($product_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

    $units = array();

    foreach (array_chunk(array_values((array) $product_ids), ERP_PROFIT_READ_IDS) as $chunk) {
        foreach (erp_order_profit_supplier_costs($chunk) as $product_id => $buy) {
            $units[(int) $product_id] = (int) $buy * 10000;
        }
    }

    if ($units && function_exists('pg_bundle_items_of')) {
        $units = array_diff_key($units, array_filter(pg_bundle_items_of(array_keys($units))));
    }

    return $units;
}

/**
 * The products of the goods lost and sent again that have no average cost and
 * may take a supplier feed's price: a set's part has none. Pure.
 *
 * @param array $lost  lines of erp_profit_goods_lost_read()
 * @param array $taken taken of erp_profit_goods_sent_again_read()
 * @return int[]  product ids
 */
function erp_profit_goods_without_cost(array $lost, array $taken)
{
    $ids = array();

    foreach ($lost as $line) {
        if (($line['cost'] <= 0) && empty($line['part'])) {
            $ids[(int) $line['product_id']] = true;
        }
    }

    foreach ($taken as $products) {
        foreach ($products as $product_id => $product) {
            if (($product['cost'] <= 0) && empty($product['part'])) {
                $ids[(int) $product_id] = true;
            }
        }
    }

    return array_keys($ids);
}

/**
 * Whether a return line is a kept part of its sold line's set, which came
 * back later (erp_return_part_sql()). Pure.
 *
 * @param array $line   product_id of the return's line
 * @param array $parent product_id of the line it was sold on
 * @return bool
 */
function erp_profit_line_is_part($line, $parent)
{
    return ((int) $line['product_id'] > 0) && ((int) ($parent['product_id'] ?? 0) > 0) && ((int) $line['product_id'] !== (int) $parent['product_id']);
}

/**
 * The products whose cost of today the report may ask for: those of a move
 * without a cost, and those of a sales line no costed move stands for - its
 * components when it kept them. One too many costs nothing. Pure.
 *
 * @param array $lines     sales lines: id, product_id, parent_line_id
 * @param array $parents   line id => the invoice line a return points at
 * @param array $moves     erp_stock_moves rows
 * @param array $contents  erp_profit_line_contents()
 * @return int[]  product ids
 */
function erp_profit_products_to_cost($lines, $parents, $moves, $contents)
{
    $costed = array();
    $ids = array();

    foreach ($moves as $move) {
        if (pg_stock_move_costed($move)) {
            $costed[(int) $move['line_id']] = ($costed[(int) $move['line_id']] ?? true);
        } else {
            $costed[(int) $move['line_id']] = false;
            $ids[(int) $move['product_id']] = true;
        }
    }

    foreach ($lines as $line) {
        $parent_id = (int) $line['parent_line_id'];

        $part = erp_profit_line_is_part($line, $parents[$parent_id] ?? array());

        if (!empty($costed[(int) $line['id']]) || (!$part && !empty($costed[$parent_id]))) {
            continue;
        }

        $ids[(int) $line['product_id'] ?: (int) ($parents[$parent_id]['product_id'] ?? 0)] = true;

        foreach ($contents[(int) $line['id']] ?? ($part ? array() : ($contents[$parent_id] ?? array())) as $held) {
            $ids[(int) $held['product_id']] = true;
        }
    }

    unset($ids[0]);

    return array_keys($ids);
}

/**
 * What the average cost of these products is worked out from, read together:
 * their costs, the contents of those without one that are bundles, with the
 * costs of these, and what is known of the products without one: which cost
 * nothing, and the buy price a supplier feed gives.
 *
 * @param int[] $product_ids
 * @return array  costs => product id => cost row or null, bundles => product id =>
 *                pg_bundle_items() rows, kinds => product id => erp_profit_costless_kind(),
 *                suppliers => erp_profit_supplier_units()
 */
function erp_profit_cost_sources($product_ids)
{
    $costs = array();
    $read = function ($ids) use (&$costs) {
        $costs += array_fill_keys($ids, null);

        foreach (erp_profit_id_lists($ids) as $list) {
            foreach ((array) db_items("SELECT product_id, " . pg_stock_cost_columns('avg_cost') . " FROM erp_product_costs WHERE product_id IN (" . $list . ")") as $row) {
                $costs[(int) $row['product_id']] = $row;
            }
        }
    };

    $read($product_ids);

    $bundles = array();

    if (function_exists('pg_bundle_items_of')) {
        foreach (array_chunk(array_keys($costs, null, true), ERP_PROFIT_READ_IDS) as $chunk) {
            $bundles += pg_bundle_items_of($chunk);
        }
    }

    $parts = array();

    foreach ($bundles as $items) {
        foreach ($items as $item) {
            $parts[(int) $item['product_id']] = true;
        }
    }

    $read(array_keys(array_diff_key($parts, $costs)));

    $open = array_keys(array_filter($costs, function ($row) {
        return !is_array($row) || (erp_price_millionths(erp_price_exact($row, 'avg_cost')) <= 0);
    }));

    return array(
        'costs' => $costs,
        'bundles' => $bundles,
        'kinds' => erp_profit_costless_products($open) + array_fill_keys($open, ''),
        'suppliers' => erp_profit_supplier_units($open),
    );
}
