<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog listing's price filter bounds
 * (pg_catalog_price_filter_minor() in includes/fn/widgets_catalog.php): the
 * visitor's whole-number range, divided by the display rate, becomes base
 * minor units without float noise pushing a bound one cent outward.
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
