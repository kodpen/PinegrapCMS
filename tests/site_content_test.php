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
$pdo->exec("CREATE TABLE folder (folder_id INT, access TEXT, folder_archived INT)");
$pdo->exec("CREATE TABLE page (page_id INT, page_name TEXT, page_type TEXT, page_folder INT, page_search INT DEFAULT 1, noindex INT DEFAULT 0, page_timestamp INT DEFAULT 500, page_meta_keywords TEXT DEFAULT \'\')");
$pdo->exec("CREATE TABLE search_items (id INT, url TEXT, title TEXT, description TEXT DEFAULT \'\', keywords TEXT DEFAULT \'\', content TEXT DEFAULT \'\', timestamp INT DEFAULT 1000, page_id INT, folder_id INT DEFAULT 1)");
$pdo->exec("CREATE TABLE form_list_view_pages (page_id INT, custom_form_page_id INT, form_item_view_page_id INT)");
$pdo->exec("CREATE TABLE forms (id INT, page_id INT, reference_code TEXT, address_name TEXT, complete INT DEFAULT 1, submitted_timestamp INT DEFAULT 300, last_modified_timestamp INT DEFAULT 900)");
$pdo->exec("CREATE TABLE form_fields (id INT, name TEXT, rss_field TEXT, office_use_only INT DEFAULT 0, sort_order INT DEFAULT 0)");
$pdo->exec("CREATE TABLE form_data (id INTEGER PRIMARY KEY, form_id INT, form_field_id INT, data TEXT, type TEXT DEFAULT \'standard\')");
$pdo->exec("INSERT INTO folder VALUES (1, \'public\', 0), (2, \'membership\', 0), (3, \'registration\', 0), (4, \'guest\', 0), (5, \'public\', 1), (6, \'public\', 0), (7, \'public\', 0), (8, \'private\', 0)");
$pdo->exec("INSERT INTO page (page_id, page_name, page_type, page_folder) VALUES (10, \'about\', \'standard\', 1), (20, \'post\', \'standard\', 1), (30, \'news\', \'form list view\', 1), (31, \'news-item\', \'form item view\', 1)");
$pdo->exec("INSERT INTO form_list_view_pages VALUES (30, 7, 31), (30, 0, 0)");
$pdo->exec("INSERT INTO forms (id, page_id, reference_code, address_name) VALUES (1, 5, \'AAA\', \'\'), (2, 5, \'BBB\', \'\'), (3, 7, \'CCC\', \'opening\'), (4, 7, \'DDD\', \'\')");
$pdo->exec("INSERT INTO form_fields VALUES (51, \'topic\', \'category\', 0, 0), (52, \'desk\', \'category\', 1, 0)");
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
function get_access_control_type($id) { return (string) db_value("SELECT access FROM folder WHERE folder_id = " . (int) $id); }

$core = str_replace("\r", "", file_get_contents($pg_dir . "/includes/fn/core.php"));

foreach (array("pg_db_bind", "encode_url_path", "escape_like") as $name) {
	preg_match("/^function " . $name . "\(.*?^}/ms", $core, $found);
	eval($found[0]);
}

require_once $pg_dir . "/includes/fn/unspaced_text.php";

// The site\'s lists as they stand: one, of the records of form 5.
function scene_lists() { return array(array("page" => array("page_id" => 20, "page_name" => "post", "page_folder" => 1), "view" => array())); }
function scene_records($open, $limit, $where) {
	$out = array();

	foreach (db_items("SELECT * FROM forms WHERE page_id = 5 AND complete = 1" . $where . " LIMIT " . (int) $limit) as $form) {
		$out[] = array("id" => (int) $form["id"], "reference_code" => $form["reference_code"], "url" => "post?r=" . $form["reference_code"]);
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

$source = str_replace(array("pg_search_open_lists()", "pg_search_open_list_records(", "pg_search_index_match("), array("scene_lists()", "scene_records(", "scene_match("), file_get_contents($pg_dir . "/includes/fn/site_content.php"));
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
		'a page kept out of the site search'   => array('UPDATE page SET page_search = 0 WHERE page_id = 10', $about),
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

	foreach (array(2 => 'members', 3 => 'registered visitors', 4 => 'guests', 5 => 'an archive', 6 => 'the drafts', 7 => 'the bin', 8 => 'staff') as $folder => $whose) {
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
