<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products' own receipt messages in the Order View widget
 * (includes/fn/widgets_order_told.php), where the link to a bought download
 * stands: on a designed order page and in the e-mail drawn from it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

// The function in a namespace of its own, where db_items() gives the rows.
function _order_told_messages(array $rows, array $access = array())
{
	static $made = false;

	if (!$made) {
		$made = true;
		eval('namespace PgTestToldMessages; function db_items($query) { return $GLOBALS["order_told_rows"]; } '
			. pg_test_function_source('pg_order_view_told_messages'));
	}

	$GLOBALS['order_told_rows'] = $rows;

	return \PgTestToldMessages\pg_order_view_told_messages(7, $access);
}

function test_order_told_messages_of_what_was_bought()
{
	$a4 = array('product_id' => '21', 'order_receipt_message' => '<p><a href="{path}dress-a4.pdf">A4</a></p>');
	$letter = array('product_id' => '22', 'order_receipt_message' => ' <p>Letter</p> ');
	$same = array('product_id' => '23', 'order_receipt_message' => '<p>Letter</p>');
	$empty = array('product_id' => '29', 'order_receipt_message' => '<p />');

	pg_assert_same(array($a4['order_receipt_message'], '<p>Letter</p>'), _order_told_messages(array($a4, $letter, $same, $a4, $empty)), 'each message once, an empty one never');
	pg_assert_same(array('<p>Letter</p>'), _order_told_messages(array($a4, $letter), array(21 => '<p>Opens when your payment arrives</p>')), 'no link before it opens');
	pg_assert_same(array(), _order_told_messages(array($a4), array(21 => '')), 'nor for one returned');
}

function test_order_told_messages_stand_above_the_order()
{
	$told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => '', 'no_renewal' => '', 'members' => array(), 'bookings' => array(), 'return_url' => '');
	$link = '<p><a href="{path}dress-a4.pdf">A4</a></p>';

	pg_assert_same('<div class="pg-order-message" style="margin-bottom: 15px">' . $link . '</div>', pg_order_view_told_html($told + array('messages' => array($link)), '{}'), 'the HTML as the shop wrote it');
	pg_assert_same('', pg_order_view_told_html($told + array('messages' => array()), '{}'), 'nothing said');

	$both = pg_order_view_told_html(array('waiting' => 'Course: opens later') + $told + array('messages' => array($link)), '{}');
	pg_assert_true(strpos($both, 'Course: opens later') < strpos($both, 'dress-a4.pdf'), 'beside a purchase that waits');
}

function test_order_told_messages_only_for_an_order_that_stands()
{
	$source = pg_test_function_source('pg_order_view_told');

	pg_assert_contains("(string) \$order['status'] !== 'cancelled'", $source);
	pg_assert_contains("((string) \$order['status'] === 'incomplete') ? array() : pg_order_view_told_messages(\$order_id, \$access)", $source);
}
