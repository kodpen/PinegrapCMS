<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the votes of an anonymous poll
 * (includes/workspace/poll_anonymous.php): once the poll takes no more votes
 * no vote names its voter, the counts stay, and the words of the "Other" row
 * are shown without a name, only those typed under the sentence that says so.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_anonymous.php');

// Runs $scenario in a process of its own on an SQLite database. Channel 3
// holds anonymous poll 1 (several answers; options 11, 12 and 13 "Other") and
// named poll 2 (options 21, 22 "Other"), both open. People 4 to 7 and guests
// 4 and 5 may vote. $map(poll, account, guest) is the poll as that reader
// sees it.
function workspace_poll_anonymous_test_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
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
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_can_manage_channel($viewer, $channel) { return false; }
function ws_channel($id) { return array('id' => $id, 'kind' => 'public', 'era_floor' => 0, 'created_by' => 4, 'owner_user_id' => 4); }
function pg_short_time_text($time) { return ''; }
function ws_time_label($time) { return ''; }
function ws_message($id) { return db_item('SELECT * FROM ws_messages WHERE id = ' . (int) $id); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, era_floor INT DEFAULT 0);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 4, body TEXT DEFAULT 'Q', deleted_at INT DEFAULT 0);
CREATE TABLE ws_polls (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, multiple INT DEFAULT 0, anonymous INT DEFAULT 0, agent_question INT DEFAULT 0, closed_at INT DEFAULT 0, closes_at INT DEFAULT 0, withdrawn_at INT DEFAULT 0, withdrawn_by INT DEFAULT 0, again_of INT DEFAULT 0, created_by INT DEFAULT 4, result_message_id INT DEFAULT 0);
CREATE TABLE ws_poll_options (id INTEGER PRIMARY KEY, poll_id INT, label TEXT, sort INT, description TEXT DEFAULT '', file_id INT DEFAULT 0, links TEXT DEFAULT '', recommended INT DEFAULT 0, other INT DEFAULT 0);
CREATE TABLE ws_poll_votes (poll_id INT, option_id INT, user_id INT, guest_id INT DEFAULT 0, created_at INT, other_text TEXT DEFAULT '', PRIMARY KEY (poll_id, option_id, user_id, guest_id));
CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT);
INSERT INTO ws_channels VALUES (3, 0);
INSERT INTO ws_messages (id, channel_id) VALUES (101, 3), (102, 3), (103, 3);
INSERT INTO ws_polls (id, channel_id, message_id, multiple, anonymous) VALUES (1, 3, 101, 1, 1), (2, 3, 102, 0, 0);
INSERT INTO ws_poll_options (id, poll_id, label, sort, other) VALUES (11, 1, 'A', 1, 0), (12, 1, 'B', 2, 0), (13, 1, 'Other', 3, 1), (21, 2, 'A', 1, 0), (22, 2, 'Other', 2, 1);");
foreach (array('poll_parts', 'poll_anonymous', 'poll_vote_write', 'poll_again', 'agent_question', 'interact') as $file) {
	$source = str_replace(array('mysqli_affected_rows(db::$con)', "dirname(__FILE__)"), array('affected()', "'" . $pg_dir . "/includes/workspace'"), (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'));
	// The module's own requires are already loaded here.
	eval(preg_replace('/^\s*require_once\(.*poll_vote_write\.php.*$/m', '', substr($source, 5)));
}
$map = function ($poll_id, $user_id, $guest_id = 0) {
	$message_id = 100 + $poll_id;
	$polls = ws_polls_map(array($message_id), array('id' => $user_id, 'role' => 3, 'member' => true, 'guest_id' => $guest_id));
	return $polls[$message_id];
};
$counts = function ($poll) { return array($poll['voters'], array_column($poll['options'], 'count')); };
$votes = function ($poll_id = 1) { return db_items('SELECT option_id, user_id, guest_id, created_at, other_text FROM ws_poll_votes WHERE poll_id = ' . $poll_id . ' ORDER BY option_id, user_id, guest_id'); };

PHP;

	$result = pg_test_php_run($world . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

function test_ws_poll_anonymous_over()
{
	$open = array('anonymous' => 1, 'closed_at' => 0, 'closes_at' => 0, 'withdrawn_at' => 0);

	pg_assert_false(ws_poll_anonymous_over($open, false, 100), 'open');
	pg_assert_false(ws_poll_anonymous_over(array('closes_at' => 101) + $open, false, 100), 'its time is still to come');
	pg_assert_true(ws_poll_anonymous_over(array('closes_at' => 100) + $open, false, 100), 'past its time, closed by nothing yet');
	pg_assert_true(ws_poll_anonymous_over(array('closed_at' => 5) + $open, false, 100), 'closed');
	pg_assert_true(ws_poll_anonymous_over(array('withdrawn_at' => 5) + $open, false, 100), 'taken back is treated as closed');
	pg_assert_true(ws_poll_anonymous_over($open, true, 100), 'in an earlier version of the conversation');
	pg_assert_false(ws_poll_anonymous_over(array('anonymous' => 0, 'closed_at' => 5) + $open, false, 100), 'a named poll keeps its voters');
	pg_assert_false(ws_poll_anonymous_over(array('agent_question' => 1, 'closed_at' => 5) + $open, false, 100), 'an agent question keeps who answered');
}

function test_ws_poll_anonymous_numbers_one_a_voter()
{
	$votes = array(array('user_id' => 4, 'guest_id' => 0), array('user_id' => 4, 'guest_id' => 0), array('user_id' => 0, 'guest_id' => 4), array('user_id' => 5, 'guest_id' => 0));
	$numbers = ws_poll_anonymous_numbers($votes);

	pg_assert_same(3, count($numbers), 'several options are one voter; an account and a guest of the same id are two');
	pg_assert_same(3, count(array_unique($numbers)), 'no number twice');
	pg_assert_same(WS_POLL_NOBODY - 2, min($numbers));
	pg_assert_same(array(WS_POLL_NOBODY - 3), array_values(ws_poll_anonymous_numbers(array($votes[0], array('user_id' => WS_POLL_NOBODY, 'guest_id' => WS_POLL_NOBODY - 2)), WS_POLL_NOBODY - 2)), 'a second run goes on below the first and leaves its numbers');

	// The order of the numbers is not the order of the votes.
	$many = array_map(function ($id) {
		return array('user_id' => $id, 'guest_id' => 0);
	}, range(1, 60));
	pg_assert_true(array_keys(ws_poll_anonymous_numbers($many)) !== array_map(function ($id) {
		return $id . ':0';
	}, range(1, 60)), 'shuffled');
}

function test_ws_poll_words_shown_only_typed_after_the_moment()
{
	$vote = array('user_id' => 4, 'guest_id' => 0, 'created_at' => 100, 'other_text' => 'x');

	pg_assert_false(ws_poll_words_shown($vote, 100), 'typed at or before the moment');
	pg_assert_true(ws_poll_words_shown(array('created_at' => 101) + $vote, 100), 'typed after it');
	pg_assert_true(ws_poll_words_shown(array('guest_id' => 9, 'created_at' => 0) + $vote, 100), 'kept through a closing');
	pg_assert_false(ws_poll_words_shown(array('created_at' => 101) + $vote, 0), 'no moment kept: nothing is shown');
	pg_assert_same(101, ws_poll_vote_time(100, 100), 'a vote in the moment\'s own second counts as new');
	pg_assert_same(200, ws_poll_vote_time(200, 100));
}

function test_ws_poll_words_sort_is_one_order()
{
	$words = array('b', 'a', 'd', 'c', 'a');

	pg_assert_same(ws_poll_words_sort(1, $words), ws_poll_words_sort(1, array_reverse($words)), 'the same for every reader, whatever order they were read in');
	pg_assert_same(5, count(ws_poll_words_sort(1, $words)), 'the same words twice are listed twice');
}

function test_ws_poll_words_untold_refuses_a_form_without_the_sentence()
{
	pg_assert_same(lang('Your words are shown to everyone without your name. Reload the page to send them.'), ws_poll_words_untold(array('anonymous' => 1), 'x', false));
	pg_assert_same('', ws_poll_words_untold(array('anonymous' => 1), 'x', true));
	pg_assert_same('', ws_poll_words_untold(array('anonymous' => 1), ' ', false), 'no words');
	pg_assert_same('', ws_poll_words_untold(array('anonymous' => 0), 'x', false), 'a named poll');

	foreach (array('actions.php', 'guests.php') as $file) {
		pg_assert_contains("!empty(\$request['other_shown'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file);
	}
}

// The closing keeps the counts and nobody: asked of every account and guest.
function test_ws_poll_anonymous_closing_lets_the_voters_go()
{
	$run = workspace_poll_anonymous_test_run(<<<'PHP'
$out = array();
$out['saved'] = array(
	ws_poll_vote_write(1, 4, 0, array(11, 12, 13), 13, "From\nfour")['ok'],
	ws_poll_vote_write(1, 5, 0, array(11))['ok'],
	ws_poll_vote_write(1, 0, 4, array(12, 13), 13, 'From a guest')['ok']);
$before = $map(1, 4);
$out['open'] = array($before['voted'], $before['options'][2]['my_text'], $before['options'][2]['voters'], count($before['options'][2]['words']));
$out['open_other'] = $map(1, 5)['options'][2]['words'] === $before['options'][2]['words'];
$out['before'] = $counts($before);
db('UPDATE ws_polls SET closed_at = 50 WHERE id = 1');
// Closed, not replaced yet: it already reads as for nobody.
$out['gap'] = array($map(1, 4)['voted'], $map(1, 0, 4)['voted'], $counts($map(1, 4)));
$done = ws_poll_anonymise(1);
$out['done'] = array($done['done'], $done['voters'], $done['words']);
$out['after'] = $counts($map(1, 4));
$out['said'] = 0;
foreach (array_merge(range(0, 40), array(2147483645, 2147483646, 2147483647)) as $id) {
	foreach (array($map(1, $id), $map(1, 0, $id)) as $seen) {
		$out['said'] += ($seen['voted'] || in_array(true, array_column($seen['options'], 'mine'), true) || (implode('', array_column($seen['options'], 'my_text')) !== '')) ? 1 : 0;
	}
}
$people_asked = array();
$end = $map(1, 5);
$out['words'] = array($end['options'][2]['words'] === $before['options'][2]['words'], $end['options'][2]['voters'], $end['options'][0]['words']);
$out['asked'] = $people_asked;
$rows = $votes();
$out['kept'] = array(array_values(array_unique(array_map('intval', array_column($rows, 'user_id')))), array_sum(array_column($rows, 'created_at')), min(array_column($rows, 'guest_id')) > 2147483000);
$again = ws_poll_anonymise(1);
$out['again'] = array($again['voters'], $votes() === $rows);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, true, true), $run['saved']);
	pg_assert_same(array(true, "From\nfour", array(), 2), $run['open'], 'open: the voter has their own vote and words; both words listed, no voter');
	pg_assert_true($run['open_other'], 'another reader sees the same list');
	pg_assert_same(array(3, array(2, 2, 2)), $run['before']);
	pg_assert_same(array(false, false, $run['before']), $run['gap'], 'closed and not replaced yet');
	pg_assert_same(array(true, 3, 0), $run['done']);
	pg_assert_same($run['before'], $run['after'], 'the same counts and the same number of voters');
	pg_assert_same(0, $run['said'], 'no account and no guest is told they voted');
	pg_assert_same(array(true, array(), array()), $run['words'], 'the words stay, without a voter');
	pg_assert_same(array(), $run['asked'], 'no name is looked for');
	pg_assert_same(array(array(2147483647), 0, true), $run['kept'], 'no account, guest or time is kept');
	pg_assert_same(array(0, true), $run['again'], 'run again it changes nothing');
}

// A replacing cut in the middle goes on with the voters left.
function test_ws_poll_anonymous_goes_on_after_a_cut()
{
	$run = workspace_poll_anonymous_test_run(<<<'PHP'
db("INSERT INTO ws_poll_votes VALUES (1, 11, 2147483647, 2147483647, 0, ''), (1, 11, 5, 0, 7, ''), (1, 12, 5, 0, 7, ''), (1, 11, 0, 5, 8, '')");
$done = ws_poll_anonymise(1);
$GLOBALS['lock_held'] = true;
$held = ws_poll_anonymise(1)['done'];
echo json_encode(array($done['voters'], array_map('intval', db_values('SELECT DISTINCT guest_id FROM ws_poll_votes ORDER BY guest_id')), $held));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(2, array(2147483645, 2147483646, 2147483647), false), $run, 'the two left get the next numbers; under a vote\'s lock it waits for the job');
	}
}

// Between the update and the job: old words are not shown, new ones are and
// stay; a poll that closes then loses its old words at that moment.
function test_ws_poll_anonymous_words_of_before_the_sentence()
{
	$run = workspace_poll_anonymous_test_run(<<<'PHP'
$old = time() - 100;
db("INSERT INTO ws_poll_votes VALUES (1, 13, 5, 0, $old, 'old words'), (1, 13, 6, 0, " . time() . ", 'old in this second')");
$out = array('hidden' => null);
// The first vote after the update, before anything asked for the moment.
ws_poll_vote_write(1, 4, 0, array(13), 13, 'new words');
$at = array();
foreach ($asked as $i => $sql) {
	if ((strpos($sql, 'INTO config_text') !== false) && !isset($at['moment'])) { $at['moment'] = $i; }
	if (strpos($sql, 'INTO ws_poll_votes (') !== false) { $at['vote'] = $i; }
}
$out['order'] = $at['moment'] < $at['vote'];
$out['shown'] = $map(1, 7)['options'][2]['words'];
$out['named'] = strpos(json_encode($map(1, 7)), 'old words') !== false;
db('UPDATE ws_polls SET closed_at = ' . time() . ' WHERE id = 1');
$out['close'] = ws_poll_anonymise(1)['words'];
$out['after'] = $map(1, 7)['options'][2]['words'];
$out['left'] = db_values("SELECT other_text FROM ws_poll_votes WHERE other_text <> ''");
$out['count'] = $counts($map(1, 7));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true($run['order'], 'the moment is kept before the first new vote is written');
	pg_assert_same(array('new words'), $run['shown'], 'the new words alone, though typed in the moment\'s own second');
	pg_assert_false($run['named']);
	pg_assert_same(2, $run['close'], 'the closing empties the old ones');
	pg_assert_same(array('new words'), $run['after']);
	pg_assert_same(array('new words'), $run['left']);
	pg_assert_same(array(3, array(0, 0, 3)), $run['count'], 'the votes and their counts stay');
}

// The job: small portions, one line for all, silence afterwards.
function test_ws_poll_anonymous_sweep()
{
	$run = workspace_poll_anonymous_test_run(<<<'PHP'
$old = time() - 100;
db("INSERT INTO ws_poll_votes VALUES (1, 13, 5, 0, $old, 'open old'), (2, 22, 5, 0, $old, 'named'),
	(3, 31, 5, 0, $old, 'closed old'), (4, 41, 5, 0, $old, ''), (5, 51, 5, 0, $old, ''), (6, 61, 5, 0, $old, ''), (7, 71, 5, 0, $old, 'answer')");
db("INSERT INTO ws_messages (id, channel_id, deleted_at) VALUES (104, 3, 0), (105, 3, 0), (106, 3, 9), (107, 3, 0)");
db("INSERT INTO ws_polls (id, channel_id, message_id, anonymous, agent_question, closed_at, closes_at, withdrawn_at) VALUES
	(3, 3, 103, 1, 0, 5, 0, 0), (4, 3, 104, 1, 0, 0, 0, 5), (5, 3, 105, 1, 0, 0, 5, 0), (6, 3, 106, 1, 0, 0, 0, 0), (7, 3, 107, 1, 1, 5, 0, 0)");
$runs = array();
for ($i = 0; $i < 5; $i++) { $runs[] = ws_polls_anonymous_sweep(2); $lines[] = count($log); }
// New words typed meanwhile are left.
ws_poll_vote_write(1, 6, 0, array(13), 13, 'new');
ws_polls_anonymous_sweep(2);
echo json_encode(array('runs' => $runs, 'lines' => $lines, 'log' => $log,
	'voters' => db_values('SELECT poll_id FROM ws_poll_votes WHERE user_id = 5 ORDER BY poll_id'),
	'words' => db_values("SELECT other_text FROM ws_poll_votes WHERE other_text <> '' ORDER BY other_text")));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(2, $run['runs'][0]['polls'], 'no more than its portion');
	pg_assert_same(4, array_sum(array_column($run['runs'], 'polls')), 'closed, taken back, past its time, its question deleted');
	pg_assert_same(array(1, 2, 7), array_map('intval', $run['voters']), 'an open poll, a named one and an agent question keep their voters');
	pg_assert_same(array('answer', 'named', 'new'), $run['words'], 'old words go from open and closed anonymous polls alone');
	pg_assert_same(array('workspace anonymous polls: 4 closed polls no longer keep who voted, and the words of 2 earlier votes were removed'), $run['log'], 'one line for the whole round, without a name');
	pg_assert_same(1, end($run['lines']));
}

function test_ws_poll_named_is_unchanged()
{
	$run = workspace_poll_anonymous_test_run(<<<'PHP'
ws_poll_vote_write(2, 5, 0, array(22), 22, 'Mine');
db('UPDATE ws_polls SET closed_at = 5 WHERE id = 2');
$seen = $map(2, 5);
echo json_encode(array($seen['voted'], $seen['options'][1]['my_text'], $seen['options'][1]['voters'][0]['name'], $seen['options'][1]['voters'][0]['text'], $seen['options'][1]['words']));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(true, 'Mine', 'Person 5', 'Mine', array()), $run);
	}
}

// Every way a poll stops taking votes lets the voters go, after the count.
function test_ws_poll_anonymous_every_end_is_covered()
{
	$interact = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');
	$close = substr($interact, (int) strpos($interact, 'function ws_poll_close('));

	pg_assert_true(strpos($close, 'ws_poll_result_tally(') < strrpos(substr($close, 0, 6000), 'ws_poll_anonymise('), 'counted first');

	foreach (array('includes/workspace/poll_again.php', 'includes/workspace/eras.php') as $file) {
		pg_assert_contains('ws_poll_anonymise(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains('ws_polls_anonymous_sweep()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'));
}

// An agent question is never anonymous, whatever is sent.
function test_ws_agent_question_is_never_anonymous()
{
	pg_assert_true(empty(ws_agent_question_settings(array('multiple' => 1, 'anonymous' => 1, 'closes_at' => 9), true)['anonymous']));

	$interact = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');
	pg_assert_same(2, substr_count($interact, 'ws_agent_question_settings('), 'asked at the creation and at the change');
}

// A file that starts to read or write the votes says here how it treats a
// replaced voter: these count rows, read the reader's own account, read
// agent questions, delete, or ask ws_poll_vote_is_nobodys().
function test_ws_poll_votes_readers_are_known()
{
	$known = array('agent_question', 'agent_question_stack', 'conversation_timeline', 'interact', 'open_items', 'poll_anonymous', 'poll_picture', 'poll_vote_write', 'threads');
	$found = array();
	$files = array_merge((array) glob(PG_FUNCTIONS_DIR . '/*.php'), (array) glob(PG_FUNCTIONS_DIR . '/includes/*.php'), (array) glob(PG_FUNCTIONS_DIR . '/includes/{fn,workspace,api}/*.php', GLOB_BRACE));

	foreach ($files as $file) {
		if (preg_match('/(FROM|JOIN|INTO|UPDATE) ws_poll_votes\b/', (string) pg_test_read_source($file))) {
			$found[] = basename($file, '.php');
		}
	}

	sort($found);
	pg_assert_same($known, $found);
}
