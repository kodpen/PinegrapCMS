<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the create forms whose answer was lost and which are sent again
 * (includes/fn/form_saved_once.php): a batch of key codes, a volunteer
 * programme and its shifts, a queue place, a stock count, a booking service.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The form carries the key; the screen asks after the form token's check,
// before the work, and remembers the save before the redirect.
function form_saved_once_records_check($file, $name, $work, $printed_in)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$ask = strpos($source, "pg_form_saved_once_open('" . $name . "')");
	$make = strpos($source, $work, (int) $ask);
	$keep = strpos($source, "pg_form_saved_once_remember('" . $name . "'");

	pg_assert_true($ask !== false, $file . ' asks for the first save');
	pg_assert_true(strpos(substr($source, 0, (int) $ask), 'validate_token_field()') !== false, $file . ' checks the form token first');
	pg_assert_true(($make !== false) && ($keep !== false) && ($make < $keep), $file . ' asks, then makes, then keeps');
	pg_assert_true(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $printed_in), 'pg_form_saved_once_field()') !== false, $printed_in . ' prints the key');
}

function test_form_saved_once_a_batch_of_key_codes_is_made_once()
{
	form_saved_once_records_check('add_key_code.php', 'add_key_code', 'INSERT INTO key_codes', 'includes/templates/edit_key_code.php');
}

function test_form_saved_once_a_programme_its_shifts_a_place_and_a_count_are_made_once()
{
	form_saved_once_records_check('edit_volunteer_programme.php', 'volunteer_programme_add', 'pg_volunteer_programme_create(', 'view_volunteer_programmes.php');
	form_saved_once_records_check('edit_volunteer_programme.php', 'volunteer_shift_add', 'pg_volunteer_shift_add(', 'includes/fn/volunteer_board_view.php');
	form_saved_once_records_check('edit_queue_place.php', 'queue_place_add', 'pg_waiting_place_create(', 'view_queue_places.php');
	form_saved_once_records_check('erp_stock_counts.php', 'erp_stock_counts', 'erp_stock_count_create(', 'erp_stock_counts.php');
}

// The link is shown once, so the person who never saw it is told how to get one.
function test_form_saved_once_a_cart_quote_is_made_once_and_says_how_to_get_a_link()
{
	form_saved_once_records_check('add_cart_quote.php', 'add_cart_quote', 'pg_cart_quote_create(', 'add_cart_quote.php');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_cart_quote.php');
	$find = strpos($source, 'pg_form_saved_once_find(');

	pg_assert_true(($find !== false) && ($find < strpos($source, 'pg_form_saved_once_open(')), 'the word on the link is left before the screen changes');
	pg_assert_contains("/view_cart_quotes.php?id=' . (int) \$result['id']", $source, 'the second sending opens the first quote');
}

function test_booking_service_of_the_same_drawn_form_is_known()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_settings.php');

	// As the new service's row is cleaned, and as the table holds it.
	$new = array('name' => 'Consultation', 'length_minutes' => 30, 'price' => 12500, 'enabled' => 1, 'sort_order' => 3, 'own_hours' => '');
	$known = array(
		7 => array('id' => '7', 'name' => 'Consultation', 'length_minutes' => '30', 'price' => '12500', 'enabled' => '1', 'sort_order' => '2', 'own_hours' => null),
		9 => array('id' => '9', 'sort_order' => '3') + array('name' => 'Consultation', 'length_minutes' => '30', 'price' => '12500', 'enabled' => '1', 'own_hours' => null),
	);

	pg_assert_same(9, pg_booking_settings_service_added($new, $known), 'the same form sent again');
	pg_assert_same(0, pg_booking_settings_service_added(array('sort_order' => 4) + $new, $known), 'the form drawn anew carries the next place: another service');
	pg_assert_same(0, pg_booking_settings_service_added(array('price' => 9000) + $new, $known), 'another price is another service');
	pg_assert_same(0, pg_booking_settings_service_added($new, array()), 'none stored');

	$save = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/bookings.save.php');
	$ask = strpos($save, 'pg_booking_settings_service_added(');
	pg_assert_true(($ask !== false) && ($ask < strpos($save, 'pg_booking_settings_save_services(')), 'the save asks before it writes');
}
