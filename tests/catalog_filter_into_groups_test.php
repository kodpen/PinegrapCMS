<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the filter a visitor chose in a Catalog List goes along in the
 * listing's links to its groups: which parameters, how they are written, on
 * which links, and what stays behind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

// The listing's renderer, as written.
function catalog_filter_into_groups_renderer()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	$start = strpos($source, 'function _render_system_widget_catalog_listing(');

	return substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
}

function test_catalog_filter_into_groups_query()
{
	pg_assert_same('', pg_catalog_group_filter_query(null, null, null, array(), ''), 'no filter chosen');
	pg_assert_same(
		'pmin=12.50&pmax=100&stock=1&pg_attr_4=10&pg_attr_7=70&sort=price_asc',
		pg_catalog_group_filter_query(12.5, 100.0, true, array(4 => 10, 7 => 70), 'price_asc'),
		'every filter'
	);
	pg_assert_same('stock=0', pg_catalog_group_filter_query(null, null, false, array(), ''), '"In stock only" taken off by the visitor');
	pg_assert_same('pmin=0', pg_catalog_group_filter_query(0.0, null, null, array(), ''), 'a bound of zero is a bound');
}

// The amounts written are read back as they were, whatever the page's
// decimal mark is.
function test_catalog_filter_into_groups_amounts_read_back()
{
	foreach (array(0.0, 0.05, 12.5, 99.99, 1234.0, 1234.56, 1000000.1) as $amount) {
		parse_str(pg_catalog_group_filter_query($amount, null, null, array(), ''), $read);
		pg_assert_same($amount, pg_catalog_price_filter_amount($read['pmin']), 'amount ' . $amount);
	}
}

function test_catalog_filter_into_groups_link()
{
	pg_assert_same('/shop/shoes', pg_catalog_group_link('/shop/shoes', ''), 'no filter: the plain address');
	pg_assert_same('/shop/shoes?pmin=5', pg_catalog_group_link('/shop/shoes', 'pmin=5'), 'a group by its path');
	pg_assert_same('/?cat=shoes&pmin=5', pg_catalog_group_link('/?cat=shoes', 'pmin=5'), 'a group of the home page');
	pg_assert_same('/?pmin=5', pg_catalog_group_link('/', 'pmin=5'), 'the home page\'s root');
}

// The group list: browse groups open under the filter; a select group opens
// a product page, which has none.
function test_catalog_filter_into_groups_tree()
{
	$rows = array(
		array('id' => 1, 'name' => 'Shoes', 'address_name' => 'shoes', 'display_type' => 'browse'),
		array('id' => 2, 'name' => 'Chair', 'address_name' => 'chair', 'display_type' => 'select'),
		array('id' => 3, 'name' => 'No address', 'address_name' => '', 'display_type' => 'browse'),
	);
	$none = function () { return ''; };
	$html = pg_catalog_group_tree_level($rows, '/shop/', 0, '/item/', 0, $none, 'pmin=5&stock=0');

	pg_assert_contains('<a href="/shop/shoes?pmin=5&amp;stock=0"', $html, 'a browse group');
	pg_assert_contains('<a href="/item/chair"', $html, 'a select group');
	pg_assert_contains('<a href="#"', $html, 'a group without an address');
	pg_assert_contains('<a href="/shop/shoes"', pg_catalog_group_tree_level($rows, '/shop/', 0, '/item/', 0, $none), 'no filter');
}

// The box of a list that shows stocked products by default writes stock=0
// when it is taken off, else the default would put it on again.
function test_catalog_filter_into_groups_stock_toggle()
{
	pg_assert_same('1', pg_catalog_stock_toggle_value(false, false), 'off by default: on');
	pg_assert_same('', pg_catalog_stock_toggle_value(true, false), 'off by default: back to the default');
	pg_assert_same('0', pg_catalog_stock_toggle_value(true, true), 'on by default: off');
	pg_assert_same('', pg_catalog_stock_toggle_value(false, true), 'on by default: back to the default');
}

// The chosen options the open group has none of, whose names are read for
// their chips.
function test_catalog_filter_into_groups_unnamed_options()
{
	$available = array(4 => array('attr_label' => 'Color', 'options' => array(array('option_id' => 10, 'option_label' => 'Mocha'))));

	pg_assert_same(array(), pg_catalog_filter_options_unnamed(array(4 => 10), $available), 'the group has it');
	pg_assert_same(array(4 => 11), pg_catalog_filter_options_unnamed(array(4 => 11), $available), 'another option of its attribute');
	pg_assert_same(array(7 => 70), pg_catalog_filter_options_unnamed(array(4 => 10, 7 => 70), $available), 'an attribute it does not have');
}

// The renderer hands on what it read and checked, never the address itself,
// and gives it to all four kinds of link.
function test_catalog_filter_into_groups_renderer()
{
	$body = catalog_filter_into_groups_renderer();

	pg_assert_contains('pg_catalog_group_filter_query($pmin_param, $pmax_param,', $body, 'the bounds as read');
	pg_assert_contains("(\$stock_filter_enabled && isset(\$_GET['stock'])) ? \$stock_filter_active : null", $body, 'the default is no choice');
	pg_assert_contains('$cg_url = pg_catalog_group_link(', $body, 'a group card');
	pg_assert_contains("pg_catalog_group_link(\$_pg_crumb['__crumb_url'], \$group_filter_query)", $body, 'a crumb');
	pg_assert_contains("'href'  => pg_catalog_group_link(\$listing_root_url, \$group_filter_query)", $body, 'the category chip');
	pg_assert_contains("\$detail_url_prefix,\n            0,\n            \$group_filter_query", $body, 'the group list');
}
