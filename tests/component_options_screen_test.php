<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A shared component's options on screen: the "Options" rows of the
 * "Shared Component" section (the part 'compoptions'), the rows a place
 * shows under "This place" (the part 'overrides') and the core's wiring.
 * The parts run in Node with a stub kit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/component_options_test.php';
require_once __DIR__ . '/component_overrides_place_test.php';

// Runs the part 'compoptions' in Node with a stub kit; `out` decoded, null
// without Node.
function component_options_part_node($code)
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
	$script = "var window = {}, document = { addEventListener: function () {}, removeEventListener: function () {} };\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_component_overrides.js') . "\n"
		. "var out = null, part = null, writes = 0, drawn = 0;\n"
		. "var StyleDesigner = { definePart: function (n, f) { part = f(kit); } };\n"
		. "var kit = { _sdT: function (k, v) { return v === undefined ? k : k.replace('{var}', v); }, esc: function (s) { return String(s); },\n"
		. " getNodeLabel: function (n) { return 'el:' + n._id; }, sharedCache: {}, canvasDoc: null, selectedNode: null,\n"
		. " _sdCoWrite: function (sid, fn) { writes++; fn(); }, renderProperties: function () { drawn++; }, showCtxMenu: function () {} };\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_compoptions.js') . "\n"
		. "var box = function () { return { innerHTML: '', isConnected: false, addEventListener: function () {}, querySelector: function () { return null; } }; };\n"
		. $code . "\n"
		. 'console.log(JSON.stringify(out));';
	$file = @tempnam(sys_get_temp_dir(), 'pgcop');
	if ($file === false) {
		return null;
	}
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	return json_decode(implode("\n", $out), true);
}

function test_component_options_screen_part_is_described()
{
	$parts = pg_designer_part_files();
	pg_assert_true(isset($parts['compoptions']), 'the part is described');
	pg_assert_same(array('assets/js/style_designer_compoptions.js'), $parts['compoptions']['sources'], 'the part; the model comes with the part \'overrides\'');
	pg_assert_same(array('assets/css/style_designer_compoptions.css'), $parts['compoptions']['styles'], 'its stylesheet');
	pg_assert_same('always', $parts['compoptions']['when'], 'any editor of the component may open it');
}

// The promo card with its three cleaned options.
function component_options_screen_tree()
{
	$tree = component_options_tree();
	$tree['props']['_options'] = pg_co_options($tree);
	return $tree;
}

function test_component_options_screen_list_and_form()
{
	$tree = component_options_screen_tree();
	$tree['props']['_options'][] = array('id' => 'op_new', 'label' => 'New', 'kind' => 'switch', 'node' => '', 'set' => 'class', 'choices' => array(array('label' => 'Off', 'value' => ''), array('label' => 'On', 'value' => '')));
	$js = component_options_part_node('var comp = ' . json_encode($tree, JSON_UNESCAPED_UNICODE) . '; kit.sharedCache = {7: {tree: comp}};'
		. ' var b = box(); part.fillOptions(b, 7); var list = b.innerHTML;'
		. ' part.addOption(7); var added = comp.props._options[comp.props._options.length - 1]; part.fillOptions(b, 7); var form = b.innerHTML;'
		. ' out = {list: list, form: form, added: added, writes: writes,'
		. ' sw: part.choicesFor("switch", [{label: "A", value: "x"}, {label: "B", value: "y"}, {label: "C", value: "z"}]),'
		. ' ch: part.choicesFor("choices", [{label: "Off", value: ""}])};');
	if ($js === null) {
		return;
	}
	pg_assert_contains('data-co-opt="op_size"', $js['list'], 'a row per option');
	pg_assert_contains('Size', $js['list'], 'with its label');
	pg_assert_contains('List of choices · el:sd_b', $js['list'], 'its kind and element');
	pg_assert_contains('Choose an element on the canvas.', $js['list'], 'an option with no element says what it lacks');
	pg_assert_contains('data-co-oadd', $js['list'], '"Add an option"');
	pg_assert_true(strpos($js['list'], 'data-co-oform') === false, 'no form open');

	pg_assert_same(1, $js['writes'], '"Add an option" is one change to the component');
	pg_assert_true((bool) preg_match('/^op_[a-z0-9]{8}$/', $js['added']['id']), 'a new option id');
	pg_assert_same(array('switch', 'class', ''), array($js['added']['kind'], $js['added']['set'], $js['added']['node']), 'a switch setting a class, its element not chosen yet');
	pg_assert_contains('data-co-oform="' . $js['added']['id'] . '"', $js['form'], 'its form opens');
	foreach (array('data-co-o="label"', 'data-co-o="kind"', 'data-co-opick', 'data-co-o="set"', 'data-co-cv="1"', 'data-co-odone', 'data-co-odel') as $part) {
		pg_assert_contains($part, $js['form'], 'the form has ' . $part);
	}
	pg_assert_same(array(array('label' => 'Off', 'value' => 'x'), array('label' => 'On', 'value' => 'y')), $js['sw'], 'a switch keeps two values, named Off and On');
	pg_assert_same(array(array('label' => 'Choice 1', 'value' => ''), array('label' => 'Choice 2', 'value' => '')), $js['ch'], 'a list keeps at least two, named');
}

function test_component_options_screen_twelve_at_most_and_delete()
{
	$tree = component_options_screen_tree();
	$js = component_options_part_node('var comp = ' . json_encode($tree, JSON_UNESCAPED_UNICODE) . '; kit.sharedCache = {7: {tree: comp}};'
		. ' for (var i = 0; i < 20; i++) part.addOption(7); var count = comp.props._options.length; var b = box(); part.fillOptions(b, 7);'
		. ' var full = b.innerHTML.indexOf("data-co-oadd") === -1;'
		. ' part.deleteOption(7, "op_size"); var after = comp.props._options.map(function (o) { return o.id; }); part.fillOptions(b, 7);'
		. ' out = {count: count, full: full, gone: after.indexOf("op_size") === -1, undoShown: b.innerHTML.indexOf("data-co-oundo") !== -1};');
	if ($js === null) {
		return;
	}
	pg_assert_same(12, $js['count'], 'at most twelve options');
	pg_assert_true($js['full'], 'no "Add an option" at twelve');
	pg_assert_true($js['gone'], 'Delete removes it');
	pg_assert_true($js['undoShown'], 'with a Result line and Undo');
}

function test_component_options_screen_place_rows()
{
	$tree = component_options_tree();
	$wide = array();
	for ($i = 0; $i < 6; $i++) $wide[] = array('label' => 'W' . $i, 'value' => 'w' . $i);
	$tree['props']['_options'][] = array('id' => 'op_wide', 'label' => 'Width', 'kind' => 'choices', 'node' => 'sd_b', 'set' => 'class', 'choices' => $wide);
	$code = "var comp = " . json_encode($tree, JSON_UNESCAPED_UNICODE) . ";\n"
		. "kit.sharedCache = {7: {tree: comp}}; var saved = 0; kit.saveState = function () { saved++; }; kit.render = function () {};\n"
		. "var ref = {type: 'shared_ref', props: {sharedId: 7, _choices: {op_size: 1, op_gone: 2}}};\n"
		. "var r = part.placeOptionRows(ref, 7, false);\n"
		. "part.placeChoose(ref, 7, 'op_dark', 1); var a = JSON.parse(JSON.stringify(ref.props._choices));\n"
		. "part.placeChoose(ref, 7, 'op_size', 0); var b = JSON.parse(JSON.stringify(ref.props._choices));\n"
		. "part.placeChoose(ref, 7, 'op_dark', 0); var c = ref.props._choices === undefined;\n"
		. "out = {html: r.html, changed: r.changed, a: a, b: b, c: c, saved: saved};";
	$js = component_overrides_place_node($code);
	if ($js === null) {
		return;
	}
	pg_assert_contains('data-co-ochoice="op_dark"', $js['html'], 'a switch');
	pg_assert_contains('class="sd-seg-grp"', $js['html'], 'a segmented control up to four choices');
	pg_assert_contains('data-co-oseg="op_size" data-co-oi="1" aria-pressed="true"', $js['html'], 'the place\'s choice pressed');
	pg_assert_true((bool) preg_match('/<select[^>]*data-co-ochoice="op_wide"/', $js['html']), 'a list above four choices');
	pg_assert_contains('data-co-oreset="op_size"', $js['html'], 'a changed row has the reset dot');
	pg_assert_same(array(array('id' => 'op_size', 'kind' => 'option', 'label' => 'Size', 'text' => 'Large')), $js['changed'], 'one change, named by its value');
	pg_assert_same(array('op_size' => 1, 'op_dark' => 1), $js['a'], 'a choice is kept; a deleted option\'s is dropped');
	pg_assert_same(array('op_dark' => 1), $js['b'], 'the first value is not kept');
	pg_assert_true($js['c'], 'none left: no choices on the place');
	pg_assert_same(3, $js['saved'], 'each pick is one undo step');
}

function test_component_options_screen_core_wiring()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$has = substr($src, strpos($src, 'function _sdCoHasSid('), 600);
	pg_assert_contains('_sdCoOptions(c.tree).length > 0', $has, 'a component with an option gets "This place"');
	pg_assert_contains('_sdCoVarsHtml(sid, cached.tree) + _sdCoOptsHtml(sid)', $src, '"Options" after "Variants" in the "Shared Component" section');
	$after = substr($src, strpos($src, 'function _sdCoAfter('), 900);
	pg_assert_contains('_sdCoOptsFill(panel);', $after, 'the part fills it after the panel is drawn');
	pg_assert_contains("_sdPartCall('compoptions', 'fillOptions'", $src, 'by the part');
	$fill = substr($src, strpos($src, 'function _sdCoOptsFill('), 600);
	pg_assert_contains("_sdPartLoad('overrides').then(", $fill, 'after the part that brings the model');
}
