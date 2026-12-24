<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the dashboard card Waiting on Me
 * (includes/dashboard/widgets/widget_28.php) counts as many approvals and
 * read receipts as the Workspace's Today screen (includes/workspace/home.php).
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

// How many rows a file asks of a reader of what waits.
function dashboard_waiting_count_test_limit($file, $reader)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\b' . $reader . '\(\$\w+, (\d+)\)/', $source, $match) ? (int) $match[1] : 0;
}

// The figure of a lane is every request waiting, as on Today; the list under
// it stays short.
function test_dashboard_waiting_card_counts_as_today_does()
{
	$card = 'includes/dashboard/widgets/widget_28.php';

	foreach (array('ws_approvals_waiting', 'ws_acks_waiting') as $reader) {
		pg_assert_true(dashboard_waiting_count_test_limit($card, $reader) > 0, $reader . ' is asked');
		pg_assert_same(dashboard_waiting_count_test_limit('includes/workspace/home.php', $reader), dashboard_waiting_count_test_limit($card, $reader), $reader);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $card);

	pg_assert_contains('array_slice($approvals, 0, 8)', $source, 'eight approvals listed');
	pg_assert_contains('array_slice($acks, 0, 8)', $source, 'eight messages listed');
}
