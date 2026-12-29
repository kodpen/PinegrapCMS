<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for bookable services, shipping methods and mailing lists in the
 * site translation: what of a row becomes a text, which rows are read, the
 * three groups of the Translations screen, the scopes of a save, and which
 * saves open a job (never a visitor's).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');

function translate_service_shipping_list_groups()
{
	return array('services' => 'booking_service', 'shipping' => 'shipping_method', 'lists' => 'contact_group');
}

// Each kind is a group of its own, and the group's scope names its rows.
function test_translate_named_rows_groups()
{
	pg_tr_load();

	$groups = pg_tr_owner_groups();

	foreach (translate_service_shipping_list_groups() as $group => $type) {
		pg_assert_true(isset($groups[$group]), $group . ' is listed');
		pg_assert_same(array($type), $groups[$group]['types']);
		pg_assert_same(array(array($type, '*')), pg_tr_scope_owners('group:' . $group));
		pg_assert_same(array(array($type, 5)), pg_tr_scope_owners($type . ':5'), 'the scope of a save');
		pg_assert_same($groups[$group]['label'], pg_tr_activity_scope_label($type . ':5', $groups, array()), 'the updates list names such a job');
	}

	pg_assert_same(lang('Bookable services'), $groups['services']['label']);
	pg_assert_same(lang('Shipping methods'), $groups['shipping']['label']);
	pg_assert_same(lang('Mailing Lists'), $groups['lists']['label']);

	$extract = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/extract.php');
	pg_assert_contains("\$groups = array('catalog', 'services', 'events', 'shipping', 'lists', 'mails', 'forms', 'gallery', 'pictures');", $extract, 'the whole site reads them');
}

// The name and the description are a text each, in order; an empty one is none.
function test_translate_named_rows_segments()
{
	pg_tr_load();

	$segments = pg_tr_named_row_segments(array('id' => 4, 'name' => 'Guided tour', 'description' => 'Two hours in the old town', 'code' => 'GT'));

	pg_assert_same(array('name', 'description'), array_column($segments, 'field'));
	pg_assert_same(array('Guided tour', 'Two hours in the old town'), array_column($segments, 'text'));
	pg_assert_same(array(0, 1), array_column($segments, 'position'));
	pg_assert_same(array('name'), array_column(pg_tr_named_row_segments(array('name' => 'Express', 'description' => ' ')), 'field'));
	pg_assert_same(array(), pg_tr_named_row_segments(array('name' => '', 'description' => null)));
}

// Only what a visitor is offered is read: a closed service, a disabled
// method and a group that is no mailing list stay out, also when the one row
// is read again on its save.
function test_translate_named_rows_only_what_a_visitor_sees()
{
	pg_tr_load();

	$conditions = array(
		'booking_service' => array('booking_services', 'enabled = 1 AND length_minutes > 0'),
		'shipping_method' => array('shipping_methods', "status = 'enabled'"),
		'contact_group'   => array('contact_groups', 'email_subscription = 1'),
	);

	foreach ($conditions as $type => $expected) {
		pg_assert_same('SELECT id, name, description FROM ' . $expected[0] . ' WHERE ' . $expected[1] . ' ORDER BY id', pg_tr_named_rows_sql($type));
		pg_assert_same('SELECT id, name, description FROM ' . $expected[0] . ' WHERE ' . $expected[1] . " AND id = '7' ORDER BY id", pg_tr_named_rows_sql($type, '7'));
	}

	pg_assert_same('', pg_tr_named_rows_sql('product'), 'another kind is not read here');
}

// The screen's "Used in:" and the translator's context know the kinds.
function test_translate_named_rows_are_named()
{
	pg_tr_load();

	$lines = pg_tr_screen_use_lines(
		array(array('owner_type' => 'contact_group', 'owner_id' => 3), array('owner_type' => 'shipping_method', 'owner_id' => 2), array('owner_type' => 'booking_service', 'owner_id' => 1)),
		array('booking_service:1' => 'Guided tour', 'shipping_method:2' => 'Express', 'contact_group:3' => 'Newsletter'));

	pg_assert_same(array('Guided tour', 'Express', 'Newsletter'), array_column($lines, 'label'));
	pg_assert_same(array(array('group' => 'services'), array('group' => 'shipping'), array('group' => 'lists')), array_column($lines, 'scope'));

	$context = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/context.php');

	foreach (translate_service_shipping_list_groups() as $type) {
		pg_assert_same(4, substr_count($context, "'" . $type . "'"), $type . ': the order, the owners, the names and their query');
	}
}

// The places that print a name and a description in one text translate each
// on its own; the pass over the page finds only whole texts.
function test_translate_named_rows_drawn_in_one_line()
{
	pg_assert_same('Express', pg_tr_data_text('Express'), 'unchanged in the source language');

	foreach (array('get_order_receipt.php' => 2, 'get_order_preview.php' => 2, 'get_order_receipt_in_plain_text.php' => 1, 'shipping.php' => 1, 'get_view_order_screen_content.php' => 2) as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, preg_match_all("/shipping_method_name'?\]? = pg_tr_data_text\(/", $source), $file);
	}

	pg_assert_contains("'method'       => pg_tr_data_text((string) \$ship_to['shipping_method_name']),", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php'), 'the "Delivery method" line of the legal documents');
	pg_assert_contains(': pg_tr_data_text($method);', pg_test_function_source('pg_ov_shipping_method_text'), 'the designed order page');

	pg_assert_contains('pg_tr_data_text((string) $description', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/stock_pickup.php'), 'the description before the pickup place');

	$preferences = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_email_preferences.php');
	pg_assert_contains("pg_tr_data_text((string) \$contact_group['name'])", $preferences);
	pg_assert_contains("pg_tr_data_text(trim((string) \$contact_group['description']))", $preferences);
}

// The Bookings screen saves every service it drew: only a new one, or one
// whose texts or place on the site changed, is sent.
function test_translate_booking_services_changed()
{
	$row = function ($id, $name, $enabled = 1, $description = '') {
		return array('id' => (string) $id, 'name' => $name, 'description' => $description, 'enabled' => (string) $enabled, 'price' => '100');
	};
	$before = array(1 => $row(1, 'Tour'), 2 => $row(2, 'Talk'), 3 => $row(3, 'Walk', 0), 4 => $row(4, 'Ride'));
	$after = array(1 => array('price' => '900') + $row(1, 'Tour'), 2 => $row(2, 'Lecture'), 3 => $row(3, 'Walk'), 4 => $row(4, 'Ride', 1, 'By bike'), 5 => $row(5, 'Swim'));

	pg_assert_same(array(2, 3, 4, 5), pg_booking_settings_services_changed($before, $after));
	pg_assert_same(array(), pg_booking_settings_services_changed($after, $after));
}

// A job is opened by the saves of the people who may edit the record ...
function test_translate_named_rows_saves_open_a_job()
{
	$saves = array(
		'includes/settings/bookings.save.php'       => 'booking_service',
		'includes/fn/shipping_methods.php'          => 'shipping_method',
		'includes/fn/shipping_method_list_edit.php' => 'shipping_method',
		'add_contact_group.php'                     => 'contact_group',
		'edit_contact_group.php'                    => 'contact_group',
		'includes/workspace/ai_campaign_kinds.php'  => 'contact_group',
		'includes/api/resources/contact_groups.php' => 'contact_group',
	);

	foreach ($saves as $file => $type) {
		pg_assert_contains("pg_tr_owner_auto_saved('" . $type . "', ", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// ... and by nothing a visitor does: a booking, a checkout, a subscription.
function test_translate_named_rows_visitor_opens_no_job()
{
	$files = array('booking_slots.php', 'booking_manage.php', 'email_preferences.php', 'get_email_preferences.php', 'shipping.php', 'shipping_method.php',
		'submit_order.php', 'express_order.php', 'billing_information.php', 'includes/fn/bookings.php', 'includes/fn/booking_manage.php',
		'includes/fn/widgets_booking.php', 'includes/fn/form_subscription.php', 'includes/fn/booking_settings.php');

	foreach ($files as $file) {
		pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_tr_owner_auto_saved(') === false, $file);
	}
}
