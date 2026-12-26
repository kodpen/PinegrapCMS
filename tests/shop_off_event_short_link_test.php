<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two windows while the shop is switched off (Site Settings >
 * Features): Create / Edit Calendar Event offers no Reservation Product but
 * the one the event already has, and the File Manager's short link window
 * offers no destination in the shop but the one the link already has.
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
require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

function test_shop_off_a_new_event_is_offered_no_product()
{
	$options = array('-Select product-' => '', 'A - Ticket (10.00)' => '4', 'B - Tour (20.00)' => 7);

	pg_assert_same($options, pg_calendar_event_form_product_options($options, '', true), 'the shop on: every product');
	pg_assert_same(array('-Select product-' => ''), pg_calendar_event_form_product_options($options, '', false), 'the shop off: only the empty choice');
}

function test_shop_off_an_event_keeps_its_product_marked()
{
	$options = array('-Select product-' => '', 'A - Ticket (10.00)' => '4', 'B - Tour (20.00)' => 7);

	pg_assert_same(
		array('-Select product-' => '', 'B - Tour (20.00) (' . lang('shop off') . ')' => '7'),
		pg_calendar_event_form_product_options($options, '7', false));
}

function test_shop_off_the_event_save_refuses_a_new_product_only()
{
	pg_assert_true(pg_calendar_event_form_product_refused('4', '', false), 'a new event');
	pg_assert_true(pg_calendar_event_form_product_refused('4', '7', false), 'another product for an event that has one');
	pg_assert_false(pg_calendar_event_form_product_refused('7', '7', false), 'its own product');
	pg_assert_false(pg_calendar_event_form_product_refused('', '7', false), 'the product taken off');
	pg_assert_false(pg_calendar_event_form_product_refused('0', '', false), 'no product, stored as 0');
	pg_assert_false(pg_calendar_event_form_product_refused('4', '', true), 'the shop on');
}

// The stored product comes from the event's row: a product read from the
// request would let any product through.
function test_shop_off_the_event_form_and_save_use_the_stored_product()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

	pg_assert_contains('pg_calendar_event_form_kinds_html($liveform, $user, $stored_product_id, $product_id, $calendar_event_id)', $source, 'the field');
	pg_assert_contains('pg_calendar_event_form_product_refused($row[\'product_id\'],', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_kinds_form.php'), 'the save of a further ticket kind');
	pg_assert_contains("pg_calendar_event_form_product_refused(\$liveform->get_field_value('product_id'), \$stored_product_id)", $source, 'the save');
	pg_assert_true(strpos($source, 'validate_required_field(\'product_id\'') < strpos($source, "pg_calendar_event_form_product_refused(\$liveform->"), 'after the required check, which clears the field\'s error');
	pg_assert_same(2, substr_count($source, '$stored_product_id = pg_calendar_event_form_stored_product($calendar_event_id);'), 'both read the row');
	pg_assert_contains('SELECT product_id FROM calendar_events WHERE id = ?', $source, 'the row');
}

function test_shop_off_the_short_link_window_offers_a_new_link_no_shop_destination()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_true(preg_match('/pg_shop_choices\(\s*array\([^;]*\'product_group\'[^;]*\'product\'[^;]*\),\s*pg_short_link_form_shop_types\(\),\s*\$explorer_stored_type\)/s', $source) === 1, 'the types pass the shop\'s switch');
	pg_assert_contains("shortLinkTypes[shortLinkEditing ? shortLinkEditing.destination_type : ''] || shortLinkTypes['']", $source, 'a link keeps its own type, a new one has none');
	pg_assert_false(strpos($source, '<option value="product_group">') !== false, 'no fixed Product Group option');
	pg_assert_false(strpos($source, '<option value="product">') !== false, 'no fixed Product option');
}
