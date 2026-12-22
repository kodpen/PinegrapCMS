<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > SEO > Search engines: Block All Search Engines reads the
 * robots.txt text as the row's line does (pg_robots_catch_all_closed()), so
 * it never says the rule is already there while the site is still open.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_crawlers.php');

// The button's reading of the text, as the pane prints it: the function is
// written inside a single-quoted PHP string, so its escapes are undone.
function settings_seo_robots_block_test_js()
{
	$pane = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/seo.php');
	$start = strpos($pane, 'function pgRobotsCatchAllClosed(');

	if ($start === false) {
		return '';
	}

	$end = strpos($pane, "\n        }\n", $start);

	if ($end === false) {
		return '';
	}

	return strtr(substr($pane, $start, $end - $start + 10), array('\\\\' => '\\', "\\'" => "'"));
}

function test_settings_seo_block_button_reads_robots_as_the_row_does()
{
	$js = settings_seo_robots_block_test_js();
	pg_assert_true($js !== '', 'the button reads the text through pgRobotsCatchAllClosed()');

	$cases = array(
		"User-agent: *\nDisallow: /",
		"user-agent: *\n# closed\ndisallow: /   # all of it",
		"User-agent: *\nDisallow: /admin\n\nUser-agent: GPTBot\nDisallow: /",
		"User-agent: *\nAllow: /\nUser-agent: Bingbot\nDisallow: /",
		"User-agent: Googlebot\nUser-agent: *\nDisallow: /",
		"# User-agent: *\n# Disallow: /",
		"User-agent: *\nDisallow: /private/",
		'',
	);

	$expected = array();

	foreach ($cases as $case) {
		$expected[] = pg_robots_catch_all_closed($case);
	}

	pg_assert_same(array(true, true, false, false, true, false, false, false), $expected, 'the PHP reading of the cases');

	if (($js === '') || !function_exists('exec')) {
		return;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgrobots');

	if ($file === false) {
		return;
	}

	file_put_contents($file, $js . "\nconsole.log(JSON.stringify(" . json_encode($cases) . ".map(pgRobotsCatchAllClosed)));\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, 'the button\'s reading runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same($expected, json_decode(implode("\n", $out), true), 'the button reads each case as the row does');
}

function test_settings_seo_block_button_updates_the_fold_line_count()
{
	$pane = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/seo.php');
	$start = strpos($pane, 'function pgRobotsNoIndex(');

	pg_assert_true($start !== false, 'the button\'s function is found');
	pg_assert_contains('fold.querySelector(".pg-sub-fold-state")', substr($pane, (int) $start), 'the robots fold\'s line count follows the rule just written');
}
