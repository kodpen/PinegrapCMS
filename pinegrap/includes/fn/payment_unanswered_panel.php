<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The note on View Order about a payment that was sent and had no answer
 * (payment_unanswered.php), with the button that lets the order be paid again.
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
 * The note above the order, '' when no payment of it waits for a check.
 *
 * @param array  $order   orders row: id, status, transaction_id
 * @param string $token   get_token_field()
 * @param string $send_to the screen's way back
 * @return string HTML
 */
function pg_payment_unanswered_panel(array $order, $token, $send_to = '')
{
    $mark = (string) ($order['transaction_id'] ?? '');
    $read = (($order['status'] ?? '') === 'incomplete') ? pg_payment_unanswered_read($mark) : null;

    if ($read === null) {
        return '';
    }

    $service = pg_payment_unanswered_ways()[$read['way']];
    $title = lang(array('string' => 'A payment through {var:1} had no answer', 'vars' => array($service)));
    $text = lang(array('string' => 'The payment was sent on {var:1}. The money may have been taken, so this order cannot be paid again until you have looked for the payment on {var:2}\'s own screen.', 'vars' => array(pg_payment_unanswered_when($read), $service)));
    $confirm = lang(array('string' => 'First look for this payment on {var:1}\'s own screen. If the money was taken, give it back there. Then let the customer pay this order again.', 'vars' => array($service)));

    return '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 pg-print-none" id="payment_unanswered" role="alert">
            <i class="bi bi-credit-card" aria-hidden="true"></i>
            <div class="flex-grow-1 text-break" style="flex-basis: 20rem"><strong>' . h($title) . '</strong><br>' . h($text) . '</div>
            <form method="post" class="d-flex flex-wrap gap-3 disable_shortcut">
                ' . $token . '
                <input type="hidden" name="id" value="' . (int) $order['id'] . '">
                <input type="hidden" name="send_to" value="' . h($send_to) . '">
                <input type="hidden" name="payment_unanswered" value="' . h($mark) . '" autocomplete="off">
                <button type="submit" name="submit_payment_unanswered" value="lift" class="pg-button pg-button-fill" data-confirm-content="' . h($confirm) . '">' . h(lang('I Checked: Allow Payment')) . '</button>
            </form>
        </div>';
}
