<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the payment of a returned order is recorded, as View Order's
 * payment pill tells it, and what the refund's date says until it is.
 *
 * The date and its reminder stay while no payment is recorded: the money may
 * be with the courier of a cash on delivery order, and then the date is the
 * legal one. Staff read what is to be done in place of "Refund due by"; the
 * customer is shown no date.
 *
 * Loaded by the screens, the daily reminder and the API answers that show
 * the date, never by functions.php.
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
 * How much of an order's payment is recorded. An order nobody knows the
 * payment of (pg_transfer_payment_unknown(), a counter sale without the ERP,
 * a site without paid_at) counts as recorded: View Order asks for nothing
 * there either. Pure.
 *
 * @param array      $order   orders row: status, type, total, payment_method,
 *                            transaction_id, order_date, paid_at (absent: a
 *                            site that does not keep it), gift_card_discount
 *                            and gift_card_short (absent: none)
 * @param array|null $part    pg_order_part_payment()
 * @param int|null   $counter pg_counter_sale_received() of a counter sale,
 *                            null when nothing records its payment
 * @return string '' recorded, 'part' or 'none'
 */
function pg_return_payment_state(array $order, $part = null, $counter = null)
{
    $total = (int) $order['total'];

    if (!array_key_exists('paid_at', $order)) {
        return '';
    }

    if ((string) ($order['type'] ?? '') === 'local') {
        if (($counter === null) || ($total <= 0) || ((int) $order['paid_at'] > 0) || ((int) $counter >= $total)) {
            return '';
        }

        return ((int) $counter > 0) ? 'part' : 'none';
    }

    // The gift cards were to pay all of it and did not. What came in is
    // asked, so the rest counts when the goods are back and nobody asks for it.
    if (($total <= 0) && ((int) ($order['gift_card_short'] ?? 0) > 0) && in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true) && ((int) $order['paid_at'] === 0)) {
        return ((int) ($order['gift_card_discount'] ?? 0) > (int) $order['gift_card_short']) ? 'part' : 'none';
    }

    if (is_array($part) && ($part['state'] === 'waiting') && empty($order['erp_on_account'])) {
        return 'part';
    }

    return pg_order_payment_not_arrived($order) ? 'none' : '';
}

/**
 * What the refund's date of a return needs to know of its order, for many
 * orders in a fixed number of queries.
 *
 * @param int[] $order_ids
 * @return array order id => status, money (orders.total and the gift card
 *               part together, as pg_return_refund_due() takes it) and
 *               payment (pg_return_payment_state())
 */
function pg_return_order_payments($order_ids)
{
    $ids = pg_order_list_ids($order_ids);

    if (!$ids) {
        return array();
    }

    $columns = 'id, status, type, total, gift_card_discount, refunded_amount, payment_method, transaction_id, order_date';

    foreach (array('paid_at', 'gift_card_short', 'erp_on_account') as $column) {
        $columns .= pg_schema_has('orders', $column) ? ', ' . $column : '';
    }

    $orders = (array) db_items("SELECT " . $columns . " FROM orders WHERE id IN (" . implode(', ', $ids) . ")");
    $parts = pg_order_part_payments($orders);
    $counters = in_array('local', array_column($orders, 'type'), true) ? pg_counter_sale_received($ids) : array();
    $payments = array();

    foreach ($orders as $order) {
        $id = (int) $order['id'];
        $payments[$id] = array(
            'status'  => (string) $order['status'],
            'money'   => (int) $order['total'] + (int) $order['gift_card_discount'],
            'payment' => pg_return_payment_state($order, $parts[$id] ?? null, $counters[$id] ?? null),
        );
    }

    return $payments;
}

/**
 * pg_return_order_payments() of the orders whose return has a refund falling
 * due; nothing is read for the others.
 *
 * @param array[] $returns order_returns rows
 * @return array
 */
function pg_return_payments_of_returns($returns)
{
    $ids = array();

    foreach (pg_return_rows_stated((array) $returns) as $return) {
        if (pg_return_refund_due($return) !== '') {
            $ids[] = (int) $return['order_id'];
        }
    }

    return pg_return_order_payments($ids);
}

/**
 * Whether a return's refund date waits for a payment to be recorded. Of an
 * order paid in part it does only while the part gives nothing back
 * (pg_return_refund_plan()): a part that does is owed by that date.
 *
 * @param array      $return  order_returns row
 * @param string     $payment pg_return_payment_state()
 * @param array|null $plan    pg_return_refund_plan(), read when null
 * @return bool
 */
function pg_return_payment_unrecorded($return, $payment, $plan = null)
{
    if ($payment !== 'part') {
        return $payment === 'none';
    }

    if ($plan === null) {
        $loaded = isset($return['items']) ? $return : pg_return_load((int) $return['id']);
        $plan = $loaded ? pg_return_refund_plan($loaded) : null;
    }

    return is_array($plan) && ((int) $plan['credit_remaining'] <= 0);
}

/**
 * What staff read in place of "Refund due by" while no payment is recorded.
 *
 * @return string plain text
 */
function pg_return_payment_unrecorded_text()
{
    return lang('Payment not recorded: check it, then refund or close the return');
}
