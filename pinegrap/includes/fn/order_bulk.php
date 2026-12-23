<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders list's actions on many selected orders (edit_orders.php).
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

/**
 * Deletes the selected orders one by one. An order somebody else deleted
 * meanwhile is counted and passed over; the ones after it are still deleted.
 *
 * @param array    $order_ids
 * @param callable $delete function ($request): array status (delete_order())
 * @return array deleted, gone
 */
function pg_order_bulk_delete(array $order_ids, $delete)
{
    $out = array('deleted' => 0, 'gone' => 0);

    foreach ($order_ids as $order_id) {
        $response = $delete(array('order' => array('id' => (int) $order_id)));
        $out[(($response['status'] ?? '') === 'success') ? 'deleted' : 'gone']++;
    }

    return $out;
}

/**
 * The sentence about selected orders that were deleted before the action
 * reached them, '' for none.
 *
 * @param int $count
 * @return string
 */
function pg_order_bulk_gone_text($count)
{
    return ((int) $count > 0)
        ? lang(array('string' => '{var:1} of the selected orders had already been deleted by somebody else.', 'vars' => array(pg_format_number($count, 0))))
        : '';
}
