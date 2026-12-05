<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Workspace discussions (includes/workspace/threads.php): who may
 * join one, and what the bar under its message counts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php');

// The source of a function.
function ws_threads_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The reply count under a message counts files sent together once, as the
// unread count beside it and the discussion panel itself do.
function test_ws_threads_reply_count_counts_a_file_group_once()
{
	$source = ws_threads_test_source('ws_thread_present');
	$start = strpos($source, 'COUNT(*) AS total');
	$end = strpos($source, '$closed =');

	pg_assert_true(($start !== false) && ($end !== false) && ($end > $start), 'the reply count query is found');
	pg_assert_true(strpos(substr($source, $start, $end - $start), 'ws_file_group_counted_sql()') !== false, 'the reply count counts a file group by its head');
}
