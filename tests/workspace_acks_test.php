<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for read receipts (includes/workspace/acks.php): what a take back
 * leaves behind in the inbox and the bell.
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

// The source of one function of a file under pinegrap/.
function workspace_acks_test_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// Stop asking for read receipts: the day-old reminders it sent stop asking
// too, in the Workspace inbox and in the bell, so no unread line leads to a
// message without its Read it button.
function test_workspace_ack_take_back_reads_the_reminders()
{
	$request = workspace_acks_test_function('includes/workspace/acks.php', 'ws_ack_request');

	pg_assert_contains("kind = 'ack_reminder'", $request, 'the reminders of the message are found');
	pg_assert_contains('UPDATE ws_inbox SET read_at', $request, 'and marked read');
	pg_assert_contains('ws_bell_sync_read(', $request, 'in the bell of each reminded person as well');
}
