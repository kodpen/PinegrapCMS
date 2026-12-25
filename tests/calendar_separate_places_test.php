<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Manage Reservations Separately" of a calendar event whose
 * places are sold: the setting stays as it is, on every way Edit Event has
 * to change it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_calendar_separate_places_change_rule()
{
	pg_assert_true(!pg_calendar_event_separate_change_ok('1', '', true), 'sold: an unticked box is refused');
	pg_assert_true(!pg_calendar_event_separate_change_ok('0', '1', true), 'sold: a ticked box is refused');
	pg_assert_true(pg_calendar_event_separate_change_ok('1', '1', true), 'sold: the same value is saved');
	pg_assert_true(pg_calendar_event_separate_change_ok('0', '', true), 'sold: off and not posted is the same value');
	pg_assert_true(pg_calendar_event_separate_change_ok('1', '', false), 'nothing sold: switched off');
	pg_assert_true(pg_calendar_event_separate_change_ok('0', '1', false), 'nothing sold: switched on');
}

function test_calendar_separate_places_sold_counts_as_the_recount()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
	$start = strpos($source, 'function pg_calendar_event_places_sold(');
	pg_assert_true($start !== false, 'the read exists');

	$body = substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
	pg_assert_contains("orders.status NOT IN ('incomplete', 'cancelled')", $body, 'placed orders that are not cancelled');
	pg_assert_contains('pg_order_item_active_sql()', $body, 'no line saved for later');
	pg_assert_contains('pg_calendar_event_returned_sql(', $body, 'refunded units hold no place');
	pg_assert_contains('order_returns.refunded_at > 0', pg_test_function_source('pg_calendar_event_returned_sql'), 'and only a refunded return gives them back');
	pg_assert_true(strpos($body, 'recurrence_number') === false, 'a sale on any date counts');
}

function test_calendar_separate_places_checked_before_the_save()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	$check = strpos($source, 'pg_calendar_event_form_separate_check($liveform');
	$spots = strpos($source, "\$spots_decision = '';");
	$update = strpos($source, 'UPDATE calendar_events');

	pg_assert_true(($check !== false) && ($check < $spots) && ($spots < $update), 'the setting is checked before the places and the save');
}

// A locked box posts nothing, as an unticked one: the hidden field tells
// them apart.
function test_calendar_separate_places_locked_box()
{
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');

	$liveform = new liveform('calendar_separate_places_test');
	$liveform->assign_field_value('separate_reservations', '1');

	$open = pg_calendar_event_form_separate_field($liveform, true, false);
	pg_assert_true(strpos($open, ' disabled') === false, 'open while nothing is sold');
	pg_assert_true(strpos($open, 'type="hidden"') === false, 'no stored value beside an open box');

	$locked = pg_calendar_event_form_separate_field($liveform, true, true);
	pg_assert_contains(' disabled', $locked, 'locked');
	pg_assert_contains('checked="checked"', $locked, 'shows the stored value');
	pg_assert_contains('<input type="hidden" name="separate_reservations" value="1">', $locked, 'the stored value is posted');
	pg_assert_same(1, substr_count($locked, pg_calendar_event_form_separate_locked_text()), 'the reason once');

	$liveform->mark_error('separate_reservations', pg_calendar_event_form_separate_locked_text());
	$refused = pg_calendar_event_form_separate_field($liveform, true, true);
	pg_assert_contains('invalid-feedback', $refused, 'the refusal under the field');
	pg_assert_same(1, substr_count($refused, pg_calendar_event_form_separate_locked_text()), 'the reason once after a refusal');
	pg_assert_contains('is-invalid', $refused, 'the switch draws the invalid frame');
	pg_assert_true(strpos($refused, 'border: red') === false, 'no second, square frame inside the switch');

	$liveform->remove_form();
}

// An event that no longer repeats keeps its places on date 0, whichever
// date's address opened the screen.
function test_calendar_separate_places_not_repeating_reads_date_zero()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');

	pg_assert_contains("if ((\$liveform->get_field_value('recurrence') == 1) && (\$liveform->get_field_value('separate_reservations') == 1)) {", $source, 'the shown places are those the save compares with');
}
