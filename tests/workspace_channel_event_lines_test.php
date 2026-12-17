<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guard of a Workspace channel's event lines: every function under
 * includes/workspace/ that changes who is in a channel (ws_channel_members
 * rows in or out, a member's role), a channel's agents (ws_channel_agents)
 * or the channel's name, topic, owner, kind, group or archive state either
 * writes a system line (ws_message_system(), itself or through a function
 * it calls) or stands on ws_channel_event_lines_test_silent() with the
 * reason it writes none.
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
 * The functions that change a channel or who is in it and write no line,
 * each with the reason. A new writer belongs here only when the event list
 * (docs/memory/workspace/channel-event-lines.md) says it stays silent.
 *
 * @return array function name => reason
 */
function ws_channel_event_lines_test_silent()
{
	return array(
		'ws_talk_open' => 'A talk with an assistant gets no channel event lines.',
		'ws_direct_open' => 'A direct conversation gets no channel event lines.',
		'ws_direct_move_channel' => 'Makes the direct conversation of a pair moved from the old chat; a direct conversation gets no lines.',
		'ws_mail_room_ensure' => 'A mailbox\'s own room: named and opened again with its box; its readers\' lines are written by ws_mail_room_sync().',
		'ws_channel_gone_pass_on' => 'Writes only the rows of a new owner; its callers (ws_channels_user_left_team(), ws_channels_user_deleted(), ws_channels_owner_gone_pass()) write the owner line.',
		'ws_threads_purge' => 'Deletes a concluded discussion at its date: the conclude line already named the date.',
	);
}

/**
 * The channel columns whose change is an event of the channel.
 *
 * @return array
 */
function ws_channel_event_lines_test_columns()
{
	return array('name', 'topic', 'owner_user_id', 'kind', 'group_id', 'archived_at');
}

/**
 * What a function's SQL changes, read from its string literals.
 *
 * @param array $literals the function's string literals, quotes kept
 * @return array of 'members', 'members.role', 'agents', 'channel.<column>'
 */
function ws_channel_event_lines_test_writes(array $literals)
{
	$sql = (string) preg_replace('~\s+~', ' ', implode(' ', $literals));
	$writes = array();

	if (preg_match('~\b(INSERT (IGNORE )?INTO|REPLACE INTO|DELETE (\w+ )?FROM) `?ws_channel_members\b~i', $sql)) {
		$writes[] = 'members';
	}

	if (preg_match_all('~\bUPDATE `?ws_channel_members`? (\w+ )?SET (.*?)(\bWHERE\b|$)~i', $sql, $found)) {
		foreach ($found[2] as $set) {
			if (preg_match('~(?<![\w.])(\w+\.)?`?role`? ?=~', $set)) {
				$writes[] = 'members.role';
			}
		}
	}

	if (preg_match('~\b(INSERT (IGNORE )?INTO|REPLACE INTO|DELETE (\w+ )?FROM|UPDATE) `?ws_channel_agents\b~i', $sql)) {
		$writes[] = 'agents';
	}

	if (preg_match('~\bUPDATE `?ws_channels\b~i', $sql)) {
		// The SET part of each statement, and the "column = '" pieces a
		// function gathers and joins into its SET (ws_channel_update()).
		$sets = array();

		if (preg_match_all('~\bUPDATE `?ws_channels`? (\w+ )?SET (.*?)(\bWHERE\b|$)~i', $sql, $found)) {
			$sets = $found[2];
		}

		foreach ($literals as $literal) {
			$text = trim(substr((string) $literal, 1, -1));

			if (preg_match('~^`?\w+`? ?=~', $text)) {
				$sets[] = $text;
			}
		}

		foreach (ws_channel_event_lines_test_columns() as $column) {
			foreach ($sets as $set) {
				if (preg_match('~(?<![\w.])(\w+\.)?`?' . $column . '`? ?=~', $set)) {
					$writes[] = 'channel.' . $column;
					break;
				}
			}
		}
	}

	return array_values(array_unique($writes));
}

/**
 * The named functions of includes/workspace/: their file, string literals
 * and the functions they call.
 *
 * @return array lower-case name => array(name, file, literals, calls)
 */
function ws_channel_event_lines_test_functions()
{
	static $functions = null;

	if ($functions !== null) {
		return $functions;
	}

	$functions = array();

	foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$tokens = token_get_all((string) file_get_contents($file));
		$count = count($tokens);

		for ($i = 0; $i < $count; $i++) {
			if (!is_array($tokens[$i]) || ($tokens[$i][0] !== T_FUNCTION)) {
				continue;
			}

			$j = $i + 1;

			// Past the space and a by-reference "&" to the name; a closure
			// has none and is passed over.
			while (($j < $count) && ((is_array($tokens[$j]) && in_array($tokens[$j][1], array('&'), true)) || (is_array($tokens[$j]) && ($tokens[$j][0] === T_WHITESPACE)) || ($tokens[$j] === '&'))) {
				$j++;
			}

			if (($j >= $count) || !is_array($tokens[$j]) || ($tokens[$j][0] !== T_STRING)) {
				continue;
			}

			$name = $tokens[$j][1];

			while (($j < $count) && ($tokens[$j] !== '{') && ($tokens[$j] !== ';')) {
				$j++;
			}

			if (($j >= $count) || ($tokens[$j] !== '{')) {
				continue;
			}

			$depth = 0;
			$literals = array();
			$calls = array();

			for ($k = $j; $k < $count; $k++) {
				$token = $tokens[$k];

				if (($token === '{') || (is_array($token) && in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
					$depth++;
				} elseif ($token === '}') {
					$depth--;

					if ($depth === 0) {
						break;
					}
				} elseif (is_array($token) && ($token[0] === T_CONSTANT_ENCAPSED_STRING)) {
					$literals[] = $token[1];
				} elseif (is_array($token) && ($token[0] === T_ENCAPSED_AND_WHITESPACE)) {
					$literals[] = '"' . $token[1] . '"';
				} elseif (is_array($token) && ($token[0] === T_STRING)) {
					$next = $k + 1;

					while (($next < $count) && is_array($tokens[$next]) && ($tokens[$next][0] === T_WHITESPACE)) {
						$next++;
					}

					if (($next < $count) && ($tokens[$next] === '(')) {
						$calls[strtolower($token[1])] = true;
					}
				}
			}

			$i = $k;
			$functions[strtolower($name)] = array('name' => $name, 'file' => basename($file), 'literals' => $literals, 'calls' => array_keys($calls));
		}
	}

	return $functions;
}

/**
 * The functions that write a system line: those that call
 * ws_message_system(), and those that call one of them.
 *
 * @return array lower-case name => true
 */
function ws_channel_event_lines_test_line_writers()
{
	$functions = ws_channel_event_lines_test_functions();
	$writers = array();

	foreach ($functions as $key => $function) {
		if (in_array('ws_message_system', $function['calls'], true)) {
			$writers[$key] = true;
		}
	}

	do {
		$grew = false;

		foreach ($functions as $key => $function) {
			if (isset($writers[$key])) {
				continue;
			}

			foreach ($function['calls'] as $call) {
				if (isset($writers[$call])) {
					$writers[$key] = true;
					$grew = true;
					break;
				}
			}
		}
	} while ($grew);

	return $writers;
}

/**
 * The functions that change a channel or who is in it.
 *
 * @return array lower-case name => what it changes
 */
function ws_channel_event_lines_test_changers()
{
	$changers = array();

	foreach (ws_channel_event_lines_test_functions() as $key => $function) {
		$writes = ws_channel_event_lines_test_writes($function['literals']);

		if ($writes) {
			$changers[$key] = $writes;
		}
	}

	return $changers;
}

// The reading of SQL: rows in and out, a role, agents, the six columns, and
// what is not an event (a read mark, a pin, a column only in WHERE).
function test_ws_channel_event_lines_writes_reads_sql()
{
	pg_assert_same(array('members'), ws_channel_event_lines_test_writes(array("\"INSERT IGNORE INTO ws_channel_members (channel_id, user_id)\"")));
	pg_assert_same(array('members'), ws_channel_event_lines_test_writes(array("'DELETE FROM ws_channel_members WHERE channel_id = '")));
	pg_assert_same(array('members.role'), ws_channel_event_lines_test_writes(array("\"UPDATE ws_channel_members SET role = 'owner' WHERE user_id = '\"")));
	pg_assert_same(array(), ws_channel_event_lines_test_writes(array("\"UPDATE ws_channel_members SET last_read_id = 4 WHERE role = 'owner'\"")), 'a read mark is not an event');
	pg_assert_same(array('agents'), ws_channel_event_lines_test_writes(array("'UPDATE ws_channel_agents SET wake = '")));
	pg_assert_same(array('channel.archived_at'), ws_channel_event_lines_test_writes(array("\"UPDATE ws_channels SET archived_at = '\"")));
	pg_assert_same(array(), ws_channel_event_lines_test_writes(array("\"UPDATE ws_channels SET pinned_message_id = 0 WHERE kind = 'public' AND archived_at = 0\"")), 'a column only in WHERE is not written');
	pg_assert_same(array('channel.name', 'channel.topic'), ws_channel_event_lines_test_writes(array("\"name = '\"", "\"topic = '\"", "\"UPDATE ws_channels SET \"", "\" WHERE id = '\"")), 'the pieces of a gathered SET');
	pg_assert_same(array(), ws_channel_event_lines_test_writes(array("\"name = '\"")), 'a piece without an UPDATE of the channel is not read');
}

// The reading finds the writers it must, so a broken reading cannot leave
// the guard with nothing to check.
function test_ws_channel_event_lines_finds_the_known_writers()
{
	$changers = ws_channel_event_lines_test_changers();
	$known = array(
		'ws_channel_join' => 'members',
		'ws_channel_leave' => 'channel.owner_user_id',
		'ws_channel_update' => 'channel.name',
		'ws_channel_archive' => 'channel.archived_at',
		'ws_channel_move_group' => 'channel.group_id',
		'ws_channel_agent_save' => 'agents',
		'ws_agent_delete' => 'agents',
	);

	foreach ($known as $function => $write) {
		pg_assert_true(in_array($write, $changers[$function] ?? array(), true), $function . '() is read as writing ' . $write);
	}

	pg_assert_true(isset(ws_channel_event_lines_test_line_writers()['ws_channel_join']), 'ws_channel_join() is read as writing a line');
}

// The guard: every function that changes a channel or who is in it writes a
// line or stands on the silent list.
function test_ws_channel_event_lines_every_change_writes_a_line()
{
	$functions = ws_channel_event_lines_test_functions();
	$writers = ws_channel_event_lines_test_line_writers();
	$silent = array_change_key_case(ws_channel_event_lines_test_silent(), CASE_LOWER);

	foreach (ws_channel_event_lines_test_changers() as $key => $writes) {
		if (isset($writers[$key]) || isset($silent[$key])) {
			continue;
		}

		pg_assert_true(false, $functions[$key]['name'] . '() in includes/workspace/' . $functions[$key]['file'] . ' changes ' . implode(', ', $writes) . ' and writes no system line: write it with ws_message_system() in the function, or put it on ws_channel_event_lines_test_silent() with the reason');
	}
}

// The silent list holds no stale names: each still changes a channel and
// still writes no line.
function test_ws_channel_event_lines_silent_list_is_current()
{
	$changers = ws_channel_event_lines_test_changers();
	$writers = ws_channel_event_lines_test_line_writers();

	foreach (ws_channel_event_lines_test_silent() as $function => $reason) {
		$key = strtolower($function);

		pg_assert_true(trim($reason) !== '', $function . '() has its reason');
		pg_assert_true(isset($changers[$key]), $function . '() still changes a channel or who is in it; else take it off the list');
		pg_assert_false(isset($writers[$key]), $function . '() writes a line now; take it off the list');
	}
}
