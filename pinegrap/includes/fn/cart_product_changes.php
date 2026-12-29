<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product that changed while it was in a cart: the lines whose product was
 * deleted, taken off sale or moved to the Recycle Bin, a product that became
 * shippable or no longer is, a required product that cannot be bought, a
 * price the shop changed. Used
 * by update_order_item_prices() and check_quantity()
 * (includes/fn/ecommerce.php) and by the checkout. Loaded by its callers.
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
 * Keeps the name of a line the pricing of the cart took off because its
 * product can no longer be sold, until a cart or checkout page tells the
 * shopper (pg_cart_gone_line_notices()). The pricing often runs in a request
 * that shows nothing. Kept in the session, per order.
 *
 * @param int   $order_id
 * @param array $line product_name (the line's own), short_description
 * @return void
 */
function pg_cart_gone_line_keep($order_id, $line)
{
    $name = trim((string) ($line['short_description'] ?? ''));

    if ($name === '') {
        $name = trim((string) ($line['product_name'] ?? ''));
    }

    if ($name === '') {
        $name = lang('an item');
    }

    $_SESSION['ecommerce']['gone_lines'][(int) $order_id][$name] = true;
}

/**
 * What the shopper reads about the lines kept for this order: the checkout's
 * own sentence, once for each product, then what ended meanwhile, an offer or
 * a gift card (pg_cart_ended_look()). HTML. The names are forgotten, those
 * of an earlier cart too.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_cart_gone_line_notices($order_id)
{
    $kept = $_SESSION['ecommerce']['gone_lines'][(int) $order_id] ?? array();
    unset($_SESSION['ecommerce']['gone_lines']);
    $notices = array();

    foreach (array_keys(is_array($kept) ? $kept : array()) as $name) {
        $notices[] = lang(array('string' => 'We are sorry, {var:1} has been removed from your order because it is not currently available.', 'vars' => array(h(pg_tr_data_text((string) $name)))));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php');

    return array_merge($notices, pg_cart_ended_notices($order_id));
}

/**
 * Whether a line leaves the order because its product can no longer be sold:
 * the product was deleted, or it is switched off (in the Recycle Bin too)
 * and the line is in the cart. A line saved for later outlives a product that
 * is only switched off: it can be brought back once the product is on sale
 * again (pg_cart_restore_unavailable()). Pure.
 *
 * @param int|string|null $product_id products.id, null when deleted
 * @param int|string|null $enabled    products.enabled
 * @param int|string      $saved      order_items.saved_for_later
 * @return bool
 */
function pg_cart_line_gone($product_id, $enabled, $saved)
{
    if ((int) $product_id <= 0) {
        return true;
    }

    return ((int) $enabled !== 1) && ((int) $saved === 0);
}

/**
 * Takes the lines whose product can no longer be sold off a cart and keeps
 * their names, as update_order_item_prices() does when it meets one. An offer
 * and a gift card that ended are looked for with them (pg_cart_ended_look()).
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_take_gone_lines($order_id)
{
    if ((int) $order_id <= 0) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php');
    pg_cart_ended_look($order_id);

    $lines = (array) db_items(
        "SELECT order_items.id, order_items.product_name, products.short_description, products.id AS product_id, products.enabled,
            " . (pg_schema_has('order_items', 'saved_for_later') ? 'order_items.saved_for_later' : '0') . " AS saved
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND ((products.id IS NULL) OR (products.enabled != '1'))
        ORDER BY order_items.id");

    foreach ($lines as $line) {
        if (!pg_cart_line_gone($line['product_id'], $line['enabled'], $line['saved'])) {
            continue;
        }

        pg_cart_gone_line_keep($order_id, $line);
        remove_order_item($line['id']);
    }
}

/**
 * Whether a required product can be put in the cart now: it is there, on
 * sale and in stock. Pure.
 *
 * @param array|null $product enabled, selection_type, inventory,
 *                            inventory_quantity, backorder; null when deleted
 * @return bool
 */
function pg_required_product_sold($product)
{
    return is_array($product) && ((int) ($product['enabled'] ?? 0) === 1) && (pg_cart_add_stock_refusal($product, 1) === '');
}

/**
 * The products an order holds, those inside its sets too: a buyer of a set
 * with the game in it has the game, and an add-on asks them for no second.
 * Lines saved for later are left out.
 *
 * @param int $order_id
 * @return array product id => true
 */
function pg_required_products_held($order_id)
{
    $lines = "FROM order_items
        WHERE order_items.order_id = '" . (int) $order_id . "'" . pg_order_item_active_sql('order_items');
    $held = array_fill_keys(array_map('intval', array_column((array) db_items("SELECT DISTINCT order_items.product_id " . $lines), 'product_id')), true);

    return $held + pg_required_products_in_sets(array_keys($held));
}

/**
 * The products inside the sets among some products.
 *
 * @param array $product_ids
 * @return array product id => true
 */
function pg_required_products_in_sets(array $product_ids)
{
    if (!$product_ids || !pg_bundles_ready()) {
        return array();
    }

    return array_fill_keys(array_map('intval', array_column((array) db_items("SELECT DISTINCT product_bundle_items.product_id
        FROM product_bundle_items
        INNER JOIN products AS bundle ON bundle.id = product_bundle_items.bundle_id AND bundle.bundle = 1
        WHERE product_bundle_items.bundle_id IN (" . implode(', ', array_map('intval', $product_ids)) . ")"), 'product_id')), true);
}

/**
 * Puts the product another one requires in the cart. False when it cannot be
 * bought now, a full pre-order included: the cart's check would take it out
 * again and the shopper would go round. The caller then shows pg_required_product_error(). It goes to
 * the recipient of the line that requires it, so a gift sent to one address
 * opens no second parcel; a line that goes to nobody leaves it to
 * add_order_item().
 *
 * @param int $product_id
 * @param int $order_item_id the line that requires it
 * @return bool
 */
function pg_required_product_add($product_id, $order_item_id)
{
    if (pg_base_move_sale_held()) {
        return false;
    }

    $product = db_item("SELECT enabled, selection_type, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder FROM products WHERE id = '" . (int) $product_id . "'");

    if (!pg_required_product_sold($product ? $product : null) || (pg_preorder_add_refusal($product_id, 1) !== '')) {
        return false;
    }

    $recipient = (string) db("SELECT ship_tos.ship_to_name FROM order_items INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id WHERE order_items.id = '" . (int) $order_item_id . "'");

    return add_order_item($product_id, 1, 0, $recipient, '') !== false;
}

/**
 * Tells the shopper that a required product was put in the cart. Both are
 * named as the cart lists them; the item code only where a product has no
 * short description. HTML. Pure.
 *
 * @param array $product  the line that requires it: short_description, and
 *                        name or product_name
 * @param array $required short_description, name
 * @return string
 */
function pg_required_product_notice($product, $required)
{
    $names = array();

    foreach (array($product, $required) as $item) {
        $names[] = h(pg_tr_data_text(pg_product_store_name(trim((string) ($item['short_description'] ?? '')), (string) ($item['name'] ?? $item['product_name'] ?? ''))));
    }

    return lang(array(
        'string' => '{var:1} requires {var:2}, so {var:2} has been added to your order.',
        'vars'   => $names));
}

/**
 * Why a product whose required product cannot be bought holds the order. HTML.
 *
 * @param string $name the product in the cart
 * @return string
 */
function pg_required_product_error($name)
{
    if (pg_base_move_sale_held()) {
        return h(pg_base_move_sale_text());
    }

    // The required product is a ticket that needs its date first.
    $refusal = pg_line_quantity_refusal_take();

    if ($refusal !== '') {
        return lang(array('string' => '{var:1} requires another product.', 'vars' => array(h(pg_tr_data_text((string) $name))))) . ' ' . pg_line_quantity_refusal_html($refusal);
    }

    return lang(array('string' => 'Sorry, {var:1} cannot be ordered now, because it requires a product that is not currently available. Please remove it from your order to continue.', 'vars' => array(h(pg_tr_data_text((string) $name)))));
}

/**
 * Whether a cart line has to be given a recipient: shipping is on, its
 * product ships and the line goes to nobody, because the product did not
 * ship when it was added. Pure.
 *
 * @param bool       $shipping   ECOMMERCE_SHIPPING
 * @param int|string $shippable  products.shippable
 * @param int|string $ship_to_id order_items.ship_to_id
 * @return bool
 */
function pg_cart_line_needs_recipient($shipping, $shippable, $ship_to_id)
{
    return $shipping && ((int) $shippable === 1) && ((int) $ship_to_id === 0);
}

/**
 * Gives a line that goes to nobody the recipient an add to cart without a
 * name gets. The recipient's shipping has to be chosen again: what it holds
 * has changed.
 *
 * @param int $order_item_id
 * @return void
 */
function pg_cart_line_give_recipient($order_item_id)
{
    $ship_to_id = (int) create_or_get_ship_to('', '');
    db_q("UPDATE order_items SET ship_to_id = ? WHERE id = ?", array($ship_to_id, (int) $order_item_id));
    db_q("UPDATE ship_tos SET complete = 0 WHERE id = ?", array($ship_to_id));
}

/**
 * Whether a cart line has to leave its recipient: its product stopped
 * shipping after it was added. A deleted product (null) is a gone line. Pure.
 *
 * @param bool            $shipping   ECOMMERCE_SHIPPING
 * @param int|string|null $shippable  products.shippable
 * @param int|string      $ship_to_id order_items.ship_to_id
 * @return bool
 */
function pg_cart_line_leaves_recipient($shipping, $shippable, $ship_to_id)
{
    return $shipping && ($shippable !== null) && ((int) $shippable !== 1) && ((int) $ship_to_id > 0);
}

/**
 * Whether the order is being paid at a payment service: the request is the
 * service's return, or a page is only looked at while the state the driver
 * keeps for that return is in the session. What the shopper sends from the
 * cart or the checkout ends the wait. Pure.
 *
 * @param mixed  $ecommerce $_SESSION['ecommerce']
 * @param string $method    the request's method
 * @param bool   $returned  pg_payment_is_return_mode()
 * @return bool
 */
function pg_cart_payment_waits($ecommerce, $method, $returned)
{
    return $returned || ((strtoupper((string) $method) !== 'POST') && is_array($ecommerce) && !empty($ecommerce['payment_state']));
}

/**
 * Keeps the name of a line that left its recipient until a cart or checkout
 * page tells the shopper (pg_cart_unshipped_line_notices()), as
 * pg_cart_gone_line_keep() does for a line that was taken off.
 *
 * @param int   $order_id
 * @param array $line product_name, short_description
 * @return void
 */
function pg_cart_unshipped_line_keep($order_id, $line)
{
    $name = trim((string) ($line['short_description'] ?? ''));

    if ($name === '') {
        $name = trim((string) ($line['product_name'] ?? ''));
    }

    if ($name === '') {
        $name = lang('an item');
    }

    $_SESSION['ecommerce']['unshipped_lines'][(int) $order_id][$name] = true;
}

/**
 * What the shopper reads about the lines kept for this order, once for each
 * product. HTML. The names are forgotten, those of an earlier cart too.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_cart_unshipped_line_notices($order_id)
{
    $kept = $_SESSION['ecommerce']['unshipped_lines'][(int) $order_id] ?? array();
    unset($_SESSION['ecommerce']['unshipped_lines']);
    $notices = array();

    foreach (array_keys(is_array($kept) ? $kept : array()) as $name) {
        $notices[] = lang(array('string' => 'We have updated your order: {var:1} is no longer shipped, so it needs no address and no shipping is charged for it. Please check the total before you continue.', 'vars' => array(h(pg_tr_data_text((string) $name)))));
    }

    return $notices;
}

/**
 * Takes the lines whose product no longer ships out of their recipient. A
 * recipient left empty goes, and the shipping of a complete one that keeps
 * other lines is worked out again. A line saved for later is not told: it is
 * in no total. Nothing changes while the order is being paid. Every pricing
 * of the cart ends here, before the offers are worked out anew, so the names
 * of those that ended are kept first.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_take_unshipped_lines($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php');
    pg_cart_ended_offers_keep($order_id);

    if (((int) $order_id <= 0) || (ECOMMERCE_SHIPPING != true)
        || pg_cart_payment_waits($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''))) {
        return;
    }

    $lines = (array) db_items(
        "SELECT
            order_items.id,
            order_items.ship_to_id,
            order_items.product_name,
            " . (pg_schema_has('order_items', 'saved_for_later') ? 'order_items.saved_for_later' : '0') . " AS saved,
            products.short_description,
            products.shippable
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND (order_items.ship_to_id > 0)
            AND (products.shippable != '1')
        ORDER BY order_items.id");
    $ship_to_ids = array();

    foreach ($lines as $line) {
        if (!pg_cart_line_leaves_recipient(true, $line['shippable'], $line['ship_to_id'])) {
            continue;
        }

        db_q("UPDATE order_items SET ship_to_id = 0 WHERE id = ?", array((int) $line['id']));
        // The answers of the line's product form are its own, and an emptied
        // recipient takes the answers under its id with it.
        db_q("UPDATE form_data SET ship_to_id = 0 WHERE order_item_id = ?", array((int) $line['id']));
        $ship_to_ids[(int) $line['ship_to_id']] = true;

        if ((int) $line['saved'] === 0) {
            pg_cart_unshipped_line_keep($order_id, $line);
        }
    }

    foreach (array_keys($ship_to_ids) as $ship_to_id) {
        pg_ship_to_after_line_left($ship_to_id);

        // An offer's free gift left with no paid line goes, as
        // apply_offers_to_cart() takes it: the submit would refuse the order
        // for a line the next cart pass removes.
        if (!pg_ship_to_has_paid_line($ship_to_id)) {
            $gifts = (array) db_values("SELECT id FROM order_items WHERE (ship_to_id = '" . (int) $ship_to_id . "') AND (added_by_offer = '1') AND (price <= 0)" . pg_order_item_active_sql());

            foreach ($gifts as $gift_id) {
                remove_order_item($gift_id);
            }
        }
    }
}

/**
 * Whether the pricing of the cart meets a price the shopper has to be told
 * of: the product's price moved, up or down, since the line was last priced.
 * Not a line saved for later (it is in no total), and not what changes
 * without the shop doing anything: another market, currency or account, or a
 * member's agreed price on a line just added at the list price. Pure.
 *
 * @param array      $line       price, saved, product_price (the list price
 *                               in the cart's money)
 * @param int|string $price      the price the line gets now
 * @param bool       $agreed     $price is the member's agreed price
 * @param bool       $comparable the cart was last priced for the same market,
 *                               currency and account (pg_cart_priced_as())
 * @return bool
 */
function pg_cart_line_price_moved($line, $price, $agreed, $comparable)
{
    $before = (int) ($line['price'] ?? 0);

    if (!$comparable || ((int) ($line['saved'] ?? 0) !== 0) || ($before === (int) $price)) {
        return false;
    }

    return !($agreed && ($before === (int) ($line['product_price'] ?? 0)));
}

/**
 * What a cart is priced as: its market and currency, the base, the account,
 * and the last move of the base with whether the shop's prices were converted
 * then. Two pricings with the same mark are comparable. Pure.
 *
 * @param array|null $market   pg_market_cart()
 * @param string     $base     the base currency's code
 * @param int        $user_id
 * @param array|null $move     pg_base_move_decode()
 * @return string
 */
function pg_cart_priced_key($market, $base, $user_id, $move)
{
    return implode('|', array(
        (int) ($market['market_id'] ?? 0),
        (string) ($market['code'] ?? ''),
        (string) $base,
        (int) $user_id,
        ($move === null) ? '' : (int) $move['at'] . (pg_base_move_part_open($move, 'catalogue') ? '-' : ''),
    ));
}

/**
 * Whether the cart was last priced for the same market, currency and account
 * as now (pg_cart_priced_key()), and marks it as priced so. A cart this
 * session has not priced yet (one opened again by its link) is comparable
 * where no market prices it and its figures are not from before a move to
 * another base currency.
 *
 * @param int $order_id
 * @return bool
 */
function pg_cart_priced_as($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $order_id = (int) $order_id;
    $market = pg_market_cart($order_id);
    $base = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    $move = pg_base_move_now();
    $now = pg_cart_priced_key($market, $base, pg_buyer()['id'], $move);
    $before = $_SESSION['ecommerce']['priced_as'][$order_id] ?? null;
    $_SESSION['ecommerce']['priced_as'] = array($order_id => $now);

    if ($before !== null) {
        return $before === $now;
    }

    return ($market === null) && (($move === null)
        || !pg_base_move_cart_stale(null, $order_id, (int) db_value("SELECT order_date FROM orders WHERE id = '" . $order_id . "'"), $move, $base));
}

/**
 * Keeps a line's moved price until a cart or checkout page tells the shopper
 * (pg_cart_price_change_notices()), as pg_cart_gone_line_keep() does for a
 * line that was taken off. Moved twice, it is told from the price last seen.
 *
 * @param int   $order_id
 * @param int   $order_item_id
 * @param array $line product_name, short_description
 * @param int   $from minor units, in the cart's money
 * @param int   $to
 * @return void
 */
function pg_cart_price_change_keep($order_id, $order_item_id, $line, $from, $to)
{
    $name = trim((string) ($line['short_description'] ?? ''));

    if ($name === '') {
        $name = trim((string) ($line['product_name'] ?? ''));
    }

    if ($name === '') {
        $name = lang('an item');
    }

    $kept = $_SESSION['ecommerce']['price_changes'][(int) $order_id][(int) $order_item_id] ?? null;

    $_SESSION['ecommerce']['price_changes'][(int) $order_id][(int) $order_item_id] = array(
        'name' => $name,
        'from' => is_array($kept) ? (int) $kept['from'] : (int) $from,
        'to' => (int) $to,
    );
}

/**
 * The moved prices kept for this order, without one that came back to what
 * it was. They are forgotten, those of an earlier cart too.
 *
 * @param int $order_id
 * @return array order item id => name, from, to
 */
function pg_cart_price_changes_take($order_id)
{
    $kept = $_SESSION['ecommerce']['price_changes'][(int) $order_id] ?? array();
    unset($_SESSION['ecommerce']['price_changes']);

    return array_filter(is_array($kept) ? $kept : array(), function ($change) {
        return ($change['from'] !== $change['to']);
    });
}

/**
 * What the shopper reads about the prices that moved, a sentence a product,
 * after the one about the shop's changed rule for the tax in its prices.
 * HTML. Told where a cart or checkout page is drawn, which prices the cart
 * here first: a sent form keeps them for the page after it, and an order
 * being paid completes as it was sent.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_cart_price_change_notices($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php');

    if (((int) $order_id <= 0)
        || !pg_cart_ended_looks($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''))) {
        return array();
    }

    update_order_item_prices();

    $rule = pg_cart_tax_rule_notices($order_id);
    $changes = pg_cart_price_changes_take($order_id);

    if (!$changes) {
        return $rule;
    }

    return array_merge($rule, pg_cart_price_change_sentences($order_id, $changes));
}

/**
 * One sentence a product for prices that moved. HTML.
 *
 * @param int   $order_id the cart, whose own money the amounts are in
 * @param array $changes  name, from, to (minor units)
 * @return string[]
 */
function pg_cart_price_change_sentences($order_id, $changes)
{
    $display = pg_order_display_begin($order_id);
    $notices = array();

    foreach ($changes as $change) {
        $notice = lang(array('string' => 'The price of {var:1} has changed from {var:2} to {var:3}. Please check the total before you continue.', 'vars' => array(
            h(pg_tr_data_text((string) $change['name'])),
            prepare_price_for_output($change['from'], false, '', 'html'),
            prepare_price_for_output($change['to'], false, '', 'html'),
        )));
        $notices[$notice] = $notice;
    }

    pg_order_display_end($display);

    return array_values($notices);
}
