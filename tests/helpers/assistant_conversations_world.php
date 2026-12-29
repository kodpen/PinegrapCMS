<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests: two persons' talks with their assistants on an SQLite database, for
 * the tests of the conversations' list and of their deletion.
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

/**
 * Runs $scenario in a process of its own. Person 5 has talks 7 (Pinegrap
 * AI), 8 (Claude) and 9 (a removed model assistant); person 6, an
 * administrator, has talk 17 (Pinegrap AI). Kept of person 5: 1 (talk 7,
 * named), 2 (talk 8, continues 1), 3 (talk 7, unnamed), 4 (talk 9, pinned).
 * Kept of person 6: 5, which names 3 as what it continues. The conversation
 * of now of talk 7 has two lines of its person, that of talk 8 none.
 *
 * @param string $scenario echoes one JSON value
 * @param bool   $linked   the columns of the step are there
 * @return mixed
 */
function assistant_conversations_test_run($scenario, $linked = true)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = '$linked = ' . var_export($linked, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
require $pg_dir . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
$queries = array();
$ai_on = 1;
$caller = null;
class db { public static $con = true; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => implode(',', (array) $text['vars']))) : $text; }
function db($sql)
{
	global $pdo, $queries;
	$queries[] = $sql;
	// SQLite knows neither the index named to MySQL nor its CONVERT().
	return $pdo->query(preg_replace(array('/ FORCE INDEX \\(\\w+\\)/', '/CONVERT\\(([\\w.]+) USING \\w+\\)/'), array('', '$1'), $sql));
}
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
// A table named in $unread fails its read, as db_value() does: null.
function db_value($sql) { if (!empty($GLOBALS['unread']) && (strpos($sql, $GLOBALS['unread']) !== false)) { return null; } $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_schema_has($table, $column = null) { global $linked; return $linked || !in_array($column, array('continues_id', 'pinned_at', 'era_continues'), true); }
function pg_schema_column_type($table, $column) { return "enum('public','assistant')"; }
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function api_current_app() { return $GLOBALS['caller']; }
function ws_file_group_counted_sql($alias = '') { return ''; }
function ws_refs_resolve($viewer, $tokens)
{
	$names = array('user:6' => '@Zoë', 'order:12' => 'Order 1042', 'page:3' => 'Home');
	db("SELECT 'the tags'");
	$out = array();
	foreach ($tokens as $token) { $key = $token['type'] . ':' . $token['id']; if (isset($names[$key])) { $out[$key] = array('label' => $names[$key], 'known' => true); } }
	return $out;
}
function ws_ref_types($viewer) { return array('page' => array('label' => 'Page')); }
function ws_tokens($body)
{
	preg_match_all('/<([@#])(user|order|page):([0-9]+)>/', $body, $found, PREG_SET_ORDER);
	return array_map(function ($one) { return array('sigil' => $one[1], 'type' => $one[2], 'id' => (int) $one[3]); }, $found);
}
function ws_plain_line($viewer, $body, $refs = null)
{
	if ($refs === null) { throw new Exception('the tags of a row are read alone'); }
	return trim(preg_replace('/\s+/u', ' ', preg_replace_callback('/<[@#]([a-z]+:[0-9]+)>/', function ($one) use ($refs) { return $refs[$one[1]]['label'] ?? ''; }, $body)));
}
// What the files of the world below load of each other is there already.
function apart($source) { return preg_replace("~require_once\\(PG_FUNCTIONS_DIR \\. '/includes/workspace/assistant_(conversations(_search|_view)?|talk_continue)\\.php'\\);~", '', $source); }
foreach (array('access', 'eras', 'assistant_talk', 'assistant_talk_ask', 'assistant_talk_told', 'assistant_conversations', 'assistant_talk_continue') as $file) {
	$source = substr((string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), 5);
	// The switches of the site and of the person, as the scenario sets them.
	foreach (array('ws_channel_clear', 'ws_agent_request_cancel', 'ws_ready', 'ws_talk_assistant_on', 'ws_talk_model_rows', 'ws_user_may_use_assistants') as $name) {
		$source = str_replace('function ' . $name . '(', 'function real_' . $name . '(', $source);
	}
	eval(apart($source));
}
function ws_ready() { return true; }
// What the module's own does with the lines: they are kept, the floor moves.
function ws_channel_clear($viewer, $channel, $title = '')
{
	global $pdo;
	$span = ws_channel_clear_span((int) $channel['id']);
	db("INSERT INTO ws_channel_eras (channel_id, title, first_message_id, last_message_id, message_count) VALUES (" . (int) $channel['id'] . ", '" . e($title) . "', " . $span['first_id'] . ", " . $span['last_id'] . ", " . $span['written'] . ")");
	$era = (int) $pdo->lastInsertId();
	db("UPDATE ws_channels SET era_floor = " . $span['last_id'] . " WHERE id = " . (int) $channel['id']);
	ws_channel_floor_forget();
	ws_message_system((int) $channel['id'], 'New conversation');
	return array('ok' => true, 'error' => '', 'era' => array('id' => $era));
}
function ws_message_system($channel_id, $body) { db("INSERT INTO ws_messages (channel_id, sender_kind, sender_id, body, created_at) VALUES (" . (int) $channel_id . ", 'system', 0, '" . e($body) . "', 100)"); }
function ws_agent_request_cancel($id, $reason) { $GLOBALS['stopped'][] = (int) $id; db("UPDATE ws_ai_requests SET status = 'cancelled', answered_at = " . time() . " WHERE id = " . (int) $id); return true; }
function ws_talk_model_rows() { return array(); }
function ws_talk_assistant_on($assistant) { return ($assistant === 'claude') || (($assistant === 'ai') && $GLOBALS['ai_on']); }
function ws_user_may_use_assistants($user) { return !in_array((int) $user, $GLOBALS['barred'] ?? array(), true); }
$more = $linked ? ', continues_id INT DEFAULT 0, pinned_at INT DEFAULT 0' : '';
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, kind TEXT, assistant TEXT, created_by INT, assistant_compact_after INT DEFAULT 0, era_floor INT DEFAULT 0" . ($linked ? ', era_continues INT DEFAULT 0' : '') . ");
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
CREATE TABLE ws_channel_eras (id INTEGER PRIMARY KEY, channel_id INT, number INT DEFAULT 1, title TEXT DEFAULT '', first_message_id INT, last_message_id INT, message_count INT DEFAULT 2, started_at INT DEFAULT 100, ended_at INT DEFAULT 200" . $more . ");
CREATE TABLE ws_agents (id INTEGER PRIMARY KEY, name TEXT, handle TEXT, kind TEXT, status TEXT DEFAULT 'removed', app_id INT DEFAULT 0);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 5, body TEXT DEFAULT '', file_name TEXT DEFAULT '', asked_place TEXT DEFAULT '', created_at INT DEFAULT 100, deleted_at INT DEFAULT 0);
INSERT INTO ws_channels (id, kind, assistant, created_by, era_floor) VALUES (7, 'assistant', 'ai', 5, 30), (8, 'assistant', 'claude', 5, 20), (9, 'assistant', 'model:4', 5, 40), (17, 'assistant', 'ai', 6, 50), (30, 'public', '', 5, 0);
INSERT INTO ws_channel_members VALUES (7, 5), (8, 5), (9, 5), (17, 6), (30, 5), (30, 6);
INSERT INTO ws_agents (id, name, handle, kind) VALUES (4, 'Writer', 'writer', 'model');
INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (1, 7, 'The first', 1, 10), (2, 8, '', 11, 20), (3, 7, '', 21, 30), (4, 9, 'Of the writer', 31, 40), (5, 17, '', 41, 50);
INSERT INTO ws_messages (id, channel_id, body, asked_place) VALUES (1, 7, 'One', 'panel:view_orders.php'), (11, 8, 'Goes on', 'studio:3'), (31, 9, 'Write', ''), (60, 7, 'What is new?', ''), (61, 7, 'And more', '');
INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, body) VALUES (21, 7, 'system', 0, 'New conversation'), (22, 7, 'app', 1, 'The answer'), (62, 7, 'app', 1, 'Nothing');
INSERT INTO ws_messages (id, channel_id, body, asked_place) VALUES (23, 7, 'Ship <#order:12>' || char(10) || 'for  <@user:6>', 'panel:view_orders.php <#order:12>'), (24, 7, 'x', 'panel:view_orders.php'), (25, 7, 'y', 'dashboard'), (26, 7, 'z', 'dashboard'), (27, 7, 'z', 'panel:view_orders.php <#order:13>');
INSERT INTO ws_messages (id, channel_id, sender_id, body) VALUES (41, 17, 6, 'A secret of six'), (55, 17, 6, 'Another secret');");
if ($linked) {
	$pdo->exec('UPDATE ws_channel_eras SET continues_id = 1 WHERE id = 2; UPDATE ws_channel_eras SET continues_id = 3 WHERE id = 5; UPDATE ws_channel_eras SET pinned_at = 9 WHERE id = 4;');
}
$five = array('id' => 5, 'role' => 3, 'member' => true);
$six = array('id' => 6, 'role' => 0, 'member' => true);
function shown($list) { return array(array_column($list['now'], 'key'), array_column($list['rows'], 'key'), $list['next']); }
function spans($parts) { return array_map(function ($part) { return array($part['talk'], $part['first'], $part['last']); }, $parts); }

PHP;

	$result = pg_test_php_run($world . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

/**
 * Runs $scenario in the world of assistant_conversations_test_run() with the
 * talk's own view and the list's (assistant_conversations_view.php) loaded:
 * a message is drawn as its words, a file's name is seen when its folder is
 * a talk of the reader's own or the scenario opens it ($open_files).
 *
 * @param string $scenario echoes one JSON value
 * @return mixed
 */
function assistant_conversations_test_view($scenario)
{
	return assistant_conversations_test_run(<<<'PHP'
$open_files = array();
$pdo->exec("ALTER TABLE ws_channels ADD COLUMN folder_id INT DEFAULT 0; UPDATE ws_channels SET folder_id = id * 10 WHERE kind = 'assistant';
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, status TEXT);
CREATE TABLE files (id INTEGER PRIMARY KEY, folder INT); INSERT INTO files VALUES (1, 70), (2, 170), (3, 5), (4, 6);");
foreach (array('assistant_talk_view', 'assistant_conversations_view') as $file) {
	eval(apart(substr((string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), 5)));
}
function ws_notes_ready() { return true; }
function ws_assistants() { return array('ai' => array('avatar' => 'ai.svg')); }
function ws_agent_face_of_key($key) { return ($key === 'ai') ? array('avatar' => 'ai.svg', 'ai' => true) : array('avatar' => 'any.svg', 'avatar_kind' => 'mark'); }
function ws_day_label($day, $year = false) { return $day; }
function ws_people($ids) { return array(); }
function pg_short_time_text($at, $parts) { return date(array('time' => 'H:i', 'day' => 'd.m', 'date' => 'd.m.Y')[$parts], $at); }
function ws_message_payloads($viewer, $rows)
{
	return array_map(function ($row) use ($viewer) {
		return array('id' => $row['id'], 'mine' => ($row['sender_kind'] === 'user') && ((int) $row['sender_id'] === $viewer['id']), 'kind' => ($row['sender_kind'] === 'system') ? 'system' : 'message',
			'html' => h($row['body']), 'timestamp' => $row['created_at'], 'deleted' => (int) $row['deleted_at'] > 0, 'can_edit' => true, 'can_react' => true, 'raw' => $row['body'],
			'file_gone' => isset($GLOBALS['gone_files'][(int) $row['id']]) ? array('name' => $GLOBALS['gone_files'][(int) $row['id']]) : null);
	}, $rows);
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }

PHP
		. $scenario);
}

/**
 * Runs $scenario in the world of assistant_conversations_test_view() with
 * the search field's readers and "Save as note" loaded, over the search box's
 * own rule (search_words.php). ws_message_hides holds what a person deleted
 * for themselves; notes are written by a stand-in of ws_note_save().
 *
 * @param string $scenario echoes one JSON value
 * @return mixed
 */
function assistant_conversations_test_search($scenario)
{
	return assistant_conversations_test_view(<<<'PHP'
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'site.test');
define('WS_NOTE_MAX', 2000);
function escape_like($text) { return addcslashes($text, '\\%_'); }
function ws_voice_schema_ready() { return false; }
function ws_message_hides_ready() { return true; }
function ws_rows_as_read($viewer, $rows) { return array_map(function ($row) { return ((int) $row['id'] === ($GLOBALS['titled'] ?? 0)) ? array('body' => 'A title held back') + $row : $row; }, $rows); }
function ws_note_own_sql($alias) { return ''; }
function ws_tokens_normalise($body) { return $body; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_change_types() { return array('contact' => array('tag' => 'contact'), 'setting' => array('tag' => '')); }
function ws_note_save($viewer, $data) { db("INSERT INTO ws_notes (user_id, title, body) VALUES (" . $viewer['id'] . ", '" . e($data['title']) . "', '" . e($data['body']) . "')"); return array('ok' => true, 'error' => '', 'note_id' => (int) $GLOBALS['pdo']->lastInsertId()); }
foreach (array('name_search', 'unspaced_text') as $file) { require_once $pg_dir . '/includes/fn/' . $file . '.php'; }
eval(str_replace('function pg_list_search_connection_charset(', 'function real_search_charset(', substr((string) file_get_contents($pg_dir . '/includes/fn/list_paging.php'), 5)));
function pg_list_search_connection_charset() { return 'utf8mb4'; }
foreach (array('search_words', 'assistant_conversations_search', 'assistant_conversations_note') as $file) {
	eval(preg_replace(array('/^ *require_once.*$/m', '/function ws_search_people\(/'), array('', 'function real_search_people('), substr((string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), 5)));
}
function ws_search_people() { return array(6 => ws_search_fold('Zoë')); }
// Of commands.php and palette.php the letters' and the excerpt's functions alone.
foreach (array('commands' => array('ws_fold', 'ws_text_like_sql'), 'palette' => array('ws_palette_text_columns', 'ws_palette_snippet', 'ws_palette_nearest', 'ws_palette_cut')) as $file => $names) {
	$source = (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php');
	foreach ($names as $name) { preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found); eval($found[0]); }
}
pg_test_sqlite_function($pdo, 'GET_LOCK', function () { return 1; });
pg_test_sqlite_function($pdo, 'RELEASE_LOCK', function () { return 1; });
$pdo->exec("ALTER TABLE ws_messages ADD COLUMN kind TEXT DEFAULT 'message'; ALTER TABLE ws_messages ADD COLUMN parent_id INT DEFAULT 0; ALTER TABLE ws_messages ADD COLUMN file_id INT DEFAULT 0;
CREATE TABLE ws_message_hides (message_id INT, user_id INT); CREATE TABLE ws_notes (id INTEGER PRIMARY KEY, user_id INT, title TEXT, body TEXT);
CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, record_type TEXT, record_id INT, action TEXT, status TEXT); CREATE TABLE ws_refs (source_type TEXT, source_id INT, ref_type TEXT, ref_id INT); INSERT INTO ws_refs VALUES ('message', 23, 'user', 6);");
$find = function ($viewer, $query, $before = '') { $answer = ws_conversations_answer($viewer, array('query' => $query, 'before' => $before))['data']; return array_map(function ($row) { return array($row['key'], isset($row['hit']) ? (int) $row['hit']['id'] : null); }, $answer['rows']); };

PHP
		. $scenario);
}
