<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account an order that sells private folder access needs
 * (includes/fn/order_access_account.php): when such an order opens one with
 * the checkout page's switch off, on both completions, when and why its
 * access waits, the bell row that tells it once, and what the checkout and
 * the order screen say.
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

	pg_assert_contains('if (pg_order_access_opens_account($auto_registration, $products) and (!USER_LOGGED_IN or $ghost) and empty($return_customer[\'user_id\'])) {', $checkout, 'the checkout');
	pg_assert_contains("if ((\$user_id <= 0) && pg_order_access_opens_account(\$settings['auto_registration'], \$lines)) {", $completion, 'the payment message');
}

// An order waits only when it sold a folder and has no account.
function test_order_access_waits()
{
	$sells = array(order_access_account_test_line('0', '0'), order_access_account_test_line('1', '7'));

	pg_assert_same(true, pg_order_access_waits('', $sells), 'the checkout\'s guest order');
	pg_assert_same(true, pg_order_access_waits(0, $sells), 'the payment message\'s guest order');
	pg_assert_same(false, pg_order_access_waits('17', $sells), 'an account got it');
	pg_assert_same(false, pg_order_access_waits('', array(order_access_account_test_line('0', '0'))), 'no folder sold');
	pg_assert_same(false, pg_order_access_waits('', array(order_access_account_test_line('1', '0'))), 'only a start page');
}

// The bell row is written once: behind the completion's lock, from one place
// that both completions pass, and never for a subscription's renewal.
function test_order_access_bell_row_once()
{
	$completion = order_access_account_test_source('includes/fn/order_completion.php');
	$start = (int) strpos($completion, 'function pg_order_complete(');
	$lock = strpos($completion, 'if (mysqli_affected_rows(db::$con) < 1) {', $start);
	$notice = strpos($completion, 'pg_order_access_notify($order_id, $order_number);');

	pg_assert_true(($lock !== false) && ($notice !== false) && ($notice > $lock), 'after the lock');
	pg_assert_same(1, substr_count($completion, 'pg_order_access_notify('), 'one place');
	pg_assert_same(false, strpos(order_access_account_test_source('submit_order.php'), 'pg_order_access_notify('), 'not in the checkout itself');
	pg_assert_contains("if (empty(\$context['renewal']) && pg_order_access_waits(\$user_id, \$opened_lines)) {", $completion, 'a renewal tells nothing');
	pg_assert_same(1, preg_match("/'renewal'\\s*=> true,/", order_access_account_test_source('includes/fn/subscription_renewal.php')), 'the renewal says it is one');
}

// What the row says, where it leads, whom it reaches and what the API names.
function test_order_access_bell_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$row = array('action' => 'access_waits', 'title' => '10<b>', 'order_id' => '9', 'target_user_id' => 0);
	$display = pg_notification_display($row);

	pg_assert_same(lang(array('string' => 'Access waits #{var:1}', 'vars' => array('10&lt;b&gt;'))), $display['short'], 'the number, escaped');
	pg_assert_same(lang('Give the access by hand; the order says why.'), $display['brief']);
	pg_assert_same('view_order.php?id=9', $display['url'], 'opens the order');
	pg_assert_same('access_waits', $display['action']);

	pg_assert_contains("'access_waits'  => array('order', 'order_id')", order_access_account_test_source('includes/api/resources/account.php'), 'the API names the order');
	pg_assert_same(false, strpos(order_access_account_test_source('includes/fn/core.php'), "(\$action == 'access_waits')"), 'no device push');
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
		pg_assert_contains("'messages' => \$form->get_messages() . \$access_account_line", $source, $name . ': a custom layout');
	}

	pg_assert_same(2, substr_count($widget, ". \$_eo_access_line\n"), 'the widget, designed and plain');
	pg_assert_contains("\$d['access_account_line']", order_access_account_test_source('includes/fn/widgets_order_preview.php'), 'the order preview widget');

	pg_assert_same('', pg_order_access_checkout_line(0, false), 'no cart');
}

// Before paying, a visitor with an account is asked to sign in: an order made
// signed out joins only an account whose address was verified.
function test_order_access_checkout_line_asks_to_sign_in()
{
	$opened = h(lang('An account will be opened for the e-mail address you enter, so that you can reach what you buy.'));
	$folder = pg_order_access_checkout_line_html(true, false, '/login?send_to=%2Fcheckout&a=1');
	$membership = pg_order_access_checkout_line_html(false, true, '/login');

	pg_assert_contains('role="status"', $folder);
	pg_assert_contains($opened, $folder);
	pg_assert_contains('<a href="/login?send_to=%2Fcheckout&amp;a=1">', $folder, 'the way to sign in, back to the checkout');
	pg_assert_contains('<a href="/login">', $membership, 'a renewal too');
	pg_assert_same(false, strpos($membership, $opened), 'membership days alone open no account');
	pg_assert_same('', pg_order_access_checkout_line_html(false, false, '/login'), 'nothing of the kind in the cart');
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

// A signed-out renewal of a member whose address was never proven: the days
// reach the contact made at checkout, so the order waits like a folder does.
function test_order_access_membership_waits()
{
	$sells = array(array('membership_renewal' => '365', 'quantity' => '2'), array('membership_renewal' => '0', 'quantity' => '1'));

	pg_assert_same(2, pg_order_access_membership_units($sells));
	pg_assert_same(0, pg_order_access_membership_units(array(array('membership_renewal' => '365', 'quantity' => 0))), 'refunded in full');
	pg_assert_same(true, pg_order_access_waits('', $sells), 'a guest order');
	pg_assert_same(false, pg_order_access_waits('17', $sells), 'an account got it');

	$bought = array('member_id' => 'NEW', 'expiration_date' => '2027-12-23');

	pg_assert_same(true, pg_order_access_membership_missing($bought, null), 'the account has no contact');
	pg_assert_same(true, pg_order_access_membership_missing($bought, array('member_id' => '', 'expiration_date' => '0000-00-00')), 'no membership');
	pg_assert_same(true, pg_order_access_membership_missing($bought, array('member_id' => 'OLD', 'expiration_date' => '2027-01-06')), 'ends sooner');
	pg_assert_same(false, pg_order_access_membership_missing($bought, array('member_id' => 'OLD', 'expiration_date' => '2027-12-23')), 'staff gave it');
	pg_assert_same(false, pg_order_access_membership_missing($bought, array('member_id' => 'OLD', 'expiration_date' => '0000-00-00')), 'a lifetime');
	pg_assert_same(true, pg_order_access_membership_missing(array('member_id' => 'NEW', 'expiration_date' => '0000-00-00'), $bought), 'a lifetime bought');
	pg_assert_same(false, pg_order_access_membership_missing(array('member_id' => '', 'expiration_date' => ''), null), 'the order gave none');
}

// A right the account had before counts only when it lasts as long as what
// the order sold: one that ended is the reason the customer bought again.
function test_order_access_folder_given_until()
{
	$line = function ($folder, $days, $quantity) {
		return array('grant_private_access' => '1', 'private_folder' => $folder, 'private_days' => $days, 'quantity' => $quantity);
	};

	$sold = pg_order_access_sold_until(array($line('7', '90', 1), $line('7', '30', 2), $line('8', '0', 1), $line('8', '30', 1), $line('9', '30', 0)), '2026-01-01');

	pg_assert_same(array(7 => '2026-05-31', 8 => '9999-12-31'), $sold, 'days add up, a line without an end never ends, a refunded one sells nothing');

	$row = function ($rights, $end) {
		return array('aclfolder_rights' => $rights, 'expiration_date' => $end);
	};

	pg_assert_same(false, pg_order_access_folder_given(array(), '2026-05-31'), 'no right');
	pg_assert_same(false, pg_order_access_folder_given(array($row('1', '2025-12-01')), '2026-05-31'), 'ended before the order');
	pg_assert_same(false, pg_order_access_folder_given(array($row('0', '0000-00-00')), '2026-05-31'), 'taken away');
	pg_assert_same(true, pg_order_access_folder_given(array($row('1', '2025-12-01'), $row('1', '2026-05-31')), '2026-05-31'), 'staff gave it');
	pg_assert_same(true, pg_order_access_folder_given(array($row('1', '0000-00-00')), '9999-12-31'), 'never ends');
	pg_assert_same(true, pg_order_access_folder_given(array($row('2', '0000-00-00')), '9999-12-31'), 'edits the folder');
	pg_assert_same(false, pg_order_access_folder_given(array($row('1', '2027-01-01')), '9999-12-31'), 'ends, the order sold it for good');
}

// The order screen says each thing that waits in its own words.
function test_order_access_membership_waiting_html()
{
	$membership = pg_order_access_waiting_html(array('folders' => array(), 'membership' => true, 'reason' => 'unproven', 'user_id' => 17));
	$both = pg_order_access_waiting_html(array('folders' => array(7 => 'Course'), 'membership' => true, 'reason' => 'unproven', 'user_id' => 17));

	pg_assert_contains(h(lang('Membership waits')), $membership);
	pg_assert_same(false, strpos($membership, h(lang('Folder access waits'))), 'no folder');
	pg_assert_same(2, substr_count($both, 'role="alert"'));
}

// A signed-in customer reads which products would give nothing new.
function test_order_access_held()
{
	$line = function ($id, $folder, $days) {
		return array('product_id' => $id, 'quantity' => '1', 'short_description' => 'P' . $id, 'grant_private_access' => ($folder > 0) ? '1' : '0', 'private_folder' => $folder, 'membership_renewal' => $days);
	};

	pg_assert_same(array(), pg_order_access_held_names(array($line(1, 7, 0)), array(), false), 'not held, or held until a date');
	pg_assert_same(array('P1'), pg_order_access_held_names(array($line(1, 7, 0), $line(1, 7, 0), $line(2, 8, 0)), array('7'), false), 'held without an end, named once');
	pg_assert_same(array(), pg_order_access_held_names(array($line(3, 0, 365)), array('7'), false), 'a membership with an end');
	pg_assert_same(array('P3'), pg_order_access_held_names(array($line(3, 0, 365)), array(), true), 'a lifetime member');
	pg_assert_same(array(), pg_order_access_held_names(array($line(4, 7, 365)), array('7'), false), 'the days are new');
	pg_assert_same(array(), pg_order_access_held_names(array($line(5, 0, 0)), array('7'), true), 'sells neither');

	pg_assert_same('', pg_order_access_checkout_line_html(false, false, '', array()));
	pg_assert_contains('A &lt;b&gt;, B', pg_order_access_checkout_line_html(false, false, '', array('A <b>', 'B')));
}

// Access to a folder without an end opens every folder in it, so a product
// that grants one of those gives nothing new either.
function test_order_access_held_through_a_folder_above()
{
	$run = function ($held) {
		$output = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_access_held_run.php') . ' ' . (int) $held . ' 2>&1', $output);

		return implode("\n", $output);
	};

	pg_assert_same('["Issue 12"]', $run(7), 'the folder itself');
	pg_assert_same('["Issue 12"]', $run(5), 'the folder above it');
	pg_assert_same('["Issue 12"]', $run(1), 'the top folder');
	pg_assert_same('[]', $run(8), 'a folder beside it');
	pg_assert_same('[]', $run(0), 'nothing without an end');
}

// A closed page says since when, and leads to the order that sold it.
function test_order_access_ended_html()
{
	$date = prepare_form_data_for_output('2026-11-30', 'date', false);

	$folder = pg_order_access_ended_html('2026-11-30', '1002', '/view-order?id=4&a=1');
	pg_assert_contains($date, $folder);
	pg_assert_contains('<a class="pg-error-link" href="/view-order?id=4&amp;a=1">', $folder, 'the link a designed error page keeps');
	pg_assert_contains('1002', $folder);

	pg_assert_same(h(lang('Your access to this page has ended.')), pg_order_access_ended_html('0000-00-00', '', ''), 'no date, no order: no empty link');
}

// My Account lists the bought access with its last day, still open that day.
function test_order_access_bought_rows()
{
	$row = function ($end) {
		return array('id' => '1', 'name' => 'Exam', 'expiration_date' => $end);
	};
	$date = prepare_form_data_for_output('2026-12-23', 'date', false);

	pg_assert_same(array(
		array('name' => 'Exam', 'until' => '', 'ended' => false),
		array('name' => 'Exam', 'until' => $date, 'ended' => false),
	), pg_order_access_bought_rows(array($row('0000-00-00'), $row('2026-12-23')), '2026-12-23'));
	pg_assert_same(true, pg_order_access_bought_rows(array($row('2026-12-23')), '2026-12-24')[0]['ended']);

	pg_assert_same(lang('No end date'), pg_order_access_bought_until(array('until' => '', 'ended' => false)));
	pg_assert_same(lang(array('string' => 'Ended on {var:1}', 'vars' => array($date))), pg_order_access_bought_until(array('until' => $date, 'ended' => true)));
	pg_assert_same(lang(array('string' => 'Open until {var:1}', 'vars' => array($date))), pg_order_access_bought_until(array('until' => $date, 'ended' => false)));

	foreach (array('includes/templates/my_account.php', 'includes/templates/my_account_system.php', 'data/backups/english_default/layouts/971.php') as $template) {
		pg_assert_contains("<?=h(\$access['name'])?>", file_get_contents(__DIR__ . '/../pinegrap/' . $template), $template);
	}
}

// The receipt: one sentence in place of the messages of what waits, whatever
// the reason; the other products keep theirs. A cancelled order keeps none.
function test_order_access_receipt_texts()
{
	$line = function ($product_id, $folder, $days = '0') {
		return array('product_id' => $product_id, 'grant_private_access' => ($folder > 0) ? '1' : '0', 'private_folder' => $folder, 'membership_renewal' => $days);
	};

	$lines = array($line('3', '0'), $line('5', '7'), $line('6', '7'), $line('8', '9'), $line('4', '0', '365'), $line('5', '7'));
	$nothing = array('folders' => array(), 'membership' => false, 'reason' => '', 'user_id' => 0);
	$sentence = '<p>What you bought is not open yet. The shop has been told; write to them with your order number if it takes long.</p>';

	pg_assert_same(array(), pg_order_access_receipt_texts($lines, $nothing, false), 'nothing waits');

	foreach (array('unproven', 'none') as $reason) {
		pg_assert_same(array(5 => $sentence, 6 => ''), pg_order_access_receipt_texts($lines, array('folders' => array(7 => 'eBook'), 'reason' => $reason) + $nothing, false), 'the folder that waits, once');
	}

	pg_assert_same(array(4 => $sentence), pg_order_access_receipt_texts($lines, array('membership' => true) + $nothing, false), 'membership');
	pg_assert_same(array(3 => '<p>This order was cancelled.</p>', 5 => '', 6 => '', 8 => '', 4 => ''), pg_order_access_receipt_texts($lines, $nothing, true), 'cancelled');
}

// Access that has ended: its last day in place of "Download now", once a day.
function test_order_access_receipt_texts_ended()
{
	$line = function ($product_id, $folder) {
		return array('product_id' => $product_id, 'grant_private_access' => '1', 'private_folder' => $folder, 'membership_renewal' => '0');
	};

	$lines = array($line('3', '7'), $line('4', '7'), $line('5', '8'), $line('6', '9'));
	$nothing = array('folders' => array(), 'membership' => false, 'reason' => '', 'user_id' => 0);
	$sentence = function ($day) {
		return '<p>' . h(lang(array('string' => 'Your access to what you bought ended on {var:1}.', 'vars' => array(prepare_form_data_for_output($day, 'date', false))))) . '</p>';
	};

	pg_assert_same(
		array(3 => $sentence('2026-12-20'), 4 => '', 5 => $sentence('2026-11-02')),
		pg_order_access_receipt_texts($lines, $nothing, false, array(7 => '2026-12-20', 8 => '2026-11-02')));
	pg_assert_same('<p>This order was cancelled.</p>', pg_order_access_receipt_texts($lines, $nothing, true, array(7 => '2026-12-20'))[3], 'cancelled comes first');
	pg_assert_same('<p>' . h(lang('Your access to what you bought has ended.')) . '</p>', pg_order_access_receipt_texts($lines, $nothing, false, array(7 => ''))[3], 'closed with its subscription, which keeps no day');
}

// Two editions with the same message print it once; one kept off the page
// does not take it from the others.
function test_order_access_receipt_texts_same_message()
{
	$line = function ($product_id, $message, $folder = '0') {
		return array('product_id' => $product_id, 'grant_private_access' => ($folder > 0) ? '1' : '0', 'private_folder' => $folder, 'membership_renewal' => '0', 'order_receipt_message' => $message);
	};
	$nothing = array('folders' => array(), 'membership' => false, 'reason' => '', 'user_id' => 0);

	pg_assert_same(
		array(4 => ''),
		pg_order_access_receipt_texts(array($line('3', '<p>Download</p>'), $line('3', '<p>Download</p>'), $line('4', "<p>Download</p>\n"), $line('5', '<p>Other</p>'), $line('6', ''), $line('7', '')), $nothing, false));

	$texts = pg_order_access_receipt_texts(array($line('3', '<p>Download</p>', '7'), $line('4', '<p>Download</p>')), array('folders' => array(7 => 'eBook')) + $nothing, false);
	pg_assert_same(array(3), array_keys($texts), 'the open one keeps its message');
}

// The receipt e-mail is made before the order gives its access: a row that
// ended before the order's own day is an earlier purchase's.
function test_order_access_receipt_ended_day()
{
	$order = strtotime('2026-06-10 12:00:00');

	pg_assert_same(true, pg_order_access_ended_since('2026-06-10', $order), 'the day of the order');
	pg_assert_same(true, pg_order_access_ended_since('2027-06-10', $order));
	pg_assert_same(false, pg_order_access_ended_since('2026-06-09', $order), 'bought again after it ended');
	pg_assert_same(false, pg_order_access_ended_since('0000-00-00', $order));
	pg_assert_same(false, pg_order_access_ended_since(null, $order));
}

// All the places a buyer reads the messages ask the same function.
function test_order_access_receipt_places()
{
	foreach (array('get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $path => $places) {
		pg_assert_same($places, substr_count(order_access_account_test_source($path), 'pg_order_access_receipt_messages($order_id)'), $path);
	}
}

// "Start here" is not what a refunded course says on its order.
function test_order_access_refunded_product_says_so()
{
	$line = function ($product, $quantity, $folder, $days = 0) {
		return array('product_id' => $product, 'quantity' => $quantity, 'grant_private_access' => ($folder > 0) ? '1' : '0', 'private_folder' => $folder, 'membership_renewal' => $days, 'order_receipt_message' => '<p>Start here</p>');
	};

	$lines = array($line('1', 0, '7'), $line('2', 1, '8'), $line('3', 0, '9'), $line('3', 1, '9'), $line('4', 0, '0', '30'), $line('5', 0, '0'));
	$refunded = pg_order_access_refunded_products($lines);

	pg_assert_same(array(1 => true, 4 => true), $refunded, 'no unit left on any line; goods without access say what they said');

	$texts = pg_order_access_receipt_texts($lines, array(), false, array(7 => '2026-05-31'), $refunded);

	pg_assert_contains(h(lang('The access you bought was refunded.')), $texts[1]);
	pg_assert_same('', $texts[4], 'said once');
	pg_assert_same(false, isset($texts[2]), 'the course that is kept');
	pg_assert_contains(h(lang('This order was cancelled.')), pg_order_access_receipt_texts($lines, array(), true, array(), $refunded)[1]);
}

// Purchased Access lists what is still bought: the extra month that was
// refunded is not, though the course it belongs to keeps the folder open.
function test_order_access_bought_leaves_refunded_lines_out()
{
	$line = function ($order, $item, $quantity) {
		return array('order_id' => (string) $order, 'order_item_id' => (string) $item, 'line_id' => (string) $item, 'quantity' => (string) $quantity);
	};

	$kept = pg_order_access_lines_kept(
		array($line(1, 10, 1), $line(2, 20, 1), $line(2, 21, 2), $line(3, 30, 1)),
		array(1 => array(), 2 => array(20 => 1, 21 => 1)));

	pg_assert_same(array('10', '21', '30'), array_column($kept, 'line_id'));
}
