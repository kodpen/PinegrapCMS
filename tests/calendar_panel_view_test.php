<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's calendar view (get_calendar() in
 * includes/fn/calendar.php with a user): the reservation dot, removed
 * repeating instances, the weekly day cards and the picker row; the site's
 * dot in words and the line that explains it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_month.php');

function test_calendar_availability_icon_site_says_it_in_words()
{
	$open = pg_calendar_availability_icon(true, false);
	$closed = pg_calendar_availability_icon(false, false);

	pg_assert_contains('>' . h(lang('Reservations open')) . ': </span>', $open);
	pg_assert_contains('>' . h(lang('Reservations closed')) . ': </span>', $closed);
	pg_assert_contains('aria-hidden="true">&#9679;</span>', $open, 'the filled dot');
	pg_assert_contains('aria-hidden="true">&#9675;</span>', $closed, 'the hollow one: told apart without the colour');
	pg_assert_contains('position: relative', $open, 'the hidden words stay inside a calendar that scrolls');
	pg_assert_false(strpos($open . $closed, 'visually-hidden'), 'a site\'s theme need not know the class');
}

function test_calendar_availability_legend_names_the_dots_drawn()
{
	$open = pg_calendar_availability_icon(true, false);
	$closed = pg_calendar_availability_icon(false, false);

	pg_assert_same('', pg_calendar_availability_legend(array()));
	pg_assert_same('', pg_calendar_availability_legend(array('')), 'an event without reservations');

	$one = pg_calendar_availability_legend(array('', $open, $open));
	pg_assert_same(1, substr_count($one, h(lang('Reservations open'))));
	pg_assert_same(0, substr_count($one, h(lang('Reservations closed'))));

	$both = pg_calendar_availability_legend(array($closed, $open));
	pg_assert_true(strpos($both, h(lang('Reservations open'))) < strpos($both, h(lang('Reservations closed'))), 'in one order');
}

function test_calendar_availability_icon_panel_names_what_it_means()
{
	$open = pg_calendar_availability_icon(true, array('role' => 0));
	$closed = pg_calendar_availability_icon(false, array('role' => 0));

	pg_assert_contains('class="pg-cal-avail is-open"', $open);
	pg_assert_contains('class="visually-hidden">' . h(lang('Reservations open')) . '</span>', $open);
	pg_assert_contains('class="pg-cal-avail is-closed"', $closed);
	pg_assert_contains('class="visually-hidden">' . h(lang('Reservations closed')) . '</span>', $closed);
	pg_assert_same(false, strpos($open . $closed, 'title='), 'the event\'s tooltip says it');
	pg_assert_true(strpos($open . $closed, 'style=') === false, 'no inline colour in the panel');
}

function test_calendar_occurrence_states_in_words()
{
	$row = function ($published, $removed) {
		return array('published' => $published, 'hidden_exception' => $removed);
	};

	pg_assert_same(array(), pg_calendar_occurrence_states($row('1', '0'), null));
	pg_assert_same(array('unpublished' => lang('Not published')), pg_calendar_occurrence_states($row('0', '0'), null));
	pg_assert_same(array('removed' => lang('Removed'), 'unpublished' => lang('Not published')), pg_calendar_occurrence_states($row('0', '1'), null));
	pg_assert_same(array('open' => lang('Reservations open')), pg_calendar_occurrence_states($row('1', '0'), true));
	pg_assert_same(array('closed' => lang('Reservations closed')), pg_calendar_occurrence_states($row('1', '0'), false));
}

function test_calendar_state_pills()
{
	pg_assert_same('', pg_calendar_state_pills_html(array()));
	pg_assert_same(' <span class="pg-pill pg-tone-gray">&lt;b&gt;</span>', pg_calendar_state_pills_html(array('unpublished' => '<b>')));
	pg_assert_contains('pg-tone-teal', pg_calendar_state_pills_html(array('open' => 'x')));
}

// The week's list and the closing window have room for the words; the line
// that explains the star stands under the month alone.
function test_calendar_star_stands_in_the_month_only()
{
	$calendar = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	$close = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar_day_close_html.php');

	pg_assert_same(1, substr_count($calendar, 'pg_calendar_unpublished_mark()'), 'its declaration');
	pg_assert_contains("foreach ((\$by_day && (\$view != 'weekly')) ? \$events : array() as \$event) {", $calendar);
	pg_assert_contains('pg_calendar_state_pills_html(pg_calendar_occurrence_states(', $calendar);
	pg_assert_same(false, strpos($close, 'pg_calendar_unpublished_mark('));
	pg_assert_contains('pg_calendar_state_pills_html(', $close);
}

function test_calendar_panel_view_markup()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	// A removed instance was drawn like a live one: the class had no rule.
	pg_assert_contains('.calendar_event_exception,', $css);
	pg_assert_contains("\$start_strikethrough_tag = '<span class=\"calendar_event_exception\">';", $source);

	// The weekly list is a card per day in the panel, a fieldset on the site.
	pg_assert_contains('<section class="card pg-cal-day mb-3">', $source);
	pg_assert_contains('<fieldset style="margin-bottom: 15px"', $source);

	// Each select is as wide as its values: a share of the row cut them
	// ("Monthl", "-Al") at a large browser text size.
	pg_assert_same(3, substr_count($source, '<div class="col-auto align-self-center">'));
	pg_assert_contains('<span class="bi bi-chevron-left" aria-hidden="true"></span>', $source);
}

// Below 768 px the card head took four rows (233 px at 360 px): the stepper
// with the month, then each select on a full row. It is the shared toolbar's
// two rows now: the stepper and the period in .pg-toolbar-head, the selects
// in .pg-toolbar-tools, as wide as their values on one scrolling line. The
// md: classes keep the wide layout as it was.
function test_calendar_panel_head_is_two_phone_rows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	// The month's name and the week go under the stepper when a large text
	// size leaves them no room, as the Status value goes under its label.
	pg_assert_same(2, substr_count($source, '<div class="pg-toolbar-head flex-wrap">'));
	pg_assert_contains('<div class="input-group flex-wrap">', $source);
	pg_assert_contains('<select name="status" class="form-control w-auto my-1"', $source);
	pg_assert_contains('<form id="form" method="get" class="row gx-0 md:gx-7 md:justify-content-end pg-toolbar-tools">', $source);
	pg_assert_false(strpos($source, 'sm:col-5') !== false);
	// The week beside the stepper is its short range; the long dates stay
	// above the stepper from 768 px up.
	pg_assert_contains("pg_list_period_heading(\$week, null, true)", $source);
	pg_assert_contains('<span class="d-none md:d-block fw-bold mb-2">', $source);
}

function test_calendar_panel_has_no_upcoming_view()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/calendars.php');

	// The panel never fills the events' calendars the upcoming list reads.
	pg_assert_contains("array('', 'monthly', 'weekly'), true)", $source);
}

// On a phone the month scrolls sideways inside .monthly. Positioned, the box
// is the containing block of the visually hidden "Removed: " label before a
// removed occurrence, which the outer card was: the label stood at its place
// in the wide grid outside the box and the whole page scrolled sideways. The
// site keeps its markup.
function test_calendar_panel_month_box_holds_its_hidden_labels()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');

	pg_assert_contains("\$output_calendar = '<div class=\"monthly' . (\$user ? ' position-relative' : '') . '\">", $source);
}

function test_calendar_occurrence_query_names_a_repeat()
{
	pg_assert_same('', pg_calendar_occurrence_query(0));
	pg_assert_same('', pg_calendar_occurrence_query('0'));
	pg_assert_same('&recurrence_number=3', pg_calendar_occurrence_query(3));
}

// The panel's Weekly view linked every repeat of an event without its
// number (only the site's branch added it), so Edit Calendar Event opened
// the first occurrence and showed and saved its Remaining Spots.
function test_calendar_every_view_links_the_occurrence()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	$start = strpos($source, 'function get_calendar(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_same(3, substr_count($body, '$recurring_query_string = pg_calendar_occurrence_query($event[\'recurrence_number\']);'));
	pg_assert_same(0, substr_count($body, '$recurring_query_string = \'&recurrence_number=\''));
}

// A theme that moves the spans of a calendar's list (the starter's moves them
// by 26 pixels) moved the dot twice, over the first letters of the event.
function test_calendar_site_dot_is_moved_once()
{
	foreach (array(true, false) as $available) {
		$icon = pg_calendar_availability_icon($available, false);

		pg_assert_same(1, substr_count($icon, 'position: relative'), 'the pair is what a theme places');
		pg_assert_true((bool) preg_match('/<span style="position: static;[^"]*" aria-hidden="true">/', $icon), 'the dot keeps its place in the pair');
	}
}
