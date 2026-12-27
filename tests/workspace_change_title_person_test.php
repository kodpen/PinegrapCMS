<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the title of a flow's request to approve a change names its
 * record to those who may see it, asked when it is read
 * (includes/workspace/title_readers.php): the reader's rights as they are
 * now, one lookup for a list, and the neutral title where it is not sure.
 * The real functions run over one SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgChangeTitlePerson {

	if (!defined('PG_TEST_RUNNER')) {
		exit;
	}

	class Site
	{
		public static $db;
		public static $asked = 0;
	}

	function db_items($sql)
	{
		Site::$asked++;
		$out = array();
		$result = Site::$db->query($sql);

		while ($result && ($row = $result->fetchArray(SQLITE3_ASSOC))) {
			$out[] = $row;
		}

		return $out;
	}

	function e($value) { return \SQLite3::escapeString((string) $value); }
	function lang($text) { return \lang($text); }
	function ws_approvals_ready() { return true; }
	function ws_app_titles_load() { \ws_app_titles_load(); }
	function ws_change_open_load() { }
	function ws_change_records_folders($type, $ids) { return null; }
	function ws_change_on_site($type, $record, $ids, $action) { return ($type === 'page') && ($ids === array(7)); }
	function ws_change_allowed($viewer, $type, $id = 0) { return false; }
	function ws_change_reader_record($viewer, $type, $id) { return ((int) $id === (int) $viewer['id']) ? array('id' => $id) : null; }

	/** The reader's rights as the database has them now. */
	function pg_load_user_row($id) { return db_items('SELECT * FROM user WHERE user_id = ' . (int) $id)[0] ?? null; }

	function ws_viewer($user)
	{
		$role = (int) $user['user_role'];

		return array('id' => (int) $user['user_id'], 'role' => $role, 'member' => true, 'contacts' => ($role < 3) || !empty($user['user_manage_contacts']), 'ecommerce' => $role < 3);
	}
}

namespace {

	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/title_readers.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	/**
	 * 1 a manager, 3 a user with the contacts and group 5, 4 a user with
	 * neither. Requests: group 5 “Zelda”, “Twin” for groups 5 and 6, one that
	 * kept no record, page 7 (every visitor reads it) and 8.
	 */
	function _workspace_change_title_person_site()
	{
		if (!class_exists('SQLite3')) {
			pg_assert_true(true, 'no SQLite here');

			return false;
		}

		if (!function_exists('PgChangeTitlePerson\ws_titles_open')) {
			$source = 'namespace PgChangeTitlePerson; ';

			foreach (array('app_titles', 'title_readers') as $file) {
				preg_match_all('/^function (ws_[a-z_]+)\(/m', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $found);

				foreach (array_diff($found[1], array('ws_app_titles_load')) as $function) {
					$source .= pg_test_function_source($function) . "\n";
				}
			}

			foreach (array('ws_titles_as_read', 'ws_inbox_titles_ahead', 'ws_change_people_open', 'ws_change_opened', 'ws_change_opened_by', 'ws_change_given_sql') as $function) {
				$source .= pg_test_function_source($function) . "\n";
			}

			eval($source);
		}

		$db = new SQLite3(':memory:');
		$db->exec("CREATE TABLE user (user_id INTEGER, user_role INTEGER, user_manage_contacts INTEGER);
			INSERT INTO user VALUES (1,2,0), (3,3,1), (4,3,0);
			CREATE TABLE users_contact_groups_xref (user_id INTEGER, contact_group_id INTEGER);
			INSERT INTO users_contact_groups_xref VALUES (3,5);
			CREATE TABLE ws_approvals (title TEXT, record_type TEXT, record_id INTEGER, message_id INTEGER DEFAULT 0, result_message_id INTEGER DEFAULT 0, channel_id INTEGER DEFAULT 0);");

		foreach (array(array('Zelda', 'contact_group', 5), array('Twin', 'contact_group', 5), array('Twin', 'contact_group', 6), array('Nothing', '', 0),
			array('Shown', 'page', 7), array('Kept', 'page', 8)) as $row) {
			$db->exec("INSERT INTO ws_approvals (title, record_type, record_id) VALUES ('" . SQLite3::escapeString(_workspace_change_title_person_title($row[0], $row[1] ?: 'contact_group')) . "', '" . $row[1] . "', " . $row[2] . ')');
		}

		\PgChangeTitlePerson\Site::$db = $db;
		\PgChangeTitlePerson\Site::$asked = 0;

		return true;
	}

	function _workspace_change_title_person_title($name, $type = 'contact_group')
	{
		return lang(array('string' => 'Approve the change: {var:1}', 'vars' => '“' . $name . '” (' . ws_change_types()[$type]['label'] . ')'));
	}

	/** One text as this person is given it now. */
	function _workspace_change_title_person_read($user_id, $text)
	{
		$viewer = \PgChangeTitlePerson\ws_viewer(\PgChangeTitlePerson\pg_load_user_row($user_id));

		return \PgChangeTitlePerson\ws_titles_as_read($viewer, array(array('body' => $text)), 'body')[0]['body'];
	}

	function _workspace_change_title_person_sql($sql)
	{
		\PgChangeTitlePerson\Site::$db->exec($sql);
	}

	function test_workspace_change_title_person_by_the_right_to_the_record()
	{
		if (!_workspace_change_title_person_site()) {
			return;
		}

		$body = '**' . _workspace_change_title_person_title('Zelda') . "**\n\nName: “Zelda” → “Ada”";
		$neutral = '**' . lang('A flow asks to approve a change') . '**';

		pg_assert_same($body, _workspace_change_title_person_read(1, $body), 'a manager');
		pg_assert_same($body, _workspace_change_title_person_read(3, $body), 'a user with the group');
		pg_assert_same($neutral, trim(_workspace_change_title_person_read(4, $body)), 'one without, the words under it as well');
	}

	// The rights are those of the moment of reading.
	function test_workspace_change_title_person_rights_that_change()
	{
		if (!_workspace_change_title_person_site()) {
			return;
		}

		$title = _workspace_change_title_person_title('Zelda');
		$neutral = lang('A flow asks to approve a change');

		_workspace_change_title_person_sql('DELETE FROM users_contact_groups_xref');
		pg_assert_same($neutral, _workspace_change_title_person_read(3, $title), 'the group taken away');
		_workspace_change_title_person_sql('INSERT INTO users_contact_groups_xref VALUES (3,5), (4,5)');
		pg_assert_same($title, _workspace_change_title_person_read(3, $title), 'given back');
		pg_assert_same($neutral, _workspace_change_title_person_read(4, $title), 'a group without the contacts');
		_workspace_change_title_person_sql('UPDATE user SET user_manage_contacts = 1 WHERE user_id = 4');
		pg_assert_same($title, _workspace_change_title_person_read(4, $title), 'given the contacts later');
		_workspace_change_title_person_sql('UPDATE user SET user_manage_contacts = 0 WHERE user_id = 3');
		pg_assert_same($neutral, _workspace_change_title_person_read(3, $title), 'the contacts taken away');
	}

	function test_workspace_change_title_person_neutral_when_not_sure()
	{
		if (!_workspace_change_title_person_site()) {
			return;
		}

		$neutral = lang('A flow asks to approve a change');

		foreach (array('Twin' => 'a name two records share', 'Nothing' => 'a request that kept no record', 'Unknown' => 'no request') as $name => $why) {
			$title = _workspace_change_title_person_title($name);
			pg_assert_same($neutral, _workspace_change_title_person_read(3, $title), $why);
			pg_assert_same($title, _workspace_change_title_person_read(1, $title), $why . ', who opens the whole kind');
		}

		// What every visitor reads is told; the next one is not.
		$shown = _workspace_change_title_person_title('Shown', 'page');
		pg_assert_same($shown, _workspace_change_title_person_read(4, $shown));
		pg_assert_same($neutral, _workspace_change_title_person_read(4, _workspace_change_title_person_title('Kept', 'page')));

		$title = _workspace_change_title_person_title('Zelda');

		foreach (array('nobody' => null, 'no id' => array(), 'a guest' => array('id' => 0, 'guest_id' => 2)) as $who => $viewer) {
			pg_assert_same($neutral, \PgChangeTitlePerson\ws_app_text_as_read($title, null, $viewer), $who);
		}

		// A person's own words, and another request, stay as they are.
		foreach (array('Zelda is here', 'Approve the budget: “Zelda”') as $text) {
			pg_assert_same($text, _workspace_change_title_person_read(4, $text));
		}
	}

	// The records are looked up once for a list, whatever its length.
	function test_workspace_change_title_person_one_lookup_for_a_list()
	{
		if (!_workspace_change_title_person_site()) {
			return;
		}

		$rows = array();

		for ($id = 100; $id < 300; $id++) {
			$title = _workspace_change_title_person_title('Row ' . $id);
			_workspace_change_title_person_sql("INSERT INTO ws_approvals (title, record_type, record_id) VALUES ('" . SQLite3::escapeString($title) . "', 'contact_group', " . $id . ')');
			$rows[] = array('title' => $title);
		}

		_workspace_change_title_person_sql('INSERT INTO users_contact_groups_xref VALUES (3,150)');

		foreach (array(1 => array(0, 200), 3 => array(2, 1), 4 => array(1, 0)) as $user_id => $expected) {
			$viewer = \PgChangeTitlePerson\ws_viewer(\PgChangeTitlePerson\pg_load_user_row($user_id));
			\PgChangeTitlePerson\Site::$asked = 0;
			$read = \PgChangeTitlePerson\ws_titles_as_read($viewer, $rows);

			pg_assert_same($expected[0], \PgChangeTitlePerson\Site::$asked, 'queries for ' . $user_id);
			pg_assert_same($expected[1], count(array_filter(array_column($read, 'title'), function ($title) {
				return strpos($title, 'Row') !== false;
			})), 'names for ' . $user_id);
		}
	}

	// The lines of the bell are read one by one: what they tell is read for
	// all of them first, for their reader alone and for that one list.
	function test_workspace_change_title_person_lines_of_a_list_ask_nothing()
	{
		if (!_workspace_change_title_person_site()) {
			return;
		}

		require_once(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');

		$neutral = lang('A flow asks to approve a change');
		$approvals = $messages = $expected = array();

		for ($id = 101; $id <= 140; $id++) {
			$title = _workspace_change_title_person_title('Row ' . $id);
			_workspace_change_title_person_sql("INSERT INTO ws_approvals (title, record_type, record_id, message_id, channel_id) VALUES ('" . SQLite3::escapeString($title) . "', 'contact_group', " . (($id === 120) ? 5 : 6) . ', ' . $id . ', 9)');
			$approvals[$id] = array('message_id' => $id, 'channel_id' => 9, 'title' => $title);
			$messages[$id] = array('id' => $id, 'channel_id' => 9, 'body' => '**' . $title . '**');
			$expected[$id] = ($id === 120) ? $title : $neutral;
		}

		$person = function ($user_id) {
			return \PgChangeTitlePerson\ws_viewer(\PgChangeTitlePerson\pg_load_user_row($user_id));
		};
		$told = function ($viewer) use ($approvals, $messages) {
			\PgChangeTitlePerson\Site::$asked = 0;
			$out = array();

			foreach ($approvals as $id => $row) {
				$out[$id] = \PgChangeTitlePerson\ws_titles_as_read($viewer, array($row))[0]['title'];
				pg_assert_same($out[$id], trim(\PgChangeTitlePerson\ws_titles_as_read($viewer, array($messages[$id]), 'body')[0]['body'], '*'));
			}

			return $out;
		};

		$three = $person(3);
		$store = &ws_rows_ahead_store();
		$store = array('channels_before' => array(), 'approval' => $approvals, 'message' => $messages);

		try {
			\PgChangeTitlePerson\Site::$asked = 0;
			\PgChangeTitlePerson\ws_inbox_titles_ahead($three);
			pg_assert_same(4, \PgChangeTitlePerson\Site::$asked, 'the requests and the groups, for the titles and for the messages');

			pg_assert_same($expected, $told($three));
			pg_assert_same(0, \PgChangeTitlePerson\Site::$asked, 'the lines ask nothing');

			pg_assert_same(array_fill(101, 40, $neutral), $told($person(4)), 'another reader is judged by their own rights');
			pg_assert_same(array_fill(101, 40, $neutral), $told(array('record_scopes' => array('workspace:read')) + $three), 'an application of the same person by its scopes');
		} finally {
			ws_rows_ahead_forget();
		}

		_workspace_change_title_person_sql('DELETE FROM users_contact_groups_xref');
		pg_assert_same($neutral, $told($three)[120], 'the next list reads the rights again');
	}

	// A request's own message and the line that tells how it ended are read by
	// that request alone; only another text is looked for among all of them.
	function test_workspace_change_title_person_by_its_own_request()
	{
		if (!_workspace_change_title_person_site()) {
			return;
		}

		$title = _workspace_change_title_person_title('Twin');
		$neutral = lang('A flow asks to approve a change');
		_workspace_change_title_person_sql("UPDATE ws_approvals SET message_id = 50, result_message_id = 51, channel_id = 9 WHERE title LIKE '%Twin%' AND record_id = 5;
			UPDATE ws_approvals SET message_id = 60, result_message_id = 61, channel_id = 9 WHERE title LIKE '%Twin%' AND record_id = 6");

		$rows = array();

		foreach (array(50, 51, 60, 61) as $id) {
			$rows[$id] = array('id' => $id, 'channel_id' => 9, 'body' => '**' . $title . '**');
		}

		$viewer = \PgChangeTitlePerson\ws_viewer(\PgChangeTitlePerson\pg_load_user_row(3));
		$read = function ($rows, $field = 'body') use ($viewer) {
			\PgChangeTitlePerson\Site::$asked = 0;

			return array_map(function ($row) use ($field) {
				return trim($row[$field], '*');
			}, \PgChangeTitlePerson\ws_titles_as_read($viewer, $rows, $field));
		};

		pg_assert_same(array(50 => $title, 51 => $title, 60 => $neutral, 61 => $neutral), $read($rows), 'each by its own record');
		pg_assert_same(2, \PgChangeTitlePerson\Site::$asked, 'the requests of the messages, and the groups');

		pg_assert_same(array($title, $neutral), $read(array(array('message_id' => 50, 'title' => $title), array('message_id' => 60, 'title' => $title)), 'title'), 'the requests themselves');

		pg_assert_same(array($neutral), $read(array(array('id' => 70, 'channel_id' => 9, 'body' => '**' . $title . '**'))), 'another message, by every request with that title');
		pg_assert_same(array($neutral), $read(array(array('id' => 51, 'channel_id' => 8, 'body' => '**' . $title . '**'))), 'a line of another channel');

		// The words of a request cannot name another one's record.
		$other = _workspace_change_title_person_title('Kept', 'page');
		pg_assert_same(array($neutral), $read(array(array('id' => 50, 'channel_id' => 9, 'body' => '**' . $other . '**'))), 'the title of another request');
	}

	// Every place that gives a stored text to a person reads it first.
	function test_workspace_change_title_person_wired()
	{
		$calls = array(
			'ws_titles_as_read(' => array('ws_rows_as_read', 'ws_approvals_map', 'ws_note_from_message', 'ws_command_answered_message', 'ws_channel_pin_present',
				'ws_recap_transcript', 'ws_ai_heard_text', 'ws_mcp_agent_heard', 'ws_file_usage', 'ws_api_direct_lines'),
			'ws_rows_as_read('   => array('ws_message_payloads', 'ws_timeline', 'ws_message_readable_rows'),
		);

		foreach ($calls as $call => $functions) {
			foreach ($functions as $function) {
				$source = pg_test_function_source($function);
				pg_assert_true((strpos($source, $call) !== false) || (strpos($source, 'ws_rows_as_read(') !== false) || (strpos($source, 'ws_app_text_as_read(') !== false), $function);
			}
		}
	}
}
