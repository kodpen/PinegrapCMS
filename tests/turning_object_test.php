<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual editor's "Turning object": the rule a file's name
 * tells its views by (includes/fn/turning_object.php) and its twin in the
 * editor, the box and picture the editor writes, the panel, the picker's
 * kind, the picture sizes that leave a set out, the script's place on the
 * page and what the script does with a drag and the keys. The JavaScript
 * runs under Node; without Node those cases are skipped.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

function _test_turning_js($file = 'style_designer.src.js')
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// The JSON a script prints under Node; null without Node.
function _test_turning_node($script)
{
	if (trim((string) @shell_exec('command -v node 2>/dev/null')) === '') {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgto') . '.js';
	file_put_contents($file, $script);
	$out = (string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1');
	@unlink($file);
	$data = json_decode($out, true);
	pg_assert_true(is_array($data), 'the script runs: ' . substr($out, 0, 400));
	return is_array($data) ? $data : null;
}

// The editor's Turning object functions with stand-ins for the panel's.
function _test_turning_editor($body)
{
	$js = _test_turning_js();
	$from = strpos($js, '// ── Turning Object Options ──');
	$to = strpos($js, '// ── Video Options ──', (int) $from);
	pg_assert_true($from !== false && $to !== false, 'the functions are found in the source');
	return _test_turning_node('var _tree = [];'
		. 'function _sdT(s, a) { return s.replace("{var:1}", a); } function esc(s) { return String(s).replace(/"/g, "&quot;"); }'
		. 'function sect(i, t, b) { return t + b; } function row(l, c) { return "<row>" + l + ":" + c + "</row>"; }'
		. 'function swAttr(a, on) { return "<input " + a + (on ? " checked" : "") + ">"; }'
		. 'function createNode(t, p, k) { return { type: t, props: p, children: k || [] }; }'
		. 'function _sdAttr(n, name) { var a = n.props._attrs || []; for (var i = 0; i < a.length; i++) if (a[i].name === name) return a[i].value; return null; }'
		. 'function getNodeAttr(n, name) { return _sdAttr(n, name) || ""; }'
		. 'function _sdSetAttrOn(n, name, v) { n.props._attrs = (n.props._attrs || []).filter(function (a) { return a.name !== name; }); if (v !== null) n.props._attrs.push({ name: name, value: v }); }'
		. 'function _sdAnyParent(n) { var p = _tree.filter(function (b) { return b.children.indexOf(n) !== -1; })[0]; return p ? { parent: p, sid: 0 } : null; }'
		. 'function box() { var b = createNode("semantic", { tag: "div", cssClass: "pg-turn", _attrs: [{ name: "data-pg-turn", value: "" }] }); _tree.push(b); return b; }'
		. substr($js, $from, $to - $from)
		. 'process.stdout.write(JSON.stringify((function () {' . $body . '})()));');
}

function _test_turning_names()
{
	return array(
		'lamp-turn36.webp'     => array('views' => 36, 'columns' => 6, 'rows' => 6),
		'lamp-turn12.png'      => array('views' => 12, 'columns' => 4, 'rows' => 3),
		'lamp-turn24.webp'     => array('views' => 24, 'columns' => 5, 'rows' => 5),
		'lamp-turn30.webp'     => array('views' => 30, 'columns' => 6, 'rows' => 5),
		'lamp-turn8.jpg'       => array('views' => 8, 'columns' => 3, 'rows' => 3),
		'lamp-turn72.jpeg'     => array('views' => 72, 'columns' => 9, 'rows' => 8),
		'Lamp-Turn36.WEBP'     => array('views' => 36, 'columns' => 6, 'rows' => 6),
		'lamp-turn36[2].webp'  => array('views' => 36, 'columns' => 6, 'rows' => 6),
		'lamp-turn.webp'       => null,
		'lamp-turn7.webp'      => null,
		'lamp-turn73.webp'     => null,
		'lamp-turn360.webp'    => null,
		'lamp-turn036.webp'    => null,
		'lamp-turn36.gif'      => null,
		'lamp-turn36-old.webp' => null,
		'lamp-turn36.webp.txt' => null,
		'return36.webp'        => null,
		''                     => null,
	);
}

function test_turning_object_name_says_the_views()
{
	foreach (_test_turning_names() as $name => $set) {
		pg_assert_same($set, pg_turning_object_set($name), 'the name ' . $name);
	}
	pg_assert_same(null, pg_turning_object_set("lamp-turn36.webp\n"), 'a line break behind the name');
}

function test_turning_object_editor_reads_names_as_the_server()
{
	$names = _test_turning_names();
	$found = _test_turning_editor('return ' . json_encode(array_keys($names)) . '.map(function (n) { return _sdTurnSet("/" + n); })'
		. '.concat([_sdTurnSet("/lamp-turn36%5B1%5D.webp?v=2#a"), _sdTurnSet("/100%-turn36.webp"), _sdTurnSet(null)]);');
	if ($found === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$whole = array('views' => 36, 'columns' => 6, 'rows' => 6);
	pg_assert_same(array_merge(array_values($names), array($whole, $whole, null)), $found);
}

function test_turning_object_file_name()
{
	pg_assert_same('lamp-turn36.webp', pg_turning_object_file_name('lamp', 36));
	pg_assert_same('lamp-turn12.png', pg_turning_object_file_name(' lamp ', 12, 'PNG'));
	pg_assert_same('lamp-turn24.webp', pg_turning_object_file_name('lamp-turn36[1]', 24), 'a set drawn again keeps one ending');
	pg_assert_same('object-turn36.webp', pg_turning_object_file_name('', 36));
	pg_assert_same('', pg_turning_object_file_name('lamp', 7));
	pg_assert_same('', pg_turning_object_file_name('lamp', 36, 'gif'));

	// A second file of a long name: Files cuts the name before its suffix.
	$name = pg_turning_object_file_name(str_repeat('ş', 120), 36);
	pg_assert_true(mb_strlen($name, 'UTF-8') <= 100, 'fits the column');
	for ($i = 0; $i < 12; $i++) {
		$name = pg_file_unique_suffix_name($name);
	}
	pg_assert_same(36, pg_turning_object_set($name)['views'], 'still a set as ' . $name);
}

function test_turning_object_gets_no_picture_sizes()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/image.php');
	$from = strpos($source, 'function pg_img_responsive($src)');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);
	pg_assert_true(strpos($body, 'pg_turning_object_set($name)') !== false, 'a set of views is left out');
	pg_assert_true(strpos($body, 'pg_turning_object_set($name)') < strpos($body, 'pg_img_file_rows('), 'before its row is asked for');
}

function test_turning_object_picker_kind()
{
	$kind = pg_picker_kinds()['turning_object'];
	pg_assert_same('name', $kind['value']);
	pg_assert_same(3, $kind['role'], 'whoever picks a picture picks a set');
	$where = pg_picker_files_where($kind, '', array(), null);
	pg_assert_contains("LOWER(name) REGEXP '-turn([89]|[1-6][0-9]|7[0-2])(\\\\[[0-9]+\\\\])?\\\\.(webp|png|jpg|jpeg)$'", $where, 'the backslashes reach the server doubled');
	pg_assert_false(strpos(pg_picker_files_where(pg_picker_kinds()['image'], '', array(), null), 'REGEXP') !== false, 'other kinds list as before');
	pg_assert_contains("kind: 'turning_object'", _test_turning_js('pg_ckeditor_picker.js'));
	pg_assert_contains('turning: pickTurning', _test_turning_js('pg_ckeditor_picker.js'));
}

function test_turning_object_script_joins_its_page_only()
{
	$src = '/pinegrap/assets/js/pg_turning_object.js?v=1';
	$plain = '<html><body><div data-pg-turn-once="">x</div><p>data-pg-turn</p></body></html>';
	pg_assert_same($plain, pg_turning_object_inject($plain, $src), 'a page without one gets nothing');
	$page = '<html><body><div data-pg-turn="36"></div><div data-pg-turn="12"></div></body></html>';
	$once = pg_turning_object_inject($page, $src);
	pg_assert_same(str_replace('</body>', '<script src="' . $src . '" defer></script>' . "\n" . '</body>', $page), $once, 'one script for two');
	pg_assert_same($once, pg_turning_object_inject($once, $src), 'a second call adds nothing');

	$get = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	pg_assert_contains('pg_turning_object_inject($content)', $get, 'the published page asks for it');
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'turning_object') !== false, 'other requests do not load the module');
	preg_match("~\\{ test: (/[^\\n]*?/[a-z]*), file: 'assets/js/pg_turning_object\\.js' \\}~", _test_turning_js(), $m);
	pg_assert_same(pg_turning_object_pattern(), isset($m[1]) ? $m[1] : '', 'the Preview tests the same expression');
}

function test_turning_object_palette_and_rules()
{
	$js = _test_turning_js();
	$video = strpos($js, "{ label: _sdT('Video'), type: 'semantic'");
	$row = strpos($js, "{ label: _sdT('Turning object'), type: 'component'");
	pg_assert_true($video !== false && $row > $video && $row - $video < 500, 'right after Video');
	pg_assert_contains("'c:turning-object':", $js, 'a hover card');
	$css = pg_designer_block_css(array('turning-object'));
	pg_assert_contains('.pg-turn { position: relative; width: 100%; max-width: 32rem; aspect-ratio: 1; overflow: hidden; }', $css);
	pg_assert_contains('.pg-turn img { position: absolute; top: 0; left: 0;', $css, 'the first view is on the left on a right-to-left page too');
	pg_assert_contains('.pg-turn[role="slider"] { cursor: grab; touch-action: pan-y pinch-zoom;', $css, 'a vertical swipe scrolls, two fingers zoom');
	pg_assert_contains('_sdTurnWrite(turn, res.url);', $js, 'a picture the assistant puts in brings its views');
}

function test_turning_object_editor_writes_box_and_picture()
{
	$r = _test_turning_editor(<<<'JS'
var out = {}, b = box(), snap = function (n) { return JSON.parse(JSON.stringify(n)); };
_sdTurnWrite(b, "/lamp-turn30.webp"); out.first = snap(b);
_sdTurnSetAlt(b, " Red lamp "); _sdTurnWrite(b, "/lamp-turn12.webp"); out.second = snap(b);
_sdTurnSetAlt(b, "  "); out.named = _sdTurnGet(b.children[0], "alt");
out.fromPicture = _sdTurnBox(b.children[0]) === b;
_sdTurnWrite(b, "/photo.jpg"); out.plain = snap(b); out.plainPanel = propsTurnOptions(b);
_sdTurnWrite(b, ""); out.empty = snap(b); out.emptyPanel = propsTurnOptions(b);
var p = box(); p.children = [createNode("content", { contentType: "image", src: "/a-turn36.webp", alt: "Pasted" })];
out.pastedPanel = propsTurnOptions(p); _sdTurnWrite(p, "/b-turn36.webp"); out.pasted = snap(p);
out.other = _sdTurnBox(createNode("semantic", { tag: "img" })) === null && _sdTurnBox(createNode("semantic", { tag: "div" })) === null;
return out;
JS
	);
	if ($r === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$html = _render_tree_node($r['first']);
	pg_assert_contains('data-pg-turn="30"', $html);
	pg_assert_true((bool) preg_match('/<img\b[^>]*>/', $html, $m));
	foreach (array('src="/lamp-turn30.webp"', 'alt="Turning object"', 'loading="lazy"') as $part) {
		pg_assert_contains($part, $m[0]);
	}
	pg_assert_true((bool) preg_match('/width:\s*600%;\s*height:\s*500%/', $m[0]), 'as wide as its columns, as tall as its rows');
	pg_assert_false(strpos($m[0], 'srcset') !== false, 'no picture sizes');
	pg_assert_false(strpos($html, 'role=') !== false, 'no slider without the script');

	$html = _render_tree_node($r['second']);
	pg_assert_same(1, substr_count($html, '<img'), 'one picture');
	pg_assert_contains('alt="Red lamp"', $html, 'another picture keeps the words');
	pg_assert_true((bool) preg_match('/width:\s*400%;\s*height:\s*300%/', $html));
	pg_assert_same('Turning object', $r['named'], 'an emptied name takes the component\'s');
	pg_assert_true($r['fromPicture'] && $r['other']);

	$html = _render_tree_node($r['plain']);
	pg_assert_contains('data-pg-turn=""', $html, 'a picture that is no set does not turn');
	pg_assert_contains('object-fit: contain', $html);
	pg_assert_contains('This picture does not turn', $r['plainPanel']);
	pg_assert_same(array(), $r['empty']['children']);
	pg_assert_contains('></div>', _render_tree_node($r['empty']), 'an empty box is :empty, which its rule hides');
	pg_assert_contains("'turning'", $r['emptyPanel']);
	pg_assert_false(strpos($r['emptyPanel'], 'Alternative text') !== false);
	pg_assert_contains('36 views of the thing', $r['pastedPanel']);
	pg_assert_same(array('semantic', 1), array($r['pasted']['children'][0]['type'], count($r['pasted']['children'])));
	pg_assert_contains('alt="Pasted"', _render_tree_node($r['pasted']));
}

// The script on a stand-in box: what each drag and key shows and says.
function test_turning_object_script_turns()
{
	$js = _test_turning_js('pg_turning_object.js');
	$bare = preg_replace(array('~/\*.*?\*/~s', '~^\s*//.*$~m', '~^\s+~m'), '', $js);
	pg_assert_true(strlen($bare) < 3072, 'under 3 KB without its comments: ' . strlen($bare));

	$r = _test_turning_node(<<<'JS'
var watch = [], frames = [], boxes = [], now = 0, calm = false;
function el(attrs) { return { attrs: attrs, on: {}, style: {}, clientWidth: 360, complete: true, naturalWidth: 1536, alt: attrs.alt,
  getAttribute: function (n) { return n in this.attrs ? this.attrs[n] : null; }, setAttribute: function (n, v) { this.attrs[n] = String(v); },
  hasAttribute: function (n) { return n in this.attrs; }, removeAttribute: function (n) { delete this.attrs[n]; if (n === 'tabindex') { delete this.tabIndex; } },
  addEventListener: function (t, f) { this.on[t] = f; }, setPointerCapture: function () {}, querySelector: function () { return this.img; } }; }
function box(views, more) { var b = el(Object.assign({ 'data-pg-turn': views }, more || {})); b.img = el({ alt: 'Lamp' }); boxes.push(b); return b; }
global.window = { IntersectionObserver: 1 };
global.document = { body: {}, querySelectorAll: function () { return boxes; } };
global.matchMedia = function () { return { matches: calm }; };
global.requestAnimationFrame = function (f) { frames.push(f); return frames.length; };
global.cancelAnimationFrame = function () { frames = []; };
global.IntersectionObserver = function (f) { this.observe = function () { watch.push(f); }; this.disconnect = function () {}; };
var bindAll; global.MutationObserver = function (f) { bindAll = f; this.observe = function () {}; };
function send(b, type, more) { var e = Object.assign({ pointerId: 1, button: 0, clientX: 0, stopped: false, kept: true, preventDefault: function () { this.kept = false; }, stopPropagation: function () { this.stopped = true; } }, more); b.on[type](e); return e; }
function said(b) { return b.attrs['aria-valuenow'] + ' ' + b.attrs['aria-valuetext']; }
var a = box('36'), z = box('12'), none = box(''), once = box('36', { 'data-pg-turn-once': '' });
JS
		. $js . <<<'JS'
var out = {};
out.start = JSON.parse(JSON.stringify(a.attrs)); out.tab = a.tabIndex; out.still = a.img.style.transform; out.none = none.attrs;
send(a, 'pointerdown', { clientX: 100 }); send(a, 'pointermove', { clientX: 170 }); out.drag = said(a); out.place = a.img.style.transform;
send(a, 'pointermove', { clientX: 300, pointerId: 2 }); out.second = said(a);
send(a, 'pointermove', { clientX: 90 }); out.back = said(a);
send(a, 'pointercancel'); send(a, 'pointermove', { clientX: 300 }); out.left = said(a);
out.other = said(z);
out.keys = ['Home', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'End'].map(function (k) { var e = send(a, 'keydown', { key: k }); return said(a) + (e.kept || !e.stopped ? ' passed on' : ''); });
var t = send(a, 'keydown', { key: 'Tab' }), h = send(a, 'keydown', { key: 'ArrowLeft', altKey: true }); out.passed = t.kept && !t.stopped && h.kept; out.after = said(a);
send(z, 'pointerdown', { button: 2 }); send(z, 'pointermove', { clientX: 90 }); out.right = said(z);
out.waits = frames.length; watch[0]([{ isIntersecting: false }]); out.hidden = frames.length; watch[0]([{ isIntersecting: true }]);
function tick(n) { var f = frames; frames = []; f.forEach(function (g) { g(n); }); }
tick(1000); tick(2500); out.half = said(once); tick(4000); out.round = said(once) + ' ' + frames.length;
var held = box('36', { 'data-pg-turn-once': '' }); held.img.complete = false; bindAll(); watch[1]([{ isIntersecting: true }]);
out.unloaded = frames.length; send(held, 'keydown', { key: 'ArrowRight' }); held.img.on.load(); out.taken = frames.length;
calm = true; box('36', { 'data-pg-turn-once': '' }); bindAll(); out.calm = watch.length;
z.img.on.error(); out.gone = 'role' in z.attrs || 'tabindex' in z.attrs;
z.img.on.load(); out.back_again = [z.attrs.role, z.tabIndex];
var lost = box('36'); lost.img.naturalWidth = 0; bindAll(); out.lost = ['role' in lost.attrs, lost.tabIndex === 0];
var lazy = box('36'); lazy.img.naturalWidth = 0; lazy.img.complete = false; bindAll(); out.lazy = lazy.attrs.role;
process.stdout.write(JSON.stringify(out));
JS
	);
	if ($r === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same(array('data-pg-turn' => '36', 'role' => 'slider', 'aria-label' => 'Lamp', 'aria-valuemin' => '1', 'aria-valuemax' => '36', 'aria-valuenow' => '1', 'aria-valuetext' => '0°'), $r['start']);
	pg_assert_same(0, $r['tab'], 'reached with Tab');
	pg_assert_same('translate(0%,0%)', $r['still']);
	pg_assert_same(array('data-pg-turn' => ''), $r['none'], 'a picture that is no set stays a picture');
	pg_assert_same('8 70°', $r['drag'], 'the box\'s width is one turn');
	pg_assert_true(strpos($r['place'], 'translate(-16.66') === 0 && strpos($r['place'], ',-16.66') !== false, 'second row, second view: ' . $r['place']);
	pg_assert_same('8 70°', $r['second'], 'another finger does nothing');
	pg_assert_same('36 350°', $r['back'], 'past the first view comes the last');
	pg_assert_same('36 350°', $r['left'], 'a swipe the page took over ends the drag');
	pg_assert_same('1 0°', $r['other'], 'the other object on the page stays');
	pg_assert_same(array('1 0°', '36 350°', '1 0°', '2 10°', '1 0°', '36 350°'), $r['keys']);
	pg_assert_true($r['passed'] && $r['after'] === '36 350°', 'Tab and Alt+Left are the browser\'s');
	pg_assert_same('1 0°', $r['right'], 'the right button does not turn');
	pg_assert_same(array(0, 0), array($r['waits'], $r['hidden']), 'nothing turns out of view');
	pg_assert_same('19 180°', $r['half']);
	pg_assert_same('1 0° 0', $r['round'], 'once around and still');
	pg_assert_same(array(0, 0), array($r['unloaded'], $r['taken']), 'a visitor\'s own turn is not taken back when the picture arrives');
	pg_assert_same(2, $r['calm'], 'nothing by itself under reduced motion');
	pg_assert_false($r['gone'], 'a picture that is gone is no slider');
	pg_assert_same(array('slider', 0), $r['back_again'], 'one that arrives after all is one again');
	pg_assert_same(array(false, false), $r['lost'], 'gone before the script ran: no slider either');
	pg_assert_same('slider', $r['lazy'], 'one not asked for yet is not gone');
}

// The words of the picture, wherever the editor kept them, are read and
// drawn by the site's translation as every alt text is.
function test_turning_object_words_are_translated()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/content.php');
	$html = '<div class="pg-turn" data-pg-turn="36"><img src="/lamp-turn36.webp" alt="Red lamp" loading="lazy"></div>';
	$out = pg_tr_html_attrs_map($html, function ($value) {
		return ($value === 'Red lamp') ? 'Kırmızı lamba' : null;
	});
	pg_assert_contains('alt="Kırmızı lamba"', $out);
	pg_assert_contains('src="/lamp-turn36.webp"', $out);
	pg_assert_contains("setAttribute('aria-label', img.alt)", _test_turning_js('pg_turning_object.js'), 'the slider is named by the words the page shows');
}
