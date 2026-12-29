<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Orders card: the last three orders with their number, customer, state
 * and amount, from the query dashboard widget 8 lists
 * (pg_dashboard_recent_orders()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * One order as a card row. The state is written out beside its tone, so the
 * colour never carries it alone. An order with nothing to ship ('ships'
 * false: downloads, services) has no shipping state. The amount is in the
 * currency the order was charged in, never the base symbol on another
 * currency's figure. Pure.
 *
 * @param array $order    a pg_dashboard_recent_orders() row, with
 *                        charged_currency and ships when known
 * @param bool  $shipping shipping is on
 * @param array $symbols  currency code => symbol (currencies), read only
 *                        when an order is in another currency than the base
 * @return array text, number, note, tone, amount, url, when
 */
function pg_dashboard_v2_order_row($order, $shipping, $symbols = array())
{
    if ((string) $order['status'] === 'cancelled') {
        $note = lang('Canceled');
        $tone = 'bad';
    } elseif (!$shipping || (isset($order['ships']) && !$order['ships'])) {
        $note = '';
        $tone = '';
    } elseif (!empty($order['shipped'])) {
        $note = lang('Shipped');
        $tone = 'good';
    } elseif (!empty($order['part_shipped'])) {
        $note = lang('Partially shipped');
        $tone = 'warn';
    } else {
        $note = lang('Not shipped yet');
        $tone = 'warn';
    }

    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $code = pg_order_amount_currency($order, $base);

    if ($code === pg_order_currency_code($base)) {
        $amount = pg_dashboard_v2_money($order['total']);
    } else {
        $parts = pg_order_money_parts($code, $base, '', (array) $symbols);
        $amount = pg_money_text(round((float) $order['total']) / 100, $parts['symbol'], $parts['suffix'], $parts['code']);
    }

    return array(
        'text'   => (string) $order['name'],
        'number' => (string) $order['order_number'],
        'note'   => $note,
        'tone'   => $tone,
        'amount' => $amount,
        'url'    => 'view_order.php?id=' . (int) $order['id'],
        'when'   => get_relative_time(array('timestamp' => (int) $order['timestamp'], 'format' => 'plain_text')),
    );
}

/**
 * Where the card's "See all" goes: a fresh view of the orders list (it keeps
 * its last filters in the session, so a filter another link left there
 * would hide orders the card lists) with every type of order, the cancelled
 * ones too. Pure.
 *
 * @return string
 */
function pg_dashboard_v2_orders_url()
{
    return 'view_orders.php?reset=true&status=placed&type=any';
}

/**
 * The currency each order was charged in, by order id: '' for one kept in
 * the base currency, nothing before the markets' columns exist.
 *
 * @param array $ids order ids
 * @return array id => currency code
 */
function pg_dashboard_v2_order_currencies($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    if (!$ids || !pg_order_charged_ready()) {
        return array();
    }

    $codes = array();

    foreach ((array) db_items("SELECT id, charged_currency FROM orders WHERE id IN (" . implode(', ', $ids) . ")") as $row) {
        $codes[(int) $row['id']] = (string) $row['charged_currency'];
    }

    return $codes;
}

/**
 * Which orders hold a line to ship, by order id. order_items.ship_to_id is
 * the shippable marker add_order_item() writes (0 for a download or a
 * service), as the Operations Desk reads it.
 *
 * @param array $ids order ids
 * @return array id => true
 */
function pg_dashboard_v2_orders_shipping($ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));

    if (!$ids) {
        return array();
    }

    $ships = array();

    foreach ((array) db_items("SELECT DISTINCT order_id FROM order_items WHERE order_id IN (" . implode(', ', $ids) . ") AND ship_to_id > 0") as $row) {
        $ships[(int) $row['order_id']] = true;
    }

    return $ships;
}

function pg_dashboard_v2_card_orders($user, $period, $compare)
{
    if (!pg_dashboard_v2_gate('shop', $user)) {
        return array('status' => 'denied');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_8.php');

    $shipping = defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true);
    $rows = array();
    $orders = pg_dashboard_recent_orders(3);
    $ids = array_column($orders, 'id');
    $codes = pg_dashboard_v2_order_currencies($ids);
    $ships = $shipping ? pg_dashboard_v2_orders_shipping($ids) : array();
    $symbols = array();

    if (array_filter($codes, function ($code) {
        return pg_order_currency_code($code) !== pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    })) {
        foreach ((array) db_items("SELECT code, symbol FROM currencies") as $currency) {
            $symbols[pg_order_currency_code($currency['code'])] = (string) $currency['symbol'];
        }
    }

    foreach ($orders as $order) {
        $order['charged_currency'] = $codes[(int) $order['id']] ?? '';
        $order['ships'] = isset($ships[(int) $order['id']]);
        $rows[] = pg_dashboard_v2_order_row($order, $shipping, $symbols);
    }

    return array('status' => 'success', 'data' => array(
        'rows'  => $rows,
        'empty' => empty($rows) ? lang('No orders yet.') : '',
        'url'   => pg_dashboard_v2_orders_url(),
    ));
}
