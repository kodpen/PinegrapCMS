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
 * switch, after the person's rights. A part is asked once a request.
 *
 * @param string    $part orders, returns, subscriptions, parcels or credit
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
 * What goes on although the shop is switched off: the subscriptions the
 * renewal job charges, the returns that still wait on somebody, and the
 * marketplaces whose orders come in.
 *
 * @return array subscriptions, returns, marketplaces: how many of each
 */
function pg_shop_switch_goes_on()
{
    $facts = array('subscriptions' => 0, 'returns' => 0, 'marketplaces' => 0);

    if (pg_subscriptions_ready()) {
        $facts['subscriptions'] = (int) db_value("SELECT COUNT(*) FROM subscriptions WHERE status IN ('active', 'past_due')");
    }

    $facts['returns'] = (int) array_sum(array_intersect_key(pg_return_status_counts(), array_flip(pg_return_open_statuses())));

    if (pg_schema_has('marketplace_accounts')) {
        $facts['marketplaces'] = (int) db_value("SELECT COUNT(*) FROM marketplace_accounts WHERE status = 'active'");
    }

    return $facts;
}

/**
 * The sentences about pg_shop_switch_goes_on() beside the shop's switch, ''
 * when nothing goes on. While the shop is on each count leads to its screen;
 * while it is off Subscriptions and Returns refuse, so only the marketplaces
 * do. Pure but for the language.
 *
 * @param array $facts pg_shop_switch_goes_on()
 * @param bool  $on    whether the shop is on
 * @return string HTML
 */
function pg_shop_switch_goes_on_sentence($facts, $on)
{
    $said = array();
    $closed = false;
    $panel = pg_product_picture_panel_url();

    foreach (array(
        'subscriptions' => array('view_subscriptions.php', true, '1 subscription goes on being charged.', '{var:1} subscriptions go on being charged.'),
        'returns'       => array('view_returns.php', true, '1 return is still open.', '{var:1} returns are still open.'),
        'marketplaces'  => array('marketplace_settings.php', false, '1 marketplace goes on selling.', '{var:1} marketplaces go on selling.'),
    ) as $kind => $line) {
        $count = (int) ($facts[$kind] ?? 0);

        if ($count <= 0) {
            continue;
        }

        $text = h(($count === 1) ? lang($line[2]) : lang(array('string' => $line[3], 'vars' => array($count))));
        $said[] = ($on || !$line[1]) ? '<a href="' . h($panel . $line[0]) . '">' . $text . '</a>' : $text;
        $closed = $closed || $line[1];
    }

    if (!$said) {
        return '';
    }

    if ($on) {
        $said[] = h($closed
            ? lang('None of this stops when Commerce is switched off, and Subscriptions and Returns do not open then: finish it first.')
            : lang('This does not stop when Commerce is switched off.'));
    } elseif ($closed) {
        $said[] = h(lang('Subscriptions and Returns open again once Commerce is on.'));
    }

    return implode(' ', $said);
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
