<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the calendar event form when the person has no calendar to post
 * to: what it says, whom it offers Create Calendar, and that a refused save
 * keeps what was typed (includes/forms/calendar_event_form.php).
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

function test_calendar_event_without_calendar_screen_offers_create_calendar()
{
	$html = pg_calendar_event_form_no_calendar_screen(true);

	pg_assert_contains(h(lang('No calendar yet')), $html);
	pg_assert_contains('href="add_calendar.php"', $html);
	pg_assert_contains(h(lang('Create Calendar')), $html);
}

function test_calendar_event_without_calendar_screen_names_who_can_help()
{
	$html = pg_calendar_event_form_no_calendar_screen(false);

	// add_calendar.php refuses this person, and other people's calendars may exist.
	pg_assert_false(strpos($html, 'add_calendar.php'), 'a link that refuses the person is offered');
	pg_assert_false(strpos($html, h(lang('No calendar yet'))), 'the text says the site has no calendar');
	pg_assert_contains(h(lang('No calendar is open to you')), $html);
	pg_assert_contains(h(lang('An event is posted to a calendar. Ask a manager to open one to you.')), $html);
}

function test_calendar_event_without_calendar_list_keeps_the_typed_event_open()
{
	$html = pg_calendar_event_form_no_calendar_list(true);

	pg_assert_contains('id="calendars-feedback"', $html, 'the list has nothing its aria-describedby can name');
	pg_assert_true(preg_match('/<a [^>]*href="add_calendar\.php"[^>]*target="_blank"/', $html) === 1, 'the link leaves the typed event');

	$html = pg_calendar_event_form_no_calendar_list(false);

	pg_assert_false(strpos($html, 'add_calendar.php'), 'a link that refuses the person is offered');
	pg_assert_contains(h(lang('An event is posted to a calendar. Ask a manager to open one to you.')), $html);
}

function test_calendar_event_without_calendar_refusal_does_not_ask_to_select_one()
{
	pg_assert_same(lang('Please select at least one calendar.'), pg_calendar_event_form_calendar_error(true, true));
	pg_assert_same(lang('There is no calendar to post to yet.'), pg_calendar_event_form_calendar_error(false, true));
	pg_assert_same(lang('No calendar is open to you.'), pg_calendar_event_form_calendar_error(false, false));
}

function test_calendar_event_without_calendar_create_screen_draws_no_form_unless_a_save_was_refused()
{
	$add = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_calendar_event.php');

	pg_assert_contains('if (!$offered_calendar_ids && !$liveform->check_form_errors()) {', $add);
	pg_assert_contains('pg_calendar_event_form_no_calendar_screen($user[\'role\'] < 3)', $add);
}
