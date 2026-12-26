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
function db($sql) { global $pdo, $queries; $queries[] = $sql; return $pdo->query($sql); }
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
foreach (array('access', 'eras', 'assistant_talk', 'assistant_talk_ask', 'assistant_talk_told', 'assistant_conversations') as $file) {
	$source = substr((string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), 5);
	// The switches of the site and of the person, as the scenario sets them.
	foreach (array('ws_ready', 'ws_talk_assistant_on', 'ws_talk_model_rows', 'ws_user_may_use_assistants') as $name) {
		$source = str_replace('function ' . $name . '(', 'function real_' . $name . '(', $source);
	}
	eval($source);
}
function ws_ready() { return true; }
function ws_talk_model_rows() { return array(); }
function ws_talk_assistant_on($assistant) { return ($assistant === 'claude') || (($assistant === 'ai') && $GLOBALS['ai_on']); }
function ws_user_may_use_assistants($user) { return !in_array((int) $user, $GLOBALS['barred'] ?? array(), true); }
$more = $linked ? ', continues_id INT DEFAULT 0, pinned_at INT DEFAULT 0' : '';
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, kind TEXT, assistant TEXT, created_by INT, era_floor INT DEFAULT 0" . ($linked ? ', era_continues INT DEFAULT 0' : '') . ");
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
CREATE TABLE ws_channel_eras (id INTEGER PRIMARY KEY, channel_id INT, number INT DEFAULT 1, title TEXT DEFAULT '', first_message_id INT, last_message_id INT, message_count INT DEFAULT 2, started_at INT DEFAULT 100, ended_at INT DEFAULT 200" . $more . ");
CREATE TABLE ws_agents (id INTEGER PRIMARY KEY, name TEXT, handle TEXT, kind TEXT);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 5, body TEXT DEFAULT '', file_name TEXT DEFAULT '', asked_place TEXT DEFAULT '', created_at INT DEFAULT 100, deleted_at INT DEFAULT 0);
INSERT INTO ws_channels (id, kind, assistant, created_by, era_floor) VALUES (7, 'assistant', 'ai', 5, 30), (8, 'assistant', 'claude', 5, 20), (9, 'assistant', 'model:4', 5, 40), (17, 'assistant', 'ai', 6, 50), (30, 'public', '', 5, 0);
INSERT INTO ws_channel_members VALUES (7, 5), (8, 5), (9, 5), (17, 6), (30, 5), (30, 6);
INSERT INTO ws_agents VALUES (4, 'Writer', 'writer', 'model');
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
	pg_assert_same('What is new?', $run['one']);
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
	pg_assert_same('pinned-11', $pages[0][1]);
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
echo json_encode(array('plain' => $name("Hello\r\n\r\n<@user:6>,\tship <#order:12>"), 'long' => $name(str_repeat('ğü日🙂', 40)), 'full' => $name(str_repeat('ş', 80)), 'file' => $name('', 'Fatura.pdf'), 'none' => ws_conversation_name_now($five, array('id' => 8))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Hello @Zoë, ship Order 1042', $run['plain']);
	pg_assert_same(str_repeat('ğü日🙂', 19) . 'ğü日…', $run['long'], '80 characters, none cut in two');
	pg_assert_same(str_repeat('ş', 80), $run['full']);
	pg_assert_same('Fatura.pdf', $run['file']);
	pg_assert_same('', $run['none']);
}

function test_assistant_conversations_are_read_before_the_step_ran()
{
	$run = assistant_conversations_test_run(<<<'PHP'
echo json_encode(array('list' => shown(ws_conversations($five)), 'next' => shown(ws_conversations($five, 'kept-3'))[1], 'parts' => spans(ws_conversation_parts($five, '2')), 'now' => spans(ws_conversation_parts($five, 'now-7'))));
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
