<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the advanced site search over search_items
 * (includes/fn/site_search.php): a visitor's text becomes a valid fulltext
 * string (a lone "*" or "+*" ended the page with "Query failed."), a page
 * binned or removed after the index run is no longer found, a record result
 * is not labelled a page, and installing a design template makes the index
 * job due. The queries need a database, so their call sites are read from
 * the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The source of one function of a product file, up to the next one.
function _site_search_query_fn($file, $name)
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($src, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . ' is found');
	$end = strpos($src, "\nfunction ", (int) $start + 10);
	return ($end === false) ? substr($src, (int) $start) : substr($src, (int) $start, (int) $end - (int) $start);
}

// Operators without a word leave nothing to search.
function test_site_search_query_lone_operators_are_dropped()
{
	foreach (array('', '   ', '*', '+*', '**', '"', '""', '-', '+', '~', '()', '@', '<>', '+-*', '" * "') as $q) {
		pg_assert_same('', pg_search_boolean_terms($q), var_export($q, true));
	}
}

// A word keeps a leading + or - and a trailing wildcard.
function test_site_search_query_word_operators_are_kept()
{
	pg_assert_same('foo*', pg_search_boolean_terms('foo*'));
	pg_assert_same('foo*', pg_search_boolean_terms('foo***'));
	pg_assert_same('+foo -bar', pg_search_boolean_terms('+foo -bar'));
	pg_assert_same('+foo', pg_search_boolean_terms('+-foo'));
	pg_assert_same('foo bar', pg_search_boolean_terms('foo bar'));
	pg_assert_same('foo bar', pg_search_boolean_terms('(foo) ~bar'));
}

// A single word is an exact phrase, as before; so is a word with a joining
// character or with an inner operator.
function test_site_search_query_phrases()
{
	pg_assert_same('"foo"', pg_search_boolean_terms('foo'));
	pg_assert_same('"multi-recipient" "multı-recıpıent"', pg_search_boolean_terms('multi-recipient'));
	pg_assert_same('"web-tasarım" "web-tasarim"', pg_search_boolean_terms('web-tasarım'));
	pg_assert_same('"a b"', pg_search_boolean_terms('a*b'));
	pg_assert_same('"a"', pg_search_boolean_terms('*a'));
	pg_assert_same('"foo bar" baz', pg_search_boolean_terms('"foo* bar" baz'));
	pg_assert_same('+"foo bar"', pg_search_boolean_terms('+"foo bar"'));
	pg_assert_same('"foo"', pg_search_boolean_terms('"foo'));
	pg_assert_same('"user example.com"', pg_search_boolean_terms('user@example.com'));
}

function test_site_search_query_turkish_letters()
{
	pg_assert_same('"şube"', pg_search_boolean_terms('şube'));
	pg_assert_same('Bug avı avi', pg_search_boolean_terms('Bug avı'));
	pg_assert_same('+(çığ çiğ) ÖZEL*', pg_search_boolean_terms('+çığ ÖZEL*'));
	pg_assert_same('"pinegrap\'in" "pınegrap\'in" "pinegrap\'ın" "pınegrap\'ın"', pg_search_boolean_terms("Pinegrap'in"));
	pg_assert_same('"diyarbakir" "dıyarbakir" "diyarbakır" "dıyarbakır"', pg_search_boolean_terms('Diyarbakir'));
}

// i, I, ı and İ are one letter (#4352): utf8mb4_unicode_ci folds I and İ
// to i but keeps ı apart, so every reading of such a letter is searched.
function test_site_search_query_turkish_i_variants()
{
	pg_assert_same('"kahvaltı" "kahvalti"', pg_search_boolean_terms('KAHVALTI'));
	pg_assert_same('"kahvalti" "kahvaltı"', pg_search_boolean_terms('kahvalti'));
	pg_assert_same('"kahvaltı" "kahvalti"', pg_search_boolean_terms('kahvaltı'));
	pg_assert_same('"hakkımızda" "hakkimızda" "hakkımizda" "hakkimizda"', pg_search_boolean_terms('HAKKIMIZDA'));
	pg_assert_same('"çalışma" "çalişma"', pg_search_boolean_terms('çalıŞMA'));
	pg_assert_same('"istanbul" "ıstanbul"', pg_search_boolean_terms('İstanbul'));
	pg_assert_same('"istanbul" "ıstanbul"', pg_search_boolean_terms("I\u{307}stanbul"));
	pg_assert_same('-(kahvalti* kahvaltı*) menu', pg_search_boolean_terms('-kahvalti* menu'));
	pg_assert_same('+("ıç mekan" "iç mekan")', pg_search_boolean_terms('+"IÇ mekan"'));
	pg_assert_same('kahvaltı kahvalti menu', pg_search_boolean_terms('KAHVALTI menu'));
	pg_assert_false(pg_search_needs_boolean_mode('kahvaltı kahvalti menu'));
	pg_assert_same('kahvaltı kahvalti', pg_search_score_terms('"kahvaltı" "kahvalti"'));
	pg_assert_same('kahvalti kahvaltı menu', pg_search_score_terms('-(kahvalti* kahvaltı*) menu'));
}

// Past two such letters a word gives its own reading, all i and all ı,
// not every mix. A word with such a letter is lower cased (I as ı, İ as i).
function test_site_search_query_turkish_i_variants_capped()
{
	pg_assert_same('"ışıltılı" "işiltili"', pg_search_boolean_terms('IŞILTILI'));
	pg_assert_same('"işletmelerimiz" "ışletmelerımız"', pg_search_boolean_terms('işletmelerimiz'));
	pg_assert_same(array('bilgi', 'bılgi', 'bilgı', 'bılgı'), pg_search_i_variants('bilgi'));
	pg_assert_same(array('menu'), pg_search_i_variants('menu'));
}

function test_site_search_query_mode_and_score()
{
	pg_assert_true(pg_search_needs_boolean_mode('"foo"'));
	pg_assert_true(pg_search_needs_boolean_mode('foo*'));
	pg_assert_true(pg_search_needs_boolean_mode('+foo bar'));
	pg_assert_false(pg_search_needs_boolean_mode('foo bar'));
	pg_assert_same('foo bar', pg_search_score_terms('+foo -bar'));
	pg_assert_same('multi-recipient', pg_search_score_terms('"multi-recipient"'));
	pg_assert_same('foo bar baz', pg_search_score_terms('+"foo bar" baz*'));
}

function test_site_search_query_live_items_sql()
{
	$none = pg_search_items_live_sql(array(), 0);
	pg_assert_contains("search_items.page_id = 0 OR EXISTS", $none);
	pg_assert_contains("folder.folder_archived = '0'", $none);
	pg_assert_false(strpos($none, 'NOT IN') !== false, 'no bin: no NOT IN');

	$sql = pg_search_items_live_sql(array(7, '9', 0, 7), 0);
	pg_assert_contains("page.page_folder NOT IN (7,9)", $sql);
	pg_assert_contains("search_items.folder_id NOT IN (7,9)", $sql);
	pg_assert_same(0, strpos($sql, ' AND '));
}

function test_site_search_query_item_type()
{
	pg_assert_same('file', pg_search_item_type(array('url' => 'a.pdf', 'page_id' => '0', 'page_name' => null)));
	pg_assert_same('page', pg_search_item_type(array('url' => 'hakk%C4%B1m%C4%B1zda', 'page_id' => '3', 'page_name' => 'hakkımızda')));
	pg_assert_same('record', pg_search_item_type(array('url' => 'konu-3?r=ABC', 'page_id' => '3', 'page_name' => 'konu-3')));
	pg_assert_same('record', pg_search_item_type(array('url' => 'konu-3/bug-avi', 'page_id' => '3', 'page_name' => 'konu-3')));
	pg_assert_same('page', pg_search_item_type(array('url' => 'x', 'page_id' => '3', 'page_name' => null)));
}

// Both search paths clean the text, filter live items and survive a failed
// MATCH; no visitor text is concatenated into AGAINST().
function test_site_search_query_call_sites()
{
	$widget = _site_search_query_fn('includes/fn/widgets.php', '_pg_sw_search_collect_one');
	$legacy = _site_search_query_fn('get_search_results.php', 'get_search_results');
	foreach (array('widget' => $widget, 'legacy' => $legacy) as $where => $body) {
		pg_assert_contains('pg_search_boolean_terms($query)', $body, $where);
		pg_assert_contains('pg_search_items_live_sql(pg_recycle_bin_folder_ids())', $body, $where);
		pg_assert_contains('pg_search_fulltext_items(', $body, $where);
		pg_assert_false((bool) preg_match('/AGAINST\s*\(\s*\'"\s*\.\s*e\(/', $body), $where . ': no e() inside AGAINST');
		pg_assert_false((bool) preg_match('/=\s*db_items\(\s*"SELECT[^"]*FROM search_items/', $body), $where . ': no db_items over search_items');
	}
	pg_assert_contains("'__result_type_label'   => (isset(\$r['type_label'])", _site_search_query_fn('includes/fn/widgets.php', '_render_system_widget_search_results'));
}

// The simple search of the legacy page lists no page in an archived folder
// or in the Recycle Bin: such a page answers 410 to a visitor. Its four
// queries (featured, regions, keywords, comments) carry the same filter.
function test_site_search_query_legacy_simple_skips_gone_pages()
{
	$legacy = _site_search_query_fn('get_search_results.php', 'get_search_results');
	$start = strpos($legacy, "if (SEARCH_TYPE == 'simple') {");
	$end = strpos($legacy, '$search_folder_id = db_value(');
	pg_assert_true(($start !== false) && ($end !== false) && ($end > $start), 'simple branch is found');
	$simple = substr($legacy, (int) $start, (int) $end - (int) $start);
	pg_assert_contains("\$sql_live_pages = \" AND (folder.folder_archived = '0')\" . pg_designer_not_binned_sql('page.page_folder');", $simple);
	pg_assert_same(5, substr_count($simple, '$sql_live_pages'), 'defined once, used by the four queries');
	pg_assert_same(4, substr_count($simple, 'LEFT JOIN folder ON page.page_folder = folder.folder_id'), 'each query joins the folder');
}

function test_site_search_query_template_install_refreshes_index()
{
	$body = _site_search_query_fn('includes/fn/designer.php', 'pg_design_template_install');
	pg_assert_contains('pg_search_index_refresh_soon()', $body);
	$fn = _site_search_query_fn('includes/fn/site_search.php', 'pg_search_index_refresh_soon');
	pg_assert_contains("job_name = 'update_search_index'", $fn);
	pg_assert_contains('LEAST(last_run_at', $fn);
}

// A page whose site search switch was turned off after the index run is no
// longer found: the hourly delta pass only reads pages still searchable, so
// its row stayed until the next full pass.
function test_site_search_query_live_items_need_page_search()
{
	pg_assert_contains("page.page_search = '1'", pg_search_items_live_sql(array(), 0));
	pg_assert_contains("page.page_search = '1'", pg_search_items_live_sql(array(4), 0));
}

// A page taken off the site into the Drafts folder, by hand or at its
// scheduled time, kept the row indexed under its public folder until the
// next delta run, so visitors still found its title and text. Its row now
// counts only when it was indexed in the Drafts folder.
function test_site_search_query_live_items_skip_page_taken_off()
{
	$none = pg_search_items_live_sql(array(), 0);
	pg_assert_false(strpos($none, 'search_items.folder_id =') !== false, 'no drafts folder: no condition');

	$sql = pg_search_items_live_sql(array(7), 12);
	pg_assert_contains("AND (page.page_folder <> '12' OR search_items.folder_id = '12')", $sql);
	pg_assert_contains("page.page_folder NOT IN (7)", $sql);
	pg_assert_same(substr_count($sql, '('), substr_count($sql, ')'), 'brackets balance');

	$cast = pg_search_items_live_sql(array(), '12 OR 1=1');
	pg_assert_contains("page.page_folder <> '12'", $cast);
	pg_assert_false(strpos($cast, '1=1') !== false, 'the id is an integer');
}

// The legacy page's simple search finds pages in $pages, not in $results;
// the day's rollup counted only featured and catalog items, so a term that
// found pages was listed among the searches with no result.
function test_site_search_query_legacy_result_count()
{
	pg_assert_same(5, pg_search_legacy_result_count('simple', array(1), array(2, 3), array(7 => 4, 8 => 1), array()));
	pg_assert_same(4, pg_search_legacy_result_count('advanced', array(1), array(), array(7 => 4), array(1, 2, 3)));
	pg_assert_same(0, pg_search_legacy_result_count('simple', array(), array(), array(), array()));
	$legacy = _site_search_query_fn('get_search_results.php', 'get_search_results');
	pg_assert_contains('pg_site_search_count($query, pg_search_legacy_result_count(SEARCH_TYPE, $featured_items, $catalog_items, $pages, $results))', $legacy);
}

// The typed text is cut to 100 characters on both search paths, as the
// highlight script and the rollup read it.
function test_site_search_query_text_is_capped()
{
	pg_assert_same('kahve', pg_search_query_text('  kahve  '));
	pg_assert_same('', pg_search_query_text(array('x')));
	pg_assert_same('', pg_search_query_text(null));
	pg_assert_same(100, mb_strlen(pg_search_query_text(str_repeat('ğ', 250)), 'UTF-8'));
	pg_assert_same('a', pg_search_query_text('a' . str_repeat(' ', 120) . 'b'));
	$legacy = _site_search_query_fn('get_search_results.php', 'get_search_results');
	pg_assert_same(2, substr_count($legacy, '$query = pg_search_query_text('), 'both query parameters are capped');
	$widget = _site_search_query_fn('includes/fn/widgets.php', '_render_system_widget_search_results');
	pg_assert_contains('pg_search_query_text(', $widget);
}

// A promoted result is no row for a page in an archived folder or in the
// Recycle Bin: the pinned "Recommended" link answered 410.
function test_site_search_query_promoted_row_skips_gone_pages()
{
	$fn = _site_search_query_fn('includes/fn/site_search_tuning.php', 'pg_search_promoted_row');
	pg_assert_contains('folder.folder_archived', $fn);
	pg_assert_contains('pg_folder_binned(', $fn);
}

function test_legacy_simple_search_asks_for_a_keyword_in_the_page_language()
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_search_results.php');
	pg_assert_contains("h(lang('Please enter a keyword or phrase to search.'))", $src);
	pg_assert_true(strpos($src, 'bold">Please enter a keyword') === false, 'no English sentence written as is');
}

// A document's row follows the file's present name and folder.
function test_site_search_query_live_items_ask_the_file()
{
	$sql = pg_search_items_live_sql(array(7), 0);

	pg_assert_contains('search_items.page_id <> 0 OR EXISTS (SELECT 1 FROM files', $sql);
	pg_assert_contains('files.name = search_items.title', $sql);
	pg_assert_contains('files.folder = search_items.folder_id', $sql);
	pg_assert_contains("files.design = '0'", $sql);
	pg_assert_same(2, substr_count($sql, "folder.folder_archived = '0'"), 'pages and files');
	pg_assert_same(substr_count($sql, '('), substr_count($sql, ')'), 'brackets balance');
}

// The hourly run reads a moved or changed document again and writes its row
// whole; one it cannot read keeps no row written for another folder.
function test_site_search_query_index_follows_a_moved_file()
{
	$sql = pg_search_index_changed_files_sql();
	pg_assert_contains('search_items.page_id = 0', $sql);
	pg_assert_contains('(search_items.folder_id <> files.folder OR search_items.timestamp <= files.timestamp)', $sql);
	pg_assert_contains("files.design = '0'", $sql);
	pg_assert_contains("folder.folder_archived = '0'", $sql);
	pg_assert_same(0, strpos($sql, 'SELECT'), 'the row is written by the files stage');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/update_search_index.php');
	$files = substr($source, strpos($source, '// Get files that should be included in search index.'));
	$files = substr($files, 0, strpos($files, '// Delete old items'));
	pg_assert_contains('$files = db_items(pg_search_index_changed_files_sql());', $files);
	pg_assert_contains("page_id = '0',", $files);
	pg_assert_same(2, substr_count($files, "\$file['folder_id'], \$timestamp);"), 'skipped and unreadable files');
	pg_assert_contains("DELETE FROM search_items WHERE url = '", _site_search_query_fn('includes/fn/site_search.php', 'pg_search_index_keep_file'));
}

// "guide.pdf#page=4" and "guide.pdf?v=2" lead to guide.pdf: taken for names
// of their own, the document linked only so was not in the site search.
function test_site_search_query_linked_item_name()
{
	pg_assert_same('guide.pdf', pg_search_linked_item_name('/Guide.pdf'));
	pg_assert_same('guide.pdf', pg_search_linked_item_name('https://example.com/en/Guide.pdf#page=4'));
	pg_assert_same('guide.pdf', pg_search_linked_item_name(' Guide.pdf?v=2&amp;x=/a '));
	pg_assert_same('my guide [1].pdf', pg_search_linked_item_name('/my%20guide%20%5B1%5D.pdf'));
	pg_assert_same('a#b.pdf', pg_search_linked_item_name('/a%23b.pdf'), 'an encoded sign is the name\'s own');
	pg_assert_same('', pg_search_linked_item_name('#top'));
}
