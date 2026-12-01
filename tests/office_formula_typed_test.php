<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A formula typed with the site's figures (pg_office_formula_typed() and the
 * twin's typed()): on a site whose decimal is a comma "=B2*1,5" is read as
 * "=B2*1.5", ";" and a comma with a space part arguments; a formula is shown
 * there with decimal commas and "; "; a point site reads and shows as before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Typed text => [stored text on a comma site, stored text on a point site];
// null where it is not a simple formula.
function office_formula_typed_test_cases()
{
	return array(
		'=B2*1,5' => array('B2*1.5', null),
		'=TOPLA(1,5; 2)' => array('SUM(1.5,2)', 'SUM(1,5,2)'),
		'=TOPLA(1, 5)' => array('SUM(1,5)', 'SUM(1,5)'),
		'=TOPLA(1,2,3)' => array('SUM(1.2,3)', 'SUM(1,2,3)'),
		'=SUM(A1,2)' => array('SUM(A1,2)', 'SUM(A1,2)'),
		'=SUM(A1,B2)' => array('SUM(A1,B2)', 'SUM(A1,B2)'),
		'=SUM($A$1,5)' => array('SUM($A$1,5)', 'SUM($A$1,5)'),
		'=YUVARLA(B2*1,5; 2)' => array('ROUND(B2*1.5,2)', null),
		'=ROUND(B2*1.5,2)' => array('ROUND(B2*1.5,2)', 'ROUND(B2*1.5,2)'),
		'=2,5E3+1' => array('2500+1', null),
		'=1,5%' => array('1.5%', null),
		'=12,25-0,5' => array('12.25-0.5', null),
		'=MAX(1,5;2,25)' => array('MAX(1.5,2.25)', 'MAX(1,5,2,25)'),
		'=1.5*2' => array('1.5*2', '1.5*2'),
		'=EĞER(A1>1,5; 1; 0)' => array('IF(A1>1.5,1,0)', null),
		'=(1),5' => array(null, null),
	);
}

function test_office_formula_typed_reads_the_sites_figures()
{
	foreach (office_formula_typed_test_cases() as $typed => $expected) {
		foreach (array(true, false) as $place => $comma) {
			$tree = pg_office_formula_parse(pg_office_formula_typed($typed, $comma), 'tr');
			$stored = ($tree === null) ? null : pg_office_formula_text($tree);

			pg_assert_same($expected[$place], $stored, $typed . ($comma ? ' on a comma site' : ' on a point site'));
		}
	}
}

function test_office_formula_typed_point_site_unchanged()
{
	foreach (array_keys(office_formula_typed_test_cases()) as $typed) {
		pg_assert_same($typed, pg_office_formula_typed($typed, false), $typed);
	}

	pg_assert_same('=TOPLA(1.5; 2)', pg_office_formula_typed('=TOPLA(1,5; 2)', true));
	pg_assert_same('', pg_office_formula_typed(null, true));
}

function test_office_formula_typed_shown_text()
{
	$tree = pg_office_formula_parse('ROUND(B2*1.5,2)', 'en');

	pg_assert_same('YUVARLA(B2*1,5; 2)', pg_office_formula_text($tree, 'tr', true), 'comma site');
	pg_assert_same('YUVARLA(B2*1.5,2)', pg_office_formula_text($tree, 'tr', false), 'point site');
	pg_assert_same('ROUND(B2*1.5,2)', pg_office_formula_text($tree), 'stored text');
	pg_assert_same('SUM(B2:B9)', pg_office_formula_text(pg_office_formula_parse('SUM(B2:B9)'), 'en', true));
	pg_assert_same('1,5E-07*2', pg_office_formula_text(pg_office_formula_parse('1.5E-07*2'), 'en', true));

	// What a comma site shows it reads back as the same formula.
	foreach (array('ROUND(B2*1.5,2)', 'IF(A1>1.5,MAX(1.25,B2:B3),0.5%)', 'SUM(1,2.5,-3)') as $stored) {
		$tree = pg_office_formula_parse($stored, 'en');
		$shown = pg_office_formula_text($tree, 'tr', true);
		$again = pg_office_formula_parse(pg_office_formula_typed('=' . $shown, true), 'tr');

		pg_assert_same($stored, pg_office_formula_text($again), $shown);
	}
}

function test_office_formula_typed_cell_save()
{
	pg_office_typed_decimal_mark(',');
	$comma = pg_office_xlsx_typed_formula('=B2*1,5', '', 'tr');
	pg_office_typed_decimal_mark('.');
	$point = pg_office_xlsx_typed_formula('=B2*1,5', '', 'en');
	$point_sum = pg_office_xlsx_typed_formula('=SUM(1,5)', '', 'en');
	pg_office_typed_decimal_mark('');

	pg_assert_same('B2*1.5', $comma, 'comma site');
	pg_assert_same(null, $point, 'point site');
	pg_assert_same('SUM(1,5)', $point_sum, 'point site sum');
}

function test_office_formula_typed_twin_as_php()
{
	$cases = array_keys(office_formula_typed_test_cases());
	$cases[] = 'A1,2,3';
	$cases[] = 'ÇARPIM(2,5;Ş1,5)';
	$stored = array('ROUND(B2*1.5,2)', 'IF(A1>1.5,MAX(1.25,B2:B3),0.5%)', 'SUM(1,2.5,-3)', '1.5E-07*2');

	if (!function_exists('office_formula_twin_test_node')) {
		require_once(__DIR__ . '/office_formula_twin_test.php');
	}

	$result = office_formula_twin_test_node(array('typed' => $cases, 'stored' => $stored), <<<'JS'
var out = {
    typed: CASES.typed.map(function (text) { return [F.typed(text, true), F.typed(text, false)]; }),
    shown: CASES.stored.map(function (text) { var tree = F.parse(text, 'en'); return [F.text(tree, 'tr', true), F.text(tree, 'tr', false)]; })
};
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	foreach ($cases as $place => $text) {
		pg_assert_same(array(pg_office_formula_typed($text, true), pg_office_formula_typed($text, false)), $result['typed'][$place], $text);
	}

	foreach ($stored as $place => $text) {
		$tree = pg_office_formula_parse($text, 'en');
		pg_assert_same(array(pg_office_formula_text($tree, 'tr', true), pg_office_formula_text($tree, 'tr', false)), $result['shown'][$place], $text);
	}
}
