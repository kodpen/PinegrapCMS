<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the row of tools under a message on a phone
 * (assets/js/workspace.js, assets/css/backend.src.css): it stands in the
 * conversation, so it opens and folds with the click or the keys and never
 * with the focus a press moves, or the tap on a button of another message is
 * lost; and the conversation waits for the finger before it goes down to a
 * new line. The two functions run under node on small stand-ins.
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

// One function or method of workspace.js by its first line and its closing
// line, or ''.
function workspace_message_tools_tap_test_part($first, $last)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$from = strpos($source, $first);
	$to = ($from === false) ? false : strpos($source, "\n" . $last . "\n", $from);

	return ($to === false) ? '' : substr($source, $from, $to - $from + strlen($last) + 1);
}

// Runs a script under node; its JSON answer, null when node is missing.
function workspace_message_tools_tap_test_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgwstap');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_workspace_message_tools_do_not_follow_the_focus_on_a_phone()
{
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_true((bool) preg_match('/\n  \.ws-msg-tools,\n([^{}]*)\{([^}]*)\}\s*([^{}]*)\{([^}]*)\}/', $css, $m), 'the phone\'s rules of the row are found');
	pg_assert_contains('.ws-msg:focus-within .ws-msg-tools', $m[1], 'the focus alone keeps the row shut');
	pg_assert_contains('display: none', $m[2]);
	pg_assert_contains('.ws-msg.ws-msg-active .ws-msg-tools', $m[3], 'a tap opens it');
	pg_assert_contains('.ws-msg.ws-msg-keyed .ws-msg-tools', $m[3], 'the keys open it');
	pg_assert_contains('display: flex', $m[4]);
}

// Two messages of a stand-in pane: which of them has its row open after each
// step.
function test_workspace_message_tools_row_waits_for_the_click()
{
	$keys = workspace_message_tools_tap_test_part('    function messageKeys(pane) {', '    }');
	$place = workspace_message_tools_tap_test_part('    function keepPlace(node, change) {', '    }');

	pg_assert_true($keys !== '', 'messageKeys() is found');
	pg_assert_true($place !== '', 'keepPlace() is found');

	$run = workspace_message_tools_tap_test_node('var window = {}, pressedLast = false, heard = {}, open;' . "\n"
		. $place . "\n" . $keys . "\n"
		. <<<'JS'
function message(name) {
	var classes = { 'ws-msg': true };
	return { name: name, tabIndex: -1,
		classList: { contains: function (c) { return !!classes[c]; }, add: function (c) { classes[c] = true; }, remove: function (c) { delete classes[c]; } },
		closest: function (q) { return (q === '.ws-pane') ? pane : this; },
		// The second message moves up by the row's height when it folds.
		getBoundingClientRect: function () { return { top: (name === 'b' && a.classList.contains('ws-msg-keyed')) ? 582 : 535 }; } };
}
var pane = { scrollTop: 100, contains: function (n) { return n === a || n === b; },
	addEventListener: function (type, run) { heard[type] = run; },
	querySelectorAll: function (q) { return [a, b].filter(function (n) { return q !== '.ws-msg-keyed' || n.classList.contains('ws-msg-keyed'); }); },
	querySelector: function (q) { return this.querySelectorAll(q)[0] || null; } };
var a = message('a'), b = message('b'), steps = {};
function rows() { return [a, b].filter(function (n) { return n.classList.contains('ws-msg-keyed'); }).map(function (n) { return n.name; }).join(); }
messageKeys(pane);
heard.focusin({ target: a }); steps.keys = rows();
pressedLast = true;
heard.focusout({ target: a, relatedTarget: b }); heard.focusin({ target: b }); steps.pressed = rows();
steps.before = pane.scrollTop;
heard.click({ target: b }); steps.clicked = rows(); steps.after = pane.scrollTop;
heard.focusin({ target: a }); steps.pressAlone = rows();
pressedLast = false;
heard.focusin({ target: a }); heard.click({ target: a }); steps.enter = rows();
heard.focusout({ target: a, relatedTarget: null }); steps.left = rows();
console.log(JSON.stringify(steps));
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('a', $run['keys'], 'a focus moved by the keys opens the row');
	pg_assert_same('a', $run['pressed'], 'the row stays while a press moves the focus: nothing moves before the click');
	pg_assert_same('', $run['clicked'], 'the click folds it');
	pg_assert_same(47, $run['before'] - $run['after'], 'the clicked message stays where it was on the screen');
	pg_assert_same('', $run['pressAlone'], 'a focus moved by a press opens no row');
	pg_assert_same('a', $run['enter'], 'Enter on a control keeps its message\'s row');
	pg_assert_same('', $run['left'], 'the row folds when the keys leave the conversation');
}

function test_workspace_conversation_waits_for_the_finger()
{
	$end = workspace_message_tools_tap_test_part('    function followEnd(state, event) {', '    }');
	$event = workspace_message_tools_tap_test_part('        followEvent: function (type) {', '        },');

	pg_assert_true($end !== '' && $event !== '', 'followEnd() and followEvent() are found');

	$run = workspace_message_tools_tap_test_node($end . "\n" . 'var screen = {' . $event . "\n"
		. <<<'JS'
	drawJump: function () {}, nearEnd: function () { return this.near; }, near: true,
	atEnd: true, endHeight: 1000, fingerOn: true, grewUnderFinger: false,
	pane: { scrollTop: 400, scrollHeight: 1000, clientHeight: 600 } };
var steps = {};
screen.pane.scrollHeight = 1060;
screen.followEvent('stick'); steps.newLine = [screen.pane.scrollTop, screen.atEnd, screen.grewUnderFinger];
screen.near = false; screen.followEvent('scroll'); steps.scrolledUp = [screen.pane.scrollTop, screen.atEnd];
screen.fingerOn = false; screen.followEvent('grow'); steps.offAbove = [screen.pane.scrollTop, screen.atEnd];
screen.atEnd = true; screen.followEvent('grow'); steps.offAtEnd = [screen.pane.scrollTop, screen.atEnd];
console.log(JSON.stringify(steps));
JS
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(400, true, true), $run['newLine'], 'a new line moves nothing under the finger and is kept for later');
	pg_assert_same(array(400, false), $run['scrolledUp'], 'the finger\'s own scroll up is the reader leaving the end');
	pg_assert_same(array(400, false), $run['offAbove'], 'who left the end stays');
	pg_assert_same(array(1060, true), $run['offAtEnd'], 'who follows the end goes down once the finger is off');
}
