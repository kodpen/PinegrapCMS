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
