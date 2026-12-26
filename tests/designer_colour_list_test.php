<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual designer's colour list (colorSelectGroup() in
 * assets/js/style_designer.src.js): a swatch gets its colour from the page's
 * own document and carries no class of the panel, the page's document is
 * left as it was, a colour the page does not have is left out, and every
 * colour has a translated name of its own. Also the space above the steps
 * line of the empty designs screen. The functions are cut out of the script
 * and run under Node with a small stand-in for the page (skipped without
 * Node).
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
require_once(__DIR__ . '/helpers/language_map.php');

function _test_cl_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The function $name of the designer, '' when it has none.
function _test_cl_cut($source, $name)
{
	$from = strpos($source, "\n    function " . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');

	if ($from === false) {
		return '';
	}

	return substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from);
}

// Runs $js after the named functions, with the Turkish values as the
// panel's language, and returns what it leaves in `out`; null without Node.
function _test_cl_run($names, $js)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = _test_cl_source();
	$script = 'var sdDesign = {i18n: ' . json_encode((object) array_filter(pg_test_language_map(), 'is_string')) . "};\n"
		. "var selectedNode = {props: {}}, soon = 0, out = null;\n"
		. "function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdDotsSoon() { soon++; }\n";

	foreach (array_merge(array('_sdT'), $names) as $name) {
		$script .= _test_cl_cut($source, $name) . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcl');
	file_put_contents($file, $script . $js . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 12)));

	return json_decode(implode("\n", $out), true);
}

// A page of one element: `css` maps a class to its declarations; an element
// without a rule inherits the colour, as in a browser.
function _test_cl_page()
{
	return <<<'JS'
var log = [];
function El(tag) {
	this.tagName = tag.toUpperCase(); this.children = []; this.className = ''; this.parentElement = null; this.ownerDocument = doc; this.vars = {};
	var self = this;
	this.style = { setProperty: function (k, v) { self.vars[k] = v; } };
}
El.prototype.setAttribute = function () {};
El.prototype.appendChild = function (c) { c.parentElement = this; this.children.push(c); if (this === page || this === img) log.push('in ' + this.tagName); return c; };
El.prototype.remove = function () { var l = this.parentElement.children; l.splice(l.indexOf(this), 1); this.parentElement = null; gone = this; log.push('out'); };
Object.defineProperty(El.prototype, 'textContent', { set: function () { this.children = []; } });
var gone = null, reads = 0;
var css = {
	'text-primary': { color: 'rgb(200, 0, 0)' }, 'text-white': { color: 'rgb(255, 255, 255)' },
	'bg-primary': { backgroundColor: 'rgb(200, 0, 0)' }, 'bg-transparent': { backgroundColor: 'rgba(0, 0, 0, 0)' },
	'border-primary': { borderTopColor: 'rgb(200, 0, 0)' }
};
var win = { getComputedStyle: function (el) {
	reads++;
	var c = css[el.className] || {};
	var ink = c.color || el.parentElement.vars.color;
	return { color: ink, backgroundColor: c.backgroundColor || 'rgba(0, 0, 0, 0)', borderTopColor: c.borderTopColor || ink };
} };
var doc = { defaultView: win, createElement: function (t) { return new El(t); } };
var page = new El('section'), img = new El('img');
page.children.push(img); img.parentElement = page;
JS;
}

// The colours are the page's, an unknown class gives '', and the page's
// element holds what it held; an image is read beside, not inside.
function test_designer_colour_list_reads_the_page()
{
	$js = _test_cl_page() . <<<'JS'

var list = ['text-primary', 'text-white', 'text-body-tertiary', 'bg-primary', 'bg-transparent', 'bg-body-secondary', 'border-primary', 'border-info-subtle'];
var got = _sdPageColours(list, page);
var beside = _sdPageColours(['bg-primary'], img);
out = { got: got, beside: beside, log: log, left: page.children.length, inImg: img.children.length, emptied: gone.children.length, host: gone.className, shown: gone.vars.display, none: _sdPageColours(['bg-primary'], null) };
JS;
	$out = _test_cl_run(array('_sdPageColours'), $js);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'text-primary' => 'rgb(200, 0, 0)',
		'text-white' => 'rgb(255, 255, 255)',
		'text-body-tertiary' => '',
		'bg-primary' => 'rgb(200, 0, 0)',
		'bg-transparent' => 'rgba(0, 0, 0, 0)',
		'bg-body-secondary' => '',
		'border-primary' => 'rgb(200, 0, 0)',
		'border-info-subtle' => '',
	), $out['got']);
	pg_assert_same(array('bg-primary' => 'rgb(200, 0, 0)'), $out['beside']);
	pg_assert_same(array('in SECTION', 'out', 'in SECTION', 'out'), $out['log'], 'one element put in and taken out a read');
	pg_assert_same(1, $out['left'], 'the page holds what it held');
	pg_assert_same(0, $out['inImg']);
	pg_assert_same(0, $out['emptied'], 'an observer finds no class to read');
	pg_assert_same('sd-dz', $out['host'], 'the canvas observers skip it');
	pg_assert_same('none', $out['shown'], 'never drawn');
	pg_assert_same(array(), $out['none'], 'no page: nothing is known');
}

// The lists the panel draws, as they stand in the source.
function _test_cl_lists()
{
	$source = _test_cl_source();
	$lists = array();
	preg_match_all('/var (tColors|bColors|borderColors) = \[(.*?)\];/s', $source, $m, PREG_SET_ORDER);

	foreach ($m as $one) {
		preg_match_all("/'([^']*)'/", preg_replace('~//[^\n]*~', '', $one[2]), $c);
		$prefix = array('tColors' => 'text-', 'bColors' => 'bg-', 'borderColors' => 'border-');
		$lists[] = array($prefix[$one[1]], $c[1]);
	}

	return $lists;
}

// Every list: a swatch names its class and none of the panel's, and each row
// has a Turkish name no other row has, the same in the hidden select and on
// the button.
function test_designer_colour_list_rows()
{
	$lists = _test_cl_lists();
	pg_assert_same(5, count($lists), 'the five lists of the panel');
	$out = _test_cl_run(array('_sdDotHtml', '_sdColourName', '_sdColourGroup', 'colorSelectGroup'), 'out = ' . json_encode($lists) . <<<'JS'
.map(function (l) {
	var colors = l[1].filter(function (c) { return c && c !== '|'; });
	selectedNode.props.cssClass = 'text-center ' + l[0] + colors[colors.length - 1];
	var html = colorSelectGroup(l[0], l[1]);
	var rows = html.split('class="sd-cp-option').slice(1);
	return {
		want: colors.map(function (c) { return l[0] + c; }),
		cols: rows.map(function (r) { return (r.match(/data-sd-col="([^"]*)"/) || ['', ''])[1]; }),
		names: rows.map(function (r) { return r.match(/sd-cp-opt-lbl">([^<]*)</)[1]; }),
		options: (html.match(/<option [^>]*>[^<]*/g) || []).map(function (o) { return o.split('>')[1]; }),
		label: html.match(/sd-cp-label">([^<]*)</)[1],
		groups: (html.match(/sd-cp-grp-lbl"[^>]*>[^<]*/g) || []).map(function (g) { return g.split('>')[1]; }),
		panel: /class="[^"]*\b(bg|text|border)-/.test(html),
		selected: (html.match(/aria-selected="true"/g) || []).length
	};
});
JS
	);

	if ($out === null) {
		return;
	}

	foreach ($out as $i => $list) {
		pg_assert_false($list['panel'], 'no class of the panel on a swatch');
		pg_assert_same(array_merge(array(''), $list['want']), $list['cols']);
		pg_assert_same(count($list['names']), count(array_unique($list['names'])), 'a name of its own: ' . implode(', ', $list['names']));
		pg_assert_same($list['names'], $list['options']);
		pg_assert_same(end($list['names']), $list['label']);
		pg_assert_same(1, $list['selected']);
		pg_assert_same(count($list['groups']), count(array_unique($list['groups'])));

		foreach ($list['names'] as $n => $name) {
			pg_assert_false((bool) preg_match('/\b(Primary|Secondary|Success|Danger|Warning|Info|Light|Dark|White|Black|Muted|Body|Transparent|None)\b/', $name), $name . ' is translated');
		}
	}

	pg_assert_same(array('Temel', 'Vurgulu'), $out[0]['groups'], 'the Text section: a group is named by its colours');
	pg_assert_same(array('Temel', 'Soluk'), $out[1]['groups']);
}

// Opening paints the list with one read and hides what the page lacks, the
// chosen colour never.
function test_designer_colour_list_open_reads_once()
{
	$source = _test_cl_source();
	$open = _test_cl_cut($source, '_sdCpOpen');
	pg_assert_same(1, substr_count($open, '_sdDotsPaint('));
	pg_assert_same(1, substr_count(_test_cl_cut($source, '_sdDotsPaint'), '_sdPageColours('));
	pg_assert_contains("!o.classList.contains('sd-cp-opt-active')", $open);
	pg_assert_contains('_sdDotsSoon();', _test_cl_cut($source, 'applyCanvasTheme'));
}

// The steps line of the empty designs screen stands off the start cards by
// the space the cards have above them: its rule outweighs `.sdh-first > p`.
function test_designer_home_first_steps_space()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/designer_home.css');
	pg_assert_same(1, preg_match('/\.sdh-first > \.sdh-first-steps \{([^}]*)\}/', $css, $steps));
	pg_assert_same(1, preg_match('/\.sdh-first-starts \{([^}]*)\}/', $css, $starts));
	pg_assert_same(1, preg_match('/margin(?:-top)?:\s*([\d.]+rem)/', $starts[1], $above), $starts[1]);
	pg_assert_contains('margin: ' . $above[1] . ' 0 0;', $steps[1]);
}
