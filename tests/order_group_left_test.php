<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact groups a buyer is still in after a cancel or a
 * payment taken back (includes/fn/order_group_left.php): when the order's
 * screen names one, who gets the button and what pressing it does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _order_group_left_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_group_left_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_order_group_left_named()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_group_left_run();

	pg_assert_same(array('1 Club & Co', '1 Course'), $run['two products two groups'], 'each group once, none filled by rules');

	foreach (array('taken back', 'counter receipt undone', 'cancelled, opened', 'gift card line, group at once') as $story) {
		pg_assert_same(array('1 Course'), $run[$story], $story);
	}

	foreach (array('not in it', 'paid', 'never paid', 'another order', 'paid again', 'before the upgrade', 'cancelled, never joined', 'saved for later',
		'marketplace', 'group deleted', 'contact deleted', 'another contact', 'a line refunded') as $story) {
		pg_assert_same(array(), $run[$story], $story);
	}
}

function test_order_group_left_other_paid_order()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(array('none' => null, 'owed, cancelled, another group, another buyer' => null, 'returned' => null, 'paid' => '1007'), _order_group_left_run()['other']);
}

function test_order_group_left_button_and_press()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_group_left_run();
	$may = array('manager' => true, 'both groups' => true, 'last group' => false, 'other group' => false, 'no contacts' => false);

	pg_assert_same($may, $run['may']);
	pg_assert_same($may, $run['button'], 'the button follows the right');
	pg_assert_same(array('You may not take this contact out of this contact group.', 'The buyer is not in this contact group any more.', 2, array()), $run['refused']);
	pg_assert_contains('Club &amp; Co', $run['html']);
	pg_assert_contains('name="token"', $run['html']);
	pg_assert_contains('value="a&quot;b"', $run['html']);

	list($refusal, $left, $said, $again, $lines) = $run['out'];
	pg_assert_same('', $refusal);
	pg_assert_same(array('1 Club & Co'), $left, 'only the group asked for');
	pg_assert_same(array(
		array('members', 3, array(), array(70), 'Course'),
		'contact (Ann Lee) was taken out of the contact group (Course) on the screen of order #1001',
		array('update', 'order', 1, array('contact_group' => 'Course'), array('contact_group' => ''), '1001'),
	), $said);
	pg_assert_same(array('The buyer is not in this contact group any more.', 3), array($again, $lines), 'a second press writes nothing');
}

function test_order_group_left_notices()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$club = 'The buyer is still in the contact group Club &amp; Co, which a product of this order joins.';
	$course = 'The buyer is still in the contact group Course, which a product of this order joins.';

	pg_assert_same(array(array($club, $course), array('Order(s) #1001, #1002: ' . $club, 'Order(s) #1001: ' . $course), array()), _order_group_left_run()['told']);
}

// Each place that takes a payment back keeps that it did, and each screen
// that cancels tells.
function test_order_group_left_is_called()
{
	foreach (array(
		'includes/fn/order_status.php'      => array('pg_order_payment_taken_back_keep(', 1),
		'includes/erp/settlement.php'       => array('pg_order_payment_taken_back_keep(', 1),
		'view_order.php'                    => array('pg_order_group_left_tell(', 3),
		'cancel_order.php'                  => array('pg_order_group_left_tell(', 1),
		'edit_orders.php'                   => array('pg_order_group_left_tell(', 1),
		'erp_invoices.php'                  => array('pg_order_group_left_tell(', 1),
		'includes/workspace/changes.php'    => array('pg_order_group_left_notes(', 1),
	) as $file => $call) {
		pg_assert_same($call[1], substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $call[0]), $file);
	}
}
