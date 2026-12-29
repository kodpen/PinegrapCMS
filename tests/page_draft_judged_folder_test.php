<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the folder that decides who may work on a draft, on an SQLite
 * database: the lists' condition (pg_page_judged_folder_sql()), the map a
 * list's rows are asked of (pg_page_draft_judged_folders()) and the answer
 * for one page (pg_page_judged_folder()) are the same, All My Pages lists
 * what the Page Design Studio opens, and the Studio opens a page of its
 * design the person may edit (pg_designer_open_page()).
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
 * Runs $scenario in a process of its own, on a site of these folders: 1 the
 * top one, 2 "Shop" (public), 3 "Team" (private), 4 Drafts (private), 8 the
 * Recycle Bin with 9 in it. Pages 10 and 11 are live, in Shop and in Team.
 * Drafts: 20 goes to Shop, 21 to Team, 22 names no folder, 23 one that is
 * gone, 24 one in the bin, 25 the Drafts folder itself.
 *
 * @param string $scenario echoes one JSON value; $as(role, folders) sets who asks
 * @param int    $drafts   the Drafts folder in the settings
 * @return mixed null where it cannot run
 */
function page_draft_judged_folder_run($scenario, $drafts = 4)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run('$drafts = ' . (int) $drafts . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/../tests/helpers/function_text.php';
$pdo = pg_test_sqlite();
$queries = 0;
$mine = array();
class db { public static $con = true; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $rows = db($sql)->fetchAll(PDO::FETCH_COLUMN); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function lang($text) { if (!is_array($text)) { return $text; } foreach ($text['vars'] as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', $value, $text['string']); } return $text['string']; }
function pg_page_draft_ready() { return true; }
function pg_recycle_bin_folder_ids() { return array(8, 9); }
function check_edit_access($folder) { return ($GLOBALS['user']['role'] < 3) || in_array((int) $folder, $GLOBALS['mine'], true); }
function get_folders_that_user_has_access_to($id) { return $GLOBALS['mine']; }
function pg_binned_folder_was_public($folder) { return false; }
function get_access_control_type($folder) { return in_array((int) $folder, array(1, 2), true) ? 'public' : 'private'; }
foreach (array(
	'CREATE TABLE config (draft_folder_id INTEGER)',
	'CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER)',
	'CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER)',
	'CREATE TABLE page_drafts (page_id INTEGER, folder_id INTEGER)',
	"INSERT INTO config VALUES ($drafts)",
	'INSERT INTO folder VALUES (1, 0), (2, 1), (3, 1), (4, 1), (8, 1), (9, 8)',
	"INSERT INTO page VALUES (10, 'live-shop', 2), (11, 'live-team', 3), (20, 'to-shop', 4), (21, 'to-team', 4), (22, 'to-none', 4), (23, 'to-gone', 4), (24, 'to-binned', 4), (25, 'to-drafts', 4)",
	'INSERT INTO page_drafts VALUES (20, 2), (21, 3), (23, 77), (24, 9), (25, 4)',
) as $sql) {
	$pdo->exec($sql);
}
foreach (array('pg_page_draft_folder_id', 'pg_page_is_draft', 'pg_page_off_site_folder_ids', 'pg_page_draft_publish_folder', 'pg_page_draft_publish_place', 'pg_page_publish_place', 'pg_page_top_folder_id', 'pg_page_judged_folder', 'pg_page_draft_targets', 'pg_page_draft_judged_folders', 'pg_page_judged_folder_sql', 'pg_page_judged_folder_condition') as $name) {
	eval(pg_test_function_text('includes/fn/designer.php', $name));
}
eval(pg_test_function_text('includes/fn/page_list.php', 'pg_page_list_rights_where'));
require $pg_dir . '/includes/designer_access.php';
$as = function ($role, $folders = array()) { $GLOBALS['mine'] = $folders; return $GLOBALS['user'] = array('id' => 5, 'role' => $role); };
$listed = function ($user) { $rights = pg_page_list_rights_where($user); return array_map('intval', db_values('SELECT page.page_id FROM page' . ($rights === '' ? '' : ' WHERE ' . $rights) . ' ORDER BY page.page_id')); };
$opened = function ($user) { $out = array(); foreach (db_items('SELECT page_id, page_folder FROM page ORDER BY page_id') as $page) { if (pg_designer_page_access($page, $user) === 'edit') { $out[] = (int) $page['page_id']; } } return $out; };
PHP
	. "\n" . $scenario);
}

// The right on the folder a draft goes to lists it, the right on the Drafts
// folder does not, and the list and the Studio agree for every combination.
function test_page_draft_judged_folder_the_list_is_the_studios()
{
	$got = page_draft_judged_folder_run(<<<'PHP'
$out = array();
foreach (array('' => array(), 'shop' => array(2), 'drafts' => array(4), 'both' => array(2, 4), 'team' => array(3), 'top' => array(1), 'every' => array(1, 2, 3, 4)) as $name => $folders) {
	$user = $as(3, $folders);
	$out['user ' . $name] = array($listed($user), $opened($user));
}
foreach (array(0, 1, 2) as $role) {
	$user = $as($role);
	$out['role ' . $role] = array($listed($user), $opened($user));
}
echo json_encode($out);
PHP
	);

	if ($got === null) {
		return;
	}

	$all = array(10, 11, 20, 21, 22, 23, 24, 25);

	foreach (array(
		'user '       => array(),
		'user shop'   => array(10, 20),
		'user drafts' => array(),
		'user both'   => array(10, 20),
		'user team'   => array(11, 21),
		// No folder to go to, one that is gone, binned or the Drafts folder:
		// the top folder's rights decide.
		'user top'    => array(22, 23, 24, 25),
		'user every'  => $all,
		'role 0'      => $all,
		'role 1'      => $all,
		'role 2'      => $all,
	) as $who => $pages) {
		pg_assert_same($pages, $got[$who][0] ?? $got, $who . ': the list');
		pg_assert_same($pages, $got[$who][1] ?? $got, $who . ': the Studio');
	}
}

// The map a list asks its rows of gives what the one-page question gives,
// with the same number of reads for one draft and for many.
function test_page_draft_judged_folder_map_and_one_page_agree()
{
	$got = page_draft_judged_folder_run(<<<'PHP'
$one = array();
foreach (db_items('SELECT page_id, page_folder FROM page') as $page) { $one[$page['page_id']] = pg_page_judged_folder($page['page_id'], $page['page_folder']); }
$queries = 0;
$map = pg_page_draft_judged_folders();
$few = $queries;
$pdo->exec('INSERT INTO page SELECT page_id + 100, page_name, 4 FROM page');
$queries = 0;
pg_page_draft_judged_folders();
echo json_encode(array('one' => $one, 'map' => $map, 'reads' => array($few, $queries)));
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(10 => 2, 11 => 3, 20 => 2, 21 => 3, 22 => 1, 23 => 1, 24 => 1, 25 => 1), $got['one'] ?? $got);
	pg_assert_same(array(20 => 2, 21 => 3, 22 => 1, 23 => 1, 24 => 1, 25 => 1), $got['map'] ?? $got, 'the drafts alone');
	pg_assert_same($got['reads'][0] ?? 0, $got['reads'][1] ?? 1, 'no read a draft');
}

// Without a Drafts folder every page is judged by the folder it sits in.
function test_page_draft_judged_folder_without_a_drafts_folder()
{
	$got = page_draft_judged_folder_run('$user = $as(3, array(2, 4)); echo json_encode(array($listed($user), $opened($user), pg_page_draft_judged_folders()));', 0);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(10, 20, 21, 22, 23, 24, 25), array(10, 20, 21, 22, 23, 24, 25), array()), $got);
}

function test_page_draft_judged_folder_studio_opens_a_page_they_may_edit()
{
	$got = page_draft_judged_folder_run(<<<'PHP'
$page = function ($id, $folder, $home = 0) { return array('page_id' => $id, 'page_name' => 'p' . $id, 'page_folder' => $folder, 'page_type' => 'standard', 'page_home' => $home, 'page_draft' => $folder === 4 ? 1 : 0); };
// 30 is in the top folder, 31 the home page in Shop, 21 is a draft of Team.
$pages = array($page(30, 1), $page(31, 2, 1), $page(21, 4), $page(20, 4));
$shop = $as(3, array(2));
$out = array('theirs' => pg_designer_open_page($pages, 20, $shop));
$out['seen'] = pg_designer_open_page($pages, 30, $shop);
$out['kept'] = pg_designer_open_page($pages, 21, $shop);
$out['elsewhere'] = pg_designer_open_page($pages, 99, $shop);
$out['no page'] = pg_designer_open_page($pages, 0, $shop);
$out['none'] = pg_designer_open_page($pages, 30, $as(3, array(4)));
$out['designer'] = pg_designer_open_page($pages, 21, $as(1));
$out['designer, elsewhere'] = pg_designer_open_page($pages, 99, $as(1));
$out['manager'] = pg_designer_open_page($pages, 21, $as(2));
echo json_encode($out);
PHP
	);

	if ($got === null) {
		return;
	}

	$open = function ($name) use ($got) { return $got[$name]['page_id'] ?? $got; };

	pg_assert_same(array('page_id' => 20, 'refused' => ''), $got['theirs'] ?? $got, 'the page asked for');
	pg_assert_same(31, $open('seen'), 'a page they may edit in its place');
	pg_assert_contains('"p30" was not opened: you do not have the right to edit its folder. "p31" is open', $got['seen']['refused'], 'and why');
	pg_assert_same(31, $open('kept'));
	pg_assert_true(($got['kept']['refused'] !== '') && (strpos($got['kept']['refused'], 'p21') === false), 'a page kept from them is not named');
	pg_assert_same($got['elsewhere'], $got['kept'], 'nor told from one that is not in the design');
	pg_assert_same(array('page_id' => 31, 'refused' => ''), $got['no page'], 'no page asked for: the front page, without a word');
	pg_assert_same(array('page_id' => 0, 'refused' => ''), $got['none'], 'none of them');
	pg_assert_same(array('page_id' => 21, 'refused' => ''), $got['designer']);
	pg_assert_same(array('page_id' => 31, 'refused' => ''), $got['designer, elsewhere']);
	pg_assert_same(array('page_id' => 21, 'refused' => ''), $got['manager']);
}
