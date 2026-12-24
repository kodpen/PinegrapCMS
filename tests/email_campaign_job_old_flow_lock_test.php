<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail campaign job on a site without the retry columns of 2026.4.8
 * sends one recipient at a time and keeps overlapping runs apart. It did so
 * under LOCK TABLES, where every read of a table that is not on the list
 * fails and ends the run: the settings email() reads, the order of an
 * automatic campaign, a table named twice in one query. A named lock of the
 * recipient holds the other run back and leaves the tables alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function _email_campaign_job_old_flow()
{
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$start = strpos($job, 'if (!pg_email_retry_ready()) {');
	$end = strpos($job, 'db(pg_email_campaign_stale_claim_query());');

	pg_assert_true(($start !== false) && ($end !== false) && ($start < $end), 'the old flow is found');

	return substr($job, (int) $start, (int) $end - (int) $start);
}

function test_email_campaign_job_old_flow_locks_no_table()
{
	pg_assert_same(0, preg_match('/["\'](?:UN)?LOCK TABLES/', _email_campaign_job_old_flow()), 'no table is locked while a mail is made');
}

function test_email_campaign_job_old_flow_holds_the_recipient()
{
	$flow = _email_campaign_job_old_flow();
	$held = strpos($flow, 'GET_LOCK(');
	$read = strpos($flow, "(email_recipients.complete = '0')", (int) $held);
	$sent = strpos($flow, 'email($prepared[');
	$mark = strpos($flow, "complete = '1'");
	$free = strrpos($flow, 'RELEASE_LOCK(');

	pg_assert_true($held !== false, 'the recipient is held');
	pg_assert_true(($held < $read) && ($read < $sent), 'it is read again under the lock, before the mail');
	pg_assert_true(($sent < $mark) && ($mark < $free), 'the lock is let go after the recipient is marked');
	pg_assert_same(2, substr_count($flow, 'RELEASE_LOCK('), 'a dropped recipient lets it go too');
}

/**
 * Every other LOCK TABLES of the software names the order number's table
 * alone, and nothing but that table is read until the unlock.
 */
function test_lock_tables_only_for_the_order_number()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		// The backup writes and replays dumps, one table at a time.
		if (in_array($path, array('mysqldump.php', 'includes/fn/backup_restore.php'), true)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'LOCK TABLES') !== false) && preg_match_all('/["\']LOCK TABLES ([^"\']*)["\'](.*?)["\']UNLOCK TABLES/s', $source, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $match) {
				$found[] = $path;
				pg_assert_same('next_order_number WRITE', trim($match[1]), $path);
				preg_match_all('/\b(?:FROM|INTO|UPDATE|JOIN) ([a-z_]+)/', $match[2], $tables);
				pg_assert_same(array('next_order_number'), array_values(array_unique($tables[1])), $path . ' reads no other table under the lock');
			}
		}
	}

	sort($found);
	pg_assert_same(array('includes/api/outbound/orders.php', 'includes/fn/order_completion.php', 'includes/local_sale.php', 'includes/settings/commerce.save.php'), $found, 'the places that lock a table');
}
