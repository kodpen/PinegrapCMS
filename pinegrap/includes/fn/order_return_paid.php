<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a return paid of the order it was exchanged into: orders.return_paid,
 * minor units of the order's currency. orders.total states the full price of
 * the goods, so what a return paid is not money that came in: no payment
 * service, no receipt and no cancellation gives it back.
 *
 * Every reader and the one writer of the column are here.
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
 * Whether the database keeps what a return paid.
 *
 * @return bool
 */
function pg_order_return_paid_ready()
{
    return pg_schema_has('orders', 'return_paid') && pg_schema_has('orders', 'follows_kind') && pg_schema_has('orders', 'gift_card_short');
}

/**
 * The columns the functions below read of an order. A row that carries them
 * is taken as it is; one that names only its id is read.
 *
 * @param array $order orders row
 * @return array return_paid, follows_kind, gift_card_short
 */
function pg_order_return_paid_row(array $order)
{
    $none = array('return_paid' => 0, 'follows_kind' => '', 'gift_card_short' => 0);

    if (array_key_exists('return_paid', $order) && array_key_exists('follows_kind', $order) && array_key_exists('gift_card_short', $order)) {
        return array_intersect_key($order, $none);
    }

    $order_id = (int) ($order['id'] ?? 0);

    // An order known to follow none was paid by no return.
    if (($order_id <= 0) || (($order['follows_kind'] ?? 'exchange') !== 'exchange') || !pg_order_return_paid_ready()) {
        return $none;
    }

    $row = db_item("SELECT return_paid, follows_kind, gift_card_short FROM orders WHERE id = '" . $order_id . "'");

    return (is_array($row) ? $row : array()) + $none;
}

/**
 * What a return paid of an order.
 *
 * @param array $order orders row, or its id alone
 * @return int minor units, never below 0
 */
function pg_order_return_paid(array $order)
{
    $row = (array_key_exists('return_paid', $order) && array_key_exists('follows_kind', $order)) ? $order : pg_order_return_paid_row($order);

    return ((string) $row['follows_kind'] === 'exchange') ? max(0, (int) $row['return_paid']) : 0;
}

/**
 * What an order asked for in money: its total, less what a return paid and
 * what the buyer of an exchange still owes. The most that came in, so the
 * most that can go back as a refund of its payment.
 *
 * @param array $order orders row with total; the rest is read by its id
 * @return int minor units, never below 0
 */
function pg_order_money_asked(array $order)
{
    $row = pg_order_return_paid_row($order);
    $total = (int) round((float) ($order['total'] ?? 0));

    if ((string) $row['follows_kind'] !== 'exchange') {
        return $total;
    }

    return max(0, $total - max(0, (int) $row['return_paid']) - max(0, (int) $row['gift_card_short']));
}

/**
 * pg_order_money_asked() as SQL over an orders row.
 *
 * @param string    $table the table's name or alias in the query
 * @param bool|null $ready pg_order_return_paid_ready(), null to ask it
 * @return string
 */
function pg_order_money_asked_sql($table = 'orders', $ready = null)
{
    if (!(($ready === null) ? pg_order_return_paid_ready() : $ready)) {
        return $table . '.total';
    }

    return "(CASE WHEN " . $table . ".follows_kind = 'exchange'
        THEN GREATEST(0, CAST(" . $table . ".total AS SIGNED) - CAST(" . $table . ".return_paid AS SIGNED) - CAST(" . $table . ".gift_card_short AS SIGNED))
        ELSE " . $table . ".total END)";
}

/**
 * Whether every unit of an order's active lines was given back, by returns
 * or by refunds of its lines, as SQL: 1 or 0, NULL for an order without a
 * line.
 *
 * @param string $order_id SQL of the order's id
 * @return string '' when nothing records what was given back
 */
function pg_order_goods_back_sql($order_id)
{
    $back = pg_order_line_given_back_sql('l');

    return ($back === '') ? '' : "(SELECT MIN(CASE WHEN " . $back . " >= l.quantity THEN 1 ELSE 0 END)
        FROM order_items AS l WHERE (l.order_id = " . $order_id . ")" . pg_order_item_active_sql('l') . ")";
}

/**
 * Whether the ERP's tables tell the buyer's money on an exchange order's
 * invoice from the return's.
 *
 * @return bool
 */
function pg_order_exchange_received_ready()
{
    return pg_order_return_paid_ready() && pg_schema_has('orders', 'follows_order_id') && pg_schema_has('erp_settlements', 'account_txn_id')
        && pg_schema_has('erp_account_transactions', 'doc_type') && pg_schema_has('erp_cash_transactions', 'order_id');
}

/**
 * pg_erp_settled_exchange_sql() of one order.
 *
 * @param int $order_id
 * @return int 0 for any other order, and on a site without the ERP's tables
 */
function pg_order_exchange_received($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_exchange_received_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    return (int) db_value('SELECT ' . pg_erp_settled_exchange_sql() . " FROM orders WHERE orders.id = '" . (int) $order_id . "'");
}

/**
 * The unpaid rest (orders.gift_card_short) an order still asks its buyer
 * for: the difference of an exchange, less what the buyer already paid of it
 * on the order's ERP invoice, or what gift cards left short. An order whose
 * goods all came back asks for none (pg_order_short_waited()).
 *
 * @param array $order orders row with its id and gift_card_short; one
 *                     without its id is taken as it is
 * @return int minor units, never below 0
 */
function pg_order_short_asked(array $order)
{
    $short = pg_order_short_waited($order);

    if (($short <= 0) || ((int) ($order['id'] ?? 0) <= 0) || (($order['follows_kind'] ?? 'exchange') !== 'exchange')) {
        return $short;
    }

    return max(0, $short - pg_order_exchange_received((int) $order['id']));
}

/**
 * The unpaid rest of an order that is not given back, whatever came in of it
 * since. An order whose every line was given back waits for none, while the
 * column keeps the rest: 0 there says that it was paid
 * (pg_order_money_asked()). With a part of the lines back it waits for all.
 *
 * @param array $order as pg_order_short_asked()
 * @return int minor units, never below 0
 */
function pg_order_short_waited(array $order)
{
    $short = max(0, (int) ($order['gift_card_short'] ?? 0));
    $order_id = (int) ($order['id'] ?? 0);

    if (($short <= 0) || ($order_id <= 0)) {
        return $short;
    }

    $back = pg_order_goods_back_sql("'" . $order_id . "'");

    return (($back !== '') && ((int) db_value('SELECT ' . $back) === 1)) ? 0 : $short;
}

/**
 * pg_order_short_asked() as SQL over an orders row. The invoice is read for
 * an exchange order with a rest alone.
 *
 * @param string $table the table's name or alias in the query
 * @return string
 */
function pg_order_short_asked_sql($table = 'orders')
{
    $waited = pg_order_short_waited_sql($table);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    return !pg_order_exchange_received_ready() ? $waited
        : "(CASE WHEN (" . $table . ".gift_card_short > 0) AND (" . $table . ".follows_kind = 'exchange')
            THEN GREATEST(0, CAST(" . $waited . " AS SIGNED) - " . pg_erp_settled_exchange_sql($table) . ")
            ELSE " . $waited . " END)";
}

/**
 * pg_order_short_waited() as SQL over an orders row. The lines are read for
 * an order with a rest alone.
 *
 * @param string $table the table's name or alias in the query
 * @return string
 */
function pg_order_short_waited_sql($table = 'orders')
{
    $back = pg_order_goods_back_sql($table . '.id');

    return ($back === '') ? $table . '.gift_card_short'
        : "(CASE WHEN " . $table . ".gift_card_short = 0 THEN 0 WHEN " . $back . " = 1 THEN 0 ELSE " . $table . ".gift_card_short END)";
}

/**
 * What an order brought in, the amount every sum of revenue counts: its
 * total, less what a return paid of it, which the first order counted
 * already. What a buyer still owes of it counts, as an order to be paid by
 * transfer does, until the goods are back (pg_order_short_waited()); what gift cards left short was never in the
 * total. Refunds are not in it: a reader takes them off apart.
 *
 * A new sum of an order's total goes through these three
 * (tests/order_revenue_test.php refuses one that does not).
 *
 * @param array $order orders row with its id, total, return_paid,
 *                     follows_kind and gift_card_short; the last three are
 *                     read by the id when it lacks them
 * @return int minor units of the order's currency
 */
function pg_order_revenue(array $order)
{
    $total = (int) round((float) ($order['total'] ?? 0));
    $paid = pg_order_return_paid($order);

    // A return pays a part of every exchange order, so the others are done.
    if ($paid <= 0) {
        return $total;
    }

    $rest = array_intersect_key(pg_order_return_paid_row($order), array('gift_card_short' => 0));

    return $total - $paid - max(0, (int) $rest['gift_card_short']) + pg_order_short_waited($rest + $order);
}

/**
 * pg_order_revenue() as SQL over an orders row, in the order's currency.
 *
 * @param string    $table the table's name or alias in the query
 * @param bool|null $ready pg_order_return_paid_ready(), null to ask it
 * @return string
 */
function pg_order_revenue_sql($table = 'orders', $ready = null)
{
    if (!(($ready === null) ? pg_order_return_paid_ready() : $ready)) {
        return $table . '.total';
    }

    return "(CASE WHEN " . $table . ".follows_kind = 'exchange'
        THEN CAST(" . $table . ".total AS SIGNED) - CAST(" . $table . ".return_paid AS SIGNED) - CAST(" . $table . ".gift_card_short AS SIGNED) + CAST(" . pg_order_short_waited_sql($table) . " AS SIGNED)
        ELSE " . $table . ".total END)";
}

/**
 * pg_order_revenue_sql() in base minor units, for a sum over orders.
 *
 * @param string $table the table's name or alias in the query
 * @return string
 */
function pg_order_revenue_base_sql($table = 'orders')
{
    return pg_order_base_sql(pg_order_revenue_sql($table), $table);
}

/**
 * What a return holds paid of an exchange order, as SQL over its row. One
 * that was cancelled frees it, but for what was given back of it by hand
 * while it stood and for what its own returns still pay other orders with:
 * the goods of an exchange can be exchanged again.
 *
 * @param string $table the exchange order's alias
 * @param int    $deep  how many further exchanges of its goods are followed
 * @return string
 */
function pg_order_return_paid_now_sql($table, $deep = 2)
{
    $away = ($deep > 0) ? pg_order_exchanged_away_sql($table . '.id', $deep - 1) . ' + ' : '';

    return "CASE
            WHEN " . $table . ".status = 'cancelled' THEN LEAST(GREATEST(" . $away . "CAST(" . $table . ".refunded_amount AS SIGNED) - CAST(" . $table . ".total AS SIGNED)
                + CAST(" . $table . ".return_paid AS SIGNED) + CAST(" . $table . ".gift_card_short AS SIGNED), 0), CAST(" . $table . ".return_paid AS SIGNED))
            WHEN " . $table . ".status = 'incomplete' THEN 0
            ELSE CAST(" . $table . ".return_paid AS SIGNED) END";
}

/**
 * The part of an order's money its returns paid other orders with, as SQL.
 *
 * @param string $order_id SQL of the first order's id
 * @param int    $deep     pg_order_return_paid_now_sql()
 * @return string
 */
function pg_order_exchanged_away_sql($order_id = 'orders.id', $deep = 2)
{
    // An alias of its own on every level: the inner query names the outer row.
    $follower = 'follower_' . (int) $deep;

    return "(SELECT COALESCE(SUM(" . pg_order_return_paid_now_sql($follower, $deep) . "), 0)
        FROM orders " . $follower . "
        WHERE (" . $follower . ".follows_order_id = " . $order_id . ") AND (" . $follower . ".follows_kind = 'exchange'))";
}

/**
 * What of an order's money its returns paid other orders with: it is not on
 * the order any more, so no refund and no cancellation gives it back.
 *
 * @param array $order orders row with its id
 * @return int minor units, never below 0
 */
function pg_order_exchanged_away(array $order)
{
    $order_id = (int) ($order['id'] ?? 0);

    if (($order_id <= 0) || !pg_order_return_paid_ready()) {
        return 0;
    }

    return max(0, (int) db_value('SELECT ' . pg_order_exchanged_away_sql("'" . $order_id . "'")));
}

/**
 * What a return holds paid of the order it was exchanged into, now: nothing
 * once that order is cancelled, but for what was given back of it by hand.
 *
 * @param int $order_id order_returns.exchange_order_id
 * @return int minor units, never below 0
 */
function pg_order_return_paid_now($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_return_paid_ready()) {
        return 0;
    }

    return max(0, (int) db_value('SELECT ' . pg_order_return_paid_now_sql('follower') . " FROM orders follower WHERE (follower.id = '" . (int) $order_id . "') AND (follower.follows_kind = 'exchange')"));
}

/**
 * Whether what a return paid of a cancelled exchange order was used since:
 * no return names the order any more, for it was refunded or exchanged again,
 * or a part of its set that came back later was refunded out of it.
 *
 * @param int $order_id the exchange order
 * @return bool
 */
function pg_order_return_paid_spent($order_id)
{
    $order_id = (int) $order_id;

    return pg_order_return_paid_ready() && pg_schema_has('order_returns', 'exchange_order_id')
        && ((int) db_value("SELECT COUNT(*) FROM orders WHERE (id = '" . $order_id . "') AND (follows_kind = 'exchange') AND (return_paid > 0)") > 0)
        && (((int) db_value("SELECT COUNT(*) FROM order_returns WHERE exchange_order_id = '" . $order_id . "'") === 0)
            || pg_order_return_paid_parts_spent($order_id));
}

/**
 * Whether a cancelled exchange order would take again what a kept part of its
 * return gave back since: together more than the returned sets are worth.
 *
 * @param int $order_id the exchange order
 * @return bool
 */
function pg_order_return_paid_parts_spent($order_id)
{
    if (!pg_schema_has('order_return_item_parts', 'kept_amount')) {
        return false;
    }

    $row = db_item("SELECT order_returns.id, order_returns.refund_amount, orders.return_paid
        FROM orders
        INNER JOIN order_returns ON order_returns.exchange_order_id = orders.id
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        WHERE (orders.id = '" . (int) $order_id . "') AND (orders.status = 'cancelled') AND (order_return_item_parts.kept_amount > 0)
        LIMIT 1");

    if (!$row) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
    $sets = pg_return_kept_of_exchange((int) $row['id']);

    return ($sets['later'] > 0) && ((int) $row['return_paid'] + (int) $row['refund_amount'] + $sets['later'] > $sets['worth']);
}

/**
 * Whether a refunded return is open again for what it paid: its exchange
 * order was cancelled, or was made only after that refund, in the place of a
 * cancelled one, and may leave a part to give back.
 *
 * @param int $order_id    order_returns.exchange_order_id
 * @param int $refunded_at order_returns.refunded_at
 * @return bool
 */
function pg_order_return_paid_freed($order_id, $refunded_at)
{
    return pg_order_return_paid_ready()
        && ((int) db_value("SELECT COUNT(*) FROM orders
            WHERE (id = '" . (int) $order_id . "') AND (follows_kind = 'exchange')
                AND ((status = 'cancelled') OR (order_date > '" . (int) $refunded_at . "'))") > 0);
}

/**
 * What a return that is open again was worth beside what it gave back: the
 * part of its money a cancelled exchange order had. Every other refund of the
 * order counted its units as paid from the exchange on, so that part is the
 * return's own, whatever was given back of other units since.
 *
 * @param array $return a row of order_returns
 * @return int|null minor units; null for a return no cancelled exchange freed
 */
function pg_order_return_freed_worth(array $return)
{
    if (!pg_order_return_paid_ready() || !pg_return_exchange_freed($return)) {
        return null;
    }

    $paid = db_value("SELECT return_paid FROM orders WHERE (id = '" . (int) $return['exchange_order_id'] . "') AND (status = 'cancelled')");

    return ((int) $paid > 0) ? (int) $paid : null;
}

/**
 * What an order is short of beside its total: the part its gift cards left.
 * The part the buyer of an exchange still owes is inside the total.
 *
 * @param array $order orders row
 * @return int minor units, never below 0
 */
function pg_order_short_beside_total(array $order)
{
    return (pg_order_short_reason($order) === 'exchange') ? 0 : max(0, (int) ($order['gift_card_short'] ?? 0));
}

/**
 * What is left of an order's money once its returns paid other orders with
 * a part of it: the payment first, then what gift cards gave. Pure.
 *
 * @param int $payment   payment money not refunded yet
 * @param int $gift_card what gift cards gave that has not gone back
 * @param int $away      pg_order_exchanged_away()
 * @return int[] payment, gift_card
 */
function pg_order_money_kept($payment, $gift_card, $away)
{
    $payment = max(0, (int) $payment);
    $gift_card = max(0, (int) $gift_card);
    $taken = min($payment, max(0, (int) $away));

    return array($payment - $taken, max(0, $gift_card - (max(0, (int) $away) - $taken)));
}

/**
 * pg_order_cancel_payment_plan() of an order a return is part of: neither
 * what a return paid nor what its returns paid other orders with goes back
 * with a cancellation. A void gives back the whole payment, so such a
 * payment is left to staff. Pure.
 *
 * @param array $plan  pg_order_cancel_payment_plan()'s, worked out from
 *                     pg_order_money_asked()
 * @param int   $away  pg_order_exchanged_away()
 * @return array the plan
 */
function pg_order_cancel_plan_kept(array $plan, $away)
{
    if ((int) $away <= 0) {
        return $plan;
    }

    list($plan['remaining']) = pg_order_money_kept($plan['remaining'], 0, $away);

    if ($plan['remaining'] <= 0) {
        $plan['action'] = 'none';
    } elseif ($plan['action'] === 'void') {
        $plan['action'] = 'manual';
    }

    return $plan;
}

/**
 * Writes what a return paid, once: an order that says it already keeps what
 * it says, a cancelled one too.
 *
 * @param int $order_id
 * @param int $amount   minor units of the order's currency
 * @return bool whether the order says it now
 */
function pg_order_return_paid_write($order_id, $amount)
{
    $order_id = (int) $order_id;
    $amount = max(0, (int) $amount);

    if (($order_id <= 0) || !pg_order_return_paid_ready()) {
        return false;
    }

    db("UPDATE orders SET return_paid = '" . $amount . "'
        WHERE (id = '" . $order_id . "') AND (follows_kind = 'exchange') AND (return_paid = 0) AND (status = 'incomplete')");

    return db_value("SELECT return_paid FROM orders WHERE id = '" . $order_id . "'") === (string) $amount;
}

/**
 * The difference the buyer of an exchange order was to pay beside the return.
 * The column that waits for it is 0 once it is paid, so it is worked out from
 * what does not change. Pure.
 *
 * @param array $order orders row with total, return_paid and follows_kind
 * @return int minor units, 0 for any other order
 */
function pg_order_exchange_difference(array $order)
{
    if (((string) ($order['follows_kind'] ?? '') !== 'exchange') || ((int) ($order['return_paid'] ?? 0) <= 0)) {
        return 0;
    }

    return max(0, (int) round((float) ($order['total'] ?? 0)) - (int) $order['return_paid']);
}

/**
 * Lets an exchange order follow its ERP invoice: once the buyer's own money
 * there covers the difference it is recorded as paid, as Payment Received
 * does; once it covers it no more, the order asks for it again, also where
 * Payment Received was pressed. Runs inside the caller's transaction.
 *
 * @param int      $order_id
 * @param int|null $before pg_order_exchange_received() before the money on
 *                         the invoice changed; null when it did not
 * @return bool whether the order is one a return paid a part of: its paid_at
 *              is the day it was made and follows no invoice
 */
function pg_order_exchange_follows_invoice($order_id, $before = null)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_order_exchange_received_ready()) {
        return false;
    }

    $order = db_item("SELECT id, order_number, total, return_paid, follows_kind, gift_card_short" . (pg_order_charged_ready() ? ', charged_currency' : '') . "
        FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($order) || ((string) $order['follows_kind'] !== 'exchange') || ((int) $order['return_paid'] <= 0)) {
        return false;
    }

    $difference = pg_order_exchange_difference($order);

    if ($difference <= 0) {
        return true;
    }

    $received = pg_order_exchange_received($order_id);

    if ((int) $order['gift_card_short'] > 0) {
        if ($received >= (int) $order['gift_card_short']) {
            pg_order_gift_card_short_paid($order_id, 0);
        }
    } elseif (pg_order_exchange_stops_being_covered($before, $received, $difference)) {
        pg_order_exchange_wait_again($order, $difference, $difference - $received);
    }

    return true;
}

/**
 * Whether the buyer's money covered an exchange's difference and does not
 * any more. Pure.
 *
 * @param int|null $before null when the money did not change
 * @param int      $after
 * @param int      $difference pg_order_exchange_difference()
 * @return bool
 */
function pg_order_exchange_stops_being_covered($before, $after, $difference)
{
    return ($before !== null) && ((int) $difference > 0) && ((int) $before >= (int) $difference) && ((int) $after < (int) $difference);
}

/**
 * Puts the difference of an exchange order back to waiting. What ran when it
 * was recorded stays, as for a payment taken back (pg_order_unmark_paid()).
 *
 * @param array $order      orders row with id, order_number, charged_currency
 * @param int   $difference pg_order_exchange_difference()
 * @param int   $asked      what of it no receipt covers, for the log
 * @return bool whether this call put it back
 */
function pg_order_exchange_wait_again(array $order, $difference, $asked)
{
    db("UPDATE orders SET gift_card_short = '" . (int) $difference . "', " . pg_order_touch_sql() . "
        WHERE id = '" . (int) $order['id'] . "' AND gift_card_short = 0 AND " . pg_order_to_ship_sql());

    if (mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
    pg_order_payment_taken_back_keep((int) $order['id']);

    log_activity(pg_log_lang(array(
        'string' => 'Order (#{var:1}) waits for the {var:2} the exchange left to pay again: the receipts on its invoice no longer cover it.',
        'vars'   => array((string) $order['order_number'], pg_staff_lang(function () use ($order, $asked) {
            return pg_order_money($order, (int) $asked);
        })),
    )));

    return true;
}

/**
 * Why orders.gift_card_short is waited for: the difference of an exchange,
 * or what gift cards left unpaid. No reader words it itself. Pure.
 *
 * @param array $order orders row with follows_kind (absent: gift cards)
 * @return string 'exchange' or 'gift_card'
 */
function pg_order_short_reason(array $order)
{
    return ((string) ($order['follows_kind'] ?? '') === 'exchange') ? 'exchange' : 'gift_card';
}

/**
 * The three texts that name the part an order still waits for: the state, the
 * question before it is recorded as paid, and the activity log line. Plain
 * text the caller escapes.
 *
 * @param array  $order  orders row with follows_kind, gift_card_short,
 *                       charged_currency and, for the log, order_number
 * @param string $text   'label', 'question' or 'log'
 * @param int    $amount minor units; null for what the order still asks for
 * @return string
 */
function pg_order_short_text(array $order, $text, $amount = null)
{
    $money = pg_order_money($order, (int) (($amount === null) ? pg_order_short_asked($order) : $amount));
    $exchange = (pg_order_short_reason($order) === 'exchange');

    if ($text === 'question') {
        return $exchange
            ? lang(array('string' => 'Record that the {var:1} the exchange left to pay has been paid?', 'vars' => array($money)))
            : lang(array('string' => 'Record that the {var:1} the gift cards did not cover has been paid?', 'vars' => array($money)));
    }

    if ($text === 'log') {
        $vars = array((string) ($order['order_number'] ?? ''), $money);

        return $exchange
            ? lang(array('string' => 'Order (#{var:1}): the payment of {var:2} the exchange left to pay was recorded.', 'vars' => $vars))
            : lang(array('string' => 'Order (#{var:1}): the payment of {var:2} the gift cards did not cover was recorded.', 'vars' => $vars));
    }

    return $exchange
        ? lang(array('string' => 'Awaiting {var:1} (exchange difference)', 'vars' => array($money)))
        : lang(array('string' => 'Awaiting {var:1} (gift cards)', 'vars' => array($money)));
}

/**
 * The return a cancelled exchange order set free: it still names the order,
 * and can be refunded or exchanged again. None while all it paid is held, by
 * what was given back of the order or by an exchange of the order's goods.
 *
 * @param int $order_id
 * @return int the return's id, 0 when there is none
 */
function pg_order_freed_return($order_id)
{
    if (!pg_order_return_paid_ready() || !pg_schema_has('order_returns', 'exchange_order_id')) {
        return 0;
    }

    return (int) db_value("SELECT r.id FROM order_returns r INNER JOIN orders o ON o.id = r.exchange_order_id
        WHERE (o.id = '" . (int) $order_id . "') AND (o.status = 'cancelled') AND (o.follows_kind = 'exchange')
            AND ((o.return_paid = 0) OR (" . pg_order_return_paid_now_sql('o') . " < o.return_paid)) LIMIT 1");
}

/**
 * What a cancelled exchange order says of that return, with its link.
 *
 * @param int $order_id
 * @return string HTML, '' when there is none
 */
function pg_order_freed_return_html($order_id)
{
    $return_id = pg_order_freed_return($order_id);

    if ($return_id <= 0) {
        return '';
    }

    return '<div class="alert theme-info d-flex align-items-center gap-3 pg-print-none" role="alert">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <div>' . lang(array(
                    'string' => 'Return {var:1} paid for this order. As the order is cancelled, that return can be refunded or exchanged again.',
                    'vars'   => array('<a href="view_return.php?id=' . $return_id . '">#' . $return_id . '</a>'))) . '</div>
            </div>';
}

/**
 * The site log's line of it, written when the order is cancelled.
 *
 * @param int    $order_id
 * @param string $number   pg_order_log_number()
 */
function pg_order_freed_return_log($order_id, $number)
{
    $return_id = pg_order_freed_return($order_id);

    if ($return_id > 0) {
        log_activity(pg_log_lang(array(
            'string' => 'Return #{var:1} can be refunded or exchanged again: its exchange order (#{var:2}) was cancelled.',
            'vars'   => array($return_id, $number))));
    }
}
