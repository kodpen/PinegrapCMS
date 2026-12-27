<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the explorer's "Where used" for a page (includes/explorer/
 * handle_page_usage.php) in a process of its own, on the install schema with
 * a stand-in for the database, for the tests of that sub-action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

// The columns of each table of the install schema.
function explorer_page_usage_test_schema()
{
	static $schema = null;

	if ($schema !== null) {
		return $schema;
	}

	$schema = array();
	$table = '';

	foreach (file(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql') as $line) {
		if (preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`(\w+)`/', $line, $match)) {
			$table = $match[1];
		} elseif (($table !== '') && preg_match('/^\s+`(\w+)` /', $line, $match)) {
			$schema[$table][] = $match[1];
		}
	}

	return $schema;
}

// Runs the handler for the page "about" (page 9) as a viewer of the role.
// The stand-in database answers the rows ($rows: table => rows) whose
// columns match the LIKEs and the ids a query asks for.
function explorer_page_usage_test_answer($role, $commerce, $rows, $before = '')
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
$schema = ' . var_export(explorer_page_usage_test_schema(), true) . ';
$rows = ' . var_export($rows, true) . ';
$user = array("id" => 5, "role" => ' . (int) $role . ');
define("USER_MANAGE_ECOMMERCE", ' . var_export((bool) $commerce, true) . ');
' . $before . '
' . <<<'PHP'
define('ECOMMERCE', true);
define('ADS', true);
define('PATH', '/');
defined('WORKSPACE_ENABLED') || define('WORKSPACE_ENABLED', false);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return addslashes($text); }
function escape_like($text) { return addcslashes($text, '\\%_'); }
function respond($answer) { echo json_encode($answer); exit; }
function log_activity($text, $name) {}
function pg_explorer_folder_visible($folder, $folders) { return true; }
function pg_explorer_page_type_name($type) { return $type; }
function check_edit_access($folder) { return (int) $folder !== 2; }
function pg_page_judged_folder($page, $folder) { return (int) $folder; }
function validate_calendars_access($user, $quiet) { return false; }
function validate_calendar_event_access($id) { return false; }
function get_items_user_can_edit($kind, $id) { return array(4); }
function pg_volunteer_user_sees($programme, $user) { return ($user['role'] < 3) || in_array($user['id'], (array) $programme['coordinators']); }
function pg_tr_prefix_map() { return array('de' => 'de', 'pt-br' => 'pt_BR'); }
function pg_geo_sort_by_label($rows, $key) { return array_values($rows); }

function db_item($sql) {
	if (strpos($sql, 'FROM page') !== false) {
		return array('page_id' => 9, 'page_name' => 'about', 'page_folder' => 1);
	}

	// The one row of the settings, with the columns asked for.
	$rows = preg_match('/^SELECT (.*) FROM config LIMIT 1$/s', $sql, $match) ? ($GLOBALS['rows']['config'] ?? array()) : array();

	return $rows ? $rows[0] + array_fill_keys(explode(', ', $match[1]), '') : null;
}

function like_matches($pattern, $text) {
	$pattern = stripslashes($pattern);
	$regex = '';

	for ($at = 0; $at < strlen($pattern); $at++) {
		if ($pattern[$at] === '\\') {
			$regex .= preg_quote($pattern[++$at], '~');
		} else {
			$regex .= ($pattern[$at] === '%') ? '.*' : (($pattern[$at] === '_') ? '.' : preg_quote($pattern[$at], '~'));
		}
	}

	return (bool) preg_match('~^' . $regex . '$~is', $text);
}

function db_items($sql) {
	if (preg_match('/^SHOW COLUMNS FROM (\w+)/', $sql, $match)) {
		return array_map(function ($column) { return array('Field' => $column); }, $GLOBALS['schema'][$match[1]] ?? array());
	}

	if ($sql === 'SHOW TABLES') {
		return array_map(function ($table) { return array($table); }, array_keys($GLOBALS['schema']));
	}

	if (!preg_match('/\sFROM\s+(\w+)/', $sql, $match) || preg_match("/\.\w+ > '[1-9]\d*'/", $sql)) {
		return array();
	}

	$out = array();

	preg_match_all("/(\\w+) LIKE '((?:[^'\\\\]|\\\\.)*)'/", $sql, $likes, PREG_SET_ORDER);
	preg_match_all("/(\\w+) = '([^']*)'/", $sql, $equals, PREG_SET_ORDER);
	preg_match_all('/\w+\.(\w+) AS (usage_\w+)/', $sql, $aliases, PREG_SET_ORDER);
	preg_match_all("/name IN \\(([^)]*)\\)/", $sql, $names);

	foreach ($GLOBALS['rows'][$match[1]] ?? array() as $row) {
		$found = isset($names[1][0]) && (strpos($names[1][0], "'" . $row['name'] . "'") !== false);

		foreach ($likes as $like) {
			$found = $found || (isset($row[$like[1]]) && like_matches($like[2], $row[$like[1]]));
		}

		foreach ($equals as $equal) {
			$found = $found || (isset($row[$equal[1]]) && (strcasecmp($row[$equal[1]], $equal[2]) === 0));
		}

		if ($found) {
			foreach ($aliases as $alias) {
				$row[$alias[2]] = $row[$alias[1]] ?? null;
			}

			$out[] = $row;
		}
	}

	return $out;
}

foreach (array('link_resolve', 'widgets_lists_menu') as $module) {
	require PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

require PG_FUNCTIONS_DIR . '/includes/explorer/handle_file_usage.php';
require PG_FUNCTIONS_DIR . '/includes/explorer/handle_page_usage.php';

pg_explorer_handle_page_usage('explorer_page_usage', array('page_id' => 9), $user, array());
PHP
	);
}
