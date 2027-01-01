<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an offer code typed on the designer's Cart widget and sent with
 * Checkout or Update instead of Apply. The box was in a form of its own, so
 * the code was not sent and the visitor went on without the offer. The box
 * and its Apply button belong to the cart form now
 * (includes/fn/widgets_cart.php) and cart_action.php takes a changed code.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function _pcoc_button($action)
{
	return array('type' => 'component', 'props' => array('componentType' => 'btn', 'text' => 'Apply', '_bindings' => array('action' => $action)), 'children' => array());
}

// The offer code form of a design, drawn with $button beside the box.
function _pcoc_form_html($button)
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'form', '_bindings' => array('action' => 'coupon_form')), 'children' => array(
			array('type' => 'semantic', 'props' => array('tag' => 'input', '_bindings' => array('value' => 'coupon_code')), 'children' => array()),
			$button,
		)),
	));
	_apply_shopping_cart_bindings($tree, array('cart_form_id' => 'pg-cart-form-w9', 'special_offer_code' => 'YAZ'));

	return _render_tree_node($tree, 0, 0);
}

// The box and the Apply button go with the cart form.
function test_cart_widget_offer_code_box_is_in_the_cart_form()
{
	$html = _pcoc_form_html(_pcoc_button('apply_coupon'));

	pg_assert_true((bool)preg_match('~<input[^>]*name="special_offer_codes\[\]"[^>]*form="pg-cart-form-w9"~', $html), 'the box');
	pg_assert_true((bool)preg_match('~<button[^>]*name="submit_special_offer_code"[^>]*form="pg-cart-form-w9"[^>]*formnovalidate~', $html), 'the Apply button');
}

function _pcoc_own_button($attrs)
{
	$list = array();
	foreach ($attrs as $name => $value) {
		$list[] = array('name' => $name, 'value' => $value);
	}

	return array('type' => 'semantic', 'props' => array('tag' => 'button', '_attrs' => $list), 'children' => array());
}

// A plain <button> of the design sends the cart form too, with the
// quantities just typed in it.
function test_cart_widget_offer_code_own_button_sends_the_cart_form()
{
	foreach (array(array('name' => 'submit_special_offer_code'), array('type' => 'submit', 'class' => 'x'), array()) as $attrs) {
		$html = _pcoc_form_html(_pcoc_own_button($attrs));

		pg_assert_contains('name="special_offer_codes[]"', $html);
		pg_assert_true((bool)preg_match('~<button[^>]*type="submit"[^>]*name="submit_special_offer_code"[^>]*form="pg-cart-form-w9"[^>]*formnovalidate~', $html), 'the button');
	}
}

// A button that does something else, or one in custom HTML, cannot be told to:
// the box stays in the form around it.
function test_cart_widget_offer_code_box_stays_without_an_apply_button()
{
	foreach (array(array('type' => 'button'), array('name' => 'other'), array('formaction' => '/x')) as $attrs) {
		$html = _pcoc_form_html(_pcoc_own_button($attrs));

		pg_assert_contains('name="special_offer_code"', $html);
		pg_assert_true(strpos($html, 'pg-cart-form-w9') === false, 'nothing moved to the cart form');
	}

	$written = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<button name="submit_special_offer_code">Go</button>'), 'children' => array());
	pg_assert_contains('name="special_offer_code"', _pcoc_form_html($written));
}

// The token's box, and the form's own first button for Enter.
function test_cart_widget_offer_code_token_and_enter()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');

	pg_assert_contains('name="special_offer_codes[]" form="\' . h($cart_form_id) . \'"', $source, 'the token\'s box');
	pg_assert_contains('name="submit_special_offer_code" value="1" form="\' . h($cart_form_id) . \'" formnovalidate', $source, 'the token\'s button');

	$form  = strpos($source, "\$update_form_html = '<form id=\"'");
	$first = strpos($source, '<button type="submit" name="submit_update_cart" value="1" formnovalidate tabindex="-1" aria-hidden="true">', (int)$form);
	$token = strpos($source, '. get_token_field()', (int)$form);
	pg_assert_true(($form !== false) && ($first !== false) && ($first < $token), 'the cart form starts with an Update');
}

function test_cart_widget_posted_offer_code()
{
	pg_assert_same(null, pg_cart_posted_offer_code(array(), 'YAZ'), 'no box on the page');
	pg_assert_same(null, pg_cart_posted_offer_code(array('special_offer_codes' => array(array('x'))), 'YAZ'), 'a list inside the list is no code');
	pg_assert_same('KIS', pg_cart_posted_offer_code(array('special_offer_codes' => array(' KIS ')), ''), 'a first code');
	pg_assert_same('', pg_cart_posted_offer_code(array('special_offer_codes' => array('')), 'YAZ'), 'emptied');
	pg_assert_same('YAZ', pg_cart_posted_offer_code(array('special_offer_codes' => array('YAZ')), 'YAZ'), 'untouched');
	pg_assert_same('KIS', pg_cart_posted_offer_code(array('special_offer_codes' => array('yaz ', 'KIS')), 'YAZ'), 'the box that was changed');
	pg_assert_same('KIS', pg_cart_posted_offer_code(array('special_offer_code' => 'KIS'), 'YAZ'), 'a box in a form of its own');
}

// Update and Checkout take a changed code only, before the offers are worked
// out again, and an accepted one leaves no notice to hold the checkout.
function test_cart_action_takes_the_code_with_checkout()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_action.php');

	$take   = strpos($source, "((isset(\$_POST['submit_update_cart']) || \$checkout) && !pg_offer_codes_same(\$code, trim(\$stored_code)))");
	$offers = strpos($source, "if (\$did_mutate) {\n    update_order_item_prices();");
	$quiet  = strpos($source, "} elseif (!\$checkout) {\n        // This notice would hold the visitor on the cart for nothing.\n        \$lf->add_notice(lang(array(\n            'string' => 'Coupon \"{var:1}\" applied.'");

	pg_assert_true($take !== false, 'a changed code is taken');
	pg_assert_true(($offers !== false) && ($take < $offers), 'before the offers are refreshed');
	pg_assert_true($quiet !== false, 'no notice on the way to checkout');
}
