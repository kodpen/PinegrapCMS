<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog listing's price filter bounds
 * in includes/fn/widgets_catalog.php: the typed text is read with its cents
 * (pg_catalog_price_filter_amount()), and the range, divided by the display
 * rate, becomes base minor units without float noise pushing a bound one cent
 * outward (pg_catalog_price_filter_minor()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 11 / 10 * 100 is 110.00000000000001 in floats: "at most 1.10" must stay 110.
function test_catalog_price_filter_upper_bound_ignores_float_noise()
{
	pg_assert_same(110, pg_catalog_price_filter_minor(11, 10.0, true));
}

// The same noise below an exact cent must not drop the lower bound a cent.
function test_catalog_price_filter_lower_bound_ignores_float_noise()
{
	pg_assert_same(70, pg_catalog_price_filter_minor(7, 10.0, false));
	pg_assert_same(110, pg_catalog_price_filter_minor(11, 10.0, false));
}

// A real fraction of a cent still widens the range to the next whole cent.
function test_catalog_price_filter_real_fraction_widens_the_range()
{
	pg_assert_same(334, pg_catalog_price_filter_minor(1, 0.3, true));
	pg_assert_same(333, pg_catalog_price_filter_minor(1, 0.3, false));
}

// Base currency: the typed amount in cents.
function test_catalog_price_filter_base_currency()
{
	pg_assert_same(2500, pg_catalog_price_filter_minor(25, 1.0, true));
	pg_assert_same(2500, pg_catalog_price_filter_minor(25, 1.0, false));
	pg_assert_same(0, pg_catalog_price_filter_minor(0, 1.0, false));
}

// The cents count, written with a point or a comma; an address shared while
// the filter took whole amounts only reads as before.
function test_catalog_price_filter_reads_the_typed_amount()
{
	foreach (array(
		'25' => 25.0, '0' => 0.0, '12.50' => 12.5, '12,50' => 12.5, ' 12,5 ' => 12.5, ',5' => 0.5,
		'1.234,56' => 1234.56, '1,234.56' => 1234.56, '1e3' => 1000.0, '-5' => 0.0,
	) as $typed => $amount) {
		pg_assert_same($amount, pg_catalog_price_filter_amount((string) $typed), '"' . $typed . '"');
	}

	pg_assert_same(0.13, pg_catalog_price_filter_amount('0.125'), 'rounded to the cent');
	pg_assert_same(1e12, pg_catalog_price_filter_amount('9e99'), 'held to a sum the query can carry');

	foreach (array('', '  ', 'abc', '.', array('5'), null) as $none) {
		pg_assert_same(null, pg_catalog_price_filter_amount($none), 'no bound');
	}

	pg_assert_same(1250, pg_catalog_price_filter_minor(pg_catalog_price_filter_amount('12,50'), 1.0, false));
	pg_assert_same(1999, pg_catalog_price_filter_minor(pg_catalog_price_filter_amount('19,99'), 1.0, true));
}

// The box is filled with what was read, in the page's own decimal mark, and
// what it shows reads back as the same amount.
function test_catalog_price_filter_shows_the_amount_it_read()
{
	$mark = pg_number_separators()['decimal'];
	pg_assert_same('', pg_catalog_price_filter_text(null));
	pg_assert_same('25', pg_catalog_price_filter_text(25.0));
	pg_assert_same('0', pg_catalog_price_filter_text(0.0));
	pg_assert_same('12' . $mark . '50', pg_catalog_price_filter_text(12.5));

	foreach (array(0.05, 12.5, 1500.0, 1500.25, 1234567.89) as $amount) {
		pg_assert_same($amount, pg_catalog_price_filter_amount(pg_catalog_price_filter_text($amount)));
	}
}

// A number box drops a comma in an English browser and refused the cents.
function test_catalog_price_filter_boxes_take_text()
{
	$html = pg_catalog_price_filter_html('', '12,50', '');
	pg_assert_same(2, substr_count($html, '<input type="text" inputmode="decimal" autocomplete="off"'));
	pg_assert_false(strpos($html, 'type="number"') !== false);
	pg_assert_contains('name="pmin" value="12,50"', $html);
}
