<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping methods of a recipient whose lines share no zone that a method
 * serves, and what the shopper is told when one of the lines has no method at
 * all. Used by get_shipping_methods() (shipping.php) and both layouts of the
 * Shipping Method step (get_shipping_method.php). Loaded by its callers.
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
 * Chooses the methods offered when no method serves every line: those of the
 * line whose slowest method is the fastest. A line without any method cannot
 * be carried by another line's, so nothing is offered then, wherever the line
 * stands in the cart.
 *
 * @param array $lines each with shipping_methods (ids) and largest_transit
 *                     (the most base transit days among them)
 * @return array shipping_methods, and unserved: the key of the first line
 *               without a method, null when every line has one
 */
function pg_forced_shipping_methods($lines)
{
    $chosen = null;

    foreach ($lines as $key => $line) {
        if (empty($line['shipping_methods'])) {
            return array('shipping_methods' => array(), 'unserved' => $key);
        }

        if (($chosen === null) || ($line['largest_transit'] < $lines[$chosen]['largest_transit'])) {
            $chosen = $key;
        }
    }

    return array(
        'shipping_methods' => ($chosen === null) ? array() : $lines[$chosen]['shipping_methods'],
        'unserved' => null);
}

/**
 * Names the line no shipping method can take to the address.
 *
 * @param array $line short_description, and name or product_name
 * @return string plain text
 */
function pg_forced_shipping_unserved_text($line)
{
    $name = trim((string) ($line['short_description'] ?? ''));

    if ($name === '') {
        $name = trim((string) ($line['name'] ?? $line['product_name'] ?? ''));
    }

    return lang(array(
        'string' => 'Sorry, no shipping method can deliver {var:1} to this address right now. Please remove it or change the address.',
        'vars' => array(($name === '') ? lang('an item') : $name)));
}

/**
 * The products of a recipient that may not go to the address, by name. Two
 * lines of one product name it once.
 *
 * @param array         $items   order lines: product_id, name, short_description
 * @param string        $country
 * @param string        $state
 * @param callable|null $goes    tells whether a product may go there,
 *                               validate_product_for_destination() when null
 * @return array plain text
 */
function pg_shipping_refused_names($items, $country, $state, $goes = null)
{
    if ($goes === null) {
        // The products' zones and the address's are read once for all lines.
        return pg_db_keeping(function () use ($items, $country, $state) {
            pg_product_shipping_zones_keep(array_column((array) $items, 'product_id'));

            return pg_shipping_refused_names($items, $country, $state, 'validate_product_for_destination');
        });
    }

    $names = array();

    foreach ((array) $items as $item) {
        if (!call_user_func($goes, $item['product_id'], $country, $state)) {
            $names[(int) $item['product_id']] = pg_product_pair_name($item['name'], pg_tr_data_text((string) $item['short_description']));
        }
    }

    return array_values($names);
}

/**
 * What the shopper is told about them: the shop's own sentence, or the
 * built-in one, and the products.
 *
 * @param array  $names   pg_shipping_refused_names()
 * @param string $message ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE
 * @return string plain text
 */
function pg_shipping_refused_text($names, $message)
{
    if (trim((string) $message) === '') {
        $message = lang('Sorry, this item cannot be delivered to the specified shipping address. Please remove it from your order to continue.');
    }

    return $message . ' (' . implode(', ', $names) . ')';
}
