<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule on a field group and on a step of a designed form
 * ("Show this group if" / "Show this step if", includes/fn/custom_form.php
 * and custom_form_steps.php): what the design save writes into each field
 * (`shown_with`), the fields a submission hides by their group, their step
 * or both, the attribute drawn on the group and the step fieldset, the site
 * scripts and the step count (PgFormRules.stepPlace()), and the designer
 * section.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_cf_group_input($name, $rules = null)
{
	$props = array('tag' => 'input', 'cssClass' => 'form-control',
		'_attrs' => array(array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name)));
	if ($rules !== null) $props['_cf'] = array('rules' => $rules);
	return array('type' => 'semantic', 'props' => $props, 'children' => array());
}

function _test_cf_group_box($children, $rule = null, $tag = 'div')
{
	$props = array('tag' => $tag, 'cssClass' => 'mb-3');
	if ($rule !== null) $props['_cf'] = array('rules' => array('shown_when' => $rule));
	return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

function _test_cf_group_break($title, $rule = null)
{
	$props = array('tag' => 'div', 'cssClass' => 'h5', 'text' => $title, '_bindings' => array('section' => 'form_step'));
	if ($rule !== null) $props['_cf'] = array('rules' => array('shown_when' => $rule));
	return array('type' => 'semantic', 'props' => $props, 'children' => array());
}

function _test_cf_group_rule($field, $answers, $op = 'is')
{
	return array('join' => 'all', 'conds' => array(array('field' => $field, 'op' => $op, 'answers' => $answers)));
}

// A form_fields row as custom_form.php selects it.
function _test_cf_group_row($id, $name, $rules = null)
{
	return array(
		'id' => (string)$id, 'name' => $name, 'label' => $name, 'type' => 'text box', 'required' => '0', 'multiple' => '0',
		'office_use_only' => '0', 'contact_field' => '', 'wysiwyg' => '0', 'validation_message' => '',
		'default_value' => '', 'use_folder_name_for_default_value' => '0', 'information' => '', 'rss_field' => '',
		'maxlength' => 0, 'size' => 0, 'rows' => 0, 'cols' => 0, 'validation_regex' => '',
		'collection_kind' => '', 'reference_page_id' => 0,
		'rules' => ($rules === null) ? null : json_encode($rules),
	);
}

function _test_cf_group_attr($node, $name)
{
	foreach ((array)(isset($node['props']['_attrs']) ? $node['props']['_attrs'] : array()) as $a) {
		if ($a['name'] === $name) return $a['value'];
	}
	return null;
}

// ── Cleaning ───────────────────────────────────────────────────────────

function test_custom_form_group_rule_clean()
{
	$rule = _test_cf_group_rule('delivery', array('Yes'));
	pg_assert_same(array('shown_with' => array($rule)),
		pg_cf_rules_clean(array('shown_with' => array($rule, 'junk', array('field' => '', 'answers' => array('x'))))),
		'a rule kept, the rest dropped');
	pg_assert_same(array('shown_with' => array(_test_cf_group_rule('delivery', array('Yes')))),
		pg_cf_rules_clean(array('shown_with' => array(array('field' => 'delivery', 'answers' => array('Yes'))))),
		'the first shape stored as conditions');
	pg_assert_same(array(), pg_cf_rules_clean(array('shown_with' => 'x')), 'not a list');
	$many = array_fill(0, 12, $rule);
	pg_assert_same(pg_cf_shown_with_max(), count(pg_cf_shown_with_clean($many)), 'capped');
}

function test_custom_form_group_rule_node_rule()
{
	$rule = _test_cf_group_rule('delivery', array('Yes'));
	pg_assert_same($rule, pg_cf_node_group_rule(_test_cf_group_box(array(), $rule)), 'a group');
	pg_assert_same($rule, pg_cf_node_group_rule(_test_cf_group_break('Two', $rule)), 'a step break');
	pg_assert_same(null, pg_cf_node_group_rule(_test_cf_group_input('a', array('shown_when' => $rule))), 'a control is no group');
	pg_assert_same(null, pg_cf_node_group_rule(_test_cf_group_box(array())), 'no rule');
}

// ── What the design save writes ────────────────────────────────────────

function test_custom_form_group_rule_save_writes_shown_with()
{
	$g_rule = _test_cf_group_rule('delivery', array('Yes'));
	$s_rule = _test_cf_group_rule('kind', array('company'));
	$own    = _test_cf_group_rule('delivery', array('No'));
	$tree = _test_cf_group_box(array(
		_test_cf_group_input('delivery'),
		_test_cf_group_input('kind'),
		_test_cf_group_break('Address'),
		_test_cf_group_box(array(_test_cf_group_input('street'), _test_cf_group_input('city')), $g_rule),
		_test_cf_group_break('Company', $s_rule),
		_test_cf_group_input('company', array('shown_when' => $own, 'shown_with' => array($own))),
		_test_cf_group_box(array(_test_cf_group_input('tax'), _test_cf_group_input('office')), $g_rule),
	), null, 'form');
	$f = _pg_cf_controls($tree, 0);

	pg_assert_false(isset($f['delivery']['rules']['shown_with']), 'a field outside every group');
	pg_assert_same(array($g_rule), $f['street']['rules']['shown_with'], 'by its group');
	pg_assert_same(array($s_rule), $f['company']['rules']['shown_with'], 'by its step, never what the control carries');
	pg_assert_same($own, $f['company']['rules']['shown_when'], 'its own rule kept');
	pg_assert_same(array($s_rule, $g_rule), $f['tax']['rules']['shown_with'], 'by its step and its group, the outer first');
}

function test_custom_form_group_rule_save_second_container_not_stepped()
{
	$s_rule = _test_cf_group_rule('kind', array('company'));
	$tree = _test_cf_group_box(array(
		_test_cf_group_box(array(_test_cf_group_break('One'), _test_cf_group_input('a'))),
		_test_cf_group_box(array(_test_cf_group_break('Two', $s_rule), _test_cf_group_input('b'))),
	), null, 'form');
	$f = _pg_cf_controls($tree, 0);
	pg_assert_false(isset($f['b']['rules']['shown_with']), 'a break the site drops hides nothing');
}

// ── What a submission hides ────────────────────────────────────────────

function _test_cf_group_fields()
{
	$g = _test_cf_group_rule('delivery', array('Yes'));
	$s = _test_cf_group_rule('kind', array('company'));
	return array(
		_test_cf_group_row(1, 'delivery'),
		_test_cf_group_row(2, 'kind'),
		_test_cf_group_row(3, 'street', array('shown_with' => array($g))),
		_test_cf_group_row(4, 'company', array('shown_with' => array($s))),
		_test_cf_group_row(5, 'tax', array('shown_with' => array($g, $s))),
		_test_cf_group_row(6, 'note', array('shown_when' => _test_cf_group_rule('street', array(), 'filled'))),
	);
}

function test_custom_form_group_rule_hidden_by_group()
{
	$h = pg_cf_shown_when_hidden(_test_cf_group_fields(), array('1' => 'No', '2' => 'company', '3' => 'Main St'));
	pg_assert_true(isset($h['3']), 'the group\'s field');
	pg_assert_true(isset($h['5']), 'in both, the group is enough');
	pg_assert_false(isset($h['4']), 'the step holds');
	pg_assert_true(isset($h['6']), 'a field shown by a hidden one is hidden too');
}

function test_custom_form_group_rule_hidden_by_step()
{
	$h = pg_cf_shown_when_hidden(_test_cf_group_fields(), array('1' => 'Yes', '2' => 'person', '3' => 'Main St'));
	pg_assert_false(isset($h['3']), 'the group holds');
	pg_assert_true(isset($h['4']), 'the step\'s field');
	pg_assert_true(isset($h['5']), 'in both, the step is enough');
	pg_assert_false(isset($h['6']), 'its field is shown and filled');
}

function test_custom_form_group_rule_hidden_by_both()
{
	$h = pg_cf_shown_when_hidden(_test_cf_group_fields(), array('1' => 'No', '2' => 'person'));
	pg_assert_same(array('3', '4', '5', '6'), array_map('strval', array_keys($h)), 'every field in a hidden box');
	$h = pg_cf_shown_when_hidden(_test_cf_group_fields(), array('1' => 'Yes', '2' => 'company', '3' => 'x'));
	pg_assert_same(array(), $h, 'both hold: nothing hidden');
}

function test_custom_form_group_rule_gone_field_asks_nothing()
{
	$fields = array(_test_cf_group_row(3, 'street', array('shown_with' => array(_test_cf_group_rule('gone', array('Yes'))))));
	pg_assert_same(array(), pg_cf_shown_when_hidden($fields, array()), 'a rule on a gone field hides nothing');
}

// ── What the site draws ────────────────────────────────────────────────

function test_custom_form_group_rule_drawn_on_group_and_step()
{
	$g_rule = _test_cf_group_rule('delivery', array('Yes'));
	$s_rule = _test_cf_group_rule('kind', array('company'), 'is_not');
	$tree = _test_cf_group_box(array(
		_test_cf_group_break('One'),
		_test_cf_group_input('delivery'),
		_test_cf_group_input('kind'),
		_test_cf_group_box(array(_test_cf_group_input('street')), $g_rule),
		_test_cf_group_break('Two', $s_rule),
		_test_cf_group_input('company'),
	), null, 'div');
	$map = array(
		'delivery' => _test_cf_group_row(11, 'delivery'),
		'kind'     => _test_cf_group_row(12, 'kind'),
		'street'   => _test_cf_group_row(13, 'street'),
		'company'  => _test_cf_group_row(14, 'company'),
	);
	pg_cf_apply_field_bindings($tree, $map, null, 0, false, array());
	pg_assert_same('{"join":"all","conds":[{"field":"11","op":"is","answers":["Yes"]}]}',
		_test_cf_group_attr($tree['children'][3], 'data-pg-group-rule'), 'the group names the field id');
	pg_assert_same(null, _test_cf_group_attr($tree, 'data-pg-group-rule'), 'nothing on a box without a rule');

	pg_assert_same(2, pg_cf_apply_steps($tree), 'two steps');
	$steps = array_values(array_filter($tree['children'], function ($c) {
		return isset($c['props']['tag']) && $c['props']['tag'] === 'fieldset';
	}));
	pg_assert_same(null, _test_cf_group_attr($steps[0], 'data-pg-group-rule'), 'the first step has no rule');
	pg_assert_same('{"join":"all","conds":[{"field":"12","op":"is_not","answers":["company"]}]}',
		_test_cf_group_attr($steps[1], 'data-pg-group-rule'), 'the step fieldset takes the break\'s rule');
}

// The scripts are emitted once per request, so their source is read.
function test_custom_form_group_rule_scripts()
{
	$v = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_contains('querySelectorAll("[data-pg-group-rule]")', $v, 'the rules script reads the group rule');
	pg_assert_contains('g.el.setAttribute("data-pg-rule-off","")', $v, 'and marks a hidden group or step');
	$s = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_steps.php');
	pg_assert_contains('P.stepPlace(off,i)', $s, 'the steps script counts the shown steps');
	pg_assert_contains('s.hasAttribute("data-pg-rule-off")', $s, 'and leaves a hidden one out');
}

// ── The step count ─────────────────────────────────────────────────────

function test_custom_form_group_rule_step_count()
{
	if (!function_exists('exec')) return;
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;

	$file = @tempnam(sys_get_temp_dir(), 'pgstepplace');
	if ($file === false) return;
	file_put_contents($file, 'var R = require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_form_rules.js') . ");\n"
		. "var off = [false, true, false, false];\n"
		. "console.log(JSON.stringify([R.stepPlace(off, 0), R.stepPlace(off, 1), R.stepPlace(off, 3),"
		. " R.stepPlace([false, false, true], 2), R.stepPlace([true, true], 0), R.stepPlace([false, false], 1)]));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$got = json_decode(implode("\n", $out), true);
	pg_assert_same(array('n' => 1, 'of' => 3, 'prev' => -1, 'next' => 2, 'to' => 0), $got[0], 'step 1 of 3, Next passes over the hidden one');
	pg_assert_same(array('n' => 2, 'of' => 3, 'prev' => 0, 'next' => 3, 'to' => 2), $got[1], 'a hidden step gives way to the next shown one');
	pg_assert_same(array('n' => 3, 'of' => 3, 'prev' => 2, 'next' => -1, 'to' => 3), $got[2], 'the last one: no Next');
	pg_assert_same(array('n' => 2, 'of' => 2, 'prev' => 0, 'next' => -1, 'to' => 1), $got[3], 'a hidden last step gives way to the one before');
	pg_assert_same(array('n' => 1, 'of' => 1, 'prev' => -1, 'next' => -1, 'to' => 0), $got[4], 'every step hidden');
	pg_assert_same(array('n' => 2, 'of' => 2, 'prev' => 0, 'next' => -1, 'to' => 1), $got[5], 'no rule: as before');
}

// ── The designer ───────────────────────────────────────────────────────

function test_custom_form_group_rule_designer_section()
{
	$js = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("_sdT('Show this group if')", $js, 'the group row');
	pg_assert_contains("_sdT('Show this step if')", $js, 'the step row');
	pg_assert_contains('cfHolderSection +', $js, 'drawn in the properties panel');
	pg_assert_contains("_cfBindHolderSection();", $js, 'and wired');
	pg_assert_contains('_cfRulesRename(_cfRuleNodesOf(root), was, name)', $js, 'a rename moves a group\'s or a step\'s rule too');
}
