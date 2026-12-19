<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the commission lists' bug hunt fixed
 * (includes/fn/commission_list.php, edit_commission.php): an amount under
 * one unit found by the search, the status save announcing a move once when
 * two saves meet, Edit Commission naming the affiliate the list names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');

// A stored 50 (0.50) was searched as '%050%' and never found.
function test_commission_list_amount_term_drops_leading_zeros()
{
	pg_assert_same('50', pg_commission_list_amount_term('0,50'));
	pg_assert_same('50', pg_commission_list_amount_term('0.50'));
	pg_assert_same('5', pg_commission_list_amount_term('0,05'));
	pg_assert_same('0', pg_commission_list_amount_term('0'));
	pg_assert_same('0', pg_commission_list_amount_term('0,00'));
	pg_assert_same('1250', pg_commission_list_amount_term('12,50'));
	pg_assert_same('1250', pg_commission_list_amount_term('12.50'));
	pg_assert_same('125000', pg_commission_list_amount_term('1.250,00'));
	pg_assert_same('', pg_commission_list_amount_term('-5'));
	pg_assert_same('', pg_commission_list_amount_term('abc'));
}

// Two saves of the same commission read the old status, and both announced
// commission.status_changed: the write is guarded on the status it read and
// announces only when it moved the row.
function test_commission_status_save_announces_once()
{
	$function = new ReflectionFunction('pg_commission_status_save');
	$lines = file($function->getFileName());
	$body = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	pg_assert_contains('WHERE id = ? AND status = ?', $body, 'the write is guarded on the status read');
	pg_assert_contains('mysqli_affected_rows', $body, 'the event follows the row the write moved');
}

// "0,5" was read as 5 minor units: a last part of one digit after a
// separator is a decimal and stands for tens of minor units.
function test_commission_list_amount_term_pads_one_decimal()
{
	pg_assert_same('50', pg_commission_list_amount_term('0,5'));
	pg_assert_same('50', pg_commission_list_amount_term('00,5'));
	pg_assert_same('50', pg_commission_list_amount_term('0.5'));
	pg_assert_same('1250', pg_commission_list_amount_term('12.5'));
	pg_assert_same('1250', pg_commission_list_amount_term('12,5'));
	pg_assert_same('123450', pg_commission_list_amount_term('1.234,5'));
	pg_assert_same('0', pg_commission_list_amount_term('0,0'));
	pg_assert_same('1250', pg_commission_list_amount_term('12,50'));
	pg_assert_same('123456', pg_commission_list_amount_term('1.234,56'));
	pg_assert_same('123456', pg_commission_list_amount_term('1,234.56'));
	pg_assert_same('12', pg_commission_list_amount_term('12'), 'a whole number keeps its digits');
}

// A body of pg_commission_status_save() as text, for the checks that need a
// database to run for real.
function commission_list_hunt_status_save_body()
{
	$function = new ReflectionFunction('pg_commission_status_save');
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// A save that lost three races answered "Query failed." on the screen and
// 500 on the API: it names the reason, and both callers answer it.
function test_commission_status_save_names_a_lost_race()
{
	$function = new ReflectionFunction('pg_commission_status_save');
	$params = $function->getParameters();

	pg_assert_same(4, count($params), 'the reason comes out through a fourth parameter');
	pg_assert_true($params[3]->isPassedByReference(), 'the reason is written into the caller\'s variable');

	$body = commission_list_hunt_status_save_body();

	foreach (array("'changed'", "'not_found'", "'referral'", "'query'", "'status'") as $reason) {
		pg_assert_contains($reason, $body, 'reason ' . $reason);
	}

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/edit_commission.php');
	pg_assert_contains("=== 'changed'", $screen, 'the screen tells a lost race apart');
	pg_assert_contains("lang('This record changed meanwhile; reload it and try again.')", $screen);

	$api = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/commissions.php');
	pg_assert_contains("api_fail(409, 'commission_changed'", $api, 'the API answers 409');
}

// Two quick moves queued their events out of order: the row is locked from
// the read until the event is queued, so the queue numbers follow the moves.
function test_commission_status_save_queues_in_move_order()
{
	$body = commission_list_hunt_status_save_body();

	pg_assert_contains('START TRANSACTION', $body);
	pg_assert_contains('FOR UPDATE', $body, 'the read locks the row');

	$announce = strpos($body, "pg_announce('commission.status_changed'");
	pg_assert_true($announce !== false, 'the move is announced');
	pg_assert_true(strpos($body, 'COMMIT', (int) $announce) !== false, 'the event is queued before the commit');
}

// Edit Commission's Summary named any contact holding the code; the list
// names the oldest (pg_commission_affiliate_join()).
function test_edit_commission_joins_one_contact_per_code()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_commission.php');

	pg_assert_contains("pg_commission_affiliate_join('commissions.affiliate_code')", $source);
	pg_assert_false(strpos($source, 'LEFT JOIN contacts ON commissions.affiliate_code = contacts.affiliate_code') !== false, 'no plain join on the code');
}
