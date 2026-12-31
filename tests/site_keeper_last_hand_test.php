<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the last hand that wrote a record's texts
 * (includes/workspace/site_keeper_last_hand.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

function test_site_keeper_last_hand_decides()
{
	$row = array('name' => 'LAMP-1', 'short_description' => 'Lamp', 'full_description' => 'A lamp', 'title' => '', 'price' => '1200', 'selection_type' => 'quantity');
	$wrote = function ($own, $fields, $at, $rank = 1, $id = 0) {
		return array('at' => $at, 'rank' => $rank, 'id' => $id ?: $at, 'own' => $own, 'fields' => $fields);
	};
	$marks = function ($events) use ($row) {
		$out = ws_keeper_words_marked('product', $events, $row);
		sort($out);

		return $out;
	};

	pg_assert_same(array(), $marks(array()));
	pg_assert_same(array('full_description', 'name', 'short_description'), $marks(array($wrote(false, array('*'), 5))), 'figures, codes and what is empty hold no words');
	pg_assert_same(array('short_description'), $marks(array($wrote(false, array('short_description', 'title'), 5))), 'a text emptied since');
	pg_assert_same(array(), $marks(array($wrote(false, array('short_description'), 5), $wrote(true, array('short_description'), 6))), 'staff wrote it anew');
	pg_assert_same(array('short_description'), $marks(array($wrote(false, array('short_description'), 5), $wrote(true, array('price', 'full_description'), 6))), 'staff wrote something else');
	pg_assert_same(array('short_description'), $marks(array($wrote(true, array('short_description'), 6), $wrote(false, array('short_description'), 7))), 'the other hand came last');
	pg_assert_same(array('full_description'), $marks(array($wrote(false, array('*'), 5), $wrote(true, array('short_description'), 6))), 'the product\'s code goes with the text beside it');
	pg_assert_same(array('full_description', 'name', 'short_description'), $marks(array($wrote(true, array('full_description', 'short_description'), 5), $wrote(false, array('*'), 5, 2))), 'within one second the other hand counts as the later');
	pg_assert_same(array(), ws_keeper_words_marked('page', array($wrote(false, array('page_text'), 5), $wrote(true, array('page_text'), 6, 0)), array('page_text' => 'a text')));
	$left = function ($kind, $columns, $edit) use ($wrote) {
		return ws_keeper_words_marked($kind, array($wrote(false, array('*'), 5), $wrote(true, $edit, 6)), array_fill_keys($columns, 'Red'));
	};
	pg_assert_same(array('out_of_stock_message', 'custom_field_1', 'keywords'), $left('product', array('title', 'out_of_stock_message', 'custom_field_1', 'keywords', 'address_name', 'form_quantity_type'), array('title')), 'a free text waits for its own edit; an address and a setting do not');
	pg_assert_same(array('page_name'), ws_keeper_words_marked('page', array($wrote(false, array('page_name', 'page_text'), 5), array('replaced' => array('page_text')) + $wrote(false, array(), 6)), array('page_name' => 'A name', 'page_text' => 'a text')), 'a draft of the site\'s own over it');
	pg_assert_same(array('page_search_keywords', 'page_text'), $left('page', array('page_name', 'page_title', 'page_search_keywords', 'page_text'), array('page_title')));
	pg_assert_same(array('content'), $left('file', array('name', 'description', 'content', 'storage_key'), array('name', 'description')), 'what stands in a file');
	pg_assert_same(array('location', 'notes'), $left('calendar_event', array('name', 'location', 'notes'), array('name')));
	pg_assert_same(array('options'), ws_keeper_words_marked('product_attribute', array($wrote(false, array('options'), 5)), array('name' => 'Colour', 'options' => array('Red'))));
}

function test_site_keeper_last_hand_of_a_line()
{
	$line = function ($after, $own, $action = 'update') {
		return ws_keeper_words_line('product', array('id' => 1, 'created_at' => 5, 'action' => $action, 'after_json' => ($after === null) ? null : json_encode($after)), $own)['fields'];
	};

	pg_assert_same(array('short_description'), $line(array('short_description' => 'Lamp', 'price' => '1200'), false));
	pg_assert_same(array('short_description', 'price'), $line(array('short_description' => '', 'price' => '1200'), true), 'staff emptied it');
	pg_assert_same(array('*'), $line(null, false, 'create'), 'made, with nothing told of it');
	pg_assert_same(array(), $line(null, false, 'recycle'));
	pg_assert_same(array(), $line(array('enabled' => '0', 'recycled' => '1'), false, 'recycle'), 'the bin writes no words');
	pg_assert_same(array(), $line(array('folder_parent' => '12', 'folder_level' => '2', 'folder_access_control_type' => 'private'), false), 'nor does a move or an access type');
	pg_assert_same(array(), ws_keeper_words_marked('menu', array(ws_keeper_words_line('menu', array('id' => 1, 'created_at' => 5, 'action' => 'update', 'after_json' => '{"order":["4 Home"]}'), false)), array('name' => 'Top menu')), 'nor another order of a menu');
	pg_assert_same(array('full_description'), $line(array('truncated' => true, 'fields' => array('full_description')), false));
	pg_assert_same(array(), $line(array('truncated' => true, 'fields' => array('full_description')), true), 'which of them staff wrote is not told');
	$page = function ($after, $own, $action = 'create', $kind = 'page') {
		return ws_keeper_words_line($kind, array('id' => 1, 'created_at' => 5, 'action' => $action, 'after_json' => json_encode($after)), $own)['fields'];
	};
	pg_assert_same(array('page_title', 'page_text'), $page(array('page_title' => 'About us', 'page_home' => '0'), false), 'who makes a page writes its text');
	pg_assert_same(array('page_text'), $page(array('page_tree_json' => '{"type":"root"}'), false, 'update'));
	pg_assert_same(array('page_title', 'page_text'), $page(array('truncated' => true, 'fields' => array('page_title', 'page_tree_json')), false));
	pg_assert_same(array('page_title'), $page(array('page_title' => 'About us'), false, 'update'));
	pg_assert_same(array('page_title'), $page(array('page_title' => 'About us', 'page_tree_json' => '{}'), true, 'update'), 'a layout alone is no proof that staff wrote the text');
	pg_assert_same(array('name', 'content'), $page(array('name' => 'A list.txt'), false, 'create', 'file'));
	pg_assert_same(array('content'), $page(array('content_sha1' => sha1('a')), true, 'update', 'file'));
	pg_assert_same(array('content'), $page(array('content_sha1' => sha1('a')), false, 'update', 'file'));
	pg_assert_same(array('page_text'), ws_keeper_words_unasked_columns(array('record_type' => 'page_text', 'action' => 'update', 'fields' => '[]')));
	pg_assert_same(array('*'), ws_keeper_words_unasked_columns(array('record_type' => 'product', 'action' => 'create', 'fields' => '[]')));
	pg_assert_same(array('short_description', '*'), ws_keeper_words_unasked_columns(array('record_type' => 'product', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'short_description'), array('name' => 'no_such_field'))))));
	pg_assert_same(array('gift_card_email_body', 'order_receipt_message'), ws_keeper_words_unasked_columns(array('record_type' => 'product', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'gift_card_email_body'), array('name' => 'order_receipt_message'))))), 'a sale setting under its own column');
	pg_assert_same(array('content'), ws_keeper_words_unasked_columns(array('record_type' => 'file', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'content'))))));
}

// Which versions of a page say that somebody wrote its text anew.
function test_site_keeper_last_hand_reads_a_pages_versions()
{
	$wrote = function ($versions) {
		return array_column(ws_keeper_words_saves(array_map(function ($version, $at) {
			return array('no' => $at + 1, 'tree_hash' => $version[0], 'source' => $version[1], 'created_at' => $version[2] ?? 100 * $at);
		}, $versions, array_keys($versions))), 'no');
	};

	pg_assert_same(array(), $wrote(array(array('a', 'publish'))), 'the oldest is the page as a save met it');
	pg_assert_same(array(2, 4), $wrote(array(array('a', 'publish'), array('b', 'publish'), array('b', 'publish'), array('c', 'publish'))), 'a version of settings alone');
	pg_assert_same(array(2), $wrote(array(array('a', 'publish'), array('b', 'publish'), array('c', 'ai'))));
	pg_assert_same(array(2), $wrote(array(array('a', 'publish'), array('b', 'publish'), array('c', 'replace'))), 'a word replaced in many pages at once');
	pg_assert_same(array(), $wrote(array(array('a', 'publish'), array('b', 'replace'))));
	pg_assert_same(array(), $wrote(array(array('a', 'publish'), array('b', 'publish', 900), array('c', 'bundle', 901))), 'kept just before a replacement');
	pg_assert_same(array(), $wrote(array(array('a', 'publish'), array('b', 'publish'), array('a', 'restore'))), 'an older version put back takes back what came after it');
	pg_assert_same(array(2), $wrote(array(array('a', 'publish'), array('b', 'publish'), array('c', 'publish'), array('b', 'restore'))));
	pg_assert_same(array(4), $wrote(array(array('a', 'publish'), array('b', 'publish'), array('c', 'import'), array('d', 'publish'))));
}

function test_site_keeper_last_hand_asks_for_words_of_its_own()
{
	$tree = function ($texts, $colour = 'red') {
		return array('type' => 'root', 'children' => array_map(function ($text) use ($colour) {
			return array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $text, 'color' => $colour));
		}, $texts));
	};
	$anew = function ($now, $before) use ($tree) {
		return ws_keeper_words_anew($tree($now, 'blue'), ws_keeper_words_letters($tree($before)));
	};

	pg_assert_true(count(pg_tree_search_texts($tree(array('A red lamp')))) === 1, 'the sample holds a text');
	pg_assert_false($anew(array('A red lamp', 'A table'), array('A red lamp', 'A table')), 'another colour');
	pg_assert_false($anew(array('A table', 'A red lamp'), array('A red lamp', 'A table')), 'another order');
	pg_assert_false($anew(array('A table'), array('A red lamp', 'A table')), 'a block taken away');
	pg_assert_false($anew(array('A <strong>red</strong>  lamp'), array('A red lamp')), 'bold letters');
	pg_assert_false($anew(array('A red lamp', '2026'), array('A red lamp')), 'a figure');
	pg_assert_false($anew(array('A red lamp'), array('A red big lamp')), 'a word taken out');
	pg_assert_false($anew(array('One<br>three'), array('One<br>two<br>three')), 'a line taken out of the middle');
	pg_assert_false($anew(array('A l<b>am</b>p'), array('A lamp')), 'letters inside a word made bold');
	pg_assert_false($anew(array('A red lamp A table.'), array('A red lamp', 'A table')), 'two blocks joined, a full stop');
	pg_assert_true($anew(array('A blue lamp', 'A table'), array('A red lamp', 'A table')));
	pg_assert_true($anew(array('A red lamp', 'A chair'), array('A red lamp')));
	pg_assert_false(ws_keeper_words_anew(null, ws_keeper_words_letters(null)), 'a layout that cannot be read');
}

// The whole walk on a database: who wrote, copies, an import, a feed, a
// designer's save, an assistant, and what stands of it now.
function test_site_keeper_last_hand_walks_the_trail()
{
	$read = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";
if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) { echo json_encode("skipped"); exit; }
define("PG_FUNCTIONS_DIR", $pg_dir);
$pdo = pg_test_sqlite(array("regexp" => function ($pattern, $value) { return (int) preg_match("/" . $pattern . "/", (string) $value); }));
$pdo->exec("CREATE TABLE products (id INT, name TEXT, short_description TEXT, full_description TEXT)");
$pdo->exec("CREATE TABLE page (page_id INT, page_folder INT, page_title TEXT)");
$pdo->exec("CREATE TABLE calendar_events (id INT, name TEXT, full_description TEXT)");
$pdo->exec("CREATE TABLE files (id INT, name TEXT, folder INT, attachment INT, user INT)");
$pdo->exec("CREATE TABLE user (user_id INT, user_role INT, user_manage_ecommerce TEXT, user_manage_calendars TEXT)");
$pdo->exec("INSERT INTO user VALUES (1, 0, \'\', \'\'), (8, 3, \'\', \'\'), (9, 3, \'yes\', \'\')");
$pdo->exec("CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, source TEXT, user_id INT, action TEXT, entity_type TEXT, entity_id INT, before_json TEXT, after_json TEXT)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, record_type TEXT, record_id INT, action TEXT, fields TEXT, status TEXT, decided_at INT, applied_by_kind TEXT, assist_job_id INT)");
$pdo->exec("CREATE TABLE import_items (import_id INT, kind TEXT, item_id INT)"); $pdo->exec("CREATE TABLE imports (id INT, finished_at INT)");
$pdo->exec("CREATE TABLE supplier_feed_items (product_id INT, dismissed INT)"); $pdo->exec("CREATE TABLE page_revisions (page_id INT, revision_no INT, tree_hash TEXT, source TEXT, user_id INT, created_at INT, page_tree_json TEXT)");
function pg_tree_search_texts($tree) { return array(array("runs" => array((string) ($tree["t"] ?? "")))); }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return db_values($sql)[0] ?? ""; }
function pg_schema_has($table, $column = "") { return true; }
function pg_audit_ready() { return true; }
function pg_audit_volatile($table, $row) { return $row; }
function pg_folder_edit_right($folder, $user, $role) { return ($folder === 5) && ($user === 9); }
function get_items_user_can_edit($what, $user) { return array(); }
function ws_assist_job($id) { return array("id" => $id); }
function ws_outside_words_read($job) { return $job["id"] === 2; }
function ws_file_is_text($name) { return false; }
function ws_change_types() { return array("product" => array("fields" => array("description" => array("", "", "", "short_description")))); }
define("PG_AUDIT_BROUGHT", ' . var_export(PG_AUDIT_BROUGHT, true) . ');
define("WS_KEEPER_WORDS_NONE", ' . var_export(WS_KEEPER_WORDS_NONE, true) . ');
require PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_reading.php";
eval(preg_replace("~require_once\\([^;]*\\);~", "", substr(file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/site_keeper_last_hand.php"), 5)));
$at = 100;
$line = function ($id, $source, $user, $after, $action = "update", $kind = "product") use ($pdo, &$at) { $at++; $pdo->prepare("INSERT INTO audit_log (created_at, source, user_id, action, entity_type, entity_id, after_json) VALUES (?, ?, ?, ?, ?, ?, ?)")->execute(array($at, $source, $user, $action, $kind, $id, $after ? json_encode($after) : null)); };
foreach (range(1, 20) as $id) { $pdo->exec("INSERT INTO products VALUES ($id, \'P$id\', \'Lamp\', \'A lamp\')"); }
$words = array("short_description" => "Lamp");
$line(1, "api", 1, $words);
$line(2, "api", 1, $words); $line(2, "panel", 1, $words);
$line(3, "api", 1, array("price" => "12"));
$line(4, "panel", 8, $words);
$line(5, "panel", 9, $words);
$line(6, "panel", 77, $words);
$line(7, "site", 0, $words);
$line(8, "panel", 1, $words, "create"); $line(8, "panel", 1, array("copied_from" => 1));
$line(9, "panel", 1, $words, "create"); $line(9, "panel", 1, array("copied_from" => 1)); $line(9, "panel", 1, $words);
$line(10, "panel", 1, $words, "create"); $line(10, "panel", 1, array("copied_from" => 2));
$pdo->exec("INSERT INTO imports VALUES (1, 50), (2, 0)"); $pdo->exec("INSERT INTO import_items VALUES (1, \'product\', 11), (1, \'product\', 12), (2, \'product\', 13)");
$line(12, "panel", 1, array("name" => "P12", "short_description" => "Lamp", "full_description" => "A lamp")); $line(13, "panel", 1, array("name" => "P13", "short_description" => "Lamp", "full_description" => "A lamp"));
$pdo->exec("INSERT INTO supplier_feed_items VALUES (14, 0), (15, 1)"); $line(14, "panel", 1, $words);
$journal = $pdo->prepare("INSERT INTO ws_ai_changes (record_type, record_id, action, fields, status, decided_at, applied_by_kind, assist_job_id) VALUES (\'product\', ?, \'update\', \'[{\"name\":\"description\"}]\', \'applied\', 150, ?, ?)");
$journal->execute(array(16, "assist", 2)); $journal->execute(array(17, "assist", 1)); $journal->execute(array(18, "user", 2));
$journal->execute(array(19, "assist", 2)); $at = 200; $line(19, "panel", 1, $words);
$pdo->exec("INSERT INTO page VALUES (1, 5, \'About\'), (2, 5, \'About\'), (3, 6, \'About\'), (4, 5, \'About\'), (5, 5, \'About\'), (6, 5, \'About\'), (7, 5, \'About\'), (8, 5, \'About\'), (9, 5, \'About\'), (10, 5, \'About\'), (11, 5, \'About\'), (12, 5, \'About\'), (13, 5, \'About\'), (14, 5, \'About\'), (15, 5, \'About\'), (16, 5, \'About\'), (17, 5, \'About\')");
$line(9, "api", 1, array("page_text" => "changed"), "update", "page"); $line(9, "api", 1, array("copied_from" => 10), "update", "page");
foreach (array(11, 13) as $id) { $line($id, "api", 1, array("page_text" => "changed"), "update", "page"); $line($id, "panel", 1, array("copied_from" => $id + 1), "update", "page"); }
$line(1, "api", 1, array("page_text" => "changed"), "update", "page"); $line(2, "api", 1, array("page_text" => "changed"), "update", "page"); $line(3, "panel", 9, array("page_title" => "About"), "update", "page");
$pdo->exec("INSERT INTO page_revisions VALUES (2, 1, \'a\', \'publish\', 1, 90, \'{\"t\":\"Red\"}\'), (2, 2, \'b\', \'publish\', 1, 900, \'{\"t\":\"Blue\"}\'), (1, 1, \'a\', \'publish\', 1, 900, \'{\"t\":\"Red\"}\'), (1, 2, \'c\', \'ai\', 1, 900, \'{\"t\":\"Blue\"}\'),
	(4, 1, \'a\', \'publish\', 1, 90, \'{\"t\":\"Red\"}\'), (4, 2, \'b\', \'publish\', 1, 900, \'{\"t\":\"Red\",\"c\":1}\'),
	(9, 1, \'a\', \'publish\', 1, 90, \'{}\'),
	(9, 2, \'b\', \'bundle\', 1, 300, \'{}\'),
	(11, 1, \'a\', \'publish\', 1, 90, \'{}\'),
	(11, 2, \'b\', \'bundle\', 1, 300, \'{}\'),
	(11, 3, \'a\', \'restore\', 1, 900, \'{}\'),
	(13, 7, \'c\', \'publish\', 1, 900, \'{}\'),
	(15, 1, \'a\', \'publish\', 1, 90, \'{\"t\":\"Red\"}\'), (15, 2, \'b\', \'publish\', 1, 900, \'{}\'), (15, 3, \'c\', \'publish\', 1, 950, \'{\"t\":\"Red\",\"c\":1}\'),
	(16, 4, \'b\', \'publish\', 1, 900, \'{}\'), (16, 5, \'a\', \'publish\', 1, 950, \'{\"t\":\"Red\"}\'),
	(17, 1, \'a\', \'publish\', 1, 90, \'{\"t\":\"Red\"}\'), (17, 2, \'b\', \'publish\', 1, 900, \'{}\'), (17, 3, \'c\', \'publish\', 1, 950, \'{\"t\":\"Blue\"}\')");
foreach (array(15, 16, 17) as $id) { $line($id, "api", 1, array("page_text" => "changed"), "update", "page"); }
$line(4, "api", 1, array("page_text" => "changed"), "update", "page");
$line(8, "api", 1, array("page_text" => "changed"), "update", "page");
$line(5, "job", 0, array("copied_from" => 8), "update", "page"); $line(6, "panel", 1, array("copied_from" => 7), "update", "page"); $line(7, "api", 1, array("page_text" => "changed"), "update", "page"); $line(8, "panel", 1, array("copied_from" => 5), "update", "page");
$pdo->exec("INSERT INTO files VALUES (1, \'a.pdf\', 5, 0, 1), (2, \'b.pdf\', 5, 1, 0), (3, \'c.pdf\', 5, 0, 8), (4, \'d.pdf\', 5, 0, 9), (5, \'e.pdf\', 5, 0, 66)");
foreach (range(18, 25) as $id) { $pdo->exec("INSERT INTO page VALUES ($id, 5, \'About\')"); }
$pdo->exec("INSERT INTO page_revisions VALUES (18, 1, \'a\', \'publish\', 1, 90, \'{\"t\":\"Red\"}\'), (18, 2, \'b\', \'ai\', 1, 300, \'{\"t\":\"Grey\"}\'), (18, 3, \'c\', \'publish\', 1, 500, \'{\"t\":\"Blue\"}\'),
	(19, 1, \'b\', \'publish\', 1, 600, \'{\"t\":\"Grey\",\"c\":1}\'), (20, 1, \'c\', \'publish\', 1, 600, \'{\"t\":\"Blue\"}\'),
	(21, 1, \'a\', \'publish\', 1, 90, \'{\"t\":\"Red\"}\'), (21, 2, \'b\', \'ai\', 1, 300, \'{\"t\":\"Grey\"}\'),
	(22, 1, \'d\', \'publish\', 1, 600, \'{\"t\":\"Green\"}\'), (23, 1, \'b\', \'publish\', 1, 600, \'{\"t\":\"Grey\"}\'), (24, 1, \'d\', \'publish\', 8, 600, \'{\"t\":\"Green\"}\'),
	(25, 1, \'d\', \'publish\', 1, 600, \'{\"t\":\"Green\"}\'), (25, 2, \'e\', \'publish\', 1, 900, \'{\"t\":\"Green\",\"c\":1}\')");
$at = 298; $line(18, "api", 1, array("page_text" => "changed"), "update", "page"); $line(21, "api", 1, array("page_text" => "changed"), "update", "page");
foreach (array(19 => 18, 20 => 18, 22 => 21, 23 => 21, 24 => 21, 25 => 21) as $id => $from) { $at = 599; $line($id, "panel", ($id === 24) ? 8 : 1, array("copied_from" => $from) + (($id === 25) ? array() : array("designer_tab" => 1)), "update", "page"); }
foreach (range(21, 27) as $id) { $pdo->exec("INSERT INTO products VALUES ($id, \'P$id\', \'Lamp\', \'A lamp\')"); }
$in = array("brought_in" => 1); $at = 400;
$line(21, "job", 0, $in, "create"); $line(22, "panel", 1, $in + array("price" => "12")); $line(23, "panel", 1, $in + $words);
$line(24, "panel", 1, $in + $words); $line(24, "panel", 1, $words); $line(25, "panel", 1, $words, "create"); $line(25, "panel", 1, array("copied_from" => 21));
$line(26, "job", 0, $words, "create"); $line(27, "job", 0, $in, "create"); $line(27, "panel", 1, $words);
$sorted = function ($ids) { sort($ids); return $ids; };
$out = array("product" => $sorted(ws_keeper_words_foreign("product", array_merge(range(1, 20), array(99)))), "page" => $sorted(ws_keeper_words_foreign("page", range(1, 25))), "file" => $sorted(ws_keeper_words_foreign("file", array(1, 2, 3, 4, 5))), "brought" => $sorted(ws_keeper_words_foreign("product", range(21, 27))), "none" => ws_keeper_words_foreign("elsewhere", array(1)));
$line(1, "panel", 1, array("full_description" => "Words"), "create", "calendar_event"); $line(2, "api", 1, array("full_description" => "Words"), "create", "calendar_event");
$line(3, "panel", 1, array("full_description" => "Words"), "create", "calendar_event"); $line(3, "panel", 1, array("copied_from" => 1), "update", "calendar_event");
$line(5, "panel", 1, array("full_description" => "Words"), "create", "calendar_event"); $line(5, "panel", 1, array("copied_from" => 4), "update", "calendar_event");
$out["signed"] = $sorted(ws_keeper_words_signed("calendar_event", "full_description", array(1, 2, 3, 4, 5)));
echo json_encode($out);
');

	if ($read === 'skipped') {
		return;
	}

	pg_assert_same(array(1, 4, 7, 8, 11, 13, 14, 16), $read['product'], 'an application (1), a member (4), a visitor (7), a copy of one (8), an import (11) that writes on (13), a feed (14), an assistant that knew words from outside (16)');
	pg_assert_same(array(19, 21, 23, 24, 25), array_values(array_filter($read['page'], function ($id) { return $id > 17; })), 'a copy keeps the hand of the version its words stood in (19), not of what was written in the original since (20); words of its own from the first save (22) are the saver\'s, but not a member\'s (24), nor a copy\'s the server made at once (25)');
	pg_assert_same(array(1, 3, 4, 5, 7, 8, 11, 13, 15, 16), array_values(array_filter($read['page'], function ($id) { return $id <= 17; })), 'a designer\'s save writes the text anew (2), not one with the same words (4); somebody with no right in the folder (3); a draft that went live on an older page (5), not what was written on it afterwards (6); one of the site\'s own is that, though an application published it (9), but not once it was taken back (11) or where the versions of that time are gone (13); words taken out and put back are not new (15), nor known to be where older versions are gone (16), other words are (17)');
	pg_assert_same(array(21, 23, 25, 27), $read['brought'], 'made by an import in a job (21), a text a file brought (23), a copy of an imported one (25), one of whose texts staff wrote one alone (27); not a price a file brought (22), a text staff wrote anew (24), nor the software\'s own job (26)');
	pg_assert_same(array(2, 3), $read['file'], 'sent in, or by a member');
	pg_assert_same(array(), $read['none']);
	pg_assert_same(array(1, 3), $read['signed'], 'a copy is signed where its original is');
}

/** A page's layout with one text, or none that can be read. */
function _site_keeper_last_hand_tree($text)
{
	return ($text === null) ? null : array('type' => 'root', 'children' => array(array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $text))));
}

function test_site_keeper_last_hand_says_what_it_could_not_read()
{
	$tag = '<a ' . str_repeat('x', 5000) . '>A lamp</a>';

	foreach (array('a broken layout' => array(null, null), 'a long tag' => array($tag, 1000), 'at once' => array('A lamp', 0)) as $what => $case) {
		foreach (array('ws_keeper_words_letters' => array(), 'ws_keeper_words_anew' => array('alamp')) as $name => $more) {
			$read = null;
			$ask = function () use ($name, $case, $more, &$read) {
				return $more ? $name(_site_keeper_last_hand_tree($case[0]), $more[0], $read) : $name(_site_keeper_last_hand_tree($case[0]), $read);
			};
			($case[1] === null) ? $ask() : pg_test_patterns_stopped($ask, $case[1]);
			pg_assert_same(false, $read, $what . ': ' . $name);
		}

		if ($case[1] !== null) {
			$read = null;
			pg_assert_same('alamp', ws_keeper_words_letters(_site_keeper_last_hand_tree($case[0]), $read), $what . ' that is read');
			pg_assert_same(true, $read);
		}
	}

	// A value that could not be read counts as words, a column as any of them.
	pg_assert_same(array(true, true), pg_test_patterns_stopped(function () {
		return array(ws_keeper_words_in('12.5', true), ws_keeper_words_in('a_code', false));
	}));
	pg_assert_same(array(false, false), array(ws_keeper_words_in('12.5', true), ws_keeper_words_in('a_code', false)));
	$sale = function () {
		return ws_keeper_words_unasked_columns(array('record_type' => 'product', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'gift_card_email_body')))));
	};
	pg_assert_same(array(array('*'), array('gift_card_email_body')), array(pg_test_patterns_stopped($sale), $sale()));
}

/** The two that read a page's versions, on versions of the test's own: text, source. */
function _site_keeper_last_hand_versions($what, $versions, $first = null)
{
	if (!function_exists('PgKeeperLastHandTest\ws_keeper_words_designed')) {
		eval('namespace PgKeeperLastHandTest; class S { public static $rows; public static $first; } function pg_schema_has($table, $column = "") { return true; }
			function ws_keeper_words_hand($kind, $place, $line) { return true; } function ws_keeper_words_events($kind, $id, $place, $row, $until = null) { return array(); } function ws_keeper_words_places($kind, $ids) { return array(); }
			function db_items($sql) { return strpos($sql, "DESC") ? array_reverse(S::$rows) : S::$rows; } function db_item($sql) { return S::$first; }
			function db_value($sql) { return S::$rows[explode("\'", $sql)[3] - 1]["page_tree_json"]; } '
			. pg_test_function_text('includes/workspace/site_keeper_last_hand.php', 'ws_keeper_words_designed') . pg_test_function_text('includes/workspace/site_keeper_last_hand.php', 'ws_keeper_words_copied'));
	}

	$json = function ($text) {
		return ($text === null) ? '{"type":' : json_encode(_site_keeper_last_hand_tree($text));
	};
	\PgKeeperLastHandTest\S::$rows = array();

	foreach ($versions as $at => $text) {
		\PgKeeperLastHandTest\S::$rows[] = array('revision_no' => $at + 1, 'user_id' => 1, 'tree_hash' => 'h' . $at, 'source' => 'publish', 'created_at' => 100 * ($at + 1), 'page_tree_json' => $json($text));
	}

	if ($what === 'designed') {
		return \PgKeeperLastHandTest\ws_keeper_words_designed(5, 0, 150, null);
	}

	\PgKeeperLastHandTest\S::$first = array('page_tree_json' => $json($first), 'created_at' => 1000);

	return \PgKeeperLastHandTest\ws_keeper_words_copied(6, 5, array('at' => 1000, 'id' => 9), ($what === 'marked') ? array('page_title', 'page_text') : array('page_title'), array('page_text' => 'a text'), true);
}

// Where a version could not be read, nobody of the site is known to have
// written the text, and a copy's text is another hand's.
function test_site_keeper_last_hand_waits_for_a_version_it_cannot_read()
{
	$tag = '<a ' . str_repeat('x', 5000) . '>A lamp</a>';
	$stopped = function ($what, $versions, $first, $steps) {
		return pg_test_patterns_stopped(function () use ($what, $versions, $first) {
			return _site_keeper_last_hand_versions($what, $versions, $first);
		}, $steps);
	};

	pg_assert_same(200, _site_keeper_last_hand_versions('designed', array('A lamp', 'A chair')), 'read, a new word is the saver\'s');
	pg_assert_same(0, _site_keeper_last_hand_versions('designed', array('A lamp', '<b>A</b> lamp')));
	pg_assert_same(0, _site_keeper_last_hand_versions('designed', array(null, 'A chair')), 'what stood before is not known');
	pg_assert_same(200, _site_keeper_last_hand_versions('designed', array('A lamp', 'A chair', null)), 'a later one takes nothing back');
	pg_assert_same(200, _site_keeper_last_hand_versions('designed', array('A lamp', 'A chair', null, 'A table')), 'and nothing after it is known');
	pg_assert_same(0, $stopped('designed', array('A lamp', 'A chair'), null, 0));
	pg_assert_same(0, $stopped('designed', array($tag, 'A chair'), null, 1000), 'a long tag in what stood');
	pg_assert_same(200, _site_keeper_last_hand_versions('designed', array('<a href="/a">A lamp</a>', 'A chair')));

	$own = array('page_title');
	$other = array('page_title', 'page_text');
	pg_assert_same($own, _site_keeper_last_hand_versions('own', array('A lamp', 'A chair'), 'A chair'), 'read, the words of a version of the site\'s');
	pg_assert_same($own, _site_keeper_last_hand_versions('marked', array('A lamp', 'A chair'), 'A table'), 'read, words of the saver\'s own');
	pg_assert_same($other, _site_keeper_last_hand_versions('own', array('A lamp', null), 'A chair'));
	pg_assert_same($other, _site_keeper_last_hand_versions('own', array('A lamp', 'A chair'), null));
	pg_assert_same($other, $stopped('own', array('A lamp', 'A chair'), 'A chair', 0));
	pg_assert_same($other, $stopped('marked', array('A lamp', 'A chair'), 'A table', 0));
	pg_assert_same($other, $stopped('own', array('A lamp', 'A chair'), $tag, 1000));
}
