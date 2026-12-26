<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the layer the floating parts of the Assistant column go into
 * (assets/js/pg_assistant_talk.js floatHost(), openMenu(), copyByHand(),
 * #21278): the window the talk sits in, so a line's menu and its emoji row
 * stand above the Artifact Canvas or a panel dialog, and a press beside the
 * menu closes the menu alone.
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

// The scripts that draw the talk and its cards, by file name.
function assistant_floating_layers_test_scripts()
{
	$out = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_*.js') as $path) {
		if (substr($path, -7) !== '.min.js') {
			$out[basename($path)] = (string) pg_test_read_source($path);
		}
	}

	return $out;
}

// One function of mount() in pg_assistant_talk.js, or ''.
function assistant_floating_layers_test_function($name)
{
	$source = assistant_floating_layers_test_scripts()['pg_assistant_talk.js'];

	return preg_match('/\n        function ' . preg_quote($name, '/') . '\([^)]*\) \{\n.*?\n        \}\n/s', $source, $match) ? $match[0] : '';
}

function test_assistant_floating_layers_only_dialogs_hang_off_the_body()
{
	$found = array();

	foreach (assistant_floating_layers_test_scripts() as $file => $source) {
		preg_match_all('/document\.body\.appendChild\(([^;]*)\);/', $source, $matches);
		foreach ($matches[1] as $what) {
			$found[] = $file . ' ' . $what;
		}
	}
	sort($found);

	// A dialog opens in the browser's top layer by itself; the link of a
	// download is pressed by the script and never seen.
	pg_assert_same(array(
		'pg_assistant_cards.js compareDialog.root',
		'pg_assistant_cards.js docDialogs[kind].root',
		'pg_assistant_pieces.js link',
	), $found, 'a floating part goes into floatHost(), not the body');
}

function test_assistant_floating_layers_follow_the_window()
{
	$host = assistant_floating_layers_test_function('floatHost');

	pg_assert_contains('pgUI.overlayHost(holder)', $host, 'the open dialog that holds the talk, else the body');
	pg_assert_contains('floatHost().appendChild(list);', assistant_floating_layers_test_function('openMenu'));
	pg_assert_contains('floatHost().appendChild(area);', assistant_floating_layers_test_function('copyByHand'), 'outside the window the page is inert and nothing can be selected');
}

function test_assistant_floating_layers_presses_and_bar()
{
	$source = assistant_floating_layers_test_scripts()['pg_assistant_talk.js'];

	pg_assert_contains('window.addEventListener("pointerdown", pressOutside, true);', $source, 'the canvas\'s stage lets no mousedown through');
	$cards = assistant_floating_layers_test_scripts()['pg_assistant_cards.js'];
	pg_assert_contains('window.addEventListener("pointerdown", beside, true);', $cards, 'the stage keeps the focus, so the picker hears the press itself');
	pg_assert_contains('window.removeEventListener("pointerdown", beside, true);', $cards);
	pg_assert_true((bool) preg_match('/\.pg-assistant-ctx \.menu-item \{\s*white-space: normal;/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css')), 'a long label wraps inside the menu');
	pg_assert_contains('bar.scrollIntoView({block: "nearest"});', $source, 'the bar of the last line, tapped, is brought above the log\'s edge');
}

function test_assistant_floating_layers_run()
{
	@exec('node --version 2>&1', $version, $code);

	if (!function_exists('exec') || ($code !== 0)) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	$source = assistant_floating_layers_test_function('floatHost')
		. assistant_floating_layers_test_function('copyByHand')
		. assistant_floating_layers_test_function('pressOutside');
	$script = <<<'JS'
var out = {}, said = [];
function box(tag) {
	return {tagName: tag, children: [], isConnected: true, heard: {},
		appendChild: function (n) { this.children.push(n); said.push(tag + " takes " + n.tagName); },
		contains: function (n) { return (n === this) || ((tag === "DIALOG") && (n === holder)); },
		addEventListener: function (name, fn) { this.heard[name] = fn; },
		removeEventListener: function (name) { delete this.heard[name]; },
		focus: function () { document.activeElement = this; }};
}
var body = box("BODY"), dialog = box("DIALOG"), line = box("DIV"), holder = {name: "talk"}, partShown = false, talkBox = {click: function () { said.push("talk pressed"); }}, menu = null;
var full = box("SECTION");
var document = {body: body, fullscreenElement: null, activeElement: line, execCommand: function () { said.push("copy"); }};
var window = {}, letGo = null;
var pgUI = null;
function el(tag) { var n = box(tag.toUpperCase()); n.select = function () { document.activeElement = n; }; n.remove = function () { document.activeElement = body; }; return n; }
function closeMenu() { if (menu) { menu = null; said.push("closed"); } }
function partOpen() { return partShown; }
JS;
	$script .= "\n" . $source . <<<'JS'

out.bare = floatHost() === body;
pgUI = window.pgUI = {overlayHost: function (n) { return (n === holder) ? dialog : body; }};
out.window = floatHost() === dialog;
document.fullscreenElement = full;
out.video = floatHost() === dialog;
full.contains = function () { return true; };
out.full = floatHost() === full;
document.fullscreenElement = null;
copyByHand("words");
out.focus = document.activeElement === line;

// A press on the window's backdrop: the menu closes, the click that would
// close the window is held once; the next one is the window's again.
function click() { var e = {stopped: false, stopImmediatePropagation: function () { this.stopped = true; }}; if (dialog.heard.click) { dialog.heard.click(e); } return e.stopped; }
menu = box("UL");
pressOutside({target: menu});
out.inside = menu !== null;
pressOutside({target: dialog});
out.closed = menu === null;
out.held = click();
out.next = click();
menu = box("UL");
pressOutside({target: dialog});
pressOutside({target: line});
out.dragged = click();
menu = box("UL");
pressOutside({target: line});
out.elsewhere = click();
pressOutside({target: dialog});
out.none = click();
partShown = true;
pressOutside({target: dialog});
out.part = click();
partShown = false;
menu = box("UL");
pressOutside({target: box("DIALOG")});
out.other = click();
out.said = said;
console.log(JSON.stringify(out));
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgfloat');
	file_put_contents($file, $script);
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);
	$got = json_decode(implode("\n", $lines), true);

	pg_assert_same(0, $code, implode("\n", $lines));
	pg_assert_true($got['bare'], 'no pgUI: the body');
	pg_assert_true($got['window'], 'the window that holds the talk');
	pg_assert_true($got['full'], 'the canvas full screen: its box lies over its own window');
	pg_assert_true($got['video'], 'a full screen the talk is not in is no host');
	pg_assert_true($got['focus'], 'copying by hand gives the focus back');
	pg_assert_true($got['inside'], 'a press inside leaves the menu');
	pg_assert_true($got['closed'], 'a press on the backdrop closes the menu');
	pg_assert_true($got['held'], 'and not the window under it');
	pg_assert_false($got['next'], 'the next press on the backdrop is the window\'s');
	pg_assert_false($got['dragged'], 'a click that never came is not held at the next press');
	pg_assert_false($got['elsewhere'], 'a press elsewhere holds nothing');
	pg_assert_false($got['none'], 'nothing open: the window takes its own press');
	pg_assert_true($got['part'], 'the picker or another part open: the window stays');
	pg_assert_false($got['other'], 'a window the talk is not in is not kept');
	pg_assert_same(array('DIALOG takes TEXTAREA', 'copy', 'closed', 'talk pressed', 'closed', 'closed', 'talk pressed', 'closed'), $got['said'], 'the open parts hear a press on the talk');
}
