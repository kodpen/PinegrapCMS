<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The designer canvas draws the spaces the page shows between inline
 * neighbours: _sdCanvasRunGaps() says before which child a space goes, from
 * the same rule the page writer joins inline parts by (_sdInlineJoins()).
 * "a word before a bracket" and "(kept)" are kept apart, "Label: " and its
 * value are joined and keep the label's own space; a label or button
 * between spans stands on lines of its own on the page, so a space on each
 * side. The inline element of inline parts is drawn inline (sd-wrap-run),
 * so a space at the edge of its text does not collapse. A one-node redraw
 * of a span inside an em sets the spaces around the em again
 * (_sdCanvasGapSync()); the inline editor and the value it writes back
 * skip the gaps (_sdInlineOwnRun(), _sdInlineEditValue()).
 * Run in Node; skipped where Node cannot run.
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

function canvas_inline_gaps_sem($tag, $text = '', $children = array())
{
	$props = array('tag' => $tag, 'cssClass' => '');
	if ($text !== '') $props['text'] = $text;
	return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

// Each case: the children of one element, and where a space is drawn.
function canvas_inline_gaps_cases()
{
	$s = function ($t) { return canvas_inline_gaps_sem('span', $t); };
	$c = function ($t) { return array('type' => 'content', 'props' => array('contentType' => 'span', 'text' => $t, 'cssClass' => ''), 'children' => array()); };
	$shared = function ($id) { return array('type' => 'shared_ref', 'props' => array('sharedId' => $id), 'children' => array()); };
	return array(
		'words and a bracket keep their space, a label its own' => array(
			array($s('a word before a bracket'), $s('(kept)'), $s('Label: '), $s('value')),
			array(false, true, true, false),
		),
		'statement heading' => array(
			array($s('Accessibility Statement: '), $s('Our Organization')),
			array(false, false),
		),
		'known limitations row' => array(
			array($s('Page language missing'), $s(' ('), $s('3.1.1 Language of Page'), $s(', '), $s('A'), $s('): '), $s('3 pages')),
			array(false, false, false, false, false, false, false),
		),
		'strong, em, link, label and span' => array(
			array(canvas_inline_gaps_sem('strong', 'Order'), $s(': Order Number'), canvas_inline_gaps_sem('em', 'note'),
				canvas_inline_gaps_sem('a', 'link'), canvas_inline_gaps_sem('label', 'Label'), $s('after label')),
			array(false, false, true, true, true, true),
		),
		'a leading space joins' => array(
			array($c('Order'), $c(' Number')),
			array(false, false),
		),
		'span content elements' => array(
			array($c('a word before a bracket'), $c('(kept)'), $c('Label: '), $c('value')),
			array(false, true, true, false),
		),
		'a run starts again after a block' => array(
			array($c('See'), canvas_inline_gaps_sem('ul', '', array(canvas_inline_gaps_sem('li', 'Item'))), $c('more'), canvas_inline_gaps_sem('strong', 'this')),
			array(false, false, false, true),
		),
		'a block ends the run' => array(
			array($s('before'), canvas_inline_gaps_sem('div', 'Block'), $s('after')),
			array(false, false, false),
		),
		'a shared component of an inline element stands in the line' => array(
			array($s('One'), $shared(1), $s('Three')),
			array(false, true, true),
		),
		'one that keeps a block, or is not loaded, ends the run' => array(
			array($s('One'), $shared(2), $s('Three'), $shared(9), $s('Five')),
			array(false, false, false, false, false),
		),
	);
}

function test_designer_canvas_inline_gaps()
{
	if (!function_exists('exec')) return;
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return;

	$source = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = '';
	foreach (array('_sdEmitNode', '_sdIsPhrasing', '_sdInlineJoins', '_sdEmitKidsRuns', '_sdEmitPlaceKids', '_sdInlineTagged', '_sdSharedRunsInline', '_sdCanvasRunGaps', '_sdOwnTextFirst') as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, $name . '() is in the editor');
		if ($from === false) return;
		$to = strpos($source, "\n    function ", $from + 10);
		$cut .= substr($source, $from, $to === false ? strlen($source) : $to - $from) . "\n";
	}
	foreach (array('_sdPhrasingTags', '_SD_INLINE_WRAP_TAGS') as $name) {
		pg_assert_true(preg_match('/\n    var ' . $name . ' = \[[^\]]*\];/', $source, $m) === 1, $name . ' is in the editor');
		$cut .= $m[0] . "\n";
	}
	// The wrapper of an inline element of inline parts is drawn inline.
	pg_assert_true(strpos($source, ".sd-wrap.sd-wrap-inline.sd-wrap-run { display:inline; }") !== false, 'the inline run wrapper rule is in the canvas stylesheet');
	pg_assert_true(strpos($source, "if (node.type === 'semantic' && _sdIsPhrasing(node)) wrapper.classList.add('sd-wrap-run');") !== false, 'an inline element of inline parts gets sd-wrap-run');

	$cases = canvas_inline_gaps_cases();
	$script = "function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdUniqueClasses(s) { return String(s).split(/\\s+/).filter(Boolean).join(' '); }\n"
		. "function getNodeExtraClasses() { return ''; } function getNodeExtraStyle() { return ''; }\n"
		. "function _sdNodeExtraAttrs() { return ''; } function _sdNodeStyle() { return ''; } function _sdMailInline() { return ''; }\n"
		. "function _sdIsSentence() { return false; } function _sdCodeBoundProps(n) { return n.props; }\n"
		. "function _sdContentProps(n, P) { return P; } function addGlobalAttrs(h) { return h; }\n"
		. "var _sharedCache = { 1: { tree: { type: 'root', props: {}, children: [{ type: 'semantic', props: { tag: 'a', text: 'Two' }, children: [] }] } }, 2: { tree: { type: 'semantic', props: { tag: 'div', text: 'Two' }, children: [] } } };\n"
		. "var _sdPicMarkers = false, _sdRecEdit = { emit: false }, COMPONENTS = {};\n"
		. "var CONTENT = { span: { toHTML: function (p, pad) { return pad + '<span>' + (p.text || '') + '</span>\\n'; } } };\n"
		. $cut
		. 'var kids = ' . json_encode(array_values(array_map(function ($c) { return $c[0]; }, $cases))) . ";\n"
		. "console.log(JSON.stringify(kids.map(_sdCanvasRunGaps)));\n";

	$tmp = @tempnam(sys_get_temp_dir(), 'pgcig');
	if ($tmp === false) return;
	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$got = json_decode(implode("\n", $out), true);
	$i = 0;
	foreach ($cases as $name => $case) {
		pg_assert_same($case[1], $got[$i++], $name);
	}
}

// The functions of the editor named, cut from its source; '' when one is missing.
function canvas_inline_gaps_cut($source, $names)
{
	$cut = '';
	foreach ($names as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, $name . '() is in the editor');
		if ($from === false) return '';
		$to = strpos($source, "\n    function ", $from + 10);
		$cut .= substr($source, $from, $to === false ? strlen($source) : $to - $from) . "\n";
	}
	return $cut;
}

function test_designer_canvas_gap_redraw_and_inline_edit()
{
	if (!function_exists('exec')) return;
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return;

	$source = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = canvas_inline_gaps_cut($source, array('_sdEmitNode', '_sdIsPhrasing', '_sdInlineJoins', '_sdEmitKidsRuns',
		'_sdEmitPlaceKids', '_sdInlineTagged', '_sdSharedRunsInline', '_sdCanvasRunGaps', '_sdCanvasGapText', '_sdCanvasIsGap', '_sdCanvasDrawsGaps',
		'_sdOwnTextFirst', '_sdCanvasNodeGaps', '_sdCanvasGapSync', '_sdCanvasGapSet', '_sdInlineOwnRun', '_sdInlineEditValue', '_sdInlinePlainText'));
	if ($cut === '') return;
	foreach (array('_sdPhrasingTags', '_SD_INLINE_WRAP_TAGS', '_SD_RUN_GAP_TYPES') as $name) {
		pg_assert_true(preg_match('/\n    var ' . $name . ' = \[[^\]]*\];/', $source, $m) === 1, $name . ' is in the editor');
		$cut .= $m[0] . "\n";
	}
	pg_assert_true(strpos($source, "var _gaps = _sdCanvasNodeGaps(node);") !== false, 'the canvas draws the gaps _sdCanvasNodeGaps() gives');
	pg_assert_true(strpos($source, "var _own = _sdInlineOwnRun(item.el, _chrome);") !== false, 'the inline edit selects the run _sdInlineOwnRun() finds');

	$harness = <<<'JS'
function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
function _sdUniqueClasses(s) { return String(s).split(/\s+/).filter(Boolean).join(' '); }
function getNodeExtraClasses() { return ''; } function getNodeExtraStyle() { return ''; }
function _sdNodeExtraAttrs() { return ''; } function _sdNodeStyle() { return ''; } function _sdMailInline() { return ''; }
function _sdIsSentence() { return false; } function _sdCodeBoundProps(n) { return n.props; }
function _sdContentProps(n, P) { return P; } function addGlobalAttrs(h) { return h; }
var _sdPicMarkers = false, _sdRecEdit = { emit: false }, COMPONENTS = {};
var CONTENT = { span: { toHTML: function (p, pad) { return pad + '<span>' + (p.text || '') + '</span>\n'; } } };
// A small DOM: text nodes and elements, siblings read from the parent.
var doc = { createTextNode: function (t) { return new T(t); } };
function T(t) { this.nodeType = 3; this.data = t; this.parentNode = null; this.ownerDocument = doc; }
function E(attrs, kids) { this.nodeType = 1; this.attrs = attrs || {}; this.childNodes = []; this.parentNode = null; this.ownerDocument = doc; var self = this; (kids || []).forEach(function (k) { self.appendChild(k); }); }
[T, E].forEach(function (C) {
    Object.defineProperty(C.prototype, 'previousSibling', { get: function () { var s = this.parentNode && this.parentNode.childNodes; var i = s ? s.indexOf(this) : -1; return i > 0 ? s[i - 1] : null; } });
    Object.defineProperty(C.prototype, 'nextSibling', { get: function () { var s = this.parentNode && this.parentNode.childNodes; var i = s ? s.indexOf(this) : -1; return i >= 0 && i < s.length - 1 ? s[i + 1] : null; } });
});
Object.defineProperty(T.prototype, 'textContent', { get: function () { return this.data; } });
T.prototype.cloneNode = function () { return new T(this.data); };
Object.defineProperty(E.prototype, 'textContent', { get: function () { return this.childNodes.map(function (k) { return k.textContent; }).join(''); } });
Object.defineProperty(E.prototype, 'innerHTML', { get: function () { return this.childNodes.map(function (k) { return k.nodeType === 3 ? k.data : '<x>' + k.textContent + '</x>'; }).join(''); } });
E.prototype.appendChild = function (k) { if (k.parentNode) k.parentNode.removeChild(k); k.parentNode = this; this.childNodes.push(k); return k; };
E.prototype.insertBefore = function (k, ref) { if (k.parentNode) k.parentNode.removeChild(k); k.parentNode = this; this.childNodes.splice(this.childNodes.indexOf(ref), 0, k); return k; };
E.prototype.removeChild = function (k) { this.childNodes.splice(this.childNodes.indexOf(k), 1); k.parentNode = null; return k; };
E.prototype.getAttribute = function (a) { return a in this.attrs ? this.attrs[a] : null; };
E.prototype.querySelector = function () { return null; };
E.prototype.cloneNode = function () { return new E(Object.assign({}, this.attrs), this.childNodes.map(function (k) { return k.cloneNode(true); })); };
function _sdInlineChrome(el) { return el.childNodes.filter(function (k) { return k.nodeType === 1 && k.getAttribute('data-sd-id') !== null; }); }
function _sdTextInnerUnmark() {}

var _id = 0;
function sem(tag, text, kids) { var p = { tag: tag, cssClass: '' }; if (text) p.text = text; return { _id: 'n' + (++_id), type: 'semantic', props: p, children: kids || [] }; }
var tree = null;
function findParent(node, root) { var f = null; (function walk(n) { (n.children || []).forEach(function (c) { if (c === node) f = n; walk(c); }); })(root); return f; }
var wraps = {};
function _sdCanvasWrapsOf(n) { return wraps[n._id] ? [wraps[n._id]] : []; }
// Draws a tree the way buildNodeEl() places children, gaps and own text:
// the text before the children, a link's or button's label (its virtual
// text) after them unless textPosition is 'start'.
function draw(n) {
    var el = new E({ 'data-sd-id': n._id });
    wraps[n._id] = el;
    var gaps = _sdCanvasNodeGaps(n);
    var first = _sdOwnTextFirst(n);
    if (n.props.text && first) el.appendChild(doc.createTextNode(n.props.text));
    n.children.forEach(function (c, i) { if (gaps[i]) el.appendChild(_sdCanvasGapText(doc)); el.appendChild(draw(c)); });
    if (n.props.text && !first) {
        if (gaps[n.children.length]) el.appendChild(_sdCanvasGapText(doc));
        el.appendChild(new E({ 'data-sd-virtual': '1' }, [doc.createTextNode(n.props.text)]));
    }
    return el;
}
// A one-node redraw: the node's wrapper is drawn again in place.
function redraw(n) { var old = wraps[n._id]; var p = old.parentNode; var el = draw(n); p.insertBefore(el, old); p.removeChild(old); _sdCanvasGapSync(el, n); }
var res = {};

// #16798: a span inside an em, edited from ": with" to "with" and back.
var inner = sem('span', ': with'), em = sem('em', '', [inner]);
tree = sem('div', '', [sem('p', '', [sem('span', 'Order'), em])]);
var root = new E({}, [draw(tree)]);
var p = tree.children[0];
res.before = wraps[p._id].textContent;
inner.props.text = 'with'; redraw(inner);
res.nested = wraps[p._id].textContent;
inner.props.text = ': with'; redraw(inner);
res.back = wraps[p._id].textContent;
// Two inline levels: strong > em > span, then a span "tail".
var deep = sem('span', 'end '), em2 = sem('em', '', [deep]), strong = sem('strong', '', [em2]);
tree = sem('div', '', [sem('p', '', [sem('span', 'Start'), strong, sem('span', 'tail')])]);
root = new E({}, [draw(tree)]);
p = tree.children[0];
res.deepBefore = wraps[p._id].textContent;
deep.props.text = 'end'; redraw(deep);
res.deepAfter = wraps[p._id].textContent;
res.deepFull = draw(tree).textContent;
res.pre = draw(sem('pre', '', [sem('span', 'A'), sem('span', 'B')])).textContent;
// #16814: an em with its own text and a child is read text first, so
// ": with" joins "Order"; a redraw of its child keeps that.
var emKid = sem('span', 'now'), emOwn = sem('em', ': with', [emKid]);
tree = sem('div', '', [sem('p', '', [sem('span', 'Order'), emOwn])]);
root = new E({}, [draw(tree)]);
p = tree.children[0];
res.ownBefore = wraps[p._id].textContent;
emKid.props.text = 'later'; redraw(emKid);
res.ownAfter = wraps[p._id].textContent;
res.ownFull = draw(tree).textContent;
// A link with its label last: the space before the label goes when the
// child's text ends with one.
var linkKid = sem('span', 'Go'), link = sem('a', 'Label', [linkKid]);
tree = sem('div', '', [sem('p', '', [link])]);
root = new E({}, [draw(tree)]);
res.linkBefore = wraps[link._id].textContent;
linkKid.props.text = 'Go '; redraw(linkKid);
res.linkAfter = wraps[link._id].textContent;
res.linkFull = draw(link).textContent;

// #16799: the inline edit's run and value skip the gaps.
var para = draw(sem('p', 'tail', [sem('span', 'A'), sem('span', 'B')]));
var run = _sdInlineOwnRun(para, _sdInlineChrome(para));
res.run = run ? [run.start.data, run.end.data] : null;
res.value = _sdInlineEditValue(para, false, false);
run.start.data = 'Z';
res.edited = _sdInlineEditValue(para, false, false);
res.markup = _sdInlineEditValue(para, false, true);
res.untouched = para.childNodes.filter(_sdCanvasIsGap).length;
// A gap typed into is the operator's text.
para.childNodes.filter(_sdCanvasIsGap)[0].data = ' Q';
res.typedInGap = _sdInlineEditValue(para, false, false);
var bare = draw(sem('p', '', [sem('span', 'A'), sem('span', 'B')]));
res.noOwn = _sdInlineOwnRun(bare, _sdInlineChrome(bare));
console.log(JSON.stringify(res));
JS;

	$tmp = @tempnam(sys_get_temp_dir(), 'pgcig');
	if ($tmp === false) return;
	file_put_contents($tmp, $cut . $harness);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$got = json_decode(implode("\n", $out), true);
	if (!is_array($got)) return;

	pg_assert_same('Order: with', $got['before'], 'the joined label and em read as on the site');
	pg_assert_same('Order with', $got['nested'], 'a redraw of the span inside the em draws the space before the em');
	pg_assert_same('Order: with', $got['back'], 'and takes it away again when the text starts with a colon');
	pg_assert_same('Start end tail', $got['deepBefore'], 'two inline levels drawn whole');
	pg_assert_same('Start end tail', $got['deepAfter'], 'a redraw two inline levels down sets the space after the strong');
	pg_assert_same($got['deepFull'], $got['deepAfter'], 'the one-node redraw reads as a full redraw');

	pg_assert_same('AB', $got['pre'], 'pre is written with nothing between its parts, so no gap is drawn');
	pg_assert_same('Order: with now', $got['ownBefore'], 'an em is read own text first: ": with" joins the span before it');
	pg_assert_same('Order: with later', $got['ownAfter'], 'a redraw of the em\'s child keeps the join');
	pg_assert_same($got['ownFull'], $got['ownAfter'], 'and reads as a full redraw');
	pg_assert_same('Go Label', $got['linkBefore'], 'a link\'s label written last gets the space the page writes before it');
	pg_assert_same('Go Label', $got['linkAfter'], 'a child ending with a space joins the label, with no second space');
	pg_assert_same($got['linkFull'], $got['linkAfter'], 'the label\'s space after a redraw reads as a full redraw');

	pg_assert_same(array('tail', 'tail'), $got['run'], 'the inline edit selects the element\'s own text, not a gap');
	pg_assert_same('tail', $got['value'], 'the value read back leaves the gaps out');
	pg_assert_same('Z', $got['edited'], 'typing replaces the own text: "Z", never "Ztail"');
	pg_assert_same('Z', $got['markup'], 'the markup reading leaves the gaps out too');
	pg_assert_same(2, $got['untouched'], 'reading the value leaves the canvas gaps in place: after the own text and between the spans');
	pg_assert_same('Z Q', $got['typedInGap'], 'a gap typed into is read as text');
	pg_assert_same(null, $got['noOwn'], 'with no own text the edit opens with a caret');
}
