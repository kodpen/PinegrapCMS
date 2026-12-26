<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Commerce settings' Tax switches leave in the carts that are open
 * when they are turned off. The checkout takes a line's tax only while Tax is
 * on (update_order_item_taxes()) and its pages print a tax row only then,
 * but submit_order.php adds up what the lines hold: a cart taxed before
 * would be charged a tax no page shows, or be refused at every try because
 * the total is higher than the one shown. So the save that leaves Tax off
 * takes the stored tax off the open carts. The Allow tax-exempt switch leaves
 * the same behind: orders.tax_exempt, ticked while the box was offered, kept
 * a cart without tax after the store had stopped offering it.
 *
 * Loaded by the Commerce settings save (includes/settings/commerce.save.php).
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
 * The statements that bring the open carts in line with the switches, each
 * as array(sql, parameters). Only incomplete orders: a placed order keeps
 * what it was charged. A cart sent to a payment service in the last day
 * (orders.transaction_id is written then) keeps the total the service was
 * given, or the service's message would no longer match the order. Pure.
 *
 * @param bool  $tax_on    the Tax switch as saved
 * @param bool  $exempt_on the Allow tax-exempt switch as saved
 * @param array $columns   tax_rate, tax_country, tax_reason (order_items) and vat_id
 *                         (orders) => whether the database has them
 * @param int   $now       unix time
 * @return array
 */
function pg_open_cart_tax_statements($tax_on, $exempt_on, array $columns, $now)
{
    $open = "(orders.status = 'incomplete')
            AND ((COALESCE(orders.transaction_id, '') = '')
                OR (GREATEST(orders.last_modified_timestamp, COALESCE(orders.order_date, 0)) < ?))";
    $params = array((int) $now - 86400);
    $statements = array();

    if (!$tax_on) {
        $statements[] = array(
            "UPDATE order_items
            INNER JOIN orders ON orders.id = order_items.order_id
            SET order_items.tax_total = 0,
                order_items.tax = 0" . (!empty($columns['tax_rate']) ? ",
                order_items.tax_rate = 0" : '') . (!empty($columns['tax_country']) ? ",
                order_items.tax_country = ''" : '') . (!empty($columns['tax_reason']) ? ",
                order_items.tax_reason = ''" : '') . "
            WHERE " . $open . "
                AND ((order_items.tax_total <> 0) OR (order_items.tax <> 0)" . (!empty($columns['tax_reason']) ? " OR (order_items.tax_reason <> '')" : '') . ")",
            $params,
        );
    }

    // The exemption of a VAT id VIES confirmed is no answer to the box.
    if (!$exempt_on) {
        $statements[] = array(
            "UPDATE orders
            SET orders.tax_exempt = 0
            WHERE " . $open . "
                AND (orders.tax_exempt = 1)" . (!empty($columns['vat_id']) ? "
                AND (orders.vat_id = '')" : ''),
            $params,
        );
    }

    return $statements;
}

/**
 * Runs pg_open_cart_tax_statements() on this database.
 *
 * @param bool $tax_on
 * @param bool $exempt_on
 * @return bool false when a query failed
 */
function pg_open_cart_tax_clear($tax_on, $exempt_on)
{
    $columns = array(
        'tax_rate'    => pg_schema_has('order_items', 'tax_rate'),
        'tax_country' => pg_schema_has('order_items', 'tax_country'),
        'tax_reason'  => pg_schema_has('order_items', 'tax_reason'),
        'vat_id'      => pg_schema_has('orders', 'vat_id'),
    );
    $done = true;

    foreach (pg_open_cart_tax_statements($tax_on, $exempt_on, $columns, time()) as $statement) {
        $done = db_q($statement[0], $statement[1]) && $done;
    }

    return ($tax_on || pg_tax_parts_open_carts_clear()) && $done;
}
