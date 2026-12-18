<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name a design is saved under (includes/fn/designer.php,
 * pg_design_name_variant()): the column holds 100 characters, so a name and
 * the " [n]" a taken name gets must fit in them, or MySQL cuts the end off
 * and the saved name is a different one, perhaps one already in use.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_design_name_variant_short_names()
{
	pg_assert_same('Home', pg_design_name_variant('Home', 1));
	pg_assert_same('Home [2]', pg_design_name_variant('Home', 2));
	pg_assert_same('Home [12]', pg_design_name_variant(' Home ', 12), 'spaces trimmed');
}

function test_design_name_variant_fits_the_column()
{
	$long = str_repeat('a', 100);
	pg_assert_same($long, pg_design_name_variant($long, 1), 'a full name stays whole');
	$v = pg_design_name_variant($long, 2);
	pg_assert_same(100, mb_strlen($v, 'UTF-8'), 'the variant fits in 100');
	pg_assert_same(str_repeat('a', 96) . ' [2]', $v, 'the end of the name makes room for the number');
	pg_assert_same(str_repeat('a', 95) . ' [10]', pg_design_name_variant($long, 10));
	pg_assert_same(str_repeat('b', 100), pg_design_name_variant(str_repeat('b', 130), 1), 'a longer name is cut to 100');
}

function test_design_name_variant_counts_characters_not_bytes()
{
	$long = str_repeat('ğ', 100);
	pg_assert_same($long, pg_design_name_variant($long, 1));
	pg_assert_same(str_repeat('ğ', 96) . ' [2]', pg_design_name_variant($long, 2));
}

function test_design_name_variant_no_space_before_the_number()
{
	// A cut that ends on a space leaves no double space before the number.
	$name = str_repeat('a', 95) . ' bbbb';
	pg_assert_same(str_repeat('a', 95) . ' [2]', pg_design_name_variant($name, 2));
}
