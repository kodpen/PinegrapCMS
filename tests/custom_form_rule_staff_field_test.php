<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a rule of a designed form ("Show this field if", "Require this
 * field if", a group's or a step's) that reads a field only staff see: when
 * it belongs to something visitors see, the condition is asked nowhere. The
 * same designs go through the submission, the stored record, the drawn
 * attributes and the canvas's "Try the form" (under Node, skipped on a
 * machine without it); the Studio's helpers are cut out of
 * assets/js/style_designer.src.js.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

// A rule in the shape of conditions: [field, op, answers] each.
function _test_cf_staff_rule($conds, $join = 'all')
{
	return array('join' => $join, 'conds' => array_map(function ($c) {
		return array('field' => $c[0], 'op' => $c[1], 'answers' => isset($c[2]) ? $c[2] : array());
	}, $conds));
}

function _test_cf_staff_input($name, $rules = array(), $staff = false)
{
	$cf = array();
	if ($rules) $cf['rules'] = $rules;
	if ($staff) $cf['office_use_only'] = true;
	$props = array('tag' => 'input', '_attrs' => array(array('name' => 'type', 'value' => 'text'), array('name' => 'name', 'value' => $name)));
	if ($cf) $props['_cf'] = $cf;
	return array('type' => 'semantic', '_id' => 'n_' . $name, 'props' => $props, 'children' => array());
}

function _test_cf_staff_box($id, $children, $rule = null, $extra = array())
{
	$props = array('tag' => 'div') + $extra;
	if ($rule !== null) $props['_cf'] = array('rules' => array('shown_when' => $rule));
	return array('type' => 'semantic', '_id' => $id, 'props' => $props, 'children' => $children);
}

function _test_cf_staff_break($id, $rule = null)
{
	return _test_cf_staff_box($id, array(), $rule, array('text' => $id, '_bindings' => array('section' => 'form_step')));
}

// The form_fields rows the design save writes, ids 1, 2, … in form order.
function _test_cf_staff_rows($tree)
{
	$rows = array();
	$id = 0;
	foreach (_pg_cf_controls($tree, 0) as $key => $f) {
		$id++;
		$rows[$key] = array(
			'id' => (string) $id, 'name' => $f['name'], 'label' => $f['name'], 'type' => $f['type'], 'required' => '0', 'multiple' => '0',
			'office_use_only' => $f['office_use_only'] ? '1' : '0', 'contact_field' => '', 'wysiwyg' => '0', 'validation_message' => '',
			'default_value' => '', 'use_folder_name_for_default_value' => '0', 'information' => '', 'rss_field' => '',
			'maxlength' => 0, 'size' => 0, 'rows' => 0, 'cols' => 0, 'validation_regex' => '', 'collection_kind' => '', 'reference_page_id' => 0,
			'rules' => pg_cf_rules_json($f['rules'], $f['type']),
		);
	}
	return $rows;
}

// The names hidden from a list id => true.
function _test_cf_staff_names($rows, $hidden)
{
	$out = array();
	foreach ($rows as $key => $row) {
		if (isset($hidden[$row['id']])) $out[] = $key;
	}
	return $out;
}

// The names hidden by the submission's rules and by the stored record's, for
// the values given by name.
function _test_cf_staff_server($tree, $values)
{
	$rows = _test_cf_staff_rows($tree);
	$by_id = array();
	$data = array();
	foreach ($values as $key => $value) {
		$by_id[$rows[$key]['id']] = $value;
		$data[] = array('form_field_id' => $rows[$key]['id'], 'data' => $value, 'file_id' => '0');
	}
	return array(
		_test_cf_staff_names($rows, pg_cf_shown_when_hidden($rows, $by_id)),
		_test_cf_staff_names($rows, pg_submitted_form_rule_hidden_in($rows, $data, array())),
	);
}

// The names "Try the form" hides for each list of values, and the fields it
// requires; null without Node.
function _test_cf_staff_try($tree, $lists)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return null;

	$dir = PG_FUNCTIONS_DIR . '/assets/js/';
	$js = 'var R = require(' . json_encode($dir . 'pg_form_rules.js') . '), T = require(' . json_encode($dir . 'pg_form_try.js') . ');'
		. 'var at = function (n, k) { return ((n.props._attrs || []).filter(function (a) { return a.name === k; })[0] || {}).value || ""; };'
		. 'var A = {isControl: function (n) { return n.props.tag === "input"; }, name: function (n) { return at(n, "name"); },'
		. 'rules: function (n) { return (n.props._cf && n.props._cf.rules) || {}; },'
		. 'section: function (n) { return (n.props._bindings && n.props._bindings.section) || ""; },'
		. 'isBreak: function (n) { return A.section(n) === "form_step"; }, flag: function () { return ""; },'
		. 'fields: function (top) { var l = []; (function w(n) { if (A.isControl(n)) l.push({key: A.name(n), members: [n], office_use_only: !!(n.props._cf && n.props._cf.office_use_only)}); n.children.forEach(w); })(top); return l; }};'
		. 'var p = T.plan(' . json_encode($tree) . ', A);'
		. 'console.log(JSON.stringify(' . json_encode($lists) . '.map(function (v) { var a = {}; Object.keys(v).forEach(function (k) { a[k] = v[k] === "" ? [] : [v[k]]; });'
		. 'var r = T.verdict(p, a, R); return {off: Object.keys(r.off), required: r.required, group: r.groupOff}; })));';
	$file = tempnam(sys_get_temp_dir(), 'pgcfstaff');
	file_put_contents($file, $js);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return json_decode(implode("\n", $out), true);
}

// Each evaluator hides $want for $values.
function _test_cf_staff_all($tree, $values, $want, $label)
{
	list($posted, $stored) = _test_cf_staff_server($tree, $values);
	pg_assert_same($want, $posted, $label . ': the submission');
	pg_assert_same($want, $stored, $label . ': the stored record');
	$try = _test_cf_staff_try($tree, array($values));
	if ($try !== null) {
		$off = $try[0]['off'];
		sort($off);
		sort($want);
		pg_assert_same($want, $off, $label . ': Try the form');
	}
}

// The design as the page draws it: element id => its data-pg-*-rule and
// -when attributes.
function _test_cf_staff_drawn($tree, $staff)
{
	pg_cf_apply_field_bindings($tree, _test_cf_staff_rows($tree), null, 0, $staff);
	$out = array();
	$walk = function ($n) use (&$walk, &$out) {
		foreach ((array) (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array()) as $a) {
			if (preg_match('/^data-pg-(shown|required|group)-(rule|when)$/', $a['name'])) $out[$n['_id']][] = $a['name'];
		}
		foreach ($n['children'] as $c) $walk($c);
	};
	$walk($tree);
	return $out;
}

// ── The issue's form ───────────────────────────────────────────────────

function test_custom_form_rule_staff_field_is_not_asked_of_a_visitor()
{
	foreach (array(
		'conditions'  => _test_cf_staff_rule(array(array('handled', 'is', array('Front desk')))),
		'first shape' => array('field' => 'Handled', 'answers' => array('Front desk')),
	) as $shape => $rule) {
		$tree = _test_cf_staff_box('form', array(
			_test_cf_staff_input('handled', array(), true),
			_test_cf_staff_input('enquiry', array('shown_when' => $rule)),
			_test_cf_staff_input('phone', array('required_when' => $rule)),
		));
		_test_cf_staff_all($tree, array('handled' => '', 'enquiry' => '', 'phone' => ''), array(), $shape . ', sent');
		_test_cf_staff_all($tree, array('handled' => 'Front desk', 'enquiry' => '', 'phone' => ''), array(), $shape . ', the default');
		_test_cf_staff_all($tree, array('handled' => 'Sales', 'enquiry' => '', 'phone' => ''), array(), $shape . ', changed by staff');
		pg_assert_same(array(), _test_cf_staff_drawn($tree, false), $shape . ': nothing drawn for the visitor');
		pg_assert_same(array(), _test_cf_staff_drawn($tree, true), $shape . ': nor for staff who see the field');

		$rows = _test_cf_staff_rows($tree);
		$value = function () { return 'Front desk'; };
		pg_assert_same(null, pg_cf_rule_answers($rule, $rows, $value, null, true), $shape . ': "Require" has no answer to wait for');

		$try = _test_cf_staff_try($tree, array(array('handled' => 'Front desk')));
		if ($try !== null) pg_assert_same(array(), $try[0]['required'], $shape . ': Try the form does not require it');
	}
}

// The other conditions of the rule stand.
function test_custom_form_rule_staff_field_other_conditions_stand()
{
	$tree = _test_cf_staff_box('form', array(
		_test_cf_staff_input('handled', array(), true),
		_test_cf_staff_input('topic'),
		_test_cf_staff_input('order', array('shown_when' => _test_cf_staff_rule(array(array('handled', 'filled'), array('topic', 'is', array('Order')))))),
		_test_cf_staff_input('other', array('shown_when' => _test_cf_staff_rule(array(array('handled', 'filled'), array('topic', 'is', array('Else'))), 'any'))),
	));
	_test_cf_staff_all($tree, array('handled' => '', 'topic' => 'Order'), array('other'), 'the topic decides');
	_test_cf_staff_all($tree, array('handled' => 'Ann', 'topic' => 'Else'), array('order'), 'and only the topic');
	pg_assert_same(array('n_order' => array('data-pg-shown-rule'), 'n_other' => array('data-pg-shown-rule')), _test_cf_staff_drawn($tree, false), 'drawn');
	$rows = _test_cf_staff_rows($tree);
	$attrs = pg_cf_rule_attrs(json_decode($rows['order']['rules'], true)['shown_when'], $rows, 'data-pg-shown', null, true);
	pg_assert_same(array(array('field' => '2', 'op' => 'is', 'answers' => array('Order'))), json_decode($attrs['data-pg-shown-rule'], true)['conds'], 'without the staff field');
}

// ── What goes on as before ─────────────────────────────────────────────

function test_custom_form_rule_staff_field_between_staff_fields()
{
	$refused = _test_cf_staff_rule(array(array('decision', 'is', array('Refused'))));
	$tree = _test_cf_staff_box('form', array(
		_test_cf_staff_input('name'),
		_test_cf_staff_input('decision', array(), true),
		_test_cf_staff_input('reason', array('shown_when' => $refused), true),
		_test_cf_staff_input('note', array('shown_when' => _test_cf_staff_rule(array(array('name', 'filled')))), true),
		_test_cf_staff_input('letter', array('required_when' => $refused), true),
	));
	_test_cf_staff_all($tree, array('name' => 'Ann', 'decision' => 'Accepted'), array('reason'), 'accepted');
	_test_cf_staff_all($tree, array('name' => 'Ann', 'decision' => 'Refused'), array(), 'refused');
	_test_cf_staff_all($tree, array('name' => '', 'decision' => 'Refused'), array('note'), 'a staff field waits for a visitor\'s');
	pg_assert_same(array('n_reason' => array('data-pg-shown-rule'), 'n_note' => array('data-pg-shown-rule'), 'n_letter' => array('data-pg-required-rule')),
		_test_cf_staff_drawn($tree, true), 'drawn for staff');
	$try = _test_cf_staff_try($tree, array(array('decision' => 'Refused')));
	if ($try !== null) pg_assert_same(array('letter' => true), $try[0]['required'], 'required for staff');
}

// visitor's → staff's → visitor's: the last one waits for nothing, and a
// visitor's field behind it keeps its own rule.
function test_custom_form_rule_staff_field_chain()
{
	$tree = _test_cf_staff_box('form', array(
		_test_cf_staff_input('kind'),
		_test_cf_staff_input('desk', array('shown_when' => _test_cf_staff_rule(array(array('kind', 'is', array('Shop'))))), true),
		_test_cf_staff_input('question', array('shown_when' => _test_cf_staff_rule(array(array('desk', 'filled'))))),
		_test_cf_staff_input('detail', array('shown_when' => _test_cf_staff_rule(array(array('question', 'filled'))))),
	));
	_test_cf_staff_all($tree, array('kind' => 'Web', 'desk' => 'A', 'question' => 'Why', 'detail' => ''), array('desk'), 'the desk hidden');
	_test_cf_staff_all($tree, array('kind' => 'Shop', 'desk' => '', 'question' => '', 'detail' => ''), array('detail'), 'the question empty');
}

// ── Groups and steps ───────────────────────────────────────────────────

function test_custom_form_rule_staff_field_groups()
{
	$rule = _test_cf_staff_rule(array(array('decision', 'is', array('Refused'))));
	$tree = _test_cf_staff_box('form', array(
		_test_cf_staff_input('decision', array(), true),
		_test_cf_staff_box('seen', array(_test_cf_staff_input('street'), _test_cf_staff_input('zone', array(), true)), $rule),
		_test_cf_staff_box('staff', array(_test_cf_staff_input('reason', array(), true), _test_cf_staff_input('clerk', array(), true)), $rule),
		_test_cf_staff_box('text', array(), $rule),
	));
	_test_cf_staff_all($tree, array('decision' => ''), array('reason', 'clerk'), 'only the group of staff fields waits');
	_test_cf_staff_all($tree, array('decision' => 'Refused'), array(), 'and it opens');
	pg_assert_same(array('staff' => array('data-pg-group-rule')), _test_cf_staff_drawn($tree, true), 'drawn on the staff\'s group alone');
}

function test_custom_form_rule_staff_field_steps()
{
	$rule = _test_cf_staff_rule(array(array('decision', 'is', array('Refused'))));
	$tree = _test_cf_staff_box('form', array(
		_test_cf_staff_break('one'),
		_test_cf_staff_input('decision', array(), true),
		_test_cf_staff_input('name'),
		_test_cf_staff_break('two', $rule),
		_test_cf_staff_box('row', array(_test_cf_staff_input('street'))),
		_test_cf_staff_input('zone', array(), true),
		_test_cf_staff_break('three', $rule),
		_test_cf_staff_input('reason', array(), true),
	));
	_test_cf_staff_all($tree, array('decision' => '', 'name' => 'Ann'), array('reason'), 'only the staff\'s step waits');
	pg_assert_same(array('three' => array('data-pg-group-rule')), _test_cf_staff_drawn($tree, true), 'drawn on the staff\'s step alone');
}

// The fee's box follows the rules of the amount's field.
function test_custom_form_rule_staff_field_fee()
{
	$tree = _test_cf_staff_box('form', array(
		_test_cf_staff_input('handled', array(), true),
		_test_cf_staff_input('amount', array('shown_when' => _test_cf_staff_rule(array(array('handled', 'filled'))))),
	));
	pg_assert_same('<p></p>', pg_form_payment_ruled_html('<p></p>', array('amount_source' => 'field', 'amount_field' => 'amount'), _test_cf_staff_rows($tree), array()));
}

// The queries behind the evaluators read whose field it is.
function test_custom_form_rule_staff_field_is_read()
{
	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	$from = strpos($form, 'function pg_submitted_form_rule_hidden(');
	pg_assert_contains('office_use_only', substr($form, $from, 400), 'the stored record');
	$fn = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form.php');
	pg_assert_contains('SELECT id, name, type, office_use_only, quiz_question', $fn, 'a quiz scored again');
}

// ── The Studio ─────────────────────────────────────────────────────────

// The JSON $body prints with the Studio's helpers over a form of four
// fields; null without Node.
function _test_cf_staff_studio($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return null;

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$js = "var CF_RULE_MAX_CONDS = 3, CF_RULE_OPS = ['is', 'is_not', 'filled', 'gt', 'lt'];\n"
		. "function _sdT(s, v) { return v === undefined ? s : s.replace('{var}', v); } function esc(s) { return String(s); }\n"
		. "function _cfHint(s) { return '[' + s + ']'; } function _cfSel(c, v, l) { return '<select ' + c + ' ' + v + '|' + l.map(function (o) { return o.join('='); }).join(',') + '>'; }\n"
		. "function _cfInputType() { return 'text'; } function _cfRuleOptionsOf() { return null; } function _cfRuleAnswerHtml() { return ''; } function _cfRuleOpsFor() { return []; }\n"
		. "function _cfRulesOf(n) { return n.rules || {}; } function _cfIsFormControl(n) { return !!n.name; } function _sdIsFormStepBreak(n) { return !!n.step; }\n"
		. "function _cfControlName(n) { return n.name; } function _cfTagOf() { return ''; } function _cfNodeAttr() { return ''; }\n"
		. "function F(name, staff, rules) { return {name: name, staff: staff, rules: rules, props: {_cf: {rules: rules}}, children: []}; }\n"
		. "function _cfFieldsOf(root) { var l = []; (function w(n) { if (n.name) l.push({key: n.name.toLowerCase(), name: n.name, label: n.name + ' label', lead: n, members: [n], office_use_only: !!n.staff}); n.children.forEach(w); })(root); return l; }\n"
		. "var on = function (f) { return {join: 'all', conds: [{field: f, op: 'filled', answers: []}]}; };\n";
	foreach (array('_cfRuleShape', '_cfRuleOthers', '_cfRuleStaffOf', '_cfRuleRowsHtml', '_cfRuleNodesOf', '_cfStepSpan', '_cfHolderContents', '_cfHolderSeen', '_cfRuleSeen', '_cfRuleAsked', '_cfRuleReadsStaff') as $name) {
		$from = strpos($source, '    function ' . $name . '(');
		pg_assert_true($from !== false, 'the designer has ' . $name . '()');
		$js .= substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from);
	}
	$file = tempnam(sys_get_temp_dir(), 'pgcfstudio');
	file_put_contents($file, $js . "\nconsole.log(JSON.stringify((function () {" . $body . "})()));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return json_decode(implode("\n", $out), true);
}

function test_custom_form_rule_staff_field_studio_offers()
{
	$got = _test_cf_staff_studio('var a = F("a"), b = F("b"), s = F("s", true), t = F("t", true), root = {children: [a, b, s, t]};'
		. 'var n = function (l) { return l.map(function (o) { return o.name; }); };'
		. 'return [n(_cfRuleOthers(root, a, a)), n(_cfRuleOthers(root, s, s)), n(_cfRuleOthers(root, null, null, true)), n(_cfRuleOthers(root, null, null, false))];');
	if ($got === null) return;
	pg_assert_same(array(array('b'), array('a', 'b', 't'), array('a', 'b'), array('a', 'b', 's', 't')), $got);
}

// A condition that stands is drawn as one on a deleted field, in its own words.
function test_custom_form_rule_staff_field_studio_row()
{
	$got = _test_cf_staff_studio('var a = F("a", false, {shown_when: on("s")}), root = {children: [a, F("s", true)]};'
		. 'return [_cfRuleRowsHtml("shown_when", a.rules.shown_when, _cfRuleOthers(root, a, a), "", _cfRuleStaffOf(root)),'
		. '_cfRuleRowsHtml("shown_when", on("gone"), _cfRuleOthers(root, a, a), "", _cfRuleStaffOf(root))];');
	if ($got === null) return;
	pg_assert_contains('sd-cf-cond is-gone', $got[0]);
	pg_assert_contains('s=s label', $got[0], 'the field keeps its label');
	pg_assert_contains('Only staff fill in this field. This condition asks nothing.', $got[0]);
	pg_assert_contains('gone (not on this form)', $got[1]);
	pg_assert_contains('This field is no longer in the form.', $got[1], 'a deleted field as before');
}

// The chip names a condition that is asked; the switch of a staff field
// tells of a rule visitors' things have on it.
function test_custom_form_rule_staff_field_studio_chip_and_switch()
{
	$got = _test_cf_staff_studio('var two = {join: "all", conds: [{field: "S", op: "filled"}, {field: "b", op: "filled"}]};'
		. 'var a = F("a", false, {shown_when: two}), b = F("b"), s = F("s", true), t = F("t", true, {required_when: on("s")});'
		. 'var g = {children: [F("g1"), F("g2", true)], props: {_cf: {rules: {shown_when: on("t")}}}, rules: {shown_when: on("t")}};'
		. 'var h = {children: [F("h1", true)], props: {_cf: {rules: {shown_when: on("u")}}}, rules: {shown_when: on("u")}};'
		. 'var u = F("u", true), root = {children: [a, b, s, t, u, g, h]};'
		. 'var f = function (n) { return _cfRuleAsked(root, n).map(function (c) { return c.field; }); };'
		. 'return [f(a), f(t) , f(g), f(h), ["s", "t", "u", "b"].map(function (k) { return _cfRuleReadsStaff(root, k); })];');
	if ($got === null) return;
	pg_assert_same(array('b'), $got[0], 'the staff field is passed over');
	pg_assert_same(array(), $got[2], 'a group visitors see');
	pg_assert_same(array('u'), $got[3], 'a group of staff fields keeps it');
	pg_assert_same(array(true, true, false, true), $got[4], 'who is read by something visitors see');
}
