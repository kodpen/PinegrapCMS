<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an ERP account's own prices over the API: discount_rate on the
 * account's answer, create and update; the price rows read, set and taken
 * off with the panel's own readers and save; what is refused. The runner has
 * no connection, so the pure parts are called and the handlers' shape is
 * read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity_writes.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _erp_account_prices_api_route($id)
{
	foreach (erp_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return array('params' => array());
}

function _erp_account_prices_api_param($id, $name)
{
	foreach (_erp_account_prices_api_route($id)['params'] as $param) {
		if ($param['name'] === $name) {
			return $param;
		}
	}

	return array();
}

// The panel's discount on everything else is on the account's answer.
function test_erp_account_prices_api_account_answer_has_the_discount()
{
	$row = array(
		'id' => 5, 'kind' => 'customer', 'title' => 'Dealer', 'is_person' => 0, 'tax_number' => '', 'tax_office' => '',
		'email' => '', 'phone' => '', 'address' => '', 'district' => '', 'city' => 'Lyon', 'postcode' => '', 'country_code' => 'FR',
		'currency' => 'EUR', 'balance' => 0, 'balance_fc' => 0, 'contact_id' => 0, 'status' => 'active', 'notes' => '',
		'created_at' => 0, 'updated_at' => 0,
	);

	pg_assert_same(0.0, erp_api_account_present($row)['discount_rate'] ?? null, 'no column yet: none');
	$row['discount_rate'] = '12.500';
	pg_assert_same(12.5, erp_api_account_present($row)['discount_rate'], 'the rate as a number');
	pg_assert_same('number', erp_api_account_schema()['discount_rate'] ?? null, 'declared');
}

// Create and update take it, from 0 to 100, read and written by the panel's
// own functions, and refused before a rehearsal stops.
function test_erp_account_prices_api_account_takes_the_discount()
{
	foreach (array('erp.accounts.create' => 'erp_api_accounts_create', 'erp.accounts.update' => 'erp_api_accounts_update') as $id => $handler) {
		$param = _erp_account_prices_api_param($id, 'discount_rate');
		pg_assert_same('decimal', $param['type'] ?? null, $id);
		pg_assert_same(0, $param['min'] ?? null, $id);
		pg_assert_same(100, $param['max'] ?? null, $id);

		$source = pg_test_function_source($handler);
		$check = strpos($source, 'erp_api_account_discount_rate(');
		$stop = strpos($source, 'api_dry_run_stop(');
		$save = strpos($source, 'erp_account_discount_save(');
		pg_assert_true(($check !== false) && ($check < $stop), $handler . ' checks before a rehearsal stops');
		pg_assert_true(($save !== false) && ($save > $stop), $handler . ' saves after it');
	}

	pg_assert_contains('erp_account_discount_rate_parse(', pg_test_function_source('erp_api_account_discount_rate'), 'the panel\'s reader');
	pg_assert_contains('updated_at', pg_test_function_source('erp_account_discount_save'), 'updated_since sees the change');
}

// A rate from JSON as the panel's reader takes it: a point, no exponent.
function test_erp_account_prices_api_rate_text()
{
	pg_assert_same(12.5, erp_account_discount_rate_parse(erp_api_rate_text(12.5)));
	pg_assert_same(7.0, erp_account_discount_rate_parse(erp_api_rate_text(7)));
	pg_assert_same(0.0, erp_account_discount_rate_parse(erp_api_rate_text(0.00001)), 'under three decimal places');
	pg_assert_same(12.5, erp_account_discount_rate_parse(erp_api_rate_text('12.5')), 'a number in quotes');
	pg_assert_same(null, erp_account_discount_rate_parse(erp_api_rate_text(-5)), 'a minus is refused');
	pg_assert_same(null, erp_account_discount_rate_parse(erp_api_rate_text(100.01)), 'more than the whole price');
	pg_assert_same(null, erp_account_discount_rate_parse(erp_api_rate_text('5%')));
	pg_assert_same(null, erp_account_discount_rate_parse(erp_api_rate_text(true)), 'not a number');
	pg_assert_same(null, erp_account_discount_rate_parse(erp_api_rate_text(array(5))), 'not a number');
}

function test_erp_account_prices_api_routes()
{
	$list = _erp_account_prices_api_route('erp.accounts.prices.list');
	pg_assert_same('GET', $list['method'] ?? null);
	pg_assert_same('erp:read', $list['scope'] ?? null);
	pg_assert_same(array('list' => 'ErpAccountPrice'), $list['returns'] ?? null);
	pg_assert_true(_erp_account_prices_api_param('erp.accounts.prices.list', 'cursor') !== array(), 'read in pages');

	foreach (array('erp.accounts.prices.set' => 'prices', 'erp.accounts.prices.remove' => 'product_ids') as $id => $name) {
		$route = _erp_account_prices_api_route($id);
		pg_assert_same('POST', $route['method'] ?? null, $id);
		pg_assert_same('erp:write', $route['scope'] ?? null, $id);
		pg_assert_true(!empty($route['dry_run']), $id . ' can be rehearsed');
		pg_assert_same(500, _erp_account_prices_api_param($id, $name)['max_items'] ?? null, $id . ' has a top');
		pg_assert_true(isset(ws_ai_parity_writes()['erp'][$id]), $id . ' is on the parity list');
	}

	pg_assert_same('erp_api_account_price_schema', erp_openapi_objects()['ErpAccountPrice'] ?? null);
}

// A price finer than a hundredth: both fields given, and one read and set
// back with price alone stays what it was.
function test_erp_account_prices_api_fine_price()
{
	$row = array('product_id' => '31', 'product_sku' => 'WORD', 'product_name' => 'Word', 'enabled' => '1', 'list_price' => '20', 'price' => '9', 'price_fine' => '85000', 'discount_rate' => '0.000', 'updated_at' => 0);
	$shown = erp_api_account_price_present($row, 0, 'GBP');
	pg_assert_same(array(9, '0.085'), array($shown['price'], $shown['price_exact']));

	$tiny = erp_api_account_price_present(array('price' => 0, 'price_fine' => 4000) + $row, 0, 'GBP');
	pg_assert_same(array(0, '0.004'), array($tiny['price'], $tiny['price_exact']), 'a price, not none');
	$none = erp_api_account_price_present(array('price' => 0, 'price_fine' => 0) + $row, 0, 'GBP');
	pg_assert_same(array(null, null), array($none['price'], $none['price_exact']));

	$set = function ($item) use ($row) {
		$read = erp_api_account_prices_read(array($item + array('product_id' => 31)));

		if ($read['error'] !== '') {
			return $read['field'];
		}

		$terms = erp_account_price_terms_read(erp_api_account_prices_keep($read, array($row))[31]);

		return erp_price_exact($terms + array('price_fine' => 0), 'price');
	};

	pg_assert_same('0.085', $set(array('price' => $shown['price'])), 'read and set back');
	pg_assert_same('0.085', $set(array('price' => $shown['price'], 'price_exact' => $shown['price_exact'])));
	pg_assert_same('0.1', $set(array('price' => 10)));
	pg_assert_same('0.09', $set(array('price_exact' => '0.09')));
	pg_assert_same('0.004', $set(array('price' => 0, 'price_exact' => '0.004')));
	pg_assert_same('prices[0].price_exact', $set(array('price' => 10, 'price_exact' => '0.085')));
	pg_assert_same('prices[0].price_exact', $set(array('price_exact' => '0.08512')));
	pg_assert_same('prices[0].price_exact', $set(array('price_exact' => '-0.001')));
	pg_assert_same('prices[0].price_exact', $set(array('price_exact' => '21474836.48')));
	pg_assert_same('prices[0]', $set(array('price' => 0)), 'neither a price nor a discount');

	$param = _erp_account_prices_api_param('erp.accounts.prices.set', 'prices');
	pg_assert_same('string', $param['of']['price_exact'] ?? null);
	pg_assert_contains('price alone, equal to the one the account already has, keeps its exact price', $param['description']);
}

// The row carries the net price the screen shows, in the store's currency
// whatever the account is kept in; none is null, never a price of 0.
function test_erp_account_prices_api_row()
{
	$row = array('id' => '31', 'product_id' => '31', 'product_sku' => 'MUG-01', 'product_name' => 'Mug', 'enabled' => '1',
		'list_price' => '2000', 'price' => '0', 'discount_rate' => '12.500', 'updated_at' => 0);

	$out = erp_api_account_price_present($row, 5, 'GBP');
	pg_assert_same(array_keys(erp_api_account_price_schema()), array_keys($out), 'the declaration follows the answer');
	pg_assert_same(31, $out['product_id']);
	pg_assert_same(null, $out['price'], 'no price of its own');
	pg_assert_same(12.5, $out['discount_rate']);
	pg_assert_same(1750, $out['net_price'], 'the product\'s discount, not the account\'s');
	pg_assert_same('GBP', $out['currency']);

	$out = erp_api_account_price_present(array('price' => '1599') + $row, 5, 'GBP');
	pg_assert_same(1599, $out['price']);
	pg_assert_same(1599, $out['net_price'], 'a price wins over a discount');

	$out = erp_api_account_price_present(array('discount_rate' => '0.000') + $row, 5, 'GBP');
	pg_assert_same(1900, $out['net_price'], 'no terms typed: the discount on everything else');
}

// What the items say, before the database is asked.
function test_erp_account_prices_api_items()
{
	$read = erp_api_account_prices_read(array(
		array('product_id' => 31, 'price' => 1599),
		array('product_id' => '32', 'discount_rate' => 12.5),
		array('product_id' => 33, 'price' => 125000, 'discount_rate' => null),
	));
	pg_assert_same('', $read['error']);
	pg_assert_same(array(
		31 => array('price' => '15.99', 'discount' => ''),
		32 => array('price' => '', 'discount' => '12.500'),
		33 => array('price' => '1250.00', 'discount' => ''),
	), $read['values'], 'as the panel\'s save reads them');
	pg_assert_same('prices[1].product_id', $read['fields'][32]);

	$refused = array(
		'prices'                  => array(),
		'prices[0]'               => array(5),
		'prices[0].product_id'    => array(array('price' => 5)),
		'prices[0].net'           => array(array('product_id' => 1, 'net' => 5)),
		'prices[0].price'         => array(array('product_id' => 1, 'price' => 15.99)),
		'prices[1].price'         => array(array('product_id' => 1, 'price' => 5), array('product_id' => 2, 'price' => 2147483648)),
		'prices[1].discount_rate' => array(array('product_id' => 1, 'price' => 5), array('product_id' => 2, 'discount_rate' => 101)),
		'prices[1].product_id'    => array(array('product_id' => 1, 'price' => 5), array('product_id' => 1, 'price' => 6)),
	);

	foreach ($refused as $field => $items) {
		$read = erp_api_account_prices_read($items);
		pg_assert_same($field, $read['field'], $field);
		pg_assert_true($read['error'] !== '', $field);
	}

	pg_assert_same('prices[0].price', erp_api_account_prices_read(array(array('product_id' => 1, 'price' => -5)))['field'], 'a minus');

	foreach (array(array(), array('price' => 0), array('price' => null, 'discount_rate' => 0)) as $terms) {
		pg_assert_same('prices[0]', erp_api_account_prices_read(array($terms + array('product_id' => 1)))['field'], 'neither a price nor a discount');
	}
}

// The refusals of an account that buys at no prices of its own.
function test_erp_account_prices_api_account_refusals()
{
	pg_assert_same('', erp_account_price_list_refusal(array('id' => 5, 'kind' => 'customer', 'price_account_id' => 0)));
	pg_assert_same('', erp_account_price_list_refusal(array('id' => 5, 'kind' => 'both')), 'a site without the pointer');
	pg_assert_same('', erp_account_price_list_refusal(array('id' => 5, 'kind' => 'customer', 'price_account_id' => 5)), 'a pointer at itself is none');
	pg_assert_true(erp_account_price_list_refusal(array('id' => 5, 'kind' => 'supplier')) !== '', 'a supplier only');
	pg_assert_contains('#9', erp_account_price_list_refusal(array('id' => 5, 'kind' => 'customer', 'price_account_id' => 9)), 'the account whose prices it uses');
}

// Terms are all read before one is written: a bad one in the middle left
// the ones before it saved.
function test_erp_account_prices_save_is_all_or_nothing()
{
	pg_assert_same(array('price' => 159900, 'discount_rate' => 0.0, 'error' => ''), erp_account_price_terms_read(array('price' => '1.599,00', 'discount' => '')));
	pg_assert_same(array('price' => 0, 'discount_rate' => 12.5, 'error' => ''), erp_account_price_terms_read(array('price' => '', 'discount' => '12,5')));

	foreach (array(array('price' => '-5'), array('discount' => '101'), array('discount' => '-5'), array('discount' => 'abc'), array('price' => '21474836.48')) as $terms) {
		pg_assert_true(erp_account_price_terms_read($terms)['error'] !== '', json_encode($terms));
	}

	$terms = erp_account_price_terms_text(2147483647, '12.500');
	pg_assert_same(array('price' => '21474836.47', 'discount' => '12.500'), $terms);
	pg_assert_same(2147483647, erp_account_price_terms_read($terms)['price'], 'stored terms come back as they were');
	pg_assert_same(array('price' => '0.05', 'discount' => ''), erp_account_price_terms_text(5, 0));

	$source = pg_test_function_source('erp_account_prices_save');
	$begin = strpos($source, 'erp_tx_begin(');
	pg_assert_true(($begin !== false) && (strpos($source, 'erp_account_price_terms_read(') < $begin), 'read first');
	pg_assert_true((strpos($source, 'INSERT INTO') > $begin) && (strpos($source, 'erp_tx_rollback(') !== false), 'written in one transaction');
}

// Both writes ask the refusals before a rehearsal stops, and write through
// the panel's save.
function test_erp_account_prices_api_writes_through_the_screens_save()
{
	foreach (array('erp_api_account_prices_set', 'erp_api_account_prices_remove') as $handler) {
		$source = pg_test_function_source($handler);
		$check = strpos($source, 'erp_api_account_prices_account(');
		$stop = strpos($source, 'api_dry_run_stop(');
		$save = strpos($source, 'erp_account_prices_save(');
		pg_assert_true(($check !== false) && ($check < $stop) && ($stop < $save), $handler);
		pg_assert_false(strpos($source, 'erp_account_prices (') !== false, $handler . ' writes no row itself');
	}

	pg_assert_contains('erp_account_price_list_refusal(', pg_test_function_source('erp_api_account_prices_account'));
	pg_assert_contains('pg_catalog_bin_live_sql(', pg_test_function_source('erp_api_account_prices_set'), 'a product in the Recycle Bin is gone');
	pg_assert_contains('erp_account_price_rows_select(', pg_test_function_source('erp_api_account_prices_list'), 'the screen\'s rows');
	pg_assert_contains('erp_account_price_rows_select(', pg_test_function_source('erp_account_price_rows'));
}
