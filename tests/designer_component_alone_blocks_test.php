<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a block placed while a shared component is open on its own in
 * the visual designer: it goes into the component, at its start or its end;
 * what the component does not take is left out with a message; a component
 * that was removed, wrapped or replaced is put back. The functions are cut
 * out of assets/js/style_designer.src.js and run under Node with stubs for
 * what they call; on a machine without Node the test is skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// One function of the editor.
function designer_component_alone_fn($source, $name)
{
	$from = strpos($source, "\n    function " . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    }\n", (int) $from);

	return substr($source, (int) $from, $to - $from + 7);
}

// Runs `$steps` on a component 7 opened on its own (its top element is
// `$top`), then the take-in, and reads the JSON it prints.
// `$whole`: the steps print their own JSON.
function designer_component_alone_run($steps, $top = 'root', $whole = false)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$script = 'var top_type = ' . json_encode($top) . ";\n" . <<<'JS'
var n = 100, said = [], undone = 0;
function gid() { return 'sd_' + (++n); }
function N(id, type, kids, props) { return { _id: id, type: type, props: props || {}, children: kids || [] }; }
function ref(id, sid) { return N(id, 'shared_ref', [], { sharedId: sid }); }
var comp = N('sd_1', top_type, [N('sd_2', 'content')]);
var _sharedCache = { 7: { name: 'Header', tree: comp }, 8: { name: 'Nav', tree: N('x', 'root', [ref('y', 7)]) } };
var _sharedDirty = {}, _sdCoEditing = {}, undoStack = [];
var _design = { componentOnly: { id: 7, name: 'Header' } };
var tree = N('root', 'root', [ref('sd_1', 7)]);
var selectedNode = null, selectedNodes = [];
function _sdComponentOnly() { return !!_design.componentOnly; }
function findNodeById(id, root) { if (root._id === id) return root; for (var i = 0; i < root.children.length; i++) { var f = findNodeById(id, root.children[i]); if (f) return f; } return null; }
function _nodeInTree(node, root) { return node === root || (root.children || []).some(function (c) { return _nodeInTree(node, c); }); }
function _resolveSharedSid(node) { for (var k in _sharedCache) if (_nodeInTree(node, _sharedCache[k].tree)) return +k; return 0; }
function collectSharedIds(x, acc) { if (x.type === 'shared_ref') acc[x.props.sharedId] = true; (x.children || []).forEach(function (c) { collectSharedIds(c, acc); }); }
function _sdSharedReaches(a, b) { if (a === b) return true; var acc = {}; if (_sharedCache[a]) collectSharedIds(_sharedCache[a].tree, acc); return Object.keys(acc).some(function (k) { return _sdSharedReaches(+k, b); }); }
function createNode(type, props, kids) { return N(gid(), type, kids, props); }
// A paragraph takes text only, a header no bare column; nothing locked moves.
function canDrop(data, target) {
    if (data.node && data.node.props._locked) return false;
    var ids = {};
    if (data.node) collectSharedIds(data.node, ids);
    if (Object.keys(ids).some(function (k) { return _sdSharedReaches(+k, 7); })) return false;
    if (target.type === 'root') return true;
    if (target.type === 'p') return data.type === 'content';
    return data.type !== 'col';
}
function _snapshotShared() { return { 7: JSON.stringify(comp) }; }
function snap() { undoStack.push({ tree: JSON.stringify(tree), shared: _snapshotShared() }); }
function updateUndoRedoState() { undone++; }
function _sdEditableInvalidate() {}
function _dragIndexDrop() {}
function _sdT(s) { return s; }
function esc(s) { return s; }
function sdToast(s) { said.push(s); }
function shape(x) { return x._id + (x.children.length ? '(' + x.children.map(shape).join(' ') + ')' : ''); }
JS;

	foreach (array('_sdComponentTakeIn', '_sdComponentRefuses', '_sdComponentSort', '_sdComponentFit', '_sdComponentFreshIds') as $name) {
		$script .= designer_component_alone_fn($source, $name);
	}

	$script .= "\n" . $steps . ($whole ? '' : "\n_sdComponentTakeIn();\n"
		. 'process.stdout.write(JSON.stringify({ root: tree.children.map(function (c) { return c.type + (c.props.sharedId || ""); }), comp: shape(comp), said: said, dirty: !!_sharedDirty[7], editing: !!_sdCoEditing[7], undo: undoStack.length, sel: selectedNode ? selectedNode._id : null }));');

	$file = tempnam(sys_get_temp_dir(), 'pgcomp');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_designer_component_alone_takes_blocks_in()
{
	$r = designer_component_alone_run('snap(); var b = N("sd_50", "semantic"); tree.children.unshift(N("sd_40", "content")); tree.children.push(b); selectedNode = b;');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('shared_ref7'), $r['root'], 'nothing else stays on the tab');
	pg_assert_same('sd_1(sd_40 sd_2 sd_50)', $r['comp'], 'before the component is its start, after it its end');
	pg_assert_true($r['dirty'], 'Save writes the component');
	pg_assert_true($r['editing'], 'the new block can be worked on');
	pg_assert_same('sd_50', $r['sel']);
	pg_assert_same(array(), $r['said']);
	pg_assert_same(1, $r['undo'], 'one step of undo');
}

function test_designer_component_alone_leaves_an_unchanged_tab()
{
	$r = designer_component_alone_run('');

	if ($r === null) {
		return;
	}

	pg_assert_same('sd_1(sd_2)', $r['comp']);
	pg_assert_false($r['dirty']);

	$r = designer_component_alone_run('_design.componentOnly = null; tree.children.push(N("sd_50", "content"));');
	pg_assert_same(array('shared_ref7', 'content'), $r['root'], 'a page keeps its blocks');

	$r = designer_component_alone_run('_sharedCache[7].tree = null; tree.children.push(N("sd_50", "content"));');
	pg_assert_same(array('shared_ref7', 'content'), $r['root'], 'a component not loaded yet waits');
}

function test_designer_component_alone_gives_repeated_ids_anew()
{
	$r = designer_component_alone_run('tree.children.push(N("sd_2", "semantic", [N("sd_1", "content"), N("sd_60", "content")]));');

	if ($r === null) {
		return;
	}

	pg_assert_same('sd_1(sd_2 sd_101(sd_102 sd_60))', $r['comp']);
}

function test_designer_component_alone_says_what_it_does_not_take()
{
	$r = designer_component_alone_run('snap(); var b = N("sd_50", "semantic"); tree.children.push(b); selectedNode = b;', 'p');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('shared_ref7'), $r['root']);
	pg_assert_same('sd_1(sd_2)', $r['comp']);
	pg_assert_same(array('This block cannot go into the shared component.'), $r['said']);
	pg_assert_false($r['dirty']);
	pg_assert_same(null, $r['sel'], 'the block left out is not selected');
	pg_assert_same(0, $r['undo'], 'no step of undo for no change');

	$r = designer_component_alone_run('tree.children.push(ref("sd_50", 7)); tree.children.push(ref("sd_51", 8));');
	pg_assert_same('sd_1(sd_2)', $r['comp'], 'neither itself nor a component that holds it');
	pg_assert_same(array('A shared component cannot be placed inside itself.'), $r['said']);

	$r = designer_component_alone_run('said.push(_sdComponentRefuses({ type: "system_widget" })); said.push(_sdComponentRefuses({ type: "content" }));', 'p');
	pg_assert_same(array('This block cannot go into the shared component.', true, false), $r['said'], 'a widget is refused before its row is made');
}

function test_designer_component_alone_component_is_put_back()
{
	$own = array('This tab is the shared component itself: it cannot be removed or replaced here.');
	$r = designer_component_alone_run('snap(); tree.children = [];');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('shared_ref7'), $r['root'], 'deleted');
	pg_assert_same($own, $r['said']);

	foreach (array('N("sd_70", "container", [ref("sd_1", 7)])' => 'wrapped', 'N("sd_70", "semantic")' => 'replaced') as $node => $what) {
		$r = designer_component_alone_run('tree.children = [' . $node . '];');
		pg_assert_same(array('shared_ref7'), $r['root'], $what);
		pg_assert_same('sd_1(sd_2)', $r['comp'], $what . ': the component is as it was');
		pg_assert_same($own, $r['said'], $what);
	}
}

function test_designer_component_alone_column_and_locked_copy()
{
	$r = designer_component_alone_run('tree.children.push(N("sd_50", "col"));', 'header');

	if ($r === null) {
		return;
	}

	pg_assert_same('sd_1(sd_2 sd_101(sd_50))', $r['comp'], 'a column comes in a row where it cannot stand alone');

	$r = designer_component_alone_run('tree.children.push(N("sd_50", "col"));');
	pg_assert_same('sd_1(sd_2 sd_50)', $r['comp'], 'and as it is where it can');

	$r = designer_component_alone_run('tree.children.push(N("sd_50", "content", [], { _locked: true }));');
	pg_assert_same('sd_1(sd_2 sd_50)', $r['comp'], 'a pasted copy keeps its lock');
}

// render() runs after every change, whichever way it was made.
function test_designer_component_alone_asked_on_every_render()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));

	pg_assert_contains("    function render() {\n        _sdComponentTakeIn();\n", $source);
	pg_assert_contains("if (_sdPasteNodes(kids) === false) return;", $source, 'a refused paste is not announced as pasted');
	pg_assert_contains("if (target === tree && _sdComponentRefuses(", $source, 'no widget row is made for a refused widget');
}

// An applied proposal of the Assistant places its blocks after the render
// that moved the proposal's new section into the component.
function designer_component_alone_place($tree, $places, $before = '')
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js'));
	$from = strpos($source, "\n            apply: function (newTree, selectId) {");
	$to = strpos($source, "\n            // The open page's details and the design's", (int) $from);
	$blocks = strpos($source, "\n    var _sdAiBlocks = {};\n");
	pg_assert_true($blocks !== false, 'the blocks of the last applied proposal are kept');
	pg_assert_true($from !== false && $to !== false, 'the Assistant\'s bridge has apply() and place()');

	$steps = 'var none = Promise.resolve(0);'
		. substr($source, (int) $blocks, strpos($source, "\n    }\n", (int) $blocks) - $blocks + 7)
		. 'function saveState() { snap(); } function render() { _sdComponentTakeIn(); } function _sdTreeObjects(t) { return t; }'
		. 'function _replaceTreeWithPrefetch(t) { tree = t; render(); }'
		. 'function _swBindAll(l) { return { rest: l, done: none }; } function _sdVarsMoveAll() { return none; } function _sdAiSiteAll() { return none; } function _sdAiPictureAll() { return none; }'
		. 'function createFromPalette(t, x) { return N("block_" + x.componentType, "semantic"); }'
		. 'function _sdWrapForParent(parent, node) { return node; } function _sdPlaceDialogOpener() {}'
		. 'function _sdSharedMarkEdited(x) { var s = _resolveSharedSid(x); if (s) _sharedDirty[s] = true; return s; }'
		. $before
		. 'var bridge = {' . substr($source, (int) $from, $to - $from) . '};'
		. 'bridge.apply(' . $tree . ', null);'
		. 'bridge.place(' . $places . ', {}).then(function (missed) {'
		. ' process.stdout.write(JSON.stringify({ missed: missed, tab: shape(tree), comp: shape(comp), undo: undoStack.length, said: said })); });';

	return designer_component_alone_run($steps, 'root', true);
}

function test_designer_component_alone_assistant_block_lands_in_its_section()
{
	$place = '[{ kind: "block", id: "hero", parent: "sd_50", before: "sd_52" }, { kind: "block", id: "cta", parent: "sd_50", before: "" }]';
	$section = 'N("sd_50", "semantic", [N("sd_51", "content"), N("sd_52", "content")])';
	$r = designer_component_alone_place('N("root", "root", [ref("sd_1", 7), ' . $section . '])', $place);

	if ($r === null) {
		return;
	}

	pg_assert_same('sd_1(sd_2 sd_50(sd_51 block_hero sd_52 block_cta))', $r['comp'], 'inside the new section, before the block it was put before');
	pg_assert_same('root(sd_1)', $r['tab']);
	pg_assert_same(0, $r['missed']);
	pg_assert_same(1, $r['undo'], 'one step of undo for the section and its blocks');

	// The section's own ids are taken in the component: it came in with others.
	$r = designer_component_alone_place('N("root", "root", [ref("sd_1", 7), N("sd_2", "semantic", [N("sd_51", "content")])])',
		'[{ kind: "block", id: "hero", parent: "sd_2", before: "sd_51" }]');
	pg_assert_same('sd_1(sd_2 sd_101(block_hero sd_51))', $r['comp'], 'a section that took a new id on its way in');

	$r = designer_component_alone_place('N("root", "root", [ref("sd_1", 7)])', '[{ kind: "block", id: "hero", parent: "root", before: "sd_1" }]');
	pg_assert_same('sd_1(block_hero sd_2)', $r['comp'], 'a block for the root before the component');

	$r = designer_component_alone_place('N("root", "root", [N("sd_1", "content"), ' . $section . '])', $place, '_design.componentOnly = null;');
	pg_assert_same('root(sd_1 sd_50(sd_51 block_hero sd_52 block_cta))', $r['tab'], 'a page as before');
}
