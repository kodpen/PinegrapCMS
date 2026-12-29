<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Comments widget's "Time" choice in the Visual Page Editor
 * (assets/js/style_designer.src.js): a layout that prints the date through
 * another text is told how to make the choice show (_sdCommentsTimeUnused()).
 * Run under Node; skipped without it.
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

function test_comments_time_choice_says_when_the_layout_does_not_print_it()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function _sdCommentsTimeUnused(');
	$to = ($from === false) ? false : strpos($source, "\n    }\n", $from);
	pg_assert_true($to !== false, 'the editor looks for the text the Time choice fills');
	pg_assert_true(strpos($source, '_sdCommentsDisplaySect(sid, _cfg, cached && cached.tree)') !== false, 'the Display section is given the widget\'s layout');
	if ($to === false || !function_exists('exec')) return;

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);
	if ($status !== 0) return;

	$tree = function ($tokens) {
		$children = array();
		foreach ($tokens as $token) {
			$children[] = array('type' => 'semantic', 'children' => array(array('type' => 'semantic', 'props' => array('_bindings' => array('text' => $token)))));
		}
		return array('type' => 'root', 'children' => $children);
	};
	$cases = array(
		$tree(array('comment_name', '__comment_date')),
		$tree(array('__comment_datetime')),
		$tree(array('__comment_time')),
		$tree(array('__comment_date', '__comment_time')),
		$tree(array('comment_name')),
		null,
	);
	$file = tempnam(sys_get_temp_dir(), 'pgtime');
	file_put_contents($file, substr($source, $from, $to - $from + 7) . "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(_sdCommentsTimeUnused)));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	unlink($file);

	pg_assert_same('[true,true,false,false,false,false]', implode("\n", $out), 'only a layout that prints the date another way');
}
