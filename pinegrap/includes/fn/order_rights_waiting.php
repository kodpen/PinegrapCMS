<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The access an order's lines gave (folders, membership days, event places)
 * while a refund of them waits for its answer: until the refund is booked it
 * took none of it back. And the lock under which a cancellation and a
 * refund decide which of them takes it.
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
 * The return whose first refund is open at the payment service. It is marked
 * refunded already, but what its lines gave is taken back only when the
 * refund is booked. One that gives the rest of an earlier refund, or sends a
 * booked one again, is not meant: its lines' access went with the first.
 *
 * @param array|null $attempt pg_refund_attempt_open()
 * @param array      $details pg_refund_attempt_details() of it
 * @return int the return's id, 0 for none. Pure.
 */
function pg_order_rights_waiting_return($attempt, array $details)
{
    return (is_array($attempt) && ((int) $attempt['order_refund_id'] <= 0) && empty($details['freed'])) ? (int) $attempt['return_id'] : 0;
}

/**
 * pg_credit_points_lines_counted() for the access of an order's lines: the
 * units whose refund took it back. Those of a return that waits for its
 * refund's answer still hold theirs.
 *
 * @param int $order_id
 * @return array order item id => screen, paid, recorded
 */
function pg_order_rights_lines_counted($order_id)
{
    $counts = pg_credit_points_lines_counted($order_id);

    if (!$counts) {
        return $counts;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $attempt = pg_refund_attempt_open($order_id);
    $return_id = pg_order_rights_waiting_return($attempt, ($attempt !== null) ? pg_refund_attempt_details($attempt) : array());

    return ($return_id > 0) ? pg_credit_points_lines_counted($order_id, $return_id) : $counts;
}

/**
 * The lock of an order's access. A cancellation holds it from its status
 * write until it took the access back; a return's refund while it is marked
 * and written down, and again while it is booked or undone; a refund by lines
 * while it is booked, with the lines' points. So each sees the
 * other either not begun or finished, and every unit is taken once. Taken
 * inside the cancel lock or the refund locks; what holds it waits for
 * neither. GET_LOCK names belong to the whole database server.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_rights_lock_name($order_id)
{
    return 'pg_rights_' . md5(defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()")) . '_' . (int) $order_id;
}

/**
 * Takes the lock. Money that went out has to be booked and a cancellation is
 * written already, so the caller goes on when it could not be had in time.
 *
 * @param int $order_id
 * @return callable lets it go, once
 */
function pg_order_rights_lock($order_id)
{
    $names = array(pg_order_rights_lock_name($order_id));
    $held = pg_payment_refund_locks_take($names, pg_payment_refund_lock_wait());

    return function () use ($names, &$held) {
        if ($held) {
            $held = false;
            pg_payment_refund_locks_release($names);
        }
    };
}
