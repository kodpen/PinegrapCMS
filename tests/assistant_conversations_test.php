<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the readers of a person's conversations with their assistants
 * (includes/workspace/assistant_conversations.php) on an SQLite database,
 * through the module's own gates (access.php, assistant_talk_told.php): the
 * list and its pages, a conversation's parts, its name, and that nobody
 * reads another person's by any of them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel_context.php');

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
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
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
	foreach (array('ws_channel_clear', 'ws_ready', 'ws_talk_assistant_on', 'ws_talk_model_rows', 'ws_user_may_use_assistants') as $name) {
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

function test_assistant_conversations_stand_in_one_list()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$list = ws_conversations($five);
echo json_encode(array('shown' => shown($list), 'rows' => array_merge($list['now'], $list['rows'])));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('now-7'), array('4', '3', '2'), ''), $run['shown'], 'over every talk, the pinned one first, the newest part alone, no empty conversation of now');
	list($now, $pinned, $unnamed, $continued) = $run['rows'];

	pg_assert_same(array(true, 'ai', 'What is new?', 3, 100), array($now['now'], $now['assistant'], $now['title'], $now['lines'], $now['from']));
	pg_assert_same(array(false, 'Writer', 'Of the writer', 9), array($pinned['now'], $pinned['assistant_name'], $pinned['title'], $pinned['pinned_at']), 'a removed assistant\'s talk stays readable');
	pg_assert_same('Ship Order 1042 for @Zoë', $unnamed['title'], 'an older row reads its first line, on one line, its tags as names');
	pg_assert_same('Orders', $unnamed['place'], 'the records of a screen count together');
	pg_assert_same(array('claude', 'Goes on', 4, 200), array($continued['assistant'], $continued['title'], $continued['lines'], $continued['at']), 'its newest name, the lines of its parts together');
}

function test_assistant_conversations_parts_are_spans_oldest_first()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$pdo->exec('UPDATE ws_channels SET era_continues = 2 WHERE id = 7');
$out = array('kept' => spans(ws_conversation_parts($five, '2')), 'now' => spans(ws_conversation_parts($five, 'now-7')), 'empty' => spans(ws_conversation_parts($five, 'now-8')),
	'list' => shown(ws_conversations($five)), 'one' => ws_conversation($five, 'now-7')['title'], 'none' => ws_conversation($five, 'now-8'));
$pdo->exec('UPDATE ws_channel_eras SET continues_id = 2 WHERE id = 2');
$out['itself'] = spans(ws_conversation_parts($five, '2'));
$pdo->exec('UPDATE ws_channel_eras SET continues_id = 3 WHERE id = 2; UPDATE ws_channel_eras SET continues_id = 2 WHERE id = 3; UPDATE ws_channels SET era_continues = 0');
$out['ring'] = array(spans(ws_conversation_parts($five, '2')), spans(ws_conversation_parts($five, '3')), shown(ws_conversations($five))[1]);
$pdo->exec('UPDATE ws_channel_eras SET continues_id = 1 WHERE id = 2; DELETE FROM ws_channel_eras WHERE id = 1');
$out['gone'] = spans(ws_conversation_parts($five, '2'));
foreach (array('', '0', '99', 'now-', 'now-99', '2 OR 1=1', "2'", array('2'), null) as $key) { $out['bad'][] = array(ws_conversation_parts($five, $key), ws_conversation($five, $key)); }
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(7, 1, 10), array(8, 11, 20)), $run['kept']);
	pg_assert_same(array(array(7, 1, 10), array(8, 11, 20), array(7, 31, 4294967295)), $run['now'], 'the conversation of now goes on from a kept one');
	pg_assert_same(array(array(8, 21, 4294967295)), $run['empty'], 'its open part is there with no line yet');
	pg_assert_same(array(array('now-7'), array('4', '3'), ''), $run['list'], 'what now goes on from is no row of its own');
	pg_assert_same('Goes on', $run['one'], 'one that goes on keeps the name it had');
	pg_assert_same(null, $run['none']);
	pg_assert_same(array(array(8, 11, 20)), $run['itself'], 'a row that names itself ends the walk');
	pg_assert_same(array(array(array(8, 11, 20)), array(array(8, 11, 20), array(7, 21, 30)), array('4', '3', '1')), $run['ring'], 'two rows that name each other end the walk, and neither hides both');
	pg_assert_same(array(array(8, 11, 20)), $run['gone'], 'a part that is gone ends the walk');
	pg_assert_same(array_fill(0, 9, array(array(), null)), $run['bad']);
}

function test_assistant_conversations_are_their_persons_alone()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$pdo->exec('UPDATE ws_channel_eras SET continues_id = 5 WHERE id = 4');
$six_list = ws_conversations($six);
$out = array('six' => shown($six_list), 'six_words' => json_encode($six_list), 'six_parts' => spans(ws_conversation_parts($six, '5')), 'five' => shown(ws_conversations($five))[1]);
foreach (array('1', '2', '3', '4', 'now-7', 'now-8') as $key) { $out['of_five'][] = array(ws_conversation_parts($six, $key), ws_conversation($six, $key)); }
foreach (array('5', 'now-17', 'now-30') as $key) { $out['of_six'][] = array(ws_conversation_parts($five, $key), ws_conversation($five, $key)); }
$pdo->exec('UPDATE ws_channels SET era_continues = 5 WHERE id = 7');
$out['now'] = spans(ws_conversation_parts($five, 'now-7'));
$closed = function ($viewer) { return array(shown(ws_conversations($viewer)), ws_conversation_parts($viewer, '3'), ws_conversation($viewer, '3')); };
$out['closed']['nobody'] = $closed(array('id' => 0, 'role' => 0, 'member' => true));
$out['closed']['off the team'] = $closed(array('member' => false) + $five);
$out['closed']['a request'] = $closed(array('of_request' => true) + $five);
$out['closed']['a carried step'] = ws_request_carry(function () use ($closed, $five) { return $closed($five); });
$caller = array('id' => 1);
$out['closed']['a key'] = $closed($five);
$caller = null;
$barred = array(5);
$out['closed']['barred'] = $closed($five);
$barred = array();
$ai_on = 0;
$out['ai_off'] = shown(ws_conversations($five));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('now-17'), array('5'), ''), $run['six'], 'an administrator reads their own');
	pg_assert_true(strpos($run['six_words'], 'Order 1042') === false, 'nothing of the other person\'s through a link');
	pg_assert_same(array(array(17, 41, 50)), $run['six_parts'], 'a part of somebody else ends the walk');
	pg_assert_same(array('4', '3', '2'), $run['five'], 'somebody else\'s row that names one hides nothing');
	pg_assert_same(array_fill(0, 6, array(array(), null)), $run['of_five'], 'no key handed in opens another person\'s');
	pg_assert_same(array_fill(0, 3, array(array(), null)), $run['of_six']);
	pg_assert_same(array(array(7, 31, 4294967295)), $run['now'], 'nor does the conversation of now go on from one');

	foreach ($run['closed'] as $who => $answer) {
		pg_assert_same(array(array(array(), array(), ''), array(), null), $answer, $who . ' reads nothing');
	}

	pg_assert_same(array(array(), array('4', '2'), ''), $run['ai_off'], 'the talk of an assistant that is switched off is closed, as the talk itself');
}

function test_assistant_conversations_open_to_a_request_of_the_persons_own_talk()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$asker = array('of_request' => true) + $five;
$request = array('id' => 1, 'channel_id' => 7, 'requested_by' => 5, 'status' => 'running');
$caller = array('id' => 1);
$read = function ($viewer, $changed) use ($request) { return spans(ws_conversation_parts($viewer, '2', $changed + $request)); };
echo json_encode(array('own' => ws_request_carry(function () use ($read, $asker) { return $read($asker, array()); }),
	'refused' => array($read($asker, array('channel_id' => 30)), $read($asker, array('status' => 'answered')), $read($asker, array('requested_by' => 6)),
		$read($asker, array('channel_id' => 17)), $read(array('of_request' => true) + $six, array()), $read($asker, array('channel_id' => 0)))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(7, 1, 10), array(8, 11, 20)), $run['own']);
	pg_assert_same(array_fill(0, 6, array()), $run['refused'], 'asked in a channel, answered already, of another asker, in another\'s talk, for another person, in no talk');
}

function test_assistant_conversations_are_paged_by_a_key()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$pdo->exec('DELETE FROM ws_channel_eras');
$add = $pdo->prepare('INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id, pinned_at, continues_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
for ($id = 1; $id <= 100; $id++) { $add->execute(array($id, 7 + ($id % 3), ($id % 2) ? 'Row ' . $id : '', $id * 1000, $id * 1000 + 9, ($id <= 40) ? 5 : 0, ($id === 100) ? 99 : 0)); }
$ask = function ($before) use ($five) { $list = ws_conversations($five, $before); return array(array_map('intval', array_column($list['rows'], 'key')), $list['next'], count($list['now'])); };
$pages = array($ask(''));
$pages[] = $ask($pages[0][1]);
$pdo->exec("DELETE FROM ws_channel_eras WHERE id = 80; INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (101, 7, 'New', 200000, 200001)");
$pages[] = $ask($pages[1][1]);
$pages[] = $ask($pages[2][1]);
echo json_encode(array('pages' => $pages, 'bad' => array($ask('12'), $ask("kept-1' OR 1"), $ask('pinned-0'))));
PHP
	);

	if ($run === null) {
		return;
	}

	$pages = $run['pages'];
	pg_assert_same(range(40, 11), $pages[0][0], 'the pinned ones first');
	pg_assert_same('pinned-11009', $pages[0][1], 'the group and the last line of the last one shown');
	pg_assert_same(array_merge(range(10, 1), array(100), range(98, 80)), $pages[1][0], 'then the others, a continued one once');
	pg_assert_same(range(79, 50), $pages[2][0], 'a row put away or deleted meanwhile moves none');
	pg_assert_same(array(range(49, 41), ''), array_slice($pages[3], 0, 2));
	pg_assert_same(array(1, 0, 0, 0), array_column($pages, 2), 'the conversations of now stand on the first page alone');
	pg_assert_same(array(array(), array(), array()), array_column($run['bad'], 0));
}

function test_assistant_conversations_read_as_many_queries_for_one_as_for_a_page()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$count = function ($rows) use ($pdo, $five) {
	$pdo->exec('DELETE FROM ws_channel_eras; DELETE FROM ws_messages WHERE id > 1000');
	for ($id = 1; $id <= $rows; $id++) {
		$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, first_message_id, last_message_id) VALUES ($id, 7, " . ($id * 1000) . ", " . ($id * 1000 + 9) . ")");
		$pdo->exec("INSERT INTO ws_messages (id, channel_id, body, asked_place) VALUES (" . ($id * 1000 + 1) . ", 7, 'See <#order:12>', 'studio:3')");
	}
	ws_conversations($five);
	$GLOBALS['queries'] = array();
	$list = ws_conversations($five);
	return array(count($GLOBALS['queries']), count($list['rows']), $list['rows'][0]['title'], $list['rows'][0]['place']);
};
echo json_encode(array($count(1), $count(30), $count(200)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('See Order 1042', 'Studio · Home'), array_slice($run[0], 2));
	pg_assert_same(array(1, 30, 30), array_column($run, 1));
	pg_assert_same(array($run[0][0], $run[0][0], $run[0][0]), array_column($run, 0), 'the same queries for 1, 30 and 200');
}

function test_assistant_conversations_name_is_the_persons_first_words()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$name = function ($body, $file = '') use ($pdo, $five) {
	$pdo->exec('DELETE FROM ws_messages WHERE id > 30');
	$pdo->exec("INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, body) VALUES (31, 7, 'app', 1, 'Welcome')");
	$pdo->exec("INSERT INTO ws_messages (id, channel_id, body, deleted_at) VALUES (32, 7, 'Taken back', 5)");
	$pdo->prepare('INSERT INTO ws_messages (id, channel_id, body, file_name) VALUES (33, 7, ?, ?)')->execute(array($body, $file));
	$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (34, 7, 'Later')");
	return ws_conversation_name_now($five, array('id' => 7));
};
echo json_encode(array('plain' => $name("Hello\r\n\r\nyou,\tship it"), 'tagged' => $name('Ship <#order:12>'), 'long' => $name(str_repeat('ğü日🙂', 40)), 'full' => $name(str_repeat('ş', 80)), 'file' => $name('', 'Fatura.pdf'), 'none' => ws_conversation_name_now($five, array('id' => 8))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Hello you, ship it', $run['plain']);
	pg_assert_same('', $run['tagged'], 'a line that names a record is kept without a name: each read says it as its reader sees it');
	pg_assert_same(str_repeat('ğü日🙂', 19) . 'ğü日…', $run['long'], '80 characters, none cut in two');
	pg_assert_same(str_repeat('ş', 80), $run['full']);
	pg_assert_same('Fatura.pdf', $run['file']);
	pg_assert_same('', $run['none']);
}

function test_assistant_conversations_are_read_before_the_step_ran()
{
	$run = assistant_conversations_test_run(<<<'PHP'
echo json_encode(array('list' => shown(ws_conversations($five)), 'next' => shown(ws_conversations($five, 'kept-30'))[1], 'parts' => spans(ws_conversation_parts($five, '2')), 'now' => spans(ws_conversation_parts($five, 'now-7'))));
PHP
	, false);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('now-7'), array('4', '3', '2', '1'), ''), $run['list'], 'each stands alone, none pinned, no query fails');
	pg_assert_same(array('2', '1'), $run['next']);
	pg_assert_same(array(array(8, 11, 20)), $run['parts']);
	pg_assert_same(array(array(7, 31, 4294967295)), $run['now']);
}

function test_assistant_conversations_are_loaded_by_their_callers()
{
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php'), 'assistant_conversations') === false, 'not with the module');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations.php');", pg_test_function_source('ws_talk_new'));
}

function test_assistant_conversations_step_adds_the_columns()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	foreach (array("install_add_column('ws_channel_eras', 'continues_id'", "install_add_column('ws_channel_eras', 'pinned_at'", "install_add_index('ws_channel_eras', 'idx_continues'", "install_add_column('ws_channels', 'era_continues'") as $statement) {
		pg_assert_contains($statement, $source);
	}

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_conversation_parts();"));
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
function ws_agent_avatar_url($agent) { return 'any.svg'; }
function ws_day_label($day, $year = false) { return $day; }
function ws_people($ids) { return array(); }
function pg_short_time_text($at, $parts) { return date(array('time' => 'H:i', 'day' => 'd.m', 'date' => 'd.m.Y')[$parts], $at); }
function ws_message_payloads($viewer, $rows)
{
	return array_map(function ($row) use ($viewer) {
		return array('id' => $row['id'], 'mine' => ($row['sender_kind'] === 'user') && ((int) $row['sender_id'] === $viewer['id']), 'kind' => ($row['sender_kind'] === 'system') ? 'system' : 'message',
			'html' => h($row['body']), 'timestamp' => $row['created_at'], 'deleted' => (int) $row['deleted_at'] > 0, 'can_edit' => true, 'can_react' => true, 'raw' => $row['body']);
	}, $rows);
}
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }

PHP
		. $scenario);
}

function test_assistant_conversations_view_rows_stand_under_their_last_lines_day()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$now = mktime(12, 0, 0, 3, 10, 2027);
$at = function ($days, $hour = 9) use ($now) { return strtotime('-' . $days . ' days', mktime($hour, 0, 0, 3, 10, 2027)); };
$out = array('heads' => array_map(function ($days) use ($at, $now) { return ws_conversation_heading($at($days), $now); }, array(0, 1, 2, 6, 7, 9, 10, 70, 100)),
	'days' => array_map(function ($days) use ($at, $now) { return ws_conversation_day($at($days), $now); }, array(0, 1, 100)));
// Put away in the other order than their last lines were written.
$pdo->exec("DELETE FROM ws_channel_eras; INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id, ended_at) VALUES (1, 8, 'Later written', 11, 24, 500), (2, 7, 'Earlier written', 21, 23, 900), (3, 7, 'Its line is gone', 5, 6, 77);
UPDATE ws_messages SET created_at = 4000 WHERE id = 24; UPDATE ws_messages SET created_at = 3000 WHERE id = 23; UPDATE ws_messages SET created_at = 8000 WHERE id = 62;");
$list = ws_conversations($five);
$out['rows'] = array_map(function ($row) { return array($row['title'], $row['at']); }, array_merge($list['now'], $list['rows']));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Today', 'Yesterday', 'Last 7 days', 'Last 7 days', 'March', 'March', 'February', 'December 2026', 'November 2026'), $run['heads']);
	pg_assert_same(array('09:00', '09.03', '30.11.2026'), $run['days']);
	pg_assert_same(array(array('What is new?', 8000), array('Later written', 4000), array('Earlier written', 3000), array('Its line is gone', 77)), $run['rows'], 'newest by the last line, whenever each was put away');
}

function test_assistant_conversations_view_a_page_of_the_list()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (63, 8, 'With Claude now')");
$of = function ($request) use ($five) { return ws_conversations_answer($five, $request)['data']; };
$ai = $of(array('assistant' => 'ai'));
$claude = $of(array('assistant' => 'claude'));
$bad = $of(array('assistant' => array('ai'), 'before' => array('x')));
echo json_encode(array('ai' => array_map(function ($row) { return array($row['key'], !empty($row['own']), $row['now'], $row['heading'] === ''); }, $ai['rows']), 'claude' => array_column($claude['rows'], 'key'),
	'first' => $ai['rows'][0], 'words' => isset($ai['words']['empty']), 'more' => array_keys($of(array('before' => 'kept-30'))), 'bad' => count($bad['rows'])));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('now-7', true, true, true), array('now-8', false, true, true), array('4', false, false, false), array('3', false, false, false), array('2', false, false, false)), $run['ai'], 'the talk behind the list first, with no heading');
	pg_assert_same(array('now-8', 'now-7', '4', '3', '2'), $run['claude']);
	pg_assert_same(array('What is new?', 'Pinegrap AI', 'ai.svg'), array($run['first']['title'], $run['first']['assistant'], $run['first']['avatar']));
	pg_assert_contains('3 lines', $run['first']['meta']);
	pg_assert_true($run['words'], 'the words come with the first page');
	pg_assert_same(array('rows', 'next'), $run['more'], 'and only with it');
	pg_assert_same(5, $run['bad']);
}

function test_assistant_conversations_view_one_is_read_over_its_parts()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$pdo->exec("INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, body) VALUES (2, 7, 'app', 1, 'Answer one'), (20, 8, 'system', 0, 'Stopped by five.'); UPDATE ws_messages SET sender_kind = 'system', body = 'New conversation' WHERE id = 11; INSERT INTO ws_messages (id, channel_id, body) VALUES (12, 8, 'Goes on')");
$read = function ($viewer, $request) { return ws_conversation_answer($viewer, $request); };
$two = $read($five, array('key' => '2'));
$out = array('two' => array_column($two['data']['lines'], 'html'), 'ids' => array_column($two['data']['lines'], 'id'), 'keys' => array_keys($two['data']['lines'][0]), 'title' => $two['data']['conversation']['title'], 'three' => array_column($read($five, array('key' => '3'))['data']['lines'], 'id'),
	'now' => array_column($read($five, array('key' => 'now-7'))['data']['lines'], 'html'));
foreach (array(array('key' => '5'), array('key' => 'now-17'), array('key' => '99'), array('key' => array('2')), array()) as $request) { $out['refused'][] = $read($five, $request); }
$out['six'] = $read($six, array('key' => '2'));
$caller = array('id' => 1);
$out['key'] = array($read($five, array('key' => '2')), ws_conversations_answer($five, array())['data']['rows'], ws_conversation_rename($five, array('key' => '2', 'title' => 'x')));
$caller = null;
// A long one, a page at a time.
$pdo->exec('DELETE FROM ws_messages WHERE id > 200');
for ($id = 1001; $id <= 1070; $id++) { $pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES ($id, 9, 'Line $id')"); }
$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (20, 9, 'Long', 1001, 1070)");
$before = 0;
do { $page = $read($five, array('key' => '20', 'before_id' => $before))['data']; $ids = array_column($page['lines'], 'id'); $out['pages'][] = array($ids[0], end($ids), $page['earlier']); $before = $ids[0]; } while ($page['earlier'] && (count($out['pages']) < 9));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('One', 'Answer one', 'Goes on', 'Stopped by five.'), $run['two'], 'both parts, oldest first, without the line New conversation wrote');
	pg_assert_same(array(1, 2, 12, 20), array_map('intval', $run['ids']));
	pg_assert_same(array(), array_values(array_intersect(array('raw', 'can_edit', 'can_react', 'reactions', 'leave', 'go_on', 'bulk', 'canvas', 'fill', 'permission'), $run['keys'])), 'nothing that acts');
	pg_assert_same(array(22, 23, 24, 25, 26, 27), array_map('intval', $run['three']));
	pg_assert_same(array('What is new?', 'And more', 'Nothing'), $run['now'], 'the one of now of another talk is read too');

	$gone = array('status' => 'error', 'message' => 'This conversation is not there any more.');
	pg_assert_same(array_fill(0, 5, $gone), $run['refused'], 'another person\'s, one that is not there and no key: the same words');
	pg_assert_same($gone, $run['six'], 'an administrator reads none of another person\'s');
	pg_assert_same(array($gone, array(), $gone), $run['key'], 'nor does an application\'s key');
	pg_assert_same(array(array(1041, 1070, true), array(1011, 1040, true), array(1001, 1010, false)), array_map(function ($page) { return array((int) $page[0], (int) $page[1], $page[2]); }, $run['pages']), 'no line twice, none left out');
}

function test_assistant_conversations_view_a_name_is_given_and_taken_back()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$name = function ($viewer, $key, $title) use ($pdo) { $answer = ws_conversation_rename($viewer, array('key' => $key, 'title' => $title)); return array($answer['status'], $answer['data']['conversation']['title'] ?? '', db_values('SELECT title FROM ws_channel_eras ORDER BY id')); };
$out = array('html' => $name($five, '3', "  <b>Ayşe's</b>\n\tlist\x00 🙂 "), 'long' => $name($five, '3', str_repeat('ğ🙂', 60)), 'emptied' => $name($five, '3', " \n "), 'newest' => $name($five, '2', 'Both parts'), 'list' => $name($five, '4', array('x')));
$before = db_values('SELECT title FROM ws_channel_eras ORDER BY id');
foreach (array(array($six, '3'), array($five, '5'), array($five, 'now-7'), array($five, "3' OR 1=1"), array($five, '')) as $try) { $out['refused'][] = $name($try[0], $try[1], 'Taken')[0]; }
$out['same'] = $before === db_values('SELECT title FROM ws_channel_eras ORDER BY id');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same("<b>Ayşe's</b> list 🙂", $run['html'][1], 'kept as written, on one line; the screen draws it as text');
	pg_assert_same(str_repeat('ğ🙂', 40), $run['long'][1], '80 characters, none cut in two');
	pg_assert_same('Ship Order 1042 for @Zoë', $run['emptied'][1], 'emptied: the first words again');
	pg_assert_same('', $run['emptied'][2][2]);
	pg_assert_same(array('The first', 'Both parts'), array_slice($run['newest'][2], 0, 2), 'the newest part carries the name');
	pg_assert_same('', $run['list'][2][3], 'no text is no name');
	pg_assert_same(array_fill(0, 5, 'error'), $run['refused'], 'another person\'s, one of now, no key');
	pg_assert_true($run['same'], 'and nothing is written');
}

function test_assistant_conversations_view_a_line_shows_what_its_reader_may_see_today()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$seen = ws_conversation_files_seen($five, array(1, 2, 3, 3, 0));
$file = function ($id) { return array('file_id' => $id, 'name' => 'file' . $id . '.png', 'url' => '/file' . $id . '.png', 'size' => '10 × 10', 'edit' => '/edit', 'send' => '/send'); };
$card = array('id' => 'c1', 'action' => 'Change', 'kind' => 'Contact', 'record_html' => '<a href="#">Ayla &amp; Can</a>', 'status' => 'pending', 'can_apply' => true, 'rows' => array_fill(0, 9, array('label' => 'Name', 'from' => 'A', 'to' => 'B', 'html' => '')));
$line = ws_conversation_line(array('id' => 1, 'mine' => false, 'quiet' => false, 'html' => 'x', 'raw' => 'x', 'go_on' => 5, 'leave' => array('state' => 'ask'), 'cards' => array($card, array('status' => 'applied', 'line' => 'Applied by five', 'name' => 'Two') + $card),
	'pictures' => array($file(1), $file(2)), 'videos' => array($file(1)), 'voices' => array(array('message_id' => 9, 'name' => 'say.mp3', 'url' => '/say.mp3', 'text' => "Hello\nthere")), 'documents' => array(array('title' => 'Plan', 'html' => '<p>P</p>', 'text' => 'P', 'post' => array(1)))), $seen);
echo json_encode(array('seen' => array_keys($seen), 'line' => $line));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1), $run['seen'], 'a file of the person\'s own talk; not another person\'s, nor one they may not open');
	$line = $run['line'];
	pg_assert_same(array(array('name' => 'file1.png', 'url' => '/file1.png', 'meta' => '10 × 10', 'picture' => true), array('name' => 'File', 'url' => '', 'meta' => '', 'picture' => false)), array_slice($line['files'], 0, 2), 'one lost since has no name and no address');
	pg_assert_same(false, $line['files'][2]['picture'], 'a video is an address, no picture');
	pg_assert_same(array('name' => 'say.mp3', 'url' => '/say.mp3', 'meta' => 'Hello there', 'picture' => false), $line['files'][3], 'a voice message with what it says');
	pg_assert_same(array('title' => 'Change · Contact: Ayla & Can', 'state' => 'Not applied'), array_slice($line['cards'][0], 0, 2));
	pg_assert_same(6, count($line['cards'][0]['rows']));
	pg_assert_same(array('Change · Contact: Two', 'Applied by five'), array($line['cards'][1]['title'], $line['cards'][1]['state']));
	pg_assert_same(array(array('title' => 'Plan', 'html' => '<p>P</p>')), $line['documents']);
	pg_assert_same(false, strpos(json_encode($line), 'can_apply') || strpos(json_encode($line), '\/edit') || isset($line['go_on']) || isset($line['leave']), 'nothing to press');
}

function test_assistant_conversations_view_a_new_one_starts_clean()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$rows = function ($channel) { return db_items('SELECT * FROM ws_messages WHERE channel_id = ' . $channel . ' ORDER BY id'); };
$out = array('marks' => array_keys(ws_talk_marks($rows(7))));
// New conversation pressed: its line is the first after the floor.
$pdo->exec("UPDATE ws_channels SET era_floor = 62 WHERE id = 7; INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, body) VALUES (70, 7, 'system', 0, 'New conversation')");
ws_channel_floor_forget();
$since = function () { return array_values(array_filter(db_items('SELECT * FROM ws_messages WHERE channel_id = 7 AND id > 62 ORDER BY id'))); };
$out['clean'] = ws_talk_view_lines($five, $since(), false);
$pdo->exec("INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, body) VALUES (71, 7, 'user', 5, 'First words'), (72, 7, 'system', 0, 'Refused.')");
$out['after'] = array_column(ws_talk_view_lines($five, $since(), false), 'html');
// What the assistant is told of a line that answers one of before.
$out['away'] = array();
foreach (array(array(60, 7, 'assistant'), array(71, 7, 'assistant'), array(60, 7, 'public')) as $one) { $out['away'][] = ws_talk_message_put_away(array('id' => $one[0], 'channel_id' => $one[1]), array('id' => $one[1], 'kind' => $one[2])); }
$out['away'][] = ws_talk_message_put_away(null, null);
$out['reply'] = array(ws_talk_reply_line($five, array('id' => 7), array('parent_id' => 60)), ws_talk_reply_line($five, array('id' => 7), array('parent_id' => 0)));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(21), $run['marks'], 'the first line of a kept conversation, no other quiet line');
	pg_assert_same(array(), $run['clean'], 'nothing is drawn after New conversation');
	pg_assert_same(array('First words', 'Refused.'), $run['after'], 'a refusal of now stays');
	pg_assert_same(array(null, null), $run['reply'], 'a line of the conversation before is told to nobody');

	pg_assert_same(array(true, false, false, false), $run['away'], 'a line of before is put away in a talk alone: a channel\'s earlier version stays read');

	foreach (array('ws_ai_file_tool_run' => 'ai_files', 'ws_ai_image_can_open' => 'ai_images') as $function => $file) {
		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
		pg_assert_contains('ws_talk_message_put_away(', pg_test_function_source($function), $function . ' opens no file of before by its id');
	}

	pg_assert_contains("ws_channel_floor((int) \$talk['id'])", pg_test_function_source('ws_talk_job_go_on_check'), 'a job of before is not carried on');

	foreach (array('pg_assistant_talk_open', 'pg_assistant_talk_sync') as $function) {
		pg_assert_contains("ws_channel_floor((int) \$talk['id'])", pg_test_function_source($function), $function . ' names where the conversation of now begins');
	}
}

function test_assistant_conversations_view_is_no_road_of_the_api()
{
	// No route of the Site API, none of MCP and no Workspace action reads
	// the list: only the six actions of a signed-in person's panel do.
	$own = array('assistant_talk_continue.php', 'assistant_conversations.php', 'assistant_conversations_note.php', 'assistant_conversations_search.php', 'assistant_conversations_view.php');
	$readers = array();

	foreach (array_diff($own, array('assistant_talk_continue.php')) as $file) {
		preg_match_all('/^function (ws_\w+)\(/m', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $found);
		$readers = array_merge($readers, $found[1]);
	}

	// What New conversation keeps a talk under reads that talk alone.
	$readers = array_merge(array_diff($readers, array('ws_conversation_name_now')), array('ws_conversation_continue', 'ws_conversation_continue_in', 'ws_talk_continued_view', 'ws_talk_begin'));
	// New conversation begins one with none before it.
	$new = array('assistant_talk_told.php' => array('ws_talk_begin'));

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/api/*/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php')) as $file) {
		if (in_array(basename($file), $own, true)) {
			continue;
		}

		// The question about the screen goes once a conversation: it takes the
		// first and last line of the asker's own one, and no text.
		$barred = array_diff($readers, $new[basename($file)] ?? array());
		$barred = (basename($file) === 'assistant_screen_question.php') ? array_diff($barred, array('ws_conversation_parts')) : $barred;
		$found = preg_match_all('/\b(' . implode('|', $barred) . ')\b|assistant_conversations_(note|search|view)/', (string) file_get_contents($file));
		pg_assert_same(0, $found, basename($file) . ' reads no conversation');
	}

	foreach (array('assistant_conversations' => false, 'assistant_conversation' => false, 'assistant_conversation_rename' => true, 'assistant_conversation_pin' => true, 'assistant_conversation_continue' => true, 'assistant_conversation_note' => true) as $name => $write) {
		$action = pg_panel_actions()[$name];
		pg_assert_same(array('assistant.php', 'pg_panel_' . $name, true, true, $write), array($action['file'], $action['handler'], $action['exempt'], $action['token'], $action['write']), $name);
	}
}

function test_assistant_conversations_script_heads_and_command()
{
	$script = 'var window = {}, document = {};' . (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_conversations.js') . (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_context.js')
		. 'var P = window.pgAssistantConversations; function shown(rows, after) { return P.headed(rows, after).map(function (one) { return one.heading || one.row.key; }); }'
		. 'console.log(JSON.stringify([shown([{key: "now-7", heading: ""}, {key: "3", heading: "Today"}, {key: "2", heading: "Today"}, {key: "1", heading: "May"}], ""), shown([{key: "0", heading: "May"}, {key: "9", heading: "April"}], "May"), window.pgAssistantContext.parse("/history"), window.pgAssistantContext.parse("/previous").name, window.pgAssistantContext.parse("/resume  Kırmızı araba"), ["a", " ab ", "", "i\u0307", "日", null, "a  b"].map(P.sought)]));';
	$out = array();
	$status = 1;
	$file = tempnam(sys_get_temp_dir(), 'pgconv');
	file_put_contents($file, $script);
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	if ($status === 127) {
		return;
	}

	pg_assert_same(array(array('now-7', 'Today', '3', '2', 'May', '1'), array('0', 'April', '9'), array('name' => 'history', 'value' => ''), 'unknown', array('name' => 'resume', 'value' => 'Kırmızı araba'), array('', 'ab', '', "i\u{0307}", '日', '', 'a b')), json_decode(implode("\n", $out), true), 'a heading once, also over two pages');
	pg_assert_same('history', pg_assistant_panel_command('/history')['name'], 'the server reads the line the same way');
	pg_assert_same(array('name' => 'resume', 'value' => 'Kırmızı araba'), pg_assistant_panel_command('/resume  Kırmızı araba'));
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

function test_assistant_conversations_search_finds_the_persons_own_kept_lines()
{
	$run = assistant_conversations_test_search(<<<'PHP'
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (2, 7, 'Çiçek 🙂 siparişi'), (12, 8, 'Çiçek yine'), (13, 8, 'silinen'), (14, 8, 'saklanan'), (32, 9, 'ISPARTA kırmızı'), (63, 7, 'Çiçek şimdi'), (42, 17, 'gone'), (99, 7, 'later')");
$pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = 13; INSERT INTO ws_message_hides VALUES (14, 5), (12, 6); UPDATE ws_messages SET body = 'Çiçek of six', sender_id = 6 WHERE id = 42");
$out = array('all' => $find($five, 'Çiçek'), 'two' => $find($five, 'yine Çiçek'), 'deleted' => $find($five, 'silinen'), 'hidden' => $find($five, 'saklanan'),
	'letters' => array($find($five, 'ısparta'), $find($five, 'KIRMIZI'), $find($five, 'isparta')), 'name' => $find($five, 'the first'), 'writer' => $find($five, 'of the writer'), 'mark' => $find($five, 'New conversation'),
	'tag' => array($find($five, 'user'), $find($five, 'Zoë')), 'short' => $find($five, 'x'), 'percent' => $find($five, '%%'),
	'six' => array($find($six, 'secret'), $find($six, 'Çiçek'), $find($six, 'what is new')), 'five of six' => $find($five, 'secret'));
// Left out of the talk: a decision's line under a card, a design's line under its answer.
$pdo->exec("INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, kind, parent_id, body, file_name) VALUES (28, 7, 'app', 1, 'decision', 22, 'unseen one', ''), (29, 7, 'app', 1, 'message', 23, 'unseen two', 'a.png'), (30, 7, 'user', 5, 'message', 0, '', 'Fatura.pdf')");
$out['left out'] = $find($five, 'unseen');
$out['file'] = $find($five, 'fatura');
$titled = 30 + 2;
$out['held back'] = $find($five, 'kırmızı');
// A kept conversation that was deleted leaves no line to find.
$pdo->exec('DELETE FROM ws_channel_eras WHERE id = 4');
$titled = 0;
$out['no row'] = $find($five, 'kırmızı');
$caller = array('id' => 1);
$out['a key'] = $find($five, 'Çiçek');
$caller = null;
$out['a request'] = $find(array('of_request' => true) + $five, 'Çiçek');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('now-7', 63), array('2', 12)), $run['all'], 'over every talk, a continued one once at its newest line, that of now first; nobody else\'s');
	pg_assert_same(array(array('2', 12)), $run['two'], 'every word, in any order');
	pg_assert_same(array(array(), array()), array($run['deleted'], $run['hidden']), 'a line deleted for everybody or for the person');
	pg_assert_same(array_fill(0, 3, array(array('4', 32))), $run['letters'], 'the dotted and the dotless i are one');
	pg_assert_same(array(array('2', null)), $run['name'], 'by its name, with no line shown');
	pg_assert_same(array(array('4', null)), $run['writer']);
	pg_assert_same(array(), $run['mark'], 'the line New conversation writes is none');
	pg_assert_same(array(array(), array(array('3', 23))), $run['tag'], 'the letters of a tag are no word, the name it stands for is');
	pg_assert_same(array(array(), array()), array($run['short'], $run['percent']), 'one letter asks nothing, a sign is a sign');
	pg_assert_same(array(array(array('now-17', 55), array('5', 41)), array(array('5', 42)), array()), $run['six'], 'an administrator finds their own alone');
	pg_assert_same(array(), $run['five of six']);
	pg_assert_same(array(), $run['left out'], 'a line the talk does not draw');
	pg_assert_same(array(array('3', 30)), $run['file']);
	pg_assert_same(array(), $run['held back'], 'words its reader is given otherwise');
	pg_assert_same(array(array(), array(), array()), array($run['no row'], $run['a key'], $run['a request']));
}

function test_assistant_conversations_search_is_paged_and_reads_once()
{
	$run = assistant_conversations_test_search(<<<'PHP'
$fill = function ($rows) use ($pdo) {
	$pdo->exec('DELETE FROM ws_channel_eras; DELETE FROM ws_messages');
	for ($id = 1; $id <= $rows; $id++) {
		$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, first_message_id, last_message_id, pinned_at) VALUES ($id, " . (7 + $id % 2) . ", " . ($id * 100) . ", " . ($id * 100 + 9) . ", " . (($id === 3) ? 5 : 0) . ")");
		for ($line = 0; $line < 8; $line++) { $pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (" . ($id * 100 + $line) . ", " . (7 + $id % 2) . ", 'Word $line')"); }
	}
};
$pdo->exec('UPDATE ws_channels SET era_floor = 99999');
$out = array();
foreach (array(1, 70) as $rows) {
	$fill($rows);
	ws_conversations_found($five, 'word');
	$GLOBALS['queries'] = array();
	$first = ws_conversations_found($five, 'word');
	$out['queries'][] = count($GLOBALS['queries']);
}
$second = ws_conversations_found($five, 'word', $first['next']);
$third = ws_conversations_found($five, 'word', $second['next']);
$out['pages'] = array_map(function ($page) { return array((int) $page['rows'][0]['key'], (int) end($page['rows'])['key'], count($page['rows']), $page['next']); }, array($first, $second, $third));
$out['bad'] = count(ws_conversations_found($five, 'word', 'kept-500')['rows']);
$found = ws_conversations_answer($five, array('query' => 'word 7'))['data'];
$list = ws_conversations_answer($five, array('query' => '  '))['data'];
$out['pinned'] = array($list['rows'][0]['key'], $list['rows'][0]['heading'], $list['rows'][0]['pinned'], $found['rows'][0]['key'], in_array('Pinned', array_column($found['rows'], 'heading'), true));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same($run['queries'][0], $run['queries'][1], 'the same queries for 1 and for 70');
	pg_assert_same(array(array(70, 41, 30, 'found-4109'), array(40, 11, 30, 'found-1109'), array(10, 1, 10, '')), $run['pages']);
	pg_assert_same(0, $run['bad']);
	pg_assert_same(array('3', 'Pinned', true, '70', false), $run['pinned'], 'the pin leads the list, what was found stands by its day');
}

function test_assistant_conversations_search_marks_the_words()
{
	$run = assistant_conversations_test_search(<<<'PHP'
$marked = function ($text, $query) { return implode('', array_map(function ($piece) { return $piece['mark'] ? '[' . $piece['text'] . ']' : $piece['text']; }, ws_conversation_marked($text, $query))); };
echo json_encode(array($marked('🙂 IĞDIR ve İstanbul', 'ığdır istanbul'), $marked('Ağaç <b>ağaç</b>', 'AĞAÇ'), $marked('nothing here', 'yok'), $marked(str_repeat('önce ', 60) . 'şeker' . str_repeat(' sonra', 60), 'Şeker')));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('🙂 [IĞDIR] ve [İstanbul]', '[Ağaç] <b>[ağaç]</b>', 'nothing here'), array_slice($run, 0, 3), 'the letters as they were written');
	pg_assert_contains('[şeker]', $run[3], 'the part of a long line that holds the word');
	pg_assert_true(mb_strlen($run[3]) < 150);
}

function test_assistant_conversations_view_one_opens_at_a_line()
{
	$run = assistant_conversations_test_view(<<<'PHP'
for ($id = 1001; $id <= 1100; $id++) { $pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES ($id, 9, 'Line $id')"); }
$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (20, 9, 'Long', 1001, 1100)");
$read = function ($request) use ($five) { $page = ws_conversation_answer($five, array('key' => '20') + $request)['data']; $ids = array_column($page['lines'], 'id'); return array((int) $ids[0], (int) end($ids), $page['earlier'], $page['later']); };
$out = array($read(array('at_id' => 1040)));
$out[] = $read(array('after_id' => $out[0][3]));
$out[] = $read(array('after_id' => $out[1][3]));
$out[] = $read(array('at_id' => 1099));
$out[] = $read(array());
$pdo->exec('UPDATE ws_messages SET deleted_at = 5 WHERE id BETWEEN 1056 AND 1085');
$gone = ws_conversation_answer($five, array('key' => '20', 'after_id' => 1055))['data'];
$out[] = array(count($gone['lines']), $gone['later']);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1026, 1055, true, 1055), $run[0], 'the line with a few after it');
	pg_assert_same(array(1056, 1085, true, 1085), $run[1], 'read on from there, no line twice');
	pg_assert_same(array(1086, 1100, 0), array($run[2][0], $run[2][1], $run[2][3]), 'to the newest');
	pg_assert_same(array(1100, 0), array($run[3][1], $run[3][3]));
	pg_assert_same(array(1071, 1100, true, 0), $run[4]);
	pg_assert_same(array(0, 1085), $run[5], 'a stretch of deleted lines is read past');
}

function test_assistant_conversations_view_a_pin_is_the_persons()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$pin = function ($viewer, $key, $on) { $answer = ws_conversation_pin($viewer, array('key' => $key, 'pinned' => $on)); return $answer['data']['conversation']['pinned'] ?? $answer['status']; };
$out = array($pin($five, '2', 1), $pin($five, '2', 1), $pin($five, '4', 0), array_column(ws_conversations_answer($five, array())['data']['rows'], 'heading', 'key'));
$before = db_values('SELECT pinned_at FROM ws_channel_eras ORDER BY id');
$out[] = array($pin($six, '2', 0), $pin($five, '5', 1), $pin($five, 'now-7', 1), $pin($five, '99', 1));
$out[] = $before === db_values('SELECT pinned_at FROM ws_channel_eras ORDER BY id');
$out[] = (int) db_value('SELECT COUNT(*) FROM ws_channel_eras WHERE pinned_at > 0');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, true, false), array_slice($run, 0, 3), 'pressed twice it stays pinned');
	pg_assert_same(array('now-7', '2', '4', '3'), array_map('strval', array_keys($run[3])), 'on top of the list');
	pg_assert_same('Pinned', $run[3]['2']);
	pg_assert_same(array_fill(0, 4, 'error'), $run[4], 'another person\'s, one of now, one that is gone');
	pg_assert_same(array(true, 1), array_slice($run, 5), 'and nothing is written; the newest part alone carries it');
}

function test_assistant_conversations_note_is_saved_once()
{
	$run = assistant_conversations_test_search(<<<'PHP'
$pdo->exec("UPDATE ws_messages SET body = 'New conversation', sender_kind = 'system' WHERE id = 11; INSERT INTO ws_messages (id, channel_id, sender_kind, sender_id, body) VALUES (2, 7, 'app', 1, 'Answer one'), (20, 8, 'system', 0, 'Stopped.'); INSERT INTO ws_messages (id, channel_id, body, deleted_at) VALUES (12, 8, 'Goes on with <#order:12>', 0), (13, 8, 'Taken back', 5)");
$save = function ($viewer, $key) { $answer = ws_conversation_note($viewer, array('key' => $key)); return isset($answer['data']) ? array($answer['data']['url'], $answer['data']['existing']) : $answer['message']; };
$out = array('first' => $save($five, '2'), 'again' => $save($five, '2'), 'notes' => db_items('SELECT user_id, title, body FROM ws_notes'));
$pdo->exec("UPDATE ws_notes SET body = 'Mine now'");
$out['changed'] = $save($five, '2');
$out['tagged'] = $save($five, '3');
$out['title'] = db_value('SELECT title FROM ws_notes ORDER BY id DESC LIMIT 1');
$out['now'] = $save($five, 'now-7');
$out['refused'] = array($save($six, '2'), $save($five, '5'), $save($five, '99'), $save($five, 'now-8'));
for ($id = 1001; $id <= 1250; $id++) { $pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES ($id, 9, 'Satır ş $id')"); }
$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (20, 9, 'Long', 1001, 1250)");
$save($five, '20');
$long = (string) db_value('SELECT body FROM ws_notes ORDER BY id DESC LIMIT 1');
$out['long'] = array(mb_strlen($long) <= WS_NOTE_MAX, strpos($long, 'Satır ş 1001') !== false, substr($long, -strlen('did not fit into the note.')));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('/pinegrap/workspace_notes.php?note=1', false), $run['first']);
	pg_assert_same(array('/pinegrap/workspace_notes.php?note=1', true), $run['again'], 'pressed twice: the note it made');
	pg_assert_same(1, count($run['notes']));
	$note = $run['notes'][0];
	$when = date('d.m.Y H:i', 100);
	pg_assert_same(array(5, 'The first'), array((int) $note['user_id'], $note['title']));
	pg_assert_same("**Person 5** · $when\nOne\n\n**Pinegrap AI** · $when\nAnswer one\n\n**Person 5** · $when\nGoes on with <#order:12>", $note['body'], 'both parts, a record by its tag; no quiet and no deleted line');
	pg_assert_same(array('/pinegrap/workspace_notes.php?note=2', false), $run['changed'], 'a note its person changed is left as it is');
	pg_assert_same('Conversation with Pinegrap AI', $run['title'], 'first words that name a record give no title');
	pg_assert_same(false, $run['now'][1], 'that of now can be saved too');
	pg_assert_same(array_merge(array_fill(0, 3, 'This conversation is not there any more.'), array('This conversation holds no line to save.')), $run['refused']);
	pg_assert_same(array(true, true, 'did not fit into the note.'), $run['long'], 'as many lines as a note holds, and it says so');
}

function test_assistant_conversations_note_holds_files_and_proposals()
{
	$run = assistant_conversations_test_search(<<<'PHP'
$pdo->exec("INSERT INTO ws_ai_changes VALUES (1, 'contact', 9, 'update', 'applied'), (2, 'contact', 8, 'delete', 'applied'), (3, 'contact', 0, 'create', 'pending'), (4, 'setting', 3, 'update', 'applied')");
$cards = array(array('id' => 1, 'action' => '', 'kind' => 'Contact', 'name' => 'Ayla', 'status' => 'applied', 'line' => 'Applied'), array('id' => 't3', 'kind' => 'Task', 'name' => 'Call', 'status' => 'pending'));
$line = ws_conversation_line(array('id' => 1, 'mine' => false, 'quiet' => false, 'file' => array('name' => 'a[1].pdf', 'url' => '/a.pdf'), 'cards' => $cards, 'pictures' => array(array('file_id' => 2, 'name' => 'secret.png', 'url' => '/secret.png')), 'documents' => array(array('title' => 'Plan', 'html' => 'x'))), array());
echo json_encode(array('tags' => ws_conversation_note_tags(array(1, 2, 3, 4)), 'line' => ws_conversation_note_line($line, " Words \n", 'A*b', 100, $cards, ws_conversation_note_tags(array(1)), 'https://site.test'),
	'files' => array(ws_conversation_note_file(array('name' => 'x', 'url' => 'javascript:alert(1)'), 'https://site.test'), ws_conversation_note_file(array('name' => 'x', 'url' => '/a(1).png'), 'https://site.test'))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1 => '<#contact:9>'), $run['tags'], 'not a deleted record, one not made yet nor a kind without a tag');
	pg_assert_same("**Ab** · " . date('d.m.Y H:i', 100) . "\nWords\n[a 1 .pdf](https://site.test/a.pdf)\nFile\n- Plan\n- Contact: <#contact:9> · Applied\n- Task: Call · Not applied", $run['line'], 'a file its person lost the right to has no name');
	pg_assert_same(array('x', 'x'), $run['files'], 'no other kind of address, none that would end the link early');
}

function test_assistant_conversations_go_on_in_a_talk()
{
	$run = assistant_conversations_test_view(<<<'PHP'
$go = function ($viewer, $key, $assistant = '', $sent = 0) { $answer = ws_conversation_continue($viewer, array('key' => $key, 'assistant' => $assistant, 'sent' => $sent)); return $answer['data']['assistant'] ?? ($answer['data']['ask'] ?? $answer['message']); };
$files = array();
function ws_talk_work_file($id) { return $GLOBALS['files'][(int) $id] ?? array(); }
$state = function () { return db_items('SELECT id, era_floor, era_continues FROM ws_channels WHERE created_by = 5 AND kind = \'assistant\' AND id < 9 ORDER BY id'); };
pg_test_sqlite_function($pdo, 'GET_LOCK', function () { return 1; });
pg_test_sqlite_function($pdo, 'RELEASE_LOCK', function () { return 1; });
$pdo->exec("UPDATE ws_channel_eras SET pinned_at = 7, title = 'Kept name' WHERE id = 3");
$out = array('first' => $go($five, '3'), 'state' => $state(), 'list' => shown(ws_conversations($five)), 'spans' => spans(ws_conversation_parts($five, 'now-7')));
$out['again'] = $go($five, '3');
$out['same'] = ($out['state'] == $state());
$out['row'] = array_intersect_key(ws_conversations($five)['now'][0], array('title' => 1, 'lines' => 1));
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (80, 7, 'Goes on here')");
$seven = ws_channel(7);
$out['new'] = ws_talk_new($five, $seven);
$kept = db_item('SELECT * FROM ws_channel_eras ORDER BY id DESC LIMIT 1');
$out['kept'] = array((int) $kept['continues_id'], (int) $kept['pinned_at'], $kept['title'], (int) ws_channel(7)['era_continues']);
$out['whole'] = spans(ws_conversation_parts($five, (string) $kept['id']));
$out['middle'] = $go($five, '3');
// With another assistant: asked first, then in its talk.
$out['unasked'] = $go($five, (string) $kept['id'], 'claude');
$out['other'] = array($go($five, (string) $kept['id'], 'claude', 1), array_map(function ($part) { return $part['talk']; }, ws_conversation_parts($five, 'now-8')));
// Back with an assistant that holds a part of it: not asked twice, but for a plan read since.
$eight = ws_channel(8);
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (150, 8, 'With Claude'); INSERT INTO ws_ai_requests (id, channel_id, message_id) VALUES (70, 7, 80), (71, 8, 150)");
$ask = function () use ($five) { $found = ws_talk_continue_ask(ws_conversation_parts($five, 'now-8'), 'ai'); return $found ? $found['line'] : ''; };
$out['asked'] = array($ask());
$files[71] = array('own_plans_read' => 1);
$out['asked'][] = $ask();
$files[71] = array('own_memory_read' => 1);
$out['asked'][] = $ask();
$files = array(70 => array('own_plans_read' => 1));
$out['asked'][] = $ask();
$out['asked'][] = ws_talk_continue_ask(ws_conversation_parts($five, 'now-8'), 'model:4')['line'];
$out['asked'][] = ws_talk_continue_ask(ws_conversation_parts($five, 'now-8'), 'claude');
$pdo->exec('DELETE FROM ws_messages WHERE id = 150');
// New conversation with nothing written lets it go again.
$floor = ws_channel_floor(8);
$out['let go'] = array(ws_talk_new($five, ws_channel(8))['made'], (int) ws_channel(8)['era_continues'], ws_channel_floor(8) > $floor, in_array((string) $kept['id'], array_map('strval', array_column(ws_conversations($five)['rows'], 'key')), true));
// That of now of one talk goes on in another.
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (200, 7, 'Of now')");
$out['of now'] = array($go($five, 'now-7', 'claude', 1), shown(ws_conversations($five))[0], count(ws_conversation_parts($five, 'now-8')), $go($five, 'now-8'));
$out['refused'] = array($go($six, '3'), $go($five, '5'), $go($five, '99'), $go($five, '4'), $go($five, '4', 'nobody', 1));
$ai_on = 0;
$out['off'] = array($go($five, '1', 'ai', 1), $go($five, '4', 'ai', 1), spans(ws_conversation_parts($five, 'now-8')));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('ai', $run['first']);
	pg_assert_same(3, (int) $run['state'][0]['era_continues']);
	pg_assert_same('now-7', $run['list'][0][0], 'what goes on is the conversation of now');
	pg_assert_true(!in_array('3', array_map('strval', $run['list'][1]), true) && (count($run['list'][1]) === 3), 'and no row of its own; what was written before is kept as one');
	pg_assert_same(array(7, 21, 30), $run['spans'][0]);
	pg_assert_same(array('ai', true), array($run['again'], $run['same']), 'pressed twice it is the same one');
	pg_assert_same(array('title' => 'Kept name', 'lines' => 2), $run['row'], 'its name and its lines stay');
	pg_assert_same(true, $run['new']['made']);
	pg_assert_same(array(3, 7, 'Kept name', 0), $run['kept'], 'New conversation links the part, with name and pin');
	pg_assert_same(2, count($run['whole']));
	pg_assert_contains('continued already', $run['middle'], 'not a second time from its middle');
	pg_assert_same('This conversation is sent to Anthropic,Claude so that {var:2} can read it.', $run['unasked']['line'], 'nothing goes to another service unasked');
	$plan = 'This conversation read your private plan; what was said of it is sent too.';
	pg_assert_same('', $run['asked'][0], 'asked once for a conversation and an assistant');
	pg_assert_contains($plan, $run['asked'][1], 'but again where a plan was read since');
	pg_assert_contains('your private memory', $run['asked'][2]);
	pg_assert_same('', $run['asked'][3], 'one it was told of already is no new one');
	pg_assert_contains($plan, $run['asked'][4], 'a third assistant is asked for, with the plan of any part');
	pg_assert_same(null, $run['asked'][5]);
	pg_assert_same(array('claude', array(7, 7, 8)), $run['other'], 'in the other assistant\'s talk, with its parts before');
	pg_assert_same(array(true, 0, true, true), $run['let go']);
	pg_assert_same('claude', $run['of now'][0]);
	pg_assert_same(array('now-8'), $run['of now'][1]);
	pg_assert_same('claude', $run['of now'][3], 'the one of now of the same talk goes on as it is');
	pg_assert_same(array_fill(0, 3, 'This conversation is not there any more.'), array_slice($run['refused'], 0, 3), 'another person\'s and one that is gone');
	pg_assert_true(!in_array($run['refused'][3], array('model:4'), true), 'a removed assistant takes no line');
	pg_assert_same('This assistant is not available.', $run['refused'][4]);
	pg_assert_same('This conversation is not there any more.', $run['off'][0], 'the talk of an assistant that is off is closed');
	pg_assert_same('This assistant is not switched on.', $run['off'][1]);
	pg_assert_same(1, count($run['off'][2]), 'and its part is told no more to the assistant it went on with');
}

function test_assistant_conversations_what_goes_on_is_told_as_it_was()
{
	$run = assistant_conversations_test_run(<<<'PHP'
$pdo->exec('UPDATE ws_channels SET era_continues = 2 WHERE id = 7');
$talk = ws_channel(7);
$whole = ws_talk_whole($five, $talk);
$turn = function ($id) { return array('id' => $id, 'at' => 100, 'place' => '', 'words' => 'Ask', 'answer' => 'Done', 'cards' => array(array('title' => 'update contact #3', 'state' => 'pending', 'rows' => array(), 'handle' => 'c12'))); };
$turns = ws_talk_turns_named(array($turn(5), $turn(15), $turn(60)), $whole);
$request = array('id' => 1, 'channel_id' => 7, 'requested_by' => 5, 'status' => 'running');
$asker = array('of_request' => true) + $five;
// The lines a request's tools are picked by, read where the real reader reads.
define('WS_AI_GROUPS_KEPT_LINES', 9);
function ws_talk_rows_words($rows, $key) { return array_column($rows, $key); }
$source = str_replace('ws_talk_lines(', 'lines_read(', (string) file_get_contents($pg_dir . '/includes/workspace/ai_request_asks.php'));
eval(apart(preg_match('/^function ws_ai_lines_before\(.*?^}/ms', $source, $found) ? $found[0] : ''));
function lines_read($asker, $channel, $where, $order, $limit) { return db_items('SELECT body text FROM ws_messages WHERE ' . ws_talk_lines_sql($channel) . $where . ' ORDER BY id ' . $order . ' LIMIT ' . $limit); }
$card = function ($channel, $message) use ($whole) { return ws_ai_card_in_talk(array('channel_id' => $channel, 'message_id' => $message, 'requested_by' => 5), $whole, 30); };
eval(apart(preg_match('/^function ws_ai_card_in_talk\(.*?^}/ms', (string) file_get_contents($pg_dir . '/includes/workspace/ai_cards.php'), $found) ? $found[0] : ''));
echo json_encode(array('before' => ws_ai_lines_before(array('message_id' => 61) + $request, $asker), 'sql' => array(ws_talk_lines_sql($talk), count(db_items('SELECT id FROM ws_messages WHERE ' . ws_talk_lines_sql($whole)))), 'whole' => array_map('ws_talk_turn_whole', $turns), 'line' => ws_talk_turn_line($turns[1]),
	'begins' => array(ws_talk_begins_told($talk), ws_talk_begins_told($whole)),
	'request' => array(count(ws_talk_whole($asker, $talk, $request)['parts']), isset(ws_talk_whole($asker, $talk)['parts']), isset(ws_talk_whole($asker, $talk, array('status' => 'answered') + $request)['parts']), isset(ws_talk_whole($asker, $talk, array('channel_id' => 30) + $request)['parts']), isset(ws_talk_whole($six, $talk)['parts'])),
	'cards' => array($card(7, 5), $card(8, 15), $card(7, 25), $card(7, 60)),
	'away' => array(ws_talk_message_put_away(array('id' => 5, 'channel_id' => 7), $whole), ws_talk_message_put_away(array('id' => 25, 'channel_id' => 7), $whole), ws_talk_message_put_away(array('id' => 5, 'channel_id' => 7), $talk)),
	'unmarked' => array_column(ws_talk_rows_unmarked(array(array('id' => 1, 'sender_kind' => 'user'), array('id' => 11, 'sender_kind' => 'system'), array('id' => 12, 'sender_kind' => 'app'), array('id' => 13, 'sender_kind' => 'system'), array('id' => 31, 'sender_kind' => 'system'), array('id' => 60, 'sender_kind' => 'user')), $whole), 'id'),
	'all' => array(count(ws_talk_parts_all(7)), count(ws_talk_parts_all(8)), count(ws_talk_parts_all(99)))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same("channel_id = '7' AND id > '30'", $run['sql'][0], 'a talk that goes on from nothing is read as before');
	pg_assert_same(5, $run['sql'][1], 'else the lines of every part');
	pg_assert_same(array('What is new?', 'Goes on', 'One'), $run['before'], 'the tools are picked by what the person wrote in every part');
	pg_assert_contains('Assistant: Done', $run['whole'][0]);
	pg_assert_contains('[card c12]', $run['whole'][0], 'its own card of before keeps its handle');
	pg_assert_contains('Assistant (Claude): Done', $run['whole'][1], 'another assistant\'s answer says whose it was');
	pg_assert_true(strpos($run['whole'][1] . $run['line'], 'c12') === false, 'and its card has no handle');
	pg_assert_contains('update contact #3', $run['whole'][1]);
	pg_assert_contains('[card c12]', $run['whole'][2]);
	pg_assert_contains('nothing before it is yours to read', $run['begins'][0]);
	pg_assert_contains('up to 20 are from before', $run['begins'][1]);
	pg_assert_contains('You have read no record', $run['begins'][1], 'a record named before was not read by this request');
	pg_assert_same(array(3, false, false, false, false), $run['request'], 'for the open request asked in this talk alone');
	pg_assert_same(array(true, false, false, true), $run['cards'], 'a card is read back of the same talk\'s part, not of another assistant\'s nor of a conversation that is not this one');
	pg_assert_same(array(false, true, true), $run['away'], 'so are its files');
	pg_assert_same(array(1, 12, 13, 60), $run['unmarked'], 'the line New conversation wrote between two parts is told nowhere');
	pg_assert_same(array(3, 1, 0), $run['all']);
}
