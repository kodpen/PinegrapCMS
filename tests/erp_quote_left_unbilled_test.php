<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the part of a sales quote its invoice leaves out, and for the
 * example a time box shows in each language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

/** A quote of 1,170.89 EUR invoiced as far as 881.36, with fields replaced. */
function erp_quote_left_unbilled_row($fields = array())
{
	return $fields + array('status' => 'invoiced', 'valid_until' => '2099-01-01', 'currency' => 'EUR', 'grand_total' => '117089',
		'invoice_status' => 'issued', 'invoice_currency' => 'EUR', 'invoice_grand_total' => '88136');
}

// Two of three languages taken off the draft: the rest is named.
function test_quote_left_unbilled_is_the_rest_of_the_quote()
{
	pg_assert_same(28953, erp_quote_left_unbilled(erp_quote_left_unbilled_row()));
	pg_assert_same(28953, erp_quote_left_unbilled(erp_quote_left_unbilled_row(array('invoice_status' => 'draft'))));
}

// Nothing where the whole quote, or more, was invoiced, or nothing yet.
function test_quote_left_unbilled_is_nothing_otherwise()
{
	foreach (array(
		array('invoice_grand_total' => '117089'),
		array('invoice_grand_total' => '120000'),
		array('invoice_status' => 'cancelled'),
		array('invoice_status' => '', 'invoice_currency' => null, 'invoice_grand_total' => null),
		array('status' => 'accepted', 'invoice_status' => '', 'invoice_grand_total' => null),
		array('invoice_currency' => 'USD'),
	) as $fields) {
		pg_assert_same(0, erp_quote_left_unbilled(erp_quote_left_unbilled_row($fields)), json_encode($fields));
	}
}

// The quote screen says it.
function test_quote_screen_names_what_is_left_unbilled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');

	pg_assert_true(strpos($source, 'erp_quote_left_unbilled($quote)') !== false);
}

// The example of a time box is written with letters its language has: h and m
// in English, s and d (saat, dakika) in Turkish alone. Each is read as 1:30.
function test_time_box_example_fits_the_language()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

	pg_assert_same(1, substr_count($source, "lang('1h 30m, 90, 1:30')"));
	pg_assert_same(0, preg_match("/lang\\('[^']*1s 30d/", $source));
	pg_assert_same(90, ws_task_time_parse('1h 30m'));

	foreach (array('tr' => '1s 30d', 'de' => '1h 30m', 'es' => '1h 30m', 'fr' => '1h 30m') as $language => $example) {
		$texts = (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/0.json'), true);
		pg_assert_same($example . ', 90, 1:30', (string) ($texts['1h 30m, 90, 1:30'] ?? ''), $language);
		pg_assert_same(90, ws_task_time_parse($example));
	}
}
