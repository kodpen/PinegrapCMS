<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an application is given of the records a channel's messages name, over
 * one SQLite database, for tests/workspace_app_record_names_test.php: the
 * real tags (ws_refs_resolve()), decisions (ws_rows_as_read()) and searches
 * (ws_timeline(), ws_message_readable_rows()) on the rows the test gives, for
 * a person and for each set of scopes asked. Prints it as JSON. A process of
 * its own, as the test runner has the real db_items().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ERROR | E_PARSE);
ini_set('display_errors', '1');
$ask = json_decode(base64_decode($argv[1]), true);

foreach (array('PG_INIT_LOADED', 'PG_API_PANEL', 'WORKSPACE_ENABLED', 'ECOMMERCE') as $name) {
	define($name, true);
}

define('DB_CONNECTED', false);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

class db
{
	public static $con = null;
	public static $pdo;
	public static $tables = array();
	public static $asked = array();
}

require_once(__DIR__ . '/sqlite.php');
db::$pdo = pg_test_sqlite();
pg_test_sqlite_function(db::$pdo, 'IF', function ($if, $then, $else) {
	return $if ? $then : $else;
}, 3);

foreach ($ask['tables'] as $table => $rows) {
	db::$tables[$table] = array_keys($rows[0]);
	db::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(' NUMERIC, ', db::$tables[$table]) . ' NUMERIC)');

	foreach ($rows as $row) {
		db::$pdo->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	}
}

function db($sql)
{
	db::$asked[] = $sql;

	return db::$pdo->query($sql);
}

function db_items($sql, $key = '')
{
	$rows = db($sql)->fetchAll(PDO::FETCH_ASSOC);

	return ($key === '') ? $rows : array_column($rows, null, $key);
}

function db_item($sql)
{
	return db_items($sql)[0] ?? null;
}

function db_values($sql)
{
	return db($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
	return db_values($sql)[0] ?? null;
}

function e($text)
{
	return str_replace("'", "''", (string) $text);
}

function pg_schema_has($table, $column = null)
{
	return isset(db::$tables[$table]) && (($column === null) || in_array($column, db::$tables[$table], true));
}

function waf_table_has_column($table, $column)
{
	return pg_schema_has($table, $column);
}

function pg_schema_columns($table)
{
	return db::$tables[$table] ?? array();
}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) $text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

function h($text)
{
	return htmlspecialchars((string) $text);
}

function pg_short_time_text($time, $type = '')
{
	return date('Y-m-d', $time);
}

function ws_display_name($row)
{
	return (string) $row['username'];
}

function ws_channel_is_mailbox($channel)
{
	return false;
}

function pg_page_draft_judged_folders()
{
	return array();
}

function escape_like($text)
{
	return $text;
}

function pg_row_own_name($name)
{
	return $name;
}

// The folder rules of the site, as every request has them.
foreach (array('pg_folder_in_bin_chain', 'pg_folder_access_resolve') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/authentication.php'), $code);
	eval($code[0]);
}

function pg_page_is_draft($folder_id)
{
	return false;
}

function pg_schema_column_type($table, $column)
{
	return "enum('public','private','thread')";
}

// One kind of record with a value of its own and one that names another.
function ws_change_types()
{
	return array('product' => array('label' => 'Product', 'tag' => 'product', 'right' => 'ecommerce', 'fields' => array(
		'name'          => array('text', 100, 'Name', 'name'),
		'contact_group' => array('ids', 'contact_group', 'Groups', 'contact_group'),
	)), 'page' => array('label' => 'Page', 'tag' => 'page', 'right' => '', 'fields' => array()),
		'comment' => array('label' => 'Comment', 'tag' => '', 'scope' => 'comments:read', 'right' => '', 'fields' => array()));
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

function ws_people($ids)
{
	return array_fill_keys(array_map('intval', (array) $ids), array('name' => 'Ada', 'title' => ''));
}

foreach (array('access', 'frame', 'groups', 'customer', 'refs', 'render', 'commands', 'channel_icons', 'agent_channel', 'app_handles', 'mcp', 'direct', 'assistant_talk', 'assistant_talk_screen',
	'messages', 'message_refs', 'threads', 'approvals', 'palette', 'search_words', 'timeline', 'voice', 'ai_plan_kinds', 'change_names', 'change_scopes') as $file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
}

// The rest of these files brings the whole catalogue of kinds.
require_once(__DIR__ . '/function_text.php');
pg_test_functions_define(array(
	'includes/workspace/changes.php' => array('ws_change_field', 'ws_changes_ready'),
	'includes/workspace/ai.php' => array('ws_ai_type_scope'),
	'includes/workspace/scheduled.php' => array('ws_scheduled_ready', 'ws_scheduled_decode', 'ws_scheduled_change_said'),
));

$person = array('id' => 1, 'role' => 0, 'member' => true, 'ecommerce' => true, 'contacts' => true);
$out = array();

foreach ($ask['readers'] as $name => $scopes) {
	$viewer = ws_viewer_scoped($person, $scopes);
	$texts = array();

	foreach (ws_rows_as_read($viewer, db_items('SELECT * FROM ws_messages ORDER BY id')) as $row) {
		$texts[(int) $row['id']] = ws_plain_text($viewer, $row['body']);
	}

	$found = array();

	foreach ($ask['queries'] as $query) {
		$found[$query] = array(
			'decisions' => array_map('intval', array_column(ws_timeline($viewer, ws_timeline_filters(array('search' => $query)), null, 2)['rows'], 'id')),
			'messages'  => array_map('intval', array_column(ws_message_readable_rows($viewer, ws_search_words_sql($query, array(array('sql' => 'body', 'text' => true))), 50, $query), 'id')),
		);
	}

	$out[$name] = array('texts' => $texts, 'found' => $found);
}

// The request and the job an application is given, for
// tests/workspace_answers_record_names_test.php.
if (isset($ask['answers'])) {
	require_once(__DIR__ . '/answers_record_names_run.php');
	$out = answers_record_names_run($ask['answers']);
}

// What an assistant is told of forwarded messages, for
// tests/workspace_forward_told_test.php.
if (isset($ask['forwards'])) {
	require_once(__DIR__ . '/forward_told_run.php');
	$out = forward_told_run($ask['forwards']);
}

echo json_encode($out);
