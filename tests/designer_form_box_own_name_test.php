<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the field name of what is added to a designed form
 * (_cfOwnNames(), _cfAdoptAdded() in style_designer.src.js): a box from the
 * palette and a copied field are fields of their own, while boxes that share
 * a name on purpose, and those a stored form shares, stay one field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/designer_form_tree.php');

foreach (array('custom_form', 'custom_form_kind', 'custom_form_steps') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

// The fields the save makes of a tree: name => array(label, its options).
function _test_cf_own_name_stored($tree)
{
	$fields = array();
	foreach (_pg_cf_controls($tree, 0) as $control) {
		$options = isset($control['options']) && is_array($control['options']) ? $control['options'] : array();
		$fields[$control['name']] = array($control['label'], count($options));
	}

	return $fields;
}

function test_form_box_own_name_from_the_palette()
{
	$got = designer_form_tree_run(
		'add("toggle"); add("toggle"); add("checkbox"); add("checkbox"); add("toggle");'
		. 'show({ names: names(), tree: tree });'
	);
	if ($got === null) {
		return;
	}

	pg_assert_same(5, count(array_unique($got['names'])), 'every added box has a name of its own');
	pg_assert_same(array('anahtar', 'switch', 'onay', 'checkbox', 'switch_2'), $got['names'], 'the first keeps its name, the next are named by their label');
	pg_assert_same(5, count(_test_cf_own_name_stored($got['tree'])), 'and the save stores five fields');
}

// A field put before the one that has its name does not take the name, nor
// the row its answers are kept under.
function test_form_box_own_name_the_field_there_first_keeps_its_own()
{
	$got = designer_form_tree_run(
		'var out = {};'
		. '["toggle", "text", "checkgroup"].forEach(function (kind) {'
		. ' form.children = []; selectedNode = form; var first = put(kind, form); var lead = _cfControls(first)[0].node, was = _cfControlName(lead);'
		. ' _cfRec(lead).ids = { 7: 41 };'
		. ' var n = _cfPaletteBlock(kind); form.children.unshift(n); _cfAdoptAdded([n]);'
		. ' out[kind] = [_cfControlName(lead) === was, lead.props._cf.ids, _cfControlName(_cfControls(n)[0].node) !== was]; });'
		. 'show(out);'
	);
	if ($got === null) {
		return;
	}

	foreach ($got as $kind => $answer) {
		pg_assert_same(array(true, array('7' => 41), true), $answer, $kind . ': the stored field keeps its name and row, the new one is named');
	}
}

function test_form_box_own_name_of_a_copied_box()
{
	$got = designer_form_tree_run(
		'var out = {}; add("toggle"); var a = form.children[0], box = a.children[0]; _cfRec(box).ids = { 7: 41 }; box.props.id = "sw";'
		. '_cfSetAttr(a.children[1], "for", "sw");'
		. 'var b = copy([a])[0]; out.names = names(); out.ids = [_cfRec(box).ids, (b.children[0].props._cf || {}).ids || null];'
		. 'out.element = [box.props.id, b.children[0].props.id !== "sw", _cfNodeAttr(b.children[1], "for") === b.children[0].props.id];'
		. '_cfSetNodeText(b.children[1], "SMS"); out.fields = fields(); out.tree = JSON.parse(JSON.stringify(tree));'
		. 'form.children = [a]; var other = add("group"); _cfRec(box).ids = { 7: 41 }; var c = copy([a], form)[0]; form.children.splice(form.children.indexOf(c), 1);'
		. 'c = JSON.parse(JSON.stringify(a)); other.children.push(c); _cfAdoptAdded([c], true); out.elsewhere = names().length === 2 && names()[0] !== names()[1];'
		. 'form.children = [a]; _cfSetAttr(box, "name", "haber"); c = JSON.parse(JSON.stringify(a)); _cfSetAttr(c.children[0], "name", "eski"); form.children.push(c); _cfAdoptAdded([c], true);'
		. 'out.row = [_cfRec(box).ids, (c.children[0].props._cf || {}).ids || null, names()];'
		. 'form.children = [a]; _cfSetAttr(box, "name", "constructor"); copy([a]); out.word = names();'
		. 'show(out);'
	);
	if ($got === null) {
		return;
	}

	pg_assert_same(array('anahtar', 'switch'), $got['names'], 'the copy is a field of its own');
	pg_assert_same(array(array('7' => 41), null), $got['ids'], 'it leaves the stored row to the original');
	pg_assert_same(array('sw', true, true), $got['element'], 'its label belongs to the copy, not to the original');
	pg_assert_same(array('anahtar=Switch', 'switch=SMS'), $got['fields'], 'so a label written on the copy names the copy alone');
	pg_assert_same(array('anahtar' => array('Switch', 1), 'switch' => array('SMS', 1)), _test_cf_own_name_stored($got['tree']), 'the save reads the same');
	pg_assert_same(array('constructor', 'switch'), $got['word'], 'whatever word the name is');
	pg_assert_true($got['elsewhere'], 'pasted into a field group too');
	pg_assert_same(array(array('7' => 41), null, array('haber', 'eski')), $got['row'], 'a copy taken before a rename does not keep the row of the renamed field');
}

// Boxes that share a name on purpose stay one question.
function test_form_box_own_name_groups_stay_one_question()
{
	$group = 'function grown() { form.children = []; selectedNode = form; add("checkbox"); var a = form.children[0], b = JSON.parse(JSON.stringify(a));'
		. ' _cfSetAttr(a.children[0], "value", "red"); _cfSetAttr(b.children[0], "value", "blue"); b.children[0].props.id += "_2"; form.children.push(b); return [a, b]; }';
	$got = designer_form_tree_run(
		$group . 'var out = {};'
		. 'var g = grown(); _cfEnsureNames(tree, 1); out.grown = names();'
		. 'copy([g[1]]); out.answer = names();'
		. 'g = grown(); copy(g); out.both = names();'
		. 'g = grown(); selectedNode = g[1]; add("checkbox"); out.fresh = names();'
		. 'form.children = []; selectedNode = form; var q = add("checkgroup"); copy([q]); out.group = names();'
		. 'form.children = []; selectedNode = form; q = add("checkgroup"); copy([q.children[2]], q); out.option = names();'
		. 'var n = _cfPaletteBlock("checkbox"); q.children.splice(1, 0, n); _cfAdoptAdded([n]); out.into = names();'
		. 'form.children = []; selectedNode = form; q = add("radiogroup"); q.props.tag = "div"; copy([q.children[2]], q); out.radio = names(); copy([q]); out.radios = names();'
		. 'form.children = []; selectedNode = form; var h = add("group"); h.children.push(_cfPaletteBlock("toggle"), _cfPaletteBlock("text")); _cfAdoptAdded([h]);'
		. '_cfRec(h.children[1].children[1]).rules = { shown_when: { field: "anahtar", op: "is", values: ["evet"] } };'
		. 'var h2 = copy([h])[0]; out.holder = names(); out.rules = [h, h2].map(function (x) { return x.children[1].children[1].props._cf.rules.shown_when.field; });'
		. 'show(out);'
	);
	if ($got === null) {
		return;
	}

	pg_assert_same(array('onay', 'onay'), $got['grown'], 'a group grown from the Options panel shares its name');
	pg_assert_same(array('onay', 'onay', 'onay'), $got['answer'], 'a copy of one of its answers is one more answer');
	pg_assert_same(array('onay', 'onay', 'checkbox', 'checkbox'), $got['both'], 'a copy of the whole group is one question with its own name');
	pg_assert_same(array('onay', 'onay', 'checkbox'), $got['fresh'], 'a box from the palette beside it is a field of its own');
	pg_assert_same(array('secenekler', 'secenekler', 'checkbox_group', 'checkbox_group'), $got['group'], 'a copied Checkbox group is one question');
	pg_assert_same(array('secenekler', 'secenekler', 'secenekler'), $got['option'], 'a copied option stays an option');
	pg_assert_same(array('secenekler', 'secenekler', 'secenekler', 'secenekler'), $got['into'], 'a box put first into the group joins it under the group\'s name');
	pg_assert_same(array('tercih', 'tercih', 'tercih'), $got['radio'], 'a copied radio button is one more answer');
	pg_assert_same(2, count(array_unique($got['radios'])), 'a copied radio question has one name, not the original\'s');
	pg_assert_same(4, count(array_unique($got['holder'])), 'every field of a copied field group is its own');
	pg_assert_same('anahtar', $got['rules'][0], 'the rule in the original stays');
	pg_assert_same($got['holder'][2], $got['rules'][1], 'the rule in the copy waits for the copied switch');
}

// Opening and saving a form that already shares a name renames nothing.
function test_form_box_own_name_stored_form_is_left_alone()
{
	$got = designer_form_tree_run(
		'form.children = [_cfPaletteBlock("toggle"), _cfPaletteBlock("toggle")]; var was = JSON.stringify(tree);'
		. 'var out = { touched: _cfEnsureNames(tree, 1), same: JSON.stringify(tree) === was };'
		. 'selectedNode = form.children[1]; add("email"); out.names = names();'
		. 'copy([form.children[0]]); out.copied = names(); show(out);'
	);
	if ($got === null) {
		return;
	}

	pg_assert_same(false, $got['touched'], 'nothing is renamed');
	pg_assert_same(true, $got['same'], 'nothing is written');
	pg_assert_same(array('anahtar', 'anahtar', 'eposta'), $got['names'], 'nor when another field is added');
	pg_assert_same(array('anahtar', 'switch', 'anahtar', 'eposta'), $got['copied'], 'a copy of one of the two is a field of its own');
}

// Every way in hands over what it added.
function test_form_box_own_name_every_way_in()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$body = function ($name) use ($source) {
		$at = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($at !== false, $name . '() is there');

		return substr($source, (int) $at, strpos($source, "\n    }\n", (int) $at) - $at);
	};

	foreach (array('_sdPasteNodes' => '_cfAdoptAdded(copies, true)', 'onDuplicate' => '_cfAdoptAdded([clone], true)', '_sdDuplicateNodes' => '_cfAdoptAdded(clones, true)',
		'_paletteInsert' => '_cfAdoptAdded([n])', 'handleDrop' => '_cfAdoptAdded([_origDroppedNode], altCopy)') as $name => $call) {
		pg_assert_true(strpos($body($name), $call) !== false, $name . '() names what it added');
	}
	pg_assert_true(strpos($source, '_cfAdoptAdded([_nNode]);') !== false, 'a drop on the widget\'s row of the overview');
	pg_assert_same(2, substr_count($source, '_cfAdoptAdded([n])'), 'the double-click and the command palette');
}
