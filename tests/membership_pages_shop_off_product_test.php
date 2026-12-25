<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of what a refused sign-in and an ended membership tell the visitor,
 * and of a designed product page while the shop is switched off: it is no
 * product's page then, so it has no feed and no product in its head.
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

function _mpsop_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// The body of a function in $path, up to the next one.
function _mpsop_function($path, $name)
{
	$source = _mpsop_source($path);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// ── A product page while the shop is off ────────────────────────────────────

function test_mpsop_widget_of_a_switched_off_feature_is_not_on_the_page()
{
	$widgets = array(
		array('id' => 7, 'cfg' => array('regionType' => 'catalog_item_view', 'product_group_id' => 3)),
		array('id' => 9, 'cfg' => array('regionType' => 'form_list_view')),
	);
	$off = array('calendars' => true, 'ecommerce' => false);
	$on = array('calendars' => true, 'ecommerce' => true);

	pg_assert_same(7, _pg_find_drawn_system_widget_in_list($widgets, 'catalog_item_view', $on)['widget_id'] ?? 0, 'shop on');
	pg_assert_same(null, _pg_find_drawn_system_widget_in_list($widgets, 'catalog_item_view', $off), 'shop off');
	pg_assert_same(9, _pg_find_drawn_system_widget_in_list($widgets, 'form_list_view', $off)['widget_id'] ?? 0, 'a list of records does not need the shop');
}

// The feed, the head, the page's item and the sitemap all look the widget up
// here, so the shop's switch is asked in this one place.
function test_mpsop_page_lookup_asks_the_switch()
{
	pg_assert_contains('_pg_find_drawn_system_widget_in_list(', _mpsop_function('includes/fn/widgets_catalog.php', '_pg_find_system_widget_on_page'));
	pg_assert_contains('pg_sw_feature_off(', _mpsop_function('includes/fn/widgets_catalog.php', '_pg_find_drawn_system_widget_in_list'));
}

// ── An ended membership ─────────────────────────────────────────────────────

function test_mpsop_ended_membership_names_its_date_and_the_account_page()
{
	$date = h(prepare_form_data_for_output('2026-12-11', 'date', false));
	$message = pg_membership_page_ended_message('2026-12-11', '/my-account?a=1&b=2');

	pg_assert_contains($date, $message, 'the end date');
	pg_assert_contains('<a class="pg-error-link" href="/my-account?a=1&amp;b=2">', $message, 'the account page');
	pg_assert_false(strpos($message, 'could not be verified') !== false, 'not told as a fault');
}

function test_mpsop_ended_membership_without_an_account_page_has_no_link()
{
	$message = pg_membership_page_ended_message('2026-12-11', '');

	pg_assert_contains(h(prepare_form_data_for_output('2026-12-11', 'date', false)), $message);
	pg_assert_false(strpos($message, '<a ') !== false, 'no link');
}

function test_mpsop_ended_membership_leads_to_the_order_that_sold_it()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php';
	$message = pg_membership_page_ended_message('2026-12-11', '/my-account', '1002', '/view-order?id=4&a=1');

	pg_assert_contains('</a>. <a class="pg-error-link" href="/view-order?id=4&amp;a=1">', $message, 'after the account page');
	pg_assert_contains('1002', $message, 'the order number');
	pg_assert_same($message, pg_sw_error_message_html($message), 'a designed error page keeps both links');

	$message = pg_membership_page_ended_message('2026-12-11', '', '1002', '/view-order?id=4');
	pg_assert_same(1, substr_count($message, '<a '), 'the order alone');
}

function test_mpsop_only_the_page_says_the_date()
{
	pg_assert_true(pg_membership_page_view(array()), 'the page');
	pg_assert_true(pg_membership_page_view(array('rss' => 'false')), 'no feed asked');

	foreach (array('rss', 'icalendar', 'pdf') as $name) {
		pg_assert_false(pg_membership_page_view(array($name => 'true')), $name);
	}
}

// ── A refused sign-in ───────────────────────────────────────────────────────

function test_mpsop_membership_entrance_takes_a_username()
{
	$cards = _mpsop_function('includes/fn/auth.php', 'pg_membership_entrance_default_cards');

	pg_assert_contains("pg_secure_field_row(h(lang('Email or username')), 'login_email_address'", $cards);
}

// One aria-describedby with both ids: of two attributes the browser reads
// the first, and the message was the second.
function test_mpsop_help_and_message_share_one_describedby()
{
	$row = pg_secure_field_row('Password', 'pw', '<input type="password" id="pw" aria-describedby="pw-feedback" aria-invalid="true">', 'Eight letters');

	pg_assert_same(1, substr_count($row, 'aria-describedby='), 'one attribute');
	pg_assert_contains('aria-describedby="pw_help pw-feedback"', $row);
	pg_assert_contains('aria-describedby="pw_help"', pg_secure_field_row('Password', 'pw', '<input type="password" id="pw">', 'Eight letters'));
}

// A site's own layout is filled by liveform::prepare(): the refused field
// names the alert above the form.
function test_mpsop_layout_field_names_the_alert()
{
	$form = new liveform('mpsop_test');
	$form->mark_error('password', 'Wrong password.');
	$messages = pg_form_errors_named($form, $form->get_messages(), 'login-error');
	$html = $form->prepare('<input type="text" name="email"><input type="password" name="password">');
	$form->remove();

	pg_assert_contains('id="login-error"', $messages);
	pg_assert_same(1, preg_match('/<input[^>]*name="password"[^>]*>/', $html, $field));
	pg_assert_contains('aria-describedby="login-error"', $field[0]);
	pg_assert_contains('aria-invalid="true"', $field[0]);
	pg_assert_same(1, substr_count($html, 'aria-invalid'), 'the refused field alone');
}

function test_mpsop_nothing_refused_leaves_the_layout()
{
	$form = new liveform('mpsop_test_clean');
	pg_assert_same('', (string) pg_form_errors_named($form, (string) $form->get_messages(), 'login-error'));
	pg_assert_same('<input type="text" name="email">', $form->prepare('<input type="text" name="email">'));
	$form->remove();
}

function test_mpsop_own_layouts_name_their_alert()
{
	foreach (array('get_login.php', 'get_membership_entrance.php', 'get_registration_entrance.php') as $file) {
		pg_assert_contains('pg_form_errors_named(', _mpsop_source($file), $file);
	}
}

// The designed sign-in page: the password is marked, and takes the focus the
// layout gave the first field.
function test_mpsop_designed_sign_in_focuses_the_refused_field()
{
	$field = function ($name, $attrs) {
		$list = array(array('name' => 'name', 'value' => $name), array('name' => 'type', 'value' => 'text'));
		return array('type' => 'semantic', 'props' => array('tag' => 'input', 'id' => 'f_' . $name, '_attrs' => array_merge($list, $attrs)), 'children' => array());
	};
	$focus = array(array('name' => 'autofocus', 'value' => ''));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array($field('email', $focus), $field('password', array())));

	$refused = $tree;
	pg_form_focus_refused_control($refused, array('password' => 'Wrong password.'));
	pg_assert_false(array_key_exists('autofocus', _pg_cf_node_attrs($refused['children'][0])), 'the first field gives the focus up');
	pg_assert_true(array_key_exists('autofocus', _pg_cf_node_attrs($refused['children'][1])), 'the refused field takes it');

	$clean = $tree;
	pg_form_focus_refused_control($clean, array());
	pg_assert_same($tree, $clean, 'nothing refused');

	$still = array('type' => 'root', 'props' => array(), 'children' => array($field('email', array()), $field('password', array())));
	$before = $still;
	pg_form_focus_refused_control($still, array('password' => 'Wrong password.'));
	pg_assert_same($before, $still, 'a layout that focuses nothing keeps it so');
}

// A designed error page prints the words of the message, and of its links
// only the marked one.
function test_mpsop_error_page_keeps_the_marked_link()
{
	pg_assert_same('No access. Go back.', pg_sw_error_message_html('No <b>access</b>. <a href="javascript:history.go(-1)">Go back</a>.'));
	pg_assert_same('Ended &lt;today&gt;. <a class="pg-error-link" href="/account?a=1&amp;b=2">View</a>',
		pg_sw_error_message_html('Ended &lt;today&gt;. <a class="pg-error-link" href="/account?a=1&amp;b=2">View</a>'));
}
