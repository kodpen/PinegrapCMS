<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a step that cancels an order gives back, said before a
 * chain starts. It asks what the cancellation itself will ask, so the window
 * names the sum the card names afterwards (change_order_money_left.php), in
 * the words of the order screen's cancel box.
 *
 * Loaded with require_once by the card of a chain (change_chain_card.php).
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
 * What cancelling an order now would give back, and who gives it.
 *
 * @param int $order_id
 * @param int $refunded what earlier steps refund of it first, in minor units
 *                      of the order's currency
 * @return array|null amount ('' where the sentence names it), where, by_itself
 *                    (whether the payment service is asked to send it); null
 *                    when nothing goes back
 */
function ws_order_money_ahead($order_id, $refunded = 0)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
    $row = pg_order_cancel_row($order_id);

    if (!is_array($order) || ($row === null) || in_array((string) $order['status'], array('cancelled', 'incomplete'), true)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_refunds.php');

    if ((int) $refunded > 0) {
        $order['refunded_amount'] = (int) ($order['refunded_amount'] ?? 0) + (int) $refunded;
        $row['refunded_amount'] = (int) $row['refunded_amount'] + (int) $refunded;
    }

    // As ws_change_write_order() cancels: the site's own setting, and nobody
    // to confirm money that pays another invoice, which refuses the step.
    $plan = pg_order_cancel_settle($row, false, null, false);

    if ($plan['asks']) {
        return null;
    }

    if (is_array($plan['attempt'])) {
        return array('amount' => '', 'where' => pg_refund_attempt_held_text($order, $plan['attempt']), 'by_itself' => false);
    }

    $owed = pg_order_cancel_refund_owed($order);
    $by_itself = ($plan['action'] === 'void');
    $payment = 0;
    $said = array();

    if ($by_itself) {
        $payment = (int) $owed['payment'];
    } elseif ($plan['action'] === 'manual') {
        // A till may have paid a part back for a return already.
        $payment = (int) pg_credit_refund_cancel_owed($order, $owed)['payment'];
    }

    if ($payment > 0) {
        $said[] = $by_itself ? lang('Back the way it was paid, where the payment service can send it.') : ws_order_money_ahead_by_hand($order);
    }

    if ($owed['gift_card'] > 0) {
        $money = function ($cents) use ($order) {
            return ws_order_money_out($order, $cents);
        };

        foreach (pg_order_cancel_parts_lines(pg_order_cancel_parts_of($order), $money, true) as $line) {
            $said[] = lang($line);
        }
    }

    return $said ? array(
        'amount'    => ($payment > 0) ? ws_order_money_out($order, $payment) : '',
        'where'     => implode(' ', $said),
        'by_itself' => $by_itself,
    ) : null;
}

/**
 * The cancel box's sentence of a payment staff give back: by transfer, over
 * the counter or on the provider's own screen. The sum stands beside it, so
 * the plan it is worded from names none.
 *
 * @param array $order an orders row
 * @return string plain text
 */
function ws_order_money_ahead_by_hand($order)
{
    $plan = array('action' => 'manual');
    $way = pg_order_refund_way($order);
    $effects = pg_order_cancel_effects(array('payment' => $plan, 'transfer' => ($way === 'Offline Payment'), 'counter' => ($way === '')));

    if (($way !== '') && ($way !== 'Offline Payment')) {
        $effects = pg_payment_provider_cancel_effects($effects, $plan, h(pg_payment_provider_name($order)), '', '');
    }

    $text = array_column($effects, 'text', 'key')['payment'] ?? '';

    return html_entity_decode(strip_tags(lang($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * What the window says of a step that cancels an order. Another step can be
 * about the same money: what an earlier one refunds is no longer the
 * cancellation's to give back, and what a later one gives as store credit is
 * named there. A step can be left out before the press, so each line says
 * beside which it holds.
 *
 * @param array   $row  ws_ai_changes, the step
 * @param array[] $rows the chain's
 * @return array[] amount, where, with (the position of the step it holds
 *                 beside), instead (of the step it holds without); 0 for none
 */
function ws_order_money_ahead_lines($row, $rows)
{
    $id = (int) $row['record_id'];
    $refunds = 0;
    $refund_step = 0;
    $credit_step = 0;

    foreach ($rows as $other) {
        if (((string) $other['record_type'] !== 'order') || ((int) $other['record_id'] !== $id)
            || !in_array((string) $other['status'], array('pending', 'failed', 'stale'), true)) {
            continue;
        }

        $position = (int) $other['chain_position'];

        if (((string) $other['action'] === 'refund') && ($position < (int) $row['chain_position'])) {
            $refunds += (int) (array_column((array) json_decode((string) $other['fields'], true), 'to', 'name')['amount'] ?? 0);
            $refund_step = $position;
        } elseif (((string) $other['action'] === 'credit') && ($position > (int) $row['chain_position'])) {
            $credit_step = $position;
        }
    }

    $lines = array();
    $add = function ($ahead, $with, $instead) use (&$lines) {
        if ($ahead !== null) {
            $lines[] = array('amount' => $ahead['amount'], 'where' => $ahead['where'], 'with' => $with, 'instead' => $instead);
        }
    };
    $ahead = ws_order_money_ahead($id);

    if ($refund_step > 0) {
        $add(ws_order_money_ahead($id, $refunds), $refund_step, 0);
        $add($ahead, 0, $refund_step);
    } else {
        // Money the service sends back by itself is not left for the credit.
        $add($ahead, 0, ($ahead !== null) && !$ahead['by_itself'] ? $credit_step : 0);
    }

    return $lines;
}
