<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small workspace on an SQLite database for the tests of a poll's votes: the
 * product's own poll functions over polls 1 and 2 of channel 3, for a process
 * of its own (pg_test_php_run()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The code a scenario runs after.
 *
 * @return string
 */
function workspace_poll_votes_world()
{
	return <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
// PDO's own sqliteCreateFunction() is deprecated from PHP 8.5 on.
$driver = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$define = ($driver === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
$pdo = new $driver('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$affected = 0;
$lock_held = false;
$log = array();
$asked = array();
$pdo->$define('GET_LOCK', function () { return $GLOBALS['lock_held'] ? 0 : 1; });
$pdo->$define('RELEASE_LOCK', function () { return 1; });
class db { public static $con = null; }
function affected() { return $GLOBALS['affected']; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text)
{
	if (!is_array($text)) { return $text; }
	$out = $text['string'];
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', (string) $value, $out); }
	return $out;
}
function db($sql)
{
	global $pdo, $affected, $asked;
	if (preg_match('/^INSERT IGNORE INTO (\w+) SET (.*)$/s', $sql, $found)) {
		preg_match_all("/(\w+) = ('(?:[^']|'')*')/", $found[2], $sets);
		$sql = 'INSERT OR IGNORE INTO ' . $found[1] . ' (' . implode(',', $sets[1]) . ') VALUES (' . implode(',', $sets[2]) . ')';
	}
	if (strpos($sql, 'ON DUPLICATE KEY UPDATE') !== false) { $sql = preg_replace('/^INSERT /', 'INSERT OR REPLACE ', trim(preg_replace('/ON DUPLICATE KEY UPDATE.*$/s', '', $sql))); }
	$asked[] = $sql;
	$result = $pdo->query($sql);
	$affected = $result->rowCount();
	return $result;
}
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_config_text_claim($name, $old, $new) { db("INSERT OR IGNORE INTO config_text (name, value) VALUES ('" . $name . "', '" . $new . "')"); return affected() > 0; }
function pg_config_text_save($name, $value) { db("REPLACE INTO config_text (name, value) VALUES ('" . $name . "', '" . e($value) . "')"); }
function ws_guest_votes_ready() { return true; }
function ws_eras_ready() { return true; }
function ws_guest_sender($id) { return array('name' => 'Guest ' . $id, 'avatar' => ''); }
function ws_people($ids) { $GLOBALS['people_asked'] = $ids; $out = array(); foreach ($ids as $id) { $out[$id] = array('name' => 'Person ' . $id, 'avatar' => ''); } return $out; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_message_app_id($id) { return 0; }
function ws_message_app_ids($ids) { return array(); }
function ws_message_in_past($id, $channel = null) { return false; }
function ws_can_post_channel($viewer, $channel) { return empty($viewer['reads_only']); }
function ws_can_manage_channel($viewer, $channel) { return false; }
// The channels that are no plain one: id => what is different in them.
$rooms = array();
function ws_channel($id) { return ($GLOBALS['rooms'][(int) $id] ?? array()) + array('id' => $id, 'name' => 'room', 'kind' => 'public', 'era_floor' => 0, 'created_by' => 4, 'owner_user_id' => 4, 'agent_channel' => 0, 'archived_at' => 0); }
function ws_channel_is_thread($channel) { return is_array($channel) && ($channel['kind'] === 'thread'); }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_thread_parent_channel($channel) { return ws_channel_is_thread($channel) ? ws_channel($channel['about']) : null; }
function ws_agents_ready() { return true; }
function pg_initials($first, $last) { return mb_substr($first, 0, 1); }
function ws_app_sender($id) { $name = (string) db_value('SELECT name FROM api_apps WHERE id = ' . (int) $id); return array('id' => 0, 'app_id' => (int) $id, 'name' => (($name !== '') ? $name : 'Application') . ' (application)', 'avatar' => '', 'app' => true); }
function pg_short_time_text($time) { return ''; }
function ws_time_label($time) { return ''; }
function ws_message($id) { return db_item('SELECT * FROM ws_messages WHERE id = ' . (int) $id); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, era_floor INT DEFAULT 0);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 4, body TEXT DEFAULT 'Q', deleted_at INT DEFAULT 0, touched_at INT DEFAULT 0);
CREATE TABLE ws_polls (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, multiple INT DEFAULT 0, anonymous INT DEFAULT 0, agent_question INT DEFAULT 0, closed_at INT DEFAULT 0, closed_by INT DEFAULT 0, closes_at INT DEFAULT 0, withdrawn_at INT DEFAULT 0, withdrawn_by INT DEFAULT 0, again_of INT DEFAULT 0, created_by INT DEFAULT 4, result_message_id INT DEFAULT 0);
CREATE TABLE ws_poll_options (id INTEGER PRIMARY KEY, poll_id INT, label TEXT, sort INT, description TEXT DEFAULT '', file_id INT DEFAULT 0, links TEXT DEFAULT '', recommended INT DEFAULT 0, other INT DEFAULT 0);
CREATE TABLE ws_poll_votes (poll_id INT, option_id INT, user_id INT, guest_id INT DEFAULT 0, app_id INT DEFAULT 0, created_at INT, other_text TEXT DEFAULT '', PRIMARY KEY (poll_id, option_id, user_id, guest_id, app_id));
CREATE TABLE api_apps (id INTEGER PRIMARY KEY, name TEXT);
CREATE TABLE ws_agents (id INTEGER PRIMARY KEY, kind TEXT DEFAULT 'app', app_id INT, handle TEXT, name TEXT, status TEXT DEFAULT 'active');
CREATE TABLE ws_channel_agents (channel_id INT, agent_id INT, allowed INT DEFAULT 1, wake_rule TEXT DEFAULT 'mention', wake_prefix TEXT DEFAULT '', tier INT DEFAULT 1, loop_guard INT DEFAULT 1);
CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT);
INSERT INTO ws_channels VALUES (3, 0);
INSERT INTO ws_messages (id, channel_id) VALUES (101, 3), (102, 3), (103, 3);
INSERT INTO ws_polls (id, channel_id, message_id, multiple, anonymous) VALUES (1, 3, 101, 1, 1), (2, 3, 102, 0, 0);
INSERT INTO ws_poll_options (id, poll_id, label, sort, other) VALUES (11, 1, 'A', 1, 0), (12, 1, 'B', 2, 0), (13, 1, 'Other', 3, 1), (21, 2, 'A', 1, 0), (22, 2, 'Other', 2, 1);");
foreach (array('poll_parts', 'poll_anonymous', 'poll_vote_write', 'poll_again', 'agent_question', 'agent_channel', 'poll_agent_votes', 'interact') as $file) {
	$source = str_replace(array('mysqli_affected_rows(db::$con)', "dirname(__FILE__)"), array('affected()', "'" . $pg_dir . "/includes/workspace'"), (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'));
	// The module's own requires are already loaded here.
	eval(preg_replace('/^\s*require_once\(.*poll_(?:vote_write|agent_votes)\.php.*$/m', '', substr($source, 5)));
}
foreach (array('ws_agent_channel_rows', 'ws_agent_reach_merge', 'ws_agent_reach_rows') as $name) {
	preg_match('/^function ' . $name . '\(.*?^\}/ms', str_replace("\r\n", "\n", (string) file_get_contents($pg_dir . '/includes/workspace/agent_queue.php')), $found);
	eval($found[0]);
}
$map = function ($poll_id, $user_id, $guest_id = 0) {
	$message_id = 100 + $poll_id;
	$polls = ws_polls_map(array($message_id), array('id' => $user_id, 'role' => 3, 'member' => true, 'guest_id' => $guest_id));
	return $polls[$message_id];
};
$counts = function ($poll) { return array($poll['voters'], array_column($poll['options'], 'count')); };
$votes = function ($poll_id = 1) { return db_items('SELECT option_id, user_id, guest_id, created_at, other_text FROM ws_poll_votes WHERE poll_id = ' . $poll_id . ' ORDER BY option_id, user_id, guest_id'); };

PHP;
}
