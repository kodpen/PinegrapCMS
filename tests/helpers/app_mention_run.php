<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The @ list of one Workspace channel and the sending of a message that
 * mentions every application of the site, over one database, for
 * tests/workspace_app_mention_reach_test.php: the real list
 * (ws_channel_app_hook_picker()), the real sending (ws_message_tell_apps())
 * and the real webhook queue (api_webhook_enqueue()) on an SQLite database
 * holding the rows the test gives. Prints as JSON the applications offered,
 * the ones a typed handle may name, the ones an event was queued for, the ones the writer reads were not told
 * and the queries the list took. A process of its own, as the test runner
 * has the real db_items() and the rights are kept for a whole request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$ask = json_decode(base64_decode($argv[1]), true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);
define('ECOMMERCE', false);
define('WORKSPACE_ENABLED', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

class db
{
	public static $con = true;
	public static $pdo;
	public static $queries = 0;
	public static $tables = array();
}

require_once(__DIR__ . '/sqlite.php');
db::$pdo = pg_test_sqlite();
pg_test_sqlite_function(db::$pdo, 'UNIX_TIMESTAMP', 'time', 0);

foreach ($ask['tables'] as $table => $rows) {
	$columns = array_keys($rows[0]);
	db::$tables[$table] = $columns;
	db::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(' NUMERIC, ', $columns) . ' NUMERIC)');

	// The first row names the columns; a table may hold no other.
	foreach (array_slice($rows, 1) as $row) {
		db::$pdo->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')->execute(array_values($row));
	}
}

function pg_transliterate_to_ascii($text) { return (string) $text; }

function db($sql)
{
	db::$queries++;

	return db::$pdo->query($sql);
}

function db_items($sql, $key = '')
{
	$rows = db($sql)->fetchAll(PDO::FETCH_ASSOC);

	return ($key === '') ? $rows : array_column($rows, null, $key);
}

function db_item($sql)
{
	$rows = db_items($sql);

	return $rows ? $rows[0] : null;
}

function db_values($sql)
{
	return db($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
	$values = db_values($sql);

	return $values ? $values[0] : null;
}

function e($text)
{
	return str_replace("'", "''", (string) $text);
}

function escape($text)
{
	return e($text);
}

function h($text)
{
	return htmlspecialchars((string) $text);
}

function lang($text)
{
	// The box has no language file, as English has none.
	if (is_array($text) && !empty($text['if_known'])) {
		return null;
	}

	return is_array($text) ? str_replace('{var:1}', implode(', ', (array) $text['vars']), $text['string']) : $text;
}

function pg_schema_has($table, $column = null)
{
	return isset(db::$tables[$table]) && (($column === null) || in_array($column, db::$tables[$table], true));
}

// ws_channels.kind, which tells whether discussions and direct messages are there.
function pg_schema_column_type($table, $column)
{
	return "enum('public','private','thread','direct')";
}

function pg_chat_enabled()
{
	return true;
}

function pg_schema_columns($table)
{
	return db::$tables[$table] ?? array();
}

function waf_table_has_column($table, $column)
{
	return pg_schema_has($table, $column);
}

function pg_user_has_ws_columns()
{
	return true;
}

function pg_user_has_disabled_at()
{
	return true;
}

function pg_user_enabled_sql($alias = '')
{
	return ' AND user_disabled_at = 0';
}

function pg_json_encode_answer($value)
{
	return json_encode($value);
}

function pg_geo_label_compare($a, $b)
{
	return strcmp($a, $b);
}

function log_activity($text, $user = '')
{
}

function pg_load_user_row($user_id)
{
	return db_item("SELECT user_id AS id, user_username AS username, user_role AS role, manage_workspace,
		0 AS manage_workspace_assign, 0 AS manage_workspace_board, 0 AS manage_workspace_settings
		FROM user WHERE user_id = '" . (int) $user_id . "'");
}

// pg_announce() without the site's own listeners (includes/fn/events.php).
function pg_announce($event, $data = array())
{
	return ws_direct_event_quiet($event, $data) ? 0 : (int) api_webhook_enqueue($event, $data, true);
}

foreach (array('access', 'frame', 'groups', 'refs', 'render', 'commands', 'app_handles', 'mcp', 'direct', 'assistant_talk', 'messages') as $file) {
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php';
}

// A shop that is off and holds nothing.
function pg_shop_part_open($part, $on = null) { return ECOMMERCE; }

require_once PG_FUNCTIONS_DIR . '/includes/fn/name_search.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php';
require_once PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php';

// Read once for a whole request, before the list is counted.
api_webhook_event_scopes();
$channel = ws_channel($ask['channel']);
$ids = function ($rows, $pattern) {
	return array_map(function ($text) use ($pattern) {
		return (int) preg_replace($pattern, '$1', $text);
	}, $rows);
};

db::$queries = 0;
$offered = $ids(array_column(ws_channel_app_hook_picker($channel), 'token'), '/^<@app:(\d+)>$/');
$queries = db::$queries;

$typed = $ids(array_column(ws_app_typed_entries($channel), 'token'), '/^<@app:(\d+)>$/');
sort($typed);

$message = ws_message($ask['message']);
$told = ws_message_tell_apps($channel, $ask['message'], ws_tokens($message['body']));
$queued = $ids(db_values('SELECT DISTINCT api_webhooks.app_id FROM api_webhook_queue INNER JOIN api_webhooks ON api_webhooks.id = api_webhook_queue.webhook_id'), '/^(\d+)$/');

sort($offered);
sort($queued);
sort($told['told']);

echo json_encode(array(
	'offered' => $offered,
	'queued'  => $queued,
	'told'    => $told['told'],
	'unread'  => $ids($told['unread'], '/^@app-?(\d+)$/'),
	'untold'  => $ids($told['untold'], '/^@app-?(\d+)$/'),
	'queries' => $queries,
	'typed'   => $typed,
));
