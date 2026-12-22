<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the helpers that tell a number a spreadsheet damaged when it
 * saved an exported file: Excel and LibreOffice read 00123 as the number
 * 123, and Excel saves a number of twelve digits or more as shown,
 * 1,23457E+15. An import that took the cell as typed added a second key
 * code beside the first and wrote the short phone and postal code over the
 * stored ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_pg_sheet_shortened_number_knows_the_scientific_form()
{
	foreach (array('1,23457E+15', '1.23457E+15', '1,00E+05', '9,05321E+11', '1E+12', '1.23456789012346E+018', '1.2e+15') as $cell) {
		pg_assert_true(pg_sheet_shortened_number($cell), $cell . ' is a shortened number');
	}

	foreach (array('', '123', '00123', 'E+15', '1E5', 'YAZ25', '12,5', '1,5E+3x', '12E+05', 'A1E+05') as $cell) {
		pg_assert_false(pg_sheet_shortened_number($cell), '"' . $cell . '" is not');
	}
}

function test_pg_sheet_damaged_number_compares_with_the_stored_value()
{
	$damaged = array(
		array('6100', '06100'), array('5321112233', '05321112233'), array('123', '00123'),
		array('905321112233', '+905321112233'), array('9,05321E+11', '905321112233'), array('9.05321E+11', '+905321112233'),
		array('1,23457E+15', '1234567890123456'), array('1,00E+05', '100000'), array('0', '000'),
	);
	foreach ($damaged as $case) {
		pg_assert_true(pg_sheet_damaged_number($case[0], $case[1]), $case[0] . ' is what a spreadsheet left of ' . $case[1]);
	}

	$changed = array(
		array('06100', '06100'), array('6200', '06100'), array('06100', '6100'), array('', '06100'), array('6100', ''),
		array('6100', '0 6100'), array('9,05322E+11', '905321112233'), array('9,05321E+12', '905321112233'),
		array('ABC', '0ABC'), array('0', ''),
	);
	foreach ($changed as $case) {
		pg_assert_false(pg_sheet_damaged_number($case[0], $case[1]), '"' . $case[0] . '" is another value than "' . $case[1] . '"');
	}
}
