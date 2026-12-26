<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One refund's own name at a payment service, and how a driver's
 * refund_result() finds it among the refunds the service lists.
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
 * The name a refund carries at the service (the orders row's refund_key), ''
 * when it was given none or one of another shape. Pure.
 *
 * @param mixed $order
 * @return string
 */
function pg_payment_refund_key($order)
{
    $key = is_array($order) ? ($order['refund_key'] ?? '') : '';

    return (is_string($key) && (preg_match('/^[0-9a-f]{40}$/D', $key) === 1)) ? $key : '';
}

/**
 * Finds one refund among those a service lists for the payment: the answer of
 * refund_result(). It is told by the name it was sent with. A refund of the
 * same amount without a name, made since, may have been made by hand in its
 * place; that, and whatever else does not say it for certain, is unclear. Pure.
 *
 * @param array $sent    key, amount (hundredths), at (Unix time); step, the
 *                       hundredths the service rounds an amount to (1)
 * @param array $refunds each: key ('' for none), amount (hundredths or null),
 *                       state ('refunded', 'pending', 'failed', '' when the
 *                       service does not say), reference, at (Unix time or null)
 * @param bool  $whole   the list holds every refund of the payment
 * @return array an answer
 */
function pg_payment_refund_found(array $sent, array $refunds, $whole = true)
{
    $key = (string) ($sent['key'] ?? '');
    $amount = (int) ($sent['amount'] ?? 0);
    $step = max(1, (int) ($sent['step'] ?? 1));
    $is_amount = function ($other) use ($amount, $step) {
        return abs((int) $other - $amount) < $step;
    };
    $ours = array();
    $like = false;

    foreach ($refunds as $refund) {
        if (($key !== '') && ((string) $refund['key'] === $key)) {
            $ours[] = $refund;
        } elseif (((string) $refund['key'] === '') && ($refund['state'] !== 'failed')
            && (($refund['amount'] === null) || $is_amount($refund['amount']))
            // The two clocks may differ by a few minutes.
            && (($refund['at'] === null) || ((int) $refund['at'] >= (int) ($sent['at'] ?? 0) - 300))) {
            $like = true;
        }
    }

    // One refund can be listed in parts, one for each line it was taken from.
    $states = array_values(array_unique(array_column($ours, 'state')));

    if ((count($states) === 1) && ($states[0] !== '') && $is_amount(array_sum(array_column($ours, 'amount')))) {
        return array('success' => true, 'status' => $states[0], 'amount' => $amount, 'refund_reference' => (string) $ours[0]['reference']);
    }

    if (($key !== '') && ($ours === array()) && !$like && $whole) {
        return array('success' => true, 'status' => 'none');
    }

    return pg_payment_refund_unknown('');
}

/**
 * The answer of refund_result() when the service did not say what became of
 * the refund.
 *
 * @param string $message the service's or the transport's words, for the log
 * @return array an answer
 */
function pg_payment_refund_unknown($message)
{
    return pg_payment_unclear(lang('The payment service did not say what became of this refund. Look for it on the service\'s own screen.'), array('message' => (string) $message));
}
