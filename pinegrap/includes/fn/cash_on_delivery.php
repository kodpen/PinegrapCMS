<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cash on delivery: the one rule that says which order is collected on
 * delivery. The checkout has no payment method of its own for it, so an
 * order is cash on delivery when it is an Offline Payment order not put on
 * the ERP account while the SMS Messages card's cod_code event is switched
 * on. The texted confirmation code (includes/fn/sms_codes.php), the
 * Operations Desk's To ship lane (includes/dashboard/widgets/widget_9.php)
 * and the Geliver label's collection (includes/fn/shipment_labels.php) all
 * read it here.
 *
 * The event's stored switch is read, never the SMS provider's readiness: a
 * provider that goes down must not turn waiting cash-on-delivery orders into
 * bank transfers. Nothing is written on the order, so switching the event
 * changes how orders already waiting read.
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
 * Whether the SMS Messages card's cod_code event is switched on, as stored.
 *
 * @param array|null $settings pg_sms_message_settings(), read when null
 * @return bool
 */
function pg_cod_event_on($settings = null)
{
    if ($settings === null) {
        $settings = function_exists('pg_sms_message_settings') ? pg_sms_message_settings() : array();
    }

    return is_array($settings) && !empty($settings['cod_code']['on']);
}

/**
 * Whether an order is cash on delivery (pure): an Offline Payment order not
 * put on the ERP account, while the event is on.
 *
 * @param string   $payment_method orders.payment_method, or the checkout's
 *                                 choice ('On Account' is never one)
 * @param bool|int $on_account     orders.erp_on_account, or the checkout's
 *                                 choice of the account
 * @param bool     $event_on       pg_cod_event_on()
 * @return bool
 */
function pg_order_is_cod($payment_method, $on_account, $event_on)
{
    return (bool) $event_on && !(bool) (int) $on_account && ((string) $payment_method === 'Offline Payment');
}

/**
 * pg_order_is_cod() as a SQL condition over an orders row.
 *
 * @param bool   $event_on         pg_cod_event_on()
 * @param bool   $on_account_known orders.erp_on_account exists (before
 *                                 2026.4.10 no order is on the account)
 * @param string $table            the orders table's name or alias
 * @return string
 */
function pg_order_is_cod_sql($event_on, $on_account_known, $table = 'orders')
{
    if (!$event_on) {
        return '(0 = 1)';
    }

    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);
    $offline = $table . ".payment_method = 'Offline Payment'";

    return $on_account_known ? '((' . $offline . ') AND (' . $table . '.erp_on_account = 0))' : '(' . $offline . ')';
}

/**
 * What is left to collect of an order, in minor units (pure): its total
 * until its payment is marked (paid_at), plus the part its gift cards left
 * unpaid (gift_card_short); never below 0. orders.total is already net of
 * gift cards and store credit.
 *
 * @param array $order total, paid_at, gift_card_short (absent: 0)
 * @return int
 */
function pg_order_cod_remainder($order)
{
    $read = function ($name) use ($order) {
        return (is_array($order) && isset($order[$name]) && is_numeric($order[$name])) ? (int) round((float) $order[$name]) : 0;
    };

    $owed = (($read('paid_at') > 0) ? 0 : $read('total')) + max(0, $read('gift_card_short'));

    return max(0, $owed);
}

/**
 * The status label of an unpaid Offline Payment order, as the order screen
 * and the printed order both show it: "Payment on delivery" for a
 * cash-on-delivery order, "Awaiting bank transfer" for any other. Payment
 * is still awaited either way; only the words differ.
 *
 * @param array     $order    payment_method, erp_on_account
 * @param bool|null $event_on pg_cod_event_on(), read when null
 * @return string
 */
function pg_order_offline_unpaid_label($order, $event_on = null)
{
    if ($event_on === null) {
        $event_on = pg_cod_event_on();
    }

    $order = is_array($order) ? $order : array();

    return pg_order_is_cod($order['payment_method'] ?? '', $order['erp_on_account'] ?? 0, $event_on)
        ? lang('Payment on delivery')
        : lang('Awaiting bank transfer');
}
