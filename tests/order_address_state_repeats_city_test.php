<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the city line of the site's order documents (Order Summary and
 * its lists, the order's designer tokens, the legal documents and the
 * printed order documents): a province named like its city is written once
 * also when one of the two is typed in Turkish capitals, as a district that
 * repeats the city already is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_address_state_repeats_city_in_turkish_capitals()
{
	pg_assert_true(pg_order_view_same_place('Aydın', 'AYDIN'), 'dotless i in capitals');
	pg_assert_true(pg_order_view_same_place('İzmir', 'IZMIR'), 'capital I typed without its dot');
	pg_assert_true(pg_order_view_same_place('Diyarbakır', 'DİYARBAKIR'), 'dotted capital İ');
	pg_assert_true(pg_order_view_same_place('Ankara', 'ankara'), 'plain case');
	pg_assert_true(pg_order_view_same_place(' Ankara ', 'Ankara'), 'spaces around');
	pg_assert_false(pg_order_view_same_place('İstanbul', 'Kadıköy'), 'another place');
	pg_assert_false(pg_order_view_same_place('', 'Ankara'), 'no state');
}

function test_order_address_order_summary_city_line_writes_the_province_once()
{
	pg_assert_same(array('09100 AYDIN'), pg_address_lines(array('zip_code' => '09100', 'city' => 'AYDIN', 'state' => 'Aydın')), 'Aydın / AYDIN');
	pg_assert_same(array('35210 IZMIR'), pg_address_lines(array('zip_code' => '35210', 'city' => 'IZMIR', 'state' => 'İzmir')), 'İzmir / IZMIR');
	pg_assert_same(array('34710 Kadıköy İstanbul'), pg_address_lines(array('zip_code' => '34710', 'city' => 'Kadıköy', 'state' => 'İstanbul')), 'another province is kept');
}

function test_order_address_legal_document_city_line_writes_the_province_once()
{
	pg_assert_same(array('09100 AYDIN'), pg_address_lines(array('zip_code' => '09100', 'city' => 'AYDIN', 'state' => 'Aydın')), 'Aydın / AYDIN');
	pg_assert_same(array('21100 DİYARBAKIR'), pg_address_lines(array('zip_code' => '21100', 'city' => 'DİYARBAKIR', 'state' => 'Diyarbakır')), 'Diyarbakır / DİYARBAKIR');
	pg_assert_same(array('06100 Ankara'), pg_address_lines(array('zip_code' => '06100', 'city' => 'Ankara', 'state' => 'ankara')), 'plain case still');
}

function test_order_address_billing_city_line_uses_the_shared_comparison()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');

	pg_assert_true(strpos($source, "mb_strtolower(trim((string)\$order['billing_state']))") === false, 'no plain lower-case comparison of the billing province');
	pg_assert_contains("pg_address_of(\$order, 'billing_')", $source, 'the billing address asks the one function');
}
