<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the All Offers and All Gift Cards lists
 * (pg_offer_list_row(), pg_gift_card_list_row_cells()): their days as
 * dates, their moments, a gift card's amounts in minor units; an open end
 * and an immediate delivery keep their words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $list_view_export_values_ogc_name => $list_view_export_values_ogc_value) {
	if (!defined($list_view_export_values_ogc_name)) {
		define($list_view_export_values_ogc_name, $list_view_export_values_ogc_value);
	}
}

if (!class_exists('liveform')) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/offer_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/gift_card_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_list_edit.php');

function list_view_export_values_offer(array $over = array())
{
	return $over + array(
		'id' => 4, 'code' => 'SPRING', 'description' => 'Ten off', 'status' => 'active', 'status_label' => 'Active',
		'enabled' => true, 'require_code' => 1, 'incomplete' => false, 'start_date' => '2026-03-01', 'end_date' => '2026-06-01',
		'modified' => 'now', 'modified_by' => 'ayse', 'timestamp' => 1795000000, 'sentence' => 's',
		'condition_chips' => array(), 'action_chips' => array(), 'upsell' => false);
}

function test_list_view_export_values_offers()
{
	$cells = pg_offer_list_row(list_view_export_values_offer(), pg_offer_edit_columns())['cells'];

	pg_assert_same(array('type' => 'date', 'value' => '2026-03-01'), $cells['start_date']['export'] ?? null, 'the start day');
	pg_assert_same(array('type' => 'date', 'value' => '2026-06-01'), $cells['end_date']['export'] ?? null, 'the end day');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['modified']['export'] ?? null, 'the last change, not "3 days ago"');

	$cells = pg_offer_list_row(list_view_export_values_offer(array('end_date' => PG_OFFER_OPEN_END_DATE)), pg_offer_edit_columns())['cells'];
	pg_assert_false(isset($cells['end_date']['export']), 'an open end keeps its word');
}

function list_view_export_values_gift_card(array $over = array())
{
	return $over + array(
		'id' => 7, 'code' => '4059436642850475', 'amount' => 5000, 'balance' => 1250,
		'expiration_date' => '2026-12-31', 'notes' => '', 'from_name' => 'Ali', 'recipient_email_address' => 'a@example.com',
		'delivery_date' => '2026-12-24', 'created_username' => 'ayse', 'created_timestamp' => 1795000000,
		'last_modified_username' => 'ayse', 'last_modified_timestamp' => 1796000000, 'credit_user_id' => 0,
	);
}

function test_list_view_export_values_gift_cards()
{
	$cells = pg_gift_card_list_row_cells(list_view_export_values_gift_card(), '2026-11-05', array());

	pg_assert_same(array('type' => 'money', 'value' => 1250), $cells['balance']['export'] ?? null, 'the balance in minor units');
	pg_assert_same(array('type' => 'money', 'value' => 5000), $cells['original_amount']['export'] ?? null, 'the original amount');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-31'), $cells['expiration_date']['export'] ?? null, 'the last day, a date');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-24'), $cells['delivery_date']['export'] ?? null, 'the delivery day');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1795000000)), $cells['created']['export'] ?? null);
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', 1796000000)), $cells['last_modified']['export'] ?? null);

	$cells = pg_gift_card_list_row_cells(list_view_export_values_gift_card(array('expiration_date' => '0000-00-00', 'delivery_date' => '0000-00-00')), '2026-11-05', array());
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['expiration_date']['export'] ?? null, 'no expiry: an empty cell');
	pg_assert_false(isset($cells['delivery_date']['export']), 'an immediate delivery keeps its word');

	$cells = pg_gift_card_list_row_cells(list_view_export_values_gift_card(array('recipient_email_address' => '', 'delivery_date' => '0000-00-00')), '2026-11-05', array());
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['delivery_date']['export'] ?? null, 'no recipient: an empty cell');
}
