<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The scenarios of marketplace_queue_run.php: the last pieces of a product
 * sold on several marketplaces at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
	exit;
}

// The first marketplace answers nothing from the start.
function scenario_silent_first(&$out)
{
	global $silent;

	$silent = array('n11');
	shop(array('n11', 'trendyol', 'etsy'), 3);
	stock(1);
	pass();
	pass();
}

// One marketplace answers nothing for $hours, then again.
function scenario_silent_for_hours(&$out)
{
	global $silent, $told;

	$silent = array('n11');
	shop(array('n11'), 3);
	stock(1);
	$out['tries'] = array();

	for ($minute = 0; $minute < 180; $minute += 5) {
		pass(0);
		if (db_value("SELECT attempts || status FROM marketplace_sync_queue") !== (isset($last) ? $last : '')) {
			$out['tries'][] = $minute;
		}
		$last = db_value("SELECT attempts || status FROM marketplace_sync_queue");
		$GLOBALS['clock'] += 300;
	}

	$silent = array();
	$out['passes_until_told'] = 0;

	while (!$told && ($out['passes_until_told'] < 14)) {
		pass();
		$out['passes_until_told']++;
	}

	pass();
}

// The batch goes out at the last try and is still being worked on when it
// is asked about.
function scenario_sent_at_the_last_try(&$out)
{
	global $silent, $answers;

	$silent = array('n11');
	shop(array('n11'), 3);
	stock(1);
	db("UPDATE marketplace_sync_queue SET attempts = 5");
	$silent = array();
	$answers['t1'] = 'running';
	pass();
	pass();
	$answers = array();
	pass();
}

// The change was given up on, and the product changed again since.
function scenario_given_up_then_changed(&$out)
{
	shop(array('n11'), 3);
	stock(1);
	db("UPDATE marketplace_sync_queue SET attempts = 6, status = 'failed', last_error = 'no answer'");
	stock(0);
	pass(120);
	pass();
}

// Two batches of the product are out; the marketplace answers for the newer
// one first, and $late for the older one on the pass after.
function late_answer($late)
{
	global $answers;

	shop(array('n11'), 3);
	$answers = array('t1' => 'running', 't2' => 'running');
	stock(2);
	pass();
	stock(1);
	pass();
	pass();
	$answers['t2'] = array();
	pass();
	pass();
	$answers['t1'] = $late;
	pass(16);
	pass();
}

function scenario_older_batch_refused_late(&$out)
{
	late_answer(array('C1' => array('ok' => false, 'error' => 'superseded')));
	stock(0);
	pass();
	pass();
}

function scenario_older_batch_applied_late(&$out)
{
	late_answer(array());
	pass();
	pass();
}

// The newer figure is refused, and the older batch reported done after it.
function scenario_newer_batch_refused(&$out)
{
	global $answers;

	shop(array('n11'), 3);
	$answers = array('t1' => 'running', 't2' => array('C1' => array('ok' => false, 'error' => 'closed listing')));
	stock(2);
	pass();
	stock(1);
	pass();
	pass();
	$answers['t1'] = array();
	pass();
	pass();
}

// Both batches are found finished on the same pass.
function scenario_both_batches_done_at_once(&$out)
{
	shop(array('n11'), 3);
	stock(2);
	pass(0);
	stock(1);
	pass();
	pass();
	pass();
}

// The first marketplace's row waits for a listing that stopped meanwhile.
function scenario_first_account_has_nothing_to_send(&$out)
{
	shop(array('n11', 'trendyol'), 3);
	stock(1);
	db("UPDATE marketplace_product_map SET status = 'error' WHERE account_id = 1");
	pass();
}

// A sale is written between the look for due rows and the closing of the
// rows that cannot go.
function scenario_sale_while_rows_are_closed(&$out)
{
	global $summary;

	shop(array('n11'), 3);
	stock(1);
	$summary = array('failed' => 0);
	mp_sync_close_unmapped(1, $summary);
	pass();
}

// Two products are on the marketplace, a third was matched and never sent.
// The account is saved as it was, with its stock switched off, with it on
// again, paused, and active again.
function scenario_account_switched_on_again(&$out)
{
	shop(array('n11'), 3);
	db("INSERT OR REPLACE INTO products (id, inventory_quantity) VALUES (2, 8), (3, 5)");
	db("INSERT INTO marketplace_product_map (account_id, product_id, status, last_pushed) VALUES (1, 2, 'active', 5), (1, 3, 'active', 0)");
	db("UPDATE marketplace_product_map SET last_pushed = 5 WHERE product_id = 1");

	$on = array('id' => 1, 'provider' => 'n11', 'status' => 'active', 'push_stock' => 1, 'push_price' => 1);
	$no_stock = array('push_stock' => 0) + $on;
	$paused = array('status' => 'paused') + $on;

	$out['queued'] = array(
		'saved'      => mp_matches_send_again($on, $on),
		'stock off'  => mp_matches_send_again($on, $no_stock),
		'stock on'   => mp_matches_send_again($no_stock, $on),
		'paused'     => mp_matches_send_again($on, $paused),
		'active'     => mp_matches_send_again($paused, $on)
	);
	pass();
}

// One product on one marketplace that was told $stock once, sends prices,
// and refused a line since: its match is in error.
function match_in_error($stock, $provider = 'n11')
{
	shop(array($provider), $stock);
	db("UPDATE marketplace_accounts SET push_price = 1");
	db("UPDATE marketplace_product_map SET remote_id = 'L1', status = 'error', last_pushed = 5, last_error = 'price limit'");
}

function match_row()
{
	return db_item("SELECT remote_id, status, last_pushed, last_error FROM marketplace_product_map WHERE account_id = 1 AND product_id = 1");
}

function scenario_error_sold_out(&$out)
{
	match_in_error(5);
	stock(0);
	pass();
	pass();
	pass();
	$out['match'] = match_row();
}

function scenario_error_stock_rises(&$out)
{
	match_in_error(0);
	stock(5);
	pass();
	pass();
	$out['match'] = match_row();
}

// The price changed, the stock did not.
function scenario_error_price_change(&$out)
{
	match_in_error(5);
	mp_enqueue(1);
	pass();
	pass();
	$out['match'] = match_row();
}

// Sold out, and a piece came back before the row was sent.
function scenario_error_sold_out_then_back(&$out)
{
	match_in_error(5);
	stock(0);
	db("UPDATE products SET inventory_quantity = 4 WHERE id = 1");
	pass();
	pass();
	$out['match'] = match_row();
}

// The matches falling stock leaves alone, each sold out.
function scenario_error_left_alone(&$out)
{
	global $told;

	$cases = array(
		'not approved'      => array('amazon', "remote_id = '', last_pushed = 5"),
		'never sent'        => array('n11', "remote_id = '', last_pushed = 0"),
		'switched off'      => array('n11', "status = 'paused'"),
		'sends no stock'    => array('n11', ''),
		'account is paused' => array('n11', ''),
	);

	foreach ($cases as $name => $case) {
		foreach (array('products', 'marketplace_accounts', 'marketplace_product_map', 'marketplace_sync_queue') as $table) {
			db("DELETE FROM " . $table);
		}
		match_in_error(5, $case[0]);
		if ($case[1] !== '') {
			db("UPDATE marketplace_product_map SET " . $case[1]);
		}
		if ($name === 'sends no stock') {
			db("UPDATE marketplace_accounts SET push_stock = 0");
		}
		if ($name === 'account is paused') {
			db("UPDATE marketplace_accounts SET status = 'paused'");
		}
		$before = match_row();
		$told = array();
		stock(0);
		pass();
		// A row left from before the match stopped is closed.
		db("INSERT INTO marketplace_sync_queue (account_id, product_id) VALUES (1, 1)");
		pass();
		$out['cases'][$name] = array($told, match_row() === $before,
			(int) db_value("SELECT COUNT(*) FROM marketplace_sync_queue WHERE status = 'waiting'"));
	}

	$told = array();
}

// Approved listings: one known by its id, one by a line once accepted.
function scenario_error_sold_out_where_ids_are_not_read(&$out)
{
	match_in_error(5);
	db("UPDATE marketplace_product_map SET remote_id = ''");
	stock(0);
	pass();
	pass();
	$out['match'] = match_row();
}

// The stock is refused as well.
function scenario_error_refused_again(&$out)
{
	global $answers;

	match_in_error(5);
	$answers['t1'] = array('C1' => array('ok' => false, 'error' => 'closed listing'));
	stock(0);

	for ($hour = 0; $hour < 30; $hour++) {
		pass(60);
	}

	$out['match'] = match_row();
}

// The marketplace does not answer for hours, then again.
function scenario_error_silent(&$out)
{
	global $silent;

	match_in_error(5);
	$silent = array('n11');
	stock(0);

	for ($minute = 0; $minute < 180; $minute += 5) {
		pass(5, 0);
	}

	$silent = array();

	for ($minute = 0; $minute < 70; $minute += 5) {
		pass();
	}

	$out['match'] = match_row();
}

// The line that carried the last sale is the one refused, for its price.
function scenario_refused_line_was_the_sold_out_one(&$out)
{
	global $answers;

	shop(array('n11', 'trendyol'), 5);
	db("UPDATE marketplace_accounts SET push_price = 1");
	db("UPDATE marketplace_product_map SET remote_id = 'L1', last_pushed = 5");
	$answers['t1'] = array('C1' => array('ok' => false, 'error' => 'price limit'));
	stock(0);

	for ($pass = 0; $pass < 6; $pass++) {
		pass();
	}

	$out['match'] = match_row();
}

// Another product of the account is sent as always.
function scenario_error_beside_an_active_match(&$out)
{
	match_in_error(5);
	db("INSERT INTO marketplace_product_map (account_id, product_id, remote_code) VALUES (1, 2, 'C2')");
	stock(8, 2);
	stock(0);
	pass();
	pass();
	$out['match'] = match_row();
}

// Sold out while the account was paused.
function scenario_error_account_switched_on_again(&$out)
{
	match_in_error(5);
	db("INSERT INTO marketplace_product_map (account_id, product_id, remote_code, status, remote_id) VALUES (1, 2, 'C2', 'error', 'L2')");
	db("UPDATE products SET inventory_quantity = 0 WHERE id = 1");
	$on = mp_account(1);
	$out['queued'] = mp_matches_send_again(array('status' => 'paused') + $on, $on);
	pass();
	pass();
	$out['match'] = match_row();
}

// One due row of each kind of send: a stock line, a stock line of a match in
// error whose product sold out, a new listing, a change to a listing.
function due_send($kind, $attempts = 0)
{
	shop(array('ebay'), ($kind === 'falling') ? 0 : 3);
	db("INSERT INTO products_groups_xref (product, product_group) VALUES (1, 4)");
	db("INSERT INTO marketplace_category_map (account_id, group_id) VALUES (1, 4)");
	db("UPDATE marketplace_product_map SET remote_id = 'L1'" . (($kind === 'falling') ? ", status = 'error', last_error = 'closed listing', last_pushed = 5" : ''));
	db("INSERT INTO marketplace_sync_queue (account_id, product_id, operation, attempts) VALUES (1, 1, '"
		. array('stock' => 'stock_price', 'falling' => 'stock_price', 'create' => 'create', 'update' => 'listing_update')[$kind] . "', " . (int) $attempts . ")");
}

function queue_row()
{
	return array_values(db_item("SELECT status, attempts, last_error FROM marketplace_sync_queue ORDER BY id LIMIT 1"));
}

// The process ends inside every call, pass after pass, for forty minutes.
function scenario_killed(&$out)
{
	global $instead, $argv;

	due_send($argv[2]);
	$instead = 'killed';
	$out['rows'] = array();

	for ($try = 0; $try < 8; $try++) {
		pass(5);
		$out['rows'][] = queue_row();
	}
}

// One answer to a line with $argv[3] attempts behind it.
function scenario_answered(&$out)
{
	global $instead, $argv;

	due_send($argv[2], (int) $argv[3]);
	$answers = array(
		'refused'  => mp_error('no such code'),
		'later'    => mp_error('wait', true, array('retry_after' => 900)),
		'deferred' => mp_ok(array('deferred' => array(1), 'retry_after' => 60)),
		'left_out' => mp_ok(array('refused' => array(1 => 'no barcode', 'L1' => 'no title'))),
	);
	$instead = $answers[$argv[4]];
	pass(0);
	$out['row'] = queue_row();
}

// Merchant Center takes product by product: five changes, and the answers
// named by $argv[2] ("3=500,4=400"; "all=503" is every product), for
// $argv[3] passes five minutes apart.
function scenario_merchant(&$out)
{
	global $argv, $dir, $merchant_answers;

	require_once(__DIR__ . '/merchant_queue_stand_in.php');
	merchant_shop(5);

	foreach (explode(',', $argv[2]) as $answer) {
		list($product, $status) = explode('=', $answer);
		$merchant_answers[$product] = (int) $status;
	}

	for ($pass = 0; $pass < (int) $argv[3]; $pass++) {
		pass(5, 5);
	}
}
