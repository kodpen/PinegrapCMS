<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the star of an address form's zip code label: it stands only
 * where the address's country has "Zip Code Required" on, already in the
 * markup the server draws (_pg_sa_zip_control()), as the state's star does
 * for a country with states; the checkout's own address rows ask for the
 * script that moves it when the country changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A field of the default checkout: the label with its star, then the box.
function checkout_zip_star_test_field($name, $text = 'Zip Code', $star = true)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'label', 'text' => $text, '_attrs' => array(array('name' => 'for', 'value' => $name))),
			'children' => $star ? array(array('type' => 'semantic', 'props' => array('tag' => 'span', 'cssClass' => 'text-danger ms-1', 'text' => '*'), 'children' => array())) : array()),
		array('type' => 'semantic', 'props' => array('tag' => 'input', 'id' => $name,
			'_attrs' => array(array('name' => 'name', 'value' => $name), array('name' => 'required', 'value' => ''))), 'children' => array()),
	));
}

function checkout_zip_star_test_shown($html, $name)
{
	if (!preg_match('/<label for="' . $name . '">(.*?)<\/label>.*?<input id="' . $name . '"([^>]*)>/s', $html, $m)) return 'no field';
	return (preg_match('/<span[^>]*\shidden[^>]*>\s*\*/', $m[1]) ? 'hidden' : (strpos($m[1], '*') !== false ? 'star' : 'none'))
		. (strpos($m[2], ' required') !== false ? ', required' : '');
}

function test_checkout_zip_star_follows_the_country()
{
	$root = array('type' => 'root', 'props' => array(), 'children' => array(
		checkout_zip_star_test_field('shipping_7_zip_code'), checkout_zip_star_test_field('billing_zip_code')));

	$tree = $root;
	pg_assert_true(_pg_sa_zip_control($tree, false, 'shipping_7_zip_code'), 'the tree has the box');
	pg_assert_true(_pg_sa_zip_control($tree, true, 'billing_zip_code'));
	$html = _render_tree_node($tree, 0, 0);
	pg_assert_same('hidden', checkout_zip_star_test_shown($html, 'shipping_7_zip_code'), 'a country that asks for none');
	pg_assert_same('star, required', checkout_zip_star_test_shown($html, 'billing_zip_code'), 'one that asks for it');

	pg_assert_false(_pg_sa_zip_control($tree, false, 'zip_code'), 'a tree without the box');
}

// What a designer wrote into the label's own words stays, as at the state.
function test_checkout_zip_star_leaves_the_words()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(checkout_zip_star_test_field('zip_code', 'Zip Code *', false), checkout_zip_star_test_field('city', 'City')));
	_pg_sa_zip_control($tree, false);
	$html = _render_tree_node($tree, 0, 0);
	pg_assert_contains('Zip Code *', $html, 'the words');
	pg_assert_same('star, required', checkout_zip_star_test_shown($html, 'city'), 'another field');
}

// The state's label in the server's markup keeps the same rule.
function test_checkout_zip_star_state_label()
{
	foreach (array('hidden' => array(), 'star, required' => array(array('CA', 'California'))) as $want => $states) {
		$tree = array('type' => 'root', 'props' => array(), 'children' => array(checkout_zip_star_test_field('state', 'State')));
		pg_sa_state_list_fit($tree, 'state');
		_pg_sa_state_controls($tree, '', $states);
		$html = _render_tree_node($tree, 0, 0);
		pg_assert_same($states ? 'star' : 'hidden', checkout_zip_star_test_shown($html, 'state'), $want);
	}
}

// The state of the checkout's own rows, drawn where a design has no address
// boxes: asked for, with a star, only where the country has states.
function test_checkout_state_own_rows()
{
	$label = array('text' => 'State / Province', 'attrs' => '');
	$with = _eo_state_row_html('billing_', 'California', array(array('CA', 'California'), array('NY', 'New York')), $label);
	pg_assert_contains('for="billing_state_list"', $with, 'the label is the list\'s');
	pg_assert_contains(' <span class="text-danger">*</span></label>', $with, 'with a star');
	pg_assert_contains('<select class="form-select" id="billing_state_list" name="billing_state" required ', $with, 'the list posts and is asked for');
	pg_assert_contains('<option value="CA" selected>California</option>', $with, 'a stored name is chosen');
	pg_assert_contains('id="billing_state" name="" hidden ', $with, 'the text box posts nothing');

	$none = _eo_state_row_html('shipping_7_', 'Du<bai', array(), $label);
	pg_assert_contains('for="shipping_7_state"', $none, 'the label is the text box\'s');
	pg_assert_contains(' <span class="text-danger" hidden>*</span></label>', $none, 'without a star');
	pg_assert_contains('id="shipping_7_state" name="shipping_7_state" value="Du&lt;bai"', $none, 'the text box posts');
	pg_assert_contains('id="shipping_7_state_list" name="" hidden ', $none, 'the list posts nothing');
	pg_assert_same(0, substr_count($none, 'required'), 'and may stay empty');

	$eo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(3, substr_count($eo, '_eo_state_row_html('), 'the function and both rows');
	pg_assert_false(strpos($eo, 'toggleStateField'), 'no second script moves the pair back');
}

// One script for each of the checkout's own rows.
function test_checkout_zip_star_own_rows()
{
	pg_assert_same(' <span class="text-danger" data-pg-sa-zip="billing_">*</span>', _eo_zip_star_html('billing_', true));
	pg_assert_same(' <span class="text-danger" data-pg-sa-zip="shipping_7_" hidden>*</span>', _eo_zip_star_html('shipping_7_', false));

	_eo_state_list_prefixes(null, true);
	_eo_state_list_prefixes('billing_');
	$html = _eo_zip_star_html('billing_', true) . _eo_zip_star_html('shipping_7_', false);
	pg_assert_same(array('billing_', 'shipping_7_'), _eo_state_list_script_addresses($html), 'each address once');
	pg_assert_same(array(), _eo_state_list_script_addresses('<p>x</p>'), 'taken');

	$eo = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(3, substr_count($eo, '_eo_zip_star_html('), 'the function and both rows');
	$cart = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_same(2, substr_count($cart, '_eo_state_list_scripts($form_id, '), 'both layouts of the checkout');
}

// The other address forms draw the label by the same rule.
function test_checkout_zip_star_every_form()
{
	foreach (array('widgets_shipping_address' => 1, 'widgets_account' => 1, 'widgets_express_order' => 1) as $module => $calls) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
		pg_assert_same($calls, substr_count($src, '_pg_sa_zip_control($tree, '), $module);
	}
	// The address forms with required boxes go through pg_sa_mark_required().
	foreach (array('widgets_shipping_address', 'widgets_billing_information', 'widgets_affiliate_sign_up', 'widgets_account') as $module) {
		$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
		pg_assert_same(1, substr_count($src, 'pg_sa_mark_required($tree, '), $module);
	}
}
