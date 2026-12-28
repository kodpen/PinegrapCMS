<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's maximum quantity for one customer (customer_quantity_limit.php)
 * as the product page, the cart and the checkout print it: one sentence at
 * the product or the line. A guest reads the shop's own limit, a signed-in
 * customer with a confirmed address reads how many are left.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

/**
 * The sentence of each product that counts the customer's earlier orders.
 * A product sold by a calendar event has a limit for each date, so its own
 * page, where no date is chosen, says the rule alone.
 *
 * @param int[] $product_ids
 * @return array product id => sentence (plain text), only the limited ones
 */
function pg_customer_quantity_labels($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));

    if (!$ids || !pg_customer_quantity_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
    $products = (array) db_items("SELECT
            products.id AS product_id,
            products.maximum_quantity,
            products.maximum_quantity_scope,
            products.maximum_quantity_days,
            IF(products.short_description != '', products.short_description, products.name) AS name,
            " . pg_event_ticket_product_sql() . " AS dated
        FROM products
        WHERE (products.id IN (" . implode(', ', $ids) . "))
            AND (products.maximum_quantity_scope = 1)
            AND (products.maximum_quantity > 0)");

    if (!$products) {
        return array();
    }

    $may_tell = pg_customer_quantity_may_tell();
    $customer_sql = $may_tell ? pg_offer_current_customer_orders_sql() : '';
    $labels = array();

    foreach ($products as $product) {
        $told = $may_tell && empty($product['dated']);
        $taken = $told ? pg_customer_quantity_taken($customer_sql, $product, $product['maximum_quantity_days']) : 0;
        $labels[(int) $product['product_id']] = pg_customer_quantity_left($product, $taken, $told)['sentence'];
    }

    return $labels;
}

/**
 * Rows of products with customer_quantity_label added, '' for a product
 * without such a limit.
 *
 * @param array $rows   rows with the product's id
 * @param array $labels pg_customer_quantity_labels()
 * @return array
 */
function pg_customer_quantity_label_rows($rows, $labels)
{
    $rows = (array) $rows;

    foreach ($rows as $key => $row) {
        $rows[$key]['customer_quantity_label'] = (string) ($labels[(int) ($row['id'] ?? 0)] ?? '');
    }

    return $rows;
}

/**
 * The sentence of each line of the shopper's order that has such a limit; a
 * line an offer placed is outside it.
 *
 * @param int $order_id
 * @return array order item id => sentence (plain text)
 */
function pg_customer_quantity_line_labels($order_id)
{
    $lines = pg_customer_quantity_lines($order_id);

    if (!$lines) {
        return array();
    }

    $may_tell = pg_customer_quantity_may_tell();
    $answers = pg_customer_quantity_answers($lines, $may_tell ? pg_offer_current_customer_orders_sql() : '', $order_id, $may_tell);
    $labels = array();

    foreach ($lines as $line) {
        $labels[(int) $line['id']] = $answers[pg_customer_quantity_key($line)]['sentence'];
    }

    return $labels;
}

/**
 * The sentence as the classic pages print it, a line of its own; '' without
 * one. The attribute script of a product page fills the place $always keeps.
 *
 * @param string $label plain text
 * @param bool   $always
 * @return string
 */
function pg_customer_quantity_note_html($label, $always = false)
{
    if (((string) $label === '') && !$always) {
        return '';
    }

    return '<div class="customer_quantity_label">' . h((string) $label) . '</div>';
}

/**
 * Does the product's maximum count the customer's earlier orders?
 *
 * @param int $product_id
 * @return bool
 */
function pg_customer_quantity_counts($product_id)
{
    return ((int) $product_id > 0) && pg_customer_quantity_ready()
        && (bool) db_value("SELECT id FROM products WHERE (id = '" . (int) $product_id . "') AND (maximum_quantity_scope = 1) AND (maximum_quantity > 0)");
}
