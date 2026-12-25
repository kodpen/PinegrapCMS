<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order whose card nobody has charged yet. A store that takes cards
 * without a payment gateway keeps the card and charges it by hand, so such an
 * order waits for its payment as an unpaid bank transfer does: Credit/Debit
 * Card, no transaction and orders.paid_at 0. paid_at was not written for a
 * card charged by hand before this was read, so an order placed before the
 * limit (pg_card_charge_since()) is not known to be uncharged and is left as
 * it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The config_text row that keeps the limit, a Unix time. */
const PG_CARD_CHARGE_SINCE = 'card_charge_since';

/**
 * Orders placed from this moment on are judged; read once a request, as the
 * lists ask it of every row.
 *
 * @param int|null $set a limit to go on with instead of the stored one
 * @return int Unix time; 0 while none is stored, and then no order is judged
 */
function pg_card_charge_since($set = null)
{
    static $since = null;

    if ($set !== null) {
        $since = (int) $set;
    } elseif ($since === null) {
        $since = pg_schema_has('config_text')
            ? (int) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_CARD_CHARGE_SINCE) . "'")
            : 0;
    }

    return $since;
}

/**
 * Whether an order is placed late enough to be judged: at the limit or after
 * it. An order without a date yet is not, nor is any while no limit is
 * stored. pg_order_card_by_hand_sql() makes the same comparison. Pure.
 *
 * @param int $order_date orders.order_date
 * @param int $since      pg_card_charge_since()
 * @return bool
 */
function pg_card_charge_judged($order_date, $since): bool
{
    return ((int) $since > 0) && ((int) $order_date >= (int) $since);
}

/**
 * The limit the first order placed on an uncharged card writes: a minute
 * before its own date, so a second order completed at the same moment is not
 * left out. Pure.
 *
 * @param int $order_date
 * @return int
 */
function pg_card_charge_limit($order_date): int
{
    return max(0, (int) $order_date - 60);
}

/**
 * Keep the limit with the first order the checkout places on a card nobody
 * charged; every later one finds it kept. Called before the order completes,
 * so its own e-mails already read the state.
 *
 * @param int $order_date
 * @return void
 */
function pg_card_charge_open($order_date)
{
    $since = pg_card_charge_limit($order_date);

    if ((pg_card_charge_since() > 0) || ($since <= 0)) {
        return;
    }

    if (pg_config_text_claim(PG_CARD_CHARGE_SINCE, '', (string) $since)) {
        pg_card_charge_since($since);

        return;
    }

    // Another checkout wrote it in the meantime.
    pg_card_charge_since((int) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_CARD_CHARGE_SINCE) . "'"));
}

/**
 * Whether a gateway charged a checkout's card, also where it named no
 * transaction: a refusal never gets this far, so an amount to charge and the
 * answer decide. A payment still pending, one only authorized and a legacy
 * gateway set to authorize (it gives no status) took nothing yet. Pure.
 *
 * @param string $payment_method orders.payment_method
 * @param bool   $amount_due     the order had an amount to charge now
 * @param string $gateway        the payment driver, or the Payment Gateway setting; '' for none
 * @param string $payment_status the driver's answer; '' for a legacy gateway
 * @param bool   $authorize_only the Payment Gateway's transaction type is Authorize
 * @return bool
 */
function pg_order_card_was_charged($payment_method, $amount_due, $gateway, $payment_status, $authorize_only)
{
    if (((string) $payment_method !== 'Credit/Debit Card') || !$amount_due || ((string) $gateway === '')) {
        return false;
    }

    return ((string) $payment_status === 'paid') || (((string) $payment_status === '') && !$authorize_only);
}

/**
 * Whether an order's card is charged by hand, charged already or not: a card
 * order of the site's checkout that no gateway took, placed since the limit.
 * A row that lacks order_date or transaction_id cannot tell and is not one.
 *
 * @param array $order Row carrying payment_method, transaction_id, order_date
 *                     and type (absent: online)
 * @return bool
 */
function pg_order_card_by_hand(array $order): bool
{
    if (((string) ($order['payment_method'] ?? '') !== 'Credit/Debit Card')
        || !array_key_exists('transaction_id', $order)
        || (trim((string) $order['transaction_id']) !== '')
        || !isset($order['order_date'])
        || ((string) ($order['type'] ?? 'online') !== 'online')) {
        return false;
    }

    return pg_card_charge_judged($order['order_date'], pg_card_charge_since());
}

/**
 * Whether an order waits for the store to charge its card: charged by hand
 * (pg_order_card_by_hand()), paid_at still 0 and something to pay. The
 * status is the caller's to ask: a cancelled order's card was not charged
 * either.
 *
 * @param array $order Row as for pg_order_card_by_hand(), with paid_at and
 *                     total (absent: taken as owed)
 * @return bool
 */
function pg_order_card_uncharged(array $order): bool
{
    return array_key_exists('paid_at', $order) && ($order['paid_at'] !== null)
        && ((int) $order['paid_at'] === 0)
        && (!isset($order['total']) || ((int) round((float) $order['total']) > 0))
        && pg_order_card_by_hand($order);
}

/**
 * pg_order_card_by_hand() over the current orders row, as SQL.
 *
 * @param string $table the orders table's name or alias
 * @return string a condition no row meets while no limit is stored
 */
function pg_order_card_by_hand_sql($table = 'orders'): string
{
    $since = pg_card_charge_since();
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);

    return ($since > 0)
        ? "((" . $table . ".payment_method = 'Credit/Debit Card') AND (TRIM(COALESCE(" . $table . ".transaction_id, '')) = '') AND (" . $table . ".type = 'online') AND (" . $table . ".order_date >= " . $since . '))'
        : '(1 = 0)';
}

/**
 * pg_order_card_uncharged() over the current orders row, as SQL. For a site
 * whose orders have paid_at.
 *
 * @param string $table the orders table's name or alias
 * @return string a condition no row meets while no limit is stored
 */
function pg_order_card_uncharged_sql($table = 'orders'): string
{
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);

    return (pg_card_charge_since() > 0)
        ? '(' . pg_order_card_by_hand_sql($table) . ' AND (' . $table . '.paid_at = 0) AND (' . $table . '.total > 0))'
        : '(1 = 0)';
}

/**
 * What the order screens call it.
 *
 * @return string
 */
function pg_order_card_uncharged_label(): string
{
    return lang('Card to be charged');
}

/**
 * The placed card orders of the site's checkout that carry neither a card
 * nor a payment: no card type or number, no payment id or authorization, no
 * recorded payment, and something to pay. A marketplace's order and one
 * entered by the store have another type; an order paid by bank transfer or
 * at the door has another method, one covered by gift cards or store credit
 * nothing left to pay; a test payment has its id as a live one has. Pure.
 *
 * @param bool $paid_known orders.paid_at exists
 * @return string a condition on the orders table
 */
function pg_card_orders_bare_sql($paid_known): string
{
    return "(orders.payment_method = 'Credit/Debit Card') AND (orders.status IN ('complete', 'exported')) AND (orders.type = 'online') AND (orders.total > 0)"
        . " AND (orders.card_type = '') AND (orders.card_number = '') AND (COALESCE(orders.transaction_id, '') = '') AND (orders.authorization_code = '')"
        . ($paid_known ? ' AND (orders.paid_at = 0)' : '');
}

/**
 * How many such orders there are, and the newest five.
 *
 * @return array|null count, orders (id and number, newest first); null for none
 */
function pg_card_orders_bare()
{
    $where = pg_card_orders_bare_sql(pg_schema_has('orders', 'paid_at'));
    $count = (int) db_value('SELECT COUNT(*) FROM orders WHERE ' . $where);

    if ($count === 0) {
        return null;
    }

    $orders = array();

    foreach ((array) db_items('SELECT orders.id, orders.order_number FROM orders WHERE ' . $where . ' ORDER BY orders.id DESC LIMIT 5') as $row) {
        $orders[] = array('id' => (int) $row['id'], 'number' => (string) $row['order_number']);
    }

    return array('count' => $count, 'orders' => $orders);
}

/**
 * What System Status and the maintenance scan say of them: only what is seen
 * on the orders, not why. Pure over lang().
 *
 * @param array $bare pg_card_orders_bare()
 * @return string
 */
function pg_card_orders_bare_text(array $bare): string
{
    $numbers = implode(', ', array_column($bare['orders'], 'number'));

    if ((int) $bare['count'] === 1) {
        return lang(array('string' => '1 card order carries neither a card nor a payment: {var:1}.', 'vars' => array($numbers)));
    }

    return lang(array(
        'string' => ((int) $bare['count'] > count($bare['orders']))
            ? '{var:1} card orders carry neither a card nor a payment. The newest are {var:2}.'
            : '{var:1} card orders carry neither a card nor a payment: {var:2}.',
        'vars' => array(pg_format_number((int) $bare['count'], 0), $numbers),
    ));
}
