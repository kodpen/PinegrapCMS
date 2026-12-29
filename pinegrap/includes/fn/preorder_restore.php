<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A cancelled order gives its place in a pre-order's limit back, and another
 * buyer may take it before the order is restored. The restore is not refused
 * then: whoever restores the order is told by how many units it goes over the
 * limit, before and after, and the Site Log keeps it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');

/**
 * How many units an order needs beyond what each limited pre-order has left.
 * Pure.
 *
 * @param array $needs pg_preorder_order_needs(): limited product id => units
 * @param array $left  limited product id => units left, null where no limit
 *                     runs
 * @return array  limited product id => units over, only those that go over
 */
function pg_preorder_restore_over(array $needs, array $left)
{
    $over = array();

    foreach ($needs as $product_id => $units) {
        if (isset($left[$product_id])) {
            $over[$product_id] = max(0, (int) $units - max(0, (int) $left[$product_id]));
        }
    }

    return array_filter($over);
}

/**
 * The products a restore of this cancelled order takes over their pre-order
 * limit, as text: "Harbour last map × 1". '' when the order fits. Read it
 * before the restore: after it the order's own units are counted as sold.
 *
 * @param int $order_id
 * @return string  plain text
 */
function pg_preorder_restore_over_text($order_id)
{
    $needs = pg_preorder_order_needs($order_id);
    $left = array();

    foreach (array_keys($needs) as $product_id) {
        $left[$product_id] = pg_preorder_left_now($product_id, $order_id);
    }

    $names = array();

    foreach (pg_preorder_restore_over($needs, $left) as $product_id => $units) {
        $names[] = (string) db_value("SELECT IF(short_description != '', short_description, name) FROM products WHERE id = '" . (int) $product_id . "'") . ' × ' . $units;
    }

    return implode(', ', $names);
}

/**
 * What the restore's question and its notice say. Pure.
 *
 * @param string $over pg_preorder_restore_over_text()
 * @return string  plain text, '' when nothing goes over
 */
function pg_preorder_restore_notice($over)
{
    return ((string) $over === '') ? '' : (string) lang(array('string' => 'This order goes over the pre-order limit: {var:1}. Raise the limit, or tell the customer if the goods will not be enough.', 'vars' => array($over)));
}
