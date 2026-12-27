<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for four commerce lists: the verified shipping addresses state
 * filter is named by its label and prints countries in the panel language,
 * the tax zones list words the rate with the translated percent template,
 * the shipping methods list's check marks read "Yes", the orders for contact
 * row button names the screen it opens, and every toolbar landmark is
 * translated.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function commerce_lists_names_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_commerce_lists_names_state_filter_label()
{
	$source = commerce_lists_names_source('view_verified_shipping_addresses.php');

	pg_assert_contains('<label for="state_id"', $source, 'the state filter has its label');
	pg_assert_contains('<select id="state_id" name="state_id"', $source);
}

function test_commerce_lists_names_countries_translated()
{
	$source = commerce_lists_names_source('view_verified_shipping_addresses.php');
	// The list's query and cells are in includes/fn/verified_shipping_address_list_edit.php.
	$cells = commerce_lists_names_source('includes/fn/verified_shipping_address_list_edit.php');

	pg_assert_contains("countries.code AS country_code", $cells);
	pg_assert_contains("foreach (pg_geo_state_option_labels(\$states, \$foreign_states) as \$state)", $source);
	pg_assert_contains("pg_list_label_order(\"COALESCE(countries.code, '')\", \$country_labels)", commerce_lists_names_source('includes/fn/verified_shipping_address_list.php'));
	pg_assert_contains("h(pg_geo_country_label(\$row['country_name'], \$row['country_code']))", $cells);
	pg_assert_true(strpos($cells, "h(\$row['country_name'])") === false, 'raw country name in the Country column');
	pg_assert_true(strpos($source, "h(\$state['country_name'])") === false, 'raw country name in the state filter');
}

function test_commerce_lists_names_tax_rate_percent()
{
	// The list's cells are drawn by includes/fn/tax_zone_list_edit.php.
	$source = commerce_lists_names_source('includes/fn/tax_zone_list_edit.php');

	pg_assert_contains("format_tax_rate(\$row['tax_rate'])", $source);
	pg_assert_contains("lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number(", $source);
	pg_assert_true(strpos($source, "h(\$row['tax_rate']) . '%") === false, 'tax rate printed as stored');
}

function test_commerce_lists_names_shipping_marks_read_yes()
{
	$source = commerce_lists_names_source('includes/fn/shipping_method_list_edit.php');

	pg_assert_true(strpos($source, '<span class="material-icons">task_alt</span>') === false, 'bare task_alt ligature');
	pg_assert_contains("<span class=\"material-icons\" aria-hidden=\"true\">task_alt</span><span class=\"visually-hidden\">' . h(lang('Yes')) . '</span>", $source);
}

function test_commerce_lists_names_orders_for_contact_view_button()
{
	$source = commerce_lists_names_source('includes/fn/contact_order_list.php');

	// The order number is the row's link to the order (no Edit button).
	pg_assert_contains("<a href=\"view_order.php?id=' . \$order_id . '&amp;send_to=' . h(urlencode(\$back)) . '\" data-pg-open>", $source);
	pg_assert_true(strpos($source, "title=\"' . lang('Edit') . '\"") === false, 'row button titled Edit');
}

function test_commerce_lists_names_landmarks_translated()
{
	$paths = array(
		'view_verified_shipping_addresses.php',
		'view_tax_zones.php',
		'view_shipping_methods.php',
		'view_orders_for_contact.php',
	);

	foreach ($paths as $path) {
		$source = commerce_lists_names_source($path);
		pg_assert_true(strpos($source, 'aria-label="Button Bar"') === false, $path . ': literal landmark name');
		// The toolbar's landmark name comes from pg_screen_toolbar(), translated.
		pg_assert_contains('pg_screen_toolbar(', $source, $path);
	}
}
