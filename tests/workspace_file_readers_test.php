<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a file is read and changed over the assistant and the API by
 * whoever may open it on the site (includes/workspace/file_readers.php): four
 * roles over every kind of place a file lies in, asked through the tag's
 * resolver, the change's right, a change of many and the card of a change,
 * run over tables of their own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');

/**
 * The site. People: 1 administrator, 2 designer, 3 manager, 4 user in the
 * team, who may view folder 6, 5 user out of it, who may edit it; 6 to 8 the
 * other sides.
 * Everything a person is in is theirs by the place's number: channel 10 is
 * open to the team, 11 and 12 private (1 to 4 are in 12), 13 a direct message
 * of 6 and 7, 14 a talk of 6, 21 to 24 the own talk of 1 to 4. Notes 31 to 34
 * are of 1 to 4, 41 to 44 the same behind the lock, 35 of 6, 36 of 6 shared
 * with 1 to 4, 37 of 6 shared in channel 12.
 *
 * @return array file name => folder
 */
function _workspace_file_readers_places()
{
	return array('public' => 5, 'private' => 6, 'guest' => 7, 'registration' => 8, 'membership' => 19,
		'channel_open' => 110, 'channel_out' => 111, 'channel_in' => 112, 'direct_of_others' => 113, 'talk_of_other' => 114,
		'talk_1' => 121, 'talk_2' => 122, 'talk_3' => 123, 'talk_4' => 124,
		'note_1' => 131, 'note_2' => 132, 'note_3' => 133, 'note_4' => 134, 'note_of_other' => 135, 'note_shared' => 136, 'note_in_channel' => 137,
		'locked_1' => 141, 'locked_2' => 142, 'locked_3' => 143, 'locked_4' => 144);
}

/**
 * Runs the script over that site; $files (name => id) and $people (id =>
 * viewer) are ready in it.
 *
 * @param string $script fills $out
 * @return array|null null where it cannot run
 */
function _workspace_file_readers_run($script)
{
	if (!class_exists('SQLite3')) {
		pg_assert_true(true, 'no SQLite here');

		return null;
	}

	$sources = '';

	foreach (array('ws_refs_resolve', 'ws_viewer_filled', 'ws_change_allowed', 'ws_bulk_match', 'ws_change_people_open', 'ws_change_opened_by', 'ws_ai_made_files', 'ws_ai_made_file_ids', 'ws_ai_kept_from_readers',
		'ws_viewer_answers_others', 'ws_answer_draws_on', 'ws_note_for', 'ws_note', 'ws_note_access', 'ws_note_access_of', 'ws_note_channel_of', 'ws_note_assistant_reached', 'ws_note_claude_reach_of') as $name) {
		$sources .= pg_test_function_source($name) . "\n";
	}

	$sources = preg_replace('/^\s*require_once\((?!.*(file_open|file_readers)).*$/m', '', $sources);
	$places = _workspace_file_readers_places();
	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', sys_get_temp_dir() . '/pgfr' . getmypid());
mkdir(PG_FUNCTIONS_DIR . '/includes/fn', 0700, true);
mkdir(PG_FUNCTIONS_DIR . '/includes/workspace', 0700, true);
foreach (array('fn/file_open', 'fn/folder_hidden', 'fn/workspace_file_gate', 'workspace/file_readers') as $name) {
	$text = file_get_contents($pg_dir . '/includes/' . $name . '.php');
	file_put_contents(PG_FUNCTIONS_DIR . '/includes/' . $name . '.php', str_replace('function pg_file_open_rows(', 'function pg_file_open_rows_of_the_database(', $text));
}
file_put_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php', "<?php\n");
register_shutdown_function(function () {
	foreach (array('fn', 'workspace') as $name) { array_map('unlink', glob(PG_FUNCTIONS_DIR . '/includes/' . $name . '/*')); rmdir(PG_FUNCTIONS_DIR . '/includes/' . $name); }
	rmdir(PG_FUNCTIONS_DIR . '/includes'); rmdir(PG_FUNCTIONS_DIR);
});
foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'WS_BULK_MAX' => 500) as $name => $value) { define($name, $value); }
$_SESSION = array();
class db { public static $con = null; public static $lite; public static $asked = 0; }
db::$lite = new SQLite3(':memory:');
function pg_file_open_rows($sql) {
	db::$asked++;
	$result = @db::$lite->query($sql);
	if (!$result) { return false; }
	$rows = array();
	while ($row = $result->fetchArray(SQLITE3_ASSOC)) { $rows[] = $row; }
	return $rows;
}
function db_items($sql) { return pg_file_open_rows($sql) ?: array(); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { return db_values($sql)[0] ?? null; }
function e($value) { return SQLite3::escapeString((string) $value); }
function escape($value) { return e($value); }
function escape_like($value) { return $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function encode_url_path($path) { return $path; }
function pg_row_own_name($name, $id) { return $name; }
function waf_config_row() { return array('recycle_folder_id' => 9, 'ws_folder_id' => 40, 'ws_notes_folder_id' => 41); }
function pg_load_user_row($id) { return db_item("SELECT id, role, username, member_id, '' AS expiration_date, manage_workspace, 0 AS manage_erp, 'no' AS manage_forms, 'no' AS manage_ecommerce, 0 AS contact_id FROM people WHERE id = " . (int) $id); }
function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' <> 9'; }
function pg_files_erp_kept_ids($ids) { return array(); }
function pg_files_include_erp_document($ids) { return false; }
function ws_viewer_folder_rights($viewer) { return array(); }
function ws_viewer_folder_open($viewer, $folder) { return ($viewer['role'] < 3) || pg_folder_edit_access($folder, $viewer['id'], $viewer['role']); }
function ws_folder_rights_open($rows, $rights, $folder) { return null; }
function ws_change_types() { return array('file' => array('table' => 'files', 'names' => array('name'), 'right' => '')); }
function ws_change_erp_readonly_refusal($viewer, $type = '', $id = 0) { return ''; }
function ws_bulk_sets_is($spec) { return false; }
function ws_bulk_pictures_is($spec) { return false; }
function ws_viewer_scoped($viewer, $scopes) { return $viewer; }
function ws_change_opened($people, $type, $ids) {
	$out = array();
	foreach ($people as $person) { $out[$person] = array_values(array_filter($ids, function ($id) use ($person) { return pg_folder_edit_access(db_value('SELECT folder FROM files WHERE id = ' . (int) $id), $person, 3); })); }
	return $out;
}
function ws_channel($id) { return db_item('SELECT * FROM ws_channels WHERE id = ' . (int) $id); }
function ws_channels_by_ids($ids) { return array_column(db_items('SELECT * FROM ws_channels WHERE id IN (' . implode(',', $ids) . ')'), null, 'id'); }
function ws_thread_parent_channel($channel) { return null; }
function ws_can_read_channel($viewer, $channel) { return ($channel['kind'] === 'public') || db_item('SELECT 1 FROM ws_channel_members WHERE channel_id = ' . (int) $channel['id'] . ' AND user_id = ' . (int) $viewer['id']); }
function ws_can_post_channel($viewer, $channel) { return ws_can_read_channel($viewer, $channel); }
function ws_notes_ready() { return true; }
function ws_row_ahead($kind, $id) { return ($kind === 'note') ? false : null; }
function ws_note_lock_folder_closed($folder, $user) { return ($folder > 140) && $GLOBALS['lock_closed']; }
function ws_note_lock_folders_closed($folders, $user) { return array_values(array_filter($folders, function ($folder) use ($user) { return ws_note_lock_folder_closed($folder, $user); })); }
$lock_closed = true;
db::$lite->exec("CREATE TABLE people (id INTEGER, role INTEGER, username TEXT, member_id TEXT, manage_workspace INTEGER);
	INSERT INTO people VALUES (1,0,'a','',0), (2,1,'b','',0), (3,2,'c','',0), (4,3,'d','',1), (5,3,'e','',0), (6,3,'f','',1), (7,3,'g','',1), (8,3,'h','M1',0);
	CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_access_control_type TEXT);
	INSERT INTO folder VALUES (1,0,'public'), (5,1,'public'), (6,1,'private'), (7,1,'guest'), (8,1,'registration'), (19,1,'membership'), (9,1,'private'), (40,1,'private'), (41,40,'private');
	CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT);
	INSERT INTO aclfolder VALUES (5,6,2,'0000-00-00'), (4,6,1,'0000-00-00'), (4,112,2,'0000-00-00'), (4,124,2,'0000-00-00'), (4,134,2,'0000-00-00'), (4,144,2,'0000-00-00'), (4,136,1,'0000-00-00'), (4,137,1,'0000-00-00');
	CREATE TABLE files (id INTEGER, name TEXT, folder INTEGER, attachment INTEGER, design INTEGER);
	CREATE TABLE file_translation (picture_file_id INTEGER, file_id INTEGER);
	CREATE TABLE recycle_bin (id INTEGER, item_type TEXT, item_id INTEGER, original_parent_id INTEGER);
	CREATE TABLE chat_messages (attachment_file_id INTEGER, conversation_id INTEGER);
	CREATE TABLE chat_conversations (id INTEGER, channel TEXT, initiator_user_id INTEGER, target_user_id INTEGER);
	CREATE TABLE ws_profiles (user_id INTEGER, excluded INTEGER);
	CREATE TABLE ws_messages (id INTEGER, file_id INTEGER, channel_id INTEGER, deleted_at INTEGER);
	CREATE TABLE ws_note_locks (id INTEGER); INSERT INTO ws_note_locks VALUES (1);
	CREATE TABLE ws_channels (id INTEGER, kind TEXT, folder_id INTEGER);
	INSERT INTO ws_channels VALUES (10,'public',110), (11,'private',111), (12,'private',112), (13,'dm',113), (14,'assistant',114), (21,'assistant',121), (22,'assistant',122), (23,'assistant',123), (24,'assistant',124);
	CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER);
	INSERT INTO ws_channel_members VALUES (11,6), (12,1), (12,2), (12,3), (12,4), (13,6), (13,7), (14,6), (21,1), (22,2), (23,3), (24,4);
	CREATE TABLE ws_notes (id INTEGER, folder_id INTEGER, user_id INTEGER, owner_channel_id INTEGER);
	INSERT INTO ws_notes VALUES (31,131,1,0), (32,132,2,0), (33,133,3,0), (34,134,4,0), (35,135,6,0), (36,136,6,0), (37,137,6,0), (41,141,1,0), (42,142,2,0), (43,143,3,0), (44,144,4,0);
	CREATE TABLE ws_note_shares (note_id INTEGER, user_id INTEGER, channel_id INTEGER, can_edit INTEGER);
	INSERT INTO ws_note_shares VALUES (36,1,0,0), (36,2,0,0), (36,3,0,0), (36,4,0,0), (37,0,12,0);");
$files = array();
foreach ($places as $name => $folder) {
	$files[$name] = 200 + count($files);
	db::$lite->exec("INSERT INTO files VALUES (" . $files[$name] . ", 'SECRET-" . $name . "', " . $folder . ", 0, 0)");
	if ($folder > 100) { db::$lite->exec("INSERT INTO folder VALUES (" . $folder . ", " . (($folder > 130) ? 41 : 40) . ", 'private')"); }
}
$people = array();
foreach (array(1, 2, 3, 4, 5, 8) as $id) { $people[$id] = array('id' => $id, 'role' => (int) pg_load_user_row($id)['role'], 'member' => ($id < 5)); }
eval('?>' . str_replace('function pg_load_user_row(', 'function pg_load_user_row_of_the_database(', file_get_contents($pg_dir . '/includes/authentication.php')));
$out = array();
PHP;

	$answer = pg_test_php_run('$places = ' . var_export($places, true) . ";\n" . $world . "\n" . $sources . "\n" . $script . "\necho json_encode(\$out);");
	pg_assert_same('', is_array($answer) ? (string) ($answer['error'] ?? '') : '', 'the run');

	return (is_array($answer) && !isset($answer['error'])) ? $answer : null;
}

/**
 * What the site opens to each person.
 *
 * @return array person => file names
 */
function _workspace_file_readers_expected()
{
	$out = array();

	foreach (array(1, 2, 3, 4) as $id) {
		$out[$id] = array_merge(array('public', 'private', 'guest', 'registration'), ($id < 4) ? array('membership') : array(),
			array('channel_open', 'channel_in', 'talk_' . $id, 'note_' . $id, 'note_shared', 'note_in_channel'));
	}

	return $out + array(5 => array('public', 'private', 'guest', 'registration'), 8 => array('public', 'guest', 'registration', 'membership'));
}

// Every road asked by every role over every kind of place.
function test_workspace_file_readers_are_the_sites()
{
	$run = _workspace_file_readers_run('
		foreach ($people as $id => $viewer) {
			$tags = ws_refs_resolve($viewer, array_map(function ($file) { return array("sigil" => "#", "type" => "file", "id" => $file); }, array_values($files)));
			$many = ws_bulk_match(array("type" => "file", "action" => "update", "scope" => "search", "search" => "SECRET", "only_empty" => ""), $viewer);
			$made = array_column(ws_ai_made_files($viewer, array("pictures" => array_map(function ($file) { return array("file_id" => $file); }, array_values($files))), 0), "name");
			$out["count"][$id] = array($many["total"], count($many["ids"]));
			foreach ($files as $name => $file) {
				$tag = $tags["file:" . $file];
				$out["tag"][$id][$name] = $tag["known"] && ($tag["label"] === "SECRET-" . $name);
				$out["told"][$id][$name] = strpos(json_encode($tag), "SECRET") !== false;
				$out["change"][$id][$name] = ws_change_allowed($viewer, "file", $file);
				$out["made"][$id][$name] = in_array("SECRET-" . $name, $made, true);
				$out["edit"][$id][$name] = pg_folder_edit_access($places[$name], $id, $viewer["role"]);
				$out["many"][$id][$name] = in_array($file, $many["ids"], true);
				$out["card"][$id][$name] = ws_change_people_open(array($viewer), "file", array($file));
				$out["alone"][$id][$name] = pg_file_open(array("id" => $file, "name" => "x", "folder" => $places[$name], "attachment" => 0), array("id" => $id))["open"];
			}
		}');

	if ($run === null) {
		return;
	}

	foreach (_workspace_file_readers_expected() as $id => $names) {
		foreach (array('alone', 'tag', 'told', 'many') as $road) {
			pg_assert_same($names, array_keys(array_filter($run[$road][$id])), $road . ' for person ' . $id);
		}

		pg_assert_same(($id < 5) ? $names : array(), array_keys(array_filter($run['made'][$id])), 'what an answer made, for person ' . $id);
		$edits = array_keys(array_filter($run['edit'][$id]));
		pg_assert_same(array_values(array_intersect($names, $edits)), array_keys(array_filter($run['change'][$id])), 'a change by person ' . $id . ': who edits the folder and opens the file');
		pg_assert_same(array(), array_values(array_diff(array_keys(array_filter($run['card'][$id])), $names)), 'the card for person ' . $id);
		pg_assert_same(array(count($names), count($names)), $run['count'][$id], 'the count for person ' . $id);
	}
}

// A note lock that is open gives its owner the file, nobody else.
function test_workspace_file_readers_open_lock()
{
	$run = _workspace_file_readers_run('
		$lock_closed = false;
		foreach ($people as $id => $viewer) {
			$out[$id] = array_keys(array_intersect_key(array_flip($files), ws_files_opened_ids($viewer, $files)));
		}
		function ws_files_opened_ids($viewer, $files) {
			require_once(PG_FUNCTIONS_DIR . "/includes/workspace/file_readers.php");
			$own = array();
			foreach ($files as $name => $file) { if (strpos($name, "locked") === 0) { $own[] = $file; } }
			return array_flip(ws_file_ids_opened($viewer, $own));
		}
		$out["files"] = $files;');

	if ($run === null) {
		return;
	}

	foreach (array(1, 2, 3, 4) as $id) {
		pg_assert_same(array($run['files']['locked_' . $id]), $run[$id], 'person ' . $id);
	}

	pg_assert_same(array(array(), array()), array($run[5], $run[8]));
}

// An answer others read is given the files of its own place and of what
// everybody there may read.
function test_workspace_file_readers_answer_for_others()
{
	$run = _workspace_file_readers_run('
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/file_readers.php");
		$ask = function ($id, $place, $more = array()) use ($people, $files) {
			$place += array("alone" => false, "channel" => 0, "told" => 0, "outsider" => false, "task" => 0, "request" => 0);
			$opened = ws_file_ids_opened(array("answers_in" => $place) + $more + $people[$id], array_values($files));
			return array_values(array_intersect(array_flip($files), array_intersect_key(array_flip($files), array_flip($opened))));
		};
		foreach (array(1, 2, 3, 4) as $id) {
			$out["open"][$id] = $ask($id, array("channel" => 10));
			$out["in"][$id] = $ask($id, array("channel" => 12));
			$out["outsider"][$id] = $ask($id, array("channel" => 12, "outsider" => true));
			$out["alone"][$id] = $ask($id, array("alone" => true, "channel" => 20 + $id));
		}
		$both = function ($id, $second, $channel) use ($people, $files) {
			$opened = ws_file_ids_opened(array("both" => array("viewer" => $people[$second], "channel" => $channel)) + $people[$id], array_values($files));
			return array_values(array_intersect_key(array_flip($files), array_flip($opened)));
		};
		$out["both"] = $both(1, 5, 0);
		$out["both_in"] = $both(1, 5, 12);');

	if ($run === null) {
		return;
	}

	$expected = _workspace_file_readers_expected();

	foreach (array(1, 2, 3, 4) as $id) {
		$own = array('talk_' . $id, 'note_' . $id, 'note_shared');
		// What a user may only view stays in their own talk.
		$views = ($id === 4) ? array('private', 'guest', 'registration', 'note_in_channel') : array();
		pg_assert_same(array_values(array_diff($expected[$id], $own, $views, array('channel_in', 'note_in_channel'))), $run['open'][$id], 'in an open channel, person ' . $id);
		pg_assert_same(array_values(array_diff($expected[$id], $own, $views, ($id === 4) ? array('channel_open') : array())), $run['in'][$id], 'in the file\'s own channel, person ' . $id);
		pg_assert_same(array_values(array_diff($expected[$id], $own, $views, array('channel_open'))), $run['outsider'][$id], 'with somebody from outside, person ' . $id);
		pg_assert_same($expected[$id], $run['alone'][$id], 'alone, person ' . $id);
	}

	pg_assert_same(array('public', 'private', 'guest', 'registration'), $run['both'], 'what both may open');
	pg_assert_same(array('public', 'private', 'guest', 'registration', 'channel_in'), $run['both_in'], 'and the files of the channel they meet in');
}

// A user reads a file they may only view in their own talk, is refused it in
// an answer others read, and changes it in neither.
function test_workspace_file_readers_a_file_a_user_may_only_view()
{
	$run = _workspace_file_readers_run('
		$tag = array(array("sigil" => "#", "type" => "file", "id" => $files["private"]));
		foreach (array("own talk" => array("alone" => true, "channel" => 24), "channel" => array("alone" => false, "channel" => 12)) as $where => $place) {
			$viewer = array("answers_in" => $place + array("told" => 0, "outsider" => false, "task" => 0, "request" => 0)) + $people[4];
			$out[$where] = array(ws_refs_resolve($viewer, $tag)["file:" . $files["private"]]["known"], ws_change_allowed($viewer, "file", $files["private"]));
			$out["kept " . $where] = array(ws_ai_kept_from_readers($viewer, "file", $files["private"]), ws_ai_kept_from_readers($viewer, "file", $files["channel_out"]), ws_ai_kept_from_readers($viewer, "file", 99999), ws_ai_kept_from_readers($viewer, "file", $files["talk_4"]));
		}');

	if ($run !== null) {
		pg_assert_same(array(true, false), $run['own talk'], 'read and changed in their own talk');
		pg_assert_same(array(false, false), $run['channel'], 'read and changed in an answer others read');
		// Whoever opens it alone hears that the others may not; a closed file is
		// told of as a number no file has.
		pg_assert_same(array(true, false, false, true), $run['kept channel'], 'the file of their own talk as well');
		pg_assert_same(array(false, false, false, false), $run['kept own talk']);
	}
}

// What is drawn for an answer uses only files that answer may tell of.
function test_workspace_file_readers_drawn_from()
{
	$run = _workspace_file_readers_run(pg_test_function_source('ws_ai_made_from_open') . '
		file_put_contents(PG_FUNCTIONS_DIR . "/includes/workspace/answer_readers.php", "<?php\n");
		function ws_ai_asker($row, $asker) { return array("answers_in" => $row["place"] + array("told" => 0, "outsider" => false, "task" => 0, "request" => 0)) + $asker; }
		foreach (array("own talk" => array("alone" => true, "channel" => 22), "open" => array("alone" => false, "channel" => 10), "in" => array("alone" => false, "channel" => 12)) as $where => $place) {
			$out[$where] = array_values(array_filter(array("channel_open", "channel_in", "talk_2", "private", "channel_out"), function ($name) use ($place, $people, $files) {
				return ws_ai_made_from_open($people[2], array("place" => $place), $files[$name]);
			}));
		}');

	if ($run !== null) {
		pg_assert_same(array('channel_open', 'channel_in', 'talk_2', 'private'), $run['own talk'], 'the own talk');
		pg_assert_same(array('channel_open', 'private'), $run['open'], 'a channel of the team');
		pg_assert_same(array('channel_open', 'channel_in', 'private'), $run['in'], 'a private channel');
	}

	foreach (array('ws_talk_picture_draw', 'ws_talk_video_make') as $function) {
		pg_assert_contains('ws_ai_made_from_open($asker, $row, ', pg_test_function_source($function), $function . '()');
	}
}

// Fifty tags cost what one does, for whoever asks and wherever.
function test_workspace_file_readers_ask_once_for_a_page_of_tags()
{
	$run = _workspace_file_readers_run('
		foreach (range(1, 50) as $n) { db::$lite->exec("INSERT INTO files VALUES (" . (900 + $n) . ", \'n\', " . (($n % 2) ? 112 : 111) . ", 0, 0)"); }
		$ask = function ($who, $ids) {
			db::$asked = 0;
			ws_refs_resolve($who, array_map(function ($id) { return array("sigil" => "#", "type" => "file", "id" => $id); }, $ids));
			return db::$asked;
		};
		$shared = array("answers_in" => array("alone" => false, "channel" => 12, "told" => 0, "outsider" => false, "task" => 0, "request" => 0)) + $people[4];
		foreach (array($people[1], $people[4], $shared) as $who) {
			$ask($who, array(901, 902));
			$out[] = array($ask($who, array(901, 902)), $ask($who, range(901, 950)));
		}');

	foreach ((array) $run as $index => $asked) {
		pg_assert_same($asked[0], $asked[1], 'the queries of two tags and of fifty, reader ' . $index);
		pg_assert_true($asked[1] < 30, $asked[1] . ' queries');
	}
}

// A road that stops asking stands out: each of these functions names the one
// answer, or the right a change rests on.
function test_workspace_file_readers_every_road_asks()
{
	foreach (array(
		'ws_refs_resolve' => 'ws_files_opened(', 'ws_change_allowed' => 'ws_files_opened(', 'ws_bulk_match' => 'ws_file_ids_opened(',
		'ws_change_people_open' => 'ws_files_open_to_all(', 'ws_change_opened_by' => 'ws_file_ids_opened(', 'ws_ai_made_files' => 'ws_files_opened(',
		'ws_scheduled_change_gone' => 'ws_file_ids_opened(', 'ws_task_files_resolve' => 'ws_refs_resolve(',
		'ws_change_closed' => 'ws_change_opened_by(', 'ws_title_records_open' => 'ws_change_opened_by(',
		'ws_change_write_file' => 'pg_files_held_ids(', 'ws_files_opened' => 'pg_files_open(',
	) as $function => $asks) {
		pg_assert_contains($asks, pg_test_function_source($function), $function . '()');
	}

	foreach (array('includes/api/resources/files.php' => 'pg_file_open(', 'includes/panel/search.php' => 'pg_files_open(') as $file => $asks) {
		pg_assert_contains($asks, (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
