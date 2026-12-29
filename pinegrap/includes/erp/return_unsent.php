<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the ERP's return screen says of goods the invoice's order did not send
 * yet: a return invoice changes nothing on the order, so they would still be
 * picked and sent. The way to give them back is a return on the order.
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

/**
 * The goods of an invoice its order still has to send, as far as the invoice
 * still has them.
 *
 * @param array $invoice erp_invoices row: id, direction, order_id
 * @param array $lines   erp_returnable_lines()
 * @return array units (int, 0 for none), lines (invoice line id => units still
 *               to send, of every line that stands for an order line; null when
 *               the lines cannot be told apart)
 */
function erp_return_unsent(array $invoice, array $lines)
{
    $order_id = (int) ($invoice['order_id'] ?? 0);

    // Only a completed order takes a return; a cancelled one sends nothing.
    if (((string) ($invoice['direction'] ?? '') !== 'sales') || ($order_id < 1)
        || !pg_returns_ready()
        || !in_array((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'"), array('complete', 'exported'), true)
    ) {
        return array('units' => 0, 'lines' => null);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();

    if (!array_filter(array_column($units, 'to_send'))) {
        return array('units' => 0, 'lines' => null);
    }

    $products = array();
    $to_send = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.product_id, products.shippable, products.inventory
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.saved_for_later = 0)
        ORDER BY order_items.id") as $row) {
        $id = (int) $row['id'];
        $products[$id] = (int) $row['product_id'];
        // A service or a download is never sent, so it does not wait.
        $goods = ((int) $row['shippable'] !== 0) || ((int) $row['inventory'] !== 0);
        $to_send[$id] = $goods ? (int) ($units[$id]['to_send'] ?? 0) : 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

    $source = erp_order_refund_lines($order_id);
    $map = (is_array($source) && ($source['source'] === 'invoice') && ((int) $source['invoice_id'] === (int) $invoice['id']))
        ? pg_return_erp_line_map($products, $source)
        : null;

    return erp_return_unsent_of($to_send, $map, $lines);
}

/**
 * erp_return_unsent() of read rows. Pure.
 *
 * @param array      $to_send order line id => units still to send
 * @param array|null $map     order line id => invoice line id
 * @param array      $lines   erp_returnable_lines()
 * @return array as erp_return_unsent()
 */
function erp_return_unsent_of(array $to_send, $map, array $lines)
{
    if (!is_array($map)) {
        return array('units' => array_sum($to_send), 'lines' => null);
    }

    $left = array();

    foreach ($lines as $line) {
        $left[(int) $line['id']] = (float) $line['remaining_qty'];
    }

    $unsent = array();

    foreach ($map as $item_id => $line_id) {
        $units = min((int) ($to_send[$item_id] ?? 0), $left[(int) $line_id] ?? 0);
        $unsent[(int) $line_id] = ($unsent[(int) $line_id] ?? 0) + max(0, (int) $units);
    }

    return array('units' => array_sum($unsent), 'lines' => $unsent);
}

/**
 * The quantity a line of the return screen opens with while goods of the
 * order wait to be sent: what has left. A line that is none of the order's
 * goods (shipping, a surcharge) starts empty, as the return is of a part. Pure.
 *
 * @param array $unsent  erp_return_unsent()
 * @param int   $line_id
 * @param float $left    what the invoice line still has
 * @return float
 */
function erp_return_unsent_preset(array $unsent, $line_id, $left)
{
    if (((int) $unsent['units'] < 1) || !is_array($unsent['lines'])) {
        return (float) $left;
    }

    return isset($unsent['lines'][(int) $line_id]) ? max(0.0, (float) $left - $unsent['lines'][(int) $line_id]) : 0.0;
}

/**
 * The note over the lines. Pure.
 *
 * @param int  $units    goods still to send
 * @param int  $order_id
 * @param bool $shop     whether this person may open the shop's orders
 * @return string HTML, '' without such goods
 */
function erp_return_unsent_html($units, $order_id, $shop)
{
    if ((int) $units < 1) {
        return '';
    }

    return '<div class="alert theme-warning my-5">'
        . h(lang(array('string' => 'Goods of this invoice\'s order not sent yet: {var:1}. A return written here corrects the invoice alone: they would still be picked and sent. To give them back, record the return on the order; its return invoice follows from there.', 'vars' => array((int) $units))))
        . ($shop ? ' <a href="add_return.php?order_id=' . (int) $order_id . '">' . h(lang('Record a Return')) . '</a>' : '') . '</div>';
}
