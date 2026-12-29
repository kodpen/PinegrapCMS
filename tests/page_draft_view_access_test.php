<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of who views a draft (pg_page_view_access() and the checker of a
 * list) and of the folder its records are judged by: submitted forms,
 * comments, the Workspace's form search, application programs, campaign
 * links, the import of submitted forms and a record's SEO detail. The folder
 * rights are the product's own, on an SQLite database.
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
 * Runs $scenario in a process of its own on a site of these folders: 1 the
 * top one, 2 "Shop" (public), 3 "Team" (private), 4 Drafts, 8 the Recycle
 * Bin. Page 10 is live in Shop, 11 in Team; draft 20 goes to Shop, 21 to
 * Team, 22 names no folder. Each is a form with one record, 100 more than
 * the page, and one comment, 200 more.
 *
 * The people: 51 edits Shop, 52 Team, 53 Drafts, 57 the top folder; 54 views
 * Drafts, 55 Drafts and Team, 58 Team; 56 has no right; 60 is a manager and
 * 0 a visitor who is not signed in.
 *
 * @param string $scenario echoes one JSON value; $as(person) sets who asks
 * @param string $drafts   the access type of the Drafts folder
 * @return mixed null where it cannot run
 */
function page_draft_view_access_run($scenario, $drafts = 'private')
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	return pg_test_php_run("\$drafts = '" . $drafts . "';\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_FOLDER_RIGHTS_USERS', 50);
define('PG_FOLDER_RIGHTS_SECONDS', 60);
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/../tests/helpers/function_text.php';
$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return 1000; }));
$queries = 0;
$person = array('signed_in' => false, 'id' => 0, 'role' => 3, 'member' => false, 'guest' => false);
class db { public static $con = true; }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($text) { throw new Exception($text); }
function db($sql)
{
	$GLOBALS['queries']++;
	if (strpos($sql, 'ON DUPLICATE KEY') !== false) { $sql = str_replace('INSERT INTO', 'INSERT OR REPLACE INTO', strstr($sql, 'ON DUPLICATE KEY', true)); }
	return $GLOBALS['pdo']->query($sql);
}
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db($sql)->fetchAll(PDO::FETCH_COLUMN); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function _pg_application_rows($sql) { return db_items($sql); }
function pg_page_draft_ready() { return true; }
function pg_page_schedule_ready() { return false; }
function pg_recycle_bin_folder_ids() { return array(8); }
function pg_folder_hidden($id, $person = null) { return false; }
function pg_designer_not_binned_sql($column) { return ' AND ' . $column . ' <> 8'; }
function pg_form_page_sql($page) { return '(1 = 1)'; }
function pg_form_reply_out_sql() { return '1 = 1'; }
function pg_review_verified_filter_sql($filter) { return ''; }
function pg_product_question_filter_sql($filter, $ready) { return ''; }
function pg_submitted_form_add_refusal($folder, $bin) { return ''; }
define('PATH', '/');
function encode_url_path($path) { return $path; }
function pg_sw_page_type_widget_url($type) { return ''; }
function pg_page_type_live_row($type, $columns) { return db_item("SELECT $columns FROM page WHERE page_id = " . (int) $GLOBALS['account_page']); }
function pg_picker_closed_folder_ids($kind) { return array(8); }
function pg_picker_widget_page_ids($kind) { return array(); }
function pg_coll_field_kinds($page) { return array(); }
function pg_submitted_form_import_map($page, $columns, $kinds) { return array('fields' => array()); }
function pg_submitted_form_import_form_fields($page) { return array(); }
function pg_submitted_form_import_columns_html($tables, $fields) { return 'columns'; }
function pg_import_dates_answer($readers, $order, $row, $html) { $GLOBALS['posted'] = $html(array(array('headings' => array()))); }
function pg_session_view_person() { return $GLOBALS['person']; }
function check_view_access($folder, $always = false) { return pg_folder_view_access($folder, $GLOBALS['person'], $always); }
function check_edit_access($folder) { return $GLOBALS['person']['signed_in'] && pg_folder_edit_access($folder, $GLOBALS['person']['id'], $GLOBALS['person']['role']); }
function get_folders_that_user_has_access_to($id) { return array_values(array_filter(array_map('intval', db_values('SELECT folder_id FROM folder')), function ($folder) use ($id) { return pg_folder_edit_access($folder, $id, 3); })); }
foreach (array(
	'CREATE TABLE config (draft_folder_id INTEGER, recycle_folder_id INTEGER)',
	'CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_access_control_type TEXT, folder_archived INTEGER DEFAULT 0)',
	'CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)',
	'CREATE TABLE page (page_id INTEGER, page_name TEXT, page_folder INTEGER, page_timestamp INTEGER)',
	'CREATE TABLE page_drafts (page_id INTEGER PRIMARY KEY, folder_id INTEGER, drafted_at INTEGER, drafted_by INTEGER)',
	'CREATE TABLE custom_form_pages (page_id INTEGER, form_name TEXT)',
	'CREATE TABLE forms (id INTEGER, page_id INTEGER)',
	'CREATE TABLE comments (id INTEGER, page_id INTEGER)',
	'INSERT INTO config VALUES (4, 8)',
	"INSERT INTO folder (folder_id, folder_parent, folder_access_control_type) VALUES (1, 0, 'public'), (2, 1, 'public'), (3, 1, 'private'), (4, 1, '$drafts'), (8, 1, 'private')",
	"INSERT INTO aclfolder VALUES (51, 2, 2, ''), (52, 3, 2, ''), (53, 4, 2, ''), (57, 1, 2, ''), (54, 4, 1, '0000-00-00'), (55, 4, 1, '0000-00-00'), (55, 3, 1, '0000-00-00'), (58, 3, 1, '0000-00-00')",
	"INSERT INTO page VALUES (10, 'live-shop', 2, 0), (11, 'live-team', 3, 0), (20, 'to-shop', 4, 0), (21, 'to-team', 4, 0), (22, 'to-none', 4, 0)",
	'INSERT INTO page_drafts VALUES (20, 2, 0, 0), (21, 3, 0, 0)',
	'INSERT INTO custom_form_pages SELECT page_id, page_name FROM page',
	'INSERT INTO forms SELECT page_id + 100, page_id FROM page',
	'INSERT INTO comments SELECT page_id + 200, page_id FROM page',
) as $sql) {
	$pdo->exec($sql);
}
pg_test_functions_define(array(
	'includes/authentication.php' => array('pg_folder_view_access', 'pg_folder_edit_access', 'pg_folder_edit_right'),
	'includes/fn/designer.php' => array('pg_page_judged_folder', 'pg_page_judged_folder_sql', 'pg_page_draft_judged_folders', 'pg_page_edit_access', 'pg_page_person_edit_access', 'pg_page_draft_move', 'pg_page_view_access', 'pg_page_view_checker', 'pg_page_person_view_access'),
	'includes/fn/submitted_form_list.php' => array('pg_submitted_form_list_access'),
	'includes/fn/comment_list.php' => array('pg_comment_list_where'),
	'includes/workspace/refs.php' => array('ws_record_search_scope'),
	'includes/workspace/change_open.php' => array('ws_change_folders_of'),
	'includes/fn/application_programs.php' => array('pg_application_program_forms'),
	'includes/fn/record_import.php' => array('pg_record_import_form_refusal'),
	'includes/fn/record_edit.php' => array('pg_rec_edit_may'),
	'includes/fn/picker.php' => array('pg_picker_where_for'),
	'includes/fn/membership.php' => array('pg_membership_account_page_url'),
	'includes/fn/submitted_form_import.php' => array('pg_submitted_form_import_answer_dates'),
), '', function ($code) { return str_replace(array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');"), '', $code); });
$as = function ($id) {
	$GLOBALS['person'] = array('signed_in' => $id > 0, 'id' => $id, 'role' => ($id === 60) ? 2 : 3, 'member' => false, 'guest' => false);
	return $GLOBALS['user'] = array('id' => $id, 'role' => $GLOBALS['person']['role'], 'manage_forms' => true);
};
$everyone = array(0, 51, 52, 53, 54, 55, 56, 57, 58, 60);
$pages = function () { return db_items('SELECT page_id, page_folder FROM page ORDER BY page_id'); };
$kept = function ($may) use ($pages) { $out = array(); foreach ($pages() as $page) { if ($may((int) $page['page_id'], (int) $page['page_folder'])) { $out[] = (int) $page['page_id']; } } return $out; };
// The condition of an if of a screen that runs when it is loaded.
$gate = function ($file, $from, $to) use ($pg_dir) {
	$source = file_get_contents($pg_dir . '/' . $file);
	$at = strpos($source, $from);
	return ($at === false) ? 'false' : substr($source, $at + 4, strpos($source, $to, $at) - $at - 4);
};
$seo = $gate('get_seo_analysis.php', "if ((\$user['role'] > 2) && (!\$user['manage_forms']", ") {\n        log_activity(lang('access denied to forms')");
$link = $gate('add_email_campaign.php', 'if ($row && pg_page_view_access($output_page_id', ') {');
$records = function ($id) use ($as, $kept, $seo, $link) {
	$user = $as($id);
	$ids = function ($sql) { return array_map('intval', db_values($sql)); };
	$list = pg_submitted_form_list_access($user);
	return array(
		'submitted forms' => $ids('SELECT page.page_id FROM forms JOIN page ON page.page_id = forms.page_id' . ($list['sql'] === '' ? '' : ' WHERE ' . $list['sql']) . ' ORDER BY 1'),
		'comments' => $ids('SELECT page.page_id FROM comments JOIN page ON page.page_id = comments.page_id WHERE ' . pg_comment_list_where(array('verified' => '', 'questions' => ''), false, ($user['role'] < 3) ? null : get_folders_that_user_has_access_to($id)) . ' ORDER BY 1'),
		'Workspace form search' => $ids('SELECT page.page_id FROM forms JOIN page ON page.page_id = forms.page_id WHERE 1 = 1' . ws_record_search_scope('form', $user) . ' ORDER BY 1'),
		'programs' => array_values(array_intersect(array(10, 11, 20, 21, 22), array_keys(pg_application_program_forms($user)))),
		'import' => $kept(function ($page) use ($user) { return pg_record_import_form_refusal($user, $page, $form) === ''; }),
		'posted import' => $kept(function ($page) { $_POST = array('custom_form_page_id' => (string) $page); pg_submitted_form_import_answer_dates(); return $GLOBALS['posted'] !== ''; }),
		'SEO detail' => $kept(function ($page, $folder) use ($user, $seo) { $record = array('page_id' => $page, 'page_folder' => $folder); return !eval('return ' . $seo . ';'); }),
		'campaign link' => $kept(function ($page, $folder) use ($link) { $output_page_id = $page; $row = array('page_folder' => $folder); return eval('return ' . $link . ';'); }),
	);
};
PHP
	. "\n" . $scenario);
}

// A draft: a manager, who may edit the folder it goes to, and who may view
// both that folder and Drafts. Every other page as its folder says.
function test_page_draft_view_access_who_views_a_page()
{
	$got = page_draft_view_access_run(<<<'PHP'
$out = array();
foreach ($everyone as $id) {
	$as($id);
	$may = pg_page_view_checker();
	$named = $person;
	$out[$id] = array($kept('pg_page_view_access'), $kept($may), $kept(function ($page, $folder) use ($named) { return pg_page_person_view_access($page, $folder, $named); }));
	$out[$id][] = ($id > 0) ? array_map('intval', db_values('SELECT page_id FROM page INNER JOIN folder ON folder_id = page_folder WHERE ' . pg_picker_where_for(array('source' => 'pages', 'access' => 'view'), $user) . ' ORDER BY page_id')) : array(10);
	$out[$id][] = $kept(function ($page) { $GLOBALS['account_page'] = $page; return pg_membership_account_page_url() !== ''; });
}
echo json_encode($out);
PHP
	);

	if ($got === null) {
		return;
	}

	foreach (array(
		0  => array(10),
		51 => array(10, 20),
		52 => array(10, 11, 21),
		53 => array(10, 20, 22),
		54 => array(10, 20, 22),
		55 => array(10, 11, 20, 21, 22),
		56 => array(10),
		57 => array(10, 11, 20, 21, 22),
		58 => array(10, 11),
		60 => array(10, 11, 20, 21, 22),
	) as $id => $pages) {
		pg_assert_same($pages, $got[$id][0] ?? $got, $id . ': a page by its address');
		pg_assert_same($pages, $got[$id][1] ?? $got, $id . ': a list');
		pg_assert_same($pages, $got[$id][2] ?? $got, $id . ': a named person');
		pg_assert_same($pages, $got[$id][3] ?? $got, $id . ': the picker of a page to view');
		pg_assert_same($pages, $got[$id][4] ?? $got, $id . ': the account page a membership leads to');
	}
}

// A Drafts folder a site has opened shows no draft to a visitor who is not
// signed in, whatever folder the draft goes to.
function test_page_draft_view_access_open_drafts_folder()
{
	$got = page_draft_view_access_run('$out = array(); foreach (array(0, 56) as $id) { $as($id); $out[$id] = array($kept("pg_page_view_access"), $kept(pg_page_view_checker(true))); } echo json_encode($out);', 'public');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array(10), array(10)), $got[0] ?? $got, 'not signed in');
	pg_assert_same(array(array(10, 20, 22), array(10, 20, 22)), $got[56] ?? $got, 'signed in: not the one meant for a private folder');
}

// The records of a draft's form follow the folder the draft goes to.
function test_page_draft_view_access_records_follow_the_publish_folder()
{
	$got = page_draft_view_access_run('$out = array(); foreach (array(51, 52, 53, 57, 60) as $id) { $out[$id] = $records($id); } echo json_encode($out);');

	if ($got === null) {
		return;
	}

	$all = array(10, 11, 20, 21, 22);
	$edits = array(51 => array(10, 20), 52 => array(11, 21), 53 => array(), 57 => $all, 60 => $all);
	$views = array(51 => array(10, 20), 52 => array(10, 11, 21), 53 => array(10, 20, 22), 57 => $all, 60 => $all);

	foreach ($edits as $id => $pages) {
		pg_assert_same(8, count($got[$id] ?? array()), $id . ': every kind was asked ' . json_encode($got['error'] ?? ''));

		foreach (($got[$id] ?? array()) as $kind => $answer) {
			pg_assert_same(($kind === 'campaign link') ? $views[$id] : $pages, $answer, $id . ': ' . $kind);
		}
	}
}

// A live page sent back to Drafts keeps the people of the folder it left,
// with the submitted forms and comments it has gathered.
function test_page_draft_view_access_page_sent_back_to_drafts()
{
	$got = page_draft_view_access_run(<<<'PHP'
$out = array();
foreach (array(51, 52, 53) as $id) { $out['live ' . $id] = $records($id); }
pg_page_draft_move(10, true, 2);
pg_page_draft_move(11, true, 3);
$out['folders'] = array_map('intval', db_values('SELECT page_folder FROM page WHERE page_id IN (10, 11)'));
foreach (array(51, 52, 53) as $id) { $out['sent back ' . $id] = $records($id); }
$as(0);
$out['visitor'] = $kept('pg_page_view_access');
$out['card'] = array(ws_change_folders_of('form', 0, array('form_id' => 11)), ws_change_folders_of('record_new', 0, array('form' => 10)));
echo json_encode($out);
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(4, 4), $got['folders'] ?? $got);

	foreach (array(51 => array(10, 20), 52 => array(11, 21), 53 => array()) as $id => $pages) {
		foreach (($got['sent back ' . $id] ?? array()) as $kind => $answer) {
			if ($kind !== 'campaign link') {
				pg_assert_same($pages, $answer, $id . ': ' . $kind);
				pg_assert_same($got['live ' . $id][$kind], $answer, $id . ': ' . $kind . ' as while it was live');
			}
		}
	}

	pg_assert_same(array(), $got['visitor'] ?? $got, 'off the site');
	pg_assert_same(array(array(3), array(2)), $got['card'] ?? $got, 'the folder of a card about the form');
}

// A page that is not a draft costs no query more than its folder's answer,
// and a list reads what the drafts are judged by once.
function test_page_draft_view_access_reads()
{
	$got = page_draft_view_access_run(<<<'PHP'
$as(54);
pg_page_view_access(10, 2); pg_page_view_access(20, 4);
$queries = 0; for ($i = 0; $i < 50; $i++) { pg_page_view_access(10, 2); }
$live = $queries;
$count = function () use (&$queries, $kept) { $queries = 0; $kept(pg_page_view_checker()); return $queries; };
$few = $count();
$pdo->exec('INSERT INTO page SELECT page_id + 1000, page_name, 4, 0 FROM page');
$pdo->exec('INSERT INTO page SELECT page_id + 3000, page_name, 4, 0 FROM page');
echo json_encode(array($live, $few, $count()));
PHP
	);

	if ($got === null) {
		return;
	}

	pg_assert_same(0, $got[0] ?? $got, 'a page that is not a draft');
	pg_assert_same($got[1] ?? 0, $got[2] ?? 1, 'no read a draft');
}
