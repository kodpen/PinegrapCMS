<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The share links of an agent channel taken back all at once: who may, what
 * it leaves behind, how long a link lasts when nobody says, how many links
 * the lists show, and what tells an open window that they changed. The
 * functions themselves run, on an SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $body in a process of its own beside share_links.php and the rule of
 * who manages a channel. Channel 3 is an agent channel of person 1 with a
 * file link of an application, one of person 2, one whose message was
 * deleted, one that ended, and the board's; channel 4 is another one.
 *
 * @param string $body fills $out
 * @return array|null null without SQLite
 */
function share_links_stop_all_test_run($body)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$rule = '';

	if (preg_match('/^function ws_can_manage_channel\(.*?^\}/ms', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/access.php'), $found)) {
		$rule = $found[0];
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
class db { public static $con = null; }
$pdo = pg_test_sqlite();
$changed = 0;
$log = array();
$lines = array();
function db($sql) { $GLOBALS['changed'] = $GLOBALS['pdo']->exec($sql); return true; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
if (!function_exists('mysqli_affected_rows')) { function mysqli_affected_rows($con) { return $GLOBALS['changed']; } }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_schema_has($table, $column = '') { return true; }
function pg_short_time_text($at) { return date('Y-m-d', $at); }
function log_activity($text) { $GLOBALS['log'][] = $text; }
function lang($text)
{
	if (!is_array($text)) { return $text; }
	$out = $text['string'];
	foreach (array_values((array) ($text['vars'] ?? array())) as $i => $value) { $out = str_replace('{var:' . ($i + 1) . '}', $value, $out); }
	foreach (array_values((array) ($text['suffix'] ?? array())) as $i => $value) { $out = str_replace('{suffix:' . ($i + 1) . '}', $value, $out); }
	return $out;
}
function ws_message_system($channel_id, $body) { $GLOBALS['lines'][] = array((int) $channel_id, $body); }
function ws_interact_ready() { return true; }
function ws_message_touch($id) { db("UPDATE ws_messages SET touched_at = 1 WHERE id = " . (int) $id); }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_channel($id) { return db_item("SELECT * FROM ws_channels WHERE id = " . (int) $id); }
function ws_channel_membership($channel_id, $user_id) { return in_array((int) $user_id, array(1, 2, 5), true) ? array('role' => 'member') : null; }
function ws_can_read_channel($viewer, $channel) { return !empty($viewer['member']) && (bool) ws_channel_membership($channel['id'], $viewer['id']); }
function ws_agent_channel_is($channel) { return is_array($channel) && ((int) $channel['agent_channel'] === 1); }
function ws_channel_board_available($channel) { return is_array($channel) && ((string) $channel['kind'] !== 'thread'); }
function ws_person_name($id) { return 'Person ' . $id; }
function person($id, $role = 3, $member = true) { return array('id' => $id, 'role' => $role, 'member' => $member); }
function open_ids() { return array_map('intval', db_values("SELECT id FROM ws_share_links WHERE revoked_at = 0 ORDER BY id")); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, name TEXT, kind TEXT, owner_user_id INT, archived_at INT DEFAULT 0, agent_channel INT DEFAULT 1)");
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, file_id INT, file_name TEXT, deleted_at INT DEFAULT 0, touched_at INT DEFAULT 0)");
$pdo->exec("CREATE TABLE files (id INTEGER PRIMARY KEY)");
$pdo->exec("CREATE TABLE ws_share_links (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, kind TEXT, item_id INT, created_by_kind TEXT, created_by_id INT, created_at INT DEFAULT 0, expires_at INT, revoked_at INT DEFAULT 0, opened_at INT DEFAULT 0, opens INT DEFAULT 0, show_people INT DEFAULT 0)");
$pdo->exec("INSERT INTO ws_channels (id, name, kind, owner_user_id) VALUES (3, 'work', 'private', 1), (4, 'other', 'private', 1)");
$pdo->exec("INSERT INTO files (id) VALUES (9), (10), (11), (12), (13)");
$pdo->exec("INSERT INTO ws_messages (id, channel_id, file_id, file_name, deleted_at) VALUES (40, 3, 9, 'a.png', 0), (41, 3, 10, 'b.png', 0), (42, 3, 11, 'gone.png', 5), (43, 3, 12, 'old.png', 0), (44, 4, 13, 'c.png', 0)");
$later = time() + 86400;
$pdo->exec("INSERT INTO ws_share_links (id, channel_id, message_id, kind, item_id, created_by_kind, created_by_id, expires_at) VALUES
	(1, 3, 40, 'file', 9, 'app', 7, $later), (2, 3, 41, 'file', 10, 'user', 2, $later), (3, 3, 42, 'file', 11, 'user', 2, $later),
	(4, 3, 43, 'file', 12, 'user', 2, 100), (5, 3, 0, 'board', 3, 'user', 1, $later), (6, 4, 44, 'file', 13, 'user', 1, $later)");
$channel = ws_channel(3);
$out = array();

PHP;

	$load = "require \$pg_dir . '/includes/workspace/share_links.php';\nrequire \$pg_dir . '/includes/workspace/share_links_board.php';\n";
	// mysqli_affected_rows() is PHP's own where mysqli is loaded: the files
	// are read with the test's count in its place.
	$load = "foreach (array('share_links', 'share_links_board') as \$part) { eval('?>' . str_replace('mysqli_affected_rows(db::\$con)', '\$GLOBALS[\\'changed\\']', file_get_contents(\$pg_dir . '/includes/workspace/' . \$part . '.php'))); }\n";
	$result = pg_test_php_run($world . $rule . "\n" . $load . $body . "\n" . 'echo json_encode($out);');

	if (isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the functions run');
		return null;
	}

	return $result;
}

function test_stop_all_is_the_managers_alone()
{
	$out = share_links_stop_all_test_run(<<<'PHP'
foreach (array('member' => person(5), 'maker' => person(2), 'guest' => person(0, 3, false), 'outsider' => person(8, 1)) as $who => $viewer) {
	$answer = ws_share_links_stop_all($viewer, $channel);
	$out[$who] = array($answer['ok'], $answer['error'] !== '', $answer['stopped'], count(open_ids()), count($lines), count($log));
}
$answer = ws_share_links_stop_all(person(1), $channel);
$out['manager'] = array($answer['ok'], $answer['error'], $answer['stopped']);
PHP
	);

	if ($out === null) {
		return;
	}

	foreach (array('member', 'maker', 'guest', 'outsider') as $who) {
		pg_assert_same(array(false, true, 0, 6, 0, 0), $out[$who], $who . ' is refused and nothing changes');
	}

	pg_assert_same(array(true, '', 3), $out['manager'], 'the manager stops the three the list shows');
}

function test_stop_all_takes_back_the_channels_links_and_says_it_once()
{
	$out = share_links_stop_all_test_run(<<<'PHP'
$out['listed'] = count(ws_channel_share_links(person(1), $channel));
ws_share_links_stop_all(person(1), $channel);
$out['open'] = open_ids();
$out['lines'] = $lines;
$out['log'] = $log;
$out['touched'] = array_map('intval', db_values('SELECT id FROM ws_messages WHERE touched_at > 0 ORDER BY id'));
$out['after'] = ws_channel_share_links(person(1), $channel);
$again = ws_share_links_stop_all(person(1), $channel);
$out['again'] = array($again['ok'], $again['stopped'], count($lines), count($log));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(3, $out['listed'], 'two files and the board');
	pg_assert_same(array(4, 6), $out['open'], 'the one that had ended and the other channel\'s stay as they were; the one that could open again goes');
	pg_assert_same(array(array(3, '<@user:1> stopped sharing 3 links')), $out['lines'], 'one line in the channel');
	pg_assert_same(array('#5', '#3', '#2', '#1'), array_map(function ($line) { return substr($line, -2); }, $out['log']), 'a Site Log line each');
	pg_assert_true(!array_diff(array(40, 41), $out['touched']) && !in_array(43, $out['touched'], true), 'the messages are drawn again');
	pg_assert_same(array(), $out['after']);
	pg_assert_same(array(true, 0, 1, 4), $out['again'], 'a second press does nothing');
}

function test_stop_all_of_one_link_names_its_item()
{
	$out = share_links_stop_all_test_run(<<<'PHP'
ws_share_links_stop_all(person(1), ws_channel(4));
$out = $lines;
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(array(4, '<@user:1> stopped sharing c.png')), $out);
	}
}

function test_stop_all_is_a_panel_action_without_a_route()
{
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	$routes = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_share_links.php');

	pg_assert_contains("case 'ws_share_links_stop_all':", $actions);
	pg_assert_contains("'ws_share_links_stop_all'", $panel);
	pg_assert_false(strpos($routes, 'stop_all') !== false, 'no route and no MCP tool');
}

function test_a_link_lasts_a_day_from_an_application_and_seven_from_a_person()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/share_links.php');

	$app = ws_share_link_maker(1, 7);
	$person = ws_share_link_maker(1);

	pg_assert_same(1, ws_share_link_days_for($app, null));
	pg_assert_same(1, ws_share_link_days_for($app, ''));
	pg_assert_same(7, ws_share_link_days_for($person, null));
	pg_assert_same(7, ws_share_link_days_for($person, ''));

	foreach (array(1, 7, 30) as $days) {
		pg_assert_same($days, ws_share_link_days_for($app, $days), 'the application chooses');
		pg_assert_same($days, ws_share_link_days_for($person, $days), 'the person chooses');
	}

	pg_assert_same(0, ws_share_link_days_for($app, 3));
	pg_assert_same(7, WS_SHARE_LINK_DEFAULT_DAYS, 'the dialog\'s choice');

	foreach (array('share_links', 'share_links_board') as $file) {
		pg_assert_contains('$days = ws_share_link_days_for($maker, $days);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $file . ' asks by the maker');
	}
}

function test_the_routes_say_how_long_a_link_lasts_by_its_maker()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_share_links.php');

	pg_assert_same(2, substr_count($source, "'description' => 'How long the link lasts: 1, 7 or 30 days; when left out, 1 with an application key and 7 as a person.'"), 'days of both routes');
	pg_assert_same(2, substr_count($source, '1 with an application key and 7 as a person unless given'), 'the description of both routes');
	pg_assert_false(strpos($source, '7 when left out') !== false || strpos($source, '7 unless given') !== false);
}

function test_the_lists_show_five_and_ten_links_then_all()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$version = array();
	$status = 1;

	pg_assert_same(1, preg_match('/^    function sharingCut\(.*?^    \}/ms', $js, $found), 'the cut stands on its own');
	pg_assert_contains('sharingCut(links, SHARING_MENU)', $js);
	pg_assert_contains('sharingCut(links, SHARING_INFO, ', $js);
	pg_assert_contains('var SHARING_MENU = 5;', $js);
	pg_assert_contains('var SHARING_INFO = 10;', $js);

	if (!function_exists('exec')) {
		return;
	}

	@exec('node --version 2>&1', $version, $status);

	if ($status !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'cut') . '.js';
	file_put_contents($file, $found[0] . "\n" . <<<'JS'
var list = function (n) { return Array.from({ length: n }, function (x, i) { return i; }); };
var cut = function (n, most, all) { var c = sharingCut(list(n), most, all); return [c.shown.length, c.more, c.shown[0]]; };
console.log(JSON.stringify([cut(5, 5), cut(6, 5), cut(10, 10), cut(11, 10), cut(11, 10, true)]));
JS
	);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);

	pg_assert_same(array(array(5, false, 0), array(5, true, 0), array(10, false, 0), array(10, true, 0), array(11, false, 0)), json_decode(implode('', $lines), true), 'five, six, ten, eleven, all; the newest first');
}

function test_the_stamp_moves_with_every_link_made_and_taken_back()
{
	$out = share_links_stop_all_test_run(<<<'PHP'
$out['first'] = ws_share_links_stamp($channel);
$out['same'] = ws_share_links_stamp($channel);
$pdo->exec("UPDATE ws_share_links SET revoked_at = 9 WHERE id = 5");
$out['stopped'] = ws_share_links_stamp($channel);
$pdo->exec("INSERT INTO ws_share_links (id, channel_id, message_id, kind, item_id, created_by_kind, created_by_id, expires_at) VALUES (8, 3, 43, 'file', 12, 'user', 2, $later)");
$out['made'] = ws_share_links_stamp($channel);
ws_share_links_stop_all(person(1), $channel);
$out['none'] = ws_share_links_stamp($channel);
$out['plain'] = ws_share_links_stamp(array('agent_channel' => 0) + $channel);
$out['thread'] = ws_share_links_stamp(array('kind' => 'thread') + $channel);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same($out['first'], $out['same']);
	pg_assert_same(4, count(array_unique(array($out['first'], $out['stopped'], $out['made'], $out['none']))), 'each step moves it');
	pg_assert_same(array('', ''), array($out['plain'], $out['thread']), 'only an agent channel has one');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("\$out['share_links_stamp'] = ws_share_links_stamp(\$channel);", $actions, 'the look carries it');
	pg_assert_contains('self.readSharing();', $js, 'a stamp that moved reads the links again');
}

function test_stop_all_is_drawn_for_the_manager_and_asked_once()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_same(2, substr_count($js, 'if (channel.can_manage && links.length) {'), 'Channel info and the head\'s menu');
	pg_assert_same(2, substr_count($js, 'self.shareStopAll();'), 'both ask the same question');
	pg_assert_contains("link.kind === 'board'", $js, 'the channel\'s own board is named apart');
}
