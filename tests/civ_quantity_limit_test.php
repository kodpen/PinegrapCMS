<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the limit of the quantity box on a designed product page
 * (_civ_quantity_limit(), includes/fn/widgets_catalog.php): the widget's own
 * maximum, else the stock of a tracked product without back orders, else
 * none; and that the first draw and the variants' data both ask it.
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

function civ_quantity_limit_test_product($inventory, $quantity, $backorder)
{
	return array('inventory' => $inventory, 'inventory_quantity' => $quantity, 'backorder' => $backorder);
}

function test_civ_quantity_limit_is_the_stock_of_a_tracked_product()
{
	pg_assert_same(50, _civ_quantity_limit(0, 1, civ_quantity_limit_test_product('1', '50', '0')));
	pg_assert_same(0, _civ_quantity_limit(0, 1, civ_quantity_limit_test_product('0', '3', '0')), 'stock not tracked');
	pg_assert_same(0, _civ_quantity_limit(0, 1, civ_quantity_limit_test_product('1', '2', '1')), 'back orders');
	pg_assert_same(0, _civ_quantity_limit(0, 1, null), 'no product');
}

function test_civ_quantity_limit_of_a_sold_out_product_is_none()
{
	pg_assert_same(0, _civ_quantity_limit(0, 1, civ_quantity_limit_test_product('1', '0', '0')));
	pg_assert_same(0, _civ_quantity_limit(0, 1, civ_quantity_limit_test_product('1', '-2', '0')), 'oversold');
}

function test_civ_quantity_limit_of_the_widget_wins()
{
	pg_assert_same(5, _civ_quantity_limit(5, 1, civ_quantity_limit_test_product('1', '50', '0')));
	pg_assert_same(5, _civ_quantity_limit(5, 1, civ_quantity_limit_test_product('0', '0', '0')));
	pg_assert_same(5, _civ_quantity_limit(5, 1, null));
}

// The box is never drawn with a maximum under its minimum.
function test_civ_quantity_limit_not_under_the_minimum()
{
	pg_assert_same(3, _civ_quantity_limit(0, 3, civ_quantity_limit_test_product('1', '2', '0')));
	pg_assert_same(0, _civ_quantity_limit(0, 3, civ_quantity_limit_test_product('1', '0', '0')), 'none stays none');
}

function test_civ_quantity_limit_asked_by_the_first_draw_and_the_variants()
{
	$view = pg_test_function_source('_render_system_widget_catalog_item_view');

	pg_assert_same(2, substr_count($view, '_civ_quantity_limit($_civ_max_cfg, $_civ_min, '));
	pg_assert_contains("'quantity_max'", $view);
}
