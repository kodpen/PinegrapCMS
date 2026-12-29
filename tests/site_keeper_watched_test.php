<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Site keeper's mail says of the site's own watchers
 * (includes/workspace/site_keeper_watched.php): the figure is the one
 * read_watch gave the run, a watcher that was not read or found nothing is
 * not said, and a line about a record names one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_watched.php');

function site_keeper_watched_test_run($reads)
{
	$told = array();

	foreach ($reads as $read) {
		$told = ws_keeper_told_by($told, 'read_watch', array('kind' => $read['kind'] ?? ''), $read, array());
	}

	return $told['watched'] ?? array();
}

function test_site_keeper_watched_keeps_the_figure_the_run_was_given()
{
	pg_assert_same(array('pages_missing' => array(3, 1), 'sign_ins_refused' => array(120, 7), 'firewall_blocked' => array(9, 1)), site_keeper_watched_test_run(array(
		array('kind' => 'missing_pages', 'days' => 1, 'count' => 3), array('kind' => 'sign_in_counts', 'days' => 7, 'refused' => 120, 'successful' => 4),
		array('kind' => 'firewall_counts', 'days' => 1, 'blocked' => 9, 'would_block' => 50), array('kind' => 'missing_pages', 'id' => 4, 'path' => '/x'))), 'a record opened by its id changes no figure');
	pg_assert_same(array(), site_keeper_watched_test_run(array(array('kind' => 'missing_pages', 'days' => 1, 'count' => 0), array('kind' => 'firewall_counts', 'days' => 1, 'blocked' => 0, 'would_block' => 50),
		array('kind' => 'firewall_counts', 'state' => 'off'), array('kind' => 'sign_in_counts', 'error' => 'no'), array('kind' => 'backup_state', 'state' => 'pass', 'age_days' => 2))), 'what only would have been blocked was not');
	pg_assert_same(array(), site_keeper_watched_test_run(array(array('kind' => 'missing_pages', 'days' => 7, 'count' => 5), array('kind' => 'missing_pages', 'days' => 1, 'count' => 0))), 'the last reading stands');
	pg_assert_same(array('backup_none' => array(1, 0)), site_keeper_watched_test_run(array(array('kind' => 'backup_state', 'state' => 'fail', 'age_days' => null))));
	pg_assert_same(array('backup_old' => array(1, 45)), site_keeper_watched_test_run(array(array('kind' => 'backup_state', 'state' => 'warn', 'age_days' => 45))));
}

function test_site_keeper_watched_line_takes_the_sites_figure_or_goes()
{
	$watched = array('pages_missing' => array(3, 7));
	$line = array('code' => 'pages_missing', 'type' => 'page', 'id' => 9, 'count' => 4000, 'about' => '');

	pg_assert_same(array('code' => 'pages_missing', 'type' => '', 'id' => 0, 'count' => 3, 'about' => '7'), ws_keeper_watched_line($line, $watched));
	pg_assert_same(null, ws_keeper_watched_line(array('code' => 'backup_none') + $line, $watched));
	pg_assert_same(array('code' => 'page_error') + $line, ws_keeper_watched_line(array('code' => 'page_error') + $line, $watched), 'any other code as it came');
}

function test_site_keeper_watched_sentences_in_the_mail()
{
	$lines = ws_keeper_report_lines(array('saw' => array(
		array('code' => 'pages_missing', 'count' => 3, 'about' => '1'), array('code' => 'sign_ins_refused', 'count' => 120, 'about' => '7'), array('code' => 'backup_old', 'count' => 1, 'about' => '45'),
		array('code' => 'backup_none', 'count' => 1, 'about' => '0'), array('code' => 'stock_low', 'type' => 'product', 'id' => 4, 'count' => 1), array('code' => 'pages_missing', 'count' => 3, 'about' => '1'))));

	pg_assert_same(array('Addresses that were not found, last day: 3', 'Sign-ins that were refused, last 7 days: 120', 'The last backup is more than a month old (45 days)', 'The site has no backup', 'A product is running out: Product 4'),
		ws_keeper_report_sentences($lines['saw'], ws_keeper_report_codes()['saw'], array()));
}

function test_site_keeper_watched_a_line_about_a_record_names_one()
{
	$bare = function ($line) { return ws_keeper_line_bare($line, array('k12' => 1)); };

	pg_assert_true($bare(array('code' => 'stock_low')));
	pg_assert_true($bare(array('code' => 'stock_low', 'type' => 'order', 'id' => 7)), 'an opened order is no product');
	pg_assert_true($bare(array('code' => 'order_unpaid', 'count' => 40)));
	pg_assert_false($bare(array('code' => 'order_unpaid', 'count' => 12)), 'a number a tool gave');
	pg_assert_false($bare(array('code' => 'stock_low', 'type' => 'product', 'id' => 7)));
	pg_assert_false($bare(array('code' => 'site_alert')));
}
