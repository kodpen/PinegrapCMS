<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The box of the Order Form widget that takes an order as a pasted list
 * (setting order_list, off unless it is switched on). It posts to
 * order_form.php and works without scripts: "Check the list" reads the list
 * back with the products' names, "Add to cart" takes what was read back. The
 * lines that cannot be taken stay in the box with their reasons.
 *
 * What is typed waits in the session by page; the page reads it again when it
 * is drawn, so a reason never outlives its cause. Nothing enters the cart but
 * by the button.
 *
 * Loaded by order_form.php and the widget where the box is on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_order_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

/**
 * The products of the shop the visitor may see that the codes name: switched
 * on, in a group that is on, and not closed to this visitor. Any other one is
 * as unknown as a code nobody has.
 *
 * @param string[] $codes
 * @return array product id => row
 */
function pg_pasted_site_products(array $codes)
{
    $rows = array_column((array) db_items(
        "SELECT products.id, products.name, products.short_description, products.mpn, products.gtin, products.selection_type,
            products.shippable, products.gift_card, products.form, products.form_quantity_type, products.maximum_quantity,
            products.inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder
        FROM products
        WHERE (products.enabled = '1')
            AND products.id IN (SELECT products_groups_xref.product FROM products_groups_xref
                INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
                WHERE product_groups.enabled = '1')
            AND " . pg_pasted_list_codes_sql($codes)), null, 'id');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

    return array_diff_key($rows, pg_catalog_closed_products(array_keys($rows)));
}

/**
 * Why a product cannot go into the cart in this quantity, '' when it can: the
 * rules of a product added by hand. Plain text. Pure.
 *
 * @param array $product  a row of pg_pasted_site_products()
 * @param int   $quantity
 * @return string
 */
function pg_pasted_site_refusal(array $product, $quantity)
{
    if ($product['selection_type'] === 'donation') {
        return lang('This is a donation: its amount is given on its own page.');
    }

    $stock = pg_cart_add_stock_refusal($product, $quantity);

    if ($stock === 'unavailable') {
        return lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => array(pg_product_store_name($product['short_description'], $product['name']))));
    }

    $pieces = pg_line_quantity_refusal_text($product, $quantity, 'cart');

    if ($pieces !== '') {
        return $pieces;
    }

    return ($stock === 'short')
        ? lang(array('string' => 'Not enough stock. Available: {var:1}', 'vars' => array((int) $product['inventory_quantity'])))
        : '';
}

/**
 * A list read for the visitor and held against the rules of the cart.
 *
 * @param string $text   pg_pasted_list_clean()
 * @param array  $by_cart product id => why the cart itself refused it
 * @return array problem, products, items (product id => quantity that may go
 *               in), typed (product id => its lines), left (lines that may
 *               not: text, product, reason), heading ('' or the line left out
 *               as one), key (what was read, in one word)
 */
function pg_pasted_site_read($text, array $by_cart = array())
{
    $read = pg_pasted_list_read($text, 'pg_pasted_site_products');
    $refused = array();
    $limited = $read['items'] ? pg_preorder_draws(array_keys($read['items'])) : array();

    // Read once for the whole list: what is sold only through an event's date.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
    $tickets = pg_event_ticket_only(array_keys($read['items']));

    foreach ($read['items'] as $id => $quantity) {
        $product = $read['products'][$id];
        $reason = isset($tickets[$id])
            ? pg_event_ticket_only_refusal($id, pg_product_store_name($product['short_description'], $product['name']))
            : ($by_cart[$id] ?? pg_pasted_site_refusal($product, $quantity));

        // A pre-order takes no more than its limit.
        if (($reason === '') && isset($limited[$id])) {
            $reason = html_entity_decode(strip_tags(pg_preorder_add_refusal($id, $quantity)), ENT_QUOTES, 'UTF-8');
        }

        if ($reason !== '') {
            $refused[$id] = $reason;
        }
    }

    $state = array('problem' => $read['problem'], 'products' => $read['products'], 'items' => array_diff_key($read['items'], $refused), 'typed' => array(), 'left' => array(), 'heading' => '');

    foreach ($read['lines'] as $line) {
        $reason = pg_pasted_list_line_text($line, $read['products']);

        if ($line['state'] === 'heading') {
            $state['heading'] = trim($line['text']);
        } elseif (($reason !== '') || isset($refused[$line['product']])) {
            $state['left'][] = array('text' => $line['text'], 'product' => ($reason === '') ? $line['product'] : 0, 'reason' => ($reason !== '') ? $reason : $refused[$line['product']]);
        } else {
            $state['typed'][$line['product']][] = $line['text'];
        }
    }

    $state['key'] = sha1($text . json_encode($state['items']));

    return $state;
}

/**
 * Whether what is to be added needs a recipient named beside the list.
 *
 * @param array $state pg_pasted_site_read()
 * @return bool
 */
function pg_pasted_site_asks_recipient(array $state)
{
    return ECOMMERCE_SHIPPING && (ECOMMERCE_RECIPIENT_MODE === 'multi-recipient')
        && in_array(1, array_map('intval', array_column(array_intersect_key($state['products'], $state['items']), 'shippable')), true);
}

/**
 * Puts the products of a read list into the cart.
 *
 * @param array  $state    pg_pasted_site_read()
 * @param string $ship_to
 * @param string $add_name
 * @return array added (how many products), refused (product id => reason)
 */
function pg_pasted_site_add(array $state, $ship_to, $add_name)
{
    $refused = array();

    foreach ($state['items'] as $id => $quantity) {
        if (!add_order_item($id, $quantity, 0, $ship_to, $add_name)) {
            // The cart's own word: over what one line holds with the units
            // it has already. Without one the product went off in this moment.
            $refused[$id] = pg_line_quantity_refusal_take() ?: lang('No product with this code was found.');
        }
    }

    $added = count($state['items']) - count($refused);

    if ($added > 0) {
        update_order_item_prices();
        apply_offers_to_cart();
    }

    return array('added' => $added, 'refused' => $refused);
}

/**
 * The lines of a list whose product was not taken, as they were typed.
 *
 * @param array $state   pg_pasted_site_read()
 * @param array $refused product id => reason, refused by the cart itself
 * @return string
 */
function pg_pasted_site_rest(array $state, array $refused)
{
    $rest = array_column($state['left'], 'text');

    foreach (array_keys($refused) as $id) {
        $rest = array_merge($rest, $state['typed'][$id]);
    }

    return implode("\n", $rest);
}

/**
 * Takes a post of the box and sends the visitor on; ends the request.
 *
 * @param int $page_id      the page order_form.php let the visitor post to
 * @param int $next_page_id where the widget goes once products were added
 * @return void
 */
function pg_pasted_site_post($page_id, $next_page_id)
{
    $page_id = (int) $page_id;
    // The form names its widget, which may stand inside another component.
    $widget_id = is_string($_POST['pg_widget_id'] ?? null) ? (int) $_POST['pg_widget_id'] : 0;
    $cfg = pg_sw_widget_cfg($widget_id, 'order_form');

    if (empty($cfg['order_list'])) {
        pg_page_not_found();
    }

    $posted = function ($name) {
        return is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
    };
    $kept = &$_SESSION['ecommerce']['order_lists'][$page_id];
    $last = $kept['last'] ?? array('key' => '', 'at' => 0);
    $by_cart = $kept['refused'] ?? array();
    // Cut only so that the session never holds more than the reader refuses.
    $text = mb_strcut(pg_pasted_list_clean($_POST['order_list'] ?? ''), 0, PG_PASTED_LIST_BYTES + 1, 'UTF-8');
    $kept = array('text' => $text, 'read' => false, 'error' => '', 'notice' => '', 'added' => false, 'refused' => array(), 'last' => $last, 'ship_to' => $posted('ship_to'), 'add_name' => $posted('add_name'));
    $back = function () use ($page_id, $widget_id) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . encode_url_path(get_page_name($page_id)) . '#pg-order-list-' . $widget_id);
        exit();
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_write_limit.php');

    if (pg_visitor_write_throttled('order_list')) {
        $kept['error'] = lang('Too many lists were read in a short time. Please wait a few minutes and try again.');
        $back();
    }

    $kept['read'] = true;

    if (empty($_POST['submit_list_add'])) {
        $back();
    }

    $next = URL_SCHEME . $_SERVER['HTTP_HOST'] . pg_cart_next_page_path($next_page_id);

    // The button pressed twice: the first press did it.
    if (($last['key'] !== '') && ($last['key'] === $posted('order_list_key')) && (time() - (int) $last['at'] <= 10)) {
        $kept['text'] = $last['rest'];
        $kept['refused'] = $last['refused'];

        if ($last['rest'] !== '') {
            $back();
        }

        unset($_SESSION['ecommerce']['order_lists'][$page_id]);
        header('Location: ' . $next);
        exit();
    }

    $state = pg_pasted_site_read($text, $by_cart);

    // Only what the visitor saw read back goes in.
    if ($state['key'] !== $posted('order_list_key')) {
        $kept['notice'] = lang('The list is not the one that was read back, so it was read again. Check it, then add it to the cart.');
        $back();
    }

    $kept['refused'] = $by_cart;

    if (!$state['items']) {
        $back();
    }

    if (pg_base_move_sale_held()) {
        $kept['error'] = pg_base_move_sale_text();
        $back();
    }

    if (pg_pasted_site_asks_recipient($state) && ($kept['add_name'] === '') && in_array($kept['ship_to'], array('', '- add name below -', lang('- add name below -')), true)) {
        $kept['error'] = lang('Please select or enter a recipient.');
        $back();
    }

    $done = pg_pasted_site_add($state, $kept['ship_to'], $kept['add_name']);
    $rest = pg_pasted_site_rest($state, $done['refused']);
    $kept['text'] = $rest;
    $kept['refused'] = $by_cart + $done['refused'];
    $kept['last'] = array('key' => $state['key'], 'at' => time(), 'rest' => $rest, 'refused' => $kept['refused']);

    if ($rest === '') {
        // The last press is remembered, the list is not.
        $kept['read'] = false;
        header('Location: ' . $next);
        exit();
    }

    if ($done['added'] > 0) {
        $kept['added'] = true;
        $kept['notice'] = lang(array('string' => 'Products added to your cart: {var:1}. The lines below were not added.', 'vars' => array($done['added'])));
    }

    $back();
}

/**
 * The box as the widget prints it, a form of its own after the widget's.
 *
 * @param int $page_id
 * @param int $widget_id
 * @return string HTML
 */
function pg_pasted_site_box($page_id, $widget_id)
{
    $kept = $_SESSION['ecommerce']['order_lists'][(int) $page_id] ?? array();
    $text = (string) ($kept['text'] ?? '');
    $state = (!empty($kept['read']) && ($text !== '')) ? pg_pasted_site_read($text, $kept['refused'] ?? array()) : null;
    $error = (string) ($kept['error'] ?? '');

    // An empty box is told once, by the press that sent it.
    if (!empty($kept['read']) && ($text === '')) {
        $error = lang('Write at least one code.');
        $_SESSION['ecommerce']['order_lists'][(int) $page_id]['read'] = false;
    }

    $notice = (string) ($kept['notice'] ?? '');

    // A message is shown once; the list stays.
    if ($kept) {
        $_SESSION['ecommerce']['order_lists'][(int) $page_id]['error'] = '';
        $_SESSION['ecommerce']['order_lists'][(int) $page_id]['notice'] = '';
    }

    return pg_pasted_site_box_html((int) $page_id, (int) $widget_id, $text, $state, ($error !== '') ? $error : ($state['problem'] ?? ''), $notice, array(
        'ship_to' => (string) ($kept['ship_to'] ?? ''),
        'add_name' => (string) ($kept['add_name'] ?? ''),
        'options' => ($state && pg_pasted_site_asks_recipient($state)) ? get_recipient_options(false) : array(),
        'cart' => (($notice !== '') && !empty($kept['added'])) ? pg_sw_cart_url() : '',
    ));
}

/**
 * The box's HTML.
 *
 * @param int        $page_id
 * @param int        $widget_id
 * @param string     $text
 * @param array|null $state     pg_pasted_site_read(), null before a reading
 * @param string     $error     plain text
 * @param string     $notice    plain text
 * @param array      $extra     ship_to, add_name, options (label => value of
 *                              the recipients, empty when none is asked) and
 *                              cart (address shown with the notice)
 * @return string
 */
function pg_pasted_site_box_html($page_id, $widget_id, $text, $state, $error, $notice, array $extra)
{
    $id = 'pg-order-list-' . (int) $widget_id;
    $html = '<form action="' . h(_pg_acct_software_path() . '/order_form.php') . '" method="post" class="pg-order-list mt-4">' . get_token_field()
        . '<input type="hidden" name="page_id" value="' . (int) $page_id . '"><input type="hidden" name="require_cookies" value="true">'
        . '<input type="hidden" name="pg_widget_id" value="' . (int) $widget_id . '">'
        . '<div id="' . $id . '" tabindex="-1" style="outline:0">';

    if ($error !== '') {
        $html .= '<div class="alert alert-danger" role="alert">' . h($error) . '</div>';
    }

    if ($notice !== '') {
        $html .= '<div class="alert alert-info" role="status">' . h($notice)
            . (($extra['cart'] !== '') ? ' <a class="alert-link" href="' . h($extra['cart']) . '">' . h(lang('Go to cart')) . '</a>' : '') . '</div>';
    }

    if ($state && $state['items']) {
        $rows = '';

        foreach ($state['items'] as $product_id => $quantity) {
            $product = $state['products'][$product_id];
            $name = pg_product_store_name($product['short_description'], $product['name']);
            $rows .= '<tr><td class="text-break">' . h($name)
                . (($name !== (string) $product['name']) ? '<div class="small text-muted">' . h($product['name']) . '</div>' : '')
                . '</td><td class="text-end">' . number_format($quantity, 0, '', pg_number_separators()['thousands']) . '</td></tr>';
        }

        $html .= '<table class="table align-middle"><caption style="caption-side:top">' . h(lang('These can be added to your cart')) . '</caption>'
            . '<thead><tr><th scope="col">' . h(lang('Product')) . '</th><th scope="col" class="text-end">' . h(lang('Quantity')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    if ($state && $state['left']) {
        $rows = '';

        foreach ($state['left'] as $line) {
            $name = $line['product'] ? pg_product_store_name($state['products'][$line['product']]['short_description'], $state['products'][$line['product']]['name']) : '';
            $shown = trim((string) preg_replace('/\s+/u', ' ', $line['text']));
            $rows .= '<li class="text-break mb-2"><strong>' . h(mb_strimwidth($shown, 0, 120, '…', 'UTF-8')) . '</strong>'
                . (($name !== '') ? ' (' . h($name) . ')' : '') . '<br>' . pg_line_quantity_refusal_html($line['reason']) . '</li>';
        }

        $html .= '<div class="alert alert-warning"><p>' . h(lang('These lines cannot be added. Correct them in the list below.')) . '</p><ul class="mb-0">' . $rows . '</ul></div>';
    }

    if ($state && ($state['heading'] !== '')) {
        $html .= '<p class="small text-muted">' . h(lang(array('string' => 'Read as the heading of the columns and left out: {var:1}', 'vars' => array(mb_strimwidth($state['heading'], 0, 120, '…', 'UTF-8'))))) . '</p>';
    }

    $html .= '</div>';

    if ($extra['options']) {
        $options = '';

        foreach ($extra['options'] as $label => $value) {
            $options .= '<option value="' . h($value) . '"' . (((string) $value === $extra['ship_to']) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        $html .= '<div class="mb-3"><label class="form-label" for="' . $id . '-to">' . h(lang('Ship to')) . '</label>'
            . '<select class="form-select form-control" id="' . $id . '-to" name="ship_to">' . $options . '</select></div>'
            . '<div class="mb-3"><label class="form-label" for="' . $id . '-name">' . h(lang('or add name')) . '</label>'
            . '<input type="text" class="form-control" id="' . $id . '-name" name="add_name" maxlength="50" value="' . h($extra['add_name']) . '"></div>';
    }

    // The browser drops the first line break of a text box.
    $html .= '<div class="mb-3"><label class="form-label" for="' . $id . '-text">' . h(lang('Order by a list of codes')) . '</label>'
        . '<textarea class="form-control font-monospace" id="' . $id . '-text" name="order_list" rows="8" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="' . $id . '-help">' . "\n" . h($text) . '</textarea>'
        . '<div class="form-text" id="' . $id . '-help">' . h(lang(array('string' => 'One line for each product, its code and its quantity, for example: AB-1200; 3. A list copied from a sheet works too. A quantity left out is 1. At most {var:1} lines.', 'vars' => array(PG_PASTED_LIST_LINES)))) . '</div></div>'
        . '<button type="submit" class="btn btn-outline-primary me-2 mb-2" name="submit_list_read" value="1">' . h(lang('Check the list')) . '</button>';

    if ($state && $state['items']) {
        $html .= '<input type="hidden" name="order_list_key" value="' . h($state['key']) . '">'
            . '<button type="submit" class="btn btn-primary mb-2" name="submit_list_add" value="1">' . h(lang('Add to cart')) . '</button>';
    }

    return $html . '</form>';
}
