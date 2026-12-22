<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Set focus" on the designer's canvas (assets/js/pg_image_focus.js and the
 * part 'focus'): the size a picture is drawn at in its frame and whether the
 * frame cuts it, where the mode starts, a drag and the arrows moving the
 * picture under its frame, where the whole picture is drawn; and the wiring
 * of the toolbar button and the mode. Runs in Node through
 * image_focus_control_test_node(); skipped where Node cannot run.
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

// "Cover" fills the frame and cuts the longer side; a picture drawn at its
// own size is cut where it is larger; "Contain" and "Fill" show it whole.
function test_image_focus_mode_drawn_size()
{
	$res = image_focus_control_test_node('out = ['
		. 'M.drawn("cover", 600, 200, 1200, 800),'
		. 'M.drawn("cover", 300, 400, 1200, 800),'
		. 'M.drawn("none", 300, 200, 1200, 800),'
		. 'M.drawn("auto", 300, 200, 100, 80),'
		. 'M.drawn("contain", 300, 200, 1200, 800),'
		. 'M.drawn("fill", 300, 200, 1200, 800),'
		. 'M.drawn("scale-down", 300, 200, 1200, 800),'
		. 'M.drawn("cover", 300, 200, 0, 0)];');
	if ($res === null) {
		return;
	}
	pg_assert_same(array('w' => 600, 'h' => 400, 'ox' => 0, 'oy' => 200, 'cut' => true), $res[0], 'cover, a wide frame');
	pg_assert_same(array('w' => 600, 'h' => 400, 'ox' => 300, 'oy' => 0, 'cut' => true), $res[1], 'cover, a tall frame');
	pg_assert_same(array('w' => 1200, 'h' => 800, 'ox' => 900, 'oy' => 600, 'cut' => true), $res[2], 'own size, larger');
	pg_assert_same(false, $res[3]['cut'], 'own size, smaller: not cut');
	pg_assert_same(false, $res[4]['cut'], 'contain shows it whole');
	pg_assert_same(false, $res[5]['cut'], 'fill shows it whole');
	pg_assert_same(false, $res[6]['cut'], 'scale-down shrinks it like contain');
	pg_assert_same(false, $res[7]['cut'], 'no size known yet');
}

// The mode starts at the value of the screen shown; with none, where the
// canvas draws the picture now, else in the middle.
function test_image_focus_mode_start()
{
	$res = image_focus_control_test_node('out = ['
		. 'M.start({ desktop: "70% 32%", tablet: "", phone: "" }, "phone", "0% 0%"),'
		. 'M.start({ desktop: "", tablet: "", phone: "" }, "desktop", "0% 0%"),'
		. 'M.start({ desktop: "", tablet: "", phone: "" }, "desktop", "10px 0px"),'
		. 'M.start({}, "desktop", "")];');
	if ($res === null) {
		return;
	}
	pg_assert_same(array(array(70, 32), array(0, 0), array(50, 50), array(50, 50)), $res);
}

// The picture follows the pointer: a drag to the right shows more of its
// left side. A side the frame does not cut stays; the edges hold.
function test_image_focus_mode_drag()
{
	$res = image_focus_control_test_node('var s = M.drawn("cover", 600, 200, 1200, 800);'
		. 'var t = M.drawn("cover", 300, 400, 1200, 800);'
		. 'out = [M.drag([50, 50], s, 0, 20), M.drag([50, 50], s, 0, -40), M.drag([50, 50], s, 80, 0),'
		. ' M.drag([50, 50], s, 0, 500), M.drag([50, 50], t, -30, 0)];');
	if ($res === null) {
		return;
	}
	pg_assert_same(array(array(50, 40), array(50, 70), array(50, 50), array(50, 0), array(60, 50)), $res);
}

// The arrows move the picture by 1 %: the right arrow shows more of its
// left side. Other keys do nothing.
function test_image_focus_mode_arrows()
{
	$res = image_focus_control_test_node('out = [M.nudge([70, 32], "ArrowRight"), M.nudge([70, 32], "ArrowLeft"),'
		. ' M.nudge([70, 32], "ArrowDown"), M.nudge([70, 32], "ArrowUp"), M.nudge([0, 100], "ArrowRight"),'
		. ' M.nudge([0, 100], "ArrowUp"), M.nudge([70, 32], "Home")];');
	if ($res === null) {
		return;
	}
	pg_assert_same(array(array(69, 32), array(71, 32), array(70, 31), array(70, 33), array(0, 100), array(0, 100), null), $res);
}

// The whole picture is drawn so the frame shows the cut of the point.
function test_image_focus_mode_offset()
{
	$res = image_focus_control_test_node('var s = M.drawn("cover", 600, 200, 1200, 800);'
		. 'out = [M.offset([50, 50], s), M.offset([0, 100], s), M.offset([70, 25], M.drawn("none", 300, 200, 1200, 800))];');
	if ($res === null) {
		return;
	}
	pg_assert_same(array(array('left' => 0, 'top' => -100), array('left' => 0, 'top' => -200), array('left' => -630, 'top' => -150)), $res);
}

// The button sits in the selected element's toolbar where a picture is cut
// and starts the mode through the part; the bars get no button.
function test_image_focus_mode_wiring()
{
	$core = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_focus.js');

	pg_assert_contains("focusBtn.className = 'sd-tb-focus-btn bi bi-bullseye';", $core, 'the toolbar button');
	pg_assert_contains("focusBtn.title = _sdT('Set focus');", $core, 'its tooltip');
	pg_assert_contains('var _focusKind = _sdFocusKindOf(node);', $core, 'only where a picture is cut');
	pg_assert_contains("_sdPartCall('focus', 'mode', [host]).catch(_sdPartFailed);", $core, 'the mode is the part\'s');
	pg_assert_contains('return { draw: draw, mode: mode };', $part, 'the part answers the mode');
	pg_assert_contains("_sdT('Drag the picture under its frame. Arrows move it by 1%.')", $part, 'the mode\'s line');
	pg_assert_contains("_sdT('This screen shows the whole picture.')", $part, 'an uncut screen');
	pg_assert_same(1, substr_count($core, 'sd-tb-focus-btn'), 'one button, in the element toolbar only');
}

// Runs the part in Node over a small fake document: `$code` gets `part`
// (the part's draw and mode), `doc`, `top` and a host maker `hostOf()`;
// pictures load on the next turn. Its `out` comes back decoded; null when
// Node cannot run.
function image_focus_mode_test_part($code)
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

	$fake = <<<'JS'
function Listeners() { this.on = {}; }
Listeners.prototype.addEventListener = function (t, f) { (this.on[t] = this.on[t] || []).push(f); };
Listeners.prototype.removeEventListener = function (t, f) { var l = this.on[t] || []; var i = l.indexOf(f); if (i >= 0) l.splice(i, 1); };
Listeners.prototype.count = function () { var n = 0, o = this.on; Object.keys(o).forEach(function (k) { n += o[k].length; }); return n; };
function El(tag) {
	Listeners.call(this);
	this.tagName = tag.toUpperCase(); this.children = []; this.parentNode = null; this.isConnected = true; this.attrs = {};
	var st = {}; this.style = { setProperty: function (k, v) { st[k] = v; }, getPropertyValue: function (k) { return st[k] || ''; }, getPropertyPriority: function () { return ''; } };
}
El.prototype = Object.create(Listeners.prototype);
El.prototype.setAttribute = function (k, v) { this.attrs[k] = v; };
El.prototype.appendChild = function (c) { c.parentNode = this; this.children.push(c); return c; };
El.prototype.removeChild = function (c) { this.children.splice(this.children.indexOf(c), 1); c.parentNode = null; return c; };
El.prototype.focus = function () {};
El.prototype.getBoundingClientRect = function () { return { left: 10, top: 10, width: 200, height: 100 }; };
var frameWin = new Listeners();
frameWin.requestAnimationFrame = function () { return 1; }; frameWin.cancelAnimationFrame = function () {};
frameWin.setTimeout = setTimeout; frameWin.innerWidth = 800; frameWin.innerHeight = 600;
var doc = new Listeners();
doc.defaultView = frameWin; doc.body = new El('body'); doc.documentElement = { clientWidth: 800, clientHeight: 600 };
doc.createElement = function (t) { return new El(t); };
var top = new Listeners();
top.document = new Listeners();
var window = top, document = top.document;
function Image() { var me = this; setTimeout(function () { me.naturalWidth = 400; me.naturalHeight = 400; me.onload && me.onload(); }, 5); }
var part = null;
var StyleDesigner = { definePart: function (n, f) { part = f({ _sdT: function (s) { return s; }, esc: String }); } };
JS;

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function _sdFocusParse(');
	$to = strpos($source, '    function _sdNoImageUrl(', (int) $from);
	pg_assert_true(($from !== false) && ($to !== false), 'the designer has the twins');

	$script = $fake . "\n"
		. substr($source, $from, $to - $from) . "\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_image_focus.js') . "\n"
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_focus.js') . "\n"
		. "var commits = [];\n"
		. "function hostOf() { var pic = new El('div'); return { kind: 'background', src: 'a.jpg', pic: pic, doc: doc, id: 1, values: { desktop: '', tablet: '', phone: '' }, screen: 'desktop',"
		. " drawnAs: function () { return { fit: 'cover', position: '50% 50%' }; }, F: { parse: _sdFocusParse, format: _sdFocusFormat, forScreen: _sdFocusForScreen, set: _sdFocusSet, same: _sdFocusSameEverywhere },"
		. " live: function () {}, commit: function (v) { commits.push(v); } }; }\n"
		. "var out = null;\n"
		. $code;

	$file = @tempnam(sys_get_temp_dir(), 'pgfm');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	$res = json_decode(implode("\n", $out), true);
	pg_assert_true(($status === 0) && is_array($res), 'the part runs in Node: ' . implode("\n", $out));

	return is_array($res) ? $res : null;
}

// "Set focus" started twice before the first picture's size is known (a
// background picture always loads again) drew two layers; the first was no
// longer the mode on, so no end() removed it, and its key listeners on the
// designer kept every key. Only the latest start opens now.
function test_image_focus_mode_second_start_opens_once()
{
	$res = image_focus_mode_test_part('var h = hostOf();'
		. 'part.mode(h); part.mode(h).then(function () {'
		. ' var layers = doc.body.children.length;'
		. ' frameWin.on.keydown[0]({ key: "Escape", preventDefault: function () {}, stopImmediatePropagation: function () {} });'
		. ' out = [layers, doc.body.children.length, frameWin.count(), top.count(), top.document.count(), doc.count()];'
		. ' console.log(JSON.stringify(out)); });');
	if ($res === null) {
		return;
	}
	pg_assert_same(array(1, 0, 0, 0, 0, 0), $res, 'one layer, and Escape leaves no layer and no listener');
}

// The canvas scrolled under the fixed layer (Page Down, Space, its scroll
// bar) left the frame where the picture was: the mode measures again on a
// scroll of the canvas document. A press on the Focus control drops the
// keys' write still waiting, which landed after it and put their point back.
function test_image_focus_mode_scroll_and_press_wiring()
{
	$part = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_focus.js');
	pg_assert_contains("doc.addEventListener('scroll', onScroll, true);", $part, 'the mode follows a scroll');
	pg_assert_contains("doc.removeEventListener('scroll', onScroll, true);", $part, 'and lets it go when it ends');
	pg_assert_contains("clearTimeout(keyTimer);\n            keyed = null;\n            var rect = pic.getBoundingClientRect();", $part, 'a press drops the keys\' pending write');
}
