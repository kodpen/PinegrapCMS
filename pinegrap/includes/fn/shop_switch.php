<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's switch (Site Settings > Features) for the classic shop pages
 * and the endpoints they post to. While it is off the pages draw nothing and
 * the endpoints refuse before they write an order, a line or a session
 * value. An order already placed is read by other pages, and a payment that
 * was already started may still be finished (pg_shop_off_refuse_return()).
 * What goes on without the shop is counted here for the switch to say, and
 * what the shop still owes stays open by what it holds (pg_shop_part_open()).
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
 * Whether a part of the shop is open: always while the shop is on; while it
 * is off, what it still owes stays open as long as the part holds a record.
 * Every screen, job and endpoint of such a part asks here instead of the
 * switch, after the person's rights. A part is asked once a request. The
 * counter sale (counter) is open while the shop or the ERP is on.
 *
 * @param string    $part orders, returns, subscriptions, parcels, credit or
 *                        counter
 * @param bool|null $on   null reads the site's switch
 * @return bool
 */
function pg_shop_part_open($part, $on = null)
{
    static $held = array();

    if (!pg_shop_off($on)) {
        return true;
    }

    if (!isset($held[$part])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php');
        $held[$part] = pg_shop_owed_holds($part);
    }

    return $held[$part];
}

/**
 * Whether the pick and pack tables are there (step 11.0.264).
 *
 * @return bool
 */
function pg_pick_waves_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('pick_waves') && pg_schema_has('pick_wave_orders') && pg_schema_has('order_packs');
    }

    return $ready;
}

/**
 * An order's delivery date was changed, or the order restored: a shop that is
 * switched off looks again whether one can still be withdrawn from
 * (pg_withdrawal_order_still_open()).
 *
 * @return void
 */
function pg_shop_off_delivery_changed()
{
    if (pg_shop_off()) {
        pg_config_text_save('withdrawal_order_open', '');
    }
}

/**
 * Ends the request with an error screen while a part of the shop is closed
 * (pg_shop_part_open()).
 *
 * @param string $part
 * @return void
 */
function pg_shop_part_refuse($part)
{
    if (!pg_shop_part_open($part)) {
        output_error(lang('E-commerce is not enabled on this site.'));
    }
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
 * What going off touches: the subscriptions whose renewals wait while the
 * shop is off, the recurring payments a payment service charges by itself,
 * the returns that still wait on somebody, and the marketplaces whose orders
 * come in.
 *
 * @return array subscriptions, profiles, returns, marketplaces: how many of
 *               each
 */
function pg_shop_switch_goes_on()
{
    $facts = array('subscriptions' => pg_shop_switch_waiting(), 'profiles' => 0, 'returns' => 0, 'marketplaces' => 0);

    // The lines recurring_payment_job.php asks PayPal about: PayPal charges
    // them, so nothing here can hold them back.
    $facts['profiles'] = (int) db_value("SELECT COUNT(*) FROM order_items WHERE (recurring_profile_enabled = '1') AND (recurring_profile_id != '')");

    $facts['returns'] = (int) array_sum(array_intersect_key(pg_return_status_counts(), array_flip(pg_return_open_statuses())));

    if (pg_schema_has('marketplace_accounts')) {
        $facts['marketplaces'] = (int) db_value("SELECT COUNT(*) FROM marketplace_accounts WHERE status = 'active'");
    }

    return $facts;
}

/**
 * How many subscriptions the renewal job charges while the shop is on, and
 * none of which it charges while it is off.
 *
 * @return int
 */
function pg_shop_switch_waiting()
{
    return pg_subscriptions_ready() ? (int) db_value("SELECT COUNT(*) FROM subscriptions WHERE status IN ('active', 'past_due')") : 0;
}

/**
 * The sentence about pg_shop_switch_goes_on() beside the shop's switch, ''
 * when there is nothing to say: what going off does while the shop is on,
 * what stands while it is off. Each count leads to its screen. Pure but for
 * the language.
 *
 * @param array $facts pg_shop_switch_goes_on()
 * @param bool  $on    whether the shop is on
 * @return string HTML
 */
function pg_shop_switch_goes_on_sentence($facts, $on)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    $said = array();
    $panel = pg_product_picture_panel_url();

    foreach (array(
        'subscriptions' => array('view_subscriptions.php', '1 subscription waits, and a payment that falls due meanwhile is not charged later', '{var:1} subscriptions wait, and a payment that falls due meanwhile is not charged later'),
        'profiles'      => array('', '1 recurring payment is still charged by PayPal until it is ended there', '{var:1} recurring payments are still charged by PayPal until they are ended there'),
        'returns'       => array('view_returns.php?status=open', '1 return stays open', '{var:1} returns stay open'),
        'marketplaces'  => array('marketplace_settings.php', '1 marketplace gets no new stock from here but goes on selling what it was last told until the listings are closed there', '{var:1} marketplaces get no new stock from here but go on selling what they were last told until the listings are closed there'),
    ) as $kind => $line) {
        $count = (int) ($facts[$kind] ?? 0);

        if ($count <= 0) {
            continue;
        }

        $text = h(($count === 1) ? lang($line[1]) : lang(array('string' => $line[2], 'vars' => array($count))));
        $said[] = ($line[0] !== '') ? '<a href="' . h($panel . $line[0]) . '">' . $text . '</a>' : $text;
    }

    if (!$said) {
        return '';
    }

    return lang(array(
        'string' => $on ? 'When Commerce is switched off: {var:1}.' : 'While Commerce is off: {var:1}.',
        'vars'   => array(implode('; ', $said)),
    ));
}

/**
 * The line of the Subscriptions screen while the shop is off: how many
 * subscriptions wait. '' while the shop is on or when none does. Pure with
 * both arguments given.
 *
 * @param int|null  $waiting null counts them
 * @param bool|null $on      null reads the site's switch
 * @return string plain text
 */
function pg_shop_off_subscriptions_line($waiting = null, $on = null)
{
    if (!pg_shop_off($on)) {
        return '';
    }

    $waiting = ($waiting === null) ? pg_shop_switch_waiting() : (int) $waiting;

    if ($waiting <= 0) {
        return '';
    }

    return ($waiting === 1)
        ? lang('Commerce is switched off, so the renewal of 1 subscription waits. A date that passes meanwhile is not charged later: once Commerce is on again it goes on from its next date.')
        : lang(array(
            'string' => 'Commerce is switched off, so the renewals of {var:1} subscriptions wait. A date that passes meanwhile is not charged later: once Commerce is on again each goes on from its next date.',
            'vars'   => array(pg_format_number($waiting, 0)),
        ));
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
 * while the shop is on; while it is off, to the order this session has just
 * completed, and to any other while the shop holds placed orders. The
 * widget's own access rule still decides who reads the order.
 *
 * @param mixed     $order_id           the order asked for, 0 for none
 * @param mixed     $completed_order_id the session's completed order, 0 for none
 * @param bool|null $on                 null reads the site's switch
 * @param bool|null $open               null asks pg_shop_part_open('orders')
 * @return bool
 */
function pg_shop_off_order_drawn($order_id, $completed_order_id, $on = null, $open = null)
{
    if (!pg_shop_off($on) || (((int) $order_id > 0) && ((int) $order_id === (int) $completed_order_id))) {
        return true;
    }

    return ((int) $order_id > 0) && (($open === null) ? pg_shop_part_open('orders', $on) : (bool) $open);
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
