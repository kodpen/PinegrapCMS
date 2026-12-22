<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words around the calendar of the Zoo, Planetarium, Sports
 * Club, Theatre and Events design templates: an event may be published
 * without reservations, as the sample events are, so the calendar page, its
 * event page and the links to it promise a booking only where one is taken.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The files that write each template's calendar page and event page.
function _test_calendar_words_files()
{
	return array(
		'pinegrap-zoo/events.php',
		'pinegrap-planetarium/nights.php',
		'pinegrap-sportsclub/events.php',
		'pinegrap-theatre/performances.php',
		'pinegrap-events/events.php',
	);
}

// The lang() literals of one file that name a booking and are read by a
// visitor: the search words of the page are left out.
function _test_calendar_words_literals($file)
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $file);
	$source = preg_replace('/\$searchable\([^\n]*/', '', $source);
	preg_match_all("/lang\('((?:[^'\\\\]|\\\\.)*)'\)/", $source, $m);

	return array_map('stripslashes', $m[1]);
}

function test_calendar_page_says_what_holds_without_reservations()
{
	foreach (_test_calendar_words_files() as $file) {
		$literals = _test_calendar_words_literals($file);
		$leads = array_values(array_filter($literals, function ($text) {
			return strpos($text, 'as a ticket with its code') !== false;
		}));
		pg_assert_same(1, count($leads), "$file: one line under the calendar's title");
		pg_assert_contains(' by the month. Open an event for its details; where places are taken online, each comes as a ticket with its code.', $leads[0], "$file: the line holds with and without reservations");
	}
}

function test_calendar_links_and_descriptions_promise_no_booking()
{
	foreach (_test_calendar_words_files() as $file) {
		foreach (_test_calendar_words_literals($file) as $text) {
			foreach (array('to book in the calendar', 'with places to book', 'the way to book', 'Open one to book', 'Open an event to book') as $promise) {
				pg_assert_false(strpos($text, $promise) !== false, "$file: \"$text\" promises a booking");
			}
		}
	}
}

// What the template's card says of the calendar is what its pages keep.
function test_template_descriptions_promise_no_booking()
{
	foreach (_test_calendar_words_files() as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/' . dirname($file) . '.php');
		pg_assert_false(strpos($source, 'with places to book') !== false, dirname($file) . ': the description');
		pg_assert_false(strpos($source, 'whose places are booked') !== false, dirname($file) . ': the points on its card');
	}
}
