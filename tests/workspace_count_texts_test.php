<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the count texts of the Workspace: "1 member", "5 members". A
 * text a script fills holds {1} for the count and {s1} for the English
 * plural's ending (ws_js_template() in includes/workspace/screen.php), and
 * every script with a filler of its own empties the ending when the count
 * is 1.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

function test_workspace_count_texts_template_holds_the_ending()
{
	pg_assert_same('{1} member{s1}', ws_js_template('{var:1} member{suffix:1}', 1));
	pg_assert_same('{1} of {2} task{s2}', ws_js_template('{var:1} of {var:2} task{suffix:2}', 2));
	pg_assert_same('{1}: open', ws_js_template('{var:1}: open', 1), 'a text without a count is as before');
}

function test_workspace_count_texts_every_filler_knows_the_ending()
{
	$scripts = array('workspace', 'workspace_board_channel', 'workspace_board_import', 'workspace_editor', 'workspace_flow', 'workspace_guest', 'workspace_recurrence', 'workspace_side', 'workspace_templates');

	foreach ($scripts as $script) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/' . $script . '.js');

		pg_assert_true(preg_match("/split\\('\\{s' \\+ .{1,14} \\+ '\\}'\\)\\.join\\(\\(String\\(.{1,14}\\) === '1'\\) \\? '' : 's'\\)/", $source) === 1, $script . '.js');
	}
}

// The texts the scripts of the channel screen fill: a count beside a noun
// has the ending, or a second key ("_one") the script picks at one.
function test_workspace_count_texts_channel_screen_words()
{
	$things = 'members|notes|channels|rows|cards|fields|boxes|people|files|conversations|discussions|tasks|messages';
	$strings = ws_js_strings();
	$found = array();

	foreach ($strings as $key => $text) {
		if ((preg_match('/\{1\} (?:' . $things . ')\b/', (string) $text) === 1) && (stripos((string) $text, 'at most') === false) && !isset($strings[$key . '_one'])) {
			$found[] = $key . ': ' . $text;
		}
	}

	pg_assert_same(array(), $found);
}

// The scripts' filler run as they run it, on one count and on five.
function test_workspace_count_texts_filled_by_a_script()
{
	if (!function_exists('proc_open') || (trim((string) @shell_exec('node --version')) === '')) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_templates.js');
	pg_assert_same(1, preg_match('/\n    function t\(.*?\n    \}\n/s', $source, $filler), 'the filler');
	preg_match_all('/\b([a-z_]+)(?=\[key\])/i', $filler[0] ?? '', $holder);

	$script = 'var S = { m: "{1} member{s1}", b: "{1} of {2} task{s2}" }; var ' . ($holder[1][0] ?? 'strings') . ' = S; var boot = { strings: S };'
		. ($filler[0] ?? '') . 'console.log(JSON.stringify([t("m", 1), t("m", 5), t("m", 0), t("b", 5, 1)]));';
	$out = trim((string) shell_exec('node -e ' . escapeshellarg($script) . ' 2>&1'));

	pg_assert_same('["1 member","5 members","0 members","5 of 1 task"]', $out);
}
