<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Shipping Method system widget (kind
 * 'shipping_method'): the second step of the classic multi-step checkout,
 * drawn by the designer. One recipient of the order (?ship_to_id=, as the
 * shipping address step sends the visitor here) picks one of the methods
 * that can ship its items to its address by its requested arrival date.
 *
 * The widget posts to shipping_method.php with the classic page's field
 * names (shipping_method, page_id, next_page_id, ship_to_id), so the
 * handler's checks, the cost it stores and its redirects stay what they
 * were. The methods and their costs come from get_shipping_methods()
 * (shipping.php), the list the express order widget offers too.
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
 * A recipient's address as lines, without the name the widget prints by
 * itself (pg_address_rows()).
 *
 * @param array  $recipient    ship_tos columns
 * @param string $country_name the country's name ('' to print its code)
 * @return array
 */
function pg_sm_address_lines($recipient, $country_name = '')
{
    $r = is_array($recipient) ? $recipient : array();
    return pg_address_lines(array('name' => '', 'country_label' => ($country_name !== '') ? $country_name : ($r['country'] ?? '')) + $r);
}

/**
 * The widget's visibility flags.
 *
 * @param bool $has_recipient   a recipient of the visitor's order is shown
 * @param bool $multi_recipient the shop ships to several recipients per order
 * @param int  $methods         number of methods offered
 * @param bool  $has_arrival     the recipient asked for an arrival date
 * @param array $currencies      pg_sw_currency_rows()
 * @param array $recipient       ship_tos columns (company, address_2)
 * @return array
 */
function pg_sm_flags($has_recipient, $multi_recipient, $methods, $has_arrival, $currencies = array(), $recipient = array())
{
    $line = function ($k) use ($recipient) { return trim((string)($recipient[$k] ?? '')) !== ''; };
    $sm_flags = array(
        'has_recipient'        => (bool)$has_recipient,
        'no_recipient'         => !$has_recipient,
        'is_multi_recipient'   => (bool)$multi_recipient,
        'has_shipping_methods' => $has_recipient && $methods > 0,
        'no_shipping_methods'  => $has_recipient && $methods === 0,
        'has_arrival_date'     => $has_recipient && $has_arrival,
        'no_arrival_date'      => !($has_recipient && $has_arrival),
        'has_currency_choice'  => count((array)$currencies) > 1,
        // A classic layout's address lines and its plural heading.
        'has_several_shipping_methods' => $has_recipient && $methods > 1,
        'no_several_shipping_methods'  => !($has_recipient && $methods > 1),
        'recipient_has_company'        => $has_recipient && $line('company'),
        'recipient_has_address_2'      => $has_recipient && $line('address_2'),
    );
    return $sm_flags;
}

/**
 * A method row's flags: the widget's flags, which a block inside the row
 * may be bound to as well, and the row's own: shipping_method_discounted,
 * shipping_method_protected and its opposite shipping_method_not_protected.
 *
 * @param array $sm_flags pg_sm_flags()
 * @param array $method   a get_shipping_methods() row
 * @return array
 */
function pg_sm_row_flags($sm_flags, $method)
{
    $sm_row_flags = array(
        'shipping_method_discounted'    => !empty($method['discounted']),
        'shipping_method_protected'     => !empty($method['protected']),
        'shipping_method_not_protected' => empty($method['protected']),
    );
    return $sm_row_flags + (array)$sm_flags;
}

// The recipient's items as the widget shows them (pg_sm_items_shown()): one
// read for the section and for the list. A line saved for later is left out.
// $whole: also what the classic page's items table shows (picture, full
// description, price, stock, pre-order and event), read only for a layout
// that prints one of them (pg_sm_items_whole()).
function _pg_sm_items($ship_to_id, $order_id, $country, $state, $whole = false)
{
    $lines = (array)db_items(
        "SELECT order_items.id, order_items.product_id, order_items.product_name, order_items.quantity,
            order_items.price, products.short_description" . ($whole ? ",
            order_items.discounted_by_offer, order_items.calendar_event_id, order_items.recurrence_number,
            products.image_name, products.full_description, products.inventory, products.out_of_stock_message,
            products.price AS product_price, " . pg_stock_web_sql('products') . " AS inventory_quantity" : '') . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql() . "
            AND (order_items.ship_to_id = '" . (int)$ship_to_id . "')
        ORDER BY order_items.id");
    $may_go = pg_products_for_destination(array_column($lines, 'product_id'), $country, $state);
    foreach ($lines as $i => $line) {
        $lines[$i]['restricted'] = !$may_go[(int)$line['product_id']];
    }
    if ($whole) $lines = _pg_sm_lines_whole($lines);
    return pg_sm_items_shown($lines,
        (defined('ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE') && ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE)
            ? (string)ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE
            : lang('This item cannot be delivered to the specified shipping address. Please remove it from your order to continue.'),
        PATH . SOFTWARE_DIRECTORY . '/remove_item_from_cart.php', REQUEST_URL,
        isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : '');
}

// What the classic page's items table shows of each line beside its name,
// quantity and amount, as get_shipping_method() reads it.
function _pg_sm_lines_whole($lines)
{
    $lines = pg_preorder_label_rows($lines, 'product_id');
    $lines = pg_shop_rows_pictures($lines, 'product_id');
    $short = pg_sm_lines_short_of_stock($lines);
    foreach ($lines as $i => $line) {
        $discounted = !empty($line['discounted_by_offer']);
        $event = (defined('CALENDARS') && CALENDARS && $line['calendar_event_id'])
            ? pg_calendar_event_reserved($line['calendar_event_id'], $line['recurrence_number']) : null;
        $lines[$i]['image_url'] = ((string)$line['image_name'] !== '') ? pg_product_picture_url($line['image_name'], PATH) : '';
        $lines[$i]['stock_html'] = $short[$i] ? (string)$line['out_of_stock_message'] : '';
        $lines[$i]['event'] = is_array($event) ? (string)($event['name'] ?? '') : '';
        $lines[$i]['event_dates_html'] = is_array($event) ? (string)($event['date_and_time_range'] ?? '') : '';
        $lines[$i]['price_html'] = prepare_price_for_output(
            pg_market_cart_line_list((int)$line['product_price'], $line['product_id'], (int)$line['price'], $discounted, $line['id']),
            $discounted, (int)$line['price'], 'html');
    }
    return $lines;
}

/**
 * Which order lines ask for more than is left of their product, the lines
 * before them taken off first, as the classic cart and checkout pages count
 * it. Only a product that counts its stock and has an out-of-stock message.
 * Pure.
 *
 * @param array $lines product_id, quantity, inventory, inventory_quantity,
 *                     out_of_stock_message
 * @return array by the lines' keys: bool
 */
function pg_sm_lines_short_of_stock($lines)
{
    $left = array();
    $out = array();
    foreach ((array)$lines as $i => $line) {
        $out[$i] = false;
        if (empty($line['inventory']) || (string)($line['out_of_stock_message'] ?? '') === '') continue;
        $id = (int)$line['product_id'];
        if (!isset($left[$id])) $left[$id] = (int)$line['inventory_quantity'];
        $out[$i] = (int)$line['quantity'] > $left[$id];
        $left[$id] = $out[$i] ? 0 : $left[$id] - (int)$line['quantity'];
    }
    return $out;
}

/**
 * Whether a layout prints a value of the recipient's items that only the
 * whole read carries (_pg_sm_lines_whole()). Pure.
 *
 * @param string $tree_json the widget's layout as it was saved
 * @return bool
 */
function pg_sm_items_whole($tree_json)
{
    // A value is written as a token (__item_x) or as a row's flag (item_x).
    return (bool)preg_match('/(?<![a-z0-9])(?:__)?item_(?:image|no_image|description_html|price_html|stock_html|preorder_label|event|event_dates_html)(?![a-z0-9_])/', (string)$tree_json);
}

/**
 * The words that name the order line no shipping method can take, '' when
 * there is none: the line get_shipping_methods() found, or the first one when
 * the shop has no method for any of them. Pure.
 *
 * @param array $resp  get_shipping_methods()
 * @param array $items pg_sm_items_shown()
 * @return string plain text
 */
function pg_sm_unserved_text($resp, $items)
{
    $code = (string)($resp['code'] ?? '');
    if ($code === 'line_without_method') return (string)($resp['message'] ?? '');
    if ($code !== 'no_method_enabled' || !$items) return '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_forced_methods.php');
    $first = reset($items);
    return pg_forced_shipping_unserved_text(array('short_description' => $first['short_text'] ?? '', 'name' => $first['product_name'] ?? ''));
}

/**
 * Order lines as the Shipping Method widget shows them, for the section
 * (pg_sm_items_html()) and the list (pg_sm_list_rows()) alike. Pure.
 *
 * @param array  $lines       order_items rows with the product's
 *                            short_description and restricted (true for a
 *                            product that cannot go to the address);
 *                            _pg_sm_lines_whole()'s values when read
 * @param string $restriction the words a restricted item carries, plain text
 * @param string $remove_path the address that takes an item out of the cart
 * @param string $send_to     where the visitor returns to after it
 * @param string $token       the visitor's form token
 * @return array each: name, quantity, total (HTML, as
 *               prepare_price_for_output() writes it), restriction and
 *               remove_url ('' for an item that may go there), take_out_url
 *               (every item's), the product's name and short text as stored,
 *               and the whole read's values ('' when it was not made)
 */
function pg_sm_items_shown($lines, $restriction, $remove_path, $send_to, $token)
{
    $out = array();
    foreach ((array)$lines as $line) {
        $restricted = !empty($line['restricted']);
        $take_out = $remove_path . '?order_item_id=' . (int)$line['id'] . '&screen=shipping_method&send_to=' . urlencode($send_to) . '&token=' . urlencode($token);
        $out[] = array(
            'name'        => pg_product_store_name($line['short_description'], $line['product_name']),
            'quantity'    => (int)$line['quantity'],
            'total'       => prepare_price_for_output((int)$line['price'] * (int)$line['quantity'], false, '', 'html'),
            'restriction' => $restricted ? (string)$restriction : '',
            'remove_url'  => $restricted ? $take_out : '',
            'take_out_url'     => $take_out,
            'product_name'     => (string)$line['product_name'],
            'short_text'       => (string)$line['short_description'],
            'description_html' => (string)($line['full_description'] ?? ''),
            'image_url'        => (string)($line['image_url'] ?? ''),
            'price_html'       => (string)($line['price_html'] ?? ''),
            'stock_html'       => (string)($line['stock_html'] ?? ''),
            'preorder_label'   => (string)($line['preorder_label'] ?? ''),
            'event'            => (string)($line['event'] ?? ''),
            'event_dates_html' => (string)($line['event_dates_html'] ?? ''),
        );
    }
    return $out;
}

// The section recipient_items, as the classic page lists the items: name,
// quantity and amount, a product that cannot go to this address marked,
// with the link that takes it out of the cart. $items: pg_sm_items_shown().
// Its twin on the designer canvas: _sdShippingMethodItemsHtml().
function pg_sm_items_html($items)
{
    if (!$items) return '';
    $html = '<ul class="list-group pg-sm-items">';
    foreach ($items as $item) {
        $html .= '<li class="list-group-item d-flex flex-wrap justify-content-between gap-2">'
            . '<span>' . h($item['name']) . ' <span class="text-muted">&times; ' . (int)$item['quantity'] . '</span></span>'
            . '<span class="fw-semibold">' . $item['total'] . '</span>';
        if ($item['restriction'] !== '') {
            $html .= '<span class="w-100 small text-danger">' . h($item['restriction'])
                . ' <a href="' . h($item['remove_url']) . '" class="link-danger">' . h(lang('Remove')) . '</a></span>';
        }
        $html .= '</li>';
    }
    return $html . '</ul>';
}

/**
 * The elements that take the section's place when the designer opens it
 * ("Convert to design elements"), the twin of _sdShippingMethodPart(): the
 * list group of pg_sm_items_html() around the list shipping.items. The
 * Remove link is one element; its address, which carries the visitor's
 * token, is the server's. Empty for any other section.
 *
 * @param string $section
 * @return array tree nodes
 */
function pg_sm_part($section)
{
    if ($section !== 'recipient_items') return array();
    $bound = function ($tag, $class, $name, $token) {
        return pg_sw_part_el($tag, $class, $name, array('_bindings' => array('text' => $token)));
    };
    return array(pg_sw_part_el('ul', 'list-group pg-sm-items', lang('Items of the recipient'),
        pg_sw_part_when('__recipient_items_count', 'gt', '0'), array(
            array('type' => 'loop_area', 'props' => array('source' => 'shipping.items'), 'children' => array(
                pg_sw_part_el('li', 'list-group-item d-flex flex-wrap justify-content-between gap-2', lang('Item'), array(), array(
                    pg_sw_part_el('span', '', lang('Product'), array(), array(
                        $bound('span', '', lang('Name'), '__item_short_description'),
                        pg_sw_part_sentence('span', 'text-muted', lang('Quantity'), '× {var:1}', '__item_qty'),
                    )),
                    $bound('span', 'fw-semibold text-nowrap', lang('Amount'), '__item_total'),
                    pg_sw_part_el('span', 'w-100 small text-danger', lang('Restriction'), pg_sw_part_when('__item_restriction', 'not_empty'), array(
                        $bound('span', '', lang('Text'), '__item_restriction'),
                        pg_sw_part_el('a', 'link-danger', lang('Remove'), array('text' => lang('Remove'), 'href' => '#',
                            '_bindings' => array('href' => '__item_remove_url'))),
                    )),
                )),
            )),
        )));
}

// The values the list and its box stand on: the list's key and the number
// of items.
function pg_sm_items_tokens($items)
{
    return array('__ship_to_key' => '0', '__recipient_items_count' => (string)count((array)$items));
}

// ============================================================================
// shipping_method
// ============================================================================

// Render a 'shipping_method' system widget.
//
// loop_area: one row per method offered, cheapest first. A radio named
// shipping_method (its value set per row, required) is checked for the
// method chosen (pg_shipping_method_step_choice()). Row tokens:
// ^^__shipping_method_name^^, ^^__shipping_method_description^^,
// ^^__shipping_method_cost^^ (HTML: struck through when an offer lowers it).
// Row flags: pg_sm_row_flags().
// Tokens: ^^__recipient_name^^ (ship-to name), ^^__recipient_full_name^^,
// ^^__recipient_address^^ (one line), ^^__recipient_address_html^^ (lines),
// ^^__recipient_salutation^^ ... ^^__recipient_country^^ (the address's
// parts), ^^__recipient_salutation_printed^^ and ^^__recipient_country_printed^^
// (in capitals once the address is verified, as the classic page prints
// them), ^^__requested_arrival_date^^, ^^__change_address_url^^ (the shipping
// address step for this recipient), ^^__no_shipping_methods_message^^,
// ^^__cart_url^^, ^^__recipient_items_count^^.
// The recipient's items: the list shipping.items (pg_sm_list_rows()), or the
// section recipient_items on a page that keeps it; a product that cannot go
// to the address carries the link that removes it.
// Currency picker: the currency_id select and the currency_update button
// (pg_sw_currency_picker()), shown by has_currency_choice.
// Flags: pg_sm_flags(). Errors: liveform 'shipping_method'.
// cfg: next_page_id (else the classic page's own, else the page found by
// pg_checkout_next_page_id()).
function _render_system_widget_shipping_method($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    pg_widget_load('account');
    pg_widget_load('cart');
    pg_widget_load('shipping_address');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return '';
    // The form is the visitor's own order.
    if (function_exists('pg_page_cache_personal')) pg_page_cache_personal('checkout');
    if (!function_exists('get_shipping_methods')) require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    $page_id = _pg_sa_page_id();
    $next_page_id = isset($cfg['next_page_id']) ? (int)$cfg['next_page_id'] : 0;
    if ($next_page_id <= 0 && $page_id > 0) {
        $next_page_id = (int)db_value("SELECT next_page_id FROM shipping_method_pages WHERE page_id = '" . (int)$page_id . "'");
    }
    // Not set, deleted or in the Recycle Bin: the billing information page
    // is found instead (pg_checkout_next_page_id()).
    $next_page_id = pg_checkout_next_page_id('shipping_method', $page_id, $next_page_id);
    if ($next_page_id > 0 && $mode !== 'background') {
        // The cart sends the visitor on to the billing step from here.
        $_SESSION['ecommerce']['billing_information_page_id'] = $next_page_id;
    }

    // The recipient, refused as the classic page refuses it.
    $ship_to_id = (isset($_GET['ship_to_id']) && is_scalar($_GET['ship_to_id']) && ctype_digit((string)$_GET['ship_to_id']))
        ? (int)$_GET['ship_to_id'] : 0;
    if (($_GET['from'] ?? '') === 'control_panel') $ship_to_id = 0;
    $recipient = null;
    if ($ship_to_id > 0) {
        $recipient = db_item(
            "SELECT ship_tos.*, orders.status AS order_status
            FROM ship_tos
            LEFT JOIN orders ON ship_tos.order_id = orders.id
            WHERE ship_tos.id = '" . $ship_to_id . "'");
        $problem = pg_sa_recipient_problem(is_array($recipient) ? $recipient : null, $_SESSION['ecommerce']['order_id'] ?? '');
        if ($problem !== '') {
            if ($mode !== 'edit' && $mode !== 'background') output_error(pg_sa_recipient_problem_message($problem));
            $recipient = null;
        }
    } else {
        // A page converted from the classic step says what that step said.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');
        $converted_answer = pg_converted_shipping_answer('shipping_method', $mode);
        if ($converted_answer !== null) return $converted_answer;
    }
    $has_recipient = is_array($recipient);
    $multi = defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE === 'multi-recipient';

    $lf = new liveform('shipping_method');
    // Staff are told when the step has nowhere to go on to.
    if ($mode !== 'background') {
        $next_warning = pg_checkout_next_page_staff_warning($next_page_id);
        if ($next_warning !== '') $lf->add_warning($next_warning);
    }
    $methods = array();
    $none_message = '';
    $arrival = '';
    $country_name = '';
    $items = array();
    if ($has_recipient) {
        $resp = get_shipping_methods(array(
            'ship_to_id'      => $ship_to_id,
            'address_1'       => (string)$recipient['address_1'],
            'state'           => (string)$recipient['state'],
            'zip_code'        => (string)$recipient['zip_code'],
            'country'         => (string)$recipient['country'],
            'arrival_date_id' => 0,
            'arrival_date'    => (string)$recipient['arrival_date'],
        ));
        if (is_array($resp) && ($resp['status'] ?? '') === 'success') {
            $methods = array_values((array)$resp['shipping_methods']);
        } else {
            // The shop's own message names no product: when one line has no
            // method at all, the message that names it is shown instead.
            $names_line = is_array($resp) && (($resp['code'] ?? '') === 'line_without_method');
            $none_message = (!$names_line && defined('ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE') && ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE)
                ? (string)ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE
                : (is_array($resp) ? (string)($resp['message'] ?? '') : '');
        }
        $date = (int)$recipient['arrival_date_id'] > 0
            ? db_item("SELECT name, custom FROM arrival_dates WHERE id = '" . (int)$recipient['arrival_date_id'] . "'") : null;
        if (is_array($date)) {
            $arrival = $date['custom']
                ? get_absolute_time(array('timestamp' => strtotime((string)$recipient['arrival_date']), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'))
                : (string)$date['name'];
        }
        // The site language's name ("Türkiye"), as the order summary and
        // the legal documents print it.
        $country_name = (string)pg_geo_country_label_site((string)$recipient['country']);
        $whole = pg_sm_items_whole($tree_json);
        $items = _pg_sm_items($ship_to_id, $recipient['order_id'], (string)$recipient['country'], (string)$recipient['state'], $whole);
        if ($whole) {
            // The classic page names a line without a method above its form, as
            // an error of the step, and says the shop's own message in place.
            $unserved = pg_sm_unserved_text(is_array($resp) ? $resp : array(), $items);
            if ($unserved !== '') $lf->mark_error('shipping_method', h($unserved));
            $none_message = (defined('ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE') && ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE)
                ? (string)ECOMMERCE_NO_SHIPPING_METHODS_MESSAGE
                : lang('We could not find any shipping methods that would meet the requirements of this recipient.');
        }
    }

    $change_url = '';
    $sa_page = isset($_SESSION['ecommerce']['shipping_address_and_arrival_page_id']) ? (int)$_SESSION['ecommerce']['shipping_address_and_arrival_page_id'] : 0;
    if ($has_recipient && $sa_page > 0) {
        $sa_url = _pg_member_page_url($sa_page);
        if ($sa_url !== '') $change_url = $sa_url . '?ship_to_id=' . $ship_to_id;
    }
    $cart_url = pg_sw_cart_url();
    _pg_member_drop_empty_links($tree, array('__change_address_url' => $change_url, '__cart_url' => $cart_url));

    // A method row's own flag is decided per row, below.
    $currencies = pg_sw_currency_rows();
    $sm_flags = pg_sm_flags($has_recipient, $multi, count($methods), $arrival !== '', $currencies, $has_recipient ? $recipient : array());
    _eo_apply_visibility_bindings($tree, $sm_flags
        + array('shipping_method_discounted' => true, 'shipping_method_protected' => true, 'shipping_method_not_protected' => true));
    pg_sw_currency_picker($tree, $widget_id, $currencies, defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0);
    pg_cf_apply_section_bindings($tree, array('recipient_items' => pg_sm_items_html($items)));
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'shipping_method');

    $ids = array();
    foreach ($methods as $m) $ids[] = (string)$m['id'];
    $chosen = '';
    if ($ids) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_choice.php');
        $chosen = pg_shipping_method_step_choice($lf, $ids, (string)$recipient['shipping_method_id'], array(
            'ship_to_id'   => $ship_to_id,
            'address_1'    => (string)$recipient['address_1'],
            'state'        => (string)$recipient['state'],
            'zip_code'     => (string)$recipient['zip_code'],
            'country'      => (string)$recipient['country'],
            'arrival_date' => (string)$recipient['arrival_date'],
        ));
    }

    $split = _split_widget_tree($tree);
    $rows = '';
    if ($split['loop_children'] !== null && $methods) {
        $row_tree = array('type' => 'root', 'props' => array(), 'children' => $split['loop_children']);
        foreach ($methods as $m) {
            $mid = (int)$m['id'];
            $t = $row_tree;
            $sm_row_flags = pg_sm_row_flags($sm_flags, $m);
            _eo_apply_visibility_bindings($t, $sm_row_flags);
            _pg_member_edit_control($t, 'shipping_method', function (&$node) use ($mid) {
                _pg_member_set_attr($node, 'value', (string)$mid);
            });
            _pg_acct_check_value($t, 'shipping_method', $chosen);
            $html = '';
            foreach ($t['children'] as $child) $html .= _render_tree_node($child, 0, 0);
            $html = _pg_sw_fill_tokens($html, array(
                '__shipping_method_name'        => h((string)$m['name']),
                '__shipping_method_description' => h((string)$m['description']),
                '__shipping_method_cost'        => (string)$m['cost_info'],
            ) + pg_sm_items_tokens($items));
            $rows .= pg_sw_uniquify_row_ids(pg_sw_sweep_tokens($html), $widget_id, $mid);
        }
    }
    $rendered = str_replace('<!--pg-loop-slot-->', $rows, trim(_render_tree_node($split['static_tree'], 0, 0)));
    pg_widget_load('checkout_lists');
    pg_sw_list_publish('shipping', pg_sm_list_rows($items));
    $lf->remove();

    $full_name = $has_recipient ? pg_person_name($recipient['first_name'], $recipient['last_name'],
        $recipient['country'], $recipient['salutation']) : '';
    $lines = $has_recipient ? pg_sm_address_lines($recipient, $country_name) : array();
    $country = $country_name !== '' ? $country_name : ($has_recipient ? (string)$recipient['country'] : '');
    $printed = function ($text) use ($recipient) {
        return h(!empty($recipient['address_verified']) ? mb_strtoupper($text) : $text);
    };
    $tokens = array(
        '__recipient_name'             => h($has_recipient ? (string)$recipient['ship_to_name'] : ''),
        '__recipient_full_name'        => h($full_name),
        '__recipient_address'          => h(implode(', ', $lines)),
        '__recipient_address_html'     => implode('<br>', array_map('h', $lines)),
        // The address's own parts, for a classic layout's lines.
        '__recipient_salutation'       => h($has_recipient ? (string)$recipient['salutation'] : ''),
        '__recipient_first_name'       => h($has_recipient ? (string)$recipient['first_name'] : ''),
        '__recipient_last_name'        => h($has_recipient ? (string)$recipient['last_name'] : ''),
        '__recipient_company'          => h($has_recipient ? (string)$recipient['company'] : ''),
        '__recipient_address_1'        => h($has_recipient ? (string)$recipient['address_1'] : ''),
        '__recipient_address_2'        => h($has_recipient ? (string)$recipient['address_2'] : ''),
        '__recipient_city'             => h($has_recipient ? (string)$recipient['city'] : ''),
        '__recipient_state'            => h($has_recipient ? (string)$recipient['state'] : ''),
        '__recipient_zip'              => h($has_recipient ? (string)$recipient['zip_code'] : ''),
        '__recipient_country'          => h($country),
        '__recipient_salutation_printed' => $printed($has_recipient ? (string)$recipient['salutation'] : ''),
        '__recipient_country_printed'  => $printed($country),
        '__requested_arrival_date'     => h($arrival),
        '__change_address_url'         => h($change_url),
        '__no_shipping_methods_message' => h($none_message),
        '__cart_url'                   => h($cart_url),
    ) + pg_sm_items_tokens($items);
    // The picker's own form follows the widget's: forms cannot nest.
    $currency_form = pg_sw_currency_form_html($widget_id, $currencies, get_request_uri());
    if (!$has_recipient || !$methods) return _pg_member_apply_tokens($rendered, $tokens) . $currency_form;

    $rendered = _pg_member_form_wrap($rendered, _pg_acct_software_path() . '/shipping_method.php', array(
        'page_id'      => $page_id,
        'next_page_id' => $next_page_id > 0 ? $next_page_id : '',
        'ship_to_id'   => $ship_to_id,
    ), 'pg-shipping-method-form');

    return _pg_member_apply_tokens($rendered, $tokens) . $currency_form;
}
