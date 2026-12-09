<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the highlights a guest reads on a Workspace guest page
 * (ws_highlights_guest_list(), includes/workspace/highlights.php): only
 * the "For everyone" rows, only where their quote is in the text the guest
 * page draws, oldest first, without the panel's Remove and note rights;
 * and the guest page's wiring that draws them read-only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in these files runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/highlights.php');

function workspace_guest_highlights_test_row($id, $scope, $quote, $occurrence = 0, $user_id = 7, $note = '')
{
	return array('id' => $id, 'message_id' => 40, 'user_id' => $user_id, 'quote' => $quote, 'occurrence' => $occurrence, 'scope' => $scope, 'note' => $note);
}

function test_workspace_guest_highlights_keeps_only_for_everyone()
{
	$html = '<div class="ws-text">the plan is ready, the date is not</div>';
	$people = array(7 => array('name' => 'Ayşe Yılmaz', 'tone' => 3), 9 => array('name' => 'Can', 'tone' => 5));
	$rows = array(
		workspace_guest_highlights_test_row(12, 'me', 'plan', 0, 7),
		workspace_guest_highlights_test_row(11, 'all', 'the date', 0, 9, 'check this'),
		workspace_guest_highlights_test_row(10, 'all', 'plan is ready', 0, 7),
	);

	$list = ws_highlights_guest_list($rows, $html, $people);

	pg_assert_same(2, count($list), 'a "For me" row never reaches a guest');
	pg_assert_same(array(10, 11), array_column($list, 'id'), 'oldest first, so overlaps nest the newer inside');
	pg_assert_same(array(
		'id'         => 10,
		'quote'      => 'plan is ready',
		'occurrence' => 0,
		'scope'      => 'all',
		'note'       => '',
		'name'       => 'Ayşe Yılmaz',
		'tone'       => 3,
	), $list[0], 'what the guest page draws: the place, the maker\'s name and colour, the note');
	pg_assert_same('check this', $list[1]['note'], 'the note of a row for everyone is read with it');

	foreach ($list as $one) {
		pg_assert_false(isset($one['can_remove']) || isset($one['can_note']) || isset($one['user_id']) || isset($one['mine']), 'read only: no rights and no user id');
	}
}

function test_workspace_guest_highlights_placed_in_the_guest_text()
{
	$html = '<div class="ws-text">one <strong>two</strong> one two</div>';
	$rows = array(
		workspace_guest_highlights_test_row(1, 'all', 'one two', 1),
		workspace_guest_highlights_test_row(2, 'all', 'one two', 2),
		workspace_guest_highlights_test_row(3, 'all', '@Hidden Person', 0),
		workspace_guest_highlights_test_row(4, 'everyone', 'two', 0),
	);

	$list = ws_highlights_guest_list($rows, $html, array());

	pg_assert_same(array(1), array_column($list, 'id'), 'only a quote found in the guest page\'s drawn text, at its occurrence; an unknown scope reads as "For me"');
	pg_assert_same('', $list[0]['name'], 'a maker no longer known has no name');
	pg_assert_same(0, $list[0]['tone'], 'and the first tone');
	pg_assert_same(array(), ws_highlights_guest_list(array(), $html, array()), 'no rows, nothing');
	pg_assert_same(array(), ws_highlights_guest_list($rows, '', array()), 'an empty body draws none');
}

function test_workspace_guest_highlights_page_wiring()
{
	$guests = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	$twin = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_highlights.js');
	$highlights = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/highlights.php');

	pg_assert_contains("scope = 'all'", $highlights, 'the guest page reads the rows for everyone only');
	pg_assert_contains('ws_highlights_everyone_rows($ids)', $guests, 'one read for the page\'s messages');
	pg_assert_contains("'highlights' => ws_highlights_guest_list(", $guests, 'each message carries its own');
	pg_assert_contains('Highlights.drawReadOnly(message, body', $script, 'the guest page draws them read-only');
	pg_assert_false(strpos($script, 'Highlights.attach(') !== false, 'never the panel\'s bar, card or note form');
	pg_assert_contains('drawReadOnly: drawReadOnly', $twin, 'the panel\'s drawing is shared, not copied');

	$bundles = pg_js_bundles();
	pg_assert_true(in_array('assets/js/workspace_highlights.js', $bundles['assets/js/workspace_guest.min.js'], true), 'the guest bundle carries the drawing');
}
