<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a form's page outside its application programme's period: the
 * programme's text in place of the form, never in the editor, and a stored
 * copy of the page that ends when the period turns
 * (includes/fn/application_programs.php, widgets.php, page_cache.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A US grant opening at nine in Chicago, a German prize closing at six in Berlin.
function _application_outside_time($zone, $moment)
{
	return (new DateTime($moment, new DateTimeZone($zone)))->getTimestamp();
}

function test_application_form_outside_period_turns_at_the_next_time()
{
	$opens = _application_outside_time('America/Chicago', '2027-01-04 09:00:00');
	$closes = _application_outside_time('America/Chicago', '2027-03-15 17:00:00');
	$grant = array('status' => 1, 'opens_at' => $opens, 'closes_at' => $closes);

	pg_assert_same($opens, pg_application_period_turns_at($grant, $opens - 1));
	pg_assert_same($closes, pg_application_period_turns_at($grant, $opens));
	pg_assert_same($closes, pg_application_period_turns_at($grant, $closes - 1));
	pg_assert_same(0, pg_application_period_turns_at($grant, $closes), 'closed for good');
	pg_assert_same(0, pg_application_period_turns_at(array('status' => 0) + $grant, $opens - 1), 'a draft programme');
	pg_assert_same(0, pg_application_period_turns_at(array('status' => 2) + $grant, $opens), 'closed by hand');
	pg_assert_same(0, pg_application_period_turns_at(array('status' => 1, 'opens_at' => 0, 'closes_at' => 0), $opens), 'no times set');
}

function test_application_form_outside_period_not_in_the_editor()
{
	pg_assert_same('', pg_cf_form_outside_text(0, 'preview'), 'a widget with no form');
	pg_assert_same('', pg_cf_form_outside_text(5, 'edit'), 'its editor sees the form');
	pg_assert_same('', pg_cf_form_outside_text(5, 'background'), 'and so does the Preview');
}

function test_application_form_outside_period_asked_before_the_form_is_drawn()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$body = substr($source, strpos($source, 'function _render_system_widget_custom_form('), 12000);
	$asked = strpos($body, 'pg_cf_form_outside_text($form_page_id, $mode)');
	pg_assert_true($asked !== false, 'the designed form asks');
	pg_assert_true(strpos($body, 'pg_cf_form_closed($cf_page_row, $mode)') < $asked, 'after the switched-off answer');
	pg_assert_true($asked < strpos($body, 'pg_cf_apply_field_bindings($tree_decoded'), 'before any field is drawn');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');
	$asked = strpos($source, 'pg_application_form_outside_text($current_page_id)');
	pg_assert_true($asked !== false, 'the classic form asks');
	pg_assert_true($asked < strpos($source, 'get_form_info('), 'before any field is drawn');
}

// The clock opens and closes a form without anybody saving anything.
function test_application_form_outside_period_ends_the_stored_page()
{
	$before = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	$drawn = _application_outside_time('Europe/Berlin', '2026-12-23 17:30:00');
	$closes = _application_outside_time('Europe/Berlin', '2026-12-23 18:00:00');
	$midnight = _application_outside_time('Europe/Berlin', '2026-12-24 00:00:00');

	pg_assert_same($midnight, pg_page_cache_ends($drawn), 'nothing named: the day');
	pg_page_cache_ends_by(0);
	pg_page_cache_ends_by($midnight + 86400);
	pg_assert_same($midnight, pg_page_cache_ends($drawn), 'a later moment does not lengthen it');
	pg_page_cache_ends_by($closes);
	pg_page_cache_ends_by($closes + 600);
	pg_assert_same($closes, pg_page_cache_ends($drawn), 'the earliest one named');
	pg_assert_same('expired', pg_page_cache_freshness($drawn, $closes, 7200, pg_page_cache_ends($drawn)), 'not served from the closing second on');

	date_default_timezone_set($before);
}
