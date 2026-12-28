<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a channel is told about a change: never more than each of
 * its readers could open on the record itself
 * (includes/workspace/change_open.php), run over tables of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgChangeOpen {

	if (!defined('PG_TEST_RUNNER')) {
		exit;
	}

	/** The tables, and how often they were asked. */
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

	function db_item($sql)
	{
		return db_items($sql)[0] ?? null;
	}

	function db_value($sql)
	{
		$row = db_item($sql);

		return is_array($row) ? reset($row) : null;
	}

	function db_values($sql)
	{
		return array_map('current', db_items($sql));
	}

	function db_q($sql, $values = array())
	{
		$asked = Site::$db->prepare($sql);

		foreach ($values as $at => $value) {
			$asked->bindValue($at + 1, $value);
		}

		return $asked->execute();
	}

	function e($value) { return \SQLite3::escapeString((string) $value); }
	function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' NOT IN (9, 10)'; }

	function pg_folder_hidden($id, $person = null) { return false; }

	function pg_folder_access_tree()
	{
		$rows = array();

		foreach (db_items('SELECT folder_id, folder_parent, folder_access_control_type FROM folder') as $row) {
			$rows[(int) $row['folder_id']] = $row;
		}

		return array('rows' => $rows, 'bin' => 9);
	}

	function pg_page_draft_folder_id($create = false) { return 8; }
	function pg_files_not_chat_sql($column) { return ''; }
	function pg_files_public_sql() { return \pg_files_public_sql_for(\pg_folder_public_ids(pg_folder_access_tree()['rows'], 9)); }
	function pg_user_has_erp_columns() { return true; }
	function pg_user_has_erp_readonly_column() { return true; }
	function ws_team_condition() { return "((u.user_role < 3) OR (u.manage_workspace = 1)) AND (p.excluded IS NULL OR p.excluded = 0)"; }
	function ws_guests_ready() { return true; }
	function ws_channel($id) { return db_item("SELECT * FROM ws_channels WHERE id = '" . (int) $id . "'"); }
	function ws_channels_by_ids($ids) { return array_column(db_items('SELECT * FROM ws_channels WHERE id IN (' . implode(',', $ids) . ')'), null, 'id'); }
	function ws_thread_parent_channel($channel) { return ws_channel($channel['parent']); }
	function ws_channel_membership($channel_id, $user_id) { return db_item("SELECT * FROM ws_channel_members WHERE channel_id = '" . (int) $channel_id . "' AND user_id = '" . (int) $user_id . "'"); }
	function ws_can_read_channel($viewer, $channel) { return is_array($channel) && (($channel['kind'] === 'public') || ws_channel_membership($channel['id'], $viewer['id'])); }
	function ws_ai_content_menu_access($viewer, $menu_id) { return ($viewer['role'] < 3) || ((int) $menu_id === 1); }

	/**
	 * Who opens these files (includes/workspace/file_readers.php, tried in
	 * tests/workspace_file_readers_test.php): here whoever reaches the folder.
	 */
	function ws_files_open_to_all($people, $ids)
	{
		return $ids && (count(db_items('SELECT id FROM files WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')) === count(array_unique($ids)));
	}

	function ws_file_ids_opened($viewer, $ids)
	{
		return array_map('intval', $ids);
	}

	/** The rights that are read here, without the modules' switches. */
	function ws_viewer_rights($viewer, $user)
	{
		foreach (array('ecommerce', 'forms', 'contacts', 'calendars', 'emails', 'erp') as $right) {
			$viewer[$right] = ($viewer['role'] < 3) || !empty($user['manage_' . $right]);
		}

		return $viewer + array('users' => $viewer['role'] < 3, 'designs' => $viewer['role'] <= 1);
	}

	/** The rights of the kinds, whatever tables the test's site has. */
	function ws_change_types()
	{
		$rights = array('product' => 'ecommerce', 'order' => 'ecommerce', 'gift_card' => 'ecommerce', 'user' => 'users', 'form' => 'forms', 'record_new' => 'forms', 'record_translation' => 'forms',
			'calendar_event' => 'calendars', 'calendar' => 'calendars', 'event_location' => 'calendars', 'contact' => 'contacts', 'contact_group' => 'contacts',
			'group_members' => 'contacts', 'campaign' => 'emails', 'common_region' => 'designs', 'record_review_date' => 'forms', 'page' => '', 'file' => '');
		$tables = array('page' => array('table' => 'page', 'key' => 'page_id', 'names' => array('page_name')), 'file' => array('table' => 'files', 'names' => array('name')),
			'calendar_event' => array('table' => 'calendar_events', 'names' => array('name')),
			'product' => array('label' => 'Product', 'fields' => array('price' => array('money', 0, 'Price', 'price'))));

		return array_replace_recursive(array_map(function ($right) {
			return array('right' => $right);
		}, $rights), $tables);
	}

	/** For the user role alone: the one booking they reach. */
	function ws_change_allowed($viewer, $type, $id = 0)
	{
		return ($viewer['role'] < 3) || (($type === 'booking') && ((int) $id === 1));
	}

	/** What the site shows now, as includes/fn/site_records.php answers. */
	class Shown
	{
		public static $products = array();
		public static $events = array();
		public static $fails = false;
		public static $asked = 0;
	}

	function pg_site_products_shown($ids)
	{
		Shown::$asked++;

		if (Shown::$fails) {
			throw new \Error('no catalog');
		}

		return array_intersect_key(Shown::$products, array_flip($ids));
	}

	function pg_site_events_shown($ids)
	{
		Shown::$asked++;

		return array_intersect_key(Shown::$events, array_flip($ids));
	}
}

namespace {

	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
	require_once(__DIR__ . '/helpers/source_reader.php');
	require_once(__DIR__ . '/helpers/function_text.php');

	/**
	 * The site the tests ask about. People: 1 administrator, 2 manager, 3 and
	 * 4 users in the team (3 with every module's right, 4 with none), 5
	 * outside the team. Folders: 1 open to all, 2 under it, 3 members only, 4
	 * under that, 5 open but archived, 8 the drafts, 9 the bin, 10 in the
	 * bin. Channels: 10 private (1, 2, 3), 11 private (1, 4), 12 open to the
	 * team, 13 open and shared with a guest, 14 a guest's room, 15 a
	 * discussion of 12, 16 private with managers alone, 17 a share that
	 * ended, 18 private with 1 and 3. Calendars: 1 user 3's, 2 nobody's of
	 * the user role. Contact groups: 1 and 4 user 3's, 2 user 4's; contact 4
	 * is in none. Campaigns: 1 made by user 3, 2 by 4, 3 by 1.
	 */
	function _workspace_change_open_site()
	{
		if (!class_exists('SQLite3')) {
			pg_assert_true(true, 'no SQLite here');

			return false;
		}

		if (!function_exists('PgChangeOpen\ws_change_readers_open')) {
			$own = array_keys(pg_test_functions_of_file('includes/workspace/change_open.php'));

			pg_test_functions_define(array_merge($own, array('ws_change_in_folder', 'ws_change_decision_named', 'ws_change_sees', 'ws_change_sees_many', 'ws_change_place_reached', 'ws_change_calendar_access', 'ws_bulk_reached', 'ws_bulk_match', 'pg_folder_rights_kept', 'pg_folder_rights_drop', 'pg_folder_rights_id', 'pg_folder_rights_of', 'pg_folder_rights_parent', 'pg_folder_rights_way_up', 'pg_folder_edit_access', 'ws_task_whole_kept', 'ws_change_calendar_event_dates_keep')), 'PgChangeOpen');
		}

		$db = new SQLite3(':memory:');
		$db->exec("CREATE TABLE user (user_id INTEGER, user_role INTEGER, user_manage_ecommerce INTEGER, user_manage_forms INTEGER, user_manage_contacts INTEGER, user_manage_calendars INTEGER,
				user_manage_emails INTEGER, manage_erp INTEGER, manage_erp_cash INTEGER, manage_erp_readonly INTEGER, manage_workspace INTEGER);
			INSERT INTO user VALUES (1,0,0,0,0,0,0,0,0,0,0), (2,2,0,0,0,0,0,0,0,0,0), (3,3,1,1,1,1,1,1,0,0,1), (4,3,0,0,0,0,0,0,0,0,1), (5,3,0,0,0,0,0,0,0,0,0);
			CREATE TABLE ws_profiles (user_id INTEGER, excluded INTEGER);
			CREATE TABLE ws_channels (id INTEGER, kind TEXT, parent INTEGER, created_by INTEGER);
			INSERT INTO ws_channels VALUES (10,'private',0,1), (11,'private',0,1), (12,'public',0,1), (13,'public',0,1), (14,'guest',0,1), (15,'thread',12,1), (16,'private',0,1), (17,'private',0,1), (18,'private',0,1), (19,'assistant',0,1);
			CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER);
			INSERT INTO ws_channel_members VALUES (10,1), (10,2), (10,3), (11,1), (11,4), (14,1), (15,1), (16,1), (16,2), (17,1), (18,1), (18,3), (19,1);
			CREATE TABLE ws_guests (id INTEGER, channel_id INTEGER, ended_at INTEGER);
			INSERT INTO ws_guests VALUES (1,13,0), (2,14,0), (3,17,99);
			CREATE TABLE ws_tasks (id INTEGER, channel_id INTEGER);
			INSERT INTO ws_tasks VALUES (1,10), (2,12), (3,0), (4,11), (5,12);
			CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_access_control_type TEXT, folder_archived TEXT);
			INSERT INTO folder VALUES (1,0,'public','0'), (2,1,'','0'), (3,1,'private','0'), (4,3,'','0'), (5,1,'public','1'), (8,1,'private','0'), (9,1,'','0'), (10,9,'public','0');
			CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT);
			INSERT INTO aclfolder VALUES (3,3,2,'0000-00-00'), (4,3,1,'0000-00-00');
			CREATE TABLE page (page_id INTEGER, page_folder INTEGER, page_name TEXT);
			INSERT INTO page VALUES (1,2,'winter-a'), (2,4,'winter-b'), (3,8,'draft'), (4,10,'old'), (5,5,'past'), (6,4,'spring');
			CREATE TABLE files (id INTEGER, folder INTEGER, attachment TEXT, design TEXT, name TEXT);
			INSERT INTO files VALUES (1,2,'0','0','a.png'), (2,4,'0','0','b.png'), (3,2,'1','0','c.png'), (4,9,'0','0','d.png'), (5,4,'0','1','e.css');
			CREATE TABLE calendar_events (id INTEGER, name TEXT);
			INSERT INTO calendar_events VALUES (1,'Fair'), (2,'Board'), (3,'Fair and board'), (4,'In none');
			CREATE TABLE calendar_events_calendars_xref (calendar_event_id INTEGER, calendar_id INTEGER);
			INSERT INTO calendar_events_calendars_xref VALUES (1,1), (2,2), (3,1), (3,2);
			CREATE TABLE users_calendars_xref (user_id INTEGER, calendar_id INTEGER);
			INSERT INTO users_calendars_xref VALUES (3,1);
			CREATE TABLE users_contact_groups_xref (user_id INTEGER, contact_group_id INTEGER);
			INSERT INTO users_contact_groups_xref VALUES (3,1), (3,4), (4,2);
			CREATE TABLE contacts_contact_groups_xref (contact_id INTEGER, contact_group_id INTEGER);
			INSERT INTO contacts_contact_groups_xref VALUES (1,1), (1,4), (2,2), (3,1), (3,2);
			CREATE TABLE email_campaigns (id INTEGER, created_user_id INTEGER);
			INSERT INTO email_campaigns VALUES (1,3), (2,4), (3,1);
			CREATE TABLE content_review (item_kind TEXT, item_id INTEGER, user_id INTEGER);
			INSERT INTO content_review VALUES ('page',2,3), ('page',6,4), ('page',1,3), ('record',2,3), ('record',1,3);
			CREATE TABLE forms (id INTEGER, page_id INTEGER);
			INSERT INTO forms VALUES (1,1), (2,2);
			CREATE TABLE products (id INTEGER, enabled INTEGER);
			INSERT INTO products VALUES (1,1), (2,0);
			CREATE TABLE comments (id INTEGER, page_id INTEGER, published INTEGER, item_type TEXT, item_id INTEGER);
			INSERT INTO comments VALUES (1,1,1,'',0), (2,1,0,'',0), (3,2,1,'',0), (4,1,1,'product',1), (5,1,1,'product',2), (6,1,1,'submitted_form',1);");
		\PgChangeOpen\Site::$db = $db;
		\PgChangeOpen\pg_folder_rights_drop('INSERT INTO aclfolder');
		\PgChangeOpen\Site::$asked = 0;

		return true;
	}

	/** What channel $channel_id is told, asked as the administrator applies it. */
	function _workspace_change_open_named($type, $record, $channel_id, $change = array())
	{
		return \PgChangeOpen\ws_change_decision_named(array('id' => 1), $type, $record, \PgChangeOpen\ws_channel($channel_id), $change);
	}

	/** The channels of the site that are told a record's name and values. */
	function _workspace_change_open_where($type, $record, $change = array())
	{
		return array_values(array_filter(range(10, 18), function ($id) use ($type, $record, $change) {
			return _workspace_change_open_named($type, $record, $id, $change);
		}));
	}

	// A memory, a note, a Word file and a file of a channel: in that channel
	// and its discussions, and in the person's own talk.
	function test_workspace_change_open_kept_in_a_channel()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		foreach (ws_change_decision_kinds_alone() as $type) {
			$values = array('channel_id' => 12, 'title' => 'Plan', 'body' => 'Words', 'text' => 'Words');
			$change = array('action' => 'create', 'id' => 7, 'values' => $values);
			pg_assert_same(array(12, 15), _workspace_change_open_where($type, $values, $change), $type);
			pg_assert_same(array(10), _workspace_change_open_where($type, array('channel_id' => 10) + $values, array('values' => array('channel_id' => 10) + $values) + $change), $type);
			pg_assert_true(_workspace_change_open_named($type, $values, 19, $change), $type . ' in the own talk');

			$types = array($type => array('label' => 'Kept', 'tag' => '', 'names' => array('title'), 'fields' => array('title' => array('text', 200, 'Title', 'title'))));
			$fields = array(array('name' => 'title', 'from' => null, 'to' => 'Plan'));
			$body = ws_change_decision_text($types, $type, 'create', $fields, $values, null, 7, array('ok' => true), '', false)['body'];
			pg_assert_same(trim(lang(array('string' => '{var:1} was added on Claude\'s proposal. {var:2}', 'vars' => array('Kept', '')))), $body, $type . ' by its kind alone');
			pg_assert_same('Kept', ws_change_undo_name($types[$type], $type, 'delete', array(), array('title' => 'Plan'), 7, '', false));
			pg_assert_same('Kept', ws_change_said_name($types[$type], $type, 'delete', array(), array('title' => 'Plan'), 7, '', false));
			pg_assert_same(array(12), \PgChangeOpen\ws_change_places($type, null, array('values' => $values)));
		}
	}

	// A task and what is on it: in its channel, and among the team while that
	// one is open; a task without a channel in no channel.
	function test_workspace_change_open_tasks()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$team = array(10, 11, 12, 15, 16, 17, 18);
		$places = array(1 => array(10), 2 => $team, 3 => array(), 4 => array(11), 77 => array());

		foreach ($places as $id => $where) {
			foreach (array('task', 'task_item', 'task_repeat', 'task_restore', 'task_handover', 'task_timer') as $type) {
				pg_assert_same($where, _workspace_change_open_where($type, array('id' => $id, 'title' => 'Secret'), array('id' => $id)), $type . ' ' . $id);
			}

			foreach (array('task_note', 'task_file', 'task_note_edit', 'task_time') as $type) {
				pg_assert_same($where, _workspace_change_open_where($type, array('task_id' => array($id)), array('action' => 'create', 'id' => 9)), $type . ' on ' . $id);
				pg_assert_same($where, _workspace_change_open_where($type, array('id' => 9, 'task_id' => $id), array('id' => 9)), $type . ' row on ' . $id);
			}
		}

		pg_assert_same(array(11), _workspace_change_open_where('task_copy', array('task_id' => array(2)), array('action' => 'create', 'id' => 4)), 'the task copied and its copy, which stands in 11');
		pg_assert_same($team, _workspace_change_open_where('task_copy', array('task_id' => array(2)), array('action' => 'create', 'id' => 5)));
		pg_assert_true(_workspace_change_open_named('task', array('id' => 3), 19, array('id' => 3)), 'the own talk');
	}

	// A channel's own settings and its board.
	function test_workspace_change_open_channel()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		foreach (array('channel', 'board_statuses', 'board_import') as $type) {
			pg_assert_same(array(11), _workspace_change_open_where($type, array('id' => 11), array('id' => 11)), $type);
			pg_assert_same(array(10, 11, 12, 15, 16, 17, 18), _workspace_change_open_where($type, array('id' => 12), array('id' => 12)), $type);
		}

		pg_assert_same(array(11), _workspace_change_open_where('board_column', array('id' => 1, 'channel_id' => 11)));
	}

	// Where a guest reads along, what lies in the channel is not told either:
	// a guest opens the conversation, not its notes, memory, files or board.
	function test_workspace_change_open_a_guest_reads_along()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		\PgChangeOpen\Site::$db->exec('INSERT INTO ws_tasks VALUES (13,13), (14,14)');

		foreach (array(13, 14) as $channel_id) {
			$record = array('id' => $channel_id, 'channel_id' => $channel_id, 'task_id' => $channel_id);
			$lists = ws_change_decision_kinds();

			foreach (array_merge($lists['shared'], $lists['place'], $lists['team'], $lists['open'], $lists['own']) as $type) {
				pg_assert_false(_workspace_change_open_named($type, $record, $channel_id, array('id' => $channel_id)), $type . ' in ' . $channel_id);
			}
		}

		$types = array('board_column' => array('label' => 'Column', 'tag' => '', 'names' => array('name'), 'fields' => array('name' => array('text', 80, 'Name', 'name'))));
		$fields = array(array('name' => 'name', 'from' => 'Waiting for Ada', 'to' => 'Paid by Ada'));
		$body = ws_change_decision_text($types, 'board_column', 'update', $fields, array('name' => 'Paid by Ada'), array('id' => 4, 'name' => 'Waiting for Ada'), 4, array('ok' => true), '', false)['body'];
		pg_assert_false(strpos($body, 'Ada') !== false, 'a column by its kind and number');

		// The share ended: the channel is the team's again.
		\PgChangeOpen\Site::$db->exec('UPDATE ws_guests SET ended_at = 99 WHERE channel_id = 13');
		pg_assert_true(_workspace_change_open_named('memory', array('channel_id' => 13), 13));
	}

	// Pages, files and comments: whole where every visitor opens them, before
	// and after the change; the same in every channel.
	function test_workspace_change_open_on_the_site()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$all = range(10, 18);
		$page = function ($type, $folder, $id, $action = 'update') {
			return _workspace_change_open_where($type, array('id' => $id, 'page_folder' => $folder), array('action' => $action, 'id' => $id));
		};

		foreach (array('page', 'page_text', 'translation', 'page_restore', 'page_times', 'review_date') as $type) {
			pg_assert_same($all, $page($type, 2, 1), $type . ' on the site');
			pg_assert_same(array(), $page($type, 4, 2), $type . ' in a folder with access');
			pg_assert_same(array(), $page($type, 8, 3), $type . ' of a draft');
			pg_assert_same(array(), $page($type, 5, 5), $type . ' in an archived folder');
			pg_assert_same(array(), $page($type, 4, 1), $type . ' that came from such a folder');
			pg_assert_same(array(), $page($type, 2, 2), $type . ' that went into one');
			pg_assert_same(array(), $page($type, 2, 99), $type . ' that is gone');
		}

		pg_assert_same($all, $page('page', 2, 4, 'delete'), 'a deleted page, by where it lay');
		pg_assert_same(array(), $page('page', 4, 4, 'delete'));
		pg_assert_same($all, $page('page_publish', 8, 1), 'published now');
		pg_assert_same(array(), $page('page_publish', 2, 3), 'taken off');

		foreach (array('page_new', 'form_new') as $type) {
			pg_assert_same(array(), _workspace_change_open_where($type, array('title' => 'New'), array('action' => 'create', 'id' => 3)), $type . ' is a draft');
		}

		$file = function ($folder, $attachment, $id, $action = 'update') {
			return _workspace_change_open_where('file', array('id' => $id, 'folder' => $folder, 'attachment' => $attachment), array('action' => $action, 'id' => $id));
		};
		pg_assert_same($all, $file(2, '0', 1));
		pg_assert_same(array(), $file(4, '0', 2));
		pg_assert_same(array(), $file(2, '1', 3), 'a file sent with a form');
		pg_assert_same($all, $file(2, '0', 4, 'delete'));
		pg_assert_same(array(), $file(4, '0', 4, 'delete'));
		pg_assert_same($all, _workspace_change_open_where('file', array('name' => 'a.png'), array('action' => 'create', 'id' => 1)));

		foreach (array(1 => $all, 2 => array(), 3 => array(), 4 => $all, 5 => array(), 6 => array()) as $id => $where) {
			$row = \PgChangeOpen\db_item('SELECT * FROM comments WHERE id = ' . $id);
			pg_assert_same($where, _workspace_change_open_where('comment', $row, array('id' => $id)), 'comment ' . $id);
			pg_assert_same($where, _workspace_change_open_where('comment', $row, array('action' => 'delete', 'id' => $id)), 'comment ' . $id . ' deleted');
		}
	}

	// A kind with a right: where every reader holds it and reaches the
	// record; never where a guest reads along.
	function test_workspace_change_open_by_the_readers_rights()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		foreach (array('product', 'order', 'gift_card') as $type) {
			pg_assert_same(array(10, 16, 17, 18), _workspace_change_open_where($type, array('id' => 4), array('id' => 4)), $type);
		}

		pg_assert_same(array(16, 17), _workspace_change_open_where('user', array('id' => 4)), 'the managers\' own');
		pg_assert_same(array(17), _workspace_change_open_where('common_region', array('id' => 4)), 'the designers\'');
		pg_assert_same(array(16, 17), _workspace_change_open_where('form', array('id' => 1), array('id' => 1)), 'a form\'s folder is asked too');
		pg_assert_same(array(10, 16, 17, 18), _workspace_change_open_where('form', array('id' => 2), array('id' => 2)), 'and may be given');
		pg_assert_same(array(10, 16, 17, 18), _workspace_change_open_where('calendar_event', array('id' => 1), array('id' => 1)));
		pg_assert_same(array(16, 17), _workspace_change_open_where('calendar_event', array('id' => 2), array('id' => 2)));
		pg_assert_same(array(10, 11, 12, 15, 16, 17, 18), _workspace_change_open_where('plan_item', array('id' => 4)), 'the team\'s plan');
		pg_assert_same(range(10, 18), _workspace_change_open_where('setting', array('id' => 1)));

		// A person taken out of the team reads nothing any more.
		\PgChangeOpen\Site::$db->exec('INSERT INTO ws_profiles VALUES (4, 1)');
		pg_assert_same(array(10, 11, 12, 15, 16, 17, 18), _workspace_change_open_where('product', array('id' => 4)));

		// An answer that did not come says nothing.
		\PgChangeOpen\Site::$db->exec('DROP TABLE ws_channel_members');
		pg_assert_false(@_workspace_change_open_named('product', array('id' => 4), 10));
	}

	// The readers and the place are read once, however many records.
	function test_workspace_change_open_asks_once_for_many()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		foreach (array('product' => array(10, true), 'task' => array(10, false), 'page' => array(12, false), 'file' => array(12, false), 'calendar_event' => array(10, false)) as $type => $expected) {
			$channel = \PgChangeOpen\ws_channel($expected[0]);
			\PgChangeOpen\Site::$asked = 0;
			pg_assert_same($expected[1], \PgChangeOpen\ws_change_decision_named(array('id' => 1), $type, null, $channel, array('action' => 'update', 'ids' => range(1, 200))), $type);
			pg_assert_true(\PgChangeOpen\Site::$asked <= 5, $type . ' asked ' . \PgChangeOpen\Site::$asked . ' times');
		}

		pg_assert_true(_workspace_change_open_named('task', null, 10, array('ids' => array(1, 2))), 'tasks of this channel and an open one');
		pg_assert_false(_workspace_change_open_named('task', null, 10, array('ids' => array(1, 4))), 'one of another private channel');
		pg_assert_true(_workspace_change_open_named('page', null, 12, array('ids' => array(1))));
	}

	// The card of a record not made yet asks the folder it will lie in, as
	// the record itself once made.
	function test_workspace_change_open_card_of_a_new_record_asks_its_place()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$three = array('id' => 3, 'role' => 3, 'member' => true, 'forms' => true, 'designs' => false);
		$four = array('id' => 4, 'role' => 3, 'member' => true, 'forms' => true, 'designs' => false);
		$manager = array('id' => 2, 'role' => 2, 'member' => true, 'forms' => true);
		// The form's page or the folder: one user 3 edits, one they do not.
		$lies = array(
			'record_new' => array('forms', 'form', 2, 1),
			'form'       => array('forms', 'form_id', 2, 1),
			'file'       => array('', 'folder_id', 4, 2),
			'folder'     => array('', 'parent_id', 4, 1),
			'menu_item'  => array('', 'menu_id', 1, 2),
		);

		foreach ($lies as $type => $case) {
			list($right, $field, $theirs, $other) = $case;
			$row = function ($place) use ($type, $field) {
				return array('record_id' => 0, 'requested_by' => 1, 'record_type' => $type, 'fields' => json_encode($place ? array(array('name' => $field, 'from' => null, 'to' => $place)) : array()));
			};

			pg_assert_true(\PgChangeOpen\ws_change_sees($three, $type, $right, $row($theirs)), $type . ' in their folder');
			pg_assert_false(\PgChangeOpen\ws_change_sees($three, $type, $right, $row($other)), $type . ' in another');
			pg_assert_false(\PgChangeOpen\ws_change_sees($three, $type, $right, $row(0)), $type . ' that names none');
			pg_assert_true(\PgChangeOpen\ws_change_sees($manager, $type, $right, $row($other)), $type . ' for a manager');
			pg_assert_true(\PgChangeOpen\ws_change_sees($four, $type, $right, array('requested_by' => 4) + $row($other)), $type . ' for the person who asked');

			if ($type !== 'menu_item') {
				pg_assert_false(\PgChangeOpen\ws_change_sees($four, $type, $right, $row($theirs)), $type . ' with a right to look only');
				pg_assert_true(\ws_change_in_folder($type), $type);
			}
		}

		// Made, the same folder is asked.
		pg_assert_true(\PgChangeOpen\ws_change_sees($three, 'record_new', 'forms', array('record_id' => 2, 'requested_by' => 1, 'fields' => '[]')));
		pg_assert_false(\PgChangeOpen\ws_change_sees($three, 'record_new', 'forms', array('record_id' => 1, 'requested_by' => 1, 'fields' => '[]')));

		// A new page waits among the drafts.
		foreach (array('page_new', 'form_new') as $type) {
			$row = array('record_id' => 0, 'requested_by' => 1, 'fields' => json_encode(array(array('name' => 'folder', 'to' => 4))));
			pg_assert_false(\PgChangeOpen\ws_change_sees($three, $type, '', $row), $type);
			pg_assert_true(\PgChangeOpen\ws_change_sees($manager, $type, '', $row), $type);
		}

		\PgChangeOpen\Site::$db->exec("INSERT INTO aclfolder VALUES (3,8,2,'0000-00-00')");
		\PgChangeOpen\pg_folder_rights_drop('INSERT INTO aclfolder');
		pg_assert_true(\PgChangeOpen\ws_change_sees($three, 'page_new', '', array('record_id' => 0, 'requested_by' => 1, 'fields' => json_encode(array(array('name' => 'folder', 'to' => 4))))));
		pg_assert_false(\PgChangeOpen\ws_change_sees($three, 'page_new', '', array('record_id' => 0, 'requested_by' => 1, 'fields' => json_encode(array(array('name' => 'folder', 'to' => 2))))));

		// The kinds made with a field that names a folder or a form are all
		// asked.
		foreach (pg_test_ws_change_types() + ws_change_types() as $type => $kind) {
			foreach (array_keys(($kind['fields'] ?? array()) + ($kind['create'] ?? array())) as $name) {
				if (in_array('create', (array) ($kind['actions'] ?? array()), true) && in_array($name, array('folder', 'folder_id', 'parent_id', 'form_id'), true)
					&& !in_array($type, array('menu_item', 'product_group', 'variant_set', 'channel_file'), true)) {
					pg_assert_true(ws_change_in_folder($type), $type . '.' . $name);
				}
			}
		}
	}

	/** One reader of the user role with every module's right, and others. */
	function _workspace_change_open_viewers()
	{
		$right = array('member' => true, 'forms' => true, 'calendars' => true, 'contacts' => true, 'emails' => true, 'designs' => false);

		return array(
			'manager' => array('id' => 2, 'role' => 2) + $right,
			'given'   => array('id' => 3, 'role' => 3) + $right,
			'other'   => array('id' => 4, 'role' => 3) + $right,
			'guest'   => array('id' => 0, 'role' => 3, 'member' => false),
		);
	}

	/**
	 * Whoever asked for a change reads its card by the record's right, a new
	 * one always; a manager reads what their role opens.
	 */
	function _workspace_change_open_asked($type, $right, $row, $sees, $name)
	{
		foreach (array_diff_key(_workspace_change_open_viewers(), array('guest' => 1)) as $who => $viewer) {
			pg_assert_same(((int) $row['record_id'] === 0) || $sees[$who], \PgChangeOpen\ws_change_sees($viewer, $type, $right, array('requested_by' => $viewer['id']) + $row), $name . ' asked for by ' . $who);
		}
	}

	// An event's card: the managers, and the user role in one of its
	// calendars; a new one by the calendars it names.
	function test_workspace_change_open_card_of_an_event_asks_its_calendars()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$row = function ($id, $calendars = array()) {
			return array('record_id' => $id, 'requested_by' => 1, 'record_type' => 'calendar_event', 'fields' => json_encode($calendars ? array(array('name' => 'calendar_ids', 'from' => null, 'to' => $calendars)) : array()));
		};
		$cases = array(array($row(1), true), array($row(2), false), array($row(3), true), array($row(4), false), array($row(99), false),
			array($row(0, array(1)), true), array($row(0, array(2)), false), array($row(0, array(2, 1)), true), array($row(0), false));

		foreach ($cases as $at => $case) {
			$sees = array_map(function ($viewer) use ($case) {
				return \PgChangeOpen\ws_change_sees($viewer, 'calendar_event', 'calendars', $case[0]);
			}, _workspace_change_open_viewers());
			pg_assert_same(array('manager' => true, 'given' => $case[1], 'other' => false, 'guest' => false), $sees, 'case ' . $at);
			_workspace_change_open_asked('calendar_event', 'calendars', $case[0], $sees, 'case ' . $at);
		}

		// The decision asks the same: 10 and 18 have user 3 in them.
		foreach (array(1 => array(10, 16, 17, 18), 2 => array(16, 17), 3 => array(10, 16, 17, 18)) as $id => $where) {
			pg_assert_same($where, _workspace_change_open_where('calendar_event', array('id' => $id), array('id' => $id)), 'event ' . $id);
		}

		pg_assert_true(_workspace_change_open_named('calendar_event', null, 10, array('ids' => array(1, 3))), 'many of their calendar');
		pg_assert_false(_workspace_change_open_named('calendar_event', null, 10, array('ids' => array(1, 2))), 'one of another');
	}

	// A new event on calendars 1 and 2: who has 1 alone is told of 1, with no
	// sign of another; the managers and who asked are told of both. One query.
	function test_workspace_change_open_an_event_names_the_readers_calendars()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$viewers = _workspace_change_open_viewers();
		$named = function ($viewer, $asker = false, $ids = array(1, 2)) use ($viewers) {
			return \PgChangeOpen\ws_change_calendars_of($viewers[$viewer], $ids, $asker);
		};

		pg_assert_same(array(1), $named('given'));
		pg_assert_same(array(1, 2), $named('manager'));
		pg_assert_same(array(1, 2), $named('given', true), 'the person who asked');
		pg_assert_same(array(), $named('other'));
		pg_assert_same(array(), $named('given', false, 'x'));

		\PgChangeOpen\Site::$asked = 0;
		$named('given', false, range(1, 1000));
		pg_assert_same(1, \PgChangeOpen\Site::$asked);

		$map = pg_test_function_source('ws_changes_map');
		pg_assert_contains("ws_change_calendars_of(\$viewer, \$item['to'] ?? array(), ws_change_asker_reads(\$viewer, \$row))", $map);
		pg_assert_true(ws_change_reader_field('calendar_event', 'calendar_ids'));
	}

	// A redirect and an update of the translations are the managers'; a review
	// date also the user role's on an item of theirs they may edit.
	function test_workspace_change_open_card_asks_the_screen_of_its_record()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$cases = array(
			array('redirect', '', 1, false), array('translation_update', '', 0, false), array('translation_update', '', 5, false),
			array('review_date', '', 2, true), array('review_date', '', 6, false), array('review_date', '', 1, false), array('review_date', '', 3, false),
			array('record_review_date', 'forms', 2, true), array('record_review_date', 'forms', 1, false),
		);

		foreach ($cases as $case) {
			list($type, $right, $id, $given) = $case;
			$row = array('record_id' => $id, 'requested_by' => 1, 'record_type' => $type, 'fields' => '[]');
			$sees = array_map(function ($viewer) use ($type, $right, $row) {
				return \PgChangeOpen\ws_change_sees($viewer, $type, $right, $row);
			}, _workspace_change_open_viewers());
			pg_assert_same(array('manager' => true, 'given' => $given, 'other' => false, 'guest' => false), $sees, $type . ' ' . $id);
			_workspace_change_open_asked($type, $right, $row, $sees, $type . ' ' . $id);
		}
	}

	// The card of many pages, files or events: who opens every one of them,
	// asked in as many queries for one record as for a thousand.
	function test_workspace_change_open_card_of_many()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$viewers = _workspace_change_open_viewers();
		$row = function ($type, $spec, $state) {
			return array('requested_by' => 1, 'fields' => json_encode($spec + array('type' => $type, 'action' => 'update')), 'snapshot' => json_encode($state));
		};
		$sample = function ($ids) {
			return array_map(function ($id) {
				return array('id' => $id, 'label' => 'n', 'from' => 'a', 'to' => 'b');
			}, $ids);
		};
		$sees = function ($type, $spec, $state) use ($viewers, $row) {
			return array_map(function ($viewer) use ($type, $spec, $state, $row) {
				return \PgChangeOpen\ws_change_sees_many($viewer, $type, ($type === 'calendar_event') ? 'calendars' : '', $row($type, $spec, $state));
			}, $viewers);
		};
		$who = function ($given) {
			return array('manager' => true, 'given' => $given, 'other' => false, 'guest' => false);
		};
		$named = function ($ids) {
			return array('scope' => 'ids', 'ids' => $ids, 'only_empty' => '');
		};

		foreach (array('page' => array(array(2, 6), array(1, 2)), 'file' => array(array(2), array(1, 2)), 'calendar_event' => array(array(1, 3), array(1, 2))) as $type => $case) {
			// Waiting, by what it would reach; applied, by what it was on.
			pg_assert_same($who(true), $sees($type, $named($case[0]), array('sample' => $sample($case[0]))), $type . ' of theirs');
			pg_assert_same($who(false), $sees($type, $named($case[1]), array('sample' => $sample(array($case[0][0])))), $type . ' with one of another place past the rows shown');
			pg_assert_same($who(true), $sees($type, $named($case[1]), array('ids' => $case[0], 'sample' => $sample($case[0]))), $type . ' applied');
			pg_assert_same($who(false), $sees($type, $named($case[0]), array('ids' => $case[0], 'sample' => $sample($case[1]))), $type . ' with a row of another place');
			// Who opens a file is asked of each, so of none it is nobody.
			$none = array('manager' => $type !== 'file') + $who(false);
			pg_assert_same($none, $sees($type, $named($case[0]), array('sample' => array(array('label' => 'n', 'from' => '', 'to' => '')))), $type . ' whose rows name no record');
			pg_assert_same($none, $sees($type, $named(array()), array()), $type . ' that reaches nothing');
			$asked = function ($who, $spec) use ($viewers, $type, $row) {
				return \PgChangeOpen\ws_change_sees_many($viewers[$who], $type, ($type === 'calendar_event') ? 'calendars' : '', array('requested_by' => $viewers[$who]['id']) + $row($type, $spec, array()));
			};
			pg_assert_same(array(true, false, false, true), array($asked('given', $named($case[0])), $asked('given', $named($case[1])), $asked('other', $named($case[1])), $asked('manager', $named($case[1]))), $type . ' for the person who asked');
			pg_assert_true($asked('other', array('action' => 'create', 'rows' => array())), $type . ', new ones for the person who asked');
		}

		pg_assert_same($who(false), $sees('file', $named(array(2)), array('ids' => array(5), 'sample' => array())), 'a design\'s file');
		pg_assert_same($who(false), $sees('page', array('scope' => 'search', 'search' => 'winter', 'only_empty' => ''), array('sample' => $sample(array(2)))), 'a search that reaches another folder');
		pg_assert_same($who(true), $sees('page', array('scope' => 'search', 'search' => 'spring', 'only_empty' => ''), array('sample' => $sample(array(6)))));
		pg_assert_false(\PgChangeOpen\ws_change_sees_many(array('id' => 2, 'role' => 3), 'calendar_event', 'calendars', $row('calendar_event', $named(array(1)), array())), 'without the calendar right');

		$db = \PgChangeOpen\Site::$db;

		foreach (range(100, 1099) as $id) {
			$db->exec('INSERT INTO page VALUES (' . $id . ", 4, 'p')");
		}

		$asked = array();

		foreach (array(1, 1000) as $many) {
			$ids = range(100, 99 + $many);
			\PgChangeOpen\Site::$asked = 0;
			pg_assert_true(\PgChangeOpen\ws_change_sees_many($viewers['given'], 'page', '', $row('page', $named($ids), array('sample' => $sample(array(100))))));
			$asked[] = \PgChangeOpen\Site::$asked;
		}

		pg_assert_same($asked[0], $asked[1], 'as many queries for one as for a thousand');
		pg_assert_true($asked[1] <= 5, 'asked ' . $asked[1]);
		\PgChangeOpen\Site::$asked = 0;
		pg_assert_true(\PgChangeOpen\ws_change_sees_many($viewers['manager'], 'page', '', $row('page', $named(range(100, 1099)), array())));
		pg_assert_same(0, \PgChangeOpen\Site::$asked, 'a manager is asked nothing');
	}

	// A change on many asks every one of them, in one query however many: the
	// thousand are the person's own, then one more is not.
	function test_workspace_change_open_card_of_many_of_a_narrowed_kind()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$db = \PgChangeOpen\Site::$db;
		$db->exec('BEGIN');

		for ($id = 100; $id < 1100; $id++) {
			$db->exec('INSERT INTO contacts_contact_groups_xref VALUES (' . $id . ',1)');
			$db->exec('INSERT INTO users_contact_groups_xref VALUES (3,' . $id . ')');
			$db->exec('INSERT INTO email_campaigns VALUES (' . $id . ',3)');
			$db->exec('INSERT INTO users_calendars_xref VALUES (3,' . $id . ')');
		}

		$db->exec('COMMIT');
		$viewers = _workspace_change_open_viewers();

		foreach (array('contact' => 'contacts', 'contact_group' => 'contacts', 'group_members' => 'contacts', 'campaign' => 'emails', 'calendar' => 'calendars') as $type => $right) {
			$sees = function ($viewer, $ids) use ($type, $right) {
				\PgChangeOpen\Site::$asked = 0;
				$row = array('record_id' => 0, 'requested_by' => 1, 'record_type' => $type, 'fields' => json_encode(array('type' => $type, 'scope' => 'ids', 'ids' => $ids)),
					'snapshot' => json_encode(array('ids' => $ids, 'sample' => array())));

				return array(\PgChangeOpen\ws_change_sees_many($viewer, $type, $right, $row), \PgChangeOpen\Site::$asked);
			};

			pg_assert_same(array(true, 1), $sees($viewers['given'], array(100)), $type . ', one');
			pg_assert_same(array(true, 1), $sees($viewers['given'], range(100, 1099)), $type . ', a thousand');
			pg_assert_same(array(false, 1), $sees($viewers['given'], array_merge(range(100, 1099), array(2))), $type . ', one of them another\'s');
			pg_assert_same(array(false, 1), $sees($viewers['other'], range(100, 1099)), $type . ', none of them theirs');
			pg_assert_same(array(true, 0), $sees($viewers['manager'], range(100, 1099)), $type . ', a manager is asked nothing');
			pg_assert_same(array(false, 1), $sees(array('id' => 1) + $viewers['other'], array(100, 2)), $type . ', the person who asked');
			pg_assert_same(array(true, 0), $sees(array('id' => 1) + $viewers['manager'], array(2)), $type . ', a manager opens each');
		}
	}

	/** The kinds a right is narrowed for: right, record, and whether 3 and 4 open it. */
	function _workspace_change_open_narrowed()
	{
		return array(
			array('contact', 'contacts', 1, true, false), array('contact', 'contacts', 2, false, true), array('contact', 'contacts', 3, true, true), array('contact', 'contacts', 4, false, false),
			array('contact_group', 'contacts', 1, true, false), array('contact_group', 'contacts', 2, false, true), array('contact_group', 'contacts', 3, false, false),
			array('group_members', 'contacts', 4, true, false), array('group_members', 'contacts', 2, false, true),
			array('campaign', 'emails', 1, true, false), array('campaign', 'emails', 2, false, true), array('campaign', 'emails', 3, false, false),
			array('calendar', 'calendars', 1, true, false), array('calendar', 'calendars', 2, false, false),
			array('event_location', 'calendars', 1, false, false),
			array('record_translation', 'forms', 1, false, false), array('record_translation', 'forms', 2, true, false),
		);
	}

	// The right is held by both: the card and the decision ask which records
	// the person was given. A new one is in nobody's list yet.
	function test_workspace_change_open_a_narrowed_right_asks_the_record()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$viewers = _workspace_change_open_viewers();

		foreach (_workspace_change_open_narrowed() as $case) {
			list($type, $right, $id, $given, $other) = $case;

			foreach (array($id => array($given, $other), 0 => array(false, false), 99 => array(false, false)) as $record => $says) {
				$row = array('record_id' => $record, 'requested_by' => 1, 'record_type' => $type, 'fields' => '[]');
				$sees = array_map(function ($viewer) use ($type, $right, $row) {
					return \PgChangeOpen\ws_change_sees($viewer, $type, $right, $row);
				}, $viewers);
				pg_assert_same(array('manager' => true, 'given' => $says[0], 'other' => $says[1], 'guest' => false), $sees, $type . ' ' . $record);
				_workspace_change_open_asked($type, $right, $row, $sees, $type . ' ' . $record);
				pg_assert_false(\PgChangeOpen\ws_change_sees(array($right => false) + $viewers['given'], $type, $right, $row), $type . ' without the right');
			}

			pg_assert_same($given ? array(10, 16, 17, 18) : array(16, 17), _workspace_change_open_where($type, array('id' => $id), array('id' => $id)), $type . ' ' . $id . ' in a decision');
			pg_assert_same($given ? array() : array($id), \PgChangeOpen\ws_change_closed($viewers['given'], $type, array($id)), $type . ' ' . $id . ' in a job');
			pg_assert_same($other ? array() : array($id), \PgChangeOpen\ws_change_closed($viewers['other'], $type, array($id)), $type . ' ' . $id . ' in a job');
			pg_assert_same(array(), \PgChangeOpen\ws_change_closed($viewers['manager'], $type, array($id)));
		}
	}

	// The cards of a channel ask a kind once, and say what each card says when
	// it is asked alone, also to who asked; a manager is not asked for a record.
	function test_workspace_change_open_the_cards_of_a_channel_ask_a_kind_once()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$viewers = _workspace_change_open_viewers();
		$rows = array();

		foreach (array(1, 2, 3, 4, 99) as $id) {
			foreach (array('contact' => 'contacts', 'contact_group' => 'contacts', 'calendar' => 'calendars', 'calendar_event' => 'calendars', 'campaign' => 'emails', 'record_translation' => 'forms') as $type => $right) {
				$rows[] = array('record_id' => $id, 'requested_by' => 1, 'record_type' => $type, 'action' => 'update', 'fields' => '[]', 'right' => $right);
			}
		}

		foreach (array('given', 'other') as $who) {
			$asked = \PgChangeOpen\ws_change_rows_reached($viewers[$who], $rows);
			pg_assert_same(count($rows), count($asked));

			foreach ($asked as $key => $row) {
				$name = $who . ' ' . $row['record_type'] . ' ' . $row['record_id'];
				pg_assert_true(isset($row['reached']), $name);
				pg_assert_same(\PgChangeOpen\ws_change_sees($viewers[$who], $row['record_type'], $row['right'], $rows[$key]), \PgChangeOpen\ws_change_sees($viewers[$who], $row['record_type'], $row['right'], $row), $name);
			}
		}

		foreach (array(1, 200) as $times) {
			$many = array_fill(0, $times, array('record_type' => 'contact') + $rows[0]);
			\PgChangeOpen\Site::$asked = 0;
			\PgChangeOpen\ws_change_rows_reached($viewers['given'], $many);
			pg_assert_same(1, \PgChangeOpen\Site::$asked, $times . ' cards');
		}

		$own = array('requested_by' => 3) + $rows[0];
		pg_assert_same(array($own + array('reached' => true)), \PgChangeOpen\ws_change_rows_reached($viewers['given'], array($own)), 'who asked is asked for the record too');
		\PgChangeOpen\Site::$asked = 0;
		pg_assert_same(array($rows[0]), \PgChangeOpen\ws_change_rows_reached(array('contacts' => false) + $viewers['given'], array($rows[0])));
		pg_assert_same(0, \PgChangeOpen\Site::$asked);
		pg_assert_contains('ws_change_rows_reached($viewer, $rows)', pg_test_function_source('ws_changes_map'));
	}

	// The records of a job's card a reader could not open.
	function test_workspace_change_open_rows_of_a_job()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$viewers = _workspace_change_open_viewers();

		foreach (array('page' => array(1, 2, 6), 'comment' => array(1, 3), 'form' => array(1, 2), 'calendar_event' => array(2, 1), 'redirect' => array(1)) as $type => $ids) {
			$theirs = array('page' => array(1), 'comment' => array(1), 'form' => array(1), 'calendar_event' => array(2), 'redirect' => array(1));
			pg_assert_same(array(), \PgChangeOpen\ws_change_closed($viewers['manager'], $type, $ids), $type);
			pg_assert_same($theirs[$type], \PgChangeOpen\ws_change_closed($viewers['given'], $type, $ids), $type);
			pg_assert_same($ids, \PgChangeOpen\ws_change_closed($viewers['other'], $type, $ids), $type);
		}

		pg_assert_same(array(), \PgChangeOpen\ws_change_closed($viewers['given'], 'product', array(1)), 'the shop is open whole to its right');
	}

	// What no visitor reads on the site is named without its value, and so is
	// a translated answer.
	function test_workspace_change_open_fields_off_the_site()
	{
		foreach (array('page' => 'search_keywords', 'page_times' => 'publish_at', 'review_date' => 'review_on', 'file' => 'folder_id', 'record_translation' => 'tr') as $type => $name) {
			pg_assert_same('label', ws_change_decision_says($type, $name, 'update'), $type);
			pg_assert_same('value', ws_change_decision_says($type, $name, 'update', true, true), $type . ' in the own talk');
		}

		foreach (array('page' => 'title', 'page_publish' => 'published', 'file' => 'content', 'comment' => 'reply', 'translation' => 'tr') as $type => $name) {
			pg_assert_same('value', ws_change_decision_says($type, $name, 'update'), $type);
		}
	}

	// Not loaded with the module: each function that asks loads it.
	function test_workspace_change_open_is_loaded_where_it_is_asked()
	{
		$code = 'error_reporting(E_ALL & ~E_DEPRECATED); define("PG_FUNCTIONS_DIR", $argv[1]); require PG_FUNCTIONS_DIR . "/includes/workspace/change_names.php";'
			. ' echo function_exists("ws_change_readers_open") ? "early" : "later"; ws_change_open_load(); echo function_exists("ws_change_readers_open") ? " there" : " missing";';
		pg_assert_same('later there', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1')));

		foreach (array('ws_change_place_reached', 'ws_change_sees_many', 'ws_assist_card_closed', 'ws_change_decision_number_told', 'ws_change_decision_named') as $function) {
			pg_assert_contains('ws_change_open_load();', pg_test_function_source($function), $function);
		}
	}

	// Every text made of a change asks for its own record, once.
	function test_workspace_change_open_every_text_asks()
	{
		foreach (array('ws_change_apply' => 1, 'ws_agent_change_undo' => 1, 'ws_bulk_finish' => 1, 'ws_scheduled_change' => 1, 'ws_quick_edit_save' => 1, 'ws_quick_create_save' => 1, 'ws_step_change_told' => 1) as $function => $times) {
			pg_assert_same($times, substr_count(pg_test_function_source($function), 'ws_change_decision_named('), $function);
		}

		foreach (array('ws_change_apply', 'ws_agent_change_undo', 'ws_quick_edit_save') as $function) {
			pg_assert_true(preg_match('/\$(?:all_)?named \? ws_off_sale_said\(/', pg_test_function_source($function)) === 1, $function . ' says what goes beside it by the same answer');
		}
	}

	/** The product and the event of the tests as the kinds describe them. */
	function _workspace_change_open_kind($type)
	{
		return ($type === 'product')
			? array('label' => 'Product', 'right' => 'ecommerce', 'tag' => 'product', 'fields' => array(
				'name' => array('text', 100, 'Product ID', 'name'), 'short_description' => array('long', 100, 'Product Name', 'short_description'),
				'price' => array('money', 0, 'Price', 'price'), 'cost' => array('money', 0, 'Cost', 'cost'), 'inventory_quantity' => array('int', 0, 'Stock', 'inventory_quantity'),
				'enabled' => array('bool', 0, 'Enabled', 'enabled')))
			: array('label' => 'Calendar Event', 'right' => 'calendars', 'tag' => 'calendar_event', 'fields' => array(
				'name' => array('text', 100, 'Name', 'name'), 'location' => array('text', 100, 'Location', 'location'),
				'start_time' => array('datetime', 0, 'Start', 'start_time'), 'end_time' => array('datetime', 0, 'End', 'end_time'), 'published' => array('bool', 0, 'Published', 'published')));
	}

	/** The lines a decision gives of an update: what was shown, what is, the fields changed. */
	function _workspace_change_open_said($type, $before, $after, $fields, $action = 'update')
	{
		$facts = \PgChangeOpen\ws_change_site_facts($type, $action, $before, $after);

		return $facts ? \PgChangeOpen\ws_change_site_said(_workspace_change_open_kind($type), $type, $action, array_map(function ($name) {
			return array('name' => $name, 'from' => 7777, 'to' => 8888);
		}, $fields), $facts) : array();
	}

	// A product on sale: its name and the price the site prints; of the rest
	// that the panel alone shows, which fields changed.
	function test_workspace_change_open_site_side_of_a_product()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$was = array('short_description' => 'City bike', 'price' => 1000);
		$is = array('price' => 1200) + $was;

		pg_assert_same(array('Product Name: “City bike”', 'Price: “' . ws_money_out(1000) . '” → “' . ws_money_out(1200) . '”', 'Cost', 'Stock'),
			_workspace_change_open_said('product', $was, $is, array('price', 'cost', 'inventory_quantity')));
		pg_assert_same(array('Product Name: “City bike”', 'Cost'), _workspace_change_open_said('product', $was, $was, array('cost')), 'the price is not told where it did not change');
		pg_assert_same(array('Product Name: “City bike” → “Road bike”'), _workspace_change_open_said('product', $was, array('short_description' => 'Road bike') + $was, array('short_description')));
		pg_assert_same(array('Product Name: “City bike”', 'Price'), _workspace_change_open_said('product', array('price' => null) + $was, $is, array('price')), 'a price the site does not print');
		pg_assert_same(array('Product Name: “City bike”', 'Price: “' . ws_money_out(1200) . '”'), _workspace_change_open_said('product', null, $is, array('price', 'cost'), 'create'));
		pg_assert_same(array('Product Name: “City bike”', 'Price: “' . ws_money_out(1000) . '”'), _workspace_change_open_said('product', $was, null, array(), 'delete'));
	}

	// What was not on the site is not told because it is now, nor the other
	// way round.
	function test_workspace_change_open_site_side_needs_both_ends()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$shown = array('short_description' => 'City bike', 'price' => 1000);

		pg_assert_same(array(), _workspace_change_open_said('product', null, $shown, array('enabled')), 'enabled by the change');
		pg_assert_same(array(), _workspace_change_open_said('product', $shown, null, array('enabled')), 'disabled by the change');
		pg_assert_same(array(), _workspace_change_open_said('product', null, null, array(), 'create'), 'added, not on sale');
		pg_assert_same(array(), _workspace_change_open_said('product', null, null, array(), 'delete'), 'deleted, was not on sale');

		$event = array('name' => 'Fair', 'location' => 'Hall', 'start_time' => '2030-05-01', 'end_time' => null);
		pg_assert_same(array(), _workspace_change_open_said('calendar_event', null, $event, array('published', 'location')), 'published by the change');
		pg_assert_same(array(), _workspace_change_open_said('calendar_event', $event, null, array('published', 'location')), 'withdrawn by the change');
	}

	function test_workspace_change_open_site_side_of_an_event()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$was = array('name' => 'Fair', 'location' => 'Hall', 'start_time' => '2030-05-01', 'end_time' => null);
		$said = _workspace_change_open_said('calendar_event', $was, array('location' => 'Park', 'start_time' => '2030-05-02') + $was, array('location', 'start_time', 'end_time', 'published'));

		pg_assert_same(5, count($said));
		pg_assert_same(array('Name: “Fair”', 'Location: “Hall” → “Park”'), array_slice($said, 0, 2));
		pg_assert_same(0, preg_match('/\d\d:\d\d/', $said[2]), 'the day alone, as the page prints it');
		pg_assert_same(array('End', 'Published'), array_slice($said, 3), 'a time the page does not print');
	}

	// Asked before the write and once after it; a kind without a public side
	// and a record that was not on the site cost nothing more.
	function test_workspace_change_open_site_side_is_asked_around_the_write()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		\PgChangeOpen\Shown::$products = array(1 => array('name' => 'City bike', 'price' => 1000));
		\PgChangeOpen\Shown::$asked = 0;

		pg_assert_same(null, \PgChangeOpen\ws_change_site_before('product', 'create', 0));

		foreach (array('contact', 'erp_current', 'campaign', 'gift_card', 'order', 'user', 'page') as $type) {
			pg_assert_same(null, \PgChangeOpen\ws_change_site_before($type, 'update', 1), $type);
			pg_assert_same(array(), \PgChangeOpen\ws_change_site_after($type, 'update', 1, null), $type);
		}

		pg_assert_same(0, \PgChangeOpen\Shown::$asked);
		$before = \PgChangeOpen\ws_change_site_before('product', 'update', 1);
		\PgChangeOpen\Shown::$products[1]['price'] = 1200;
		pg_assert_same(array(array('name' => 'short_description', 'to' => 'City bike'), array('name' => 'price', 'from' => 1000, 'to' => 1200)), \PgChangeOpen\ws_change_site_after('product', 'update', 1, $before));
		pg_assert_same(2, \PgChangeOpen\Shown::$asked);

		pg_assert_same(null, \PgChangeOpen\ws_change_site_before('product', 'update', 2));
		pg_assert_same(array(), \PgChangeOpen\ws_change_site_after('product', 'update', 2, null));
		pg_assert_same(3, \PgChangeOpen\Shown::$asked);
	}

	// A look at the site that fails stops no change: the kind alone is told.
	function test_workspace_change_open_site_side_fails_quietly()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		\PgChangeOpen\Shown::$products = array(1 => array('name' => 'City bike', 'price' => 1000));
		\PgChangeOpen\Shown::$fails = true;
		$before = \PgChangeOpen\ws_change_site_before('product', 'update', 1);
		$created = \PgChangeOpen\ws_change_site_after('product', 'create', 1, null);
		$many = \PgChangeOpen\ws_change_site_bulk_before(array('type' => 'product', 'action' => 'update'), array(1));
		\PgChangeOpen\Shown::$fails = false;

		pg_assert_same(array(null, array(), array()), array($before, $created, $many));
	}

	// What is kept for the card stands beside what the Undo reads, and takes
	// nothing from it.
	function test_workspace_change_open_site_side_is_kept_beside_the_undo()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$db = \PgChangeOpen\Site::$db;
		$undo = array('before' => array('title' => 'Old'), 'after' => array('title' => 'New'));
		$moved = array(array('name' => 'start_time', 'from' => '2030-05-01 10:00:00', 'to' => '2030-05-02 10:00:00'));
		$dates = array('numbers' => array(2, 5), 'repeat' => array('recurrence' => 1));
		$facts = array(array('name' => 'name', 'to' => 'Fair'));
		$db->exec('CREATE TABLE ws_ai_changes (id INTEGER, fields TEXT, snapshot TEXT)');
		$db->exec("INSERT INTO ws_ai_changes VALUES (1, '', '" . SQLite3::escapeString(json_encode(array('task_undo' => $undo))) . "'), (2, '" . SQLite3::escapeString(json_encode($moved)) . "', NULL), (3, '', 'not json')");

		\PgChangeOpen\ws_change_calendar_event_dates_keep(2, $moved, $dates);

		foreach (array(1, 2, 3) as $id) {
			\PgChangeOpen\ws_change_site_keep($id, $facts);
		}

		$row = $db->querySingle('SELECT * FROM ws_ai_changes WHERE id = 1', true);
		pg_assert_same($facts, json_decode($row['snapshot'], true)['site']);
		pg_assert_same($undo, \PgChangeOpen\ws_task_whole_kept(array('record_type' => 'task') + $row));

		$row = $db->querySingle('SELECT * FROM ws_ai_changes WHERE id = 2', true);
		pg_assert_same(array('site' => $facts), json_decode($row['snapshot'], true));
		pg_assert_same($dates, json_decode($row['fields'], true)[0]['dates_was'], 'the cancelled dates the Undo gives back');
		pg_assert_same('not json', $db->querySingle('SELECT snapshot FROM ws_ai_changes WHERE id = 3'), 'what it cannot read stays');
	}

	// A change of many: only where every record is on the site, in as many
	// questions for a thousand as for one.
	function test_workspace_change_open_site_side_of_many()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		$spec = array('type' => 'product', 'action' => 'update');
		$kind = _workspace_change_open_kind('product');

		foreach (array(1, 1000) as $count) {
			$ids = range(1, $count);
			\PgChangeOpen\Shown::$products = array_fill(1, $count, array('name' => 'Bike', 'price' => 1000));
			\PgChangeOpen\Shown::$asked = 0;
			$before = \PgChangeOpen\ws_change_site_bulk_before($spec, $ids);
			\PgChangeOpen\Shown::$products = array_fill(1, $count, array('name' => 'Bike', 'price' => 1100));
			$after = \PgChangeOpen\ws_change_site_bulk_after($spec, $ids, $before);
			pg_assert_same(2, \PgChangeOpen\Shown::$asked, $count . ' records');
			$said = \PgChangeOpen\ws_change_site_bulk_said($kind, 'product', $after, $count);
			$one = '“Bike” (Price: “' . ws_money_out(1000) . '” → “' . ws_money_out(1100) . '”)';
			pg_assert_same(($count === 1) ? $one : implode(', ', array_fill(0, 5, $one)) . ' …', $said);
		}

		unset(\PgChangeOpen\Shown::$products[1000]);
		pg_assert_same(array(), \PgChangeOpen\ws_change_site_bulk_before($spec, $ids), 'one of them is not on the site');
		pg_assert_same(array(), \PgChangeOpen\ws_change_site_bulk_after($spec, $ids, $before), 'one of them left the site');
		pg_assert_same(5, count(\PgChangeOpen\ws_change_site_bulk_after(array('action' => 'delete') + $spec, $ids, $before)), 'deleted ones as they were');
		pg_assert_same(array(), \PgChangeOpen\ws_change_site_bulk_before(array('action' => 'create') + $spec, $ids));
	}

	// The cards a reader may not read: what was kept with the change made, the
	// kind alone of one still to be made, and nothing asked of the site.
	function test_workspace_change_open_site_side_on_the_cards()
	{
		if (!_workspace_change_open_site()) {
			return;
		}

		\PgChangeOpen\Shown::$products = array(1 => array('name' => 'City bike', 'price' => 1000), 2 => array('name' => 'Road bike', 'price' => 2000));
		\PgChangeOpen\Shown::$asked = 0;
		$facts = array(array('name' => 'short_description', 'to' => 'City bike'), array('name' => 'price', 'from' => 900, 'to' => 1000));
		$row = array('record_type' => 'product', 'action' => 'update', 'record_id' => 1, 'status' => 'pending', 'snapshot' => null);
		$rows = array(
			array('id' => 1, 'status' => 'applied', 'snapshot' => json_encode(array('site' => $facts))) + $row,
			array('id' => 2, 'status' => 'applied') + $row,
			array('id' => 3, 'record_id' => 2) + $row,
			array('id' => 4, 'record_id' => 9) + $row,
			array('id' => 5, 'action' => 'create', 'record_id' => 0) + $row,
			array('id' => 6, 'action' => 'bulk', 'status' => 'applied', 'snapshot' => json_encode(array('site' => array($facts)))) + $row,
			array('id' => 7) + $row,
			array('id' => 8, 'record_type' => 'contact') + $row,
		);

		for ($more = 9; $more <= 48; $more++) {
			$rows[] = array('id' => $more) + $row;
		}

		$cards = array_map(function ($row) {
			return array('id' => $row['id'], 'hidden' => ($row['id'] !== 7), 'record_label' => 'plain', 'count' => 3);
		}, $rows);
		$label = array_column(\PgChangeOpen\ws_change_site_cards($rows, array(5 => $cards))[5], 'record_label', 'id');

		pg_assert_contains('“City bike” (', $label[1]);
		pg_assert_contains('Price: “' . ws_money_out(900) . '” → “' . ws_money_out(1000) . '”', $label[1]);
		pg_assert_same('plain', $label[2], 'nothing was kept');
		pg_assert_same(array('plain', 'plain', 'plain'), array($label[3], $label[4], $label[5]), 'still to be made');
		pg_assert_same('“City bike” (Price: “' . ws_money_out(900) . '” → “' . ws_money_out(1000) . '”) …', $label[6]);
		pg_assert_same(array('plain', 'plain'), array($label[7], $label[8]), 'a card that is read, and a kind without a public side');
		pg_assert_same(0, \PgChangeOpen\Shown::$asked, '48 cards');
	}
}
