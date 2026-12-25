<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Order Form system widget (kind 'order_form'):
 * the classic "order form" page drawn by the designer. The products of one
 * product group, each with its check box, quantity box or donation amount
 * (the list layout), or one pick list of them with a quantity (the
 * drop-down layout); the visitor puts many products into the cart at once.
 *
 * The widget posts to order_form.php with the classic page's field names
 * (product_<id>, donation_<id>, recurring_*_<id>, product_id, quantity,
 * ship_to, add_name, submit_add, submit_skip, page_id), so the handler's
 * checks, the items it adds and its redirects stay what they were. The
 * handler reads the page's order_form_pages row: a page of the classic type
 * keeps its own, any other page gets one written from the widget's
 * settings when it is drawn.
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
 * Whether a product can be ordered: stock is not tracked, some is left, or
 * it may be backordered (the classic page's and the handler's test).
 *
 * @param array $product products columns
 * @return bool
 */
function pg_of_product_available($product)
{
    $p = is_array($product) ? $product : array();
    return empty($p['inventory']) || (int)($p['inventory_quantity'] ?? 0) > 0 || !empty($p['backorder']);
}

/**
 * The number of payments a recurring product's schedule posts to the order
 * form, the cart and the express order: blank is no limit (0), else a whole
 * number as pg_cart_posted_quantity() reads it ("1,5" is refused), within the
 * range of the two gateways that set one while the card is a payment method.
 *
 * @param mixed  $value       the posted value
 * @param bool   $credit_card ECOMMERCE_CREDIT_DEBIT_CARD
 * @param string $gateway     ECOMMERCE_PAYMENT_GATEWAY
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return array array(number to store, error message or '')
 */
function pg_of_payments_check($value, $credit_card, $gateway, $separators = null)
{
    $text = is_scalar($value) ? trim((string)$value) : null;
    if ($text === '') return array(0, '');
    $count = ($text === null) ? null : pg_cart_posted_quantity($text, $separators);
    if ($count === null) return array(0, lang('Number of Payments must be a whole number.'));
    if ($credit_card && $gateway === 'ClearCommerce' && ($count < 2 || $count > 999)) {
        return array($count, lang('Number of Payments requires a value from 2-999.'));
    }
    if ($credit_card && $gateway === 'First Data Global Gateway' && ($count < 1 || $count > 99)) {
        return array($count, lang('Number of Payments requires a value from 1-99.'));
    }
    return array($count, '');
}

/**
 * The product layout a page uses: 'drop-down selection', else 'list'.
 *
 * @param mixed $layout
 * @return string
 */
function pg_of_layout($layout)
{
    return ((string)$layout === 'drop-down selection') ? 'drop-down selection' : 'list';
}

/**
 * The widget's visibility flags.
 *
 * @param string $layout    pg_of_layout()
 * @param array  $products  the group's products, each with 'available'
 *                          and 'selection_type'
 * @param bool   $recipient the visitor picks the recipient (multi-recipient
 *                          shipping and an available shippable product)
 * @param string $skip_label the skip button's label ('' for none)
 * @param array  $currencies pg_sw_currency_rows()
 * @param string $currency_code the currency code the site shows beside
 *                          amounts ('' for none)
 * @return array
 */
function pg_of_flags($layout, $products, $recipient, $skip_label, $currencies = array(), $currency_code = '')
{
    $available = 0;
    $non_donations = 0;
    $by = array('checkbox' => 0, 'quantity' => 0);
    foreach ((array)$products as $p) {
        if (empty($p['available'])) continue;
        $available++;
        $type = (string)($p['selection_type'] ?? '');
        if ($type !== 'donation') $non_donations++;
        if (isset($by[$type])) $by[$type]++;
    }
    $list = (pg_of_layout($layout) === 'list');
    // The classic list's column headings: what its rows ask for.
    $checkbox = $list && $by['checkbox'] > 0;
    $quantity = $list && $by['quantity'] > 0;
    $only_donations = $available > $non_donations && $non_donations === 0;
    $of_flags = array(
        'has_products'         => $available > 0,
        'no_products'          => $available === 0,
        'is_list_layout'       => $list,
        'is_dropdown_layout'   => !$list,
        // The drop-down layout asks for a quantity unless every product it
        // offers is a donation.
        'has_quantity'         => !$list && $non_donations > 0,
        'has_recipient_choice' => $available > 0 && (bool)$recipient,
        'has_skip_button'      => trim((string)$skip_label) !== '',
        'has_currency_choice'  => count((array)$currencies) > 1,
        'has_currency_code'    => trim((string)$currency_code) !== '',
        'only_donations'       => $only_donations,
        'not_only_donations'   => !$only_donations,
        'selects_by_checkbox_and_quantity' => $checkbox && $quantity,
        'selects_by_checkbox_only' => $checkbox && !$quantity,
        'selects_by_quantity_only' => $quantity && !$checkbox,
    );
    return $of_flags;
}

/**
 * A product row's flags (list layout): which control it carries, by its
 * selection type, while it can be ordered; else it is unavailable.
 *
 * @param array $product with 'available', 'selection_type', 'recurring',
 *                       'recurring_schedule_editable_by_customer',
 *                       'image_name'
 * @return array
 */
function pg_of_row_flags($product)
{
    $p = is_array($product) ? $product : array();
    $on = !empty($p['available']);
    $type = (string)($p['selection_type'] ?? '');
    $rf = array(
        'order_form_checkbox'    => $on && $type === 'checkbox',
        'order_form_quantity'    => $on && $type === 'quantity',
        'order_form_donation'    => $on && $type === 'donation',
        'order_form_unavailable' => !$on,
        'order_form_has_image'   => trim((string)($p['image_name'] ?? '')) !== '',
        'has_recurring_schedule' => $on && !empty($p['recurring']) && !empty($p['recurring_schedule_editable_by_customer']),
    );
    return $rf;
}

/**
 * The columns of the page's order_form_pages row the widget's settings
 * change. Only a key the widget has is written, so a page of the classic
 * type keeps what its own screen stored; a product group or next page of 0
 * means "the page's own setting" and leaves the stored one.
 *
 * @param array|null $row the stored row, null when there is none
 * @param array      $cfg the widget's settings
 * @return array column => value, empty when nothing changes
 */
function pg_of_page_row_changes($row, $cfg)
{
    $cfg = is_array($cfg) ? $cfg : array();
    $want = array();
    foreach (array('product_group_id', 'add_button_next_page_id', 'skip_button_next_page_id') as $k) {
        if (isset($cfg[$k]) && (int)$cfg[$k] > 0) $want[$k] = (int)$cfg[$k];
    }
    if (array_key_exists('product_layout', $cfg)) $want['product_layout'] = pg_of_layout($cfg['product_layout']);
    foreach (array('add_button_label', 'skip_button_label') as $k) {
        if (array_key_exists($k, $cfg)) $want[$k] = mb_substr(trim((string)$cfg[$k]), 0, 50);
    }
    if (!is_array($row)) return $want;
    $changes = array();
    foreach ($want as $col => $value) {
        if (!isset($row[$col]) || (string)$row[$col] !== (string)$value) $changes[$col] = $value;
    }
    return $changes;
}

/**
 * The widget's tokens outside its rows, escaped once. The currency symbol is
 * stored as HTML (&#8378;): it becomes its character before h(), so the
 * donation box shows it once and a symbol typed as markup shows as text.
 *
 * @param string $add_label  the add button's caption
 * @param string $skip_label the skip button's caption
 * @param string $symbol     the visitor's currency symbol as stored
 * @param string $cart_url   the cart page's address
 * @param string $code       the currency code shown beside amounts
 * @return array token => HTML
 */
function pg_of_tokens($add_label, $skip_label, $symbol, $cart_url, $code = '')
{
    return array(
        '__add_button_label'  => h((string)$add_label),
        '__skip_button_label' => h((string)$skip_label),
        '__currency_symbol'   => h(html_entity_decode((string)$symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
        '__cart_url'          => h((string)$cart_url),
        '__currency_code'     => h((string)$code),
    );
}

// The page's order_form_pages row, made when missing and brought in line
// with the widget's settings; returned as it now stands.
function _pg_of_page_settings($page_id, $cfg, $write)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return array();
    $row = db_item("SELECT * FROM order_form_pages WHERE page_id = '" . $page_id . "'");
    if (!$write) return is_array($row) ? $row : array();
    if (!is_array($row)) {
        db("INSERT IGNORE INTO order_form_pages (page_id) VALUES ('" . $page_id . "')");
        $row = db_item("SELECT * FROM order_form_pages WHERE page_id = '" . $page_id . "'");
        if (!is_array($row)) return array();
    }
    foreach (array('add_button_next_page_id', 'skip_button_next_page_id') as $k) {
        // A page that is gone is not stored.
        if (!empty($cfg[$k]) && !(int)db_value("SELECT page_id FROM page WHERE page_id = '" . (int)$cfg[$k] . "' LIMIT 1")) unset($cfg[$k]);
    }
    $changes = pg_of_page_row_changes($row, $cfg);
    if ($changes) {
        $set = array();
        foreach ($changes as $col => $value) {
            $set[] = $col . " = '" . e((string)$value) . "'";
            $row[$col] = $value;
        }
        db("UPDATE order_form_pages SET " . implode(', ', $set) . " WHERE page_id = '" . $page_id . "'");
    }
    return $row;
}

// The enabled products of an enabled group, in the group's order, as the
// classic page reads them.
function _pg_of_products($group_id)
{
    $group_id = (int)$group_id;
    if ($group_id <= 0 || !db_value("SELECT enabled FROM product_groups WHERE id = '" . $group_id . "'")) return array();
    return (array)db_items(
        "SELECT products.id, products.name, products.image_name, products.short_description,
            products.full_description, products.price, products.selection_type, products.default_quantity,
            products.shippable, products.recurring, products.recurring_schedule_editable_by_customer,
            products.start, products.number_of_payments, products.payment_period, products.inventory,
            " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder, products.out_of_stock_message
        FROM products_groups_xref
        LEFT JOIN products ON products.id = products_groups_xref.product
        WHERE (products_groups_xref.product_group = '" . $group_id . "') AND (products.enabled = '1')
        ORDER BY products_groups_xref.sort_order, products.name");
}

// The enabled product groups that hold an enabled product: the groups whose
// order form _pg_of_products() fills. The designer badges an order form whose
// group is not one of them (pg_sw_widget_setup_missing()).
function pg_of_groups_with_products()
{
    $ids = db_values(
        "SELECT DISTINCT product_groups.id
        FROM product_groups
        INNER JOIN products_groups_xref ON products_groups_xref.product_group = product_groups.id
        INNER JOIN products ON products.id = products_groups_xref.product
        WHERE (product_groups.enabled = '1') AND (products.enabled = '1')");
    return array_values(array_map('intval', is_array($ids) ? $ids : array()));
}

// The product group a page's order form row stores, 0 for none.
function pg_of_page_group($page_id)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return 0;
    return (int)db_value("SELECT product_group_id FROM order_form_pages WHERE page_id = '" . $page_id . "'");
}

// A recurring product's payment schedule, with the classic field names:
// frequency, number of payments and, unless the gateway sets it, the start
// date on the date-and-time control. The values come from the liveform; on a
// first visit the product's own schedule.
function _pg_of_schedule_html($product, $lf, $prefill)
{
    $id = (int)$product['id'];
    $with_start = !ECOMMERCE_CREDIT_DEBIT_CARD || (ECOMMERCE_PAYMENT_GATEWAY != 'ClearCommerce');
    $period = (string)$lf->get_field_value('recurring_payment_period_' . $id);
    $count = (string)$lf->get_field_value('recurring_number_of_payments_' . $id);
    $start = (string)$lf->get_field_value('recurring_start_date_' . $id);
    if ($prefill) {
        $period = (string)$product['payment_period'];
        $count = (string)$product['number_of_payments'];
        $start = date((DATE_FORMAT == 'month_day' ? 'n/j' : 'j/n') . '/Y', time() + (86400 * (int)$product['start']));
    }
    if ($count === '0') $count = '';
    $required = ECOMMERCE_CREDIT_DEBIT_CARD
        && in_array(ECOMMERCE_PAYMENT_GATEWAY, array('ClearCommerce', 'First Data Global Gateway'), true);
    $options = '';
    foreach (get_payment_period_options() as $label => $value) {
        $options .= '<option value="' . h($value) . '"' . ((string)$value === $period ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    $f = 'of_' . $id . '_';
    $html = '<fieldset class="border rounded p-3 mt-2"><legend class="fs-6 fw-semibold w-auto px-1">' . h(lang('Payment Schedule')) . '</legend>'
        . '<div class="row g-2">'
        . '<div class="col-sm-4"><label class="form-label small" for="' . $f . 'period">' . h(lang('Frequency')) . '*</label>'
        . '<select class="form-select form-select-sm" id="' . $f . 'period" name="recurring_payment_period_' . $id . '">' . $options . '</select></div>'
        . '<div class="col-sm-4"><label class="form-label small" for="' . $f . 'count">' . h(lang('Number of Payments')) . ($required ? '*' : '') . '</label>'
        . '<input type="text" inputmode="numeric" autocomplete="off" class="form-control form-control-sm' . ($lf->check_field_error('recurring_number_of_payments_' . $id) ? ' is-invalid' : '') . '" id="' . $f . 'count" name="recurring_number_of_payments_' . $id . '" maxlength="9" value="' . h($count) . '">'
        . '<div class="form-text">' . h(trim(get_number_of_payments_message())) . '</div></div>';
    if ($with_start) {
        // data-pg-date brings the date-and-time control
        // (pg_site_datetime_inject()); the box posts the site's date text.
        $html .= '<div class="col-sm-4"><label class="form-label small" for="recurring_start_date_' . $id . '">' . h(lang('Start Date')) . '*</label>'
            . '<input type="text" class="form-control form-control-sm" id="recurring_start_date_' . $id . '" name="recurring_start_date_' . $id . '" maxlength="10" value="' . h($start) . '" data-pg-date></div>';
    }
    return $html . '</div></fieldset>';
}

/**
 * One product row of the list layout: the row's blocks kept by its flags,
 * its control named for the product (product_<id> or donation_<id>) and
 * filled, its schedule section and tokens filled.
 *
 * @param array  $row_tree  the loop_area's children under a root node
 * @param array  $product   products columns with 'available' and
 *                          'price_html' (the classic price HTML)
 * @param array  $posted    the liveform's 'product' and 'donation' values
 * @param bool   $prefill   the form is new: a quantity box opens with the
 *                          product's default quantity
 * @param string $schedule  the payment schedule's HTML ('' for none)
 * @param int    $widget_id
 * @return string
 */
function pg_of_row_html($row_tree, $product, $posted, $prefill, $schedule, $widget_id)
{
    $p = $product;
    $pid = (int)$p['id'];
    $t = $row_tree;
    $rf = pg_of_row_flags($p);
    _eo_apply_visibility_bindings($t, $rf);
    if (!$rf['order_form_checkbox'] && !$rf['order_form_quantity']) _pg_member_drop_control($t, 'product');
    if (!$rf['order_form_donation']) _pg_member_drop_control($t, 'donation');
    $value = (string)($posted['product'] ?? '');
    _pg_member_edit_control($t, 'product', function (&$node) use ($pid, $rf, $p, $value, $prefill) {
        _pg_member_set_attr($node, 'name', 'product_' . $pid);
        if ($rf['order_form_checkbox']) {
            _pg_member_set_attr($node, 'value', '1');
            _pg_member_set_attr($node, 'checked', $value !== '' ? '' : null);
        } else {
            $qty = $prefill ? (string)(int)$p['default_quantity'] : $value;
            _pg_member_set_attr($node, 'value', ($qty === '' || $qty === '0') ? null : $qty);
        }
    });
    $donation = (string)($posted['donation'] ?? '');
    _pg_member_edit_control($t, 'donation', function (&$node) use ($pid, $donation) {
        _pg_member_set_attr($node, 'name', 'donation_' . $pid);
        _pg_member_set_attr($node, 'value', $donation === '' ? null : $donation);
    });
    pg_cf_apply_section_bindings($t, array('recurring_schedule' => (string)$schedule));
    $html = '';
    foreach ($t['children'] as $child) $html .= _render_tree_node($child, 0, 0);
    // The classic page adds the out-of-stock words of a product whose stock
    // ran out, backordered or not.
    $out_of_stock = (!empty($p['inventory']) && (int)$p['inventory_quantity'] === 0
        && (string)$p['out_of_stock_message'] !== '<p></p>') ? (string)$p['out_of_stock_message'] : '';
    $html = _pg_sw_fill_tokens($html, array(
        '__id'                   => (string)$pid,
        '__name'                 => h((string)$p['name']),
        '__short_description'    => h(pg_product_store_name($p['short_description'], $p['name'])),
        '__description'          => (string)$p['full_description'],
        // A donation has no price, ordered or not (the classic page).
        '__price_formatted'      => ((string)($p['selection_type'] ?? '') === 'donation') ? '' : (string)($p['price_html'] ?? ''),
        '__image_url'            => h(pg_product_picture_url($p['image_name'], PATH)),
        '__image_alt'            => h(pg_product_store_name($p['short_description'], $p['name'])),
        '__out_of_stock_message' => $out_of_stock,
        '__preorder_label'       => h((string)($p['preorder_label'] ?? '')),
    ));
    $html = pg_sw_name_quantity_boxes(pg_sw_quantity_boxes_as_text(pg_sw_sweep_tokens($html), '/^product_\d+$/'), '/^product_(\d+)$/', function () use ($pid, $p) {
        return array($pid => pg_product_store_name($p['short_description'], $p['name']));
    });
    return pg_sw_uniquify_row_ids($html, $widget_id, $pid);
}

// ============================================================================
// order_form
// ============================================================================

// Render an 'order_form' system widget.
//
// loop_area (list layout): one row per enabled product of the group, in the
// group's order. Row tokens (the catalog's names): ^^__id^^, ^^__name^^,
// ^^__short_description^^, ^^__description^^ (rich text),
// ^^__price_formatted^^ (HTML: struck through when an offer lowers it,
// the price before the discount under it),
// ^^__image_url^^, ^^__image_alt^^, ^^__out_of_stock_message^^ (rich text),
// ^^__preorder_label^^ ("Pre-order, ships from <date>" or empty).
// Row controls by name, renamed per row: `product` (check box or quantity
// box, named product_<id>) and `donation` (donation_<id>). Row flags:
// pg_of_row_flags(). Row section: recurring_schedule.
// Controls by name: product_id and quantity (drop-down layout), ship_to and
// add_name (the recipient), the submit_add and submit_skip buttons.
// Tokens: ^^__add_button_label^^, ^^__skip_button_label^^,
// ^^__currency_symbol^^, ^^__currency_code^^, ^^__cart_url^^.
// Currency picker: the currency_id select and the currency_update button
// (pg_sw_currency_picker()), shown by has_currency_choice.
// Flags: pg_of_flags(). Errors: liveform 'order_form'.
// cfg: product_group_id, product_layout, add_button_label,
// add_button_next_page_id, skip_button_label, skip_button_next_page_id.
function _render_system_widget_order_form($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return '';
    // Offer prices, the visitor's recipients and a refused post's values.
    if (function_exists('pg_page_cache_personal')) pg_page_cache_personal('checkout');

    $page_id = _pg_sa_page_id();
    $row = _pg_of_page_settings($page_id, $cfg, pg_preview_as_page_row_write($mode));
    // The widget's settings over the stored row: the same values once
    // written, and still read where nothing is written (no page, a
    // background render, the designer's Preview).
    $settings = array_merge($row, pg_of_page_row_changes(null, $cfg));
    $setting = function ($k) use ($settings) {
        return $settings[$k] ?? '';
    };
    $layout = pg_of_layout($setting('product_layout'));
    $add_label = trim((string)$setting('add_button_label'));
    if ($add_label === '') $add_label = lang('Continue');
    $skip_label = trim((string)$setting('skip_button_label'));

    $lf = new liveform('order_form');
    $prefill = $lf->is_empty();
    // preorder_label: "Pre-order, ships from <date>", '' when none runs.
    $products = pg_preorder_label_rows(_pg_of_products($setting('product_group_id')));
    $discounted = $products ? get_discounted_product_prices() : array();
    $shippable = false;
    foreach ($products as $i => $p) {
        $products[$i]['available'] = pg_of_product_available($p);
        if ($products[$i]['available'] && !empty($p['shippable'])) $shippable = true;
    }
    $recipient = defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING
        && defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE === 'multi-recipient' && $shippable;
    $currencies = pg_sw_currency_rows();
    $currency_code = defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? (string)VISITOR_CURRENCY_CODE_FOR_OUTPUT : '';
    $of_flags = pg_of_flags($layout, $products, $recipient, $skip_label, $currencies, $currency_code);

    // The price before the discount of every product, read once for the
    // form, prints under a product's price (pg_price_reference_html()).
    $references = $products ? pg_price_reference_page(pg_price_reference_page_items($products, $discounted)) : array();
    $price_html = function ($p) use ($discounted, $references) {
        $id = $p['id'];
        return pg_product_price_output($p['id'], $p['price'], isset($discounted[$id]), isset($discounted[$id]) ? $discounted[$id] : '', 'html')
            . pg_price_reference_html(isset($references[(int)$id]) ? $references[(int)$id] : null);
    };

    // A row's own flags are decided per row, below.
    $row_flags = array('order_form_checkbox' => true, 'order_form_quantity' => true, 'order_form_donation' => true,
        'order_form_unavailable' => true, 'order_form_has_image' => true, 'has_recurring_schedule' => true);
    _eo_apply_visibility_bindings($tree, $of_flags + $row_flags);
    if (!$of_flags['has_products']) {
        foreach (array('product_id', 'quantity', 'ship_to', 'add_name', 'submit_add') as $name) _pg_member_drop_control($tree, $name);
    }
    if (!$of_flags['has_quantity']) _pg_member_drop_control($tree, 'quantity');
    if (!$of_flags['has_recipient_choice']) {
        _pg_member_drop_control($tree, 'ship_to');
        _pg_member_drop_control($tree, 'add_name');
    }
    if (!$of_flags['has_skip_button']) _pg_member_drop_control($tree, 'submit_skip');
    pg_sw_currency_picker($tree, $widget_id, $currencies, defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0);

    // The drop-down layout's pick list: each available product with its
    // price; one the stock leaves out carries its out-of-stock words.
    if ($of_flags['is_dropdown_layout']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');
        $labels = array();
        $skus = array();
        foreach ($products as $p) {
            $label = pg_product_store_name($p['short_description'], $p['name']) . ' (' . pg_product_price_output($p['id'], $p['price'], isset($discounted[$p['id']]), isset($discounted[$p['id']]) ? $discounted[$p['id']] : '', 'plain_text') . ')';
            $message = trim(convert_html_to_text((string)$p['out_of_stock_message']));
            if (!$p['available'] && $message !== '') {
                $label .= ' - ' . (mb_strlen($message) > 50 ? mb_substr($message, 0, 50) . '...' : $message);
            }
            $label .= pg_preorder_list_text($p['preorder_label']);
            $labels[$p['id']] = html_entity_decode($label, ENT_QUOTES, 'UTF-8');
            $skus[$p['id']] = (string)$p['name'];
        }
        $choices = array();
        foreach (pg_catalog_distinct_labels($labels, $skus) as $pid => $label) {
            $choices[] = array((string)$pid, $label);
        }
        _pg_acct_select_options($tree, 'product_id', $choices, (string)$lf->get_field_value('product_id'));
        $qty = $prefill ? '1' : (string)$lf->get_field_value('quantity');
        _pg_member_fill_control($tree, 'quantity', $qty);
    }
    if ($of_flags['has_recipient_choice']) {
        _pg_acct_select_options($tree, 'ship_to', _pg_acct_pairs(get_recipient_options()), (string)$lf->get_field_value('ship_to'));
        _pg_member_fill_control($tree, 'add_name', (string)$lf->get_field_value('add_name'));
    }
    _pg_member_edit_control($tree, 'submit_add', function (&$node) use ($add_label) {
        _pg_member_set_attr($node, 'value', $add_label);
    });
    _pg_member_edit_control($tree, 'submit_skip', function (&$node) use ($skip_label) {
        _pg_member_set_attr($node, 'value', $skip_label);
    });
    $cart_url = function_exists('pg_sw_cart_url') ? pg_sw_cart_url() : '';
    _pg_member_drop_empty_links($tree, array('__cart_url' => $cart_url));
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'order_form');

    // The rows are filled before the Messages node prints the liveform and
    // uses it up.
    $split = _split_widget_tree($tree);
    $rows = '';
    if ($split['loop_children'] !== null && $of_flags['is_list_layout'] && $products) {
        $row_tree = array('type' => 'root', 'props' => array(), 'children' => $split['loop_children']);
        foreach ($products as $p) {
            $pid = (int)$p['id'];
            $schedule = '';
            if (pg_of_row_flags($p)['has_recurring_schedule']) {
                $schedule = _pg_of_schedule_html($p, $lf, $prefill);
            }
            $p['price_html'] = $price_html($p);
            $rows .= pg_of_row_html($row_tree, $p, array(
                'product'  => (string)$lf->get_field_value('product_' . $pid),
                'donation' => (string)$lf->get_field_value('donation_' . $pid),
            ), $prefill, $schedule, $widget_id);
        }
    }
    $static = pg_sw_quantity_boxes_as_text(trim(_render_tree_node($split['static_tree'], 0, 0)), '/^quantity$/');
    $rendered = str_replace('<!--pg-loop-slot-->', $rows, $static) . _pg_qty_stepper_inline_js();
    $lf->remove();

    $tokens = pg_of_tokens($add_label, $skip_label, defined('VISITOR_CURRENCY_SYMBOL') ? (string)VISITOR_CURRENCY_SYMBOL : '', $cart_url, $currency_code);
    $rendered = _pg_member_apply_tokens($rendered, $tokens);
    // The picker's own form follows the widget's: forms cannot nest.
    $currency_form = pg_sw_currency_form_html($widget_id, $currencies, get_request_uri());
    if (!$of_flags['has_products'] && !$of_flags['has_skip_button']) return $rendered . $currency_form;

    return _pg_member_form_wrap($rendered, _pg_acct_software_path() . '/order_form.php', array(
        'page_id'         => $page_id,
        'require_cookies' => 'true',
    ), 'pg-order-form') . $currency_form;
}
