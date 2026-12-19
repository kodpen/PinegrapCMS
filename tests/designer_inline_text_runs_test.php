<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Inline text written by the page generator: inline neighbours (an imported
 * <strong>Order</strong>: Order Number, split into a strong element and a
 * span) share one line with nothing between them where the second starts
 * with punctuation or either side has its own space, so the page shows no
 * space before the punctuation; two words keep the line break that is
 * their space. An inline element of inline parts is written on one line.
 * Block elements keep their own lines. Both twins: the
 * server's _render_tree_node() and the editor's _sdEmitNode() (in Node;
 * skipped where Node cannot run).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function inline_text_runs_sem($tag, $text = '', $children = array(), $extra = array())
{
	$props = array_merge(array('tag' => $tag, 'cssClass' => ''), $extra);
	if ($text !== '') $props['text'] = $text;
	return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

function inline_text_runs_span($text)
{
	return array('type' => 'content', 'props' => array('contentType' => 'span', 'text' => $text, 'cssClass' => ''), 'children' => array());
}

// The trees of the cases, and what each must come out as; a third entry is
// the editor's, which writes a block's own text on a line of its own.
function inline_text_runs_cases()
{
	return array(
		'imported list item' => array(
			inline_text_runs_sem('li', '', array(inline_text_runs_sem('strong', 'Order'), inline_text_runs_span(': Order Number, Transaction ID'))),
			"<li>\n    <strong>Order</strong><span>: Order Number, Transaction ID</span>\n</li>\n",
		),
		'inline element of inline parts' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_sem('em', '', array(inline_text_runs_sem('b', 'Sale'), inline_text_runs_span(': with'))))),
			"<p>\n    <em><b>Sale</b><span>: with</span></em>\n</p>\n",
		),
		'blocks keep their lines' => array(
			inline_text_runs_sem('li', '', array(inline_text_runs_span('See '), inline_text_runs_sem('strong', 'this'), inline_text_runs_sem('ul', '', array(inline_text_runs_sem('li', 'Item'))))),
			"<li>\n    <span>See </span><strong>this</strong>\n    <ul>\n        <li>Item</li>\n    </ul>\n</li>\n",
			"<li>\n    <span>See </span><strong>this</strong>\n    <ul>\n        <li>\n            Item\n        </li>\n    </ul>\n</li>\n",
		),
		'a link around blocks is not inline' => array(
			inline_text_runs_sem('a', '', array(inline_text_runs_sem('div', 'Card')), array('href' => '/x')),
			"<a href=\"/x\">\n    <div>Card</div>\n</a>\n",
			"<a href=\"/x\">\n    <div>\n        Card\n    </div>\n</a>\n",
		),
		'link label before its icon' => array(
			inline_text_runs_sem('a', 'Next', array(array('type' => 'content', 'props' => array('contentType' => 'icon', 'iconName' => 'bi-arrow-right', 'cssClass' => ''), 'children' => array())), array('href' => '/n', 'textPosition' => 'start')),
			"<a href=\"/n\">Next\n    <i class=\"bi bi-arrow-right\"></i></a>\n",
		),
		'a space of its own joins' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_sem('strong', 'Order'), inline_text_runs_span(' Number'))),
			"<p>\n    <strong>Order</strong><span> Number</span>\n</p>\n",
		),
		'two words keep the space between them' => array(
			inline_text_runs_sem('li', '', array(inline_text_runs_span('Express'), inline_text_runs_span('(60,00)'))),
			"<li>\n    <span>Express</span>\n    <span>(60,00)</span>\n</li>\n",
		),
		'an opening bracket joins the next part' => array(
			inline_text_runs_sem('li', '', array(inline_text_runs_span('No title'), inline_text_runs_span(' ('), inline_text_runs_span('2.4.2 Page Titled, A'), inline_text_runs_span('): 3 pages'))),
			"<li>\n    <span>No title</span><span> (</span><span>2.4.2 Page Titled, A</span><span>): 3 pages</span>\n</li>\n",
		),
		'a space after an opening bracket stays as typed' => array(
			inline_text_runs_sem('li', '', array(inline_text_runs_span('See ( '), inline_text_runs_span('note'), inline_text_runs_span(' )'))),
			"<li>\n    <span>See ( </span><span>note</span><span> )</span>\n</li>\n",
		),
		'opening [ joins the next part' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_span('Say ['), inline_text_runs_span('word'))),
			"<p>\n    <span>Say [</span><span>word</span>\n</p>\n",
		),
		'opening { joins the next part' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_span('Say {'), inline_text_runs_span('word'))),
			"<p>\n    <span>Say {</span><span>word</span>\n</p>\n",
		),
		'opening “ joins the next part' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_span('Say “'), inline_text_runs_span('word'))),
			"<p>\n    <span>Say “</span><span>word</span>\n</p>\n",
		),
		'opening ‘ joins the next part' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_span('Say ‘'), inline_text_runs_span('word'))),
			"<p>\n    <span>Say ‘</span><span>word</span>\n</p>\n",
		),
		'opening « joins the next part' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_span('Say «'), inline_text_runs_span('word'))),
			"<p>\n    <span>Say «</span><span>word</span>\n</p>\n",
		),
		'opening „ joins the next part' => array(
			inline_text_runs_sem('p', '', array(inline_text_runs_span('Say „'), inline_text_runs_span('word'))),
			"<p>\n    <span>Say „</span><span>word</span>\n</p>\n",
		),
	);
}

function test_designer_inline_text_runs_server()
{
	foreach (inline_text_runs_cases() as $name => $case) {
		pg_assert_same($case[1], _render_tree_node($case[0], 0, 0), $name);
	}
}

// _sdEmitNode() and its helpers cut from the editor, with the rest stubbed.
function inline_text_runs_js($trees)
{
	if (!function_exists('exec')) return null;
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return null;

	$source = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = '';
	foreach (array('_sdEmitNode', '_sdIsPhrasing', '_sdInlineJoins', '_sdEmitKidsRuns', '_sdEmitPlaceKids', '_sdCanvasRunGaps') as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, $name . '() is in the editor');
		if ($from === false) return null;
		$to = strpos($source, "\n    function ", $from + 10);
		$cut .= substr($source, $from, $to === false ? null : $to - $from) . "\n";
	}

	$script = "function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\"/g, '&quot;'); }\n"
		. "function _sdUniqueClasses(s) { return String(s).split(/\\s+/).filter(Boolean).join(' '); }\n"
		. "function getNodeExtraClasses() { return ''; } function getNodeExtraStyle() { return ''; }\n"
		. "function _sdNodeExtraAttrs() { return ''; } function _sdNodeStyle() { return ''; } function _sdMailInline() { return ''; }\n"
		. "function _sdIsSentence() { return false; } function _sdCodeBoundProps(n) { return n.props; }\n"
		. "function _sdContentProps(n, P) { return P; } function addGlobalAttrs(h) { return h; }\n"
		. "var _sdPicMarkers = false, _sdRecEdit = { emit: false }, COMPONENTS = {};\n"
		. "var CONTENT = { span: { toHTML: function (p, pad) { return pad + '<span>' + (p.text || '') + '</span>\\n'; } },\n"
		. "  icon: { toHTML: function (p, pad) { return pad + '<i class=\"bi ' + p.iconName + '\"></i>\\n'; } } };\n"
		. $cut
		. 'var trees = ' . json_encode($trees) . ";\n"
		. "var res = trees.map(function (t) { return _sdEmitNode(t, 0, 0); });\n"
		// The code view's records: each node's range is its own markup.
		. "var sink = { ranges: [] }, full = _sdEmitNode(trees[0], 0, 0, sink);\n"
		. "res.push(full === res[0]);\n"
		. "res.push(sink.ranges.map(function (r) { return full.slice(r.from, r.to); }));\n"
		// The canvas's spaces between the children of each tree.
		. "res.push(trees.map(function (t) { return _sdCanvasRunGaps(t.children || []); }));\n"
		. "console.log(JSON.stringify(res));\n";

	$tmp = @tempnam(sys_get_temp_dir(), 'pgitr');
	if ($tmp === false) return null;
	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_designer_inline_text_runs_editor()
{
	$cases = inline_text_runs_cases();
	$got = inline_text_runs_js(array_values(array_map(function ($c) { return $c[0]; }, $cases)));
	if ($got === null) return;
	$i = 0;
	foreach ($cases as $name => $case) {
		pg_assert_same(isset($case[2]) ? $case[2] : $case[1], $got[$i++], $name);
	}
	pg_assert_true($got[$i++], 'the code view writes what the page gets');
	pg_assert_same(array(
		"<li>\n    <strong>Order</strong><span>: Order Number, Transaction ID</span>\n</li>\n",
		'<strong>Order</strong>',
		"<span>: Order Number, Transaction ID</span>\n",
	), $got[$i], 'each record covers its own markup');
}

// The canvas draws each child on its own, with no line break between them:
// it puts a space before a child exactly where the page's line break is one
// (_sdCanvasRunGaps()), so "a word before a bracket" and "(kept)" read with
// their space and "Label: " stays glued to its value.
function test_designer_inline_text_runs_canvas_gaps()
{
	$span = function ($t) { return inline_text_runs_span($t); };
	$trees = array(
		'two words' => array(inline_text_runs_sem('p', '', array($span('a word before a bracket'), $span('(kept)'))), array(false, true)),
		'own spaces join' => array(inline_text_runs_sem('h1', '', array($span('Statement: '), $span('Our Organization'))), array(false, false)),
		'leading space joins' => array(inline_text_runs_sem('p', '', array($span('Order'), $span(' Number'))), array(false, false)),
		'separators' => array(inline_text_runs_sem('li', '', array($span('No language'), $span(' ('), $span('3.1.1, A'), $span('): '), $span('3 pages'))), array(false, false, false, false, false)),
		'a block breaks the run' => array(inline_text_runs_sem('li', '', array($span('See'), inline_text_runs_sem('ul', '', array(inline_text_runs_sem('li', 'Item'))), $span('more'), inline_text_runs_sem('strong', 'this'))), array(false, false, false, true)),
	);
	$got = inline_text_runs_js(array_values(array_map(function ($c) { return $c[0]; }, $trees)));
	if ($got === null) return;
	$gaps = $got[count($got) - 1];
	$i = 0;
	foreach ($trees as $name => $case) {
		pg_assert_same($case[1], $gaps[$i++], $name);
	}
}
