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
