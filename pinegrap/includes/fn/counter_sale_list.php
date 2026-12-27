<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pasted list of Create Order (add_order.php): a customer's list of codes
 * and quantities, read back with the products' names and then put on the
 * counter's cart. The list is read by the reader of the Order Form's box
 * (pasted_order_list.php), and each product goes in as one typed at the till
 * does (local_sale_add_item()), under the same rules.
 *
 * Loaded by add_order.php for its two actions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_order_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');

/**
 * The products on sale that the codes name: by ID / SKU, MPN, GTIN and
 * barcode, as the product box finds them.
 *
 * @param string[] $codes
 * @return array product id => row
 */
function pg_counter_list_products(array $codes)
{
    $barcodes = pg_schema_has('product_barcodes', 'barcode');
    $rows = array_column((array) db_items(
        "SELECT id, name, short_description, mpn, gtin, enabled, inventory, inventory_quantity, backorder, gift_card, selection_type, price, form
        FROM products
        WHERE enabled = '1' AND " . pg_pasted_list_codes_sql($codes, null, $barcodes)), null, 'id');

    foreach (($rows && $barcodes) ? (array) db_items(
        "SELECT product_id, barcode FROM product_barcodes WHERE product_id IN (" . implode(',', array_map('intval', array_keys($rows))) . ")") : array() as $row) {
        $rows[(int) $row['product_id']]['barcodes'][] = (string) $row['barcode'];
    }

    return $rows;
}

/**
 * A list read at the till and held against the till's own rules, with what
 * the cart holds already.
 *
 * @param mixed $text as posted
 * @return array problem, products and pg_pasted_list_parted(), with key: what
 *               was read, in one word, '' when nothing can be added
 */
function pg_counter_list_read($text)
{
    $text = pg_pasted_list_clean($text);
    $read = pg_pasted_list_read($text, 'pg_counter_list_products');
    $refused = array();
    $in_cart = array();

    // Asked once for the whole list; the rules below find it read.
    pg_event_ticket_only(array_keys($read['items']));

    foreach ($read['items'] ? (array) db_items(
        "SELECT product_id, SUM(quantity) AS units FROM order_items
        WHERE order_id = '" . local_sale_order_id() . "' AND added_by_offer = '0'
        GROUP BY product_id") : array() as $row) {
        $in_cart[(int) $row['product_id']] = (int) $row['units'];
    }

    foreach ($read['items'] as $id => $quantity) {
        $product = $read['products'][$id];
        $reason = local_sale_product_refusal($product);

        if ($reason === '') {
            $reason = local_sale_add_quantity_error($product, $in_cart[$id] ?? 0, $quantity)[0];
        }

        if ($reason !== '') {
            $refused[$id] = $reason;
        }
    }

    $state = array('problem' => $read['problem'], 'products' => $read['products']) + pg_pasted_list_parted($read, $refused);
    $state['key'] = $state['items'] ? sha1($text . json_encode($state['items'])) : '';

    return $state;
}

/**
 * The products of a list in the order they go onto the cart: one that another
 * of them requires comes first, or the till would add a unit of it by itself
 * and the list its own on top. Pure.
 *
 * @param int[] $ids
 * @param array $requirements pg_counter_requirements()
 * @return int[]
 */
function pg_counter_list_order(array $ids, array $requirements)
{
    $ordered = array();
    $place = function ($id, array $from) use (&$place, &$ordered, $ids, $requirements) {
        $required = $requirements[$id]['id'] ?? 0;

        // Two products may require each other.
        if (in_array($required, $ids, true) && !in_array($required, $from, true)) {
            $place($required, array_merge($from, array($id)));
        }

        $ordered[$id] = $id;
    };

    foreach ($ids as $id) {
        $place($id, array($id));
    }

    return array_values($ordered);
}

/**
 * The answer of "Check the list". Nothing is written.
 *
 * @param mixed $text
 * @return array ok, message and list (html, key, rest)
 */
function pg_counter_list_check($text)
{
    $state = pg_counter_list_read($text);

    return local_sale_ok('', array('list' => array('html' => pg_counter_list_html($state), 'key' => $state['key'], 'rest' => pg_pasted_list_clean($text))));
}

/**
 * Puts a list that was read back on the cart. What is refused stays in the
 * box with its reason.
 *
 * @param mixed  $text
 * @param string $key  the key of the reading the person saw
 * @return array local_sale_ok() or local_sale_fail() with list
 */
function pg_counter_list_add($text, $key)
{
    $state = pg_counter_list_read($text);
    $list = function (array $state, $rest) {
        return array('html' => pg_counter_list_html($state), 'key' => $state['key'], 'rest' => $rest);
    };

    // The cart, the stock or a product changed since it was read back.
    if (($state['key'] === '') || !hash_equals($state['key'], (string) $key)) {
        return local_sale_fail(lang('Something changed since the list was read, so it was read again. Check it, then add it.'),
            array('list' => $list($state, pg_pasted_list_clean($text)), 'level' => 'warning'));
    }

    $ids = array_keys($state['items']);
    $refused = array();
    $notices = array();
    $level = 'success';

    foreach (pg_counter_list_order($ids, pg_counter_requirements($ids)) as $id) {
        $added = local_sale_add_item('', $id, (string) $state['items'][$id]);

        if (!$added['ok']) {
            $refused[$id] = (string) $added['message'];
        } elseif (($added['notice'] ?? '') !== '') {
            $notices[] = $added['notice'];
            $level = ($added['level'] === 'warning') ? 'warning' : $level;
        }
    }

    $rest = pg_pasted_list_rest($state, $refused);
    $count = count($ids) - count($refused);

    foreach ($refused as $id => $reason) {
        foreach ($state['typed'][$id] as $typed) {
            $state['left'][] = array('text' => $typed, 'product' => $id, 'reason' => $reason);
        }
    }

    // What went in is on the cart now; what is left can only be corrected.
    $state = array('items' => array(), 'heading' => '', 'key' => '') + $state;

    return array_merge(
        ($count > 0) ? local_sale_ok(lang(array('string' => 'Products added to the cart: {var:1}.', 'vars' => array($count)))) : local_sale_fail(lang('Nothing of the list was added.')),
        array('level' => ($count > 0) ? $level : 'warning', 'notice' => implode(' ', $notices), 'list' => $list($state, $rest)));
}

/**
 * What was read, for the window's result part.
 *
 * @param array $state pg_counter_list_read()
 * @return string HTML
 */
function pg_counter_list_html(array $state)
{
    if ($state['problem'] !== '') {
        return '<div class="alert theme-danger mb-0">' . h($state['problem']) . '</div>';
    }

    $html = '';
    $rows = '';

    foreach ($state['items'] as $id => $quantity) {
        $product = $state['products'][$id];
        $name = local_sale_product_label($product);
        $rows .= '<tr><td class="text-break">' . h($name)
            . (($name !== (string) $product['name']) ? '<div class="small fg-secondary">' . h($product['name']) . '</div>' : '')
            . (((int) $product['form'] === 1) ? '<div class="small fg-secondary">' . h(lang('Has a product form, which is not filled in here.')) . '</div>' : '')
            . '</td><td class="text-end">' . number_format($quantity, 0, '', local_sale_number_separators()['thousands']) . '</td></tr>';
    }

    if ($rows !== '') {
        $html .= '<table class="table align-middle"><caption class="caption-top">' . h(lang('These go onto the cart')) . '</caption>'
            . '<thead><tr><th scope="col">' . h(lang('Product')) . '</th><th scope="col" class="text-end">' . h(lang('Qty')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    $rows = '';

    foreach ($state['left'] as $line) {
        $name = $line['product'] ? local_sale_product_label($state['products'][$line['product']]) : '';
        $shown = trim((string) preg_replace('/\s+/u', ' ', $line['text']));
        $rows .= '<li class="text-break mb-2"><strong>' . h(mb_strimwidth($shown, 0, 120, '…', 'UTF-8')) . '</strong>'
            . (($name !== '') ? ' (' . h($name) . ')' : '') . '<br>' . h($line['reason']) . '</li>';
    }

    if ($rows !== '') {
        $html .= '<div class="alert theme-warning mb-0"><p class="mb-2">' . h(lang('These lines cannot be added. Correct them in the list.')) . '</p><ul class="mb-0">' . $rows . '</ul></div>';
    }

    if ($state['heading'] !== '') {
        $html .= '<p class="small fg-secondary mt-3 mb-0">' . h(lang(array('string' => 'Read as the heading of the columns and left out: {var:1}', 'vars' => array(mb_strimwidth($state['heading'], 0, 120, '…', 'UTF-8'))))) . '</p>';
    }

    return $html;
}
