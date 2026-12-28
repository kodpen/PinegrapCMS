<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a panel action over thousands of rows is not stopped by the
 * time a request is given or by a browser that leaves: the bulk actions of
 * the orders, contacts and products lists, and Merge and Delete over a whole
 * contacts view.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The code of a file from one text to the next must lift both limits.
 */
function pg_test_bulk_runs_whole($file, $from, $to)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, $from);
	pg_assert_true($start !== false, $file . ' has: ' . $from);
	$end = strpos($source, $to, (int) $start);
	pg_assert_true($end !== false, $file . ' has: ' . $to);
	$block = substr($source, (int) $start, (int) $end - (int) $start);
	pg_assert_contains('pg_time_limit(0);', $block, $file . ' runs past the time limit before: ' . $to);
	pg_assert_contains('pg_ignore_user_abort(true);', $block, $file . ' goes on when the browser leaves before: ' . $to);
}

function test_bulk_orders_run_whole()
{
	pg_test_bulk_runs_whole('view_orders.php', "isset(\$_POST['cancel_question'])", "require(PG_FUNCTIONS_DIR . '/' . \$bulk_file);");
}
