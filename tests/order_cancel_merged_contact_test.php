<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rights of an order that came to its customer with a contact
 * merge (includes/fn/contact_merged_orders.php): a cancel, a refund and a
 * restore take back and give again only what the sale gave the customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');

// Each story as array(points, days left of the folder, days left of the
// membership); null without SQLite.
function order_cancel_merged_contact_run()
{
	static $run = null;

	if ($run === null) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_merged_contact_run.php') . ' 2>&1', $lines);
		$text = implode("\n", $lines);

		if (strpos($text, '{"skipped":true}') !== false) {
			$run = false;
		} else {
			$parts = explode('@@RESULT@@', $text);
			$run = json_decode(end($parts), true);

			if ((count($parts) !== 2) || !is_array($run) || (trim($parts[0]) !== '')) {
				$run = null;
				throw new Exception('The helper failed: ' . $text);
			}
		}
	}

	return $run ?: null;
}

function order_cancel_merged_contact_same(array $expected)
{
	$run = order_cancel_merged_contact_run();

	if ($run === null) {
		return;
	}

	foreach ($expected as $story => $held) {
		pg_assert_same($held, $run[$story], $story);
	}
}

function test_order_cancel_merged_contact_takes_nothing_the_sale_did_not_give()
{
	order_cancel_merged_contact_same(array(
		'line'    => array('merged_ids' => '2', 'merged_orders' => array('2' => array('5'))),
		'box'     => array(0, 'none', false),
		'cancel'  => array(500, 100, 90),
		'restore' => array(500, 100, 90),
		'refund'  => array(500, 100, 90),
		'guest'   => array(array(500, 100, 90), array(500, 100, 90)),
	));
}

function test_order_cancel_merged_contact_days_of_the_membership_that_joined()
{
	order_cancel_merged_contact_same(array(
		'joins_box'     => array(0, 'update', true),
		'joins_cancel'  => array(500, 100, 90),
		'joins_restore' => array(500, 100, 120),
		'joins_refund'  => array(500, 100, 90),
		'chain_kept'    => array(500, 100, 90),
		'chain_lost'    => array(500, 100, 200),
		'three_own'     => array(500, 100, 90),
		'three_other'   => array(500, 100, 200),
	));
}

function test_order_cancel_merged_contact_what_was_given_goes_back()
{
	order_cancel_merged_contact_same(array(
		'account'         => array(400, 70, 60),
		'cart'            => array(400, 70, 60),
		'opened_later'    => array(500, 70, 60),
		'opened_that_day' => array(500, 100, 90),
	));
}

function test_order_cancel_merged_contact_holds_nothing_open_for_another_order()
{
	order_cancel_merged_contact_same(array(
		'beside'       => array(400, 70, 60),
		'joins_beside' => array(400, 70, 120),
		'courses'      => array(array(), array(), array('5')),
	));
}

function test_order_cancel_merged_contact_a_merge_nobody_wrote_down_is_as_before()
{
	order_cancel_merged_contact_same(array(
		'older'    => array(400, 70, 60),
		'no_trail' => array(400, 70, 60),
	));
}

function test_order_cancel_merged_contact_whose_membership_stayed()
{
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('merged_ids' => '2'), null), 'the line names no membership');
	pg_assert_same(true, pg_contact_merged_membership_stayed(array('expiration_date' => '2027-05-01'), null));
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('expiration_date' => '2027-05-01'), array()), 'its card is not in the trail');
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('member_id' => 'A', 'expiration_date' => '2027-05-01'), array('member_id' => 'B', 'expiration_date' => '2027-05-01')));
	pg_assert_same(true, pg_contact_merged_membership_stayed(array('member_id' => 'A'), array('member_id' => 'A', 'expiration_date' => '2027-05-01')));
}

function test_order_cancel_merged_contact_a_line_opened_after_the_merge()
{
	pg_assert_same(false, pg_order_merged_line_opened_after(array('access_from' => null), '2027-01-01'));
	pg_assert_same(false, pg_order_merged_line_opened_after(array('access_from' => '2027-01-01'), '2027-01-01'));
	pg_assert_same(true, pg_order_merged_line_opened_after(array('access_from' => '2027-01-02'), '2027-01-01'));
	pg_assert_same(false, pg_order_merged_line_opened_after(array('access_from' => PG_ACCESS_WAITS_PAYMENT), '2027-01-01'), 'still waiting');
}
