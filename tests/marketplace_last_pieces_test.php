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
