<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the code of an order gave it. A code is kept on the order also when
 * it gave nothing, because another offer took more off or the order did not
 * meet the code's conditions. Loaded by its callers.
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
 * Whether one of an order's offers is reached by this offer code. Pure.
 *
 * @param array  $offers     pg_order_used_offers(); an offer that is gone has
 *                           no code
 * @param string $offer_code
 * @return bool
 */
function pg_order_offer_code_gave(array $offers, $offer_code)
{
    if ((string) $offer_code === '') {
        return false;
    }

    foreach ($offers as $offer) {
        if (pg_offer_codes_same($offer['code'] ?? '', $offer_code)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the order used the offer its key code opens.
 *
 * @param int        $order_id
 * @param array|null $key_code pg_order_key_code()
 * @return bool
 */
function pg_order_key_code_gave($order_id, $key_code)
{
    return $key_code && pg_order_offer_code_gave(pg_order_used_offers($order_id), $key_code['offer_code']);
}

/**
 * The code written beside an order's discount: the order's own code when the
 * discount is of its offer, '' when it is of another. An offer deleted since
 * cannot be told apart, so the order's code stands.
 *
 * @param array $order an orders row: special_offer_code, discount_offer_id
 * @return string
 */
function pg_order_discount_code(array $order)
{
    $code = (string) ($order['special_offer_code'] ?? '');
    $offer_id = (int) ($order['discount_offer_id'] ?? 0);
    $offer = (($code !== '') && ($offer_id > 0)) ? db_item("SELECT code FROM offers WHERE id = '" . $offer_id . "'") : null;

    if (!$offer) {
        return $code;
    }

    $key_code = pg_order_key_code($code);
    $gave = pg_order_offer_code_gave(array($offer), $code)
        || ($key_code && pg_order_offer_code_gave(array($offer), $key_code['offer_code']));

    return $gave ? $code : '';
}
