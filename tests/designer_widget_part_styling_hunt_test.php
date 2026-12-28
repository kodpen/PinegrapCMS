<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for selecting and styling the parts of a system widget in the
 * visual editor: a click on a label's words selects and never duplicates.
 *
 * The functions are cut out of assets/js/style_designer.src.js and run
 * under Node; on a machine without Node those tests are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The text of the editor's script from $from up to the closing line of the
// function or list it opens.
function _test_part_style_cut($from, $end = "\n    }\n")
{
	static $js = null;
	if ($js === null) {
		$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	}
	$at = strpos($js, $from);
	pg_assert_true($at !== false, 'the editor has ' . trim($from));
	if ($at === false) {
		return '';
	}
	$to = strpos($js, $end, $at);
	return substr($js, $at, $to - $at + strlen($end));
}

// $script's printed JSON, decoded; null without Node.
function _test_part_style_node($script)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgps');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 5)));
	return json_decode(implode("\n", $out), true);
}

// A label without `for` activates the first control inside it: on the
// canvas the "Duplicate" button of a wrapped child's toolbar.
function test_designer_widget_part_label_click_does_not_reach_the_toolbar()
{
	$got = _test_part_style_node(
		_test_part_style_cut('    var _SD_CHOOSER_INPUTS = {', ";\n")
		. _test_part_style_cut('    function _sdLabelOpensChooser(')
		. _test_part_style_cut('    var _SD_LABEL_CONTROLS = ', ";\n")
		. _test_part_style_cut('    function _sdLabelClickKeep(')
		. <<<'JS'
function el(tag, type, inTb) {
	return { tagName: tag, type: type || '', clicks: 0, click: function () { this.clicks++; }, contains: function (x) { return x === this; },
		closest: function (s) { return inTb && (s === '.sd-tb' || (s === '.sd-tb button' && tag === 'BUTTON')) ? {} : null; } };
}
function run(controls, target) {
	var label = { control: controls[0] || null, querySelectorAll: function () { return controls; } };
	var e = { target: target || el('SPAN'), stopped: false, preventDefault: function () { this.stopped = true; } };
	_sdLabelClickKeep(label, e);
	return [e.stopped].concat(controls.map(function (c) { return c.clicks; }));
}
var tb = function () { return el('BUTTON', 'button', true); };
var box = el('INPUT', 'checkbox'), t = tb();
console.log(JSON.stringify({
	words: run([tb(), tb()]),
	checkbox: run([tb(), el('INPUT', 'checkbox')]),
	date: run([tb(), el('INPUT', 'date')]),
	itself: run([tb(), box], box),
	button: run([t], t),
	grip: run([tb(), el('INPUT', 'checkbox')], el('SPAN', '', true)),
	plain: run([el('INPUT', 'checkbox')]),
	none: run([])
}));
JS
	);
	if ($got === null) {
		return;
	}
	pg_assert_same(array(true, 0, 0), $got['words'], 'words of a label without a control of its own: no toolbar button is pressed');
	pg_assert_same(array(true, 0, 1), $got['checkbox'], 'the click goes on to the label\'s own checkbox');
	pg_assert_same(array(true, 0, 0), $got['date'], 'a date input\'s chooser stays closed');
	pg_assert_same(array(false, 0, 0), $got['itself'], 'a click on the control itself keeps its own action');
	pg_assert_same(array(false, 0), $got['button'], 'a click on the toolbar\'s button is that button\'s');
	pg_assert_same(array(true, 0, 0), $got['grip'], 'the toolbar\'s grip presses nothing');
	pg_assert_same(array(false, 0), $got['plain'], 'a label with no toolbar inside is the browser\'s');
	pg_assert_same(array(false), $got['none'], 'a label with nothing inside is the browser\'s');
	pg_assert_true(strpos(_test_part_style_cut("canvasDoc.addEventListener('click', function(e) {", "}, true);"), '_sdLabelClickKeep(_cLab, e);') !== false, 'every click of the canvas passes it first');
}

// A click on the words inside a <label> goes on up to the browser, so it
// also reaches the wrapper of the widget around it, whose own click chose
// the whole widget instead of the clicked part.
function test_designer_widget_part_click_in_a_label_keeps_the_part()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($js, '// ── Plain click: clear multi-select, single-select ──');
	pg_assert_true($at !== false, 'the element\'s own click handler is found');
	pg_assert_contains('e._sdPicked = true;', substr($js, $at, 600), 'the element\'s click says that it chose');
	$body = _test_part_style_cut('    function buildSharedRefEl(');
	$click = substr($body, (int) strrpos($body, "wrapper.addEventListener('click'"));
	$guard = strpos($click, 'if (e._sdPicked) return;');
	$choice = strpos($click, 'selectedNode = node;');
	pg_assert_true($guard !== false && $choice !== false && $guard < $choice, 'the widget\'s wrapper leaves that choice alone');
}

// The editor opens a dropdown itself and stops the click on the canvas
// window, before any element's own handler: the picture and the name in the
// toggle, and a toggle that is a link, are chosen there.
function test_designer_widget_part_in_a_dropdown_toggle_is_chosen()
{
	$guard = _test_part_style_cut("_cvWin.addEventListener('click', function (e) {", "}, true);");
	pg_assert_contains('_sdDdPick(e);', $guard, 'the click that opens the menu also chooses');
	$got = _test_part_style_node(
		_test_part_style_cut('        function _sdDdPick(e) {', "\n        }\n")
		. <<<'JS'
var selectedNode, selectedNodes, drawn;
var nodes = { name: { type: 'semantic', props: {} }, lock: { type: 'semantic', props: { _locked: true } }, top: { type: 'root', props: {} } };
function _sdFindNodeForEl(id) { return nodes[id] || null; }
function expandAncestorsAnywhere() {}
function renderSelectionOnly() { drawn++; }
function run(id, extra) {
	selectedNode = null; selectedNodes = [1, 2]; drawn = 0;
	_sdDdPick(Object.assign({ target: { closest: function () { return id ? { getAttribute: function () { return id; } } : null; } } }, extra));
	return [selectedNode === nodes[id] && !!id, selectedNodes.length, drawn];
}
console.log(JSON.stringify([run('name'), run('lock'), run('top'), run(''), run('name', { ctrlKey: true })]));
JS
	);
	if ($got === null) {
		return;
	}
	$left = array(false, 2, 0);
	pg_assert_same(array(array(true, 0, 1), $left, $left, $left, $left), $got, 'the clicked part alone is chosen; a locked part, the root and a click with Ctrl change nothing');
}

// A loop area is its records alone, and the server puts its own markup in the
// place of a Breadcrumb and an Applied Offers element: a style set on one
// showed on the canvas and never on the site.
function test_designer_widget_part_without_a_box_takes_no_style()
{
	$got = _test_part_style_node(_test_part_style_cut('    function _sdNoOwnBox(node) {') . <<<'JS'
console.log(JSON.stringify([
	{ type: 'loop_area', props: {} }, { type: 'recipient_loop_area', props: {} },
	{ type: 'content', props: { contentType: 'breadcrumb' } }, { type: 'content', props: { contentType: 'applied_offers' } },
	{ type: 'content', props: { contentType: 'messages' } }, { type: 'content', props: { contentType: 'heading' } },
	{ type: 'semantic', props: {} }, null
].map(_sdNoOwnBox)));
JS
	);
	if ($got !== null) {
		pg_assert_same(array(true, true, true, true, false, false, false, false), $got, 'the elements the site prints no box for');
	}
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('if (!_sdNoOwnBox(node) && !_sdLookInMarkup(node)) _sdApplyNodeAttrs(innerEl, node);', $js, 'the canvas draws no look on them');
	pg_assert_contains('(_sdNoOwnBoxNote(selectedNode) || rowCss(selectedNode))', $js, 'the panel of one element says so in the place of the settings');
	pg_assert_contains('noBox ? _sdNoOwnBoxNote(noBox) : textHtml + rowCss(proxy)', $js, 'so does the panel of several');
	// What it rests on: the site's side writes nothing of the element.
	$look = array('cssClass' => 'my-look', 'inlineStyle' => 'color:red', 'id' => 'mine');
	foreach (array('breadcrumb', 'applied_offers') as $type) {
		$html = _render_tree_node(array('type' => 'content', 'props' => $look + array('contentType' => $type), 'children' => array()), 0);
		pg_assert_same(0, preg_match('/my-look|color:red|mine/', $html), $type . ' prints none of its look');
	}
}

// The style of a Messages element reaches the visitor's box, after the look's.
function test_designer_widget_part_messages_box_takes_its_style()
{
	$plain = pg_messages_alert_html('error', '<p>a</p>', array('look' => '', 'dismiss' => true));
	pg_assert_false(strpos($plain, 'style='), 'no style, no attribute');
	pg_assert_same($plain, pg_messages_alert_html('error', '<p>a</p>', array('look' => '', 'dismiss' => true, 'style' => '')), 'an empty style changes nothing');
	pg_assert_contains(' style="color:red;font-family:&quot;A&quot;"', pg_messages_alert_html('error', '', array('style' => 'color:red;font-family:"A"')), 'escaped once');
	$solid = pg_messages_alert_html('notice', '', array('look' => 'solid', 'dismiss' => true, 'style' => 'color:red'));
	pg_assert_same(1, substr_count($solid, 'style='), 'one style attribute');
	pg_assert_contains('--bs-link-hover-color-rgb:255,255,255;color:red"', $solid, 'the element\'s own after the look\'s');

	$kept = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('software' => array('liveforms' => array('hunt' => array(0 => array('notices' => array('Saved'))))));
	$html = _render_tree_node(array('type' => 'content', 'props' => array(
		'contentType' => 'messages', 'formName' => 'hunt', 'inlineStyle' => 'color: red;', 'width' => '50%',
		'_attrs' => array(array('name' => 'style', 'value' => 'letter-spacing:2px')),
	), 'children' => array()), 0);
	if ($kept === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $kept;
	}
	pg_assert_contains(' style="color: red;width:50%;letter-spacing:2px" role="alert"', $html, 'the page writes the element\'s style on the box');
}

// The style of a Variant Attribute element reaches the box of every
// attribute; the canvas draws it there too, once.
function test_designer_widget_part_variant_attribute_takes_its_style()
{
	$vattrs = array(4 => array('label' => 'Color', 'options' => array(3 => 'Oak')), 5 => array('label' => 'Size', 'options' => array(6 => 'S')));
	foreach (array('select', 'radio', 'button_group') as $style) {
		$marker = _render_tree_node(array('type' => 'content', 'props' => array(
			'contentType' => 'variant_attr', 'renderStyle' => $style, 'cssClass' => 'my-look', 'inlineStyle' => 'color:red', 'fontFamily' => 'IBM Plex Mono',
		), 'children' => array()), 0);
		$html = _civ_expand_variant_attr_markers($marker, $vattrs);
		pg_assert_same(2, preg_match_all('/<div class="pg-civ-variant-attr-wrap my-look" data-pg-civ-attr-wrap="\d" style="font-family:&#0?39;IBM Plex Mono&#0?39;,sans-serif;color:red">/', $html), $style . ': ' . $html);
	}
	$bare = _render_tree_node(array('type' => 'content', 'props' => array('contentType' => 'variant_attr'), 'children' => array()), 0);
	pg_assert_false(strpos(_civ_expand_variant_attr_markers($bare, $vattrs), ' style="'), 'no style, no attribute');

	$body = _test_part_style_cut('    function _sdVariantAttrHtml(');
	pg_assert_contains("esc(_sdSitePath(cfg.style))", $body, 'the canvas writes it on the same box');
}

// Shift+Click looked for the two elements' parent in the page's own tree, so
// inside a widget it took the two ends and left out what lies between.
function test_designer_widget_part_shift_click_takes_the_range()
{
	$got = _test_part_style_node(
		_test_part_style_cut('    function findParent(node, root) {')
		. _test_part_style_cut('    function _findParentInShared(node) {')
		. _test_part_style_cut('    function _sdAnyParent(')
		. 'function _parentIndexFor() { return null; } function renderSelectionOnly() {} function renderProperties() {}'
		. 'function click(e, node) {' . _test_part_style_cut('            if (e.shiftKey && selectedNode && selectedNode !== node) {', "\n            }\n") . '}'
		. <<<'JS'
function el(id, kids) { return { _id: id, type: 'semantic', props: {}, children: kids || [] }; }
var a = el('a'), b = el('b'), c = el('c'), d = el('d'), inner = el('in', [d]);
var x = el('x'), y = el('y'), z = el('z');
var tree = el('page', [x, y, z]), _sharedCache = { 7: { tree: el('root', [el('box', [a, b, c, inner])]) } };
var selectedNode, selectedNodes;
function run(from, to) {
	selectedNode = from; selectedNodes = [];
	click({ shiftKey: true, stopPropagation: function () {} }, to);
	return selectedNodes.map(function (n) { return n._id; }).join('');
}
console.log(JSON.stringify([run(a, c), run(c, a), run(x, z), run(a, d), run(x, a)]));
JS
	);
	if ($got !== null) {
		pg_assert_same(array('abc', 'abc', 'xyz', 'ad', 'xa'), $got, 'siblings give the range in a widget as on the page; others the two clicked');
	}
}

// The table settings looked for the cell's row and the table's wrapper in the
// page's own tree: in a widget's table Merge stayed off, Split and Responsive
// changed nothing and a new column always came last.
function test_designer_widget_part_table_settings_work_in_a_widget()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
	$helpers = '';
	foreach (array('_sdParentNode', '_sdNodeBeside', '_sdOwnerDirty') as $name) {
		if (strpos($source, '    function ' . $name . '(') !== false) {
			$helpers .= _test_part_style_cut('    function ' . $name . '(');
		}
	}
	foreach (array('findParent(node, root)', '_findParentInShared(node)', '_sdAnyParent(node)', '_nodeInTree(', '_resolveSharedSid(node)',
		'findNodeById(', 'wrapNode(', 'unwrapNode(', '_cellAttr(', 'canMergeCells(', 'mergeCells(', 'splitCell(', 'getEnclosingCells(', 'addCompositeChild(') as $name) {
		$helpers .= _test_part_style_cut('    function ' . $name);
	}
	$got = _test_part_style_node($helpers . <<<'JS'
function _parentIndexFor() { return null; }
function render() {} function renderProperties() {} function saveState() {} function updateCtxBar() {}
function expandAncestors() {} function expandAncestorsAnywhere() {} function _sdT(s) { return s; }
var made = 0;
function createNode(type, props, kids) { return { _id: 'n' + (++made), type: type, props: props, children: kids || [] }; }
function tag(id, t, kids) { return { _id: id, type: 'semantic', props: { tag: t }, children: kids || [] }; }
function table() { return tag('t', 'table', [
	tag('r1', 'tr', [tag('a', 'td'), tag('b', 'td'), tag('c', 'td')]),
	tag('r2', 'tr', [tag('d', 'td'), tag('e', 'td'), tag('f', 'td')])]); }
function activeTree() { return mode ? _sharedCache[7].tree : tree; }
var mode, tree, _sharedCache, _sharedDirty, selectedNode, selectedNodes;
function run(inWidget) {
	mode = inWidget; made = 0; _sharedDirty = {}; selectedNodes = [];
	var t = table(), root = tag('root', 'div', [t]);
	tree = inWidget ? tag('page', 'div') : root;
	_sharedCache = inWidget ? { 7: { tree: root } } : {};
	var row = t.children[0], ids = function () { return row.children.map(function (c) { return c._id; }).join(''); };
	var out = [canMergeCells([row.children[0], row.children[1]]).dir, canMergeCells([row.children[0], t.children[1].children[0]]).dir];
	mergeCells([row.children[0], row.children[1]]);
	out.push(ids(), JSON.stringify(row.children[0].props._attrs));
	splitCell(row.children[0]);
	out.push(ids(), row.children[0].props._attrs.length);
	selectedNode = row.children[0];
	addCompositeChild(t, 'table-col');
	out.push(row.children.length, row.children[1].props.customName);
	wrapNode(t, 'div', 'table-responsive');
	out.push(root.children[0].props.cssClass);
	unwrapNode(root.children[0]);
	out.push(root.children[0]._id);
	return [out, Object.keys(_sharedDirty).join()];
}
console.log(JSON.stringify([run(false), run(true)]));
JS
	);
	if ($got !== null) {
		pg_assert_same(array('col', 'row', 'ac', '[{"name":"colspan","value":"2"}]', 'an1c', 0, 4, 'Cell', 'table-responsive', 't'), $got[0][0], 'on the page');
		pg_assert_same($got[0][0], $got[1][0], 'in a widget the same');
		pg_assert_same('7', $got[1][1], 'the widget is saved');
	}
}
