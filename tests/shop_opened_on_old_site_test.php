<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a site that ran without a shop and starts to sell: the products
 * made before the first shipping zone (includes/fn/store_zones.php), what
 * Site Settings > Ecommerce says while no shipping method or tax zone
 * reaches a country (includes/fn/commerce_settings_fold.php), the payment
 * step of a site that sells whatever its purpose
 * (includes/fn/launch_journey.php), and a page with no design to be drawn
 * in (includes/fn/page_no_design.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

function test_shop_opened_first_zone_takes_the_products_that_have_none()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INTEGER, shippable INTEGER)');
	$db->exec('CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)');
	$db->exec('INSERT INTO products VALUES (1, 1), (2, 0), (3, 1), (4, 1)');
	$db->exec('INSERT INTO products_zones_xref VALUES (3, 9)');

	$db->exec(pg_store_zone_first_products_sql(5));

	$rows = $db->query('SELECT product_id, zone_id FROM products_zones_xref ORDER BY product_id')->fetchAll(PDO::FETCH_NUM);
	$rows = array_map(function ($row) {
		return array_map('intval', $row);
	}, $rows);

	pg_assert_same(array(array(1, 5), array(3, 9), array(4, 5)), $rows, 'a shipped product without a zone gets it; one that is not shipped or has a zone is left');
}

function test_shop_opened_only_the_first_zone_is_given_to_products()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_zones.php');
	$save = substr($source, strpos($source, 'function pg_store_zone_save('));
	$save = substr($save, 0, strpos($save, "\n}\n"));

	$asked = strpos($save, 'SELECT 1 FROM zones');
	pg_assert_true($asked !== false && $asked < strpos($save, 'INSERT INTO zones'), 'whether it is the first is asked before the row is written');
	pg_assert_contains('if ($first)', $save, 'a later zone is given to no product');
	pg_assert_contains('$products_given', file_get_contents(PG_FUNCTIONS_DIR . '/add_zone.php'), 'the screen says how many products got it');
}

function test_shop_opened_shipping_row_asks_for_a_method()
{
	$row = pg_commerce_fold_shipping(true, true, true, array('UPS'), '', false);
	pg_assert_true($row['attention'], 'no method: the row asks for attention');
	pg_assert_same(lang('No shipping method reaches a country yet'), $row['line'], 'and says why');
	pg_assert_same('pg-tone-amber', $row['pill'][1], 'amber');

	pg_assert_false(pg_commerce_fold_shipping(false, true, true, array(), '', false)['attention'], 'store off: nothing is asked');
	pg_assert_false(pg_commerce_fold_shipping(true, false, true, array(), '', false)['attention'], 'shipping off: nothing is asked');
	pg_assert_false(pg_commerce_fold_shipping(true, true, true, array(), '', true)['attention'], 'a method is there');
	pg_assert_same(lang(array('string' => 'Connect {var:1} in Connections', 'vars' => array('UPS'))), pg_commerce_fold_shipping(true, true, true, array(), 'UPS', false)['line'], 'a part without its keys comes first');
}

function test_shop_opened_store_row_asks_for_a_tax_zone()
{
	$row = pg_commerce_fold_store(true, 1001, true, false);
	pg_assert_true($row['attention'], 'tax on without a zone asks for attention');
	pg_assert_same(lang('Tax is on, but no tax zone covers a country: no tax is charged'), $row['line'], 'and says what it means');

	pg_assert_false(pg_commerce_fold_store(false, 1001, true, false)['attention'], 'store off: nothing is asked');
	pg_assert_false(pg_commerce_fold_store(true, 1001, true, true)['attention'], 'a zone is there');
	pg_assert_false(pg_commerce_fold_store(true, 1001, true)['attention'], 'nothing is asked by default');
}

function test_shop_opened_a_site_that_sells_is_asked_for_payments()
{
	$steps = pg_launch_journey_steps('company', array('shop_sells' => true));
	pg_assert_same(array('domain_ssl', 'payment_live', 'mail'), array_slice($steps, 0, 3), 'a company that sells');
	pg_assert_same(array('domain_ssl', 'payment_live', 'search_open'), array_slice(pg_launch_journey_steps('blog', array('shop_sells' => true)), 0, 3), 'a blog that sells');
	pg_assert_same(1, count(array_keys(pg_launch_journey_steps('shop', array('shop_sells' => true)), 'payment_live')), 'a shop once');
	pg_assert_false(in_array('payment_live', pg_launch_journey_steps('company', array('shop_sells' => false)), true), 'a shop switched on with nothing to sell is not asked');
	pg_assert_same(pg_launch_journey_steps('company'), pg_launch_journey_steps('company', array('shop_sells' => false)), 'as before');
}

function test_shop_opened_page_without_a_design_is_told()
{
	pg_assert_true(pg_page_form_design_missing(0, 0, ''), 'no style of its own, none up the folders, no layout of its own');
	pg_assert_false(pg_page_form_design_missing(4, 0, ''), 'its own style');
	pg_assert_false(pg_page_form_design_missing(0, 7, ''), 'its folder\'s style');
	pg_assert_false(pg_page_form_design_missing(0, 0, '<div></div>'), 'drawn in the Page Design Studio');
	pg_assert_contains('pg_page_form_design_missing(', file_get_contents(PG_FUNCTIONS_DIR . '/add_page.php'), 'Create Page asks it after the save');
	pg_assert_contains('pg_page_design_missing_stored(', file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php'), 'Edit Page asks it when it opens');
}
