<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the visitor's cart as a list
// (widgets_lists.php), so a designer draws a mini cart in the cart link (a
// header's dropdown or offcanvas) and a read-only summary of the cart beside
// the cart widget's own editable rows:
//
//   cart.items  the products in the visitor's cart, lines saved for later
//               left out (pg_order_item_active_sql()).
//   cart.item_gift_cards  a gift card line's cards, one per unit, for the
//               cart widget's gift card part (key ^^__item_id^^).
//   cart.item_schedule  the payment schedule of a line whose product lets
//               the customer set it, for the schedule part (same key).
//   cart.item_forms  a line's product form, a block per unit when the
//               product asks for one per quantity, for the product form part
//               (same key); cart.item_form_fields a block's fields (key
//               ^^__form_key^^), cart.item_form_field_options the choices of a
//               radio button or check box field (key ^^__field_key^^).
//
// The list reads ^^__ship_to_key^^, as the order view's lists do: 0 (the
// static value) is the whole cart, a recipient's id that recipient's lines.
// The row tokens carry the cart loop's names (^^__item_name^^,
// ^^__item_total^^ ...), so a row binds as a cart row does. The renderers
// publish the rows (_render_system_widget_cart_link(),
// _render_system_widget_shopping_cart()).
//
// Loaded by functions.php through require_once, never on its own.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The cart source, in pg_sw_list_sources()'s shape.
function pg_sw_list_cart_sources()
{
    return array(
        'cart.items' => array(
            'family'       => 'cart',
            'key'          => '__ship_to_key',
            'label'        => lang('Products in the cart'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__item_id', lang('Row ID (order_items.id)')),
                array('__item_name', lang('Product name (products.name)')),
                array('__item_short_description', lang('Short description (display name)')),
                array('__item_qty', lang('Quantity')),
                array('__item_price', lang('Unit price')),
                array('__item_total', lang('Row total')),
                array('__item_image', lang('Image URL')),
                array('__item_image_alt', lang('Image alt text')),
                array('__item_url', lang('Product detail page URL')),
                array('__item_remove_url', lang('Remove from cart URL')),
            ),
        ),
        // The gift cards of a cart line, one row per unit (at most 100):
        // the cart widget's gift card part (pg_sw_part_cart_item_gift_card())
        // draws a box of controls per card. The controls' names and values
        // are the system's (pg_sw_cart_gift_card_control()).
        'cart.item_gift_cards' => array(
            'family'       => 'cart',
            'key'          => '__item_id',
            'label'        => lang('Gift cards of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__gift_card_number', lang('Number of the gift card')),
                array('__gift_card_count', lang('Number of gift cards')),
                array('__gift_card_field', lang('Name of the card\'s fields')),
                array('__gift_card_email', lang('Recipient Email')),
                array('__gift_card_from_name', lang('From Name')),
                array('__gift_card_message', lang('Message')),
                array('__gift_card_delivery_date', lang('Delivery Date')),
            ),
        ),
        // The payment schedule of a cart line whose product lets the
        // customer set it, one row: the cart widget's schedule part
        // (pg_sw_part_cart_item_schedule()) draws its controls, whose names,
        // values and rules are the system's (pg_sw_cart_schedule_control()).
        'cart.item_schedule' => array(
            'family'       => 'cart',
            'key'          => '__item_id',
            'label'        => lang('Payment schedule of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__schedule_item', lang('Number of the cart line')),
                array('__schedule_period', (lang(array('string' => 'Frequency (of payments)', 'if_known' => true)) ?? lang('Frequency'))),
                array('__schedule_payments', lang('Number of Payments')),
                array('__schedule_start', lang('Start Date')),
                array('__schedule_payments_required', lang('Whether the number of payments is required (1 / empty)')),
                array('__schedule_payments_help', lang('The accepted number of payments')),
                array('__schedule_start_shown', lang('Whether the start date may be chosen (1 / empty)')),
                array('__schedule_period_invalid', lang('Error class of the frequency')),
                array('__schedule_payments_invalid', lang('Error class of the number of payments')),
                array('__schedule_start_invalid', lang('Error class of the start date')),
                array('__schedule_period_options_html', lang('Choices of the frequency (HTML)')),
            ),
        ),
        // A cart line's product form, a block per unit when the product
        // asks for one per quantity: the cart widget's product form part
        // (pg_sw_part_cart_item_form()) draws a box per block.
        'cart.item_forms' => array(
            'family'       => 'cart',
            'key'          => '__item_id',
            'label'        => lang('Product forms of the item'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__form_key', lang('Form in the order')),
                array('__form_name', lang('Form name')),
                array('__form_number', lang('Number of the form')),
                array('__form_count', lang('Number of forms')),
                array('__form_has_legend', lang('Has a heading (1 or empty)')),
            ),
        ),
        // The fields of a product form block, in the product's order. The
        // controls' names, values and whether they are required are the
        // system's (pg_sw_cart_form_control()); __field_control picks which
        // control a field shows.
        'cart.item_form_fields' => array(
            'family'       => 'cart',
            'key'          => '__form_key',
            'label'        => lang('Fields of the product form'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__field_key', lang('Field in the form')),
                array('__field_label', lang('Label')),
                array('__field_control', lang('Control of the field (input, textarea, select, choice, file, info)')),
                array('__field_required', lang('Required (1 or empty)')),
                array('__field_is_info', lang('Information field (1 or empty)')),
                array('__field_has_info', lang('Has an information text (1 or empty)')),
                array('__field_info_html', lang('Information (HTML)')),
                array('__field_name', lang('Name of the control')),
                array('__field_id', lang('ID of the control')),
                array('__field_type', lang('Type of the input')),
                array('__field_value', lang('Value')),
                array('__field_maxlength', lang('Maximum length')),
                array('__field_rows', lang('Rows')),
                array('__field_cols', lang('Columns')),
                array('__field_multiple', lang('Several choices (1 or empty)')),
                array('__field_options_html', lang('Choices of the pick list (HTML)')),
                array('__field_file', lang('Current file')),
                array('__field_file_size', lang('Size of the current file')),
                array('__field_file_url', lang('Address of the current file')),
                array('__field_file_image', lang('Preview of the current file (an image\'s address, or empty)')),
                array('__field_file_remove', lang('Name of the Remove check of the current file')),
                array('__field_accept', lang('The file types an upload takes, for its accept attribute')),
                array('__field_file_takes', lang('Types and largest size an upload takes, in words')),
                array('__field_file_box', lang('What the browser checks a chosen file by')),
                array('__field_control_required', lang('The control is required (1 or empty; not with a kept file)')),
                array('__field_error', lang('Message of the last save')),
            ),
        ),
        // The choices of a radio button or check box field, each a control.
        'cart.item_form_field_options' => array(
            'family'       => 'cart',
            'key'          => '__field_key',
            'label'        => lang('Choices of the field'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__option_label', lang('Label')),
                array('__option_value', lang('Value')),
                array('__option_id', lang('ID of the control')),
                array('__option_name', lang('Name of the control')),
                array('__option_type', lang('Type of the input')),
                array('__option_checked', lang('Chosen (1 or empty)')),
                array('__option_required', lang('Required (1 or empty)')),
            ),
        ),
        // The offers the cart's applied offers box names, and the recurring
        // amount of each payment period: the cart widget's opened parts
        // (pg_cart_part()).
        'cart.offers' => array(
            'family'       => 'cart',
            'key'          => '__ship_to_key',
            'label'        => lang('Offers applied to the cart'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__offer_code', lang('Offer code')),
                array('__offer_text', lang('Offer text')),
            ),
        ),
        'cart.periods' => array(
            'family'       => 'cart',
            'key'          => '__ship_to_key',
            'label'        => lang('Recurring totals by period'),
            'arg'          => '',
            'arg_required' => false,
            'tokens'       => array(
                array('__period_name', lang('Payment Period')),
                array('__period_subtotal', lang('Subtotal')),
            ),
        ),
    );
}

// The rows of the cart list, as pg_sw_list_publish('cart') files them:
// array('cart.items' => key => rows). $items: the cart widget's items
// (item_id, name, short_description, qty, unit_price, line_total, image,
// url, remove_url, ship_to_id), in cart order. Key 0 holds every line, a
// recipient's id its lines. Raw values: the pass escapes them once. The
// prices come as the widgets write them (pg_visitor_money()), with the
// currency sign as stored, an entity for some (&#8378;): they are decoded
// to text here, as the entity escaped would show as "&#8378;5,00". The
// cart widget adds its offers ($offers: rows with code and description) and
// its recurring totals ($periods: period => formatted amount), both of the
// whole cart.
function pg_sw_list_cart_rows($items, $offers = array(), $periods = array())
{
    $out = array('cart.items' => array());
    $text = function ($money) { return html_entity_decode($money, ENT_QUOTES | ENT_HTML5, 'UTF-8'); };
    foreach ((array)$items as $item) {
        if (!is_array($item)) continue;
        $g = function ($k) use ($item) { return isset($item[$k]) ? (string)$item[$k] : ''; };
        $row = array(
            '__item_id'                => (string)(int)$g('item_id'),
            '__item_name'              => $g('name'),
            '__item_short_description' => pg_product_store_name($g('short_description'), $g('name')),
            '__item_qty'               => (string)(int)$g('qty'),
            '__item_price'             => $text($g('unit_price')) . (($g('unit_tax_note') === '') ? '' : ' ' . lang('Tax included'))
                . (($g('no_withdrawal_note') === '') ? '' : ' · ' . lang('No right of withdrawal')),
            '__item_total'             => $text($g('line_total')),
            '__item_image'             => $g('image'),
            '__item_image_alt'         => pg_product_store_name($g('short_description'), $g('name')),
            '__item_url'               => ($g('url') !== '') ? $g('url') : '#',
            '__item_remove_url'        => $g('remove_url'),
        );
        $out['cart.items'][0][] = $row;
        $st = (int)$g('ship_to_id');
        if ($st > 0) $out['cart.items'][$st][] = $row;
    }
    return $out + pg_sw_list_cart_gift_card_rows($items) + pg_sw_list_cart_schedule_rows($items, pg_cart_schedule_rules())
        + pg_sw_list_cart_form_rows($items)
        + array('cart.offers' => array(0 => pg_sw_list_offer_rows($offers)), 'cart.periods' => array(0 => pg_sw_list_period_rows($periods)));
}

// ── Recurring schedule: the gateway's rules ─────────────────────────────
//
// The gateway decides three things, exactly as in get_shopping_cart.php: the
// number of payments is required (and range-limited) on ClearCommerce and
// First Data, and the start date box is absent on ClearCommerce, which
// always bills from today. cart_action.php applies the same rules.
//
// @param bool|null   $cc_on    Credit/debit cards on (null: the site's setting)
// @param string|null $gateway  Payment gateway (null: the site's setting)
// @return array  payments_required, show_start (bool), payments_min,
//                payments_max (int, 0 = none), payments_help (text)
function pg_cart_schedule_rules($cc_on = null, $gateway = null)
{
    if ($cc_on === null)   $cc_on   = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true;
    if ($gateway === null) $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string)ECOMMERCE_PAYMENT_GATEWAY : '';
    $help = function_exists('get_number_of_payments_message') && defined('ECOMMERCE_CREDIT_DEBIT_CARD') && defined('ECOMMERCE_PAYMENT_GATEWAY')
        ? trim((string)get_number_of_payments_message(), ' ()') : '';
    return array(
        'payments_required' => $cc_on && ($gateway === 'ClearCommerce' || $gateway === 'First Data Global Gateway'),
        'show_start'        => !$cc_on || $gateway !== 'ClearCommerce',
        'payments_min'      => ($cc_on && $gateway === 'ClearCommerce') ? 2 : 1,
        'payments_max'      => ($cc_on && $gateway === 'ClearCommerce') ? 999
                             : (($cc_on && $gateway === 'First Data Global Gateway') ? 99 : 0),
        'payments_help'     => $help,
    );
}

// The rows of a list of applied offers, the cart's, the express order's and
// the order preview's: the code and the words the visitor reads, an offer
// without either left out. $offers: rows with code and description.
function pg_sw_list_offer_rows($offers)
{
    $rows = array();
    foreach ((array)$offers as $offer) {
        $text = pg_offer_public_label($offer);
        if ($text === '') continue;
        $rows[] = array('__offer_code' => (string)($offer['code'] ?? ''), '__offer_text' => $text);
    }
    return $rows;
}

// The rows of a list of payment periods, the cart's and the order
// preview's: the period in the site's language and its amounts as text.
// $periods: period => its subtotal as HTML, or period => array(row value
// name => amount as HTML) for more amounts than the subtotal.
function pg_sw_list_period_rows($periods)
{
    $rows = array();
    foreach ((array)$periods as $period => $amounts) {
        $row = array('__period_name' => (string)lang((string)$period));
        foreach (is_array($amounts) ? $amounts : array('__period_subtotal' => $amounts) as $token => $html) {
            $row[$token] = _pg_op_price_text($html);
        }
        $rows[] = $row;
    }
    return $rows;
}

// A price get_order_preview() wrote as HTML (prepare_price_for_output()'s
// nowrap span) as the text a list row carries: the pass escapes row values
// once, so the markup and the entity are taken off here.
function _pg_op_price_text($html)
{
    return html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// The rows of the cart's product form lists: array('cart.item_forms' =>
// array(item id => rows), 'cart.item_form_fields' => array(form key =>
// rows), 'cart.item_form_field_options' => array(field key => rows)).
// $items: the cart widget's items, a line with a product form with 'form'
// (_pg_cart_item_form_blocks()). A block's key is the item id times 1000
// plus its number, or the block's own (a part of a set,
// pg_bundle_item_part_form_blocks()), a field's the block's key and its place in three digits,
// so keys stay digits. An information field without label or text gives no
// row. Raw values but the information and a pick list's choices, which are
// markup: the pass escapes the rest once.
function pg_sw_list_cart_form_rows($items)
{
    $out = array('cart.item_forms' => array(), 'cart.item_form_fields' => array(), 'cart.item_form_field_options' => array());
    foreach ((array)$items as $item) {
        if (!is_array($item) || empty($item['form']) || !is_array($item['form'])) continue;
        $id = isset($item['item_id']) ? (int)$item['item_id'] : 0;
        if ($id <= 0) continue;
        foreach ($item['form'] as $b) {
            $key = (string)($b['key'] ?? $id * 1000 + (int)$b['number']);
            $out['cart.item_forms'][$id][] = array(
                '__form_key'        => $key,
                '__form_name'       => (string)$b['legend'],
                '__form_number'     => (string)(int)$b['number'],
                '__form_count'      => (string)(int)$b['count'],
                '__form_has_legend' => !empty($b['has_legend']) ? '1' : '',
            );
            $n = 0;
            foreach ($b['fields'] as $f) {
                if ($f['kind'] === 'info' && $f['label'] === '' && $f['info'] === '') continue;
                $fkey = $key . sprintf('%03d', ++$n);
                $out['cart.item_form_fields'][$key][] = array(
                    '__field_key'          => $fkey,
                    '__field_label'        => $f['label'],
                    '__field_control'      => $f['kind'],
                    '__field_required'     => $f['required'] ? '1' : '',
                    '__field_is_info'      => ($f['kind'] === 'info') ? '1' : '',
                    '__field_has_info'     => ($f['info'] !== '') ? '1' : '',
                    '__field_info_html'    => $f['info'],
                    '__field_name'         => $f['name'],
                    '__field_id'           => $f['id'],
                    '__field_type'         => $f['type'],
                    '__field_value'        => $f['value'],
                    '__field_maxlength'    => $f['maxlength'] > 0 ? (string)(int)$f['maxlength'] : '',
                    '__field_rows'         => $f['rows'] > 0 ? (string)(int)$f['rows'] : '',
                    '__field_cols'         => $f['cols'] > 0 ? (string)(int)$f['cols'] : '',
                    '__field_multiple'     => $f['multiple'] ? '1' : '',
                    '__field_options_html' => ($f['kind'] === 'select') ? _pg_cart_item_form_options_html($f) : '',
                    '__field_file'         => $f['file'],
                    '__field_file_size'    => isset($f['file_size']) ? (string)$f['file_size'] : '',
                    '__field_file_url'     => isset($f['file_url']) ? (string)$f['file_url'] : '',
                    '__field_file_image'   => isset($f['file_image_url']) ? (string)$f['file_image_url'] : '',
                    '__field_file_remove'  => isset($f['file_remove']) ? (string)$f['file_remove'] : '',
                    '__field_accept'           => (string)($f['accept'] ?? ''),
                    '__field_file_takes'       => (string)($f['file_takes'] ?? ''),
                    '__field_file_box'         => (string)($f['file_box'] ?? ''),
                    '__field_control_required' => !empty($f['control_required']) ? '1' : '',
                    '__field_error'        => isset($f['error']) ? (string)$f['error'] : '',
                );
                if ($f['kind'] !== 'choice') continue;
                foreach ($f['options'] as $opt) {
                    $out['cart.item_form_field_options'][$fkey][] = array(
                        '__option_label'    => $opt['label'],
                        '__option_value'    => $opt['value'],
                        '__option_id'       => $opt['id'],
                        '__option_name'     => $f['name'],
                        '__option_type'     => $f['type'],
                        '__option_checked'  => $opt['selected'] ? '1' : '',
                        // A check box group is never required as a whole.
                        '__option_required' => ($f['required'] && $f['type'] === 'radio') ? '1' : '',
                    );
                }
            }
        }
    }
    return $out;
}

// The rows of the cart's schedule lists: array('cart.item_schedule' =>
// array(item id => one row)). $items: the cart widget's items, a line whose
// schedule the customer may set with 'schedule' (_pg_cart_recurring_schedule());
// $rules: pg_cart_schedule_rules(). Raw values but the frequency's options,
// which are markup: the pass escapes the rest once.
function pg_sw_list_cart_schedule_rows($items, $rules)
{
    $out = array();
    foreach ((array)$items as $item) {
        if (!is_array($item) || empty($item['schedule']) || !is_array($item['schedule'])) continue;
        $s  = $item['schedule'];
        $id = isset($s['item_id']) ? (int)$s['item_id'] : 0;
        if ($id <= 0) continue;
        $bad = function ($k) use ($s) { return !empty($s['invalid'][$k]) ? 'is-invalid' : ''; };
        $out[$id][] = array(
            '__schedule_item'                => (string)$id,
            '__schedule_period'              => isset($s['period']) ? (string)$s['period'] : '',
            '__schedule_payments'            => isset($s['payments']) ? (string)$s['payments'] : '',
            '__schedule_start'               => isset($s['start']) ? (string)$s['start'] : '',
            '__schedule_payments_required'   => !empty($rules['payments_required']) ? '1' : '',
            '__schedule_payments_help'       => isset($rules['payments_help']) ? (string)$rules['payments_help'] : '',
            '__schedule_start_shown'         => !empty($rules['show_start']) ? '1' : '',
            '__schedule_period_invalid'      => $bad('period'),
            '__schedule_payments_invalid'    => $bad('payments'),
            '__schedule_start_invalid'       => $bad('start'),
            '__schedule_period_options_html' => isset($s['options_html']) ? (string)$s['options_html'] : '',
        );
    }
    return array('cart.item_schedule' => $out);
}

// The rows of the cart's gift card lists: array('cart.item_gift_cards' =>
// array(item id => rows)). $items: the cart widget's items, a gift card
// line with 'gift_cards' (number, count, prefix, and the values its
// controls show: recipient_email_address, from_name, message,
// delivery_date). Raw values: the pass escapes them once.
function pg_sw_list_cart_gift_card_rows($items)
{
    $out = array();
    foreach ((array)$items as $item) {
        if (!is_array($item) || empty($item['gift_cards']) || !is_array($item['gift_cards'])) continue;
        $id = isset($item['item_id']) ? (int)$item['item_id'] : 0;
        if ($id <= 0) continue;
        foreach ($item['gift_cards'] as $c) {
            $g = function ($k) use ($c) { return isset($c[$k]) ? (string)$c[$k] : ''; };
            $out[$id][] = array(
                '__gift_card_number'        => (string)(int)$g('number'),
                '__gift_card_count'         => (string)(int)$g('count'),
                '__gift_card_field'         => $g('prefix'),
                '__gift_card_email'         => $g('recipient_email_address'),
                '__gift_card_from_name'     => $g('from_name'),
                '__gift_card_message'       => $g('message'),
                '__gift_card_delivery_date' => $g('delivery_date'),
            );
        }
    }
    return array('cart.item_gift_cards' => $out);
}

// The cart link's lines in the cart widget's item shape
// (pg_sw_list_cart_rows()): one query over the visitor's active lines,
// ordered as the cart orders them. $fmt_money formats minor units; the
// detail page is the catalog detail page the site resolves, the removal
// goes through remove_item_from_cart.php back to this page.
function pg_sw_list_cart_read($order_id, $fmt_money)
{
    $order_id = (int)$order_id;
    if ($order_id <= 0) return array();
    $rows = db_items(
        "SELECT oi.id AS item_id, oi.product_id, oi.product_name, oi.quantity, oi.price, oi.ship_to_id,
                p.address_name, p.image_name, p.short_description, p.enabled AS product_enabled
         FROM order_items oi
         LEFT JOIN products p ON oi.product_id = p.id
         WHERE oi.order_id = '" . $order_id . "'" . pg_order_item_active_sql('oi') . "
         ORDER BY oi.ship_to_id ASC, oi.id ASC"
    );
    if (!$rows) return array();
    // No picture whose file was deleted, asked once for the cart.
    return pg_sw_list_cart_read_items(pg_shop_rows_pictures($rows, 'product_id'), $fmt_money,
        pg_sw_catalog_detail_page_name(0),
        defined('OUTPUT_PATH') ? OUTPUT_PATH : '/',
        defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software',
        function_exists('get_request_uri') ? get_request_uri() : (isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/'),
        isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : '');
}

// The rows pg_sw_list_cart_read() read, in the cart widget's item shape.
// $detail: the page product links open ('' none); $base: the site's output
// path; $soft: the software directory; $send: the page the removal comes
// back to; $token: the visitor's CSRF token. A line links to its product
// as an order line does (pg_sw_order_item_url()): nowhere for a removed or
// switched-off product or without a detail page, where a bare /<address>
// does not resolve. Pure.
function pg_sw_list_cart_read_items($rows, $fmt_money, $detail, $base, $soft, $send, $token)
{
    $send  = pg_sw_list_cart_back_uri($send);
    $items = array();
    foreach ((array)$rows as $r) {
        if (!is_array($r)) continue;
        $qty  = (int)$r['quantity'];
        $unit = (int)$r['price'];
        $items[] = array(
            'item_id'           => (int)$r['item_id'],
            'name'              => (string)$r['product_name'],
            'short_description' => (string)$r['short_description'],
            'qty'               => $qty,
            'unit_price'        => $fmt_money($unit),
            'line_total'        => $fmt_money($unit * $qty),
            'image'             => pg_product_picture_url($r['image_name'], $base),
            'url'               => pg_sw_order_item_url($r['address_name'], !empty($r['product_enabled']), $detail, $base),
            'remove_url'        => $base . $soft . '/remove_item_from_cart.php?order_item_id=' . (int)$r['item_id']
                                   . '&screen=shopping_cart&send_to=' . urlencode($send) . '&token=' . $token,
            'ship_to_id'        => (int)$r['ship_to_id'],
        );
    }
    return $items;
}

// The page a mini cart's removal comes back to: $uri without the
// cart_added parameter, which shows the "added to cart" notice once
// (pg_sw_cart_toast_script()); the rest of the address stays as written.
// Pure.
function pg_sw_list_cart_back_uri($uri)
{
    $uri = (string)$uri;
    $q = strpos($uri, '?');
    if ($q === false) return $uri;
    $hash = '';
    $h = strpos($uri, '#', $q);
    if ($h !== false) {
        $hash = substr($uri, $h);
        $uri  = substr($uri, 0, $h);
    }
    $keep = array();
    foreach (explode('&', substr($uri, $q + 1)) as $part) {
        if ($part === '') continue;
        $name = explode('=', $part, 2)[0];
        if (rawurldecode($name) === 'cart_added') continue;
        $keep[] = $part;
    }
    return substr($uri, 0, $q) . ($keep ? '?' . implode('&', $keep) : '') . $hash;
}
