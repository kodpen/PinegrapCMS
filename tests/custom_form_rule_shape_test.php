<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the wider shape of a designed form's "Shown when" and "Required
 * when" rules (form_fields.rules, includes/fn/custom_form.php): up to three
 * conditions joined by all or any, the tests is, is_not, filled, gt and lt;
 * the first shape read as one `is` condition and kept as stored. The PHP
 * verdict and its JavaScript twin (assets/js/pg_form_rules.js) read one
 * vectors file (tests/fixtures/form_rules/vectors.json).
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

function _test_cf_shape_vectors()
{
	$data = json_decode((string)file_get_contents(dirname(__FILE__) . '/fixtures/form_rules/vectors.json'), true);
	return $data['cases'];
}

// A form_fields row as custom_form.php selects it.
function _test_cf_shape_row($id, $name, $type = 'text box', $rules = null)
{
	return array(
		'id' => (string)$id, 'name' => $name, 'type' => $type, 'required' => '0', 'multiple' => '0',
		'office_use_only' => '0', 'contact_field' => '', 'wysiwyg' => '0', 'label' => $name,
		'use_folder_name_for_default_value' => '0', 'default_value' => '', 'validation_message' => '',
		'rules' => ($rules === null) ? null : json_encode($rules),
	);
}

function _test_cf_shape_rule($join, $conds)
{
	return array('join' => $join, 'conds' => $conds);
}

function _test_cf_shape_cond($field, $op, $answers = array())
{
	return array('field' => $field, 'op' => $op, 'answers' => $answers);
}

// ── Cleaning ───────────────────────────────────────────────────────────

function test_custom_form_rule_shape_clean()
{
	$old = array('field' => 'company', 'answers' => array('Yes'));
	pg_assert_same(array('shown_when' => $old), pg_cf_rules_clean(array('shown_when' => $old)), 'the first shape stays as stored');
	pg_assert_same('{"required_when":{"field":"company","answers":["Yes"]}}',
		pg_cf_rules_json(array('required_when' => $old)), 'and is written back byte for byte');

	$rule = pg_cf_rules_clean(array('shown_when' => array('join' => 'any', 'conds' => array(
		array('field' => ' size ', 'op' => 'is', 'answers' => " L\nXL\nL"),
		array('field' => 'note', 'op' => 'filled', 'answers' => array('dropped')),
		array('field' => 'guests', 'op' => 'gt', 'answers' => array('10', '20')),
		array('field' => 'extra', 'op' => 'lt', 'answers' => array('1')),
	))));
	pg_assert_same(array('join' => 'any', 'conds' => array(
		_test_cf_shape_cond('size', 'is', array('L', 'XL')),
		_test_cf_shape_cond('note', 'filled'),
		_test_cf_shape_cond('guests', 'gt', array('10')),
	)), $rule['shown_when'], 'trimmed, filled keeps no answer, gt keeps one, three conditions at most');

	pg_assert_same(array('join' => 'all', 'conds' => array(_test_cf_shape_cond('a', 'is', array('x')))),
		pg_cf_rules_clean(array('required_when' => array('join' => 'odd', 'conds' => array(array('field' => 'a', 'answers' => 'x')))))['required_when'],
		'an unknown join is all, a missing test is');
	pg_assert_same(array(), pg_cf_rules_clean(array('shown_when' => array('conds' => array(
		array('field' => 'a', 'op' => 'like', 'answers' => array('x')),
		array('field' => '', 'op' => 'filled'),
		array('field' => 'b', 'op' => 'is_not', 'answers' => array()),
		'not a condition',
	)))), 'an unknown test, no field or no answer leaves nothing: no rule');
	pg_assert_same(array(), pg_cf_rules_clean(array('shown_when' => array('conds' => 'a'))), 'conds not a list');
}

// ── The verdict, one vectors file for both twins ───────────────────────

function test_custom_form_rule_shape_vectors()
{
	foreach (_test_cf_shape_vectors() as $case) {
		$rule = pg_cf_rules_clean(array('shown_when' => $case['rule']));
		$rule = isset($rule['shown_when']) ? $rule['shown_when'] : $case['rule'];
		pg_assert_same($case['holds'], pg_cf_rule_holds($rule, $case['values']), $case['name']);
	}
}

function test_custom_form_rule_shape_vectors_js()
{
	if (!function_exists('exec')) return;
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;

	$file = @tempnam(sys_get_temp_dir(), 'pgformrules');
	if ($file === false) return;
	file_put_contents($file, 'var R = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_form_rules.js') . ");\n"
		. 'var V = require(' . json_encode(dirname(__FILE__) . '/fixtures/form_rules/vectors.json') . ");\n"
		. "console.log(JSON.stringify(V.cases.map(function (c) { return R.ruleHolds(c.rule, c.values); })));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$got = json_decode(implode("\n", $out), true);
	foreach (_test_cf_shape_vectors() as $i => $case) {
		pg_assert_same($case['holds'], $got[$i], 'JavaScript: ' . $case['name']);
	}
}

// The inline site script carries the twin without its comments, and it
// still runs.
function test_custom_form_rule_shape_inline_twin()
{
	$src = pg_cf_rules_script_source();
	pg_assert_true(strpos($src, 'root.PgFormRules = api') !== false, 'defines window.PgFormRules');
	pg_assert_false(strpos($src, '/*'), 'no comment block');
	pg_assert_false(strpos($src, '</'), 'nothing that closes the script tag');
}

function test_custom_form_rule_shape_verdict()
{
	$rules = array(
		'shown_when'    => _test_cf_shape_rule('any', array(_test_cf_shape_cond('a', 'is', array('x')), _test_cf_shape_cond('b', 'filled'))),
		'required_when' => _test_cf_shape_rule('all', array(_test_cf_shape_cond('n', 'gt', array('3')))),
	);
	pg_assert_same('hidden', pg_cf_rule_verdict($rules, 'v', null, '', true, array('by_field' => array('a' => 'y', 'b' => ''))), 'any: none holds');
	pg_assert_same('', pg_cf_rule_verdict($rules, 'v', null, '', true, array('by_field' => array('a' => 'y', 'b' => 'z'))), 'any: one holds');
	pg_assert_same('required', pg_cf_rule_verdict($rules, '', array('by_field' => array('n' => '4')), '', true), 'required while it holds');
	pg_assert_same('', pg_cf_rule_verdict($rules, '', array('by_field' => array('n' => '3')), '', true), 'not while it does not');
	pg_assert_same('', pg_cf_rule_verdict($rules, '', array('by_field' => array('n' => '4')), '', false), 'saved for later');
	pg_assert_same('', pg_cf_rule_verdict($rules, '', array('by_field' => array()), '', true), 'its field gone: it asks nothing');

	$old = array('required_when' => array('field' => 'n', 'answers' => array('Yes')));
	pg_assert_same('required', pg_cf_rule_verdict($old, '', 'yes', '', true), 'the first shape with one value, as before');
	pg_assert_same('required', pg_cf_rule_verdict($old, '', array('by_field' => array('n' => 'Yes')), '', true), 'and by field');
}

// ── The hidden fields of a submission ──────────────────────────────────

function test_custom_form_rule_shape_hidden_set()
{
	$fields = array(
		_test_cf_shape_row(1, 'guests'),
		_test_cf_shape_row(2, 'when', 'date'),
		_test_cf_shape_row(3, 'hall', 'text box', array('shown_when' => _test_cf_shape_rule('all', array(
			_test_cf_shape_cond('Guests', 'gt', array('20')),
			_test_cf_shape_cond('when', 'lt', array('2027-01-01')),
		)))),
		_test_cf_shape_row(4, 'hall_note', 'text box', array('shown_when' => _test_cf_shape_rule('all', array(
			_test_cf_shape_cond('hall', 'filled'),
		)))),
		_test_cf_shape_row(5, 'diet', 'text box', array('shown_when' => _test_cf_shape_rule('any', array(
			_test_cf_shape_cond('gone', 'is', array('x')),
			_test_cf_shape_cond('guests', 'is_not', array('0')),
		)))),
	);
	pg_assert_same(array(), pg_cf_shown_when_hidden($fields, array('1' => '25', '2' => '2026-12-31', '3' => 'Big', '4' => 'n')), 'all hold');
	pg_assert_same(array('3' => true, '4' => true), pg_cf_shown_when_hidden($fields, array('1' => '25', '2' => '2027-02-01', '3' => 'Big', '4' => 'n')),
		'a later date hides the hall, and the field shown by the hall goes with it');
	pg_assert_same(array('3' => true, '4' => true, '5' => true), pg_cf_shown_when_hidden($fields, array('1' => '0', '2' => '2026-12-31', '3' => 'Big')),
		'a gone field does not hold an any rule');
}

function test_custom_form_rule_shape_cycle_and_own_field()
{
	$fields = array(
		_test_cf_shape_row(1, 'a', 'text box', array('shown_when' => _test_cf_shape_rule('all', array(_test_cf_shape_cond('b', 'filled'))))),
		_test_cf_shape_row(2, 'b', 'text box', array('shown_when' => _test_cf_shape_rule('all', array(_test_cf_shape_cond('a', 'is_not', array('stop')))))),
		_test_cf_shape_row(3, 'c', 'text box', array('shown_when' => _test_cf_shape_rule('all', array(
			_test_cf_shape_cond('c', 'is', array('never')),
			_test_cf_shape_cond('a', 'filled'),
		)))),
	);
	pg_assert_same(array(), pg_cf_shown_when_hidden($fields, array('1' => 'go', '2' => 'y', '3' => 'z')), 'a cycle stays while both hold');
	$hidden = pg_cf_shown_when_hidden($fields, array('1' => 'stop', '2' => 'y', '3' => 'z'));
	ksort($hidden);
	pg_assert_same(array('1' => true, '2' => true, '3' => true), $hidden,
		'and goes as a whole when one fails, without flipping back');
	pg_assert_same(array(), pg_cf_shown_when_hidden(array_slice($fields, 2), array('3' => 'z')),
		'a condition on the field itself asks nothing, nor one on a gone field');
}

// ── Drawn on the control ───────────────────────────────────────────────

function _test_cf_shape_control($attrs)
{
	$list = array();
	foreach ($attrs as $name => $value) $list[] = array('name' => $name, 'value' => $value);
	return array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => $list), 'children' => array());
}

function test_custom_form_rule_shape_drawn()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		_test_cf_shape_control(array('type' => 'number', 'name' => 'guests')),
		_test_cf_shape_control(array('type' => 'text', 'name' => 'hall')),
		_test_cf_shape_control(array('type' => 'text', 'name' => 'phone')),
		_test_cf_shape_control(array('type' => 'text', 'name' => 'lone')),
	));
	$map = array(
		'guests' => _test_cf_shape_row(21, 'guests'),
		'hall'   => _test_cf_shape_row(22, 'hall', 'text box', array('shown_when' => _test_cf_shape_rule('any', array(
			_test_cf_shape_cond('gone', 'is', array('x')),
			_test_cf_shape_cond('Guests', 'gt', array('20')),
		)))),
		'phone'  => _test_cf_shape_row(23, 'phone', 'text box', array('required_when' => _test_cf_shape_rule('all', array(
			_test_cf_shape_cond('hall', 'filled'),
		)))),
		'lone'   => _test_cf_shape_row(24, 'lone', 'text box', array('shown_when' => _test_cf_shape_rule('all', array(
			_test_cf_shape_cond('lone', 'filled'),
			_test_cf_shape_cond('gone', 'filled'),
		)))),
	);
	pg_cf_apply_field_bindings($tree, $map, null, 0, false);
	$html = _render_tree_node($tree, 0, 0);

	pg_assert_contains('name="22" data-pg-shown-rule="{&quot;join&quot;:&quot;any&quot;,&quot;conds&quot;:[{&quot;field&quot;:&quot;21&quot;,&quot;op&quot;:&quot;gt&quot;,&quot;answers&quot;:[&quot;20&quot;]}]}"',
		$html, 'one attribute with field ids, the gone field left out');
	pg_assert_contains('name="23" data-pg-required-rule="{&quot;join&quot;:&quot;all&quot;,&quot;conds&quot;:[{&quot;field&quot;:&quot;22&quot;,&quot;op&quot;:&quot;filled&quot;,&quot;answers&quot;:[]}]}"',
		$html, 'required_when too');
	pg_assert_same(0, substr_count($html, 'data-pg-shown-when'), 'no first-shape attribute for a rule of conditions');
	pg_assert_true(strpos($html, 'name="24" data-pg') === false, 'nothing for a rule on its own field and a gone one');
}

// A form with only rules of the first shape keeps its attributes byte for
// byte.
function test_custom_form_rule_shape_old_rule_parity()
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		_test_cf_shape_control(array('type' => 'text', 'name' => 'is_company')),
		_test_cf_shape_control(array('type' => 'text', 'name' => 'company')),
		_test_cf_shape_control(array('type' => 'text', 'name' => 'tax')),
	));
	$map = array(
		'is_company' => _test_cf_shape_row(31, 'is_company'),
		'company'    => _test_cf_shape_row(32, 'company', 'text box', array('shown_when' => array('field' => 'is_company', 'answers' => array('Yes', 'Évet')))),
		'tax'        => _test_cf_shape_row(33, 'tax', 'text box', array('required_when' => array('field' => 'company', 'answers' => array('Acme')))),
	);
	pg_cf_apply_field_bindings($tree, $map, null, 0, false);
	pg_assert_same("<div>\n    <input id=\"cf_31\" type=\"text\" name=\"31\">\n"
		. "    <input id=\"cf_32\" type=\"text\" name=\"32\" data-pg-shown-when=\"31\" data-pg-shown-answers=\"[&quot;Yes&quot;,&quot;Évet&quot;]\">\n"
		. "    <input id=\"cf_33\" type=\"text\" name=\"33\" data-pg-required-when=\"32\" data-pg-required-answers=\"[&quot;Acme&quot;]\">\n</div>",
		trim(_render_tree_node($tree, 0, 0)), 'today\'s attributes');
}

function test_custom_form_rule_shape_script()
{
	$fn    = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	$start = strpos($fn, 'function pg_cf_validation_script()');
	$body  = substr($fn, $start, strpos($fn, "\n}\n", $start) - $start);
	pg_assert_contains('pg_cf_rules_script_source()', $body, 'the twin goes inline');
	pg_assert_contains('[data-pg-shown-when],[data-pg-shown-rule]', $body, 'both shapes are hidden');
	pg_assert_contains('[data-pg-required-when],[data-pg-required-rule]', $body, 'and required');
	pg_assert_contains('R.ruleHolds(', $body, 'through the twin');
}
