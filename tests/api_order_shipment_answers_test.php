<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipping form's answers on the shipments of the external API's Order
 * (includes/api/resources/orders.php): on the shipment they were written
 * for, in the shape of a line's answers, an empty list where the buyer wrote
 * nothing.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

// A row as pg_recipient_answers_rows() returns it.
function api_order_shipment_answers_test_row($field_id, $name, $label, $data, $type = 'standard')
{
	return array('form_field_id' => (string) $field_id, 'data' => $data, 'name' => $name, 'type' => $type, 'label' => $label);
}

function test_api_order_shipment_answers_note_has_the_shape_of_a_lines_answer()
{
	$answers = api_order_shipment_answers_present(array(
		api_order_shipment_answers_test_row(12, 'gift_note', 'Gift note', "Happy birthday,\nAyşe"),
	));

	pg_assert_same(array(array(
		'unit'     => 1,
		'field_id' => 12,
		'name'     => 'gift_note',
		'label'    => 'Gift note',
		'value'    => "Happy birthday,\nAyşe",
		'file'     => null,
		'part'     => null
	)), $answers, 'the note was not answered as a line\'s answer is');
}

function test_api_order_shipment_answers_empty_when_nothing_was_written()
{
	pg_assert_same(array(), api_order_shipment_answers_present(array()), 'no rows gave something');

	// The form keeps a row for a field left empty.
	pg_assert_same(array(), api_order_shipment_answers_present(array(
		api_order_shipment_answers_test_row(12, 'gift_note', 'Gift note', ''),
		api_order_shipment_answers_test_row(13, 'door', 'Where to leave it', " \n"),
	)), 'a field left empty was answered');

	$zero = api_order_shipment_answers_present(array(api_order_shipment_answers_test_row(14, 'floor', 'Floor', '0')));

	pg_assert_same('0', $zero[0]['value'], 'the answer 0 was taken for an empty one');
}

function test_api_order_shipment_answers_join_a_check_box_group()
{
	$answers = api_order_shipment_answers_present(array(
		api_order_shipment_answers_test_row(15, 'wrap', 'Wrapping', 'Ribbon'),
		api_order_shipment_answers_test_row(12, 'gift_note', 'Gift note', 'With love'),
		api_order_shipment_answers_test_row(15, 'wrap', 'Wrapping', 'Box'),
	));

	pg_assert_same(array('Ribbon, Box', 'With love'), array_column($answers, 'value'), 'a check box group was not one answer');
}

function test_api_order_shipment_answers_of_deleted_fields()
{
	$answers = api_order_shipment_answers_present(array(
		api_order_shipment_answers_test_row(12, 'gift_note', '', 'With love'),
		api_order_shipment_answers_test_row(0, 'door', '', 'At the door'),
		api_order_shipment_answers_test_row(0, 'floor', '', '3'),
	));

	pg_assert_same(3, count($answers), 'two fields without an id were joined');
	pg_assert_same(null, $answers[0]['label'], 'a deleted field\'s label was not null');
	pg_assert_same(null, $answers[1]['field_id'], 'an answer without a field id was not null');
	pg_assert_same('door', $answers[1]['name']);
}

function test_api_order_shipment_answers_are_declared_as_a_lines_are()
{
	$schema = api_order_schema();

	pg_assert_true(isset($schema['shipments'][0]['answers']), 'shipments carry no answers in the schema');
	pg_assert_same($schema['items'][0]['answers'], $schema['shipments'][0]['answers'], 'the two lists of answers are declared apart');
	pg_assert_same(false, isset($schema['answers']), 'the order carries a list of its own');
}

function test_api_order_shipments_ask_for_the_answers_of_their_own_address()
{
	$reflection = new ReflectionFunction('api_order_shipments');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_contains('api_order_shipment_answers($key)', $source);
}

// Whoever packs from GET /orders/{id} is given a bundle's products, counted
// for the whole line.
function test_api_order_item_components_of_a_bundle()
{
	pg_assert_same(array(), api_order_item_components_present(array(), 2));
	pg_assert_same(array(
		array('product_id' => 7, 'name' => 'MUG', 'description' => 'Blue mug', 'product_title' => 'Mug', 'quantity' => 2),
		array('product_id' => 8, 'name' => null, 'description' => null, 'product_title' => 'A removed product', 'quantity' => 6),
		array('product_id' => 9, 'name' => null, 'description' => null, 'product_title' => 'Tea', 'quantity' => 2),
	), api_order_item_components_present(array(
		array('product_id' => '7', 'quantity' => '1', 'code' => 'MUG', 'short_description' => 'Mug', 'catalog_title' => 'Blue mug'),
		array('product_id' => '8', 'quantity' => '3', 'code' => null, 'short_description' => null, 'catalog_title' => null),
		array('product_id' => '9', 'quantity' => '1', 'code' => null, 'short_description' => 'Tea', 'catalog_title' => null),
	), '2'));

	$schema = api_order_schema();

	pg_assert_same(array('product_id', 'name', 'description', 'product_title', 'quantity'), array_keys($schema['items'][0]['components'][0]));
}
