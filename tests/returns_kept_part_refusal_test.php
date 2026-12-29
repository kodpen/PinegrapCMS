<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refusal of a return of a set that came back while the buyer
 * kept one of its parts (includes/fn/return_sent.php, returns.php): the set
 * is used up, and the sentence says so to staff and to the buyer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/returns_only_sent_test.php');

const RETURNS_KEPT_PART_STAFF = 'The buyer kept a part of this set when it came back. The set counts as returned, so that part cannot be returned later, but you can refund it by hand.';
const RETURNS_KEPT_PART_BUYER = 'You kept a part of this set when you returned it. The set counts as returned, so that part cannot be returned here. Please contact the shop.';

function test_returns_kept_part_staff_read_why()
{
	pg_assert_same(array(false, 'Lid: at most 0 can be returned. ' . RETURNS_KEPT_PART_STAFF, 4, 'lines'), returns_only_sent_test_run('kept_staff'));
	pg_assert_same(array(false, 'Lid: at most 0 can be returned. ' . RETURNS_KEPT_PART_STAFF, 4, 'lines'), returns_only_sent_test_run('kept_api'), 'an app for the shop: the code stays');
}

function test_returns_kept_part_buyer_is_sent_to_the_shop()
{
	pg_assert_same(array(false, 'Lid: at most 0 can be returned. ' . RETURNS_KEPT_PART_BUYER, 4, 'lines'), returns_only_sent_test_run('kept_buyer'));
	pg_assert_same(RETURNS_KEPT_PART_BUYER, substr(returns_only_sent_test_run('kept_app')[1], -strlen(RETURNS_KEPT_PART_BUYER)), 'an app held to the customer\'s rules');
	pg_assert_same('Lid: at most 1 can be returned. So far 3 of 4 were sent. ' . RETURNS_KEPT_PART_BUYER, returns_only_sent_test_run('kept_limited')[1], 'some not sent yet');
}

function test_returns_kept_part_other_lines_keep_their_sentence()
{
	$plain = array(false, 'Lid: at most 0 can be returned.', 4, 'lines');

	pg_assert_same($plain, returns_only_sent_test_run('kept_none'), 'nobody kept a part of the set');
	pg_assert_same($plain, returns_only_sent_test_run('kept_no_set'), 'no set');
	pg_assert_same('Box: at most 0 can be returned.', returns_only_sent_test_run('kept_other_line')[1], 'a kept part of another line');
	pg_assert_same($plain, returns_only_sent_test_run('kept_given_back'), 'the return with the kept part holds nothing any more');
}

function test_returns_kept_part_is_read_once_an_order()
{
	pg_assert_same(array(0, 1), returns_only_sent_test_run('kept_reads'), 'not asked without a held line, once with two');
}

function test_returns_kept_part_nothing_left_on_the_order()
{
	pg_assert_same('Set: ' . RETURNS_KEPT_PART_STAFF, pg_return_kept_part_names(array(
		array('name' => 'Set', 'returnable' => 0, 'kept_part' => 'staff'),
		array('name' => 'Two sets', 'returnable' => 1, 'kept_part' => 'staff'),
		array('name' => 'Cup', 'returnable' => 0, 'kept_part' => ''),
		array('name' => 'Old', 'returnable' => 0),
	)), 'a set with one left has its box');
	pg_assert_same('', pg_return_kept_part_names(array()));
}

// The return form of both order pages, where the set stands beside other goods.
function test_returns_kept_part_in_the_buyers_form()
{
	$line = returns_only_sent_test_line(array('quantity' => 1, 'sent' => 1, 'held' => 1, 'kept_part' => 'buyer'));
	$short = 'You kept a part of this set. Please contact the shop about it.';

	pg_assert_same($short, pg_return_none_text($line));
	pg_assert_same($short, pg_sw_order_return_item_none($line));
	pg_assert_same('Already in a return', pg_return_none_text(array('kept_part' => '') + $line));
	pg_assert_contains("'kept_part' => 0", pg_test_function_source('pg_return_customer_view'), 'the form is handed it');
}
