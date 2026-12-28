<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An account's cart before the sign-in. The browser's cookie (cart_saved.php)
 * names it, and the visitor is not signed in: its products, quantities and
 * prices are shown, and the recipients, addresses, answers of the product
 * forms and billing details wait for the sign-in of that account.
 *
 * Such a cart never becomes the session's order, so whatever reads
 * $_SESSION['ecommerce']['order_id'] finds no cart and has nothing to leave
 * out. Here alone it is read and changed: pg_cart_held() says which cart
 * waits, pg_cart_held_page() draws it in place of the cart and checkout
 * pages, pg_cart_held_post() changes a quantity or removes a line.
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
 * Whether a cart waits for a sign-in: it belongs to an account, and another
 * visitor or nobody is signed in. Pure.
 *
 * @param array|null $order   user_id
 * @param int        $user_id the signed-in account, 0 for a guest
 * @return bool
 */
function pg_cart_held_waits($order, $user_id)
{
    $owner = (int) ($order['user_id'] ?? 0);

    return ($owner > 0) && ($owner !== (int) $user_id);
}

/**
 * The account's cart this browser names while nobody is signed in and the
 * visit has no cart of its own; null when none waits. Another account's
 * visitor gets their own cart and nothing of this one.
 *
 * @return array|null the columns of pg_cart_saved_row()
 */
function pg_cart_held()
{
    if (!pg_cart_saved_on() || USER_LOGGED_IN || !empty($_SESSION['ecommerce']['order_id'])) {
        return null;
    }

    $order = pg_cart_saved_kept();

    return pg_cart_held_waits($order, 0) ? $order : null;
}

/**
 * The lines of a waiting cart, without anything of a person: a recipient is
 * a number. 'counted' says whether the quantity can be changed: not a gift
 * of an offer, a donation, or a line whose units each carry a product form
 * or a gift card's recipient.
 *
 * @param int $order_id
 * @return array id, name, quantity, price, image, url, recipient, counted
 */
function pg_cart_held_lines($order_id)
{
    $rows = db_items(
        "SELECT order_items.id, order_items.product_name, order_items.quantity, order_items.price, order_items.ship_to_id,
            order_items.added_by_offer, order_items.offer_id, order_items.offer_action_id,
            products.id AS product_id, products.short_description, products.image_name, products.address_name, products.enabled,
            products.selection_type, products.form, products.gift_card
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.ship_to_id, order_items.id");

    return pg_cart_held_lines_read(pg_shop_rows_pictures($rows, 'product_id'), pg_sw_catalog_detail_page_name(), PATH);
}

/**
 * The rows of pg_cart_held_lines() as its lines. Pure.
 *
 * @param array  $rows
 * @param string $detail_page the product page's name, '' for none
 * @param string $path        the site's path
 * @return array
 */
function pg_cart_held_lines_read(array $rows, $detail_page, $path)
{
    $lines = array();
    $recipients = array();

    foreach ($rows as $row) {
        $ship_to_id = (int) $row['ship_to_id'];

        if (($ship_to_id > 0) && !isset($recipients[$ship_to_id])) {
            $recipients[$ship_to_id] = count($recipients) + 1;
        }

        $title = trim((string) $row['short_description']);
        $donation = ((string) $row['selection_type'] === 'donation');

        $lines[(int) $row['id']] = array(
            'id'              => (int) $row['id'],
            'name'            => ($title !== '') ? $title : (string) $row['product_name'],
            'quantity'        => (int) $row['quantity'],
            'price'           => (int) $row['price'],
            'product_id'      => (int) ($row['product_id'] ?? 0),
            'image'           => pg_product_picture_url($row['image_name'], $path),
            'url'             => pg_sw_order_item_url($row['address_name'], !empty($row['enabled']), $detail_page, $path),
            'recipient'       => $recipients[$ship_to_id] ?? 0,
            'donation'        => $donation,
            'counted'         => !$donation && empty($row['added_by_offer']) && empty($row['form']) && empty($row['gift_card']),
            'offer_id'        => empty($row['added_by_offer']) ? 0 : (int) $row['offer_id'],
            'offer_action_id' => (int) $row['offer_action_id'],
        );
    }

    return $lines;
}

/**
 * What a post changes on the lines, line id => new quantity, 0 removes: the
 * line whose remove button was pressed, else the typed quantities. Anything
 * but a whole number leaves its line as it is. Pure.
 *
 * @param array      $lines pg_cart_held_lines()
 * @param array      $post  held_remove, quantities
 * @param array|null $separators see pg_cart_posted_quantity()
 * @return array
 */
function pg_cart_held_changes(array $lines, array $post, $separators = null)
{
    if (isset($post['held_remove'])) {
        $id = is_string($post['held_remove']) ? (int) $post['held_remove'] : 0;

        return isset($lines[$id]) ? array($id => 0) : array();
    }

    $changes = array();

    foreach ((isset($post['quantities']) && is_array($post['quantities'])) ? $post['quantities'] : array() as $id => $typed) {
        $line = $lines[(int) $id] ?? null;
        $quantity = pg_cart_posted_quantity($typed, $separators);

        if (($line !== null) && $line['counted'] && ($quantity !== null) && ($quantity !== $line['quantity'])) {
            $changes[$line['id']] = $quantity;
        }
    }

    return $changes;
}

/**
 * Applies a post of the waiting cart's page (cart_action.php). Shipping,
 * taxes and offers are worked out when the account opens the cart
 * (pg_cart_saved_open_own()): no recipient or address is read here.
 *
 * @param array $post
 * @return void
 */
function pg_cart_held_post(array $post)
{
    $order = pg_cart_held();

    if ($order === null) {
        return;
    }

    $order_id = (int) $order['id'];
    $lines = pg_cart_held_lines($order_id);
    $changes = pg_cart_held_changes($lines, $post);

    foreach ($changes as $id => $quantity) {
        if ($quantity === 0) {
            pg_cart_held_remove($order_id, $lines[$id]);
        } else {
            db_q("UPDATE order_items SET quantity = ? WHERE id = ? AND order_id = ?", array($quantity, $id, $order_id));
        }
    }

    if ($changes !== array()) {
        pg_cart_saved_touch($order_id);
        $form = new liveform('shopping_cart');
        $form->add_notice(h(lang('Cart updated.')));
    }
}

/**
 * Removes a line of the waiting cart with everything that hangs on it. A
 * recipient left without a line goes when the account opens the cart.
 *
 * @param int   $order_id
 * @param array $line one of pg_cart_held_lines()
 * @return void
 */
function pg_cart_held_remove($order_id, array $line)
{
    // A gift its offer placed would be put straight back.
    if ($line['offer_id'] > 0) {
        pg_offer_gift_refuse($order_id, $line['offer_id'], $line['offer_action_id']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    db_q("DELETE FROM order_items WHERE id = ? AND order_id = ?", array($line['id'], $order_id));
    db_q("DELETE FROM order_item_gift_cards WHERE order_item_id = ?", array($line['id']));
    pg_tax_parts_lines_left($line['id']);
    pg_pfu_remove_line_files($line['id']);
    db_q("DELETE FROM form_data WHERE order_item_id = ? AND order_id = ?", array($line['id'], $order_id));
}

/**
 * The waiting cart in place of a cart or checkout page, '' when the page is
 * drawn as ever: no cart waits, a cart's own link (?r=) is being opened, or
 * a payment provider sends the visitor back.
 *
 * @param string $kind the widget's type, or the page's, which is written with
 *                     spaces: a classic page has its heading and margins
 * @return string HTML
 */
function pg_cart_held_page($kind)
{
    $designed = (strpos((string) $kind, ' ') === false);
    $kind = str_replace(' ', '_', (string) $kind);

    if (!in_array($kind, array('shopping_cart', 'express_order', 'shipping_address_and_arrival', 'shipping_method', 'billing_information', 'order_preview'), true)
        || (pg_cart_link_note_code($_GET) !== '')
        || pg_payment_is_return_mode((isset($_GET['mode']) && is_string($_GET['mode'])) ? $_GET['mode'] : '')) {
        return '';
    }

    $order = pg_cart_held();
    $lines = ($order === null) ? array() : pg_cart_held_lines((int) $order['id']);

    if ($lines === array()) {
        return '';
    }

    pg_page_cache_personal('cart');
    $_SESSION['ecommerce']['cart_held'] = (int) $order['id'];

    $form = new liveform('shopping_cart');
    $messages = $form->get_messages();
    $form->clear_notices();

    // The amounts print as the cart keeps them, in its own currency.
    $display = pg_order_display_begin((int) $order['id']);
    $html = pg_cart_held_html($lines, $messages, pg_cart_held_sign_in_url($kind));
    pg_order_display_end($display);

    return $designed ? ('<div class="container py-4"><h1 class="h3 mb-3">' . h(lang('My Cart')) . '</h1>' . $html . '</div>') : $html;
}

/**
 * The sign-in page that comes back to the cart: to the page being drawn when
 * it opens a cart, else to the cart page.
 *
 * @param string $kind
 * @return string
 */
function pg_cart_held_sign_in_url($kind)
{
    $back = in_array($kind, array('shopping_cart', 'express_order'), true) ? '' : pg_sw_cart_url();
    $back = ($back !== '') ? $back : pg_visitor_return_url();

    return pg_sw_sign_in_url($back, pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/index.php', $back)));
}

/**
 * The line of a visit that started a cart of its own while the account's
 * waits, as HTML; '' when none waits any more.
 *
 * @param int $order_id the visit's cart
 * @return string
 */
function pg_cart_held_line($order_id)
{
    $held_id = (int) ($_SESSION['ecommerce']['cart_held'] ?? 0);

    if (($held_id <= 0) || ($held_id === (int) $order_id) || USER_LOGGED_IN) {
        return '';
    }

    $order = pg_cart_saved_row("id = ?", array($held_id));

    if (!pg_cart_saved_is_cart($order) || ((int) $order['line_count'] === 0) || !pg_cart_held_waits($order, 0)) {
        return '';
    }

    return h(lang('Your account has a saved cart.'))
        . ' <a href="' . h(pg_cart_held_sign_in_url('shopping_cart')) . '">' . h(lang('Sign in and open it')) . '</a>';
}

/**
 * The waiting cart for a cart link in a header: only once a cart page has
 * shown it in this visit, so other pages ask nothing. The state is read
 * again at each request.
 *
 * @return int the order's id, 0 for none
 */
function pg_cart_held_in_header()
{
    if (empty($_SESSION['ecommerce']['cart_held'])) {
        return 0;
    }

    $order = pg_cart_held();

    return ($order === null) ? 0 : (int) $order['id'];
}

/**
 * A mini cart's lines while the cart waits: without the recipient's id and
 * the removal address, which works on the session's cart. Pure.
 *
 * @param array $items pg_sw_list_cart_read()
 * @return array
 */
function pg_cart_held_list_items(array $items)
{
    foreach ($items as $key => $item) {
        $items[$key]['remove_url'] = '';
        $items[$key]['ship_to_id'] = 0;
    }

    return $items;
}

/**
 * The waiting cart's markup. The remove buttons belong to a form of their
 * own: Enter in a quantity box presses the first button of its form.
 *
 * @param array  $lines       pg_cart_held_lines()
 * @param string $messages    HTML
 * @param string $sign_in_url
 * @return string HTML
 */
function pg_cart_held_html(array $lines, $messages, $sign_in_url)
{
    static $drawn = 0;

    $remove_form = 'pg-cart-held-remove-' . (++$drawn);
    $action = h(PATH . SOFTWARE_DIRECTORY . '/cart_action.php');
    $fields = get_token_field() . '<input type="hidden" name="held_cart" value="1"><input type="hidden" name="send_to" value="' . h(get_request_uri()) . '">';
    // Written out: a classic page's theme may have no flex classes.
    $row = 'display: flex; flex-wrap: wrap; align-items: center; gap: 1rem';
    $body = '';
    $recipient = null;
    $subtotal = 0;
    $counted = false;
    pg_unit_price_products(array_column($lines, 'product_id'));

    foreach ($lines as $line) {
        if ($line['recipient'] !== $recipient) {
            $body .= (($recipient === null) ? '' : '</ul>')
                . (($line['recipient'] > 0) ? ('<h2 class="h5 mt-4">' . h(lang(array('string' => 'Recipient {var:1}', 'vars' => array($line['recipient'])))) . '</h2>') : '')
                . '<ul class="list-group mb-3">';
            $recipient = $line['recipient'];
        }

        $total = $line['price'] * $line['quantity'];
        $subtotal += $total;
        $counted = $counted || $line['counted'];
        $name = h($line['name']);

        if ($line['counted']) {
            $quantity = '<input type="text" inputmode="numeric" class="form-control form-control-sm text-center" style="width: 4.5rem; margin: 0" maxlength="9" name="quantities['
                . $line['id'] . ']" value="' . $line['quantity'] . '" aria-label="' . h(pg_sw_quantity_label($line['name'])) . '">';
        } else {
            $quantity = $line['donation'] ? '' : ('<span>' . $line['quantity'] . '</span>');
        }

        $body .= '<li class="list-group-item" style="' . $row . '">'
            . (($line['image'] !== '') ? ('<img src="' . h($line['image']) . '" alt="" width="64" height="64" style="object-fit: contain">') : '')
            . '<div style="flex: 1 1 10rem"><div>' . (($line['url'] !== '') ? ('<a href="' . h($line['url']) . '">' . $name . '</a>') : $name) . '</div>'
            . ($line['donation'] ? '' : ('<small class="text-body-secondary">' . pg_visitor_money($line['price'] / 100) . '</small>' . pg_unit_price_html($line['product_id'], $line['price']))) . '</div>'
            . $quantity
            . '<strong style="white-space: nowrap; margin-left: auto">' . pg_visitor_money($total / 100) . '</strong>'
            . '<button type="submit" form="' . $remove_form . '" name="held_remove" value="' . $line['id'] . '" class="btn btn-sm btn-outline-secondary" style="margin: 0" aria-label="'
            . h(lang('Remove')) . ': ' . $name . '">' . h(lang('Remove')) . '</button></li>';
    }

    return pg_shop_html_with_texts('<div class="pg-cart-held">' . $messages
        . '<form method="post" action="' . $action . '">' . $fields . $body . '</ul>'
        . '<div style="' . $row . '; justify-content: space-between"><span>' . h(lang('Subtotal')) . '</span><strong>' . pg_visitor_money($subtotal / 100) . '</strong></div>'
        . '<p class="small text-body-secondary mb-3">' . h(lang('Shipping, taxes and offers are worked out after you sign in.')) . '</p>'
        . ($counted ? ('<button type="submit" name="submit_update_cart" value="1" class="btn btn-outline-secondary mb-3">' . h(lang('Update Cart')) . '</button>') : '')
        . '</form><form method="post" id="' . $remove_form . '" action="' . $action . '">' . $fields . '</form>'
        . '<p><a class="btn btn-primary" style="height: auto; max-width: 100%; white-space: normal" href="' . h($sign_in_url) . '">' . h(lang('Sign in to see the recipients and go on to payment')) . '</a></p></div>');
}
