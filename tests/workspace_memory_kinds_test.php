<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the three kinds of memory (includes/workspace/channel_memory.php)
 * that need no database: how a record's kind is told, who reads and who
 * writes each kind by role, that a person's own record is in nobody else's
 * list, count, search or note, that it never becomes a general one, and the
 * schema step.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_workspace_memory_kinds_told_apart()
{
	pg_assert_same('general', ws_memory_kind(array('channel_id' => '0', 'user_id' => '0')));
	pg_assert_same('general', ws_memory_kind(array('channel_id' => 0)), 'a row read before the step has nobody\'s name on it');
	pg_assert_same('channel', ws_memory_kind(array('channel_id' => '5', 'user_id' => '0')));
	pg_assert_same('person', ws_memory_kind(array('channel_id' => '0', 'user_id' => '7')));
	pg_assert_same('person', ws_memory_kind(array('channel_id' => '5', 'user_id' => '7')), 'whose it is comes first');
	pg_assert_same('', ws_memory_kind(array()));
	pg_assert_same('', ws_memory_kind(null));

	// The places given for a record, by their id.
	pg_assert_same('general', ws_memory_kind(ws_memory_general_channel(), 'id'));
	pg_assert_same('person', ws_memory_kind(ws_memory_person_place(7), 'id'));
	pg_assert_same('channel', ws_memory_kind(array('id' => 5, 'name' => 'team'), 'id'));

	pg_assert_false(ws_memory_is_general(array('channel_id' => 0, 'user_id' => 7)), 'channel_id 0 alone is not general');
}

function test_workspace_memory_kinds_place_of_a_record()
{
	$person = array('channel_id' => 0, 'user_id' => 7);
	$general = array('channel_id' => 0, 'user_id' => 0);

	pg_assert_true(ws_memory_in_place($person, ws_memory_person_place(7)));
	pg_assert_false(ws_memory_in_place($person, ws_memory_person_place(8)), 'another person\'s');
	pg_assert_false(ws_memory_in_place($person, ws_memory_general_channel()), 'a person\'s record is not saved as a general one');
	pg_assert_false(ws_memory_in_place($general, ws_memory_person_place(7)), 'nor a general one as a person\'s');
	pg_assert_true(ws_memory_in_place($general, ws_memory_general_channel()));
	pg_assert_true(ws_memory_in_place(array('channel_id' => 5), array('id' => 5)));
	pg_assert_false(ws_memory_in_place(array('channel_id' => 5), array('id' => 6)));

	// The panel's save and the shared check ask it.
	pg_assert_contains('!ws_memory_in_place($current, $channel)', pg_test_function_source('ws_memory_check'));
	pg_assert_contains('if (!$current || !ws_memory_in_place($current, $place)) {', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_panel.php'));
}

// The general memory by role: 0 administrator, 1 designer, 2 manager, 3 user.
function test_workspace_memory_kinds_general_by_role()
{
	foreach (array(0, 1, 2, 3) as $role) {
		pg_assert_true(ws_memory_general_verdict(true, $role, true, false, false), 'role ' . $role . ' with the assistants reads it');
		pg_assert_same($role <= 2, ws_memory_general_verdict(true, $role, true, false, true), 'role ' . $role . ' writes it');
		pg_assert_false(ws_memory_general_verdict(true, $role, false, false, false), 'role ' . $role . ' without the assistants does not read it');
		pg_assert_false(ws_memory_general_verdict(true, $role, false, false, true), 'nor writes it');

		// Who posts in an agent channel keeps what they had.
		pg_assert_true(ws_memory_general_verdict(true, $role, false, true, false), 'a keeper of role ' . $role . ' reads');
		pg_assert_true(ws_memory_general_verdict(true, $role, false, true, true), 'and writes');

		pg_assert_false(ws_memory_general_verdict(false, $role, true, true, false), 'nobody outside the team');
	}
}

// A person's own record is that person's alone, whatever the reader's role.
function test_workspace_memory_kinds_person_by_role()
{
	$row = array('id' => 3, 'channel_id' => 0, 'user_id' => 7);

	foreach (array(0, 1, 2, 3) as $role) {
		$own = array('id' => 7, 'role' => $role, 'member' => true);
		$other = array('id' => 8, 'role' => $role, 'member' => true);

		pg_assert_true(ws_memory_can_read($own, $row), 'their own, role ' . $role);
		pg_assert_true(ws_memory_can_write($own, ws_memory_person_place(7)));
		pg_assert_false(ws_memory_can_read($other, $row), 'somebody else\'s, role ' . $role);
		pg_assert_false(ws_memory_can_write($other, ws_memory_person_place(7)));
	}

	pg_assert_false(ws_memory_can_read(array('id' => 7, 'role' => 3, 'member' => false), $row), 'an account that left the team');
	pg_assert_false(ws_memory_can_read(array('id' => 0, 'guest_id' => 7, 'member' => false), $row), 'a guest');
	pg_assert_false(ws_memory_can_read(array(), $row), 'nobody, as over a read-only link');
	pg_assert_false(ws_memory_person_is(array('id' => 0, 'member' => true), 0));

	pg_assert_false(ws_memory_can_read(array('id' => 7, 'role' => 0, 'member' => true), array()), 'no record');
	pg_assert_false(ws_memory_can_write(array('id' => 7, 'role' => 0, 'member' => true), null), 'no channel');
}

function test_workspace_memory_kinds_person_never_moves()
{
	$row = array('id' => 3, 'channel_id' => 0, 'user_id' => 7, 'title' => 't');
	$fault = ws_memory_move_fault($row, null, true, true);

	pg_assert_same(lang('A person\'s own memory entry does not move to the general memory.'), $fault['error']);
	pg_assert_same($fault, ws_memory_move_fault(array('channel_id' => 5) + $row, array('id' => 5, 'agent_channel' => 1), true, true), 'an agent channel changes nothing');

	// The write asks it once more, before its UPDATE.
	$move = pg_test_function_source('ws_memory_move_general');
	pg_assert_true(strpos($move, "if (ws_memory_kind(\$row) !== 'channel') {") < strpos($move, 'UPDATE ws_channel_memory'), 'refused before the write');

	// Nor is a change of it told to a channel: the general memory's note
	// goes to every agent channel.
	pg_assert_same(0, ws_memory_note_of($row, 'My secret plan', 'added', 'user', 7));

	foreach (array('ws_memory_save', 'ws_memory_delete') as $name) {
		pg_assert_true(strpos(pg_test_function_source($name), 'ws_memory_note(') === false, $name . ' tells through ws_memory_note_of()');
	}
}

function test_workspace_memory_kinds_filter()
{
	$shared = ws_memory_filter_where(0, array('expired' => true), 1000, 'm.user_id = 0');
	pg_assert_same(array('sql' => 'm.channel_id = ? AND m.user_id = 0', 'params' => array(0)), $shared, 'the general list holds nobody\'s own records');

	$own = ws_memory_filter_where(0, array('expired' => true, 'user_id' => 7), 1000, 'm.user_id = 0');
	pg_assert_same(array('sql' => 'm.user_id = ?', 'params' => array(7)), $own, 'one person\'s own list');
}

// Every query over the table outside the migrations either leaves persons'
// records out, names one person, or names one record by its id. A new query
// that does none of it shows a person's record to somebody else.
function test_workspace_memory_kinds_every_query_asks_whose()
{
	$found = 0;
	$files = array_merge(
		glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/panel/*.php'),
		glob(PG_FUNCTIONS_DIR . '/*.php')
	);

	foreach ($files as $file) {
		$source = (string) pg_test_read_source($file);

		if (strpos($source, 'ws_channel_memory') === false) {
			continue;
		}

		// The call a statement stands in, from the table's name to its end.
		if (!preg_match_all('/(?:FROM|UPDATE|INTO|JOIN)\s+`?ws_channel_memory\b.*?;\s*\n/s', $source, $queries)) {
			continue;
		}

		foreach ($queries[0] as $query) {
			$found++;

			if (strpos($query, 'INSERT') === 0 || strpos($query, 'INTO') === 0) {
				continue;
			}

			$asked = (strpos($query, 'ws_memory_shared_sql(') !== false)
				|| (strpos($query, "\$filter['sql']") !== false)
				// Some persons' own, for their export.
				|| (strpos($query, "_pg_privacy_export_in('user_id'") !== false)
				|| preg_match('/WHERE id (=|IN)/', $query)
				// One person's own titles, for what stays in their talk.
				|| ((basename($file) === 'assistant_talk_kept.php') && (strpos($query, "WHERE user_id = '\" . (int) \$user_id") !== false))
				// The Site keeper's notebook, which its own functions alone read.
				|| (strpos($query, "WHERE user_id = '\" . PG_SITE_KEEPER_ID . \"'") !== false)
				// System Status counts everybody's records and shows numbers alone.
				|| ((basename($file) === 'memory_secret_status.php') && (strpos($query, 'ws_channel_memory ORDER BY id DESC LIMIT') !== false))
				// The sweep deletes by expiry and gone channel alone, and a
				// deleted discussion's rows by its own channel id.
				|| (strpos($query, 'm.expires_at <') !== false)
				|| (strpos($query, "channel_id = '\" . \$thread_id . \"'") !== false);

			pg_assert_true((bool) $asked, basename($file) . ': ' . substr(preg_replace('/\s+/', ' ', $query), 0, 140));
		}
	}

	pg_assert_true($found >= 12, 'the queries are found (' . $found . ')');

	$names = pg_test_function_source('pg_privacy_ws_names_left_kinds');
	pg_assert_same(2, substr_count($names, "(\$owned ? ' AND user_id = 0' : '')"), 'the general and the channels\' memory an erasure lists hold nobody\'s own record');
}

// Doors whose answer others read, or that ask permissions given for the
// channels' memory, take no person's record, not even its owner's.
function test_workspace_memory_kinds_shared_doors_refuse_a_persons()
{
	$api = pg_test_function_source('ws_api_memory_or_404');
	pg_assert_true(strpos($api, "ws_memory_kind(\$row) === 'person'") < strpos($api, 'ws_memory_is_general($row)'), 'the API answers 404 first');

	pg_assert_contains("(ws_memory_kind(\$row) !== 'person') && ws_memory_can_read(\$actor, \$row)", pg_test_function_source('ws_assist_memory_entries'));
	pg_assert_contains("(ws_memory_kind(\$row) === 'person') || !ws_memory_can_read(\$viewer, \$row)", pg_test_function_source('ws_step_assist_check'));
	pg_assert_contains('!ws_memory_guests_read($channel)', pg_test_function_source('ws_memory_brief_general'));

	// A guest's page and a read-only link read no memory at all.
	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/workspace/share_link*.php'), array(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php', PG_FUNCTIONS_DIR . '/workspace_guest.php', PG_FUNCTIONS_DIR . '/workspace_share.php')) as $file) {
		pg_assert_false((bool) preg_match('/ws_(channel_)?memory/', (string) pg_test_read_source($file)), basename($file) . ' reads no memory');
	}

	// Nothing in an answer of today says a person's record exists.
	pg_assert_false(strpos(pg_test_function_source('ws_memory_present'), 'user_id') !== false);
}

function test_workspace_memory_kinds_schema_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_same(1, substr_count($source, "\tupgrade_2026_11_0_ws_memory_kinds();"), 'called once');
	pg_assert_same(1, substr_count($source, '// 11.0.437' . "\n"), 'its label is its own');

	$step = (string) substr($source, (int) strpos($source, 'function upgrade_2026_11_0_ws_memory_kinds('));
	$step = substr($step, 0, (int) strpos($step, "\n}\n"));
	pg_assert_contains("install_add_column('ws_channel_memory', 'user_id', \"INT UNSIGNED NOT NULL DEFAULT 0 AFTER channel_id\");", $step);
	pg_assert_contains("install_add_column('ws_channel_memory', 'written_via', \"VARCHAR(16) NOT NULL DEFAULT '' AFTER updated_by_id\");", $step);
	pg_assert_contains("install_add_index('ws_channel_memory', 'idx_user', 'KEY idx_user (user_id, pinned, updated_at)');", $step);
	pg_assert_contains("install_add_column('ws_profiles', 'assistant_memory', \"TINYINT UNSIGNED NOT NULL DEFAULT 1\");", $step);
	pg_assert_false((bool) preg_match('/install_(create|drop|rename)|\bdb\(/', $step), 'no table is made, dropped or renamed, no record changed');
}
