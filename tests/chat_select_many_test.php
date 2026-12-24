<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Several chats closed or deleted together (chat.php pg_chat_many(), the
 * "Select" mode of chat_backend.src.js): the request's bounds, who counts as
 * being in a chat, one function for one chat and for many, the transaction
 * each has, and the mode on the chat page and in the Workspace list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/chat.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function chat_select_many_function($name)
{
	preg_match('/^function ' . preg_quote($name, '/') . '\(.*?^\}/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/chat.php'), $match);

	return isset($match[0]) ? $match[0] : '';
}

function chat_select_many_js($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

function chat_select_many_row($over = array())
{
	return $over + array(
		'channel' => 'site', 'initiator_last_seen' => 0, 'target_last_seen' => 0,
		'initiator_typing_until' => 0, 'target_typing_until' => 0,
	);
}

// Nothing picked and more than the limit are refused before any chat is read.
function test_chat_select_many_bounds()
{
	pg_assert_same('error', pg_chat_many('delete', null)['status'], 'no list');
	pg_assert_same('error', pg_chat_many('close', array('x', array('id' => 0), array('seen' => 5)))['status'], 'no id in it');

	$items = array();

	for ($id = 1; $id <= PG_CHAT_MANY_LIMIT + 1; $id++) {
		$items[] = array('id' => $id, 'seen' => 1);
	}

	$answer = pg_chat_many('delete', $items);

	pg_assert_same('error', $answer['status'], 'more than the limit');
	pg_assert_contains((string) PG_CHAT_MANY_LIMIT, $answer['message'], 'and the limit is named');
}

// A visitor with the window open, or anybody typing, is in the chat.
function test_chat_select_many_somebody_is_in_it()
{
	$now = 1000000;

	pg_assert_false(pg_chat_in_use(chat_select_many_row(), 'target', $now), 'nobody');
	pg_assert_true(pg_chat_in_use(chat_select_many_row(array('initiator_last_seen' => $now - 35)), 'target', $now), 'the visitor, the mark written every 30 seconds');
	pg_assert_false(pg_chat_in_use(chat_select_many_row(array('initiator_last_seen' => $now - 61)), 'target', $now), 'the visitor left');
	pg_assert_true(pg_chat_in_use(chat_select_many_row(array('initiator_typing_until' => $now + 3)), 'target', $now), 'the visitor types');
	pg_assert_true(pg_chat_in_use(chat_select_many_row(array('target_typing_until' => $now + 3)), 'target', $now), 'a colleague types');
	pg_assert_true(pg_chat_in_use(chat_select_many_row(array('target_last_seen' => $now - 5)), 'initiator', $now), 'the other side for its starter');
}

// The staff side has one mark: the viewer's own opening does not hold the
// chat, a colleague's does.
function test_chat_select_many_a_colleague_and_the_viewer()
{
	$now = 1000000;
	$row = chat_select_many_row(array('target_last_seen' => $now - 5));

	pg_assert_true(pg_chat_in_use($row, 'target', $now, 0), 'the viewer never had it open: a colleague');
	pg_assert_true(pg_chat_in_use($row, 'target', $now, $now - 40), 'opened after the viewer left');
	pg_assert_false(pg_chat_in_use($row, 'target', $now, $now - 20), 'the viewer\'s own opening');
	pg_assert_false(pg_chat_in_use(chat_select_many_row(array('channel' => 'backend', 'target_last_seen' => $now - 5)), 'target', $now, 0), 'a talk of two: that side is the viewer');
}

// Many go through the function of one, each with its rights and its own
// transaction, and the time limit hands the rest back.
function test_chat_select_many_uses_the_function_of_one()
{
	$many = chat_select_many_function('pg_chat_many');

	pg_assert_contains("(\$kind === 'delete') ? pg_chat_delete(\$id, \$seen) : pg_chat_close(\$id, \$seen)", $many);
	pg_assert_false(strpos($many, 'DELETE FROM') !== false, 'no copy of the delete');
	pg_assert_contains('$rest[] = $id;', $many);
	pg_assert_contains('session_write_close();', $many, 'the open talk does not wait for the run');

	foreach (array('pg_chat_close', 'pg_chat_delete') as $name) {
		$one = chat_select_many_function($name);
		$start = strpos($one, 'db("START TRANSACTION");');

		pg_assert_true(($start !== false) && (strpos($one, 'pg_chat_can_manage(') < $start), $name . ': the rights first');
		pg_assert_true(strpos($one, 'pg_chat_conversation_locked(') > $start, $name . ': the row as it is, held');
		pg_assert_true(strpos($one, 'pg_chat_left_out(') > $start, $name . ': asked while it is held');
		pg_assert_true(strpos($one, 'db("COMMIT");') > strpos($one, 'pg_chat_left_out('), $name . ': then written');
	}

	$delete = chat_select_many_function('pg_chat_delete');

	pg_assert_true(strpos($delete, 'pg_chat_left_out(') < strpos($delete, '@unlink('), 'no file goes before the chat may go');
	pg_assert_contains("sender_kind <> 'system'", chat_select_many_function('pg_chat_left_out'), 'a closing line is no new message');
}

// Both actions pass the panel's gate, and the list hands out the line each
// row shows.
function test_chat_select_many_actions_and_list()
{
	pg_assert_contains("'chat_close_many', 'chat_delete_many',", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'));

	$handler = chat_select_many_function('pg_chat_handle_backend_action');

	pg_assert_contains("pg_chat_many('close', \$request['items'] ?? null)", $handler);
	pg_assert_contains("pg_chat_many('delete', \$request['items'] ?? null)", $handler);
	pg_assert_contains("'last_message_id' => (int) \$row['last_message_id']", chat_select_many_function('pg_chat_conversation_list'));
}

// The mode's script: ticks, one question, the rest sent again, the result
// read out, the open talk following; and every text it asks for exists.
function test_chat_select_many_mode()
{
	$js = chat_select_many_js('chat_backend.src.js');

	pg_assert_contains("api('chat_' + kind + '_many', {", $js);
	pg_assert_contains("seen: pick.items[id].seen", $js, 'the line the row showed when it was ticked');
	pg_assert_contains("if (waiting.length && (rest.length < part.length)) {", $js, 'the rest is sent again while it shrinks');
	pg_assert_contains("parts.count.setAttribute('role', 'status');", $js);
	pg_assert_contains("parts.result.setAttribute('role', 'status');", $js);
	pg_assert_contains("bar.setAttribute('aria-label', STR.pick);", $js);
	pg_assert_contains("window.addEventListener('pg-chat-many'", $js, 'the open talk follows');

	$strings = pg_chat_pick_strings();

	preg_match_all('/STR\.(pick[a-z_]*)\b/', $js, $used);

	foreach (array_unique($used[1]) as $key) {
		pg_assert_true(isset($strings[$key]), $key . ' has its text');
	}

	foreach (array('present', 'new', 'denied', 'closed', 'gone') as $reason) {
		pg_assert_true(isset($strings['pick_left_' . $reason]), $reason . ' is said');
	}
}

// The Workspace list's "Site visitors": the button in its head, the focus
// kept while the list is drawn again.
function test_chat_select_many_in_the_workspace_list()
{
	$js = chat_select_many_js('workspace_side.js');

	pg_assert_contains("pickToggle.setAttribute('data-ws-side-key', 'visitors-pick');", $js);
	pg_assert_contains("pickToggle.setAttribute('aria-pressed', picking ? 'true' : 'false');", $js);
	pg_assert_contains("'chat_pick'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/nav.php'));
	pg_assert_true(strpos($js, 'var chatFocus = ') < strpos($js, 'visitors.appendChild(visitorRows);'), 'read before the box moves');
}
