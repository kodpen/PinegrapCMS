<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one sales invoice for several orders of one account.
 *
 * A customer who buys on account through the month gets one paper for it. The
 * orders stand on it by day, then by number, each with its own lines and
 * charges as its own invoice would hold them (erp_order_invoice_build()), and
 * every line names its order (invoice_orders.php). There is one number, one
 * issue day, one due day and one movement on the account. The orders took
 * their goods out of stock, so the invoice moves none.
 *
 * Only orders on which nothing was received yet may stand on one: money that
 * belongs to a single order has no place on a paper they share.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

/** The most orders one invoice may stand for. */
define('ERP_INVOICE_ORDERS_MAX', 50);

/** How long the locks of all the orders together are waited for, in seconds. */
define('ERP_INVOICE_ORDERS_WAIT', 10);

/**
 * The orders asked for, each once, in the order their locks are taken. Pure.
 *
 * @param array $order_ids
 * @return int[]  Ascending
 */
function erp_invoice_order_ids($order_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $order_ids), function ($id) {
        return $id > 0;
    })));
    sort($ids, SORT_NUMERIC);

    return $ids;
}

/**
 * Why this many orders cannot stand on one invoice. Pure.
 *
 * @param int $count
 * @return string  A key of erp_notice_key(), '' when they can
 */
function erp_invoice_order_count_refusal($count)
{
    if ((int) $count < 2) {
        return erp_notice_key('orders_too_few');
    }

    return ((int) $count > ERP_INVOICE_ORDERS_MAX) ? erp_notice_key('orders_too_many', array(ERP_INVOICE_ORDERS_MAX)) : '';
}

/**
 * Whether anything was received on an order: a payment, a gift card, store
 * credit, or money that has gone back since. Pure.
 *
 * @param array $order  orders row
 * @param array $read   gift_card (what the cards gave), return_paid (what a return paid of it),
 *                      store_credit (what it gave as store credit), receipt (the ERP has a receipt for it)
 * @return bool
 */
function erp_invoice_order_money_in($order, $read)
{
    return (erp_order_payment_date($order) !== '0000-00-00')
        || ((int) ($order['gift_card_discount'] ?? 0) > 0)
        || ((int) ($order['refunded_amount'] ?? 0) > 0)
        || ((int) ($read['gift_card'] ?? 0) > 0)
        || ((int) ($read['return_paid'] ?? 0) > 0)
        || ((int) ($read['store_credit'] ?? 0) > 0)
        || !empty($read['receipt']);
}

/**
 * What decides whether an order may stand on an invoice with others.
 *
 * @param int        $order_id
 * @param array|null $order  orders row, null when there is none
 * @return array  order_id, order_number, found, day, status, type, invoiced, outside, on_account,
 *                received, account_id, currency, prices_include_tax
 */
function erp_invoice_order_facts($order_id, $order)
{
    $order_id = (int) $order_id;

    if (!is_array($order)) {
        return array('order_id' => $order_id, 'order_number' => 0, 'found' => false, 'day' => '');
    }

    return array(
        'order_id' => $order_id,
        'order_number' => (int) $order['order_number'],
        'found' => true,
        'day' => date('Y-m-d', (int) $order['order_date']),
        'status' => (string) $order['status'],
        'type' => (string) ($order['type'] ?? ''),
        'invoiced' => ((int) ($order['erp_invoice_id'] ?? 0) > 0) || (erp_invoice_for_order($order_id) > 0),
        'outside' => ((int) ($order['erp_invoiced_outside'] ?? 0) === 1),
        'on_account' => ((int) ($order['erp_on_account'] ?? 0) === 1),
        'received' => erp_invoice_order_money_in($order, array(
            'gift_card' => (int) db_value("SELECT " . pg_order_gift_card_redeemed_sql("'" . $order_id . "'")),
            'return_paid' => pg_order_return_paid($order),
            'store_credit' => erp_store_credit_refunded($order_id),
            'receipt' => erp_order_payment_has_receipt($order_id),
        )),
        'account_id' => erp_order_invoice_account_id($order),
        'currency' => erp_order_invoice_currency($order, erp_base_currency())['currency'],
        'prices_include_tax' => (int) ($order['prices_include_tax'] ?? 0),
    );
}

/**
 * Why an order may not stand on an invoice with others, whatever the others
 * are. Pure.
 *
 * @param array $facts  erp_invoice_order_facts()
 * @return string  A key of erp_notice_key(), '' when it may
 */
function erp_invoice_order_refusal($facts)
{
    if (!$facts['found']) {
        return erp_notice_key('order_missing');
    }

    if ($facts['type'] === 'local') {
        return erp_notice_key('order_counter_sale');
    }

    if ($facts['invoiced']) {
        return erp_notice_key('order_invoiced');
    }

    if (!in_array($facts['status'], erp_order_billable_statuses(), true)) {
        return erp_notice_key(($facts['status'] === 'cancelled') ? 'order_cancelled' : 'order_incomplete');
    }

    if ($facts['outside']) {
        return erp_notice_key('order_invoiced_outside');
    }

    if ($facts['received']) {
        return erp_notice_key('order_money_received');
    }

    if (!$facts['on_account']) {
        return erp_notice_key('order_not_on_account');
    }

    return ($facts['account_id'] > 0) ? '' : erp_notice_key('order_no_account');
}

/**
 * The orders that stand on one invoice together, by day and then by number,
 * and the others with their reason. The first order that may be invoiced sets
 * the account, the currency and the price mode the rest have to share. Pure.
 *
 * @param array $facts  erp_invoice_order_facts() of each order
 * @return array  order_ids, refused (rows of order_id, order_number, error_key, error), account_id, currency
 */
function erp_invoice_orders_pick($facts)
{
    usort($facts, function ($a, $b) {
        return strcmp($a['day'], $b['day']) ?: (($a['order_number'] <=> $b['order_number']) ?: ($a['order_id'] <=> $b['order_id']));
    });

    $first = null;
    $order_ids = array();
    $refused = array();

    foreach ($facts as $order) {
        $key = erp_invoice_order_refusal($order);

        if (($key === '') && ($first === null)) {
            $first = $order;
        }

        if ($key === '') {
            if ($order['account_id'] !== $first['account_id']) {
                $key = erp_notice_key('order_other_account', array($first['order_number']));
            } elseif ($order['currency'] !== $first['currency']) {
                $key = erp_notice_key('order_other_currency', array($order['currency'], $first['order_number'], $first['currency']));
            } elseif ($order['prices_include_tax'] !== $first['prices_include_tax']) {
                $key = erp_notice_key('order_other_price_mode', array($first['order_number']));
            }
        }

        if ($key === '') {
            $order_ids[] = $order['order_id'];
        } else {
            $refused[] = erp_invoice_order_refused($order, $key);
        }
    }

    return array(
        'order_ids' => $order_ids,
        'refused' => $refused,
        'account_id' => ($first !== null) ? $first['account_id'] : 0,
        'currency' => ($first !== null) ? $first['currency'] : '',
    );
}

/**
 * A refused order, as the caller names it. Pure.
 *
 * @param array  $order  order_id, order_number
 * @param string $key    erp_notice_key()
 * @return array  order_id, order_number, error_key, error
 */
function erp_invoice_order_refused($order, $key)
{
    return array(
        'order_id' => (int) $order['order_id'],
        'order_number' => (int) $order['order_number'],
        'error_key' => $key,
        'error' => erp_notice_text($key),
    );
}

/**
 * Which of these orders may stand on one invoice, read from the database.
 * Writes nothing, so a screen can ask it before it offers the step.
 *
 * @param array $order_ids
 * @return array  erp_invoice_orders_pick(), and orders (the rows of the taken ones) and items (their charged
 *                lines, erp_order_invoice_items()), both by order id
 */
function erp_invoice_orders_review($order_ids)
{
    $order_ids = erp_invoice_order_ids($order_ids);
    $orders = array();
    $items = array();
    $facts = array();

    if ($order_ids) {
        foreach ((array) db_items("SELECT * FROM orders WHERE id IN (" . implode(',', $order_ids) . ")") as $order) {
            $orders[(int) $order['id']] = $order;
        }
    }

    foreach ($order_ids as $order_id) {
        $facts[] = erp_invoice_order_facts($order_id, $orders[$order_id] ?? null);
    }

    $picked = erp_invoice_orders_pick($facts);
    $taken = array();

    foreach ($picked['order_ids'] as $order_id) {
        $sold = erp_order_invoice_items($orders[$order_id]);

        if ($sold['error_key'] !== '') {
            $picked['refused'][] = erp_invoice_order_refused(array('order_id' => $order_id, 'order_number' => $orders[$order_id]['order_number']), $sold['error_key']);
            continue;
        }

        $taken[] = $order_id;
        $items[$order_id] = $sold['items'];
    }

    return array('order_ids' => $taken, 'orders' => array_intersect_key($orders, array_flip($taken)), 'items' => $items) + $picked;
}

/**
 * The totals of the invoice: the sums of its orders'. Pure.
 *
 * @param array $totals  Each order's, as erp_order_lines() gives them
 * @return array
 */
function erp_invoice_orders_totals($totals)
{
    $sum = array_fill_keys(array('subtotal', 'discount_total', 'shipping_total', 'surcharge_total', 'gift_card_total', 'tax_total', 'grand_total'), 0);

    foreach ($totals as $order) {
        foreach ($sum as $key => $amount) {
            $sum[$key] = $amount + (int) ($order[$key] ?? 0);
        }
    }

    return $sum;
}

/**
 * The facts of the sale the header states (erp_order_sale_fields()): each only
 * where every order says the same, and empty where they differ. Pure.
 *
 * @param array $sales  Each order's erp_order_sale_fields()
 * @return array
 */
function erp_invoice_orders_sale($sales)
{
    $sale = array_shift($sales);
    $empty = array('is_internet_sale' => 0, 'web_address' => '', 'payment_method' => '', 'payment_date' => '0000-00-00',
        'shipment_date' => '0000-00-00', 'carrier_title' => '', 'carrier_vkn' => '');
    // A name is not stated without what it belongs to.
    $together = array('is_internet_sale' => 'web_address', 'web_address' => 'is_internet_sale',
        'carrier_title' => 'carrier_vkn', 'carrier_vkn' => 'carrier_title');

    foreach ($sales as $other) {
        foreach ($empty as $field => $none) {
            if ((string) $other[$field] !== (string) $sale[$field]) {
                $sale[$field] = $none;

                if (isset($together[$field])) {
                    $sale[$together[$field]] = $empty[$together[$field]];
                }
            }
        }
    }

    return $sale;
}

/**
 * Write one sales invoice for several orders of an account.
 *
 * Every order's invoicing lock is held while it is written, taken in
 * ascending id so that two people who picked the same orders wait for each
 * other and never for ever. The orders are read once the locks are held.
 *
 * An order that cannot stand on the invoice is left out and named in
 * 'refused'; the invoice is written for the rest while two or more are left.
 * An order whose lines do not come to its total refuses them all.
 *
 * @param array $order_ids  Two to ERP_INVOICE_ORDERS_MAX
 * @param array $options    created_by, series, issue_date
 * @return array ['success' => bool, 'invoice_id' => int, 'full_number' => string, 'order_ids' => int[] (the orders on
 *                it, in the order of the paper), 'refused' => rows of order_id, order_number, error_key, error,
 *                'error' => string, 'error_key' => string ('error' as the bell keeps it, or the same text)]
 */
function erp_invoice_from_orders($order_ids, $options = array())
{
    $order_ids = erp_invoice_order_ids($order_ids);
    $refusal = erp_invoice_order_count_refusal(count($order_ids));

    if (($refusal === '') && !erp_invoice_line_orders_ready()) {
        $refusal = erp_notice_key('orders_need_update');
    }

    if ($refusal !== '') {
        return erp_invoice_from_orders_failed($refusal);
    }

    $until = microtime(true) + ERP_INVOICE_ORDERS_WAIT;
    $locked = array();

    try {
        foreach ($order_ids as $order_id) {
            $lock = erp_order_invoice_lock($order_id, true, (int) ceil(max(0, $until - microtime(true))));

            if ($lock === 0) {
                $number = (int) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
                $busy = erp_notice_key('order_busy');

                return erp_invoice_from_orders_failed($busy, array(erp_invoice_order_refused(array('order_id' => $order_id, 'order_number' => $number), $busy)));
            }

            if ($lock === 1) {
                $locked[] = $order_id;
            }
        }

        return erp_invoice_from_orders_locked($order_ids, $options);
    } finally {
        foreach ($locked as $held) {
            erp_order_invoice_lock($held, false);
        }
    }
}

/**
 * What erp_invoice_from_orders() answers when it wrote nothing. Pure.
 *
 * @param string $reason   A key (erp_notice_key()), or a text that has none
 * @param array  $refused  erp_invoice_order_refused() rows
 * @return array
 */
function erp_invoice_from_orders_failed($reason, $refused = array())
{
    return array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'order_ids' => array(), 'refused' => $refused,
        'error' => erp_notice_text($reason), 'error_key' => (string) $reason);
}

/**
 * erp_invoice_from_orders(), once the orders' locks are held. Everything that
 * can refuse is asked before the transaction; what fails inside it leaves no
 * number, no invoice and no movement behind.
 *
 * @param int[] $order_ids
 * @param array $options
 * @return array
 */
function erp_invoice_from_orders_locked($order_ids, $options)
{
    $review = erp_invoice_orders_review($order_ids);
    $refused = $review['refused'];

    if (count($review['order_ids']) < 2) {
        return erp_invoice_from_orders_failed(erp_notice_key('orders_too_few'), $refused);
    }

    $parts = array();
    $totals = array();
    $sales = array();
    $notes = array();
    $sold = array();
    $wrong = array();

    foreach ($review['order_ids'] as $order_id) {
        $order = $review['orders'][$order_id];
        $built = erp_order_invoice_build($order, $review['items'][$order_id]);

        if ($built['totals']['grand_total'] !== $built['expected']) {
            $wrong[] = erp_invoice_order_refused(array('order_id' => $order_id, 'order_number' => $order['order_number']), erp_order_invoice_total_mismatch_key($built['totals']['grand_total'], $built['expected'], $order));
            continue;
        }

        $parts[] = array('order_id' => $order_id, 'lines' => $built['lines']);
        $totals[] = $built['totals'];
        $sales[] = erp_order_sale_fields($order);
        $notes[] = trim(erp_order_invoice_notes($order));

        // The order's own lines too: one that keeps why it was sold without
        // tax was sold by a shop that charges it.
        foreach ($built['lines'] as $line) {
            $sold[] = array('vat_exemption_code' => erp_vat_line_exemption_code($line)) + $line;
        }

        $sold = array_merge($sold, array_values($built['items']));
    }

    if ($wrong) {
        return erp_invoice_from_orders_failed(erp_notice_key('orders_total_mismatch', array(implode(', ', array_column($wrong, 'order_number')))), array_merge($refused, $wrong));
    }

    $totals = erp_invoice_orders_totals($totals);
    $notes = implode("\n", array_unique(array_filter($notes, 'strlen')));
    $created_by = (int) ($options['created_by'] ?? 0);
    $series = trim((string) ($options['series'] ?? (defined('ERP_DEFAULT_SERIES') ? ERP_DEFAULT_SERIES : 'PGF')));
    $issue_date = (string) ($options['issue_date'] ?? '');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $issue_date)) {
        $issue_date = date('Y-m-d');
    }

    // The orders were charged on different days, each at its own rate; the
    // paper they share takes the rate of the day it is issued.
    $rate = erp_fx_rate_for($review['currency'], $issue_date);

    if (!is_array($rate) || ((float) $rate['rate'] <= 0)) {
        return erp_invoice_from_orders_failed(erp_notice_key('no_day_rate', array($review['currency'], $issue_date)), $refused);
    }

    $rate_refusal = erp_exchange_rate_refusal($rate['rate']);

    if ($rate_refusal !== '') {
        return erp_invoice_from_orders_failed($rate_refusal, $refused);
    }

    if (!erp_base_amount_fits($totals['grand_total'], $rate['rate'])) {
        return erp_invoice_from_orders_failed(erp_notice_key('total_too_large'), $refused);
    }

    if (erp_lock_refusal($issue_date) !== '') {
        return erp_invoice_from_orders_failed(erp_notice_key('books_locked', array(erp_lock_date(), $issue_date)), $refused);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    if (!erp_tx_begin()) {
        $error = erp_tx_error();
        $key = erp_notice_key_of($error, array(erp_notice_key('no_transaction')));

        return erp_invoice_from_orders_failed(($key !== '') ? $key : $error, $refused);
    }

    $numbered = erp_next_number($series, 'sales_invoice', $issue_date);

    if (!$numbered['success']) {
        erp_tx_rollback();
        $key = erp_notice_key_of($numbered['error'], array(erp_notice_key('no_series'), erp_notice_key('series_unopened', array('sales_invoice'))));

        return erp_invoice_from_orders_failed(($key !== '') ? $key : $numbered['error'], $refused);
    }

    $sale = erp_invoice_orders_sale($sales);
    $written = erp_order_invoice_write(array(
        'series' => $series,
        'numbered' => $numbered,
        'account_id' => $review['account_id'],
        'order_id' => 0,
        'issue_date' => $issue_date,
        'money' => array('currency' => $review['currency'], 'rate' => (float) $rate['rate'], 'source' => (string) $rate['source']),
        'rate_date' => (string) $rate['rate_date'],
        'totals' => $totals,
        'no_tax_charged' => erp_no_tax_charged_at_issue(pg_tax_switched_on(), erp_turkish_features(), $sold, $notes),
        'issued' => erp_invoice_issue_state($totals['grand_total'], $issue_date, $sale['payment_date']),
        'sale' => $sale,
        'notes' => $notes,
        'created_by' => $created_by,
    ), $parts);
    $invoice_id = $written['invoice_id'];

    if ($invoice_id <= 0) {
        erp_tx_rollback();

        return erp_invoice_from_orders_failed($written['error_key'], $refused);
    }

    // The orders took the goods; the moves only keep what they cost.
    if (!erp_account_refresh_balance($review['account_id']) || !erp_stock_post_invoice($invoice_id, $created_by)) {
        $error = erp_db_error();
        erp_tx_rollback();

        return erp_invoice_from_orders_failed($error, $refused);
    }

    // An order paid, cancelled or marked since it was read takes the invoice
    // back: the payment of an order does not wait for its lock.
    $taken = erp_query("UPDATE orders SET erp_invoice_id = '" . $invoice_id . "', erp_account_id = '" . $review['account_id'] . "'
        WHERE id IN (" . implode(',', $review['order_ids']) . ") AND erp_invoice_id = 0 AND paid_at = 0 AND " . erp_order_billable_sql()
        . (erp_invoiced_outside_ready() ? " AND erp_invoiced_outside = 0" : ''));

    if (($taken === false) || (mysqli_affected_rows(db::$con) !== count($review['order_ids']))) {
        $error = ($taken === false) ? erp_db_error() : erp_notice_key('orders_changed');
        erp_tx_rollback();

        return erp_invoice_from_orders_failed($error, $refused);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return erp_invoice_from_orders_failed($error, $refused);
    }

    erp_event_invoice($invoice_id, 'erp.invoice.created');

    // Notes written before the invoice. The ship day and the carrier of one
    // order's note are not the paper's, so nothing is written back from them.
    foreach ($review['order_ids'] as $order_id) {
        erp_order_invoice_take_waybill($order_id, $invoice_id, false);
    }

    return array('success' => true, 'invoice_id' => $invoice_id, 'full_number' => $numbered['full'], 'order_ids' => $review['order_ids'],
        'refused' => $refused, 'error' => '', 'error_key' => '');
}
