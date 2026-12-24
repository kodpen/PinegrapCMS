<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the packing slip's addresses: the recipient's district
 * before the city, the country's name rather than its stored code, and no
 * ", " before an empty state for the recipient and the shop's own address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function packing_slip_address_source()
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/print_packing_slip.php');
}

function test_packing_slip_address_district_read_behind_guard()
{
	$source = packing_slip_address_source();

	pg_assert_contains('(pg_ship_to_district_ready() ? "ship_tos.district," : "")', $source);
	pg_assert_contains("+ \$ship_to, 'slip')", $source);
}

function test_packing_slip_address_country_named()
{
	$source = packing_slip_address_source();

	pg_assert_contains("'country_label' => pg_order_view_country(\$ship_to['country'])", $source);
	pg_assert_contains('pg_organization_address(), pg_order_view_country(ORGANIZATION_COUNTRY))', $source);
	pg_assert_true(strpos($source, "h(\$ship_to['country'])") === false, 'ship-to country printed as its code');
}

function test_packing_slip_address_no_comma_before_empty_state()
{
	$source = packing_slip_address_source();

	pg_assert_true(strpos($source, "h(\$ship_to['city']) . ', ' . h(\$ship_to['state'])") === false, 'recipient: comma before an empty state');
	pg_assert_true(strpos($source, "h(ORGANIZATION_CITY) . ', ' . h(ORGANIZATION_STATE)") === false, 'organization: comma before an empty state');
}

// An address line takes 255 characters: it wraps inside its half of the slip
// instead of squeezing the shipping method beside it or running off the paper.
function test_packing_slip_address_long_line_wraps_in_its_half()
{
	$source = packing_slip_address_source();

	pg_assert_same(1, preg_match('/\.slip_addresses td\s*\{([^}]*)\}/', $source, $rule), 'a rule for the address block');
	pg_assert_contains('overflow-wrap: anywhere', $rule[1] ?? '');
	pg_assert_contains('width: 50%', $rule[1] ?? '');
	pg_assert_contains('<table class="slip_addresses"', $source);
}

// A slip of a cancelled order says so before anything else on the sheet.
function test_packing_slip_names_a_cancelled_order()
{
	$source = packing_slip_address_source();
	$notice = strpos($source, "' . \$output_cancelled . '");

	pg_assert_true($notice !== false && $notice < strpos($source, '<table class="slip_addresses"'), 'the notice opens the slip');
	pg_assert_contains("pg_pick_order_cancelled(\$order['status'])", $source);
}
