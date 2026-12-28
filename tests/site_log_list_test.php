<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site Log list (includes/fn/site_log_list.php): the period of
 * an address, the range the list accepts, the sort with its tie level, the driver's source, the
 * description cell and the rows of a site log entry and of an error_log
 * entry.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $site_log_list_test_name => $site_log_list_test_value) {
	if (!defined($site_log_list_test_name)) {
		define($site_log_list_test_name, $site_log_list_test_value);
	}
}

function test_site_log_list_range()
{
	pg_assert_same(array('start' => 100, 'stop' => 200), pg_site_log_list_range('100', 200));
	pg_assert_same(array('start' => 300, 'stop' => 300), pg_site_log_list_range('300', '200'), 'the stop is never before the start');
	pg_assert_same(null, pg_site_log_list_range('1 OR 1', '200'));
	pg_assert_same(null, pg_site_log_list_range(null, '200'));
	pg_assert_same(null, pg_site_log_list_range(array(1), '200'));
	pg_assert_same(null, pg_site_log_list_range('-5', '200'));
}

function test_site_log_list_sort()
{
	unset($_SESSION['software']['list_state']['view_log']);
	pg_assert_same('log_timestamp desc, log_id desc', pg_site_log_list_sort()['order_by']);

	$_SESSION['software']['list_state']['view_log'] = array('sort' => 'user', 'order' => 'asc');
	pg_assert_same('log_user asc, log_id asc', pg_site_log_list_sort()['order_by'], 'ties keep the logged order in the first level\'s direction');
}

// MySQL orders a long text by its first max_sort_length bytes (1,024 unless
// set) while the keyset compares whole values: past that length the two
// disagree and a batch edge loses rows or shows them twice.
function test_site_log_list_description_sorts_by_its_start()
{
	unset($_SESSION['software']['list_state']['view_log']);
	$source = pg_site_log_list_source(array('id' => 1, 'role' => 0), array('start_time' => '100', 'stop_time' => '200'));
	$source = pg_list_table_apply_sort($source, 'description:desc');
	$start = $source['columns']['description']['sort'];

	pg_assert_same(1, preg_match('/^LEFT\(log_description, ([0-9]+)\)$/', $start, $m), 'the description is ordered by its start');
	pg_assert_true((int) $m[1] * 8 <= 1024, 'the start is compared whole, at up to eight bytes a letter');
	pg_assert_same($start . ' desc, log_id desc', pg_list_table_order_sql($source));

	$keyset = pg_list_table_keyset_where($source, array('values' => array('Metin'), 'id' => '7'));
	pg_assert_contains($start . ' < ?', $keyset['sql'], 'the next batch starts after the same value');
}

function site_log_list_test_html(array $row)
{
	return pg_list_table_row_html($row, pg_list_table_columns(pg_site_log_list_columns()));
}

function test_site_log_list_site_row()
{
	$now = time();
	$row = pg_site_log_list_row(array('log_id' => '41', 'log_description' => 'Page <b> saved', 'log_ip' => '', 'log_user' => '', 'log_timestamp' => (string) $now));
	$html = site_log_list_test_html($row);

	pg_assert_same('41', $row['id']);
	pg_assert_same(array_keys(pg_site_log_list_columns()), array_keys($row['cells']), 'one cell per column');
	pg_assert_contains('<tr role="row" data-pg-id="41" class="unselectable">', $html);
	pg_assert_contains('data-pg-filter="site"', $html, 'the type filter reads the cell');
	pg_assert_contains('data-pg-sort-value="' . $now . '"', $html, 'the browser sorts the time by the Unix time');
	pg_assert_contains(h(lang('Scheduled job')), $html, 'a row without a user or an address');
	pg_assert_false(strpos($html, 'UNKNOWN') !== false, 'no fixed UNKNOWN');
	pg_assert_contains('Page &lt;b&gt; saved', $html);
	pg_assert_contains('id="pg_log_msg_41"', $html);
	pg_assert_contains('&mdash;', $html, 'no IP address');
	pg_assert_false(strpos($html, 'pg-log-copy') !== false, 'no copy button on a site log');
}

function test_site_log_list_error_row()
{
	$trace = "PHP Warning: x\n#0 a\n#1 b\n#2 c";
	$html = site_log_list_test_html(pg_site_log_list_row(array(
		'log_id' => 'error_php_errors_3', 'log_type' => 'Error Log', 'log_description' => $trace, 'log_ip' => '',
		'log_user' => '[SYSTEM]', 'log_location' => 'Software error log', 'log_timestamp' => (string) time(),
	)));

	pg_assert_contains('data-pg-filter="warn"', $html);
	pg_assert_contains('pg-pill pg-tone-amber', $html, 'a warning is an amber state badge');
	pg_assert_contains('>' . h(lang('Warning')) . '</span>', $html, 'the badge says the state in a word');
	pg_assert_contains('pg-log-copy', $html);
	pg_assert_contains('pg-log-clip', $html, 'a long trace is clipped');
	pg_assert_contains('id="pg_log_msg_error_php_errors_3"', $html);

	$html = site_log_list_test_html(pg_site_log_list_row(array(
		'log_id' => 'error_x_1', 'log_type' => 'Error Log', 'log_description' => 'PHP Fatal error: y', 'log_ip' => '',
		'log_user' => '[SYSTEM]', 'log_location' => '', 'log_timestamp' => (string) time(),
	)));
	pg_assert_contains('pg-pill pg-tone-rose', $html, 'an error is a rose state badge');
	pg_assert_contains('data-pg-filter="error"', $html);
	pg_assert_false(strpos($html, 'pg-log-row-') !== false, 'no row class draws an edge');
}

function test_site_log_list_is_a_driver_list()
{
	$definition = pg_list_table_definition('view_log');

	pg_assert_same('includes/fn/site_log_list.php', $definition['file']);
	pg_assert_same('pg_site_log_list_source', $definition['source']);
	pg_assert_true(function_exists($definition['source']), 'the source function is in its file');
	pg_assert_same(null, pg_site_log_list_source(array('id' => 9, 'role' => 3), array('start_time' => '1', 'stop_time' => '2')), 'a basic user may not open the list');
	pg_assert_same(null, pg_site_log_list_source(array('id' => 9, 'role' => 0), array('start_time' => 'x', 'stop_time' => '2')), 'a range that is not whole numbers');

	unset($_SESSION['software']['list_state']['view_log']);
	$source = pg_site_log_list_source(array('id' => 9, 'role' => 2), array('start_time' => '100', 'stop_time' => '50'));
	pg_assert_same(array('100', '100'), $source['params'], 'the stop is never before the start');
	pg_assert_same(array('start_time' => '100', 'stop_time' => '100'), $source['params_out'], 'the browser sends the range back');
	pg_assert_same(array(array('sort' => 'time', 'order' => 'desc')), $source['levels'], 'newest first');
	pg_assert_false($source['columns']['type']['sortable'], 'the type is filtered, not sorted');
	pg_assert_false($source['all'], 'the database view is read in batches');
}

function test_site_log_list_type_reads_the_level()
{
	$site = array('log_type' => 'Site Log', 'log_description' => 'PHP Warning: shown as a site log line');
	pg_assert_same('site', pg_site_log_list_type($site));

	$cases = array(
		"[09-Dec-2026 10:00:00 UTC] PHP Warning:  Undefined variable \$x in /a.php on line 3" => 'warn',
		"warning: Undefined array key \"y\"\n/b.php:7" => 'warn',
		"PHP Fatal error:  Uncaught Exception: no warning given in /c.php:4" => 'error',
		"fatal: Call to undefined function x()\n/d.php:9\nGET /blog/warning-signs (request r1)" => 'error',
		"error: Division by zero\n/e.php:2\n#0 /templates/warning.php:12 render()" => 'error',
		"PHP Deprecated:  strlen(): Passing null" => 'error',
	);

	foreach ($cases as $text => $expected) {
		pg_assert_same($expected, pg_site_log_list_type(array('log_type' => 'Error Log', 'log_description' => $text)), 'only the level makes a warning: ' . $text);
	}
}

function test_site_log_list_entry_time_reads_the_zone()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');

	pg_assert_same(gmmktime(10, 0, 0, 12, 9, 2026), pg_site_log_list_entry_time('[09-Dec-2026 10:00:00 UTC] PHP Warning:  x')['timestamp'], 'a UTC time is not read as the site\'s');
	pg_assert_same(gmmktime(15, 0, 0, 12, 9, 2026), pg_site_log_list_entry_time('[09-Dec-2026 10:00:00 America/New_York] PHP Notice:  x')['timestamp']);
	pg_assert_same(mktime(10, 0, 0, 12, 9, 2026), pg_site_log_list_entry_time('[09-Dec-2026 10:00:00] PHP Notice:  x')['timestamp'], 'no zone: the site\'s');
	pg_assert_same(mktime(10, 0, 0, 12, 9, 2026), pg_site_log_list_entry_time('[2026-12-09 10:00:00] {"level":"error"}')['timestamp']);
	pg_assert_same(mktime(10, 0, 0, 12, 9, 2026), pg_site_log_list_entry_time('2026/12/09 10:00:00 [error] 12#0: x')['timestamp']);
	pg_assert_same(null, pg_site_log_list_entry_time('#0 /a.php(3): f()'), 'a trace line continues its entry');
	pg_assert_same(null, pg_site_log_list_entry_time(''));

	date_default_timezone_set($zone);
}

// The period of an address: the days it names, or the default.
function site_log_list_test_days(array $request, $oldest = null)
{
	$period = pg_site_log_list_period($request, ($oldest === null) ? mktime(9, 30, 0, 3, 4, 2025) : $oldest, mktime(12, 0, 0, 1, 10, 2027));

	return $period['from'] . '..' . $period['to'];
}

function test_site_log_list_period_from_the_date_fields()
{
	pg_assert_same('2026-12-12..2027-01-10', site_log_list_test_days(array()), 'Last 30 Days unless asked');
	pg_assert_same('2026-12-12..2027-01-10', site_log_list_test_days(array('from' => '', 'to' => ' ')), 'both fields emptied');
	pg_assert_same('2026-10-05..2026-10-09', site_log_list_test_days(array('from' => '2026-10-05', 'to' => '2026-10-09')), 'the ISO dates of the screen\'s own links');

	$typed = (DATE_FORMAT === 'month_day') ? array('from' => '10/5/2026', 'to' => '10.9.2026') : array('from' => '5/10/2026', 'to' => '09.10.2026');
	pg_assert_same('2026-10-05..2026-10-09', site_log_list_test_days($typed), 'the site\'s date order, as the field sends it');

	pg_assert_same('2026-10-05..2026-10-09', site_log_list_test_days(array('from' => '2026-10-09', 'to' => '2026-10-05')), 'an End before the Start is turned round');
	pg_assert_same('2026-10-05..2027-01-10', site_log_list_test_days(array('from' => '2026-10-05')), 'no End: to today');
	pg_assert_same('2025-03-04..2026-10-09', site_log_list_test_days(array('to' => '2026-10-09')), 'no Start: from the oldest entry');
	pg_assert_same('2024-01-01..2024-01-01', site_log_list_test_days(array('to' => '2024-01-01')), 'an End before the oldest entry brings nothing later in');
	pg_assert_same('2025-03-04..2027-01-10', site_log_list_test_days(array('view' => 'all')));
}

function test_site_log_list_period_of_an_old_address()
{
	$old = array('start_month' => '10', 'start_day' => '05', 'start_year' => '2026', 'stop_month' => '10', 'stop_day' => '9', 'stop_year' => '2026');

	pg_assert_same('2026-10-05..2026-10-09', site_log_list_test_days($old), 'the six values open the same days');
	pg_assert_same('2026-10-05..2027-01-10', site_log_list_test_days(array('stop_month' => 'x', 'stop_day' => array('1'), 'stop_year' => '20277') + $old), 'a part that is no number keeps its default');
	pg_assert_same('2026-10-05..2026-10-09', site_log_list_test_days(array('start_day' => '9', 'stop_day' => '5') + $old), 'turned round as well');
	pg_assert_same('2026-11-01..2026-11-02', site_log_list_test_days(array('from' => '2026-11-01', 'to' => '2026-11-02') + $old), 'the new names win');
	pg_assert_same('2025-03-04..2027-01-10', site_log_list_test_days(array('view' => 'all') + $old));
}

function test_site_log_list_period_date_that_cannot_be_read()
{
	$oldest = mktime(9, 30, 0, 3, 4, 2025);
	$now = mktime(12, 0, 0, 1, 10, 2027);

	$period = pg_site_log_list_period(array('from' => '31.31.2026', 'to' => '2026-10-09'), $oldest, $now);
	pg_assert_same(array('from' => '31.31.2026'), $period['bad'], 'the text stays for its field');
	pg_assert_same('2025-03-04..2026-10-09', $period['from'] . '..' . $period['to'], 'it bounds nothing');

	$period = pg_site_log_list_period(array('from' => 'soon', 'to' => array('x')), $oldest, $now);
	pg_assert_same('2026-12-12..2027-01-10', $period['from'] . '..' . $period['to']);
	pg_assert_same(array('from' => 'soon'), $period['bad'], 'a list is no text to show');
	pg_assert_same(array(), pg_site_log_list_period(array(), $oldest, $now)['bad']);
}

function test_site_log_list_period_seconds_are_whole_days_the_list_takes()
{
	$zone = date_default_timezone_get();
	$oldest = 1741080600;

	foreach (array('Europe/Istanbul', 'Europe/Berlin', 'America/Los_Angeles', 'Pacific/Kiritimati') as $name) {
		date_default_timezone_set($name);
		$now = mktime(12, 0, 0, 11, 10, 2027);

		$period = pg_site_log_list_period(array('from' => '2027-10-31', 'to' => '2027-10-31'), $oldest, $now);
		pg_assert_same('2027-10-31 00:00:00', date('Y-m-d H:i:s', $period['start']), $name);
		pg_assert_same('2027-10-31 23:59:59', date('Y-m-d H:i:s', $period['stop']), $name . ': the End day is included on the day the clock changes');

		// A year far away was an "Access denied" page: the list takes no
		// negative seconds and at most eleven digits.
		foreach (array(array('from' => '0001-01-01', 'to' => '9999-12-31'), array('start_month' => '1', 'start_day' => '1', 'start_year' => '1900', 'stop_month' => '9999', 'stop_day' => '9999', 'stop_year' => '9999')) as $far) {
			$period = pg_site_log_list_period($far, $oldest, $now);
			pg_assert_true(pg_site_log_list_range((string) $period['start'], (string) $period['stop']) !== null, $name . ': the list takes the range');
			pg_assert_true($period['start'] < $period['stop'], $name);
		}
	}

	date_default_timezone_set($zone);
}

// The oldest entry was not read: View All reaches back to everything and
// names no first day, neither 1970 nor today.
function test_site_log_list_period_without_the_oldest_entry()
{
	$now = mktime(12, 0, 0, 1, 10, 2027);
	$period = pg_site_log_list_period(array('view' => 'all'), null, $now);

	pg_assert_same('', $period['from']);
	pg_assert_same(0, $period['start']);
	pg_assert_same('2027-01-10', $period['to']);
	pg_assert_same('', pg_site_log_list_period(array('from' => '', 'to' => '2026-10-09'), null, $now)['from'], 'the address the sort menu keeps');
	pg_assert_same('2026-12-12', pg_site_log_list_period(array(), null, $now)['from'], 'the default does not need it');
}

function test_site_log_screen_has_two_date_fields()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_log.php');

	pg_assert_contains('pg_site_log_list_period($_GET, ', $source);
	pg_assert_contains(" data-pg-date'", $source, 'the panel\'s date field');
	pg_assert_same(1, substr_count($source, 'get_date_picker_format() . pg_fields_script()'), 'its script, once');
	pg_assert_contains("lang('Enter a valid date.')", $source);
	pg_assert_same(0, preg_match('/(start|stop)_(month|day|year)/', $source), 'no select of the six is left, nor a link that writes them');
}

// The switch and the delete buttons post to the address of the period on
// screen and lead back to it; a rolling period stays the bare address.
function test_site_log_list_address_keeps_the_period()
{
	$now = mktime(12, 0, 0, 12, 28, 2026);
	$at = function ($request, $focus = '') use ($now) {
		return pg_site_log_list_address($request, pg_site_log_list_period($request, null, $now), $focus);
	};

	pg_assert_same('view_log.php', $at(array()), 'no period asked for');
	pg_assert_same('view_log.php?focus=error_log_toggle', $at(array(), 'error_log_toggle'));
	pg_assert_same('view_log.php?from=2026-12-01&to=2026-12-05', $at(array('from' => '2026-12-01', 'to' => '2026-12-05')));
	pg_assert_same('view_log.php?from=2026-12-01&to=2026-12-05&focus=error_log_toggle', $at(array('from' => '2026-12-05', 'to' => '2026-12-01'), 'error_log_toggle'), 'turned round as the screen does');
	pg_assert_same('view_log.php?view=all', $at(array('view' => 'all')), 'View All reaches back however far');
	pg_assert_same('view_log.php?from=2026-11-29&to=2026-12-28', $at(array('from' => '"><b>')), 'a date that could not be read');
	pg_assert_same('view_log.php?view=all', $at(array('view' => 'all', 'from' => '2026-12-01')), 'as the screen reads it');
}
