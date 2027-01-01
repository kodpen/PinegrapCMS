<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what became of the money of an order a change cancelled. A
 * cancellation goes through whether or not the payment went back, so whoever
 * applied it is told which: refunded, to be given back by hand, or with no
 * clear answer from the payment service. The words are the order screen's.
 *
 * Read from the order as it is now, not kept with the change: once the refund
 * is marked as processed the card stops asking for it.
 *
 * Loaded with require_once where a cancelled order's change is written or
 * shown.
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
 * What is said of an order's money after a cancellation or a refund, by the
 * order's id, with the way to the order.
 *
 * @param int        $order_id
 * @param array|null $outcome  ws_order_money_left()
 * @return array|null ws_order_money_left() and link (text, url); null for no such order
 */
function ws_order_money_notice($order_id, $outcome = null)
{
    $order = ((int) $order_id > 0) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    return (is_array($order) && $order) ? ws_order_money_left($order, $outcome) + array(
        'link' => array('text' => lang('Open the order'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $order_id),
    ) : null;
}

/**
 * What became of an order's money.
 *
 * @param array      $order   an orders row
 * @param array|null $outcome of the write just made; null reads a cancelled
 *                            order as it is now. refund_status ('', refunded,
 *                            manual_required, failed, pending),
 *                            payment_by_hand (whether staff give payment
 *                            money back), refund_refusal (the payment
 *                            service's words), amount (that money in minor
 *                            units of the order's currency; left out, what
 *                            the cancelled order owes)
 * @return array state: '' (nothing was owed), refunded, by_hand, unclear;
 *               mark: a few words for a folded card, '' when nothing is left
 *               to do; lines: plain sentences
 */
function ws_order_money_left($order, $outcome = null)
{
    $left = array('state' => '', 'mark' => '', 'lines' => array());

    $cancelled = ((string) ($order['status'] ?? '') === 'cancelled');

    if (!$cancelled && ($outcome === null)) {
        return $left;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_refunds.php');

    $status = (string) ($outcome['refund_status'] ?? ($order['refund_status'] ?? ''));
    $attempt = pg_refund_attempt_open((int) $order['id']);

    if (($status === '') && ($attempt === null)) {
        return $left;
    }

    $owed = $cancelled ? pg_order_cancel_refund_owed($order) : array('payment' => 0, 'gift_card' => 0);
    $sent = 0;

    if (isset($outcome['amount'])) {
        $owed['payment'] = max(0, (int) $outcome['amount']);
    } elseif ($cancelled && ($status !== 'refunded')) {
        // A till may have paid a part back for a return before the cancel.
        $rest = pg_credit_refund_cancel_owed($order, $owed);
        $owed['payment'] = $rest['payment'];
        $sent = $rest['sent'];
    }

    // A payment the service gave back leaves the cards' part to staff; the
    // same status after "Mark refund as processed" leaves nothing.
    $cards = ($owed['gift_card'] > 0) && (($status !== 'refunded') || ws_order_money_voided((int) $order['id']));
    $total = $cards ? $owed['gift_card'] : 0;
    $plain = function ($html) {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    };
    $money = function ($cents) use ($order) {
        return ws_order_money_out($order, $cents);
    };

    if ($attempt !== null) {
        // The money may have gone: nobody is told to send it once more.
        $left['state'] = 'unclear';
        $left['mark'] = lang('No clear answer about the refund');
        $left['lines'][] = pg_refund_attempt_held_text($order, $attempt);
    } elseif ($status === 'refunded') {
        $left['state'] = $cards ? 'by_hand' : 'refunded';
        $left['lines'][] = (pg_credit_refund_card_id((string) ($order['refund_reference'] ?? '')) > 0)
            ? lang('The money of this order was given as store credit.')
            : lang('The payment has been refunded.');
    } elseif (pg_order_refund_waits($status)) {
        $left['state'] = 'by_hand';

        $back = ($sent > 0) ? lang(array('string' => '{var:1} was paid back already, as the ERP records.', 'vars' => $money($sent))) : '';

        // Card money alone sets the same status.
        if (($sent > 0) && ($owed['payment'] <= 0)) {
            $left['lines'][] = $back . ' ' . lang('Mark the refund as processed on the order\'s screen.');
        } elseif (is_array($outcome) ? !empty($outcome['payment_by_hand']) : (($owed['payment'] > 0) || !$cards)) {
            $provider = pg_payment_provider_name($order);
            $total += $owed['payment'];
            $left['lines'][] = trim((($owed['payment'] > 0) ? lang(array('string' => 'To give back by hand: {var:1}.', 'vars' => $money($owed['payment']))) . ' ' : '')
                . ((($owed['payment'] <= 0) && pg_order_cancel_nothing_left($order))
                    ? lang('Nothing is left to give back: the money pays another invoice, or its receipt was cancelled.')
                    : $plain(pg_order_refund_instruction(pg_order_refund_way($order), $provider))));
            $left['lines'][] = $back;
            $left['lines'][] = $plain(pg_order_refund_refusal_text($provider, $outcome['refund_refusal'] ?? ''));
        }
    }

    if ($cards) {
        foreach (pg_order_cancel_parts_lines(pg_order_cancel_parts_of($order), $money, false) as $line) {
            $left['lines'][] = lang($line);
        }
    }

    if ($left['state'] === 'by_hand') {
        $left['mark'] = ($total > 0) ? lang(array('string' => '{var:1} to give back by hand', 'vars' => $money($total))) : lang('Refund Pending');
    }

    $left['lines'] = array_values(array_filter($left['lines'], 'strlen'));

    return $left;
}

/**
 * Whether the cancellation itself had the payment service give the payment
 * back.
 *
 * @param int $order_id
 * @return bool
 */
function ws_order_money_voided($order_id)
{
    return pg_refund_attempts_ready()
        && ((int) db_value("SELECT COUNT(*) FROM order_refund_attempts WHERE order_id = '" . (int) $order_id . "' AND source = 'cancel' AND status = 'done'") > 0);
}

/**
 * The order an applied change cancelled; 0 for any other change. No card
 * cancels many orders at once (ws_bulk_input()). Pure.
 *
 * @param array $row ws_ai_changes: record_type, action, record_id, status, fields
 * @return int
 */
function ws_order_money_cancelled($row)
{
    if (((string) ($row['record_type'] ?? '') !== 'order') || ((string) ($row['action'] ?? '') !== 'update') || ((string) ($row['status'] ?? '') !== 'applied')) {
        return 0;
    }

    $values = array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name');

    return (($values['status'] ?? '') === 'cancelled') ? (int) $row['record_id'] : 0;
}

/**
 * What the order an applied change cancelled came to.
 *
 * @param array $row ws_ai_changes
 * @return array|null ws_order_money_notice(); null for any other change
 */
function ws_order_money_of_change($row)
{
    return ws_order_money_notice(ws_order_money_cancelled($row));
}

/**
 * The entries of ws_changes_map() with the money their cancelled orders still
 * owe, in the place of what a look at an applied card finds
 * (change_after_look.php), which no order has: the words of the folded line,
 * the sentences and the way to the order.
 *
 * @param array[] $rows ws_ai_changes
 * @param array   $map  message or request id => entries
 * @return array
 */
function ws_order_money_told($rows, $map)
{
    $rows = array_column(array_filter($rows, 'ws_order_money_cancelled'), null, 'id');

    foreach ($rows ? $map : array() as $key => $entries) {
        foreach ($entries as $index => $entry) {
            $row = $rows[(int) ($entry['id'] ?? 0)] ?? null;
            $left = ($row && empty($entry['hidden'])) ? ws_order_money_of_change($row) : null;

            if ($left && ($left['mark'] !== '')) {
                $map[$key][$index]['found'] = array(
                    'request' => 0,
                    'message' => 0,
                    'line'    => $left['mark'],
                    'lines'   => $left['lines'],
                    'link'    => $left['link'],
                    'owed'    => true,
                    'fix'     => false,
                );
            }
        }
    }

    return $map;
}

/**
 * How an assistant is told of an applied cancellation, after the word
 * "applied": it says the money went back only where it did.
 *
 * @param array $row ws_ai_changes, its fields empty where the asker may not read them
 * @return string '' for any other change
 */
function ws_order_money_state_told($row)
{
    $left = ws_order_money_of_change($row);

    if ($left === null) {
        return '';
    }

    return '; ' . (($left['state'] === '') ? 'this cancellation gave no payment back, and none is owed' : 'the money: ' . implode(' ', $left['lines']));
}
