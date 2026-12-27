<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a shop that is switched off still owes: which parts hold a record
 * and so stay open (pg_shop_part_open(), includes/fn/shop_switch.php), the
 * menu row that leads to them, which API routes write to them, and what a
 * customer is told about store credit that cannot be spent. Loaded only
 * while the shop is off, never by functions.php.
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
 * The query that finds one record of a part, '' for a part whose table is
 * not there yet or that is not known. A basket (incomplete) is no order.
 * One row over a key and never a count: the menu asks on every screen.
 *
 * @param string $part orders, returns, subscriptions, parcels or credit
 * @return string
 */
function pg_shop_owed_sql($part)
{
    switch ((string) $part) {
        case 'orders':
            return pg_schema_has('orders', 'status') ? "SELECT id FROM orders WHERE status IN ('complete', 'exported', 'cancelled') LIMIT 1" : '';

        case 'returns':
            // A buyer's online withdrawal is answered on the same screen.
            return !pg_returns_ready() ? '' : (pg_schema_has('order_withdrawals')
                ? "SELECT COALESCE((SELECT id FROM order_returns LIMIT 1), (SELECT id FROM order_withdrawals LIMIT 1))"
                : "SELECT id FROM order_returns LIMIT 1");

        case 'subscriptions':
            return pg_subscriptions_ready() ? "SELECT id FROM subscriptions LIMIT 1" : '';

        case 'parcels':
            return pg_shipment_rows_ready() ? "SELECT id FROM shipping_tracking_numbers LIMIT 1" : '';

        case 'credit':
            return pg_credit_ready() ? "SELECT id FROM gift_cards WHERE user_id > 0 LIMIT 1" : '';
    }

    return '';
}

/**
 * Whether a part holds a record; for the counter, whether the ERP is on.
 *
 * @param string $part
 * @return bool
 */
function pg_shop_owed_holds($part)
{
    // The counter sale holds nothing: it is a till of the ERP too.
    if ($part === 'counter') {
        return defined('ERP_ENABLED') && (bool) ERP_ENABLED;
    }

    $sql = pg_shop_owed_sql($part);

    return ($sql !== '') && ((int) db_value($sql) > 0);
}

/**
 * The screens of the open parts, for the main menu.
 *
 * @param array $open    part => bool
 * @param bool  $packing the pick and pack tables are there
 * @return array[] url, label, icon
 */
function pg_shop_owed_screens(array $open, $packing)
{
    $screens = array();

    if (!empty($open['orders'])) {
        $screens[] = array('url' => 'view_orders.php', 'label' => lang('All Orders'), 'icon' => 'bi-bag-check');
    }

    if (!empty($open['returns'])) {
        $screens[] = array('url' => 'view_returns.php', 'label' => lang('Returns'), 'icon' => 'bi-arrow-return-left');
    }

    if (!empty($open['orders']) && $packing) {
        $screens[] = array('url' => 'view_pick_waves.php', 'label' => lang('Pick waves'), 'icon' => 'bi-basket2');
        $screens[] = array('url' => 'pack.php', 'label' => lang('Pack'), 'icon' => 'bi-upc-scan');
    }

    if (!empty($open['subscriptions'])) {
        $screens[] = array('url' => 'view_subscriptions.php', 'label' => lang('Subscriptions'), 'icon' => 'bi-arrow-repeat');
    }

    return $screens;
}

/**
 * The menu's Orders row while the shop is off, with the open parts alone;
 * null when nothing is held, as on a site that never sold.
 *
 * @param string $target     the menu links' target attribute, ready to print
 * @param string $link_class the menu links' classes, up to the icon
 * @return array|null as output.php builds a row
 */
function pg_shop_owed_menu_row($target, $link_class)
{
    $open = array();

    foreach (array('orders', 'returns', 'subscriptions') as $part) {
        $open[$part] = pg_shop_part_open($part);
    }

    $screens = pg_shop_owed_screens($open, pg_pick_waves_ready());

    if (!$screens) {
        return null;
    }

    $row = array(
        'id' => 10, 'href' => $screens[0]['url'], 'menu_icon' => 'orders', 'color_class' => 'ecommerce-color',
        'title' => 'Orders', 'context' => true, 'data-bs-content' => '',
    );

    foreach ($screens as $key => $screen) {
        $row['data-bs-content'] .= '<a href=\'' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $screen['url'] . '\'' . $target
            . (($key === 0) ? ' data-pg-menu-label=\'' . h(lang('Orders')) . '\'' : '')
            . ' class=\'' . $link_class . $screen['icon'] . ' bi-me-2\'>'
            . $screen['label'] . '</a>';
    }

    if ($open['orders']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_to_ship.php');
        $to_ship = pg_order_to_ship_menu_count();
        $row['badge'] = $to_ship['count'];
        $row['badge_title'] = pg_menu_to_ship_title($to_ship['count']);
        $row['row_attributes'] = pg_menu_to_ship_mark($to_ship, false);
    }

    return $row;
}

/**
 * Whether an API route may be called under orders:write while the shop is
 * off: what is done with an order the shop already has. Creating an order
 * (an exchange order too) and the cart quotes sell, so they are not here.
 * Goods sent again are owed. Pure.
 *
 * @param string $route_id a route's id (api_schema())
 * @return bool
 */
function pg_shop_owed_writes($route_id)
{
    return in_array((string) $route_id, array(
        'orders.update', 'orders.answers.update', 'orders.ship', 'orders.reservations.move', 'orders.reservations.reduce', 'orders.payment.record', 'orders.payment.undo', 'orders.refund.record',
        'orders.labels.create', 'orders.labels.cancel', 'orders.returns.create', 'orders.send_again', 'returns.update', 'withdrawals.create', 'withdrawals.update', 'orders.proofs.send', 'orders.proofs.approve',
    ), true);
}

/**
 * What a customer with store credit reads beside the balance while the shop
 * is off, '' without a balance. Pure but for the language.
 *
 * @param int    $balance minor units
 * @param string $email   the shop's address, '' for none
 * @return string plain text
 */
function pg_shop_owed_credit_text($balance, $email)
{
    if ((int) $balance <= 0) {
        return '';
    }

    return (trim((string) $email) === '')
        ? lang('The shop is closed, so your store credit cannot be spent. Contact us about it.')
        : lang(array('string' => 'The shop is closed, so your store credit cannot be spent. Write to {var:1} about it.', 'vars' => array(trim((string) $email))));
}
