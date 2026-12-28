<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of an assistant's look in the past conversations of the person who
 * asks it (includes/workspace/assistant_past.php) on an SQLite database:
 * whose request may look, what it is given of its own conversations, and
 * that of those with another assistant it hears a number alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/assistant_conversations_world.php');

/**
 * Runs $scenario in the conversations' searched world. Request 1 was asked by
 * person 5 in talk 7 (Pinegrap AI), 2 in talk 8 (Claude), both open. $look
 * asks as one of them.
 *
 * @param string $scenario echoes one JSON value
 * @return mixed
 */
function assistant_past_test_run($scenario)
{
	return assistant_conversations_test_search(<<<'PHP'
$pdo->exec("UPDATE ws_messages SET created_at = 86400 * id;
INSERT INTO ws_messages (id, channel_id, body, created_at) VALUES (2, 7, 'The back door, please', 86400 * 2), (12, 8, 'The back door again', 86400 * 12), (28, 7, 'A door for <#order:12>', 86400 * 28), (64, 7, 'Which door now?', 86400 * 64), (42, 17, 'The door of six', 86400 * 42), (13, 8, 'deleted door', 86400 * 13), (29, 7, 'hidden door', 86400 * 29);
UPDATE ws_messages SET sender_id = 6 WHERE id = 42; UPDATE ws_messages SET deleted_at = 5 WHERE id = 13; INSERT INTO ws_message_hides VALUES (29, 5);
CREATE TABLE ws_profiles (user_id INTEGER PRIMARY KEY, assistant_past INT NOT NULL DEFAULT 1, updated_at INT);
ALTER TABLE ws_ai_requests ADD COLUMN claimed_at INT DEFAULT 0; ALTER TABLE ws_ai_requests ADD COLUMN requested_by INT DEFAULT 5;
INSERT INTO ws_ai_requests (id, channel_id, message_id, status) VALUES (50, 7, 28, 'answered'), (51, 8, 12, 'answered');");
$marked = array();
$files = array(50 => array('a' => 1), 51 => array('a' => 1));
$line = 'What did we say about it?';
function ws_talk_work_path($id) { return isset($GLOBALS['files'][(int) $id]) ? __FILE__ : '/nowhere/' . $id; }
function ws_message($id) { return array('id' => $id, 'body' => $GLOBALS['line'], 'asked_place' => ''); }
function ws_talk_person_words($text, $tag = '') { return $text; }
function ws_talk_work_file($id) { return $GLOBALS['files'][(int) $id] ?? array(); }
function ws_talk_work_file_change($id, $change) { $GLOBALS['marked'][] = array((int) $id, key($change(array()))); return true; }
function ws_ai_text($asker, $body, $refs, $max) { return ws_plain_line($asker, $body, $refs); }
function ws_voice_is_recording($name) { return false; }
function ws_voice_transcripts($rows) { return array(); }
require_once $pg_dir . '/includes/workspace/ai_own_plans.php';
eval(preg_replace('/^ *require_once.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/assistant_past.php'), 5)));
$asker = array('of_request' => true) + $five;
$requests = array('ai' => array('id' => 1, 'channel_id' => 7, 'message_id' => 64, 'requested_by' => 5, 'status' => 'running'), 'claude' => array('id' => 2, 'channel_id' => 8, 'message_id' => 64, 'requested_by' => 5, 'status' => 'running'));
$look = function ($who, $args, $changed = array(), $viewer = null) use ($requests, $asker) { return ws_request_carry(function () use ($who, $args, $changed, $viewer, $requests, $asker) { return ws_past_look($changed + $requests[$who], $viewer ?: $asker, $args); }); };
$texts = function ($answer) { return array_column($answer['hits'] ?? array(array('text' => 'ERROR ' . ($answer['error'] ?? ''))), 'text'); };

PHP
		. $scenario);
}

function test_assistant_past_gives_its_own_conversations_and_a_number_of_the_others()
{
	$run = assistant_past_test_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (7, 8, 'With Claude alone', 15, 19); UPDATE ws_channel_eras SET last_message_id = 14 WHERE id = 2; INSERT INTO ws_messages (id, channel_id, body) VALUES (16, 8, 'A blue door')");
$out = array('ai' => $look('ai', array('words' => 'door')));
// Conversation 2 began with Pinegrap AI (1) and went on with Claude: Claude was sent all of it.
$out['claude'] = $look('claude', array('words' => 'door'));
$out['tag'] = array($texts($look('ai', array('words' => 'order'))), $texts($look('ai', array('words' => 'user'))));
// Gone on with Pinegrap AI after the question, it is given to it as well.
$asks = function () use ($five) { return ws_talk_continue_ask(ws_conversation_chains(ws_conversation_talks($five), array_column(db_items('SELECT ' . ws_conversation_columns_sql() . ' FROM ws_channel_eras e WHERE e.channel_id IN (7, 8, 9)'), null, 'id'))['7'], 'ai'); };
$out['asked'] = array($asks());
$pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id, continues_id) VALUES (8, 7, '', 58, 59, 7); INSERT INTO ws_messages (id, channel_id, body) VALUES (58, 7, 'On with you'); UPDATE ws_channels SET era_floor = 59 WHERE id = 7");
$out['asked'][] = $texts($look('ai', array('words' => 'door')));
$out['json'] = json_encode($out);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('A door for Order 1042', 'The back door again', 'The back door, please'), array_column($run['ai']['hits'], 'text'), 'not that of now, no deleted and no hidden line; one it held a part of whole, as "Continue with" asks nothing there');
	pg_assert_same(array('conversation', 'day', 'from', 'text'), array_keys($run['ai']['hits'][0]));
	pg_assert_same(array('Ship Order 1042 for @Zoë', '1970-01-29', 'person'), array_values(array_slice($run['ai']['hits'][0], 0, 3)));
	pg_assert_same(array(array('assistant' => 'Claude', 'conversations' => 1)), $run['ai']['with_others'], 'one held with Claude alone: how many and with whom');
	pg_assert_true(strpos(json_encode($run['ai']), 'blue') === false && strpos(json_encode($run['ai']), 'Claude alone') === false, 'no word of it and no name');
	pg_assert_contains('Continue with', $run['ai']['note']);
	pg_assert_same(array('A blue door', 'The back door again', 'The back door, please'), array_column($run['claude']['hits'], 'text'), 'what the person went on with it was sent to it then');
	pg_assert_same(array(array('assistant' => 'Pinegrap AI', 'conversations' => 2)), $run['claude']['with_others'], 'that of now of another talk is one of them');
	pg_assert_same(array(array('A door for Order 1042', 'Ship Order 1042 for @Zoë'), array()), $run['tag'], 'a tag is found by its name as it reads, never by its letters');
	pg_assert_contains('is sent to', $run['asked'][0]['line'], 'where "Continue with" asks first');
	pg_assert_same(array('A door for Order 1042', 'A blue door', 'The back door again', 'The back door, please'), $run['asked'][1]);
	pg_assert_true(strpos($run['json'], 'of six') === false, 'nothing of another person');
}

function test_assistant_past_looks_for_an_open_request_of_the_own_talk_alone()
{
	$run = assistant_past_test_run(<<<'PHP'
$door = array('words' => 'door');
$out = array('refused' => array(
	'answered' => $texts($look('ai', $door, array('status' => 'answered'))),
	'in a channel' => $texts($look('ai', $door, array('channel_id' => 30))),
	'of another asker' => $texts($look('ai', $door, array('requested_by' => 6))),
	'in another\'s talk' => $texts($look('ai', $door, array('channel_id' => 17))),
	'for another person' => $texts($look('ai', $door, array(), array('of_request' => true) + $six)),
	'off the team' => $texts($look('ai', $door, array(), array('member' => false) + $asker)),
));
$line = 'How many orders came last month?';
$out['not called for'] = $texts($look('ai', $door));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run['refused'] as $who => $texts) {
		pg_assert_same(1, count($texts), $who);
		pg_assert_contains('ERROR ', $texts[0], $who);
	}

	pg_assert_contains('ERROR ', $run['not called for'][0], 'a talk reaches into the past only when its line speaks of it');
}

function test_assistant_past_tells_how_to_ask_where_it_may_not_look()
{
	$run = assistant_past_test_run(<<<'PHP'
$told = function ($who, $changed = array()) use ($requests) { return array_map(function ($claude) use ($who, $changed, $requests) { return implode(' ', ws_past_told($changed + $requests[$who], ws_channel($requests[$who]['channel_id']), $claude)); }, array(false, true)); };
$out = array('offered' => $told('claude'));
$line = 'Yes, look there';
$out['not offered'] = $told('ai');
$out['answered'] = $told('ai', array('status' => 'answered'));
$pdo->exec('UPDATE ws_channels SET era_floor = 0 WHERE id = 7');
ws_channel_floor_forget();
$out['never put away'] = $told('ai');
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_contains('/workspace/claude/requests/2/talk/past?', $run['offered'][1]);
	pg_assert_same(false, strpos($run['offered'][1], 'search_past_talks'), 'Claude has its route, not the tool');
	pg_assert_contains('never offer to look', $run['not offered'][0]);
	pg_assert_contains('a new line that asks what the two of you said about it before', $run['not offered'][0], 'described, not quoted: a quoted sentence is copied in English');
	pg_assert_same($run['not offered'][0], $run['not offered'][1], 'the same words for every assistant');
	pg_assert_same(array(array('', ''), array('', '')), array($run['answered'], $run['never put away']), 'nothing to look for, nothing told');
}

function test_assistant_past_follows_the_persons_switch()
{
	$run = assistant_past_test_run(<<<'PHP'
function db_q($sql, $values) { global $pdo; $GLOBALS['written'][] = $sql; $pdo->prepare('INSERT OR REPLACE INTO ws_profiles (user_id, assistant_past, updated_at) VALUES (?, ?, ?)')->execute($values); }
$door = array('words' => 'door');
$told = function () use ($requests) { return ws_past_told($requests['ai'], ws_channel(7), false); };
$out = array('no row' => ws_past_on(5), 'nobody' => ws_past_on(0), 'off' => array(ws_past_keep(5, false), $texts($look('ai', $door)), $texts($look('claude', $door)), ws_past_view(5)['on'], ws_past_on(6)));
$line = 'Yes';
$out['off'][] = $told();
$line = 'What did we say about it?';
$out['on'] = array(ws_past_keep(5, true), count($texts($look('ai', $door))), array_keys(ws_past_view(5)));
$out['one field'] = strpos($written[0], 'ON DUPLICATE KEY UPDATE assistant_past = VALUES(assistant_past)') !== false;
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, false), array($run['no row'], $run['nobody']), 'on for who never turned it off');
	pg_assert_same(array(false, false, true, array()), array($run['off'][0], $run['off'][3], $run['off'][4], $run['off'][5]), 'off for this person alone, and nothing told');
	pg_assert_contains('ERROR ', $run['off'][1][0], 'an open request finds it off');
	pg_assert_contains('ERROR ', $run['off'][2][0], 'for every assistant');
	pg_assert_same(array(true, 3, array('action', 'on', 'label', 'help')), $run['on']);
	pg_assert_true($run['one field'], 'the profile\'s other fields stay');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_past.php');
	pg_assert_contains("return (\$off === '') ? null : (\$off === '0');", $source, 'a failed read is neither on nor off');
	pg_assert_same(3, substr_count($source, "pg_schema_has('ws_profiles', 'assistant_past')"), 'off, not kept and not drawn before the column is there');
}

// Offered, Pinegrap AI and a model assistant are told to look before they say
// what was said; a line that speaks of nothing said before pays for no word.
function test_assistant_past_is_looked_at_before_nothing_was_said()
{
	$run = assistant_past_test_run(<<<'PHP'
$told = function () use ($requests) { return implode(' ', ws_past_told($requests['ai'], ws_channel(7), false)); };
$out = array('lines' => array());
foreach (array('What did we say about G-17?', 'G-17 için ne demiştik?') as $line) {
	$out['lines'][] = $told();
}
$pdo->exec("UPDATE ws_channels SET assistant = 'model:4' WHERE id = 7");
$out['model'] = $told();
$line = 'How many orders came yesterday?';
$out['other'] = $told();
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach (array_merge($run['lines'], array($run['model'])) as $told) {
		pg_assert_contains('"we" may be the two of you', $told, 'not the team alone');
		pg_assert_contains('search_past_talks', $told);
		pg_assert_contains('Without that look never say that nothing was said', $told);
		pg_assert_contains('say that you did not look there', $told);
		pg_assert_true(strlen($told) < 350, 'short: it is paid for in every request it goes with');
	}

	pg_assert_same(false, strpos($run['other'], 'search_past_talks'), 'only where the line speaks of something said before');
}

// Off, the assistant says that it did not look; it is told nothing of the
// earlier conversations, not even whether there are any.
function test_assistant_past_says_it_did_not_look_with_the_switch_off()
{
	$run = assistant_past_test_run(<<<'PHP'
function db_q($sql, $values) { global $pdo; $pdo->prepare('INSERT OR REPLACE INTO ws_profiles (user_id, assistant_past, updated_at) VALUES (?, ?, ?)')->execute($values); }
$told = function ($who = 'ai', $claude = false, $changed = array()) use ($requests) { return implode(' ', ws_past_told($changed + $requests[$who], ws_channel($requests[$who]['channel_id']), $claude)); };
ws_past_keep(5, false);
$out = array('lines' => array());
foreach (array('Dün ya da bugün seninle G-17 görevini konuşmuştuk, ne demiştim?', 'What did we say about G-17?', 'PG-TEST-LAMBA hakkında daha önce ne konuşmuştuk?', 'Önceki konuşmalarımızda kupaların fiyatı için ne kararlaştırmıştık?') as $line) {
	$out['lines'][] = $told();
}
$out['claude'] = $told('claude', true);
$out['closed'] = $told('ai', false, array('status' => 'answered'));
$pdo->exec('UPDATE ws_channels SET era_floor = 0 WHERE id = 7');
ws_channel_floor_forget();
$out['never put away'] = $told();
$line = 'How many orders came yesterday?';
$out['other'] = $told();
$line = 'What did we say about G-17?';
$unread = 'FROM ws_profiles';
$out['not known'] = array(ws_past_switch(5), $told());
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	$said = $run['lines'][0];

	foreach (array('were not looked at', '"Look in my past conversations" is off', '"…" menu of the Assistant column', 'Never say that nothing was said') as $part) {
		pg_assert_contains($part, $said);
	}

	pg_assert_same(array($said), array_values(array_unique(array_merge($run['lines'], array($run['claude'], $run['never put away'])))), 'the same words whoever is asked and whatever there is');
	pg_assert_same(array('', ''), array($run['closed'], $run['other']), 'only an open request whose line speaks of something said before');
	pg_assert_same(array(null, ''), $run['not known'], 'a failed read claims nothing of the switch');
}

function test_assistant_past_looks_by_words_and_days()
{
	$run = assistant_past_test_run(<<<'PHP'
$out = array('days' => $texts($look('ai', array('from' => '1970-01-23', 'to' => '1970-01-24'))), 'since' => $texts($look('ai', array('words' => 'door', 'from' => '1970-01-10'))), 'until' => $texts($look('ai', array('words' => 'door', 'to' => '1970-01-10'))));
foreach (array(array(), array('words' => ' '), array('from' => '1970-02-30'), array('from' => 'yesterday'), array('words' => array('door'))) as $args) { $out['bad'][] = $texts($look('ai', $args)); }
$add = $pdo->prepare('INSERT INTO ws_messages (id, channel_id, body, created_at) VALUES (?, 7, ?, 5)');
$pdo->exec('DELETE FROM ws_channel_eras WHERE channel_id = 7');
for ($era = 1; $era <= 6; $era++) { $pdo->exec("INSERT INTO ws_channel_eras (id, channel_id, title, first_message_id, last_message_id) VALUES (" . (100 + $era) . ", 7, 'Row $era', " . (1000 * $era) . ", " . (1000 * $era + 9) . ")"); for ($n = 0; $n < 4; $n++) { $add->execute(array(1000 * $era + $n, 'many ' . str_repeat('lorem ipsum ', 60) . $era)); } }
$pdo->exec('UPDATE ws_channels SET era_floor = 7000 WHERE id = 7');
$many = $look('ai', array('words' => 'many'));
$out['many'] = array(count($many['hits']), $many['more'], array_count_values(array_column($many['hits'], 'conversation')), max(array_map('mb_strlen', array_column($many['hits'], 'text'))));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Ship Order 1042 for @Zoë', 'The answer'), $run['days'], 'days alone, the last one whole');
	pg_assert_same(array('A door for Order 1042', 'The back door again'), $run['since']);
	pg_assert_same(array('The back door, please'), $run['until']);

	foreach ($run['bad'] as $texts) {
		pg_assert_contains('ERROR ', $texts[0]);
	}

	pg_assert_same(array(10, true, array('Row 6' => 3, 'Row 5' => 3, 'Row 4' => 3, 'Row 3' => 1)), array_slice($run['many'], 0, 3), 'ten at most, a few of one');
	pg_assert_true($run['many'][3] <= 300, 'cut');
}

function test_assistant_past_takes_the_marks_of_what_it_was_given()
{
	$run = assistant_past_test_run(<<<'PHP'
$files = array(50 => array('own_plans_read' => 1), 51 => array('own_memory_read' => 1));
$look('ai', array('words' => 'nothing of it'));
$out = array($marked);
$look('ai', array('words' => 'order'));
$out[] = $marked;
$marked = array();
$look('claude', array('words' => 'again'));
$out[] = $marked;
$marked = array();
$files = array(50 => array('a' => 1));
$look('ai', array('words' => 'order'));
$out[] = $marked;
$look('claude', array('words' => 'again'));
$out[] = $marked;
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run[0], 'nothing was given');
	pg_assert_same(array(array(1, 'own_plans_read')), $run[1], 'a line of one that read a plan');
	pg_assert_same(array(array(2, 'own_memory_read')), $run[2]);
	pg_assert_same(array(), $run[3], 'one that read neither');
	pg_assert_same(array(array(2, 'own_plans_read'), array(2, 'own_memory_read')), $run[4], 'what cannot be told any more counts as read');
}

// No other road: the message search of a talk's request keeps to its
// conversation of now, and one from elsewhere finds no line of a talk.
// One door: the two assistants' own, and no other file of the software.
function test_assistant_past_has_two_doors()
{
	$callers = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/api/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/panel/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php')) as $file) {
		if ((basename($file) !== 'assistant_past.php') && preg_match_all('/\bws_past_\w+(?=\()/', (string) file_get_contents($file), $found)) {
			$callers[basename($file)] = array_values(array_unique($found[0]));
		}
	}

	ksort($callers);
	pg_assert_same(array('ai.php' => array('ws_past_tools', 'ws_past_look'), 'api_claude.php' => array('ws_past_look'), 'assistant.php' => array('ws_past_keep'), 'assistant_panel.php' => array('ws_past_view'), 'assistant_talk_told.php' => array('ws_past_told')), $callers);
}

function test_assistant_past_is_called_for_by_the_persons_words()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_past.php');

	foreach (array('Geçen sefer ne demiştik?', 'Bunu daha önce konuşmuştuk', 'Sana söylediğim adres hangisiydi', 'HATIRLIYOR musun, kapı hangisiydi?', 'Önceki konuşmamızda ne kararlaştırmıştık', 'Bana önerdiğin başlık',
		'What did we decide about the door?', 'As we discussed, use the back door', 'Do you remember the address?', 'What was it last time?', 'you told me a number',
		'Kapı hakkında ne konuşmuştuk?', 'What did we say about the door?') as $words) {
		pg_assert_same(true, ws_past_called($words), $words);
	}

	foreach (array('Dün kaç sipariş geldi?', 'Geçen ay satışlar nasıldı?', 'Bana yarın hatırlat', 'Yeni bir sayfa yap', 'How many orders came last week?', 'Show the previous invoice', 'Denizli deposunun stoku', 'Evet, oraya bak', 'Yes, look there', '') as $words) {
		pg_assert_same(false, ws_past_called($words), $words);
	}
}
