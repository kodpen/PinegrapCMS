<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an order's form answers are headed with on the staff's
 * screens and papers: the question the customer answered ("I am 18 or
 * older"), not the field's name ("adult"), and the name in words when the
 * field is gone (includes/fn/forms.php, includes/fn/content.php,
 * print_order.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_wine_shop_answer_is_headed_with_its_question()
{
	pg_assert_same('I am 18 or older', pg_form_answer_question('I am 18 or older', 'adult'));
	pg_assert_same('Attendee First Name', pg_form_answer_question(' Attendee First Name: ', 'first_name'), 'the row adds its own colon');
	pg_assert_same('Gift message', pg_form_answer_question('', 'gift_message'), 'a deleted field goes by its stored name, in words');
	pg_assert_same('Gift message', pg_form_answer_question(null, 'gift_message'));
	pg_assert_same('Şişe sayısı', pg_form_answer_question(':', 'Şişe sayısı'), 'a label of a colon alone is none');
}

function test_wine_shop_staff_answers_read_the_label()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php');

	foreach (array('get_submitted_product_form_content_without_form_fields', 'get_submitted_form_content_without_form_fields') as $function) {
		$start = (int) strpos($source, 'function ' . $function . '(');
		$body = substr($source, $start, (int) strpos($source, "\n}", $start) - $start);

		pg_assert_contains('pg_form_data_label_sql() . " AS label', $body, $function);
		pg_assert_contains("h(pg_form_answer_question(\$form_data_item['label'], \$form_data_item['name']))", $body, $function);
	}
}

// Two fields of one label keep a row each on the printed order.
function test_wine_shop_printed_order_heads_the_shipping_answers()
{
	$rows = pg_print_order_answer_row(array('Phone' => '1'), 'Phone', 'door_phone', '2');
	pg_assert_same(array('Phone' => '1', 'Phone (door_phone)' => '2'), $rows, 'the address row is not replaced');
	pg_assert_same(array('Gift message' => 'Hi'), pg_print_order_answer_row(array(), 'Gift message', 'gift_message', 'Hi'));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_order.php');
	pg_assert_contains("pg_print_order_answer_row(\$shipping_card_rows, \$field['label'], \$custom_field_name, ", $source);
}
