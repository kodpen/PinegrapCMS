<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The press "Make the exchange order" on View Return: the order is written,
 * what the return pays is set against it, and the return is finished once
 * nothing of it is left to give back.
 *
 * Loaded where it is needed (require_once), never by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_staff_note.php');

/**
 * Makes the exchange order of a return. One a return: the press holds the
 * locks a refund of the return holds, so a second press, another person's and
 * a refund wait for it and then find it made.
 *
 * Nothing is made while the sums are not the ones the page showed: they are
 * handed back for the person to see first.
 *
 * The caller has checked the person's rights: the return's screen's and
 * Create Order's.
 *
 * @param int    $return_id
 * @param mixed  $posted  fields exchange_to_<line>
 * @param string $seen    pg_return_exchange_order_seen() of the page
 * @param int    $user_id
 * @param bool   $only_sums work out the sums, make nothing
 * @return array ok, error, code ('' when made; not_found, busy, refused,
 *               choice, sums, failed), order_id, order_number, sums (null
 *               while they cannot be worked out)
 */
function pg_return_exchange_order_make($return_id, $posted, $seen, $user_id, $only_sums = false)
{
    $answer = function ($code, $error, array $more = array()) {
        return $more + array('ok' => false, 'error' => $error, 'code' => $code, 'order_id' => 0, 'order_number' => '', 'sums' => null);
    };
    $return = pg_return_load($return_id);

    if (!$return) {
        return $answer('not_found', lang('The return could not be found.'));
    }

    $order_id = (int) $return['order_id'];
    list($lock, $payment_lock) = pg_return_refund_lock_names($order_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $answer('busy', lang('Another return is being saved for this order. Try again in a moment.'));
    }

    if (!pg_payment_refund_locks_take(array($payment_lock), pg_payment_refund_lock_wait())) {
        pg_payment_refund_locks_release(array($lock));

        return $answer('busy', lang('A refund is being sent for this order. Try again in a moment.'));
    }

    $made = null;

    try {
        $made = pg_return_exchange_order_make_locked((int) $return['id'], $posted, $seen, $only_sums, $answer);
    } finally {
        pg_payment_refund_locks_release(array($lock, $payment_lock));
    }

    if (!$made['ok']) {
        return $made;
    }

    $number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");
    log_activity(lang(array('string' => 'Order {var:1} was made in exchange for return request {var:2} of order {var:3}.', 'vars' => array($made['order_number'], (int) $return['id'], $number))));
    pg_audit('update', 'order_return', (int) $return['id'], array('exchange_order' => ''), array('exchange_order' => $made['order_number']),
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int) $return['id'], $number))));

    pg_return_exchange_finish((int) $return['id'], $user_id);

    return $made;
}

/**
 * pg_return_exchange_order_make() under the locks.
 *
 * @param int      $return_id
 * @param mixed    $posted
 * @param string   $seen
 * @param bool     $only_sums
 * @param callable $answer
 * @return array
 */
function pg_return_exchange_order_make_locked($return_id, $posted, $seen, $only_sums, $answer)
{
    $now = time();
    // Read again under the locks: what the page showed may be gone.
    $return = pg_return_load($return_id);
    $read = $return ? pg_return_exchange_order_read($return, $now) : null;

    if ($read === null) {
        return $answer('refused', lang('No exchange order can be made for this return.'));
    }

    $before = pg_return_exchange_order($return);

    if ($before !== null) {
        return $answer('refused', lang(array('string' => 'Order {var:1} was already made for this return.', 'vars' => array((string) $before['order_number']))));
    }

    if ($read['refusal'] !== '') {
        return $answer('refused', $read['refusal']);
    }

    $choice = pg_return_exchange_order_choice($read['lines'], $posted);
    $refusal = pg_return_exchange_order_choice_refusal($read, $choice);

    if ($refusal !== '') {
        return $answer('choice', $refusal);
    }

    $first = $read['first'];
    $sums = pg_return_exchange_order_sums($read, $choice, $read['charged'] ? null : 0);

    // Without a delivery to price the sums are known before a row is written.
    if (!$read['charged'] && ($only_sums || (pg_return_exchange_order_seen($sums) !== (string) $seen))) {
        return $answer('sums', $only_sums ? '' : pg_return_exchange_sums_moved_text(), array('sums' => $sums));
    }

    $order_id = pg_order_follow_write($first, 'exchange', pg_return_exchange_press_lines($read, $choice, $sums['lines'],
        pg_return_exchange_press_others(array_keys(array_filter($choice)), (int) $return['id'])), $now);

    if ($order_id <= 0) {
        return $answer('failed', lang('The exchange order could not be written.'));
    }

    $made = false;

    try {
        if ($read['charged']) {
            $shipping = pg_order_follow_shipping($order_id);

            if ($shipping === null) {
                return $answer('refused', lang('What the delivery of these products costs could not be worked out for the address of this order.'));
            }

            $sums = pg_return_exchange_order_sums($read, $choice, $shipping);

            if ($only_sums || (pg_return_exchange_order_seen($sums) !== (string) $seen)) {
                return $answer('sums', $only_sums ? '' : pg_return_exchange_sums_moved_text(), array('sums' => $sums));
            }
        }

        if (($sums['paid'] > 0) && !pg_order_return_paid_write($order_id, $sums['paid'])) {
            return $answer('failed', lang('The exchange order could not be written.'));
        }

        $commission = pg_return_exchange_commission($order_id, $first, $read, $sums);
        $number = pg_order_follow_complete($order_id, $first, $sums + $commission, $now);

        if ($number === null) {
            return $answer('failed', lang('The exchange order could not be written.'));
        }

        $made = true;
    } finally {
        if (!$made) {
            pg_order_follow_remove($order_id);
        }
    }

    db("UPDATE order_returns SET exchange_order_id = '" . $order_id . "'" . pg_return_touch_sql() . " WHERE id = '" . (int) $return['id'] . "'");

    // Why the goods are exchanged, for whoever opens the new order.
    $words = pg_return_exchange_reason_words($return);

    if ($words !== '') {
        pg_order_staff_note_add($order_id, $words);
    }

    // The return takes all of the first order's money: its commission goes,
    // as with a refund that gives the last of it back.
    if ($commission['taken_back']) {
        pg_order_cancel_commissions((int) $first['order']['id']);
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'order_id' => $order_id, 'order_number' => $number, 'sums' => $sums);
}

/**
 * The lines of the exchange order for pg_order_follow_write(). The answers of
 * the pieces that come back go along: a shirt printed with the third name is
 * exchanged for one with the third name. Pure.
 *
 * @param array $read   pg_return_exchange_order_read()'s
 * @param array $choice order item id => product id, 0 for money back
 * @param array $sums   lines of pg_return_exchange_order_sums()
 * @param array $others pg_return_exchange_press_others()
 * @return array
 */
function pg_return_exchange_press_lines(array $read, array $choice, array $sums, array $others = array())
{
    $lines = array();

    foreach (array_filter($choice) as $id => $product_id) {
        $line = $read['lines'][$id];
        $sold = (int) ($read['sale']['lines'][$id]['quantity'] ?? $line['quantity']);

        $lines[] = $sums[$id] + array(
            'item'         => $id,
            'product_id'   => $product_id,
            'product_name' => $line['exchanges'][$product_id]['name'],
            'pieces'       => pg_return_exchange_press_pieces($line['pieces'], (int) $line['quantity'], $sold, $others[$id] ?? array()),
        );
    }

    return $lines;
}

/**
 * The pieces whose answers an exchange order takes over: the ones said to
 * come back and, where fewer were said, the first of the line that no other
 * return means. A return before this one that left its pieces open stands for
 * as many of the first ones, as its own exchange took them. Pure.
 *
 * @param int[] $said  numbers of the pieces that come back
 * @param int   $count pieces that come back
 * @param int   $sold  pieces of the line
 * @param array $other held (numbers other returns name), open (how many
 *                     pieces the returns before left unnamed)
 * @return int[]
 */
function pg_return_exchange_press_pieces(array $said, $count, $sold, array $other = array())
{
    $count = max(1, (int) $count);
    $rest = array_values(array_diff(range(1, max($count, (int) $sold)), $said, $other['held'] ?? array()));
    $skip = min((int) ($other['open'] ?? 0), max(0, count($rest) - max(0, $count - count($said))));

    return array_slice(array_merge(array_values($said), array_slice($rest, $skip)), 0, $count);
}

/**
 * What the other returns of some lines say of their pieces. One that holds
 * no goods (refused, or given back to the customer) says nothing.
 *
 * @param int[] $ids       order item ids
 * @param int   $return_id the return that is exchanged
 * @return array order item id => held, open, for
 *               pg_return_exchange_press_pieces()
 */
function pg_return_exchange_press_others(array $ids, $return_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');

    $others = array();
    $in = implode(',', array_filter(array_map('intval', $ids)));

    if (($in === '') || !pg_return_pieces_ready()) {
        return $others;
    }

    foreach ((array) db_items(
        "SELECT order_returns.id, order_returns.status, order_returns.shipped_at, order_returns.received_at, order_returns.refunded_at,
            order_return_items.order_item_id, order_return_items.quantity, order_return_items.pieces
        FROM order_return_items
        INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE (order_return_items.order_item_id IN (" . $in . ")) AND (order_return_items.return_id != '" . (int) $return_id . "')") as $row) {
        if (!pg_return_holds_goods($row)) {
            continue;
        }

        $id = (int) $row['order_item_id'];
        $pieces = pg_return_pieces_list($row['pieces']);
        $others += array($id => array('held' => array(), 'open' => 0));
        $others[$id]['held'] = array_merge($others[$id]['held'], $pieces);

        if ((int) $row['id'] < (int) $return_id) {
            $others[$id]['open'] += max(0, (int) $row['quantity'] - count($pieces));
        }
    }

    return $others;
}

/**
 * Why the buyer sent the goods back, in the staff's language: the reason they
 * chose and what they wrote beside it.
 *
 * @param array $return an order_returns row
 * @return string plain text, '' when they said nothing
 */
function pg_return_exchange_reason_words(array $return)
{
    $reason = (string) ($return['reason'] ?? '');
    $label = pg_staff_lang(function () use ($reason) {
        return (string) (pg_return_reasons()[$reason] ?? '');
    });

    return implode(': ', array_filter(array($label, trim((string) ($return['customer_note'] ?? ''))), 'strlen'));
}

/**
 * What a press is told when the sums are not the ones its page showed.
 *
 * @return string
 */
function pg_return_exchange_sums_moved_text()
{
    return lang('The sums have changed. Check them and press again.');
}

/**
 * The affiliate of the first order, who earns on the exchange order's goods by
 * the rule of today. Where the first order's commission stands, for money it
 * keeps or because it was paid out, the part of it that belongs to the goods
 * that came back is taken off, so a sale earns once.
 *
 * @param int   $order_id the exchange order, written
 * @param array $first    pg_order_follow_first()
 * @param array $read     pg_return_exchange_order_read()'s
 * @param array $sums     pg_return_exchange_order_sums()'s
 * @return array affiliate_code, affiliate_rate (null: nobody earns),
 *               commission (minor units of the order's currency), taken_back
 *               (the first order's commission goes with the return)
 */
function pg_return_exchange_commission($order_id, array $first, array $read, array $sums)
{
    $order = $first['order'];
    $taken_back = ((int) $read['worth'] >= (int) $read['plan']['credit_remaining']);
    $none = array('affiliate_code' => '', 'affiliate_rate' => null, 'commission' => 0, 'taken_back' => $taken_back);
    $code = (string) ($order['affiliate_code'] ?? '');

    if (($code === '') || !defined('AFFILIATE_PROGRAM') || (AFFILIATE_PROGRAM != true)) {
        return $none;
    }

    // A customer's referral code is no affiliate's: it has no row there.
    $rate = pg_order_affiliate_rate($code, array(
        'user_id' => (int) $order['user_id'], 'contact_id' => (int) $order['contact_id'], 'email' => (string) $order['billing_email_address']));

    if ($rate === null) {
        return $none;
    }

    $include = !empty($order['prices_include_tax']) ? 1 : 0;
    $commission = pg_order_commission(pg_return_exchange_commission_lines($order_id), $rate, $sums['discount'], $sums['subtotal'], 0, $sums['total'], $include);
    $stands = (int) db_value("SELECT COUNT(*) FROM commissions
        WHERE (order_id = '" . (int) $order['id'] . "') AND (status IN (" . ($taken_back ? "'paid'" : "'pending', 'payable', 'paid'") . "))");

    if ($stands > 0) {
        $back = array_column($read['lines'], 'quantity', 'id');
        // What the buyer kept of a returned set stays in the first order's.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
        $kept = pg_return_kept_shares((int) $order['id'], (int) $read['return_id']);
        $commission -= pg_order_commission(pg_return_exchange_commission_lines((int) $order['id'], $back, $kept), $rate,
            (int) $order['discount'], (int) $order['subtotal'], (int) $order['gift_card_discount'], (int) $order['total'] - (int) $order['surcharge'], $include);
    }

    return array('affiliate_code' => $code, 'affiliate_rate' => $rate, 'commission' => max(0, (int) $commission), 'taken_back' => $taken_back);
}

/**
 * The lines of an order as pg_order_commission() takes them.
 *
 * @param int        $order_id
 * @param array|null $back order item id => how many of it count; null for all
 * @param array      $kept order item id => the part of its worth left out, 0 to 1
 * @return array
 */
function pg_return_exchange_commission_lines($order_id, $back = null, array $kept = array())
{
    $lines = array();

    foreach ((array) db_items("SELECT order_items.id, order_items.quantity, order_items.price, order_items.tax_total,
            products.commissionable, products.commission_rate_limit, (products.selection_type = 'donation') AS donation
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "'") as $line) {
        $quantity = (int) $line['quantity'];
        $counted = ($back === null) ? $quantity : min($quantity, (int) ($back[(int) $line['id']] ?? 0));

        if ($counted > 0) {
            $share = 1 - (float) ($kept[(int) $line['id']] ?? 0);
            $lines[] = array(
                'quantity'  => $counted,
                'price'     => (int) round((int) $line['price'] * $share),
                'tax_total' => (int) round((int) $line['tax_total'] * $share * $counted / $quantity),
            ) + $line;
        }
    }

    return $lines;
}

/**
 * Finishes a return whose worth its exchange order took to the last cent, as
 * soon as its goods are back or waived: it is marked refunded with 0, for no
 * money goes back. One with money left waits for its refund.
 *
 * @param int $return_id
 * @param int $user_id
 * @return bool whether it was finished now
 */
function pg_return_exchange_finish($return_id, $user_id = 0)
{
    $return = pg_return_load($return_id);

    if (!$return || !pg_return_can_refund($return) || !pg_return_exchange_settled($return)) {
        return false;
    }

    $done = pg_return_refund((int) $return['id'], array('amount' => 0, 'method' => 'manual', 'notify' => false), $user_id);

    return $done['ok'];
}
