<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the order view's forms drawn as default parts
// (widgets_parts.php): the cancel form and the return request form.
//
// Loaded by functions.php through require_once, never on its own.
//
// Every element of these forms is the designer's; what a control sends and
// whether it is required are the system's. A form element bound to the
// form's action gets its address, method and hidden fields; a control
// bound to its value gets its name, id and limits; a submit button bound
// to the form's submit stays a submit. A required control or the submit
// button deleted from the design comes back at the end of its form.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Rewrites the attributes $managed names on $node to $add; the rest stay.
function pg_sw_form_set_attrs(&$node, $managed, $add)
{
    $kept = array();
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
        if (is_array($a) && isset($a['name']) && !isset($managed[strtolower((string)$a['name'])])) $kept[] = $a;
    }
    foreach ($add as $name => $value) $kept[] = array('name' => $name, 'value' => (string)$value);
    $node['props']['_attrs'] = $kept;
}

// The value of the attribute $name on $node, or null.
function pg_sw_form_attr($node, $name)
{
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $a) {
        if (is_array($a) && isset($a['name']) && strtolower((string)$a['name']) === $name) return isset($a['value']) ? (string)$a['value'] : '';
    }
    return null;
}

// Whether a node under $node carries the binding $key = $value.
function pg_sw_form_has_binding($node, $key, $value)
{
    if (!is_array($node)) return false;
    if (isset($node['props']['_bindings'][$key]) && $node['props']['_bindings'][$key] === $value) return true;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) {
        if (pg_sw_form_has_binding($c, $key, $value)) return true;
    }
    return false;
}

// A submit button bound to $action: a semantic button gets type submit, a
// button component becomes a submit button.
function pg_sw_form_submit(&$node)
{
    if (!isset($node['type'])) return;
    if ($node['type'] === 'semantic' && isset($node['props']['tag']) && strtolower((string)$node['props']['tag']) === 'button') {
        pg_sw_form_set_attrs($node, array('type' => 1), array('type' => 'submit'));
    } elseif ($node['type'] === 'component' && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn') {
        $node['props']['btnElement'] = 'button';
        $node['props']['btnType']    = 'submit';
        unset($node['props']['href']);
    }
}

// Makes the semantic form $node post to $action with $hidden (markup: the
// token and the form's own fields) first inside it.
function pg_sw_form_post(&$node, $action, $hidden, $more = array())
{
    pg_sw_form_set_attrs($node, array_merge(array('action' => 1, 'method' => 1), array_fill_keys(array_keys($more), 1)),
        array_merge(array('action' => $action, 'method' => 'post'), $more));
    if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
    array_unshift($node['children'], array('type' => 'content',
        'props' => array('contentType' => 'custom_html', 'html' => $hidden), 'children' => array()));
}

// The hidden send_to field: the page to come back to after sending. It is
// the visitor's address, so its carets are written as &#94; and it cannot
// form a ^^token^^ that a row's fill or the sweep would replace or cut out.
function pg_sw_form_send_to_field($send_to)
{
    return '<input type="hidden" name="send_to" value="' . str_replace('^', '&#94;', h((string)$send_to)) . '">';
}

// The page the order view's forms come back to: the address it was read
// at, without cancel_order.php's notice flag (cancelled=), so a form sent
// after a cancel answer does not show that answer again.
function pg_sw_order_view_send_to($uri)
{
    $uri = (string)$uri;
    if (!preg_match('/[?&]cancelled=/', $uri)) return $uri;
    return _pg_acct_url_without($uri, array('cancelled'));
}

// Gives each label among $node's children that names no control the id of
// a control beside it bound to one of $values (_bindings.value): the first
// one after the label, else the last one before it; and a help line
// (.form-text) beside it the id that the control before it names in its
// aria-describedby. Two controls beside each other keep their own labels.
function pg_sw_form_label_for(&$node, $values)
{
    if (empty($node['children']) || !is_array($node['children'])) return;
    // The bound controls by the child they sit in: the child, or a child's
    // child (an input group).
    $controls = array();
    foreach ($node['children'] as $i => $c) {
        if (!is_array($c)) continue;
        $near = array($c);
        if (isset($c['props']['tag']) && strtolower((string)$c['props']['tag']) !== 'label' && !empty($c['children']) && is_array($c['children'])) {
            foreach ($c['children'] as $g) if (is_array($g)) $near[] = $g;
        }
        foreach ($near as $g) {
            $v = isset($g['props']['_bindings']['value']) ? $g['props']['_bindings']['value'] : '';
            if ($v !== '' && in_array($v, $values, true) && !empty($g['props']['id'])) {
                $controls[] = array('at' => $i, 'id' => (string)$g['props']['id'], 'help' => (string)pg_sw_form_attr($g, 'aria-describedby'));
            }
        }
    }
    if (!$controls) return;
    $helped = array();
    foreach ($node['children'] as $i => &$c) {
        if (!is_array($c) || !isset($c['props']['tag'])) continue;
        $before = null;
        $after = null;
        foreach ($controls as $k => $ctl) {
            if ($ctl['at'] < $i) $before = $k;
            elseif ($ctl['at'] > $i && $after === null) $after = $k;
        }
        $tag = strtolower((string)$c['props']['tag']);
        if ($tag === 'label' && pg_sw_form_attr($c, 'for') === null) {
            $k = ($after !== null) ? $after : $before;
            $attrs = (isset($c['props']['_attrs']) && is_array($c['props']['_attrs'])) ? $c['props']['_attrs'] : array();
            $attrs[] = array('name' => 'for', 'value' => $controls[$k]['id']);
            $c['props']['_attrs'] = $attrs;
        } elseif ($before !== null && $controls[$before]['help'] !== '' && !isset($helped[$before]) && empty($c['props']['id'])
            && in_array('form-text', preg_split('/\s+/', isset($c['props']['cssClass']) ? (string)$c['props']['cssClass'] : ''), true)) {
            $c['props']['id'] = $controls[$before]['help'];
            $helped[$before] = true;
        }
    }
    unset($c);
}

// ── Cancel form ────────────────────────────────────────────────────────

// Whether the order view offers the cancel form: the setting on, an order
// process_order_cancellation() may still cancel, and the signed-in owner
// reading it on the site. cancel_order.php lets only the owner cancel, so a
// guest who has just ordered and the receipt e-mail are offered none.
function pg_sw_order_view_can_cancel($allowed, $status, $is_owner, $email)
{
    $status = (string)$status;
    return $allowed && $is_owner && !$email && $status !== 'cancelled'
        && pg_order_status_move($status, 'cancelled') !== 'refuse';
}

// The cancel form's submit button, as the part draws it.
function pg_sw_part_order_cancel_submit()
{
    return pg_sw_part_el('button', 'btn btn-outline-danger', 'Cancel button', array('_bindings' => array('action' => 'order_cancel_submit')), array(
        pg_sw_part_el('i', 'bi bi-x-circle me-1', 'Icon'),
        pg_sw_part_el('span', '', 'Text', array('text' => lang('Cancel Order'))),
    ));
}

// The order's cancel form (the old __cancel_form): the refund warning
// while the cancel leaves staff a payment to give back
// (cancel_needs_refund, pg_order_cancel_leaves_refund()), the optional
// reason and the destructive button.
// It posts to cancel_order.php and asks the visitor to confirm first
// (pg_sw_order_cancel_wire()).
function pg_sw_part_order_cancel_form($cfg = array())
{
    return array(pg_sw_part_el('form', 'pg-ov-cancel-form', 'Cancellation form', array('_bindings' => array('action' => 'order_cancel_form')), array(
        pg_sw_part_el('div', 'alert alert-warning small mb-3', 'Refund warning', array(
            '_bindings' => array('eo_visible_if' => 'cancel_needs_refund'), '_attrs' => array(array('name' => 'role', 'value' => 'alert'))), array(
            pg_sw_part_el('i', 'bi bi-exclamation-triangle me-1', 'Icon'),
            pg_sw_part_el('span', '', 'Text', array('text' => lang('Payment refunds are processed manually. Please contact us for refund status.'))),
        )),
        pg_sw_part_el('div', 'mb-3', 'Reason', array(), array(
            pg_sw_part_el('label', 'form-label small fw-semibold', 'Label', array('text' => lang('Cancellation reason (optional)'))),
            pg_sw_part_el('textarea', 'form-control', 'Reason', array('_bindings' => array('value' => 'cancel_reason'), '_attrs' => array(
                array('name' => 'rows', 'value' => '2'),
                array('name' => 'placeholder', 'value' => lang('Tell us why you\'re cancelling — helps us improve.')),
            ))),
        )),
        pg_sw_part_order_cancel_submit(),
    )));
}

// Says $text (pg_order_cancel_cards_text(), '' for nothing) in the cancel
// forms under $node: right after the design's refund warning, the element
// shown by cancel_needs_refund, and in its look, so a page saved before the
// sentence existed says it too. Called before the conditions are applied, as
// an order without payment money to give back has the warning dropped. A
// design that took the warning out has neither sentence, and one that shows
// two elements by the condition has it once ($said).
function pg_sw_order_cancel_cards_say(&$node, $text, &$said = false)
{
    if ((string)$text === '' || empty($node['children']) || !is_array($node['children'])) return;
    $kept = array();
    foreach ($node['children'] as $child) {
        $b = (is_array($child) && isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        if (isset($b['eo_visible_if']) && $b['eo_visible_if'] === 'cancel_needs_refund') {
            $kept[] = $child;
            if (!$said) $kept[] = pg_sw_order_cancel_cards_node($child, (string)$text);
            $said = true;
            continue;
        }
        if (is_array($child)) {
            if (isset($b['action']) && $b['action'] === 'order_cancel_form') {
                $form_said = false;
                pg_sw_order_cancel_cards_say($child, $text, $form_said);
            } else {
                pg_sw_order_cancel_cards_say($child, $text, $said);
            }
        }
        $kept[] = $child;
    }
    $node['children'] = $kept;
}

// The card sentence as an element of its own: the refund warning $warning
// without its condition and id, its icon kept and its words replaced; the
// warning as the part draws it where the design made it of a component.
function pg_sw_order_cancel_cards_node($warning, $text)
{
    if (!isset($warning['type']) || $warning['type'] !== 'semantic') {
        $warning = pg_sw_part_el('div', 'alert alert-warning small mb-3', '', array('_attrs' => array(array('name' => 'role', 'value' => 'alert'))), array(
            pg_sw_part_el('i', 'bi bi-exclamation-triangle me-1', 'Icon'),
        ));
    }
    $node = $warning;
    unset($node['id'], $node['props']['id'], $node['props']['_bindings'], $node['props']['_bindParams'], $node['props']['text']);
    $node['props']['customName'] = 'Gift card warning';
    $node['children'] = array();
    foreach ((isset($warning['children']) && is_array($warning['children'])) ? $warning['children'] : array() as $child) {
        if (isset($child['props']['tag']) && strtolower((string)$child['props']['tag']) === 'i') {
            unset($child['id'], $child['props']['id']);
            $node['children'][] = $child;
            break;
        }
    }
    $node['children'][] = pg_sw_part_el('span', '', 'Text', array('text' => $text));

    return $node;
}

// Wires the cancel forms under $node: a form bound to order_cancel_form
// posts to cancel_order.php with the CSRF token, the order and the page to
// come back to, and asks to confirm; its reason box sends
// cancellation_reason (at most 500 characters); a form without its submit
// button gets it back. $ctx: action, token, order_id, send_to.
function pg_sw_order_cancel_wire(&$node, $ctx)
{
    if (!is_array($node)) return;
    $b   = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    $tag = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    $sem = isset($node['type']) && $node['type'] === 'semantic';
    $oid = (int)$ctx['order_id'];
    if ($sem && $tag === 'form' && isset($b['action']) && $b['action'] === 'order_cancel_form') {
        if (!pg_sw_form_has_binding($node, 'action', 'order_cancel_submit')) {
            if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
            $node['children'][] = pg_sw_part_order_cancel_submit();
        }
        pg_sw_form_post($node, $ctx['action'],
            (string)$ctx['token'] . '<input type="hidden" name="order_id" value="' . $oid . '">'
            . pg_sw_form_send_to_field($ctx['send_to']),
            array('data-pg-confirm-msg' => (string)lang('Are you sure you want to cancel this order? This cannot be undone.'),
                  'onsubmit' => 'return window.confirm(this.dataset.pgConfirmMsg);'));
    } elseif ($sem && $tag === 'textarea' && isset($b['value']) && $b['value'] === 'cancel_reason') {
        pg_sw_form_set_attrs($node, array('name' => 1, 'maxlength' => 1, 'id' => 1),
            array('name' => 'cancellation_reason', 'maxlength' => '500'));
        $node['props']['id'] = 'pg-ov-cancel-reason-' . $oid;
        $node['props']['text'] = '';
        $node['children'] = array();
    } elseif (isset($b['action']) && $b['action'] === 'order_cancel_submit') {
        pg_sw_form_submit($node);
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_sw_order_cancel_wire($child, $ctx);
        unset($child);
        pg_sw_form_label_for($node, array('cancel_reason'));
    }
}

// Takes the cancel forms out from under $node, for an order that may not be
// cancelled here: a layout may place the form (the old __cancel_form is
// given it as a part) without the can_cancel condition around it.
function pg_sw_order_cancel_drop(&$node)
{
    if (empty($node['children']) || !is_array($node['children'])) return;
    $kept = array();
    foreach ($node['children'] as $child) {
        if (is_array($child)) {
            if (isset($child['props']['_bindings']['action']) && $child['props']['_bindings']['action'] === 'order_cancel_form') continue;
            pg_sw_order_cancel_drop($child);
        }
        $kept[] = $child;
    }
    $node['children'] = $kept;
}

// ── Return request form ────────────────────────────────────────────────

// The quantity cell of a delivery line: the box while some may go back;
// else, for a gift card line (never returnable), the words saying gift
// cards cannot be returned, and for any other line that the rest is
// already in a return.
function pg_sw_part_order_return_qty_cell()
{
    $done = array_merge_recursive(array('text' => lang('Already in a return')), pg_sw_part_when('__return_item_left', 'eq', '0'));
    $done['_bindings']['show_if_2'] = '__return_item_gift_card';
    $done['_bindParams']['show_if_2'] = array('op' => 'empty');
    return pg_sw_part_el('td', 'text-end', 'To return', array(), array(
        pg_sw_part_order_return_qty_box(),
        pg_sw_part_el('span', 'small text-muted', 'Gift card', array_merge(array('text' => lang('Gift cards cannot be returned')),
            pg_sw_part_when('__return_item_gift_card', 'not_empty'))),
        pg_sw_part_el('span', 'small text-muted', 'Already in a return', $done),
    ));
}

// A delivery line's quantity box, shown while some of the line may go back.
function pg_sw_part_order_return_qty_box()
{
    return pg_sw_part_el('input', 'form-control form-control-sm text-end', 'Quantity', array_merge_recursive(
        array('_bindings' => array('value' => 'return_qty')), pg_sw_part_when('__return_item_left', 'gt', '0')));
}

// The index of the cell in a delivery line's row $row whose words say why
// nothing may go back (a gift card, already in a return), or -1: the
// quantity box's cell when the design deleted only the box.
function pg_sw_order_return_qty_cell_at($row)
{
    foreach ((isset($row['children']) && is_array($row['children'])) ? $row['children'] : array() as $i => $c) {
        if (isset($c['props']['tag']) && strtolower((string)$c['props']['tag']) === 'td'
            && (pg_sw_form_has_binding($c, 'show_if', '__return_item_left') || pg_sw_form_has_binding($c, 'show_if', '__return_item_gift_card'))) {
            return $i;
        }
    }
    return -1;
}

// The reason of a return request, as the part draws it.
function pg_sw_part_order_return_reason()
{
    return pg_sw_part_el('div', 'mb-3', 'Reason', array(), array(
        pg_sw_part_el('label', 'form-label small fw-semibold', 'Label', array('text' => lang('Reason for the return'))),
        pg_sw_part_el('select', 'form-select', 'Reason', array('_bindings' => array('value' => 'return_reason'))),
    ));
}

// The return request form's submit button, as the part draws it.
function pg_sw_part_order_return_submit()
{
    return pg_sw_part_el('button', 'btn btn-outline-primary', 'Request button', array('_bindings' => array('action' => 'order_return_submit')), array(
        pg_sw_part_el('i', 'bi bi-arrow-return-left me-1', 'Icon', array('_attrs' => array(array('name' => 'aria-hidden', 'value' => 'true')))),
        pg_sw_part_el('span', '', 'Text', array('text' => lang('Request a return'))),
    ));
}

// A sentence with one value (W26): $text holds {var:1} where the span
// bound to $token stands.
function pg_sw_part_sentence($tag, $class, $name, $text, $token, $props = array())
{
    return pg_sw_part_el($tag, $class, $name, array_merge(array('text' => $text, '_sentence' => true), $props), array(
        pg_sw_part_el('span', '', 'Value', array('_bindings' => array('text' => $token))),
    ));
}

// The return request form (the old __return_form): a form per delivery a
// return may still be asked for (order.return_deliveries), the recipient
// when the order has several, the last day, who pays for sending the goods
// back, the delivery's products with a quantity box each (order.return_delivery_lines), the reason, a note and
// the request button. Posts to order_return.php (pg_sw_order_return_form_wire()).
function pg_sw_part_order_return_form($cfg = array())
{
    $th = function ($class, $text) {
        return pg_sw_part_el('th', $class, $text, array('text' => $text, '_attrs' => array(array('name' => 'scope', 'value' => 'col'))));
    };
    return array(array('type' => 'loop_area', 'props' => array('source' => 'order.return_deliveries'), 'children' => array(
        pg_sw_part_el('form', 'pg-ov-return-form mb-4', 'Return request form', array('_bindings' => array('action' => 'order_return_form')), array(
            pg_sw_part_sentence('h6', 'fw-semibold mb-2', 'Recipient', lang('Sent to {var:1}'), '__return_delivery_label',
                pg_sw_part_when('__return_delivery_several', 'not_empty')),
            pg_sw_part_sentence('p', 'small text-muted mb-2', 'Last day', lang('You can ask to return these items until {var:1}.'), '__return_delivery_deadline',
                pg_sw_part_when('__return_delivery_deadline', 'not_empty')),
            pg_sw_part_el('p', 'small text-muted mb-2', 'Return shipping', pg_sw_part_value('__return_delivery_shipping', '', 'not_empty')),
            pg_sw_part_el('div', 'table-responsive', 'Products', array(), array(
                pg_sw_part_el('table', 'table table-sm align-middle mb-3', 'Table', array(), array(
                    pg_sw_part_el('thead', '', 'Head', array(), array(
                        pg_sw_part_el('tr', '', 'Row', array(), array(
                            $th('', lang('Product')), $th('text-end', lang('Ordered')), $th('text-end', lang('To return')),
                        )),
                    )),
                    pg_sw_part_el('tbody', '', 'Body', array(), array(
                        array('type' => 'loop_area', 'props' => array('source' => 'order.return_delivery_lines'), 'children' => array(
                            pg_sw_part_el('tr', '', 'Product', array(), array(
                                pg_sw_part_el('td', '', 'Name', array('_bindings' => array('text' => '__return_item_name'))),
                                pg_sw_part_el('td', 'text-end', 'Ordered', array('_bindings' => array('text' => '__return_item_ordered'))),
                                pg_sw_part_order_return_qty_cell(),
                            )),
                        )),
                    )),
                )),
            )),
            pg_sw_part_order_return_reason(),
            pg_sw_part_el('div', 'mb-3', 'Note', array(), array(
                pg_sw_part_el('label', 'form-label small fw-semibold', 'Label', array('text' => lang('Note (optional)'))),
                pg_sw_part_el('textarea', 'form-control', 'Note', array('_bindings' => array('value' => 'return_note'),
                    '_attrs' => array(array('name' => 'rows', 'value' => '2')))),
                pg_sw_part_el('div', 'form-text', 'Help', array('text' => lang('Needed when the reason is "Another reason".'))),
            )),
            pg_sw_part_order_return_submit(),
        )),
    )));
}

// ── A return's moves ───────────────────────────────────────────────────

// The button of a return's move: "I have sent it" or "Withdraw the request".
function pg_sw_part_order_return_move_submit($move)
{
    return ($move === 'shipped')
        ? pg_sw_part_el('button', 'btn btn-primary', 'Sent button', array('text' => lang('I have sent it'), '_bindings' => array('action' => 'order_return_submit')))
        : pg_sw_part_el('button', 'btn btn-sm btn-outline-secondary', 'Withdraw button', array('text' => lang('Withdraw the request'), '_bindings' => array('action' => 'order_return_submit')));
}

// A return request's moves (the old __return_actions_html), in an
// order.returns row: once approved, the parcel's tracking number and "I have
// sent it" (__return_can_mark_sent); while asked, "Withdraw the request"
// (__return_can_withdraw). Both post to order_return.php
// (pg_sw_order_return_form_wire()).
function pg_sw_part_order_return_moves($cfg = array())
{
    return array(
        pg_sw_part_el('form', 'mt-2', 'Sent form', array_merge_recursive(array('_bindings' => array('action' => 'order_return_shipped_form')),
            pg_sw_part_when('__return_can_mark_sent', 'not_empty')), array(
            pg_sw_part_el('label', 'form-label small fw-semibold', 'Label', array('text' => lang('Tracking number of the parcel (optional)'))),
            pg_sw_part_el('div', 'input-group input-group-sm', 'Input group', array(), array(
                pg_sw_part_el('input', 'form-control', 'Tracking number', array('_bindings' => array('value' => 'return_tracking'))),
                pg_sw_part_order_return_move_submit('shipped'),
            )),
        )),
        pg_sw_part_el('form', 'mt-2', 'Withdraw form', array_merge_recursive(array('_bindings' => array('action' => 'order_return_withdraw_form')),
            pg_sw_part_when('__return_can_withdraw', 'not_empty')), array(
            pg_sw_part_order_return_move_submit('withdraw'),
        )),
    );
}

// The ticks of a delivery line's pieces (__return_item_pieces_html,
// pg_return_pieces_form_html()). They are the system's, as the form's hidden
// fields are, so a design saved before has them too.
function pg_sw_part_order_return_pieces()
{
    return pg_sw_part_el('div', '', 'Pieces', array('_bindings' => array('text' => '__return_item_pieces_html')));
}

// Puts them under the line's name, in the first element bound to it. False
// when a design binds the name nowhere.
function pg_sw_order_return_pieces_wire(&$node)
{
    if (isset($node['props']['_bindings']['text']) && $node['props']['_bindings']['text'] === '__return_item_name') {
        unset($node['props']['_bindings']['text'], $node['props']['text']);
        $node['children'] = array(pg_sw_part_el('span', '', 'Name', array('_bindings' => array('text' => '__return_item_name'))), pg_sw_part_order_return_pieces());
        return true;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (is_array($child) && pg_sw_order_return_pieces_wire($child)) return true;
        }
        unset($child);
    }
    return false;
}

// Beside the words saying the rest is already in a return, the row's own
// reason (__return_item_none: not sent yet, refunded) in the same look, one
// of the two shown. The system's, so a design saved before says it too.
function pg_sw_order_return_none_wire(&$node)
{
    if (!isset($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as $at => &$child) {
        if (!is_array($child)) continue;
        $b = (isset($child['props']['_bindings']) && is_array($child['props']['_bindings'])) ? $child['props']['_bindings'] : array();
        if (!isset($b['show_if'], $b['show_if_2']) || $b['show_if'] !== '__return_item_left' || $b['show_if_2'] !== '__return_item_gift_card') {
            pg_sw_order_return_none_wire($child);
            continue;
        }
        if (isset($b['show_if_3'])) continue;
        $child['props']['_bindings']['show_if_3'] = '__return_item_none';
        $child['props']['_bindParams']['show_if_3'] = array('op' => 'empty');
        array_splice($node['children'], $at + 1, 0, array(pg_sw_part_el('span', isset($child['props']['cssClass']) ? (string)$child['props']['cssClass'] : '', 'Reason',
            pg_sw_part_value('__return_item_none', '', 'not_empty'))));
        return;
    }
    unset($child);
}

// Wires the return request forms under $node: a form bound to
// order_return_form posts a request to order_return.php with the CSRF
// token, the order, its delivery (the order.return_deliveries row) and the
// page to come back to; its quantity boxes send qty[<item>] within what
// may go back, the reason is required with the shop's reasons, the note
// sends at most PG_RETURN_NOTE_MAX characters. A return's move (sent with
// its tracking number, withdraw) posts its own action for the row's return.
// A form without its reason or its button gets them back; a delivery line
// without its quantity box gets it back in the cell that says why nothing
// may go back, or the whole cell when that is gone too.
// $ctx: action, token, order_id, send_to.
function pg_sw_order_return_form_wire(&$node, $ctx)
{
    if (!is_array($node)) return;
    $b   = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings'])) ? $node['props']['_bindings'] : array();
    $tag = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    $sem = isset($node['type']) && $node['type'] === 'semantic';
    $value = isset($b['value']) ? $b['value'] : '';
    if ($sem && $tag === 'form' && isset($b['action']) && $b['action'] === 'order_return_form') {
        if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
        if (!pg_sw_form_has_binding($node, 'value', 'return_reason')) $node['children'][] = pg_sw_part_order_return_reason();
        if (!pg_sw_form_has_binding($node, 'action', 'order_return_submit')) $node['children'][] = pg_sw_part_order_return_submit();
        pg_sw_form_post($node, $ctx['action'],
            (string)$ctx['token'] . '<input type="hidden" name="action" value="request">'
            . '<input type="hidden" name="order_id" value="' . (int)$ctx['order_id'] . '">'
            . '<input type="hidden" name="ship_to_id" value="^^__return_delivery_id^^">'
            . pg_sw_form_send_to_field($ctx['send_to']));
    } elseif ($sem && $tag === 'form' && isset($b['action']) && ($b['action'] === 'order_return_shipped_form' || $b['action'] === 'order_return_withdraw_form')) {
        // A return's move, in an order.returns row.
        $move = ($b['action'] === 'order_return_shipped_form') ? 'shipped' : 'withdraw';
        if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
        if (!pg_sw_form_has_binding($node, 'action', 'order_return_submit')) $node['children'][] = pg_sw_part_order_return_move_submit($move);
        pg_sw_form_post($node, $ctx['action'],
            (string)$ctx['token'] . '<input type="hidden" name="action" value="' . $move . '">'
            . '<input type="hidden" name="order_id" value="' . (int)$ctx['order_id'] . '">'
            . '<input type="hidden" name="return_id" value="^^__return_id^^">'
            . pg_sw_form_send_to_field($ctx['send_to']));
    } elseif ($sem && $tag === 'input' && $value === 'return_tracking') {
        pg_sw_form_set_attrs($node, array_fill_keys(array('type', 'name', 'maxlength', 'autocomplete', 'id'), 1),
            array('type' => 'text', 'name' => 'tracking_number', 'maxlength' => '100', 'autocomplete' => 'off'));
        $node['props']['id'] = 'pg-ov-return-tracking-^^__return_id^^';
    } elseif (pg_sw_list_is_sourced($node) && $node['props']['source'] === 'order.return_delivery_lines') {
        if (!pg_sw_form_has_binding($node, 'text', '__return_item_pieces_html') && !pg_sw_order_return_pieces_wire($node) && isset($node['children'][0]['type']) && $node['children'][0]['type'] === 'semantic') {
            // No name to stand under: the row's last cell, or a row that is
            // no table's.
            $row = &$node['children'][0];
            if (!isset($row['children']) || !is_array($row['children'])) $row['children'] = array();
            $last = count($row['children']) - 1;
            if ($last >= 0 && isset($row['children'][$last]['props']['tag']) && $row['children'][$last]['props']['tag'] === 'td') $row = &$row['children'][$last];
            $row['children'][] = pg_sw_part_order_return_pieces();
            unset($row);
        }
        if (!pg_sw_form_has_binding($node, 'value', 'return_qty') && isset($node['children'][0]['type']) && $node['children'][0]['type'] === 'semantic') {
            if (!isset($node['children'][0]['children']) || !is_array($node['children'][0]['children'])) $node['children'][0]['children'] = array();
            // Only the box deleted: it goes back into its cell, so the row
            // keeps one cell per column and says its words once.
            $at = pg_sw_order_return_qty_cell_at($node['children'][0]);
            if ($at >= 0) {
                if (!isset($node['children'][0]['children'][$at]['children']) || !is_array($node['children'][0]['children'][$at]['children'])) $node['children'][0]['children'][$at]['children'] = array();
                array_unshift($node['children'][0]['children'][$at]['children'], pg_sw_part_order_return_qty_box());
            } else {
                $node['children'][0]['children'][] = pg_sw_part_order_return_qty_cell();
            }
        }
        if (!pg_sw_form_has_binding($node, 'text', '__return_item_none')) pg_sw_order_return_none_wire($node);
    } elseif ($sem && $tag === 'input' && $value === 'return_qty') {
        $add = array('type' => 'text', 'name' => 'qty[^^__return_item_id^^]', 'value' => '^^__return_item_qty^^',
                     'inputmode' => 'numeric', 'autocomplete' => 'off');
        if (pg_sw_form_attr($node, 'aria-label') === null) $add['aria-label'] = '^^__return_item_qty_label^^';
        pg_sw_form_set_attrs($node, array_fill_keys(array('type', 'name', 'min', 'max', 'step', 'value', 'inputmode', 'autocomplete', 'id'), 1), $add);
        $node['props']['cssClass'] = trim((isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '') . ' ^^__return_item_qty_invalid^^');
        $node['props']['id'] = 'pg-ov-return-qty-^^__return_item_id^^';
    } elseif ($sem && $tag === 'select' && $value === 'return_reason') {
        pg_sw_form_set_attrs($node, array('name' => 1, 'required' => 1, 'id' => 1), array('name' => 'reason', 'required' => ''));
        $node['props']['id'] = 'pg-ov-return-reason-^^__return_delivery_id^^';
        $node['props']['text'] = '^^__return_reason_options_html^^';
        $node['children'] = array();
    } elseif ($sem && $tag === 'textarea' && $value === 'return_note') {
        pg_sw_form_set_attrs($node, array('name' => 1, 'maxlength' => 1, 'id' => 1, 'aria-describedby' => 1),
            array('name' => 'note', 'maxlength' => (string)PG_RETURN_NOTE_MAX, 'aria-describedby' => 'pg-ov-return-note-help-^^__return_delivery_id^^'));
        $node['props']['id'] = 'pg-ov-return-note-^^__return_delivery_id^^';
        // A refused request's note comes back (pg_sw_list_order_return_form_rows()).
        $node['props']['text'] = '^^__return_delivery_note^^';
        $node['children'] = array();
    } elseif (isset($b['action']) && $b['action'] === 'order_return_submit') {
        pg_sw_form_submit($node);
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) pg_sw_order_return_form_wire($child, $ctx);
        unset($child);
        pg_sw_form_label_for($node, array('return_reason', 'return_note', 'return_tracking'));
    }
}

// ── The cart's product form ────────────────────────────────────────────

// The cart's product form controls: binding value => the tags it may sit
// on. form_field is a field's text box, text area or pick list (the row's
// __field_control picks which one shows), form_field_file an upload,
// form_field_file_remove the Remove check of an upload's kept file,
// form_field_option one choice of a radio button or check box field.
function pg_sw_cart_form_control_tags()
{
    return array(
        'form_field'        => array('input', 'textarea', 'select'),
        'form_field_file'   => array('input'),
        'form_field_file_remove' => array('input'),
        'form_field_option' => array('input'),
    );
}

// $value when it is a product form control's binding, else ''.
function pg_sw_cart_form_control_kind($value)
{
    $tags = pg_sw_cart_form_control_tags();
    return (is_string($value) && isset($tags[$value])) ? $value : '';
}

// Makes the control $node bound to a product form field send it, in the
// cart form $form_id: its id and name the cart's
// (order_item_<id>_quantity_number_<n>_form_field_<field>), its value the
// stored answer, its type and limits the field's, all from the list row,
// so one design serves every field. Whether it is required, several
// choices or chosen is the row's too: an attribute whose value is an empty
// {{token}} is left out (pg_sw_attr_dropped_when_empty()). Its other
// attributes, classes and words stay the design's. A node of another tag
// is left.
function pg_sw_cart_form_control(&$node, $form_id)
{
    $value = isset($node['props']['_bindings']['value']) ? (string)$node['props']['_bindings']['value'] : '';
    $kind  = pg_sw_cart_form_control_kind($value);
    $tag   = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    $tags  = pg_sw_cart_form_control_tags();
    if ($kind === '' || !isset($node['type']) || $node['type'] !== 'semantic' || !in_array($tag, $tags[$kind], true)) return;
    $managed = array_fill_keys(array('type', 'name', 'value', 'form', 'required', 'maxlength', 'id', 'multiple', 'checked',
                                     'rows', 'cols'), 1);
    $add = array();
    if ($kind === 'form_field_option') {
        $add = array('type' => '^^__option_type^^', 'name' => '^^__option_name^^', 'value' => '^^__option_value^^',
                     'required' => '{{__option_required}}', 'checked' => '{{__option_checked}}');
        $node['props']['id'] = '^^__option_id^^';
    } elseif ($kind === 'form_field_file_remove') {
        $add = array('type' => 'checkbox', 'name' => '^^__field_file_remove^^', 'value' => '1');
        $node['props']['id'] = '^^__field_id^^_remove';
    } else {
        if ($kind === 'form_field_file') {
            $add['type'] = 'file';
            // The types the field takes, unless the design names its own.
            if (pg_sw_form_attr($node, 'accept') === null) $add['accept'] = '{{__field_accept}}';
            // The check in the browser and the line the box is described by
            // (pg_sw_cart_form_takes()).
            $add['data-pg-file-box'] = '{{__field_file_box}}';
            $described = trim((string)pg_sw_form_attr($node, 'aria-describedby'));
            if (strpos($described, '^^__field_id^^-takes') === false) $described = trim($described . ' ^^__field_id^^-takes');
            $add['aria-describedby'] = $described;
            $managed['data-pg-file-box'] = 1;
            $managed['aria-describedby'] = 1;
        } elseif ($tag === 'input') {
            $add = array('type' => '^^__field_type^^', 'value' => '^^__field_value^^', 'maxlength' => '{{__field_maxlength}}');
        } elseif ($tag === 'textarea') {
            $add = array('rows' => '^^__field_rows^^', 'cols' => '^^__field_cols^^', 'maxlength' => '{{__field_maxlength}}');
            $node['props']['text'] = '^^__field_value^^';
            $node['children'] = array();
        } else {
            $add = array('multiple' => '{{__field_multiple}}');
            $node['props']['text'] = '^^__field_options_html^^';
            $node['children'] = array();
        }
        $add['name']     = '^^__field_name^^';
        // A kept file answers a required upload (__field_control_required).
        $add['required'] = ($kind === 'form_field_file') ? '{{__field_control_required}}' : '{{__field_required}}';
        $node['props']['id'] = '^^__field_id^^';
    }
    if ($form_id !== '') $add['form'] = $form_id;
    pg_sw_form_set_attrs($node, $managed, $add);
}

// A field box of the product form ($loop, the cart.item_form_fields list)
// without the control of a kind of field (a text box, a text area, a pick
// list, choices, an upload) gets it back, as the part draws it, at the end
// of its first element (the field's box), else of the list: any field may
// be required, so no kind may lose its control.
function pg_sw_cart_form_restore(&$loop)
{
    foreach (array('input', 'textarea', 'select', 'choice', 'file') as $kind) {
        if (pg_sw_cart_form_has_control($loop, $kind)) continue;
        if (!isset($loop['children']) || !is_array($loop['children'])) $loop['children'] = array();
        if (isset($loop['children'][0]) && is_array($loop['children'][0]) && isset($loop['children'][0]['type'])
            && $loop['children'][0]['type'] === 'semantic') {
            if (!isset($loop['children'][0]['children']) || !is_array($loop['children'][0]['children'])) $loop['children'][0]['children'] = array();
            $loop['children'][0]['children'][] = pg_sw_part_cart_form_control($kind);
        } else {
            $loop['children'][] = pg_sw_part_cart_form_control($kind);
        }
    }
    if (!pg_sw_cart_form_takes($loop)) pg_sw_cart_form_add_takes($loop);
}

// Gives the line of an upload's types and size under $node the id its box
// names in aria-describedby; false when the design has none. The line is
// the design's: its look, its place, and whether it shows.
function pg_sw_cart_form_takes(&$node)
{
    if (!is_array($node)) return false;
    if (isset($node['props']['_bindings']['text']) && $node['props']['_bindings']['text'] === '__field_file_takes') {
        $node['props']['id'] = '^^__field_id^^-takes';
        return true;
    }
    if (empty($node['children']) || !is_array($node['children'])) return false;
    foreach ($node['children'] as &$child) {
        if (pg_sw_cart_form_takes($child)) return true;
    }
    unset($child);
    return false;
}

// Puts the line after the upload box of a design drawn before the line was,
// after the input group or floating label the box stands in. Returns '' for
// a part without the box, 'done', or 'after' while the line is still to
// come after $node.
function pg_sw_cart_form_add_takes(&$node)
{
    if (!is_array($node)) return '';
    if (isset($node['props']['_bindings']['value']) && $node['props']['_bindings']['value'] === 'form_field_file') return 'after';
    if (empty($node['children']) || !is_array($node['children'])) return '';
    foreach (array_keys($node['children']) as $at => $key) {
        $found = pg_sw_cart_form_add_takes($node['children'][$key]);
        if ($found === '') continue;
        if ($found === 'after' && !preg_match('/(^|\s)(input-group|form-floating)(\s|$)/', (string)($node['props']['cssClass'] ?? ''))) {
            $line = pg_sw_part_cart_form_takes();
            $line['props']['id'] = '^^__field_id^^-takes';
            array_splice($node['children'], $at + 1, 0, array($line));
            return 'done';
        }
        return $found;
    }
    return '';
}

// The line under an upload's box: the types and the largest size it takes.
function pg_sw_part_cart_form_takes()
{
    return pg_sw_part_el('div', 'form-text pg-file-box-line', 'Accepted files', pg_sw_part_value('__field_file_takes', 'PDF, JPG or PNG, up to 10 MB', 'not_empty'));
}

// Whether a node under $node is the control of the field kind $kind: a
// choice's or an upload's binding, or a form_field on the kind's tag.
function pg_sw_cart_form_has_control($node, $kind)
{
    if (!is_array($node)) return false;
    $value = isset($node['props']['_bindings']['value']) ? (string)$node['props']['_bindings']['value'] : '';
    $tag   = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
    if ($kind === 'choice' ? $value === 'form_field_option'
        : ($kind === 'file' ? $value === 'form_field_file' : ($value === 'form_field' && $tag === $kind))) return true;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) {
        if (pg_sw_cart_form_has_control($c, $kind)) return true;
    }
    return false;
}

// The control the part draws for a field of kind $kind (input, textarea,
// select, choice, file), shown only on a row of that kind. A choice is a
// list of the field's options, each a check with its label.
function pg_sw_part_cart_form_control($kind)
{
    $when = function ($props) use ($kind) {
        $props['_bindings']['show_if'] = '__field_control';
        $props['_bindParams'] = array('show_if' => array('op' => 'eq', 'value' => $kind));
        return $props;
    };
    switch ($kind) {
        case 'textarea':
            return pg_sw_part_el('textarea', 'form-control', 'Text area', $when(array('_bindings' => array('value' => 'form_field'))));
        case 'select':
            return pg_sw_part_el('select', 'form-select', 'Pick list', $when(array('_bindings' => array('value' => 'form_field'))));
        case 'choice':
            return pg_sw_part_el('div', '', 'Choices', $when(array()), array(
                array('type' => 'loop_area', 'props' => array('source' => 'cart.item_form_field_options'), 'children' => array(
                    pg_sw_part_el('div', 'form-check', 'Choice', array(), array(
                        pg_sw_part_el('input', 'form-check-input', 'Choice', array('_bindings' => array('value' => 'form_field_option'))),
                        pg_sw_part_el('label', 'form-check-label', 'Label', pg_sw_part_value('__option_label', 'Choice')),
                    )),
                )),
            ));
        case 'file':
            return pg_sw_part_el('input', 'form-control', 'File upload', $when(array('_bindings' => array('value' => 'form_field_file'))));
    }
    return pg_sw_part_el('input', 'form-control', 'Text box', $when(array('_bindings' => array('value' => 'form_field'))));
}

// A cart line's product form, its controls in place (the cart.item_forms
// list): a box per block, its heading the form's name and its number when
// the line holds more than one, then each field (cart.item_form_fields):
// its label with a star when it is required, the control its kind shows,
// the stored file of an upload; an information field shows its label and
// text. The box around them carries the line's id and goes on a line
// without a form (pg-hide-if-empty).
function pg_sw_part_cart_item_form($cfg = array())
{
    $controls = array();
    foreach (array('input', 'textarea', 'select', 'choice', 'file') as $kind) $controls[] = pg_sw_part_cart_form_control($kind);
    $file = pg_sw_part_when('__field_file', 'not_empty');
    $error = pg_sw_part_value('__field_error', 'Message', 'not_empty');
    $preview = array_merge(pg_sw_part_when('__field_file_image', 'not_empty'),
        array('_attrs' => array(array('name' => 'src', 'value' => '^^__field_file_image^^'), array('name' => 'alt', 'value' => '^^__field_file^^'))));
    $link = array_merge(pg_sw_part_value('__field_file', 'file.pdf'),
        array('_attrs' => array(array('name' => 'href', 'value' => '^^__field_file_url^^'), array('name' => 'target', 'value' => '_blank'),
            array('name' => 'rel', 'value' => 'noopener'))));
    $field = pg_sw_part_el('div', 'mb-3', 'Field', pg_sw_part_when('__field_is_info', 'empty'), array_merge(array(
        pg_sw_part_el('label', 'form-label', 'Label', array(), array(
            pg_sw_part_el('span', '', 'Text', pg_sw_part_value('__field_label', 'Label')),
            pg_sw_part_el('span', 'text-danger', 'Required mark', array_merge(array('text' => '*'), pg_sw_part_when('__field_required', 'not_empty'))),
        )),
    ), $controls, array(
        pg_sw_part_cart_form_takes(),
        pg_sw_part_el('div', 'invalid-feedback d-block', 'Message', $error),
        pg_sw_part_el('div', 'form-text small pg-cart-item-file', 'Current file', $file, array(
            pg_sw_part_el('img', 'pg-cart-item-file-preview d-block rounded border mb-1', 'Preview', $preview),
            pg_sw_part_el('span', '', 'Text', array('text' => lang('Current file:'))),
            pg_sw_part_el('a', '', 'File name', $link),
            pg_sw_part_el('span', 'text-muted', 'Size', pg_sw_part_value('__field_file_size', '120 KB', 'not_empty')),
            pg_sw_part_el('span', '', 'Replace', array('text' => lang('Choose another file to replace it.'))),
            pg_sw_part_el('div', 'form-check', 'Remove', array(), array(
                pg_sw_part_el('input', 'form-check-input', 'Remove', array('_bindings' => array('value' => 'form_field_file_remove'))),
                pg_sw_part_el('label', 'form-check-label', 'Label', array('text' => lang('Remove'))),
            )),
        )),
    )));
    $info = pg_sw_part_el('div', 'mb-3 small', 'Information', pg_sw_part_when('__field_is_info', 'not_empty'), array(
        pg_sw_part_el('div', 'fw-semibold', 'Label', pg_sw_part_value('__field_label', 'Label', 'not_empty')),
        pg_sw_part_el('div', 'text-muted', 'Information', array_merge(array('text' => '', '_bindings' => array('text' => '__field_info_html', 'show_if' => '__field_has_info')),
            array('_bindParams' => array('show_if' => array('op' => 'not_empty'))))),
    ));
    return array(pg_sw_part_el('div', 'pg-cart-item-form mt-3 pg-hide-if-empty', 'Product Form',
        array('_attrs' => array(array('name' => 'data-pg-cart-item-form', 'value' => '{{__item_id}}'))), array(
        array('type' => 'loop_area', 'props' => array('source' => 'cart.item_forms'), 'children' => array(
            pg_sw_part_el('fieldset', 'pg-cart-item-form-block border rounded p-3 mt-2', 'Form', array(), array(
                pg_sw_part_order_item_legend(pg_sw_part_when('__form_has_legend', 'not_empty'),
                    pg_sw_part_value('__form_name', 'Order Form'), '__form_number', '__form_count'),
                array('type' => 'loop_area', 'props' => array('source' => 'cart.item_form_fields'), 'children' => array($field, $info)),
            )),
        )),
    )));
}
