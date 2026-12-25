<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the six forms whose first card read "Main Informations"
 * (Create/Edit Key Code, the e-mail campaign profile, the calendar event,
 * the product attribute, the short link and the contact group): the set of
 * field names each posts, and the card named by what it holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function main_informations_cards_source($path)
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
	pg_assert_true(is_string($source) && $source !== '', $path . ' readable');
	return (string) $source;
}

// Names posted by the form controls of a source: plain markup, the
// liveform's output_field(array('name' => …)), pg_picker_field() and
// pg_picker_product_field().
function main_informations_cards_field_names($source)
{
	preg_match_all('/<(?:input|select|textarea|button)\b[^>]*\bname="([A-Za-z][\w\[\]-]*)"/', $source, $markup);
	preg_match_all('/\'name\'\s*=>\s*\'([A-Za-z][\w\[\]-]*)\'/', $source, $liveform);
	preg_match_all('/pg_picker_field\(\'\w+\',\s*\'([A-Za-z][\w\[\]-]*)\'/', $source, $picker);
	preg_match_all('/pg_picker_product_field\(\'([A-Za-z][\w\[\]-]*)\'/', $source, $product);
	$names = array_values(array_unique(array_merge($markup[1], $liveform[1], $picker[1], $product[1])));
	sort($names);
	return $names;
}

function test_main_informations_cards_field_names_unchanged()
{
	$expected = array(
		'includes/templates/edit_key_code.php' => array('code', 'delete', 'enabled', 'enabled_was', 'expiration_date', 'limit', 'notes', 'offer_code', 'quantity', 'report', 'single_use', 'submit_button'),
		'includes/forms/email_campaign_profile_form.php' => array('action', 'bcc_email_address', 'body', 'calendar_event_id', 'contact_group_id', 'custom_form_page_id', 'email_campaign_profile_id', 'enabled', 'format', 'from_email_address', 'from_name', 'name', 'page_id', 'product_id', 'purpose', 'reply_email_address', 'schedule_base', 'schedule_length', 'schedule_period', 'schedule_time', 'schedule_unit', 'subject'),
		'includes/forms/calendar_event_form.php' => array('all_day', 'calendar_', 'calendar_event_location_', 'end_time', 'full_description', 'limit_reservations', 'location', 'name', 'next_page_id', 'no_remaining_spots_message', 'notes', 'notify_reserved', 'number_of_initial_spots', 'number_of_remaining_spots', 'product_id', 'published', 'recurrence', 'recurrence_day_fri', 'recurrence_day_mon', 'recurrence_day_sat', 'recurrence_day_sun', 'recurrence_day_thu', 'recurrence_day_tue', 'recurrence_day_wed', 'recurrence_month_type', 'recurrence_type', 'reservations', 'reserve_button_label', 'separate_reservations', 'short_description', 'show_end_time', 'show_start_time', 'start_time', 'total_recurrence_number', 'unpublish_days'),
		'includes/forms/product_attribute_form.php' => array('label', 'name', 'several', 'several_shown'),
		'includes/forms/short_link_form.php' => array('catalog_detail_page_id', 'catalog_page_id', 'destination_type', 'file', 'name', 'page_id', 'product_group_id', 'product_id', 'redirect_code', 'tracking_code', 'url'),
		'includes/forms/contact_group_form.php' => array('description', 'email_subscription', 'email_subscription_type', 'kind', 'name', 'rules', 'switch_rows'),
	);

	foreach ($expected as $path => $names) {
		pg_assert_same($names, main_informations_cards_field_names(main_informations_cards_source($path)), $path . ' posts the same fields');
	}
}

function test_main_informations_cards_named_by_content()
{
	$cards = array(
		'includes/templates/edit_key_code.php' => 'Key code and offer code',
		'includes/forms/email_campaign_profile_form.php' => 'Name and trigger',
		'includes/forms/calendar_event_form.php' => 'Name and description',
		'includes/forms/product_attribute_form.php' => 'Name and label',
		'includes/forms/short_link_form.php' => 'Short Link Name',
		'includes/forms/contact_group_form.php' => 'Contact Group Name',
	);

	foreach ($cards as $path => $card) {
		$source = main_informations_cards_source($path);
		pg_assert_true(strpos($source, 'Main Informations') === false, $path . ' has no "Main Informations" card');
		pg_assert_true(strpos($source, "lang('" . $card . "')") !== false, $path . ' names its card ' . $card);
	}
}
