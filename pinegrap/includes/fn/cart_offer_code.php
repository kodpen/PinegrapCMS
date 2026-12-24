<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the designed cart says about an offer code it has taken: whether an
 * offer of the code holds for the cart, and the classic cart's sentence when
 * its conditions are not met. Used by cart_action.php. Loaded by its callers.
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
 * Whether a code gives the cart something: one of its offers is on the cart,
 * or its conditions are met. The offers on the cart are looked at first: a
 * product discount lowers the subtotal, and the offer that gave it may no
 * longer reach its own minimum. Pure but for $valid.
 *
 * @param array    $offers      the code's running offers (id, scope)
 * @param int[]    $used_ids    the offers on the cart
 * @param int[]    $ship_to_ids the cart's recipients
 * @param bool     $recipients  whether an offer may hold for one recipient alone
 * @param callable $valid       validate_offer(): offer id, recipient id
 * @return bool
 */
function pg_cart_offer_code_applies($offers, $used_ids, $ship_to_ids, $recipients, $valid)
{
    $used_ids = array_map('intval', $used_ids);

    foreach ($offers as $offer) {
        if (in_array((int) $offer['id'], $used_ids, true)) {
            return true;
        }
    }

    foreach ($offers as $offer) {
        $places = ($recipients && ($offer['scope'] !== 'order')) ? $ship_to_ids : array(0);

        foreach ($places as $ship_to_id) {
            if ($valid($offer['id'], $ship_to_id)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The classic cart's sentence for a code whose conditions are not met. The
 * code's offers are named by their messages, each once. Pure.
 *
 * @param array $offers the code's running offers (code, description)
 * @return string HTML
 */
function pg_cart_offer_code_not_met_text($offers)
{
    $names = array();

    foreach ($offers as $offer) {
        $name = (string) pg_tr_data_text(pg_offer_public_label($offer));
        $names += array(trim(mb_strtolower($name)) => h($name));
    }

    return lang(array(
        'string' => 'The {var:1} that you entered ({var:2}) is valid, but the offer cannot be applied to your {var:3} until the requirements of the offer are met.',
        'vars'   => array(h(lang('Special Offer Code')), implode(', ', $names), h(lang('Shopping Cart'))),
    ));
}

/**
 * What the shopper is told when the code just taken gives the cart nothing
 * yet. Asked after apply_offers_to_cart().
 *
 * @param int    $order_id
 * @param string $code the code as typed, an offer's or a key code
 * @return string HTML, '' when the code applies
 */
function pg_cart_offer_code_not_met($order_id, $code)
{
    $today = date('Y-m-d');
    $offers = array();

    foreach ((array) db_items("SELECT id, code, description, status, start_date, end_date, scope
        FROM offers WHERE code = '" . e(get_offer_code_for_special_offer_code($code)) . "'") as $offer) {
        if (pg_offer_is_running($offer, $today)) {
            $offers[] = $offer;
        }
    }

    $recipients = (ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE != 'single recipient');
    $ship_to_ids = $recipients ? (array) db_values("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "'") : array();

    if (pg_cart_offer_code_applies($offers, array_column(pg_order_used_offers($order_id), 'id'), $ship_to_ids, $recipients, 'validate_offer')) {
        return '';
    }

    return pg_cart_offer_code_not_met_text($offers);
}
