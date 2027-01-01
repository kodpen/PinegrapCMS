<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The refund attempts of an order on View Order (order_refund_attempts.php):
 * the note about one that waits for a clear answer, with what settles it; the
 * note about a refund that came back, with "Send it again"; and what those
 * buttons do.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');

/**
 * Whether a person may say from the service's own screen how an attempt
 * ended: a manager and above.
 *
 * @param array $user role
 * @return bool
 */
function pg_refund_attempt_may_check(array $user)
{
    return (int) ($user['role'] ?? 9) <= 2;
}

/**
 * The note above the order, '' when no attempt asks for anything.
 *
 * @param array  $order   orders row
 * @param array  $user    who looks
 * @param string $token   get_token_field()
 * @param string $send_to the screen's way back
 * @return string HTML
 */
function pg_refund_attempt_panel(array $order, array $user, $token, $send_to = '')
{
    $attempt = pg_refund_attempt_open((int) $order['id']);
    $again = ($attempt === null) ? pg_refund_attempt_to_send_again($order) : null;

    if (($attempt === null) && ($again === null)) {
        return '';
    }

    $shown = ($attempt !== null) ? $attempt : $again;
    $service = pg_payment_provider_label((string) $shown['payment_service']);
    $money = pg_order_money($order, (int) $shown['amount']);
    $when = get_absolute_time(array('timestamp' => (int) $shown['created_at'], 'format' => 'plain_text'));
    $button = function ($value, $label, $class, $confirm = '') {
        return '<button type="submit" name="submit_refund_attempt" value="' . $value . '" class="pg-button ' . $class . '"' . (($confirm !== '') ? ' data-confirm-content="' . h($confirm) . '"' : '') . '>' . h($label) . '</button>';
    };
    $buttons = '';

    if ($again !== null) {
        $tone = 'danger';
        $title = lang(array('string' => 'A refund of {var:1} came back', 'vars' => array($money)));
        $text = pg_refund_attempt_came_back_text($order, $again, pg_refund_attempt_return_invoice($order));

        if (pg_payment_refund_driver($order) !== '') {
            $buttons = $button('again', lang('Send It Again'), 'pg-button-fill',
                lang(array('string' => 'Send {var:1} back to the customer through {var:2} once more?', 'vars' => array($money, $service))));
        }
    } elseif (!pg_refund_attempt_is_unclear($attempt, time())) {
        $tone = 'info';
        $title = lang(array('string' => 'A refund of {var:1} is being sent', 'vars' => array($money)));
        $text = lang(array('string' => 'Refund attempt {var:1} was sent to {var:2} on {var:3} and has no answer yet. Open the order again in a few minutes.', 'vars' => array((int) $attempt['id'], $service, $when)));
    } else {
        $tone = 'warning';
        $title = lang(array('string' => 'A refund of {var:1} has no clear answer', 'vars' => array($money)));
        $text = lang(array('string' => 'Refund attempt {var:1} was sent to {var:2} on {var:3}. The money may have gone out, so no other refund of this order is sent until this one is settled.', 'vars' => array((int) $attempt['id'], $service, $when)));

        if (pg_refund_attempt_can_ask($attempt)) {
            $buttons .= $button('ask', lang(array('string' => 'Ask {var:1} Again', 'vars' => array($service))), 'pg-button-fill');
        }

        if (pg_refund_attempt_may_check($user)) {
            $text .= ' ' . lang(array('string' => 'If you looked for it on {var:1}\'s own screen, say what you found.', 'vars' => array($service)));
            $buttons .= $button('paid', lang('I Checked: It Went Out'), 'pg-button-quiet',
                lang(array('string' => 'You found this refund of {var:1} on {var:2}\'s own screen? It is recorded on the order, and nothing is sent.', 'vars' => array($money, $service))))
                . $button('not_paid', lang('I Checked: It Did Not'), 'pg-button-quiet',
                    lang(array('string' => 'This refund of {var:1} is not on {var:2}\'s own screen? Nothing is recorded, and the order can be refunded again. If the money did go out, it could then be sent twice.', 'vars' => array($money, $service))));
        } elseif ($buttons === '') {
            $text .= ' ' . lang(array('string' => 'A manager has to look for it on {var:1}\'s own screen.', 'vars' => array($service)));
        }
    }

    return '<div class="alert theme-' . $tone . ' d-flex flex-wrap align-items-center gap-3 pg-print-none" id="refund_attempt" role="alert">
            <i class="bi bi-arrow-return-left" aria-hidden="true"></i>
            <div class="flex-grow-1 text-break" style="flex-basis: 20rem"><strong>' . h($title) . '</strong><br>' . h($text) . '</div>'
        . (($buttons !== '') ? '
            <form method="post" class="d-flex flex-wrap gap-3 disable_shortcut">
                ' . $token . '
                <input type="hidden" name="id" value="' . (int) $order['id'] . '">
                <input type="hidden" name="send_to" value="' . h($send_to) . '">
                <input type="hidden" name="refund_attempt" value="' . (int) $shown['id'] . '" autocomplete="off">
                ' . $buttons . '
            </form>' : '') . '
        </div>';
}

/**
 * The refunds of an order that came back, for the Payment card: how much was
 * sent, when it came back and whether it was sent again.
 *
 * @param array $order
 * @return array each: money, note (plain text)
 */
function pg_refund_attempts_came_back_rows(array $order)
{
    if (!pg_refund_attempts_ready()) {
        return array();
    }

    $rows = db_items("SELECT order_refund_attempts.amount, order_refund_attempts.settled_at, order_refunds.amount_cents FROM order_refund_attempts
        INNER JOIN order_refunds ON order_refunds.id = order_refund_attempts.order_refund_id
        WHERE (order_refund_attempts.order_id = '" . (int) $order['id'] . "') AND (order_refund_attempts.status = 'refused')
        ORDER BY order_refund_attempts.id");

    return array_map(function ($row) use ($order) {
        $vars = array(get_absolute_time(array('timestamp' => (int) $row['settled_at'], 'format' => 'plain_text')));

        return array(
            'money' => pg_order_money($order, (int) $row['amount']),
            'note'  => ((int) $row['amount_cents'] > 0)
                ? lang(array('string' => 'came back on {var:1}, sent again since', 'vars' => $vars))
                : lang(array('string' => 'came back on {var:1}', 'vars' => $vars)),
        );
    }, is_array($rows) ? $rows : array());
}

/**
 * What a button of the note does.
 *
 * @param string $action     ask, paid, not_paid or again
 * @param int    $attempt_id
 * @param int    $order_id   the order of the screen
 * @param array  $user       who pressed it, already allowed to refund
 * @return array ok, text (plain), settled (pg_refund_attempt_settle() or null)
 */
function pg_refund_attempt_act($action, $attempt_id, $order_id, array $user)
{
    $attempt = pg_refund_attempt_load($attempt_id);
    $user_id = (int) ($user['id'] ?? 0);

    if (($attempt === null) || ((int) $attempt['order_id'] !== (int) $order_id)) {
        return array('ok' => false, 'text' => lang('This refund attempt could not be found.'), 'settled' => null);
    }

    if ($action === 'again') {
        $sent = pg_refund_attempt_send_again((int) $attempt['id'], $user_id);

        return array('ok' => $sent['ok'], 'text' => $sent['ok'] ? trim(lang('The refund was sent again.') . ' ' . $sent['short']) : $sent['error'], 'settled' => null);
    }

    if (($action !== 'ask') && !pg_refund_attempt_may_check($user)) {
        return array('ok' => false, 'text' => lang('Only a manager can say how a refund attempt ended.'), 'settled' => null);
    }

    $paid = ($action === 'paid');
    $done = ($action === 'ask')
        ? pg_refund_attempt_ask($attempt, $user_id)
        : pg_refund_attempt_settle((int) $attempt['id'], $paid, array('by' => 'person', 'user_id' => $user_id));

    if (!$done['ok']) {
        return array('ok' => false, 'text' => $done['error'], 'settled' => null);
    }

    if ($action === 'ask') {
        $paid = in_array($done['found'], array('refunded', 'pending'), true);
    }

    return array('ok' => true, 'settled' => $paid ? $done : null, 'text' => $paid
        ? lang('The money went out: the refund is recorded on the order. Nothing was sent.')
        : lang('The money did not go out: nothing is recorded, and the order can be refunded again.'));
}
