<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the marketplace queue while the last pieces of a product sell on
 * several marketplaces at once (includes/api/outbound/sync.php): what each
 * one is told while another does not answer, answers late or refuses.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function marketplace_last_pieces_run($scenario)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/marketplace_queue_run.php') . ' ' . escapeshellarg($scenario) . ' 2>&1', $lines);
	$out = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($out), 'the scenario ran: ' . implode("\n", $lines));

	return $out;
}

// Asked first on every pass, it used up the job's time: the others kept the
// old stock, and their orders stayed out, until its tries ran out.
function test_marketplace_last_pieces_silent_marketplace_holds_up_nobody()
{
	$out = marketplace_last_pieces_run('silent_first');

	pg_assert_true(in_array('trendyol 1=1', $out['told'], true), 'told on the second pass');
	pg_assert_true(in_array('etsy 1=1', $out['told'], true), 'told on the second pass');
	pg_assert_true(in_array('trendyol', $out['asked'], true), 'its orders are read');
	pg_assert_true(in_array('etsy', $out['asked'], true), 'its orders are read');
}

// Six tries five minutes apart were used up in half an hour, and nothing sent
// the stock again until the product changed once more.
function test_marketplace_last_pieces_long_silence_does_not_lose_the_stock()
{
	$out = marketplace_last_pieces_run('silent_for_hours');

	pg_assert_same(array('n11 1=1'), $out['told'], 'told once, when it answers again');
	pg_assert_same('done', $out['queue'][0]['status']);
	pg_assert_true(count($out['tries']) <= 9, 'six tries, then one an hour: ' . implode(', ', $out['tries']));
	pg_assert_true($out['passes_until_told'] <= 2, 'as soon as it answers: ' . $out['passes_until_told']);
}

function test_marketplace_last_pieces_failed_sends_do_not_count_against_the_reading()
{
	$out = marketplace_last_pieces_run('sent_at_the_last_try');

	pg_assert_same('done', $out['queue'][0]['status']);
	pg_assert_same(array('n11 1=1'), $out['told']);
}

function test_marketplace_last_pieces_a_change_given_up_on_is_not_sent_over_a_newer_one()
{
	$out = marketplace_last_pieces_run('given_up_then_changed');

	pg_assert_same(array('n11 1=0'), $out['told']);
	pg_assert_same(array('failed', 'done'), array_column($out['queue'], 'status'));
}

// The refusal of a batch a newer one had replaced stopped the listing: the
// piece sold next was never taken off that marketplace.
function test_marketplace_last_pieces_late_refusal_of_an_older_batch_stops_nothing()
{
	$out = marketplace_last_pieces_run('older_batch_refused_late');

	pg_assert_same(array('n11 1=2', 'n11 1=1', 'n11 1=0'), $out['told']);
	pg_assert_same('active', $out['map'][0]['status']);
	pg_assert_same('', $out['map'][0]['last_error']);
}

function test_marketplace_last_pieces_a_refused_newer_batch_still_stops_the_listing()
{
	$out = marketplace_last_pieces_run('newer_batch_refused');

	pg_assert_same('error', $out['map'][0]['status']);
	pg_assert_same('closed listing', $out['map'][0]['last_error']);
}

// The older figure may have been written over the newer one there, and the
// queue took the listing for up to date.
function test_marketplace_last_pieces_older_batch_applied_last_sends_the_stock_again()
{
	$out = marketplace_last_pieces_run('older_batch_applied_late');

	pg_assert_same(array('n11 1=2', 'n11 1=1', 'n11 1=1'), $out['told']);
	pg_assert_same(array('done', 'done', 'done'), array_column($out['queue'], 'status'));
}

function test_marketplace_last_pieces_batches_done_together_are_not_sent_again()
{
	$out = marketplace_last_pieces_run('both_batches_done_at_once');

	pg_assert_same(array('n11 1=2', 'n11 1=1'), $out['told']);
}

function test_marketplace_last_pieces_an_account_with_nothing_to_send_does_not_end_the_push()
{
	$out = marketplace_last_pieces_run('first_account_has_nothing_to_send');

	pg_assert_same(array('trendyol 1=1'), $out['told'], 'the other marketplace is told on the same pass');
	pg_assert_same('failed', $out['queue'][0]['status']);
}

// Closed as "no longer matched", the sale was never sent.
function test_marketplace_last_pieces_a_sale_of_a_matched_product_is_not_closed()
{
	$out = marketplace_last_pieces_run('sale_while_rows_are_closed');

	pg_assert_same(array('n11 1=1'), $out['told']);
}

// Changes made while an account is paused are not queued, so its listings
// kept the stock of the day it was paused until each product changed again.
function test_marketplace_last_pieces_an_account_switched_on_again_gets_the_stock()
{
	$out = marketplace_last_pieces_run('account_switched_on_again');

	pg_assert_same(array('saved' => 0, 'stock off' => 0, 'stock on' => 2, 'paused' => 0, 'active' => 2), $out['queued']);
	pg_assert_same(array('n11 1=3', 'n11 2=8'), $out['told'], 'once each, and a listing never sent is left alone');

	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/marketplace_settings.php');
	pg_assert_contains('mp_matches_send_again($account, ', $save, 'saving the account asks for it');
}

function marketplace_last_pieces_untouched_match()
{
	return array('remote_id' => 'L1', 'status' => 'error', 'last_pushed' => '5', 'last_error' => 'price limit');
}

// A refused price stopped the stock with it, and the product was sold on over
// there after its last piece had gone.
function test_marketplace_last_pieces_a_sold_out_product_stops_selling_while_its_match_is_in_error()
{
	$out = marketplace_last_pieces_run('error_sold_out');

	pg_assert_same(array('n11 1=0'), $out['told'], 'the stock once, without a price');
	pg_assert_same('done', $out['queue'][0]['status']);
	pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']), 'the error stays');

	$out = marketplace_last_pieces_run('error_sold_out_where_ids_are_not_read');

	pg_assert_same(array('n11 1=0'), $out['told'], 'a listing known by a line it accepted');
}

function test_marketplace_last_pieces_nothing_else_goes_out_while_a_match_is_in_error()
{
	foreach (array('error_stock_rises', 'error_price_change', 'error_sold_out_then_back') as $scenario) {
		$out = marketplace_last_pieces_run($scenario);

		pg_assert_same(array(), $out['told'], $scenario);
		pg_assert_same(array(), array_diff(array_column($out['queue'], 'status'), array('done')), $scenario . ': no row waits or fails');
		pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']), $scenario);
	}
}

function test_marketplace_last_pieces_a_match_without_an_approved_listing_is_left_alone()
{
	$out = marketplace_last_pieces_run('error_left_alone');

	pg_assert_same(5, count($out['cases']));

	foreach ($out['cases'] as $name => $case) {
		pg_assert_same(array(array(), true, 0), $case, $name);
	}
}

function test_marketplace_last_pieces_refused_falling_stock_is_not_sent_for_ever()
{
	$out = marketplace_last_pieces_run('error_refused_again');

	pg_assert_same(array('n11 1=0'), $out['told'], 'once in thirty hours');
	pg_assert_same('closed listing', $out['queue'][0]['last_error'], 'its own reason is on its row');
	pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']), 'the first reason stays');
}

function test_marketplace_last_pieces_falling_stock_survives_a_long_silence()
{
	$out = marketplace_last_pieces_run('error_silent');

	pg_assert_same(array('n11 1=0'), $out['told'], 'told once, when it answers again');
	pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']));
}

// The marketplace refused the whole line for its price, so it never heard
// that the last piece was gone.
function test_marketplace_last_pieces_the_refused_line_itself_carried_the_last_sale()
{
	$out = marketplace_last_pieces_run('refused_line_was_the_sold_out_one');

	pg_assert_same(array('n11 1=0 and price', 'trendyol 1=0 and price', 'n11 1=0'), $out['told'],
		'the stock alone once more, and only to the one that refused');
	pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']));
}

function test_marketplace_last_pieces_other_products_of_the_account_keep_their_price()
{
	$out = marketplace_last_pieces_run('error_beside_an_active_match');

	sort($out['told']);
	pg_assert_same(array('n11 1=0', 'n11 2=8 and price'), $out['told']);
	pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']));
}

function test_marketplace_last_pieces_sold_out_while_the_account_was_paused()
{
	$out = marketplace_last_pieces_run('error_account_switched_on_again');

	pg_assert_same(1, $out['queued'], 'not the one still in stock');
	pg_assert_same(array('n11 1=0'), $out['told']);
	pg_assert_same(marketplace_last_pieces_untouched_match(), array_map('strval', $out['match']));
}
