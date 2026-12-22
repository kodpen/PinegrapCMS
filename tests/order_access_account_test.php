<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account an order that sells private folder access needs
 * (includes/fn/order_access_account.php): when such an order opens one with
 * the checkout page's switch off, on both completions, why its access
 * waits, and what the checkout and the order screen say.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

function order_access_account_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function order_access_account_test_line($grants, $folder, $quantity = '1')
{
	return array('grant_private_access' => $grants, 'private_folder' => $folder, 'quantity' => $quantity);
}

// Only a line that names a folder grants one; a start page alone does not.
function test_order_access_folders()
{
	pg_assert_same(array(), pg_order_access_folders(array()));
	pg_assert_same(array(), pg_order_access_folders(array(order_access_account_test_line('0', '7'))), 'a folder left from before, access off');
	pg_assert_same(array(), pg_order_access_folders(array(order_access_account_test_line('1', '0'))), 'only a start page');
	pg_assert_same(array(), pg_order_access_folders(array(order_access_account_test_line(null, null))), 'a deleted product');
	pg_assert_same(array(), pg_order_access_folders(array(order_access_account_test_line('1', '7', 0))), 'refunded in full');
	pg_assert_same(array(7, 9), pg_order_access_folders(array(
		order_access_account_test_line('1', '7'), order_access_account_test_line('0', '8'),
		order_access_account_test_line('1', '9'), order_access_account_test_line('1', '7'))), 'each folder once');
}

// The switch off: an order with such a line opens an account, one without
// follows the switch.
function test_order_access_opens_account()
{
	$sells = array(order_access_account_test_line('0', '0'), order_access_account_test_line('1', '7'));
	$other = array(order_access_account_test_line('0', '0'));

	pg_assert_same(true, pg_order_access_opens_account('0', $sells), 'switch off, folder sold');
	pg_assert_same(true, pg_order_access_opens_account(false, $sells), 'no checkout page, folder sold');
	pg_assert_same(false, pg_order_access_opens_account('0', $other), 'switch off, nothing sold');
	pg_assert_same(false, pg_order_access_opens_account('', $other), 'no page row');
	pg_assert_same(true, pg_order_access_opens_account('1', $other), 'switch on');
	pg_assert_same(true, pg_order_access_opens_account(true, array()), 'switch on, from the page settings');
}

// What each case of the address does, and the reason the order screen gives
// for an order left without an account.
function test_order_access_waits_by_address()
{
	pg_assert_same('new', pg_order_auto_register_action('b@example.com', 0, false, null));
	pg_assert_same('existing', pg_order_auto_register_action('b@example.com', 17, false, 1765000000));
	pg_assert_same('unproven', pg_order_auto_register_action('b@example.com', 17, false, 0));

	pg_assert_same('unproven', pg_order_access_reason(17, 0));
	pg_assert_same('none', pg_order_access_reason(17, 1765000000), 'proven since: the order still has no account');
	pg_assert_same('none', pg_order_access_reason(17, null), 'no column');
	pg_assert_same('none', pg_order_access_reason(0, null), 'no account');
}

// Both completions ask the shared rule.
function test_order_access_both_completions()
{
	$checkout = order_access_account_test_source('submit_order.php');
	$completion = order_access_account_test_source('includes/fn/order_completion.php');

	pg_assert_contains('if (pg_order_access_opens_account($auto_registration, $products) and (!USER_LOGGED_IN or $ghost)) {', $checkout, 'the checkout');
	pg_assert_contains("if ((\$user_id <= 0) && pg_order_access_opens_account(\$settings['auto_registration'], \$lines)) {", $completion, 'the payment message');
}

// Every checkout draws the line: the classic express order page in both of
// its layouts, the widget with and without a design, and order preview.
function test_order_access_checkout_line_is_drawn()
{
	$express = order_access_account_test_source('get_express_order.php');
	$widget = order_access_account_test_source('includes/fn/widgets_cart.php');
	$preview = order_access_account_test_source('get_order_preview.php');

	foreach (array('express' => $express, 'preview' => $preview) as $name => $source) {
		pg_assert_contains("' . \$access_account_line . '", $source, $name . ': the system layout');
		pg_assert_contains("'messages' => \$form->get_messages() . \$access_account_line,", $source, $name . ': a custom layout');
	}

	pg_assert_same(2, substr_count($widget, ". \$_eo_access_line\n"), 'the widget, designed and plain');
	pg_assert_contains("\$d['access_account_line']", order_access_account_test_source('includes/fn/widgets_order_preview.php'), 'the order preview widget');

	pg_assert_same('', pg_order_access_checkout_line(5, true), 'signed in');
	pg_assert_same('', pg_order_access_checkout_line(0, false), 'no cart');
	pg_assert_contains('role="status"', pg_order_access_checkout_line_html());
}

// The order screen names the folders, escaped, and the reason.
function test_order_access_waiting_html()
{
	pg_assert_same('', pg_order_access_waiting_html(array('folders' => array(), 'reason' => '', 'user_id' => 0)));

	$unproven = pg_order_access_waiting_html(array('folders' => array(7 => 'A <b>', 9 => 'Course'), 'reason' => 'unproven', 'user_id' => 17));
	$none = pg_order_access_waiting_html(array('folders' => array(9 => 'Course'), 'reason' => 'none', 'user_id' => 0));

	pg_assert_contains('A &lt;b&gt;, Course', $unproven);
	pg_assert_same(false, strpos($unproven, '<b>'), 'escaped');
	pg_assert_true($unproven !== $none, 'each reason has its words');
}
