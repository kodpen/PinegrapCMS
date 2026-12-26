<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the condition rows of a designed form field's rules in the
 * visual designer ("Show this field if", "Require this field if"): a rule of
 * either shape is read as rows without being rewritten, the rows are stored
 * in the shape of conditions, renaming the other field or one of its option
 * values moves the rule with it. The pure helpers are cut out of
 * assets/js/style_designer.src.js and run under Node (skipped on a machine
 * without Node); the wiring is read from the source.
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

function cf_cond_rows_test_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
}

// The body of the named function, up to the next function at the same indentation.
function cf_cond_rows_test_function($source, $name)
{
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    function ", $from + 10);
	pg_assert_true($to !== false, $name . '() has an end');

	return substr($source, $from, $to - $from);
}

// The helpers with their constants; the JSON $body prints, or null without Node.
function cf_cond_rows_test_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = cf_cond_rows_test_source();
	$defs = "var CF_RULE_MAX_CONDS = 3;\nvar CF_RULE_OPS = ['is', 'is_not', 'filled', 'gt', 'lt'];\n";

	foreach (array('_cfRuleShape', '_cfRuleStore', '_cfRuleRenameField', '_cfRuleRenameAnswer') as $name) {
		$defs .= cf_cond_rows_test_function($source, $name) . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgcfrows');
	file_put_contents($file, $defs . "\nconsole.log(JSON.stringify((function () {" . $body . "})()));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The constants are the server's (pg_cf_rule_ops(), pg_cf_rule_max_conds()).
function test_custom_form_condition_rows_constants()
{
	$source = cf_cond_rows_test_source();
	pg_assert_contains('var CF_RULE_MAX_CONDS = ' . pg_cf_rule_max_conds() . ';', $source);
	pg_assert_contains("var CF_RULE_OPS = ['" . implode("', '", pg_cf_rule_ops()) . "'];", $source);
}

// A first-shape rule opens as one "is" row with its answers, and drawing it
// leaves the stored rule as it was (C1 line 9).
function test_custom_form_condition_rows_old_shape_read()
{
	$got = cf_cond_rows_test_node('var r = {field: "delivery", answers: ["Delivered to us", " ", "Courier"]};'
		. 'var s = _cfRuleShape(r); s.conds[0].answers.push("x"); return [s, r];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('join' => 'all', 'conds' => array(array('field' => 'delivery', 'op' => 'is', 'answers' => array('Delivered to us', 'Courier', 'x')))), $got[0]);
	pg_assert_same(array('field' => 'delivery', 'answers' => array('Delivered to us', ' ', 'Courier')), $got[1], 'the stored rule is untouched');
}

// Rows are stored in the shape of conditions: "is filled" keeps no answer,
// greater and less one, at most three rows; no row left is no rule.
function test_custom_form_condition_rows_store()
{
	$got = cf_cond_rows_test_node('return ['
		. '_cfRuleStore(_cfRuleShape({join: "any", conds: ['
		. '{field: "a", op: "filled", answers: ["x"]}, {field: "b", op: "gt", answers: ["3", "4"]},'
		. '{field: "c", op: "is_not", answers: ["p", "q"]}, {field: "d", op: "is", answers: ["z"]}]})),'
		. '_cfRuleStore(_cfRuleShape({join: "odd", conds: [{field: "a", op: "nope", answers: "y"}]})),'
		. '_cfRuleStore(_cfRuleShape(null))];');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('join' => 'any', 'conds' => array(
		array('field' => 'a', 'op' => 'filled', 'answers' => array()),
		array('field' => 'b', 'op' => 'gt', 'answers' => array('3')),
		array('field' => 'c', 'op' => 'is_not', 'answers' => array('p', 'q')),
	)), $got[0]);
	pg_assert_same(array('join' => 'all', 'conds' => array(array('field' => 'a', 'op' => 'is', 'answers' => array('y')))), $got[1]);
	pg_assert_same(null, $got[2], 'no row, no rule');

	// What the designer stores, the server keeps as it is.
	pg_assert_same(array('shown_when' => $got[0]), pg_cf_rules_clean(array('shown_when' => $got[0])));
}

// Renaming the other field moves both shapes; another field's rule stays.
function test_custom_form_condition_rows_rename_field()
{
	$got = cf_cond_rows_test_node('var a = {field: "Delivery", answers: ["x"]};'
		. 'var b = {join: "all", conds: [{field: "delivery", op: "is", answers: ["x"]}, {field: "size", op: "filled", answers: []}]};'
		. 'return [_cfRuleRenameField(a, "delivery", "shipping"), a, _cfRuleRenameField(b, "delivery", "shipping"), b, _cfRuleRenameField(b, "other", "z")];');

	if ($got === null) {
		return;
	}

	pg_assert_same(true, $got[0]);
	pg_assert_same(array('field' => 'shipping', 'answers' => array('x')), $got[1], 'the first shape stays in its shape');
	pg_assert_same(true, $got[2]);
	pg_assert_same('shipping', $got[3]['conds'][0]['field']);
	pg_assert_same('size', $got[3]['conds'][1]['field'], 'a row on another field stays');
	pg_assert_same(false, $got[4]);
}

// An option's value changed: a rule on that field waiting for it waits for
// the new value; a rule on another field, or for another answer, stays.
function test_custom_form_condition_rows_rename_answer()
{
	$got = cf_cond_rows_test_node('var a = {field: "delivery", answers: ["Pick up", "Courier"]};'
		. 'var b = {join: "any", conds: [{field: "Delivery", op: "is", answers: ["courier"]}, {field: "size", op: "is", answers: ["Courier"]}]};'
		. 'var c = {field: "delivery", answers: ["Courier", "Post"]};'
		. 'return [_cfRuleRenameAnswer(a, "delivery", "Courier", "Express"), a, _cfRuleRenameAnswer(b, "delivery", "Courier", "Express"), b,'
		. '_cfRuleRenameAnswer(c, "delivery", "Courier", "post"), c, _cfRuleRenameAnswer(a, "delivery", "Nothing", "x")];');

	if ($got === null) {
		return;
	}

	pg_assert_same(true, $got[0]);
	pg_assert_same(array('field' => 'delivery', 'answers' => array('Pick up', 'Express')), $got[1]);
	pg_assert_same(true, $got[2]);
	pg_assert_same(array('Express'), $got[3]['conds'][0]['answers']);
	pg_assert_same(array('Courier'), $got[3]['conds'][1]['answers'], 'another field\'s row stays');
	pg_assert_same(array('Post'), $got[5]['answers'], 'the new value once');
	pg_assert_same(false, $got[6]);
}

// The panel and the Options panel are wired to the helpers.
function test_custom_form_condition_rows_wiring()
{
	$source = cf_cond_rows_test_source();
	$panel = cf_cond_rows_test_function($source, '_cfFieldSection');
	pg_assert_contains("_cfRuleRowsHtml('required_when'", $panel);
	pg_assert_contains("_cfRuleRowsHtml('shown_when'", $panel);
	pg_assert_contains("_sdT('Require this field if')", $panel);
	pg_assert_contains('sd-row-stack', $panel, 'the rows take the panel\'s full width');

	$rows = cf_cond_rows_test_function($source, '_cfRuleRowsHtml');
	pg_assert_contains("_sdT('— Always shown —')", $rows, 'C1 line 1');
	pg_assert_contains("_sdT('— Never required by a rule —')", $rows);
	pg_assert_contains("_sdT('any of these')", $rows, 'C1 line 6');
	pg_assert_contains("_sdT('+ Add condition')", $rows);
	pg_assert_contains("_sdT('This field is no longer in the form.')", $rows, 'C1 line 8');

	$bind = cf_cond_rows_test_function($source, '_sdBindChoices');
	pg_assert_contains('_cfMoveRuleAnswers(n, read(), list);', $bind, 'an option\'s new value moves the rule');
	pg_assert_true(strpos($bind, '_cfMoveRuleAnswers(') < strpos($bind, '_sdWriteChoices(n, list)'), 'read before the write');

	pg_assert_contains('_cfRulesRename(_cfRuleNodesOf(root), was, name)', cf_cond_rows_test_function($source, '_cfRenameField'));
	$rename = cf_cond_rows_test_function($source, '_cfRulesRename');
	pg_assert_contains('_cfRuleRenameField(rules[kind], was, name)', $rename);
}
