<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opening a Workspace channel, the unread counts, "has more", the plan board
 * and the Team settings read in lists what they asked one at a time: each
 * list answers for every person and channel what the single read answers, and
 * the query count does not grow with them. The functions themselves run, on
 * an SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $body in a process of its own beside the named product functions.
 *
 * @param array  $functions file under pinegrap/ => names of its functions
 * @param string $body      fills $out
 * @return array|null null without SQLite
 */
function workspace_channel_open_reads_test_run($functions, $body)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach ($functions as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	$world = <<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$asked = 0;
function db_items($sql) { $GLOBALS['asked']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_schema_has($table, $column = '') { return true; }
function add($table, $rows)
{
	foreach ($rows as $row) {
		$GLOBALS['pdo']->exec('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_map(array($GLOBALS['pdo'], 'quote'), array_map('strval', $row))) . ')');
	}
}
$out = array();

PHP;

	$world .= 'require_once(' . var_export(__DIR__ . '/helpers/contact_since_none.php', true) . ");\n";
	$result = pg_test_php_run($world . $sources . $body . "\n" . 'echo json_encode($out);');

	if (isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the functions run');
		return null;
	}

	return $result;
}

// Whoever reads: the ids alone are those of the list, no message counted.
function test_workspace_channel_open_reads_ids_are_those_of_the_list()
{
	$got = workspace_channel_open_reads_test_run(array('includes/workspace/channels.php' => array('ws_channel_ids_for', 'ws_channels_for', 'ws_unread_capped_sql')), <<<'PHP'
define('WS_UNREAD_CAPPED_CHUNK', 50);
function ws_channel_order_ready() { return true; }
function ws_file_group_counted_sql($alias = '') { return ''; }
function ws_unread_hidden_sql($id, $alias = '') { return ''; }
function ws_channel_brief($row, $unread, $mentions) { return array('id' => (int) $row['id'], 'unread' => $unread); }
$pdo->exec('CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, name TEXT, kind TEXT, archived_at INTEGER)');
$pdo->exec('CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, last_read_id INTEGER, notify TEXT, role TEXT, sort INTEGER, pinned INTEGER)');
$pdo->exec('CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER, sender_kind TEXT, sender_id INTEGER, deleted_at INTEGER)');
$pdo->exec('CREATE TABLE ws_inbox (user_id INTEGER, read_at INTEGER, kind TEXT, channel_id INTEGER)');
$id = 0;
// Every kind, open and archived, with nobody, with 1, with 2 and with both.
foreach (array('public', 'private', 'guest', 'thread', 'mailbox', 'direct', 'assistant') as $kind) {
	foreach (array(0, 9) as $archived) {
		foreach (array(array(), array(1), array(2), array(1, 2)) as $people) {
			add('ws_channels', array(array(++$id, 'c' . $id, $kind, $archived)));
			foreach ($people as $person) { add('ws_channel_members', array(array($id, $person, 0, 'all', 'member', 0, 0))); }
		}
	}
}
// 130 lines in the public channel both are in.
for ($n = 1; $n <= 130; $n++) { add('ws_messages', array(array($n, 4, 'user', 9, 0))); }
foreach (array(array('id' => 1, 'member' => true), array('id' => 2, 'member' => true), array('id' => 3, 'member' => true), array('id' => 1, 'member' => false)) as $viewer) {
	$asked = 0;
	$ids = ws_channel_ids_for($viewer);
	$reads = $asked;
	$whole = ws_channels_for($viewer);
	$capped = ws_channels_for($viewer, false, 100);
	$listed = array_column($whole, 'id');
	sort($ids);
	sort($listed);
	$out[] = array('ids' => $ids, 'listed' => $listed, 'reads' => $reads,
		'whole' => array_filter(array_column($whole, 'unread', 'id')), 'capped' => array_filter(array_column($capped, 'unread', 'id')));
}
PHP
	);

	if ($got === null) {
		return;
	}

	foreach ($got as $reader => $answer) {
		pg_assert_same($answer['listed'], $answer['ids'], 'reader ' . $reader);
		pg_assert_same(($reader === 3) ? 0 : 1, $answer['reads'], 'one query, none for a person outside the team');
	}

	pg_assert_same(array(array(1, 2, 3, 4, 10, 12, 18, 20), array(1, 2, 3, 4), array()), array($got[0]['ids'], $got[2]['ids'], $got[3]['ids']), 'the private ones only to who is in them');
	pg_assert_same(array(array(4 => 130), array(4 => 100)), array($got[0]['whole'], $got[0]['capped']), 'whole without a cap, stopped with one');
}

// "Earlier messages are there" as counting them all said it.
function test_workspace_channel_open_reads_has_older()
{
	$got = workspace_channel_open_reads_test_run(array('includes/workspace/messages.php' => array('ws_messages_has_older')), <<<'PHP'
function ws_channel_floor($id) { return ($id === 2) ? 15 : 0; }
$pdo->exec('CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER)');
for ($n = 1; $n <= 20; $n++) { add('ws_messages', array(array($n, ($n % 2) ? 1 : 2))); }
foreach (array(1, 2, 3) as $channel) {
	foreach (array(0, 1, 2, 3, 4, 14, 15, 16, 17, 18, 20, 99) as $first) {
		$count = db_value("SELECT COUNT(*) FROM ws_messages WHERE channel_id = '" . $channel . "' AND id < '" . $first . "' AND id > '" . ws_channel_floor($channel) . "'");
		$out[$channel . ' before ' . $first] = array($count > 0, ws_messages_has_older($channel, $first));
	}
}
PHP
	);

	foreach ((array) $got as $asked => $answer) {
		pg_assert_same($answer[0], $answer[1], $asked);
	}

	pg_assert_false(is_array($got) && $got['2 before 16'][1], 'not before the version of the conversation there is now');
	pg_assert_contains('ws_messages_has_older(', pg_test_function_source('ws_handle_action'));
	pg_assert_false(strpos(pg_test_function_source('ws_handle_action'), "AND id < '\" . (int) \$rows[0]['id']"), 'no page counts all that is older');
}

// The days and the departments of a list of people, as one at a time.
function test_workspace_channel_open_reads_people_by_list()
{
	$functions = array('includes/workspace/people.php' => array('ws_user_department_ids', 'ws_users_department_ids', 'ws_capacity', 'ws_capacities_ahead', 'ws_capacities_kept', 'ws_capacity_of'));
	$world = <<<'PHP'
define('WS_DAY_MINUTES', 480);
define('WS_WORKDAYS', 31);
$pdo->exec('CREATE TABLE ws_profiles (user_id INTEGER PRIMARY KEY, day_minutes INTEGER, workdays INTEGER)');
$pdo->exec('CREATE TABLE ws_department_members (department_id INTEGER, user_id INTEGER, is_primary INTEGER)');
// 5 has no profile; 6's bits are out of the week.
add('ws_profiles', array(array(1, 0, 0), array(2, 300, 15), array(3, 9000, 127), array(4, 60, 64), array(6, 10, 128)));
add('ws_department_members', array(array(9, 1, 0), array(4, 1, 1), array(2, 1, 0), array(3, 2, 0), array(8, 6, 1)));
$people = array(1, 2, 3, 4, 5, 6);
PHP;

	$single = workspace_channel_open_reads_test_run($functions, $world . '
foreach ($people as $id) { $out[] = array(ws_capacity($id), ws_user_department_ids($id)); }');
	$listed = workspace_channel_open_reads_test_run($functions, $world . '
ws_capacities_ahead(array(1, 2, 2, 3, "4", 5, 6));
$departments = ws_users_department_ids($people);
ws_capacities_ahead($people);
ws_capacities_ahead(array());
foreach ($people as $id) { $out["people"][] = array(ws_capacity($id), $departments[$id]); }
$out["reads"] = $asked;
$out["none"] = ws_users_department_ids(array());');

	if (($single === null) || ($listed === null)) {
		return;
	}

	pg_assert_same($single, $listed['people']);
	pg_assert_same(array('day_minutes' => 480, 'workdays' => 31), $listed['people'][4][0], 'the site\'s own for a person without a profile');
	pg_assert_same(array(4, 2, 9), $listed['people'][0][1], 'the primary one first');
	pg_assert_same(2, $listed['reads'], 'one query each, nothing read twice');
	pg_assert_same(array(), $listed['none']);
}

// Who the Team settings mark as taken out, in one query for all.
function test_workspace_channel_open_reads_candidates_taken_out()
{
	$got = workspace_channel_open_reads_test_run(array('includes/workspace/team_settings.php' => array('ws_settings_candidates')), <<<'PHP'
function ws_people_select() { return 'SELECT u.user_id AS id FROM user u LEFT JOIN contacts c ON c.id = u.user_id'; }
function ws_settings_candidates_condition() { return 'u.user_id <> 7'; }
function ws_person_brief($row) { return array('id' => (int) $row['id']); }
$pdo->exec('CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_username TEXT)');
$pdo->exec('CREATE TABLE contacts (id INTEGER, first_name TEXT, last_name TEXT)');
$pdo->exec('CREATE TABLE ws_profiles (user_id INTEGER PRIMARY KEY, excluded INTEGER)');
for ($n = 1; $n <= 8; $n++) { add('user', array(array($n, 'u' . $n))); }
// 5 has no profile; 7 is no candidate and stays none.
add('ws_profiles', array(array(1, 0), array(2, 1), array(3, 0), array(4, 1), array(6, 0), array(7, 1), array(8, 0)));
$out['people'] = array_column(ws_settings_candidates(), 'excluded', 'id');
$out['reads'] = $asked;
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1 => false, 2 => true, 3 => false, 4 => true, 5 => false, 6 => false, 8 => false), $got['people']);
	pg_assert_same(2, $got['reads'], 'the people and who is taken out');
}

// Who a page's messages mention outside their channel: the list read for all
// of them says what each person's own membership says.
function test_workspace_channel_open_reads_mentions_outside()
{
	$got = workspace_channel_open_reads_test_run(array(
		'includes/workspace/messages.php' => array('ws_message_mentions_inside', 'ws_message_mentions_outside'),
	), <<<'PHP'
function ws_channel($id) { return ((int) $id === 9) ? false : array('id' => (int) $id, 'archived_at' => ((int) $id === 3) ? 5 : 0); }
function ws_channel_can_invite($viewer, $channel) { return $channel['id'] !== 4; }
function ws_channel_membership($channel_id, $user_id) { return db_item("SELECT * FROM ws_channel_members WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $user_id . "'"); }
function ws_is_team_member($id) { return ($id > 0) && ($id !== 13); }
function ws_tokens($body) { preg_match_all('/<@(\w+):(\d+)>/', $body, $all, PREG_SET_ORDER); return array_map(function ($one) { return array('type' => $one[1], 'id' => $one[2]); }, $all); }
$pdo->exec('CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER)');
add('ws_channel_members', array(array(1, 10), array(2, 11), array(1, 1), array(4, 10)));
$messages = array();
foreach (array(1, 2, 3, 4, 9) as $channel) {
	foreach (array('<@user:10> <@user:11>', '<@user:12> <@user:12> <@user:1>', '<@user:13> <@app:12> <@user:0>', 'nobody') as $body) {
		$messages[] = array('channel_id' => (string) $channel, 'body' => $body);
	}
}
$asked = 0;
$inside = ws_message_mentions_inside($messages);
foreach ($messages as $message) { $out['listed'][] = ws_message_mentions_outside(array('id' => 1), $message, $inside); }
$out['reads'] = $asked;
foreach ($messages as $message) { $out['single'][] = ws_message_mentions_outside(array('id' => 1), $message); }
$asked = 0;
$out['none'] = array(ws_message_mentions_inside(array()), ws_message_mentions_inside(array(array('channel_id' => 1, 'body' => 'nobody'))), $asked);
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same($got['single'], $got['listed']);
	pg_assert_same(array(array(11), array(12), array()), array_slice($got['listed'], 0, 3), 'who is in the channel is not offered');
	pg_assert_same(array(10), $got['listed'][4], 'a membership counts in its own channel only');
	pg_assert_same(1, $got['reads'], 'one query for the page');
	pg_assert_same(array(array(), array(), 0), $got['none'], 'nothing asked when nobody is mentioned');
}

// The recap from the rows the greeting counted is the recap it reads itself.
function test_workspace_channel_open_reads_recap_from_the_counted_rows()
{
	$got = workspace_channel_open_reads_test_run(array(
		'includes/workspace/briefing.php' => array('ws_channel_new_since', 'ws_recap_channel', 'ws_recap_most_from'),
	), <<<'PHP'
define('WS_RECAP_LOOKBACK', 7);
function ws_channel_floor($id) { return ($id === 2) ? 30 : 0; }
function ws_file_group_counted_sql($alias = '') { return ' AND (file_group = 0 OR file_group = id)'; }
function ws_unread_hidden_sql($id, $alias = '') { return ' AND id <> 7'; }
function ws_guest_sender($id) { return array('name' => 'guest ' . $id); }
function ws_person_name($id) { return 'person ' . $id; }
function ws_marks_kind_ready() { return false; }
function ws_task_live_sql($alias = '') { return '1 = 1'; }
$pdo->exec('CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER, kind TEXT, sender_kind TEXT, sender_id INTEGER, deleted_at INTEGER, file_group INTEGER, created_at INTEGER, marked_at INTEGER, marked_by INTEGER)');
$pdo->exec('CREATE TABLE ws_tasks (id INTEGER, channel_id INTEGER, status TEXT, completed_at INTEGER, completed_by INTEGER)');
$pdo->exec('CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_at INTEGER, assigned_by INTEGER)');
$senders = array(array('user', 4), array('user', 1), array('guest', 5), array('app', 4), array('system', 0), array('user', 4), array('mail', 0), array('user', 6), array('user', 4), array('guest', 8));
for ($n = 1; $n <= 80; $n++) {
	$sender = $senders[$n % 10];
	add('ws_messages', array(array($n, ($n > 40) ? 2 : 1, ($n % 17) ? 'text' : 'system', $sender[0], $sender[1], ($n % 13) ? 0 : 5, ($n % 11) ? 0 : $n - 1, 1000 + $n, 0, 0)));
}
$time = time();
foreach (array(1, 2, 3) as $channel) {
	foreach (array(0, 5, 29, 30, 31, 39, 60, 80) as $since) {
		$new = ws_channel_new_since(1, $channel, $since);
		$viewer = array('id' => 1);
		$asked = 0;
		$own = ws_recap_channel($viewer, array('id' => $channel), $since);
		$own_reads = $asked;
		$asked = 0;
		$given = ws_recap_channel($viewer, array('id' => $channel), $since, $new['rows']);
		unset($own['since'], $given['since']);
		$out[$channel . ' since ' . $since] = array($own, $given, $own_reads - $asked);
	}
}
PHP
	);

	if ($got === null) {
		return;
	}

	foreach ($got as $asked => $answer) {
		pg_assert_same($answer[0], $answer[1], $asked);
		// Below the start of the conversation there is now the counted rows
		// hold more than was missed: read again.
		pg_assert_same((($asked[0] === '2') && ((int) substr($asked, 8) < 30)) ? 0 : 1, $answer[2], $asked . ': one read less');
	}

	pg_assert_true($got['1 since 0'][1]['messages'] > 0, 'something was missed');
	pg_assert_contains('$last_read, $new[\'rows\'])', pg_test_function_source('ws_channel_briefing'));
}

// The recap mail counts a person's channels and who wrote in them in one read:
// the numbers are those of the list and of each channel read on its own.
function test_workspace_channel_open_reads_recap_mail_counts_once()
{
	$got = workspace_channel_open_reads_test_run(array(
		'includes/workspace/channels.php' => array('ws_channels_for', 'ws_unread_capped_sql'),
		'includes/workspace/briefing.php' => array('ws_recap_channel', 'ws_recap_most_from', 'ws_recap_unread', 'ws_recap_person'),
	), <<<'PHP'
define('WS_RECAP_LOOKBACK', 7);
define('WS_RECAP_MAIL_CHANNELS', 4);
define('WS_UNREAD_CAPPED_CHUNK', 50);
function ws_channel_order_ready() { return false; }
function ws_channel_brief($row, $unread, $mentions) { return array('id' => (int) $row['id'], 'joined' => !empty($row['my_member']), 'unread' => (int) $unread, 'notify' => $row['my_notify']); }
function ws_channel($id) { return array('id' => (int) $id); }
function ws_channel_membership($channel_id, $user_id) { return db_item("SELECT * FROM ws_channel_members WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $user_id . "'"); }
function ws_channel_floor($id) { return ($id === 2) ? 60 : 0; }
function ws_file_group_counted_sql($alias = '') { $a = $alias ? $alias . '.' : ''; return ' AND (' . $a . 'file_group = 0 OR ' . $a . 'file_group = ' . $a . 'id)'; }
function ws_unread_hidden_sql($id, $alias = '') { return ' AND ' . ($alias ? $alias . '.' : '') . 'id <> 7'; }
function ws_guest_sender($id) { return array('name' => 'guest ' . $id); }
function ws_person_name($id) { return 'person ' . $id; }
function ws_marks_kind_ready() { return false; }
function ws_task_live_sql($alias = '') { return '1 = 1'; }
function ws_task_news_from_sql($me) { return 'FROM ws_inbox i INNER JOIN ws_tasks t ON t.id = i.task_id WHERE 1 = 0'; }
$pdo->exec('CREATE TABLE ws_channels (id INTEGER, name TEXT, kind TEXT, archived_at INTEGER)');
$pdo->exec('CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, last_read_id INTEGER, notify TEXT, role TEXT)');
$pdo->exec('CREATE TABLE ws_inbox (user_id INTEGER, channel_id INTEGER, task_id INTEGER, kind TEXT, read_at INTEGER)');
$pdo->exec('CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER, kind TEXT, sender_kind TEXT, sender_id INTEGER, deleted_at INTEGER, file_group INTEGER, created_at INTEGER, marked_at INTEGER, marked_by INTEGER)');
$pdo->exec('CREATE TABLE ws_tasks (id INTEGER, channel_id INTEGER, status TEXT, completed_at INTEGER, completed_by INTEGER)');
$pdo->exec('CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_at INTEGER, assigned_by INTEGER)');
// 1 to 7: 5 notifies about nothing, 6 is not joined, 7 holds only a line of
// the kind 'system' that a person sent, 8 is private and somebody else's.
foreach (array(1, 2, 3, 4, 5, 6, 7, 8) as $id) {
	add('ws_channels', array(array($id, 'c' . (9 - $id), ($id === 8) ? 'private' : 'public', 0)));
	if (!in_array($id, array(6, 8), true)) { add('ws_channel_members', array(array($id, 1, ($id === 2) ? 5 : $id * 3, ($id === 5) ? 'none' : 'all', 'member'))); }
	add('ws_channel_members', array(array($id, 4, 0, 'all', 'member')));
}
$senders = array(array('user', 4), array('user', 1), array('guest', 5), array('app', 4), array('system', 0), array('user', 4), array('mail', 0), array('user', 6), array('user', 4), array('guest', 8), array('user', 9));
for ($n = 1; $n <= 400; $n++) {
	$sender = $senders[$n % 11];
	$channel = array(1, 2, 3, 4, 5, 6, 8)[$n % 7];
	add('ws_messages', array(array($n, $channel, ($n % 17) ? 'text' : 'system', $sender[0], $sender[1], ($n % 13) ? 0 : 5, ($n % 19) ? 0 : $n - 1, 1000 + $n, 0, 0)));
}
add('ws_messages', array(array(401, 7, 'system', 'user', 4, 0, 0, 1401, 0, 0)));
foreach (array(1, 4, 9) as $me) {
	foreach (array(0, 2, 5, 8) as $only) {
		$viewer = array('id' => $me, 'member' => true);
		$expected = array();
		$unread = array();
		foreach (ws_channels_for($viewer) as $brief) {
			if ($brief['joined'] && ($brief['unread'] > 0) && ($brief['notify'] !== 'none') && (!$only || ($brief['id'] === $only))) { $unread[$brief['id']] = $brief['unread']; }
		}
		arsort($unread);
		foreach (array_slice($unread, 0, WS_RECAP_MAIL_CHANNELS, true) as $id => $count) {
			$facts = ws_recap_channel($viewer, array('id' => $id), (int) ws_channel_membership($id, $me)['last_read_id']);
			unset($facts['since']);
			$expected[] = array($id, $count, $facts);
		}
		$found = array();
		foreach (ws_recap_person($viewer, $only)['channels'] as $one) {
			unset($one['facts']['since']);
			$found[] = array($one['channel']['id'], $one['unread'], $one['facts']);
		}
		$out['person ' . $me . ', channel ' . $only] = array($expected, $found);
	}
}
PHP
	);

	if ($got === null) {
		return;
	}

	foreach ($got as $asked => $answer) {
		pg_assert_same($answer[0], $answer[1], $asked);
	}

	pg_assert_same(4, count($got['person 1, channel 0'][1]), 'the busiest channels');
	pg_assert_same(array(), $got['person 1, channel 5'][1], 'a channel that notifies about nothing');
	pg_assert_same(array(), $got['person 1, channel 8'][1], 'a private channel of others');
	pg_assert_same(array(), $got['person 9, channel 0'][1], 'somebody in no channel');
	pg_assert_contains("\$counted[\$id]['rows'])", pg_test_function_source('ws_recap_person'));
}

// How many people talk in the channel is said in the welcome alone, and read
// for it alone: every other opening asks one query less.
function test_workspace_channel_open_reads_people_counted_for_the_welcome()
{
	$source = pg_test_function_source('ws_channel_briefing');
	$count = 'SELECT COUNT(*) FROM ws_channel_members';

	pg_assert_same(1, substr_count($source, $count), 'counted in one place');

	$welcome = strpos($source, 'if ($first_visit) {');

	pg_assert_true(($welcome !== false) && (strpos($source, $count) > $welcome), 'inside the welcome');
	pg_assert_true(strpos($source, $count) < strpos($source, 'Welcome to {var:1}'), 'before the words that say it');
}

// The settings texts a channel needs, read together; one read stays read.
function test_workspace_channel_open_reads_settings_texts_together()
{
	$got = workspace_channel_open_reads_test_run(array(
		'includes/fn/config_text.php' => array('pg_config_text_name_valid', 'pg_config_text', 'pg_config_texts_kept', 'pg_config_text_ahead'),
	), <<<'PHP'
$pdo->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');
add('config_text', array(array('one', '1'), array('two', "it's"), array('four', '4')));
$out['first'] = pg_config_text('four');
$pdo->exec("UPDATE config_text SET value = '5' WHERE name = 'four'");
$asked = 0;
pg_config_text_ahead(array('one', 'two', 'three', 'four', "bad' name"));
$out['texts'] = array(pg_config_text('one'), pg_config_text('two'), pg_config_text('three'), pg_config_text('four'), pg_config_text("bad' name"));
pg_config_text_ahead(array('one', 'three'));
pg_config_text_ahead(array());
$out['reads'] = $asked;
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('first' => '4', 'texts' => array('1', "it's", '', '4', ''), 'reads' => 1), $got, 'one query, a missing one remembered as empty');
}
