<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for records in the visitor page lists
 * (includes/fn/visitor_records.php): the title as the record page prints
 * it, the record's address, the merged order with the drawing page left
 * out, the label of a deleted record, the record of an address key, and the
 * record row in the content and pages tables.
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

if (!defined('PG_VISITORS_SCREEN')) {
	define('PG_VISITORS_SCREEN', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/pages.php');

function test_visitor_record_title_joins_the_title_fields()
{
	pg_assert_same('Yaz notları 2026', pg_visitor_record_title(array(
		array('data' => ' Yaz  notları ', 'type' => 'text box'),
		array('data' => '', 'type' => 'text box'),
		array('data' => '2026', 'type' => 'text box'),
	)), 'values in field order, blanks skipped, spaces folded');
	pg_assert_same('Rich title', pg_visitor_record_title(array(array('data' => '<p><span>Rich</span> title</p>', 'type' => 'html'))), 'rich text as plain text');
	pg_assert_same('', pg_visitor_record_title(array()), 'no title field');
}

function test_visitor_record_address_and_url()
{
	pg_assert_true(pg_visitor_record_is_address('blog/my-post'), 'a path under a page');
	pg_assert_true(pg_visitor_record_is_address('blog-post?r=ab12'), 'a reference code');
	pg_assert_true(pg_visitor_record_is_address('?r=ab12'), 'a record on the home page');
	pg_assert_false(pg_visitor_record_is_address('about-us'), 'a page name');
	pg_assert_false(pg_visitor_record_is_address(''), 'the home page');

	pg_assert_same('https://x.test/blog/yaz-notlar%C4%B1', pg_visitor_record_address_url('https://x.test/', '/blog/yaz-notları'));
	pg_assert_same('https://x.test/blog-post?r=AB12', pg_visitor_record_address_url('https://x.test/', 'blog-post?r=ab12', 'AB12'), 'the stored code replaces the key\'s lower-cased one');
	pg_assert_same('https://x.test/blog-post?r=ab12', pg_visitor_record_address_url('https://x.test/', 'blog-post?r=ab12'), 'a deleted record keeps its address');
	pg_assert_same('https://x.test/?r=AB12', pg_visitor_record_address_url('https://x.test/', '?r=ab12', 'AB12'), 'at the root');
}

function test_visitor_record_merged_order_leaves_out_the_drawing_page()
{
	// Rank order as the merged read gives it: pages and records by views.
	$rows = array(
		array('page_id' => 4, 'item_type' => 'form', 'item_id' => 31, 'views' => 90),
		array('page_id' => 2, 'item_type' => '', 'item_id' => 0, 'views' => 70),
		array('page_id' => 4, 'item_type' => '', 'item_id' => 0, 'views' => 60),
		array('page_id' => 4, 'item_type' => 'form', 'item_id' => 32, 'views' => 40),
		array('page_id' => 9, 'item_type' => '', 'item_id' => 0, 'views' => 30),
		array('page_id' => 1, 'item_type' => '', 'item_id' => 0, 'views' => 20),
		array('page_id' => 1, 'item_type' => 'form', 'item_id' => 50, 'views' => 10),
	);

	$kept = pg_visitor_record_drop_drawing($rows, array(1));

	pg_assert_same(array(90, 70, 40, 30, 20, 10), array_column($kept, 'views'), 'records rank among the pages; the drawing page 4 is left out');
	pg_assert_same(array('form', '', 'form', '', '', 'form'), array_column($kept, 'item_type'));
	pg_assert_same(3, count(array_filter($kept, function ($row) {
		return $row['item_type'] === '';
	})), 'the home page drawing records keeps its row');

	pg_assert_same(array(70, 30), array_column(pg_visitor_record_drop_drawing(array(
		array('page_id' => 2, 'item_type' => '', 'item_id' => 0, 'views' => 70),
		array('page_id' => 9, 'item_type' => '', 'item_id' => 0, 'views' => 30),
	), array()), 'views'), 'no record listed, no page left out');
}

function test_visitor_record_apply_names_records_and_deleted_ones()
{
	$rows = array(
		array('page_id' => 4, 'page_name' => '/blog/yaz-notlari', 'item_type' => 'form', 'item_id' => 31, 'label' => 'yaz-notlari', 'url' => 'https://x.test/blog/yaz-notlari'),
		array('page_id' => 4, 'page_name' => 'blog-post?r=ab12', 'item_type' => 'form', 'item_id' => 32, 'label' => 'blog-post?r=ab12', 'url' => 'https://x.test/blog-post%3Fr%3Dab12'),
		array('page_id' => 2, 'page_name' => 'about', 'item_type' => '', 'item_id' => 0, 'label' => 'about', 'url' => 'https://x.test/about'),
		array('page_id' => 4, 'page_name' => '/blog/untitled', 'item_type' => 'form', 'item_id' => 33, 'label' => 'untitled', 'url' => 'https://x.test/blog/untitled'),
	);
	$records = array(
		31 => array('title' => 'Yaz notları', 'form_name' => 'Blog', 'reference_code' => 'QW34'),
		33 => array('title' => '', 'form_name' => 'Blog', 'reference_code' => 'ER56'),
	);

	$out = pg_visitor_record_apply($rows, $records, 'https://x.test/');

	pg_assert_same('Yaz notları', $out[0]['label'], 'a record by its title');
	pg_assert_same('Blog', $out[0]['form_name'], 'its form for the second line');
	pg_assert_same(31, $out[0]['record_id']);
	pg_assert_same('https://x.test/blog/yaz-notlari', $out[0]['url'], 'linked to its own address');

	pg_assert_same('/blog-post?r=ab12', $out[1]['label'], 'a deleted record shows its address');
	pg_assert_same('https://x.test/blog-post?r=ab12', $out[1]['url'], 'the address keeps its code as the query');
	pg_assert_same(null, $out[1]['title']);
	pg_assert_same('', $out[1]['form_name']);
	pg_assert_same(32, $out[1]['record_id']);

	pg_assert_same('about', $out[2]['label'], 'a page keeps its label');
	pg_assert_same(null, $out[2]['record_id']);

	pg_assert_same('untitled', $out[3]['label'], 'an untitled record keeps its address name');
}

function test_visitor_record_key_map_keeps_one_record_per_address()
{
	$map = pg_visitor_record_key_map(array(
		array('page_name' => '/blog/yaz-notlari', 'item_type' => 'form', 'item_id' => '31'),
		array('page_name' => 'blog-post?r=AB12', 'item_type' => 'form', 'item_id' => '32'),
		// Before records landed on their own address, a classic record
		// view was counted on its drawing page: no address, no record.
		array('page_name' => 'blog-post', 'item_type' => 'form', 'item_id' => '40'),
		array('page_name' => 'shop/shoes', 'item_type' => 'product', 'item_id' => '7'),
		array('page_name' => 'news/same', 'item_type' => 'form', 'item_id' => '51'),
		array('page_name' => 'news/same', 'item_type' => 'form', 'item_id' => '52'),
	), array());

	pg_assert_same(array('blog/yaz-notlari' => 31, 'blog-post?r=ab12' => 32), $map, 'an address naming two records names none');
}

function test_visitor_pages_with_records_adds_the_fields()
{
	$rows = pg_visitor_pages_with_records(array(
		'blog/yaz-notlari' => array('key' => 'blog/yaz-notlari'),
		'about'            => array('key' => 'about'),
	), array(
		'blog/yaz-notlari' => array('record_id' => 31, 'title' => 'Yaz notları', 'form_name' => 'Blog', 'reference_code' => 'QW34'),
	));

	pg_assert_same(31, $rows['blog/yaz-notlari']['record_id']);
	pg_assert_same('Yaz notları', $rows['blog/yaz-notlari']['title']);
	pg_assert_same(null, $rows['about']['record_id']);
	pg_assert_same(null, $rows['about']['title']);
	pg_assert_same('', $rows['about']['form_name']);
}

function test_visitor_record_rows_in_the_tables()
{
	$html = pg_visitors_content_table('Pages', array(
		array('label' => 'Yaz <notları>', 'note' => 'Blog & haber', 'url' => 'https://x.test/blog/yaz', 'views' => 5, 'before' => null),
	), false);

	pg_assert_contains('Yaz &lt;notları&gt;', $html, 'the title escaped');
	pg_assert_contains('<span class="pg-visitors-cell-note text-break">Blog &amp; haber</span>', $html, 'the form on the quieter line');

	$html = pg_visitors_pages_table(array(
		'blog-post?r=ab12' => array('key' => 'blog-post?r=ab12', 'clicks' => null, 'impressions' => null, 'ctr' => null, 'position' => null,
			'visits' => 3, 'page_views' => 4, 'forms' => 0, 'orders' => 0, 'score' => null, 'page_id' => 0,
			'record_id' => 32, 'title' => 'Kış notları', 'form_name' => 'Blog', 'reference_code' => 'AB12'),
		'news/gone' => array('key' => 'news/gone', 'clicks' => null, 'impressions' => null, 'ctr' => null, 'position' => null,
			'visits' => 1, 'page_views' => 1, 'forms' => 0, 'orders' => 0, 'score' => null, 'page_id' => 0,
			'record_id' => null, 'title' => null, 'form_name' => '', 'reference_code' => ''),
	), false, false, 'https://x.test/');

	pg_assert_contains('href="https://x.test/blog-post?r=AB12"', $html, 'linked to the record with its code');
	pg_assert_contains('>Kış notları</a><span class="pg-visitors-cell-note text-break">Blog</span>', $html, 'title and form');
	pg_assert_contains('>/news/gone</a>', $html, 'a deleted record by its address');
}

// The dashboard's and the API's read groups by recorded name too, and each
// hourly bucket keeps the name of its first view: one record comes as
// several rows (its drawing page's name before the landing change, its
// pretty address, its ?r= address). They are one row, its views added up,
// named by the record's own address with the most views, ranked again.
function test_visitor_record_merge_rows_adds_up_one_record()
{
	$rows = pg_visitor_record_merge_rows(array(
		array('page_id' => 2, 'page_name' => 'about', 'item_type' => '', 'item_id' => 0, 'views' => 50, 'label' => 'About'),
		array('page_id' => 4, 'page_name' => 'blog/my-post', 'item_type' => 'form', 'item_id' => 31, 'views' => 40, 'label' => 'my-post'),
		array('page_id' => 4, 'page_name' => 'blog-post', 'item_type' => 'form', 'item_id' => 31, 'views' => 45, 'label' => 'my-post'),
		array('page_id' => 4, 'page_name' => 'blog-post?r=AB12', 'item_type' => 'form', 'item_id' => 31, 'views' => 5, 'label' => 'my-post'),
		array('page_id' => 4, 'page_name' => 'blog/other', 'item_type' => 'form', 'item_id' => 32, 'views' => 30, 'label' => 'other'),
	));

	pg_assert_same(3, count($rows), 'one row per record');
	pg_assert_same(31, (int) $rows[0]['item_id'], 'the record ranks by its whole views');
	pg_assert_same(90, $rows[0]['views'], 'views added up');
	pg_assert_same('blog/my-post', $rows[0]['page_name'], 'named by its own address with the most views');
	pg_assert_same('about', $rows[1]['page_name'], 'a page keeps its row');
	pg_assert_same(32, (int) $rows[2]['item_id'], 'another record stays apart');
}

// The record rows read to name the landing pages stop at 5000: a big blog
// has more record addresses in a month, and the ones kept must be the most
// viewed, the ones the short landing list shows, not whichever came first.
function test_visitor_record_views_read_keeps_the_most_viewed()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');
	$start = strpos($source, 'function pg_visitor_record_views_read');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('ORDER BY SUM(views) DESC', $body, 'most viewed first before the limit');
}
