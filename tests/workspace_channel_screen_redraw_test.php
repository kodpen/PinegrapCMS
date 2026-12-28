<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace channel screen in workspace.js: a refresh of the
 * head replaces the channel's own menu and not the share mark before it,
 * the day is written once a day also where the "New" line stands, a
 * drawer's title breaks inside a long word, and "Create the channel" is
 * held while its request runs. The Node part is skipped where Node cannot
 * run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_agent_card_js_test.php');

// One method of the screen object, from its name to its closing brace.
function workspace_channel_redraw_test_method($name)
{
	return preg_match('/\n        ' . $name . ': function \([^)]*\) \{\n.*?\n        \},\n/s', workspace_agent_card_js_test_source(), $match) ? $match[0] : '';
}

function test_workspace_channel_redraw_head_menu()
{
	$menu = workspace_channel_redraw_test_method('channelMenu');
	$sharing = workspace_channel_redraw_test_method('sharingButton');
	$head = workspace_channel_redraw_test_method('refreshHead');

	pg_assert_true($menu !== '' && $sharing !== '' && $head !== '', 'the methods are in workspace.js');
	pg_assert_contains("el('div', 'pg-menu-wrap ws-head-more')", $menu, 'the channel\'s menu carries a class of its own');
	pg_assert_false(strpos($sharing, 'ws-head-more') !== false, 'the share mark does not carry it');
	pg_assert_contains("querySelector(':scope > .ws-head-more')", $head, 'a refresh of the head finds the menu by it');
	pg_assert_false(strpos(workspace_agent_card_js_test_source(), "querySelector(':scope > .pg-menu-wrap')") !== false, 'nothing takes the first menu of the head for the channel\'s');
}

function test_workspace_channel_redraw_one_day_label()
{
	$draw = workspace_channel_redraw_test_method('drawMessages');
	$append = workspace_channel_redraw_test_method('appendMessage');

	pg_assert_true($draw !== '' && $append !== '', 'the methods are in workspace.js');

	$result = workspace_agent_card_js_test_node(workspace_agent_card_js_test_function('newLineAt') . '
function el(tag, className, text) {
	return { className: className || "", text: text || "", children: [],
		appendChild: function (node) { this.children.push(node); return node; },
		insertBefore: function (node, before) { this.children.splice(this.children.indexOf(before), 0, node); return node; },
		get lastChild() { return this.children[this.children.length - 1]; },
		get lastElementChild() { return this.lastChild; } };
}
function clear(node) { node.children = []; return node; }
function t(key) { return key; }
var methods = {' . $draw . $append . '};
function rows(days, mark) {
	var messages = days.map(function (day, index) { return { id: index + 1, day: day, timestamp: day, kind: "message" }; });
	var screen = Object.assign({
		pane: el("div"), messages: messages, readMark: mark, readMarkUpto: messages.length, readNew: 0,
		drawnInHead: function () { return false; }, foldAppLines: function () {}, drawAppAnswers: function () {}, drawJump: function () {},
		dayKey: function (message) { return message.day; }, dayLineText: function (day) { return "d" + day; },
		messageNode: function (message, previous) { return el("div", "msg", message.id + (previous ? "+" : "")); }
	}, methods);
	screen.drawMessages();
	return screen.pane.children.map(function (node) { return node.className === "ws-new-line" ? "new" : node.text; });
}
console.log(JSON.stringify({ same: rows([1, 1, 1, 1], 2), next: rows([1, 1, 2, 2], 2), none: rows([1, 1, 2], 3) }));
');

	if ($result === null) {
		pg_assert_true(true, 'Node is not here; the rows are checked where it runs');
		return;
	}

	pg_assert_same(array('d1', '1', '2+', 'new', '3', '4+'), $result['same'], 'in the middle of a day the "New" line stands alone, and its message starts a run');
	pg_assert_same(array('d1', '1', '2+', 'd2', 'new', '3', '4+'), $result['next'], 'on a new day the line stands under the day');
	pg_assert_same(array('d1', '1', '2+', 'd2', '3'), $result['none'], 'with nothing new each day is written once');
}

function test_workspace_channel_redraw_drawer_title_breaks()
{
	pg_assert_contains('<h5 class="drawer-title text-break">', workspace_agent_card_js_test_function('offcanvas'), 'a long word does not widen the drawer');
}

function test_workspace_channel_redraw_create_is_held()
{
	$form = workspace_agent_card_js_test_function('channelForm');
	$held = strpos($form, 'save.disabled = true;');
	$sent = strpos($form, "api('ws_channel_create', data)");
	$refused = strpos($form, '.catch(function (error) {', (int) $sent);

	pg_assert_true($held !== false && $sent !== false && $held < $sent, 'the button is held before the request goes');
	pg_assert_true($refused !== false && strpos($form, 'save.disabled = false;', $refused) !== false, 'and given back when the server refuses');
}
