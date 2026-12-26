<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Form palette item added without a drag while a field is
 * selected (_sdInsertSpot(), _cfTakesAdded(), _cfIsFieldBox() in
 * style_designer.src.js): it lands after the field, not inside it. And for
 * the label of a box standing in another question's fieldset, read alike by
 * the designer (_cfFieldsOf()) and the save (_pg_cf_controls()).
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

foreach (array('custom_form', 'custom_form_kind', 'custom_form_steps') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

// Runs $steps in Node on the designer's own form helpers and palette blocks;
// null without Node. `form` is the container the fields go into; add(kind)
// is a double-click with `selectedNode` as the selection, tops() what stands
// in the form, fields() what the panel lists as "name=label".
function designer_form_field_after_field_run($steps)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$slice = function ($start, $end) use ($source) {
		$from = strpos($source, $start);
		$to = strpos($source, $end, (int) $from);
		pg_assert_true($from !== false && $to !== false, 'found in the designer: ' . $start);

		return substr($source, $from, $to - $from) . "\n";
	};

	$script = <<<'JS'
var window = globalThis, _ids = 0, tree = null, selectedNode = null, _sharedDirty = {}, _sharedCache = {}, _pages = [];
var document = { querySelector: function () { return null; }, getElementById: function () { return null; } };
function _sdT(s, v) { return s.replace('{var}', v); }
function createNode(type, props, kids) { return { _id: 'n' + (++_ids), type: type, props: props || {}, children: kids || [] }; }
function _sdAnyParent(n) {
    var found = null;
    (function walk(p) { (p.children || []).forEach(function (k) { if (k === n) found = p; else walk(k); }); })(tree);
    return found ? { parent: found, sid: 0 } : null;
}
function canDrop(data, n) {
    return ['input', 'select', 'textarea', 'ol', 'table', 'thead', 'tbody', 'tr', 'legend', 'button'].indexOf(_cfTagOf(n)) === -1;
}
function _sdCanEditNode() { return true; }
function _sdMayEdit() { return true; }
function _sdSharedOwnerOf() { return 0; }
function _isInteractiveNode(n) { return ['input', 'select', 'textarea', 'button'].indexOf(_cfTagOf(n)) !== -1; }
function _sdIsTextSink() { return false; }
function _sdWrapForParent(parent, node) { return node; }
function expandAncestorsAnywhere() {}
function _pgActivePage() { return null; }
function _sdBlockInput(n) { return _cfControls(n)[0].node; }
JS;
	$script .= "\n" . $slice('var CF_TYPE_BY_INPUT', 'function _cfMeta() {')
		. $slice('function _cfRulesOf(n)', 'function _cfBindRuleRows(')
		. $slice('function _cfRuleNodesOf(root)', 'function _cfHolderOthers(')
		. $slice('var CF_PALETTE = {', '/* ── Widget contents')
		. $slice('function _sdIsFormStepBreak(n)', '// The steps of container')
		. $slice('function _sdInsertSpot(payload)', '// What goes into `parent` when');
	$script .= <<<'JS'
_cfWidgetOf = function () { return { owns: true, tree: tree, sid: 1 }; };
var form = createNode('col', {});
tree = createNode('root', {}, [form]);
selectedNode = form;
function put(kind, parent) {
    var n = _cfPaletteBlock(kind);
    parent.children.push(n);
    _cfEnsureNames(tree, 1);
    return n;
}
function add(kind) {
    var pd = { source: 'palette', type: 'cf_field', extra: { cfType: kind } };
    var spot = _sdInsertSpot(pd), n = _cfPaletteBlock(kind);
    _sdInsertAt(spot, n, pd);
    selectedNode = n;
    _cfEnsureNames(tree, 1);
    return n;
}
function word(n) { return n.props.customName || n.type; }
function tops(p) { return (p || form).children.map(word); }
function fields() { return _cfFieldsOf(tree).map(function (f) { return f.name + '=' + f.label; }); }
function show(o) { console.log(JSON.stringify(o)); }
JS;
	$script .= "\n" . $steps;

	$file = tempnam(sys_get_temp_dir(), 'pgffaf');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The label the save stores for each field of a tree the designer made.
function _test_cf_after_field_labels($tree)
{
	$labels = array();
	foreach (_pg_cf_controls($tree, 0) as $control) {
		$labels[] = $control['name'] . '=' . $control['label'];
	}

	return $labels;
}

function test_form_field_after_field_twenty_side_by_side()
{
	$kinds = array('text', 'email', 'tel', 'number', 'url', 'password', 'textarea', 'select', 'multi', 'checkbox', 'checkgroup',
		'radiogroup', 'rating', 'scale', 'table', 'ranking', 'picture', 'toggle', 'date', 'file', 'floating', 'hidden', 'color');
	$got = designer_form_field_after_field_run('var kinds = ' . json_encode($kinds) . ';'
		. 'var made = kinds.map(add); show({ side: form.children.length === made.length && made.every(function (n, i) { return form.children[i] === n; }),'
		. 'fields: fields(), holders: made.filter(function (n) { return !!_cfRuleHolderOf(n) && word(n) !== "Table question"; }).map(word), tree: tree });');
	if ($got === null) {
		return;
	}

	pg_assert_true($got['side'], 'every field stands after the one before it, none inside another');
	pg_assert_same(24, count($got['fields']), 'each is a field of its own, the table question one a row');
	pg_assert_true(in_array('anahtar=Switch', $got['fields'], true), 'the Switch has its own label');
	pg_assert_same($got['fields'], _test_cf_after_field_labels($got['tree']), 'the save reads the same names and labels');
	pg_assert_same(array(), $got['holders'], 'no block holds another field, so a rule on one hides that field alone');
}

// What is selected inside a question does not matter: after the question.
function test_form_field_after_field_from_a_part_of_it()
{
	$got = designer_form_field_after_field_run(
		'var out = {};'
		. 'var parts = { ranking: function (q) { return q.children[1].children[0]; }, checkgroup: function (q) { return q.children[1]; },'
		. ' rating: function (q) { return q.children[1]; }, table: function (q) { return q.children[1]; }, text: function (q) { return q.children[1]; }, toggle: function (q) { return q.children[1]; } };'
		. 'Object.keys(parts).forEach(function (k) { form.children = []; var q = put(k, form); put("submit", form); selectedNode = parts[k](q); var n = add("email");'
		. ' out[k] = form.children.indexOf(n); });'
		. 'show(out);'
	);
	if ($got === null) {
		return;
	}

	foreach ($got as $kind => $at) {
		pg_assert_same(1, $at, 'a part of "' . $kind . '" selected: right after the field, before the button');
	}
}

function test_form_field_after_field_containers()
{
	$got = designer_form_field_after_field_run(
		'var out = {};'
		. 'var g = add("group"); add("text"); add("email"); out.group = tops(g);'
		. 'selectedNode = g; add("number"); out.again = tops(g); out.form = tops();'
		. 'form.children = []; selectedNode = form; var h = add("group"); add("hidden"); selectedNode = h; add("text"); out.hidden = tops(h);'
		. 'form.children = []; var e = put("text", form); e.children.pop(); selectedNode = e; add("email"); out.empty = tops(e); out.emptyForm = form.children.length;'
		. 'form.children = []; var t = put("text", form); t.children.shift(); selectedNode = t; add("label"); out.label = tops(t);'
		. 'form.children = []; selectedNode = form; add("text"); var s = add("step"); add("email"); selectedNode = s; add("date"); out.step = tops(); out.inStep = s.children.length;'
		. 'form.children = []; selectedNode = form; add("captcha"); add("text"); out.captcha = tops();'
		. 'form.children = []; var f = createNode("semantic", { tag: "fieldset" }, [createNode("semantic", { tag: "legend", text: "Address" })]); form.children.push(f);'
		. 'put("text", f); put("toggle", f); selectedNode = f; add("date"); out.section = tops(f);'
		. 'show(out);'
	);
	if ($got === null) {
		return;
	}

	pg_assert_same(array('Text', 'Email'), $got['group'], 'a field group takes the first inside, the next stands beside it');
	pg_assert_same(array('Text', 'Email', 'Number'), $got['again'], 'selected again, it takes one more inside');
	pg_assert_same(array('Field group'), $got['form'], 'nothing left the group');
	pg_assert_same(array('Hidden field', 'Text'), $got['hidden'], 'a hidden field does not make its group a field');
	pg_assert_same(array('Label', 'Email'), $got['empty'], 'a block still without its control takes one');
	pg_assert_same(1, $got['emptyForm'], 'and nothing lands beside it');
	pg_assert_same(array('semantic', 'Label'), array_map(function ($w) { return $w === 'Label' ? $w : 'semantic'; }, $got['label']), 'a Label goes into the field it belongs to');
	pg_assert_same(array('Text', 'Step', 'Date', 'Email'), $got['step'], 'a step gets the field as its first: after its break');
	pg_assert_same(0, $got['inStep'], 'never inside the break, where the site does not draw it');
	pg_assert_same(array('CAPTCHA', 'Text'), $got['captcha'], 'after the CAPTCHA, which can be switched off with its box');
	pg_assert_same(3, count($got['section']) - 1, 'a section holding several fields takes it inside');
}

// A form built before keeps its places; only the label is read right.
function test_form_field_after_field_label_in_another_question()
{
	$got = designer_form_field_after_field_run(
		'var out = {};'
		. 'function nest(outer, inner) { form.children = []; var q = put(outer, form); put(inner, q); return { fields: fields(), tree: JSON.parse(JSON.stringify(tree)) }; }'
		. 'out.ranking = nest("ranking", "toggle"); out.radio = nest("radiogroup", "checkbox"); out.table = nest("table", "toggle"); out.group = nest("ranking", "checkgroup");'
		. 'form.children = []; var q = put("ranking", form), sw = put("toggle", q);'
		. 'var c = _cfControls(tree).filter(function (x) { return x.check; })[0]; _cfWriteLabelTest(c); out.written = fields();'
		. 'selectedNode = sw; add("date"); out.after = tops();'
		. 'form.children = []; var one = put("checkgroup", form); one.children.pop(); out.lone = { fields: fields(), tree: JSON.parse(JSON.stringify(tree)) };'
		. 'function _cfWriteLabelTest(c) { _cfSetNodeText(_cfLabelSource(c).el, "Call me"); }'
		. 'show(out);'
	);
	if ($got === null) {
		return;
	}

	pg_assert_same(array('siralama=Ranking', 'anahtar=Switch'), $got['ranking']['fields'], 'a Switch in a Ranking goes by its own label');
	pg_assert_same(array('tercih=Radio group', 'onay=Checkbox'), $got['radio']['fields'], 'a check box in a radio group too');
	pg_assert_true(in_array('anahtar=Switch', $got['table']['fields'], true), 'and a Switch in a table question');
	pg_assert_same(array('siralama=Ranking', 'secenekler=Checkbox group'), $got['group']['fields'], 'a group in it has a legend of its own');
	pg_assert_same(array('siralama=Ranking', 'anahtar=Call me'), $got['written'], 'a label written in the panel changes the Switch, not the Ranking');
	pg_assert_same(array('Ranking', 'Date'), $got['after'], 'the next field stands after the whole question');
	pg_assert_same(array('secenekler=Checkbox group'), $got['lone']['fields'], 'a group of one box is still named by its legend');
	foreach (array('ranking', 'radio', 'table', 'group', 'lone') as $case) {
		pg_assert_same($got[$case]['fields'], _test_cf_after_field_labels($got[$case]['tree']), $case . ': the save reads the same');
	}
}
