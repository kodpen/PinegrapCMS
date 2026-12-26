<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a request reads of a discussion after it changed it
 * (includes/workspace/threads.php, frame.php): ws_thread() keeps the rows it
 * read, so every write to ws_threads makes it read them again, and a purged
 * discussion takes its agents' rows with it.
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
function ws_thread_cache_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// ws_thread() answers from its cache only within one generation, which
// ws_thread_forget() moves.
function test_ws_thread_cache_forget_moves_the_generation()
{
	pg_assert_true(function_exists('ws_thread_forget'), 'ws_thread_forget() is there');

	$before = (int) ($GLOBALS['ws_thread_generation'] ?? 0);
	ws_thread_forget();

	pg_assert_same($before + 1, (int) $GLOBALS['ws_thread_generation'], 'the generation moves');
	pg_assert_true(strpos(ws_thread_cache_test_source('ws_thread_row_key'), 'ws_thread_generation') !== false, 'the key of a cached row carries the generation');

	foreach (array('ws_thread', 'ws_threads_hold') as $function) {
		pg_assert_true(strpos(ws_thread_cache_test_source($function), 'ws_thread_row_key(') !== false, $function . '() keys its cache on the generation');
	}
}

// Every function that writes ws_threads makes ws_thread() read again after
// the write, so the API's answer (close, follow, start) and the rest of the
// request see the discussion as it is now.
function test_ws_thread_cache_writes_forget()
{
	// ws_thread_conclude_left() writes through ws_thread_conclude().
	$writers = array('ws_thread_start', 'ws_thread_conclude', 'ws_thread_assistant_asked', 'ws_thread_follow_set', 'ws_threads_purge');

	foreach ($writers as $function) {
		$source = ws_thread_cache_test_source($function);
		$write = max((int) strrpos($source, 'INSERT INTO ws_threads'), (int) strrpos($source, 'UPDATE ws_threads'), (int) strrpos($source, 'DELETE FROM ws_threads'));
		$forget = strrpos($source, 'ws_thread_forget()');

		pg_assert_true($write > 0, $function . ' writes ws_threads');
		pg_assert_true(($forget !== false) && ($forget > $write), $function . ' forgets the cached rows after its last write');
	}
}

// A purged discussion takes the agents added to it: a scheduled agent whose
// only channel it was would otherwise wake into a channel that is gone.
function test_ws_thread_cache_purge_removes_the_discussions_agents()
{
	$source = ws_thread_cache_test_source('ws_threads_purge');

	pg_assert_true(strpos($source, 'DELETE FROM ws_channel_agents WHERE channel_id') !== false, 'the purge deletes the discussion\'s ws_channel_agents rows');
	pg_assert_true(strpos($source, 'ws_agents_ready') !== false, 'only when the agents\' table is there');
}
