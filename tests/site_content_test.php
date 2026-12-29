<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the site already says (includes/fn/site_content.php), the
 * reading an assistant looks for a subject in before it writes: only what
 * any visitor may open, whichever door closes a page or a record, page by
 * page, and the nearest to a subject first; its row as it is told; and the
 * reading as a kind of read_site.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_post_box.php');

/**
 * A small site on SQLite, a statement run on it, and what $ask gives of it.
 *
 * Folders: 1 public, 2 members, 3 registration, 4 guests, 5 archived,
 * 6 drafts, 7 bin, 8 private. Page 10 "about"; page 20 "post" is the
 * designed record page of the records 1 and 2; page 30 "news" is a classic
 * list whose records 3 and 4 open on page 31 "news-item".
 *
 * @param string $change SQL run first, '' for none
 * @param string $ask    a PHP expression
 * @return mixed
 */
function site_content_scene($change = '', $ask = "scene_urls('')")
{
	$result = pg_test_php_run('
require $pg_dir . "/../tests/helpers/sqlite.php";

if (!in_array("sqlite", PDO::getAvailableDrivers(), true)) {
	echo json_encode("skipped");
	exit;
}

define("PG_FUNCTIONS_DIR", $pg_dir);
define("URL_SCHEME", "https://"); define("HOSTNAME_SETTING", "shop.example"); define("PATH", "/");
$pdo = pg_test_sqlite();
pg_test_sqlite_function($pdo, "CHAR_LENGTH", "mb_strlen");
pg_test_sqlite_function($pdo, "RIGHT", function ($text, $length) { return mb_substr((string) $text, -(int) $length); });
$pdo->exec("CREATE TABLE folder (folder_id INT, folder_access_control_type TEXT, folder_archived INT, folder_parent INT DEFAULT 0)");
$pdo->exec("CREATE TABLE page (page_id INT, page_name TEXT, page_type TEXT, page_folder INT, page_search INT DEFAULT 1, noindex INT DEFAULT 0, page_timestamp INT DEFAULT 500, page_meta_keywords TEXT DEFAULT \'\', page_title TEXT DEFAULT \'\', page_meta_description TEXT DEFAULT \'\')");
$pdo->exec("CREATE TABLE search_items (id INT, url TEXT, title TEXT, description TEXT DEFAULT \'\', keywords TEXT DEFAULT \'\', content TEXT DEFAULT \'\', timestamp INT DEFAULT 1000, page_id INT, folder_id INT DEFAULT 1)");
$pdo->exec("CREATE TABLE form_list_view_pages (page_id INT, custom_form_page_id INT, form_item_view_page_id INT, viewer_filter INT DEFAULT 0, collection TEXT DEFAULT \'a\')");
$pdo->exec("CREATE TABLE form_list_view_filters (page_id INT, standard_field TEXT DEFAULT \'\', form_field_id INT DEFAULT 0, operator TEXT DEFAULT \'is equal to\', value TEXT DEFAULT \'\', dynamic_value TEXT DEFAULT \'\', dynamic_value_attribute INT DEFAULT 0)");
$pdo->exec("CREATE TABLE forms (id INT, page_id INT, reference_code TEXT, address_name TEXT, complete INT DEFAULT 1, submitted_timestamp INT DEFAULT 300, last_modified_timestamp INT DEFAULT 900)");
$pdo->exec("CREATE TABLE form_fields (id INT, name TEXT, rss_field TEXT, office_use_only INT DEFAULT 0, sort_order INT DEFAULT 0, page_id INT DEFAULT 5)");
$pdo->exec("CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT, type TEXT DEFAULT \'standard\')");
$pdo->exec("INSERT INTO folder (folder_id, folder_access_control_type, folder_archived) VALUES (1, \'public\', 0), (2, \'membership\', 0), (3, \'registration\', 0), (4, \'guest\', 0), (5, \'public\', 1), (6, \'public\', 0), (7, \'public\', 0), (8, \'private\', 0)");
$pdo->exec("INSERT INTO folder VALUES (9, \'\', 0, 2), (10, \'\', 0, 9), (11, \'public\', 0, 8), (12, \'\', 0, 1), (13, \'\', 0, 7)");
$pdo->exec("INSERT INTO page (page_id, page_name, page_type, page_folder) VALUES (10, \'about\', \'standard\', 1), (20, \'post\', \'standard\', 1), (30, \'news\', \'form list view\', 1), (31, \'news-item\', \'form item view\', 1)");
$pdo->exec("INSERT INTO form_list_view_pages (page_id, custom_form_page_id, form_item_view_page_id) VALUES (30, 7, 31), (30, 0, 0)");
$pdo->exec("INSERT INTO forms (id, page_id, reference_code, address_name) VALUES (1, 5, \'AAA\', \'\'), (2, 5, \'BBB\', \'\'), (3, 7, \'CCC\', \'opening\'), (4, 7, \'DDD\', \'\')");
$pdo->exec("INSERT INTO form_fields VALUES (51, \'topic\', \'category\', 0, 0, 5), (52, \'desk\', \'category\', 1, 0, 5)");
$pdo->exec("INSERT INTO form_data (form_id, form_field_id, data) VALUES (1, 51, \'Coffee\'), (1, 52, \'in-house\')");
$pdo->exec("INSERT INTO search_items (id, url, title, content, page_id) VALUES
	(1, \'about\', \'About us\', \'About us We roast coffee.\', 10),
	(2, \'post?r=AAA\', \'Choosing a coffee grinder\', \'Choosing a coffee grinder Burr or blade.\', 20),
	(3, \'post?r=BBB\', \'Storing beans\', \'Storing beans Keep coffee dry.\', 20),
	(4, \'news/opening\', \'We are open\', \'We are open\', 30),
	(5, \'news-item?r=DDD\', \'New hours\', \'New hours\', 30),
	(6, \'menu.pdf\', \'menu.pdf\', \'coffee\', 0),
	(7, \'event?id=3\', \'Tasting\', \'coffee\', 30),
	(8, \'elsewhere?r=AAA\', \'Moved\', \'coffee\', 30)");
$pdo->exec("CREATE INDEX i ON page (page_id)");

function e($value) { return str_replace("\'", "\'\'", (string) $value); }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return $GLOBALS["pdo"]->query($sql)->fetchColumn(); }
function pg_recycle_bin_folder_ids() { return array(7); }
function pg_page_draft_folder_id() { return 6; }
function pg_page_noindex_ready() { return true; }
function pg_tr_source_language() { return "en"; }
// A folder\'s own access, else the one it takes from the folders above it.
preg_match_all("/^function (?:pg_folder_access_resolve|pg_folder_in_bin_chain)\(.*?^}/ms", str_replace("\r", "", file_get_contents($pg_dir . "/includes/authentication.php")), $found);
eval(implode("\n", $found[0]));
function get_access_control_type($id) { return pg_folder_access_resolve(array_column(db_items("SELECT * FROM folder"), null, "folder_id"), $id, 7); }
// The rule that closes a classic list, and what it asks, as they stand.
foreach (array("form_list_filters.php" => "pg_form_list_view_(?:filter_operators|filter_problem|filters_closed)", "widgets.php" => "pg_sw_filter_sql_closed", "forms.php" => "pg_form_list_view_field_values") as $file => $names) {
	preg_match_all("/^function " . $names . "\(.*?^}/ms", str_replace("\r", "", file_get_contents($pg_dir . "/includes/fn/" . $file)), $found);
	eval(implode("\n", $found[0]));
}

function get_standard_fields_for_view() { return array_map(function ($name) { return array("value" => $name); }, pg_form_list_view_field_values()); }
function pg_form_list_view_search_fields($rows, $all) { return array_values(array_filter($rows, function ($row) { return !$row["office_use_only"]; })); }
function pg_sw_search_index_record_texts($view, $rows, $code) {
	$titles = array_filter($rows, function ($row) { return $row["rss_field"] === "title"; });

	return array("title" => $titles ? reset($titles)["data"] : "", "description" => "");
}

$core = str_replace("\r", "", file_get_contents($pg_dir . "/includes/fn/core.php"));

foreach (array("pg_db_bind", "encode_url_path", "escape_like") as $name) {
	preg_match("/^function " . $name . "\(.*?^}/ms", $core, $found);
	eval($found[0]);
}

require_once $pg_dir . "/includes/fn/unspaced_text.php";

// The site\'s lists as they stand: one, of the records of form 5.
function scene_lists($ticked = true) { if ($ticked && ((int) db_value("SELECT page_search FROM page WHERE page_id = 20") === 0)) { return array(); } return array(array("page" => array("page_id" => 20, "page_name" => "post", "page_folder" => 1), "view" => array())); }
function scene_records($open, $limit, $where) {
	$out = array();
	$form = (int) ($open["form"] ?? 5);
	$GLOBALS["scene_filters"] = $open["list"]["filters"] ?? array();

	foreach (db_items("SELECT * FROM forms WHERE page_id = " . $form . " AND complete = 1" . $where . " ORDER BY id DESC LIMIT " . (int) $limit) as $form) {
		$out[] = array("id" => (int) $form["id"], "reference_code" => $form["reference_code"], "address_name" => $form["address_name"], "url" => "post?r=" . $form["reference_code"]);
	}

	return $out;
}
// SQLite has no fulltext MATCH: a word anywhere in the text.
function scene_match($query) {
	$likes = array();
	$params = array();

	foreach (preg_split("/[ *]+/", $query, -1, PREG_SPLIT_NO_EMPTY) as $word) {
		$likes[] = "search_items.content LIKE ?";
		$params[] = "%" . $word . "%";
	}

	return $likes ? array("where" => implode(" OR ", $likes), "score" => "1", "params" => $params) : null;
}

function check_if_pretty_urls_are_enabled($form) { return $form === 7; }
function pg_sw_standard_fields() { return array("complete" => array()); }
preg_match("/^function pg_sitemap_legacy_filters_compare_viewer\(.*?^}/ms", str_replace("\r", "", file_get_contents($pg_dir . "/includes/fn/seo.php")), $found);
eval($found[0]);
// The pages that show a record, by the widget on them.
function pg_sw_widget_pages($type) { return ($type === "form_item_view") ? array(array("page_id" => 20)) : array(); }
function pg_sw_page_type_widgets() { return array(); }
function pg_sitemap_unlisted_widget_types($widgets, $types) { return array("form_item_view"); }

$source = str_replace(array("pg_search_open_lists(", "pg_search_open_list_records(", "pg_search_index_match("), array("scene_lists(", "scene_records(", "scene_match("), file_get_contents($pg_dir . "/includes/fn/site_content.php"));
eval(substr($source, 5));

function scene_urls($about, $limit = 20, $after = 0) {
	return array_map(function ($row) { return substr($row["url"], strlen("https://shop.example/")); }, pg_site_content_list($about, $limit, $after)["rows"]);
}

$change = ' . var_export($change, true) . ';

if ($change !== "") {
	$pdo->exec($change);
}

echo json_encode(' . $ask . ');');

	return $result;
}

// Pages and records any visitor opens, the newest first; a file, an event
// and an address no page explains are no articles.
function test_site_content_lists_what_a_visitor_opens()
{
	$urls = site_content_scene();

	if (in_array($urls, array(null, 'skipped'), true)) {
		return;
	}

	pg_assert_same(array('news-item?r=DDD', 'news/opening', 'post?r=BBB', 'post?r=AAA', 'about'), $urls);
}

function test_site_content_leaves_out_what_a_visitor_may_not_open()
{
	$all = array('news-item?r=DDD', 'news/opening', 'post?r=BBB', 'post?r=AAA', 'about');
	$about = array('about');
	$posts = array('post?r=BBB', 'post?r=AAA');
	$news = array('news-item?r=DDD', 'news/opening');
	$closed = array(
		'a page closed to search engines'      => array('UPDATE page SET noindex = 1 WHERE page_id = 10', $about),
		'a record page closed to search engines' => array('UPDATE page SET noindex = 1 WHERE page_id = 20', $posts),
		'a classic record page closed to search engines' => array('UPDATE page SET noindex = 1 WHERE page_id = 31', $news),
		'a classic record page for members'    => array('UPDATE page SET page_folder = 2 WHERE page_id = 31', $news),
		'a record that waits'                  => array('UPDATE forms SET complete = 0 WHERE id = 1', array('post?r=AAA')),
		'a classic record that waits'          => array('UPDATE forms SET complete = 0 WHERE id = 3', array('news/opening')),
		'a classic record changed since'       => array('UPDATE forms SET last_modified_timestamp = 1001 WHERE id = 4', array('news-item?r=DDD')),
		'a deleted record'                     => array('DELETE FROM forms WHERE id = 2', array('post?r=BBB')),
		'a deleted page'                       => array('DELETE FROM page WHERE page_id = 10', $about),
		'a row filed for members'              => array('UPDATE search_items SET folder_id = 2 WHERE id = 1', $about),
	);

	foreach (array(2 => 'members', 3 => 'registered visitors', 4 => 'guests', 5 => 'an archive', 6 => 'the drafts', 7 => 'the bin', 8 => 'staff', 9 => 'a folder in the members\' one', 10 => 'a folder two below it', 13 => 'a folder in the bin') as $folder => $whose) {
		$closed['a page of ' . $whose] = array('UPDATE page SET page_folder = ' . $folder . ' WHERE page_id = 10', $about);
		$closed['a record page of ' . $whose] = array('UPDATE page SET page_folder = ' . $folder . ' WHERE page_id = 20', $posts);
	}

	foreach ($closed as $what => $case) {
		$both = site_content_scene($case[0], "array(scene_urls(''), scene_urls('about us coffee beans open hours'))");

		if (in_array($both, array(null, 'skipped'), true)) {
			return;
		}

		pg_assert_same(array_values(array_diff($all, $case[1])), $both[0], $what);
		pg_assert_same(array(), array_values(array_intersect($case[1], (array) $both[1])), $what . ', by a subject');
	}
}

// A folder that says public is open under a private one, as its pages are; one
// that says nothing takes the access above it.
function test_site_content_follows_inherited_access()
{
	foreach (array(11 => 'public under a private folder', 12 => 'under a public folder') as $folder => $what) {
		$urls = site_content_scene('UPDATE page SET page_folder = ' . $folder . ' WHERE page_id = 10');

		if (in_array($urls, array(null, 'skipped'), true)) {
			return;
		}

		pg_assert_true(in_array('about', (array) $urls, true), $what);
	}
}

// "Include in site search" says what the site's own search finds and nothing
// about who may open a page: what is not ticked is listed after the index,
// found by a subject and at its address, and closed by the same doors.
function test_site_content_the_search_tick_does_not_count()
{
	$off = 'UPDATE page SET page_search = 0, page_title = \'About us\', page_meta_description = \'We roast coffee\' WHERE page_id IN (10, 20); UPDATE page SET page_search = 0; DELETE FROM search_items WHERE page_id IN (10, 20);
		INSERT INTO form_fields VALUES (53, \'title\', \'title\', 0, 0, 5); INSERT INTO form_data (form_id, form_field_id, data) VALUES (1, 53, \'Choosing a coffee grinder\'), (2, 53, \'Storing beans\');
		INSERT INTO page (page_id, page_name, page_type, page_folder, page_search) VALUES (40, \'basket\', \'shopping cart\', 1, 0)';
	$ask = "array(scene_urls(''), scene_urls('about us roast'), array_column(pg_site_content_look('Choosing a coffee grinder', 'Burr or blade.', 1000), 'url'), array_map(function (\$at) { \$row = pg_site_content_at(pg_site_content_folders(), \$at[0], \$at[1]); return \$row ? \$row['kind'] . ' ' . \$row['url'] : ''; }, array(array('about', false), array('post?r=AAA', false), array('=BBB', true), array('post', false), array('basket', false), array('nowhere', false), array('post?r=ZZZ', false))))";
	$out = site_content_scene($off, $ask);

	if (in_array($out, array(null, 'skipped'), true)) {
		return;
	}

	pg_assert_same('', (string) ($out['error'] ?? ''));
	pg_assert_same(array('news', 'about', 'post?r=BBB', 'post?r=AAA', 'news-item?r=DDD', 'news/opening'), $out[0]);
	pg_assert_same(array('about'), $out[1]);
	pg_assert_same(array('https://shop.example/post?r=AAA'), $out[2], 'an article on the same subject');
	pg_assert_same(array('page about', 'record post?r=AAA', 'record post?r=BBB', '', '', '', ''), $out[3], 'neither a record page without its record nor a page the index never lists');

	foreach (array(2, 3, 4, 5, 6, 7, 8, 9, 10, 13) as $folder) {
		$out = site_content_scene($off . '; UPDATE page SET page_folder = ' . $folder, $ask);
		pg_assert_same(array(array(), array(), array(), array_fill(0, 7, '')), $out, 'folder ' . $folder);
	}

	$out = site_content_scene('UPDATE page SET page_search = 0, page_title = \'About us\' WHERE page_id IN (10, 20)');
	pg_assert_same(array('news-item?r=DDD', 'news/opening', 'about', 'post?r=BBB', 'post?r=AAA'), $out, 'the tick taken off, the index not run since');

	$out = site_content_scene($off . '; UPDATE page SET noindex = 1', $ask);
	pg_assert_same(array(array(), array(), array(), array_fill(0, 7, '')), $out, 'closed to search engines');

	$out = site_content_scene($off . '; UPDATE forms SET complete = 0', $ask);
	pg_assert_same(array('news', 'about'), $out[0], 'a record that waits');
	pg_assert_same('', $out[3][1]);
}

// A classic list is read by its filters, as a designed one is; one of its two
// pages not ticked is enough, and a list that is not one for everyone is
// passed over.
function test_site_content_a_classic_list_not_ticked()
{
	$off = 'DELETE FROM search_items WHERE page_id = 30; UPDATE page SET page_search = 0 WHERE page_id = ';
	$ask = "array(array_values(array_intersect(scene_urls(''), array('news-item?r=DDD', 'news/opening'))), array_map(function (\$at) { return pg_site_content_at(pg_site_content_folders(), \$at[0], \$at[1])['url'] ?? ''; }, array(array('news/opening', false), array('/opening', true), array('news-item?r=DDD', false))))";
	$both = array(array('news-item?r=DDD', 'news/opening'), array('news/opening', 'news/opening', 'news-item?r=DDD'));
	$none = array(array(), array('', '', ''));

	foreach (array(
		'the list' => array('30', $both),
		'the record page' => array('31', $both),
		'a filter for all' => array("30; INSERT INTO form_list_view_filters (page_id, standard_field, value) VALUES (30, 'complete', 'Complete')", $both),
		'each viewer his own' => array('30; UPDATE form_list_view_pages SET viewer_filter = 1', $none),
		'a filter on the viewer' => array("30; INSERT INTO form_list_view_filters (page_id, standard_field, dynamic_value) VALUES (30, 'submitter', 'viewer')", $none),
		'a filter with an operator nobody knows' => array("30; INSERT INTO form_list_view_filters (page_id, standard_field, operator, value) VALUES (30, 'complete', 'resembles', 'Complete')", $none),
		'a filter on a standard field nobody knows' => array("30; INSERT INTO form_list_view_filters (page_id, standard_field, value) VALUES (30, 'colour', 'Complete')", $none),
		'a filter on a field that is gone' => array('30; INSERT INTO form_list_view_filters (page_id, form_field_id) VALUES (30, 99)', $none),
		'a filter on a field named as a standard one' => array("30; INSERT INTO form_fields VALUES (60, 'complete', '', 0, 0, 7); INSERT INTO form_list_view_filters (page_id, form_field_id) VALUES (30, 60)", $none),
		'a second collection on a closed page' => array("30; INSERT INTO form_list_view_pages VALUES (30, 7, 99, 0, 'b')", $none),
		'a list for members' => array('30; UPDATE page SET page_folder = 2 WHERE page_id = 30', $none),
		'a record page for members' => array('30; UPDATE page SET page_folder = 2 WHERE page_id = 31', $none),
		'a record page closed to search engines' => array('30; UPDATE page SET noindex = 1 WHERE page_id = 31', $none),
	) as $what => $case) {
		$out = site_content_scene($off . $case[0], $ask);

		if (in_array($out, array(null, 'skipped'), true)) {
			return;
		}

		pg_assert_same($case[1], $out, $what);
	}

	$out = site_content_scene($off . "30; INSERT INTO form_list_view_filters (page_id, standard_field, value) VALUES (30, 'complete', 'Complete')", "call_user_func(function () { pg_site_content_unticked(pg_site_content_folders()); return array_column(\$GLOBALS['scene_filters'], 'value', 'field'); })");
	pg_assert_same(array('complete' => 'Complete'), $out, 'the filter reaches the reading of the records');
}

// What a record page shows is not known without drawing it: a field is
// compared with, and never told.
function test_site_content_tells_no_field_of_an_unticked_record()
{
	$out = site_content_scene('UPDATE page SET page_search = 0 WHERE page_id = 20; DELETE FROM search_items WHERE page_id = 20;
		INSERT INTO form_fields VALUES (53, \'title\', \'title\', 0, 0, 5), (54, \'mail\', \'\', 0, 0, 5); INSERT INTO form_data (form_id, form_field_id, data) VALUES (1, 53, \'Choosing a coffee grinder\'), (1, 54, \'someone at example\')',
		"array(pg_site_content_list('', 20)['rows'], pg_site_content_look('Choosing a coffee grinder', 'someone', 1000), scene_urls('someone example'))");

	if (in_array($out, array(null, 'skipped'), true)) {
		return;
	}

	pg_assert_true(strpos((string) json_encode($out[0]), 'Choosing a coffee grinder') !== false);
	pg_assert_same(1, count($out[1]));
	pg_assert_false(strpos((string) json_encode($out), 'someone'));
	pg_assert_same(array(), $out[2]);
}

// The rows after the index have a page after page of their own, each once.
function test_site_content_pages_past_the_index()
{
	$out = site_content_scene('UPDATE page SET page_search = 0 WHERE page_id IN (10, 20); DELETE FROM search_items WHERE page_id IN (10, 20)', "call_user_func(function () { \$out = array(); \$after = 0; do { \$read = pg_site_content_list('', 2, \$after); \$out[] = array_column(\$read['rows'], 'url'); \$after = \$read['next']; } while ((\$after !== 0) && (count(\$out) < 9)); return \$out; })");

	if (in_array($out, array(null, 'skipped'), true)) {
		return;
	}

	$at = 'https://shop.example/';
	pg_assert_same(array(array($at . 'news-item?r=DDD', $at . 'news/opening'), array($at . 'about', $at . 'post?r=BBB'), array($at . 'post?r=AAA')), $out);
}

// No right of whoever asks is read: a manager is told what a visitor sees.
function test_site_content_asks_for_nobodys_rights()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/site_content.php');

	foreach (array('check_view_access', 'pg_folder_view_access', 'api_current_app', 'USER_', '$_SESSION') as $right) {
		pg_assert_false(strpos($source, $right), $right);
	}
}

// Page after page gives each row once, rows that are closed passed over.
function test_site_content_pages()
{
	$pages = site_content_scene('UPDATE forms SET complete = 0 WHERE id = 2', "array(pg_site_content_list('', 2)['next'], scene_urls('', 2), scene_urls('', 2, pg_site_content_list('', 2)['next']), pg_site_content_list('', 2, 4)['next'], pg_site_content_list('coffee', 1)['next'], scene_urls('coffee', 1, 1), pg_site_content_list('coffee', 1, 1)['next'])");

	if (in_array($pages, array(null, 'skipped'), true)) {
		return;
	}

	pg_assert_same(array(4, array('news-item?r=DDD', 'news/opening'), array('post?r=AAA', 'about'), 0, 1, array('about'), 0), $pages);
}

// The title that says the subject comes first, in other endings too.
function test_site_content_nearest_first()
{
	$rows = site_content_scene('', "pg_site_content_list('How to choose coffee grinders?', 5)['rows']");

	if (in_array($rows, array(null, 'skipped'), true)) {
		return;
	}

	pg_assert_same('Choosing a coffee grinder', $rows[0]['title'] ?? $rows);
	pg_assert_same(300, $rows[0]['date'], 'the day of the record');
	pg_assert_same(array('Coffee'), $rows[0]['keywords'], 'its category, never a field for office use only');
	pg_assert_same('Burr or blade.', $rows[0]['summary'], 'the opening of its text where it has no description');
	pg_assert_same(array(), site_content_scene('', "scene_urls('zeppelin')"));
	pg_assert_same(array(), site_content_scene('', "scene_urls('???')"), 'nothing to look for');
}

function test_site_content_words_and_language()
{
	pg_assert_same(array('kahve', 'degirmeni', 'secilir'), pg_site_content_words('KAHVE DEĞİRMENİ nasıl seçilir?'));
	pg_assert_same(pg_site_content_words('Çay ılık içilir'), pg_site_content_words('ÇAY ILIK İÇİLİR'), 'Turkish capitals');
	pg_assert_same(array('2026', 'rehberi'), pg_site_content_words('2026 rehberi'), 'a number stays a text');
	pg_assert_true(pg_site_content_word_same('degirmen', 'degirmeni'));
	pg_assert_true(pg_site_content_word_same('degirmeni', 'degirmenleri'));
	pg_assert_false(pg_site_content_word_same('kahve', 'kahvalti'));
	pg_assert_false(pg_site_content_word_same('internet', 'interest'));
	pg_assert_false(pg_site_content_word_same('2026', '20261'));
	pg_assert_false(pg_site_content_word_same('cat', 'cats'), 'too short to tell');

	pg_assert_same('tr', pg_site_content_language('Bu yazıda bir değirmen için en çok sorulan soru ve yanıtı var.'));
	pg_assert_same('en', pg_site_content_language('This is what you need to know about the grinder in your kitchen.'));
	pg_assert_same('', pg_site_content_language('Kahve'));
	pg_assert_same('other', pg_site_content_language(str_repeat('Kaffeemühle richtig einstellen beim Mahlen frischer Bohnen ', 8)));

	pg_assert_same('Kahve değirme* seçil*', pg_site_content_query('Kahve değirmeni nasıl seçilir?'));
	pg_assert_same('京都旅行の案内', pg_site_content_query('京都旅行の案内'));
	pg_assert_same('', pg_site_content_query(' ?! '));
}

function test_site_content_near()
{
	$near = function ($a, $b, $often = array()) {
		return round(pg_site_content_near(pg_site_content_words($a), pg_site_content_words($b), $often), 2);
	};

	pg_assert_same(1.0, $near('Kahve Değirmeni Nasıl Seçilir', 'kahve değirmenleri nasıl seçilir?'));
	pg_assert_same(0.0, $near('Kahve', 'Çay'));
	pg_assert_same(0.0, $near('', ''));
	pg_assert_true($near('Kahve değirmeni nasıl seçilir', 'Kahve makinesi nasıl seçilir', array('kahve' => 20, 'secilir' => 5)) < $near('Kahve değirmeni nasıl seçilir', 'Kahve makinesi nasıl seçilir'), 'words every title has count less');
}

// Offered as a kind of read_site: a whole text fits its search, and a flow's
// assistant reads it where it reads pages.
function test_site_content_is_a_kind_of_read_site()
{
	$kind = ws_ai_reads_catalogue()['site_content'];

	pg_assert_same(3000, mb_strlen(ws_ai_reads_query($kind, array('search' => str_repeat('kahve ', 500) . 'x'))['about'] ?? '') - 1);
	pg_assert_same(100, mb_strlen(ws_ai_reads_query(ws_ai_reads_catalogue()['pages'], array('search' => str_repeat('a', 500)))['q']));
	pg_assert_true(in_array('site_content', ws_ai_reads_offered_for(array(), array('ecommerce' => 0), false), true), 'without the store right');
	pg_assert_same('page_info', ws_assist_reading_of('read_site', 'site_content')['area']);
}

// The look before a new article: the one that is there is named, whether the
// index holds it or it was published a moment ago; another subject, the same
// article in another language and one a visitor may not open are none.
function test_site_content_look()
{
	$look = function ($title, $text = '', $change = '') {
		return site_content_scene($change, 'array_column(pg_site_content_look(' . var_export($title, true) . ', ' . var_export($text, true) . ', 200000), "url")');
	};
	$there = array('https://shop.example/post?r=AAA');
	$found = $look('How to Choose a COFFEE GRINDER');

	if (in_array($found, array(null, 'skipped'), true)) {
		return;
	}

	pg_assert_same($there, $found, 'other endings, capitals');
	pg_assert_same($there, $look('Choosing your coffee grinder'));
	pg_assert_same($there, $look('CHOOSING A COFFEE GRINDER: 2026'));
	pg_assert_same(array(), $look('Choosing a coffee table'));
	pg_assert_same(array(), $look('Zeppelins'));
	pg_assert_same(array(), $look(''));
	pg_assert_same(array(), $look('Choosing a coffee grinder', '', 'UPDATE page SET noindex = 1 WHERE page_id = 20'), 'closed to search engines');
	pg_assert_same(array(), $look('Choosing a coffee grinder', '', 'UPDATE forms SET complete = 0 WHERE id = 1'), 'a draft');

	$body = 'Burr grinders crush the beans evenly, blade grinders chop the beans. Kitchen, budget, noise and cleaning decide which grinder fits.';
	$same = "UPDATE search_items SET content = 'Choosing a coffee grinder " . $body . "' WHERE id = 2";
	pg_assert_same($there, $look('Which coffee grinder fits your kitchen', $body . ' Coffee grinders.', $same), 'the texts say it where the titles are only close');
	pg_assert_same(array(), $look('Which coffee grinder fits your kitchen', 'Repair manual: motors, screws, cables, switches, warranty, spare parts, workshop.', $same), 'close titles, another text');
	pg_assert_same(array(), $look('Coffee grinder choosing', str_repeat('Bu yazıda evde kahve için bir değirmen nasıl seçilir ve neden önemli olduğunu anlatıyoruz. ', 6), "UPDATE search_items SET content = '" . str_repeat('This is how you choose the grinder that is right for your kitchen. ', 6) . "' WHERE id = 2"), 'the article in another language');

	pg_assert_same(array('https://shop.example/post?r=NEW'), $look('Cold brew at home', '', "INSERT INTO forms (id, page_id, reference_code, complete, last_modified_timestamp) VALUES (9, 5, 'NEW', 1, 199000);
		INSERT INTO form_fields (id, name, rss_field) VALUES (53, 'title', 'title');
		INSERT INTO form_data (form_id, form_field_id, data) VALUES (9, 53, 'Cold brew at home')"), 'published a moment ago');

	// A record given another title since the index read it.
	$renamed = "UPDATE forms SET last_modified_timestamp = 199000 WHERE id = 1; INSERT INTO form_fields (id, name, rss_field) VALUES (53, 'title', 'title'); INSERT INTO form_data (form_id, form_field_id, data) VALUES (1, 53, 'Milk frothers compared')";
	pg_assert_same(array(), $look('Choosing a coffee grinder', '', $renamed), 'not by the title it had');
	pg_assert_same($there, $look('Milk frothers compared', '', $renamed), 'by the one it has');
}

// A reading may be narrowed: whole pages of what is left, nothing that was passed over.
function test_site_content_narrowed()
{
	$set = 'pg_site_content_narrow(function ($rows) { return array_values(array_filter($rows, function ($row) { return $row["kind"] === "page"; })); })';
	$all = site_content_scene('', "array_column(pg_site_content_list('', 20)['rows'], 'kind')");
	$left = site_content_scene('', "array($set, array_column(pg_site_content_list('', 20)['rows'], 'kind'), array_column(pg_site_content_list('Choosing a coffee grinder', 20)['rows'], 'kind'))");

	if ($all === 'skipped') {
		return;
	}

	pg_assert_true(in_array('record', $all, true) && in_array('page', $all, true));
	pg_assert_same(array('page'), array_values(array_unique($left[1])));
	pg_assert_true(!in_array('record', $left[2], true));
}

function test_site_content_look_holds_once()
{
	$near = array(array('title' => 'Choosing a coffee grinder', 'url' => 'https://shop.example/post', 'language' => 'en'));

	$held = ws_content_look_hold(array(), $near, false);
	pg_assert_same($near, $held['already']);
	pg_assert_contains('anyway true', $held['error']);
	pg_assert_same(array(), ws_content_look_hold(array(), $near, true), 'the person said so');
	pg_assert_same(array(), ws_content_look_hold(array(), array(), false), 'nothing there');
	pg_assert_same(array(), ws_content_look_hold(array('content_rules_at' => 3), $near, false), 'the request was stopped for the content rules');
	pg_assert_true((bool) ws_content_look_hold(array('content_rules_at' => -1), $near, false), 'told at the start is no stop');

	$made = array();
	$tool = ws_content_look_tool(function ($name, $description, $properties, $required) use (&$made) {
		$made[$name] = array_keys($properties);
	});
	$tool('find_post_homes', '', array(), array());
	$tool('draft_post', '', array('home' => array()), array('home'));
	$tool('read_posts', '', array('home' => array()), array('home'));
	pg_assert_same(array('find_post_homes' => array('about'), 'draft_post' => array('home', 'anyway'), 'read_posts' => array('home')), $made);
}

// The draft's card and a flow box name the article as well.
function test_site_content_look_is_shown()
{
	$post = array('id' => 4, 'title' => 'New', 'home' => 'Blog', 'url' => '');
	$near = array('title' => 'A <b>grinder', 'url' => 'https://shop.example/post?r=A&b=1', 'language' => 'en');
	pg_assert_same(1, count(ws_ai_posts_card($post)['rows']));

	$row = ws_ai_posts_card($post + array('near' => $near))['rows'][1];
	pg_assert_contains('href="https://shop.example/post?r=A&amp;b=1"', $row['html']);
	pg_assert_contains('A &lt;b&gt;grinder', $row['html']);
	pg_assert_same(1, count(ws_ai_posts_card($post + array('near' => array('title' => 'x', 'url' => 'javascript:alert(1)')))['rows']));

	$written = array('post' => $post, 'panel' => '', 'visible' => false);
	pg_assert_contains($near['url'], ws_step_post_box_settlement($written + array('near' => $near), false)['text']);
	pg_assert_true(ws_step_post_box_settlement($written + array('near' => $near), false)['ok'], 'never a dead end');
}
