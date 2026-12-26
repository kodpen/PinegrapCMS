<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order view's cancel and return forms
 * (includes/fn/widgets_parts_forms.php): who is offered the cancel form,
 * the page each form comes back to, a label's control.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// cancel_order.php lets only the signed-in owner cancel: a guest who has
// just ordered and the receipt e-mail are offered no form.
function test_order_view_forms_hunt_cancel_only_for_the_owner()
{
	pg_assert_true(pg_sw_order_view_can_cancel(true, 'complete', true, false), 'the owner on the site');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'complete', false, false), 'a guest who has just ordered');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'complete', true, true), 'the receipt e-mail');
	pg_assert_false(pg_sw_order_view_can_cancel(false, 'complete', true, false), 'the setting off');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'cancelled', true, false), 'already cancelled');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'incomplete', true, false), 'a basket');
	pg_assert_true(pg_sw_order_view_can_cancel(true, 'exported', true, false), 'exported');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("pg_sw_order_view_can_cancel(\$_ov_cancel_allowed, \$order['status'], \$is_owner, !empty(\$sw_ctx['email']))", $src, 'the order view asks it');
	pg_assert_contains("'__cancel_form'           => \$_ov_can_cancel ? _eo_render_cancel_order_form(", $src, 'the old token is empty too');
}

// The page each form comes back to is the visitor's address: its carets
// are written as &#94;, so it cannot form a ^^token^^ that the row fill or
// the sweep would replace or cut out.
// The hidden fields markup of every form under $node.
function _ovfh_hidden($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props']['contentType']) && $node['props']['contentType'] === 'custom_html') $out[] = (string)$node['props']['html'];
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) _ovfh_hidden($c, $out);
}

function test_order_view_forms_hunt_send_to_keeps_its_carets()
{
	$ctx = array('action' => '/software/x.php', 'token' => '', 'order_id' => 9, 'send_to' => '/order?id=9&x=^^__return_item_left^^');
	$tree = array('type' => 'root', 'props' => array(), 'children' => array_merge(pg_sw_part_order_cancel_form(), pg_sw_part_order_return_form(), pg_sw_part_order_return_moves()));
	pg_sw_order_cancel_wire($tree, $ctx);
	pg_sw_order_return_form_wire($tree, $ctx);
	$hidden = array();
	_ovfh_hidden($tree, $hidden);
	$sent = array();
	foreach ($hidden as $html) {
		if (preg_match('/name="send_to" value="([^"]*)"/', $html, $m)) $sent[] = $m[1];
	}
	pg_assert_same(array_fill(0, 4, '/order?id=9&amp;x=&#94;&#94;__return_item_left&#94;&#94;'), $sent, 'cancel, request, sent, withdraw');
}

// A design that took the reason and the note out of their wrappers: each
// label names the control after it, the help line takes the note's id.
function test_order_view_forms_hunt_label_names_its_own_control()
{
	$parts = pg_sw_part_order_return_form();
	$form = $parts[0]['children'][0];
	$kids = array();
	foreach ($form['children'] as $c) {
		$n = isset($c['props']['customName']) ? $c['props']['customName'] : '';
		if ($n === 'Reason' || $n === 'Note') {
			foreach ($c['children'] as $g) $kids[] = $g;
		} else {
			$kids[] = $c;
		}
	}
	$form['children'] = $kids;
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($form));
	pg_sw_order_return_form_wire($tree, array('action' => '/x', 'token' => '', 'order_id' => 9, 'send_to' => '/'));
	$got = array();
	foreach ($tree['children'][0]['children'] as $c) {
		$tag = isset($c['props']['tag']) ? $c['props']['tag'] : '';
		if ($tag === 'label') $got[] = 'label for ' . pg_sw_form_attr($c, 'for');
		if (isset($c['props']['cssClass']) && $c['props']['cssClass'] === 'form-text') $got[] = 'help ' . (isset($c['props']['id']) ? $c['props']['id'] : '');
	}
	pg_assert_same(array(
		'label for pg-ov-return-reason-^^__return_delivery_id^^',
		'label for pg-ov-return-note-^^__return_delivery_id^^',
		'help pg-ov-return-note-help-^^__return_delivery_id^^',
	), $got);
	// A label after its control (a check box's way) still names it.
	$node = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'input', 'id' => 'box', '_bindings' => array('value' => 'return_tracking')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'label'), 'children' => array()),
	));
	pg_sw_form_label_for($node, array('return_tracking'));
	pg_assert_same('box', pg_sw_form_attr($node['children'][1], 'for'));
}

// A design that deleted only the quantity box from its cell gets the box
// back in that cell: one cell per column, the words said once.
function test_order_view_forms_hunt_qty_box_back_in_its_cell()
{
	require_once __DIR__ . '/widget_default_parts_order_forms_test.php';
	$tree = json_decode(pg_sw_default_parts_apply(json_encode(_pof_node('root', array(), array(
		_pof_node('semantic', array('tag' => 'div', '_bindings' => array('text' => '__return_form'))),
	))), 'order_view'), true);
	$form = &$tree['children'][0]['children'][0]['children'][0];
	$cell = &$form['children'][3]['children'][0]['children'][1]['children'][0]['children'][0]['children'][2];
	pg_assert_same('To return', $cell['props']['customName']);
	array_shift($cell['children']);
	unset($cell, $form);
	$new = _pof_render($tree);
	pg_assert_same(9, substr_count($new, '<td'), 'three lines of three cells');
	pg_assert_same(1, substr_count($new, 'Already in a return'), 'only the cup is in a return');
	pg_assert_same(1, preg_match_all('/name="qty\[301\]"/', $new), 'the quantity box comes back');
	pg_assert_true(preg_match('/<td class="text-end">\s*<input [^>]*name="qty\[301\]"/', $new) === 1, 'in its own cell');
}

// The forms come back to the page without cancel_order.php's notice flag:
// a return request sent after a refused cancel does not repeat its notice.
function test_order_view_forms_hunt_send_to_drops_the_cancel_notice()
{
	pg_assert_same('/account/order?id=9', pg_sw_order_view_send_to('/account/order?id=9&cancelled=shipped'));
	pg_assert_same('/account/order', pg_sw_order_view_send_to('/account/order?cancelled=1'));
	pg_assert_same('/account/order?id=9&x=^^a^^', pg_sw_order_view_send_to('/account/order?id=9&x=^^a^^'), 'nothing to drop: left as it was');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_same(0, preg_match("/'send_to'\s*=>\s*isset\(\\\$_SERVER\['REQUEST_URI'\]\)/", $src), 'the order view gives every form the cleaned address');
}

// A cancel cancel_order.php could not make is told, never left silent.
function test_order_view_forms_hunt_failed_cancel_is_told()
{
	foreach (array('err', 'notfound') as $flag) {
		$html = _eo_render_cancel_status_alert($flag);
		pg_assert_contains('alert-danger', $html, $flag);
		pg_assert_contains(h(lang('The order could not be cancelled.')), $html, $flag);
	}
	pg_assert_same('', _eo_render_cancel_status_alert('nonsense'), 'an unknown flag shows nothing');
}
