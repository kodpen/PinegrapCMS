<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Tag Cloud system widget (includes/fn/widgets_tag_cloud.php):
 * the order, sizes, weights and links of its keywords against the classic
 * <tcloud> region, and the places the kind is registered in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_tag_cloud_widget_rows()
{
	// Most used first, as the query returns them.
	$rows = pg_tcw_rows(array(
		array('keyword' => 'shoes', 'count' => '9'),
		array('keyword' => 'bags', 'count' => '5'),
		array('keyword' => 'red hat', 'count' => '1'),
	), 'search');
	pg_assert_same(array('bags', 'red hat', 'shoes'), array_column($rows, '__tag_name'), 'alphabetical, as the classic cloud');
	pg_assert_same(array('150', '100', '200'), array_column($rows, '__tag_size'), 'sized from 100% to 200%');
	pg_assert_same(array('3', '1', '5'), array_column($rows, '__tag_weight'), 'weights 1 to 5');
	pg_assert_contains('search?query=red+hat', $rows[1]['__tag_url'], 'the search link');
	pg_assert_same('9', $rows[2]['__tag_count'], 'the count');
}

function test_tag_cloud_widget_rows_in_the_alphabet()
{
	if (class_exists('Collator')) {
		$rows = pg_tcw_rows(array(array('keyword' => 'zarf', 'count' => 3), array('keyword' => 'çanta', 'count' => 2), array('keyword' => 'Bardak', 'count' => 2), array('keyword' => 'şapka', 'count' => 1)), 'p');
		pg_assert_same(array('Bardak', 'çanta', 'şapka', 'zarf'), array_column($rows, '__tag_name'));
		pg_assert_same(array('150', '150', '100', '200'), array_column($rows, '__tag_size'), 'each with its own size');
	}
}

function test_tag_cloud_widget_rows_edges()
{
	$same = pg_tcw_rows(array(array('keyword' => 'a', 'count' => 3), array('keyword' => 'b', 'count' => 3)), 'p');
	pg_assert_same(array('100', '100'), array_column($same, '__tag_size'), 'one count: every keyword 100%, as the classic step');
	pg_assert_same(array('1', '1'), array_column($same, '__tag_weight'), 'and weight 1');
	pg_assert_same(array(), pg_tcw_rows(array(), 'p'), 'no keywords');
	pg_assert_same(array(), pg_tcw_rows(null, 'p'), 'nothing read');

	$tr = pg_tcw_rows(array(array('keyword' => 'shoes', 'count' => 1)), 'p', function ($w) { return 'ayakkabı'; });
	pg_assert_same('ayakkabı', $tr[0]['__tag_name'], 'the word shown is translated');
	pg_assert_same('shoes', $tr[0]['__tag_keyword'], 'the stored keyword stays');
	pg_assert_contains('?query=shoes', $tr[0]['__tag_url'], 'and is what the link searches');
}

function test_tag_cloud_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['tag_cloud_region']), 'panel label');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("_render_system_widget_tag_cloud_region(", $designer, 'dispatched by _expand_system_widgets()');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'tag_cloud_region'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'tag_cloud_region': {", $js, 'has a starter tree');
	pg_assert_contains("tag_cloud_region:  SW_TAG_CLOUD_TOKEN_GROUPS", $js, 'has a token palette');
	pg_assert_contains("ad_region: 1, tag_cloud_region: 1", $js, 'draws no Messages block');
}

function test_tag_cloud_widget_merge_keywords()
{
	$rows = pg_tcw_merge_keywords(
		array('coffee' => 3, 'tea' => 1),
		array('Tea, cake , cake', 'cake', ' , ', 'coffee')
	);
	pg_assert_same(
		array(array('keyword' => 'coffee', 'count' => 4), array('keyword' => 'cake', 'count' => 2), array('keyword' => 'tea', 'count' => 2)),
		$rows,
		'pages counted, each item once per keyword, case folded, most used first then by keyword'
	);
	$many = array();
	for ($i = 0; $i < 30; $i++) $many[] = 'k' . $i;
	pg_assert_same(25, count(pg_tcw_merge_keywords(array(), $many)), 'the 25 used most');
	pg_assert_same(array(), pg_tcw_merge_keywords(array(), array()), 'no keywords');
}

function test_tag_cloud_widget_search_widget_pages()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$designer = (string)file_get_contents($root . 'includes/fn/designer.php');
	pg_assert_contains("pg_sw_widget_pages('search_results')", $designer, 'the editor lists the pages built with the Search Results widget');
	$js = (string)file_get_contents($root . 'assets/js/style_designer.src.js');
	pg_assert_contains('regionData.tag_cloud_widget_pages', $js, 'the Tag Cloud picker offers them');
	$widget = (string)file_get_contents($root . 'includes/fn/widgets_tag_cloud.php');
	pg_assert_contains('pg_tcw_widget_search_page($name)', $widget, 'the widget reads a Search Results widget page');
}

function test_tag_cloud_widget_page_info()
{
	$access = array(10 => 'public', 20 => 'private', 30 => 'registration');
	$info = pg_tcw_page_info(array(
		array('page_name' => 'destek-merkezi', 'page_folder' => '20', 'page_style' => '7'),
		array('page_name' => 'yardim-merkezi', 'page_folder' => '10', 'page_style' => '3'),
		array('page_name' => 'arama', 'page_folder' => '30', 'page_style' => '0'),
		array('page_name' => 'yardim-merkezi', 'page_folder' => '20', 'page_style' => '7'),
		array('page_folder' => '10'),
	), array(3 => 'Cafe', 7 => 'Online Store'), function ($folder) use ($access) {
		return isset($access[$folder]) ? $access[$folder] : 'private';
	});
	pg_assert_same(array('destek-merkezi', 'yardim-merkezi', 'arama'), array_keys($info), 'one entry per name; a row without a name is skipped');
	pg_assert_same(array('style' => 7, 'design' => 'Online Store', 'open' => false), $info['destek-merkezi'], 'a draft of another design');
	pg_assert_same(array('style' => 3, 'design' => 'Cafe', 'open' => true), $info['yardim-merkezi'], 'the first row of a name wins');
	pg_assert_same(array('style' => 0, 'design' => '', 'open' => true), $info['arama'], 'a registration folder is open to visitors');

	$js = (string)file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
	pg_assert_contains('cfg.search_page_name = _sdTagCloudDefaultPage();', $js, 'a new widget takes an open page of this design, never simply the first');
}

// A page in the Drafts folder or the recycle bin keeps its keyword rows: the
// condition leaves them out of a tag cloud of pages and keeps product rows.
function test_tag_cloud_hidden_page_condition()
{
	pg_assert_same('', pg_tcw_hidden_page_sql(array()));
	pg_assert_same('', pg_tcw_hidden_page_sql(array(0, '0')));
	pg_assert_same(" AND NOT (tag_cloud_keywords.item_type = 'page' AND tag_cloud_keywords.item_id IN (SELECT page_id FROM page WHERE page_folder IN (12,40)))",
		pg_tcw_hidden_page_sql(array(12, '40', 12, "40'; DROP")));
}

// Every read of page keywords for visitors goes through
// pg_tcw_page_keyword_counts(), which puts the condition in.
function test_tag_cloud_page_reads_leave_out_hidden_pages()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$widget = (string)file_get_contents($root . 'includes/fn/widgets_tag_cloud.php');
	pg_assert_same(1, substr_count($widget, 'pg_tcw_hidden_page_sql(pg_page_off_site_folder_ids())'), 'one read of page keywords');
	pg_assert_contains('return pg_tcw_merge_keywords(pg_tcw_page_keyword_counts(), array());', $widget, 'a classic search results page of pages');
	pg_assert_contains("\$counts = (\$scope !== 'products') ? pg_tcw_page_keyword_counts() : array();", $widget, 'a Search Results widget page');
	$classic = (string)file_get_contents($root . 'get_page_content.php');
	pg_assert_contains('$tag_cloud_keywords = pg_tcw_merge_keywords(pg_tcw_page_keyword_counts(), array());', $classic, 'the classic <tcloud> region reads the same');
}

// A page in a private or membership folder kept its keywords in every
// visitor's cloud, while site search hides the page from that visitor: the
// keyword told what the page is about and its link found nothing. Only the
// folders the visitor may view count, as site search decides.
function test_tag_cloud_page_keywords_follow_view_access()
{
	$rows = array(
		array('keyword' => 'coffee', 'page_folder' => '10', 'count' => '2'),
		array('keyword' => 'salary', 'page_folder' => '20', 'count' => '3'),
		array('keyword' => 'Coffee', 'page_folder' => '30', 'count' => '1'),
		array('keyword' => 'coffee', 'page_folder' => '20', 'count' => '4'),
		array('keyword' => '', 'page_folder' => '10', 'count' => '1'),
		array('page_folder' => '10'),
	);
	$open = array(10 => true, 20 => false, 30 => true);
	$asked = array();
	$counts = pg_tcw_visible_page_counts($rows, function ($folder) use ($open, &$asked) {
		$asked[] = $folder;
		return !empty($open[$folder]);
	});
	pg_assert_same(array('coffee' => 2, 'Coffee' => 1), $counts, 'the private folder left out');
	pg_assert_same(array(10, 20, 30), $asked, 'each folder asked once');
	pg_assert_same(array(array('keyword' => 'coffee', 'count' => 3)), pg_tcw_merge_keywords($counts, array()), 'case folded into one');
	pg_assert_same(array(), pg_tcw_visible_page_counts(null, function () { return true; }), 'nothing read');
}

// A keyword holding "^^" (written on a page or a product) is shown twice in
// a row (name and keyword) and in each of the starter's five links: two such
// runs paired up as one ^^token^^ and the sweep cut the markup between them.
// Every caret is written as &#94;, as the comments widget does.
function test_tag_cloud_row_tokens_carets()
{
	$out = pg_tcw_escape_tokens(array('__tag_name' => 'C^^2 <b>', '__tag_url' => '/s?query=C%5E%5E2'));
	pg_assert_same('C&#94;&#94;2 &lt;b&gt;', $out['__tag_name'], 'escaped, carets as entities');
	pg_assert_same('/s?query=C%5E%5E2', $out['__tag_url']);
	$html = '<a href="^^__tag_url^^">^^__tag_name^^</a><span>^^__tag_name^^</span>';
	$filled = pg_sw_sweep_tokens(_pg_sw_fill_tokens($html, $out));
	pg_assert_same('<a href="/s?query=C%5E%5E2">C&#94;&#94;2 &lt;b&gt;</a><span>C&#94;&#94;2 &lt;b&gt;</span>', $filled, 'the sweep leaves the row whole');
	$widget = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_tag_cloud.php');
	pg_assert_same(3, substr_count($widget, 'pg_tcw_escape_tokens('), 'defined, then used for the rows and the static tokens');
}

// A search results page moved into the Drafts folder or the recycle bin is
// not on the site: the cloud naming it drew links visitors could not open.
// Both lookups (a classic page, a page with the Search Results widget) now
// leave such a page out, and the cloud draws no_tags.
function test_tag_cloud_search_page_on_site()
{
	pg_assert_same('', pg_tcw_on_site_page_sql(array()));
	pg_assert_same('', pg_tcw_on_site_page_sql(array(0, '0')));
	pg_assert_same(' AND page.page_folder NOT IN (12,40)', pg_tcw_on_site_page_sql(array(12, '40', 12, "40'; DROP")));
	$widget = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_tag_cloud.php');
	pg_assert_same(2, substr_count($widget, 'pg_tcw_on_site_page_sql(pg_page_off_site_folder_ids())'), 'both lookups');
	// The classic <tcloud> region: the blank-name fallback and the lookup by name.
	$page = (string)file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$start = strpos($page, "preg_match_all('/<tcloud>");
	$block = (string)substr($page, (int)$start, (int)strpos($page, "preg_replace('/<tcloud>", (int)$start) - (int)$start);
	pg_assert_same(2, substr_count($block, 'pg_tcw_on_site_page_sql(pg_page_off_site_folder_ids())'), 'classic region: both lookups');
}
