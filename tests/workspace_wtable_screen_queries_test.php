<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many queries the parts of a Data table's screen run
 * (workspace_wtables.php?id=N): the tables a person reaches, their columns,
 * the shares and the linked rows are each read together, never once a table,
 * a channel or an owner, and what each table gives the person is the same as
 * when it is asked alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Runs $code in a PHP of its own over a small store: person 1 is a basic
// user in the team; for each i up to $size, person 10+i (in the team when i
// is odd) has table 10000+i shared with person 1 at view or edit, table
// 20000+i in channel 1000+i, and table 30000+i shared in that channel, which
// is private when i is even and has person 1 in it when 4 divides i.
function ws_wtable_queries_test_run($size, $code)
{
	$file = tempnam(sys_get_temp_dir(), 'pgq');
	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('SOFTWARE_VERSION', '1');
$GLOBALS['sql'] = array();
$GLOBALS['answers'] = array();

function pg_schema_has($table, $column = '') { return true; }
class db { public static $con = true; }
function pg_data_enabled() { return true; }
function pg_user_has_ws_columns() { return true; }
function ws_fold($text) { return strtolower($text); }
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => $text['vars'])) : $text; }
function ws_wtable_live_sql() { return ' AND deleted_at = 0'; }
function ws_wtable_row_label($row) { return $row['number']; }

$users = array(1 => array('user_id' => 1, 'user_role' => 3, 'manage_workspace' => 1, 'excluded' => null));
$channels = $members = $tables = $shares = $columns = array();

for ($i = 1; $i <= $size; $i++) {
	$users[10 + $i] = array('user_id' => 10 + $i, 'user_role' => 3, 'manage_workspace' => $i % 2, 'excluded' => null);
	$channels[1000 + $i] = array('id' => 1000 + $i, 'kind' => ($i % 2) ? 'public' : 'private', 'name' => 'c' . $i, 'archived_at' => 0, 'owner_user_id' => 0);

	if ($i % 4 === 0) {
		$members[1000 + $i] = array('channel_id' => 1000 + $i, 'user_id' => 1);
	}

	foreach (array(10000 => 0, 20000 => 1000 + $i, 30000 => 0) as $base => $home) {
		$tables[$base + $i] = array('id' => $base + $i, 'user_id' => 10 + $i, 'channel_id' => $home, 'name' => 't' . ($base + $i), 'updated_at' => $base + $i, 'deleted_at' => 0);
		$columns[] = array('id' => $base + $i, 'table_id' => $base + $i, 'name' => 'Name', 'type' => 'text', 'options' => '{}', 'position' => 1, 'created_at' => 1);
	}

	$shares[] = array('table_id' => 10000 + $i, 'target_type' => 'user', 'target_id' => 1, 'level' => ($i % 3) ? 'view' : 'edit');
	$shares[] = array('table_id' => 30000 + $i, 'target_type' => 'channel', 'target_id' => 1000 + $i, 'level' => 'view');
}

function ws_queries_in($sql, $name)
{
	return preg_match('/' . $name . " IN \\(([^)]*)\\)/", $sql, $match) ? array_map('intval', explode(',', str_replace("'", '', $match[1]))) : null;
}

function ws_queries_one($sql, $name)
{
	return preg_match('/' . $name . " = '(\\d+)'/", $sql, $match) ? (int) $match[1] : null;
}

function db_items($sql)
{
	global $users, $channels, $members, $tables, $shares, $columns;

	$GLOBALS['sql'][] = trim(preg_replace('/\s+/', ' ', $sql));

	$pick = function ($rows, $name, $wanted) {
		return array_values(array_filter($rows, function ($row) use ($name, $wanted) {
			return in_array((int) $row[$name], (array) $wanted, true);
		}));
	};

	if (strpos($sql, 'FROM ws_wtable_shares') !== false) {
		$table = ws_queries_one($sql, 'table_id');

		return ($table !== null) ? $pick($shares, 'table_id', $table) : array_values(array_filter($shares, function ($share) {
			return ($share['target_type'] === 'channel') || ($share['target_id'] === 1);
		}));
	}

	if (strpos($sql, 'FROM ws_wtable_columns') !== false) {
		return $pick($columns, 'table_id', ws_queries_in($sql, 'table_id') ?? ws_queries_one($sql, 'table_id'));
	}

	if (strpos($sql, 'FROM ws_wtable_rows') !== false) {
		return array_map(function ($id) {
			return array('id' => $id, 'number' => $id, 'position' => $id, 'cells' => '{"1":"r' . $id . '"}');
		}, array_filter(ws_queries_in($sql, 'id'), function ($id) { return $id < 100; }));
	}

	if (strpos($sql, 'FROM ws_channel_members') !== false) {
		return $pick($members, 'channel_id', ws_queries_in($sql, 'channel_id') ?? ws_queries_one($sql, 'channel_id'));
	}

	if (strpos($sql, 'FROM ws_wtables') !== false) {
		if (strpos($sql, "user_id = '1'") !== false) {
			return array();
		}

		$homes = ws_queries_in($sql, 'channel_id');

		return ($homes !== null) ? $pick($tables, 'channel_id', $homes) : $pick($tables, 'id', ws_queries_in($sql, 'id') ?? ws_queries_one($sql, 'id'));
	}

	if (strpos($sql, 'FROM ws_channels') !== false) {
		return $pick($channels, 'id', ws_queries_in($sql, 'id') ?? ws_queries_one($sql, 'id'));
	}

	if (strpos($sql, 'FROM user') !== false) {
		return $pick($users, 'user_id', ws_queries_in($sql, 'u.user_id'));
	}

	throw new Exception('unexpected query: ' . $sql);
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { throw new Exception('unexpected db_value: ' . $sql); }
function db_values($sql)
{
	$GLOBALS['sql'][] = $sql;

	return array_values(array_filter(array_column($GLOBALS['tables'], 'channel_id')));
}

foreach (array('access', 'flow_shares', 'wtables', 'wtable_channel', 'wtable_shares', 'wtable_keys', 'wtable_screen', 'wtable_links', 'wtable_lookup', 'wtable_rollup') as $name) {
	require $pg_dir . '/includes/workspace/' . $name . '.php';
}

$viewer = array('id' => 1, 'role' => 3, 'member' => true);
PHP;

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$size = " . (int) $size . ";\n" . $script . "\n" . $code . "\n"
		. 'echo json_encode(array(\'answer\' => $answer, \'sql\' => $GLOBALS[\'sql\']));');

	$lines = array();
	$status = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);
	$result = json_decode(implode("\n", $lines), true);

	return (($status === 0) && is_array($result)) ? $result : array('error' => implode("\n", $lines), 'answer' => null, 'sql' => array());
}

// The tables a person reaches cost the same queries for 4 of each kind and
// for 40, and each gives them what it gives when it is asked alone.
function test_workspace_wtable_screen_queries_reached()
{
	$code = '$answer = array(); foreach (ws_wtables_reached($viewer) as $table) { $answer[$table["id"]] = $table["access"]; } ksort($answer);';
	$few = ws_wtable_queries_test_run(4, $code);
	$many = ws_wtable_queries_test_run(40, $code);

	pg_assert_same('', $few['error'] ?? '');
	pg_assert_same(count($few['sql']), count($many['sql']), 'no query a table, a channel or an owner');
	pg_assert_true(count($many['sql']) <= 9, 'got ' . count($many['sql']) . ': ' . implode("\n", $many['sql']));

	// Person 11's and 13's tables, their owners being in the team; the tables
	// of the public channels 1 and 3 and of the private channel 4, which the
	// person is in; person 11's and 13's shared in a channel they read.
	pg_assert_same(array(10001 => 'view', 10003 => 'edit', 20001 => 'edit', 20003 => 'edit', 20004 => 'edit', 30001 => 'view', 30003 => 'view'), $few['answer']);

	$alone = ws_wtable_queries_test_run(40, '$answer = array(); foreach ($tables as $id => $table) { $access = ws_wtable_access($viewer, $table); if ($access !== "") { $answer[$id] = $access; } } ksort($answer);');
	pg_assert_same($alone['answer'], $many['answer'], 'the same answer as a table asked alone');
	pg_assert_true(count($alone['sql']) > 60, 'asked alone each table reads its own');
}

// The rollup choices take the tables the screen has read and their columns
// in one query; the shares list reads its channels in one.
function test_workspace_wtable_screen_queries_columns_and_shares()
{
	$run = ws_wtable_queries_test_run(30, '$reached = ws_wtables_reached($viewer); $GLOBALS["sql"] = array(); $answer = ws_wtable_rollup_choices($viewer, 10001, $reached);');
	pg_assert_same(array(), $run['answer'], $run['error'] ?? '');
	pg_assert_same(1, count($run['sql']), implode("\n", $run['sql']));

	$one = ws_wtable_queries_test_run(3, '$answer = array(ws_wtable_columns(10002), ws_wtables_columns(array(10002, 10003, 0, 9)), ws_wtable_lookup_columns_of(10002));');
	pg_assert_same($one['answer'][0], $one['answer'][1]['10002'], 'the columns as one table gives them');
	pg_assert_same($one['answer'][0], $one['answer'][2]);
	pg_assert_same(array(), $one['answer'][1]['9'], 'a table without columns');
}

// The linked rows a screen keeps are read once, a missing one too; without
// a store to keep them every ask reads.
function test_workspace_wtable_screen_queries_linked_rows()
{
	$run = ws_wtable_queries_test_run(1, '$kept = array(); $answer = array();
		$answer[] = array_keys(ws_wtable_link_rows_kept(7, array(1, 2, 500), $kept));
		$answer[] = array_keys(ws_wtable_link_rows_kept(7, array(2, 500), $kept));
		$answer[] = array_keys(ws_wtable_link_rows_kept(7, array(2, 3), $kept));
		$answer[] = count($GLOBALS["sql"]);
		$none = null;
		ws_wtable_link_rows_kept(7, array(2), $none); ws_wtable_link_rows_kept(7, array(2), $none);
		$answer[] = count($GLOBALS["sql"]);');

	pg_assert_same(array(array(1, 2), array(2), array(2, 3), 2, 4), $run['answer'], $run['error'] ?? '');
}

// Who is in the team, answered for many as ws_rights() answers for one.
function test_workspace_wtable_screen_queries_members()
{
	foreach (array(array(0, 0, false, true), array(2, 0, false, true), array(2, 1, true, false), array(3, 0, false, false), array(3, 1, false, true), array(3, 1, true, false)) as $case) {
		pg_assert_same($case[3], ws_rights_is_member($case[0], $case[1], $case[2]), json_encode($case));
	}

	pg_assert_same(2, substr_count(pg_test_function_source('ws_rights'), 'ws_rights_is_member('), 'one rule for both');

	$run = ws_wtable_queries_test_run(4, '$answer = ws_members_among(array(11, 12, "13", 99, 0, 11));');
	pg_assert_same(array(11 => true, 12 => false, 13 => true, 99 => false), $run['answer'], $run['error'] ?? '');
	pg_assert_same(1, count($run['sql']));
}

// The parts the page leaves out until they are opened: the notes of the
// Import windows and the rows a row link field may pick, each answered
// behind the right the part had on the page.
function test_workspace_wtable_screen_queries_later_parts()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_wtables.php');

	pg_assert_same(1, substr_count($screen, '$import_note('), 'the notes are read for the answer alone');
	pg_assert_contains("\$later_ok = \$workspace_on && (!\$table || ws_wtable_may(\$table['access'], 'write'));", $screen);
	pg_assert_contains("(\$can_write && \$later_column && (\$later_column['type'] === 'row')) ? ws_wtable_link_choices(\$viewer, \$later_column) : null", $screen);
	pg_assert_contains('ws_wtable_link_choice_now($viewer, $column, $value, $linked_kept)', $screen, 'the field stands on its own row');
	pg_assert_contains('data-ws-wt-choices="', $screen);
	pg_assert_contains('data-ws-wt-later="a?b=1&amp;c=2"', ws_wtable_screen_later_html('a?b=1&c=2'));

	$run = ws_wtable_queries_test_run(1, '$GLOBALS["tables"][7] = array("id" => 7, "user_id" => 1, "channel_id" => 0, "name" => "Mine", "deleted_at" => 0);
		$GLOBALS["columns"][] = array("id" => 1, "table_id" => 7, "name" => "Name", "type" => "text", "options" => "{}", "position" => 1, "created_at" => 1);
		$column = array("type" => "row", "options" => array("table" => 7)); $kept = array();
		$answer = array(ws_wtable_link_choice_now($viewer, $column, "5", $kept), ws_wtable_link_choice_now($viewer, $column, "", $kept), ws_wtable_link_choice_now($viewer, $column, 500, $kept),
			ws_wtable_link_choice_now($viewer, array("type" => "row", "options" => array("table" => 8)), 5, $kept));');
	pg_assert_same(array(array(5 => 'r5 · #5'), array(), array(), null), $run['answer'], $run['error'] ?? '');
}
