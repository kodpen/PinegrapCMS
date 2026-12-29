<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Try the form" on the designer canvas (board C3 of the form conditions
 * drawing): the part 'formtry' after the site's rule twin and its pure
 * runner (assets/js/pg_form_try.js), run under Node (skipped on a machine
 * without Node) for the rules, the cascade, groups, steps and required
 * marks; the core's switch, its frame and the 55 % fade read from the
 * source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The JSON $body prints with PgFormRules as R and PgFormTry as T, a tree
// builder and the accessor the part hands over; null without Node.
function form_try_test_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$dir = PG_FUNCTIONS_DIR . '/assets/js/';
	$js = 'var R = require(' . json_encode($dir . 'pg_form_rules.js') . ');' . "\n"
		. 'var T = require(' . json_encode($dir . 'pg_form_try.js') . ');' . "\n"
		// A node: {id, tag, name, rules, section, flag, children}.
		. 'var seq = 0; function N(o, kids) { o.children = kids || []; o._id = o._id || ("n" + (++seq)); return o; }' . "\n"
		. 'var A = {' . "\n"
		. '  isControl: function (n) { return n.tag === "input"; },' . "\n"
		. '  name: function (n) { return n.name || ""; },' . "\n"
		. '  rules: function (n) { return n.rules || {}; },' . "\n"
		. '  isBreak: function (n) { return n.section === "form_step"; },' . "\n"
		. '  section: function (n) { return n.section || ""; },' . "\n"
		. '  flag: function (n) { return n.flag || ""; },' . "\n"
		. '  fields: function (top) { var by = {}, list = [];' . "\n"
		. '    (function w(n) { if (n.tag === "input" && n.name) { var k = n.name.toLowerCase(); if (!by[k]) { by[k] = {key: k, members: []}; list.push(by[k]); } by[k].members.push(n); }' . "\n"
		. '      n.children.forEach(w); })(top); return list; }' . "\n"
		. '};' . "\n"
		. 'function is(field, answers) { return {join: "all", conds: [{field: field, op: "is", answers: answers}]}; }' . "\n"
		. 'function ids(list) { return list.map(function (n) { return n._id; }); }' . "\n";

	$file = tempnam(sys_get_temp_dir(), 'pgformtry');
	file_put_contents($file, $js . "\nconsole.log(JSON.stringify((function () {" . $body . "})()));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The part: handed to every editor, its rule twin and runner first, kept out
// of the core bundle.
function test_form_try_is_a_part_after_the_rule_twin()
{
	$parts = pg_designer_parts();
	pg_assert_same('assets/js/style_designer_formtry.min.js', isset($parts['formtry']) ? $parts['formtry'] : null, 'the part formtry');

	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/pg_form_rules.js', 'assets/js/pg_form_try.js', 'assets/js/style_designer_formtry.js'),
		$bundles['assets/js/style_designer_formtry.min.js'], 'the site\'s twin and the runner run first');
	pg_assert_false(in_array('assets/js/style_designer_formtry.js', $bundles['assets/js/style_designer.min.js'], true), 'not in the core bundle');
	pg_assert_same('always', pg_designer_part_files()['formtry']['when'], 'handed to every editor');
}

// An answer opens a field; a field shown by a hidden field is hidden too
// (the cascade); "Required when" requires only a shown field.
function test_form_try_rules_and_cascade()
{
	$got = form_try_test_node(
		'var d = N({tag: "input", name: "delivery"});'
		. 'var a = N({tag: "input", name: "address", rules: {shown_when: is("delivery", ["Courier"])}});'
		. 'var f = N({tag: "input", name: "floor", rules: {shown_when: {join: "all", conds: [{field: "address", op: "filled"}]}}});'
		. 'var t = N({tag: "input", name: "time", rules: {required_when: is("delivery", ["Pickup"])}});'
		. 'var p = T.plan(N({tag: "form"}, [d, a, f, t]), A);'
		. 'return {'
		. ' none: T.verdict(p, {delivery: [], address: ["x"], floor: [], time: []}, R),'
		. ' courier: T.verdict(p, {delivery: ["Courier"], address: ["x"], floor: [], time: []}, R),'
		. ' pickup: T.verdict(p, {delivery: ["pickup"], address: ["x"], floor: [], time: []}, R)'
		. '};');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('address' => true, 'floor' => true), $got['none']['off'], 'no answer: the address and the field it shows are hidden');
	pg_assert_same(array(), $got['courier']['off'], 'Courier opens the address, a filled address the floor');
	pg_assert_same(array('time' => false), $got['courier']['required'], 'Courier: the time is not required');
	pg_assert_same(array('time' => true), $got['pickup']['required'], 'Pickup (without case): the time is required');
}

// Two fields that show each other start shown and stay shown only while
// both rules hold: from "all shown", only ever hiding more.
function test_form_try_cycle_cannot_flip()
{
	$got = form_try_test_node(
		'var x = N({tag: "input", name: "x", rules: {shown_when: {join: "all", conds: [{field: "y", op: "filled"}]}}});'
		. 'var y = N({tag: "input", name: "y", rules: {shown_when: {join: "all", conds: [{field: "x", op: "filled"}]}}});'
		. 'var p = T.plan(N({tag: "form"}, [x, y]), A);'
		. 'return [T.verdict(p, {x: ["1"], y: ["1"]}, R).off, T.verdict(p, {x: ["1"], y: []}, R).off];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(), $got[0], 'both filled: both shown');
	pg_assert_same(array('x' => true, 'y' => true), $got[1], 'one empty: both hidden, never flipping back');
}

// A field's row is the largest box holding no control of another field; a
// group's rule hides its fields, a gone field asks nothing.
function test_form_try_rows_and_groups()
{
	$got = form_try_test_node(
		'var lab = N({tag: "label"}), a = N({tag: "input", name: "address", rules: {shown_when: is("delivery", ["Courier"])}});'
		. 'var row = N({tag: "div"}, [lab, a]);'
		. 'var d = N({tag: "input", name: "delivery"});'
		. 'var g = N({tag: "div", rules: {shown_when: is("delivery", ["Pickup"])}}, [N({tag: "input", name: "store"}), N({tag: "input", name: "id_no"})]);'
		. 'var gone = N({tag: "div", rules: {shown_when: is("nothing", ["x"])}}, [N({tag: "input", name: "other"})]);'
		. 'var p = T.plan(N({tag: "form"}, [N({tag: "div"}, [d]), row, g, gone]), A);'
		. 'var v = T.verdict(p, {delivery: ["Courier"], address: [], store: [], id_no: [], other: []}, R);'
		. 'return {row: ids(p.fields[1].rows), want: row._id, groups: p.groups.map(function (x) { return x.keys; }), off: v.off, groupOff: v.groupOff};');

	if ($got === null) {
		return;
	}

	pg_assert_same(array($got['want']), $got['row'], 'the address\'s row is its box with its label');
	pg_assert_same(array(array('store', 'id_no'), array('other')), $got['groups'], 'each group knows its fields');
	pg_assert_same(array('store' => true, 'id_no' => true), $got['off'], 'the hidden group hides its fields');
	pg_assert_same(array(true, false), $got['groupOff'], 'a group whose field is gone stays shown');
}

// A stepped form: the steps of the first container with a break, an empty
// step left out, the designed step buttons no step's content; a step's rule
// hides the step and its fields.
function test_form_try_steps()
{
	$got = form_try_test_node(
		'var b1 = N({tag: "div", section: "form_step"}), b2 = N({tag: "div", section: "form_step", rules: {shown_when: is("delivery", ["Courier"])}});'
		. 'var b3 = N({tag: "div", section: "form_step"}), b4 = N({tag: "div", section: "form_step"});'
		. 'var back = N({tag: "button", flag: "has_prev_step"}), next = N({tag: "button", flag: "has_next_step"});'
		. 'var nav = N({tag: "div", section: "form_step_nav"}, [back, next]);'
		. 'var intro = N({tag: "p"});'
		. 'var box = N({tag: "div"}, [intro, b1, N({tag: "input", name: "delivery"}), b2, N({tag: "input", name: "address"}), b3, b4, N({tag: "input", name: "notes"}), nav]);'
		. 'var p = T.plan(N({tag: "form"}, [box]), A);'
		. 'var hidden = T.verdict(p, {delivery: ["Pickup"], address: [], notes: []}, R);'
		. 'var shown = T.verdict(p, {delivery: ["Courier"], address: [], notes: []}, R);'
		. 'return {steps: p.steps.map(function (s) { return s.brk._id; }), want: [b1._id, b2._id, b4._id], dropped: ids(p.dropped), b3: b3._id,'
		. ' nav: [ids(p.nav.back), ids(p.nav.next)], navWant: [[back._id], [next._id]], hidden: [hidden.stepOff, hidden.off], shown: shown.stepOff,'
		. ' place: R.stepPlace(hidden.stepOff, 1)};');

	if ($got === null) {
		return;
	}

	pg_assert_same($got['want'], $got['steps'], 'three steps, the empty one left out');
	pg_assert_same(array($got['b3']), $got['dropped'], 'the empty step\'s break is dropped');
	pg_assert_same($got['navWant'], $got['nav'], 'the designed Back and Next');
	pg_assert_same(array(array(false, true, false), array('address' => true)), $got['hidden'], 'Pickup hides the address step and its field');
	pg_assert_same(array(false, false, false), $got['shown'], 'Courier shows every step');
	pg_assert_same(array('n' => 2, 'of' => 2, 'prev' => 0, 'next' => -1, 'to' => 2), $got['place'], 'the hidden step gives way to the next shown one');
}

// The core: the switch on a Custom Form's band, the frame and line while
// trying, the part's apply, the fade while off, values forgotten when off.
function test_form_try_core_wiring()
{
	$core = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("if (_bandKind === 'custom_form' && sid > 0) band.appendChild(_sdCfTryChip(doc, node, sid));", $core, 'the switch is on a Custom Form\'s band');
	pg_assert_contains("b.textContent = _sdT('Try the form');", $core, 'the switch says Try the form');
	pg_assert_contains("var _sdCfTrying = {};", $core, 'off at every load: kept in memory only');
	pg_assert_contains("if (_isSysWidget && _sdCfTrying[sid]) _sdCfTryRun(wrapper, inner, cached.tree, sid);", $core, 'a widget being tried runs the part');
	pg_assert_contains("_sdPartCall('formtry', 'apply', [inner, widgetTree, sid])", $core, 'apply()');
	pg_assert_contains("_sdPartCall('formtry', 'fade', [inner, cached.tree])", $core, 'the fade while off');
	pg_assert_contains("note.textContent = _sdT('Trying the form. Nothing is sent.');", $core, 'the line while trying');
	pg_assert_contains("_sdPartApis.formtry.drop(sid)", $core, 'off forgets what was typed');
	pg_assert_contains("'.sd-wrap.sd-cf-rule-fade > :not(.sd-tb):not(.sd-chip-row):not(:has(> .sd-chip-row)) { filter:opacity(.55); }'", $core, 'the 55 % draw');
	pg_assert_contains("'.sd-system-wrap.sd-cf-trying > .sd-shared-inner > .sd-system-template-band { display:inline-flex; }'", $core, 'the band stays while trying');
	pg_assert_contains("'fieldset > .sd-wrap:has(> legend) + * { clear:left; }'", $core, 'a radio group\'s first answer stands under its legend');
}

// The part never writes the tree: it reads nodes through the accessor and
// changes only the drawn canvas; a click inside selects nothing.
function test_form_try_part_writes_nothing_into_the_design()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_formtry.js');

	pg_assert_true(strpos($js, "StyleDesigner.definePart('formtry', function (K) {") !== false, 'registers the part');
	pg_assert_true(strpos($js, 'return { apply: apply, drop: drop, fade: fade };') !== false, 'apply, drop and fade');
	pg_assert_false((bool) preg_match('/\.props(\.[A-Za-z_]+)*\s*=[^=]/', $js), 'no node property is written');
	foreach (array('sharedDirty', 'saveState', '_sdCfWrite', 'setAttribute(\'value\'') as $never) {
		pg_assert_false(strpos($js, $never) !== false, 'the part does not use ' . $never);
	}
	pg_assert_true(strpos($js, "inner.addEventListener('click', function (e) { onClick(t, e); }, true);") !== false, 'clicks are caught first inside the widget');
	pg_assert_true(strpos($js, 'e.stopPropagation();') !== false, 'and never reach the selection');
}
