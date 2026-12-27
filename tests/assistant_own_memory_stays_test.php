<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a person's memory is never read for an answer in a channel
 * (includes/workspace/assistant_talk_kept.php), without a database: what a
 * channel's request is given of the asker's own talk once a record was read
 * in it, or where an answer holds a record's title, and what is given again
 * after New conversation; the cards; that every reader of the talk from
 * outside it goes through the one function.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_kept.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * The talk of person 3 (channel 6): its lines, requests, work files and the
 * person's records in $GLOBALS['aoms'], under the shipped functions copied
 * with the prefix aoms_.
 */
function assistant_own_memory_site()
{
	$GLOBALS['aoms'] = array('floor' => 0, 'files' => array(), 'cards' => array(), 'types' => array(), 'switch' => true,
		'lines'    => array(1 => array('user', 'first question'), 2 => array('app', 'An answer before')),
		'requests' => array(21 => array('id' => 21, 'channel_id' => 6, 'message_id' => 1, 'requested_by' => 3, 'status' => 'answered')),
		'records'  => array(4 => array('id' => 4, 'channel_id' => 0, 'user_id' => 3, 'title' => 'Kızımın alerjisi', 'text' => 'Fıstık.', 'tags' => '', 'project' => '')));

	if (function_exists('aoms_ws_talk_read_lines')) {
		return;
	}

	$copied = array('ws_talk_read_lines', 'ws_talk_kept_since', 'ws_talk_kept_card_read', 'ws_talk_kept_before', 'ws_talk_kept_first_named', 'ws_talk_kept_titles_of',
		'ws_ai_own_plans_since', 'ws_ai_own_plans_in', 'ws_ai_own_plans_mark_read', 'ws_ai_own_plans_mark_run', 'ws_ai_own_plans_told', 'ws_ai_own_plans_keep',
		'ws_assistant_memory_open', 'ws_assistant_memory_own_read', 'ws_assistant_memory_run', 'ws_ai_card_read_for');
	$answers = array(
		// The rows as the query gives them, newest first or from a line on.
		'ws_talk_lines'            => 'return aoms_lines(func_get_arg(2), func_get_arg(3));',
		'ws_channel_floor'         => 'return $GLOBALS["aoms"]["floor"];',
		'ws_talk_parts_all'        => 'return array(array("talk" => 6, "first" => $GLOBALS["aoms"]["floor"] + 1, "last" => 4294967295));',
		'ws_talk_work_file'        => 'return $GLOBALS["aoms"]["files"][(int) func_get_arg(0)] ?? array("lines" => array());',
		'ws_talk_work_file_change' => '$id = (int) func_get_arg(0); $change = func_get_arg(1); $GLOBALS["aoms"]["files"][$id] = $change($GLOBALS["aoms"]["files"][$id] ?? array("lines" => array()));',
		'ws_ai_own_plans_on'       => 'return false;',
		'db_items'                 => 'return aoms_items(func_get_arg(0));',
		'db_values'                => 'return aoms_values(func_get_arg(0));',
		'db_value'                 => 'return aoms_value(func_get_arg(0));',
		'ws_memory_person_ready'   => 'return true;',
		'ws_memory_row'            => 'return $GLOBALS["aoms"]["records"][(int) func_get_arg(0)] ?? null;',
		'ws_memory_present'        => 'return array("expires_at" => 0, "created_at" => 0, "updated_at" => 0) + func_get_arg(0);',
		'ws_memory_search_page'    => 'return array("more" => false, "rows" => array_values($GLOBALS["aoms"]["records"]));',
		'ws_memory_index_rows'     => 'return array_values($GLOBALS["aoms"]["records"]);',
		'ws_assistant_memory_reach' => 'return array("general" => false, "channel" => null, "person" => $GLOBALS["aoms"]["switch"] ? 3 : 0);',
		'ws_ai_viewer'             => 'return array("id" => (int) func_get_arg(0));',
		// Others read what is asked in channel 9; a card for them has no contact value.
		'ws_change_told_to_others' => 'return (int) func_get_arg(0)["channel_id"] === 9;',
		'ws_ai_card_read'          => '$card = $GLOBALS["aoms"]["cards"][func_get_arg(2)] ?? null; return ($card && !empty(func_get_args()[3])) ? array("rows" => array("Email: changed")) + $card : $card;',
	);
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function aoms_' . $name . '() { ' . $body . " }\n";
	}

	foreach ($copied as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	eval(preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge($copied, array_keys($answers))) . ')\(/', 'aoms_$1(', str_replace("'ws_talk_work_file'", "'aoms_ws_talk_work_file'", $code)));
}

function aoms_lines($where, $order)
{
	$after = preg_match("/id > '(\d+)'/", $where, $m) ? (int) $m[1] : 0;
	$rows = array();

	foreach ($GLOBALS['aoms']['lines'] as $id => $line) {
		if (($id > max($after, $GLOBALS['aoms']['floor'])) && ((strpos($where, "sender_kind = 'app'") === false) || ($line[0] === 'app'))) {
			$rows[] = array('id' => $id, 'kind' => $line[2] ?? 'message', 'sender_kind' => $line[0], 'sender_id' => 3, 'created_at' => 0, 'text' => $line[1], 'place' => '');
		}
	}

	return ($order === 'DESC') ? array_reverse($rows) : $rows;
}

function aoms_items($sql)
{
	if (strpos($sql, 'FROM ws_channels') !== false) {
		return array(array('id' => 6, 'created_by' => 3));
	}

	return array_values(array_filter($GLOBALS['aoms']['requests'], function ($row) use ($sql) {
		return preg_match("/message_id >= '(\d+)'/", $sql, $m) ? ($row['message_id'] >= (int) $m[1])
			: (preg_match("/message_id = '(\d+)'/", $sql, $m) && ($row['message_id'] === (int) $m[1]));
	}));
}

function aoms_values($sql)
{
	if (strpos($sql, 'FROM ws_channel_memory') !== false) {
		return array_column($GLOBALS['aoms']['records'], 'title');
	}

	preg_match("/AND id > '(\d+)'/", $sql, $m);

	return array_column(array_filter($GLOBALS['aoms']['requests'], function ($row) use ($m) {
		return ($row['id'] > (int) $m[1]) && ($row['status'] === 'queued');
	}), 'id');
}

function aoms_value($sql)
{
	if (strpos($sql, 'record_type') !== false) {
		return $GLOBALS['aoms']['types'][(int) preg_replace("/^.*id = '(\d+)'.*$/s", '$1', $sql)] ?? '';
	}

	preg_match("/message_id < '(\d+)'/", $sql, $m);
	$before = array_filter($GLOBALS['aoms']['requests'], function ($row) use ($m) {
		return $row['message_id'] < (int) $m[1];
	});

	return $before ? end($before)['id'] : 0;
}

// The next line of the person with the request it makes.
function assistant_own_memory_asks($message_id, $status = 'running')
{
	$id = 20 + $message_id;
	$GLOBALS['aoms']['lines'][$message_id] = array('user', 'question ' . $message_id);
	$GLOBALS['aoms']['requests'][$id] = array('id' => $id, 'channel_id' => 6, 'message_id' => $message_id, 'requested_by' => 3, 'status' => $status);

	return array('channel' => null, 'private' => true, 'outside' => false, 'request' => $id, 'talk' => 6);
}

// The ids of the lines a request of a channel is given.
function assistant_own_memory_given($away = true)
{
	return array_column(aoms_ws_talk_read_lines(array('id' => 3), array('id' => 6, 'created_by' => 3), array(), $away)['lines'], 'id');
}

// From the request that read a record on, no answer; the person's own
// lines, and what was answered before, are given.
function test_assistant_own_memory_answers_after_a_record_was_read()
{
	foreach (array(array('id' => 4), array('search' => 'fıstık')) as $args) {
		foreach (array(false, true) as $claude) {
			assistant_own_memory_site();
			$place = assistant_own_memory_asks(3);
			$read = aoms_ws_assistant_memory_run(array('id' => 3), $place, $args, $claude);
			pg_assert_false(isset($read['error']), 'read');
			$GLOBALS['aoms']['lines'][4] = array('app', 'Peanuts.');
			pg_assert_same(array(3, 2, 1), assistant_own_memory_given(), 'not the answer');

			// A later answer repeats it without opening anything.
			assistant_own_memory_asks(5);
			$GLOBALS['aoms']['lines'][6] = array('app', 'Peanuts, as I said.');
			pg_assert_same(array(5, 3, 2, 1), assistant_own_memory_given(), 'nor a later one');
			pg_assert_same(array(6, 5, 4, 3, 2, 1), assistant_own_memory_given(false), 'the talk itself keeps all of them');

			// "Use my memory" off opens nothing, and leaves what was written.
			$GLOBALS['aoms']['switch'] = false;
			pg_assert_same(array(5, 3, 2, 1), assistant_own_memory_given(), 'the switch changes nothing about lines written before');

			$GLOBALS['aoms']['floor'] = 6;
			assistant_own_memory_asks(8);
			$GLOBALS['aoms']['lines'][9] = array('app', 'Something new');
			pg_assert_same(array(9, 8), assistant_own_memory_given(), 'after New conversation the answers are given again');
		}
	}

	// A list of titles opens no record; one that may not be read marks nothing.
	assistant_own_memory_site();
	$place = assistant_own_memory_asks(3);
	aoms_ws_assistant_memory_run(array('id' => 3), $place, array('project' => 'Home'));
	aoms_ws_assistant_memory_run(array('id' => 3), $place, array('id' => 99));
	$GLOBALS['aoms']['switch'] = false;
	aoms_ws_assistant_memory_run(array('id' => 3), $place, array('id' => 4));
	pg_assert_same(array(), $GLOBALS['aoms']['files'], 'nothing opened, nothing marked');
}

// The marks go where the plans' go: to a line waiting behind the one that
// read, and to one that carries a stopped request on; each mark by itself.
function test_assistant_own_memory_marks_are_the_plans_own()
{
	assistant_own_memory_site();
	assistant_own_memory_asks(5, 'queued');
	aoms_ws_assistant_memory_run(array('id' => 3), assistant_own_memory_asks(3), array('id' => 4));
	pg_assert_same(1, $GLOBALS['aoms']['files'][25]['own_memory_read'] ?? null, 'the waiting line is told the answer');

	$GLOBALS['aoms']['floor'] = 6;
	assistant_own_memory_asks(8, 'queued');
	aoms_ws_ai_own_plans_keep(8, 3, 23);
	pg_assert_same(1, $GLOBALS['aoms']['files'][28]['own_memory_read'] ?? null, 'carried over New conversation');
	pg_assert_false(isset($GLOBALS['aoms']['files'][28]['own_plans_read']), 'no plan was read');
	pg_assert_same('', ws_ai_own_plans_kept_in(array('own_memory_read' => 1), 'propose_change', array('type' => 'channel_note')), 'what a plan refuses stays the plans\' own');
}

// An answer that names a record by its title, with nothing opened.
function test_assistant_own_memory_titles()
{
	assistant_own_memory_site();
	assistant_own_memory_asks(3);
	$GLOBALS['aoms']['lines'][4] = array('app', "You keep “KIZIMIN  **alerjisi**”.");
	assistant_own_memory_asks(5);
	$GLOBALS['aoms']['lines'][6] = array('app', 'Anything else?');
	$GLOBALS['aoms']['lines'][7] = array('user', 'Kızımın alerjisi');
	pg_assert_same(array(7, 6, 5, 3, 2, 1), assistant_own_memory_given(), 'that answer alone; the person\'s own words stay');

	$titles = ws_talk_kept_titles(array(' IŞIK Hanım\'ın randevusu! ', 'İSTANBUL evi', 'Adres', 'Telefonlar', 'Ev no', 'Escitalopram', '', '***'));
	pg_assert_same(array('işik hanim\'in randevusu', 'istanbul evi', 'escitalopram'), $titles, 'a short or one common word is not looked for');

	foreach (array('ışık hanım’ın randevusu salı', 'IŞIK HANIM\'IN RANDEVUSU', 'istanbul evi', 'İstanbul evi', 'ISTANBUL EVİ', "i\u{0307}stanbul\nevi", 'Escitalopram 10 mg') as $text) {
		pg_assert_true(ws_talk_kept_named($text, $titles), $text);
	}

	pg_assert_false(ws_talk_kept_named('İstanbul\'da bir ev', $titles), 'other words');
	pg_assert_false(ws_talk_kept_named('anything', array()));
}

// Deleted or renamed, a record takes its title with it: the answers from
// the one that held it on stay in the talk, and no title is kept.
function test_assistant_own_memory_a_deleted_record()
{
	assistant_own_memory_site();
	assistant_own_memory_asks(3);
	$GLOBALS['aoms']['lines'][4] = array('app', 'Kızımın alerjisi is kept.');
	$record = $GLOBALS['aoms']['records'][4];
	aoms_ws_talk_kept_before(array($record));
	$GLOBALS['aoms']['records'] = array();
	pg_assert_same(array(3, 2, 1), assistant_own_memory_given());
	pg_assert_same(array(23 => array('lines' => array(), 'own_memory_read' => 1)), $GLOBALS['aoms']['files'], 'the request marked, nothing of the record kept');

	assistant_own_memory_site();
	aoms_ws_talk_kept_before(array($record, array('user_id' => 0, 'title' => 'An answer before')));
	pg_assert_same(array(), $GLOBALS['aoms']['files'], 'named nowhere; a channel\'s record is no person\'s');

	foreach (array('ws_memory_delete' => 'DELETE FROM', 'ws_memory_save' => 'UPDATE ws_channel_memory', 'ws_memory_sweep' => 'DELETE FROM') as $function => $write) {
		$source = pg_test_function_source($function);
		pg_assert_true((strpos($source, 'ws_talk_kept_before(') !== false) && (strpos($source, 'ws_talk_kept_before(') < strpos($source, $write)), $function . ' before it writes');
	}
}

// A line or a card that shows a record is kept by its kind, whether or not
// one was opened; a card also for a title it holds, and every card once a
// record was read.
function test_assistant_own_memory_lines_and_cards_of_records()
{
	assistant_own_memory_site();
	$GLOBALS['aoms']['lines'][3] = array('app', 'Added to memory', 'memory');
	$GLOBALS['aoms']['lines'][4] = array('system', 'Added to memory', 'memory_added');
	pg_assert_same(array(2, 1), assistant_own_memory_given(), 'by its kind');

	$row = array('channel_id' => 9);
	$talk = array('id' => 6, 'created_by' => 3);
	$card = array('kind' => 'change', 'title' => 'update product #4', 'text' => '', 'rows' => array('Price: 10'), 'file' => array('name' => ''));
	$GLOBALS['aoms']['cards'] = array('c1' => $card, 'c2' => $card, 'd21.1' => array('kind' => 'document', 'text' => 'On kızımın alerjisi') + $card, 'd21.2' => array('kind' => 'memory') + $card, 's5' => $card);
	$GLOBALS['aoms']['types'] = array(1 => 'product', 2 => 'memory');
	$read = function ($handle, $row) use ($talk) {
		return aoms_ws_ai_card_read_for($row, array('id' => 3), $talk, $handle) !== null;
	};

	foreach (array('c1' => true, 'c2' => false, 'd21.1' => false, 'd21.2' => false, 's5' => false, 'c9' => false) as $handle => $given) {
		pg_assert_same($given, $read($handle, $row), $handle . ' in a channel');
		pg_assert_same($handle !== 'c9', $read($handle, array('channel_id' => 6)), $handle . ' in the talk itself');
	}

	// What stays in the talk is looked for in the whole card, before the
	// contact values are left out of it.
	$GLOBALS['aoms']['cards']['c3'] = array('rows' => array('Email: ada@example.com')) + $card;
	$rows = function ($row) use ($talk) {
		return aoms_ws_ai_card_read_for($row, array('id' => 3), $talk, 'c3')['rows'] ?? null;
	};
	pg_assert_same(array('Email: changed'), $rows($row), 'for a channel');
	pg_assert_same(array('Email: ada@example.com'), $rows(array('channel_id' => 6)), 'in the talk itself');
	$GLOBALS['aoms']['records'][5] = array('title' => 'ada@example.com') + $GLOBALS['aoms']['records'][4];
	pg_assert_same(null, $rows($row), 'a title that is a contact value');

	$GLOBALS['aoms']['files'][21] = array('own_memory_read' => 1);
	pg_assert_false($read('c1', $row), 'no card once a record was read');
}

// Every reader of the talk from outside it: Pinegrap AI's and Claude's, a
// line's and a card's. Nobody else resolves a talk they were not asked in.
function test_assistant_own_memory_every_reader()
{
	pg_assert_contains('return ws_talk_read_lines($asker, $channel, (array) $args, $away);', pg_test_function_source('ws_talk_read_tool_run'));
	pg_assert_contains('ws_talk_read_lines($asker, $channel, $params, $away)', pg_test_function_source('ws_api_claude_talk'));

	foreach (array('ws_talk_read_tool_run', 'ws_api_claude_talk_open') as $function) {
		pg_assert_same(1, preg_match('/ws_talk_channel_read\(\$row\);\s+\$away = true;/', pg_test_function_source($function)), $function);
	}

	foreach (array('ws_ai_card_tool_run', 'ws_api_claude_talk_card') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_ai_card_read_for($row, $asker, $channel,', $source, $function);
		pg_assert_false(strpos($source, 'ws_ai_card_read(') !== false, $function);
	}

	$callers = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/{workspace,fn,panel}/*.php', GLOB_BRACE) as $file) {
		if (preg_match('/(?<!function )ws_talk_channel_read\(/', preg_replace('#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents($file)))) {
			$callers[] = basename($file);
		}
	}

	sort($callers);
	pg_assert_same(array('ai.php', 'ai_cards.php', 'api_claude.php', 'assistant_talk_channel.php', 'assistant_talk_told.php'), $callers, 'a new reader of the talk takes what assistant_talk_kept.php gives');
}

// The talk is no channel an answer others read may draw on, nor one an
// application or a connection reads.
function test_assistant_own_memory_no_other_way_to_the_talk()
{
	$talk = array('id' => 6, 'kind' => 'assistant', 'created_by' => 3);

	foreach (array('a channel' => array('channel' => 9, 'told' => 9), 'a task' => array('channel' => 9, 'told' => 9, 'task' => 4), 'a shared note' => array('channel' => 0, 'told' => 0), 'a guest reads' => array('channel' => 9, 'told' => 9, 'outsider' => true)) as $where => $place) {
		pg_assert_false(ws_answer_draws_on($place + array('alone' => false, 'outsider' => false), $talk), $where);
	}

	pg_assert_false(ws_direct_api_caller_passes(true, false, true), 'an application\'s key, an OAuth connection');
	pg_assert_same(array(), array_intersect(array('read_talk', 'read_card'), ws_side_read_tool_names()), 'nor a side read');

	foreach (array('note_id', 'task_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $column) {
		pg_assert_same('', ws_talk_request_assistant(array('agent' => 'ai', 'message_id' => 5, $column => 1)), $column);
	}
}

// Where a request stands is asked with the real test of a model assistant,
// loaded by the place itself.
function test_assistant_own_memory_place_loads_the_model_test()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function ws_model_running() { return array("id" => 5); } function ws_ai_test_site($row) { return false; }'
		. 'function pg_schema_has() { return false; } function &pg_config_texts_kept() { static $kept = array(); return $kept; } function pg_config_text() { return ""; }'
		. 'require PG_FUNCTIONS_DIR . "/includes/workspace/assistant_memory.php";'
		. 'echo json_encode(array(ws_assistant_memory_place(array("id" => 1, "channel_id" => 6), array("id" => 3)), function_exists("ws_model_test_passed")));';
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1', $out);
	pg_assert_same('[null,true]', implode("\n", $out), 'a model without a passed test is given no memory');
}

// The sentence beside the choice, on the card and in Channel info.
function test_assistant_own_memory_said_beside_remember()
{
	pg_assert_contains('My memory', ws_talk_memory_card('ai', 1, 2)['memory']);
	pg_assert_contains('My memory', pg_test_function_source('ws_talk_memory_list'));
	pg_assert_contains("card.public + ' ' + card.memory", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}
