<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cash on delivery: the one rule that says which order is collected on
 * delivery. The checkout has no payment method of its own for it, so an
 * order is cash on delivery when it is an Offline Payment order that hands
 * goods over, not put on the ERP account, while the SMS Messages card's cod_code
 * event is switched on. The texted confirmation code (includes/fn/sms_codes.php), the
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

// How far back an address is looked for: order_date is indexed, paid_at
// is not.
if (!defined('PG_PICK_WAITING_DAYS')) {
    define('PG_PICK_WAITING_DAYS', 90);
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
 * Whether an order is cash on delivery (pure): an Offline Payment order that
 * hands goods over, not put on the ERP account, while the event is on. Nobody
 * comes to the door for a download or a ticket: such an order waits for a
 * bank transfer.
 *
 * @param string   $payment_method orders.payment_method, or the checkout's
 *                                 choice ('On Account' is never one)
 * @param bool|int $on_account     orders.erp_on_account, or the checkout's
 *                                 choice of the account
 * @param bool     $event_on       pg_cod_event_on()
 * @param bool|int $hands_over     pg_order_hands_over()
 * @return bool
 */
function pg_order_is_cod($payment_method, $on_account, $event_on, $hands_over)
{
    return (bool) $event_on && (bool) (int) $hands_over && !(bool) (int) $on_account && ((string) $payment_method === 'Offline Payment');
}

/**
 * The condition that an order hands goods over, at a door or at a counter:
 * one of its lines goes to a recipient, a pickup place included. A shop with
 * shipping switched off has no recipients, so there the product decides
 * (pg_return_counter_goods_sql()). A line saved for later is not of the
 * order.
 *
 * @param string     $table       the orders table's name or alias
 * @param bool|null  $shipping_on ECOMMERCE_SHIPPING, read when null
 * @param array|null $columns     see pg_return_counter_goods_sql()
 * @return string SQL
 */
function pg_order_hands_over_sql($table = 'orders', $shipping_on = null, $columns = null)
{
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);
    $shipping_on = ($shipping_on === null) ? (!defined('ECOMMERCE_SHIPPING') || (ECOMMERCE_SHIPPING == true)) : (bool) $shipping_on;
    $lines = 'EXISTS (SELECT 1 FROM order_items AS handed';

    if ($shipping_on) {
        return $lines . ' WHERE (handed.order_id = ' . $table . '.id) AND (handed.ship_to_id > 0)' . pg_order_item_active_sql('handed') . ')';
    }

    return $lines . ' LEFT JOIN products AS handed_product ON handed_product.id = handed.product_id WHERE (handed.order_id = ' . $table . '.id)'
        . ' AND ((handed.ship_to_id > 0) OR ' . pg_return_counter_goods_sql(false, 'handed_product', $columns) . ')'
        . pg_order_item_active_sql('handed') . ')';
}

/**
 * Whether an order, or a cart, hands goods over (pg_order_hands_over_sql()).
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_hands_over($order_id)
{
    return ((int) $order_id > 0)
        && ((int) db_value("SELECT COUNT(*) FROM orders WHERE (orders.id = '" . (int) $order_id . "') AND " . pg_order_hands_over_sql()) > 0);
}

/**
 * pg_order_is_cod() of an orders row. Its lines are asked for only where the
 * rest of the rule holds, and not when the row says it itself ('hands_over').
 *
 * @param array     $order    id, payment_method, erp_on_account; hands_over
 * @param bool|null $event_on pg_cod_event_on(), read when null
 * @return bool
 */
function pg_order_row_is_cod($order, $event_on = null)
{
    $order = is_array($order) ? $order : array();
    $event_on = ($event_on === null) ? pg_cod_event_on() : (bool) $event_on;

    return pg_order_is_cod($order['payment_method'] ?? '', $order['erp_on_account'] ?? 0, $event_on, true)
        && (bool) (int) ($order['hands_over'] ?? pg_order_hands_over((int) ($order['id'] ?? 0)));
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

    return '((' . $table . ".payment_method = 'Offline Payment')"
        . ($on_account_known ? ' AND (' . $table . '.erp_on_account = 0)' : '')
        . ' AND ' . pg_order_hands_over_sql($table) . ')';
}

/**
 * How many days an order that was sent is waited for: as long as a carrier is
 * asked about a parcel. Later no delivery is recorded by itself.
 *
 * @return int
 */
function pg_order_cod_sent_days()
{
    // The module is loaded where it is needed, not with every request.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_tracking.php');

    return PG_SHIPMENT_TRACKING_DAYS;
}

/**
 * The first moment a wait of this many days that still lasts on a day can have
 * begun at: a wait that began on day 0 lasts through day $days. Pure.
 *
 * @param string $day  Y-m-d
 * @param int    $days
 * @return int unix time
 */
function pg_order_cod_wait_since($day, $days)
{
    return pg_calendar_days_later(-(int) $days, (int) strtotime($day . ' 00:00:00'));
}

/**
 * Whether a cash-on-delivery order that is not paid is still on its way, so
 * its invoice is not overdue whatever its due date (pure): the money is asked
 * for at the door. A shop that records no delivery would never see such an
 * invoice as overdue, so the wait ends: for an order not sent, after the days
 * the pick waves and Pack wait for it, from the day it was placed; for one
 * that was sent, after the days a carrier is asked about a parcel, from the
 * day the last parcel left. A parcel that came back is not delivered.
 *
 * @param int       $order_date unix time
 * @param int       $sent_at    unix time the last parcel was sent, 0 for none
 * @param bool|int  $delivered  delivered at every address
 * @param bool|int  $cancelled
 * @param string    $day        Y-m-d
 * @return bool
 */
function pg_order_cod_on_road($order_date, $sent_at, $delivered, $cancelled, $day)
{
    if ((bool) (int) $delivered || (bool) (int) $cancelled) {
        return false;
    }

    return ((int) $sent_at > 0)
        ? ((int) $sent_at >= pg_order_cod_wait_since($day, pg_order_cod_sent_days()))
        : ((int) $order_date >= pg_order_cod_wait_since($day, PG_PICK_WAITING_DAYS));
}

/**
 * pg_order_cod_on_road() as a condition over an invoice: its order is cash on
 * delivery, not paid and still on its way. Delivered is an order announced as
 * delivered (pg_delivery_told_order_sql()), whatever is sent on it since, and
 * what the orders list calls delivered (pg_order_list_quick_sql()). An
 * invoice of several orders is never on its way: they are on the customer's
 * account, none is paid at the door.
 *
 * @param string    $invoice  the erp_invoices alias
 * @param string    $day      Y-m-d
 * @param bool|null $cod_on   pg_cod_event_on(), read when null
 * @param array     $known    the columns there: paid_at, on_account, status,
 *                            shipped, refunds, told; each asked of the schema
 *                            when absent
 * @return string SQL; '' when no order can be cash on delivery
 */
function pg_order_cod_on_road_sql($invoice, $day, $cod_on = null, $known = array())
{
    $cod_on = ($cod_on === null) ? pg_cod_event_on() : (bool) $cod_on;

    if (!$cod_on || !($known['paid_at'] ?? pg_schema_has('orders', 'paid_at'))) {
        return '';
    }

    $invoice = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $invoice);
    $day = (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $day) === 1) ? (string) $day : date('Y-m-d');
    $status = $known['status'] ?? pg_schema_has('shipping_tracking_numbers', 'status');
    $waits = "(orders.order_date >= '" . pg_order_cod_wait_since($day, PG_PICK_WAITING_DAYS) . "')";

    if ($known['shipped'] ?? pg_schema_has('shipping_tracking_numbers', 'shipped_at')) {
        $sent = "EXISTS (SELECT 1 FROM shipping_tracking_numbers AS sent WHERE (sent.order_id = orders.id) AND (TRIM(sent.number) <> '') AND (sent.shipped_at ";
        $waits = '(' . $sent . ">= '" . pg_order_cod_wait_since($day, pg_order_cod_sent_days()) . "')) OR (NOT " . $sent . '> 0)) AND ' . $waits . '))';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

    return 'EXISTS (SELECT 1 FROM orders WHERE (orders.id = ' . $invoice . ".order_id) AND (orders.paid_at = 0)"
        . " AND (orders.status IN ('complete', 'exported')) AND " . $waits
        . ' AND ' . pg_order_is_cod_sql(true, $known['on_account'] ?? pg_schema_has('orders', 'erp_on_account'))
        . ' AND (' . pg_delivery_told_order_sql($known['told'] ?? null) . ' = 0)'
        . ' AND NOT ' . pg_order_list_quick_sql('delivered', $day, true, $status, false, true, true, $known['refunds'] ?? null) . ')';
}

/**
 * From which day the money of cash-on-delivery orders is owed: the day the
 * order was announced as delivered, which a parcel sent later does not move;
 * without that time the day its last parcel was delivered, or, with no
 * delivery recorded, the last day pg_order_cod_on_road() waits for one.
 *
 * @param array $order_ids
 * @return array order id => Y-m-d; other orders are left out
 */
function pg_order_cod_owed_from($order_ids)
{
    $ids = array_unique(array_filter(array_map('intval', (array) $order_ids)));

    if (!$ids || !pg_cod_event_on() || !pg_schema_has('shipping_tracking_numbers', 'delivered_at')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

    $from = array();

    foreach ((array) db_items("SELECT orders.id, orders.order_date,
            " . pg_delivery_told_order_sql() . " AS told,
            IF(" . pg_order_list_quick_sql('delivered', date('Y-m-d'), true, true, false, true, true) . ", 1, 0) AS delivered,
            (SELECT MAX(parcel.delivered_at) FROM shipping_tracking_numbers AS parcel WHERE parcel.order_id = orders.id) AS delivered_at,
            (SELECT MAX(sent.shipped_at) FROM shipping_tracking_numbers AS sent WHERE sent.order_id = orders.id AND TRIM(sent.number) <> '') AS sent_at
        FROM orders
        WHERE orders.id IN (" . implode(',', $ids) . ") AND " . pg_order_is_cod_sql(true, pg_schema_has('orders', 'erp_on_account'))) as $order) {
        $from[(int) $order['id']] = pg_order_cod_owed_day($order['order_date'], $order['sent_at'],
            ((int) $order['told'] > 0) ? 1 : $order['delivered'], (int) $order['told'] ?: $order['delivered_at']);
    }

    return $from;
}

/**
 * pg_order_cod_owed_from() of one order. Pure.
 *
 * @param int $order_date   unix time
 * @param int $sent_at      unix time the last parcel was sent, 0 for none
 * @param int $delivered    1 when the order was delivered
 * @param int $delivered_at unix time of that delivery, 0 when not known
 * @return string Y-m-d
 */
function pg_order_cod_owed_day($order_date, $sent_at, $delivered, $delivered_at)
{
    if (((int) $delivered === 1) && ((int) $delivered_at > 0)) {
        return date('Y-m-d', (int) $delivered_at);
    }

    return date('Y-m-d', ((int) $sent_at > 0)
        ? pg_calendar_days_later(pg_order_cod_sent_days(), (int) $sent_at)
        : pg_calendar_days_later(PG_PICK_WAITING_DAYS, (int) $order_date));
}

/**
 * What is left to collect of an order, in minor units: its total
 * until its payment is marked (paid_at), plus the part its gift cards left
 * unpaid, while it is asked for (pg_order_short_asked()), less what was received on its ERP invoice while
 * the payment is not marked (pg_order_erp_received()) and less what went back
 * on its return invoices (pg_order_erp_returned()); never below 0.
 * orders.total is already net of gift cards and store credit.
 *
 * @param array $order id, total, paid_at, gift_card_short, received, returned
 *                     (the last two absent: 0)
 * @return int
 */
function pg_order_cod_remainder($order)
{
    $read = function ($name) use ($order) {
        return (is_array($order) && isset($order[$name]) && is_numeric($order[$name])) ? (int) round((float) $order[$name]) : 0;
    };

    $short = max(0, $read('gift_card_short'));

    if ($short > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
        $short = pg_order_short_asked(array('id' => $read('id'), 'gift_card_short' => $short));
    }

    // Marked paid: the receipts are that payment, not the gift cards' part.
    $owed = ($read('paid_at') > 0) ? $short : ($read('total') + $short - max(0, $read('received')) - max(0, $read('returned')));

    return max(0, $owed);
}

/**
 * What the buyer of an order still has to pay, in minor units of the order's
 * currency: what is left of it (pg_order_cod_remainder()) while it waits for
 * its payment (pg_order_awaiting_payment()), the difference alone for an
 * exchange order; 0 once paid, cancelled or not placed. A transfer that came
 * in part and of which a refund gave back leaves nothing to pay, as on View
 * Order (pg_order_part_payment()).
 *
 * @param array $order the orders row with its id; received and returned are
 *                     read when absent
 * @return int
 */
function pg_order_amount_due(array $order)
{
    if (!pg_order_awaiting_payment($order)) {
        return 0;
    }

    if ((int) ($order['paid_at'] ?? 0) <= 0) {
        $id = (int) ($order['id'] ?? 0);
        $order += array('received' => null, 'returned' => null);
        $order['received'] = $order['received'] ?? pg_order_erp_received($id);
        $order['returned'] = $order['returned'] ?? pg_order_erp_returned($id);
        $refunded = (int) ($order['refunded_amount'] ?? 0);

        if (($refunded > 0) && ($refunded <= (int) $order['received'])) {
            return 0;
        }
    }

    return pg_order_cod_remainder($order);
}

/**
 * pg_order_amount_due() as SQL over the query's orders row. The invoice and
 * the lines are read for an order that waits for money alone.
 *
 * @return string SQL, '0' where the site does not record payments
 */
function pg_order_amount_due_sql()
{
    if (!pg_schema_has('orders', 'paid_at')) {
        return '0';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $short = pg_order_gift_card_short_ready() ? 'CAST(' . pg_order_short_asked_sql('orders') . ' AS SIGNED)' : '0';
    $received = pg_order_erp_received_ready() ? pg_order_erp_received_amount_sql() : '0';
    $returned = (pg_schema_has('orders', 'erp_invoice_id') && pg_schema_has('erp_invoices', 'parent_invoice_id')) ? pg_order_erp_returned_amount_sql() : '0';
    $left = 'CAST(orders.total AS SIGNED) + ' . $short . ' - ' . $received . ' - ' . $returned;

    return "(CASE WHEN NOT COALESCE(" . pg_order_list_quick_sql('awaiting_payment', '', true, false) . ", 0) THEN 0
        WHEN orders.paid_at > 0 THEN " . $short
        . ((($received !== '0') && pg_schema_has('orders', 'refunded_amount')) ? "
        WHEN orders.refunded_amount > 0 AND orders.refunded_amount <= " . $received . " THEN 0" : '') . "
        WHEN " . $left . " > 0 THEN " . $left . " ELSE 0 END)";
}

/**
 * The money received on the ERP invoice of the query's orders row, in minor
 * units of the order's currency (the invoice is in it): its settlements
 * except the gift card's own, which orders.total has off already. A part of
 * the money of an invoice of several orders belongs to none of them: nothing
 * came for the order until that invoice is paid, then its own total, less
 * what went back of it before the payment where the invoice was closed with
 * less money: goods given back later had been paid for. Pure.
 *
 * @return string a scalar expression in parentheses
 */
function pg_order_erp_received_amount_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    $settled = pg_order_erp_settled_amount_sql();

    if (!erp_invoice_line_orders_ready()) {
        return $settled;
    }

    // An order all of whose lines went back is not marked paid with the invoice.
    $before = pg_order_erp_returned_amount_sql('orders', '((orders.paid_at = 0) OR (erp_invoices.created_at <= orders.paid_at))');

    return "(CASE WHEN " . erp_order_shares_invoice_sql() . " THEN COALESCE((SELECT CASE
            WHEN own_bill.paid_total >= own_bill.grand_total THEN CAST(orders.total AS SIGNED)
            WHEN orders.total > " . $before . " THEN CAST(orders.total AS SIGNED) - " . $before . "
            ELSE 0 END
            FROM erp_invoices own_bill WHERE (own_bill.id = orders.erp_invoice_id) AND (own_bill.status = 'paid')), 0)
        ELSE " . $settled . " END)";
}

/**
 * What is settled on the invoice of the query's orders row but the gift
 * card's part, whichever orders the invoice stands for. Pure.
 *
 * @return string a scalar subquery
 */
function pg_order_erp_settled_amount_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    return pg_erp_settled_sql("(e.invoice_id = orders.erp_invoice_id) AND (orders.erp_invoice_id > 0)
        AND EXISTS (SELECT 1 FROM erp_account_transactions WHERE (erp_account_transactions.id = e.account_txn_id) AND (erp_account_transactions.doc_type <> 'gift_card'))");
}

/**
 * pg_order_erp_received_amount_sql() of one order. Pure.
 *
 * @param int $order_id
 * @return string SQL
 */
function pg_order_erp_received_sql($order_id)
{
    return "SELECT " . pg_order_erp_received_amount_sql() . " FROM orders WHERE orders.id = '" . (int) $order_id . "'";
}

/**
 * Whether this site has the ERP's tables that say what was received.
 *
 * @return bool
 */
function pg_order_erp_received_ready()
{
    return pg_schema_has('orders', 'erp_invoice_id') && pg_schema_has('erp_settlements', 'account_txn_id') && pg_schema_has('erp_account_transactions', 'doc_type');
}

/**
 * pg_order_erp_received_sql() read; 0 on a site without the ERP's tables.
 *
 * @param int $order_id
 * @return int
 */
function pg_order_erp_received($order_id)
{
    if (!pg_order_erp_received_ready()) {
        return 0;
    }

    return (int) db_value(pg_order_erp_received_sql($order_id));
}

/**
 * What went back on the return invoices of the ERP invoice of the query's
 * orders row, in minor units of the order's currency; a cancelled return is
 * left out. The invoice asks for that much less
 * (erp_invoice_returned_total()). A return of an invoice of several orders has
 * no order on its header either: there the returned lines that name this
 * order count. Pure.
 *
 * @param string $table the orders table's name or alias
 * @param string $only  a further condition over erp_invoices, '' for all
 * @return string a scalar subquery
 */
function pg_order_erp_returned_amount_sql($table = 'orders', $only = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    $returns = "(erp_invoices.parent_invoice_id = " . $table . ".erp_invoice_id) AND (" . $table . ".erp_invoice_id > 0)
            AND (erp_invoices.doc_type = 'return') AND (erp_invoices.status <> 'cancelled')" . (($only === '') ? '' : ' AND ' . $only);
    $whole = "(SELECT COALESCE(SUM(erp_invoices.grand_total), 0)
        FROM erp_invoices
        WHERE " . $returns . ")";

    if (!erp_invoice_line_orders_ready()) {
        return $whole;
    }

    return "(CASE WHEN " . erp_order_shares_invoice_sql($table) . " THEN (SELECT COALESCE(SUM(" . erp_invoice_line_payable_sql('returned_line') . "), 0)
        FROM erp_invoices
        INNER JOIN erp_invoice_items returned_line ON returned_line.invoice_id = erp_invoices.id
        WHERE " . $returns . " AND (returned_line.order_id = " . $table . ".id))
        ELSE " . $whole . " END)";
}

/**
 * pg_order_erp_returned_amount_sql() of one order. Pure.
 *
 * @param int $order_id
 * @return string SQL
 */
function pg_order_erp_returned_sql($order_id)
{
    return "SELECT " . pg_order_erp_returned_amount_sql() . " FROM orders WHERE orders.id = '" . (int) $order_id . "'";
}

/**
 * pg_order_erp_returned_sql() read; 0 on a site without the ERP's tables.
 *
 * @param int $order_id
 * @return int
 */
function pg_order_erp_returned($order_id)
{
    if (!pg_schema_has('orders', 'erp_invoice_id') || !pg_schema_has('erp_invoices', 'parent_invoice_id')) {
        return 0;
    }

    return (int) db_value(pg_order_erp_returned_sql($order_id));
}

/**
 * Whether an order is the deposit of a booking, as a SQL condition over an
 * orders row; '' where no booking takes a deposit. Pure when $ready is given.
 *
 * @param bool|null $ready pg_booking_deposit_ready(), read when null
 * @return string
 */
function pg_order_booking_deposit_sql($ready = null)
{
    $ready = ($ready === null) ? (function_exists('pg_booking_deposit_ready') && pg_booking_deposit_ready()) : (bool) $ready;

    return $ready ? 'EXISTS (SELECT 1 FROM bookings WHERE bookings.order_id = orders.id)' : '';
}

/**
 * Whether an unpaid Offline Payment order is a booking's deposit, which is
 * paid at the counter on arrival. Asked of the database only when the row
 * does not say it itself ('booking_deposit').
 *
 * @param array $order id, payment_method, erp_on_account; booking_deposit
 * @return bool
 */
function pg_order_paid_on_arrival($order)
{
    if (((string) ($order['payment_method'] ?? '') !== 'Offline Payment') || !empty($order['erp_on_account'])) {
        return false;
    }

    if (isset($order['booking_deposit'])) {
        return (bool) (int) $order['booking_deposit'];
    }

    $sql = ((int) ($order['id'] ?? 0) > 0) ? pg_order_booking_deposit_sql() : '';

    return ($sql !== '') && ((int) db_value("SELECT COUNT(*) FROM orders WHERE (orders.id = '" . (int) $order['id'] . "') AND " . $sql) > 0);
}

/**
 * How the money of a cancelled order goes back, as pg_order_refund_instruction()
 * takes it: orders.payment_method, or '' for a booking's deposit, which was
 * taken at the counter and is handed back there, as a counter sale's is.
 *
 * @param array $order as pg_order_paid_on_arrival() takes it
 * @return string
 */
function pg_order_refund_way(array $order)
{
    return pg_order_paid_on_arrival($order) ? '' : (string) ($order['payment_method'] ?? '');
}

/**
 * The status label of an unpaid Offline Payment order, as the order screen
 * and the printed order both show it: "Payment on arrival" for a booking's
 * deposit, "Payment on delivery" for a cash-on-delivery order, "Awaiting bank
 * transfer" for any other. Payment is still awaited; only the words differ.
 *
 * @param array     $order    as pg_order_row_is_cod() takes it
 * @param bool|null $event_on pg_cod_event_on(), read when null
 * @return string
 */
function pg_order_offline_unpaid_label($order, $event_on = null)
{
    if (pg_order_paid_on_arrival($order)) {
        return lang('Payment on arrival');
    }

    return pg_order_row_is_cod($order, $event_on)
        ? lang('Payment on delivery')
        : lang('Awaiting bank transfer');
}
