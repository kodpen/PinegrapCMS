<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the required marks of the sign-up forms: the designed
 * registration and membership widgets (pg_member_mark_required(),
 * includes/fn/widgets.php) and the built-in screens
 * (pg_secure_required_mark(), includes/fn/auth.php).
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

function test_member_required_marks_on_the_link_page()
{
	$mark = pg_secure_required_mark();
	pg_assert_contains('pg-required-marker', $mark);
	pg_assert_contains('aria-hidden="true"', $mark);

	$auth = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	pg_assert_same(1, substr_count($auth, 'pg_secure_field_row(h($field[3]) . pg_secure_required_mark(), $field[0]'), 'the built-in sign-up');
	pg_assert_same(1, substr_count($auth, 'pg_secure_field_row(h($field[2]) . pg_secure_required_mark(), $field[0]'), 'the built-in membership entrance');

	$link = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/link_request.php');
	pg_assert_contains("h(\$label) . (\$optional ? '' : pg_secure_required_mark())", $link, 'no mark where the password may stay empty');
	$sign_up = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_confirmation.php');
	pg_assert_contains("(\$name === 'mobile_phone') ? '' : pg_secure_required_mark()", $sign_up, 'the phone may stay empty');
}
