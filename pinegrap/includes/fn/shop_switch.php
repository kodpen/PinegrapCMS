<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's switch (Site Settings > Features) for the classic shop pages
 * and the endpoints they post to. While it is off the pages draw nothing and
 * the endpoints refuse before they write an order, a line or a session
 * value. An order already placed is read by other pages, and a payment that
 * was already started may still be finished (pg_shop_off_refuse_return()).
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
 * Whether the shop is switched off.
 *
 * @param bool|null $on null reads the site's switch
 * @return bool
 */
function pg_shop_off($on = null)
{
    if ($on === null) {
        $on = defined('ECOMMERCE') && (ECOMMERCE === true);
    }

    return !$on;
}

/**
 * Whether a form's choice is refused because it needs the shop: the shop is
 * switched off and the stored record does not have the choice already. Pure
 * with $on given.
 *
 * @param mixed     $value  the choice sent
 * @param array     $shop   the choices that need the shop
 * @param string    $stored the stored record's choice, '' for a new record
 * @param bool|null $on     null reads the site's switch
 * @return bool
 */
function pg_shop_choice_refused($value, array $shop, $stored, $on = null)
{
    return is_string($value) && in_array($value, $shop, true) && ($value !== (string) $stored) && pg_shop_off($on);
}

/**
 * A form's options (label => value) without the choices that need the shop
 * while it is switched off. The one the stored record already has stays in
 * its place, marked, so that the record opens and saves as it is. Pure with
 * $on given.
 *
 * @param array     $options label => value
 * @param array     $shop    the choices that need the shop
 * @param string    $stored  the stored record's choice, '' for a new record
 * @param bool|null $on      null reads the site's switch
 * @return array label => value
 */
function pg_shop_choices(array $options, array $shop, $stored, $on = null)
{
    if (!pg_shop_off($on)) {
        return $options;
    }

    $left = array();

    foreach ($options as $label => $value) {
        if (pg_shop_choice_refused($value, $shop, $stored, $on)) {
            continue;
        }

        $left[in_array($value, $shop, true) ? $label . ' (' . lang('shop off') . ')' : $label] = $value;
    }

    return $left;
}

/**
 * Whether a classic page has no feed because the shop is switched off: the
 * feed of an Order Form, Catalog or Catalog Detail page lists the products
 * the page draws only while the shop is on. The page's head leaves out its
 * product data (structured data, the item's title, description and share
 * picture) by the same rule. Pure with $on given.
 *
 * @param string    $page_type the page's type
 * @param bool|null $on        null reads the site's switch
 * @return bool
 */
function pg_shop_off_page_feed($page_type, $on = null)
{
    return in_array((string) $page_type, array('order form', 'catalog', 'catalog detail'), true) && pg_shop_off($on);
}

/**
 * Ends the request with an error screen while the shop is switched off.
 *
 * @return void
 */
function pg_shop_off_refuse()
{
    if (!pg_shop_off()) {
        return;
    }

    output_error(lang('E-commerce is not enabled on this site.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

/**
 * Whether the designer's order view may go on to the order asked for: always
 * while the shop is on, only to the order this session has just completed
 * while it is off. The widget's own access rule still decides who reads the
 * order. Pure with $on given.
 *
 * @param mixed     $order_id           the order asked for, 0 for none
 * @param mixed     $completed_order_id the session's completed order, 0 for none
 * @param bool|null $on                 null reads the site's switch
 * @return bool
 */
function pg_shop_off_order_drawn($order_id, $completed_order_id, $on = null)
{
    return !pg_shop_off($on) || (((int) $order_id > 0) && ((int) $order_id === (int) $completed_order_id));
}

/**
 * Whether a visitor coming back from a payment service while the shop is off
 * may go on to finish the order: the session holds one still waiting for its
 * payment. Pure.
 *
 * @param int    $order_id the session's order, 0 for none
 * @param string $status   that order's status, '' when there is none
 * @return bool
 */
function pg_shop_off_return_goes_on($order_id, $status)
{
    return ((int) $order_id > 0) && ((string) $status === 'incomplete');
}

/**
 * The check for a visitor coming back from a payment service. The payment was
 * started before the shop was switched off and may already be taken, so an
 * order waiting for it is finished, and one the service's own message has
 * completed leads to its receipt. With neither the request is refused, as it
 * would open a new, empty order.
 *
 * @param string $type_value order_preview or express_order
 * @param mixed  $mode       the request's mode parameter
 * @return void
 */
function pg_shop_off_refuse_return($type_value, $mode)
{
    if (!pg_shop_off()) {
        return;
    }

    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $status = ($order_id > 0) ? (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") : '';

    if (pg_shop_off_return_goes_on($order_id, $status)) {
        return;
    }

    // init.php lets go of a completed order only while the shop is on, and
    // the receipt is shown only for an order the session no longer holds.
    unset($_SESSION['ecommerce']['order_id']);

    pg_payment_return_receipt($type_value, $mode);
    pg_shop_off_refuse();
}
