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
