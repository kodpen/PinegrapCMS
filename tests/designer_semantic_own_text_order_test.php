<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A semantic element that has text of its own and children too is written
 * with its text before the children ("tail A B"), except a link or button
 * with its label last, which writes it after them. The page writer
 * (_render_tree_node()) is what sites serve, so it is pinned here byte for
 * byte; the editor's HTML (_sdEmitNode()) and the spaces the canvas draws
 * beside the text (_sdCanvasNodeGaps()) follow it. The canvas part runs in
 * Node and is skipped where Node cannot run.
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

function own_text_order_sem($tag, $text = '', $children = array(), $extra = array())
{
	$props = array_merge(array('tag' => $tag, 'cssClass' => ''), $extra);
	if ($text !== '') $props['text'] = $text;
	return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

// Each case: a tree, the page writer's output, and the words a visitor reads.
function own_text_order_cases()
{
	$s = function ($t) { return own_text_order_sem('span', $t); };
	return array(
		'block p' => array(
			own_text_order_sem('p', 'tail', array($s('A'), $s('B'))),
			"<p>tail\n    <span>A</span>\n    <span>B</span>\n</p>\n",
			'tail A B',
		),
		'inline em with text and a child' => array(
			own_text_order_sem('em', 'Sale', array(own_text_order_sem('strong', 'now'))),
			"<em>Sale\n    <strong>now</strong></em>\n",
			'Sale now',
		),
		'inline em whose text ends with a space joins' => array(
			own_text_order_sem('em', 'Sale ', array(own_text_order_sem('strong', 'now'))),
			"<em>Sale <strong>now</strong></em>\n",
			'Sale now',
		),
		'link with its label last' => array(
			own_text_order_sem('a', 'Label', array($s('Go')), array('href' => '/x')),
			"<a href=\"/x\"><span>Go</span>\n    Label</a>\n",
			'Go Label',
		),
		'link with its label first' => array(
			own_text_order_sem('a', 'Label', array($s('Go')), array('href' => '/x', 'textPosition' => 'start')),
			"<a href=\"/x\">Label\n    <span>Go</span></a>\n",
			'Label Go',
		),
		'button with its label last' => array(
			own_text_order_sem('button', 'Send', array($s('Go'))),
			"<button>\n    <span>Go</span>\n    Send\n</button>\n",
			'Go Send',
		),
	);
}

function own_text_order_words($html)
{
	return trim(preg_replace('/\s+/', ' ', strip_tags($html)));
}

function test_designer_semantic_own_text_order_page_writer()
{
	foreach (own_text_order_cases() as $name => $case) {
		$html = _render_tree_node($case[0], 0, 0);
		pg_assert_same($case[1], $html, $name . ': the page writes it as sites serve it');
		pg_assert_same($case[2], own_text_order_words($html), $name . ': the visitor reads');
	}
}

function test_designer_semantic_own_text_order_editor()
{
	if (!function_exists('exec')) return;
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return;

	$source = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = '';
	foreach (array('_sdEmitNode', '_sdIsPhrasing', '_sdInlineJoins', '_sdEmitKidsRuns', '_sdEmitPlaceKids', '_sdInlineTagged', '_sdSharedRunsInline', '_sdCanvasRunGaps',
		'_sdCanvasDrawsGaps', '_sdOwnTextFirst', '_sdCanvasNodeGaps') as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, $name . '() is in the editor');
		if ($from === false) return;
		$to = strpos($source, "\n    function ", $from + 10);
		$cut .= substr($source, $from, $to === false ? strlen($source) : $to - $from) . "\n";
	}
	foreach (array('_sdPhrasingTags', '_SD_INLINE_WRAP_TAGS', '_SD_RUN_GAP_TYPES') as $name) {
		pg_assert_true(preg_match('/\n    var ' . $name . ' = \[[^\]]*\];/', $source, $m) === 1, $name . ' is in the editor');
		$cut .= $m[0] . "\n";
	}
	// The canvas draws the own text before the children, and its spaces
	// from _sdCanvasNodeGaps(); a label last gets the space before it.
	$own = strpos($source, '_sdCanvasOwnText(doc, node, innerEl);');
	$kids = strpos($source, 'var _gaps = _sdCanvasNodeGaps(node);');
	pg_assert_true($own !== false && $kids !== false && $own < $kids, 'the canvas draws a semantic element\'s own text before its children');
	pg_assert_true(strpos($source, 'if (_gaps && _gaps[node.children.length]) innerEl.appendChild(_sdCanvasGapText(doc));') !== false, 'the canvas draws the space before a label written last');
	// An inline edit of an element with no own text puts the caret where
	// the page writes that text.
	pg_assert_true(strpos($source, "range.setStart(item.el, (node.type === 'content' || (node.type === 'semantic' && _sdOwnTextFirst(node))) ? 0 : item.el.childNodes.length);") !== false, 'the inline edit\'s caret goes where the own text is written');

	$cases = own_text_order_cases();
	$trees = array_values(array_map(function ($c) { return $c[0]; }, $cases));
	$script = "function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdUniqueClasses(s) { return String(s).split(/\\s+/).filter(Boolean).join(' '); }\n"
		. "function getNodeExtraClasses() { return ''; } function getNodeExtraStyle() { return ''; }\n"
		. "function _sdNodeExtraAttrs() { return ''; } function _sdNodeStyle() { return ''; } function _sdMailInline() { return ''; }\n"
		. "function _sdIsSentence() { return false; } function _sdCodeBoundProps(n) { return n.props; }\n"
		. "function _sdContentProps(n, P) { return P; } function addGlobalAttrs(h) { return h; }\n"
		. "var _sdPicMarkers = false, _sdRecEdit = { emit: false }, COMPONENTS = {};\n"
		. $cut
		. 'var trees = ' . json_encode($trees) . ";\n"
		. "console.log(JSON.stringify(trees.map(function (t) { return { html: _sdEmitNode(t, 0, 0, null), gaps: _sdCanvasNodeGaps(t) }; })));\n";

	$tmp = @tempnam(sys_get_temp_dir(), 'pgsot');
	if ($tmp === false) return;
	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	$got = json_decode(implode("\n", $out), true);
	if (!is_array($got)) return;

	// The spaces the canvas draws: entry i before child i, the last entry
	// before a label written after the children.
	$gaps = array(
		'block p' => array(true, true),
		'inline em with text and a child' => array(true),
		'inline em whose text ends with a space joins' => array(false),
		'link with its label last' => array(false, true),
		'link with its label first' => array(true),
		'button with its label last' => array(false, true),
	);
	$i = 0;
	foreach ($cases as $name => $case) {
		$g = $got[$i++];
		pg_assert_same($case[2], own_text_order_words($g['html']), $name . ': the editor\'s HTML reads as the page');
		pg_assert_same($gaps[$name], $g['gaps'], $name . ': the canvas draws the page\'s spaces');
	}
	// An inline phrasing element is written on one line in both writers.
	pg_assert_same($cases['inline em with text and a child'][1], $got[1]['html'], 'the editor writes the inline em as the page does');
	pg_assert_same($cases['link with its label first'][1], $got[4]['html'], 'the editor writes a label-first link as the page does');
}
