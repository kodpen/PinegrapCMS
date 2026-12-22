<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in Workspace guests and shared channels
 * (includes/workspace/guests.php, calls.php, workspace_guest.js): a guest
 * whose way in is closed leaves the room's live call, a guest's emoji and
 * answer reach every line the guest page offers them on, and the page is
 * sent only the faces of the team it draws.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The body of one function of a file under pinegrap/, or ''.
function workspace_guest_shared_hunt_test_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	if (!preg_match('/\nfunction ' . preg_quote($name, '/') . '\([^)]*\)\n\{\n(.*?)\n\}\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// A guest of channel 7 who reads and writes, still in.
function workspace_guest_shared_hunt_test_guest($fields = array())
{
	return $fields + array('id' => 3, 'channel_id' => 7, 'access' => 'write', 'ended_at' => 0);
}

function test_ws_call_guest_barred_keeps_a_guest_whose_way_in_is_open()
{
	pg_assert_same(false, ws_call_guest_barred(workspace_guest_shared_hunt_test_guest(), array('id' => 7, 'kind' => 'public', 'archived_at' => 0), 1));
}

function test_ws_call_guest_barred_takes_out_a_guest_whose_way_in_closed()
{
	$channel = array('id' => 7, 'kind' => 'public', 'archived_at' => 0);

	// Stop sharing, a room ended, a new link given (the old sessions end) or
	// a timed link run out: no session of the guest is open any more.
	pg_assert_same(true, ws_call_guest_barred(workspace_guest_shared_hunt_test_guest(), $channel, 0));
	pg_assert_same(true, ws_call_guest_barred(workspace_guest_shared_hunt_test_guest(array('ended_at' => 50)), $channel, 1));
	pg_assert_same(true, ws_call_guest_barred(null, $channel, 1));
	pg_assert_same(true, ws_call_guest_barred(workspace_guest_shared_hunt_test_guest(array('access' => 'read')), $channel, 1));
	pg_assert_same(true, ws_call_guest_barred(workspace_guest_shared_hunt_test_guest(), array('id' => 7, 'kind' => 'public', 'archived_at' => 9), 1));
	pg_assert_same(true, ws_call_guest_barred(workspace_guest_shared_hunt_test_guest(), array('id' => 8, 'kind' => 'public', 'archived_at' => 0), 1));
}

function test_ws_calls_sweep_takes_out_the_guests_barred()
{
	// The guest's own reads stop at a closed way in, so its place is never
	// taken out there: the clean-up every member's read runs does it.
	$body = workspace_guest_shared_hunt_test_function('includes/workspace/calls.php', 'ws_calls_sweep');

	pg_assert_true(strpos($body, 'ws_call_guests_barred_out(') !== false);
}

function test_closing_a_guests_way_in_sweeps_the_calls()
{
	foreach (array('ws_guest_link_issue', 'ws_guest_end', 'ws_channel_share_change') as $name) {
		$body = workspace_guest_shared_hunt_test_function('includes/workspace/guests.php', $name);

		pg_assert_true(strpos($body, 'ws_guest_calls_left(') !== false, $name);
	}
}

function test_ws_guest_kinds_sql_takes_the_lines_the_page_offers()
{
	// The page offers an emoji and Reply on a marked decision or note too;
	// an emoji also on a task card, as on the panel.
	pg_assert_same("kind IN ('message', 'decision', 'note')", ws_guest_kinds_sql('reply'));
	pg_assert_same("m.kind IN ('message', 'decision', 'note', 'task')", ws_guest_kinds_sql('react', 'm.'));
}

function test_ws_guest_send_and_react_ask_the_kinds()
{
	pg_assert_true(strpos(workspace_guest_shared_hunt_test_function('includes/workspace/guests.php', 'ws_guest_send'), "ws_guest_kinds_sql('reply')") !== false);
	pg_assert_true(strpos(workspace_guest_shared_hunt_test_function('includes/workspace/guests.php', 'ws_guest_react'), "ws_guest_kinds_sql('react')") !== false);
}

function test_the_guest_page_offers_no_reply_on_a_task_card()
{
	// A task card is never quoted (ws_guest_quote_reached()), so an answer
	// to it would lose its box.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');

	pg_assert_true(strpos($source, 'if (!message.task) {') !== false);
}

function test_ws_guest_state_sends_only_the_faces_the_page_draws()
{
	// The head draws four faces; a channel of the whole team shared with a
	// guest sent every member's name and picture on every read.
	$body = workspace_guest_shared_hunt_test_function('includes/workspace/guests.php', 'ws_guest_state');

	pg_assert_true(strpos($body, 'ORDER BY joined_at LIMIT 4') !== false);
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js'), '(data.staff || []).slice(0, 4)') !== false);
}

function test_a_forwarded_guest_line_is_drawn_with_a_guests_marks()
{
	// The panel draws a guest's words with the few marks a guest may use
	// (messages.php); a forward of them drew tables, checklists and sums.
	$body = workspace_guest_shared_hunt_test_function('includes/workspace/forward.php', 'ws_message_forwards_map');

	pg_assert_true(strpos($body, "(\$row['source_sender_kind'] === 'guest')") !== false);
	pg_assert_true(strpos($body, 'ws_guest_render((string) $row[\'body\'])') !== false);
}
