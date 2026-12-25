<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's sale settings (recurring payment, gift card, order
 * form, submit form, what the order sends): the reader the API route and the
 * Workspace's product change share. No database is reached.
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

if (!defined('PATH')) {
	define('PATH', '/');
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/product_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/product_sale_settings.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

// A shop in the United States with every feature on. Page 5 is a page, page 9
// a custom form with a name (31), an e-mail (32) and a file (33); page 8 is
// another form with one field (41).
function api_product_sale_test_site($changes = array())
{
	$is = function ($ids) {
		return function ($id) use ($ids) {
			return in_array($id, $ids, true);
		};
	};

	return $changes + array(
		'gift_cards'    => true,
		'affiliate'     => true,
		'starts_later'  => true,
		'component'     => false,
		'page'          => $is(array(5, 8, 9)),
		'form_page'     => $is(array(8, 9)),
		'product'       => $is(array(12)),
		'contact_group' => $is(array(3)),
		'form_fields'   => function ($page_id) {
			$fields = array(
				8 => array(41 => 'text box'),
				9 => array(31 => 'text box', 32 => 'email address', 33 => 'file upload')
			);

			return isset($fields[$page_id]) ? $fields[$page_id] : array();
		}
	);
}

function api_product_sale_test_stored($row = array(), $values = array())
{
	return api_product_sale_present($row + array('id' => 7, 'commissionable' => 1), $values);
}

function api_product_sale_test_read($params, $row = array(), $site = array(), $values = array())
{
	return api_product_sale_read($params, api_product_sale_test_stored($row, $values), api_product_sale_test_site($site));
}

function api_product_sale_test_refused($field, $params, $row = array(), $site = array(), $values = array())
{
	$read = api_product_sale_test_read($params, $row, $site, $values);

	pg_assert_true(isset($read['refused']), $field . ' is refused');
	pg_assert_same($field, isset($read['refused']['field']) ? $read['refused']['field'] : '', $field . ' is named');
	pg_assert_true(isset($read['refused']['message']) && ($read['refused']['message'] !== ''), $field . ' has a sentence');
}

function test_api_product_sale_monthly_subscription_with_a_free_trial()
{
	$read = api_product_sale_test_read(array('recurring' => true, 'start_days' => 14, 'number_of_payments' => 12, 'payment_period' => 'Monthly'));

	pg_assert_same(array('recurring' => '1', 'start' => '14', 'number_of_payments' => '12', 'payment_period' => 'Monthly'), $read['columns']);
	pg_assert_same(null, $read['form_values']);
	pg_assert_true($read['sent']);
}

function test_api_product_sale_recurring_needs_a_period()
{
	api_product_sale_test_refused('payment_period', array('recurring' => true));
	api_product_sale_test_refused('payment_period', array('payment_period' => 'Daily'));
	api_product_sale_test_refused('start_days', array('start_days' => 14), array(), array('starts_later' => false));
	api_product_sale_test_refused('start_days', array('start_days' => '-1'));
	api_product_sale_test_refused('number_of_payments', array('number_of_payments' => '4294967296'));
}

function test_api_product_sale_what_is_stored_can_be_sent_back()
{
	$row = array(
		'recurring' => 1, 'payment_period' => '', 'start' => 5, 'gift_card' => 1, 'commission_rate_limit' => '7.50',
		'required_product' => 99, 'email_page' => 98, 'contact_group_id' => 97, 'email_bcc' => 'not an address',
		'submit_form' => 1, 'submit_form_custom_form_page_id' => 96, 'submit_form_update_where_field' => '95'
	);
	$values = array('create' => array(array('form_field_id' => 94, 'value' => 'x')));
	$stored = api_product_sale_test_stored($row, $values);
	$site = array('gift_cards' => false, 'affiliate' => false, 'starts_later' => false, 'component' => true);
	$read = api_product_sale_test_read($stored, $row, $site, $values);

	pg_assert_same(array(), isset($read['columns']) ? $read['columns'] : $read);
	pg_assert_same(null, $read['form_values']);
}

function test_api_product_sale_settings_the_shop_does_not_draw()
{
	api_product_sale_test_refused('gift_card', array('gift_card' => true), array(), array('gift_cards' => false));
	api_product_sale_test_refused('gift_card_email_subject', array('gift_card_email_subject' => 'Ein Geschenk'), array(), array('gift_cards' => false));
	api_product_sale_test_refused('commission_rate_limit', array('commission_rate_limit' => 5), array(), array('affiliate' => false));
	api_product_sale_test_refused('commissionable', array('commissionable' => false), array(), array('affiliate' => false));
}

function test_api_product_sale_commission_is_a_percentage()
{
	$read = api_product_sale_test_read(array('commission_rate_limit' => '7.5'));

	pg_assert_same(array('commission_rate_limit' => '7.5'), $read['columns']);
	pg_assert_same(array(), api_product_sale_test_read(array('commission_rate_limit' => 7.5), array('commission_rate_limit' => '7.50'))['columns']);
	pg_assert_same(array('commission_rate_limit' => '0'), api_product_sale_test_read(array('commission_rate_limit' => null), array('commission_rate_limit' => '7.50'))['columns']);
	api_product_sale_test_refused('commission_rate_limit', array('commission_rate_limit' => 1000));
	api_product_sale_test_refused('commission_rate_limit', array('commission_rate_limit' => -1));
}

function test_api_product_sale_records_have_to_be_there()
{
	pg_assert_same(
		array('required_product' => '12', 'email_page' => '5', 'contact_group_id' => '3'),
		api_product_sale_test_read(array('required_product_id' => 12, 'email_page_id' => 5, 'contact_group_id' => 3))['columns']
	);
	pg_assert_same(array('required_product' => '0'), api_product_sale_test_read(array('required_product_id' => null), array('required_product' => 12))['columns']);

	api_product_sale_test_refused('required_product_id', array('required_product_id' => 13));
	api_product_sale_test_refused('email_page_id', array('email_page_id' => 6));
	api_product_sale_test_refused('contact_group_id', array('contact_group_id' => 4));
	api_product_sale_test_refused('submit_form_custom_form_page_id', array('submit_form_custom_form_page_id' => 5));
}

function test_api_product_sale_e_mails_and_lengths()
{
	pg_assert_same(array('email_bcc' => 'lager@example.de'), api_product_sale_test_read(array('email_bcc' => ' lager@example.de '))['columns']);
	api_product_sale_test_refused('email_bcc', array('email_bcc' => 'lager'));
	api_product_sale_test_refused('order_receipt_bcc_email_address', array('order_receipt_bcc_email_address' => 'lager'));
	api_product_sale_test_refused('email_bcc', array('email_bcc' => str_repeat('a', 95) . '@example.de'));
	api_product_sale_test_refused('form_name', array('form_name' => str_repeat('ü', 101)));
	pg_assert_false(isset(api_product_sale_test_read(array('form_name' => str_repeat('ü', 100)))['refused']));
	api_product_sale_test_refused('form_label_column_width', array('form_label_column_width' => 101));

	// No width is the empty column: the form draws a 0 as "width: 0%".
	$read = api_product_sale_test_read(array('form_label_column_width' => 0), array('form_label_column_width' => '30'));
	pg_assert_same(array('form_label_column_width' => ''), $read['columns']);
}

function test_api_product_sale_submit_form_values()
{
	$read = api_product_sale_test_read(array(
		'submit_form'                     => true,
		'submit_form_custom_form_page_id' => 9,
		'submit_form_create'              => true,
		'submit_form_create_fields'       => array(array('form_field_id' => 31, 'value' => ' ^^order_number^^ ')),
		'submit_form_update_where_field'  => '32'
	));

	pg_assert_same('9', $read['columns']['submit_form_custom_form_page_id']);
	pg_assert_same(array('create' => array(array('form_field_id' => 31, 'value' => '^^order_number^^')), 'update' => array()), $read['form_values']);

	$form = array('submit_form_custom_form_page_id' => 9);

	api_product_sale_test_refused('submit_form_create_fields', array('submit_form_create_fields' => array(array('form_field_id' => 41, 'value' => 'x'))), $form);
	api_product_sale_test_refused('submit_form_update_fields', array('submit_form_update_fields' => array(array('form_field_id' => 31, 'value' => 'x'), array('form_field_id' => 31, 'value' => 'y'))), $form);
	api_product_sale_test_refused('submit_form_update_where_field', array('submit_form_update_where_field' => '33'), $form);
	api_product_sale_test_refused('submit_form_update_where_field', array('submit_form_update_where_field' => '41'), $form);
	pg_assert_same(array('submit_form_update_where_field' => 'reference_code'), api_product_sale_test_read(array('submit_form_update_where_field' => 'reference_code'), $form)['columns']);
}

function test_api_product_sale_another_form_needs_its_own_fields()
{
	$form = array('submit_form_custom_form_page_id' => 9);
	$values = array('create' => array(array('form_field_id' => 31, 'value' => 'x')));

	api_product_sale_test_refused('submit_form_create_fields', array('submit_form_custom_form_page_id' => 8), $form, array(), $values);

	$read = api_product_sale_test_read(array('submit_form_custom_form_page_id' => 8, 'submit_form_create_fields' => array(array('form_field_id' => 41, 'value' => 'x'))), $form, array(), $values);

	pg_assert_same(array('create' => array(array('form_field_id' => 41, 'value' => 'x')), 'update' => array()), $read['form_values']);
}

function test_api_product_sale_a_part_of_a_bundle_stays_one()
{
	api_product_sale_test_refused('recurring', array('recurring' => true, 'payment_period' => 'Monthly'), array(), array('component' => true));
	api_product_sale_test_refused('gift_card', array('gift_card' => true), array(), array('component' => true));
}

function test_api_product_sale_schema_names_what_is_presented()
{
	pg_assert_same(array_keys(api_product_sale_test_stored()), array_keys(api_product_sale_schema()));
	pg_assert_same(false, array_key_exists('access_when_paid', api_product_sale_schema()));
}
