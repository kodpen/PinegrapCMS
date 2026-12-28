<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Use by person" in Site Settings > Assistants and agents
 * (workspace/assistant-use-by-person.md): who may read it, the period's
 * bounds, the query, the total, the share rounded to 100, a person who left
 * the team, and an answer that carries nothing but figures, names and
 * times.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');

// A person's brief as ws_people() gives it.
function assistant_use_test_person($id, $name, $gone = false)
{
	return array('id' => $id, 'name' => $name, 'username' => strtolower($name), 'role' => 2, 'title' => 'Sales', 'avatar' => '/a/' . $id . '.png', 'presence' => 'online') + ($gone ? array('gone' => true) : array());
}

function test_assistant_use_gate()
{
	pg_assert_true(ws_assistant_use_may(array('id' => 1, 'role' => 0)), 'an Administrator');
	pg_assert_true(ws_assistant_use_may(array('id' => 1, 'role' => '0')), 'the role as a string');
	pg_assert_false(ws_assistant_use_may(array('id' => 2, 'role' => 1)), 'a Designer refused');
	pg_assert_false(ws_assistant_use_may(array('id' => 3, 'role' => 2)), 'a Manager refused');
	pg_assert_false(ws_assistant_use_may(array('id' => 4, 'role' => 3)), 'a user refused');
	pg_assert_false(ws_assistant_use_may(array('id' => 5)), 'no role is no Administrator');
	pg_assert_false(ws_assistant_use_may(array('id' => 5, 'role' => null)), 'a null role is no Administrator');
	pg_assert_false(ws_assistant_use_may(array('id' => 0, 'role' => 0)), 'nobody signed in');
	pg_assert_false(ws_assistant_use_may(null), 'no viewer');

	// The action asks the same gate, after the token.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/assistant_use.php');
	pg_assert_contains('validate_token()', $source, 'the token');
	pg_assert_contains('ws_assistant_use_may(', $source, 'the gate');
	pg_assert_true(strpos($source, 'validate_token()') < strpos($source, 'ws_assistant_use_may('), 'the token first');
}

function test_assistant_use_period_bounds()
{
	// 2026-12-15 14:30 in the process's zone.
	$now = mktime(14, 30, 0, 12, 15, 2026);

	pg_assert_same(array('period' => '7d', 'from' => $now - 7 * 86400, 'to' => $now), ws_assistant_use_bounds('7d', $now), 'last 7 days');
	pg_assert_same(array('period' => '30d', 'from' => $now - 30 * 86400, 'to' => $now), ws_assistant_use_bounds('30d', $now), 'last 30 days');
	pg_assert_same(array('period' => 'month', 'from' => mktime(0, 0, 0, 12, 1, 2026), 'to' => $now), ws_assistant_use_bounds('month', $now), 'this month from its first midnight');
	pg_assert_same('30d', ws_assistant_use_bounds('year', $now)['period'], 'an unknown period is 30 days');
	pg_assert_same('30d', ws_assistant_use_bounds(array('7d'), $now)['period'], 'not a string');
	pg_assert_same(array('7d', '30d', 'month'), array_keys(ws_assistant_use_periods()), 'the segment\'s order');
}

function test_assistant_use_query()
{
	$sql = ws_assistant_use_sql(1000, 2000, true);

	pg_assert_contains('FROM ws_ai_requests r USE INDEX (idx_status)', $sql, 'bounded on the status index');
	pg_assert_contains('created_at >= 1000', $sql, 'the period\'s start');
	pg_assert_contains('created_at <= 2000', $sql, 'the period\'s end');
	pg_assert_contains('GROUP BY r.requested_by', ws_assistant_use_sql(1000, 2000, false), 'one row a person');
	pg_assert_contains('requested_by > 0', $sql, 'a person asked it');
	pg_assert_contains('assist_job_id = 0', $sql, 'a flow\'s job is no person\'s');
	pg_assert_contains("status IN ('queued', 'sent', 'running', 'answered', 'failed', 'cancelled')", $sql, 'every status, so the status index bounds the period');
	pg_assert_contains('SUM(r.tokens_in + r.tokens_out)', $sql, 'tokens in and out');
	pg_assert_same(false, strpos(ws_assistant_use_sql(1000, 2000, false), 'assist_job_id'), 'before the jobs\' column');
	pg_assert_contains('0 AS cached', $sql, 'before the cached column, none read from the cache');
	pg_assert_contains('SUM(r.tokens_cached) AS cached', ws_assistant_use_sql(1000, 2000, true, true), 'what the provider read from its cache');

	// Never a line, a question's words or a place.
	foreach (array('note_text', 'note_reply', 'ai_state', 'channel_id', 'page_id', 'r.node_id', 'design_base', 'error') as $column) {
		pg_assert_same(false, strpos(ws_assistant_use_sql(1000, 2000, true, true, true), $column), 'no ' . $column);
	}

	// The message is only looked at, for what no person asked.
	pg_assert_same(false, strpos(substr($sql, 0, strpos($sql, 'FROM ')), 'message_id'), 'no message in the answer');

	// Bounds are numbers.
	$cast = ws_assistant_use_sql('1; DROP', 'x', true);
	pg_assert_same(false, strpos($cast, 'DROP'), 'a bound is an integer');
	pg_assert_contains('created_at <= 0', $cast, 'a bound that is no number is 0');
}

// What the query counts, run over the rows each writer leaves: a person's
// questions, and none of what an application or an agent did by itself in
// its owner's name.
function test_assistant_use_counts_what_a_person_asked()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, message_id INTEGER, requested_by INTEGER, status, agent, mcp_task_note DEFAULT '',
		tokens_in INTEGER DEFAULT 0, tokens_out INTEGER DEFAULT 0, tokens_cached INTEGER DEFAULT 0, assist_job_id INTEGER DEFAULT 0, created_at INTEGER)");
	$pdo->exec('CREATE TABLE ws_polls (id INTEGER PRIMARY KEY, message_id INTEGER, agent_question INTEGER)');
	// Job 5 is a flow's, job 6 a rehearsal somebody started.
	$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, trial INTEGER, node_id TEXT)");
	$pdo->exec("INSERT INTO ws_assist_jobs VALUES (5, 0, 'n1'), (6, 1, '~k6'), (7, 1, '~7')");
	// Message 50 carries an agent's question, 51 a person's poll.
	$pdo->exec('INSERT INTO ws_polls (message_id, agent_question) VALUES (50, 1), (51, 0)');

	$add = function ($user_id, $agent, $message_id, $at, $note = '', $tokens = 0, $job_id = 0) use ($pdo) {
		$pdo->prepare("INSERT INTO ws_ai_requests (message_id, requested_by, status, agent, mcp_task_note, tokens_in, assist_job_id, created_at) VALUES (?, ?, 'answered', ?, ?, ?, ?, ?)")
			->execute(array($message_id, $user_id, $agent, $note, $tokens, $job_id, $at));
	};

	// User 7 owns a busy agent and asked nothing.
	$add(7, 'app:3', 0, 1500);
	$add(7, 'app:3', 0, 1510);
	$add(7, 'oauth:4', 0, 1520);
	$add(7, 'agent:2', 50, 1600, 'person');
	$add(7, 'agent:2', 0, 1610);
	$add(7, 'agent:2', 60, 1620);
	$add(7, 'await:2', 61, 1630);
	$add(7, 'ai', 0, 1640, '', 90, 5);
	$add(7, 'ai', 0, 1650, '', 90, 7);
	$add(9, 'ai', 0, 1660, '', 30, 6);
	// User 8 asked: Claude, Pinegrap AI on a poll's message, an agent, one
	// older row of an application agent on a message.
	$add(8, 'claude', 70, 1500);
	$add(8, 'ai', 51, 1510, '', 100);
	$add(8, 'agent:2', 71, 1520, 'person');
	$add(8, 'app:9', 72, 1530);
	// Pinegrap AI goes on with the answer to its question.
	$add(8, 'ai', 50, 1700, '', 40);

	// The Site keeper's own wake is nobody's; the run user 9 asked it for is
	// theirs, whichever assistant is the keeper. The mark counts on the
	// keeper's rows alone: an outside server writes that column too.
	$add(PG_SITE_KEEPER_ID, 'ai', 0, 1500, '', 500, 5);
	$add(PG_SITE_KEEPER_ID, 'ai', 0, 1550, 'person:9', 30, 7);
	$add(PG_SITE_KEEPER_ID, 'model:4', 0, 1560, 'person:9', 12, 8);
	$add(8, 'mcp', 73, 1540, 'person:9', 5);

	$rows = array();

	foreach ($pdo->query(str_replace(' USE INDEX (idx_status)', '', ws_assistant_use_sql(1000, 2000, true, true, true))) as $row) {
		$rows[(int) $row['requested_by']] = array((int) $row['requests'], (int) $row['tokens'], (int) $row['last_at']);
	}

	pg_assert_same(array(0, 0, 0), $rows[7] ?? array(0, 0, 0), 'the owner of an agent asked nothing');
	pg_assert_same(array(5, 145, 1540), $rows[8] ?? null, 'five questions; the answered one adds its tokens alone');
	pg_assert_same(array(3, 72, 1660), $rows[9] ?? null, 'what they asked the Site keeper for, and the rehearsal they started');
	pg_assert_false(isset($rows[PG_SITE_KEEPER_ID]) && ($rows[PG_SITE_KEEPER_ID][1] === 0), 'the keeper has no empty row');

	$table = ws_assistant_use_table(array(array('requested_by' => 7, 'requests' => 0, 'tokens' => 0, 'last_at' => 0)), array(7), array(7 => assistant_use_test_person(7, 'Erdal')), array(7 => true), 2000);
	pg_assert_same(lang('Never asked'), $table['people'][0]['last']);
}

function test_assistant_use_shares_round_to_100()
{
	pg_assert_same(array(), ws_assistant_use_shares(array()), 'nobody');
	pg_assert_same(array(1 => 0, 2 => 0), ws_assistant_use_shares(array(1 => 0, 2 => 0)), 'no tokens');
	pg_assert_same(array(1 => 100), ws_assistant_use_shares(array(1 => 5)), 'one person');

	$thirds = ws_assistant_use_shares(array(1 => 1, 2 => 1, 3 => 1));
	pg_assert_same(100, array_sum($thirds), 'thirds add up to 100');
	pg_assert_same(array(1 => 34, 2 => 33, 3 => 33), $thirds, 'the extra point to the first of equals');

	$shares = ws_assistant_use_shares(array(7 => 412000, 8 => 148300, 9 => 51700, 10 => 0));
	pg_assert_same(100, array_sum($shares), 'the drawing\'s figures add up to 100');
	pg_assert_same(array(7 => 67, 8 => 24, 9 => 9, 10 => 0), $shares, 'largest remainders');

	$many = ws_assistant_use_shares(array(1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1, 7 => 1));
	pg_assert_same(100, array_sum($many), 'sevenths add up to 100');
}

function test_assistant_use_table()
{
	$now = 1000000;
	$rows = array(
		array('requested_by' => '8', 'requests' => '96', 'tokens' => '148300', 'cached' => '60000', 'last_at' => (string) ($now - 3 * 3600)),
		array('requested_by' => '7', 'requests' => '212', 'tokens' => '412000', 'cached' => '200000', 'last_at' => (string) ($now - 120)),
		array('requested_by' => '9', 'requests' => '31', 'tokens' => '51700', 'last_at' => (string) ($now - 86400 * 2)),
		// Claude counts requests only.
		array('requested_by' => '11', 'requests' => '4', 'tokens' => '0', 'last_at' => (string) ($now - 600)),
		// Left the team; the period holds a request of theirs.
		array('requested_by' => '20', 'requests' => '2', 'tokens' => '1000', 'last_at' => (string) ($now - 7200)),
	);
	$team = array(7, 8, 9, 11, 12);
	$people = array(
		7  => assistant_use_test_person(7, 'Erdal'),
		8  => assistant_use_test_person(8, 'Ayşe'),
		9  => assistant_use_test_person(9, 'Mehmet'),
		11 => assistant_use_test_person(11, 'Elif'),
		12 => assistant_use_test_person(12, 'Zeynep'),
		20 => assistant_use_test_person(20, 'Former member', true),
	);
	$switches = array(7 => true, 8 => true, 9 => true, 11 => false, 12 => true);

	$table = ws_assistant_use_table($rows, $team, $people, $switches, $now);

	pg_assert_same(array('people' => 6, 'requests' => 345, 'tokens' => 613000, 'cached' => 260000), $table['total'], 'the total counts people\'s requests');
	pg_assert_same(array(7, 8, 9, 20, 11, 12), array_column($table['people'], 'id'), 'by tokens, then by requests; a person who never asked last');
	pg_assert_same(100, array_sum(array_column($table['people'], 'share')), 'the shares add up to 100');

	$erdal = $table['people'][0];
	pg_assert_same(212, $erdal['requests']);
	pg_assert_same(412000, $erdal['tokens']);
	pg_assert_same(67, $erdal['share']);
	pg_assert_same($now - 120, $erdal['last_at']);
	pg_assert_same(lang(array('string' => '{var:1} min ago', 'vars' => 2)), $erdal['last'], 'how long ago');
	pg_assert_true($erdal['on'], 'switched on');
	pg_assert_false($erdal['left']);

	$elif = $table['people'][4];
	pg_assert_false($elif['on'], 'switched off, still listed with its figures');
	pg_assert_same(4, $elif['requests']);

	$left = $table['people'][3];
	pg_assert_true($left['left'], 'left the team');
	pg_assert_same(null, $left['on'], 'no switch for a person who left');
	pg_assert_same(2, $left['requests']);

	$zeynep = $table['people'][5];
	pg_assert_same(0, $zeynep['requests'], 'a member who never asked');
	pg_assert_same(0, $zeynep['last_at']);
	pg_assert_same(lang('Never asked'), $zeynep['last']);

	// A person who left with no request in the period is not listed.
	$quiet = ws_assistant_use_table(array(), array(7), array(7 => assistant_use_test_person(7, 'Erdal')), array(7 => true), $now);
	pg_assert_same(array('people' => 1, 'requests' => 0, 'tokens' => 0, 'cached' => 0), $quiet['total'], 'an empty period');
	pg_assert_same(array(7), array_column($quiet['people'], 'id'));
}

function test_assistant_use_answer_is_figures_only()
{
	$now = 1000000;
	$rows = array(array('requested_by' => '7', 'requests' => '3', 'tokens' => '900', 'last_at' => (string) ($now - 60), 'note_text' => 'secret words', 'channel_id' => '4'));
	$person = assistant_use_test_person(7, 'Erdal') + array('email' => 'e@example.test', 'status' => array('note' => 'on leave'));
	$table = ws_assistant_use_table($rows, array(7), array(7 => $person), array(7 => true), $now);
	$answer = ws_assistant_use_answer(ws_assistant_use_bounds('7d', $now), $table);

	pg_assert_same(array('status', 'period', 'from', 'to', 'total', 'people'), array_keys($answer), 'the answer\'s keys');
	pg_assert_same(array('people', 'requests', 'tokens', 'cached'), array_keys($answer['total']), 'the total\'s keys');
	pg_assert_same(array('id', 'name', 'avatar', 'requests', 'tokens', 'cached', 'share', 'last_at', 'last', 'left', 'on'), array_keys($answer['people'][0]), 'a person\'s keys');

	$json = json_encode($answer);
	pg_assert_same(false, strpos($json, 'secret words'), 'no question\'s words');
	pg_assert_same(false, strpos($json, 'e@example.test'), 'no address');
	pg_assert_same(false, strpos($json, 'on leave'), 'no status');
	pg_assert_same(false, strpos($json, 'channel'), 'no place');
}

function test_assistant_use_switch_writes_the_user_screens_column()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');
	$start = strpos($source, 'function ws_assistant_use_set(');
	$body = ($start === false) ? '' : substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	// The one function Edit User's save writes the column through.
	pg_assert_contains("pg_user_permission_assistants_sql('set'", $body, 'the same SQL as Edit User');
	pg_assert_contains("pg_user_permission_assistants_sql('set'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php'), 'Edit User\'s save');
	pg_assert_contains('pg_audit_record(', $body, 'audited as Edit User is');
	pg_assert_contains('ws_is_team_member(', $body, 'a member of the team only');
}

function test_assistant_use_largest_context()
{
	pg_assert_same(array('ok' => true, 'tokens' => 0, 'error' => ''), ws_assistant_use_cap_input(''), 'empty: each assistant\'s own ceiling');
	pg_assert_same(0, ws_assistant_use_cap_input('0')['tokens'], '0 is empty');
	pg_assert_same(120000, ws_assistant_use_cap_input(' 120.000 ')['tokens'], 'separators');
	pg_assert_same(WS_TALK_LIMIT_MIN, ws_assistant_use_cap_input((string) WS_TALK_LIMIT_MIN)['tokens'], 'the least');
	pg_assert_false(ws_assistant_use_cap_input('999')['ok'], 'under the least');
	pg_assert_false(ws_assistant_use_cap_input('10000001')['ok'], 'over the most');
	pg_assert_false(ws_assistant_use_cap_input('lots')['ok'], 'not a number');
	pg_assert_false(ws_assistant_use_cap_input(array('5000'))['ok'], 'not a string');

	// The talk's limit is cut to it wherever it is read or set.
	$told = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_told.php');
	pg_assert_same(2, substr_count($told, 'ws_talk_site_cap())'), 'ws_talk_limit_of() and ws_talk_limit_set()');
	$cut = ws_talk_limit_view(500000, 'ai', 20000);
	pg_assert_same(20000, $cut['ceiling'], 'the site\'s cap is the ceiling');
	pg_assert_true($cut['cut'], 'a larger setting is cut');

	// Saved with the pane, by an administrator, only when it changed.
	$save = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.save.php');
	pg_assert_contains("\$ws_admin && (post_value('ws_use_card') !== null)", $save, 'an administrator\'s card');
	pg_assert_contains('ws_assistant_use_cap_save(', $save);
}
