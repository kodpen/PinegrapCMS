<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in the Canva start of the New
 * design window: the window part (assets/js/designer_canva.js) run in Node
 * on a small stand-in for the pane's elements, and the colours of a
 * stored picture (includes/fn/canva_start.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/canva_start.php');

/**
 * Runs $body in Node after the window part has been shown on a stand-in
 * pane. The body sees `c` (the part), `pane`, `win`, `el` (the pane's
 * elements by name), `sent` (the uploads sent), `calls` (the api bodies
 * sent), `answer` (what the next api call answers), `ev()` (an event),
 * `fire()` (an event sent from an element up to the window) and `out()`
 * (the result, printed as JSON). Null when Node is not there.
 */
function pg_canva_hunt_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$harness = <<<'JS'
function Node(name, parent) {
    this.name = name; this.parent = parent || null; this.hidden = false; this.innerHTML = '';
    this.attrs = {}; this.classes = {}; this.on = {}; this.kids = []; this.found = {};
    var self = this;
    this.classList = {
        add: function (c) { self.classes[c] = true; }, remove: function (c) { delete self.classes[c]; },
        toggle: function (c, on) { if (on) { self.classes[c] = true; } else { delete self.classes[c]; } },
        contains: function (c) { return !!self.classes[c]; }
    };
}
Node.prototype.addEventListener = function (type, fn) { (this.on[type] = this.on[type] || []).push(fn); };
Node.prototype.getAttribute = function (k) { return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null; };
Node.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };
Node.prototype.querySelector = function (sel) { return this.found[sel] || null; };
Node.prototype.querySelectorAll = function () { return []; };
Node.prototype.appendChild = function (n) { return n; };
Node.prototype.contains = function (n) { for (var at = n; at; at = at.parent) { if (at === this) { return true; } } return false; };
Node.prototype.closest = function () { return null; };
Node.prototype.focus = function () { };
Object.defineProperty(Node.prototype, 'children', { get: function () { return this.kids; } });
Object.defineProperty(Node.prototype, 'firstElementChild', { get: function () { return this.kids[0] || null; } });
Object.defineProperty(Node.prototype, 'childElementCount', { get: function () { return this.kids.length; } });

var win = new Node('win');
var pane = new Node('pane', win);
var root = new Node('root', pane);
var el = {};
['intro', 'head', 'tiles', 'drop', 'rows', 'colors'].forEach(function (n) { el[n] = new Node(n, root); root.kids.push(el[n]); });
el.input = new Node('input', el.drop);
el.foot = new Node('foot', win);
el.foot.setAttribute('data-part', 'canva');
el.drop.setAttribute('data-big', 'big');
el.drop.setAttribute('data-small', 'small');
root.setAttribute('data-texts', JSON.stringify({
    max: 20, bytes: 1000, href: 'add_system_style.php?framework=bootstrap5&start=canva',
    pages: '{var:1} pages', page1: '1 page', files: 'from {var:1} files', file1: 'from 1 file',
    notPng: '{var:1} is not a PNG.', pdf: '{var:1} is a PDF.', zip: '{var:1} is a ZIP file.', tooBig: '{var:1} is too big.',
    tooMany: 'Too many: {var:2}.', failed: 'Could not take {var:1}.', network: 'Network error.', noColour: 'No colour was found.'
}));
pane.found['.sd-cv'] = root;
root.found = { '.sd-cv-head': el.head, '.sd-cv-tiles': el.tiles, '.sd-cv-drop': el.drop, '.sd-cv-drop input[type="file"]': el.input, '.sd-cv-rows': el.rows, '.sd-cv-colors': el.colors };
win.found['.sd-ns-part-foot'] = el.foot;

var hidden = [];
var window = { pgUI: { dialog: { on: function (w, type, fn) { if (type === 'hidden') { hidden.push(fn); } } } }, localStorage: { setItem: function () { } } };
var pgUI = window.pgUI;
var sent = [];
var calls = [];
var answer = { status: 'success', colors: [] };
function XMLHttpRequest() { this.upload = {}; sent.push(this); }
XMLHttpRequest.prototype.open = function () { };
XMLHttpRequest.prototype.send = function (form) { this.form = form; };
XMLHttpRequest.prototype.abort = function () { if (this.onabort) { this.onabort(); } };
function FormData() { this.fields = {}; }
FormData.prototype.append = function (k, v) { this.fields[k] = v; };
function fetch(url, init) {
    calls.push(JSON.parse(init.body));
    var given = answer;
    return Promise.resolve({ json: function () { return given; } });
}
function ev(type, props) {
    var e = { type: type, defaultPrevented: false, preventDefault: function () { e.defaultPrevented = true; } };
    Object.keys(props || {}).forEach(function (k) { e[k] = props[k]; });
    return e;
}
function fire(node, e) {
    e.target = e.target || node;
    for (var at = node; at; at = at.parent) {
        (at.on[e.type] || []).forEach(function (fn) { fn(e); });
    }
    return e;
}
function files(names) {
    return { types: ['Files'], files: names.map(function (n) { return { name: n, type: '', size: 10 }; }) };
}
function page(id, file) {
    return { id: id, name: file, file: file, src: '/' + file, width: 10, height: 10, colors: [] };
}
function answerUpload(xhr, given) {
    xhr.response = given;
    xhr.onload();
}
function out(value) { console.log(JSON.stringify(value)); }
JS;
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_canva.js');
	$script = $harness . "\n" . $js . "\nvar c = window.sdStartParts.canva;\nc.show(pane, win);\n" . $body . "\n";
	$file = tempnam(sys_get_temp_dir(), 'pgcvh') . '.js';
	file_put_contents($file, $script);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));
	return json_decode(implode("\n", $lines), true);
}

// Files dropped on the pane beside the drop place (on the tiles, once the
// place has shrunk, or on the red rows) are added; before, nothing took the
// drop and the browser opened the picture in place of the panel, leaving
// the window and the pages it had stored.
function test_canva_hunt_drop_beside_the_place()
{
	$r = pg_canva_hunt_node(
		"var over = fire(el.tiles, ev('dragover', { dataTransfer: files(['2.png']) }));\n"
		. "var drop = fire(el.tiles, ev('drop', { dataTransfer: files(['2.png']) }));\n"
		. "var onRows = fire(el.rows, ev('drop', { dataTransfer: files(['3.png']) }));\n"
		. "var onPlace = fire(el.drop, ev('drop', { dataTransfer: files(['4.png']) }));\n"
		. "var tile = fire(el.tiles, ev('drop', { dataTransfer: { types: ['text/plain'], files: [] } }));\n"
		. "out({ over: over.defaultPrevented, drop: drop.defaultPrevented, rows: onRows.defaultPrevented, place: onPlace.defaultPrevented,"
		. " tile: tile.defaultPrevented, sent: sent.length, first: sent[0] && sent[0].form.fields.file.name });"
	);
	if ($r === null) {
		return;
	}
	pg_assert_true($r['over'], 'a file dragged over the tiles may be dropped there');
	pg_assert_true($r['drop'], 'the browser does not open a file dropped on the tiles');
	pg_assert_true($r['rows'], 'nor one dropped on the rows');
	pg_assert_true($r['place'], 'the drop place still takes files');
	pg_assert_same(false, $r['tile'], 'a tile moved among the tiles is no file drop');
	pg_assert_same(1, $r['sent'], 'one file a request: the first is sent, the others wait');
	pg_assert_same('2.png', $r['first'], 'the file dropped on the tiles is the one sent');
}

// "Next" answered with an error (the session ended, the token is stale)
// says so and stays on the pages; before, the colours card opened with
// "No colour was found" and "Create design" went on as if it were true.
function test_canva_hunt_colours_refused()
{
	$r = pg_canva_hunt_node(
		"fire(el.drop, ev('drop', { dataTransfer: files(['1.png']) }));\n"
		. "answerUpload(sent[0], { status: 'success', page: page(5, '1.png') });\n"
		. "answer = { status: 'error', message: 'Your session has ended.' };\n"
		. "var next = { disabled: false, getAttribute: function () { return 'next'; } };\n"
		. "el.foot.onclick({ target: { closest: function () { return next; } } });\n"
		. "setTimeout(function () {\n"
		. " out({ ask: calls[0].sub_action, colours: !el.colors.hidden, rows: el.rows.innerHTML, again: !next.disabled });\n"
		. "}, 10);"
	);
	if ($r === null) {
		return;
	}
	pg_assert_same('canva_colors', $r['ask'], 'the colours were asked');
	pg_assert_same(false, $r['colours'], 'the colours card stays closed');
	pg_assert_contains('Your session has ended.', $r['rows'], 'the server\'s reason is shown');
	pg_assert_true($r['again'], 'Next can be pressed again');
}

// Canva downloads several pages as PNG in one ZIP file. A ZIP was refused
// with "is not a PNG. Download the page from Canva as PNG", which is what
// the person had done; it now says to unzip it, in the browser and on the
// server.
function test_canva_hunt_zip_has_its_reason()
{
	pg_assert_same('zip', pg_canva_file_kind("PK\x03\x04\x14\0\0\0"), 'a ZIP from its bytes');
	$zip = pg_canva_kind_refusal('zip', 'Brand deck.zip');
	pg_assert_contains('Brand deck.zip', $zip, 'the refusal names the file');
	pg_assert_true($zip !== pg_canva_kind_refusal('', 'Brand deck.zip'), 'a ZIP has its own reason');
	pg_assert_contains('Unzip', $zip, 'the reason says what to do');

	require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$pane = pg_designer_canva_pane(false);
	pg_assert_contains('.zip', $pane, 'a ZIP can be chosen, to be told why it is refused');
	pg_assert_true(preg_match('/data-texts="[^"]*&quot;zip&quot;:/', $pane) === 1, 'the browser has the reason');

	$r = pg_canva_hunt_node(
		"out([c.refusalOf({ name: 'Brand deck.zip', type: 'application/zip', size: 5 }, { bytes: 10 }),"
		. " c.refusalOf({ name: 'Brand deck.ZIP', type: '', size: 5 }, { bytes: 10 }),"
		. " c.refusalOf({ name: 'x', type: 'application/x-zip-compressed', size: 5 }, { bytes: 10 })]);"
	);
	if ($r === null) {
		return;
	}
	pg_assert_same(array('zip', 'zip', 'zip'), $r, 'the browser refuses a ZIP with its reason');
}

// The see-through pixels of a palette PNG (an exported logo or a page with
// a transparent ground) are left out as a true-colour PNG's are; before,
// the copy turned them into black and they counted in the share, so such a
// picture's colours weighed half against the others' in the colours card.
function test_canva_hunt_palette_transparency()
{
	if (!function_exists('imagecreate') || !function_exists('imagepng')) {
		return;
	}
	$path = @tempnam(sys_get_temp_dir(), 'pgcvp');
	$img = imagecreate(64, 64);
	$clear = imagecolorallocate($img, 0, 0, 0);
	imagecolortransparent($img, $clear);
	$blue = imagecolorallocate($img, 0x25, 0x63, 0xEB);
	imagefilledrectangle($img, 0, 0, 31, 63, $blue);
	imagepng($img, $path);
	pg_image_destroy($img);
	$colors = pg_canva_measure($path, 'png', 64, 64);
	@unlink($path);
	pg_assert_same(1, count($colors), 'one colour');
	pg_assert_same('#2563eb', $colors[0]['hex'], 'the blue');
	pg_assert_same(1.0, (float) $colors[0]['w'], 'the whole of what can be seen');
}

// Cancel or the window's close leaves the start: its refused files' red
// rows go with its pages. Before, they stood in the pane when the window
// was opened again, naming files of the start that had been left.
function test_canva_hunt_leave_clears_the_rows()
{
	$r = pg_canva_hunt_node(
		"fire(el.drop, ev('drop', { dataTransfer: files(['deck.pdf']) }));\n"
		. "var before = el.rows.innerHTML;\n"
		. "hidden.forEach(function (fn) { fn(); });\n"
		. "c.show(pane, win);\n"
		. "out({ before: before, after: el.rows.innerHTML });"
	);
	if ($r === null) {
		return;
	}
	pg_assert_contains('deck.pdf is a PDF.', $r['before'], 'the refusal is shown');
	pg_assert_same('', $r['after'], 'the window opened again shows no row of the start it left');
}

// Two pages whose files have the same name (page 1 of two Canva designs,
// both "1.png") are two files: the head said "2 pages from 1 file".
function test_canva_hunt_files_counted_apart()
{
	$r = pg_canva_hunt_node(
		"fire(el.drop, ev('drop', { dataTransfer: files(['1.png']) }));\n"
		. "answerUpload(sent[0], { status: 'success', page: page(5, '1.png') });\n"
		. "fire(el.drop, ev('drop', { dataTransfer: files(['1.png']) }));\n"
		. "answerUpload(sent[1], { status: 'success', page: page(6, '1.png') });\n"
		. "out(el.head.innerHTML);"
	);
	if ($r === null) {
		return;
	}
	pg_assert_contains('2 pages', $r, 'two pages');
	pg_assert_contains('from 2 files', $r, 'from two files');
}

// A Canva page over 40 megapixels that the site's upload cap shrank on its
// way in is measured from the stored, smaller file. Before, the check used
// the size as uploaded and the page was stored without its colours.
function test_canva_hunt_capped_picture_is_measured()
{
	if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng')) {
		return;
	}
	$path = @tempnam(sys_get_temp_dir(), 'pgcvc');
	$img = imagecreatetruecolor(96, 128);
	imagefilledrectangle($img, 0, 0, 95, 127, 0x2563EB);
	imagepng($img, $path);
	pg_image_destroy($img);
	$colors = pg_canva_measure($path, 'png', 6000, 8000);
	@unlink($path);
	pg_assert_same(1, count($colors), 'the stored picture is measured');
	pg_assert_same('#2563eb', isset($colors[0]) ? $colors[0]['hex'] : '', 'its colour');
}
