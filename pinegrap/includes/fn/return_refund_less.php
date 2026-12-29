<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the return invoice screen says when a return gave back less money than
 * its goods are worth.
 *
 * Loaded by its callers.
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
 * The warning for a refund smaller than the return's worth. The return
 * invoice opens with the whole pieces, so issued as it stands it credits the
 * full price and the order then asks for the difference to be paid out. Pure.
 *
 * @param int      $amount what was refunded, minor units; 0 when the money
 *                         went back another way
 * @param int      $worth  what the return was still worth before the refund
 * @param callable $money  minor units to text
 * @return string '' when the refund covers the goods
 */
function pg_return_refund_less_text($amount, $worth, callable $money)
{
    $amount = (int) $amount;
    $worth = (int) $worth;

    if (($amount <= 0) || ($amount >= $worth)) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} was refunded, but the goods are worth {var:2}. Issued with whole pieces, the return invoice leaves the store owing the customer {var:3}. To credit only what was refunded, lower the quantity: 0.5 is half of one piece.',
        'vars'   => array($money($amount), $money($worth), $money($worth - $amount)),
    ));
}
