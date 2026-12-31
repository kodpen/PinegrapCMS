<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Team and working hours as folded rows: the rows' order and
 * names, each part's line of state and pill, the facts read from the
 * departments, the candidates, the year's days off and the calendar
 * addresses, and the pane drawn through pg_settings_fold() with every card
 * id kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_fold.php');

function test_settings_team_fold_order_and_faces()
{
	pg_assert_same(array('ws-departments', 'ws-people', 'ws-defaults', 'ws-calendar'), ws_team_fold_order(true), 'the rows in the plan\'s order');
	pg_assert_same(array('ws-departments', 'ws-people', 'ws-defaults'), ws_team_fold_order(false), 'no calendar row while the calendar is not ready');

	pg_assert_same(lang('Departments'), ws_team_fold_face('ws-departments')['name'], 'departments');
	pg_assert_same(lang('Team members'), ws_team_fold_face('ws-people')['name'], 'team members');
	pg_assert_same(lang('Working week'), ws_team_fold_face('ws-defaults')['name'], 'Defaults is named Working week');
	pg_assert_same(lang('Working calendar'), ws_team_fold_face('ws-calendar')['name'], 'working calendar');

	foreach (ws_team_fold_order(true) as $key) {
		pg_assert_same(0, strpos(ws_team_fold_face($key)['icon'], 'bi-'), $key . ' has an icon');
	}
}

function test_settings_team_fold_departments_line()
{
	$none = ws_team_fold_departments(array('active' => 0, 'archived' => 0));
	pg_assert_same(lang('No department yet'), $none['line'], 'none');
	pg_assert_same(null, $none['pill'], 'no pill');
	pg_assert_false($none['attention'], 'nothing to look at');

	pg_assert_same(lang('1 department'), ws_team_fold_departments(array('active' => 1, 'archived' => 0))['line'], 'one');
	pg_assert_same(lang(array('string' => '{var:1} departments', 'vars' => 5)) . ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => 1)), ws_team_fold_departments(array('active' => 5, 'archived' => 1))['line'], 'five, one archived');
	pg_assert_same(lang('No department yet') . ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => 2)), ws_team_fold_departments(array('active' => 0, 'archived' => 2))['line'], 'only archived ones');
}

function test_settings_team_fold_departments_facts()
{
	$facts = ws_team_fold_facts_departments(array(
		3 => array('id' => 3, 'archived' => 0),
		4 => array('id' => 4, 'archived' => 1),
		7 => array('id' => 7, 'archived' => 0),
	));

	pg_assert_same(array('active' => 2, 'archived' => 1), $facts, 'counted by the archived flag');
	pg_assert_same(array('active' => 0, 'archived' => 0), ws_team_fold_facts_departments(null), 'nothing read');
}

function test_settings_team_fold_people_line()
{
	pg_assert_same(lang(array('string' => '{var:1} in the team', 'vars' => 14)), ws_team_fold_people(array('in_team' => 14, 'taken_out' => 0))['line'], 'nobody taken out');
	pg_assert_same(lang(array('string' => '{var:1} in the team', 'vars' => 14)) . ' · ' . lang(array('string' => '{var:1} taken out of it', 'vars' => 2)), ws_team_fold_people(array('in_team' => 14, 'taken_out' => 2))['line'], 'two taken out');
	pg_assert_same(null, ws_team_fold_people(array('in_team' => 1, 'taken_out' => 3))['pill'], 'no pill');

	$facts = ws_team_fold_facts_people(array(
		1 => array('id' => 1, 'excluded' => false),
		2 => array('id' => 2, 'excluded' => true),
		5 => array('id' => 5, 'excluded' => false),
	));
	pg_assert_same(array('in_team' => 2, 'taken_out' => 1), $facts, 'counted by the excluded flag');
}

function test_settings_team_fold_days_text()
{
	pg_assert_same(lang(array('string' => '{var:1} to {var:2}', 'vars' => array(lang('Monday'), lang('Friday')))), ws_team_fold_days_text(31), 'Monday to Friday');
	pg_assert_same(lang('Every day'), ws_team_fold_days_text(127), 'all seven');
	pg_assert_same(lang('Monday') . ', ' . lang('Wednesday') . ', ' . lang('Friday'), ws_team_fold_days_text(1 | 4 | 16), 'days apart are named one by one');
	pg_assert_same(lang('Saturday') . ', ' . lang('Sunday'), ws_team_fold_days_text(32 | 64), 'two days side by side are named, not spanned');
	pg_assert_same(lang(array('string' => '{var:1} to {var:2}', 'vars' => array(lang('Monday'), lang('Thursday')))) . ', ' . lang('Saturday'), ws_team_fold_days_text(15 | 32), 'a span and a day');
	pg_assert_same(lang('Tuesday'), ws_team_fold_days_text(2), 'one day');
	pg_assert_same(ws_team_fold_days_text(31), ws_team_fold_days_text(0), 'no day reads as the default week');
}

function test_settings_team_fold_week_line()
{
	$week = ws_team_fold_week(array('day_minutes' => 480, 'workdays' => 31));
	pg_assert_same(lang(array('string' => '{var:1} hours a day', 'vars' => '8')) . ' · ' . ws_team_fold_days_text(31), $week['line'], '8 hours a day, Monday to Friday');
	pg_assert_same(null, $week['pill'], 'no pill');
	pg_assert_false($week['attention'], 'nothing to look at');

	pg_assert_contains(lang(array('string' => '{var:1} hours a day', 'vars' => '7,5')), ws_team_fold_week(array('day_minutes' => 450, 'workdays' => 31), ',')['line'], 'half hours with the panel\'s separator');
	pg_assert_contains(lang('1 hour a day'), ws_team_fold_week(array('day_minutes' => 60, 'workdays' => 31))['line'], 'one hour');
	pg_assert_same('8', ws_team_fold_hours(480), 'whole hours with no decimals');
	pg_assert_same('7.25', ws_team_fold_hours(435), 'a quarter');
}

function test_settings_team_fold_calendar_line()
{
	$none = ws_team_fold_calendar(array('days_off' => 0, 'feeds_read' => 0, 'feeds_failed' => 0));
	pg_assert_same(lang('No day off entered'), $none['line'], 'nothing entered');
	pg_assert_same(null, $none['pill'], 'no pill');
	pg_assert_false($none['attention'], 'nothing to look at');

	pg_assert_same(lang(array('string' => '{var:1} days off this year', 'vars' => 11)) . ' · ' . lang('1 calendar address read'), ws_team_fold_calendar(array('days_off' => 11, 'feeds_read' => 1, 'feeds_failed' => 0))['line'], 'eleven days, one address');
	pg_assert_same(lang('1 day off this year'), ws_team_fold_calendar(array('days_off' => 1, 'feeds_read' => 0, 'feeds_failed' => 0))['line'], 'one day, no address');
	pg_assert_same(lang('No day off entered') . ' · ' . lang(array('string' => '{var:1} calendar addresses read', 'vars' => 2)), ws_team_fold_calendar(array('days_off' => 0, 'feeds_read' => 2, 'feeds_failed' => 0))['line'], 'addresses with no day this year');

	// The row never says that nothing is entered over a list that holds a day
	// off of another year or a person's leave.
	pg_assert_same(lang('No day off this year'), ws_team_fold_calendar(array('days_off' => 0, 'kept' => 1))['line'], 'a day off of another year');
	pg_assert_same(lang('1 leave'), ws_team_fold_calendar(array('days_off' => 0, 'leaves' => 1))['line'], 'one leave alone');
	pg_assert_same(lang('No day off this year') . ' · ' . lang(array('string' => '{var:1} leaves', 'vars' => 3)), ws_team_fold_calendar(array('days_off' => 0, 'kept' => 2, 'leaves' => 3))['line'], 'both');
	pg_assert_same(lang('1 day off this year') . ' · ' . lang('1 leave') . ' · ' . lang('1 calendar address read'), ws_team_fold_calendar(array('days_off' => 1, 'kept' => 1, 'leaves' => 1, 'feeds_read' => 1))['line'], 'the leaves after the days off');

	$failed = ws_team_fold_calendar(array('days_off' => 4, 'feeds_read' => 0, 'feeds_failed' => 1));
	pg_assert_same(array(lang('Cannot be read'), 'pg-tone-amber'), $failed['pill'], 'an address that cannot be read: an amber pill');
	pg_assert_true($failed['attention'], 'and the row asks for attention');
}

function test_settings_team_fold_calendar_facts()
{
	$year = array(
		'2026-01-01' => array(array('name' => 'New Year', 'department_id' => 0)),
		'2026-04-23' => array(array('name' => 'A', 'department_id' => 0), array('name' => 'B', 'department_id' => 3)),
		'2026-05-01' => array(array('name' => 'Labour Day', 'department_id' => 2)),
	);
	$feeds = array(
		array('id' => 1, 'synced_at' => 1700000000, 'sync_error' => ''),
		array('id' => 2, 'synced_at' => 0, 'sync_error' => ''),
		array('id' => 3, 'synced_at' => 1700000000, 'sync_error' => 'The address answered 404.'),
	);

	pg_assert_same(array('days_off' => 3, 'kept' => 0, 'leaves' => 0, 'feeds_read' => 1, 'feeds_failed' => 1), ws_team_fold_facts_calendar($year, $feeds), 'a date counted once; read means synced with no error');
	pg_assert_same(array('days_off' => 0, 'kept' => 2, 'leaves' => 1, 'feeds_read' => 0, 'feeds_failed' => 0), ws_team_fold_facts_calendar(array(), array(), 2, 1), 'what the list holds');
}

function test_settings_team_fold_person_line()
{
	$week = array('day_minutes' => 480, 'workdays' => 31);
	$own = lang('the company\'s working week');

	pg_assert_same('Designer · ' . $own, ws_team_fold_person_line(array('title' => ' Designer ', 'day_minutes' => 0, 'workdays' => 0), $week), 'defaults follow the week');
	pg_assert_same(lang('No job title') . ' · ' . $own, ws_team_fold_person_line(array('title' => '', 'day_minutes' => 480, 'workdays' => 31), $week), 'no title; stored values equal to the week');
	pg_assert_same('Designer · ' . ws_team_fold_week(array('day_minutes' => 450, 'workdays' => 31), ',')['line'], ws_team_fold_person_line(array('title' => 'Designer', 'day_minutes' => 450, 'workdays' => 0), $week, ','), 'own hours: the hours and the days');
	pg_assert_same(lang('No job title') . ' · ' . ws_team_fold_week(array('day_minutes' => 480, 'workdays' => 15), '.')['line'], ws_team_fold_person_line(array('title' => '', 'day_minutes' => 0, 'workdays' => 15), $week), 'own days: the hours and the days');
}

function test_settings_team_fold_people_cut()
{
	pg_assert_same(array(4, 9, 2), ws_team_fold_people_cut(array(4, 9, 2)), 'three: every one');
	pg_assert_same(array(1, 2, 3, 4, 5), ws_team_fold_people_cut(array(1, 2, 3, 4, 5, 6, 7)), 'seven: the first five');
	pg_assert_same(array(), ws_team_fold_people_cut(array()), 'none');
}

function test_settings_team_fold_people_rows_and_drawers()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.php');
	$markup = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');

	pg_assert_false(strpos($pane, 'ws-people-table'), 'no table of fields in the pane');
	pg_assert_contains('ws_team_fold_people_cut(', $pane, 'the list is cut');
	pg_assert_contains("\$ws_list('ws-people'", $pane, '"Show all N" opens pgset-ws-people-all');
	pg_assert_contains("pg_settings_drawer('pgset-' . \$key . '-all'", $pane, 'the drawer of every row');
	pg_assert_contains("ws_assistants_show_all_html(\$key, count(\$rows))", $pane, 'the button of the long lists of Assistants and agents');
	pg_assert_contains("'pgset-ws-person-' . \$person_id", $markup, "the member's drawer id");

	foreach (array('title', 'day_hours', 'workdays', 'excluded') as $field) {
		pg_assert_contains("\$name('" . $field . "')", $markup, $field . ' keeps its name');
	}
}

function test_settings_team_fold_pane_drawn_through_the_fold()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_fold.php');", $pane, 'the module is loaded');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');", $pane, 'the fold is loaded');
	pg_assert_contains('pg_settings_fold($ws_rows)', $pane, 'the pane is drawn as folded rows');

	foreach (array('pgset-ws-departments', 'pgset-ws-people', 'pgset-ws-defaults', 'pgset-ws-calendar') as $id) {
		pg_assert_contains('<div id="' . $id . '" class="pg-set-card">', $pane, $id . ' keeps its card id');
	}

	pg_assert_contains("h(lang('Defaults'))", $pane, 'the old name stays in the card as a search word');
}

function test_settings_team_fold_holiday_when()
{
	$may1 = mktime(0, 0, 0, 5, 1, 2026);
	$may3 = mktime(0, 0, 0, 5, 3, 2026);

	pg_assert_same('01.05.2026', ws_team_fold_holiday_when($may1, $may1, 0), 'one day');
	pg_assert_same('01.05.2026–03.05.2026', ws_team_fold_holiday_when($may1, $may3, 0), 'a run of days');
	pg_assert_same('01.05', ws_team_fold_holiday_when($may1, $may1, 1), 'one day every year');
	pg_assert_same('01.05–03.05', ws_team_fold_holiday_when($may1, $may3, 1), 'a run of days every year');
	pg_assert_same('01.05', ws_team_fold_holiday_when($may1, $may1 + 3600, 1), 'hours inside one day are one day');
}

function test_settings_team_fold_feed_line()
{
	$feed = array('url' => 'https://calendar.example.com/h.ics', 'sync_error' => '', 'events' => 12, 'synced_at' => mktime(9, 5, 0, 11, 2, 2026));

	pg_assert_same('calendar.example.com · ' . lang(array('string' => '{var:1} days off', 'vars' => 12)) . ' · ' . lang(array('string' => 'read {var:1}', 'vars' => '02.11.2026 09:05')), ws_team_fold_feed_line($feed, 0), 'read, nothing left out');
	pg_assert_contains(' · ' . lang(array('string' => '{var:1} not counted', 'vars' => 2)), ws_team_fold_feed_line($feed, 2), 'days left out are counted');
	pg_assert_same('calendar.example.com · ' . lang(array('string' => '{var:1} days off', 'vars' => 0)), ws_team_fold_feed_line(array('synced_at' => 0, 'events' => 0) + $feed, 0), 'never read');
	pg_assert_same('calendar.example.com · Not found', ws_team_fold_feed_line(array('sync_error' => 'Not found') + $feed, 0), 'a reading error stands in place of the days');
	pg_assert_same('calendar.example.com · ' . lang('1 day off'), ws_team_fold_feed_line(array('synced_at' => 0, 'events' => 1) + $feed, 0), 'one day off is singular');
}

// A reading error is the line that tells the person what to fix: not cut
// after two lines (d-block lifts the clamp); a read address's line stays clamped.
function test_settings_team_fold_feed_row_error_not_clamped()
{
	$button = function () {
		return '';
	};
	$feed = array('id' => 4, 'name' => 'Holidays', 'department_id' => 0, 'url' => 'https://calendar.example.com/h.ics', 'sync_error' => '', 'events' => 3, 'synced_at' => 0);

	pg_assert_contains('<div class="pg-list-row-text text-break">', ws_holiday_feed_row_html($feed, array(), 0, $button), 'a read address keeps its two lines');
	pg_assert_contains('<div class="pg-list-row-text text-break d-block">', ws_holiday_feed_row_html(array('sync_error' => 'The address answered 404 Not Found') + $feed, array(), 0, $button), 'a reading error is shown whole');
}

function test_settings_team_fold_department_people()
{
	pg_assert_same(lang('1 person'), ws_team_fold_department_people(1), 'one member is singular');
	pg_assert_same(lang(array('string' => '{var:1} people', 'vars' => 3)), ws_team_fold_department_people(3), 'more members');
	pg_assert_same(lang(array('string' => '{var:1} people', 'vars' => 0)), ws_team_fold_department_people(0), 'nobody yet');
}

function test_settings_team_fold_other_rows_opened()
{
	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.php');
	$team = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');
	$days = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');

	// Departments, days off and calendar addresses are list rows.
	pg_assert_contains('<div class="pg-list-row ws-settings-row">', $team, 'a department is a list row');

	// The department drawer: the panel zeroes Bootstrap's small control
	// height, so the colour field names its own and the members table drops
	// the panel's top margin for tables.
	pg_assert_false(strpos($team, 'form-control-sm form-control-color'), 'the colour field is not a zero-wide small control');
	pg_assert_contains('form-control-color" style="--bs-control-min-height: 36px"', $team, 'the colour field is as tall and wide as a field');
	pg_assert_contains('<table class="table table-sm align-middle small mt-0 mb-3">', $team, 'no blank band above the members table');
	pg_assert_false(strpos($team, 'ws-dept-swatch'), 'no swatch of its own');
	pg_assert_contains('<div class="pg-list-row ws-settings-row">', $days, 'a day off and a calendar address are list rows');
	pg_assert_false(strpos($days, '<table class="table'), 'no table of days off');
	pg_assert_false(strpos($days, 'function ws_holidays_settings_card('), 'the old screen\'s card is gone');

	// Five rows, then "Show all N" in a drawer.
	pg_assert_contains("\$ws_list('ws-holidays'", $pane, 'days off are cut, pgset-ws-holidays-all');
	pg_assert_contains("\$ws_list('ws-feeds'", $pane, 'calendar addresses are cut, pgset-ws-feeds-all');

	// The Working week: one label weight, look A fields, a way to the calendar row.
	$from = (int) strpos($pane, '// ── Working week ──');
	$week = substr($pane, $from, (int) strpos($pane, '// ── Working calendar ──') - $from);

	pg_assert_true($from > 0, 'the Working week part is there');
	pg_assert_false(strpos($week, 'form-label'), 'no Bootstrap label in the Working week');
	pg_assert_false(strpos($week, 'form-control'), 'no Bootstrap field in the Working week');
	pg_assert_contains('data-pg-set-goto="pgset-ws-calendar"', $week, 'the link opens the Working calendar row');
	pg_assert_contains("h(lang('Defaults'))", $week, 'Defaults stays a search word');
}
