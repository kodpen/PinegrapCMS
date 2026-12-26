<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line a scheduled action's run leaves in a channel as it is
 * read (ws_scheduled_lines_as_read(), includes/workspace/scheduled_lines.php):
 * what the steps said, to a person who may see the records of the action
 * (ws_flow_person_reads(), flow_scopes.php) and to an application with the
 * scopes that read them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgScheduledLine {

	if (!defined('PG_TEST_RUNNER')) {
		exit;
	}

	class Site
	{
		public static $db;
		public static $asked = 0;
		/** What the person opens: scopes whole, records by id, and tags. */
		public static $whole = array('contact_groups:read', 'orders:read');
		public static $open = array();
		public static $opened = 0;
	}

	function ws_change_open_load() {}
	function ws_title_viewer($viewer) { return $viewer; }
	function ws_title_kind_open($viewer, $type) { return in_array(ws_change_own_scope(ws_change_types()[$type]), Site::$whole, true) ? true : null; }

	function ws_title_records_open($viewer, $type, $ids)
	{
		Site::$opened++;

		return array_intersect($ids, Site::$open[$type] ?? array());
	}

	function ws_task($id) { return array('id' => $id); }
	function ws_can_see_task($viewer, $task) { return in_array($task['id'], Site::$open['task'] ?? array(), true); }

	function ws_refs_resolve($viewer, $tokens)
	{
		$out = array();

		foreach ($tokens as $token) {
			$out[$token['type'] . ':' . $token['id']] = array('known' => in_array($token['id'], Site::$open['tag'] ?? array(), true));
		}

		return $out;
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
}

namespace {

	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_lines.php');
	require_once(__DIR__ . '/helpers/source_reader.php');

	/**
	 * Channel 1 with the actions, all made at 1000: “Plain” (a condition on
	 * a contact group), “Order” (one on an order), “Moved” (a flow whose
	 * version in use reads a group) and “Free” (no record).
	 */
	function _workspace_scheduled_line_site()
	{
		if (!class_exists('SQLite3')) {
			pg_assert_true(true, 'no SQLite here');

			return false;
		}

		if (!function_exists('PgScheduledLine\ws_scheduled_lines_as_read')) {
			$source = 'namespace PgScheduledLine; ';
			preg_match_all('/^function (ws_[a-z_]+)\(/m', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_lines.php'), $found);

			foreach (array_merge($found[1], array('ws_flow_person_reads')) as $function) {
				$source .= pg_test_function_source($function) . "\n";
			}

			eval($source);
		}

		$db = new SQLite3(':memory:');
		$db->exec("CREATE TABLE ws_scheduled_actions (id INTEGER, kind TEXT, name TEXT, channel_id INTEGER, rules TEXT, action TEXT, then_action TEXT, follow TEXT, created_at INTEGER, updated_at INTEGER, flow_id INTEGER);
			CREATE TABLE ws_flows (id INTEGER, version_id INTEGER);
			CREATE TABLE ws_flow_versions (id INTEGER, flow_id INTEGER, n INTEGER, graph TEXT, published_at INTEGER);
			CREATE TABLE ws_flow_runs (id INTEGER, flow_id INTEGER, version_id INTEGER, finished_at INTEGER);
			CREATE TABLE ws_messages (id INTEGER, kind TEXT, channel_id INTEGER, created_at INTEGER);");
		\PgScheduledLine\Site::$db = $db;

		$group = array('type' => 'record', 'record' => 'contact_group', 'id' => 5, 'field' => 'description', 'op' => 'eq', 'value' => 'x');
		$graph = json_encode(array('v' => 1, 'nodes' => array(array('id' => 'start', 'kind' => 'manual', 'config' => array('subject' => ''), 'x' => 0, 'y' => 0),
			array('id' => 'if1', 'kind' => 'condition', 'config' => array('rule' => $group), 'x' => 0, 'y' => 0)), 'edges' => array(array('from' => 'start', 'to' => 'if1', 'on' => 'next'))));
		$db->exec("INSERT INTO ws_flows VALUES (7, 1); INSERT INTO ws_flow_versions VALUES (1, 7, 1, '" . SQLite3::escapeString($graph) . "', 5000)");

		foreach (array(array('Plain', array($group), 0), array('Order', array(array('record' => 'order') + $group), 0), array('Moved', array(), 7), array('Free', array(), 0)) as $i => $row) {
			$db->exec("INSERT INTO ws_scheduled_actions VALUES (" . ($i + 1) . ", 'action', '" . $row[0] . "', 1, '" . json_encode($row[1]) . "', '{\"type\":\"post\",\"channel_id\":1,\"body\":\"hello\"}', NULL, '[]', 1000, 1000, " . $row[2] . ')');
		}

		\PgScheduledLine\Site::$asked = 0;
		\PgScheduledLine\Site::$whole = array('contact_groups:read', 'orders:read');
		\PgScheduledLine\Site::$open = array();
		\PgScheduledLine\Site::$opened = 0;

		return true;
	}

	function _workspace_scheduled_line_row($name, $at = 9000, $said = 'The condition does not hold: “Zelda”')
	{
		return array('id' => 3, 'kind' => 'system', 'channel_id' => 1, 'created_at' => $at, 'body' => 'Scheduled action “' . $name . '” was skipped: ' . $said);
	}

	function _workspace_scheduled_line_named($row, $scopes = array('contact_groups:read'))
	{
		return strpos(\PgScheduledLine\ws_scheduled_lines_as_read(array('id' => 9), array($row), $scopes)[0]['body'], 'Zelda') !== false;
	}

	function test_workspace_scheduled_line_by_the_scopes_of_its_records()
	{
		if (!_workspace_scheduled_line_site()) {
			return;
		}

		foreach (array('Plain' => 'contact_groups:read', 'Order' => 'orders:read', 'Moved' => 'contact_groups:read') as $name => $scope) {
			$row = _workspace_scheduled_line_row($name);
			pg_assert_true(_workspace_scheduled_line_named($row, array($scope)), $name);
			pg_assert_same('Scheduled action “' . $name . '” was skipped.', \PgScheduledLine\ws_scheduled_lines_as_read(array('id' => 9), array($row), array('workspace:read'))[0]['body']);
			pg_assert_true(_workspace_scheduled_line_named($row, null), 'a person who sees them all');
		}

		pg_assert_true(_workspace_scheduled_line_named(_workspace_scheduled_line_row('Free'), array()), 'no record');
	}

	// A person reads what the steps said where they may see every record it
	// may name, whatever scopes the application they read with has.
	function test_workspace_scheduled_line_by_what_a_person_may_see()
	{
		if (!_workspace_scheduled_line_site()) {
			return;
		}

		\PgScheduledLine\Site::$whole = array();
		$plain = _workspace_scheduled_line_row('Plain');

		foreach (array('Plain', 'Order', 'Moved') as $name) {
			pg_assert_true(!_workspace_scheduled_line_named(_workspace_scheduled_line_row($name), null), $name);
		}

		pg_assert_true(_workspace_scheduled_line_named(_workspace_scheduled_line_row('Free'), null), 'no record');
		pg_assert_true(!_workspace_scheduled_line_named($plain, array('contact_groups:read')), 'the scope alone');

		// The right given later, and taken away again.
		\PgScheduledLine\Site::$open = array('contact_group' => array(5));
		pg_assert_true(_workspace_scheduled_line_named($plain, null), 'the one record');
		pg_assert_true(_workspace_scheduled_line_named(_workspace_scheduled_line_row('Moved'), null), 'in a flow');
		pg_assert_true(!_workspace_scheduled_line_named(_workspace_scheduled_line_row('Order'), null), 'another kind');
		pg_assert_true(!_workspace_scheduled_line_named($plain, array()), 'an application without the scope');
		\PgScheduledLine\Site::$open = array('contact_group' => array(6));
		pg_assert_true(!_workspace_scheduled_line_named($plain, null), 'another record');
	}

	// What a person sees of the records named by id, by a tag, and by a
	// field that points at another.
	function test_workspace_scheduled_line_records_a_person_may_see()
	{
		if (!_workspace_scheduled_line_site()) {
			return;
		}

		$box = function ($kind, $config) {
			return array('nodes' => array(array('id' => 'a', 'kind' => $kind, 'config' => $config)), 'edges' => array());
		};
		$held = function ($graph) {
			$person = \PgScheduledLine\ws_flow_person_reads(array('id' => 9), array($graph));

			return (bool) ws_flow_boxes_unread($graph, $person['whole'], null, array(), $person['records']);
		};
		$rule = function ($record, $id, $field) {
			return array('rule' => array('type' => 'record', 'record' => $record, 'id' => $id, 'field' => $field, 'op' => 'eq', 'value' => '1'));
		};
		$points = '';

		foreach (ws_scheduled_record_types()['contact']['fields'] + ws_scheduled_record_types()['product']['fields'] as $name => $field) {
			$points = $points ?: ((ws_change_names_kind('product', $name) !== '') ? $name : '');
		}

		\PgScheduledLine\Site::$whole = array();
		$task = $box('condition', $rule('task', 3, 'status'));
		$tag = $box('post', array('body' => 'See <#task:3>.'));
		$pointing = $box('condition', $rule('product', 3, $points));
		$group = $box('contact_group', array('group_id' => 3));

		foreach (array($task, $tag, $pointing, $group) as $graph) {
			pg_assert_true($held($graph), $graph['nodes'][0]['kind'] . ' of nobody');
		}

		\PgScheduledLine\Site::$open = array('task' => array(3), 'product' => array(3), 'contact_group' => array(3));
		pg_assert_true(!$held($task), 'a task they see');
		pg_assert_true(!$held($group), 'a group they see');
		pg_assert_true($held($tag), 'a tag is asked as it is drawn');
		pg_assert_true($points !== '', 'a field that points at a record');
		pg_assert_true($held($pointing), 'its field may name another');
		pg_assert_true($held($box('condition', $rule('task', '{{trigger.id}}', 'status'))), 'a record a value gives');

		\PgScheduledLine\Site::$open = array('tag' => array(3));
		pg_assert_true(!$held($tag), 'a tag they see');
		pg_assert_true($held($task), 'the tag opens the text alone');
	}

	// Only the line of a run is one, and a part of a row is read whole first.
	function test_workspace_scheduled_line_which_rows()
	{
		if (!_workspace_scheduled_line_site()) {
			return;
		}

		$row = _workspace_scheduled_line_row('Plain');
		\PgScheduledLine\Site::$db->exec("INSERT INTO ws_messages VALUES (3, 'system', 1, 9000), (4, 'message', 1, 9000)");

		pg_assert_true(_workspace_scheduled_line_named(array('kind' => 'message') + $row, array()), 'a person wrote it');
		pg_assert_true(!_workspace_scheduled_line_named(array('id' => 3, 'body' => $row['body']), array()), 'a part of the line');
		pg_assert_true(_workspace_scheduled_line_named(array('id' => 4, 'body' => $row['body']), array()), 'a part of a message');
		pg_assert_true(!_workspace_scheduled_line_named(array('id' => 9, 'body' => $row['body'])), 'a message that is gone');
		pg_assert_same('Zelda joined.', \PgScheduledLine\ws_scheduled_lines_as_read(array('id' => 9), array(array('body' => 'Zelda joined.') + $row), array())[0]['body']);
	}

	// Not sure which action, or what it did then: no name.
	function test_workspace_scheduled_line_neutral_when_not_sure()
	{
		$cases = array(
			'renamed'            => array("UPDATE ws_scheduled_actions SET name = 'Other', updated_at = 20000 WHERE id = 1", 'Plain', false),
			'another so named'   => array("UPDATE ws_scheduled_actions SET name = 'Plain', updated_at = 20000 WHERE id = 2", 'Plain', false),
			'two so named'       => array("UPDATE ws_scheduled_actions SET name = 'Plain' WHERE id = 2", 'Plain', false),
			'changed after'      => array("UPDATE ws_scheduled_actions SET rules = '[]', updated_at = 20000 WHERE id = 1", 'Plain', false),
			'changed as it ran'  => array("UPDATE ws_scheduled_actions SET updated_at = 8900 WHERE id = 1", 'Plain', false),
			'changed before'     => array("UPDATE ws_scheduled_actions SET updated_at = 5000 WHERE id = 1", 'Plain', true),
			'made later'         => array("UPDATE ws_scheduled_actions SET created_at = 20000, updated_at = 20000 WHERE id = 2", 'Plain', true),
			'gone'               => array("DELETE FROM ws_scheduled_actions WHERE id = 1", 'Plain', false),
			'cannot be read'     => array("UPDATE ws_flow_versions SET graph = 'x'", 'Moved', false),
			'flow gone'          => array("DELETE FROM ws_flows", 'Moved', false),
			'published after'    => array("UPDATE ws_flow_versions SET n = 2, published_at = 20000", 'Moved', false),
			'published before'   => array("UPDATE ws_flow_versions SET n = 2", 'Moved', true),
			'an older run ended' => array("UPDATE ws_flow_versions SET n = 2; INSERT INTO ws_flow_runs VALUES (1, 7, 99, 8999)", 'Moved', false),
			'its words in the name' => array("UPDATE ws_scheduled_actions SET name = 'Plain” was skipped: x' WHERE id = 1", 'Plain” was skipped: x', false),
		);

		foreach ($cases as $case => $given) {
			if (!_workspace_scheduled_line_site()) {
				return;
			}

			\PgScheduledLine\Site::$db->exec($given[0]);
			pg_assert_same($given[2], _workspace_scheduled_line_named(_workspace_scheduled_line_row($given[1])), $case);
		}
	}

	// A line keeps the language it was written in.
	function test_workspace_scheduled_line_in_every_language()
	{
		foreach (array('ran', 'was skipped', 'failed') as $how) {
			$key = 'Scheduled action “{var:1}” ' . $how . ': {var:2}';
			$texts = array('en' => $key);

			foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*/s.json') as $file) {
				$texts[basename(dirname($file))] = json_decode(file_get_contents($file), true)[$key] ?? '';
			}

			pg_assert_true(count($texts) > 4, 'the languages');

			foreach ($texts as $language => $text) {
				$parts = ws_scheduled_line_parts(str_replace(array('{var:1}', '{var:2}'), array('Plain', 'Zelda'), $text));
				pg_assert_same('Plain', $parts['name'] ?? null, $language . ' ' . $how);
				pg_assert_same(0, preg_match('/Zelda|:/u', $parts['said']), $language . ' ' . $how);
			}
		}
	}

	// One look-up for a list of any length, and none for one without a line.
	function test_workspace_scheduled_line_one_lookup_for_a_list()
	{
		if (!_workspace_scheduled_line_site()) {
			return;
		}

		$rows = array();

		for ($i = 0; $i < 200; $i++) {
			$rows[] = _workspace_scheduled_line_row(($i % 2) ? 'Moved' : 'Plain', 9000 + $i);
		}

		\PgScheduledLine\ws_scheduled_lines_as_read(array('id' => 9), $rows, array());
		pg_assert_same(2, \PgScheduledLine\Site::$asked);
		pg_assert_same(0, \PgScheduledLine\Site::$opened, 'kinds opened whole');

		\PgScheduledLine\Site::$whole = array();
		\PgScheduledLine\ws_scheduled_lines_as_read(array('id' => 9), $rows, null);
		pg_assert_same(1, \PgScheduledLine\Site::$opened, 'once a kind');

		\PgScheduledLine\Site::$asked = 0;
		\PgScheduledLine\ws_scheduled_lines_as_read(array('id' => 9), array(array('body' => 'Hello') + $rows[0]), array());
		pg_assert_same(0, \PgScheduledLine\Site::$asked);
	}

	// Every door that gives a channel's words asks.
	function test_workspace_scheduled_line_wired()
	{
		foreach (array('ws_rows_as_read', 'ws_change_scoped_message', 'ws_api_messages_present') as $function) {
			pg_assert_true(strpos(pg_test_function_source($function), 'ws_scheduled_lines_as_read(') !== false, $function);
		}
	}
}
