<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a return paid of an exchange order, on the books of the accounting
 * sync (ERP module off).
 *
 * The exchange order is sold for its whole total into the account its
 * payment method names, though only the difference came in as money: the
 * rest is what the return of the first order was worth
 * (orders.return_paid). One record beside the sale, of that amount and out
 * of the same account, sets it right. Its queue row is (refund, orders,
 * the exchange order's id); no order_refunds row is written for it.
 *
 * - While the exchange order stands, the record is a refund of the returned
 *   goods, at the tax they were sold with on the first order. Money given
 *   back beside it is the order_refunds row's own refund; the two together
 *   carry the returned lines' total and tax, the last one the remainder.
 * - Once the exchange order is cancelled the return is free again, so that
 *   record is taken back (Xero: payment deleted, credit note voided;
 *   QuickBooks: refund receipt deleted) and one of the same amount gives the
 *   exchange order's own sale back. The money paid for the difference goes
 *   back by its order_refunds rows, as any order's. A restore turns it round.
 *
 * The row's sync_token says what its remote_id is: 's' (standing) or 'c'
 * (cancelled), then '|' and the payout's PaymentID at Xero, or 'voided' when
 * that record is gone and the next is still to be made. The state is written
 * before the call, so an answer lost on the way is asked for again before
 * anything else is made.
 *
 * The same walk over an order's returns shares every refund that names its
 * lines (a return's, a refund by lines) at those lines' own rates and tax.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_order.php');

/**
 * Whether an order's returns can have paid an exchange order here.
 *
 * @return bool
 */
function pg_accounting_sync_exchange_ready()
{
    return pg_order_return_paid_ready() && pg_schema_has('order_returns', 'exchange_order_id') && pg_schema_has('order_return_items');
}

/**
 * Queues what a return paid of an order that is paid now.
 *
 * @param array $target   service, company
 * @param int   $order_id
 * @return int rows written
 */
function pg_accounting_sync_exchange_paid(array $target, $order_id)
{
    return (pg_order_return_paid(array('id' => (int) $order_id)) > 0)
        ? pg_accounting_sync_write($target, 'refund', 'orders', (int) $order_id) : 0;
}

/**
 * Puts the record back in the queue when its exchange order was cancelled or
 * restored: the driver brings the books to the order's state. An order
 * without such a row (paid by no return, or not booked) is left alone. The
 * one call both events make, so the parts the buyer kept of that return are
 * worked out anew here first (pg_return_kept_exchange_changed()).
 *
 * @param int $order_id
 * @return int rows put back
 */
function pg_accounting_sync_exchange_changed($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
    pg_return_kept_exchange_changed($order_id);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');

    $target = pg_accounting_sync_erp_on() ? null : pg_accounting_sync_target();

    return (($target !== null) && (pg_order_return_paid(array('id' => (int) $order_id)) > 0))
        ? pg_accounting_sync_again($target, 'refund', 'orders', (int) $order_id) : 0;
}

/**
 * The first orders of some exchange orders.
 *
 * @param int[] $order_ids
 * @return int[]
 */
function pg_accounting_sync_exchange_first_ids(array $order_ids)
{
    if (!$order_ids || !pg_order_return_paid_ready()) {
        return array();
    }

    return array_map('intval', array_column((array) db_items("SELECT DISTINCT follows_order_id FROM orders
        WHERE id IN (" . implode(',', array_map('intval', $order_ids)) . ") AND follows_kind = 'exchange' AND follows_order_id > 0"), 'follows_order_id'));
}

/**
 * What the pieces of a return came to, by tax rate and account
 * (pg_accounting_sync_part_key()), at the first order's lines. Earlier returned pieces of a line are counted
 * before them, so all of a line's pieces together make the line. Pure.
 *
 * @param array $order  pg_accounting_sync_xero_order() of the first order, with
 *                      step (pg_order_money_step())
 * @param array $pieces order line id => quantity
 * @param array $given  order line id => quantities returned earlier
 * @param array $worths order line id => what the kept parts of its returned
 *                      sets that come back now are worth, tax inside
 * @param array $before order line id => what such parts came to earlier
 * @return array "rate id|role" => gross, tax
 */
function pg_accounting_sync_exchange_goods(array $order, array $pieces, array $given = array(), array $worths = array(), array $before = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_report.php');

    $goods = array();
    $step = (int) ($order['step'] ?? 1);

    foreach ($order['lines'] as $line) {
        $id = (int) ($line['order_item_id'] ?? 0);
        $count = (int) ($pieces[$id] ?? 0);
        $gross = pg_accounting_sync_line_gross($line);
        $kept = max(0, $gross - (int) ($before[$id] ?? 0));
        $worth = min($kept, max(0, (int) ($worths[$id] ?? 0)));

        if (($id <= 0) || (($count <= 0) && ($worth <= 0))) {
            continue;
        }

        $back = array('gross' => $worth, 'tax' => 0);

        // Counted down from the line's end: the returned set took its tax
        // from the start, so together they make the line's.
        if ($worth > 0) {
            $part = pg_line_tax_parts_back(array(array('amount' => (int) ($line['tax_total'] ?? 0))), $gross, $worth, array($kept - $worth), $step);
            $back['tax'] = (int) $part[0]['amount'];
        }

        // The pieces' tax is the one the Tax Report takes off for them.
        if ($count > 0) {
            $tax = (int) ($line['tax_total'] ?? 0);
            $sold = max(1, (int) $line['quantity']);
            $part = pg_line_tax_parts_back(array(array('amount' => $gross)), $sold, $count, $given[$id] ?? array(), $step);
            $back['gross'] += (int) $part[0]['amount'];
            $back['tax'] += (int) array_sum(pg_tax_report_pieces(array('step' => $step, 'entries' => array(array('line' => $id, 'tax' => $tax)),
                'lines' => array($id => array('taxable' => $gross - $tax, 'tax' => $tax, 'quantity' => $sold))), array($id => $count), $given)['tax']);
        }

        $key = pg_accounting_sync_part_key($line, $order['gift_card_products']);
        $goods[$key] = array('gross' => ($goods[$key]['gross'] ?? 0) + $back['gross'], 'tax' => ($goods[$key]['tax'] ?? 0) + $back['tax']);
    }

    return $goods;
}

/**
 * Takes an amount off what is left of some goods, shared over their rates;
 * who takes the last of it takes the rest of the tax. Money above what is
 * left (a shipping charge given back with the goods) is shared over the
 * whole order's rates. Pure.
 *
 * @param array $left   pg_accounting_sync_exchange_goods(), lowered
 * @param int   $amount minor units
 * @param array $order  the order the goods are of
 * @return array list of tax_rate_id, role, amount, tax
 */
function pg_accounting_sync_exchange_take(array &$left, $amount, array $order)
{
    $grosses = array_map(function ($goods) { return (int) $goods['gross']; }, $left);
    $from_goods = min(max(0, (int) $amount), array_sum($grosses));
    $parts = array();

    foreach (($from_goods > 0) ? pg_accounting_sync_share_out($from_goods, $grosses) : array() as $key => $share) {
        $tax = ($share === $grosses[$key]) ? $left[$key]['tax'] : (int) round($left[$key]['tax'] * $share / $grosses[$key]);
        $left[$key] = array('gross' => $grosses[$key] - $share, 'tax' => $left[$key]['tax'] - $tax);
        $parts[$key] = pg_accounting_sync_part($key, $share) + array('tax' => $tax);
    }

    $above = max(0, (int) $amount) - $from_goods;

    foreach (($above > 0) ? pg_accounting_sync_refund_parts($above, $order['lines'], $order['gift_card_products']) : array() as $part) {
        $key = $part['tax_rate_id'] . '|' . $part['role'];
        $parts[$key] = $parts[$key] ?? array('amount' => 0, 'tax' => 0) + $part;
        $parts[$key]['amount'] += $part['amount'];
        $parts[$key]['tax'] += pg_accounting_sync_xero_tax_inside($part['amount'], $part['tax_rate_id']);
    }

    return array_values($parts);
}

/**
 * pg_accounting_sync_exchange_take() for a refund that names its lines: money
 * above their worth comes off the order's charges, as in the Tax Report, and
 * only what those do not hold is shared over the whole order. Pieces of a line
 * are each worth a rounded share of it, so as little as a cent a piece above
 * the goods stays with the goods. Pure.
 *
 * @param array $left    what is left of the named goods, lowered
 * @param array $charges what is left of the order's shipping and surcharges, lowered
 * @param int   $amount  minor units
 * @param int   $pieces  how many pieces it names
 * @param array $order   the order the goods are of
 * @return array list of tax_rate_id, role, amount, tax
 */
function pg_accounting_sync_named_take(array &$left, array &$charges, $amount, $pieces, array $order)
{
    $from_goods = min((int) $amount, array_sum(array_column($left, 'gross')));
    $above = (int) $amount - $from_goods;
    $parts = pg_accounting_sync_exchange_take($left, $from_goods, $order);

    if ($parts && ($above > 0) && ($above <= max(1, (int) $pieces) * (int) ($order['step'] ?? 1))) {
        $parts[0]['amount'] += $above;

        return $parts;
    }

    $joined = array();

    foreach (array_merge($parts, pg_accounting_sync_exchange_take($charges, $above, $order)) as $part) {
        $key = $part['tax_rate_id'] . '|' . $part['role'];

        if (isset($joined[$key])) {
            $part['amount'] += $joined[$key]['amount'];
            $part['tax'] += $joined[$key]['tax'];
        }

        $joined[$key] = $part;
    }

    return array_values($joined);
}

/**
 * Walks what an order's returns and refunds by lines gave back, oldest first,
 * and says how each part is shared over the tax rates. Every credit takes from what the ones
 * before it left of its return, so a record worked out again later comes out
 * as it was sent. Pure.
 *
 * @param array $order   pg_accounting_sync_xero_order() of the first order
 * @param array $returns return id => (order line id => quantity); a refund by
 *                       lines stands among them under a key of its own
 * @param array $events  list of at (Y-m-d H:i:s), turn (0 exchange, 1
 *                       cancellation, 2 money), key, return_id, amount
 * @param array $worths  return id => (order line id => minor units), the kept
 *                       parts of returned sets it brings back
 * @return array key => parts, of the returns that paid an exchange order and
 *               of the refunds that name lines of the order; the key of a
 *               cancellation with ':held' is what it still holds
 */
function pg_accounting_sync_exchange_walk(array $order, array $returns, array $events, array $worths = array())
{
    $places = array_keys($events);
    $ats = array_column($events, 'at');
    $turns = array_column($events, 'turn');
    array_multisort($ats, $turns, $places, $events);

    $exchanged = array();

    foreach ($events as $event) {
        $exchanged[$event['return_id']] = !empty($exchanged[$event['return_id']]) || ($event['turn'] === 0);
    }

    $charges = array();

    foreach ($order['lines'] as $line) {
        if ((int) ($line['order_item_id'] ?? 0) <= 0) {
            $key = pg_accounting_sync_part_key($line, $order['gift_card_products']);
            $charges[$key] = array('gross' => ($charges[$key]['gross'] ?? 0) + pg_accounting_sync_line_gross($line),
                'tax' => ($charges[$key]['tax'] ?? 0) + (int) ($line['tax_total'] ?? 0));
        }
    }

    $left = array();
    $given = array();
    $before_worth = array();
    $taken = array();
    $parts = array();

    foreach ($events as $event) {
        $return_id = $event['return_id'];

        if (!isset($left[$return_id])) {
            $pieces = $returns[$return_id] ?? array();
            $left[$return_id] = pg_accounting_sync_exchange_goods($order, $pieces, $given, $worths[$return_id] ?? array(), $before_worth);

            foreach ($pieces as $line_id => $quantity) {
                $given[$line_id][] = (int) $quantity;
            }

            foreach ($worths[$return_id] ?? array() as $line_id => $worth) {
                $before_worth[$line_id] = ($before_worth[$line_id] ?? 0) + (int) $worth;
            }
        }

        $key = $event['key'];

        if (!$exchanged[$return_id]) {
            // Goods the order does not hold name nothing.
            if ($left[$return_id]) {
                $parts[$key] = pg_accounting_sync_named_take($left[$return_id], $charges, $event['amount'], array_sum($returns[$return_id]), $order);
            }

            continue;
        }

        // The return has its goods again, but for what is held of them.
        if ($event['turn'] === 1) {
            foreach ($taken[$key] ?? array() as $rate => $goods) {
                $left[$return_id][$rate]['gross'] += $goods['gross'];
                $left[$return_id][$rate]['tax'] += $goods['tax'];
            }

            $key .= ':held';
        }

        $before = $left[$return_id];
        $shares = pg_accounting_sync_exchange_take($left[$return_id], $event['amount'], $order);
        $taken[$key] = array();

        foreach ($before as $rate => $goods) {
            $taken[$key][$rate] = array('gross' => $goods['gross'] - $left[$return_id][$rate]['gross'], 'tax' => $goods['tax'] - $left[$return_id][$rate]['tax']);
        }

        $parts[$key] = $shares;
    }

    return $parts;
}

/**
 * pg_accounting_sync_exchange_walk() of an order as it is recorded.
 *
 * @param array $order pg_accounting_sync_xero_order() of the first order
 * @return array key ('exchange:<order id>', 'refund:<order_refunds id>') => parts
 */
function pg_accounting_sync_exchange_parts(array $order)
{
    $order_id = (int) $order['order']['id'];

    $with_exchanges = pg_accounting_sync_exchange_ready();
    $order['step'] = pg_order_money_step($order_id);
    $returns = array();
    $followers = array();

    foreach (pg_schema_has('order_return_items') ? (array) db_items("SELECT id, " . ($with_exchanges ? "exchange_order_id" : "0 AS exchange_order_id") . " FROM order_returns WHERE order_id = '" . $order_id . "' ORDER BY id") : array() as $row) {
        $returns[(int) $row['id']] = array();

        if ((int) $row['exchange_order_id'] > 0) {
            $followers[(int) $row['exchange_order_id']] = (int) $row['id'];
        }
    }

    foreach ($returns ? (array) db_items("SELECT return_id, order_item_id, quantity FROM order_return_items
        WHERE return_id IN (" . implode(',', array_keys($returns)) . ")") : array() as $row) {
        $returns[(int) $row['return_id']][(int) $row['order_item_id']] = (int) $row['quantity'];
    }

    $events = array();

    foreach ($with_exchanges ? (array) db_items("SELECT follower.id, follower.status, follower.order_date, follower.cancelled_at, follower.return_paid,
            " . pg_order_return_paid_now_sql('follower') . " AS held
        FROM orders follower
        WHERE follower.follows_order_id = '" . $order_id . "' AND follower.follows_kind = 'exchange' AND follower.return_paid > 0
            AND follower.status <> 'incomplete'
        ORDER BY follower.id") : array() as $row) {
        // A cancelled one whose return was used again is named by no return;
        // an order's only return is the one that paid it.
        $return_id = $followers[(int) $row['id']] ?? ((count($returns) === 1) ? (int) key($returns) : 0);

        if ($return_id > 0) {
            $event = array('at' => date('Y-m-d H:i:s', (int) $row['order_date']), 'turn' => 0, 'key' => 'exchange:' . (int) $row['id'],
                'return_id' => $return_id, 'amount' => (int) $row['return_paid']);
            $events[] = $event;

            if ((string) $row['status'] === 'cancelled') {
                $events[] = array('at' => date('Y-m-d H:i:s', max((int) $row['cancelled_at'], (int) $row['order_date'])), 'turn' => 1, 'amount' => (int) $row['held']) + $event;
            }
        }
    }

    foreach ((array) db_items("SELECT id, amount_cents, refund_type, notes, created_at FROM order_refunds
        WHERE order_id = '" . $order_id . "' AND amount_cents > 0 ORDER BY id") as $row) {
        $return_id = pg_accounting_sync_refund_return_id($row);

        // A refund by lines is read as the Tax Report reads it.
        if (((string) $row['refund_type'] === 'refund') && ($named = pg_credit_points_screen_noted(array($row['notes'])))) {
            $return_id = 'refund:' . (int) $row['id'];
            $returns[$return_id] = $named;
        }

        if (isset($returns[$return_id])) {
            $events[] = array('at' => (string) $row['created_at'], 'turn' => 2, 'key' => 'refund:' . (int) $row['id'], 'return_id' => $return_id,
                'amount' => (int) $row['amount_cents']);
        }
    }

    if (!$events) {
        return array();
    }

    $worths = array();

    // Kept parts that came back later stand on a line of no units.
    if (array_filter($returns, function ($pieces) { return in_array(0, $pieces, true); })) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
        $worths = pg_return_later_amounts(array_filter(array_keys($returns), 'is_int'));
    }

    return pg_accounting_sync_exchange_walk($order, $returns, $events, $worths);
}

/**
 * The return an order_refunds row gives money back for
 * (pg_return_refund_book() writes it so). Pure.
 *
 * @param array $refund order_refunds row
 * @return int 0 for a refund of no return
 */
function pg_accounting_sync_refund_return_id(array $refund)
{
    return ((strpos((string) ($refund['refund_type'] ?? ''), 'return') === 0)
        && (preg_match('/^Return request #(\d+)/', (string) ($refund['notes'] ?? ''), $found) === 1)) ? (int) $found[1] : 0;
}

/**
 * How a refund's money is shared over the tax rates: one that names its lines
 * (a return's, a refund by lines) takes those lines' own rates and tax, one
 * given beside an exchange the rest of the returned goods, and one that names
 * none its share of the whole order.
 *
 * @param array $refund order_refunds row
 * @param array $order  pg_accounting_sync_xero_order()
 * @return array list of tax_rate_id, role, amount, tax
 */
function pg_accounting_sync_refund_shares(array $refund, array $order)
{
    // What a cancellation gave back is the rest of the sale, its tax to the
    // last cent.
    if ((string) $refund['refund_type'] === 'cancel') {
        return pg_accounting_sync_exchange_sale_back($order, (int) $refund['amount_cents']);
    }

    $parts = pg_accounting_sync_exchange_parts($order)['refund:' . (int) $refund['id']] ?? array();

    if ($parts) {
        return $parts;
    }

    $none = array();

    return pg_accounting_sync_exchange_take($none, (int) $refund['amount_cents'], $order);
}

/**
 * What gives an exchange order's own sale back once it was cancelled: the
 * amount off what the money refunded of it leaves.
 *
 * @param array $order  pg_accounting_sync_xero_order() of the exchange order
 * @param int   $amount
 * @return array list of tax_rate_id, role, amount, tax
 */
function pg_accounting_sync_exchange_sale_back(array $order, $amount)
{
    $left = array();

    foreach ($order['lines'] as $line) {
        $key = pg_accounting_sync_part_key($line, $order['gift_card_products']);
        $left[$key] = array('gross' => ($left[$key]['gross'] ?? 0) + pg_accounting_sync_line_gross($line),
            'tax' => ($left[$key]['tax'] ?? 0) + (int) ($line['tax_total'] ?? 0));
    }

    foreach ((array) db_items("SELECT * FROM order_refunds WHERE order_id = '" . (int) $order['order']['id'] . "' AND amount_cents > 0 ORDER BY id") as $refund) {
        foreach (pg_accounting_sync_refund_shares($refund, $order) as $part) {
            $key = $part['tax_rate_id'] . '|' . $part['role'];

            if (isset($left[$key])) {
                $left[$key] = array('gross' => max(0, $left[$key]['gross'] - $part['amount']), 'tax' => max(0, $left[$key]['tax'] - $part['tax']));
            }
        }
    }

    return pg_accounting_sync_exchange_take($left, $amount, $order);
}

/**
 * The record an exchange order's row is, for one state of the order.
 *
 * @param array  $target service, company
 * @param array  $sale  pg_accounting_sync_xero_order() of the exchange order
 * @param string $state 's' standing, 'c' cancelled
 * @return array|null order, amount, date, note, lines, gift_card_products;
 *                    null when the first order is gone
 */
function pg_accounting_sync_exchange_document(array $target, array $sale, $state)
{
    $order = $sale['order'];
    $amount = pg_order_return_paid($order);
    $first = pg_accounting_sync_xero_order((int) ($order['follows_order_id'] ?? 0));

    if ($first === null) {
        return null;
    }

    $first = pg_accounting_sync_order_as_booked($target, $first);
    $sale = pg_accounting_sync_order_as_booked($target, $sale);
    $key = 'exchange:' . (int) $order['id'];
    $held = $amount;

    if ($state === 'c') {
        $key .= ':held';
        $held = min($amount, pg_order_return_paid_now((int) $order['id']));
    }

    $none = array();
    $parts = ($held > 0) ? (pg_accounting_sync_exchange_parts($first)[$key] ?? pg_accounting_sync_exchange_take($none, $held, $first)) : array();
    $note = lang(array('string' => 'Goods returned from order {var:1}, exchanged in order {var:2}',
        'vars' => array((string) $first['order']['order_number'], (string) $order['order_number'])));
    $lines = pg_accounting_sync_exchange_lines($parts, $first, $note);

    if ($held < $amount) {
        $note = lang(array('string' => 'Refund of order {var:1}', 'vars' => (string) $order['order_number']));
        $lines = array_merge($lines, pg_accounting_sync_exchange_lines(pg_accounting_sync_exchange_sale_back($sale, $amount - $held), $sale, $note));
    }

    return array(
        'order'              => $order,
        'amount'             => $amount,
        'date'               => pg_accounting_sync_xero_date(($state === 'c') ? $order['cancelled_at'] : (!empty($order['paid_at']) ? $order['paid_at'] : ($order['order_date'] ?? 0))),
        'currency'           => pg_accounting_sync_order_currency($order, erp_base_currency()),
        'note'               => $note,
        'lines'              => $lines,
        'gift_card_products' => array_values(array_unique(array_merge($first['gift_card_products'], $sale['gift_card_products']))),
    );
}

/**
 * The lines of some parts. Pure.
 *
 * @param array  $parts list of tax_rate_id, role, amount, tax
 * @param array  $order the order they are of
 * @param string $text
 * @return array lines with amount (tax inside) and tax_total
 */
function pg_accounting_sync_exchange_lines(array $parts, array $order, $text)
{
    $lines = array();
    $card = (int) ($order['gift_card_products'][0] ?? 0);
    $cards_sold = array_values(array_filter($order['lines'], function ($line) use ($card) {
        return ($card > 0) && ((int) ($line['product_id'] ?? 0) === $card);
    }));

    foreach ($parts as $part) {
        $lines[] = array(
            // A gift card product's part goes back off the Gift cards account.
            'product_id'  => ($part['role'] === 'gift_card') ? $card : 0,
            'on_behalf'   => ($part['role'] === 'on_behalf') ? 1 : 0,
            'sale_line'   => ($part['role'] === 'gift_card') ? ($cards_sold[0] ?? null) : null,
            'description' => (string) $text,
            'quantity'    => 1,
            'amount'      => $part['amount'],
            'tax_rate'    => $part['tax_rate_id'] / 1000,
            'tax_total'   => $part['tax'],
        );
    }

    return $lines;
}

/**
 * Brings the books to the exchange order's state: makes the record, or takes
 * the other state's back first and makes this one's.
 *
 * @param array  $context the driver's
 * @param array  $row     accounting_sync row (refund, orders)
 * @param string $service 'xero' or 'quickbooks'
 * @return array the driver's outcome
 */
function pg_accounting_sync_exchange_send(array $context, array $row, $service)
{
    $sale = pg_accounting_sync_xero_order($row['local_id']);

    if ($sale === null) {
        return pg_accounting_sync_xero_refused(lang('The order is gone.'));
    }

    if ($service !== 'xero') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');
    }

    $valid = ($service === 'xero') ? 'xero_uuid_valid' : 'pg_accounting_sync_quickbooks_id_valid';
    $state = ((string) $sale['order']['status'] === 'cancelled') ? 'c' : 's';
    $remote_id = call_user_func($valid, $row['remote_id']) ? (string) $row['remote_id'] : '';

    if ($remote_id === '') {
        $waits = pg_accounting_sync_refund_waits_for_sale(pg_accounting_sync_pair($context['target'], 'sale', 'orders', (int) $row['local_id']),
            $valid, ($service === 'xero') ? 'Xero' : 'QuickBooks');

        if ($waits !== null) {
            return $waits;
        }
    }

    $role = pg_accounting_sync_xero_payment_role($sale['order']['payment_method'] ?? '');

    if ($context['accounts'][$role]['id'] === '') {
        if ($service !== 'xero') {
            return pg_accounting_sync_quickbooks_no_accounts();
        }

        return pg_accounting_sync_xero_not_ready(lang('The accounts are not chosen on Xero\'s Connections page.'));
    }

    $account = (string) $context['accounts'][$role]['id'];
    list($made, $rest) = explode('|', $row['sync_token'] . '|');

    // Twice at most: what an earlier try may have made, then what is due.
    for ($turn = 0; $turn < 3; $turn++) {
        $there = ($remote_id !== '') && ($rest !== 'voided');

        if ($there && ($made === $state)) {
            return pg_accounting_sync_exchange_done($context, $row, $service, $sale, $remote_id, $made, $rest, $account);
        }

        if ($there) {
            $undone = pg_accounting_sync_exchange_undo($context, $row, $service, $remote_id, $rest);

            if (empty($undone['ok'])) {
                return $undone;
            }

            $made = '';
            $rest = 'voided';
        }

        $making = ($made !== '') ? $made : $state;
        $document = pg_accounting_sync_exchange_document($context['target'], $sale, $making);

        if ($document === null) {
            return pg_accounting_sync_xero_refused(lang('The order is gone.'));
        }

        pg_accounting_sync_update((int) $row['id'], array('sync_token' => $making . '|' . $rest));

        // The key names the record this one replaces: the services answer a
        // repeated key with the first record, voided or not.
        $sent = pg_accounting_sync_exchange_make($context, $row, $service, $document, 'create' . (($remote_id !== '') ? '-' . $remote_id : ''), $account);

        if (empty($sent['ok'])) {
            // A refusal made nothing; without an answer, or while an earlier
            // try's record could not be looked for, it may have.
            if (empty($sent['unread']) && (isset($sent['wait']) || !empty($sent['final']) || (((int) ($sent['status'] ?? 0) >= 400) && ((int) $sent['status'] < 500)))) {
                pg_accounting_sync_update((int) $row['id'], array('sync_token' => '|' . $rest));
            }

            return $sent;
        }

        $remote_id = (string) $sent['remote_id'];
        $made = $making;
        $rest = '';
        pg_accounting_sync_update((int) $row['id'], array('remote_id' => $remote_id, 'sync_token' => $made . '|'));
    }

    return pg_accounting_sync_xero_not_ready(lang('Waiting to be sent'));
}

/**
 * Makes one record: an inclusive credit note at Xero, a refund receipt paid
 * from the account at QuickBooks.
 *
 * @param array  $context
 * @param array  $row
 * @param string $service
 * @param array  $document  pg_accounting_sync_exchange_document()
 * @param string $operation what the call's key is made of
 * @param string $account
 * @return array the driver's outcome
 */
function pg_accounting_sync_exchange_make(array $context, array $row, $service, array $document, $operation, $account)
{
    if ((array_filter(array_column($document['lines'], 'product_id'))) && ($context['accounts']['gift_card']['id'] === '')) {
        return pg_accounting_sync_xero_not_ready(pg_accounting_sync_gift_card_account_missing(($service === 'xero') ? 'Xero' : 'QuickBooks'));
    }

    $buyer = pg_accounting_sync_xero_order_buyer($document['order']);
    $fields = array('operation' => $operation, 'date' => $document['date'], 'currency' => $document['currency'],
        'gift_card_products' => $document['gift_card_products']);

    if ($service === 'xero') {
        $lines = array_map(function ($line) { return array('unit_price' => $line['amount']) + $line; }, $document['lines']);

        return pg_accounting_sync_xero_send_document($context, $row, 'ACCRECCREDIT', $buyer, $lines, $fields + array('inclusive' => true,
            'reference' => (string) $document['order']['order_number']));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');

    $lines = array_map(function ($line) { return array('line_total' => $line['amount'] - $line['tax_total']) + $line; }, $document['lines']);

    return pg_accounting_sync_quickbooks_send_document($context, $row, 'RefundReceipt', $buyer, $lines,
        $fields + array('note' => $document['note'], 'account_id' => $account));
}

/**
 * The last step of a record that is there: Xero's credit note is paid out of
 * the account the exchange order's sale was paid into.
 *
 * @param array  $context
 * @param array  $row
 * @param string $service
 * @param array  $sale      pg_accounting_sync_xero_order() of the exchange order
 * @param string $remote_id
 * @param string $made      's' or 'c'
 * @param string $paid      the payout's PaymentID, '' before it
 * @param string $account
 * @return array the driver's outcome
 */
function pg_accounting_sync_exchange_done(array $context, array $row, $service, array $sale, $remote_id, $made, $paid, $account)
{
    if (($service === 'xero') && ($paid === '')) {
        $date = ($made === 'c') ? $sale['order']['cancelled_at'] : (!empty($sale['order']['paid_at']) ? $sale['order']['paid_at'] : ($sale['order']['order_date'] ?? 0));
        $payout = pg_accounting_sync_xero_pay($context, $row, 'CreditNote', $remote_id, $account, pg_accounting_sync_xero_date($date),
            pg_order_return_paid($sale['order']), (string) $sale['order']['order_number'], 'payout-' . $remote_id);

        if (empty($payout['ok'])) {
            return $payout;
        }

        $paid = (string) ($payout['remote_id'] ?? '');
    }

    return array('ok' => true, 'remote_id' => $remote_id, 'sync_token' => $made . '|' . $paid);
}

/**
 * Takes a record back. One that is gone already, by a call whose answer was
 * lost or by hand, counts as taken back.
 *
 * @param array  $context
 * @param array  $row
 * @param string $service
 * @param string $remote_id
 * @param string $paid      Xero's PaymentID, '' when it was not paid out
 * @return array the driver's outcome
 */
function pg_accounting_sync_exchange_undo(array $context, array $row, $service, $remote_id, $paid)
{
    if ($service !== 'xero') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_quickbooks.php');

        $undone = pg_accounting_sync_quickbooks_void($context, 'RefundReceipt', $remote_id, pg_accounting_sync_key($row, 'void-' . $remote_id));

        // 610: QuickBooks has no such record any more.
        return (empty($undone['ok']) && (strpos((string) ($undone['error'] ?? ''), '(610)') !== false)) ? array('ok' => true) : $undone;
    }

    // An answer to the payout may have been lost, so the credit note itself
    // names what paid it.
    $read = pg_accounting_sync_xero_call($context, 'GET', '/CreditNotes/' . rawurlencode($remote_id));

    if (!$read['ok']) {
        return ((int) $read['status'] === 404) ? array('ok' => true) : pg_accounting_sync_xero_failure($read);
    }

    $note = $read['data']['CreditNotes'][0] ?? array();

    if (in_array((string) ($note['Status'] ?? ''), array('VOIDED', 'DELETED'), true)) {
        return array('ok' => true);
    }

    $payments = array_column((array) ($note['Payments'] ?? array()), 'PaymentID');

    foreach (array_filter($payments ? $payments : array(isset($note['Payments']) ? '' : $paid), 'xero_uuid_valid') as $payment_id) {
        $undone = pg_accounting_sync_xero_void($context, 'Payments', $payment_id, pg_accounting_sync_key($row, 'void-' . $payment_id));

        if (empty($undone['ok'])) {
            return $undone;
        }
    }

    return pg_accounting_sync_xero_void($context, 'CreditNotes', $remote_id, pg_accounting_sync_key($row, 'void-' . $remote_id));
}
