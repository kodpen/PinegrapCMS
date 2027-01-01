<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the required marks of the designed registration, membership,
 * account, address and affiliate widgets (pg_member_mark_required(),
 * includes/fn/widgets.php, and pg_sa_mark_required(),
 * includes/fn/widgets_shipping_address.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_mrm_node($tag, $attrs = array(), $props = array(), $children = array())
{
	$list = array();
	foreach ($attrs as $name => $value) {
		$list[] = array('name' => $name, 'value' => $value);
	}
	return array('type' => 'semantic', 'props' => $props + array('tag' => $tag, '_attrs' => $list), 'children' => $children);
}

// A labelled box as the widgets' starter layouts draw it.
function _test_mrm_field($name, $label, $attrs = array(), $label_props = array())
{
	return _test_mrm_node('div', array(), array('cssClass' => 'mb-3'), array(
		_test_mrm_node('label', array('for' => 'f_' . $name), $label_props + array('text' => $label)),
		_test_mrm_node('input', $attrs + array('type' => 'text', 'name' => $name), array('id' => 'f_' . $name)),
	));
}

// The drawn HTML of a form with these fields, marked for $names.
function _test_mrm_draw($fields, $names, $values = array())
{
	$tree = _test_mrm_node('div', array(), array(), $fields);
	pg_member_mark_required($tree, $names, $values);
	return preg_replace('/\s*\n\s*/', '', _render_tree_node($tree, 0, 0));
}

function _test_mrm_star()
{
	return '<span class="text-danger ms-1" aria-hidden="true">*</span>';
}

function test_member_required_marks_follow_the_server()
{
	$html = _test_mrm_draw(array(
		_test_mrm_field('first_name', 'First Name', array('required' => '')),
		_test_mrm_field('email', 'Email'),
		_test_mrm_field('company', 'Organization', array('required' => '')),
		_test_mrm_field('password_hint', 'Password hint'),
	), array('first_name', 'email', 'username'));

	pg_assert_contains('<label for="f_first_name">First Name' . _test_mrm_star() . '</label>', $html);
	pg_assert_contains('<label for="f_email">Email' . _test_mrm_star() . '</label>', $html);
	pg_assert_same(1, preg_match('/<input[^>]*name="email"[^>]*\srequired/', $html), 'the box the design left open is required');
	pg_assert_same(1, preg_match_all('/<input[^>]*name="first_name"[^>]*\srequired/', $html), 'the attribute stands once');
	pg_assert_contains('<label for="f_company">Organization</label>', $html, 'a box the server takes empty has no mark');
	pg_assert_contains('<label for="f_password_hint">Password hint</label>', $html);
	pg_assert_same(2, substr_count($html, '*'));
}

function test_member_required_marks_never_twice()
{
	$html = _test_mrm_draw(array(
		_test_mrm_field('first_name', 'First Name *'),
		_test_mrm_node('div', array(), array(), array(
			_test_mrm_node('label', array('for' => 'x'), array('text' => 'Last Name'), array(
				_test_mrm_node('span', array(), array('text' => '*', 'cssClass' => 'text-danger ms-1')))),
			_test_mrm_node('input', array('name' => 'last_name'), array('id' => 'x')))),
		_test_mrm_field('member_id', 'Member number', array(), array('_bindings' => array('text' => '__member_id_label'))),
	), array('first_name', 'last_name', 'member_id'), array('__member_id_label' => 'Card number *'));

	pg_assert_same(2, substr_count($html, '*'), 'the two typed in the design, none beside the site\'s own label');
	pg_assert_same(3, substr_count($html, ' required'), 'the boxes are required all the same');

	$html = _test_mrm_draw(array(
		_test_mrm_field('member_id', 'Member number', array(), array('_bindings' => array('text' => '__member_id_label'))),
	), array('member_id'), array('__member_id_label' => 'Card number'));
	pg_assert_same(1, substr_count($html, '*'), 'a bound label takes the mark');
}

function test_member_required_marks_other_label_shapes()
{
	$floating = _test_mrm_node('div', array(), array('cssClass' => 'form-floating'), array(
		_test_mrm_node('input', array('name' => 'email', 'placeholder' => 'Email'), array('id' => 'm')),
		_test_mrm_node('label', array('for' => 'm'), array('text' => 'Email'))));
	pg_assert_contains('Email' . _test_mrm_star() . '</label>', _test_mrm_draw(array($floating), array('email')), 'a floating label');

	$wrapped = _test_mrm_node('label', array(), array('text' => 'Email'), array(
		_test_mrm_node('input', array('name' => 'email', 'type' => 'email'))));
	$html = _test_mrm_draw(array($wrapped), array('email'));
	pg_assert_true(strpos($html, '*') !== false && strpos($html, '*') < strpos($html, '<input'), 'a label around its box: after the words');

	$html = _test_mrm_draw(array(_test_mrm_node('input', array('name' => 'email', 'placeholder' => 'Email'))), array('email'));
	pg_assert_true(strpos($html, '*') === false && strpos($html, ' required') !== false && strpos($html, 'placeholder="Email"') !== false,
		'a box with its words inside keeps them');

	$html = _test_mrm_draw(array(_test_mrm_field('username', 'Username', array('type' => 'hidden'))), array('username'));
	pg_assert_true(strpos($html, '*') === false && strpos($html, ' required') === false, 'a hidden box asks nothing');
}

function test_member_required_marks_wiring()
{
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("pg_member_mark_required(\$tree, array('first_name', 'last_name', 'username', 'email', 'password', 'password_verify'));", $widgets, 'the sign-up form');
	pg_assert_contains("pg_member_mark_required(\$tree, array('member_id', 'first_name', 'last_name', 'username', \$asks_email_address ? 'email_address' : 'email'),", $widgets, 'the membership form');
}

// A billing step or an address book: the address boxes, the state as its
// text box and pick list, and boxes the server takes empty.
function _test_mrm_address($prefix, $with_country = true, $state_label = 'State')
{
	$fields = array();
	foreach (array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city') as $name) {
		$fields[] = _test_mrm_field($prefix . $name, $name);
	}
	$select = function ($name, $id) {
		return _test_mrm_node('select', array('name' => $name), array('id' => $id));
	};
	if ($with_country) {
		$fields[] = _test_mrm_node('div', array(), array(), array(
			_test_mrm_node('label', array('for' => 'f_' . $prefix . 'country'), array('text' => 'country')),
			$select($prefix . 'country', 'f_' . $prefix . 'country')));
	}
	$state = _test_mrm_field($prefix . 'state', $state_label);
	$state['children'][] = $select($prefix . 'state', 'f_' . $prefix . 'state_list');
	$fields[] = $state;
	$fields[] = _test_mrm_field($prefix . 'zip_code', 'zip');
	return _test_mrm_node('div', array(), array(), $fields);
}

// 'star', 'hidden' (a star the country does not ask for) or 'none' of each label.
function _test_mrm_stars($tree)
{
	$out = array();
	preg_match_all('/<label for="f_([^"]+)"[^>]*>(.*?)<\/label>/s', _render_tree_node($tree, 0, 0), $m, PREG_SET_ORDER);
	foreach ($m as $label) {
		$out[$label[1]] = (strpos($label[2], '*') === false) ? 'none' : (preg_match('/<span[^>]*\shidden/', $label[2]) ? 'hidden' : 'star');
	}
	return $out;
}

function test_address_required_marks_follow_the_country()
{
	pg_widget_load('shipping_address');
	$states = array('TR' => array(array('34', 'Istanbul')));
	foreach (array('', 'billing_') as $prefix) {
		$tree = _test_mrm_address($prefix);
		pg_sa_mark_required($tree, $prefix, array($prefix . 'country' => 'TR', $prefix . 'state' => '34'), $states, array('DE'));
		$stars = _test_mrm_stars($tree);
		foreach (array('first_name', 'last_name', 'address_1', 'city', 'country', 'state') as $name) {
			pg_assert_same('star', $stars[$prefix . $name], $prefix . $name);
		}
		pg_assert_same('none', $stars[$prefix . 'company']);
		pg_assert_same('none', $stars[$prefix . 'address_2']);
		pg_assert_same('hidden', $stars[$prefix . 'zip_code'], 'no zip code is asked there');

		$html = _render_tree_node($tree, 0, 0);
		pg_assert_same(1, preg_match('/<select[^>]*name="' . $prefix . 'state"[^>]*\srequired/', $html), 'the pick list is the required one');
		pg_assert_same(0, preg_match('/<input[^>]*data-pg-sa-state="text"[^>]*\srequired/', $html), 'the unused text box is not');
		pg_assert_same(0, preg_match('/<input[^>]*name="' . $prefix . 'zip_code"[^>]*\srequired/', $html));

		$tree = _test_mrm_address($prefix);
		pg_sa_mark_required($tree, $prefix, array($prefix . 'country' => 'DE', $prefix . 'state' => ''), $states, array('DE'));
		$stars = _test_mrm_stars($tree);
		pg_assert_same('hidden', $stars[$prefix . 'state'], 'a country without states');
		pg_assert_same('star', $stars[$prefix . 'zip_code']);
		pg_assert_same(0, preg_match('/data-pg-sa-state="[^>]*\srequired/', _render_tree_node($tree, 0, 0)), 'no state box is required');
	}
}

function test_address_required_marks_own_star_and_extra_boxes()
{
	pg_widget_load('shipping_address');
	$tree = _test_mrm_address('', true, 'State *');
	$tree['children'][] = _test_mrm_field('ship_to_name', 'Title');
	$tree['children'][] = _test_mrm_field('phone_number', 'Phone');
	pg_sa_mark_required($tree, '', array('country' => 'TR', 'state' => ''), array('TR' => array(array('34', 'Istanbul'))), array(), array('ship_to_name'));
	$stars = _test_mrm_stars($tree);
	pg_assert_same('star', $stars['ship_to_name']);
	pg_assert_same('none', $stars['phone_number']);
	pg_assert_same(1, substr_count(_render_tree_node($tree['children'][7], 0, 0), '*'), 'the star in the words stays alone');
}

// The server asks for a state and a zip code only of a posted country.
function test_address_required_marks_without_a_country_box()
{
	pg_widget_load('shipping_address');
	$tree = _test_mrm_address('', false);
	pg_sa_mark_required($tree, '', array('country' => 'TR', 'state' => ''), array('TR' => array(array('34', 'Istanbul'))), array('TR'));
	$stars = _test_mrm_stars($tree);
	pg_assert_same('star', $stars['city']);
	pg_assert_same('none', $stars['state']);
	pg_assert_same('none', $stars['zip_code']);
}

// The form that adds a passkey: its name may stay empty, the proofs may not.
// A form whose every box is needed has no mark.
function test_account_security_required_marks()
{
	pg_widget_load('account');
	$form = function ($action, $names) {
		$fields = array();
		foreach ($names as $name) $fields[] = _test_mrm_field($name, $name, array('required' => ''));
		return _test_mrm_node('form', array(), array('_bindings' => array('action' => $action)), $fields);
	};
	$tree = _test_mrm_node('div', array(), array(), array(
		$form('account_security_form', array('code')),
		_test_mrm_node('form', array(), array('_bindings' => array('action' => 'passkey_add_form')), array(
			_test_mrm_field('name', 'Name'), _test_mrm_field('current_password', 'Password'), _test_mrm_field('code', 'Code'), _test_mrm_field('email_code', 'Mailed'))),
	));
	$found = 0;
	_pg_sec_apply_action_bindings($tree, array('action_url' => '/x', 'hidden_html' => '', 'token_html' => ''), $found);
	pg_assert_same(array('code' => 'none'), _test_mrm_stars($tree['children'][0]));
	pg_assert_same(array('name' => 'none', 'current_password' => 'star', 'code' => 'star', 'email_code' => 'star'), _test_mrm_stars($tree['children'][1]));
}

function test_account_forms_required_marks_wiring()
{
	$read = function ($file) { return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file); };
	$account = $read('widgets_account.php');
	foreach (array(
		"array('email_address', 'current_password', 'new_password', 'new_password_verify')",
		"array('new_password')",
		"array('first_name', 'last_name')") as $names) {
		pg_assert_contains('pg_member_mark_required($tree, ' . $names . ');', $account);
	}
	pg_assert_contains("pg_sa_mark_required(\$tree, '', \$values, \$place['states'], \$place['zip'], array('ship_to_name'));", $account);
	pg_assert_contains("array('phone_number', 'email_address', 'affiliate_code', 'affiliate_name'));", $read('widgets_affiliate_sign_up.php'));
	pg_assert_contains("pg_sa_mark_required(\$tree, 'billing_',", $read('widgets_billing_information.php'));
	pg_assert_contains("pg_sa_mark_required(\$tree, '', \$values, \$states, \$zip);", $read('widgets_shipping_address.php'));
}
