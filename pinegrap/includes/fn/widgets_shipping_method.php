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
 * A recipient's address as lines: company, address lines, "zip district
 * city state", country, the empty ones left out. The district and the
 * state go when they repeat the city, as the order documents print them
 * (_pg_sw_list_order_city_line()).
 *
 * @param array  $recipient    ship_tos columns
 * @param string $country_name the country's name ('' to print its code)
 * @return array
 */
function pg_sm_address_lines($recipient, $country_name = '')
{
    $r = is_array($recipient) ? $recipient : array();
    $get = function ($k) use ($r) { return isset($r[$k]) ? trim((string)$r[$k]) : ''; };
    return array_values(array_filter(array(
        $get('company'),
        $get('address_1'),
        $get('address_2'),
        _pg_sw_list_order_city_line($get('zip_code'), $get('city'), $get('state'), $get('district')),
        $country_name !== '' ? $country_name : $get('country'),
    ), 'strlen'));
}

/**
 * The method chosen when the page opens: the one posted before a refused
 * post, else the one stored on the recipient, while it is still offered;
 * the only method when there is one; else none.
 *
 * @param array  $method_ids the offered methods' ids
 * @param string $posted     the liveform's value ('' when none)
 * @param string $stored     ship_tos.shipping_method_id
 * @return string
 */
function pg_sm_chosen_method($method_ids, $posted, $stored)
{
    $ids = array_map('strval', (array)$method_ids);
    foreach (array((string)$posted, (string)$stored) as $want) {
        if ($want !== '' && $want !== '0' && in_array($want, $ids, true)) return $want;
    }
    return count($ids) === 1 ? $ids[0] : '';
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
        'has_currency_choice'  => count((array)$currencies) > 1,
        // A classic layout's address lines and its plural heading.
        'has_several_shipping_methods' => $has_recipient && $methods > 1,
        'recipient_has_company'        => $has_recipient && $line('company'),
        'recipient_has_address_2'      => $has_recipient && $line('address_2'),
    );
    return $sm_flags;
}

/**
 * A method row's flags: the widget's flags, which a block inside the row
 * may be bound to as well, and the row's own shipping_method_discounted.
 *
 * @param array $sm_flags pg_sm_flags()
 * @param array $method   a get_shipping_methods() row
 * @return array
 */
function pg_sm_row_flags($sm_flags, $method)
{
    $sm_row_flags = array('shipping_method_discounted' => !empty($method['discounted']));
    return $sm_row_flags + (array)$sm_flags;
}

// The recipient's items as the widget shows them (pg_sm_items_shown()): one
// read for the section and for the list. A line saved for later is left out.
function _pg_sm_items($ship_to_id, $order_id, $country, $state)
{
    $lines = (array)db_items(
        "SELECT order_items.id, order_items.product_id, order_items.product_name, order_items.quantity,
            order_items.price, products.short_description
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int)$order_id . "')" . pg_order_item_active_sql() . "
            AND (order_items.ship_to_id = '" . (int)$ship_to_id . "')
        ORDER BY order_items.id");
    foreach ($lines as $i => $line) {
        $lines[$i]['restricted'] = !validate_product_for_destination($line['product_id'], $country, $state);
    }
    return pg_sm_items_shown($lines,
        (defined('ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE') && ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE)
            ? (string)ECOMMERCE_PRODUCT_RESTRICTION_MESSAGE
            : lang('This item cannot be delivered to the specified shipping address. Please remove it from your order to continue.'),
        PATH . SOFTWARE_DIRECTORY . '/remove_item_from_cart.php', REQUEST_URL,
        isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : '');
}

/**
 * Order lines as the Shipping Method widget shows them, for the section
 * (pg_sm_items_html()) and the list (pg_sm_list_rows()) alike. Pure.
 *
 * @param array  $lines       order_items rows with the product's
 *                            short_description and restricted (true for a
 *                            product that cannot go to the address)
 * @param string $restriction the words a restricted item carries, plain text
 * @param string $remove_path the address that takes an item out of the cart
 * @param string $send_to     where the visitor returns to after it
 * @param string $token       the visitor's form token
 * @return array each: name, quantity, total (HTML, as
 *               prepare_price_for_output() writes it), restriction and
 *               remove_url ('' for an item that may go there)
 */
function pg_sm_items_shown($lines, $restriction, $remove_path, $send_to, $token)
{
    $out = array();
    foreach ((array)$lines as $line) {
        $restricted = !empty($line['restricted']);
        $out[] = array(
            'name'        => pg_product_store_name($line['short_description'], $line['product_name']),
            'quantity'    => (int)$line['quantity'],
            'total'       => prepare_price_for_output((int)$line['price'] * (int)$line['quantity'], false, '', 'html'),
            'restriction' => $restricted ? (string)$restriction : '',
            'remove_url'  => $restricted
                ? $remove_path . '?order_item_id=' . (int)$line['id'] . '&screen=shipping_method&send_to=' . urlencode($send_to) . '&token=' . urlencode($token)
                : '',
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
// method chosen (pg_sm_chosen_method()). Row tokens:
// ^^__shipping_method_name^^, ^^__shipping_method_description^^,
// ^^__shipping_method_cost^^ (HTML: struck through when an offer lowers it).
// Row flag: shipping_method_discounted.
// Tokens: ^^__recipient_name^^ (ship-to name), ^^__recipient_full_name^^,
// ^^__recipient_address^^ (one line), ^^__recipient_address_html^^ (lines),
// ^^__recipient_salutation^^ ... ^^__recipient_country^^ (the address's
// parts), ^^__requested_arrival_date^^, ^^__change_address_url^^ (the shipping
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
        $items = _pg_sm_items($ship_to_id, $recipient['order_id'], (string)$recipient['country'], (string)$recipient['state']);
    }

    $change_url = '';
    $sa_page = isset($_SESSION['ecommerce']['shipping_address_and_arrival_page_id']) ? (int)$_SESSION['ecommerce']['shipping_address_and_arrival_page_id'] : 0;
    if ($has_recipient && $sa_page > 0) {
        $sa_url = _pg_member_page_url($sa_page);
        if ($sa_url !== '') $change_url = $sa_url . '?ship_to_id=' . $ship_to_id;
    }
    $cart_url = function_exists('pg_sw_cart_url') ? pg_sw_cart_url() : '';
    _pg_member_drop_empty_links($tree, array('__change_address_url' => $change_url, '__cart_url' => $cart_url));

    // A method row's own flag is decided per row, below.
    $currencies = pg_sw_currency_rows();
    $sm_flags = pg_sm_flags($has_recipient, $multi, count($methods), $arrival !== '', $currencies, $has_recipient ? $recipient : array());
    _eo_apply_visibility_bindings($tree, $sm_flags + array('shipping_method_discounted' => true));
    pg_sw_currency_picker($tree, $widget_id, $currencies, defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0);
    pg_cf_apply_section_bindings($tree, array('recipient_items' => pg_sm_items_html($items)));
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'shipping_method');

    $ids = array();
    foreach ($methods as $m) $ids[] = (string)$m['id'];
    $chosen = pg_sm_chosen_method($ids,
        $lf->field_in_session('shipping_method') ? (string)$lf->get_field_value('shipping_method') : '',
        $has_recipient ? (string)$recipient['shipping_method_id'] : '');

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
    pg_sw_list_publish('shipping', pg_sm_list_rows($items));
    $lf->remove();

    $full_name = $has_recipient ? trim(implode(' ', array_filter(array((string)$recipient['salutation'],
        (string)$recipient['first_name'], (string)$recipient['last_name']), 'strlen'))) : '';
    $lines = $has_recipient ? pg_sm_address_lines($recipient, $country_name) : array();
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
        '__recipient_country'          => h($country_name !== '' ? $country_name : ($has_recipient ? (string)$recipient['country'] : '')),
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
