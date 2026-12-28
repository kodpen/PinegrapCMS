<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Show by the visit" on an element outside a widget
 * (_wireDataBindingProps() of assets/js/style_designer.src.js): its value,
 * operator, compared text, join and "Add a condition" are wired when the
 * card holds no binding list, each choice is one undo step written on the
 * element, a condition set before can be changed and taken off, and a card
 * with a binding list is wired once as before. The functions are cut out of
 * the source and run under Node with a small stand-in for the panel; without
 * Node the cases are skipped.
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

// One function of the editor's closure, from its first line to its closing
// brace at the same indent; '' when absent.
function visit_conditions_panel_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	return preg_match('/^    function ' . preg_quote($name, '/') . '\(.*?^    \}$/ms', $source, $m) ? $m[0] : '';
}

// Runs $code after the panel's functions; its `out` comes back decoded.
// Null without Node.
function visit_conditions_panel_test_run($code)
{
	$js = '';

	foreach (array('_wireDataBindingProps', '_sdCondRowsOf', '_sdCondJoin', '_sdCondWriteRows', '_sdCondWrite', '_sdNodeSetBinding') as $name) {
		$function = visit_conditions_panel_test_function($name);
		pg_assert_true($function !== '', 'the editor has ' . $name . '()');
		$js .= $function . "\n";
	}

	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$stubs = <<<'JS'
var SD_COND_NAMES = ['show_if', 'show_if_2', 'show_if_3'];
var SW_COND_OPS = { not_empty: ['not_empty', '', false], empty: ['empty', '', false], eq: ['eq', '', true], neq: ['neq', '', true] };
var SW_DATE_FIELD_TOKENS = {}, _sharedDirty = {}, _sdCondOpenRow = null, selectedNode = null;
var steps = 0, runs = {}, panels = 0, canvases = 0, card = {};
function _sdCondOp(op) { return SW_COND_OPS[op] || null; }
function _sdCondTokenOptions() { return [{ token: '__visit_signed_in' }, { token: '__audience_device', ops: ['eq', 'neq'] }]; }
function _isInsideSystemWidget() { return 0; }
function _sdPartSidAt() { return 0; }
function _sdVideoBindingDropsFrame() {}
function _sdEditRun(what) { return what; }
function saveState(key) { if (key && runs[key]) return; if (key) runs[key] = true; steps++; }
function renderCanvas() { canvases++; }
function renderProperties() { panels++; }
// A control of the card: its class names it, its row is data-cond-row.
function control(cls, value, row) {
    var el = { value: value, style: {}, dataset: {}, listeners: {},
        getAttribute: function (n) { return n === 'data-cond-row' ? String(row || 0) : null; },
        addEventListener: function (t, fn) { (el.listeners[t] = el.listeners[t] || []).push(fn); },
        fire: function (t, v) { if (v !== undefined) el.value = v; (el.listeners[t] || []).forEach(function (fn) { fn.call(el); }); } };
    (card[cls] = card[cls] || []).push(el);
    return el;
}
var document = {
    querySelectorAll: function (s) { return s.split(',').reduce(function (all, one) { return all.concat(card[one.trim().replace(/^\./, '')] || []); }, []); },
    querySelector: function (s) {
        var m = /^\.([\w-]+)(?:\[data-cond-row="(\d+)"\])?$/.exec(s);
        return (m && (card[m[1]] || []).filter(function (e) { return m[2] === undefined || e.getAttribute('data-cond-row') === m[2]; })[0]) || null;
    }
};
JS;
	$file = tempnam(sys_get_temp_dir(), 'pgvis');
	file_put_contents($file, $stubs . "\n" . $js . "\nvar out = null;\n" . $code . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);
	pg_assert_same(0, $status, 'the panel code runs: ' . implode("\n", $out));

	return json_decode((string) end($out), true);
}

function test_visit_condition_chosen_outside_a_widget_is_written_in_one_undo_step()
{
	$out = visit_conditions_panel_test_run(<<<'JS'
selectedNode = { props: {} };
var token = control('sd-sw-cond-token', '');
_wireDataBindingProps();
token.fire('change', '__audience_device');
out = { props: selectedNode.props, steps: steps, panels: panels };
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same('__audience_device', $out['props']['_bindings']['show_if'] ?? '', 'the value is on the element');
	pg_assert_same('eq', $out['props']['_bindParams']['show_if']['op'] ?? '', 'on the first operator that fits it');
	pg_assert_same(1, $out['steps'], 'one undo step');
	pg_assert_same(1, $out['panels'], 'the panel draws the operator and the compared text');
}

function test_visit_condition_set_before_is_changed_joined_and_taken_off()
{
	$out = visit_conditions_panel_test_run(<<<'JS'
selectedNode = { props: { _bindings: { show_if: '__audience_device', show_if_2: '__visit_signed_in' },
    _bindParams: { show_if: { op: 'eq', value: 'phone' }, show_if_2: { op: 'not_empty' } } } };
var token = control('sd-sw-cond-token', '__audience_device', 0), second = control('sd-sw-cond-token', '__visit_signed_in', 1);
var op = control('sd-sw-cond-op', 'eq', 0), value = control('sd-sw-cond-value', 'phone', 0);
var join = control('sd-sw-cond-join', 'all'), add = control('sd-sw-cond-add', '');
out = {};
_wireDataBindingProps();
op.fire('change', 'neq');
value.fire('input', 'tab'); value.fire('input', 'tablet');
join.fire('change', 'any');
out.changed = JSON.parse(JSON.stringify(selectedNode.props));
out.steps = steps;
add.fire('click');
out.opened = _sdCondOpenRow === selectedNode;
out.addSteps = steps - out.steps;
second.fire('change', '');
token.fire('change', '');
out.cleared = selectedNode.props;
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('op' => 'neq', 'value' => 'tablet', 'join' => 'any'), $out['changed']['_bindParams']['show_if'] ?? null, 'operator, compared text and join');
	pg_assert_same(3, $out['steps'], 'one step for the operator, one for the word typed, one for the join');
	pg_assert_true($out['opened'], '"Add a condition" opens an empty row');
	pg_assert_same(0, $out['addSteps'], 'an empty row is no undo step');
	pg_assert_same(array(), $out['cleared'], 'both conditions are taken off');
}

function test_visit_condition_card_with_a_binding_list_is_wired_once()
{
	$out = visit_conditions_panel_test_run(<<<'JS'
selectedNode = { props: {} };
control('sd-sw-bind-sel', '');
var token = control('sd-sw-cond-token', '');
_wireDataBindingProps();
token.fire('change', '__visit_signed_in');
out = { listeners: token.listeners.change.length, steps: steps, bindings: selectedNode.props._bindings };
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(1, $out['listeners'], 'one listener');
	pg_assert_same(1, $out['steps'], 'one undo step');
	pg_assert_same(array('show_if' => '__visit_signed_in'), $out['bindings'], 'the condition is written');
}
