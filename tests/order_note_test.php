<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The note a buyer writes with an order (includes/fn/order_note.php): what
 * is stored of it, that every door stores it through the one function, and
 * that every place that shows it escapes it and draws nothing for an empty
 * one.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

function order_note_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_order_note_is_cut_by_letters()
{
	$turkish = str_repeat('ğışÇö', 240);
	$arabic = str_repeat('مرحبا', 240);

	pg_assert_same(1200, mb_strlen($turkish, 'UTF-8'));
	pg_assert_same(mb_substr($turkish, 0, 1000, 'UTF-8'), pg_order_note_text($turkish), 'Turkish letters');
	pg_assert_same(mb_substr($arabic, 0, 1000, 'UTF-8'), pg_order_note_text($arabic), 'Arabic letters');
	pg_assert_same(str_repeat('a', 1000), pg_order_note_text('<p>' . str_repeat('a', 1000) . '</p>'), 'a tag counts for nothing');
}

function test_order_note_loses_its_tags_and_keeps_its_lines()
{
	pg_assert_same("Ring twice\n\nThank you", pg_order_note_text("  Ring <b>twice</b>\r\n\r\nThank you\r<br/> "));
	pg_assert_same('alert(1)', pg_order_note_text('<script type="text/javascript">alert(1)</script>'));
	pg_assert_same('x', pg_order_note_text('<<b>i>x<!-- hidden --><img src=a onerror=b>'));
	pg_assert_same("a\tb", pg_order_note_text("a\tb\x00\x08"), 'control characters go, a tab stays');
}

function test_order_note_keeps_words_that_only_look_like_a_tag()
{
	$note = 'I <3 it, < 5 kg, write to <me@example.com> or see <https://example.com/a>, thank you';

	pg_assert_same($note, pg_order_note_text($note));
}

function test_order_note_empty_is_stored_as_none()
{
	foreach (array('', "  \r\n ", '<p></p>', null, array('x')) as $value) {
		pg_assert_same('', pg_order_note_text($value));
		pg_assert_same(null, pg_order_note_stored($value));
	}

	pg_assert_same('0', pg_order_note_stored('0'), 'a lone 0 is a note');
}

function test_order_note_is_escaped_and_an_empty_one_draws_nothing()
{
	pg_assert_same("a &lt;b&gt;<br>\nc", pg_order_note_html("a <b>\nc"));

	pg_assert_same('', pg_order_note_html(" \n"));
	pg_assert_same('', pg_order_note_print_html(null, '<h2>Note</h2>', 'slip_note'), 'no heading without a note');
	pg_assert_same('', pg_order_note_mail_html('', '', '__order_notes'));
	pg_assert_same('', pg_order_note_mail_text(null));

	pg_assert_contains('&lt;i&gt;', pg_order_note_print_html('<i>', '<h2>Note</h2>', 'slip_note'));
	pg_assert_contains('&lt;i&gt;', pg_order_note_mail_html('<i>', '', '__order_notes'));
	pg_assert_contains("\nfirst\nsecond\n\n", pg_order_note_mail_text("first\nsecond"));
}

function test_order_note_stands_once_in_the_mail()
{
	$placed = '{"props":{"_bindings":{"text":"__order_notes"}}}';

	pg_assert_same('', pg_order_note_mail_html('Ring twice', $placed, '__order_notes'), 'the layout draws it itself');
	pg_assert_contains('Ring twice', pg_order_note_mail_html('Ring twice', '{"props":{}}', '__order_notes'));
}

function test_order_note_box_takes_no_more_than_is_kept()
{
	$limit = function (array $attributes) {
		$node = array('props' => array('_attrs' => $attributes));
		pg_order_note_box_limit($node);
		$found = array_values(array_filter($node['props']['_attrs'], function ($attribute) { return $attribute['name'] === 'maxlength'; }));

		return array_column($found, 'value');
	};

	pg_assert_same(array('1000'), $limit(array()));
	pg_assert_same(array('1000'), $limit(array(array('name' => 'maxlength', 'value' => '5000'))));
	pg_assert_same(array('300'), $limit(array(array('name' => 'maxlength', 'value' => '300'))), 'the designer\'s lower limit stays');
}

function test_order_note_every_door_stores_it_the_same_way()
{
	pg_assert_contains("pg_order_note_save(\$_SESSION['ecommerce']['order_id'] ?? 0, \$liveform->get_field_value('notes'))", order_note_test_source('submit_order.php'), 'the express order');
	pg_assert_contains("pg_order_note_save(\$_SESSION['ecommerce']['order_id'] ?? 0, \$liveform->get_field_value('notes'))", order_note_test_source('billing_information.php'), 'the billing step');
	pg_assert_contains("pg_order_note_stored(\$params['notes'])", pg_test_function_source('api_orders_update'), 'the API');

	$changes = order_note_test_source('includes/workspace/changes.php');
	pg_assert_contains("lang('Buyer\\'s note'), 'notes', 'order_note')", $changes, 'the Workspace\'s field');
	pg_assert_contains('return pg_order_note_text($value, (int) $field[1]);', $changes, 'the Workspace');
}

function test_order_note_api_limit_is_the_note_limit()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	foreach (api_schema() as $route) {
		if ($route['id'] !== 'orders.update') {
			continue;
		}

		foreach ($route['params'] as $param) {
			if ($param['name'] === 'notes') {
				pg_assert_same(PG_ORDER_NOTE_MAX, $param['max_length']);
				pg_assert_contains('1,000 characters', $param['description']);
				return;
			}
		}
	}

	pg_assert_true(false, 'orders.update takes notes');
}

function test_order_note_api_answers_it()
{
	pg_assert_contains('orders.notes', api_order_select(array('notes')));
	pg_assert_false(strpos(api_order_select(array()), 'orders.notes') !== false, 'an update that has yet to add the column');
	pg_assert_same('string?', api_order_schema()['notes']);
}

function test_order_note_is_shown_where_the_order_is()
{
	pg_assert_contains('pg_order_note_html($order_note)', order_note_test_source('view_order.php'));
	pg_assert_contains('pg_order_note_print_html($order_note,', order_note_test_source('print_order.php'));
	pg_assert_contains("pg_order_note_print_html(pg_pack_order_note(\$order['notes'], \$sees_orders),", order_note_test_source('print_packing_slip.php'));
	pg_assert_contains('$output_order_note .', order_note_test_source('get_order_receipt_in_plain_text.php'));
	pg_assert_contains('pg_order_note_html($order_note)', order_note_test_source('get_order_receipt.php'));
	pg_assert_contains("pg_order_note_mail_html(\$order_notes, json_encode(\$tree_decoded), '__order_notes', empty(\$sw_ctx['email']) ? lang('Your note') : '')", order_note_test_source('includes/fn/widgets.php'));
}

// The buyer's own copy: under "Your note", on pages only the buyer opens.
function test_order_note_on_the_buyers_own_pages()
{
	pg_assert_contains('<strong>Your note</strong>', pg_order_note_mail_html('Ring twice', '{}', '__order_notes', 'Your note'));
	pg_assert_contains("lang('Your note')", order_note_test_source('order_invoice_print.php'));
	pg_assert_contains('pg_order_note_html($order_note)', order_note_test_source('includes/templates/view_order.php'));

	$screen = order_note_test_source('get_view_order_screen_content.php');
	$owner = strpos($screen, 'if (!pg_order_view_owner_matches(');
	pg_assert_true(($owner !== false) && (strpos($screen, '$order_note = pg_order_note($order_id);') > $owner), 'read after the owner is checked');
	pg_assert_contains("pg_order_note_mail_html(\$order_note, \$own_layout, 'order_note', lang('Your note'))", $screen, 'a layout file of its own');

	$sheet = order_note_test_source('order_invoice_print.php');
	pg_assert_true(strpos($sheet, 'pg_order_note($order_id)') > strpos($sheet, 'if ($order_lookup_refused) {'), 'the sheet too');
	pg_assert_false(strpos(order_note_test_source('track_shipment.php'), 'pg_order_note') !== false, 'the parcel page is no owner\'s page');
}

// A classic order page made a designed one keeps the note: the converter
// reads the stock template's block as the widget's flag and token.
function test_order_note_survives_a_layout_conversion()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

	$code = '<h2>Order</h2><?php if (!empty($order_note)): ?><h2><?=h(lang(\'Your note\'))?></h2><div><?=pg_order_note_html($order_note)?></div><?php endif ?>';
	$converted = pg_layout_convert('view order', $code, array('state' => pg_layout_convert_state('view order', array())));

	pg_assert_same(array(), $converted['dropped']);
	pg_assert_contains('__order_notes', json_encode($converted['tree']));
	pg_assert_contains('has_notes', json_encode($converted['tree']));
}

function test_order_note_belongs_to_its_order_alone()
{
	pg_assert_false(strpos(pg_test_lf(order_note_test_source('includes/fn/subscription_renewal.php')), "'notes'") !== false, 'a renewal does not repeat it');
	pg_assert_false(strpos(order_note_test_source('order_history_reorder.php'), 'notes') !== false, 'an order made again does not either');
}
