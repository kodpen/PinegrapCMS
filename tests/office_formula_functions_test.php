<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the registry of a sheet's formula functions
 * (pg_office_formula_functions() in includes/fn/office_formula.php): each
 * entry is complete and its example is a simple formula, the local names
 * stand apart, the names per language come from it, the browser's twin reads
 * the same list from the editor's words, and the grid's "Functions" list puts
 * a function into the cell's text at the caret (assets/js/pg_office_view.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a Node script after a script's source; its JSON output, or null when
// Node cannot run.
function office_formula_functions_test_node($source, $script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgfun');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . $source) . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	$result = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($result), 'the Node script answers JSON: ' . implode("\n", array_slice($out, 0, 8)));

	return $result;
}

function test_office_formula_functions_entries_are_complete()
{
	$functions = pg_office_formula_functions();

	pg_assert_same(array(
		'SUM', 'AVERAGE', 'MIN', 'MAX', 'COUNT', 'PRODUCT', 'MEDIAN', 'IF', 'IFERROR', 'AND', 'OR', 'NOT',
		'ROUND', 'ROUNDUP', 'ROUNDDOWN', 'ABS', 'SQRT', 'POWER', 'MOD',
	), array_keys($functions), "the functions, in the list's order");

	$groups = array(
		'count' => array('SUM', 'AVERAGE', 'MIN', 'MAX', 'COUNT', 'PRODUCT', 'MEDIAN'),
		'condition' => array('IF', 'IFERROR', 'AND', 'OR', 'NOT'),
		'number' => array('ROUND', 'ROUNDUP', 'ROUNDDOWN', 'ABS', 'SQRT', 'POWER', 'MOD'),
	);

	foreach ($groups as $group => $names) {
		pg_assert_same($names, array_keys(array_filter($functions, function ($entry) use ($group) {
			return $entry['group'] === $group;
		})), 'the group ' . $group);
	}

	foreach ($functions as $english => $entry) {
		pg_assert_true((bool) preg_match('/^[A-Z][A-Z0-9.]*$/', $english), $english . ' is an English name');
		pg_assert_true(in_array($entry['group'], array('count', 'condition', 'number'), true), $english . ' has a group');
		pg_assert_true(is_array($entry['names']), $english . ' has its names per language');
		pg_assert_true(is_string($entry['help']) && $entry['help'] !== '', $english . ' has a help line');

		$tree = pg_office_formula_parse($entry['example'], 'en');

		pg_assert_true($tree !== null, $english . "'s example is a simple formula: " . $entry['example']);
		pg_assert_same('=', substr($entry['example'], 0, 1), $english . "'s example starts with =");
		// AND, OR and NOT give a truth value, so their examples stand in IF.
		pg_assert_true((bool) preg_match('/(^|[^A-Z])' . $english . '\(/', pg_office_formula_text($tree)), $english . "'s example calls it");
	}
}

function test_office_formula_functions_local_names_stand_apart()
{
	$functions = pg_office_formula_functions();
	$keys = array();

	foreach ($functions as $english => $entry) {
		$keys[pg_office_formula_name_key($english)] = $english;
	}

	foreach ($functions as $english => $entry) {
		foreach ($entry['names'] as $language => $local) {
			$key = pg_office_formula_name_key($local);

			pg_assert_true(!isset($keys[$key]) || $keys[$key] === $english, $local . ' (' . $language . ') is no other function\'s name');
			$keys[$key] = $english;
			pg_assert_same($english, pg_office_formula_function($local, $language), $local . ' reads as ' . $english);
		}
	}
}

function test_office_formula_functions_name_key_folds_turkish_letters()
{
	pg_assert_same('EGER', pg_office_formula_name_key("E\xC4\x9EER"), 'ğ reads as G');
	pg_assert_same('EGER', pg_office_formula_name_key("e\xC4\x9Fer"), 'lower case');
	pg_assert_same('DEGIL', pg_office_formula_name_key("DE\xC4\x9E\xC4\xB0L"), 'İ reads as I');
	pg_assert_same('SCOU', pg_office_formula_name_key("\xC5\x9F\xC3\xA7\xC3\xB6\xC3\xBC"), 'ş ç ö ü');
	pg_assert_same('KAREKOK', pg_office_formula_name_key("KAREK\xC3\x96K"), 'Ö reads as O');

	$result = office_formula_functions_test_node('/assets/js/pg_office_formula.js', 'var F = window.pgOfficeFormula;
console.log(JSON.stringify(["EĞER", "eğer", "DEĞİL", "şçöü", "KAREKÖK"].map(F.nameKey)));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('EGER', 'EGER', 'DEGIL', 'SCOU', 'KAREKOK'), $result, 'the twin folds as PHP does');
}

function test_office_formula_functions_give_the_names()
{
	pg_assert_same(array(
		'SUM' => 'TOPLA', 'AVERAGE' => 'ORTALAMA', 'MIN' => "M\xC4\xB0N", 'MAX' => 'MAK', 'COUNT' => 'SAY', 'PRODUCT' => "\xC3\x87ARPIM", 'MEDIAN' => 'ORTANCA',
		'IF' => "E\xC4\x9EER", 'IFERROR' => "E\xC4\x9EERHATA", 'AND' => 'VE', 'OR' => 'YADA', 'NOT' => "DE\xC4\x9E\xC4\xB0L",
		'ROUND' => 'YUVARLA', 'ROUNDUP' => 'YUKARIYUVARLA', 'ROUNDDOWN' => "A\xC5\x9EA\xC4\x9EIYUVARLA", 'ABS' => 'MUTLAK', 'SQRT' => "KAREK\xC3\x96K",
		'POWER' => 'KUVVET', 'MOD' => 'MOD',
	), pg_office_formula_names('tr'), 'Turkish names');

	$english = pg_office_formula_names('en');

	pg_assert_same(array_keys($english), array_values($english), 'English names');
	pg_assert_same(19, count($english), 'nineteen functions');

	// The calculator's unaccented spellings are read too.
	foreach (array(
		'EGER' => 'IF', 'eger' => 'IF', 'EGERHATA' => 'IFERROR', 'DEGIL' => 'NOT', "de\xC4\x9Fil" => 'NOT', 've' => 'AND', 'YADA' => 'OR',
		'KAREKOK' => 'SQRT', 'ASAGIYUVARLA' => 'ROUNDDOWN', 'CARPIM' => 'PRODUCT', 'yukariyuvarla' => 'ROUNDUP', 'mod' => 'MOD',
	) as $typed => $english) {
		pg_assert_same($english, pg_office_formula_function($typed, 'tr'), $typed . ' in Turkish');
	}

	pg_assert_same(null, pg_office_formula_function('EGER', 'en'), 'a Turkish spelling is not read in English');
	pg_assert_same(pg_office_formula_names('en'), pg_office_formula_names('de'), 'a language without names of its own has the English ones');
	pg_assert_same(pg_office_formula_names('tr'), pg_office_formula_names('TR'), 'the language is read in any case');
}

function test_office_formula_functions_reach_the_twin()
{
	$list = pg_office_formula_view_functions('tr');

	pg_assert_same(array('name' => 'SUM', 'local' => 'TOPLA', 'group' => 'count', 'example' => '=SUM(B2:B9)'), array_diff_key($list[0], array('help' => 1)), 'the editor gets the registry row by row');

	$result = office_formula_functions_test_node('/assets/js/pg_office_formula.js', 'var F = window.pgOfficeFormula;
var out = {};
out.before = F.functionName("TOPLA", "tr");
F.define(' . json_encode($list) . ', "tr");
out.after = F.functionName("TOPLA", "tr");
out.min = F.functionName("mın", "tr");
out.english = F.functionName("sum", "tr");
out.names = F.names("tr");
out.other = F.names("de");
out.shown = F.text(F.parse("=TOPLA(A1:A2)", "tr"), "tr");
out.unknown = F.functionName("SUMA", "tr");
console.log(JSON.stringify(out));');

	if ($result === null) {
		return;
	}

	pg_assert_same(null, $result['before'], 'the twin has no local names of its own');
	pg_assert_same('SUM', $result['after'], 'a local name the editor gave is read');
	pg_assert_same('MIN', $result['min'], 'the dotless i reads as I');
	pg_assert_same('SUM', $result['english'], 'English names are always read');
	pg_assert_same(pg_office_formula_names('tr'), $result['names'], 'the twin names the functions as PHP does');
	pg_assert_same(pg_office_formula_names('en'), $result['other'], 'another language has the English names');
	pg_assert_same('TOPLA(A1:A2)', $result['shown'], 'a formula is shown in the language given');
	pg_assert_same(null, $result['unknown'], 'a name in no list is not a function');
}

function test_office_formula_functions_insert_at_the_caret()
{
	$result = office_formula_functions_test_node('/assets/js/pg_office_view.js', 'var I = window.pgOfficeView.insertFunction;
console.log(JSON.stringify({
    empty: I("", 0, 0, "TOPLA"),
    equals: I("=", 1, 1, "TOPLA"),
    middle: I("=A1+", 4, 4, "SUM"),
    inside: I("=A1+B1", 3, 3, "MAX"),
    selection: I("=A1+B1*2", 4, 6, "MIN"),
    text: I("abc", 3, 3, "SUM"),
    backwards: I("=A1+B1", 6, 4, "SAY")
}));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('text' => '=TOPLA(', 'caret' => 7), $result['empty'], 'an empty cell gets "=" before the name');
	pg_assert_same(array('text' => '=TOPLA(', 'caret' => 7), $result['equals'], 'after "=" the name follows it');
	pg_assert_same(array('text' => '=A1+SUM(', 'caret' => 8), $result['middle'], 'at the end of a formula');
	pg_assert_same(array('text' => '=A1MAX(+B1', 'caret' => 7), $result['inside'], 'in the middle of a formula, at the caret');
	pg_assert_same(array('text' => '=A1+MIN(*2', 'caret' => 8), $result['selection'], 'a selection is replaced');
	pg_assert_same(array('text' => 'abcSUM(', 'caret' => 7), $result['text'], 'a text without "=" gets the name at the caret');
	pg_assert_same(array('text' => '=A1+SAY(', 'caret' => 8), $result['backwards'], 'a selection made backwards is the same selection');
}

function test_office_formula_functions_view_words()
{
	$strings = pg_office_format_view_strings();

	foreach (array('formula_hint', 'formula_functions', 'formula_group_count', 'formula_group_condition', 'formula_group_number', 'formula_list') as $key) {
		pg_assert_true(isset($strings[$key]), 'the grid gets ' . $key);
	}

	pg_assert_true(strpos($strings['formula_hint'], '{1}') !== false && strpos($strings['formula_hint'], '{2}') !== false, 'the hint takes two examples');
	pg_assert_same(count(pg_office_formula_functions()), count($strings['formula_list']), 'the list holds every function');
}
