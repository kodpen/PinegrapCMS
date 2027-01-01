<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether what was paid for an order came back: the payment and the part
 * gift cards or store credit paid, together. orders.total and
 * orders.refunded_amount hold payment money alone, so neither says it for an
 * order cards paid a part of. One rule, pg_order_refund_state(), and its SQL
 * twin for lists, searches and filters. It words an order; it books nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_payment_known.php');

/**
 * 'refunded' when all that was paid came back, 'partly' when some of it did,
 * '' when none did. A cancellation whose refund is recorded as made
 * (refund_status 'refunded': a void or "Mark refund as processed") writes no
 * amount and counts as all of it. The payment of an order cancelled before
 * its money came is not waited for. Pure.
 *
 * @param array $order the orders row: status, total and refunded_amount in
 *                     minor units, refund_status, payment_method,
 *                     transaction_id, paid_at, order_date, with
 *                     gift_card_redeemed and gift_card_owed
 *                     (pg_order_refund_cards_select_sql()); a missing key
 *                     counts as none
 * @return string
 */
function pg_order_refund_state(array $order): string
{
    if ((string) ($order['refund_status'] ?? '') === 'refunded') {
        return 'refunded';
    }

    $total = (int) round((float) ($order['total'] ?? 0));
    $refunded = (int) round((float) ($order['refunded_amount'] ?? 0));
    $redeemed = pg_order_refund_cards_gave($order);
    $owed = max(0, (int) round((float) ($order['gift_card_owed'] ?? 0)));

    if (($refunded <= 0) && ($redeemed <= $owed)) {
        return '';
    }

    $payment_left = ($refunded < $total)
        && (($refunded > 0) || !isset($order['paid_at']) || !pg_transfer_payment_never_came($order));

    return ($payment_left || ($owed > 0)) ? 'partly' : 'refunded';
}

/**
 * What gift cards and store credit gave an order, with what its customer paid
 * in their place, minor units: 0 for a card that failed at checkout, whose
 * row is gone.
 *
 * @param array $order row carrying gift_card_redeemed (absent: none)
 * @return int
 */
function pg_order_refund_cards_gave(array $order): int
{
    return max(0, (int) round((float) ($order['gift_card_redeemed'] ?? 0)));
}

/**
 * Which columns pg_order_refund_state_sql() may name on this schema.
 *
 * @return array refunded_amount, refund_status, paid_at, order_refunds => bool
 */
function pg_order_refund_state_known(): array
{
    return array(
        'refunded_amount' => pg_schema_has('orders', 'refunded_amount'),
        'refund_status'   => pg_schema_has('orders', 'refund_status'),
        'paid_at'         => pg_schema_has('orders', 'paid_at'),
        'order_refunds'   => pg_schema_has('order_refunds', 'refund_type'),
    );
}

/**
 * pg_order_refund_state() as an SQL expression over the current orders row.
 *
 * @param array|null $known pg_order_refund_state_known(); null asks the schema
 * @return string a CASE giving 'refunded', 'partly' or ''
 */
function pg_order_refund_state_sql($known = null): string
{
    $known = is_array($known) ? $known : pg_order_refund_state_known();
    $refunded = !empty($known['refunded_amount']) ? 'COALESCE(orders.refunded_amount, 0)' : '0';
    $redeemed = pg_order_gift_card_came_sql('orders.id', !empty($known['order_refunds']));
    $owed = pg_order_gift_card_owed_sql('orders.id', !empty($known['order_refunds']));
    $payment_left = $refunded . ' < orders.total';

    if (!empty($known['paid_at'])) {
        $payment_left .= ' AND (' . $refunded . ' > 0 OR NOT ' . pg_order_refund_never_came_sql() . ')';
    }

    return '(CASE'
        . (!empty($known['refund_status']) ? " WHEN orders.refund_status = 'refunded' THEN 'refunded'" : '')
        . ' WHEN ' . $refunded . ' <= 0 AND ' . $redeemed . ' <= ' . $owed . " THEN ''"
        . ' WHEN (' . $payment_left . ') OR ' . $owed . " > 0 THEN 'partly'"
        . " ELSE 'refunded' END)";
}

/**
 * pg_transfer_payment_never_came() over the current orders row, as SQL.
 *
 * @return string a condition that is never NULL
 */
function pg_order_refund_never_came_sql(): string
{
    $unknown = pg_transfer_payment_unknown_sql();

    return "COALESCE((orders.status = 'cancelled' AND orders.total > 0 AND orders.paid_at = 0 AND ((orders.payment_method = 'Offline Payment') OR "
        . pg_order_payment_may_pend_sql('orders') . ' OR ' . pg_order_card_uncharged_sql() . ')'
        . (($unknown !== '') ? ' AND NOT ' . $unknown : '') . '), 0)';
}

/**
 * The columns pg_order_refund_state() reads of the cards' part, for a select
 * over orders.
 *
 * @param bool|null $has_order_refunds order_refunds.refund_type exists; null asks the schema
 * @return string gift_card_redeemed and gift_card_owed
 */
function pg_order_refund_cards_select_sql($has_order_refunds = null): string
{
    $has_order_refunds = ($has_order_refunds === null) ? pg_schema_has('order_refunds', 'refund_type') : (bool) $has_order_refunds;

    return pg_order_gift_card_came_sql('orders.id', $has_order_refunds) . ' AS gift_card_redeemed, '
        . pg_order_gift_card_owed_sql('orders.id', $has_order_refunds) . ' AS gift_card_owed';
}

/**
 * The cards' part of one order, to add to its orders row.
 *
 * @param int $order_id
 * @return array gift_card_redeemed and gift_card_owed; empty when not read
 */
function pg_order_refund_cards_of($order_id): array
{
    $row = db_item('SELECT ' . pg_order_refund_cards_select_sql() . " FROM orders WHERE orders.id = '" . (int) $order_id . "'");

    return is_array($row) ? $row : array();
}

/**
 * pg_order_refund_state() of one order, read from the database.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_refund_state_of($order_id): string
{
    return (string) db_value('SELECT ' . pg_order_refund_state_sql() . " FROM orders WHERE orders.id = '" . (int) $order_id . "'");
}
