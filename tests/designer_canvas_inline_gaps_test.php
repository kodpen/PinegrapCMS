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
 * so a space at the edge of its text does not collapse. Run in Node;
 * skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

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
	);
}

function test_designer_canvas_inline_gaps()
{
	if (!function_exists('exec')) return;
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return;

	$source = (string)file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$cut = '';
	foreach (array('_sdEmitNode', '_sdIsPhrasing', '_sdInlineJoins', '_sdEmitKidsRuns', '_sdEmitPlaceKids', '_sdCanvasRunGaps') as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, $name . '() is in the editor');
		if ($from === false) return;
		$to = strpos($source, "\n    function ", $from + 10);
		$cut .= substr($source, $from, $to === false ? null : $to - $from) . "\n";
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
