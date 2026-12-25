<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields nobody reads inside a list of the external API
 * (includes/api/router.php): named in the answer of a call that goes on, in
 * warnings or in the message of a batch's own item, never with their values.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// A list parameter of a route.
function api_unread_fields_test_route($of, $more = array(), $name = 'items')
{
	return array('id' => 'things', 'method' => 'POST', 'path' => '/things', 'params' => array(
		array('name' => 'id', 'in' => 'path', 'type' => 'int'),
		array('name' => $name, 'in' => 'body', 'type' => 'list', 'of' => $of) + $more,
	));
}

// A route of the site's own table, by its id.
function api_unread_fields_test_schema_route($id)
{
	foreach (api_schema() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// What an answer becomes for a request.
function api_unread_fields_test_answer($route, $values, $body)
{
	return api_unread_answered($body, api_unread_fields($route, $values));
}

// The line of POST /orders of the report: sold, and "price" is named.
function test_api_unread_order_line_is_named_in_warnings()
{
	$route = api_unread_fields_test_schema_route('orders.create');

	$body = api_unread_fields_test_answer($route,
		array('items' => array(array('product_id' => 200, 'quantity' => 1, 'price' => 98765))),
		array('order' => array('id' => 7), 'warnings' => array('The invoice could not be issued.')));

	pg_assert_same(2, count($body['warnings']), 'after the warnings the sale has');
	pg_assert_same('The invoice could not be issued.', $body['warnings'][0]);
	pg_assert_contains('items[0].price', $body['warnings'][1]);
	pg_assert_false(strpos($body['warnings'][1], '98765') !== false, 'a value is never repeated');
	pg_assert_same(array('id' => 7), $body['order'], 'the rest is left as it is');
}

// A batch says it on the item, beside what the item says already.
function test_api_unread_batch_item_carries_the_message()
{
	$route = api_unread_fields_test_schema_route('inventory.bulk');

	$values = array('items' => array(
		array('id' => 94, 'op' => 'set', 'quantity' => 4, 'price' => 5),
		array('id' => 95, 'op' => 'set', 'quantity' => 4),
		array('id' => 96, 'op' => 'turn', 'quantity' => 4, 'price' => 5),
	));

	$rows = array(
		array('index' => 0, 'status' => 'ok'),
		array('index' => 1, 'status' => 'ok'),
		array('index' => 2, 'status' => 'invalid', 'message' => 'op must be set or adjust.'),
	);

	$body = api_unread_fields_test_answer($route, $values, array('applied' => 2, 'items' => $rows));

	pg_assert_same('ok', $body['items'][0]['status'], 'the item is applied');
	pg_assert_contains(' price', $body['items'][0]['message']);
	pg_assert_false(isset($body['items'][1]['message']), 'nothing on an item that was read whole');
	pg_assert_same(0, strpos($body['items'][2]['message'], 'op must be set or adjust. '), 'the refusal stays first');
	pg_assert_contains(' price', $body['items'][2]['message']);
	pg_assert_false(isset($body['warnings']), 'said once');

	// A rehearsal holds the same rows inside detail.
	$body = api_unread_fields_test_answer($route, $values, array('dry_run' => true, 'detail' => array('items' => $rows)));

	pg_assert_contains(' price', $body['detail']['items'][0]['message']);
	pg_assert_false(isset($body['warnings']));
}

function test_api_unread_whole_list_leaves_the_answer()
{
	$route = api_unread_fields_test_route(array('a' => 'integer', 'more' => 'object'));
	$answer = array('id' => 1);

	pg_assert_same($answer, api_unread_fields_test_answer($route, array('items' => array(array('a' => 1, 'more' => array('x' => 1)))), $answer), 'a plain object is not looked into');
	pg_assert_same($answer, api_unread_fields_test_answer($route, array('items' => array('text', array(1, 2), array())), $answer), 'an item that is no object is the handler\'s');
	pg_assert_same($answer, api_unread_fields_test_answer($route, array(), $answer), 'the list left out');
	pg_assert_same(null, api_unread_fields(api_unread_fields_test_route('string'), array('items' => array('a'))), 'no list of objects');
	pg_assert_same($answer, api_unread_fields_test_answer(api_unread_fields_test_route(array('op' => 'string'), array('more_fields' => true)), array('items' => array(array('op' => 'css', 'css' => 'x'))), $answer), 'a list that says it takes more');
}

// Lists of objects inside an item are read by the same rule.
function test_api_unread_nested_lists()
{
	$route = api_unread_fields_test_route(array('name' => 'string', 'attributes' => array(array('id' => 'integer')), 'box' => array('w' => 'integer'), 'ids' => 'integer[]'), array(), 'variants');

	$unread = api_unread_fields($route, array('variants' => array(1 => array(
		'name' => 'x', 'attributes' => array(array('id' => 1), array('id' => 2, 'label' => 'Red')), 'box' => array('w' => 1, 'depth' => 2), 'ids' => array(1)))));

	pg_assert_same(array('variants' => array(1 => array('names' => array('attributes[1].label', 'box.depth'), 'count' => 2))), $unread);
	pg_assert_contains('variants[1].attributes[1].label', api_unread_warning($unread));
}

// A handful of names, cut and without markup; the rest are counted.
function test_api_unread_names_are_few_short_and_plain()
{
	$items = array();

	for ($i = 0; $i < 200; $i++) {
		$items[] = array('a' => 1, 'x' => 'secret', 'y' => 'secret');
	}

	$warning = api_unread_warning(api_unread_fields(api_unread_fields_test_route(array('a' => 'integer')), array('items' => $items)));

	pg_assert_same(api_unread_names_max(), substr_count($warning, 'items['));
	pg_assert_contains('395', $warning);
	pg_assert_false(strpos($warning, 'secret') !== false);

	pg_assert_same('?script?alert?1?', api_unread_name('<script>alert(1)'));
	pg_assert_same(40, mb_strlen(api_unread_name(str_repeat('ş', 500))));
	pg_assert_same('', str_replace('?', '', api_unread_name("\xff\xfe")), 'bytes that are no text');
	pg_assert_same('a?b', api_unread_name("a\nb"));
}

// The handler whose warnings are objects puts the sentence in itself, once.
function test_api_unread_take_settles_the_note()
{
	api_unread_note(api_unread_fields(api_unread_fields_test_route(array('a' => 'integer')), array('items' => array(array('b' => 1)))));

	pg_assert_contains('items[0].b', api_unread_take());
	pg_assert_same('', api_unread_take());
	pg_assert_same(array(), api_unread_note());
}

// The router keeps the note, and a read inside the write does not clear it.
function test_api_unread_note_is_kept_by_the_validation()
{
	api_request_body_keys(array('items'));

	$values = api_validate_input(api_unread_fields_test_route(array('a' => 'integer')), array('items' => array(array('a' => 1, 'b' => 2))));

	pg_assert_same(array(array('a' => 1, 'b' => 2)), $values['items'], 'the handler gets the list as it was sent');

	api_request_body_keys(array());
	api_validate_input(array('params' => array()), array());

	pg_assert_contains('items[0].b', api_unread_take());
}
