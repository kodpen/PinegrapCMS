<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: rows of a system widget that hold two parts
// beside each other and let the second one go to a line of its own where the
// two do not fit.
//
// Loaded by functions.php through require_once, never on its own.
//
// A saved page keeps the classes its row was made with, so the class is added
// to the tree while it is drawn. A row whose designer already said how it
// wraps, or stacks its parts, stays as it is.

if (!defined('PG_FUNCTIONS_DIR')) {
    http_response_code(403);
    exit;
}

/**
 * Adds classes to a node, each once.
 *
 * @param array  $node
 * @param string $classes
 */
function pg_sw_node_add_class(array &$node, $classes)
{
    $have = preg_split('/\s+/', (string) ($node['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    $node['props']['cssClass'] = implode(' ', array_unique(array_merge($have, explode(' ', $classes))));
}

/**
 * Whether a node, or one inside it, shows one of these values.
 *
 * @param mixed    $node
 * @param string[] $values binding values
 * @return bool
 */
function pg_sw_node_shows($node, array $values)
{
    if (!is_array($node)) {
        return false;
    }

    foreach ((array) ($node['props']['_bindings'] ?? array()) as $value) {
        if (is_string($value) && in_array($value, $values, true)) {
            return true;
        }
    }

    foreach ((array) ($node['children'] ?? array()) as $child) {
        if (pg_sw_node_shows($child, $values)) {
            return true;
        }
    }

    return false;
}

/**
 * Lets the rows that end in one of these values wrap: a row laid out with
 * d-flex and justify-content-between whose last part shows a value. The last
 * part keeps the row's end on a line of its own; the first one may break a
 * word that is longer than the row.
 *
 * @param mixed    $node   a widget's tree, changed in place
 * @param string[] $values binding values
 */
function pg_sw_fit_rows(&$node, array $values)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    $classes = preg_split('/\s+/', (string) ($node['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    $keys = array_keys($node['children']);

    if ((count($keys) === 2) && in_array('d-flex', $classes, true) && in_array('justify-content-between', $classes, true)
        && !preg_grep('/^flex-((sm|md|lg|xl|xxl)-)?(wrap|nowrap|column)/', $classes)
        && pg_sw_node_shows($node['children'][$keys[1]], $values)) {
        pg_sw_node_add_class($node, 'flex-wrap');
        pg_sw_node_add_class($node['children'][$keys[0]], 'text-break');
        pg_sw_node_add_class($node['children'][$keys[1]], 'ms-auto');

        // The parts of a row without a gap of its own keep a space between them.
        if (!preg_grep('/^(column-)?gap-/', $classes)) {
            pg_sw_node_add_class($node, 'column-gap-2');
        }

        return;
    }

    foreach ($node['children'] as &$child) {
        pg_sw_fit_rows($child, $values);
    }

    unset($child);
}

/**
 * The rows of the order view's Totals card: a large amount goes under a long
 * label where the card is narrower than both.
 *
 * @param mixed $node the order view's tree, changed in place
 */
function pg_sw_fit_order_totals(&$node)
{
    pg_sw_fit_rows($node, array('__order_subtotal', '__order_discount', '__order_tax', '__order_shipping', '__order_surcharge', '__order_total'));
}
