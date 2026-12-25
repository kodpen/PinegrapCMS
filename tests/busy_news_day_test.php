<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a story that changes through the day: the hourly search index
 * run takes a record that has no row yet (includes/fn/site_search.php), the
 * picker of Send a notification reads records as they stand now
 * (includes/fn/site_push_panel.php), and Edit Submitted Form offers no
 * video the site would drop (includes/forms/submitted_form_form.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');

function _busy_news_day_row($url, $title, $page_id, $page_name)
{
	return array('url' => $url, 'title' => $title, 'description' => '', 'page_id' => $page_id, 'page_name' => $page_name);
}

function test_busy_news_day_index_finds_a_record_without_a_row()
{
	$records = array(
		array('id' => 9, 'reference_code' => 'NEW1', 'url' => 'article?r=NEW1'),
		array('id' => 8, 'reference_code' => 'OLD1', 'url' => 'article?r=OLD1'),
		array('id' => 7, 'reference_code' => 'NAMED', 'url' => 'story/Bridge-Closed'),
	);

	pg_assert_same(array('NEW1' => true), pg_search_index_delta_new($records, array('article?r=OLD1', 'story/bridge-closed')), 'only the one the index does not have');
	pg_assert_same(array(), pg_search_index_delta_new(array(), array('article?r=OLD1')), 'no records');

	pg_assert_contains('pg_search_index_delta_new_targets()', pg_test_function_source('pg_search_index_delta_targets'), 'the hourly run asks for them');

	$lists = pg_test_function_source('pg_search_open_lists');
	pg_assert_contains('pg_sw_search_index_folder_open(', $lists, 'pages of open folders only');
	pg_assert_contains('pg_page_draft_folder_id()', $lists, 'no page in Drafts');
	pg_assert_contains('pg_sw_search_index_eligible(', $lists, 'lists that show everyone the same');
	pg_assert_contains('pg_sw_list_record_filter_clause(', pg_test_function_source('pg_search_open_list_records'), 'held to the filters of the list and the record page');
}

function test_busy_news_day_picker_reads_records_live()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_panel.php');

	$rows = array(
		_busy_news_day_row('article?r=A1', 'The old title', 5, 'article'),
		_busy_news_day_row('article', 'Articles', 5, 'article'),
		_busy_news_day_row('classic?r=B2', 'A classic post', 6, 'classic'),
		_busy_news_day_row('about', 'About', 7, 'about'),
	);

	pg_assert_same(array('article', 'classic?r=B2', 'about'), array_column(pg_site_push_pick_other_rows($rows, array(5 => true)), 'url'),
		'the index speaks for no record that is read from its collection: a corrected title, a story taken back');
	pg_assert_same(4, count(pg_site_push_pick_other_rows($rows, array())), 'a site without such lists keeps every row');
}

function test_busy_news_day_picker_keeps_room_for_pages()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_push_panel.php');

	$records = array_map(function ($n) { return array('title' => 'Record ' . $n); }, range(1, 10));
	$pages = array_map(function ($n) { return array('title' => 'Page ' . $n); }, range(1, 5));

	$both = array_column(pg_site_push_pick_merge($records, $pages), 'title');
	pg_assert_same(10, count($both), 'ten in all');
	pg_assert_same('Record 1', $both[0], 'the newest record first');
	pg_assert_same(array('Page 1', 'Page 2', 'Page 3'), array_slice($both, 7), 'three pages still show');
	pg_assert_same(10, count(pg_site_push_pick_merge($records, array())), 'records alone fill it');
	pg_assert_same(5, count(pg_site_push_pick_merge(array(), $pages)), 'pages alone');
}

function test_busy_news_day_no_media_button_on_a_submission()
{
	pg_assert_same(false, strpos(pg_sanitize_rich_text('<p>a</p><iframe src="https://www.youtube.com/embed/x"></iframe>', 'staff'), 'iframe'), 'a stored player is gone when the screen opens it');

	$editor = pg_test_function_source('get_wysiwyg_editor_code');
	pg_assert_contains("(\$media ? '\"oembed\",' : '')", $editor, 'the media button can be left out');

	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
	pg_assert_contains("get_wysiwyg_editor_code(\$wysiwyg_fields, true, 0, false, '', false)", $form, 'and is, on Edit Submitted Form');
	pg_assert_contains('Video players, embedded pages and pictures from other sites are left out.', $form, 'which says what the site leaves out');
}
