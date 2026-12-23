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
