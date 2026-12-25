<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sign-in and sign-up widgets' opened slots: the strong
 * password rules a designer built print as designed while the site prints
 * rules (pg_member_keep_designed_rules()), the server's block otherwise; the
 * sign-in buttons' words (pg_signin_button_label()); the editor's wiring.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_member_rules_box($children)
{
	return array('type' => 'semantic', 'props' => array(
		'tag' => 'div', 'cssClass' => 'mb-2 pg-password-rules', '_bindings' => array('section' => 'password_rules'),
	), 'children' => $children);
}

function _test_member_rules_tree($box)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array($box)),
	));
}

function _test_member_rule($text)
{
	return array('type' => 'semantic', 'props' => array('tag' => 'li', 'text' => $text), 'children' => array());
}

function test_member_designed_rules_print_as_designed()
{
	$tree = _test_member_rules_tree(_test_member_rules_box(array(_test_member_rule('Ten letters'), _test_member_rule('One digit'))));
	$rules = '<div class="pg-password-rules small text-muted">SERVER RULES</div>';
	pg_member_keep_designed_rules($tree, $rules);
	pg_cf_apply_section_bindings($tree, array('password_rules' => $rules));
	$html = _render_tree_node($tree, 0, 0);
	pg_assert_true(strpos($html, 'Ten letters') !== false && strpos($html, 'One digit') !== false, 'the designed rules print');
	pg_assert_true(strpos($html, 'SERVER RULES') === false, 'the server block does not');
	pg_assert_true(strpos($html, 'mb-2 pg-password-rules') !== false, 'the box keeps its classes');
}

function test_member_designed_rules_hidden_when_off()
{
	$tree = _test_member_rules_tree(_test_member_rules_box(array(_test_member_rule('Ten letters'))));
	pg_member_keep_designed_rules($tree, '');
	pg_cf_apply_section_bindings($tree, array('password_rules' => ''));
	$html = _render_tree_node($tree, 0, 0);
	pg_assert_true(strpos($html, 'Ten letters') === false && strpos($html, 'pg-password-rules') === false, 'setting off: box and rules gone');
}

function test_member_rules_box_without_children_unchanged()
{
	$tree = _test_member_rules_tree(_test_member_rules_box(array()));
	$copy = $tree;
	$rules = '<div class="pg-password-rules small text-muted">SERVER RULES</div>';
	pg_member_keep_designed_rules($tree, $rules);
	pg_assert_same($copy, $tree, 'an empty box is left to the section pass');
	pg_cf_apply_section_bindings($tree, array('password_rules' => $rules));
	pg_assert_true(strpos(_render_tree_node($tree, 0, 0), 'SERVER RULES') !== false, 'the server block, as before');
}

function test_member_signin_button_label()
{
	pg_assert_same(lang('Sign in with Google'), pg_signin_button_label('google'), 'Google');
	pg_assert_same(lang('Sign in with Apple'), pg_signin_button_label('apple'), 'Apple');
	pg_assert_same(lang('Sign in with Microsoft'), pg_signin_button_label('microsoft'), 'Microsoft');
}

function test_member_renderers_wiring()
{
	$widgets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$account = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');
	pg_assert_same(1, substr_count($widgets, 'pg_member_keep_designed_rules($tree, $rules_html);'), 'registration; the membership form asks for no password');
	pg_assert_same(2, substr_count($account, 'pg_member_keep_designed_rules($tree, $rules_html);'), 'change and set password');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains("'signin_buttons'  => function_exists('pg_signin_canvas_sample') ? pg_signin_canvas_sample() : '',", $screen);
}

function test_member_editor_wiring()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("if (kind === 'login_form' && section === 'forgot_password_link') return ['__forgot_password_url'", $js);
	pg_assert_contains("if (kind === 'login_form' && section === 'register_link') return ['__register_url'", $js);
	pg_assert_contains("if (kind === 'registration' && section === 'login_link') return ['__login_url'", $js);
	pg_assert_contains("if (kind === 'membership' && section === 'login_link') return ['__login_url'", $js);
	pg_assert_contains('password_rules: 1, guest: 1 };', $js);
	pg_assert_contains('function _sdPasswordRulesStarter(bs) {', $js);
	pg_assert_contains("if (_sdMemberOpens(kind, section, node)) return _sdMemberOpenRow();", $js);
}

// A designed sign-up form with a contact field bound to each control.
function _test_member_contact_tree()
{
	$node = function ($tag, $attrs, $column = '', $props = array()) {
		$list = array();
		foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);
		$props += array('tag' => $tag, '_attrs' => $list);
		if ($column !== '') $props['_cf'] = array('contact_field' => $column);
		return array('type' => 'semantic', 'props' => $props, 'children' => array());
	};

	return array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array(
		$node('input', array('type' => 'text', 'name' => 'first_name'), 'first_name'),
		$node('label', array('for' => 'reg-company'), '', array('text' => 'Your company *')),
		$node('input', array('type' => 'text', 'name' => 'company'), 'company', array('id' => 'reg-company')),
		$node('input', array('type' => 'tel', 'name' => 'phone', 'aria-label' => 'Phone at work'), 'business_phone'),
		$node('textarea', array('name' => 'about'), 'description'),
		$node('textarea', array('name' => 'street'), 'home_address_1'),
		$node('select', array('name' => 'state'), 'home_state'),
	));
}

// A text longer than the contact field it is bound to is refused, named by
// its label: the session is not strict, so the end was cut without a word.
function test_member_contact_answer_longer_than_its_column()
{
	$lengths = array('first_name' => 50, 'company' => 10, 'business_phone' => 8, 'home_address_1' => 6, 'home_state' => 2);
	$errors = function (array $values, $type = 'registration') use ($lengths) {
		$form = new liveform('test_member_contact_lengths');
		foreach ($values as $name => $value) $form->assign_field_value($name, $value);
		pg_member_contact_lengths(_test_member_contact_tree(), $form, $type, $lengths);
		$out = array();
		foreach ($form->field_error_texts() as $name => $text) $out[$name] = $text;
		$form->remove();
		return $out;
	};
	$message = function ($label, $limit) {
		return lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($label, $limit)));
	};

	pg_assert_same(array(), $errors(array('company' => 'Ten letter', 'phone' => '12345678')), 'as long as the column');
	pg_assert_same(array('company' => $message('Your company', 10)), $errors(array('company' => 'Ten letters')), 'the label, without its star');
	pg_assert_same(array(), $errors(array('company' => 'Şğüöçışğüö')), 'characters, not bytes');
	pg_assert_same(array('phone' => $message('Phone at work', 8)), $errors(array('phone' => '123456789')), 'the aria-label');
	pg_assert_same(array('street'), array_keys($errors(array('street' => "abc\r\nde"))), 'a line break is stored as two characters');
	pg_assert_same(array(), $errors(array('about' => str_repeat('a', 5000))), 'a column with no declared length');
	pg_assert_same(array(), $errors(array('state' => 'Ohio')), 'a choice is not the visitor\'s text');
	pg_assert_same(array(), $errors(array('first_name' => str_repeat('a', 60))), 'a column the handler writes and checks itself');
	pg_assert_same(array('company'), array_keys($errors(array('company' => 'Ten letters'), 'membership')), 'the membership form');
}

function test_member_contact_lengths_are_checked_for_a_widget_post()
{
	pg_assert_contains('pg_member_contact_lengths($tree, $form, $type);', pg_test_function_source('pg_member_widget_register_opts'));
}
