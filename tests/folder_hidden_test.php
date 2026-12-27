<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager shows a folder to whoever may open its files
 * (includes/fn/folder_hidden.php): the folders of the Workspace's channels
 * and notes, by the answer of includes/fn/file_open.php. The functions
 * themselves run, on an SQLite database.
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

/**
 * Asks for one person, in a process of its own.
 *
 * Folder 1 is the root, 2 the Workspace's, 3 the notes', 4 an ordinary one
 * and 5 lies in it. Channel n keeps its files in folder 10 + n, whose
 * subfolder is 20 + n: 1 public, 2 private, 3 guest, 4 mailbox, 5 direct,
 * 6 assistant. Folder 31 is the note of person 7, 32 one shared with person
 * 6, 33 one of channel 2, 34 one shared in channel 2. Folder 35 belonged to a deleted channel.
 * Persons 1, 2 and 3 hold the roles 0, 1 and 2; 6 is a manager and 7 a user
 * in every channel, 8 an administrator out of the team, 9 a user out of
 * every channel; the users may edit every folder. $more adds that many
 * private channels, folders 1000 and on.
 *
 * @param int    $person
 * @param string $after  PHP run before the question
 * @param int    $more
 * @return array|null hidden, edit, queries, other; null without SQLite
 */
function folder_hidden_test_run($person, $after = '', $more = 0)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$lock = '';

	foreach (array('ws_note_lock_open_holds', 'ws_note_lock_behind_sql', 'ws_note_lock_folder_closed', 'ws_note_lock_folders_closed') as $name) {
		$lock .= pg_test_function_source($name) . "\n";
	}

	$doors = '';

	foreach (array('check_folder_access_in_array', 'get_folders_that_user_has_access_to', 'get_child_folders', 'pg_folder_shown_name') as $name) {
		$doors .= pg_test_function_source($name) . "\n";
	}

	preg_match('/^function api_folders_hidden_sql\(.*?^\}$/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/folders.php')), $api);
	$doors = str_replace(array('mysqli_query(', 'mysqli_fetch_assoc('), array('mysqli_query_rows(', 'mysqli_row('), $doors . $api[0] . "\n");

	// The product's file with its one reader of the database on SQLite, and
	// the Workspace's lock functions already there.
	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $box);
define('USER_LOGGED_IN', true);
define('USER_ID', $person);
$roles = array(1 => 0, 2 => 1, 3 => 2, 6 => 2, 7 => 3, 8 => 0, 9 => 3);
define('USER_ROLE', $roles[$person]);
class db { public static $con = null; }
$_SESSION = array();
$queries = 0;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function pg_file_open_rows($sql) { return db_items($sql); }
function db_items($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function e($value) { return $value; }
function escape($value) { return $value; }
function lang($text) { return $text; }
function db_q($sql, $values) { return new ArrayIterator(db_items(str_replace('?', "'" . (int) $values[0] . "'", $sql))); }
function mysqli_query_rows($con, $sql) { return new ArrayIterator(db_items($sql)); }
function mysqli_row($rows) { $row = $rows->current(); $rows->next(); return $row; }
function output_error($text) { exit($text); }
function api_current_app() { return array('owner' => array('id' => $GLOBALS['owner'])); }
function ws_note_lock_ready() { return true; }
function ws_note_lock_row($id) { return db_item("SELECT * FROM ws_note_locks WHERE user_id = " . (int) $id); }
function ws_note_lock_group_note_ids($id) { return array(); }
function ws_note_lock_session() { return $GLOBALS['lock_open'] ?? null; }
define('WS_NOTE_LOCK_UNTIL_SIGN_OUT', -1);
define('WS_NOTE_LOCK_EVERY_TIME', 0);
define('WS_NOTE_LOCK_EVERY_TIME_IDLE', 60);
foreach (array('config (recycle_folder_id, ws_folder_id, ws_notes_folder_id)',
	'folder (folder_id INTEGER PRIMARY KEY, folder_parent INTEGER, folder_name TEXT, folder_access_control_type TEXT)',
	'user (user_id INTEGER PRIMARY KEY, user_role INTEGER)', 'aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)',
	'ws_profiles (user_id INTEGER, excluded INTEGER)', 'ws_channels (id INTEGER PRIMARY KEY, kind TEXT, folder_id INTEGER)',
	'ws_channel_members (channel_id INTEGER, user_id INTEGER)', 'ws_notes (id INTEGER PRIMARY KEY, folder_id INTEGER, user_id INTEGER, owner_channel_id INTEGER, locked INTEGER DEFAULT 0)',
	'ws_note_shares (note_id INTEGER, user_id INTEGER, channel_id INTEGER)', 'ws_note_locks (user_id INTEGER, open_minutes INTEGER, pin_hash TEXT)',
	'ws_messages (id INTEGER, channel_id INTEGER, file_id INTEGER, deleted_at INTEGER)', 'files (id INTEGER, name TEXT, folder INTEGER, attachment INTEGER, erp_doc_type TEXT)',
	'file_translation (picture_file_id INTEGER, file_id INTEGER)', 'chat_messages (attachment_file_id INTEGER, conversation_id INTEGER)',
	'chat_conversations (id INTEGER, channel TEXT, initiator_user_id INTEGER, target_user_id INTEGER)') as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}
$run = function ($sql) use ($pdo) { $pdo->exec($sql); };
$folder = function ($id, $parent, $type = '') use ($run) { $run("INSERT INTO folder VALUES ($id, $parent, 'f$id', '$type')"); };
$run("INSERT INTO config VALUES (0, 2, 3)");
foreach (array(array(1, 0), array(2, 1, 'private'), array(3, 2), array(4, 1), array(5, 4)) as $row) { $folder(...$row); }
foreach ($roles as $id => $role) { $run("INSERT INTO user VALUES ($id, $role)"); }
$run("INSERT INTO ws_profiles VALUES (8, 1)");
foreach (array(7, 9) as $id) { $run("INSERT INTO aclfolder VALUES ($id, 1, 2, '')"); }
foreach (array('public', 'private', 'guest', 'mailbox', 'direct', 'assistant') as $n => $kind) {
	$n++;
	$folder(10 + $n, 2);
	$folder(20 + $n, 10 + $n);
	$run("INSERT INTO ws_channels VALUES ($n, '$kind', " . (10 + $n) . ")");
	foreach (array(6, 7) as $id) { $run("INSERT INTO ws_channel_members VALUES ($n, $id)"); }
}
foreach (array(31 => array(7, 0), 32 => array(7, 0), 33 => array(7, 2), 34 => array(9, 0)) as $id => $note) {
	$folder($id, 3);
	$run("INSERT INTO ws_notes VALUES ($id, $id, $note[0], $note[1], 0)");
}
$run("INSERT INTO ws_note_shares VALUES (32, 6, 0)");
$run("INSERT INTO ws_note_shares VALUES (34, 0, 2)");
$folder(35, 2);
for ($n = 0; $n < $more; $n++) {
	$folder(1000 + $n, 2);
	$run("INSERT INTO ws_channels VALUES (" . (1000 + $n) . ", 'private', " . (1000 + $n) . ")");
}
require(PG_FUNCTIONS_DIR . '/includes/authentication.php');
PHP;

	// A copy of the four files, as the product's own reader of the database
	// is replaced in one of them.
	$box = sys_get_temp_dir() . '/pgfh' . getmypid() . mt_rand();
	mkdir($box . '/includes/fn', 0700, true);
	mkdir($box . '/includes/workspace', 0700, true);
	file_put_contents($box . '/includes/workspace/bootstrap.php', "<?php\n" . $lock);
	file_put_contents($box . '/includes/record_files.php', '<?php function pg_record_file_own_access($file_id, $user_id) { return false; }');

	foreach (array('authentication.php', 'fn/file_open.php', 'fn/folder_hidden.php', 'fn/workspace_file_gate.php') as $name) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $name);
		file_put_contents($box . '/includes/' . $name, str_replace(array('function pg_file_open_rows(', 'function pg_load_user_row('), array('function pg_file_open_rows_of_mysql(', 'function pg_load_user_row_of_mysql('), $source));
	}

	$result = pg_test_php_run('error_reporting(E_ALL); $box = ' . var_export($box, true) . '; $person = ' . (int) $person . '; $more = ' . (int) $more . ";\n" . $world . "\n" . $doors . '
		if (!function_exists("pg_load_user_row")) { function pg_load_user_row($id) { return array("id" => $id, "role" => $GLOBALS["roles"][$id], "member_id" => "", "manage_workspace" => ($GLOBALS["roles"][$id] > 2) ? 1 : 0); } }
		' . $after . '
		require_once(PG_FUNCTIONS_DIR . "/includes/fn/folder_hidden.php");
		$queries = 0;
		$hidden = pg_folders_hidden_ids();
		sort($hidden);
		$asked = $queries;
		$sql = pg_folders_hidden_sql("folder_id");
		$edit = array();
		foreach (array(1, 4, 5, 11, 12, 13, 14, 15, 16, 22, 31, 32, 33, 34, 35) as $id) { if (check_edit_access($id)) { $edit[] = $id; } }
		$listed = array_map("intval", get_folders_that_user_has_access_to($person));
		sort($listed);
		$user = array("id" => $person, "role" => USER_ROLE);
		$given = array(4, 11, 12, 22, 31);
		echo json_encode(array("listed" => array_values(array_intersect($listed, array(1, 4, 5, 11, 12, 13, 14, 15, 16, 22, 31, 32, 33, 34, 35))),
			"in_list" => array_values(array_filter($given, function ($id) use ($given) { return check_folder_access_in_array($id, $given); })),
			"names" => array(pg_folder_shown_name(4), pg_folder_shown_name(12)),
			"api" => array_map(function ($id) use ($person) { $GLOBALS["owner"] = $id; return strpos(api_folders_hidden_sql("folder.folder_id"), "12,") !== false; }, array(1, 6)),
			"answers" => $answers ?? null, "hidden" => $hidden, "edit" => $edit, "queries" => $asked, "other" => pg_folder_hidden(12, array("id" => 6)), "sql" => $sql));');

	foreach (array_merge(glob($box . '/includes/*/*'), glob($box . '/includes/*.php')) as $path) {
		unlink($path);
	}

	foreach (array('/includes/fn', '/includes/workspace', '/includes', '') as $path) {
		rmdir($box . $path);
	}

	pg_assert_true(is_array($result) && isset($result['hidden']), (string) ($result['error'] ?? ''));

	return $result;
}

function test_folder_hidden_from_staff_who_may_not_open_its_files()
{
	foreach (array(1, 2, 3) as $person) {
		$answer = folder_hidden_test_run($person);

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(12, 13, 14, 15, 16, 22, 23, 24, 25, 26, 31, 32, 33, 34), $answer['hidden'], 'person ' . $person);
		pg_assert_same(array(1, 4, 5, 11, 35), $answer['edit'], 'nor is one reached by its number, person ' . $person);
		pg_assert_same(array(4, 11), $answer['in_list'], 'nor one in a list');
		pg_assert_same(array('f4', '#12'), $answer['names'], 'a stored one is told by its number');
		pg_assert_same(array(true, false), $answer['api'], 'an API application follows its owner');
		pg_assert_same(false, $answer['other'], 'a member asked about by id');
		pg_assert_same(' AND folder_id NOT IN (12,', substr($answer['sql'], 0, 26));
	}
}

function test_folder_shown_to_who_may_open_its_files()
{
	$member = folder_hidden_test_run(6);

	if ($member === null) {
		return;
	}

	pg_assert_same(array(31), $member['hidden'], 'a manager in every channel: a note they do not read');

	$user = folder_hidden_test_run(7);
	pg_assert_same(array(), $user['hidden'], 'a user in every channel');
	pg_assert_same(array(1, 4, 5, 11, 12, 13, 14, 15, 16, 22, 31, 32, 33, 34, 35), $user['edit']);
	pg_assert_same($user['edit'], $user['listed']);
	pg_assert_same(array('f4', 'f12'), $user['names']);

	pg_assert_same(array(), folder_hidden_test_run(9)['hidden'], 'a user given the folders by hand keeps them');
	pg_assert_true(in_array(11, folder_hidden_test_run(8)['hidden'], true), 'staff out of the team');
}

function test_folder_shown_while_the_channel_is_open_for_inspection()
{
	foreach (array(1, 2, 3) as $person) {
		$open = '$pdo->exec("DELETE FROM ws_channel_members WHERE user_id = 6"); $_SESSION["software"]["ws_audit"] = array(2 => 1, 3 => 1, 4 => 1, 5 => 1, 6 => 1);';
		$answer = folder_hidden_test_run($person, $open);

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(14, 15, 16, 24, 25, 26, 31, 32, 34), $answer['hidden'], 'a private channel with its own note and a guest room, person ' . $person);
	}

	$staff = folder_hidden_test_run(1, '$_SESSION["software"]["ws_audit"] = array(2 => 1);');
	pg_assert_true(in_array(12, $staff['hidden'], true), 'not one a member of staff is in');
}

function test_folder_of_a_locked_note_follows_the_lock()
{
	$lock = '$pdo->exec("UPDATE ws_notes SET locked = 1 WHERE id = 31"); $pdo->exec("INSERT INTO ws_note_locks VALUES (7, 5, \'x\')");';
	$closed = folder_hidden_test_run(7, $lock);

	if ($closed === null) {
		return;
	}

	pg_assert_same(array(31), $closed['hidden']);
	pg_assert_same(array(), folder_hidden_test_run(7, $lock . ' $lock_open = array("user_id" => 7, "used_at" => time(), "note_id" => 31);')['hidden']);
}

function test_folder_hidden_asks_as_much_for_many_channels()
{
	$few = folder_hidden_test_run(1, '', 5);

	if ($few === null) {
		return;
	}

	$many = folder_hidden_test_run(1, '', 400);
	pg_assert_same(409, count($many['hidden']) - 5);
	pg_assert_same($few['queries'], $many['queries'], 'no query a folder');
	pg_assert_true($few['queries'] < 25, 'queries: ' . $few['queries']);
}

function test_explorer_session_leaves_a_hidden_folder()
{
	$door = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/explorer.php'));

	preg_match('/    \$folder_hidden = .*?\n    }\n/s', $door, $part);
	pg_assert_true(isset($part[0]), 'the File Manager asks before it opens a folder');

	$run = function ($request, $explorer_catalog_request, $folder_id) use ($part) {
		$_SESSION['software']['explorer']['folder']['folder_id'] = $folder_id;
		eval(str_replace('pg_folder_hidden($folder_id)', '($folder_id === 12)', $part[0]));

		return array($folder_hidden, $folder_id, $_SESSION['software']['explorer']['folder']['folder_id']);
	};

	pg_assert_same(array(true, '', ''), $run(array('folder_id' => 12), false, 12), 'named: refused and forgotten');
	pg_assert_same(array(false, '', ''), $run(array(), false, 12), 'remembered: starts at the top');
	pg_assert_same(array(false, 12, 12), $run(array(), true, 12), 'the catalog has no folder');
	pg_assert_same(array(false, 4, 4), $run(array('folder_id' => 4), false, 4), 'any other folder');
	unset($_SESSION['software']['explorer']);
}

/**
 * What the file gate answers one person for a file in each of the folders
 * below a room's folder. Folder 42 lies in 22, two levels below channel 2's
 * 12; 43 beside it is public; 48 is channel 8's, a public one, and lies in
 * 22, with 49 in it; 51 lies in the note's 31 and 52 in it; 44 is channel 2's
 * own below its note's 33; 45 lies in the ordinary 5.
 *
 * @param int    $person the request's
 * @param string $after
 * @param string $asked  PHP: the person asked for, null for the request's own
 * @return array|null folder id => 'open' or the reason; and places, beyond
 */
function folder_hidden_test_below($person, $after = '', $asked = 'null')
{
	$run = folder_hidden_test_run($person, '
		foreach (array(array(42, 22), array(43, 22, "public"), array(48, 22), array(49, 48), array(51, 31), array(52, 51), array(53, 33), array(44, 53), array(45, 5)) as $row) { $folder(...$row); }
		$run("INSERT INTO ws_channels VALUES (8, \'public\', 48)");
		' . $after . '
		require_once(PG_FUNCTIONS_DIR . "/includes/fn/file_open.php");
		$files = array();
		foreach (array(12, 22, 42, 43, 49, 23, 24, 25, 26, 52, 44, 45) as $id) { $files[] = array("id" => 900 + $id, "name" => "a.png", "folder_id" => $id, "attachment" => 0); }
		$answers = array("places" => array(), "beyond" => array());
		$before = $queries;
		foreach (pg_files_open($files, ' . $asked . ') as $id => $answer) { $answers[$id - 900] = $answer["open"] ? "open" : $answer["reason"]; }
		$answers["queries"] = $queries - $before;
		$answers["one"] = pg_file_open($files[2], ' . $asked . ')["open"];
		foreach (pg_files_places($files) as $id => $place) { $answers["places"][$id - 900] = $place["channel"] . "/" . $place["note"]; }
		foreach (pg_files_beyond_folder($files) as $id => $yes) { $answers["beyond"][] = $id - 900; }
	');

	return $run ? $run['answers'] : null;
}

function test_room_rule_holds_below_its_folder_for_staff()
{
	foreach (array(1, 2, 3) as $person) {
		$answers = folder_hidden_test_below($person);

		if ($answers === null) {
			return;
		}

		foreach (array(12, 22, 42, 43, 23, 24, 25, 26, 44) as $folder) {
			pg_assert_same('workspace', $answers[$folder], 'person ' . $person . ', folder ' . $folder);
		}

		pg_assert_same('note', $answers[52], 'below a note, person ' . $person);
		pg_assert_same('open', $answers[49], 'the nearest room answers, person ' . $person);
		pg_assert_same('open', $answers[45], 'an ordinary folder');
		pg_assert_same(false, $answers['one'], 'one file asked alone');
	}
}

function test_room_rule_opens_below_its_folder()
{
	$member = folder_hidden_test_below(6);

	if ($member === null) {
		return;
	}

	foreach (array(12, 22, 42, 43, 49, 23, 24, 25, 26, 44, 45) as $folder) {
		pg_assert_same('open', $member[$folder], 'a member, folder ' . $folder);
		pg_assert_same('open', folder_hidden_test_below(7, '$run("DELETE FROM aclfolder WHERE aclfolder_user = 7"); $run("INSERT INTO aclfolder VALUES (7, 5, 1, \'0000-00-00\')");')[$folder], 'a user in the room, folder ' . $folder);
	}

	$audit = folder_hidden_test_below(1, '$run("DELETE FROM ws_channel_members WHERE user_id = 6"); $_SESSION["software"]["ws_audit"] = array(2 => 1, 3 => 1, 4 => 1);');
	pg_assert_same(array('open', 'open', 'open', 'open', 'workspace'), array($audit[42], $audit[43], $audit[23], $audit[44], $audit[24]), 'a room open for inspection, never a mailbox');
	pg_assert_same('open', folder_hidden_test_below(7)[52], 'the note\'s owner');
}

function test_folder_below_a_room_keeps_its_own_access_for_the_rest()
{
	$visitor = folder_hidden_test_below(1, '', 'array("id" => 0)');

	if ($visitor === null) {
		return;
	}

	pg_assert_same(array('private', 'open', 'private', 'private'), array($visitor[42], $visitor[43], $visitor[12], $visitor[52]), 'nobody signed in');

	$given = folder_hidden_test_below(9, '$run("DELETE FROM aclfolder WHERE aclfolder_user = 9"); $run("INSERT INTO aclfolder VALUES (9, 42, 1, \'0000-00-00\')");');
	pg_assert_same(array('open', 'open', 'private', 'private'), array($given[42], $given[43], $given[22], $given[52]), 'a user given one folder by hand');
}

function test_right_by_hand_below_a_room_counts_again_once_out_of_its_members()
{
	$right = '$run("DELETE FROM aclfolder WHERE aclfolder_user = 9"); $run("INSERT INTO aclfolder VALUES (9, 42, 1, \'0000-00-00\')"); $run("INSERT INTO ws_profiles VALUES (9, 1)");';
	$refused = folder_hidden_test_below(9, $right . ' $run("INSERT INTO ws_channel_members VALUES (2, 9)");');

	if ($refused === null) {
		return;
	}

	pg_assert_same(array('workspace', 'workspace', 'workspace'), array($refused[12], $refused[42], $refused[43]), 'whoever the room refuses is refused below it');

	$out = folder_hidden_test_below(9, $right . ' $run("INSERT INTO ws_channel_members VALUES (2, 9)"); $run("DELETE FROM ws_channel_members WHERE channel_id = 2 AND user_id = 9");');
	pg_assert_same(array('private', 'open', 'open'), array($out[12], $out[42], $out[43]), 'taken out of the members, the right given by hand counts');
}

function test_lock_of_a_note_holds_below_its_folder()
{
	$lock = '$run("UPDATE ws_notes SET locked = 1 WHERE id = 31"); $run("INSERT INTO ws_note_locks VALUES (7, 5, \'x\')");';
	$closed = folder_hidden_test_below(7, $lock);

	if ($closed !== null) {
		pg_assert_same('note_lock', $closed[52]);
		pg_assert_same('open', folder_hidden_test_below(7, $lock . ' $lock_open = array("user_id" => 7, "used_at" => time(), "note_id" => 31);')[52]);
	}
}

function test_file_below_a_room_belongs_to_the_room()
{
	$answers = folder_hidden_test_below(1);

	if ($answers === null) {
		return;
	}

	pg_assert_same(array(12 => '2/0', 22 => '2/0', 42 => '2/0', 43 => '2/0', 49 => '8/0', 23 => '3/0', 24 => '4/0', 25 => '5/0', 26 => '6/0', 52 => '0/31', 44 => '2/0'), $answers['places']);
	pg_assert_same(array(12, 22, 42, 49, 23, 24, 25, 26, 52, 44), $answers['beyond'], 'the site search keeps the files of a folder opened to visitors');
}

function test_room_of_a_file_survives_a_loop_and_the_bin()
{
	$loop = folder_hidden_test_below(1, '$run("UPDATE folder SET folder_parent = 45 WHERE folder_id = 5");');

	if ($loop === null) {
		return;
	}

	pg_assert_same('open', $loop[45], 'two folders in each other');

	$binned = '$folder(60, 1); $run("UPDATE config SET recycle_folder_id = 60"); $run("UPDATE folder SET folder_parent = 60 WHERE folder_id = 22");
		$pdo->exec("CREATE TABLE recycle_bin (id INTEGER, item_type TEXT, item_id INTEGER, original_parent_id INTEGER)"); $run("INSERT INTO recycle_bin VALUES (1, \'folder\', 22, 12)");';
	pg_assert_same('workspace', folder_hidden_test_below(1, $binned)[42], 'a folder thrown away is asked where it lay');
	pg_assert_same('open', folder_hidden_test_below(6, $binned)[42]);
}

/**
 * What the site search keeps, for the request's person, of rows for a page,
 * for one file in each folder of folder_hidden_test_below(), for one in a
 * guest folder (61) and for a name no file has.
 *
 * @param int    $person
 * @param string $after
 * @param int    $more   that many files more in folder 22
 * @return array|null listed (folder ids, 'page'), queries
 */
function folder_hidden_test_search($person, $after = '', $more = 0)
{
	$run = folder_hidden_test_run($person, '
		foreach (array(array(42, 22), array(43, 22, "public"), array(48, 22), array(49, 48), array(51, 31), array(52, 51), array(45, 5), array(61, 1, "guest")) as $row) { $folder(...$row); }
		$run("INSERT INTO ws_channels VALUES (8, \'public\', 48)");
		$run("ALTER TABLE files ADD COLUMN design INTEGER DEFAULT 0");
		$rows = array(array("page_id" => 5, "url" => "page", "title" => "Page"), array("page_id" => 0, "url" => "gone.txt", "title" => "gone.txt"));
		foreach (array(11, 12, 22, 42, 43, 49, 52, 45, 61) as $id) {
			$run("INSERT INTO files (id, name, folder, attachment) VALUES (" . (900 + $id) . ", \'f$id.txt\', $id, 0)");
			$rows[] = array("page_id" => 0, "url" => "f$id.txt", "title" => "f$id.txt", "folder" => $id);
		}
		for ($n = 0; $n < ' . (int) $more . '; $n++) {
			$run("INSERT INTO files (id, name, folder, attachment) VALUES (" . (5000 + $n) . ", \'more$n.txt\', 22, 0)");
			$rows[] = array("page_id" => 0, "url" => "more$n.txt", "title" => "more$n.txt", "folder" => "more");
		}
		' . $after . '
		' . pg_test_function_source('pg_search_items_open') . '
		' . (function_exists('pg_search_items_files_open') ? pg_test_function_source('pg_search_items_files_open') : '') . '
		$before = $queries;
		$answers = array("listed" => array());
		foreach (pg_search_items_open($rows) as $row) { $answers["listed"][] = $row["folder"] ?? $row["url"]; }
		$answers["queries"] = $queries - $before;
	');

	return $run ? $run['answers'] : null;
}

function test_site_search_lists_staff_the_files_they_may_open()
{
	foreach (array(1, 2, 3) as $person) {
		$answers = folder_hidden_test_search($person);

		if ($answers === null) {
			return;
		}

		pg_assert_same(array('page', 11, 49, 45, 61), $answers['listed'], 'outside the private channel and the note, person ' . $person);
	}

	pg_assert_same(array('page', 11, 12, 22, 42, 43, 49, 45, 61), folder_hidden_test_search(6)['listed'], 'a manager in the channel');

	$audit = '$run("DELETE FROM ws_channel_members WHERE user_id = 6"); $_SESSION["software"]["ws_audit"] = array(2 => 1);';
	pg_assert_same(array('page', 11, 12, 22, 42, 43, 49, 45, 61), folder_hidden_test_search(1, $audit)['listed'], 'the channel open for inspection');
}

function test_site_search_asks_as_a_channel_is_now()
{
	$public = folder_hidden_test_search(1, '$run("UPDATE ws_channels SET kind = \'public\' WHERE id = 2");');

	if ($public === null) {
		return;
	}

	pg_assert_same(array('page', 11, 12, 22, 42, 43, 49, 45, 61), $public['listed'], 'a public channel');
	pg_assert_same(array('page', 49, 45, 61), folder_hidden_test_search(1, '$run("UPDATE ws_channels SET kind = \'private\' WHERE id = 1");')['listed'], 'one made private since its file was indexed');
}

function test_site_search_leaves_the_folders_own_access_to_its_fence()
{
	$nobody = folder_hidden_test_search(1, '$run("DELETE FROM user WHERE user_id = 1"); function pg_load_user_row($id) { return null; }');

	if ($nobody === null) {
		return;
	}

	$rows = array('page', 11, 12, 22, 42, 43, 49, 52, 45, 61);
	pg_assert_same($rows, $nobody['listed'], 'nobody signed in');
	pg_assert_same($rows, folder_hidden_test_search(9, '$run("DELETE FROM aclfolder WHERE aclfolder_user = 9"); $run("INSERT INTO ws_profiles VALUES (9, 1)");')['listed'], 'a user of the site who is in no channel');
}

function test_site_search_asks_once_for_all_its_files()
{
	$few = folder_hidden_test_search(1);

	if ($few === null) {
		return;
	}

	$many = folder_hidden_test_search(1, '', 90);
	pg_assert_same($few['listed'], $many['listed']);
	pg_assert_same($few['queries'], $many['queries'], 'no query a file');
	pg_assert_true($few['queries'] < 25, 'queries: ' . $few['queries']);
}

function test_site_search_counts_what_is_left()
{
	pg_assert_contains('return pg_search_items_open($items);', pg_test_function_source('pg_search_fulltext_items'), 'both search pages read through one place, before they count');
}

/**
 * Which promoted results of the site search one person is shown: files of a
 * public folder (62), of a private one (63), of the private channel 2's (12)
 * and of one asking for a registration (64), a page of 62 and one of 63.
 *
 * @param int    $person 9 is a user of the site
 * @param string $after
 * @return array|null the addresses shown
 */
function folder_hidden_test_promoted($person, $after = '')
{
	$source = '';

	foreach (array('pg_search_promoted_row', 'pg_search_promoted_file', 'encode_url_path', 'pg_short_link_without_language') as $name) {
		$source .= function_exists($name) ? pg_test_function_source($name) . "\n" : '';
	}

	$run = folder_hidden_test_run($person, '
		foreach (array(array(62, 1, "public"), array(63, 1, "private"), array(64, 1, "registration")) as $row) { $folder(...$row); }
		$run("DELETE FROM aclfolder WHERE aclfolder_user = 9");
		$run("ALTER TABLE folder ADD COLUMN folder_archived TEXT DEFAULT \'0\'");
		$run("CREATE TABLE page (page_id INTEGER, page_name TEXT, page_title TEXT, page_meta_description TEXT, page_folder INTEGER, page_search TEXT)");
		foreach (array(62, 63, 12, 64) as $id) { $run("INSERT INTO files (id, name, folder, attachment) VALUES (" . (900 + $id) . ", \'f$id.pdf\', $id, 0)"); }
		foreach (array(62, 63) as $id) { $run("INSERT INTO page VALUES ($id, \'p$id\', \'P\', \'\', $id, \'1\')"); }
		$run("INSERT INTO files (id, name, folder, attachment) VALUES (990, \'both\', 63, 0)");
		$run("INSERT INTO page VALUES (90, \'both\', \'Both\', \'\', 62, \'1\')");
		function pg_page_view_access($id, $folder, $always) { return check_view_access($folder, $always); }
		' . $after . '
		' . $source . '
		$answers = array();
		foreach (array("f62.pdf", "f63.pdf", "f12.pdf", "f64.pdf", "p62", "p63", "both", "shop/item", "gone.pdf",
			"f62.pdf?v=2", "f63.pdf?v=2#page=3", "files/f62.pdf", "files/f63.pdf", "en/f63.pdf", "en/files/f63.pdf", "Files/en/f63.pdf") as $url) {
			if (pg_search_promoted_row(array("url" => $url, "title" => "T")) !== null) { $answers[] = $url; }
		}
	');

	return $run ? $run['answers'] : null;
}

function test_promoted_file_is_shown_to_who_may_open_it()
{
	$prefix = 'define("TRANSLATION_PREFIXES", "en=en"); function pg_short_link_language_prefixes() { return array("en" => "en"); } ';
	$everybody = array('f62.pdf', 'p62', 'shop/item', 'gone.pdf', 'f62.pdf?v=2', 'files/f62.pdf');
	$nobody = folder_hidden_test_promoted(9, $prefix . '$run("DELETE FROM user WHERE user_id = 9"); function pg_load_user_row($id) { return null; }');

	if ($nobody === null) {
		return;
	}

	pg_assert_same($everybody, $nobody, 'nobody signed in: neither a closed file nor a closed page');

	$out = '$run("INSERT INTO ws_profiles VALUES (9, 1)"); ';
	pg_assert_same(array('f62.pdf', 'f64.pdf', 'p62', 'shop/item', 'gone.pdf', 'f62.pdf?v=2', 'files/f62.pdf'),
		folder_hidden_test_promoted(9, $prefix . $out), 'signed in, without a right on the private folder');

	pg_assert_same(array('f62.pdf', 'f63.pdf', 'f64.pdf', 'p62', 'p63', 'both', 'shop/item', 'gone.pdf', 'f62.pdf?v=2', 'f63.pdf?v=2#page=3',
		'files/f62.pdf', 'files/f63.pdf', 'en/f63.pdf', 'en/files/f63.pdf', 'Files/en/f63.pdf'),
		folder_hidden_test_promoted(9, $prefix . $out . '$run("INSERT INTO aclfolder VALUES (9, 63, 1, \'0000-00-00\')");'), 'signed in, with a view right on it');

	$staff = folder_hidden_test_promoted(1, $prefix);
	pg_assert_true(in_array('f63.pdf', $staff, true), 'staff open every private folder');
	pg_assert_true(!in_array('f12.pdf', $staff, true), 'but not a private channel\'s file');
	pg_assert_true(in_array('f12.pdf', folder_hidden_test_promoted(6, $prefix), true), 'a member of the channel');
}
