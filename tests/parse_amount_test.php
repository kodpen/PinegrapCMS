<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for reading a typed amount (pg_parse_amount() and
 * pg_normalize_amount() in includes/fn/ecommerce.php): one mark with three
 * digits after it is a thousands group only when one to three digits with
 * no leading zero stand before it; otherwise it is the decimal mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_parse_amount_three_decimals_that_cannot_be_a_group()
{
	$s = pg_number_separators();
	$other = ($s['decimal'] === '.') ? ',' : '.';

	foreach (array('.', ',') as $mark) {
		pg_assert_same(0.025, pg_parse_amount('0' . $mark . '025'), '0' . $mark . '025: a leading 0 never starts a group');
		pg_assert_same(0.025, pg_parse_amount($mark . '025'), $mark . '025: nothing before the mark');
		pg_assert_same(1234.567, pg_parse_amount('1234' . $mark . '567'), '1234' . $mark . '567: four digits before the mark');
		pg_assert_same(-0.025, pg_parse_amount('-0' . $mark . '025'), '-0' . $mark . '025: the sign kept aside');
		pg_assert_same(-1234.567, pg_parse_amount('-1234' . $mark . '567'), '-1234' . $mark . '567: negative, four digits');
		pg_assert_same(0.025, pg_parse_amount('00' . $mark . '025'), '00' . $mark . '025: leading zeros');
	}

	pg_assert_same('0.025', pg_normalize_amount('0' . $other . '025'), 'normalized with the other mark');
	pg_assert_same('1234.567', pg_normalize_amount('1234' . $other . '567'), 'normalized, four digits');
	pg_assert_same('-0.025', pg_normalize_amount('-0' . $other . '025'), 'normalized, negative');
}

function test_parse_amount_real_thousands_groups_stay()
{
	$s = pg_number_separators();
	$other = ($s['decimal'] === '.') ? ',' : '.';

	pg_assert_same(1234.0, pg_parse_amount('1' . $other . '234'), 'one digit and a group of the other mark');
	pg_assert_same(12345.0, pg_parse_amount('12' . $other . '345'), 'two digits and a group');
	pg_assert_same(123456.0, pg_parse_amount('123' . $other . '456'), 'three digits and a group');
	pg_assert_same(-1500.0, pg_parse_amount('-1' . $other . '500'), 'negative group');
	pg_assert_same(1.234, pg_parse_amount('1' . $s['decimal'] . '234'), 'the panel decimal mark stays a decimal');
	pg_assert_same(1234567.0, pg_parse_amount('1.234.567'), 'a mark seen twice groups');
	pg_assert_same(1234.56, pg_parse_amount('1.234,56'), 'both marks: the last one is decimal');
	pg_assert_same(1234.5, pg_parse_amount('1234,5'), 'one digit after the mark');
	pg_assert_same(0.0, pg_parse_amount(''), 'empty');
}
