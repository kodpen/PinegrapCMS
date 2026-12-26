<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for when a record an assistant reads was last changed, and by whom
 * (includes/workspace/ai_record_changed.php): the columns the time is read
 * from in every table of a new site, what is told in the site's zone and
 * formats, the person left out, a kind that keeps no time, and that every
 * reader of a table that keeps one adds it to its query.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_changed.php');

function workspace_ai_changed_found($columns, $prefix = '')
{
	return ws_ai_changed_columns(function ($column) use ($columns) {
		return in_array($column, $columns, true);
	}, $prefix);
}

// The time and the person are read from the columns a table has.
function test_workspace_ai_record_changed_columns()
{
	pg_assert_same(array('at' => 'last_modified_timestamp', 'by' => 'last_modified_user_id'), workspace_ai_changed_found(array('created_timestamp', 'last_modified_timestamp', 'last_modified_user_id')));
	pg_assert_same(array('at' => 'timestamp', 'by' => 'user'), workspace_ai_changed_found(array('user', 'timestamp', 'created_timestamp')), 'products');
	pg_assert_same(array('at' => 'updated_at', 'by' => 'updated_by'), workspace_ai_changed_found(array('created_at', 'updated_at', 'updated_by')), 'a Data row');
	pg_assert_same(array('at' => 'page_timestamp', 'by' => 'page_user'), workspace_ai_changed_found(array('page_user', 'page_timestamp'), 'page'));
	pg_assert_same(array('at' => 'user_timestamp', 'by' => 'user_user'), workspace_ai_changed_found(array('user_user', 'user_timestamp', 'token_timestamp', 'user_online_timestamp'), 'user'));
	pg_assert_same(array('at' => 'last_modified_timestamp', 'by' => ''), workspace_ai_changed_found(array('user_id', 'last_modified_timestamp')), 'an order keeps no person');
}

// A time that is no change is never told as one.
function test_workspace_ai_record_changed_no_change()
{
	$none = array('at' => '', 'by' => '');
	pg_assert_same($none, workspace_ai_changed_found(array('timestamp')), 'the time a line was logged');
	pg_assert_same($none, workspace_ai_changed_found(array('created_at', 'created_by', 'created_timestamp')));
	pg_assert_same($none, workspace_ai_changed_found(array('summary_updated_at', 'summary_updated_by')), 'a channel');
	pg_assert_same($none, workspace_ai_changed_found(array('page_timestamp', 'page_user')), 'columns of another table');
}

// The time is told in the zone and the formats of the site.
function test_workspace_ai_record_changed_site_time()
{
	$zone = date_default_timezone_get();

	foreach (array('Europe/Istanbul', 'Europe/Berlin', 'America/Chicago') as $name) {
		date_default_timezone_set($name);
		// 25 December 01:22 in Istanbul is 24 December in UTC.
		$time = gmmktime(22, 22, 0, 12, 24, 2026);
		$told = ws_ai_changed_told(array('__changed_at' => (string) $time, '__changed_by' => 'admin'));
		$shown = pg_short_time_text($time, 'date_and_time');
		date_default_timezone_set($zone);
		pg_assert_same(array('when' => $shown, 'zone' => $name, 'by' => 'admin', 'told_only' => true), $told, $name);
	}

	date_default_timezone_set('Europe/Istanbul');
	$told = ws_ai_changed_told(array('__changed_at' => gmmktime(22, 22, 0, 12, 24, 2026)));
	date_default_timezone_set($zone);
	pg_assert_true(strpos($told['when'], '25') !== false, 'the 25th in Istanbul: ' . $told['when']);
}

// The person is named only where the site keeps one and the screen shows it.
function test_workspace_ai_record_changed_person()
{
	$row = array('__changed_at' => 1798000000, '__changed_by' => 'admin');
	pg_assert_same('admin', ws_ai_changed_told($row)['by']);
	pg_assert_false(array_key_exists('by', ws_ai_changed_told($row, false)), 'withheld');
	pg_assert_false(array_key_exists('by', ws_ai_changed_told(array('__changed_by' => null) + $row)), 'a deleted user');
	pg_assert_same('The record does not keep who changed it.', ws_ai_changed_told(array('__changed_at' => 1798000000))['by']);
	pg_assert_false(array_key_exists('by', ws_ai_changed_told(array('__changed_at' => 1798000000), false)));
}

// A kind that keeps no time says so, an error stays an error.
function test_workspace_ai_record_changed_not_kept()
{
	$line = ws_ai_changed_line(array('type' => 'glossary_term', 'id' => 3));
	pg_assert_same(array('when' => null, 'note' => 'The site does not keep when this was changed.', 'told_only' => true), $line['last_changed']);
	pg_assert_same('No time of a change is kept for this record.', ws_ai_changed_line(array('id' => 3, '__changed_at' => '0', '__changed_by' => null))['last_changed']['note']);
	pg_assert_same(array('error' => 'No.'), ws_ai_changed_line(array('error' => 'No.')));

	$line = ws_ai_changed_line(array('id' => 3, '__changed_at' => 1798000000, '__changed_by' => 'admin'));
	pg_assert_same(array('id', 'last_changed'), array_keys($line), 'the helper columns are taken off');
	pg_assert_same($line, ws_ai_changed_line($line), 'told once');
}

/**
 * The columns of each table of a new site.
 *
 * @return array table => names
 */
function workspace_ai_changed_tables()
{
	$sql = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$tables = array();
	preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`([a-z0-9_]+)` \((.*?)\n\)/s', $sql, $found, PREG_SET_ORDER);

	foreach ($found as $table) {
		preg_match_all('/^\s*`([A-Za-z0-9_]+)` /m', $table[2], $names);
		$tables[$table[1]] = $names[1];
	}

	return $tables;
}

// Every query that reads one record of a kind asks for its last change.
function test_workspace_ai_record_changed_queries()
{
	$tables = workspace_ai_changed_tables();
	pg_assert_true(count($tables) > 100, 'the tables of a new site are read: ' . count($tables));

	// The files that answer read_record with a query of their own.
	$asked = 0;

	foreach (array('ai_content_kinds', 'ai_agenda_kinds', 'ai_campaign_kinds', 'ai_content_more_kinds', 'ai_design_kinds', 'ai_store_kinds') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');

		preg_match_all('/function (ws_ai_(?:content|agenda|campaign|cm|dk|dk_design|store)_rows)\(.*?\n\}/s', $source, $readers);

		foreach ($readers[0] as $reader) {
			preg_match_all('/db_items\("SELECT (.*?)\bFROM ([a-z_]+)\b[^"]*"/s', $reader, $queries, PREG_SET_ORDER);

			foreach ($queries as $query) {
				$columns = $tables[$query[2]] ?? array();
				$prefix = ($query[2] === 'folder' || $query[2] === 'style') ? $query[2] : '';

				if (($query[2] === 'product_attribute_options') || (workspace_ai_changed_found($columns, $prefix)['at'] === '')) {
					continue;
				}

				$asked++;
				pg_assert_true(strpos($query[1], "ws_ai_changed_sql('" . $query[2] . "'") !== false, $file . '.php reads ' . $query[2] . ' without its last change');
			}
		}
	}

	pg_assert_true($asked >= 8, 'the readers are found: ' . $asked);
}

// Read_record tells it for every kind, a change never takes it.
function test_workspace_ai_record_changed_every_kind()
{
	$read = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/record_ai.php');
	pg_assert_true(preg_match('/function ws_record_ai_read\(.*?\n\}/s', $read, $body) === 1);
	pg_assert_same(substr_count($body[0], 'return '), substr_count($body[0], 'return ws_ai_changed_line('), 'each way out');

	foreach (ws_change_types() as $kind => $type) {
		pg_assert_false(isset($type['fields']['last_changed']), $kind . ' has no such field');
	}
}
