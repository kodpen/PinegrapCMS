<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site Log with the error_log files mixed in
 * (includes/fn/site_log_merged.php): the entries read from a file, the
 * batches against the whole list, the type filter, the search, the picked
 * rows, and what the log table is asked for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_log_merged.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $site_log_merged_test_name => $site_log_merged_test_value) {
	if (!defined($site_log_merged_test_name)) {
		define($site_log_merged_test_name, $site_log_merged_test_value);
	}
}

function site_log_merged_test_range()
{
	return array('start' => gmmktime(0, 0, 0, 12, 1, 2026), 'stop' => gmmktime(23, 59, 59, 12, 31, 2026));
}

function site_log_merged_test_source($sort = 'time:desc', array $params = array())
{
	unset($_SESSION['software']['list_state']['view_log']);
	$range = site_log_merged_test_range();
	$source = pg_site_log_list_source(array('id' => 1, 'role' => 0), $params + array('start_time' => (string) $range['start'], 'stop_time' => (string) $range['stop'], 'error_logs' => '1'));

	return pg_list_table_apply_sort($source, $sort);
}

// Two files' entries, some in the same second.
function site_log_merged_test_entries()
{
	$first = array();
	$second = array();

	for ($i = 0; $i < 25; $i++) {
		$first[] = '[05-Dec-2026 10:00:' . sprintf('%02d', intdiv($i, 3)) . ' UTC] PHP ' . (($i % 2) ? 'Warning' : 'Fatal error') . ':  Text ' . ($i % 7) . ' in /a.php on line ' . $i;
		$first[] = '#0 trace of ' . $i;
		$second[] = '[' . date('Y-m-d H:i:s', gmmktime(10, 0, intdiv($i, 4), 12, 5, 2026)) . '] {"level":"warning","message":"Yıldız ' . $i . '","file":"/b.php","line":' . $i . '}';
	}

	$range = site_log_merged_test_range();

	return array_merge(
		pg_site_log_error_entries($first, $range, 'software_directory', 1),
		pg_site_log_error_entries($second, $range, 'php_errors', 1)
	);
}

function site_log_merged_test_ids(array $page)
{
	return array_map(function ($row) {
		return $row['id'];
	}, $page['rows']);
}

function test_site_log_merged_entries_of_a_file()
{
	$range = site_log_merged_test_range();
	$lines = array(
		'a line cut from its entry',
		'[04-Dec-2026 10:00:00 UTC] PHP Warning:  one',
		'#0 trace',
		'',
		'[04-Nov-2026 10:00:00 UTC] PHP Warning:  before the range',
		'[04-Dec-2026 11:00:00 UTC] PHP Fatal error:  two',
	);
	$entries = pg_site_log_error_entries($lines, $range, 'main_directory', gmmktime(5, 0, 0, 12, 6, 2026));

	pg_assert_same(3, count($entries), 'the entry outside the range is left out');
	pg_assert_same('a line cut from its entry', $entries[0]['log_description']);
	pg_assert_same(gmmktime(5, 0, 0, 12, 6, 2026), $entries[0]['log_timestamp'], 'a text without a date takes the file\'s time');
	pg_assert_same("[04-Dec-2026 10:00:00 UTC] PHP Warning:  one\n#0 trace\n", $entries[1]['log_description'], 'the lines after it continue an entry');
	pg_assert_same(array(), pg_site_log_error_entries(array('', ''), $range, 'main_directory', $range['start']), 'empty lines are no entry');

	$ids = array_map(function ($entry) {
		return $entry['log_id'];
	}, $entries);
	pg_assert_same(array_map('intval', $ids), pg_list_table_ids($ids, 10), 'a selection can name an entry');
	pg_assert_true((int) $ids[0] > 4294967295, 'above every log_id');
}

function test_site_log_merged_batches_are_the_whole_list()
{
	$entries = site_log_merged_test_entries();
	$range = site_log_merged_test_range();

	foreach (array('time:desc', 'time:asc', 'description:asc', 'user:desc,description:desc') as $sort) {
		$source = site_log_merged_test_source($sort);
		$sorted = array_map('pg_site_log_error_text', $entries);
		usort($sorted, pg_site_log_merged_compare($source['levels']));

		// The rows of one type come from the files alone: no database here.
		foreach (array('error', 'warn') as $type) {
			$expected = array();

			foreach ($sorted as $entry) {
				if (pg_site_log_list_type($entry) === $type) {
					$expected[] = $entry['log_id'];
				}
			}

			$seen = array();
			$cursor = null;

			for ($guard = 0; $guard < 30; $guard++) {
				$page = pg_site_log_merged_page($source, array(), $cursor, 4, $range, $type, $entries);
				pg_assert_same(($cursor === null) ? count($expected) : null, $page['total'], 'counted with the first batch');
				pg_assert_false($page['restarted']);
				$seen = array_merge($seen, site_log_merged_test_ids($page));
				$cursor = $page['next'];

				if ($cursor === null) {
					break;
				}
			}

			pg_assert_same($expected, $seen, $sort . ' ' . $type . ': no entry twice, none left out');
		}
	}
}

function test_site_log_merged_search_reads_the_row()
{
	$entry = array('log_id' => '7', 'log_description' => str_repeat("Satır & detay\n", 5) . 'Can Yıldız', 'log_ip' => '', 'log_user' => '', 'log_timestamp' => (string) (time() - 7200));
	$error = array('log_type' => 'Error Log', 'log_user' => '[SYSTEM]', 'log_description' => 'PHP Warning:  x', 'log_ip' => '') + $entry;

	foreach (array($entry, $error, array('log_ip' => '10.0.0.1', 'log_user' => 'ayse') + $entry) as $row) {
		$shown = '';

		foreach (pg_site_log_list_row($row)['cells'] as $cell) {
			$shown .= ' ' . html_entity_decode(strip_tags($cell['html']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}

		$flat = function ($text) {
			return preg_replace('/\s+/u', '', $text);
		};
		pg_assert_same($flat($shown), $flat(pg_site_log_merged_text($row)), 'the search reads what the row shows');
	}

	// The cases of pgListTurkishMatch() (tests/list_turkish_client_search_test.php).
	$cases = array(
		array('YILDIZ', 'Can Yıldız', true), array('YALÇIN', 'Yalçın', true), array('IPHONE', 'iPhone', true),
		array('DEMİR', 'Demir', true), array('ışık', 'Işık', true), array('isik', 'Işık', true),
		array('ismail', 'İsmail', true), array('"yıldız can"', 'Can Yıldız', false), array('can YILDIZ', 'Can Yıldız', true),
		array('YILDIZ ahmet', 'Can Yıldız', false), array('yildiz !can', 'Can Yıldız', false), array('yildiz !ali', 'Can Yıldız', true),
		array('ILE', 'file.php', true), array('10%', '10.0.0.1', false), array('', 'x', true),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[2], pg_site_log_merged_match(pg_list_search_terms($case[0]), $case[1]), $case[0] . ' in ' . $case[1]);
	}

	$page = pg_site_log_merged_page(site_log_merged_test_source(), array('yildiz', '!warnings'), null, 100, site_log_merged_test_range(), 'warn', site_log_merged_test_entries());
	pg_assert_same(25, $page['total'], 'the words are looked for in the readable text');
}

function test_site_log_merged_export_of_picked_rows()
{
	$entries = site_log_merged_test_entries();
	$range = site_log_merged_test_range();
	$source = site_log_merged_test_source();
	$picked = array((int) $entries[1]['log_id'], (int) $entries[3]['log_id']);

	$scope = pg_list_view_export_scope($source, array('mode' => 'ids', 'ids' => $picked), 'x');
	$page = pg_site_log_merged_page($scope['source'], $scope['terms'], null, 100, $range, 'warn', $entries);
	pg_assert_same(array((string) $picked[1], (string) $picked[0]), site_log_merged_test_ids($page), 'the picked entries, in the list\'s order');

	// A type button leaves the picked rows selected, so they are written
	// whatever type the list shows.
	foreach (array('error', 'site') as $type) {
		$page = pg_site_log_merged_page($scope['source'], $scope['terms'], null, 100, $range, $type, $entries);
		pg_assert_same(array((string) $picked[1], (string) $picked[0]), site_log_merged_test_ids($page), 'the picks under the type ' . $type);
	}

	$scope = pg_list_view_export_scope($source, array('mode' => 'condition', 'search' => 'text', 'params' => array(), 'except' => $picked, 'as_of' => time()), '');
	pg_assert_same(array('text'), $scope['terms']);
	$page = pg_site_log_merged_page($scope['source'], $scope['terms'], null, 100, $range, 'warn', $entries);
	pg_assert_same(10, $page['total'], 'the twelve warnings of the search less the two left out');
}

// Every action of the panel writes a log line, the export itself too: the
// rows logged after "Select all" were not selected.
function test_site_log_merged_select_all_stops_at_its_moment()
{
	$entries = site_log_merged_test_entries();
	$range = site_log_merged_test_range();
	$as_of = gmmktime(10, 0, 3, 12, 5, 2026);
	$selection = array('mode' => 'condition', 'search' => '', 'params' => array(), 'except' => array(), 'as_of' => $as_of);
	$expected = array_filter($entries, function ($entry) use ($as_of) {
		return ($entry['log_timestamp'] <= $as_of) && (pg_site_log_list_type(pg_site_log_error_text($entry)) === 'warn');
	});
	$scope = pg_list_view_export_scope(site_log_merged_test_source(), $selection, '');
	$page = pg_site_log_merged_page($scope['source'], $scope['terms'], null, 100, $range, 'warn', $entries);
	pg_assert_same(count($expected), $page['total'], 'an entry logged later is left out');

	$plain = pg_site_log_list_source(array('id' => 1, 'role' => 0), array('start_time' => (string) $range['start'], 'stop_time' => (string) $range['stop']));
	$where = pg_list_table_selection_where($plain, $selection);
	pg_assert_contains('(log_timestamp <= ?)', $where['sql'], 'the plain list too');
	pg_assert_same(array($as_of), $where['params']);
}

// One byte that is not UTF-8 (a query, a file name or a visitor's input in
// another encoding) emptied the message on screen and the cursor after it.
function test_site_log_merged_reads_a_text_that_is_not_utf8()
{
	$range = site_log_merged_test_range();
	$lines = array();

	for ($i = 0; $i < 9; $i++) {
		$lines[] = '[05-Dec-2026 10:00:0' . $i . ' UTC] PHP Warning:  ' . $i . " Bozuk \xE7\xFE bayt";
	}

	$entries = pg_site_log_error_entries($lines, $range, 'main_directory', 1);

	foreach (array('time:desc', 'description:asc', 'description:desc') as $sort) {
		$source = site_log_merged_test_source($sort);
		$seen = array();
		$cursor = null;

		for ($guard = 0; $guard < 9; $guard++) {
			$page = pg_site_log_merged_page($source, array('bozuk', 'bayt'), $cursor, 4, $range, 'warn', $entries);
			$seen = array_merge($seen, $page['rows']);
			$cursor = $page['next'];

			if (($cursor === null) || ($cursor === '')) {
				break;
			}
		}

		pg_assert_same(null, $cursor, $sort . ': every batch has a cursor');
		pg_assert_same(9, count($seen), $sort . ': every entry is found');
		pg_assert_contains('Bozuk', $seen[0]['cells']['description']['html'], 'the message is shown');
	}
}

// "View All" starts at the oldest entry: with the files mixed in, at theirs
// when they reach further back than the log table.
function test_site_log_merged_view_all_starts_at_the_oldest_entry()
{
	$directory = sys_get_temp_dir() . '/pg_site_log_oldest_' . getmypid();
	mkdir($directory);
	$write = function ($name, $text) use ($directory) {
		file_put_contents($directory . '/' . $name, $text);
		touch($directory . '/' . $name, gmmktime(5, 0, 0, 12, 6, 2026));

		return $directory . '/' . $name;
	};
	$first = $write('a', "a line cut from its entry\n#0 trace\n[04-Oct-2026 10:00:00 UTC] PHP Warning:  one\n[04-Nov-2026 10:00:00 UTC] PHP Warning:  two\n");
	$second = $write('b', "[2026-11-02 10:00:00] {\"level\":\"error\"}\n");
	$undated = $write('c', "no date at all\n");
	$long = $write('d', '[04-Jan-2026 10:00:00 UTC] ' . str_repeat('x', 300) . "\n[04-Sep-2026 10:00:00 UTC] y\n");

	pg_assert_same(gmmktime(10, 0, 0, 10, 4, 2026), pg_site_log_error_oldest(array('main_directory' => $first, 'php_errors' => $second, 'php_errors_1' => $directory . '/none')));
	pg_assert_same(gmmktime(5, 0, 0, 12, 6, 2026), pg_site_log_error_oldest(array('main_directory' => $undated)), 'an entry without a date takes the file\'s time');
	pg_assert_same(null, pg_site_log_error_oldest(array('main_directory' => $write('e', ''))), 'an empty file has no entry');
	pg_assert_same(null, pg_site_log_error_oldest(array()));
	pg_assert_same(gmmktime(10, 0, 0, 1, 4, 2026), pg_site_log_error_oldest(array('php_ini' => $long)));
	pg_assert_same(gmmktime(10, 0, 0, 9, 4, 2026), pg_site_log_error_oldest(array('php_ini' => $long), 100), 'a log of which the last part is read counts from there');

	array_map('unlink', glob($directory . '/*'));
	rmdir($directory);

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_log.php');
	pg_assert_true(strpos($screen, 'pg_site_log_error_oldest(') < strpos($screen, 'pg_site_log_list_period($_GET'), 'the screen asks before it sets the range');
}

function test_site_log_merged_asks_the_table_for_one_batch()
{
	$source = site_log_merged_test_source();
	$first = pg_site_log_merged_query($source, null, 101, true);
	pg_assert_contains(' ORDER BY log_timestamp DESC, log_id DESC LIMIT 101', $first['sql']);
	pg_assert_same(substr_count($first['sql'], '?'), count($first['params']));

	$next = pg_site_log_merged_query($source, array('log_timestamp' => '50', 'log_id' => '9'), 101, true);
	pg_assert_contains('(log_timestamp <= ?) AND ((log_timestamp < ?) OR (log_id < ?))', $next['sql']);
	pg_assert_same(array('50', '50', '9'), array_slice($next['params'], -3));
	pg_assert_same(substr_count($next['sql'], '?'), count($next['params']));

	$rising = pg_site_log_merged_query(site_log_merged_test_source('time:asc'), array('log_timestamp' => '50', 'log_id' => '9'), 101, true);
	pg_assert_contains('(log_timestamp >= ?) AND ((log_timestamp > ?) OR (log_id > ?))', $rising['sql']);

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_log.php');
	$drawn = substr($screen, 0, strpos($screen, 'validate_token_field();'));
	pg_assert_same(1, substr_count($drawn, 'mysqli_query('), 'the screen itself asks one question');
	pg_assert_false(stripos($drawn, 'SELECT COUNT') !== false, 'and does not count the table');
}

function test_site_log_merged_is_for_administrators()
{
	$params = array('start_time' => '1', 'stop_time' => '2', 'error_logs' => '1');
	$manager = pg_site_log_list_source(array('id' => 1, 'role' => 2), $params);
	pg_assert_same(null, $manager['page'], 'a manager who sends the parameter gets the log table alone');
	pg_assert_false(isset($manager['params_out']['error_logs']));

	$source = pg_site_log_list_source(array('id' => 1, 'role' => 0), $params);
	pg_assert_true(is_callable($source['page']));
	pg_assert_same('1', $source['params_out']['error_logs'], 'the next batches ask for the same list');
	pg_assert_false($source['all'], 'read in batches');
	pg_assert_same(null, pg_site_log_list_source(array('id' => 1, 'role' => 0), array('error_logs' => '') + $params)['page']);
}
