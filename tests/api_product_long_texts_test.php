<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's long texts over the external API: GET /products/{id}
 * gives them whole when include_texts asks for them, with the characters of
 * each, and the texts of the tools say how they and in_stock work.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');

function api_product_long_texts_test_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function api_product_long_texts_test_row()
{
	return array(
		'full_description' => "<p class=\"a\">L'été &amp; \"kış\" 🎁</p>\r\n<ul>\n\t<li>1 < 2</li></ul>",
		'details'          => str_repeat('ğ', 20000),
		'meta_description' => '',
		'keywords'         => 'bir, iki'
	);
}

function test_api_product_long_texts_are_the_stored_ones()
{
	$row = api_product_long_texts_test_row();
	$answer = api_product_texts_present($row);

	pg_assert_same(array('text_lengths', 'full_description', 'details', 'meta_description', 'keywords'), array_keys($answer), 'the lengths stand before the texts');
	pg_assert_same($row, array_diff_key($answer, array('text_lengths' => 1)));
	pg_assert_same('', $answer['meta_description'], 'an empty text is an empty string');

	foreach ($row as $name => $text) {
		pg_assert_same(mb_strlen($text, 'UTF-8'), $answer['text_lengths'][$name], $name);
	}

	$spaced = api_product_texts_present(array('full_description' => " <p>a</p>\r\n") + $row);
	pg_assert_same(" <p>a</p>\r\n", $spaced['full_description'], 'a read trims nothing');
}

function test_api_product_long_texts_come_back_as_an_update_takes_them()
{
	$row = api_product_long_texts_test_row();
	$result = pg_mcp_tool_answer(200, array('id' => 7) + api_product_texts_present($row));
	$read = json_decode($result['result']['content'][0]['text'], true);
	$sent = array_intersect_key($read, $row);
	$row_sorted = $row;
	ksort($row_sorted);

	$checked = api_validate_collect(api_product_long_texts_test_route('products.update') + array('path_values' => array('id' => '7')), $sent, array_keys($sent));

	pg_assert_same(array(), $checked['errors']);
	$taken = array_intersect_key($checked['values'], $row);
	ksort($taken);
	pg_assert_same($row_sorted, $taken);
}

function test_api_product_long_texts_are_asked_for_by_one_read_alone()
{
	$params = array_column(api_product_long_texts_test_route('products.get')['params'], null, 'name');

	pg_assert_same('bool', $params['include_texts']['type']);
	pg_assert_same('query', $params['include_texts']['in']);
	pg_assert_same(false, $params['include_texts']['default']);
	pg_assert_contains('do not send it back', $params['include_texts']['description']);
	pg_assert_false(isset(array_column(api_product_long_texts_test_route('products.list')['params'], null, 'name')['include_texts']));
	pg_assert_contains('include_texts', pg_mcp_tool_from_route(api_product_long_texts_test_route('products.get'))['description']);
}

function test_api_product_long_texts_are_declared_for_that_read_alone()
{
	pg_assert_same('ProductWithTexts', api_product_long_texts_test_route('products.get')['returns']);
	pg_assert_same('api_product_with_texts_schema', api_openapi_objects()['ProductWithTexts']);

	$plain = api_product_schema();
	$added = array_diff_key(api_product_with_texts_schema(), $plain);

	pg_assert_same(array_keys(api_product_texts_present(api_product_long_texts_test_row())), array_keys($added));
	pg_assert_false(isset($plain['full_description']), 'the list does not give them');
}

function test_api_in_stock_says_whether_it_looks_at_the_mark_or_the_number()
{
	$said = array();

	foreach (array('products.list', 'inventory.list') as $id) {
		$tool = pg_mcp_tool_from_route(api_product_long_texts_test_route($id));
		$said[$id] = ((array)$tool['inputSchema']['properties'])['in_stock']['description'];
	}

	pg_assert_contains('inventory.out_of_stock', $said['products.list']);
	pg_assert_contains('not the number', $said['products.list']);
	pg_assert_contains('the number', $said['inventory.list']);
	pg_assert_contains('not the out-of-stock mark', $said['inventory.list']);
}
