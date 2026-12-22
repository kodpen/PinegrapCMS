<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the Workspace from the keyboard: messages carry one roving
 * Tab stop and a name, a menu raised from the keyboard opens at the message,
 * the context menu gives focus back to what opened it, closes on Tab, knows
 * Home and End and says which choice is on, its button openers announce the
 * menu, and the floating boxes (Insert table) give focus back too.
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

function workspace_context_menu_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

// The text of a function of workspace.js, from its head to the next
// function at the same indent.
function workspace_context_menu_function($source, $head)
{
	$start = strpos($source, $head);

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n    function ", $start + strlen($head));

	return substr($source, $start, ($end === false) ? strlen($source) : $end - $start);
}

// A message is an article named by its sender and time row, in one roving
// Tab stop over the channel pane and the discussion pane.
function test_workspace_messages_take_focus()
{
	$source = workspace_context_menu_source();
	$keys = workspace_context_menu_function($source, 'function messageKeys(pane) {');

	pg_assert_contains("node.setAttribute('role', 'article');", $source);
	pg_assert_contains("node.setAttribute('aria-labelledby', meta.id);", $source);
	pg_assert_contains('node.tabIndex = -1;', $source);
	pg_assert_same(3, substr_count($source, 'messageKeys(pane);'), 'the channel pane, a direct message\'s and the discussion pane');
	pg_assert_contains("event.target.classList.contains('ws-msg')", $keys, 'keys act only on the message itself');

	foreach (array("'ArrowUp'", "'ArrowDown'", "'Home'", "'End'") as $key) {
		pg_assert_contains($key, $keys);
	}

	pg_assert_contains('new MutationObserver(keepStop)', $keys, 'a pane always keeps one Tab stop');
}

// ContextMenu or Shift+F10 raises the native contextmenu: the menu opens
// at the node, not at the pointer.
function test_workspace_keyboard_contextmenu_opens_at_the_node()
{
	$source = workspace_context_menu_source();
	$context = workspace_context_menu_function($source, 'function onContext(node, build) {');

	pg_assert_contains("event.key === 'ContextMenu' || (event.shiftKey && event.key === 'F10')", $source);
	pg_assert_contains('(Date.now() - ctxKeyAt) < 1000', $context);
	pg_assert_contains('node.getBoundingClientRect()', $context);
}

// The menu remembers its opener and gives focus back to it on close.
function test_workspace_ctx_menu_gives_focus_back()
{
	$source = workspace_context_menu_source();
	$close = workspace_context_menu_function($source, 'function closeCtx() {');

	pg_assert_contains('giveFocusBack(opener);', $close);
	pg_assert_contains("opener.setAttribute('aria-expanded', 'false');", $close);
	pg_assert_same(2, substr_count($source, 'takeOpener();'), 'ctxMenu and floatBox remember their opener');
	pg_assert_contains("if (document.activeElement === document.body || !document.activeElement) {\n                        giveFocusBack(opener);", $source, 'after an item that left focus on the page');
}

// Tab closes the menu; Home and End reach the first and the last entry.
function test_workspace_ctx_menu_keys()
{
	$source = workspace_context_menu_source();

	pg_assert_contains("if (event.key === 'Tab' && isMenu) {", $source);
	pg_assert_contains("event.key === 'Home' || event.key === 'End'", $source);
}

// The checked choice is a radio entry that says so; the header names the menu.
function test_workspace_ctx_menu_says_which_choice_is_on()
{
	$menu = workspace_context_menu_function(workspace_context_menu_source(), 'function ctxMenu(x, y, items, above) {');

	pg_assert_contains("entry.setAttribute('role', ('checked' in item) ? (item.tickEnd ? 'menuitemcheckbox' : 'menuitemradio') : 'menuitem');", $menu);
	pg_assert_contains("entry.setAttribute('aria-checked', item.checked ? 'true' : 'false');", $menu);
	pg_assert_contains("header.setAttribute('role', 'none');", $menu);
	pg_assert_contains("menu.setAttribute('aria-label', item.header);", $menu);
}

// An on/off entry ("Use as cover") keeps its icon and wears the tick at the
// right; one of a set of choices wears it in the icon's place.
function test_workspace_ctx_menu_on_off_entry_ticks_at_the_right()
{
	$menu = workspace_context_menu_function(workspace_context_menu_source(), 'function ctxMenu(x, y, items, above) {');

	pg_assert_contains("entry.appendChild(icon((item.checked && !item.tickEnd) ? 'bi-check2' : (item.icon || 'bi-dot'), 'me-3'));", $menu);
	pg_assert_contains("entry.appendChild(icon('bi-check2', 'ws-ctx-tick'));", $menu);
}

// Button openers announce their menu.
function test_workspace_menu_openers_announce_the_menu()
{
	$source = workspace_context_menu_source();

	pg_assert_contains("node.setAttribute('aria-haspopup', 'menu');", workspace_context_menu_function($source, 'function menuButton(node) {'));
	pg_assert_true(substr_count($source, 'menuButton(') >= 10, 'every button opener of a context menu');
}

// The size picker stands in Insert's "Add a table" window, which puts the
// focus on its name or its chosen card once it is shown.
function test_workspace_table_picker_takes_focus()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace_table_window.js';
	$source = is_file($file) ? (string) pg_test_read_source($file) : '';

	pg_assert_true(strpos(workspace_context_menu_source(), "'ws-table-picker'") === false, 'no floating size picker above the composer');
	pg_assert_contains("pgUI[win.kind].on(win.node, 'shown', function () {", $source);
	pg_assert_contains("name.focus({ preventScroll: true });", $source);
}

// Runs the functions given in Node with t() answering its key, and returns
// what the code printed as JSON; null where Node cannot run.
function workspace_context_menu_node(array $functions, $code)
{
	$status = function_exists('exec') ? 0 : 1;
	$out = array();

	if ($status === 0) {
		@exec('node --version 2>&1', $out, $status);
	}

	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgwsmenu') : false;

	if ($file === false) {
		return null;
	}

	$source = workspace_context_menu_source();
	$script = "function t(key) { return key; }\n";

	foreach ($functions as $head) {
		$script .= workspace_context_menu_function($source, $head) . "\n";
	}

	file_put_contents($file, $script . 'console.log(JSON.stringify(' . $code . '));');
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A message's menu in groups: the emoji row, the answers, the copies,
// "Make of it ›" and "More ›" in the parts' order, Edit and Delete after a
// divider; the flat list's dividers go.
function test_workspace_message_menu_groups()
{
	$labels = 'function labels(list) { return list.map(function (item) { return item === "-" ? "-" : (item.emojis ? "emojis" : (item.label + (item.sub ? " > " + labels(item.sub).join(", ") : ""))); }); }';
	$items = '[{emojis: ["a"]}, {label: "Reply", rank: 10}, {label: "Make a task", group: "make", rank: 10}, {label: "Copy the text", rank: 40},'
		. ' {label: "Translate", group: "more", rank: 30}, {label: "Start a discussion", rank: 20}, {label: "Save to my notes", group: "make", rank: 20},'
		. ' {label: "Mark as a decision", group: "make", rank: 30}, {label: "Pin", group: "more", rank: 20}, "-", {label: "Copy the link", rank: 50},'
		. ' {label: "Mark as unread", group: "more", rank: 10}, {label: "View the picture", group: "more", rank: 90}, "-",'
		. ' {label: "Edit", group: "own", rank: 10}, {label: "Delete", group: "own", rank: 30}]';
	$got = workspace_context_menu_node(array('function groupMessageMenu(items) {'), '(function () { ' . $labels . ' return labels(groupMessageMenu(' . $items . ')); })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'emojis', 'Reply', 'Start a discussion', 'Copy the text', 'Copy the link',
		'menu_make > Make a task, Save to my notes, Mark as a decision',
		'more > Mark as unread, Pin, Translate, View the picture',
		'-', 'Edit', 'Delete',
	), $got);
}

// A submenu with one entry left shows it in its place, one with none is
// left out, and no divider stands at the end without the writer's rows:
// a direct message's menu of somebody else's message.
function test_workspace_message_menu_folds_a_lone_entry()
{
	$code = 'groupMessageMenu([{label: "Reply", rank: 10}, {label: "Copy the text", rank: 40}, "-", {label: "Mark as unread", group: "more", rank: 10}]).map(function (item) { return item === "-" ? "-" : item.label + (item.sub ? " >" : ""); })';
	$got = workspace_context_menu_node(array('function groupMessageMenu(items) {'), $code);

	if ($got !== null) {
		pg_assert_same(array('Reply', 'Copy the text', 'Mark as unread'), $got);
	}
}

// A submenu opens at the right of its row, at the left where the window
// has no room, and stays inside the window: on a phone's width with room
// on neither side it keeps to the right edge.
function test_workspace_submenu_stays_in_the_window()
{
	$code = '[subMenuPlace({top: 100}, {left: 50, right: 250}, 200, 150, {width: 1000, height: 800}),'
		. ' subMenuPlace({top: 100}, {left: 700, right: 900}, 200, 150, {width: 1000, height: 800}),'
		. ' subMenuPlace({top: 700}, {left: 0, right: 200}, 200, 150, {width: 360, height: 800})]';
	$got = workspace_context_menu_node(array('function subMenuPlace(row, menu, width, height, room) {'), $code);

	if ($got !== null) {
		pg_assert_same(array(array('x' => 248, 'y' => 94), array('x' => 502, 'y' => 94), array('x' => 152, 'y' => 642)), $got);
	}
}

// The message's menu is grouped wherever it opens; the hover bar keeps its
// tool numbers from the flat list.
function test_workspace_message_menu_is_grouped_everywhere()
{
	$source = workspace_context_menu_source();

	pg_assert_contains('return groupMessageMenu(this.messageActions(message, event));', $source);
	pg_assert_contains("onContext(node, function (event) { return self.messageMenu(message, event); });", $source);
	pg_assert_contains('ctxMenu(box.left, box.bottom + 4, this.messageMenu(message));', $source, 'the bar\'s More');
	pg_assert_contains("this.messageActions(message).filter(function (item) {\n                return (item !== '-') && item.tool && !item.emojis;", $source, 'the bar reads the flat list');
}

// A submenu's row says so; a pointer resting on it or a click opens it
// beside the menu, a touch screen puts it in the list's place under
// "‹ Back"; Right or Enter opens, Left or Escape goes back one list.
function test_workspace_submenu_pointer_touch_and_keys()
{
	$source = workspace_context_menu_source();
	$menu = workspace_context_menu_function($source, 'function ctxMenu(x, y, items, above) {');

	pg_assert_contains("entry.setAttribute('aria-haspopup', 'menu');", $menu);
	pg_assert_contains("row.setAttribute('aria-expanded', 'true');", $menu);
	pg_assert_contains("entry.addEventListener('mouseenter', function () {", $menu, 'a pointer resting on the row');
	pg_assert_contains("if (touchScreen()) {\n                closeSub(false);\n                drill(row, item);", $menu, 'touch: in the list\'s place');
	pg_assert_contains("back.appendChild(document.createTextNode(t('menu_back')));", $menu);
	pg_assert_contains("(event.key === 'ArrowRight' || event.key === 'Enter') && active && active.wsOpenSub", $source);
	pg_assert_contains("event.key === 'ArrowLeft' && (inSub || ctxNode.wsBack)", $source);
	pg_assert_contains("closeSub(false);\n            ctxNode.remove();", workspace_context_menu_function($source, 'function closeCtx() {'), 'the submenu closes with its menu');
	pg_assert_contains("!(ctxSub && ctxSub.contains(event.target))", $source, 'a click in the submenu is not outside');
}

// A message that carries a task answers a right click with the message's
// menu on its row (no hover bar), its card with the task's menu; the menu
// of a task's message offers no "Make a task of it".
function test_workspace_task_message_row_has_a_menu()
{
	$source = workspace_context_menu_source();

	pg_assert_contains("if (!message.deleted) {\n                onContext(node, function (event) { return self.messageMenu(message, event); });\n            }\n\n            if (!message.deleted && message.kind !== 'task') {\n                node.appendChild(self.messageTools(message));", $source, 'the row of every message, a task\'s too, has the message menu');
	pg_assert_contains("if (self.channel.can_post && message.kind !== 'task') {\n                items.push({ icon: 'bi-check2-square', label: t('task_from_message')", $source, 'a task\'s message is not made a task again');
	pg_assert_contains('event.stopPropagation();', workspace_context_menu_function($source, 'function onContext(node, build) {'), 'the card\'s task menu keeps the row\'s menu from opening too');
}
