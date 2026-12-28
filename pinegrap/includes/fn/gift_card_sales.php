<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What was sold in gift cards. A gift card's money counts when the card is
 * spent, so the reports show the sale of a card apart from the sale of goods:
 * the Order Report, the API's sales report, Profit and loss, the best sellers
 * and the goals narrowed to a product group all read it here.
 *
 * Which product is a gift card is told by erp_profit_gift_card_products()
 * alone, and what a line came to by erp_order_lines(), as Profit and loss
 * counts them. A shop that sells no gift card pays one read of the products.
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
 * The products whose order lines are gift cards, deleted ones included: the
 * products switched to gift card now, and those gone since that a card was
 * issued from. Read once a request.
 *
 * @return int[] product ids, in ascending order; empty when the shop sells none
 */
function pg_gift_card_sale_products()
{
    static $products = null;

    if ($products !== null) {
        return $products;
    }

    $ids = array_merge(
        (array) db_values("SELECT id FROM products WHERE gift_card = 1"),
        (array) db_values("SELECT DISTINCT order_items.product_id
            FROM gift_cards
            INNER JOIN order_items ON order_items.id = gift_cards.order_item_id
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE gift_cards.order_item_id > 0 AND order_items.product_id > 0 AND products.id IS NULL")
    );

    if (!$ids) {
        return $products = array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $products = array_map('intval', array_keys(erp_profit_gift_card_products($ids)));
    sort($products);

    return $products;
}

/**
 * The gift card part of one order, in minor units of the order's currency:
 * its card lines less their own share of the order's discount.
 *
 * The discount is shared over all the lines as the order's invoice shares it
 * (erp_order_lines()). Subtotal less discount less this is therefore what the
 * goods came to after their share, and no part of the discount is taken off
 * twice.
 *
 * @param array $order orders row
 * @param array $items the order's active lines, gift_card on each
 *                     (erp_profit_mark_gift_cards()), joined with the product
 *                     as erp_order_lines() reads them
 * @return int
 */
function pg_gift_card_order_sold($order, $items)
{
    // A placed order's subtotal holds the lines charged with it. A cart's
    // holds every active line.
    if (($order['status'] ?? '') !== 'incomplete') {
        $items = erp_order_charged_items($order, $items);
    }

    $cards = array_filter(array_column($items, 'gift_card', 'id'));

    if (!$cards) {
        return 0;
    }

    $sold = 0;

    foreach (erp_order_lines($order, $items)['lines'] as $line) {
        if (isset($cards[(int) ($line['order_item_id'] ?? 0)])) {
            $sold += (int) $line['line_total'] - (int) $line['discount_amount'];
        }
    }

    return $sold;
}

/**
 * What the picked orders sold in gift cards, order by order, in base minor
 * units at each order's own rate (pg_order_base_amount(), as the reports
 * read the subtotal; 0 where the rate is not known).
 *
 * @param string $orders_sql a SELECT of the picked orders' ids
 * @return array order id => array order_date (unix time), sold, and
 *               sold_charged, the same in minor units of the order's own
 *               currency; only the orders that hold a gift card line
 */
function pg_gift_card_sales($orders_sql)
{
    $products = pg_gift_card_sale_products();

    if (!$products) {
        return array();
    }

    $ids = array_map('intval', (array) db_values("SELECT DISTINCT card_items.order_id
        FROM order_items AS card_items
        WHERE card_items.product_id IN (" . implode(',', $products) . ")
            AND card_items.order_id IN (" . $orders_sql . ")" . pg_order_item_active_sql('card_items')));

    $sales = array();

    foreach (array_chunk($ids, 500) as $chunk) {
        $in = implode(',', $chunk);
        $items = array();

        foreach (erp_profit_mark_gift_cards(db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description, products.tax_rate AS product_tax_rate,
                products.start AS product_start, products.selection_type AS product_selection_type
            FROM order_items
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id IN (" . $in . ")" . pg_order_item_active_sql() . "
            ORDER BY order_items.id ASC")) as $item) {
            $items[(int) $item['order_id']][] = $item;
        }

        foreach ((array) db_items("SELECT orders.* FROM orders WHERE orders.id IN (" . $in . ") ORDER BY orders.id ASC") as $order) {
            $id = (int) $order['id'];
            $sold = pg_gift_card_order_sold($order, $items[$id] ?? array());

            $sales[$id] = array(
                'order_date' => (int) $order['order_date'],
                'sold' => pg_order_base_amount($sold, $order),
                'sold_charged' => $sold,
            );
        }
    }

    return $sales;
}

/**
 * What was sold in gift cards between two days, in base minor units: the
 * placed orders by their order date, as the Order Report counts them.
 *
 * @param string $from Y-m-d
 * @param string $to   Y-m-d
 * @return int
 */
function pg_gift_card_sales_between($from, $to)
{
    $first = strtotime((string) $from . ' 00:00:00');
    $last = strtotime((string) $to . ' 23:59:59');

    return (int) array_sum(array_column(pg_gift_card_sales("SELECT orders.id FROM orders
        WHERE orders.status IN ('complete', 'exported')
            AND orders.order_date >= " . (int) $first . " AND orders.order_date <= " . (int) $last), 'sold'));
}
