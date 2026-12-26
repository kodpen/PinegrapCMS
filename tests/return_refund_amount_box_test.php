<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund amount box of the return screen (view_return.php): a
 * browser's number box drops a comma it does not read as the decimal mark, so
 * 5,00 was sent as 500 and a hundred times the money was given back.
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

// The box sends what was typed, and is filled the way the panel writes an
// amount.
function test_return_refund_amount_box_is_text()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_same(1, preg_match("/output_field\(array\([^\n]*'name' => 'refund_amount'[^\n]*/", $source, $box), 'the box is drawn');
	pg_assert_contains("'type' => 'text'", $box[0]);
	pg_assert_contains("'inputmode' => 'decimal'", $box[0], 'a phone shows its number keys');
	pg_assert_contains("'autocomplete' => 'off'", $box[0]);
	pg_assert_contains("pg_money_box(\$refund_plan['suggested'], pg_order_amount_currency(\$refund_plan['order'], BASE_CURRENCY_CODE))", $box[0]);
	pg_assert_false(strpos($source, "'type' => 'number'"), 'no other number box on the screen');
}

// What the server makes of an amount as typed: either mark is the decimal
// one, and an amount that could mean two things is refused, never guessed.
function test_return_refund_amount_is_read_as_typed()
{
	pg_assert_same(500, pg_return_amount_cents('5,00'));
	pg_assert_same(500, pg_return_amount_cents('5.00'));
	pg_assert_same(120000, pg_return_amount_cents(pg_format_input_amount(1200)), 'the suggested amount sent back untouched');

	foreach (array('1.234,56', '1,234.56', '1.500', '1,500', 'abc', '', '-5,00') as $typed) {
		pg_assert_same(-1, pg_return_amount_cents($typed), $typed . ' is refused');
	}
}
