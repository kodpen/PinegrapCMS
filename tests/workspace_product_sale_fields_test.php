<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sale settings a product change of the Workspace takes
 * (includes/workspace/product_sale_fields.php, ws_change_types()): one list
 * of names with the Site API's sale settings, the tiers, the values a change
 * carries, how a card shows them, a refusal by the field's label, and which
 * settings stay out with their reason.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/product_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/product_sale_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

// A field given to the kind is given to the route, and the other way round.
function test_workspace_product_sale_fields_are_the_settings_of_the_route()
{
	$fields = pg_test_ws_change_types()['product']['fields'];
	$settings = api_product_sale_kinds();

	pg_assert_same(array_keys($settings), ws_ps_names(), 'one list of names');

	foreach ($settings as $name => $setting) {
		pg_assert_true(isset($fields[$name]), $name . ' is a field of the product');
		pg_assert_same('__sale_' . $name, $fields[$name][3], $name . ' is read and written beside the columns');
		pg_assert_true(in_array($name, ws_pf_field_names(), true) && in_array($name, ws_pf_all_names(), true), $name . ' is kept out of the column loop and the drawer');

		if ($setting[0] === 'choice') {
			pg_assert_same($setting[2], $fields[$name][1], $name . ': the same choices');
		}

		// Half a text is another text: past its column it is refused.
		if (in_array($setting[0], array('text', 'email', 'where'), true)) {
			// A long text is cut to its limit, so one letter more is let through
			// for the reader to refuse.
			pg_assert_same($setting[2] + (($fields[$name][0] === 'long') ? 1 : 0), $fields[$name][1], $name . ': the same length');
			pg_assert_same('whole', $fields[$name][4] ?? '', $name . ' is never cut');
		}
	}
}

function test_workspace_product_sale_fields_tiers()
{
	$types = pg_test_ws_change_types();
	$waits = array('recurring', 'recurring_schedule_editable_by_customer', 'start_days', 'number_of_payments', 'payment_period', 'gift_card',
		'required_product_id', 'commissionable', 'commission_rate_limit', 'contact_group_id', 'order_receipt_bcc_email_address', 'email_bcc',
		'email_page_id', 'gift_card_email_page_id', 'submit_form', 'submit_form_custom_form_page_id', 'submit_form_create', 'submit_form_create_fields', 'submit_form_update',
		'submit_form_update_fields', 'submit_form_update_where_field', 'submit_form_update_where_value', 'submit_form_quantity_type');

	foreach (ws_ps_names() as $name) {
		pg_assert_same(in_array($name, $waits, true) ? 3 : 2, ws_change_tier('product', 'update', array($name), $types), $name);
	}
}

function test_workspace_product_sale_fields_values()
{
	$fields = pg_test_ws_change_types()['product']['fields'];

	pg_assert_same('12.5', ws_change_value($fields['commission_rate_limit'], '12,5'), 'a rate as a person writes it');
	pg_assert_same(null, ws_change_value($fields['commission_rate_limit'], 1000), 'past the column');
	pg_assert_same(0, ws_change_value($fields['contact_group_id'], 0), 'no group');
	pg_assert_same(null, ws_change_value($fields['payment_period'], 'Daily'), 'no period of the screen');
	pg_assert_same(null, ws_change_value($fields['form_name'], str_repeat('x', 101)), 'a title past its column');

	$list = array(array('form_field_id' => '4', 'value' => ' gold '), array('form_field_id' => 7, 'value' => 3));
	pg_assert_same(
		array(array('form_field_id' => 4, 'value' => 'gold'), array('form_field_id' => 7, 'value' => '3')),
		ws_change_value($fields['submit_form_create_fields'], $list),
		'the whole list, as it is stored'
	);
	pg_assert_same(array(), ws_change_value($fields['submit_form_create_fields'], array()), 'the empty list takes them off');
	pg_assert_same(null, ws_change_value($fields['submit_form_create_fields'], array($list[0], $list[0])), 'a field twice');
	pg_assert_same(null, ws_change_value($fields['submit_form_create_fields'], 'gold'), 'no list');
}

// What the record holds is in the shape a change gives, so a value that is
// there already is no change.
function test_workspace_product_sale_fields_record_reads_as_a_change_writes()
{
	$fields = pg_test_ws_change_types()['product']['fields'];
	$row = array('id' => 5, 'recurring' => '1', 'start' => '14', 'payment_period' => 'Monthly', 'required_product' => null,
		'contact_group_id' => '3', 'commission_rate_limit' => '12.50', 'form' => '0', 'form_name' => 'Engraving');
	$record = ws_ps_record($row, array('create' => array(array('form_field_id' => '4', 'value' => 'gold')), 'update' => array()));

	$expected = array('recurring' => true, 'start_days' => 14, 'payment_period' => 'Monthly', 'required_product_id' => 0, 'contact_group_id' => 3,
		'commission_rate_limit' => '12.5', 'product_form' => false, 'form_name' => 'Engraving',
		'submit_form_create_fields' => array(array('form_field_id' => 4, 'value' => 'gold')), 'submit_form_update_fields' => array());

	foreach ($expected as $name => $value) {
		pg_assert_same($value, ws_change_current_value($fields[$name], $record), $name);
		pg_assert_same($value, ws_change_value($fields[$name], $value), $name . ' given again');
	}
}

function test_workspace_product_sale_fields_show()
{
	pg_assert_same('12.5%', ws_ps_show('commission_rate_limit', '12.5'), 'a rate is a percentage, whatever the shop\'s currency');
	pg_assert_same('(empty)', ws_ps_show('commission_rate_limit', '0'), 'no limit, blank on the screen');
	pg_assert_same('(empty)', ws_ps_show('number_of_payments', 0), 'no end, blank on the screen');
	pg_assert_same('(empty)', ws_ps_show('form_label_column_width', 0), 'no width');
	pg_assert_same('30%', ws_ps_show('form_label_column_width', 30));
	pg_assert_same('Every Two Weeks', ws_ps_show('payment_period', 'Every Two Weeks'));
	pg_assert_same('Plain Text', ws_ps_show('gift_card_email_format', 'plain_text'), 'as the screen\'s list says it');
	pg_assert_same('One form per product', ws_ps_show('form_quantity_type', 'One Form per Product'));
	pg_assert_same('Reference Code', ws_ps_show('submit_form_update_where_field', 'reference_code'));
	pg_assert_same('(empty)', ws_ps_show('required_product_id', 0), 'no product');
	pg_assert_same('(empty)', ws_ps_show('contact_group_id', 0), 'no group');
	pg_assert_same('(empty)', ws_ps_show('submit_form_update_fields', array()), 'no values');
	pg_assert_same('(empty)', ws_ps_show('submit_form_create_fields', ''), 'nor on the empty side of a deletion');
	pg_assert_same(ws_ai_cn_groups_hidden(), ws_ps_show('contact_group_id', 3), 'a group is named only to a reader who reaches it');
	pg_assert_same(null, ws_ps_show('form_name', 'Engraving'), 'a text shows itself');
	pg_assert_same('Every Two Weeks', ws_pf_show('product', 'payment_period', 'Every Two Weeks'), 'the card asks it');
}

function test_workspace_product_sale_fields_contact_group_by_reader()
{
	pg_assert_true(ws_change_reader_field('product', 'contact_group_id'));
	pg_assert_false(ws_change_reader_field('product', 'required_product_id'));
	pg_assert_false(ws_change_reader_field('offer', 'contact_group_id'));

	$reader = array('id' => 9, 'role' => 3, 'contacts' => false);
	pg_assert_same(ws_ai_cn_groups_hidden(), ws_ai_cn_groups_show($reader, 12));
	pg_assert_same('(empty)', ws_ai_cn_groups_show($reader, 0), 'taken off, which is no secret');

	// The group a product had is told as the new one is: by the reader's reach.
	$map = pg_test_function_source('ws_changes_map');
	pg_assert_contains('$entry[\'from\'] = ($entry[\'from\'] !== \'\') ? ws_ai_cn_groups_show($viewer, $item[\'from\'] ?? array()) : \'\';', $map);
}

// A refusal names the field as the card does.
function test_workspace_product_sale_fields_refusal_by_label()
{
	$fields = array('start_days' => array('int', array(0, 9), 'Start (days)', '__sale_start_days'), 'recurring' => array('bool', 0, 'Recurring Payment', '__sale_recurring'));

	pg_assert_same('Start (days) cannot be written.', ws_ps_refusal(array('refused' => array('field' => 'start_days', 'message' => 'start_days cannot be written.')), $fields));
	pg_assert_same('Recurring Payment: A recurring product is no part.', ws_ps_refusal(array('refused' => array('field' => 'recurring', 'message' => 'A recurring product is no part.')), $fields));
	pg_assert_same('', ws_ps_refusal(array('columns' => array()), $fields), 'no refusal');
}

// One reader for both ways in, asked before anything is written.
function test_workspace_product_sale_fields_ask_the_reader_of_the_route()
{
	pg_assert_contains('api_product_sale_read(', pg_test_function_source('ws_ps_read'));
	pg_assert_contains('ws_ps_read(', pg_test_function_source('ws_ps_check'));
	pg_assert_contains('api_product_sale_write(', pg_test_function_source('ws_ps_write'));
	pg_assert_contains('ws_ps_check($viewer', pg_test_function_source('ws_pf_check'));

	$write = pg_test_function_source('ws_pf_write');
	pg_assert_true(strpos($write, 'ws_ps_read(') < strpos($write, 'UPDATE products'), 'a refusal leaves the product as it was');
	pg_assert_contains('ws_pf_check($action, $record, (array) $values, ws_change_types()[\'product\'][\'fields\'], $viewer)', pg_test_function_source('ws_change_check'), 'the person\'s own pages and groups');
}

// The settings of the screen no assistant and no route writes.
function test_workspace_product_sale_fields_left_out()
{
	$left_out = ws_ps_left_out();
	$settings = api_product_sale_kinds();

	foreach (array('grant_private_access', 'private_folder', 'private_days', 'send_to_page', 'membership_renewal', 'code') as $column) {
		pg_assert_true(isset($left_out[$column]), $column . ' has its reason');
	}

	foreach ($left_out as $column => $value) {
		$file = PG_FUNCTIONS_DIR . '/../docs/memory/' . ws_ai_parity_left_out($value) . '.md';

		pg_assert_true((ws_ai_parity_left_out($value) !== '') && is_file($file), $column . ' names the file of its reason');
		pg_assert_contains($column, (string) file_get_contents($file), $column . ' is in that file');
		pg_assert_false(in_array($column, array_column($settings, 1), true), $column . ' is not written');
	}

	pg_assert_same('propose_change:product', ws_ai_parity_writes()['catalogue']['products.sale_settings_update']);
}

function test_workspace_product_sale_fields_a_set_is_no_condition()
{
	pg_assert_contains("'sale_values'", pg_test_function_source('ws_scheduled_record_types'));
}

// A new gift card product starts without tax, as on Add Product; whatever the
// change says of tax wins.
function test_workspace_product_sale_fields_new_gift_card_untaxed()
{
	foreach (array(
		array(array(), true, 'an ordinary product'),
		array(array('gift_card' => false), true, 'no gift card'),
		array(array('gift_card' => true), false, 'a gift card, tax not said'),
		array(array('gift_card' => true, 'tax_rate' => ''), false, 'an empty rate says nothing'),
		array(array('gift_card' => true, 'taxable' => true), true, 'taxable said'),
		array(array('gift_card' => true, 'taxable' => false, 'tax_rate' => '19'), false, 'not taxable said'),
		array(array('gift_card' => true, 'tax_rate' => '19'), true, 'a rate said'),
		array(array('gift_card' => true, 'tax_class' => 'reduced'), true, 'a rate class said'),
		array(array('taxable' => false), false, 'an ordinary product not taxed'),
	) as $case) {
		pg_assert_same($case[1], ws_ps_new_taxable($case[0]), $case[2]);
	}

	pg_assert_contains("'taxable' => ws_ps_new_taxable(\$values) ? '1' : '0'", pg_test_function_source('ws_change_write_product'));
}
