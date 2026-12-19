<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site API's channel-note endpoints
 * (includes/workspace/api_channel_notes.php) and the panel checks they
 * share: a locked note never leaves as a Word file into a channel, and the
 * routes' descriptions name the answers the handlers give.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_channel_notes.php');

// The source of a function, read from the file that defines it.
function ws_api_channel_notes_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// The routes of the file by id.
function ws_api_channel_notes_test_routes()
{
	$routes = array();

	foreach (ws_channel_note_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	return $routes;
}

// A locked note (or one in its owner's locked group) is never sent to a
// channel: "Send as Word" of a card, in the panel and in the API, refuses it
// before the file is made, even while its owner's lock stands open.
function test_ws_api_channel_notes_card_word_refuses_a_locked_note()
{
	$check = ws_api_channel_notes_test_source('ws_note_card_word_check');
	$refusal = strpos($check, 'ws_note_lock_share_refusal(');
	$file = strpos($check, 'pg_note_docx_bytes(');

	pg_assert_true($refusal !== false, 'the card\'s Word check asks the lock\'s share refusal');
	pg_assert_true(($refusal !== false) && ($file !== false) && ($refusal < $file), 'and asks it before the file is made');
}

// The move answers 423 note_locked behind the notes lock (the API never holds
// it open), so its description must not promise 403 for a locked note.
function test_ws_api_channel_notes_move_description_names_the_lock()
{
	$routes = ws_api_channel_notes_test_routes();
	$move = $routes['workspace.notes.move']['description'];

	pg_assert_contains('ws_api_note_locked_stop(', ws_api_channel_notes_test_source('ws_api_notes_move'), 'the move stops behind the lock');
	pg_assert_contains('423 note_locked', $move, 'the move\'s description names 423 note_locked');
	pg_assert_true(strpos($move, 'or locked: 403') === false, 'and no longer promises 403 for a locked note');
}

// channel_edit of the write is ignored (a channel's note is changed by who
// may post there): the route's details must not say it gives edit.
function test_ws_api_channel_notes_create_details_ignore_channel_edit()
{
	$routes = ws_api_channel_notes_test_routes();

	pg_assert_true(strpos($routes['workspace.channels.notes.create']['details'], 'channel_edit gives access edit') === false, 'the write\'s details do not say channel_edit gives edit');
}
