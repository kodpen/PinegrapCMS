<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of an order pasted as a list of codes and quantities
 * (includes/fn/pasted_order_list.php): how a line is parted, which product a
 * code names, what is refused rather than guessed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_order_list.php');

// Reads a list against products given as id => code or array(code, mpn, gtin).
function _pasted_list($text, array $codes, $separators = null, &$asked = null)
{
	$rows = array();

	foreach ($codes as $id => $code) {
		$code = (array) $code + array('', '', '');
		$rows[$id] = array('id' => (string) $id, 'name' => $code[0], 'mpn' => $code[1], 'gtin' => $code[2], 'short_description' => 'Part ' . $id);
	}

	$asked = 0;

	return pg_pasted_list_read(pg_pasted_list_clean($text), function ($wanted) use ($rows, &$asked) {
		$asked++;
		return $rows;
	}, $separators ?: array('decimal' => ',', 'thousands' => '.'));
}

// One line as "state", or "product×quantity" when it was found.
function _pasted_line($line, array $codes, $separators = null)
{
	$read = _pasted_list($line, $codes, $separators);
	$line = $read['lines'][0];

	return ($line['state'] === 'found') ? $line['product'] . '×' . $line['quantity'] : $line['state'];
}

function test_pasted_list_separators()
{
	foreach (array("AB-1200\t3", 'AB-1200;3', 'AB-1200 ; 3', 'AB-1200,3', 'AB-1200, 3', 'AB-1200 3', 'AB-1200    3', "AB-1200\u{00A0}3", 'ab-1200 3', 'AB-1200 3;', "\"AB-1200\"\t3", "\tAB-1200\t3") as $line) {
		pg_assert_same('7×3', _pasted_line($line, array(7 => 'AB-1200')), json_encode($line));
	}

	foreach (array('AB-1200', "AB-1200\t", 'AB-1200;', 'AB-1200,', ' AB-1200 ', "\u{FEFF}AB-1200") as $line) {
		pg_assert_same('7×1', _pasted_line($line, array(7 => 'AB-1200')), 'left out is 1: ' . json_encode($line));
	}
}

function test_pasted_list_code_holding_separators()
{
	pg_assert_same('1×3', _pasted_line('AB 1200 3', array(1 => 'AB 1200')));
	pg_assert_same('1×1', _pasted_line('AB 1200', array(1 => 'AB 1200')));
	pg_assert_same('1×3', _pasted_line('AB,1200,3', array(1 => 'AB,1200')));
	pg_assert_same('1×3', _pasted_line('12.50.7 3', array(1 => '12.50.7')));
	pg_assert_same('1×3', _pasted_line('ab1200 3', array(1 => 'AB-1200')), 'the signs aside');
	pg_assert_same('1×1', _pasted_line('ab1200 3', array(1 => 'AB-1200/3')), 'the blank stands for the slash');
	pg_assert_same('1×2', _pasted_line('1/2" BORU;2', array(1 => '1/2" BORU')));
}

function test_pasted_list_code_that_looks_like_a_quantity()
{
	pg_assert_same('1×1', _pasted_line('1200', array(1 => '1200')));
	pg_assert_same('1×5', _pasted_line('1200 5', array(1 => '1200')));
	pg_assert_same('1×5', _pasted_line("1200\t5", array(1 => '1200', 2 => '5')));
	pg_assert_same('unknown', _pasted_line('5 1200', array(1 => '1200')), 'the code stands first');
}

function test_pasted_list_two_readings_are_not_guessed()
{
	$codes = array(1 => 'AB', 2 => 'AB-1200');
	pg_assert_same('ways', _pasted_line('AB 1200', $codes));
	pg_assert_same('2×1', _pasted_line('AB 1200;1', $codes), 'a semicolon settles it');
	pg_assert_same('1×1200', _pasted_line("AB\t1200", $codes));
	pg_assert_same('2×1', _pasted_line("AB 1200\t", $codes), 'an empty quantity cell too');

	$read = _pasted_list('AB 1200', $codes);
	$text = pg_pasted_list_line_text($read['lines'][0], $read['products']);
	pg_assert_contains('AB 1200 × 1', $text);
	pg_assert_contains('AB × 1200', $text);
}

// Numbered codes: AB-12 beside AB-122.
function test_pasted_list_code_written_out_before_one_without_its_signs()
{
	$codes = array(1 => 'AB-12', 2 => 'AB-122', 3 => 'AB-122/3');
	pg_assert_same('1×2', _pasted_line('AB-12 2', $codes));
	pg_assert_same('2×3', _pasted_line('ab-122 3', $codes));
	pg_assert_same('2×1', _pasted_line('AB122', $codes));
	pg_assert_same('ways', _pasted_line('AB122 3', $codes), 'neither is written so');
	pg_assert_same('ways', _pasted_line('AB 12 3', array(1 => 'AB 12', 2 => 'AB 12 3')), 'both are');
	pg_assert_same('quantity', _pasted_line('AB-12 0', array(1 => 'AB-12', 2 => 'AB-120')), 'no silent 1 of another part');
}

function test_pasted_list_two_products_with_one_code()
{
	$read = _pasted_list("X-900 2\nY-1 1", array(1 => array('A-1', 'X-900'), 2 => array('X-900'), 3 => 'Y-1'));
	pg_assert_same('several', $read['lines'][0]['state']);
	pg_assert_same(array(3 => 1), $read['items'], 'none of the two is taken');
	$text = pg_pasted_list_line_text($read['lines'][0], $read['products']);
	pg_assert_contains('A-1 - Part 1', $text);
	pg_assert_contains('X-900 - Part 2', $text);
}

function test_pasted_list_turkish_letters_and_numbers_of_the_maker()
{
	foreach (array('KALIP-10', 'KALİP-10', 'kalıp-10', 'kalip 10') as $code) {
		pg_assert_same('1×2', _pasted_line($code . ';2', array(1 => 'KALIP-10')), $code);
	}

	pg_assert_same('1×2', _pasted_line('ŞASE-7;2', array(1 => 'şase-7')));
	pg_assert_same('1×2', _pasted_line('MPN-55;2', array(1 => array('A', 'mpn 55'))));
	pg_assert_same('1×2', _pasted_line('036000291452;2', array(1 => array('A', '', '0036000291452'))), 'a UPC is the EAN');
	pg_assert_same('1×2', _pasted_line('0036000291452;2', array(1 => array('A', '', '36000291452'))));
	pg_assert_same('unknown', _pasted_line('000000000000;2', array(1 => 'A')), 'a product without a GTIN');
}

function test_pasted_list_quantities()
{
	foreach (array('0', '-3', '2,5', '2.5', '1e3', 'abc', '9999999999') as $quantity) {
		pg_assert_same('quantity', _pasted_line('AB-1200;' . $quantity, array(1 => 'AB-1200')), $quantity);
	}

	foreach (array('AB-1200 2,5', 'AB-1200,2,5', 'AB-1200, 2,5', 'AB-1200 -3', 'AB-1200 0', 'AB-1200, abc', 'AB-1200,Conta,2,5', 'AB-1200, Conta, 2,5') as $line) {
		pg_assert_same('quantity', _pasted_line($line, array(1 => 'AB-1200')), $line);
	}

	pg_assert_same('1×1250', _pasted_line('AB-1200 1.250', array(1 => 'AB-1200')));
	pg_assert_same('1×1250', _pasted_line('AB-1200,1,250', array(1 => 'AB-1200'), array('decimal' => '.', 'thousands' => ',')));
	pg_assert_same('quantity', _pasted_line('AB-1200;1.250', array(1 => 'AB-1200'), array('decimal' => '.', 'thousands' => ',')));
}

function test_pasted_list_three_columns()
{
	foreach (array("AB-1200\tKapak contası\t3", 'AB-1200;Kapak contası;3', 'AB-1200,Kapak contası,3', 'AB-1200, Conta M8, 3', "AB-1200\t\t3", "AB-1200\t3\t\t") as $line) {
		pg_assert_same('1×3', _pasted_line($line, array(1 => 'AB-1200')), $line);
	}

	pg_assert_same('1×1', _pasted_line("AB-1200\tKapak contası\t", array(1 => 'AB-1200')), 'an empty quantity cell');
	pg_assert_same('2×3', _pasted_line('AB,1200X,3', array(1 => 'AB', 2 => 'AB,1200X')), 'the longer code before a name');
}

function test_pasted_list_same_code_twice_and_line_ends()
{
	$read = _pasted_list("Stok Kodu\tAdet\r\nAB-1200\t3\r\n\r\nab1200\t2\rCD-1\r\nZZ-9\t1\r\n", array(1 => 'AB-1200', 2 => 'CD-1'), null, $asked);
	pg_assert_same(array(1 => 5, 2 => 1), $read['items']);
	pg_assert_same(array('heading', 'found', 'found', 'found', 'unknown'), array_column($read['lines'], 'state'));
	pg_assert_same("ZZ-9\t1", $read['lines'][4]['text'], 'as it was typed');
	pg_assert_same(1, $asked, 'one question for the whole list');

	$read = _pasted_list("AB;999999999\nAB;1\nCD;1", array(1 => 'AB', 2 => 'CD'));
	pg_assert_same(array(2 => 1), $read['items'], 'a sum no box takes');
	pg_assert_same('quantity', $read['lines'][1]['state']);
}

function test_pasted_list_heading_is_the_first_line_only()
{
	$read = _pasted_list("AB-1\nKod;Adet", array(1 => 'AB-1'));
	pg_assert_same('unknown', $read['lines'][1]['state']);
	pg_assert_same('unknown', _pasted_line('Kod;Adet', array(1 => 'AB-1')), 'a line that stands alone');
	$read = _pasted_list("CONTA\nAB-1", array(1 => 'AB-1'));
	pg_assert_same('unknown', $read['lines'][0]['state'], 'one word is a code');
}

function test_pasted_list_limits()
{
	$read = _pasted_list(str_repeat("AB-1\n", 500), array(1 => 'AB-1'));
	pg_assert_same(array(1 => 500), $read['items']);

	$read = _pasted_list(str_repeat("AB-1\n", 501), array(1 => 'AB-1'), null, $asked);
	pg_assert_contains('501', $read['problem']);
	pg_assert_same(array(), $read['lines'], 'nothing is read');
	pg_assert_same(0, $asked, 'and nothing asked');

	pg_assert_true(_pasted_list(" \r\n\t", array())['problem'] !== '', 'an empty box');
	pg_assert_same('unknown', _pasted_line(str_repeat('A1 ', 200), array(1 => 'A1')), 'no code is that long');
	pg_assert_same('', pg_pasted_list_clean(array('x')), 'an array is no text');
	pg_assert_same('unknown', _pasted_line("\xFF\xFE", array(1 => 'A1')), 'broken bytes');
}

// The one query: every code in its three columns, escaped.
function test_pasted_list_query()
{
	$sql = pg_pasted_list_codes_sql(array("O'R-10", '036000291452'), 'utf8mb4');
	pg_assert_contains("products.name IN ('O\\'R-10', '036000291452')", $sql);
	pg_assert_contains("products.mpn IN (", $sql);
	pg_assert_contains("IN ('00036000291452')", $sql, 'fourteen digits');
	pg_assert_same('(1 = 0)', pg_pasted_list_codes_sql(array(), 'utf8mb4'));
	pg_assert_same(false, strpos($sql, 'barcode'), 'the shop\'s own barcodes stay unasked');
}
