<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the menus of the Workspace writing box on a phone: a change of
 * the window's height only (the keyboard going down) moves a menu standing
 * by a button of the box (ctxAfterChange(), cut out of
 * assets/js/workspace.js and run under Node, skipped on a machine without
 * Node), a new width or any other menu closes it, and every tool of the box
 * marks its menu as one that follows its button. A message's menu opened by
 * a long press while the keyboard is up follows its row while the keyboard
 * settles (ctxAfterScroll()), then a scroll of the list closes it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_composer_menu_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
}

// The body of the named function, up to the next function at the same indentation.
function workspace_composer_menu_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, $name . '() is in workspace.js');
	$to = strpos($source, "\n    function ", $from + 10);

	return substr($source, $from, $to === false ? null : $to - $from);
}

// Runs a JavaScript expression over the cut function; null without Node.
function workspace_composer_menu_test_run($expr)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = workspace_composer_menu_test_source();
	$script = workspace_composer_menu_test_function($source, 'ctxAfterChange') . "\n"
		. workspace_composer_menu_test_function($source, 'ctxAfterScroll') . "\n"
		. workspace_composer_menu_test_function($source, 'typingField') . "\n"
		. 'console.log(JSON.stringify(' . $expr . '));';
	$file = tempnam(sys_get_temp_dir(), 'pgwsmenu');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_composer_menu_follows_a_height_change()
{
	$got = workspace_composer_menu_test_run('[ctxAfterChange(390, 390, true), ctxAfterChange(390, 390, false), ctxAfterChange(390, 844, true), ctxAfterChange(844, 390, false)]');

	if ($got === null) {
		return;
	}

	pg_assert_same('place', $got[0], 'the keyboard going down moves a menu of the box');
	pg_assert_same('close', $got[1], 'a menu of a message row still closes');
	pg_assert_same('close', $got[2], 'a turn of the phone closes a menu of the box');
	pg_assert_same('close', $got[3], 'a new width closes any menu');
}

function test_workspace_composer_menu_tools_follow_their_button()
{
	$source = workspace_composer_menu_test_source();

	// A tool that waits in the phone's sheet lends "+" its place
	// (shownTool()); Send later always stands in the row.
	foreach (array('attach', 'emoji', 'insert') as $button) {
		pg_assert_contains('var at = shownTool(' . $button . ');', $source, 'the ' . $button . ' menu of the box stands by its button');
	}

	pg_assert_true(substr_count($source, 'ctxFollow(at);') >= 3, 'each follows the button it stands by');
	pg_assert_contains('ctxFollow(later);', $source, 'the later menu of the box stands by its button');

	pg_assert_contains('ctxSettle(x, asked, above);', workspace_composer_menu_test_function($source, 'ctxMenu'), 'a menu takes its anchor');
	pg_assert_contains('ctxSettle(x, asked, above);', workspace_composer_menu_test_function($source, 'floatBox'), 'a floating box takes its anchor');
	pg_assert_true(strpos($source, "window.addEventListener('resize', closeCtx);") === false, 'a resize no longer closes every menu');
}

function test_workspace_composer_menu_message_menu_settles_with_the_keyboard()
{
	$got = workspace_composer_menu_test_run('['
		. 'ctxAfterScroll(true, false, 5000, 5000),'
		. 'ctxAfterScroll(true, true, 100, 5000),'
		. 'ctxAfterScroll(true, true, 2000, 200),'
		. 'ctxAfterScroll(true, true, 2000, 2000),'
		. 'ctxAfterScroll(false, false, 100, 5000),'
		. 'ctxAfterScroll(false, false, 2000, 200),'
		. 'ctxAfterScroll(false, false, 2000, 2000)'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same('place', $got[0], 'a menu of the box always follows its button');
	pg_assert_same('place', $got[1], 'a message menu follows its row just after opening');
	pg_assert_same('place', $got[2], 'a message menu follows its row while the keyboard goes down');
	pg_assert_same('close', $got[3], 'a scroll closes a message menu once the keyboard has settled');
	pg_assert_same('keep', $got[4], 'any other menu is kept just after opening');
	pg_assert_same('close', $got[5], 'any other menu closes on a scroll after opening');
	pg_assert_same('close', $got[6], 'any other menu closes on a later scroll');
}

function test_workspace_composer_menu_typing_field()
{
	$got = workspace_composer_menu_test_run('['
		. 'typingField({ tagName: "TEXTAREA" }),'
		. 'typingField({ tagName: "INPUT", type: "text" }),'
		. 'typingField({ tagName: "INPUT", type: "checkbox" }),'
		. 'typingField({ tagName: "DIV", isContentEditable: true }),'
		. 'typingField({ tagName: "BUTTON" }),'
		. 'typingField(null)'
		. ']');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(true, true, false, true, false, false), $got, 'only a field the keyboard is up for counts');
}

function test_workspace_composer_menu_long_press_follows_with_the_keyboard()
{
	$on = workspace_composer_menu_test_function(workspace_composer_menu_test_source(), 'onContext');

	pg_assert_contains('typing = typingField(document.activeElement);', $on, 'a long press notes whether the keyboard is up');
	pg_assert_contains('ctxFollow(node, true);', $on, 'with the keyboard up the menu follows the row');
}
