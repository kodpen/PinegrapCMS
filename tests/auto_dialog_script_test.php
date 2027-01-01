<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's pop-up script run in Node: software.show_auto_dialog() and
 * software.open_dialog() taken out of frontend.src.js and of the
 * hand-patched frontend.min.js and run against a small stand-in of the
 * page, so both scripts are held to the same behaviour. Skipped where Node
 * cannot run.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/auto_dialogs.php');

// One method of the software object, `name: function(…) {…}` in the source
// or `name:function(…){…}` in the bundle, read up to its closing brace;
// strings and comments are stepped over. '' when it is not found.
function auto_dialog_script_test_method($source, $name)
{
	if (!preg_match('/\b' . preg_quote($name, '/') . ':\s*function\s*\(/', $source, $found, PREG_OFFSET_CAPTURE)) {
		return '';
	}

	$start = $found[0][1] + strlen($name) + 1;
	$open = strpos($source, '{', $start);
	$depth = 0;
	$length = strlen($source);

	for ($i = $open; $i < $length; $i++) {
		$char = $source[$i];

		if (($char === '"') || ($char === "'") || ($char === '`')) {
			for ($i++; ($i < $length) && ($source[$i] !== $char); $i++) {
				if ($source[$i] === '\\') {
					$i++;
				}
			}
		} elseif (($char === '/') && ($source[$i + 1] === '/')) {
			$i = strpos($source, "\n", $i);
		} elseif (($char === '/') && ($source[$i + 1] === '*')) {
			$i = strpos($source, '*/', $i) + 1;
		} elseif ($char === '{') {
			$depth++;
		} elseif ($char === '}') {
			$depth--;

			if ($depth === 0) {
				return ltrim(substr($source, $start, $i + 1 - $start));
			}
		}
	}

	return '';
}

// Runs $code in Node after a stand-in page that holds the named methods of
// the script; its `out` comes back decoded. Null when Node cannot run.
function auto_dialog_script_test_run($script, $methods, $code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $script);
	$page = <<<'JS'
var timers = [];
function setTimeout(callback) { timers.push(callback); }
function run_timers() { timers.splice(0).forEach(function (callback) { callback(); }); }
function element(tag) {
    return {
        tag: tag, listeners: {}, children: [], style: {}, attributes: {}, className: '', parentNode: null,
        addEventListener: function (name, callback) { (this.listeners[name] = this.listeners[name] || []).push(callback); },
        removeEventListener: function () {},
        dispatch: function (name, event) { (this.listeners[name] || []).slice().forEach(function (callback) { callback(event || {}); }); },
        appendChild: function (child) { this.children.push(child); child.parentNode = this; return child; },
        removeChild: function (child) { this.children.splice(this.children.indexOf(child), 1); child.parentNode = null; },
        setAttribute: function (name, value) { this.attributes[name] = String(value); },
        hasAttribute: function (name) { return this.attributes.hasOwnProperty(name); },
        querySelector: function () { return null; },
        showModal: function () { this.open = 'modal'; },
        show: function () { this.open = 'plain'; },
        close: function () { this.open = false; this.dispatch('close'); }
    };
}
var card = {hidden: true, boxes: [{}], getClientRects: function () { return this.boxes; }};
var document_listeners = {};
var document = {
    body: element('body'),
    getElementById: function (id) { return (id === 'pg-cc-card') ? card : null; },
    createElement: element,
    addEventListener: function (name, callback) { (document_listeners[name] = document_listeners[name] || []).push(callback); },
    removeEventListener: function (name, callback) {
        var list = document_listeners[name] || [];
        if (list.indexOf(callback) !== -1) { list.splice(list.indexOf(callback), 1); }
    },
    dispatch: function (name, event) { (document_listeners[name] || []).slice().forEach(function (callback) { callback(event || {}); }); }
};
var window = {innerWidth: 1000, innerHeight: 800, location: {href: 'https://example.test/home', origin: 'https://example.test'}};
var software_device_type = 'desktop';
function lang(text) { return text; }
var marks = [];
var counted = [];
var memory = {mark: function (id, state) { marks.push(id + state); }};
var software = {
    is_web_address: function () { return true; },
    dialog_style: function () {},
    count_auto_dialog: function (row, event) { counted.push(event); }
};
JS;

	foreach ($methods as $method) {
		$body = auto_dialog_script_test_method($source, $method);
		pg_assert_true($body !== '', $method . ' is found in ' . $script);
		$page .= "\nsoftware." . $method . ' = ' . $body . ';';
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgpopup');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $page . "\nvar out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, $script . ': the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return ($status === 0) ? json_decode(implode("\n", $out), true) : null;
}

function test_a_popup_that_waited_for_the_cookie_notice_is_remembered_and_counted()
{
	// The visitor reopened the cookie notice's card: a centred pop-up waits
	// for the answer and opens a moment after it. It must be marked shown
	// (or it opens again on every page), counted, and marked closed.
	$code = <<<'JS'
card.hidden = false;
software.show_auto_dialog({id: 7, url: '/offer', place: 'centre', content: 'url'}, false, memory);
var waiting = {marks: marks.length, open: document.body.children.length};
card.hidden = true;
document.dispatch('pg:consent', {detail: {}});
run_timers();
var dialog = document.body.children[0];
var opened = dialog ? dialog.open : null;
if (dialog) { dialog.close(); }
out = {waiting: waiting, opened: opened, marks: marks, counted: counted};
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'show_auto_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same(array('marks' => 0, 'open' => 0), $out['waiting'], $script . ': nothing opens or is marked while the card is open');
		pg_assert_same('modal', $out['opened'], $script . ': it opens centred once the card is answered');
		pg_assert_same(array('7s', '7c'), $out['marks'], $script . ': marked shown when it opens and closed when it closes');
		pg_assert_same(array('shown', 'closed'), $out['counted'], $script . ': shown and closed are counted');
	}
}

function test_a_popup_does_not_wait_for_a_cookie_notice_nobody_sees()
{
	// A content blocker hides the cookie notice with a style rule: its card
	// is open but has no box, so no answer can come. A pop-up a button of the
	// page opens waited for that answer and the press did nothing.
	$code = <<<'JS'
card.hidden = false;
card.boxes = [];
var answer = software.open_dialog({url: '/sizes'});
out = {open: document.body.children[0] ? document.body.children[0].open : null, waiting: (document_listeners['pg:consent'] || []).length};
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same('modal', $out['open'], $script . ': the press opens the pop-up at once');
		pg_assert_same(0, $out['waiting'], $script . ': nothing waits for an answer');
	}
}

function test_a_popup_opened_at_once_is_remembered_and_a_preview_is_not()
{
	$code = <<<'JS'
software.show_auto_dialog({id: 3, url: '/news', place: 'corner', content: 'url'}, false, memory);
var plain = document.body.children[0].open;
document.body.children[0].close();
software.show_auto_dialog({id: 4, url: '/news', place: 'centre', content: 'url'}, true, memory);
out = {plain: plain, marks: marks, counted: counted, preview: document.body.children.length};
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'show_auto_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same('plain', $out['plain'], $script . ': a corner pop-up opens beside the page');
		pg_assert_same(array('3s', '3c'), $out['marks'], $script . ': shown and closed are remembered');
		pg_assert_same(array('shown', 'closed'), $out['counted'], $script . ': and counted');
		pg_assert_same(1, $out['preview'], $script . ': a preview opens but is neither remembered nor counted');
	}
}

function test_the_rows_printed_into_the_inline_script_hold_no_markup()
{
	// An address may hold "<!--<script>" (no space, so the URL field takes
	// it): printed raw into the page's inline script, the HTML parser then
	// reads past the script's closing tag and the rest of every page is
	// swallowed as script.
	$rows = array(array('id' => 2, 'url' => 'https://example.com/a<!--<script>b</script>&c', 'content' => 'url'));
	$json = pg_auto_dialogs_script_json($rows);

	pg_assert_false(strpos($json, '<') !== false || strpos($json, '>') !== false, 'no angle bracket reaches the script: ' . $json);
	pg_assert_same($rows, json_decode($json, true), 'the script still reads the same rows');
	pg_assert_same('[{"id":1,"url":"\\/çiçek"}]', pg_auto_dialogs_script_json(array(array('id' => 1, 'url' => '/çiçek'))), 'letters stay as they are');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_same(2, substr_count($page, "auto_dialogs: ' . pg_auto_dialogs_script_json("), 'the page and the preview print the rows through it');
	pg_assert_same(0, substr_count($page, "auto_dialogs: ' . encode_json("), 'never through encode_json()');
}

function test_escape_closes_a_bar_or_corner_popup()
{
	// A bar or corner pop-up opens with show(), which the browser does not
	// close on Escape as it does a centred (showModal()) one: a keyboard
	// visitor had no key to close it. Its own keydown handler closes it,
	// and it is remembered and counted as closed.
	$code = <<<'JS'
software.show_auto_dialog({id: 5, url: '/news', place: 'bottom', content: 'url'}, false, memory);
var dialog = document.body.children[0];
var prevented = false;
dialog.dispatch('keydown', {key: 'Enter', preventDefault: function () {}});
var after_enter = dialog.open;
dialog.dispatch('keydown', {key: 'Escape', preventDefault: function () { prevented = true; }});
out = {after_enter: after_enter, open: dialog.open, prevented: prevented, marks: marks, counted: counted};
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'show_auto_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same('plain', $out['after_enter'], $script . ': another key leaves it open');
		pg_assert_same(false, $out['open'], $script . ': Escape closes a bottom bar');
		pg_assert_same(true, $out['prevented'], $script . ': and the key goes no further');
		pg_assert_same(array('5s', '5c'), $out['marks'], $script . ': remembered as closed');
		pg_assert_same(array('shown', 'closed'), $out['counted'], $script . ': and counted');
	}
}

function test_a_framed_page_of_this_site_carries_the_popup_marker()
{
	// get_page.php counts no visit or page view for a draw that carries
	// pg_popup=1 in a frame (pg_request_is_popup_frame()); another site's
	// address is framed unchanged.
	$code = <<<'JS'
out = {
    path: software.popup_frame_url('/offer'),
    query: software.popup_frame_url('/offer?a=1#top'),
    full: software.popup_frame_url('https://example.test/news'),
    other: software.popup_frame_url('https://other.test/news'),
    framed: null
};
software.show_auto_dialog({id: 9, url: '/offer', place: 'centre', content: 'url'}, true, memory);
var frame = document.body.children[0] ? document.body.children[0].children[1] : null;
out.framed = frame ? frame.src : null;
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'show_auto_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same('https://example.test/offer?pg_popup=1', $out['path'], $script);
		pg_assert_same('https://example.test/offer?a=1&pg_popup=1#top', $out['query'], $script);
		pg_assert_same('https://example.test/news?pg_popup=1', $out['full'], $script);
		pg_assert_same('https://other.test/news', $out['other'], $script . ': another site is unchanged');
		pg_assert_same('https://example.test/offer?pg_popup=1', $out['framed'], $script . ': the frame gets it');
	}
}

function test_a_designed_popup_binds_its_interactions_once_it_is_in_the_page()
{
	// pg_fx.src.js binds only the nodes it finds at DOMContentLoaded; a
	// designed pop-up's template is copied into the dialog later, so its
	// entrance, Count up and Play by itself stayed still until the dialog
	// called pgFxBind() on itself (#14524). Bound under the dialog (it binds
	// nodes under root), after the dialog is in the page, for a preview too;
	// an address pop-up is an iframe with nothing to bind.
	$code = <<<'JS'
var bound = [];
window.pgFxBind = function (root) { bound.push({root: root, in_page: root.parentNode === document.body, open: root.open}); };
var template = {content: {querySelector: function () { return null; }}};
document.getElementById = function (id) { return (id === 'pg-popup-5') ? template : null; };
document.importNode = function (node) { return {copy: true, querySelector: node.querySelector}; };
software.show_auto_dialog({id: 5, url: '', place: 'centre', content: 'component'}, false, memory);
var first = document.body.children[0];
first.close();
software.show_auto_dialog({id: 5, url: '', place: 'corner', content: 'component'}, true, memory);
var second = document.body.children[0];
software.show_auto_dialog({id: 6, url: '/offer', place: 'centre', content: 'url'}, false, memory);
out = {
    count: bound.length,
    first: bound[0] ? (bound[0].root === first) : null,
    second: bound[1] ? (bound[1].root === second) : null,
    in_page: bound.map(function (b) { return b.in_page; }),
    open: bound.map(function (b) { return b.open; })
};
delete window.pgFxBind;
software.show_auto_dialog({id: 5, url: '', place: 'centre', content: 'component'}, true, memory);
out.without_script = document.body.children.length;
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'show_auto_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same(2, $out['count'], $script . ': each designed pop-up binds once, an address pop-up never');
		pg_assert_true($out['first'] === true, $script . ': the dialog element is the root, not the component');
		pg_assert_true($out['second'] === true, $script . ': a preview binds too');
		pg_assert_same(array(true, true), $out['in_page'], $script . ': bound once the dialog is in the page');
		pg_assert_same(array('modal', 'plain'), $out['open'], $script . ': and shown');
		pg_assert_same(3, $out['without_script'], $script . ': a page without the interactions file still opens it');
	}
}

function test_a_bar_or_corner_popup_leaves_the_focus_where_the_visitor_was()
{
	// show() moves the focus into the dialog, as showModal() does: a bar or
	// corner pop-up that opened after its delay took the focus from the
	// field the visitor was typing in, and the next space pressed its close
	// button. A centred one still takes the focus, the page behind it inert.
	$code = <<<'JS'
var field = element('input');
var focused = [];
field.focus = function (options) { document.activeElement = field; focused.push(options && options.preventScroll); };
var make = document.createElement;
document.createElement = function (tag) {
    var made = make(tag);
    if (tag === 'dialog') {
        made.show = function () { this.open = 'plain'; document.activeElement = this; };
        made.showModal = function () { this.open = 'modal'; document.activeElement = this; };
    }
    return made;
};
out = {};
document.activeElement = field;
software.show_auto_dialog({id: 5, url: '/news', place: 'corner', content: 'url'}, false, memory);
out.corner = (document.activeElement === field);
document.activeElement = field;
software.show_auto_dialog({id: 6, url: '/news', place: 'top', content: 'url'}, false, memory);
out.top = (document.activeElement === field);
out.focused = focused;
document.activeElement = document.body;
software.show_auto_dialog({id: 7, url: '/news', place: 'bottom', content: 'url'}, false, memory);
out.from_body = (document.activeElement === document.body);
document.activeElement = field;
software.show_auto_dialog({id: 8, url: '/news', place: 'centre', content: 'url'}, false, memory);
out.centre = (document.activeElement === field);
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('open_dialog', 'show_auto_dialog', 'popup_frame_url'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same(true, $out['corner'], $script . ': a corner card leaves the focus in the field');
		pg_assert_same(true, $out['top'], $script . ': so does a bar');
		pg_assert_same(array(true, true), $out['focused'], $script . ': without scrolling the page');
		pg_assert_same(false, $out['from_body'], $script . ': with nothing focused, the dialog keeps it');
		pg_assert_same(false, $out['centre'], $script . ': a centred dialog takes the focus');
	}
}

function test_a_scroll_popup_waits_for_the_page_to_load_before_calling_it_short()
{
	// The page's script runs at the body's end, before its images load: a
	// page whose pictures give it its length read as too short to scroll,
	// and a pop-up set to open at a share scrolled opened after a second.
	// The page is measured again once loaded; a page still too short to
	// scroll opens a second later, as before.
	$code = <<<'JS'
var window_listeners = {};
window.addEventListener = function (name, callback) { (window_listeners[name] = window_listeners[name] || []).push(callback); };
window.removeEventListener = function (name, callback) {
    var list = window_listeners[name] || [];
    if (list.indexOf(callback) !== -1) { list.splice(list.indexOf(callback), 1); }
};
window.dispatch = function (name) { (window_listeners[name] || []).slice().forEach(function (callback) { callback({}); }); };
window.pageYOffset = 0;
document.documentElement = {scrollHeight: 500, scrollTop: 0};
document.body.scrollHeight = 500;
document.readyState = 'interactive';
out = {};
var calls = 0;
software.when_scrolled(50, function () { calls++; });
run_timers();
out.before_load = calls;
document.documentElement.scrollHeight = 3000;
window.dispatch('load');
run_timers();
out.after_load = calls;
window.pageYOffset = 1200;
window.dispatch('scroll');
out.at_share = calls;
window.dispatch('scroll');
run_timers();
out.once = calls;

var short_calls = 0;
document.documentElement.scrollHeight = 500;
window.pageYOffset = 0;
window_listeners = {};
software.when_scrolled(50, function () { short_calls++; });
window.dispatch('load');
run_timers();
out.short_page = short_calls;

var loaded_calls = 0;
document.readyState = 'complete';
window_listeners = {};
software.when_scrolled(50, function () { loaded_calls++; });
run_timers();
out.loaded_short_page = loaded_calls;
JS;

	foreach (array('frontend.src.js', 'frontend.min.js') as $script) {
		$out = auto_dialog_script_test_run($script, array('when_scrolled'), $code);

		if ($out === null) {
			continue;
		}

		pg_assert_same(0, $out['before_load'], $script . ': not opened before the page has loaded');
		pg_assert_same(0, $out['after_load'], $script . ': nor once loaded and long enough to scroll');
		pg_assert_same(1, $out['at_share'], $script . ': opened at the share scrolled');
		pg_assert_same(1, $out['once'], $script . ': and only once');
		pg_assert_same(1, $out['short_page'], $script . ': a page still short once loaded opens it');
		pg_assert_same(1, $out['loaded_short_page'], $script . ': as does one already loaded');
	}
}
