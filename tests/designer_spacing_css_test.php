<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Spacing box in a design without Bootstrap
 * (assets/js/pg_spacing_css.js, window.PGSpacingCss): margin and padding
 * kept as CSS on the element's custom style class, the base rule for XS
 * and one @media rule a larger size; every side at every size written and
 * read back, the margin and padding shorthands, a side the element's style
 * attribute holds moved into the base rule, the style attribute where a
 * custom style is off, the refused values, the steps, and the wiring of the
 * host and the part. Runs in Node; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $script with the module as S; returns what it prints as JSON, null
// without Node.
function spacing_css_test_run($script)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgspc');

	if ($file === false) {
		return null;
	}

	$dir = PG_FUNCTIONS_DIR . '/assets/js';
	file_put_contents($file,
		"global.window = {};\n"
		. 'require(' . json_encode($dir . '/pg_user_styles.js') . ");\n"
		. 'require(' . json_encode($dir . '/pg_custom_style.js') . ");\n"
		. 'require(' . json_encode($dir . '/pg_size_style.js') . ");\n"
		. 'var S = require(' . json_encode($dir . '/pg_spacing_css.js') . ");\n"
		. $script
	);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	if ($code !== 0) {
		pg_assert_false(true, implode("\n", $out));

		return null;
	}

	return json_decode(implode("\n", $out), true);
}

// Every side of both boxes at every size is a declaration of the class's
// rule for that size, and read back as set there.
function test_spacing_css_every_side_at_every_size()
{
	$r = spacing_css_test_run(
		'var c = "pgs-abc123", out = [];'
		. '["m", "p"].forEach(function (k) { S.SIDES.forEach(function (side) { S.SIZES.forEach(function (size) {'
		. '  var t = S.write("", c, k, size, [side], "24px");'
		. '  var back = S.read(t, c, k, size)[side];'
		. '  var other = S.SIDES.filter(function (o) { return o !== side; }).every(function (o) { return S.read(t, c, k, size)[o].value === ""; });'
		. '  out.push({ k: k, side: side, size: size, text: t, back: back, other: other, held: S.held(t, c) });'
		. '}); }); });'
		. 'console.log(JSON.stringify(out));'
	);

	if ($r === null) {
		return;
	}

	$props = array('m' => 'margin', 'p' => 'padding');
	$names = array('t' => 'top', 'e' => 'right', 'b' => 'bottom', 's' => 'left');
	$media = array('sm' => 576, 'md' => 768, 'lg' => 992, 'xl' => 1200, 'xxl' => 1400);
	pg_assert_same(48, count($r), 'two kinds, four sides, six sizes');

	foreach ($r as $case) {
		$decl = $props[$case['k']] . '-' . $names[$case['side']] . ': 24px;';
		$rule = ".pgs-abc123 {\n  " . $decl . "\n}\n";

		if ($case['size'] !== 'xs') {
			$rule = '@media (min-width: ' . $media[$case['size']] . "px) {\n  .pgs-abc123 {\n    " . $decl . "\n  }\n}\n";
		}

		$what = $case['k'] . ' ' . $case['side'] . ' ' . $case['size'];
		pg_assert_same($rule, $case['text'], 'written: ' . $what);
		pg_assert_same(array('value' => '24px', 'here' => true, 'size' => $case['size']), $case['back'], 'read back: ' . $what);
		pg_assert_true($case['other'], 'the other sides stay empty: ' . $what);
		pg_assert_same(array($case['size']), $case['held'], 'the size holds a value: ' . $what);
	}
}

// A larger size over a smaller one, as the browser applies the rules; the
// sizes write in size order and clearing one leaves the others.
function test_spacing_css_sizes_cascade()
{
	$r = spacing_css_test_run(
		'var c = "pgs-abc123";'
		. 'var t = S.write("", c, "p", "md", ["t"], "2rem");'
		. 't = S.write(t, c, "p", "xs", ["t"], "1rem");'
		. 'var o = { text: t, sm: S.read(t, c, "p", "sm").t, md: S.read(t, c, "p", "md").t, xxl: S.read(t, c, "p", "xxl").t,'
		. ' held: S.held(t, c), cleared: S.write(t, c, "p", "md", ["t"], ""), none: S.read("", c, "p", "xs").t };'
		. 'console.log(JSON.stringify(o));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(".pgs-abc123 {\n  padding-top: 1rem;\n}\n\n@media (min-width: 768px) {\n  .pgs-abc123 {\n    padding-top: 2rem;\n  }\n}\n", $r['text'], 'the base rule before the size\'s');
	pg_assert_same(array('value' => '1rem', 'here' => false, 'size' => 'xs'), $r['sm'], 'SM takes XS\'s');
	pg_assert_same(array('value' => '2rem', 'here' => true, 'size' => 'md'), $r['md']);
	pg_assert_same(array('value' => '2rem', 'here' => false, 'size' => 'md'), $r['xxl'], 'XXL takes MD\'s');
	pg_assert_same(array('xs', 'md'), $r['held']);
	pg_assert_same(".pgs-abc123 {\n  padding-top: 1rem;\n}\n\n", $r['cleared'], 'MD cleared: its rule and @media go');
	pg_assert_same(array('value' => '', 'here' => false, 'size' => ''), $r['none']);
}

// margin and padding shorthands of one to four values are read; writing or
// clearing a side of one writes the four sides in its place; Alt writes the
// shorthand in place of every side.
function test_spacing_css_shorthands()
{
	$r = spacing_css_test_run(
		'var c = "pgs-abc123", o = {};'
		. 'var sides = function (t, k) { var x = S.read(t, c, k, "xs"); return [x.t.value, x.e.value, x.b.value, x.s.value]; };'
		. 'var rule = function (body) { return ".pgs-abc123 {\n  " + body + "\n}\n"; };'
		. 'o.one = sides(rule("margin: 8px;"), "m");'
		. 'o.two = sides(rule("margin: 8px auto;"), "m");'
		. 'o.three = sides(rule("padding: 1px 2px 3px;"), "p");'
		. 'o.four = sides(rule("padding: 1px 2px 3px 4px;"), "p");'
		. 'o.calc = sides(rule("padding: calc(1rem + 2px) var(--gap);"), "p");'
		. 'o.later = sides(rule("margin: 8px;\n  margin-top: 0;"), "m");'
		. 'o.side = S.write(rule("margin: 8px auto;"), c, "m", "xs", ["t"], "1rem");'
		. 'o.clear = S.write(rule("padding: 8px;"), c, "p", "xs", ["s"], "");'
		. 'o.alt = S.write(rule("margin-top: 4px;\n  margin-left: 2px;\n  color: red;"), c, "m", "xs", S.SIDES, "1rem", true);'
		. 'o.altClear = S.write(rule("margin: 4px;\n  color: red;"), c, "m", "xs", S.SIDES, "", true);'
		. 'o.kept = S.write(rule("margin: 8px;"), c, "p", "xs", ["t"], "2px");'
		. 'console.log(JSON.stringify(o));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('8px', '8px', '8px', '8px'), $r['one'], 'one value: all four');
	pg_assert_same(array('8px', 'auto', '8px', 'auto'), $r['two'], 'two values: block, inline');
	pg_assert_same(array('1px', '2px', '3px', '2px'), $r['three'], 'three values');
	pg_assert_same(array('1px', '2px', '3px', '4px'), $r['four'], 'four values');
	pg_assert_same(array('calc(1rem + 2px)', 'var(--gap)', 'calc(1rem + 2px)', 'var(--gap)'), $r['calc'], 'a function is one value');
	pg_assert_same(array('0', '8px', '8px', '8px'), $r['later'], 'a side after the shorthand wins');
	pg_assert_same(".pgs-abc123 {\n  margin-top: 1rem;\n  margin-right: auto;\n  margin-bottom: 8px;\n  margin-left: auto;\n}\n", $r['side'], 'a side of a shorthand: four sides in its place');
	pg_assert_same(".pgs-abc123 {\n  padding-top: 8px;\n  padding-right: 8px;\n  padding-bottom: 8px;\n}\n", $r['clear'], 'a side of a shorthand cleared: only that side goes');
	pg_assert_same(".pgs-abc123 {\n  color: red;\n  margin: 1rem;\n}\n", $r['alt'], 'Alt: the shorthand in place of the sides');
	pg_assert_same(".pgs-abc123 {\n  color: red;\n}\n", $r['altClear'], 'Alt cleared: every margin goes, the rest stays');
	pg_assert_same(".pgs-abc123 {\n  margin: 8px;\n  padding-top: 2px;\n}\n", $r['kept'], 'the other kind is not touched');
}

// The values a side takes: any CSS length, auto on margins, a var(--…);
// a bare number is pixels; a value with ; { or } is refused, and so is a
// word, auto on padding and a negative padding. A refused value writes
// nothing.
function test_spacing_css_values_and_refusals()
{
	$r = spacing_css_test_run(
		'var c = "pgs-abc123", t = ".pgs-abc123 {\n  margin-top: 4px;\n}\n";'
		. 'var ins = ["24", "0", "1.5rem", "50%", "-8px", " 2em ", "var(--space)", "calc(1rem + 2px)", "clamp(1rem, 2vw, 3rem)", "auto", "oto", "AUTO", ""];'
		. 'var bad = ["1px;color:red", "1px}", "{", "big", "1px 2px", "calc(1rem", "url(x)"];'
		. 'console.log(JSON.stringify({'
		. ' m: ins.map(function (v) { return S.value(v, "m"); }),'
		. ' p: ["auto", "-8px", "8px"].map(function (v) { return S.value(v, "p"); }),'
		. ' bad: bad.map(function (v) { return S.value(v, "m"); }),'
		. ' writes: bad.concat(["auto"]).map(function (v) { return S.write(t, c, "p", "xs", ["t"], v) === t; }),'
		. ' noClass: S.write(t, "foo", "m", "xs", ["t"], "8px") === t,'
		. ' bare: S.write("", c, "m", "xs", ["t"], "12")'
		. '}));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('24px', '0', '1.5rem', '50%', '-8px', '2em', 'var(--space)', 'calc(1rem + 2px)', 'clamp(1rem, 2vw, 3rem)', 'auto', 'auto', 'auto', ''), $r['m'], 'margins');
	pg_assert_same(array(null, null, '8px'), $r['p'], 'no auto and no negative padding');
	pg_assert_same(array_fill(0, 7, null), $r['bad'], 'refused');
	pg_assert_same(array_fill(0, 8, true), $r['writes'], 'a refused value writes nothing');
	pg_assert_true($r['noClass'], 'no custom style class: nothing written');
	pg_assert_same(".pgs-abc123 {\n  margin-top: 12px;\n}\n", $r['bare'], 'a bare number is written as pixels');
}

// A side the element's style attribute holds beats every rule: it moves
// into the base rule, after what the rule holds, and leaves the attribute.
function test_spacing_css_moves_the_inline_value()
{
	$r = spacing_css_test_run(
		'var c = "pgs-abc123";'
		. 'var base = ".pgs-abc123 {\n  color: red;\n  margin: 2px;\n}\n";'
		. 'var m = S.moveInline(base, c, "color: blue; margin-top: 5px; padding: 1rem 2rem");'
		. 'var none = S.moveInline(base, c, "color: blue");'
		. 'var fresh = S.moveInline("", c, "margin-left: auto");'
		. 'console.log(JSON.stringify({ m: m, none: none, fresh: fresh, has: S.inline("color: blue; padding-top: 1px"), not: S.inline("color: blue"),'
		. ' read: S.read(m.text, c, "m", "xs").t, pad: S.read(m.text, c, "p", "lg").e }));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same('color: blue', $r['m']['style'], 'the attribute keeps the rest');
	pg_assert_same(".pgs-abc123 {\n  color: red;\n  margin-top: 5px;\n  margin-right: 2px;\n  margin-bottom: 2px;\n  margin-left: 2px;\n  padding: 1rem 2rem;\n}\n", $r['m']['text'], 'moved after the rule\'s own');
	pg_assert_same(array('value' => '5px', 'here' => true, 'size' => 'xs'), $r['read']);
	pg_assert_same(array('value' => '2rem', 'here' => false, 'size' => 'xs'), $r['pad']);
	pg_assert_same(array('text' => ".pgs-abc123 {\n  color: red;\n  margin: 2px;\n}\n", 'style' => 'color: blue'), $r['none'], 'nothing to move');
	pg_assert_same(array('text' => ".pgs-abc123 {\n  margin-left: auto;\n}\n", 'style' => ''), $r['fresh'], 'the base rule made');
	pg_assert_true($r['has'], 'a padding side is held inline');
	pg_assert_false($r['not'], 'no side held inline');
}

// Where a custom style is off (a system widget, a shared component): the
// style attribute holds one value for every size.
function test_spacing_css_style_attribute()
{
	$r = spacing_css_test_run(
		'console.log(JSON.stringify({'
		. ' read: S.styleRead("color: red; margin: 4px 8px", "m").e,'
		. ' none: S.styleRead("color: red", "p").t,'
		. ' side: S.styleWrite("color: red; margin: 4px", "m", ["t"], "1rem"),'
		. ' add: S.styleWrite("color: red", "p", ["t", "b"], "8px"),'
		. ' clear: S.styleWrite("padding-top: 8px; color: red", "p", ["t"], ""),'
		. ' alt: S.styleWrite("margin-top: 1px; margin-left: 2px", "m", S.SIDES, "0", true),'
		. ' bad: S.styleWrite("color: red", "m", ["t"], "1px;x")'
		. '}));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('value' => '8px', 'here' => true, 'size' => 'xs'), $r['read']);
	pg_assert_same(array('value' => '', 'here' => false, 'size' => ''), $r['none']);
	pg_assert_same('color: red; margin-top: 1rem; margin-right: 4px; margin-bottom: 4px; margin-left: 4px', $r['side']);
	pg_assert_same('color: red; padding-top: 8px; padding-bottom: 8px', $r['add'], 'Shift: the opposite side too');
	pg_assert_same('color: red', $r['clear']);
	pg_assert_same('margin: 0', $r['alt']);
	pg_assert_same('color: red', $r['bad'], 'refused');
}

// Drag and the arrows step on Bootstrap's scale, so both kinds of design
// space alike, from the nearest step of a typed length; px is what shows.
function test_spacing_css_steps()
{
	$r = spacing_css_test_run(
		'console.log(JSON.stringify({'
		. ' up: [["", 1], ["0", 1], ["0.25rem", 1], ["24px", 1], ["20px", 1], ["20px", -1], ["1rem", -1], ["0", -1], ["3rem", 1], ["5%", 1], ["0.5rem", 3]].map(function (a) { return S.step(a[0], a[1], "p"); }),'
		. ' auto: [S.step("3rem", 1, "m"), S.step("auto", -1, "m")],'
		. ' px: ["0", "1.5rem", "12px", "0.25rem", "50%", "auto", ""].map(S.px)'
		. '}));'
	);

	if ($r === null) {
		return;
	}

	pg_assert_same(array('0', '0.25rem', '0.5rem', '3rem', '1.5rem', '1rem', '0.5rem', '0', '3rem', '0', '3rem'), $r['up']);
	pg_assert_same(array('auto', '3rem'), $r['auto'], 'auto above 3rem on margins');
	pg_assert_same(array('0px', '24px', '12px', '4px', '', '', ''), $r['px']);
}

// The host chooses the writer: a design without Bootstrap hands the part
// the CSS host, keeps the box and still removes the ten class rows; a
// Bootstrap design's host is today's.
function test_spacing_css_wiring()
{
	$bundles = pg_js_bundles();
	$part = $bundles['assets/js/style_designer_spacing.min.js'];
	pg_assert_true(in_array('assets/js/pg_spacing_css.js', $part, true), 'the writer is in the spacing part');
	pg_assert_true(array_search('assets/js/pg_spacing_css.js', $part, true) > array_search('assets/js/pg_size_style.js', $part, true), 'after PGSizeStyle, which it writes through');
	pg_assert_false(in_array('assets/js/pg_spacing_css.js', $bundles['assets/js/style_designer.min.js'], true), 'not in the core');

	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('css: _sdUsesBootstrap() ? null : _sdSpCssHost(nodes),', $core, 'the host chooses the writer');
	pg_assert_contains("panel.querySelectorAll('.sd-bm-wrap:not([data-sd-spbox])')", $core, 'the corners still go, the box stays');
	pg_assert_contains("button:not(.sd-sp-toggle), [data-sd-spbox]'", $core, 'the box keeps its section');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_spacing.js');
	pg_assert_contains('if (host.css) { _spcDraw(host); return; }', $js, 'the part draws the CSS box');
	pg_assert_contains("_sdT('Set by the design\\'s stylesheet')", $js, 'a value the stylesheet beats');
	pg_assert_contains('var P = window.PGSpacingCss;', $js);

	$tr = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/s.json'), true);
	pg_assert_true(isset($tr["Set by the design's stylesheet"]), 'translated');
}
