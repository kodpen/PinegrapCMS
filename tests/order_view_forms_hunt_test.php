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

