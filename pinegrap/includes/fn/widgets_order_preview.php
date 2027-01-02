<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Order Preview system widget (kind
 * 'order_preview'): the last step of the classic multi-step checkout, drawn
 * by the designer. The visitor reviews the order's recipients, items and
 * totals, the billing details given on the step before, picks a payment
 * method and places the order.
 *
 * Every figure, payment method and setting comes from get_order_preview()
 * (get_order_preview.php), which hands the widget the values it computes
 * for a custom layout: the widget draws them, it never computes a total of
 * its own. It posts to order_preview.php with the classic page's field
 * names, so submit_order() checks and charges the order as it always did.
 * The page's settings are its order_preview_pages row: a page of the
 * classic type keeps its own, any other page gets one written from the
 * widget's settings, and the handler takes a page that has one
 * (pg_page_for_visitor()).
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
 * The widget's visibility flags, from the values get_order_preview()
 * computes for a custom layout.
 *
 * @param array $d          the layout values ('layout_data_only')
 * @param array $currencies pg_sw_currency_rows()
 * @return array
 */
function pg_op_flags($d, $currencies = array())
{
    $d = is_array($d) ? $d : array();
    $on = function ($k) use ($d) { return !empty($d[$k]); };
    $filled = function ($k) use ($d) { return isset($d[$k]) && (string)$d[$k] !== ''; };
    $methods = isset($d['number_of_payment_methods']) ? (int)$d['number_of_payment_methods'] : 0;
    $op_flags = array(
        'has_items'                 => $on('recipients'),
        'cart_empty'                => !$on('recipients'),
        'has_shipping'              => $on('shippable_items'),
        'shows_subtotal'            => $on('show_subtotal'),
        'has_discount'              => $filled('discount_info'),
        'has_tax'                   => $filled('tax_info'),
        'has_gift_card_discount'    => $filled('gift_card_discount_info'),
        // Its two parts: the customer's store credit and the plain cards.
        'has_store_credit_line'     => $filled('store_credit_info'),
        'has_gift_card_line'        => $filled('plain_gift_card_info'),
        'has_surcharge'             => $on('show_surcharge'),
        'surcharge_message'         => $on('surcharge_message'),
        'has_currency_disclaimer'   => $on('total_disclaimer'),
        'has_recurring'             => $on('recurring_items'),
        // A classic layout's two tables: what is charged today has its own
        // column beside the totals, which stand alone without it.
        'has_nonrecurring'          => $on('nonrecurring_items'),
        'no_nonrecurring'           => !$on('nonrecurring_items'),
        'has_arrival_dates'         => $on('arrival_dates'),
        'has_start_date'            => $on('start_date'),
        'is_multi_recipient'        => defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE == 'multi-recipient',
        'has_applied_offers'        => !empty($d['number_of_applied_offers']),
        'has_payment'               => $on('payment'),
        'has_gift_card_code'        => $on('gift_card_code'),
        'has_store_credit'          => !empty($d['store_credit']['show']),
        'many_payment_methods'      => $methods > 1,
        'pays_by_card'              => $on('credit_debit_card'),
        'pays_by_paypal'            => $on('paypal_express_checkout'),
        'pays_by_iyzico'            => $on('pay_with_iyzico'),
        'pays_offline'              => $on('offline_payment'),
        'has_card_verification_help' => $filled('card_verification_number_url'),
        'has_installments'          => $on('installment'),
        'has_threedsecure'          => $on('threedsecure'),
        'threedsecure_required'     => $filled('threedsecure_required'),
        'has_terms'                 => $filled('terms_url'),
        'can_purchase'              => $on('purchase_now_button'),
        'has_billing_form'          => $on('billing_form'),
        'has_custom_field_1'        => $filled('custom_field_1_label'),
        'has_custom_field_2'        => $filled('custom_field_2_label'),
        'has_po_number'             => $filled('po_number'),
        'is_tax_exempt'             => $on('tax_exempt'),
        // The reverse charge of a VAT id VIES confirmed (pg_vat_customer_billing()).
        'has_vat_note'              => $filled('vat_note'),
        'has_currency_choice'       => count((array)$currencies) > 1,
        // A classic layout's parts: the shipping line, the totals' own
        // button, the one method's heading, the billing address's lines.
        'has_shipping_cost'         => $filled('shipping_info'),
        'no_surcharge'              => !$on('show_surcharge'),
        'has_applied_gift_cards'    => $on('applied_gift_cards'),
        // A classic layout's two ways to print them: one by itself, or a list.
        'has_many_gift_cards'       => count((array)($d['applied_gift_cards'] ?? array())) > 1,
        'has_one_gift_card'         => count((array)($d['applied_gift_cards'] ?? array())) === 1,
        'has_many_offers'           => (int)($d['number_of_applied_offers'] ?? 0) > 1,
        'has_one_offer'             => (int)($d['number_of_applied_offers'] ?? 0) === 1,
        'can_purchase_in_totals'    => $on('purchase_now_button') && !$on('recurring_items'),
        'one_payment_method'        => $methods === 1,
        'has_installment_table'     => $filled('installment_table'),
        'shows_custom_field_1'      => $filled('custom_field_1_label') && $filled('custom_field_1'),
        'shows_custom_field_2'      => $filled('custom_field_2_label') && $filled('custom_field_2'),
        'has_billing_form_title'    => $filled('billing_form_title'),
        'billing_has_name'          => $filled('billing_first_name'),
        'billing_has_company'       => $filled('billing_company'),
        'billing_has_address_1'     => $filled('billing_address_1'),
        'billing_has_address_2'     => $filled('billing_address_2'),
        'billing_has_city_line'     => $filled('billing_city') || $filled('billing_state') || $filled('billing_zip_code'),
        'billing_has_city'          => $filled('billing_city'),
        'billing_has_country'       => $filled('billing_country'),
        'billing_has_phone'         => $filled('billing_phone_number'),
        'billing_has_fax'           => $filled('billing_fax_number'),
        'billing_has_email'         => $filled('billing_email_address'),
    );
    return $op_flags;
}

/**
 * The "Use my store credit" box as the stock order preview layout draws it:
 * its checkbox presses the Update button, and the page comes back with the
 * new totals. Empty without credit to spend.
 *
 * @param array $box  pg_credit_checkout_box()
 * @return string  HTML
 */
function pg_op_store_credit_html($box)
{
    if (empty($box['show'])) return '';
    return '<div class="form-group store_credit">'
        . '<input type="hidden" name="store_credit_shown" value="1">'
        . '<div class="form-check form-check-inline">'
        . '<input type="checkbox" name="use_store_credit" id="use_store_credit" value="1" class="form-check-input"' . (!empty($box['checked']) ? ' checked' : '')
        . ' onchange="var b = this.form.elements[\'submit_store_credit\']; if (b) { b.click(); }"> '
        . '<label for="use_store_credit" class="form-check-label">' . h(lang('Use my store credit')) . ' (' . prepare_price_for_output($box['balance'], false, '', 'html') . ')</label>'
        . '</div> '
        . '<button type="submit" name="submit_store_credit" class="btn btn-default btn-secondary btn-sm" formnovalidate>' . h(lang('Update')) . '</button>'
        . '</div>';
}

/**
 * Puts a line above the card fields: first in the pays_by_card node holding
 * the card_number control. Run after the visibility bindings.
 *
 * @param array  $tree the widget tree, changed in place
 * @param string $html
 * @return bool false when the tree has no such node
 */
function pg_op_add_above_card(&$tree, $html)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return false;
    if ((string)($tree['props']['_bindings']['eo_visible_if'] ?? '') === 'pays_by_card'
        && isset(_pg_op_subtree_marks($tree)['controls']['card_number'])) {
        array_unshift($tree['children'], array(
            'type'     => 'content',
            'props'    => array('contentType' => 'custom_html', 'html' => $html, 'cssClass' => ''),
            'children' => array(),
        ));
        return true;
    }
    foreach ($tree['children'] as &$child) {
        if (pg_op_add_above_card($child, $html)) return true;
    }
    return false;
}

/**
 * Stamp the classes software.init_payment_method() (frontend.js) switches
 * while the visitor picks among more than one payment method: the card
 * fields (credit_debit_card) show only for the card, and with a card
 * surcharge the surcharge rows (surcharge_row, surcharge_total_row) replace
 * the total row (total_row). The classes go on nodes found by their
 * bindings, so a saved tree works unchanged: the pays_by_card node holding
 * the card_number control (not the card's radio row), the has_surcharge
 * rows (the one with the total including the surcharge is the total row),
 * and the outermost node holding __cart_total and no other figure. Run after
 * the visibility bindings, which drop what the order does not offer.
 *
 * @param array $tree  the widget tree, changed in place
 * @param array $flags pg_op_flags()
 * @return void
 */
function pg_op_stamp_method_classes(&$tree, $flags)
{
    if (!is_array($tree) || empty($flags['many_payment_methods'])) return;
    _pg_op_stamp_method_node($tree, !empty($flags['has_surcharge']));
}

// Add one class to a node's cssClass, once.
function _pg_op_add_class(&$node, $class)
{
    $css = trim((string)($node['props']['cssClass'] ?? ''));
    if (in_array($class, preg_split('/\s+/', $css), true)) return;
    $node['props']['cssClass'] = $css === '' ? $class : $css . ' ' . $class;
}

// pg_op_stamp_method_classes() for one node and, where it is not the total
// row itself, its children.
function _pg_op_stamp_method_node(&$node, $surcharge)
{
    if (!is_array($node)) return;
    $flag = (string)($node['props']['_bindings']['eo_visible_if'] ?? '');
    $marks = _pg_op_subtree_marks($node);
    if ($flag === 'pays_by_card' && isset($marks['controls']['card_number'])) {
        _pg_op_add_class($node, 'credit_debit_card');
    }
    if ($surcharge && $flag === 'has_surcharge') {
        $total = isset($marks['tokens']['__cart_total_with_surcharge']) && !isset($marks['tokens']['__cart_surcharge']);
        _pg_op_add_class($node, $total ? 'surcharge_total_row' : 'surcharge_row');
    } elseif ($surcharge && array_keys($marks['tokens']) === array('__cart_total')) {
        _pg_op_add_class($node, 'total_row');
        return;
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as &$child) _pg_op_stamp_method_node($child, $surcharge);
    unset($child);
}

/**
 * Offer "Put it on my account" (pg_erp_open_account_option()) with the
 * methods the classic computation found, or alone when it found none: never
 * for an order with a recurring line (submit_order.php refuses it), only
 * with something to pay today. It counts as a method. When it makes the one
 * method two, the branch's hidden payment_method field leaves $d['system'],
 * or init_payment_method() would read it before the radios. Alone, it gets
 * that hidden field, and the payment section and the purchase button, which
 * the branch leaves out while a shop without gift cards has no method.
 *
 * @param array      $d      the layout values, changed in place
 * @param array|null $option pg_erp_open_account_option()
 * @return bool offered
 */
function pg_op_offer_on_account(&$d, $option)
{
    if (!is_array($d) || !is_array($option) || !empty($d['recurring_transaction'])) return false;
    if (empty($d['payment']) && empty($d['nonrecurring_transaction'])) return false;
    $hidden = '<input type="hidden" name="payment_method">';
    $methods = (int)($d['number_of_payment_methods'] ?? 0);
    $d['number_of_payment_methods'] = $methods + 1;
    if ($methods === 1) $d['system'] = str_replace($hidden, '', (string)($d['system'] ?? ''));
    if ($methods < 1) {
        $d['system'] = $hidden . (string)($d['system'] ?? '');
        $d['payment'] = true;
        $d['purchase_now_button'] = true;
    }
    // The card is not the only method any more, so its surcharge is not certain.
    if (!empty($d['show_surcharge'])) $d['surcharge_message'] = true;
    return true;
}

/**
 * The payment method the visitor sent and the error it was sent back with,
 * read before get_order_preview() selects a method and marks its own error.
 *
 * @param liveform $form
 * @return array method, error (null when there is none)
 */
function pg_op_posted_method($form)
{
    $field = $_SESSION['software']['liveforms'][$form->form][$form->index]['payment_method'] ?? array();
    return array(
        'method' => (string)$form->get('payment_method'),
        'error' => $form->check_field_error('payment_method') ? (string)($field['error_message'] ?? '') : null,
    );
}

/**
 * Select the account on the form when it is the only method or the visitor
 * had chosen it, as the custom layouts do. Without another method the form
 * says that there is no payment method: that error goes, and the one the
 * visitor was sent back with is put back.
 *
 * @param liveform $form
 * @param array    $on_account pg_erp_open_account_option()
 * @param array    $posted     pg_op_posted_method()
 * @param int      $others     the other methods offered
 * @return void
 */
function pg_op_choose_on_account($form, $on_account, $posted, $others)
{
    if ((int)$others < 1 || $posted['method'] === (string)$on_account['value']) {
        $form->set('payment_method', (string)$on_account['value']);
    }
    if ((int)$others > 0) return;
    $form->unmark_error('payment_method');
    if ($posted['error'] !== null) $form->mark_error('payment_method', $posted['error']);
}

/**
 * The name of the only method the order is offered, for
 * pg_op_add_single_method(): null while there are more or none, for the card,
 * whose fields say it, and for a tree with a heading of its own for the one
 * method (one_payment_method, a converted classic layout).
 *
 * @param array $tree the widget tree
 * @param array $d    the layout values, the account not counted
 * @return array|null label
 */
function pg_op_single_method($tree, $d)
{
    if ((int)($d['number_of_payment_methods'] ?? 0) !== 1 || !empty($d['credit_debit_card'])
        || strpos((string)json_encode($tree), '"one_payment_method"') !== false) return null;
    if (!empty($d['pay_with_iyzico'])) return array('label' => pg_payment_method_label('Pay With Iyzico'));
    if (!empty($d['paypal_express_checkout'])) return array('label' => pg_payment_method_label('PayPal Express Checkout'));
    if (!empty($d['offline_payment'])) return array('label' => (string)$d['offline_payment_label']);
    $drivers = (array)($d['payment_driver_methods'] ?? array());
    return $drivers ? array('label' => (string)reset($drivers)) : null;
}

/**
 * Name the only method in the tree: the radios are not drawn then, and a
 * saved tree has no other place that says how the order is paid. Its name,
 * and for the account the available credit, stand before the box of the
 * radios (many_payment_methods), or before the first method's part
 * (pays_by_*) where there is no box, in the box's own classes. Run before
 * the visibility bindings, which drop those parts.
 *
 * @param array $tree   the widget tree, changed in place
 * @param array $method label, and note for the account
 *                      (pg_op_single_method(), pg_erp_open_account_option())
 * @return bool the place was found
 */
function pg_op_add_single_method(&$tree, $method)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return false;
    $tree['children'] = array_values($tree['children']);
    foreach ($tree['children'] as $i => $child) {
        $flag = is_array($child) ? (string)($child['props']['_bindings']['eo_visible_if'] ?? '') : '';
        if ($flag !== 'many_payment_methods' && strpos($flag, 'pays_') !== 0) continue;
        if (!isset(_pg_op_subtree_marks($child)['controls']['payment_method'])) continue;
        $css = $flag === 'many_payment_methods' ? (string)($child['props']['cssClass'] ?? '') : 'mb-3';
        $lines = array(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'fw-semibold', 'text' => (string)$method['label'])));
        if ((string)($method['note'] ?? '') !== '') {
            $lines[] = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'small text-muted', 'text' => (string)$method['note']));
        }
        array_splice($tree['children'], $i, 0, array(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => $css), 'children' => $lines)));
        return true;
    }
    foreach ($tree['children'] as &$child) {
        if (pg_op_add_single_method($child, $method)) return true;
    }
    unset($child);
    return false;
}

/**
 * The radio rows a saved tree has no row for: each redirect driver's method
 * (PayTR, PayPal Checkout …), placed before Offline Payment as on the
 * classic page, and On Account last. None while one method is offered.
 *
 * @param array      $d          the layout values
 * @param array|null $on_account pg_erp_open_account_option(), when offered
 * @return array of array(value, label, before_offline)
 */
function pg_op_method_rows($d, $on_account)
{
    $rows = array();
    if ((int)($d['number_of_payment_methods'] ?? 0) < 2) return $rows;
    foreach ((array)($d['payment_driver_methods'] ?? array()) as $value => $label) {
        $rows[] = array('value' => (string)$value, 'label' => (string)$label, 'before_offline' => true);
    }
    if (is_array($on_account)) {
        $rows[] = array('value' => (string)$on_account['value'],
            'label' => (string)$on_account['label'] . ' (' . (string)$on_account['note'] . ')', 'before_offline' => false);
    }
    return $rows;
}

/**
 * Add the rows of pg_op_method_rows() beside the tree's own payment_method
 * radio rows, each a copy of one of them (the card's or Offline Payment's
 * first: no logo) with its value, id and label set and its pays_by_* flag
 * taken off, so it takes the designer's look and saved trees need no change.
 * Run before the visibility bindings, which may drop the row copied.
 *
 * @param array $tree the widget tree, changed in place
 * @param array $rows pg_op_method_rows()
 * @return bool the radio rows were found
 */
function pg_op_add_method_rows(&$tree, $rows)
{
    if (!$rows || !is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return false;
    $template = null;
    $rank = 9;
    $last = -1;
    $offline = -1;
    foreach (array_values($tree['children']) as $i => $child) {
        if (!_pg_op_is_method_row($child)) continue;
        $flag = $child['props']['_bindings']['eo_visible_if'];
        $order = array_search($flag, array('pays_by_card', 'pays_offline'), true);
        $order = $order === false ? 2 : $order;
        if ($order < $rank) {
            $template = $child;
            $rank = $order;
        }
        $last = $i;
        if ($offline < 0 && $flag === 'pays_offline') $offline = $i;
    }
    if ($template === null) {
        foreach ($tree['children'] as &$child) {
            if (pg_op_add_method_rows($child, $rows)) return true;
        }
        unset($child);
        return false;
    }
    $before = $after = array();
    foreach ($rows as $row) {
        $copy = $template;
        unset($copy['props']['_bindings']['eo_visible_if']);
        $id = 'op_pm_' . trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($row['value'])), '_');
        _pg_op_fill_method_row($copy, $row['value'], $id, $row['label']);
        if ($row['before_offline']) $before[] = $copy;
        else $after[] = $copy;
    }
    $tree['children'] = array_values($tree['children']);
    array_splice($tree['children'], $last + 1, 0, $after);
    array_splice($tree['children'], $offline >= 0 ? $offline : $last + 1, 0, $before);
    return true;
}

// A payment method's radio row: under a pays_by_* flag, holding a
// payment_method control and no card field.
function _pg_op_is_method_row($node)
{
    if (!is_array($node)) return false;
    $flag = (string)($node['props']['_bindings']['eo_visible_if'] ?? '');
    if (strpos($flag, 'pays_') !== 0) return false;
    $marks = _pg_op_subtree_marks($node);
    return isset($marks['controls']['payment_method']) && !isset($marks['controls']['card_number']);
}

// Set a copied radio row's radio (value, id, unchecked) and label (text,
// for), and give its nodes their own ids.
function _pg_op_fill_method_row(&$node, $value, $id, $label)
{
    if (!is_array($node)) return;
    if (isset($node['id']) && is_scalar($node['id'])) $node['id'] = $node['id'] . '-' . $id;
    $tag = strtolower((string)($node['props']['tag'] ?? ''));
    if (_pg_member_control_name($node) === 'payment_method') {
        $node['props']['id'] = $id;
        _pg_member_set_attr($node, 'id', null);
        _pg_member_set_attr($node, 'value', $value);
        _pg_member_set_attr($node, 'checked', null);
        return;
    }
    if ($tag === 'label') {
        unset($node['props']['_bindings']['text'], $node['props']['_sentence']);
        _pg_member_set_attr($node, 'for', $id);
        // A label drawn around its radio, as the classic layouts write it,
        // keeps the radio: only the words and pictures beside it are changed.
        $radio = array();
        foreach ((array)($node['children'] ?? array()) as $child) {
            if (!isset(_pg_op_subtree_marks($child)['controls']['payment_method'])) continue;
            _pg_op_fill_method_row($child, $value, $id, $label);
            $radio[] = $child;
        }
        $node['props']['text'] = $radio ? '' : $label;
        $node['children'] = $radio
            ? array_merge($radio, array(array('type' => 'semantic', 'props' => array('tag' => 'span', 'cssClass' => '', 'text' => ' ' . $label), 'children' => array())))
            : array();
        return;
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as &$child) _pg_op_fill_method_row($child, $value, $id, $label);
    unset($child);
}

/**
 * What the billing block of a tree is found by, in a node and its children:
 * detail (a value of the billing details is drawn), billing (that, or the
 * link or the form that goes with it), other (something else the page draws:
 * a value, a control, a list, a section, a part with a condition) and
 * heading (a heading that is no such value).
 *
 * @param array $node
 * @return array
 */
function _pg_op_billing_facts($node)
{
    $facts = array('detail' => false, 'billing' => false, 'other' => false, 'heading' => false);
    if (!is_array($node)) return $facts;
    $props = (array)($node['props'] ?? array());
    preg_match_all('/"(__[a-z0-9_]+)"|\^\^(__[a-z0-9_]+)\^\^/', (string)json_encode($props), $found);
    foreach (array_filter(array_merge($found[1], $found[2])) as $name) {
        if (strpos($name, '__billing_') !== 0) {
            $facts['other'] = true;
            continue;
        }
        $facts['billing'] = true;
        if ($name !== '__billing_update_url' && $name !== '__billing_form_title') $facts['detail'] = true;
    }
    $section = (string)($props['_bindings']['section'] ?? '');
    $flag = (string)($props['_bindings']['eo_visible_if'] ?? '');
    if ($section === 'billing_form' || $flag === 'has_billing_form') $facts['billing'] = true;
    if (($section !== '' && $section !== 'billing_form') || ($flag !== '' && $flag !== 'has_billing_form' && strpos($flag, 'billing_has_') !== 0)
        || ($node['type'] ?? '') === 'loop_area' || ($props['contentType'] ?? '') === 'messages' || _pg_member_control_name($node) !== '') {
        $facts['other'] = true;
    }
    foreach ((array)($node['children'] ?? array()) as $child) {
        foreach (_pg_op_billing_facts($child) as $fact => $on) $facts[$fact] = $facts[$fact] || $on;
    }
    if (preg_match('/^h[1-6]$/i', (string)($props['tag'] ?? '')) && !$facts['billing']) $facts['heading'] = true;
    return $facts;
}

// The heading of the billing fields, in the look of a heading of the tree.
function _pg_op_billing_heading($like = null)
{
    $props = is_array($like) ? $like['props'] : array('contentType' => 'heading', 'tag' => 'h5', 'cssClass' => 'mb-3');
    unset($props['_bindings'], $props['_bindParams'], $props['_sentence'], $props['id']);
    return array('type' => is_array($like) ? $like['type'] : 'content', 'props' => array('text' => lang('Billing Information')) + $props, 'children' => array());
}

// The first heading in a node's subtree, null for none.
function _pg_op_first_heading($node)
{
    if (!is_array($node)) return null;
    if (preg_match('/^h[1-6]$/i', (string)($node['props']['tag'] ?? ''))) return $node;
    foreach ((array)($node['children'] ?? array()) as $child) {
        $heading = _pg_op_first_heading($child);
        if ($heading !== null) return $heading;
    }
    return null;
}

/**
 * Marks the place of the billing fields (order_preview_billing.php) in the
 * tree, for a page that asks them: where the tree draws the billing details,
 * which are not drawn beside them, else in front of the payment block. The
 * block's box and heading stay, and so do the lines about something else (the
 * PO number, the tax exemption). Run before the visibility bindings, which
 * drop a detail that has no value.
 *
 * @param array $tree the widget tree, changed in place
 * @return bool false when the tree has neither
 */
function pg_op_place_billing_fields(&$tree)
{
    return is_array($tree) && (_pg_op_billing_over_details($tree, false, false) || _pg_op_billing_before_payment($tree));
}

// pg_op_place_billing_fields() over the details of a node's children.
// $titled: a heading stands right in front of the node.
function _pg_op_billing_over_details(&$node, $titled, $placed)
{
    if (empty($node['children']) || !is_array($node['children'])) return $placed;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
    $place = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => PG_ORDER_PREVIEW_BILLING_PLACE, 'cssClass' => ''), 'children' => array());
    $kept = array();
    $before = $titled;
    foreach ($node['children'] as $child) {
        $facts = _pg_op_billing_facts($child);
        if (!$facts['billing']) {
            $before = $before || $facts['heading'];
            $kept[] = $child;
            continue;
        }
        $props = $child['props'] ?? array();
        $box = in_array(strtolower((string)($props['tag'] ?? '')), array('div', 'section', 'article'), true)
            && (string)($props['text'] ?? '') === '' && !isset($props['_bindings']['text']) && !empty($child['children']);
        // Only details: they go, the first of them for the fields.
        if (!$facts['other'] && !$facts['heading'] && !($box && $facts['detail'] && !$placed)) {
            if ($facts['detail'] && !$placed) {
                if (!$before) $kept[] = _pg_op_billing_heading();
                $kept[] = $place;
                $placed = $before = true;
            }
            continue;
        }
        // A condition on a detail would hide the fields with it.
        if (strpos((string)($props['_bindings']['eo_visible_if'] ?? ''), 'billing_has_') === 0) unset($child['props']['_bindings']['eo_visible_if']);
        if (strpos((string)json_encode($props['_bindings']['show_if'] ?? ''), '__billing_') !== false) {
            unset($child['props']['_bindings']['show_if'], $child['props']['_bindParams']['show_if']);
        }
        $placed = _pg_op_billing_over_details($child, $before, $placed);
        $before = $before || $facts['heading'];
        $kept[] = $child;
    }
    $node['children'] = $kept;
    return $placed;
}

// pg_op_place_billing_fields() for a tree that draws no detail.
function _pg_op_billing_before_payment(&$node)
{
    if (empty($node['children']) || !is_array($node['children'])) return false;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
    $node['children'] = array_values($node['children']);
    foreach ($node['children'] as $i => $child) {
        if ((string)($child['props']['_bindings']['eo_visible_if'] ?? '') === 'has_payment') {
            array_splice($node['children'], $i, 0, array(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'mb-4'), 'children' => array(
                _pg_op_billing_heading(_pg_op_first_heading($child)),
                array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => PG_ORDER_PREVIEW_BILLING_PLACE, 'cssClass' => ''), 'children' => array()),
            ))));
            return true;
        }
        if (is_array($child) && _pg_op_billing_before_payment($node['children'][$i])) return true;
    }
    return false;
}

/**
 * The columns of the page's order_preview_pages row the widget's settings
 * change. Only a setting the widget has is written, so a converted classic
 * page keeps what its own screen stored; no next page leaves the stored one.
 * A receipt page turns the order receipt e-mail on (as HTML), none turns it
 * off, as the express order widget does.
 *
 * @param array|null $row the stored row, null when there is none
 * @param array      $cfg the widget's settings
 * @return array column => value, empty when nothing changes
 */
function pg_op_page_row_changes($row, $cfg)
{
    $cfg = is_array($cfg) ? $cfg : array();
    $want = array();
    if (isset($cfg['next_page_id']) && (int)$cfg['next_page_id'] > 0) $want['next_page_id'] = (int)$cfg['next_page_id'];
    foreach (array('terms_page_id', 'card_verification_number_page_id') as $k) {
        if (array_key_exists($k, $cfg)) $want[$k] = max(0, (int)$cfg[$k]);
    }
    if (array_key_exists('offline_payment_always_allowed', $cfg)) {
        $want['offline_payment_always_allowed'] = empty($cfg['offline_payment_always_allowed']) ? 0 : 1;
    }
    if (array_key_exists('offline_payment_label', $cfg)) {
        $want['offline_payment_label'] = mb_substr(trim((string)$cfg['offline_payment_label']), 0, 255);
    }
    if (array_key_exists('order_receipt_email_page_id', $cfg)) {
        $receipt = max(0, (int)$cfg['order_receipt_email_page_id']);
        $want['order_receipt_email'] = $receipt > 0 ? 1 : 0;
        $want['order_receipt_email_page_id'] = $receipt;
        if ($receipt > 0) $want['order_receipt_email_format'] = 'html';
    }
    if (!is_array($row)) return $want;
    $changes = array();
    foreach ($want as $col => $value) {
        if (!isset($row[$col]) || (string)$row[$col] !== (string)$value) $changes[$col] = $value;
    }
    return $changes;
}

/**
 * The page id an earlier checkout step left in the session (the cart,
 * shipping and billing steps write theirs), 0 when the visitor came to the
 * Order Preview without passing that step.
 *
 * @param array|null $ecommerce $_SESSION['ecommerce']
 * @param string     $key       'shipping_address_and_arrival_page_id' or 'billing_information_page_id'
 * @return int
 */
function pg_op_step_page_id($ecommerce, $key)
{
    $value = is_array($ecommerce) && isset($ecommerce[$key]) ? $ecommerce[$key] : 0;
    if (!is_scalar($value) || !ctype_digit((string) $value)) return 0;
    return (int) $value;
}

/**
 * The address of an earlier checkout step's page for its "Change" link, ''
 * when the session names no such page or the page is gone. The billing step's
 * page may be the order preview itself, which has nothing to change there.
 *
 * @param string $key   see pg_op_step_page_id()
 * @param string $query appended to the address, e.g. '?ship_to_id=5'
 * @return string
 */
function pg_op_step_url($key, $query = '')
{
    $page_id = pg_op_step_page_id($_SESSION['ecommerce'] ?? null, $key);
    if (($key === 'billing_information_page_id') && ($page_id > 0) && !pg_checkout_page_takes_billing($page_id)) $page_id = 0;
    $name = $page_id > 0 ? (string) get_page_name($page_id) : '';
    return $name === '' ? '' : PATH . encode_url_path($name) . $query;
}

/**
 * Whether the classic Order Preview opens a recipient's block (its products
 * charged today and its shipping row). A real recipient whose lines all
 * start later still has its shipping charged today, as submit_order.php
 * sums ship_tos.shipping_cost over every recipient, so its block opens for
 * that shipping alone; with no cost there is nothing to show.
 *
 * @param bool       $shipping_on       ECOMMERCE_SHIPPING
 * @param int|string $ship_to_id        0 for the lines that ship nowhere
 * @param bool       $has_today_lines   a line of the recipient is charged today
 * @param float|int  $shipping_cost     the recipient's shipping cost
 * @return bool
 */
function pg_op_recipient_block_shown($shipping_on, $ship_to_id, $has_today_lines, $shipping_cost)
{
    if ($has_today_lines) return true;
    return $shipping_on && ((int) $ship_to_id !== 0) && ($shipping_cost > 0);
}

/**
 * The classic page's "Change" button, '' without an address to point at.
 *
 * @param string $url pg_op_step_url()
 * @return string
 */
function pg_op_change_link_html($url)
{
    return $url === '' ? '' : '<a class="software_button_tiny_secondary" href="' . h($url) . '">' . h(lang('Change')) . '</a>';
}

/**
 * A reviewed custom form (get_form_review_info()'s fields) as a description
 * list: the fields the visitor filled, information fields left out. The
 * data is already prepared for output.
 *
 * @param array $fields
 * @return string
 */
function pg_op_review_fields_html($fields)
{
    $rows = '';
    foreach ((array)$fields as $field) {
        if (!is_array($field) || ($field['type'] ?? '') === 'information') continue;
        $data = isset($field['data_info']) ? (string)$field['data_info'] : '';
        if ($data === '') continue;
        $rows .= '<dt class="col-sm-4">' . h((string)($field['label'] ?? '')) . '</dt>'
            . '<dd class="col-sm-8">' . $data . '</dd>';
    }
    return $rows === '' ? '' : '<dl class="row mb-0">' . $rows . '</dl>';
}

/**
 * A reviewed custom form's fields as the rows of the checkout.answers list:
 * every field in its order, an information field as its own text, as a
 * classic layout's loop over them prints.
 *
 * @param array $fields get_form_review_info()'s fields
 * @return array
 */
function pg_op_answer_rows($fields)
{
    $rows = array();
    foreach ((array)$fields as $field) {
        if (!is_array($field)) continue;
        $info = (($field['type'] ?? '') === 'information');
        $rows[] = array(
            '__answer_is_info'   => $info ? '1' : '',
            '__answer_is_field'  => $info ? '' : '1',
            '__answer_info_html' => $info ? (string)($field['information'] ?? '') : '',
            '__answer_label'     => $info ? '' : (string)($field['label'] ?? ''),
            // A layout that prints the label as markup.
            '__answer_label_html' => $info ? '' : (string)($field['label'] ?? ''),
            '__answer_html'      => $info ? '' : (string)($field['data_info'] ?? ''),
        );
    }
    return $rows;
}

/**
 * What a classic layout's two tables (today's and the recurring charges)
 * read of a recipient beside pg_op_list_rows()'s own values: which of the
 * tables it stands in, its shipping row and its custom shipping form.
 *
 * @param array $r a recipient of get_order_preview()'s data
 * @return array token => value
 */
function pg_op_table_recipient($r)
{
    $on = function ($k) use ($r) { return !empty($r[$k]) ? '1' : ''; };
    return array(
        '__ship_to_today'              => $on('in_nonrecurring'),
        '__ship_to_today_products'     => $on('non_donations_in_nonrecurring'),
        '__ship_to_recurring'          => $on('in_recurring'),
        '__ship_to_recurring_products' => $on('non_donations_in_recurring'),
        '__ship_to_recurring_only'     => empty($r['in_nonrecurring']) ? $on('in_recurring') : '',
        '__ship_to_complete'           => !empty($r['shipping']) ? $on('complete') : '',
        '__ship_to_method_description' => (string)($r['shipping_method_description'] ?? ''),
        '__ship_to_method_alone'       => (string)($r['shipping_method_description'] ?? '') === '' ? '1' : '',
        '__ship_to_form'               => $on('form'),
        '__ship_to_form_title'         => !empty($r['form']) ? (string)($r['form_title'] ?? '') : '',
        '__ship_to_answered'           => !empty($r['form']) ? $on('form_data') : '',
        // Ends in 1 for a recipient, in 2 for an item's form.
        '__answers_key'                => (string)((int)($r['id'] ?? 0) * 10 + 1),
    );
}

/**
 * The same of an item: the tables it stands in, its two descriptions, its
 * picture, its event's dates, its payment schedule and how many gift cards
 * and forms it has.
 *
 * @param array $item an item of a recipient of get_order_preview()'s data
 * @return array token => value
 */
function pg_op_table_line($item)
{
    $on = function ($k) use ($item) { return !empty($item[$k]) ? '1' : ''; };
    $payments = (int)($item['recurring_number_of_payments'] ?? 0);
    $start = (string)($item['recurring_start_date'] ?? '');
    $cards = !empty($item['gift_card']) ? (int)($item['number_of_gift_cards'] ?? 0) : 0;
    $forms = !empty($item['form']) ? (int)($item['number_of_forms'] ?? 0) : 0;
    return array(
        '__line_today'            => $on('in_nonrecurring'),
        '__line_in_recurring'     => $on('in_recurring'),
        '__line_recurring_only'   => empty($item['in_nonrecurring']) ? $on('in_recurring') : '',
        '__line_short_text'       => (string)($item['short_description'] ?? ''),
        '__line_description_html' => (string)($item['full_description'] ?? ''),
        '__line_image'            => (string)($item['image_url'] ?? ''),
        '__line_no_image'         => (string)($item['image_url'] ?? '') === '' ? '1' : '',
        '__line_event_dates_html' => !empty($item['calendar_event']) ? (string)($item['calendar_event']['date_and_time_range'] ?? '') : '',
        '__line_schedule'         => $on('recurring_schedule'),
        // The period as stored on the order, and the product's own, in the
        // words the classic page prints them.
        '__line_period'           => (string)($item['recurring_payment_period'] ?? ''),
        '__line_product_period'   => (string)($item['payment_period'] ?? ''),
        '__line_payments'         => $payments > 0 ? pg_format_number($payments, 0) : '',
        '__line_no_limit'         => $payments > 0 ? '' : '1',
        '__line_start'            => ($start !== '' && !empty($item['recurring_schedule'])) ? pg_op_long_date($start) : '',
        '__line_gift_card'        => $on('gift_card'),
        '__line_card_count'       => (string)$cards,
        '__line_several_cards'    => $cards > 1 ? '1' : '',
        '__line_form'             => $on('form'),
        '__line_form_title'       => !empty($item['form']) ? (string)($item['form_title'] ?? '') : '',
        '__line_form_count'       => (string)$forms,
        '__line_several_forms'    => $forms > 1 ? '1' : '',
    );
}

/**
 * The rows of the lists under an item: every gift card it has, its product
 * forms and each form's answers (pg_op_answer_rows()) under the form's key.
 *
 * @param array $item an item of a recipient of get_order_preview()'s data
 * @return array 'cards' => rows, 'forms' => rows, 'answers' => array(key => rows)
 */
function pg_op_table_line_lists($item)
{
    $out = array('cards' => array(), 'forms' => array(), 'answers' => array());
    $of = function ($number, $count) {
        return lang(array('string' => '{var:1} of {var:2}', 'vars' => array($number, $count)));
    };
    foreach (!empty($item['gift_card']) ? (array)($item['gift_cards'] ?? array()) : array() as $card) {
        $card = is_array($card) ? $card : array();
        $number = (string)($card['quantity_number'] ?? '');
        $date = (string)($card['delivery_date'] ?? '');
        $out['cards'][] = array(
            '__line_gift_number'       => $number,
            '__line_gift_number_text'  => $of($number, (int)($item['number_of_gift_cards'] ?? 0)),
            '__line_gift_email'        => (string)($card['recipient_email_address'] ?? ''),
            '__line_gift_from'         => (string)($card['from_name'] ?? ''),
            '__line_gift_message_html' => nl2br(h((string)($card['message'] ?? ''))),
            '__line_gift_now'          => $date === '0000-00-00' ? '1' : '',
            '__line_gift_delivery'     => $date === '0000-00-00' ? '' : pg_op_long_date($date),
        );
    }
    foreach (!empty($item['form']) ? array_values((array)($item['forms'] ?? array())) : array() as $n => $form) {
        $key = (string)(((int)($item['id'] ?? 0) * 1000 + $n) * 10 + 2);
        $number = (string)($form['quantity_number'] ?? '');
        $out['forms'][] = array(
            '__answers_key'           => $key,
            '__line_form_number'      => $number,
            '__line_form_number_text' => $of($number, (int)($item['number_of_forms'] ?? 0)),
        );
        $out['answers'][$key] = pg_op_answer_rows($form['fields'] ?? array());
    }
    return $out;
}

// A date as the classic page writes it.
function pg_op_long_date($value)
{
    return get_absolute_time(array('timestamp' => strtotime((string)$value), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'));
}

/**
 * The recipients of get_order_preview()'s data and their items, as the
 * order preview shows them: one row per recipient with items, each holding
 * its lines, each line its gift cards. Values are text unless named
 * *_html (markup the classic page prints: prices, a product's description,
 * an out-of-stock note, a custom form's answers). What the recipients
 * section (pg_op_recipients_html()) and the recipient lists
 * (pg_op_list_rows()) both draw; 'table' and 'lists' are the lists' alone.
 *
 * @param array $d get_order_preview()'s layout data
 * @return array
 */
function pg_op_recipient_rows($d)
{
    $rows = array();
    $describe = (($d['product_description_type'] ?? '') === 'short_description') ? 'short_description' : 'full_description';
    $date = function ($value) {
        return get_absolute_time(array('timestamp' => strtotime((string)$value), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'));
    };
    foreach ((array)($d['recipients'] ?? array()) as $r) {
        if (!is_array($r) || empty($r['items'])) continue;
        $heading = !empty($r['ship_to_heading']);
        $row = array(
            'key' => (string)(int)($r['id'] ?? 0), 'heading' => $heading,
            'ship_to_name' => '', 'person' => '', 'name_br' => false, 'address' => '', 'arrival' => '',
            'method' => '', 'cost_html' => null, 'update_url' => '', 'form_html' => '', 'lines' => array(),
            'table' => pg_op_table_recipient($r), 'answers' => !empty($r['form']) ? pg_op_answer_rows($r['fields'] ?? array()) : array(),
        );
        if ($heading) {
            $row['ship_to_name'] = (string)$r['ship_to_name'];
            $row['person'] = trim((string)$r['name']);
            $row['name_br'] = ((string)$r['name'] !== '');
            $row['address'] = (string)$r['address'];
            if (!empty($d['arrival_dates']) && !empty($r['arrival_date_name'])) {
                $row['arrival'] = !empty($r['arrival_date_custom'])
                    ? get_absolute_time(array('timestamp' => strtotime((string)$r['arrival_date']), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'))
                    : (string)$r['arrival_date_name'];
            }
            $row['method'] = (string)$r['shipping_method_name'];
            if (isset($r['shipping_cost_info'])) $row['cost_html'] = (string)$r['shipping_cost_info'];
            $row['update_url'] = (string)($r['update_url'] ?? '');
            if (!empty($r['form']) && !empty($r['form_data'])) $row['form_html'] = pg_op_review_fields_html($r['fields']);
        }
        foreach ($r['items'] as $item) {
            // The full description is the product's own HTML, the short one text.
            $title = (string)$item[$describe] === '' ? h((string)$item['name'])
                : ($describe === 'short_description' ? h((string)$item[$describe]) : (string)$item[$describe]);
            $line = array(
                'key' => (string)(int)($item['id'] ?? 0), 'title_html' => $title, 'name' => (string)$item['name'],
                'qty' => (string)(int)$item['quantity'], 'price_html' => isset($item['price_info']) ? (string)$item['price_info'] : null,
                'amount_html' => (string)$item['amount_info'],
                'stock_html' => !empty($item['show_out_of_stock_message']) ? (string)$item['out_of_stock_message'] : '',
                'preorder' => (string)($item['preorder_label'] ?? ''),
                'customer_quantity' => (string)($item['customer_quantity_label'] ?? ''),
                'event' => '', 'event_dates' => null, 'recurring' => '', 'cards' => array(), 'forms_html' => '',
                'table' => pg_op_table_line($item), 'lists' => pg_op_table_line_lists($item),
            );
            if (!empty($item['calendar_event']['name'])) {
                $line['event'] = (string)$item['calendar_event']['name'];
                if (isset($item['calendar_event']['date_and_time_range'])) $line['event_dates'] = (string)$item['calendar_event']['date_and_time_range'];
            }
            if (!empty($item['recurring'])) {
                $line['recurring'] = lang('Payment Period') . ': ' . lang((string)$item['recurring_payment_period'])
                    . ((int)$item['recurring_number_of_payments'] > 0 ? ', ' . lang('Number of Payments') . ': ' . (int)$item['recurring_number_of_payments'] : '')
                    . (!empty($d['start_date']) && (string)$item['recurring_start_date'] !== '' ? ', ' . lang('Start Date') . ': ' . $date($item['recurring_start_date']) : '');
            }
            foreach ((array)($item['gift_cards'] ?? array()) as $n => $card) {
                if (!is_array($card) || (string)$card['recipient_email_address'] === '') continue;
                $line['cards'][] = array('number' => (string)($n + 1), 'email' => (string)$card['recipient_email_address'], 'from' => (string)$card['from_name']);
            }
            foreach ((array)($item['forms'] ?? array()) as $form) {
                // heading: the part of a set the answers are of.
                if (!empty($form['data'])) $line['forms_html'] .= '<div class="small mt-1">' . (isset($form['heading']) ? '<div class="fw-semibold">' . h($form['heading']) . '</div>' : '') . pg_op_review_fields_html($form['fields']) . '</div>';
            }
            $row['lines'][] = $line;
        }
        $rows[] = $row;
    }
    return $rows;
}

// The recipients section of get_order_preview()'s data $d.
function _pg_op_recipients_html($d)
{
    return pg_op_recipients_html(pg_op_recipient_rows($d));
}

/**
 * The recipients section as the classic page lists them, from
 * pg_op_recipient_rows(): the ship-to heading with its address, arrival
 * date and shipping method, the custom shipping form's answers, then each
 * item with its quantity, price and amount, an out-of-stock note, its
 * pre-order note, its event, a recurring item's schedule, its gift cards
 * and product forms.
 * Pure; the designer canvas draws its twin (_sdOpRecipientsHtml()).
 *
 * @param array $rows
 * @return string
 */
function pg_op_recipients_html($rows)
{
    $html = '';
    foreach ((array)$rows as $r) {
        $html .= '<div class="pg-op-recipient mb-4">';
        if ($r['heading']) {
            $html .= '<div class="d-flex flex-wrap justify-content-between gap-2 mb-2">'
                . '<div><div class="fw-semibold">' . h(lang('Ship to')) . ' ' . h($r['ship_to_name']) . '</div>'
                . '<div class="small text-muted">' . h($r['person']) . ($r['name_br'] ? '<br>' : '') . h($r['address']) . '</div>';
            if ($r['arrival'] !== '') {
                $html .= '<div class="small">' . h(lang('Requested Arrival Date')) . ': ' . h($r['arrival']) . '</div>';
            }
            if ($r['method'] !== '') {
                $html .= '<div class="small">' . h(lang('Shipping Method')) . ': ' . h($r['method'])
                    . ($r['cost_html'] !== null ? ' (' . $r['cost_html'] . ')' : '') . '</div>';
            }
            $html .= '</div>' . ($r['update_url'] !== ''
                ? '<a class="small" href="' . h($r['update_url']) . '">' . h(lang('Change')) . '</a>' : '') . '</div>';
            if ($r['form_html'] !== '') {
                $html .= '<div class="small mb-2">' . $r['form_html'] . '</div>';
            }
        }
        $html .= '<ul class="list-group">';
        foreach ($r['lines'] as $line) {
            $html .= '<li class="list-group-item"><div class="d-flex flex-wrap justify-content-between gap-2">'
                . '<div><div>' . $line['title_html'] . '</div><div class="small text-muted">' . h($line['name'])
                . ' &times; ' . $line['qty'] . ($line['price_html'] !== null ? ' @ ' . $line['price_html'] : '') . '</div></div>'
                . '<div class="fw-semibold text-nowrap">' . $line['amount_html'] . '</div></div>';
            if ($line['stock_html'] !== '') {
                $html .= '<div class="small text-danger">' . $line['stock_html'] . '</div>';
            }
            if (($line['preorder'] ?? '') !== '') {
                $html .= '<div class="small fw-semibold">' . h($line['preorder']) . '</div>';
            }
            if (($line['customer_quantity'] ?? '') !== '') {
                $html .= '<div class="small">' . h($line['customer_quantity']) . '</div>';
            }
            if ($line['event'] !== '') {
                $html .= '<div class="small">' . h($line['event']) . ($line['event_dates'] !== null ? ' — ' . $line['event_dates'] : '') . '</div>';
            }
            if ($line['recurring'] !== '') {
                $html .= '<div class="small text-muted">' . h($line['recurring']) . '</div>';
            }
            foreach ($line['cards'] as $card) {
                $html .= '<div class="small">' . h(lang('Gift Card')) . ' ' . $card['number'] . ': ' . h($card['email'])
                    . ($card['from'] !== '' ? ', ' . h(lang('From')) . ' ' . h($card['from']) : '') . '</div>';
            }
            $html .= $line['forms_html'] . '</li>';
        }
        $html .= '</ul></div>';
    }
    return $html;
}

// The applied offers, one line each in the words the offer shows.
function _pg_op_offers_html($offers)
{
    $html = '';
    foreach ((array)$offers as $offer) {
        if (is_array($offer)) $html .= '<li>' . h(pg_offer_public_label($offer)) . '</li>';
    }
    return $html === '' ? '' : '<ul class="mb-0">' . $html . '</ul>';
}

// The applied gift cards: code, amount taken from each, the balance left
// and the link that takes the card off the order.
function _pg_op_gift_cards_html($cards)
{
    $html = '';
    foreach ((array)$cards as $card) {
        if (!isset($card['amount_info'])) continue;
        $html .= '<li class="list-group-item d-flex flex-wrap justify-content-between gap-2">'
            . '<span>' . h((string)$card['protected_code'])
            . ' <span class="small text-muted">(' . h(lang('Remaining Balance')) . ': ' . $card['remaining_balance_info'] . ')</span></span>'
            . '<span>-' . $card['amount_info'] . ' <a class="small ms-2" href="' . h((string)$card['remove_url']) . '">' . h(lang('Remove')) . '</a></span></li>';
    }
    return $html === '' ? '' : '<ul class="list-group mb-3">' . $html . '</ul>';
}

// The recurring payments by period: subtotal, tax and total per period.
function _pg_op_payment_periods_html($periods)
{
    $rows = '';
    foreach ((array)$periods as $p) {
        if (empty($p['exists'])) continue;
        $rows .= '<tr><td>' . h(lang((string)$p['name'])) . '</td><td class="text-end">' . $p['subtotal_info'] . '</td>'
            . '<td class="text-end">' . ($p['tax_info'] ?? '') . '</td><td class="text-end fw-semibold">' . $p['total_info'] . '</td></tr>';
    }
    if ($rows === '') return '';
    return '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>' . h(lang('Payment Period')) . '</th>'
        . '<th class="text-end">' . h(lang('Subtotal')) . '</th><th class="text-end">' . h(lang('Tax')) . '</th>'
        . '<th class="text-end">' . h(lang('Total')) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
}

/**
 * The rows of the order preview's lists (widgets_lists_checkout.php), as
 * pg_sw_list_publish('checkout') files them, from get_order_preview()'s
 * data: the offers applied, the gift cards applied (only those the order
 * takes an amount from, as the section lists them) and the recurring
 * payments by period. Raw values; amounts as text.
 *
 * @param array $d get_order_preview()'s layout data
 * @return array source => array(0 => rows)
 */
function pg_op_list_rows($d)
{
    $out = array('checkout.offers' => array(0 => array()), 'checkout.gift_cards' => array(0 => array()),
                 'checkout.periods' => array(0 => array()), 'checkout.ship_tos' => array(0 => array()),
                 'checkout.lines' => array(), 'checkout.line_gift_cards' => array(),
                 'checkout.line_cards' => array(), 'checkout.line_forms' => array(), 'checkout.answers' => array());
    // The recipients under the whole order, each one's lines under its id,
    // each line's gift cards and forms under the line's id, a form's answers
    // under the key its row carries.
    foreach (pg_op_recipient_rows($d) as $r) {
        $out['checkout.ship_tos'][0][] = array(
            '__ship_to_key' => $r['key'], '__ship_to_heading' => $r['heading'] ? '1' : '', '__ship_to_name' => $r['ship_to_name'],
            '__ship_to_person' => $r['person'], '__ship_to_address' => $r['address'], '__ship_to_arrival' => $r['arrival'],
            '__ship_to_method' => $r['method'], '__ship_to_cost_html' => (string)$r['cost_html'], '__ship_to_has_cost' => $r['cost_html'] !== null ? '1' : '',
            '__ship_to_update_url' => $r['update_url'], '__ship_to_form_html' => $r['form_html'], '__ship_to_has_form' => $r['form_html'] !== '' ? '1' : '',
        ) + $r['table'];
        if ($r['answers']) $out['checkout.answers'][$r['table']['__answers_key']] = $r['answers'];
        foreach ($r['lines'] as $line) {
            $out['checkout.lines'][$r['key']][] = array(
                '__line_key' => $line['key'], '__line_title_html' => $line['title_html'], '__line_name' => $line['name'],
                '__line_qty' => $line['qty'], '__line_price_html' => (string)$line['price_html'], '__line_has_price' => $line['price_html'] !== null ? '1' : '',
                '__line_amount_html' => $line['amount_html'], '__line_stock_html' => $line['stock_html'], '__line_has_stock_note' => $line['stock_html'] !== '' ? '1' : '',
                '__line_preorder_label' => $line['preorder'],
                '__line_customer_quantity_label' => $line['customer_quantity'] ?? '',
                '__line_event' => $line['event'], '__line_event_dates' => (string)$line['event_dates'],
                '__line_recurring' => $line['recurring'], '__line_forms_html' => $line['forms_html'], '__line_has_forms' => $line['forms_html'] !== '' ? '1' : '',
            ) + $line['table'];
            if ($line['lists']['cards']) $out['checkout.line_cards'][$line['key']] = $line['lists']['cards'];
            if ($line['lists']['forms']) $out['checkout.line_forms'][$line['key']] = $line['lists']['forms'];
            $out['checkout.answers'] += $line['lists']['answers'];
            foreach ($line['cards'] as $card) {
                $out['checkout.line_gift_cards'][$line['key']][] = array(
                    '__line_card_number' => $card['number'], '__line_card_email' => $card['email'], '__line_card_from' => $card['from'],
                );
            }
        }
    }
    pg_widget_load('cart_lists');
    $out['checkout.offers'][0] = pg_sw_list_offer_rows($d['applied_offers'] ?? array());
    foreach ((array)($d['applied_gift_cards'] ?? array()) as $card) {
        if (!is_array($card) || !isset($card['amount_info'])) continue;
        $out['checkout.gift_cards'][0][] = array(
            '__gift_card_code'       => (string)$card['protected_code'],
            '__gift_card_amount'     => _pg_op_price_text($card['amount_info']),
            '__gift_card_balance'    => _pg_op_price_text($card['remaining_balance_info']),
            '__gift_card_balance_html' => (string)$card['remaining_balance_info'],
            '__gift_card_remove_url' => (string)$card['remove_url'],
        );
    }
    $periods = array();
    foreach ((array)($d['payment_periods'] ?? array()) as $p) {
        if (!is_array($p) || empty($p['exists'])) continue;
        $periods[(string)$p['name']] = array('__period_subtotal' => $p['subtotal_info'], '__period_tax' => $p['tax_info'] ?? '', '__period_total' => $p['total_info']);
    }
    $out['checkout.periods'][0] = pg_sw_list_period_rows($periods);
    // The classic page's own words and prices beside the list's.
    foreach (array_keys($periods) as $n => $name) {
        $out['checkout.periods'][0][$n] += array('__period_stored' => $name, '__period_subtotal_html' => (string)$periods[$name]['__period_subtotal'],
            '__period_tax_html' => (string)$periods[$name]['__period_tax'], '__period_total_html' => (string)$periods[$name]['__period_total']);
    }
    return $out;
}

/**
 * The elements that take an order preview section's place when the designer
 * opens it ("Convert to design elements"), the twin of
 * _sdOrderPreviewPart(): the applied offers, the applied gift cards and the
 * recurring payments by period, each a list of pg_op_list_rows()'s rows in
 * the markup the section prints. Empty for any other section.
 *
 * @param string $section
 * @return array tree nodes
 */
function pg_op_part($section)
{
    $list = function ($source, $kids) {
        return array('type' => 'loop_area', 'props' => array('source' => $source), 'children' => $kids);
    };
    $bound = function ($tag, $class, $name, $token) {
        return pg_sw_part_el($tag, $class, $name, array('_bindings' => array('text' => $token)));
    };
    if ($section === 'applied_offers') {
        return array(pg_sw_part_el('ul', 'mb-0', lang('Offers applied to the order'), array(), array(
            $list('checkout.offers', array($bound('li', '', lang('Offer text'), '__offer_text'))),
        )));
    }
    if ($section === 'applied_gift_cards') {
        return array(pg_sw_part_el('ul', 'list-group mb-3', lang('Gift cards applied to the order'), array(), array(
            $list('checkout.gift_cards', array(
                pg_sw_part_el('li', 'list-group-item d-flex flex-wrap justify-content-between gap-2', lang('Gift Card'), array(), array(
                    pg_sw_part_el('span', '', lang('Gift Card'), array(), array(
                        pg_sw_part_sentence('span', '', lang('Gift card code (masked)'), '{var:1}', '__gift_card_code'),
                        pg_sw_part_sentence('span', 'small text-muted', lang('Remaining Balance'), '(' . lang('Remaining Balance') . ': {var:1})', '__gift_card_balance'),
                    )),
                    pg_sw_part_el('span', '', lang('Amount taken from the card'), array(), array(
                        pg_sw_part_sentence('span', '', lang('Amount taken from the card'), '-{var:1}', '__gift_card_amount'),
                        pg_sw_part_el('a', 'small ms-2', lang('Remove'), array('text' => lang('Remove'), 'href' => '#',
                            '_bindings' => array('href' => '__gift_card_remove_url'))),
                    )),
                )),
            )),
        )));
    }
    if ($section === 'order_recipients') return pg_op_recipients_part();
    if ($section === 'recurring_payments') {
        $th = function ($class, $text) { return pg_sw_part_el('th', $class, $text, array('text' => $text)); };
        return array(pg_sw_part_el('div', 'table-responsive', lang('Recurring payments by period'), array(), array(
            pg_sw_part_el('table', 'table table-sm mb-0', lang('Table'), array(), array(
                pg_sw_part_el('thead', '', lang('Head'), array(), array(
                    pg_sw_part_el('tr', '', lang('Row'), array(), array(
                        $th('', lang('Payment Period')), $th('text-end', lang('Subtotal')), $th('text-end', lang('Tax')), $th('text-end', lang('Total')),
                    )),
                )),
                pg_sw_part_el('tbody', '', lang('Body'), array(), array(
                    $list('checkout.periods', array(
                        pg_sw_part_el('tr', '', lang('Payment Period'), array(), array(
                            $bound('td', '', lang('Payment Period'), '__period_name'),
                            $bound('td', 'text-end', lang('Subtotal'), '__period_subtotal'),
                            $bound('td', 'text-end', lang('Tax'), '__period_tax'),
                            $bound('td', 'text-end fw-semibold', lang('Total'), '__period_total'),
                        )),
                    )),
                )),
            )),
        )));
    }
    return array();
}

// The recipients section opened (pg_op_part('order_recipients')): a list
// of the recipients, each with its heading, a list of its items and each
// item's gift cards, in the section's markup and words. A part that is the
// classic page's own markup (a price, a product's description, a custom
// form's answers) is a raw value in its element. Twin of
// _sdOrderPreviewRecipientsPart().
function pg_op_recipients_part()
{
    $list = function ($source, $kids) {
        return array('type' => 'loop_area', 'props' => array('source' => $source), 'children' => $kids);
    };
    $el = 'pg_sw_part_el';
    $when = 'pg_sw_part_when';
    $bound = function ($tag, $class, $name, $token, $props = array()) {
        return pg_sw_part_el($tag, $class, $name, array_merge_recursive(array('_bindings' => array('text' => $token)), $props));
    };
    // A sentence of several values: {var:N} is the N-th token.
    $sentence = function ($tag, $class, $name, $text, $tokens, $props = array()) {
        $kids = array();
        foreach ($tokens as $token) $kids[] = pg_sw_part_el('span', '', 'Value', array('_bindings' => array('text' => $token)));
        return pg_sw_part_el($tag, $class, $name, array_merge(array('text' => $text, '_sentence' => true), $props), $kids);
    };
    $heading = $el('div', 'd-flex flex-wrap justify-content-between gap-2 mb-2', lang('Heading'), $when('__ship_to_heading', 'not_empty'), array(
        $el('div', '', lang('Address'), array(), array(
            $sentence('div', 'fw-semibold', lang('Ship to'), lang('Ship to') . ' {var:1}', array('__ship_to_name')),
            $el('div', 'small text-muted', lang('Address'), array(), array(
                $bound('span', '', lang('Recipient name'), '__ship_to_person', $when('__ship_to_person', 'not_empty')),
                $el('br', '', lang('Line break'), $when('__ship_to_person', 'not_empty')),
                $bound('span', '', lang('Address'), '__ship_to_address'),
            )),
            $sentence('div', 'small', lang('Requested Arrival Date'), lang('Requested Arrival Date') . ': {var:1}', array('__ship_to_arrival'),
                $when('__ship_to_arrival', 'not_empty')),
            $el('div', 'small', lang('Shipping Method'), $when('__ship_to_method', 'not_empty'), array(
                $sentence('span', '', lang('Shipping Method'), lang('Shipping Method') . ': {var:1}', array('__ship_to_method')),
                $sentence('span', '', lang('Shipping cost (HTML)'), '({var:1})', array('__ship_to_cost_html'), $when('__ship_to_has_cost', 'not_empty')),
            )),
        )),
        $el('a', 'small', lang('Change'), array_merge(array('text' => lang('Change'), 'href' => '#',
            '_bindings' => array('href' => '__ship_to_update_url', 'show_if' => '__ship_to_update_url'),
            '_bindParams' => array('show_if' => array('op' => 'not_empty'))))),
    ));
    $line = $el('li', 'list-group-item', lang('Item'), array(), array(
        $el('div', 'd-flex flex-wrap justify-content-between gap-2', lang('Item'), array(), array(
            $el('div', '', lang('Product'), array(), array(
                $bound('div', '', lang('Product description (HTML)'), '__line_title_html'),
                $el('div', 'small text-muted', lang('Quantity'), array(), array(
                    $sentence('span', '', lang('Quantity'), '{var:1} × {var:2} @ {var:3}', array('__line_name', '__line_qty', '__line_price_html'),
                        $when('__line_has_price', 'not_empty')),
                    $sentence('span', '', lang('Quantity'), '{var:1} × {var:2}', array('__line_name', '__line_qty'), $when('__line_has_price', 'empty')),
                )),
            )),
            $bound('div', 'fw-semibold text-nowrap', lang('Amount (HTML)'), '__line_amount_html'),
        )),
        $bound('div', 'small text-danger', lang('Out of stock message (HTML)'), '__line_stock_html', $when('__line_has_stock_note', 'not_empty')),
        $bound('div', 'small fw-semibold', lang('Pre-order note'), '__line_preorder_label', $when('__line_preorder_label', 'not_empty')),
        $bound('div', 'small', lang('Maximum for one customer'), '__line_customer_quantity_label', $when('__line_customer_quantity_label', 'not_empty')),
        $el('div', 'small', lang('Event'), $when('__line_event', 'not_empty'), array(
            $sentence('span', '', lang('Event'), '{var:1} — {var:2}', array('__line_event', '__line_event_dates'), $when('__line_event_dates', 'not_empty')),
            $bound('span', '', lang('Event'), '__line_event', $when('__line_event_dates', 'empty')),
        )),
        $bound('div', 'small text-muted', lang('Payment schedule'), '__line_recurring', $when('__line_recurring', 'not_empty')),
        $list('checkout.line_gift_cards', array(
            $el('div', 'small', lang('Gift Card'), array(), array(
                $sentence('span', '', lang('Gift Card'), lang('Gift Card') . ' {var:1}: {var:2}, ' . lang('From') . ' {var:3}',
                    array('__line_card_number', '__line_card_email', '__line_card_from'), $when('__line_card_from', 'not_empty')),
                $sentence('span', '', lang('Gift Card'), lang('Gift Card') . ' {var:1}: {var:2}', array('__line_card_number', '__line_card_email'),
                    $when('__line_card_from', 'empty')),
            )),
        )),
        $bound('div', '', lang('Product form answers (HTML)'), '__line_forms_html', $when('__line_has_forms', 'not_empty')),
    ));
    return array($list('checkout.ship_tos', array(
        $el('div', 'pg-op-recipient mb-4', lang('Recipient'), array(), array(
            $heading,
            $bound('div', 'small mb-2', lang('Custom shipping form answers (HTML)'), '__ship_to_form_html', $when('__ship_to_has_form', 'not_empty')),
            $el('ul', 'list-group', lang('Items of the recipient'), array(), array($list('checkout.lines', array($line)))),
        )),
    )));
}

// The page's order_preview_pages row, made when missing and brought in line
// with the widget's settings.
function _pg_op_page_settings($page_id, $cfg)
{
    $page_id = (int)$page_id;
    if ($page_id <= 0) return;
    $row = db_item("SELECT * FROM order_preview_pages WHERE page_id = '" . $page_id . "'");
    if (!is_array($row)) {
        db("INSERT IGNORE INTO order_preview_pages (page_id) VALUES ('" . $page_id . "')");
        $row = db_item("SELECT * FROM order_preview_pages WHERE page_id = '" . $page_id . "'");
        if (!is_array($row)) return;
    }
    foreach (array('next_page_id', 'terms_page_id', 'card_verification_number_page_id', 'order_receipt_email_page_id') as $k) {
        // A page that is gone is not stored.
        if (!empty($cfg[$k]) && !(int)db_value("SELECT page_id FROM page WHERE page_id = '" . (int)$cfg[$k] . "' LIMIT 1")) unset($cfg[$k]);
    }
    $changes = pg_op_page_row_changes($row, $cfg);
    if ($changes) {
        $set = array();
        foreach ($changes as $col => $value) $set[] = $col . " = '" . e((string)$value) . "'";
        db("UPDATE order_preview_pages SET " . implode(', ', $set) . " WHERE page_id = '" . $page_id . "'");
    }
}

// ============================================================================
// order_preview
// ============================================================================

// Render an 'order_preview' system widget.
//
// Tokens (figures are the classic page's price HTML, the cart's names):
// ^^__cart_subtotal^^, ^^__cart_discount^^, ^^__cart_tax^^,
// ^^__cart_shipping^^, ^^__cart_gift_card_discount^^, ^^__cart_surcharge^^,
// ^^__surcharge_percentage^^, ^^__cart_total^^, ^^__cart_total_with_surcharge^^,
// ^^__cart_total_charged^^ (the total in the base currency charged, while
// the visitor reads another), ^^__cart_total_with_surcharge_charged^^ (the
// same with the surcharge), ^^__currency_disclaimer^^,
// ^^__purchase_now_label^^, the order view's ^^__billing_name^^,
// ^^__billing_company^^, ^^__billing_address_html^^, ^^__billing_email^^,
// ^^__billing_phone^^, the address's parts ^^__billing_salutation^^,
// ^^__billing_first_name^^, ^^__billing_last_name^^, ^^__billing_address_1^^,
// ^^__billing_address_2^^, ^^__billing_city^^, ^^__billing_state^^,
// ^^__billing_zip^^, ^^__billing_country^^, ^^__billing_fax^^, and
// ^^__custom_field_1_label^^, ^^__custom_field_1^^,
// ^^__custom_field_2_label^^, ^^__custom_field_2^^, ^^__po_number^^,
// ^^__billing_form_title^^, ^^__offline_payment_label^^,
// ^^__paypal_image_url^^, ^^__iyzico_image_url^^.
// Links: ^^__billing_update_url^^, ^^__terms_url^^, ^^__card_verification_url^^,
// ^^__cart_url^^.
// Sections: order_recipients, applied_gift_cards, recurring_payments,
// applied_offers, billing_form, installment_table, store_credit_box,
// card_installments.
// Lists (pg_op_list_rows()): checkout.offers, checkout.gift_cards,
// checkout.periods, checkout.ship_tos; key ^^__ship_to_key^^ (0). Inside a
// recipient checkout.lines, inside an item checkout.line_gift_cards,
// checkout.line_cards and checkout.line_forms, inside a recipient or a form
// checkout.answers (key ^^__answers_key^^).
// Controls by name: payment_method (radios with the method's value),
// card_number, expiration, card_verification_number, installment,
// threedsecure, gift_card_code with the submit_apply_gift_card button, terms,
// and the submit_purchase_now button. Flags: pg_op_flags().
// Currency picker: the currency_id select and the currency_update button
// (pg_sw_currency_picker()), shown by has_currency_choice.
// Errors: liveform 'order_preview'.
// cfg: next_page_id, terms_page_id, card_verification_number_page_id,
// offline_payment_always_allowed, offline_payment_label,
// order_receipt_email_page_id.
function _render_system_widget_order_preview($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    pg_widget_load('cart');
    pg_widget_load('express_order');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';
    // The order this visitor has just placed; the only part drawn while the
    // shop is off.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/completed_order_line.php');
    $received = ($mode === 'background') ? '' : pg_completed_order_line();
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return pg_completed_order_line_boxed($received);
    // The visitor's own order; a background render, the SEO score's render
    // and the search index's have none to show (the operator who saves the
    // page is not its visitor).
    if ($mode === 'background') return '';
    if (function_exists('pg_seo_rendering') && pg_seo_rendering()) return '';
    if (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true) return '';
    if (function_exists('pg_page_cache_personal')) pg_page_cache_personal('checkout');

    $page_id = _pg_sa_page_id();
    _pg_op_page_settings($page_id, $cfg);
    pg_checkout_page_drawn_note('order_preview', $page_id);
    if (!function_exists('get_order_preview')) require_once(PG_FUNCTIONS_DIR . '/get_order_preview.php');
    $posted = pg_op_posted_method(new liveform('order_preview'));
    $d = get_order_preview(array('page_id' => $page_id, 'device_type' => '', 'layout_data_only' => true));
    if (!is_array($d)) return '';
    $form = $d['form'];
    // On a site with no page that takes the billing details they are asked
    // here, in the place they are read out in.
    if ($d['billing_asked']) pg_op_place_billing_fields($tree);

    // On Account and the redirect drivers' methods have no row in a saved
    // tree: their rows are copies of the tree's own radio rows; a method
    // alone is named where the radios would stand.
    $on_account = function_exists('pg_erp_open_account_option') ? pg_erp_open_account_option() : null;
    $others = (int)$d['number_of_payment_methods'];
    if (pg_op_offer_on_account($d, $on_account)) {
        pg_op_choose_on_account($form, $on_account, $posted, $others);
        if ($others < 1) pg_op_add_single_method($tree, $on_account);
    } else {
        $on_account = null;
        $single = pg_op_single_method($tree, $d);
        if ($single !== null) pg_op_add_single_method($tree, $single);
    }
    $currencies = pg_sw_currency_rows();
    $op_flags = pg_op_flags($d, $currencies);
    if ($op_flags['many_payment_methods']) pg_op_add_method_rows($tree, pg_op_method_rows($d, $on_account));
    // The gift card line names the store credit that pays it; where plain
    // cards pay too, each has a line.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');
    // A page converted from a classic layout keeps that layout's own lines.
    $gift_split = (empty($cfg['classic_page']) || pg_sw_placed($tree, '__cart_store_credit'))
        && pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', $op_flags['has_store_credit_line'], $op_flags['has_gift_card_line']);
    _eo_apply_visibility_bindings($tree, $op_flags);
    if (!$op_flags['many_payment_methods']) _pg_member_drop_control($tree, 'payment_method');
    if (!$op_flags['pays_by_card']) {
        foreach (array('card_number', 'expiration', 'card_verification_number', 'threedsecure') as $name) _pg_member_drop_control($tree, $name);
    }
    if (!$op_flags['has_threedsecure']) _pg_member_drop_control($tree, 'threedsecure');
    if (!$op_flags['has_gift_card_code']) {
        _pg_member_drop_control($tree, 'gift_card_code');
        _pg_member_drop_control($tree, 'submit_apply_gift_card');
    }
    if (!$op_flags['has_terms']) _pg_member_drop_control($tree, 'terms');
    if (!$op_flags['can_purchase']) _pg_member_drop_control($tree, 'submit_purchase_now');
    pg_op_stamp_method_classes($tree, $op_flags);
    pg_sw_currency_picker($tree, $widget_id, $currencies, defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0);
    if ($op_flags['threedsecure_required']) {
        // The gateway always asks for 3-D Secure: shown ticked, not changeable.
        _pg_member_edit_control($tree, 'threedsecure', function (&$node) {
            _pg_member_set_attr($node, 'checked', '');
            _pg_member_set_attr($node, 'disabled', '');
        });
    }

    $cart_url = pg_sw_cart_url();
    $links = array(
        '__billing_update_url'     => (string)$d['billing_update_url'],
        '__terms_url'              => (string)$d['terms_url'],
        '__card_verification_url'  => (string)$d['card_verification_number_url'],
        '__cart_url'               => $cart_url,
    );
    _pg_member_drop_empty_links($tree, $links);

    $installments = '';
    if ($op_flags['pays_by_card']) {
        $installments = _eo_render_installment_box($form);
    }
    pg_cf_apply_section_bindings($tree, array(
        'order_recipients'   => _pg_op_recipients_html($d),
        'applied_gift_cards' => _pg_op_gift_cards_html($d['applied_gift_cards']),
        'recurring_payments' => _pg_op_payment_periods_html($d['payment_periods']),
        'applied_offers'     => _pg_op_offers_html($d['applied_offers']),
        'billing_form'       => pg_op_review_fields_html($d['fields']),
        'installment_table'  => (string)$d['installment_table'],
        'store_credit_box'   => pg_op_store_credit_html($d['store_credit'] ?? array()),
        'card_installments'  => $installments,
    ));
    pg_cf_link_labels($tree);
    _pg_inject_messages_node($tree, 'order_preview');
    if ($received !== '') _pg_inject_html_after_messages($tree, $received);
    // Nothing to pay today, and the card is saved for a subscription.
    if ((string)($d['card_saved_text'] ?? '') !== '' && $op_flags['pays_by_card']) {
        $card_saved = '<div class="alert alert-info small mb-3 card_saved_message">' . h((string)$d['card_saved_text']) . '</div>';
        if (!pg_op_add_above_card($tree, $card_saved)) _pg_inject_html_after_messages($tree, $card_saved);
    }

    // The Messages node uses the form up as it prints it; the values the
    // classic computation set on it (the totals posted back, a single
    // method) are still needed by prepare() below, so they are put back.
    $kept_form = $_SESSION['software']['liveforms']['order_preview'] ?? null;
    $split = _split_widget_tree($tree);
    $rendered = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));
    // The offers, gift cards and payment periods as lists of the designer's
    // own elements, filed only when the tree just drawn holds one.
    if (pg_sw_list_wanted('checkout')) pg_sw_list_publish('checkout', pg_op_list_rows($d));
    if ($kept_form !== null) $_SESSION['software']['liveforms']['order_preview'] = $kept_form;

    $billing_country = (string)($d['billing_country_code'] ?? $d['billing_country']);
    $billing_name = pg_person_name($d['billing_first_name'], $d['billing_last_name'], $billing_country, $d['billing_salutation']);
    $billing_lines = pg_address_lines(array(
        'name' => '', 'company' => '', 'country' => $billing_country, 'country_label' => (string)$d['billing_country'],
    ) + pg_address_of($d, 'billing_'), 'plain');
    $tokens = array(
        '__cart_subtotal'           => (string)$d['subtotal_info'],
        '__cart_discount'           => (string)$d['discount_info'],
        '__cart_tax'                => (string)$d['tax_info'],
        '__cart_shipping'           => (string)$d['shipping_info'],
        '__cart_gift_card_discount' => (string)$d[$gift_split ? 'plain_gift_card_info' : 'gift_card_discount_info'],
        '__cart_store_credit'       => (string)$d['store_credit_info'],
        '__gift_card_label'         => h((string)($d['gift_card_label'] ?? '')),
        '__applied_gift_cards_label' => h((string)($d['applied_gift_cards_label'] ?? '')),
        '__cart_surcharge'          => (string)$d['surcharge_info'],
        '__surcharge_percentage'    => h(str_replace('.', pg_number_separators()['decimal'], (string)$d['surcharge_percentage'])),
        '__surcharge_message'       => h(lang(array('string' => '{var:1}% surcharge has been added.', 'vars' => array(str_replace('.', pg_number_separators()['decimal'], (string)$d['surcharge_percentage']))))),
        '__terms_sentence_html'     => $op_flags['has_terms'] ? lang(array('string' => 'I agree to the <a href="{var:1}" target="_blank">terms and conditions</a>.', 'vars' => array(h((string)$d['terms_url'])))) : '',
        '__cart_total'              => (string)$d['total_info'],
        '__cart_total_with_surcharge' => (string)$d['total_with_surcharge_info'],
        '__cart_total_charged'      => (string)$d['base_currency_total_info'],
        '__cart_total_with_surcharge_charged' => (string)$d['base_currency_total_with_surcharge_info'],
        '__currency_disclaimer'     => $op_flags['has_currency_disclaimer'] ? _eo_currency_disclaimer() : '',
        '__purchase_now_label'      => h((string)$d['purchase_now_button_label']),
        '__billing_name'            => h($billing_name),
        '__billing_company'         => h((string)$d['billing_company']),
        '__billing_address_html'    => implode('<br>', array_map('h', $billing_lines)),
        '__billing_email'           => h((string)$d['billing_email_address']),
        '__vat_note'                => h((string)($d['vat_note'] ?? '')),
        '__billing_phone'           => h((string)$d['billing_phone_number']),
        '__billing_fax'             => h((string)$d['billing_fax_number']),
        // The address's own parts, for a classic layout's lines.
        '__billing_salutation'      => h((string)$d['billing_salutation']),
        '__billing_first_name'      => h((string)$d['billing_first_name']),
        '__billing_last_name'       => h((string)$d['billing_last_name']),
        '__billing_address_1'       => h((string)$d['billing_address_1']),
        '__billing_address_2'       => h((string)$d['billing_address_2']),
        '__billing_city'            => h((string)$d['billing_city']),
        '__billing_state'           => h((string)$d['billing_state']),
        '__billing_zip'             => h((string)$d['billing_zip_code']),
        '__billing_country'         => h((string)$d['billing_country']),
        '__custom_field_1_label'    => h((string)$d['custom_field_1_label']),
        '__custom_field_1'          => h((string)$d['custom_field_1']),
        '__custom_field_2_label'    => h((string)$d['custom_field_2_label']),
        '__custom_field_2'          => h((string)$d['custom_field_2']),
        '__po_number'               => h((string)$d['po_number']),
        '__billing_form_title'      => h((string)$d['billing_form_title']),
        '__offline_payment_label'   => h((string)$d['offline_payment_label']),
        '__paypal_image_url'        => h((string)$d['paypal_express_checkout_image_url']),
        '__iyzico_image_url'        => h((string)$d['pay_with_iyzico_image_url']),
        // The key of the checkout lists: their rows are the whole order's.
        '__ship_to_key'             => '0',
    );
    foreach ($links as $k => $v) $tokens[$k] = h($v);
    $rendered = _pg_member_apply_tokens($rendered, $tokens);

    // An empty cart has no form: the classic page's hidden fields and
    // scripts ($d['system']) come only with an order to place.
    if ($op_flags['has_items']) {
        $script = function_exists('pg_cf_validation_script') ? pg_cf_validation_script() : '';
        // Before the form: a visitor who buys access to a private folder is
        // told that an account will be opened.
        $rendered = (string)$d['access_account_line'] . '<form id="pg-op-form-w' . $widget_id . '" action="' . h(_pg_acct_software_path() . '/order_preview.php')
            . '" method="post" novalidate class="needs-validation pg-cf-form pg-order-preview-form">'
            . $rendered . (string)$d['system'] . pg_payment_button_script(array_keys(array_filter(array(
                'PayPal Express Checkout' => $op_flags['pays_by_paypal'],
                'Pay With Iyzico'         => $op_flags['pays_by_iyzico'],
            ))), 'pg-op-form-w' . $widget_id) . $script . '</form>';
        // Values, options and required marks the classic computation set on
        // the form: the totals posted back, the payment method chosen; the
        // checkbox and radio values the visitor posted before. The billing
        // fields come last: what was typed in them is no value name to fill.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_preview_billing.php');
        $rendered = pg_order_preview_billing_into_layout($form->prepare($rendered), pg_order_preview_billing_html($d['billing_asked'], $form, 'widget'));
        // Whether the tree drew the terms checkbox, for submit_order.php.
        pg_checkout_terms_note($page_id, $rendered);
    }
    $form->remove();
    return $rendered . pg_sw_currency_form_html($widget_id, $currencies, get_request_uri());
}
