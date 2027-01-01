<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The reward points of a return whose refund did not go out after its order
 * was cancelled.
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
 * Takes the points of a return's units that the cancellation of its order
 * left out: the return stood as refunded then, and its refund turned out not
 * to have gone out. They are added to what the cancellation recorded, so a
 * restore gives them back with the rest. Asked once, by the request that puts
 * the return back (pg_refund_attempt_not_paid()).
 *
 * @param array $order     orders row
 * @param int   $return_id
 * @return int the points the customer gave
 */
function pg_credit_points_return_undone(array $order, $return_id)
{
    $user_id = (ECOMMERCE_REWARD_PROGRAM == true) ? pg_order_rights_user_id($order) : 0;

    if (($user_id <= 0) || pg_credit_points_merged($order['id'])) {
        return 0;
    }

    return pg_credit_points_order_locked($order['id'], function ($status) use ($order, $return_id, $user_id) {
        if ($status !== 'cancelled') {
            return 0;
        }

        $units = array();

        foreach ((array) db_items("SELECT order_item_id, SUM(quantity) AS quantity FROM order_return_items WHERE return_id = '" . (int) $return_id . "' GROUP BY order_item_id") as $item) {
            $units[(int) $item['order_item_id']] = array('paid' => (int) $item['quantity']);
        }

        // Each unit once, as if the refund had counted it.
        $lines = pg_credit_points_order_lines($order['id']);
        $points = pg_credit_points_of_lines($lines,
            pg_credit_points_units_to_take($lines, pg_credit_points_lines_counted($order['id'], $return_id), $units), true);
        $held = pg_credit_points_take_back($user_id, $points, pg_order_log_number($order))['held'];

        if (($held <= 0) || !pg_schema_has('order_refunds', 'notes')) {
            return $held;
        }

        $record = pg_credit_points_record_open($order['id']);
        $note = pg_credit_points_record_note($held + (($record !== null) ? (int) $record['points'] : 0), $user_id);

        if ($record !== null) {
            db_q("UPDATE order_refunds SET notes = ? WHERE id = ? AND notes = ?", array($note, (int) $record['id'], $record['notes']));
        } else {
            db_q("INSERT INTO order_refunds (order_id, amount_cents, refund_type, notes, created_at) VALUES (?, 0, 'points', ?, NOW())", array((int) $order['id'], $note));
        }

        return $held;
    });
}
