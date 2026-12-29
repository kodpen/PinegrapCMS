<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Translations screen's figures written with the panel language's
 * thousands mark, by the page and by its script when a row's change moves
 * one of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The text of a figure after the script's own bump() moved it, on a page
// whose settings hold $mark; null where Node cannot run.
function translations_screen_thousands_test_bump($text, $delta, $mark)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/translations.js');

	if (($code !== 0) || !preg_match('/\n    function bump\(.*?\n    }\n/s', $js, $found)) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtr');
	file_put_contents($file, 'var config = ' . json_encode(array('thousands' => $mark)) . ";\n" . $found[0]
		. 'var el = {textContent: ' . json_encode($text) . "};\nbump(el, " . (int) $delta . ");\nconsole.log(JSON.stringify(el.textContent));\n");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_translations_screen_script_keeps_the_thousands_mark()
{
	if (translations_screen_thousands_test_bump('5', 1, ',') === null) {
		return;
	}

	pg_assert_same('1.235', translations_screen_thousands_test_bump('1.234', 1, '.'), 'a point in Turkish and German');
	pg_assert_same('1,235', translations_screen_thousands_test_bump('1,234', 1, ','), 'a comma in English');
	pg_assert_same("1\u{00A0}000", translations_screen_thousands_test_bump('999', 1, "\u{00A0}"), 'a space that does not break in French');
	pg_assert_same("1\u{00A0}234\u{00A0}566", translations_screen_thousands_test_bump("1\u{00A0}234\u{00A0}567", -1, "\u{00A0}"), 'read back with the mark it was written with');
	pg_assert_same('1000', translations_screen_thousands_test_bump('999', 1, ''), 'a language that writes no mark');
	pg_assert_same('0', translations_screen_thousands_test_bump('0', -1, '.'), 'never below 0');
}

function test_translations_screen_figures_follow_the_language()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/translations.php');

	pg_assert_same(0, preg_match_all('/(?<![\w])number_format\(/', $screen), 'number_format() writes a comma in every language');
	pg_assert_contains("'thousands'  => pg_number_separators()['thousands']", $screen, 'the script is given the mark the page wrote');
}
