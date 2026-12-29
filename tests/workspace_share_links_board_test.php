<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the read-only share link of a channel's board
 * (includes/workspace/share_links_board.php): who may share it, its state,
 * the whitelist that cuts a board card down for the shared page, the page's
 * HTML with and without people's names, and the API route.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/share_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/share_links_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_stages.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_share_links.php');

function share_links_board_test_link($over = array())
{
	return array_merge(array(
		'id' => 8, 'channel_id' => 3, 'message_id' => 0, 'kind' => 'board', 'item_id' => 3, 'show_people' => 0,
		'created_by_kind' => 'user', 'created_by_id' => 2, 'created_at' => 1000,
		'expires_at' => 5000, 'revoked_at' => 0, 'opened_at' => 0, 'opens' => 0,
	), $over);
}

function share_links_board_test_channel($over = array())
{
	return array_merge(array('id' => 3, 'name' => 'winter-campaign', 'kind' => 'private', 'archived_at' => 0, 'agent_channel' => 0), $over);
}

// A board card with everything the board carries, the parts the shared
// page must never show among them.
function share_links_board_test_card($over = array())
{
	return array_merge(array(
		'kind' => 'task', 'id' => 4711, 'number' => 'T-138', 'title' => 'Poster for the window', 'status' => 'doing',
		'priority' => 'urgent', 'priority_label' => 'Urgent', 'open' => true,
		'due_date' => '2026-12-09', 'due_label' => '9 Dec', 'due_tone' => 'soon',
		'assignees' => array(array('id' => 77, 'name' => 'Ayla Demir', 'avatar' => '/files/ayla-face.jpg', 'avatar_kind' => 'photo')),
		'progress' => array('done' => 2, 'total' => 5, 'percent' => 40, 'complete' => false),
		'notes_count' => 3, 'files_count' => 2, 'cover_file_id' => 91, 'cover' => '/files/cover-secret.png',
		'delegate' => 'claude', 'delegate_name' => 'Claude', 'stage_id' => 12,
		'labels' => array(
			array('id' => 31, 'name' => 'Print', 'tone' => 'blue', 'scope' => 'channel', 'channel_id' => 3),
			array('id' => 32, 'name' => 'Shop', 'tone' => 'teal'),
			array('id' => 33, 'name' => 'Winter', 'tone' => 'amber'),
			array('id' => 34, 'name' => 'Extra', 'tone' => 'rose'),
		),
	), $over);
}

function test_share_link_board_flag_is_one_only_for_on()
{
	pg_assert_same(1, ws_share_link_board_flag(true));
	pg_assert_same(1, ws_share_link_board_flag('1'));
	pg_assert_same(1, ws_share_link_board_flag(1));
	pg_assert_same(0, ws_share_link_board_flag(false));
	pg_assert_same(0, ws_share_link_board_flag(''));
	pg_assert_same(0, ws_share_link_board_flag('0'));
	pg_assert_same(0, ws_share_link_board_flag('yes please'));
	pg_assert_same(0, ws_share_link_board_flag(array(1)));
}

function test_share_link_board_who_may_share()
{
	// An agent channel: who may post; any other: who manages it.
	pg_assert_true(ws_share_link_board_may_share(true, true, true, false));
	pg_assert_true(!ws_share_link_board_may_share(true, true, false, true));
	pg_assert_true(ws_share_link_board_may_share(true, false, false, true));
	pg_assert_true(!ws_share_link_board_may_share(true, false, true, false));
	// No board, no link.
	pg_assert_true(!ws_share_link_board_may_share(false, false, true, true));
}

function test_share_link_board_state_follows_the_share_links_order()
{
	$channel = share_links_board_test_channel();

	pg_assert_same('open', ws_share_link_board_state(share_links_board_test_link(), 2000, $channel, true));
	pg_assert_same('revoked', ws_share_link_board_state(share_links_board_test_link(array('revoked_at' => 1500, 'expires_at' => 1200)), 2000, null, false));
	pg_assert_same('expired', ws_share_link_board_state(share_links_board_test_link(array('expires_at' => 2000)), 2000, $channel, true));
	pg_assert_same('closed', ws_share_link_board_state(share_links_board_test_link(), 2000, null, true), 'channel gone');
	pg_assert_same('closed', ws_share_link_board_state(share_links_board_test_link(), 2000, share_links_board_test_channel(array('archived_at' => 9)), true), 'archived');
	pg_assert_same('closed', ws_share_link_board_state(share_links_board_test_link(), 2000, $channel, false), 'no board');
	pg_assert_same('closed', ws_share_link_board_state(share_links_board_test_link(array('item_id' => 4)), 2000, $channel, true), 'another channel');
}

function test_share_link_board_card_keeps_only_the_whitelist()
{
	$card = ws_share_link_board_card(share_links_board_test_card(), false);

	pg_assert_same(array('number', 'title', 'done', 'labels', 'more_labels', 'due', 'due_tone', 'steps', 'people'), array_keys($card));
	pg_assert_same('T-138', $card['number']);
	pg_assert_same(array(array('name' => 'Print', 'tone' => 'blue'), array('name' => 'Shop', 'tone' => 'teal'), array('name' => 'Winter', 'tone' => 'amber')), $card['labels']);
	pg_assert_same(1, $card['more_labels']);
	pg_assert_same(array('done' => 2, 'total' => 5, 'percent' => 40), $card['steps']);
	pg_assert_same(array(), $card['people'], 'no people with the switch off');
	pg_assert_same('soon', $card['due_tone']);
	pg_assert_true(!$card['done']);
}

function test_share_link_board_card_people_are_initials_never_a_picture_or_id()
{
	$card = ws_share_link_board_card(share_links_board_test_card(), true);

	pg_assert_same(array(array('name' => 'Ayla Demir', 'initials' => 'AD')), $card['people']);
	pg_assert_same('Ç', ws_share_link_board_initials('çiğdem'));
	pg_assert_same('?', ws_share_link_board_initials('  '));
}

function test_share_link_board_card_without_steps_or_due()
{
	$card = ws_share_link_board_card(share_links_board_test_card(array('progress' => null, 'due_label' => '', 'due_tone' => 'evil', 'labels' => array(), 'open' => false)), false);

	pg_assert_same(null, $card['steps']);
	pg_assert_same('', $card['due_tone']);
	pg_assert_same(0, $card['more_labels']);
	pg_assert_true($card['done']);
}

function test_share_link_board_columns_keep_order_tone_and_count()
{
	$columns = ws_share_link_board_columns(array(
		array('key' => 'stage:12', 'title' => 'Design', 'stage' => array('id' => 12, 'tone' => 'blue'), 'items' => array(share_links_board_test_card(), share_links_board_test_card(array('number' => 'T-141')))),
		array('key' => 'done', 'title' => 'Done', 'stage' => array('id' => 0, 'tone' => 'nonsense'), 'items' => array()),
	), false);

	pg_assert_same(array('Design', 'Done'), array_column($columns, 'title'));
	pg_assert_same(array('blue', 'gray'), array_column($columns, 'tone'));
	pg_assert_same(array(2, 0), array_column($columns, 'count'));
	pg_assert_same(array('title', 'tone', 'count', 'cards'), array_keys($columns[0]));
}

function test_share_link_board_counts_the_tasks_it_leaves_out()
{
	$columns = ws_share_link_board_columns(array(
		array('title' => 'To do', 'stage' => array('tone' => 'blue'), 'items' => array(share_links_board_test_card(), share_links_board_test_card()), 'total' => 840),
		array('title' => 'Waiting', 'stage' => array('tone' => 'gray'), 'items' => array(share_links_board_test_card()), 'total' => 1),
	), false);
	$html = ws_share_link_board_html('Kodpen', 'winter-campaign', $columns, 5000);

	pg_assert_same(array(840, 1), array_column($columns, 'count'), 'every task of the column, its card on the page or not');
	pg_assert_contains('<span class="pg-sb-count">840</span>', $html);
	pg_assert_same(1, substr_count($html, 'class="pg-sb-part"'), 'only the column that shows a part says so');
	pg_assert_contains('<div class="pg-sb-part">' . h(lang(array('string' => '{var:1} of {var:2} tasks', 'vars' => array(2, 840)))) . '</div>', $html);
}

function test_share_link_board_page_without_names_holds_no_person_id_or_file()
{
	$columns = ws_share_link_board_columns(array(
		array('title' => 'Design', 'stage' => array('tone' => 'blue'), 'items' => array(share_links_board_test_card())),
	), false);
	$html = ws_share_link_board_html('Kodpen', 'winter-campaign', $columns, 5000);

	pg_assert_contains('Poster for the window', $html);
	pg_assert_contains('>T-138<', $html);
	pg_assert_contains('9 Dec', $html);
	pg_assert_contains('2/5', $html);

	foreach (array('Ayla', 'AD<', '4711', '77', '/files/', 'cover', 'Urgent', 'urgent', 'Claude', 'data-id', 'href="/', 'user', 'avatar', '12', '31') as $absent) {
		pg_assert_true(strpos($html, $absent) === false, $absent . ' must not stand in the page');
	}
}

function test_share_link_board_page_with_names_shows_initials_only()
{
	$columns = ws_share_link_board_columns(array(
		array('title' => 'Design', 'stage' => array('tone' => 'blue'), 'items' => array(share_links_board_test_card())),
	), true);
	$html = ws_share_link_board_html('Kodpen', 'winter-campaign', $columns, 5000);

	pg_assert_contains('title="Ayla Demir">AD<', $html);
	pg_assert_true(strpos($html, '/files/') === false);
	pg_assert_true(strpos($html, '77') === false);
}

function test_share_link_board_page_escapes_what_people_wrote()
{
	$columns = ws_share_link_board_columns(array(
		array('title' => '<b>x</b>', 'stage' => array('tone' => 'blue'), 'items' => array(share_links_board_test_card(array('title' => '<script>alert(1)</script>')))),
	), false);
	$html = ws_share_link_board_html('<i>', '"><img>', $columns, 5000);

	pg_assert_true(strpos($html, '<script>') === false);
	pg_assert_true(strpos($html, '<b>x</b>') === false);
	pg_assert_true(strpos($html, '"><img>') === false);
}

function test_share_link_kind_icon_of_a_board()
{
	pg_assert_same('bi-kanban', ws_share_link_kind_icon('board'));
}

function test_share_link_board_mark_never_carries_the_address()
{
	$mark = ws_share_link_board_mark(share_links_board_test_link(array('opens' => 4, 'show_people' => 1)), true);

	pg_assert_same(array('id', 'until_at', 'until', 'opened', 'show_people', 'can_revoke'), array_keys($mark));
	pg_assert_true($mark['show_people']);
}

function test_share_link_board_route_sits_beside_the_share_links()
{
	$routes = array();

	foreach (ws_share_link_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_true(isset($routes['workspace.share_links.board']));
	pg_assert_same('POST', $routes['workspace.share_links.board']['method']);
	pg_assert_same('/workspace/channels/{id}/share-links', $routes['workspace.share_links.board']['path']);
	pg_assert_true(!empty($routes['workspace.share_links.board']['dry_run']));
	pg_assert_same(array('url'), $routes['workspace.share_links.board']['idempotency_redact']);
	pg_assert_same(array('id', 'days', 'show_people'), array_column($routes['workspace.share_links.board']['params'], 'name'));
}

function test_share_link_board_api_shows_the_switch()
{
	$present = ws_api_share_link_present(share_links_board_test_link(array('show_people' => 1)), 'open', 'the board');

	pg_assert_true($present['show_people'] === true);
	pg_assert_same(0, $present['message_id']);
	pg_assert_same(array_keys(ws_api_share_link_schema()), array_keys($present));
}

// Upright paper is as narrow as a phone: the phone's picker, one column at a
// time, must not reach it, and the columns wrap where a screen would scroll.
function test_share_link_board_prints_every_column()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/workspace_guest.css');
	$picker = (int) strpos($css, '.pg-sb-cols:has(.pg-sb-col:target)');
	$before = substr($css, 0, $picker);
	pg_assert_contains('@media screen and (max-width: 767.98px)', substr($before, (int) strrpos($before, '@media'), 60), 'the picker is for a screen');

	$print = strrpos($css, '@media print');
	pg_assert_true($print !== false, 'a print block');
	$block = substr($css, (int) $print);
	pg_assert_contains('grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr))', $block, 'columns wrap');
	pg_assert_contains('overflow: visible', $block, 'nothing scrolls away');
	pg_assert_contains('break-inside: avoid', $block, 'a card stays whole');
}

// A wide table and a long piece of code scroll in their own box on a screen;
// on paper what is outside the box would be lost.
function test_guest_page_prints_wide_tables_and_long_code_whole()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/workspace_guest.css');
	$block = substr($css, (int) strrpos($css, '@media print'));
	pg_assert_true(preg_match('/\.ws-table-wrap,\s*\.ws-code pre\s*\{[^}]*max-height: none;[^}]*overflow: visible;/', $block) === 1, 'both boxes open');
	pg_assert_true(preg_match('/\.ws-code pre\s*\{[^}]*white-space: pre-wrap;/', $block) === 1, 'a long line of code wraps');
}

// The guest's conversation is as high as the window and scrolls inside it:
// on paper only the messages in sight were printed, over the writing box.
function test_guest_conversation_prints_every_message()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/workspace_guest.css');
	$block = substr($css, (int) strrpos($css, '@media print'));
	pg_assert_true(preg_match('/html,\s*body\.pg-guest,\s*\.pg-guest-app\s*\{\s*height: auto;/', $block) === 1, 'the page grows');
	pg_assert_true(preg_match('/\.pg-guest-log\s*\{[^}]*display: block;[^}]*overflow: visible;/', $block) === 1, 'the messages do not scroll');
	pg_assert_true(preg_match('/\.pg-guest-foot,\s*\.pg-guest-actions\s*\{\s*display: none;/', $block) === 1, 'no writing box');
	pg_assert_contains('color-scheme: light !important', $block, 'dark words on white');
}
