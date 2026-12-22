<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Vector panel of a picked path (vectorPanel() in
 * assets/js/pg_image_editor_vector.js, run under Node with a stand-in
 * document): the buttons of the points row, their icons, words, names and
 * states.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with panel(knots, closed): the points row the Vector panel
// draws for a picked path of so many corner points, each button as
// { icons, words, label, pressed, off }, and closed after a press on the
// last one. Answers the script's JSON, null without Node.
function image_editor_vector_panel_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgievpanel');

	if ($file === false) {
		return null;
	}

	$js = PG_FUNCTIONS_DIR . '/assets/js/';
	$head = <<<'JS'
function Node(tag) { this.localName = tag; this.childNodes = []; this.children = this.childNodes; this.attrs = {}; this.style = {}; this.listeners = {}; this.classList = { add: function () {}, remove: function () {}, toggle: function () {} }; }
Node.prototype.setAttribute = function (k, v) { this.attrs[k] = String(v); };
Node.prototype.getAttribute = function (k) { return (k in this.attrs) ? this.attrs[k] : null; };
Node.prototype.removeAttribute = function (k) { delete this.attrs[k]; };
Node.prototype.appendChild = function (n) { this.childNodes.push(n); n.parentNode = this; return n; };
Node.prototype.addEventListener = function (k, fn) { this.listeners[k] = fn; };
Object.defineProperty(Node.prototype, 'title', { get: function () { return this.attrs.title || ''; }, set: function (v) { this.attrs.title = String(v); } });
Object.defineProperty(Node.prototype, 'textContent', {
    get: function () { return this.childNodes.length ? this.childNodes.map(function (n) { return n.textContent; }).join('|') : (this.text || ''); },
    set: function (v) { this.text = String(v); this.childNodes = []; this.children = this.childNodes; }
});
global.window = global; global.navigator = { platform: 'Linux' };
global.document = { activeElement: null, addEventListener: function () {}, createElement: function (t) { return new Node(t); }, createElementNS: function (ns, t) { return new Node(t); }, createTextNode: function (t) { var n = new Node('#text'); n.text = t; return n; } };
JS;
	$head .= "\n" . 'var M = require(' . json_encode($js . 'pg_image_editor_model.js') . '); window.PgImageEditorModel = window.PgImageEditorModel || M;' . "\n";

	foreach (array('', '_layers', '_draw', '_vector') as $part) {
		$head .= 'require(' . json_encode($js . 'pg_image_editor' . $part . '.js') . ');' . "\n";
	}

	$head .= <<<'JS'
var X = window.PgImageEditor.parts, rows = [], iconRow = X.iconRow;
X.iconRow = function () { var r = iconRow.apply(null, arguments); rows.push(r); return r; };
function press(b) { (b.onclick || b.listeners.click).call(b, {}); }
function panel(count, closed) {
    var e = Object.create(X.Editor.prototype), spots = [[10, 10], [110, 10], [110, 60], [10, 60]];
    var l = Object.assign({ id: 'p', type: 'path', color: '#000000', stroke: 2, opacity: 1 }, M.pathLayer(spots.slice(0, count).map(function (p) { return { x: p[0], y: p[1], ix: p[0], iy: p[1], ox: p[0], oy: p[1] }; }), closed));
    e.doc = M.newDocument({ width: 200, height: 100 }); e.doc.layers = [l]; e.sel = ['p'];
    e.selected = function () { return [l]; }; e.drawStyle = function () {}; e.change = function (fn) { fn(this.doc); };
    rows = [];
    e.vectorPanel(new Node('div'));
    var buttons = rows[0].children, out = buttons.map(function (b) {
        return { icons: b.children.filter(function (n) { return n.localName === 'svg'; }).length, words: b.children.filter(function (n) { return n.localName === 'span'; }).map(function (n) { return n.textContent; }),
            label: b.getAttribute('aria-label'), pressed: b.getAttribute('aria-pressed'), off: !!b.disabled };
    });
    if (!buttons[2].disabled) { press(buttons[2]); }
    return { row: out, after: !!e.doc.layers[0].closed };
}
JS;

	file_put_contents($file, $head . "\n" . $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Smooth, Sharp and Closed each draw one icon and say their word once: the
// word is the button's name. Only Closed is an on-off button.
function test_image_editor_vector_panel_points_row()
{
	$r = image_editor_vector_panel_node('console.log(JSON.stringify({ open: panel(3, false), closed: panel(3, true) }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');

	foreach (array('open', 'closed') as $state) {
		pg_assert_same(3, count($r[$state]['row']), $state . ': three buttons');

		foreach (array('knotSmooth', 'knotSharp', 'pathClosed') as $i => $word) {
			$b = $r[$state]['row'][$i];

			pg_assert_same(array($word), $b['words'], $state . ': ' . $word . ' says its word once');
			pg_assert_same(1, $b['icons'], $state . ': ' . $word . ' has an icon');
			pg_assert_same(null, $b['label'], $state . ': ' . $word . ' is named by its word');
			pg_assert_false($b['off'], $state . ': ' . $word . ' can be pressed');
		}

		pg_assert_same(null, $r[$state]['row'][0]['pressed'], $state . ': Smooth is an action');
	}

	pg_assert_same('false', $r['open']['row'][2]['pressed'], 'an open path: Closed is not pressed');
	pg_assert_same('true', $r['closed']['row'][2]['pressed'], 'a closed path: Closed is pressed');
	pg_assert_true($r['open']['after'], 'a press closes the path');
	pg_assert_false($r['closed']['after'], 'a press opens it again');
}

// Two points make a line, which cannot be closed: the button is off, not a
// press that does nothing. A closed path can always be opened.
function test_image_editor_vector_panel_two_points()
{
	$r = image_editor_vector_panel_node('console.log(JSON.stringify({ open: panel(2, false), closed: panel(2, true) }));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_true($r['open']['row'][2]['off'], 'Closed is off');
	pg_assert_false($r['closed']['row'][2]['off'], 'a closed one can be opened');
	pg_assert_false($r['closed']['after'], 'and is');
}
