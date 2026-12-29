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

// What $line of the script's own functions $names gives, on a page whose
// settings hold $mark; null where Node cannot run.
function translations_screen_thousands_test_run(array $names, $mark, $line)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/translations.js');
	$source = 'var config = ' . json_encode(array('thousands' => $mark)) . ";\n";

	foreach ($names as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    }\n/s', $js, $found), $name . '()');
		$source .= $found[0];
	}

	$file = tempnam(sys_get_temp_dir(), 'pgtr');
	file_put_contents($file, $source . $line);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	return json_decode(implode("\n", $out), true);
}

// The text of a figure after bump() moved it.
function translations_screen_thousands_test_bump($text, $delta, $mark)
{
	return translations_screen_thousands_test_run(array('figure', 'bump'), $mark, 'var el = {textContent: ' . json_encode($text) . "};\nbump(el, " . (int) $delta . ");\nconsole.log(JSON.stringify(el.textContent));\n");
}

function test_translations_screen_script_writes_its_counts_with_the_mark()
{
	$line = "var strings = {done: '{var} of {var2}', engine: 'Sent to {var}'};\nconsole.log(JSON.stringify([text('done', 1200, 15000), text('engine', '4500x'), text('done', 0)]));\n";
	$told = translations_screen_thousands_test_run(array('figure', 'text'), '.', $line);

	if ($told !== null) {
		pg_assert_same(array('1.200 of 15.000', 'Sent to 4500x', '0 of '), $told, 'numbers carry the mark, words stay');
	}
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

	foreach (array('$total_rows)', '(int) $review_all_shown', '(int) $stat[\'translated\']', '(int) $picture_queue_count') as $bare) {
		pg_assert_false(strpos($screen, 'array(' . $bare) || strpos($screen, "' . " . $bare . " '"), $bare . ' is shown without the mark');
	}
}
