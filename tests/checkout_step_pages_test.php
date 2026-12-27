<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages a checkout step, a form and a sign-up are given by
 * their number: a step answers for a page of its own kind the visitor may
 * open, goes on to the page its owner chose or to another page of the
 * checkout the visitor may open, and a new account starts on a page it can
 * open. Everything else is the one "not found" (includes/fn/page_answer.php).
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

function _checkout_pages_run($who)
{
	static $results = array();

	if (!isset($results[$who])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/checkout_pages_run.php') . ' ' . escapeshellarg($who) . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$results[$who] = json_decode((string) ($parts[1] ?? ''), true);

		if (!is_array($results[$who]) || ($parts[0] !== '')) {
			throw new Exception('checkout_pages_run.php printed: ' . substr($output, 0, 2000));
		}
	}

	return $results[$who];
}

function _checkout_pages_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_checkout_step_pages_answer_for_an_open_page_of_their_kind()
{
	$open = array(
		// Registration and guest folders open to anybody who signs up: the
		// step leads on and the page asks.
		'guest' => array('public', 'registration', 'guest'),
		'chosen-guest' => array('public', 'registration', 'guest'),
		'member' => array('public', 'registration', 'guest'),
		'member-in' => array('public', 'registration', 'private', 'membership', 'guest'),
		'manager' => array('public', 'registration', 'private', 'membership', 'guest', 'archived', 'bin'),
	);

	foreach ($open as $who => $folders) {
		$run = _checkout_pages_run($who);
		pg_assert_same(6, count($run['steps']));

		foreach ($run['steps'] as $type => $found) {
			pg_assert_same($folders, $found, $who . ', ' . $type);
			pg_assert_same(null, $run['other'][$type], $who . ': a page of another kind, ' . $type);
			pg_assert_same(array(null, null, null), $run['gone'][$type], $who . ': no page, ' . $type);
		}
	}
}

function test_checkout_step_pages_designed_pages_count()
{
	pg_assert_same(array(
		'billing' => 801,
		'method' => 802,
		'method in a component' => 803,
		'components in a circle' => 804,
		'no such widget' => null,
		'widget, not billing' => null,
	), _checkout_pages_run('guest')['designed']);
}

function test_checkout_step_pages_next_page_is_the_owners_or_an_open_step()
{
	pg_assert_same(array(
		'shipping_method 201 "303"' => 303, // the owner's own, in a private folder
		'shipping_method 201 ""' => 303,
		'shipping_method 201 "301"' => 301, // another step the visitor may open
		'shipping_method 201 "302"' => 302, // its page asks for the sign-in
		'shipping_method 201 "304"' => 303, // membership
		'shipping_method 201 "306"' => 303, // archived
		'shipping_method 201 "307"' => 303, // in the Recycle Bin
		'shipping_method 201 "701"' => 303, // no page of the checkout
		'shipping_method 201 "501"' => 501,
		'shipping_method 201 "999"' => 303,
		'shipping_method 201 ["301"]' => 303,
		'shipping_method 202 "701"' => 701, // the owner's own may be any page
		'shipping_method 202 "703"' => 701,
		'shipping_method 802 "304"' => 304, // the widget's own setting
		'shipping_method 802 "801"' => 801,
		'shipping_method 803 "303"' => 301, // none set: the step's page is found
		'billing_information 301 "403"' => 403,
		'billing_information 301 "404"' => 403,
		'billing_information 301 "401"' => 401,
		'billing_information 302 "403"' => 401,
		'billing_information 302 ""' => 401,
	), _checkout_pages_run('guest')['next']);

	pg_assert_same(304, _checkout_pages_run('member-in')['next']['shipping_method 201 "304"'], 'a member goes on to a members\' step');
}

function test_checkout_step_pages_order_and_the_way_back_from_a_payment()
{
	pg_assert_same(array('open' => true, 'kept' => 501, 'closed' => false, 'kept after a refusal' => 501, 'address alone' => false), _checkout_pages_run('guest')['placed']);
	pg_assert_same(array(
		'the page it was placed from' => true,
		'another open one' => true,
		'a closed one' => false,
		'a closed one, posted' => false,
		'a closed one, letters after it' => false,
		'another type' => false,
		'none' => true,
		'placed from, closed since' => true,
	), _checkout_pages_run('guest')['return'], 'the shopper finishes the order they paid for');
}

function test_checkout_step_pages_start_page_of_a_new_account()
{
	pg_assert_same(array(
		'public' => array(701, 701, 701, 701),
		'registration' => array(702, 702, 702, 702),
		'private' => array(0, 0, 0, 0),
		// Without a contact, then one whose membership runs, ended, has no member id.
		'membership' => array(0, 704, 0, 0),
		'guest' => array(705, 705, 705, 705),
		'archived' => array(0, 0, 0, 0),
		'bin' => array(0, 0, 0, 0),
		'gone' => array(0),
		'none' => array(0),
	), _checkout_pages_run('guest')['start']);

	$source = _checkout_pages_source('includes/fn/auth.php');
	pg_assert_contains('$start_page_id = pg_sign_up_start_page_id();', $source, 'registration');
	pg_assert_contains('$start_page_id = pg_sign_up_start_page_id($contact_id);', $source, 'membership');
	pg_assert_false(strpos($source, "\$create['home'] = \$_SESSION"), 'the session\'s number is never taken as it is');
}

// Each step asks before the order is created or changed, and has one refusal.
function test_checkout_step_pages_steps_stop_before_the_order()
{
	$steps = array(
		'billing_information.php' => "if (pg_page_for_visitor(\$_POST['page_id'] ?? '', 'billing information', true) === null) {\n    pg_page_not_found();",
		'shipping_method.php' => "if (pg_page_for_visitor(\$_POST['page_id'] ?? '', 'shipping method', true) === null) {\n    pg_page_not_found();",
		'express_order.php' => "if (!pg_checkout_step_page_known('express order', \$is_gateway_return)) {\n    pg_page_not_found();",
		'order_preview.php' => "if (!pg_checkout_step_page_known('order preview', \$is_gateway_return)) {\n    pg_page_not_found();",
	);

	foreach ($steps as $file => $check) {
		$source = _checkout_pages_source($file);
		$at = strpos($source, $check);
		pg_assert_true($at !== false, $file . ' asks');
		pg_assert_true($at < strpos($source, "\ninitialize_order();"), $file . ' before the order');
	}

	foreach (array('express_order.php', 'order_preview.php') as $file) {
		$source = _checkout_pages_source($file);
		pg_assert_contains("\$is_gateway_return = pg_payment_is_return_mode(\$_GET['mode'] ?? '');", $source, $file . ': every driver\'s return');
		pg_assert_true(strpos($source, $steps[$file]) < strpos($source, "    pg_payment_return_receipt("), $file . ': before the return is answered');
	}

	$source = _checkout_pages_source('shipping_address_and_arrival.php');
	$at = strpos($source, "if (pg_page_for_visitor(\$_POST['page_id'] ?? '', 'shipping address and arrival', true) === null) {\n    pg_page_not_found();");
	pg_assert_true($at !== false);
	pg_assert_true($at < strpos($source, "new liveform('shipping_address_and_arrival')"), 'before the form is kept');

	foreach (array('shipping_method.php' => 'shipping_method', 'billing_information.php' => 'billing_information') as $file => $step) {
		pg_assert_contains("pg_checkout_posted_next_page_id('" . $step . "', (int) \$_POST['page_id'], \$_POST['next_page_id'] ?? '')", _checkout_pages_source($file), $file);
	}
}

// A form says the same of a page that does not exist and of one the visitor
// may not open.
function test_checkout_step_pages_forms_have_one_refusal()
{
	$forms = array(
		'add_comment.php' => "(pg_page_for_visitor(\$page_id, '', true) === null)",
		'add_or_remove_watcher.php' => "(pg_page_for_visitor(\$page_id, '', true) === null)",
		'reserve_calendar_event.php' => "(pg_page_for_visitor(\$page_id, '', true) === null)",
		'order_form.php' => "(pg_page_for_visitor(\$liveform->get_field_value('page_id'), 'order form', true) === null)",
		'custom_form.php' => "(pg_page_for_visitor(\$_POST['page_id'], 'custom form', true) === null)",
	);

	foreach ($forms as $file => $check) {
		$source = _checkout_pages_source($file);
		$at = strpos($source, "\nif (!\$row || " . $check . ") {");
		pg_assert_true($at !== false, $file . ' asks');

		$block = substr($source, $at, strpos($source, "\n}\n", $at) - $at);
		pg_assert_contains('    pg_page_not_found();', $block, $file . ' has one refusal');
		pg_assert_false(strpos($block, 'output_error('), $file . ' has no words of its own');
		pg_assert_false(strpos(substr($source, 0, $at), "output_error(lang('You"), $file . ' says nothing before it');
	}
}

// What a page says of itself comes after the question whether it is open.
function test_checkout_step_pages_comment_asks_before_the_page_speaks()
{
	$source = _checkout_pages_source('add_comment.php');
	$ask = strpos($source, 'if (pg_page_view_access($page_id, $folder_id) == false) {');

	pg_assert_same(1, substr_count($source, 'pg_page_view_access('));
	pg_assert_true($ask !== false);
	pg_assert_true($ask < strpos($source, "validate_required_field('message'"));
	pg_assert_true($ask < strpos($source, 'output_error(h($comments_disallow_new_comment_message)'));
}

function test_checkout_step_pages_every_script_loads_the_answer()
{
	foreach (array('shipping_address_and_arrival.php', 'shipping_method.php', 'billing_information.php', 'express_order.php', 'order_preview.php',
		'add_comment.php', 'add_or_remove_watcher.php', 'reserve_calendar_event.php', 'order_form.php', 'custom_form.php',
		'includes/fn/checkout_next_page.php', 'includes/fn/panel_entry.php') as $file) {
		$source = _checkout_pages_source($file);
		$load = strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_answer.php');");
		pg_assert_true($load !== false, $file);
	}
}

// The designer's express order widget names the page being rendered when the
// page was reached without its name (the home page at the site root), so its
// form is not turned away with page_id 0.
function test_checkout_step_pages_express_order_widget_names_rendered_page()
{
	$source = _checkout_pages_source('includes/fn/widgets_cart.php');
	pg_assert_contains("\$_eo_page_id = _pg_cart_widget_page_id(", $source);
	pg_assert_contains("LIMIT 1\") : 0,\n        pg_rendered_page()\n    );\n    if (\$_eo_page_id > 0) {", $source);
	pg_assert_same(7, _pg_cart_widget_page_id(0, 7), 'no name in the address: the rendered page');
}
