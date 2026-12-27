<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Escape in the assistant's windows (assets/js/pg_assistant_panel.js,
 * pg_assistant_talk.js escapeOpen(), pg_image_editor_assistant.js, designer_ai.js): the key
 * closes only the topmost window, drawer, menu or box, also when that one
 * lost the focus; and for the assistant's stylesheets: a class one of them
 * lays out has one use.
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

function assistant_escape_test_source($path)
{
	return str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/' . $path));
}

// The column's own handler, run in Node over stand-ins of the page: each case
// says which windows and parts stand open and where the focus is; the answer
// is what the press closed. Null without node.
function assistant_escape_test_run()
{
	$node = trim((string) @shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$panel = assistant_escape_test_source('js/pg_assistant_panel.js');
	$from = strpos($panel, "        function windowAbove() {\n");
	$from = ($from === false) ? strpos($panel, "        // Escape shuts the column where") : $from;
	$to = strpos($panel, "        // Opened by another part of the screen.");
	$talk = assistant_escape_test_source('js/pg_assistant_talk.js');
	$start = strpos($talk, "    var handing = false;\n");
	$end = strpos($talk, "    window.pgAssistantTalk = {");

	if (($from === false) || ($to === false)) {
		return 'the handler is not found';
	}

	$js = (($start === false) ? "function escapeOpen() { return false; }\n" : substr($talk, $start, $end - $start))
		. "var pgAssistantTalk = {escapeOpen: escapeOpen};\n"
		. 'function press(page) {' . <<<'JS'

    var closed = [], handler = null, body = {}, field = {};
    var column = {contains: function (node) { return node === field; }};
    function part(one) {
        return {
            contains: function (node) { return !!one.holds && (node === column); },
            getClientRects: function () { return one.unseen ? [] : [1]; },
            dispatchEvent: function (event) {
                if (one.drawn) { handler(event); return true; }
                closed.push(one.name);
                return false;
            }
        };
    }
    var windows = (page.windows || []).map(part), parts = (page.parts || []).map(part);
    var document = {
        body: body,
        activeElement: page.field ? field : (page.elsewhere ? {} : body),
        querySelectorAll: function (selector) { return (selector === "dialog[open]") ? windows : parts; },
        addEventListener: function (name, call) { handler = call; }
    };
    function isOpen() { return true; }
    function over() { return !page.docked; }
    function host() { return page.hosted ? {tagName: "DIALOG"} : null; }
    function shut() { closed.push("column"); }
    function KeyboardEvent(name, about) { this.key = about.key; this.defaultPrevented = false; }
    global.KeyboardEvent = KeyboardEvent;

JS
		. substr($panel, $from, $to - $from) . <<<'JS'

    handler({key: "Escape", defaultPrevented: false, isTrusted: true});
    return closed.join("+");
}
var ring = {name: "ring"}, line = {name: "line"};
console.log(JSON.stringify([
    press({}),
    press({field: true}),
    press({elsewhere: true}),
    press({docked: true}),
    press({windows: [{name: "compare"}]}),
    press({windows: [{name: "flow", holds: true}]}),
    press({parts: [ring]}),
    press({parts: [ring], field: true}),
    press({parts: [ring, line]}),
    press({parts: [line, {name: "shut", unseen: true}]}),
    press({parts: [{name: "example", drawn: true}]}),
    press({windows: [{name: "compare"}], parts: [ring]}),
    press({hosted: true, parts: [ring]})
]));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgesc');
	file_put_contents($file, $js);
	$out = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	@unlink($file);

	return $out;
}

function test_assistant_escape_closes_the_topmost_only()
{
	$out = assistant_escape_test_run();

	if ($out === null) {
		return;
	}

	$got = json_decode($out, true);
	pg_assert_true(is_array($got), 'the handler runs: ' . $out);

	$cases = array(
		array('nothing over the column: the column', 'column'),
		array('the same from its field', 'column'),
		array('the focus on another part of the page: nothing', ''),
		array('docked: nothing', ''),
		array('a window over the column is closed by pg_ui.js, the column stays', ''),
		array('a window the column lives in holds nothing back', 'column'),
		array('a box that lost the focus closes, the column stays', 'ring'),
		array('the same with the focus in the field', 'ring'),
		array('the last open part first', 'line'),
		array('a part that is not on the screen is passed over', 'line'),
		array('a drawn example of a menu holds nothing back', 'column'),
		array('a window goes before a box', ''),
		array('inside a window the key is the window\'s', ''),
	);

	foreach ($cases as $i => $case) {
		pg_assert_same($case[1], isset($got[$i]) ? $got[$i] : null, $case[0]);
	}
}

function test_assistant_escape_in_the_canvas()
{
	$js = assistant_escape_test_source('js/pg_image_editor_assistant.js');

	pg_assert_contains("Editor.escapes.unshift(function () {\n        return !!this.assistTalk && window.pgAssistantTalk.escapeOpen(this.dialog);", $js, 'an open box of the talk goes before the canvas');
	pg_assert_contains('escapeOpen: escapeOpen};', assistant_escape_test_source('js/pg_assistant_talk.js'), 'both windows ask the talk\'s script');
}

function test_assistant_escape_in_the_studio()
{
	$js = assistant_escape_test_source('js/designer_ai.js');
	$from = strpos($js, "if (e.key !== 'Escape' || document.activeElement !== document.body || document.querySelector('dialog[open]'))");
	pg_assert_true($from !== false, 'a box of the tab that lost the focus is closed on the document');

	$part = substr($js, (int) $from, 900);
	foreach (array('agentMenu(false);', 'plusMenu(false);', 'state.ringOpen = false;') as $closes) {
		pg_assert_contains($closes, $part, 'the open one closes: ' . $closes);
	}
	pg_assert_contains("e.preventDefault();\n        }, true);", $part, 'first, so the panel under it (which passes over a taken key) stays');
}

// A class one sheet lays out (display in a rule of its own) and another sheet
// names too is one part of the look in both: the ones that are, by name.
// Any other is a name used twice, and the second use takes the first's layout.
function test_assistant_classes_have_one_use()
{
	$same = array(
		'pg-assistant-about',       // the talk's parts, hidden behind the
		'pg-assistant-context-row', // list of earlier conversations
		'pg-assistant-foot',
		'pg-assistant-line',        // a line, also in an earlier conversation
		'pg-assistant-talk',
	);
	$laid = array();
	$named = array();

	foreach (array('backend_assistant_context', 'backend_assistant_conversations', 'backend_ws_assist', 'backend') as $sheet) {
		$css = preg_replace('~/\*.*?\*/~s', '', assistant_escape_test_source('css/' . $sheet . '.src.css'));
		preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $rules, PREG_SET_ORDER);

		foreach ($rules as $rule) {
			preg_match_all('~\.(pg-assistant-[a-z0-9-]+)~', $rule[1], $names);
			foreach ($names[1] as $name) {
				$named[$name][$sheet] = true;
			}
			if (preg_match('~(^|;|\s)display:~', $rule[2])) {
				foreach (explode(',', $rule[1]) as $selector) {
					if (preg_match('~^\.(pg-assistant-[a-z0-9-]+)$~', trim($selector), $own)) {
						$laid[$own[1]] = true;
					}
				}
			}
		}
	}

	pg_assert_true(isset($laid['pg-assistant-leaves-row']), 'the row of the leaves given is laid out under a name of its own');

	$twice = array();
	foreach (array_keys($laid) as $name) {
		if ((count($named[$name]) > 1) && !in_array($name, $same, true)) {
			$twice[] = $name;
		}
	}
	pg_assert_same(array(), $twice, 'a class laid out in one sheet and used for another part in a second');

	pg_assert_contains('"pg-assistant-leaves-row"', assistant_escape_test_source('js/pg_assistant_context.js'), 'the row carries it');
}
