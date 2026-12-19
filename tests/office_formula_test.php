<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for simple spreadsheet formulas (includes/fn/office_formula.php):
 * what is read as a simple formula and what is not, the cells a formula
 * reads, its text as Excel stores it, the function names per language, and
 * its value, with the result Excel gives for the same formula on the same
 * cells as the expected value. The formulas of workbooks saved by a
 * spreadsheet program are worked out again and compared with the result the
 * program stored.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * A formula's value from its text, or 'not simple'.
 */
function office_formula_test_value($text, $cells, $language = 'en')
{
	$tree = pg_office_formula_parse($text, $language);

	return ($tree === null) ? 'not simple' : pg_office_formula_value($tree, $cells);
}

/**
 * The cells of a sheet part with the value each holds and the formula
 * cells' stored text and result: [cells, formulas]. Shared strings are read
 * as their text; t="b" as a logical value; t="e" as an error value.
 */
function office_formula_test_sheet($path)
{
	$zip = new ZipArchive();
	$zip->open($path);
	$strings = array();
	$shared = $zip->getFromName('xl/sharedStrings.xml');

	if ($shared !== false) {
		preg_match_all('#<si>(.*?)</si>#s', $shared, $items);

		foreach ($items[1] as $item) {
			preg_match_all('#<t[^>]*>([^<]*)</t>#', $item, $texts);
			$strings[] = html_entity_decode(implode('', $texts[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
		}
	}

	$sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
	$zip->close();
	$cells = array();
	$formulas = array();
	preg_match_all('#<c r="([A-Z]+[0-9]+)"([^>]*?)(?:/>|>(.*?)</c>)#s', $sheet, $matches, PREG_SET_ORDER);

	foreach ($matches as $match) {
		$place = pg_office_xlsx_cell($match[1]);
		$type = preg_match('/\bt="([a-z]+)"/', $match[2], $t) ? $t[1] : 'n';
		$body = isset($match[3]) ? $match[3] : '';

		if (!preg_match('#<v>([^<]*)</v>#', $body, $v)) {
			continue;
		}

		$raw = html_entity_decode($v[1], ENT_QUOTES | ENT_XML1, 'UTF-8');

		if ($type === 's') {
			$value = $strings[(int) $raw];
		} elseif ($type === 'b') {
			$value = ($raw === '1');
		} elseif ($type === 'e') {
			$value = array('error' => $raw);
		} elseif ($type === 'str') {
			$value = $raw;
		} else {
			$value = (float) $raw;
		}

		$cells[$place[0]][$place[1]] = $value;

		if (preg_match('#<f[^>]*>([^<]*)</f>#', $body, $f)) {
			$formulas[$match[1]] = array(html_entity_decode($f[1], ENT_QUOTES | ENT_XML1, 'UTF-8'), $value);
		}
	}

	return array($cells, $formulas);
}

function test_office_formula_reads_the_simple_formulas()
{
	$simple = array(
		'=1+2', '1+2', '=A1', '=$A$1', '=A$1*$B2', '=a1+b2', '=SUM(A1:B9)', '=sum(a1:b9)', '=SUM(A1,B2,3)', '=SUM(A1;B2;3)',
		'=AVERAGE(A1:A3)', '=MIN(A1:A3,0)', '=MAX(A1:A3)', '=COUNT(A1:C3)', '=(A1+B1)*2', '=-A1', '=--A1', '=+A1+B1', '=2*-3',
		'= A1 + B1 ', '=SUM((A1:B2))', '=SUM(A1:B2)/COUNT(A1:B2)', '=.5*A1', '=1.5E3', '=SUM(SUM(A1:A2),MAX(B1,B2))', '=XFD1048576',
		'=IF(A1>0,1,2)', '=A1^2', '=A1%', '=-2^2', '=50%%', '=(A1>0)*10', '=-(A1<>B1)', '=IF(A1=B1;C1;D1)', '=IFERROR(A1/B1,0)',
		'=IF(AND(A1:B2),1,0)', '=IF(OR(A1>0,B1>0),1,0)', '=IF(NOT(A1),1,0)', '=AND(A1:B2)*1', '=SUM(A1>0,B1)', '=IF(A1<=1,IF(A1>=0,1,2),3)',
		'=IF(1,2,3)+(4<5)', '=IFERROR(IF(A1,B1,C1),0)', '=A1*10%', '=ROUND(B2/3,2)', '=ROUNDUP(A1;0)', '=ROUNDDOWN(A1,-2)', '=ABS(-A1)',
		'=SQRT(POWER(A1,2))', '=MOD(A1;2)', '=PRODUCT(A1:B2)', '=MEDIAN(A1:A9,3)', '=ROUND(SUM(A1:A9)/COUNT(A1:A9),2)',
	);

	foreach ($simple as $text) {
		pg_assert_true(pg_office_formula_parse($text) !== null, $text . ' is a simple formula');
	}
}

function test_office_formula_leaves_other_formulas_out()
{
	$other = array(
		'', '=', '=A1:B2', '=A1:B2+1', '=Sheet2!A1', "='My sheet'!A1", '=A:A', '=SUM(A:A)', '=SUM(1:1)', '=Total', '=TRUE',
		'=A1>0', '="a"&"b"', '=SUM()', '=SUM(A1,)', '=SUM(,A1)', '=SUM(A1 B1)', '=A1 B1',
		'=(A1', '=A1)', '=1+', '=*2', '={1,2}', '=XFE1', '=A1048577', '=A0', '=_xlfn.SUM(A1)', '=#REF!+1', '=1E400', '=2A',
		'=SUMA(A1)', '=TOPLA(A1)', '=SUM(A1:B)', '=A1:', '=SUM(A1):B2', '=ROUND(A1)', '=ROUND(A1,2,3)', '=ROUND(A1:A2,2)', '=ROUNDUP(A1)',
		'=ROUNDDOWN(1,A1:A2)', '=ABS(A1:A2)', '=ABS(A1,B1)', '=SQRT(A1,2)', '=SQRT(A1:A2)', '=POWER(2)', '=POWER(A1:A2,2)', '=MOD(A1)', '=MOD(A1:A2,2)',
		'=PRODUCT()', '=MEDIAN(A1,)', '=YUVARLA(A1,2)', '=INT(A1)', '=PMT(1,2,3)',
	);

	foreach ($other as $text) {
		pg_assert_same(null, pg_office_formula_parse($text), var_export($text, true) . ' is not a simple formula');
	}

	pg_assert_same(null, pg_office_formula_parse('=' . str_repeat('1+', 4096) . '1'), 'a text over 8192 characters');
	pg_assert_true(pg_office_formula_parse('=' . str_repeat('(', 64) . '1' . str_repeat(')', 64)) !== null, '64 levels of brackets');
	pg_assert_same(null, pg_office_formula_parse('=' . str_repeat('(', 65) . '1' . str_repeat(')', 65)), '65 levels of brackets');
	pg_assert_true(pg_office_formula_parse('=SUM(' . implode(',', array_fill(0, 255, '1')) . ')') !== null, '255 arguments');
	pg_assert_same(null, pg_office_formula_parse('=SUM(' . implode(',', array_fill(0, 256, '1')) . ')'), '256 arguments');
}

/**
 * Formulas whose result would be a truth value or a text, and other texts
 * with the new operators that no formula reads as.
 */
function office_formula_test_truth_texts()
{
	return array(
		'=A1>0', '=(A1>0)', '=+(A1>0)', '=A1=B1', '=A1<>B1', '=A1<=1', '=A1>=1', '=1<2<3', '=AND(A1,B1)', '=OR(A1:B2)', '=NOT(A1)', '=(NOT(A1))',
		'=IF(A1>0,1)', '=IF(A1,1,2,3)', '=IF(A1)', '=IF(A1,B1>0,1)', '=IF(A1,1,AND(B1))', '=IFERROR(A1>0,1)', '=IFERROR(A1,NOT(B1))',
		'=IFERROR(A1)', '=NOT(A1,B1)', '=AND()', '=TRUE', '=FALSE', '=TRUE+1', '=IF(A1,TRUE,FALSE)', '=IF(A1="x",1,2)', '="a"',
		'=IF(A1:A2,1,2)', '=IFERROR(A1:A2,0)', '=NOT(A1:A2)*1', '=IF(1,A1:A2,0)', '=A1:A2>0', '=A1==1', '=A1=<1', '=A1>', '=A1^', '=^2',
		'=%', '=50%A1', '=IF(A1,1,2)>0', '=SUM(A1:A2)^A1:A2', '=IFERROR(IF(A1,B1>0,C1),0)',
	);
}

function test_office_formula_truth_values_and_texts_are_not_simple()
{
	// A formula whose result would be a truth value or a text stays locked.
	foreach (office_formula_test_truth_texts() as $text) {
		pg_assert_same(null, pg_office_formula_parse($text), var_export($text, true) . ' is not a simple formula');
	}

	pg_assert_true(pg_office_formula_parse('=1' . str_repeat('%', 64)) !== null, '64 percent signs');
	pg_assert_same(null, pg_office_formula_parse('=1' . str_repeat('%', 65)), '65 percent signs');
}

function test_office_formula_names_per_language()
{
	pg_assert_same(array('SUM' => 'TOPLA', 'AVERAGE' => 'ORTALAMA', 'MIN' => 'MİN', 'MAX' => 'MAK', 'COUNT' => 'SAY'), array_slice(pg_office_formula_names('tr'), 0, 5), 'Turkish names');
	pg_assert_same('SUM', pg_office_formula_names('de')['SUM'], 'a language without names of its own has the English ones');

	foreach (array('TOPLA' => 'SUM', 'topla' => 'SUM', 'ORTALAMA' => 'AVERAGE', 'MİN' => 'MIN', 'min' => 'MIN', 'mın' => 'MIN', 'MAK' => 'MAX', 'SAY' => 'COUNT', 'Sum' => 'SUM') as $typed => $english) {
		pg_assert_same($english, pg_office_formula_function($typed, 'tr'), $typed . ' in Turkish');
	}

	pg_assert_same(null, pg_office_formula_function('TOPLA', 'en'), 'a Turkish name is not understood in English');
	pg_assert_same(null, pg_office_formula_function('MAKS', 'tr'), 'not a name');

	$cells = array(1 => array(0 => 2.0, 1 => 3.0));
	pg_assert_same(5.0, office_formula_test_value('=TOPLA(A1;B1)', $cells, 'tr'), 'TOPLA with semicolons');
	pg_assert_same(3.0, office_formula_test_value('=mak(A1,B1)', $cells, 'tr'), 'mak typed in lower case');
	pg_assert_same('SUM(A1,B1)', pg_office_formula_text(pg_office_formula_parse('=topla(a1;b1)', 'tr')), 'stored in English with commas');
	pg_assert_same('TOPLA(A1,B1)', pg_office_formula_text(pg_office_formula_parse('=SUM(A1,B1)'), 'tr'), 'shown with the Turkish name');
}

function test_office_formula_text_as_excel_stores_it()
{
	$cases = array(
		'=a1+$b$2' => 'A1+$B$2',
		'= sum( a1 : b9 ; 3 )' => 'SUM(A1:B9,3)',
		'=(A1+B1)*2' => '(A1+B1)*2',
		'=.5+1.50+1E3+2.5e-3' => '0.5+1.5+1000+0.0025',
		'=-A1' => '-A1',
		'=1E20' => '1E+20',
		'=0.1234567890123456789' => '0.123456789012346',
		'=Max(aa10:ab11)' => 'MAX(AA10:AB11)',
		'= if( a1 >= 2 ; b1 ; 0 )' => 'IF(A1>=2,B1,0)',
		'=IF(A1<>B1,1,0)+IF(A1<=B1,1,0)' => 'IF(A1<>B1,1,0)+IF(A1<=B1,1,0)',
		'=50 %+-2 ^ 2' => '50%+-2^2',
		'=iferror(a1/b1;0)' => 'IFERROR(A1/B1,0)',
		'=IF(and(A1,B1),1,0)+IF(Or(A1),1,0)+IF(not(A1),1,0)' => 'IF(AND(A1,B1),1,0)+IF(OR(A1),1,0)+IF(NOT(A1),1,0)',
	);

	foreach ($cases as $typed => $stored) {
		pg_assert_same($stored, pg_office_formula_text(pg_office_formula_parse($typed)), $typed);
	}

	$tree = pg_office_formula_parse("=E\xC4\x9EER(VE(A1>0;B1<5);EGERHATA(A1/B1;0);DEGIL(A1)*1)", 'tr');
	pg_assert_same('IF(AND(A1>0,B1<5),IFERROR(A1/B1,0),NOT(A1)*1)', pg_office_formula_text($tree), 'Turkish names stored in English');
	pg_assert_same("E\xC4\x9EER(VE(A1>0,B1<5),E\xC4\x9EERHATA(A1/B1,0),DE\xC4\x9E\xC4\xB0L(A1)*1)", pg_office_formula_text($tree, 'tr'), 'shown with the Turkish names as Excel spells them');

	pg_assert_same('ROUND(B2/3,2)', pg_office_formula_text(pg_office_formula_parse('= round( b2 / 3 ; 2 )')), 'ROUND stored with a comma');

	// The calculator's unaccented spellings and Excel's Turkish names.
	$tree = pg_office_formula_parse('=YUVARLA(A1;2)+yukar' . "\xC4\xB1" . 'yuvarla(A1;0)+asagiyuvarla(A1;-1)+MUTLAK(A1)+karekok(A1)+KUVVET(A1;2)+mod(A1;3)+carpim(A1:A3)+ORTANCA(A1:A3)', 'tr');
	pg_assert_same('ROUND(A1,2)+ROUNDUP(A1,0)+ROUNDDOWN(A1,-1)+ABS(A1)+SQRT(A1)+POWER(A1,2)+MOD(A1,3)+PRODUCT(A1:A3)+MEDIAN(A1:A3)', pg_office_formula_text($tree), 'the nine read in Turkish, stored in English');
	pg_assert_same("YUVARLA(A1,2)+YUKARIYUVARLA(A1,0)+A\xC5\x9EA\xC4\x9EIYUVARLA(A1,-1)+MUTLAK(A1)+KAREK\xC3\x96K(A1)+KUVVET(A1,2)+MOD(A1,3)+\xC3\x87ARPIM(A1:A3)+ORTANCA(A1:A3)", pg_office_formula_text($tree, 'tr'), 'shown with the Turkish names as Excel spells them');
}

function office_formula_test_operator_cases()
{
	$cells = array(1 => array(0 => 10.0, 1 => '50%', 2 => 'abc'));

	$cases = array(
		'=2^3^2' => 64.0,
		'=-2^2' => 4.0,
		'=0-2^2' => -4.0,
		'=2^-1' => 0.5,
		'=2*3^2' => 18.0,
		'=(2*3)^2' => 36.0,
		'=2^3*2' => 16.0,
		'=(-8)^3' => -512.0,
		'=4^0.5' => 2.0,
		'=A1^2' => 100.0,
		'=50%' => 0.5,
		'=-50%' => -0.5,
		'=50%^2' => 0.25,
		'=200%%' => 0.02,
		'=A1*10%' => 1.0,
		'=A1%' => 0.1,
		'=B1*2' => 1.0,
		'=(1+2>2)*1' => 1.0,
		'=(1+2>3)*1' => 0.0,
		'=1+(2=2)' => 2.0,
		'=0^0' => array('error' => '#NUM!'),
		'=0^-1' => array('error' => '#DIV/0!'),
		'=(-8)^(1/3)' => array('error' => '#NUM!'),
		'=10^400' => array('error' => '#NUM!'),
		'=C1^2' => array('error' => '#VALUE!'),
		'=C1%' => array('error' => '#VALUE!'),
		'=2^C1' => array('error' => '#VALUE!'),
		'=1/0^2' => array('error' => '#DIV/0!'),
	);

	return array($cells, $cases);
}

function office_formula_test_comparison_cases()
{
	// A1 10, B1 "abc", C1 TRUE, D1 empty, E1 "ABC", F1 "5", G1 FALSE, H1 #N/A,
	// I1 "abd", J1 0.
	$cells = array(1 => array(0 => 10.0, 1 => 'abc', 2 => true, 4 => 'ABC', 5 => '5', 6 => false, 7 => array('error' => '#N/A'), 8 => 'abd', 9 => 0.0));

	$cases = array(
		'=(A1=10)*1' => 1.0,
		'=(A1<>10)*1' => 0.0,
		'=(A1<B1)*1' => 1.0,
		'=(B1<C1)*1' => 1.0,
		'=(A1<C1)*1' => 1.0,
		'=(C1>A1)*1' => 1.0,
		'=(A1>=C1)*1' => 0.0,
		'=(B1=E1)*1' => 1.0,
		'=(B1<I1)*1' => 1.0,
		'=(E1<I1)*1' => 1.0,
		'=(I1<=B1)*1' => 0.0,
		'=(F1=5)*1' => 0.0,
		'=(F1>1000)*1' => 1.0,
		'=(D1=0)*1' => 1.0,
		'=(D1=J1)*1' => 1.0,
		'=(D1<A1)*1' => 1.0,
		'=(D1=G1)*1' => 1.0,
		'=(D1<C1)*1' => 1.0,
		'=(D1=Z9)*1' => 1.0,
		'=(D1<B1)*1' => 1.0,
		'=(B1>D1)*1' => 1.0,
		'=(G1<C1)*1' => 1.0,
		'=(C1=1)*1' => 0.0,
		'=(0.1+0.2=0.3)*1' => 1.0,
		'=(0.1+0.2>0.3)*1' => 0.0,
		'=(1<>2)*1' => 1.0,
		'=(2<=2)*1' => 1.0,
		'=(3>=4)*1' => 0.0,
		'=(H1=1)*1' => array('error' => '#N/A'),
		'=(1=H1)*1' => array('error' => '#N/A'),
		'=(1/0=H1)*1' => array('error' => '#DIV/0!'),
		'=(A1>5)*10' => 10.0,
		'=(A1>50)+1' => 1.0,
		'=-(A1>5)' => -1.0,
		'=SUM(A1>5,1)' => 2.0,
		'=COUNT(A1>5,G1)' => 1.0,
	);

	return array($cells, $cases);
}

function office_formula_test_condition_cases()
{
	// A1 10, B1 "abc", C1 TRUE, D1 empty, F1 "5", G1 FALSE, H1 #N/A, J1 0;
	// row 2 an error value of each kind; A3:F3 TRUE, 1, "x", empty, 0,
	// #DIV/0!; A4 "x".
	$cells = array(
		1 => array(0 => 10.0, 1 => 'abc', 2 => true, 5 => '5', 6 => false, 7 => array('error' => '#N/A'), 9 => 0.0),
		2 => array(
			0 => array('error' => '#N/A'), 1 => array('error' => '#DIV/0!'), 2 => array('error' => '#VALUE!'), 3 => array('error' => '#REF!'),
			4 => array('error' => '#NUM!'), 5 => array('error' => '#NAME?'), 6 => array('error' => '#NULL!'),
		),
		3 => array(0 => true, 1 => 1.0, 2 => 'x', 4 => 0.0, 5 => array('error' => '#DIV/0!')),
		4 => array(0 => 'x'),
	);

	$cases = array(
		'=IF(J1=0;0;A1/J1)' => 0.0,
		'=IF(A1>5,B1,0)' => 'abc',
		'=IF(A1>5,C1,0)' => true,
		'=IF(A1>5,D1,1)' => 0.0,
		'=IF(A1>5,F1,0)' => '5',
		'=IF(A1>5,B1,0)+1' => array('error' => '#VALUE!'),
		'=IF(A1,1,2)' => 1.0,
		'=IF(J1,1,2)' => 2.0,
		'=IF(D1,1,2)' => 2.0,
		'=IF(C1,1,2)' => 1.0,
		'=IF(G1,1,2)' => 2.0,
		'=IF(B1,1,2)' => array('error' => '#VALUE!'),
		'=IF(F1,1,2)' => array('error' => '#VALUE!'),
		'=IF(H1,1,2)' => array('error' => '#N/A'),
		'=IF(C1,1/0,2)' => array('error' => '#DIV/0!'),
		'=IF(G1,1/0,2)' => 2.0,
		'=IF(A1>5,2,H1)' => 2.0,
		'=IF(A1>5,IF(J1,1,2),3)' => 2.0,
		'=SUM(IF(A1>5,F1,0),1)' => 1.0,
		'=SUM(IF(A1>5,2+F1,0),1)' => 8.0,
		'=IFERROR(A2,0)' => 0.0,
		'=IFERROR(B2,0)' => 0.0,
		'=IFERROR(C2,0)' => 0.0,
		'=IFERROR(D2,0)' => 0.0,
		'=IFERROR(E2,0)' => 0.0,
		'=IFERROR(F2,0)' => 0.0,
		'=IFERROR(G2,0)' => 0.0,
		'=IFERROR(1/0,5)' => 5.0,
		'=IFERROR(A1,0)' => 10.0,
		'=IFERROR(B1,0)' => 'abc',
		'=IFERROR(D1,1)' => 0.0,
		'=IFERROR(H1,B2)' => array('error' => '#DIV/0!'),
		'=IFERROR(B1+1,-1)' => -1.0,
		'=IFERROR(SUM(A1:A3),-1)' => -1.0,
		'=IF(AND(A3:E3),1,0)' => 0.0,
		'=IF(AND(A3:D3),1,0)' => 1.0,
		'=IF(OR(A3:E3),1,0)' => 1.0,
		'=IF(OR(E3),1,0)' => 0.0,
		'=IF(OR(D3:E3,J1),1,0)' => 0.0,
		'=IF(AND(A4),1,0)' => array('error' => '#VALUE!'),
		'=IF(AND(B1),1,0)' => array('error' => '#VALUE!'),
		'=IF(AND(D3:D9),1,0)' => array('error' => '#VALUE!'),
		'=IF(AND(A3:F3),1,0)' => array('error' => '#DIV/0!'),
		'=IF(OR(A3,F3),1,0)' => array('error' => '#DIV/0!'),
		'=IF(AND(E3,H1),1,0)' => array('error' => '#N/A'),
		'=IF(AND(A1>5,J1=0),1,0)' => 1.0,
		'=IF(OR(A1>50,J1=1),1,0)' => 0.0,
		'=IF(AND(A1,C1,1),1,0)' => 1.0,
		'=IF(AND(IFERROR(B1,0)),1,0)' => array('error' => '#VALUE!'),
		'=IF(AND(IF(A1>5,A4,0)),1,0)' => array('error' => '#VALUE!'),
		'=AND(A3:D3)*1' => 1.0,
		'=OR(G1,J1)+1' => 1.0,
		'=IF(NOT(A1>5),1,0)' => 0.0,
		'=IF(NOT(J1),1,0)' => 1.0,
		'=IF(NOT(D1),1,0)' => 1.0,
		'=IF(NOT(B1),1,0)' => array('error' => '#VALUE!'),
		'=IF(NOT(H1),1,0)' => array('error' => '#N/A'),
		'=NOT(C1)*1' => 0.0,
	);

	return array($cells, $cases);
}

function office_formula_test_number_cases()
{
	// A1 2.675, B1 -2.675, C1 "abc", D1 empty, E1 "4", F1 TRUE, G1 #N/A,
	// H1 -7, I1 3, J1 0; A2:F2 2, "x", empty, TRUE, 5, 3; A3:D3 1, 4, "7", 2;
	// A4 #DIV/0!.
	$cells = array(
		1 => array(0 => 2.675, 1 => -2.675, 2 => 'abc', 4 => '4', 5 => true, 6 => array('error' => '#N/A'), 7 => -7.0, 8 => 3.0, 9 => 0.0),
		2 => array(0 => 2.0, 1 => 'x', 3 => true, 4 => 5.0, 5 => 3.0),
		3 => array(0 => 1.0, 1 => 4.0, 2 => '7', 3 => 2.0),
		4 => array(0 => array('error' => '#DIV/0!')),
	);

	$cases = array(
		// 2.675 and 1.005 are held a hair low as doubles; Excel rounds the
		// 15 digits it shows, so they round up.
		'=ROUND(2.675,2)' => 2.68,
		'=ROUND(A1,2)' => 2.68,
		'=ROUND(B1,2)' => -2.68,
		'=ROUND(1.005,2)' => 1.01,
		'=ROUND(2.5,0)' => 3.0,
		'=ROUND(-2.5,0)' => -3.0,
		'=ROUND(0.5,0)' => 1.0,
		'=ROUND(0.6,0)' => 1.0,
		'=ROUND(0.4999,0)' => 0.0,
		'=ROUND(1234.5678,-2)' => 1200.0,
		'=ROUND(1250,-2)' => 1300.0,
		'=ROUND(-1250,-2)' => -1300.0,
		'=ROUND(49,-2)' => 0.0,
		'=ROUND(50,-2)' => 100.0,
		'=ROUND(0,2)' => 0.0,
		'=ROUND(1.5,5)' => 1.5,
		'=ROUND(0.1+0.2,15)' => 0.3,
		'=ROUND(2.675,2.9)' => 2.68,
		'=ROUND(2.675,-0.5)' => 3.0,
		'=ROUND(1E300,-301)' => 0.0,
		'=ROUND(E1,0)' => 4.0,
		'=ROUND(F1,0)' => 1.0,
		'=ROUND(D1,0)' => 0.0,
		'=ROUND(C1,2)' => array('error' => '#VALUE!'),
		'=ROUND(G1,0)' => array('error' => '#N/A'),
		'=ROUND(2,C1)' => array('error' => '#VALUE!'),
		'=ROUND(G1,C1)' => array('error' => '#N/A'),
		'=ROUNDUP(3.2,0)' => 4.0,
		'=ROUNDUP(-3.2,0)' => -4.0,
		'=ROUNDUP(76.9,0)' => 77.0,
		'=ROUNDUP(3.14159,3)' => 3.142,
		'=ROUNDUP(31415.92654,-2)' => 31500.0,
		'=ROUNDUP(0.06,0)' => 1.0,
		'=ROUNDUP(-0.06,0)' => -1.0,
		'=ROUNDUP(5,0)' => 5.0,
		'=ROUNDUP(0.1*3,1)' => 0.3,
		'=ROUNDUP(A1,2)' => 2.68,
		'=ROUNDUP(C1,0)' => array('error' => '#VALUE!'),
		'=ROUNDDOWN(3.2,0)' => 3.0,
		'=ROUNDDOWN(76.9,0)' => 76.0,
		'=ROUNDDOWN(3.14159,3)' => 3.141,
		'=ROUNDDOWN(-3.14159,1)' => -3.1,
		'=ROUNDDOWN(31415.92654,-2)' => 31400.0,
		'=ROUNDDOWN(0.06,0)' => 0.0,
		'=ROUNDDOWN(A1,2)' => 2.67,
		'=ROUNDDOWN(B1,2)' => -2.67,
		'=ROUNDDOWN(0.7*3,1)' => 2.1,
		'=ROUNDDOWN(G1,0)' => array('error' => '#N/A'),
		'=ABS(H1)' => 7.0,
		'=ABS(2.5)' => 2.5,
		'=ABS(0)' => 0.0,
		'=ABS(-E1)' => 4.0,
		'=ABS(D1)' => 0.0,
		'=ABS(C1)' => array('error' => '#VALUE!'),
		'=ABS(G1)' => array('error' => '#N/A'),
		'=SQRT(16)' => 4.0,
		'=SQRT(2)' => sqrt(2),
		'=SQRT(0)' => 0.0,
		'=SQRT(E1)' => 2.0,
		'=SQRT(-1)' => array('error' => '#NUM!'),
		'=SQRT(H1)' => array('error' => '#NUM!'),
		'=SQRT(C1)' => array('error' => '#VALUE!'),
		'=POWER(2,10)' => 1024.0,
		'=POWER(-2,3)' => -8.0,
		'=POWER(4,0.5)' => 2.0,
		'=POWER(A1,2)-A1^2' => 0.0,
		'=POWER(0,0)' => array('error' => '#NUM!'),
		'=POWER(0,-1)' => array('error' => '#DIV/0!'),
		'=POWER(-8,1/3)' => array('error' => '#NUM!'),
		'=POWER(10,400)' => array('error' => '#NUM!'),
		'=POWER(C1,2)' => array('error' => '#VALUE!'),
		'=POWER(2,G1)' => array('error' => '#N/A'),
		'=MOD(7,3)' => 1.0,
		'=MOD(-7,3)' => 2.0,
		'=MOD(7,-3)' => -2.0,
		'=MOD(-7,-3)' => -1.0,
		'=MOD(H1,I1)' => 2.0,
		'=MOD(6,3)' => 0.0,
		'=MOD(-6,3)' => 0.0,
		'=MOD(0,3)' => 0.0,
		'=MOD(5.5,2)' => 1.5,
		'=MOD(5,0)' => array('error' => '#DIV/0!'),
		'=MOD(5,J1)' => array('error' => '#DIV/0!'),
		'=MOD(5,D1)' => array('error' => '#DIV/0!'),
		'=MOD(C1,2)' => array('error' => '#VALUE!'),
		'=MOD(G1,0)' => array('error' => '#N/A'),
		'=PRODUCT(A2:F2)' => 30.0,
		'=PRODUCT(A2:F2,2)' => 60.0,
		'=PRODUCT(2,-3)' => -6.0,
		'=PRODUCT(E1,2)' => 2.0,
		'=PRODUCT(-E1,2)' => -8.0,
		'=PRODUCT(B2:C2)' => 0.0,
		'=PRODUCT(D1)' => 0.0,
		'=PRODUCT(A2:A4)' => array('error' => '#DIV/0!'),
		'=PRODUCT(1E200,1E200)' => array('error' => '#NUM!'),
		'=MEDIAN(A2:F2)' => 3.0,
		'=MEDIAN(A3:D3)' => 2.0,
		'=MEDIAN(A3:B3,D3,10)' => 3.0,
		'=MEDIAN(1,2,3,4)' => 2.5,
		'=MEDIAN(5)' => 5.0,
		'=MEDIAN(H1,I1)' => -2.0,
		'=MEDIAN(B2:C2)' => array('error' => '#NUM!'),
		'=MEDIAN(A3:A4)' => array('error' => '#DIV/0!'),
		'=MEDIAN(C1)' => array('error' => '#NUM!'),
		'=ROUND(PRODUCT(A2:F2)/MEDIAN(A3:D3)*1.005,1)' => 15.1,
	);

	return array($cells, $cases);
}

/**
 * The operator, comparison, condition and number function cases: [cells,
 * [text => value]] each, run here and through the browser's twin.
 */
function office_formula_test_value_sheets()
{
	return array(office_formula_test_operator_cases(), office_formula_test_comparison_cases(), office_formula_test_condition_cases(), office_formula_test_number_cases());
}

function test_office_formula_operators_comparisons_and_conditions_as_excel()
{
	foreach (office_formula_test_value_sheets() as $sheet) {
		list($cells, $cases) = $sheet;

		foreach ($cases as $text => $expected) {
			pg_assert_same($expected, office_formula_test_value($text, $cells), $text);
		}
	}
}

function test_office_formula_cells_it_reads()
{
	pg_assert_same(array(array(1, 0, 1, 0), array(2, 1, 9, 3)), pg_office_formula_cells(pg_office_formula_parse('=A1+SUM(B2:D9)')), 'a cell and a range');
	pg_assert_same(array(array(1, 0, 3, 1)), pg_office_formula_cells(pg_office_formula_parse('=SUM(B3:A1,$A$1:$B$3)')), 'a range typed bottom right first, and the same range again, once');
	pg_assert_same(array(array(1, 0, 1, 0)), pg_office_formula_cells(pg_office_formula_parse('=A1+$A$1')), 'one cell once');
	pg_assert_same(array(), pg_office_formula_cells(pg_office_formula_parse('=1+2')), 'no cell');

	$tree = pg_office_formula_parse('=SUM(B2:C4)*A1');
	pg_assert_true(pg_office_formula_reads($tree, 3, 2), 'C3 is read');
	pg_assert_true(pg_office_formula_reads($tree, 1, 0), 'A1 is read');
	pg_assert_false(pg_office_formula_reads($tree, 5, 2), 'C5 is not read');
	pg_assert_false(pg_office_formula_reads($tree, 2, 0), 'A2 is not read');
}

function test_office_formula_arithmetic_as_excel()
{
	$cells = array(
		1 => array(0 => 10.0, 1 => 4, 2 => 'abc', 3 => '5', 4 => true, 5 => false),
		2 => array(0 => ' 2.5 ', 1 => '50%', 2 => '', 3 => array('error' => '#N/A')),
	);

	$cases = array(
		'=1+2*3' => 7.0,
		'=(1+2)*3' => 9.0,
		'=10/4' => 2.5,
		'=10-4-3' => 3.0,
		'=24/4/3' => 2.0,
		'=-A1*2' => -20.0,
		'=2*-3' => -6.0,
		'=1--1' => 2.0,
		'=A1+B1' => 14.0,
		'=A1+Z99' => 10.0,
		'=A1*Z99' => 0.0,
		'=D1+1' => 6.0,
		'=A2*2' => 5.0,
		'=B2*10' => 5.0,
		'=E1+1' => 2.0,
		'=F1+1' => 1.0,
		'=C2+1' => 1.0,
		'=C1+1' => array('error' => '#VALUE!'),
		'=-C1' => array('error' => '#VALUE!'),
		'=A1/0' => array('error' => '#DIV/0!'),
		'=A1/Z99' => array('error' => '#DIV/0!'),
		'=0/0' => array('error' => '#DIV/0!'),
		'=1/0+C1' => array('error' => '#DIV/0!'),
		'=C1+1/0' => array('error' => '#VALUE!'),
		'=D2+1' => array('error' => '#N/A'),
		'=1E300*1E300' => array('error' => '#NUM!'),
		'=-0' => 0.0,
	);

	foreach ($cases as $text => $expected) {
		pg_assert_same($expected, office_formula_test_value($text, $cells), $text);
	}

	// Only the ASCII white space is passed over around a number in a text,
	// as Excel does: a no-break space (pasted from a web page) is #VALUE!.
	$spaces = array(1 => array(0 => "5\xC2\xA0", 1 => "\t5\n", 2 => "\xE2\x80\x835"));
	pg_assert_same(array('error' => '#VALUE!'), office_formula_test_value('=A1+1', $spaces), 'a no-break space');
	pg_assert_same(6.0, office_formula_test_value('=B1+1', $spaces), 'a tab and a line break');
	pg_assert_same(array('error' => '#VALUE!'), office_formula_test_value('=C1+1', $spaces), 'an em space');
}

function test_office_formula_one_reference_gives_the_cell_as_it_is()
{
	$cells = array(1 => array(0 => 'abc', 1 => true, 2 => 7, 3 => array('error' => '#DIV/0!'), 4 => '5'));

	pg_assert_same('abc', office_formula_test_value('=A1', $cells), 'a text');
	pg_assert_same(true, office_formula_test_value('=B1', $cells), 'a logical value');
	pg_assert_same(7.0, office_formula_test_value('=C1', $cells), 'a number');
	pg_assert_same(array('error' => '#DIV/0!'), office_formula_test_value('=D1', $cells), 'an error');
	pg_assert_same('5', office_formula_test_value('=E1', $cells), 'a text that reads as a number stays a text');
	pg_assert_same(0.0, office_formula_test_value('=Z9', $cells), 'an empty cell is 0');
	pg_assert_same('abc', office_formula_test_value('=(A1)', $cells), 'in brackets');
	pg_assert_same(-1.0, office_formula_test_value('=-B1', $cells), 'with a minus it is arithmetic');

	// Excel's leading plus does nothing: =+A1 is still the cell as it is.
	pg_assert_same('abc', office_formula_test_value('=+A1', $cells), 'a leading plus keeps the text');
	pg_assert_same(true, office_formula_test_value('=+(B1)', $cells), 'a leading plus before brackets keeps the logical value');
	pg_assert_same('5', office_formula_test_value('=(+E1)', $cells), 'a leading plus inside brackets keeps the text');
	pg_assert_same(0.0, office_formula_test_value('=++Z9', $cells), 'two pluses and an empty cell give 0');
	pg_assert_same(array('error' => '#VALUE!'), office_formula_test_value('=+A1+0', $cells), 'with an operator it is arithmetic');
}

function test_office_formula_functions_as_excel()
{
	// A1:A5 = 1, "x", TRUE, empty, 4; B1:B3 = "3", 6, empty; C1 = #DIV/0!.
	$cells = array(
		1 => array(0 => 1.0, 1 => '3', 2 => array('error' => '#DIV/0!')),
		2 => array(0 => 'x', 1 => 6.0),
		3 => array(0 => true),
		5 => array(0 => 4.0),
	);

	$cases = array(
		'=SUM(A1:A5)' => 5.0,
		'=AVERAGE(A1:A5)' => 2.5,
		'=MIN(A1:A5)' => 1.0,
		'=MAX(A1:A5)' => 4.0,
		'=COUNT(A1:A5)' => 2.0,
		'=SUM(A1:B5)' => 11.0,
		'=COUNT(A1:B5)' => 3.0,
		'=SUM(A1,B1,B2)' => 7.0,
		'=SUM(A1:A5,10,2*3)' => 21.0,
		'=AVERAGE(A1:A5,6)' => 11.0 / 3,
		'=SUM(B1+1)' => 4.0,
		'=SUM(A2+1)' => array('error' => '#VALUE!'),
		'=COUNT(A2+1,A1)' => 1.0,
		'=COUNT(1,2,3)' => 3.0,
		'=SUM(D1:D9)' => 0.0,
		'=MIN(D1:D9)' => 0.0,
		'=MAX(A2:A3)' => 0.0,
		'=COUNT(D1:D9)' => 0.0,
		'=AVERAGE(D1:D9)' => array('error' => '#DIV/0!'),
		'=AVERAGE(A2)' => array('error' => '#DIV/0!'),
		'=SUM(A1:C1)' => array('error' => '#DIV/0!'),
		'=MAX(A1:C5)' => array('error' => '#DIV/0!'),
		'=COUNT(A1:C5)' => 3.0,
		'=SUM(A5:A1)' => 5.0,
		'=SUM((A1:A5))' => 5.0,
		'=MAX(-5,-2,-9)' => -2.0,
		'=MIN(A1:A5,-1)' => -1.0,
		'=SUM(A1:A5)/COUNT(A1:A5)' => 2.5,
		'=SUM(A1:XFD1048576)' => array('error' => '#DIV/0!'),
		'=SUM(A1:B1048576)' => 11.0,
	);

	foreach ($cases as $text => $expected) {
		pg_assert_same($expected, office_formula_test_value($text, $cells), $text);
	}
}

function test_office_formula_number_text()
{
	$cases = array(
		array(0.0, '0'), array(5.0, '5'), array(-13753.14, '-13753.14'), array(0.1 + 0.2, '0.3'), array(1e15, '1E+15'),
		array(123456789012345.0, '123456789012345'), array(1.5e-7, '1.5E-07'), array(2.0 / 3, '0.666666666666667'),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[1], pg_office_formula_number_text($case[0]), (string) $case[1]);
	}
}

function test_office_formula_saved_workbooks_give_the_stored_result()
{
	$root = dirname(__FILE__) . '/fixtures/';
	$seen = 0;

	foreach (array('erp_bank/statement.xlsx', 'sheet_read/book.xlsx') as $file) {
		list($cells, $formulas) = office_formula_test_sheet($root . $file);

		foreach ($formulas as $place => $formula) {
			$tree = pg_office_formula_parse($formula[0]);

			if ($tree === null) {
				continue;
			}

			$value = pg_office_formula_value($tree, $cells);

			if (is_float($value)) {
				// The program stores 15 significant digits.
				$value = (float) sprintf('%.15G', $value);
			}

			pg_assert_same($formula[1], $value, $file . ' ' . $place . ' =' . $formula[0]);
			$seen++;
		}
	}

	pg_assert_same(3, $seen, 'SUM(D6:D9), B2*2 and 1/0 are worked out again');
	pg_assert_same(null, pg_office_formula_parse('"A"&"B"'), 'a joined text is not simple');
	pg_assert_same(null, pg_office_formula_parse('TRUE()'), 'TRUE() is not simple');
}

function test_office_formula_small_range_of_a_large_sheet_in_time()
{
	// 20000 rows of 10 cells, the size of sheet a save works out: a range
	// of two cells was read by visiting every row of the sheet, so 5000
	// row sums (=SUM(A1:B1) …) took seconds.
	$cells = array();

	for ($row = 1; $row <= 20000; $row++) {
		for ($column = 0; $column < 10; $column++) {
			$cells[$row][$column] = (float) $row;
		}
	}

	$cells[3][1] = 'abc';
	$cells[4][0] = '';
	$started = microtime(true);
	$total = 0.0;

	for ($row = 1; $row <= 5000; $row++) {
		$total += pg_office_formula_value(pg_office_formula_parse('=SUM(A' . $row . ':B' . $row . ')'), $cells);
	}

	$seconds = microtime(true) - $started;

	pg_assert_same(25005000.0 - 3.0 - 4.0, $total, 'the row sums, text and an empty cell left out');
	pg_assert_true($seconds < 0.8, 'worked out in ' . round($seconds, 2) . ' s');
	pg_assert_same(array(1.0, 2.0, 3.0, 4.0, 5.0), pg_office_formula_area_values(array(2 => array(1 => 3.0, 0 => 2.0), 1 => array(4 => 'x', 0 => 1.0), 3 => array(1 => 5.0, 0 => 4.0)), array(1, 0, 3, 1)), 'row by row, left to right');
	pg_assert_same(array(1.0, 2.0), pg_office_formula_area_values(array(5 => array(16383 => 2.0), 1 => array(0 => 1.0)), array(1, 0, 1048576, 16383)), 'a whole sheet: only the cells given');
}
