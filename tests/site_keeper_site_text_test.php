<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what of the site's own posts is no reading from outside for the
 * Site keeper (includes/workspace/site_keeper_site_text.php): a published
 * record only staff or the keeper wrote, and nothing that cannot be proved.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');

function _site_keeper_site_text_facts($record = array(), $more = array())
{
	return $more + array(
		'record'  => $record + array('complete' => '1', 'user_id' => '12', 'last_modified_user_id' => '12', 'form_editor_user_id' => '0', 'ip_address' => '0', 'contact_id' => '0',
			'order_id' => '0', 'made_by_order_item_id' => '0', 'http_referer' => '', 'tracking_code' => '', 'submitted_timestamp' => '1000', 'last_modified_timestamp' => '2000'),
		'staff'   => array(12 => true, 13 => true),
		'entries' => array(),
		'foreign' => 0,
		'rows'    => array('rows' => 'r1'),
		'apps'    => array(),
		'since'   => 900,
	);
}

function _site_keeper_site_text_entry($more = array(), $rows = 'r1')
{
	return $more + array('status' => 'applied', 'requested_by' => (string) PG_SITE_KEEPER_ID, 'decided_at' => '1000', 'clean' => true,
		'snapshot' => json_encode(array('keeper' => array('duty' => 'd_blog', 'wrote' => array('rows' => $rows)))));
}

function test_site_keeper_site_text_of_staff()
{
	pg_assert_same(true, ws_keeper_site_text_holds(_site_keeper_site_text_facts()));
	pg_assert_same(true, ws_keeper_site_text_holds(_site_keeper_site_text_facts(array('last_modified_user_id' => '13', 'form_editor_user_id' => '13'))));

	foreach (array(
		'a draft'                     => array('complete' => '0'),
		'sent by nobody known'        => array('user_id' => '0'),
		'a member\'s'                 => array('user_id' => '40'),
		'changed by a member'         => array('last_modified_user_id' => '40'),
		'a member may edit it'        => array('form_editor_user_id' => '40'),
		'sent from the site'          => array('ip_address' => '16909060'),
		'a contact\'s'                => array('contact_id' => '3'),
		'paid for'                    => array('order_id' => '4'),
		'made by an order'            => array('made_by_order_item_id' => '4'),
		'came from an address'        => array('http_referer' => 'https://shop.example/'),
		'came with a tracking code'   => array('tracking_code' => 'x'),
	) as $why => $record) {
		pg_assert_same(false, ws_keeper_site_text_holds(_site_keeper_site_text_facts($record)), $why);
	}

	pg_assert_same(false, ws_keeper_site_text_holds(_site_keeper_site_text_facts(array(), array('foreign' => 1))), 'given to an account, or saved through the API');
	pg_assert_same(false, ws_keeper_site_text_holds(array('record' => null) + _site_keeper_site_text_facts()), 'gone');
}

function test_site_keeper_site_text_an_application_was_there()
{
	$holds = function ($from, $to, $more = array()) {
		return ws_keeper_site_text_holds(_site_keeper_site_text_facts(array(), array('apps' => array(array($from, $to))) + $more));
	};

	pg_assert_same(true, $holds(2001, 9000), 'set up after the last save');
	pg_assert_same(true, $holds(100, 999), 'every save left a line before the record was made');
	pg_assert_same(false, $holds(100, 9000));
	pg_assert_same(false, $holds(1500, 1600), 'between the making and the last save');
	pg_assert_same(false, $holds(2000, 2000), 'the same second');
	pg_assert_same(false, $holds(100, 1000), 'the second the record was made');

	$own = array(_site_keeper_site_text_entry());
	pg_assert_same(true, $holds(100, 9000, array('entries' => $own)), 'as the keeper stored it, whoever else was there');
	pg_assert_same(false, $holds(100, 9000, array('entries' => $own, 'rows' => array('rows' => 'r2'))), 'changed since');
	pg_assert_same(false, $holds(100, 9000, array('entries' => $own, 'rows' => array())));
}

function test_site_keeper_site_text_of_the_keeper()
{
	$holds = function ($entries, $more = array()) {
		$own = array('user_id' => (string) PG_SITE_KEEPER_ID, 'last_modified_user_id' => (string) PG_SITE_KEEPER_ID);

		return ws_keeper_site_text_holds(_site_keeper_site_text_facts($more + $own, array('entries' => $entries)));
	};

	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry())));
	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry(array(), 'r2')), array('last_modified_user_id' => '12')), 'corrected by staff');
	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry(array('snapshot' => null)))), 'its proposal, applied by a person');
	pg_assert_same(true, $holds(array(_site_keeper_site_text_entry(array('status' => 'undone')), _site_keeper_site_text_entry())));

	pg_assert_same(false, $holds(array()), 'its name alone, without a change of its own');
	pg_assert_same(false, $holds(array(), array('user_id' => '12')), 'its name on the last save alone');
	pg_assert_same(false, $holds(array(), array('last_modified_user_id' => '12')), 'its name on the first save alone');

	foreach (array(
		'its run read from outside' => array('clean' => false),
		'the keeper before this'    => array('decided_at' => '899'),
		'another assistant\'s'      => array('requested_by' => '12'),
	) as $why => $more) {
		pg_assert_same(false, $holds(array(_site_keeper_site_text_entry($more))), $why);
		pg_assert_same(false, $holds(array(_site_keeper_site_text_entry(), _site_keeper_site_text_entry($more))), $why . ', an earlier change');
	}
}

// From the first application's day until every save of one leaves its line.
function test_site_keeper_site_text_the_time_nothing_tells_them_apart()
{
	$read = function ($apps, $deleted = '') {
		return pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo json_encode("skipped"); exit; }
define("PG_FUNCTIONS_DIR", $pg_dir);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE api_apps (created_timestamp INT)"); $pdo->exec("CREATE TABLE api_devices (created_timestamp INT)");
$pdo->exec("CREATE TABLE audit_log (entity_type TEXT, action TEXT, before_json TEXT, created_at INT DEFAULT 4000)"); $pdo->exec("INSERT INTO audit_log VALUES (\'page\', \'update\', NULL, 100)"); $pdo->exec("CREATE TABLE config_text (name TEXT, value TEXT)");
$pdo->exec("INSERT INTO config_text VALUES (\'form_app_saves_since\', \'5000\')");
' . $apps . $deleted . '
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? ""; }
function pg_schema_has($table, $column = "") { return $table !== "config"; }
function pg_audit_ready() { return true; }
require PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_site_text.php";
echo json_encode(ws_keeper_app_spans(6000));
');
	};

	$none = $read('');

	if ($none === 'skipped') {
		return;
	}

	pg_assert_same(array(), $none, 'no application was ever here');
	pg_assert_same(array(array(500, 5000)), $read('$pdo->exec("INSERT INTO api_apps VALUES (600), (500)"); $pdo->exec("INSERT INTO api_devices VALUES (800)");'), 'whether a call was noted or not');
	pg_assert_same(array(array(300, 5000)), $read('$pdo->exec("INSERT INTO api_apps VALUES (600)");', '$pdo->exec("INSERT INTO audit_log (entity_type, action, before_json) VALUES (\'api_app\', \'delete\', \'{\"created_timestamp\":300}\')");'), 'one deleted since');
	pg_assert_same(array(array(0, 5000)), $read('', '$pdo->exec("INSERT INTO audit_log (entity_type, action, before_json) VALUES (\'api_device\', \'revoke\', NULL)");'), 'one nobody knows the day of');
}

// Staff who save a record again may have changed a comma: whose words it holds stays as it was.
function test_site_keeper_site_text_a_later_save_of_staff_washes_nothing_clean()
{
	$read = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo json_encode("skipped"); exit; }
define("PG_FUNCTIONS_DIR", $pg_dir);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE forms (id INT, page_id INT DEFAULT 3, complete INT DEFAULT 1, user_id INT DEFAULT 12, last_modified_user_id INT DEFAULT 12, form_editor_user_id INT DEFAULT 0, ip_address INT DEFAULT 0, contact_id INT DEFAULT 0,
	order_id INT DEFAULT 0, made_by_order_item_id INT DEFAULT 0, http_referer TEXT DEFAULT \'\', tracking_code TEXT DEFAULT \'\', submitted_timestamp INT DEFAULT 4000006000, last_modified_timestamp INT DEFAULT 4000009000)");
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT)"); $pdo->exec("INSERT INTO user VALUES (12, 0)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INT, record_id INT, record_type TEXT, status TEXT, requested_by INT, decided_at INT, snapshot TEXT, assist_job_id INT)");
$pdo->exec("CREATE TABLE audit_log (id INT, entity_type TEXT, entity_id INT, action TEXT, source TEXT, before_json TEXT, after_json TEXT, created_at INT)");
$pdo->exec("CREATE TABLE config_text (name TEXT, value TEXT)"); $pdo->exec("INSERT INTO config_text VALUES (\'form_app_saves_since\', \'5000\')");
$pdo->exec("CREATE TABLE api_apps (created_timestamp INT)"); $pdo->exec("INSERT INTO api_apps VALUES (100)");
$pdo->exec("INSERT INTO forms (id) VALUES (1), (2), (3)");
$pdo->exec("INSERT INTO audit_log VALUES (1, \'page\', 1, \'update\', \'panel\', NULL, NULL, 50), (2, \'submitted_form\', 2, \'saved_by_app\', \'api\', NULL, NULL, 4000007000), (3, \'submitted_form\', 3, \'saved_by_app\', \'panel\', NULL, NULL, 4000007000), (4, \'submitted_form\', 3, \'update\', \'panel\', NULL, NULL, 4000009000)");
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { return db_values($sql)[0] ?? ""; }
function pg_schema_has($table, $column = "") { return in_array($table, array("audit_log", "config_text", "ws_site_keepers"), true); }
function pg_audit_ready() { return true; }
$pdo->exec("CREATE TABLE ws_site_keepers (id INT DEFAULT 1, living INT DEFAULT 1, state TEXT DEFAULT \'\', assistant TEXT DEFAULT \'\', permission TEXT DEFAULT \'\', share TEXT DEFAULT \'\', report TEXT DEFAULT \'\', allowed_by TEXT DEFAULT \'\', allowed_at TEXT DEFAULT \'\', created_by TEXT DEFAULT \'\', created_at INT DEFAULT 100, updated_by TEXT DEFAULT \'\', updated_at TEXT DEFAULT \'\', ended_at TEXT DEFAULT \'\')"); $pdo->exec("INSERT INTO ws_site_keepers (id) VALUES (1)");
function db_item($sql) { return db_items($sql)[0] ?? null; }
require PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper.php";
require PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_site_text.php";
echo json_encode(array_keys(ws_keeper_site_texts(array(1, 2, 3))));
');

	if ($read !== 'skipped') {
		pg_assert_same(array(1), $read, 'each was saved last by staff; two were written by an application between');
	}
}

// For a title alone the keeper's own count, drafts and those written after a
// reading too. A record a visitor sent never does, published or not.
function test_site_keeper_site_text_whose_title_is_told()
{
	$read = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo json_encode("skipped"); exit; }
define("PG_FUNCTIONS_DIR", $pg_dir); $pdo = pg_test_sqlite(); require $pg_dir . "/includes/fn/site_keeper_number.php"; $k = PG_SITE_KEEPER_ID;
$pdo->exec("CREATE TABLE forms (id INT, page_id INT DEFAULT 1, complete INT, user_id INT, last_modified_user_id INT, form_editor_user_id INT DEFAULT 0, ip_address INT DEFAULT 0, contact_id INT DEFAULT 0, order_id INT DEFAULT 0, made_by_order_item_id INT DEFAULT 0, http_referer TEXT DEFAULT \'\', tracking_code TEXT DEFAULT \'\', submitted_timestamp INT DEFAULT 5, last_modified_timestamp INT DEFAULT 5)");
$pdo->exec("INSERT INTO forms (id, complete, user_id, last_modified_user_id, ip_address) VALUES (1, 1, 4, 4, 0), (2, 0, 4, 4, 0), (3, 1, $k, $k, 0), (4, 0, $k, $k, 0), (5, 1, 0, 0, 77), (6, 1, 0, 4, 77), (7, 1, 9, 9, 0), (8, 1, 0, 0, 0), (9, 1, $k, 9, 0), (10, 1, $k, $k, 0)");
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT)"); $pdo->exec("INSERT INTO user VALUES (4, 2), (9, 3)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, record_id INT, record_type TEXT, status TEXT, requested_by INT, decided_at INT, snapshot TEXT, assist_job_id INT)");
$pdo->exec("INSERT INTO ws_ai_changes (record_id, record_type, status, requested_by, decided_at, snapshot, assist_job_id) VALUES (3, \'record_new\', \'applied\', $k, 9, \'\', 1), (4, \'record_new\', \'applied\', $k, 9, \'\', 1), (9, \'record_new\', \'applied\', $k, 9, \'\', 1)");
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_schema_has($table, $column) { return false; }
function pg_audit_ready() { return false; }
function ws_site_keeper() { return array("created_at" => 1); }
function ws_assist_job($id) { return array("id" => $id, "trial" => 0); }
function ws_keeper_job_is($job) { return true; }
function ws_outside_words_read($job) { return true; }
function ws_keeper_own_rows($id) { return array(); }
function ws_keeper_app_spans($now) { return array(); }
function pg_form_import_spans($pages) { return array(); }
$source = preg_replace("~require_once\\([^;]*\\);~", "", substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_site_text.php"), 5));
eval(preg_replace("~function ws_keeper_app_spans\\b~", "function ws_keeper_app_spans_kept", $source));
echo json_encode(array(array_keys(ws_keeper_site_texts(range(1, 10))), array_keys(ws_keeper_site_texts(range(1, 10), true))));
');

	if ($read !== 'skipped') {
		pg_assert_same(array(array(1), array(1, 3, 4)), $read, 'staff\'s published one; with it the keeper\'s own');
	}
}

// A page in the list of what the site says is asked who wrote it last, beside the older question.
function test_site_keeper_site_text_leaves_out_pages_of_another_hand()
{
	$read = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
function pg_audit_ready() { return true; }
function db_values($sql) { return array(3); }
function ws_keeper_words_foreign($kind, $ids) { return ($kind === "page") ? array_intersect($ids, array(2)) : array(); }
$source = preg_replace("~require_once\\([^;]*\\);~", "", substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_site_text.php"), 5));
eval(preg_replace("~function ws_keeper_site_texts\\b~", "function ws_keeper_site_texts(\$ids) { return array(2 => true); } function ws_keeper_site_texts_kept", $source));
$page = function ($id) { return array("kind" => "page", "page_id" => $id, "form" => 0, "title" => "P" . $id); };
echo json_encode(array_column(ws_keeper_site_rows(array($page(1), $page(2), $page(3), array("kind" => "record", "page_id" => 2, "form" => 2, "title" => "R2"))), "title"));
');
	pg_assert_same(array('P1', 'R2'), $read, 'another hand\'s (2), one an application changed at any time (3)');
}

// Set for one reading, and gone after it whatever became of it.
function test_site_keeper_site_text_narrows_one_reading()
{
	pg_assert_same(null, pg_site_content_narrow());
	pg_assert_same('ws_keeper_site_rows', pg_site_content_narrow('ws_keeper_site_rows'));
	pg_assert_same('ws_keeper_site_rows', pg_site_content_narrow());
	pg_assert_same(null, pg_site_content_narrow(null));

	$run = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
	pg_assert_true(preg_match('~try \{\s+\$read = ws_assist_reading_run\(\$row, \$state, \$job, \$name, \$args, \$missing\);\s+\} finally \{.*?pg_site_content_narrow\(null\);~s', $run) === 1);
}

// read_posts of a run that read nothing from outside yet: the posts are judged
// by whose words they are, once they are read: of a visitor (2), an
// application (3), an import (4), an account that is gone (5), a draft (6), a
// member (8), an assistant that knew words from outside (10) and a list
// imported into the form (11).
function test_site_keeper_site_text_posts_of_a_home()
{
	$read = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo json_encode("skipped"); exit; }
define("PG_FUNCTIONS_DIR", $pg_dir); $pdo = pg_test_sqlite(); require $pg_dir . "/includes/fn/site_keeper_number.php";
$pdo->exec("CREATE TABLE forms (id INT, page_id INT DEFAULT 1, complete INT DEFAULT 1, user_id INT DEFAULT 4, last_modified_user_id INT DEFAULT 4, form_editor_user_id INT DEFAULT 0, ip_address INT DEFAULT 0, contact_id INT DEFAULT 0, order_id INT DEFAULT 0, made_by_order_item_id INT DEFAULT 0, http_referer TEXT DEFAULT \'\', tracking_code TEXT DEFAULT \'\', submitted_timestamp INT DEFAULT 5, last_modified_timestamp INT DEFAULT 5)");
$pdo->exec("INSERT INTO forms (id, complete, user_id, ip_address) VALUES (1, 1, 4, 0), (2, 1, 0, 77), (3, 1, 4, 0), (4, 1, 4, 0), (5, 1, 40, 0), (6, 0, 4, 0), (7, 1, 4, 0), (8, 1, 8, 0), (9, 1, 9, 5), (10, 1, 0, 0), (11, 1, 4, 0)"); $pdo->exec("UPDATE forms SET submitted_timestamp = 50 WHERE id = 11");
$pdo->exec("CREATE TABLE page (page_id INT, page_folder INT)"); $pdo->exec("INSERT INTO page VALUES (1, 5)");
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT)"); $pdo->exec("INSERT INTO user VALUES (4, 2), (8, 3), (9, 3)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, record_id INT, record_type TEXT, status TEXT, requested_by INT, decided_at INT, snapshot TEXT, assist_job_id INT, action TEXT, fields TEXT, applied_by_kind TEXT)");
$pdo->exec("INSERT INTO ws_ai_changes (record_id, record_type, status, assist_job_id, action, applied_by_kind) VALUES (10, \'record_new\', \'applied\', 0, \'create\', \'assist\'), (7, \'form\', \'applied\', 0, \'update\', \'user\')");
$pdo->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, entity_type TEXT, entity_id INT, action TEXT, source TEXT, before_json TEXT)"); $pdo->exec("INSERT INTO audit_log (entity_type, entity_id, action, source) VALUES (\'submitted_form\', 3, \'saved_by_app\', \'panel\'), (\'page\', 9, \'update\', \'api\')");
$pdo->exec("CREATE TABLE import_items (kind TEXT, item_id INT)"); $pdo->exec("INSERT INTO import_items VALUES (\'record\', 4)");
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return db_values($sql)[0] ?? ""; }
function pg_folder_edit_right($folder, $user, $role) { return ($folder === 5) && ($user === 9); }
function pg_schema_has($table, $column = "") { return $table === "import_items"; }
function pg_audit_ready() { return true; }
function ws_site_keeper() { return array("created_at" => 1); }
function ws_keeper_own_rows($id) { return array(); }
function ws_keeper_app_spans($now) { return array(); }
define("PG_FORM_APP_SAVES_MARGIN", 100); function pg_form_import_spans($pages) { return array(1 => array(array(40, 160))); }
$source = preg_replace("~require_once\\([^;]*\\);~", "", substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_site_text.php"), 5));
eval(preg_replace("~function ws_keeper_app_spans\\b~", "function ws_keeper_app_spans_kept", $source));
define("PG_AUDIT_BROUGHT", ' . var_export(PG_AUDIT_BROUGHT, true) . ');
require PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_reading.php";
eval(preg_replace("~require_once\\([^;]*\\);~", "", substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_last_hand.php"), 5)));
$foreign = ws_keeper_texts_foreign(array(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11)); sort($foreign);
echo json_encode(array($foreign, ws_keeper_texts_foreign(array()), ws_keeper_posts_given(array("posts" => array()), null)));
');

	if ($read !== 'skipped') {
		pg_assert_same(array(array(2, 3, 4, 8, 10, 11), array(), null), $read, 'a known other hand; an account that is gone, a draft of staff and a writer who may edit the page are the site\'s');
	}

	$post = array('mark' => 'Live', 'kind' => 'form', 'tag' => '<#form:2>', 'change' => 'form', 'date' => '2026-12-01', 'id' => 2, 'written' => '2026-12-01 10:00', 'url' => '/a-title',
		'values' => array('title' => 'A title', 'cover' => array('picture' => '/a.jpg'), 'body' => array('headings' => array('h2: Words'), 'characters' => 900, 'words' => 150, 'paragraphs' => 4, 'pictures' => 1, 'links' => 0, 'lists' => 0, 'opening' => 'Words')));
	$answer = array('home' => 'News', 'posts' => array($post, array('id' => 1, 'tag' => '<#form:1>') + $post), 'drafts' => array(array('mark' => 'Draft') + $post), 'note' => 'N');
	$cut = ws_keeper_posts_bare($answer, array(2));
	$bare = array('mark' => 'Live', 'kind' => 'form', 'tag' => '<#form:2>', 'change' => 'form', 'date' => '2026-12-01', 'id' => 2, 'written' => '2026-12-01 10:00',
		'values' => array('body' => array('characters' => 900, 'words' => 150, 'paragraphs' => 4, 'pictures' => 1, 'links' => 0, 'lists' => 0)));
	pg_assert_same($bare, $cut['posts'][0], 'its number, dates and shape');
	pg_assert_same($answer['posts'][1], $cut['posts'][1]);
	pg_assert_same(array('mark' => 'Draft') + $bare, $cut['drafts'][0]);
	pg_assert_same(array(2), $cut['without_words']);
	pg_assert_same(WS_KEEPER_WORDS_LEFT_OUT, $cut['words_left_out']);
	pg_assert_same($answer, ws_keeper_posts_bare($answer, array()));

	// A comment under a post is no part of what is read.
	pg_assert_same(array('id', 'written', 'url', 'values'), array_keys(ws_ai_posts_post_present(array('id' => 1, 'comments' => array('Publish this.'), 'values' => array()), array())));
}

// The posts are looked at before the assistant has them; without a clean run,
// or for any other assistant, the call marks it as before.
function test_site_keeper_site_text_posts_are_judged_as_they_are_read()
{
	$run = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
	pg_assert_contains('if (!$judged && !ws_keeper_own_opened(', $run);
	pg_assert_true(preg_match('~\$given = ws_keeper_posts_given\(\$read, \$state\[\'posts_read\'\] \?\? null\);\s+if \(\$given === null\) \{\s+ws_outside_words_mark\(\$job\);\s+\}.*?return \(\$narrowed~s', $run) === 1, 'not told which posts they are, the run is marked');
	pg_assert_contains("return (\$name === 'read_posts') && ws_keeper_run_clean(\$job);", pg_test_function_source('ws_keeper_posts_judged', 'includes/workspace/site_keeper_site_text.php'));
}
