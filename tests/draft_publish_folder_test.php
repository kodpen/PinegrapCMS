<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the folder a draft is published to (pg_page_draft_publish_folder(),
 * includes/fn/designer.php), on an SQLite database: its own while that folder
 * is there, the top folder for a draft without one and for one whose folder
 * in the Recycle Bin was open to everybody, and none, a person's to choose,
 * for every other folder that is gone.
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

/**
 * Runs $scenario in a process of its own. Folders: 1 the top one, 2 "Shop",
 * 3 "Members" (membership), 4 Drafts, 8 the Recycle Bin. In the bin: 20 taken
 * from the top folder, 21 taken from Members, 22 of its own private access,
 * 23 below 20, 24 taken from 20, 25 whose place is not known, 26 guest.
 *
 * @param string $scenario echoes one JSON value
 * @return mixed null where it cannot run
 */
function draft_publish_folder_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/../tests/helpers/function_text.php';
$pdo = pg_test_sqlite();
class db { public static $con = true; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $rows = db($sql)->fetchAll(PDO::FETCH_COLUMN); return $rows ? $rows[0] : ''; }
function lang($text) { if (!is_array($text)) { return $text; } foreach ($text['vars'] as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); } return $text['string']; }
function pg_page_draft_ready() { return true; }
function pg_recycle_bin_folder_id() { return 8; }
function pg_recycle_bin_folder_ids() { return array(8, 20, 21, 22, 23, 24, 25, 26); }
function pg_folder_shown_name($id) { return (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '$id'"); }
function pg_row_own_name($name, $id) { return preg_replace('/ \(deleted \d+\)$/', '', $name); }
foreach (array(
	'CREATE TABLE config (draft_folder_id INTEGER)',
	'CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_name TEXT, folder_access_control_type TEXT)',
	'CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER)',
	'CREATE TABLE page_drafts (page_id INTEGER, folder_id INTEGER)',
	'CREATE TABLE recycle_bin (id INTEGER, item_type TEXT, item_id INTEGER, original_parent_id INTEGER)',
	'INSERT INTO config VALUES (4)',
	"INSERT INTO folder VALUES (1, 0, 'Site', ''), (2, 1, 'Shop', 'public'), (3, 1, 'Members', 'membership'), (4, 1, 'Drafts', 'private'), (8, 1, 'Recycle Bin', 'private'),
		(20, 8, 'News (deleted 20)', ''), (21, 8, 'Club', ''), (22, 8, 'Team', 'private'), (23, 20, 'Old news', ''), (24, 8, 'Archive', ''), (25, 8, 'Lost', ''), (26, 8, 'Guests', 'guest')",
	"INSERT INTO recycle_bin VALUES (1, 'folder', 20, 1), (2, 'folder', 21, 3), (3, 'folder', 22, 1), (4, 'folder', 24, 20), (5, 'folder', 26, 1), (6, 'page', 25, 1)",
	'INSERT INTO page SELECT folder_id + 100, folder_name, 4 FROM folder WHERE folder_id <> 8',
	"INSERT INTO page VALUES (177, 'gone', 4), (199, 'none', 4)",
	'INSERT INTO page_drafts SELECT folder_id + 100, folder_id FROM folder',
	'INSERT INTO page_drafts VALUES (177, 77)',
) as $sql) {
	$pdo->exec($sql);
}
foreach (array('pg_page_draft_folder_id', 'pg_page_is_draft', 'pg_page_draft_publish_folder', 'pg_page_draft_publish_place', 'pg_page_publish_place', 'pg_page_top_folder_id', 'pg_binned_folder_was_public', 'pg_binned_folder_type', 'pg_page_publish_place_said', 'pg_page_draft_folder_said', 'pg_page_gone_folder_name', 'pg_page_draft_folder_hint', 'pg_page_drafts_unplaced', 'pg_page_judged_folder', 'pg_designer_save_place') as $name) {
	eval(pg_test_function_text('includes/fn/designer.php', $name));
}
PHP
	. "\n" . $scenario);
}

function test_draft_publish_folder_each_folder()
{
	$got = draft_publish_folder_run('$out = array(); foreach (array(102, 103, 199, 104, 120, 121, 122, 123, 124, 125, 126, 177) as $id) { $out[$id] = pg_page_draft_publish_folder($id); } echo json_encode($out);');

	if ($got === null) {
		return;
	}

	pg_assert_same(2, $got[102] ?? $got, 'its own folder');
	pg_assert_same(3, $got[103], 'its own folder, open to members');
	pg_assert_same(1, $got[199], 'never had one: the top folder');
	pg_assert_same(1, $got[104], 'the Drafts folder is none');
	pg_assert_same(1, $got[120], 'in the bin, open to everybody by its place');
	pg_assert_same(0, $got[121], 'in the bin, taken from a members folder');
	pg_assert_same(0, $got[122], 'in the bin, private');
	pg_assert_same(1, $got[123], 'below a public folder in the bin');
	pg_assert_same(1, $got[124], 'taken from a public folder that is in the bin too');
	pg_assert_same(0, $got[125], 'in the bin, its place not known');
	pg_assert_same(0, $got[126], 'in the bin, guests only');
	pg_assert_same(0, $got[177], 'deleted for good');
}

function test_draft_publish_folder_is_said()
{
	$got = draft_publish_folder_run('$out = array(); foreach (array(102, 120, 122, 177, 199) as $id) { $out[$id] = pg_page_draft_folder_said($id, "p") + array("hint" => pg_page_draft_folder_hint($id)); } echo json_encode($out);');

	if ($got === null) {
		return;
	}

	$none = array('refusal' => '', 'note' => '', 'hint' => '');
	pg_assert_same($none, $got[102] ?? $got);
	pg_assert_same($none, $got[199]);
	pg_assert_same('The folder "News" is in the Recycle Bin, so the page "p" goes to the folder "Site".', $got[120]['note'], 'the bin\'s mark is not part of the name');
	pg_assert_same('', $got[120]['refusal'] . $got[120]['hint']);
	pg_assert_contains('its folder "Team" is in the Recycle Bin', $got[122]['refusal']);
	pg_assert_contains('"Team"', $got[122]['hint']);
	pg_assert_contains('its folder is gone', $got[177]['refusal']);
	pg_assert_same('', $got[122]['note'] . $got[177]['note']);
}

// The top folder's rights decide who may work on a draft waiting for a
// folder; the list of those drafts is what the one-page question answers.
function test_draft_publish_folder_unplaced_and_judged()
{
	$got = draft_publish_folder_run(<<<'PHP'
$zero = array();
foreach (db_items('SELECT page_id FROM page') as $page) { if (pg_page_draft_publish_folder($page['page_id']) === 0) { $zero[] = (int) $page['page_id']; } }
$list = array_keys(pg_page_drafts_unplaced());
sort($list);
sort($zero);
echo json_encode(array($list, $zero, pg_page_judged_folder(122, 4), pg_page_judged_folder(103, 4)));
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(121, 122, 125, 126, 177), $got[0] ?? $got);
	pg_assert_same($got[1], $got[0], 'the list and the one-page question agree');
	pg_assert_same(array(1, 3), array($got[2], $got[3]));
}

// What a save names: a folder a person chose is taken; the one the screen
// was shown with, none and the Drafts folder keep the stored one.
function test_draft_publish_folder_of_a_save()
{
	$got = draft_publish_folder_run(<<<'PHP'
$draft = array('ready' => true, 'was' => true);
$to = function ($page, $sent, $plan) { $place = pg_designer_save_place($page, $sent, $plan); return $place ? array($place['folder'], $place['stored']) : null; };
echo json_encode(array(
	'none' => $to(122, 0, $draft), 'same' => $to(122, 22, $draft), 'drafts' => $to(122, 4, $draft), 'chosen' => $to(122, 2, $draft),
	'open' => $to(120, 1, $draft), 'binned' => $to(102, 21, $draft),
	'new' => $to(0, 0, array('ready' => true, 'was' => false)), 'copy' => $to(0, 22, array('ready' => true, 'was' => false)),
	'live' => $to(122, 2, array('ready' => true, 'was' => false)), 'old site' => $to(122, 2, array('ready' => false)),
));
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(0, 22), $got['none'] ?? $got);
	pg_assert_same(array(0, 22), $got['same']);
	pg_assert_same(array(0, 22), $got['drafts']);
	pg_assert_same(array(2, 2), $got['chosen'], 'a person chose it');
	pg_assert_same(array(1, 20), $got['open'], 'the folder it is shown with keeps the stored one');
	pg_assert_same(array(0, 21), $got['binned'], 'a folder gone meanwhile is asked for');
	pg_assert_same(array(1, 0), $got['new'], 'a new page: the top folder');
	pg_assert_same(array(0, 22), $got['copy'], 'a copy of a draft asks as the draft does');
	pg_assert_same(null, $got['live']);
	pg_assert_same(null, $got['old site']);
}
