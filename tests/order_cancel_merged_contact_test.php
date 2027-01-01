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
		'line'    => array('member_id' => 'M-2', 'merged_ids' => '2', 'merged_orders' => array('2' => array('5')), 'membership_from' => '30'),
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

// A merge in which the membership of the contact that stays is the one that
// goes drops the days its own sales gave.
function test_order_cancel_merged_contact_days_dropped_from_the_contact_that_stays()
{
	$run = order_cancel_merged_contact_run();

	if ($run === null) {
		return;
	}

	foreach (array('own', 'own_site', 'brought') as $sale) {
		pg_assert_same(array('none', 200, 200), $run['dropped'][$sale], $sale . ': the box, the cancel and the restore leave the other membership');
	}

	pg_assert_same(170, $run['dropped']['beside'], 'a later sale goes back whole');
	pg_assert_same(array(170, 140), $run['dropped']['after'], 'what was sold or opened after the merge goes back');
}

function test_order_cancel_merged_contact_an_order_cancelled_before_the_merge()
{
	$run = order_cancel_merged_contact_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(90, 120, 90), $run['cancelled_then']['moved'], 'the restore gives its days, a cancel takes them');
	pg_assert_same(array(120, 150, 120), $run['cancelled_then']['own']);
	pg_assert_same('6', $run['cancelled_then']['line']['cancelled_orders'] ?? '', 'the line names it');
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

// The counter sale's own line says whom it gave its points and folder to; its
// membership days went to the contact.
function test_order_cancel_counter_sale_by_its_own_line()
{
	order_cancel_merged_contact_same(array(
		'given_line'           => array('action' => 'rights_given', 'entity_type' => 'order', 'entity_id' => '6', 'label' => '106', 'after_json' => '{"rights_user_id":"0"}'),
		'given_nobody'         => array(array(0, 'update', true), array(500, 100, 60), array(500, 100, 90)),
		'given_nobody_refund'  => array(500, 100, 60),
		'given_account'        => array(array(1, 'update', true), array(400, 70, 60), array(500, 100, 90)),
		'given_account_refund' => array(400, 70, 60),
	));
}

function test_order_cancel_counter_sale_account_changed_since()
{
	order_cancel_merged_contact_same(array(
		'given_other'   => array(array(500, 100, 60), array(50, 20), array(500, 100, 90), array(150, 50)),
		'given_other_refund' => array(array(500, 100, 60), array(50, 20)),
		'given_deleted' => 0,
	));
}

function test_order_cancel_counter_sale_line_opened_later()
{
	order_cancel_merged_contact_same(array(
		'given_opened'        => array(500, 70, 60),
		'given_opened_unsaid' => array(500, 70, 60),
		'given_paid'          => array(60),
	));
}

function test_order_cancel_counter_sale_holds_nothing_open_it_did_not_give()
{
	order_cancel_merged_contact_same(array(
		'given_courses' => array(array('9'), array()),
		'given_beside'  => array(400, 70, 90),
	));
}

function test_order_cancel_counter_sale_merged_after_it()
{
	order_cancel_merged_contact_same(array(
		'given_merged'         => array(array(500, 100, 90), array(500, 100, 90)),
		'given_merged_account' => array(array(400, 70, 90), array(500, 100, 90)),
	));
}

function test_order_rights_given_lines_of_the_trail()
{
	pg_assert_same(array('user_id' => null, 'lines' => array()), pg_order_rights_given_read(array()), 'no line');
	pg_assert_same(array('user_id' => null, 'lines' => array(3 => 7)), pg_order_rights_given_read(array('{"rights_user_id":"7","rights_lines":"3"}')), 'the sale\'s own line is gone');
	pg_assert_same(array('user_id' => 0, 'lines' => array(3 => 7, 4 => 7)), pg_order_rights_given_read(array('{"rights_user_id":"0"}', 'broken', '{"rights_user_id":"7","rights_lines":"3,4"}')));
	pg_assert_same(array('user_id' => 5, 'lines' => array()), pg_order_rights_given_read(array('{"rights_user_id":"0"}', '{"rights_user_id":"7","rights_lines":"3"}', '{"rights_user_id":5}')), 'a later sale of the number');

	$given = array('user_id' => 0, 'lines' => array(3 => 7));
	pg_assert_same(7, pg_order_line_given_user_id(array('order_item_id' => '3', 'access_from' => '2027-01-05'), $given));
	pg_assert_same(0, pg_order_line_given_user_id(array('order_item_id' => '4', 'access_from' => null), $given));
	pg_assert_same(null, pg_order_line_given_user_id(array('order_item_id' => '5', 'access_from' => '2027-01-05'), $given), 'opened later, not written down');
}

function test_order_rights_given_sql_and_which_sales_write()
{
	pg_assert_same('', pg_order_rights_given_out_sql(array(4 => array('user_id' => null, 'lines' => array())), "'7'"));
	pg_assert_same(" AND NOT ((orders.id IN (5, 8))) AND NOT ((orders.id IN (6)) AND ('7' NOT IN (7, 9)))", pg_order_rights_given_out_sql(array(
		5 => array('user_id' => 0, 'lines' => array()),
		6 => array('user_id' => 9, 'lines' => array(3 => 7)),
		8 => array('user_id' => 0, 'lines' => array()),
	), "'7'"));
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	pg_assert_same(false, pg_local_order_gives_rights(array(array('grant_private_access' => '0', 'private_folder' => '20')), 0));
	pg_assert_same(false, pg_local_order_gives_rights(array(array('grant_private_access' => '1', 'private_folder' => '0')), 0), 'a start page alone');
	pg_assert_same(true, pg_local_order_gives_rights(array(array('grant_private_access' => '1', 'private_folder' => '20')), 0));
	pg_assert_same(true, pg_local_order_gives_rights(array(), 5));
}

// The member number and the dates come from different contacts: the days go
// back to the membership whose dates stayed, and the number does not move.
function test_order_cancel_merged_contact_number_of_one_dates_of_the_other()
{
	$run = order_cancel_merged_contact_run();

	if ($run === null) {
		return;
	}

	foreach (array('card_kept', 'renewal_kept', 'renewal_kept_site', 'three') as $story) {
		pg_assert_same(array('update', array(365, 'M103'), array(335, 'M103'), array(365, 'M103'), array(335, 'M103')), $run['card'][$story], $story . ': merged, cancelled, restored, refunded');
	}

	pg_assert_same(array('none', array(365, 'M103'), array(365, 'M103'), array(365, 'M103'), array(365, 'M103')), $run['card']['old_order'], 'an order of the card, whose days fell away');
}

function test_order_cancel_merged_contact_an_older_line_is_read_as_before()
{
	pg_assert_same(array(true, true, false), array_map(function ($after) {
		return pg_contact_merge_membership_read(array('id' => 1, 'entity_id' => 30, 'created_at' => 1), $after)['dropped'];
	}, array(array('member_id' => 'M9'), array('expiration_date' => '2027-05-01'), array('merged_ids' => '2'))));
	pg_assert_same(array(false, true), array_map(function ($after) {
		return pg_contact_merge_membership_read(array('id' => 1, 'entity_id' => 30, 'created_at' => 1), $after)['dropped'];
	}, array(array('member_id' => 'M9', 'membership_from' => '30'), array('membership_from' => 2))));
}

// Merged twice: how old a number is, is told by the contact it came from.
function test_contact_merge_number_from_an_earlier_merge()
{
	$run = order_cancel_merged_contact_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'brought'      => 3,
		'twice'        => 3,
		'own'          => 7,
		'typed_since'  => 7,
		'newer'        => 9,
		'no_trail'     => 7,
		'groups'       => array(3, null),
		'one_number'   => null,
	), $run['number_from']);
}

function test_order_cancel_merged_contact_whose_membership_stayed()
{
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('merged_ids' => '2'), null, 2), 'the line names no membership');
	pg_assert_same(true, pg_contact_merged_membership_stayed(array('expiration_date' => '2027-05-01'), null, 2));
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('expiration_date' => '2027-05-01'), array(), 2), 'its card is not in the trail');
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('member_id' => 'A', 'expiration_date' => '2027-05-01'), array('member_id' => 'B', 'expiration_date' => '2027-05-01'), 2));
	pg_assert_same(true, pg_contact_merged_membership_stayed(array('member_id' => 'A'), array('member_id' => 'A', 'expiration_date' => '2027-05-01'), 2));
	pg_assert_same(true, pg_contact_merged_membership_stayed(array('membership_from' => 2), array(), 2), 'the line names it, no column changed');
	pg_assert_same(false, pg_contact_merged_membership_stayed(array('membership_from' => 3, 'member_id' => 'A', 'expiration_date' => '2027-05-01'), null, 2), 'its number stayed, its dates did not');
}

function test_order_cancel_merged_contact_a_line_opened_after_the_merge()
{
	pg_assert_same(false, pg_order_merged_line_opened_after(array('access_from' => null), '2027-01-01'));
	pg_assert_same(false, pg_order_merged_line_opened_after(array('access_from' => '2027-01-01'), '2027-01-01'));
	pg_assert_same(true, pg_order_merged_line_opened_after(array('access_from' => '2027-01-02'), '2027-01-01'));
	pg_assert_same(false, pg_order_merged_line_opened_after(array('access_from' => PG_ACCESS_WAITS_PAYMENT), '2027-01-01'), 'still waiting');
}

// A process that loads each file as the order's screen does: a function named
// in a call is looked for before its arguments run, which load its file.
function test_order_rights_given_is_loaded_by_its_callers()
{
	foreach (array('order_refund_rights', 'contact_merged_orders') as $module) {
		$code = "define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . "); require PG_FUNCTIONS_DIR . '/includes/fn/" . $module . ".php'; echo function_exists('pg_order_lines_by_account') ? 'yes' : 'no';";
		pg_assert_same('yes', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1')), $module);
	}
}
