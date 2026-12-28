<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A designed form in Node: the designer's own form helpers and palette
 * blocks (style_designer.src.js) with the few editor functions they call
 * standing in. Shared by the tests of a form's fields.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/source_reader.php');

// Runs $steps in Node on the designer's own form helpers and palette blocks;
// null without Node. `form` is the container the fields go into; add(kind)
// is a double-click with `selectedNode` as the selection, tops() what stands
// in the form, fields() what the panel lists as "name=label", names() the
// name of every control, copy(nodes) a Duplicate of them.
function designer_form_tree_run($steps)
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
		. $slice('function _cfRulesRename(', '/* ── Member widgets')
		. $slice('function _cfRuleRenameField(', '// A condition on the field')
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
    _cfAdoptAdded([n]);
    return n;
}
// Duplicate or Paste: a copy of `nodes` right after the last of them.
function copy(nodes, parent) {
    parent = parent || form;
    var made = nodes.map(function (n) { return JSON.parse(JSON.stringify(n)); });
    parent.children.splice.apply(parent.children, [parent.children.indexOf(nodes[nodes.length - 1]) + 1, 0].concat(made));
    _cfAdoptAdded(made, true);
    return made;
}
function names(root) { return _cfControls(root || tree).map(function (c) { return c.name; }); }
function word(n) { return n.props.customName || n.type; }
function tops(p) { return (p || form).children.map(word); }
function fields() { return _cfFieldsOf(tree).map(function (f) { return f.name + '=' + f.label; }); }
function show(o) { console.log(JSON.stringify(o)); }
JS;
	$script .= "\n" . $steps;

	$file = tempnam(sys_get_temp_dir(), 'pgdft');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}
