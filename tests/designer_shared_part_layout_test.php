<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shared component inside a laid-out parent on the visual
 * designer's canvas: the page prints the component's element as the parent's
 * own child, so the canvas gives the component no box there and its rules
 * for the parent's children reach the element through it
 * (_sdPartBareWants(), _sdPartTwinCss(), _sdBridgeCompound()). The functions
 * are cut out of assets/js/style_designer.src.js and run under Node; on a
 * machine without Node the test is skipped.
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

// Runs $script after the named functions and one-line variables of the
// designer and returns what it prints as JSON; null without Node.
function designer_shared_part_layout_run($functions, $variables, $script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = '';

	foreach ($variables as $name) {
		pg_assert_true(preg_match('/\n    var ' . $name . ' = [^\n]*;\n/', $source, $m) === 1, $name . ' is in the editor');
		$cut .= isset($m[0]) ? $m[0] : '';
	}

	foreach ($functions as $name) {
		$start = strpos($source, "\n    function " . $name . '(');
		$end = ($start === false) ? false : strpos($source, "\n    }\n", $start);
		pg_assert_true($end !== false, $name . '() is in the editor');
		$cut .= ($end === false) ? '' : substr($source, $start, $end - $start + 6);
	}

	$file = tempnam(sys_get_temp_dir(), 'pgpart');
	file_put_contents($file, $cut . $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A canvas rule for a parent's children is followed by the same rule through
// the component, with a position test asked of the component.
function test_designer_shared_part_layout_rules_reach_the_element()
{
	$got = designer_shared_part_layout_run(
		array('_sdSelEscEnd', '_sdSelSplitList', '_sdPartTwinCss', '_sdPartTwins'),
		array('_SD_PART_AT'),
		'console.log(JSON.stringify(['
			. '".row > .sd-wrap { flex:1; }",'
			. '".list-group > .sd-wrap:not(:first-child) > .list-group-item { border-top-width:0; }",'
			. '".sd-shared-inner > .sd-wrap { margin:0; }",'
			. '".row { display:flex; }"'
			. '].map(_sdPartTwinCss)));'
	);

	if ($got === null) {
		return;
	}

	$in = ' > :where(.sd-shared-inner) > ';
	$root = $in . ':where([data-sd-type="root"]) > :where(:not(.sd-tb)) > ';

	pg_assert_same('.row > .sd-wrap, .row > :where(.sd-part-bare)' . $in . '.sd-wrap, .row > :where(.sd-part-bare)' . $root . '.sd-wrap { flex:1; }', $got[0], 'a column rule');
	pg_assert_contains('.list-group > :where(.sd-part-bare):not(:first-child)' . $in . '.sd-wrap > .list-group-item', $got[1], 'the place is the component\'s');
	pg_assert_same('.sd-shared-inner > .sd-wrap { margin:0; }', $got[2], 'the component\'s own rules have no second form');
	pg_assert_same('.row { display:flex; }', $got[3], 'a rule without a wrapper stays');
}

// The component's box goes where the parent lays its children out or the
// element runs in the line, and stays in a plain run of blocks.
function test_designer_shared_part_layout_box_only_among_blocks()
{
	$got = designer_shared_part_layout_run(
		array('_sdPartBareWants'),
		array(),
		'var flat = false, _SD_PART_BOXLESS = [".btn-group"];'
			. 'function _sdFxFlatOn() { return flat; }'
			. 'function _sdPartEls(w) { return w.el ? [w.el] : []; }'
			. 'function _sdLayoutParent(w) { return w.parent; }'
			. 'var win = { getComputedStyle: function (e) { return e.cs; } };'
			. 'function ask(parent, el, own) { return _sdPartBareWants({ style: { display: own || "" }, el: el && { cs: Object.assign({ display: "block", position: "static", cssFloat: "none" }, el) }, parent: { cs: { display: parent }, matches: function () { return false; } } }, win); }'
			. 'var r = ["flex", "inline-flex", "grid", "table-row", "table-row-group", "block", "table-cell"].map(function (d) { return ask(d, {}); });'
			. 'r.push(ask("block", { display: "inline-block" }), ask("block", { position: "absolute" }), ask("flex", null), ask("flex", {}, "none"));'
			. 'flat = true; r.push(ask("block", {}));'
			. 'console.log(JSON.stringify(r));'
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(true, true, true, true, true, false, false), array_slice($got, 0, 7), 'by the parent\'s layout');
	pg_assert_same(array(true, true), array_slice($got, 7, 2), 'an element in the line, or placed absolutely');
	pg_assert_same(array(false, false), array_slice($got, 9, 2), 'an empty component, or one hidden on the canvas, keeps its box');
	pg_assert_same(true, $got[11], 'in a design where no wrapper has a box');
}
