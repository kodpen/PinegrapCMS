<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a page keeps outside its own row and its copy takes along
 * (includes/fn/page_copy_parts.php): the name of a copied form, the lists of
 * each page type, and that both Duplicate Page and the copy of a design with
 * its pages use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_copy_parts.php');

function page_copy_parts_test_taken($names)
{
	return function ($name) use ($names) {
		return in_array($name, $names, true);
	};
}

function test_page_copy_form_name_goes_on_with_the_number()
{
	pg_assert_same('İletişim[1]', pg_page_copy_form_name('İletişim', page_copy_parts_test_taken(array('İletişim'))), 'first copy');
	pg_assert_same('İletişim[3]', pg_page_copy_form_name('İletişim', page_copy_parts_test_taken(array('İletişim[1]', 'İletişim[2]'))), 'taken numbers are passed');
	pg_assert_same('İletişim[2]', pg_page_copy_form_name('İletişim[1]', page_copy_parts_test_taken(array('İletişim[1]'))), 'the copy of a copy');
}

// The column holds 100 characters: a name cut after its number would be the
// original's own name.
function test_page_copy_form_name_fits_the_column()
{
	$long = str_repeat('ş', 100);
	$name = pg_page_copy_form_name($long, page_copy_parts_test_taken(array($long)));

	pg_assert_same(100, mb_strlen($name, 'UTF-8'), 'length');
	pg_assert_same(str_repeat('ş', 97) . '[1]', $name, 'the number is kept');
}

function test_page_copy_lists_of_each_page_type()
{
	pg_assert_same(array('form_list_view_filters', 'form_list_view_browse_fields'), array_keys(pg_page_copy_list_tables('form list view')));
	pg_assert_same(array('form_view_directories_form_list_views_xref' => 'form_view_directory_page_id'), pg_page_copy_list_tables('form view directory'));
	pg_assert_same(array('calendar_views_calendars_xref' => 'page_id'), pg_page_copy_list_tables('calendar view'));
	pg_assert_same(array('calendar_event_views_calendars_xref' => 'page_id'), pg_page_copy_list_tables('calendar event view'));
	pg_assert_same(array(), pg_page_copy_list_tables('standard'));

	// Every table and column exists in a new site.
	$baseline = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	foreach (array('form list view', 'form view directory', 'calendar view', 'calendar event view') as $type) {
		foreach (pg_page_copy_list_tables($type) as $table => $column) {
			pg_assert_same(1, preg_match('/CREATE TABLE `' . $table . '` \([^;]*`' . $column . '`/', $baseline), $table . '.' . $column);
		}
	}
}

// A copied design's page had no form row of its own, so what was sent from
// it found no form; its page type settings and region texts were lost too.
function test_page_copy_parts_go_with_a_page_and_with_a_design()
{
	foreach (array('duplicate_page_f.php', 'duplicate_style.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		foreach (array('pg_page_copy_designed_form(', 'pg_page_copy_region_texts(', 'pg_page_copy_type_settings(', 'update_tag_cloud_keywords_for_page(') as $call) {
			pg_assert_contains($call, $source, $file);
		}

		pg_assert_true(strpos($source, 'pg_page_copy_designed_form(') < strpos($source, 'pg_page_copy_type_settings('), $file . ': a designed form writes its fields first');
	}
}

// Pages copied together (a folder, a paste, a design) lead to one another,
// not to the originals: a copied form's confirmation page and the list of its
// records are the copies.
function test_page_copy_links_follow_the_pages_copied_together()
{
	$map = array(290 => 1084, 289 => 1083);
	$row = array('page_id' => '1083', 'custom_form_page_id' => '290', 'form_item_view_page_id' => '354');

	pg_assert_same(array('custom_form_page_id' => 1084), pg_page_copy_moved_links($row, array('custom_form_page_id', 'form_item_view_page_id', 'no_such_column'), $map), 'a page left behind is still named');
	pg_assert_same(array(), pg_page_copy_moved_links($row, array('custom_form_page_id'), array()), 'nothing copied beside it');
	pg_assert_same(array(), pg_page_copy_moved_links(array('custom_form_page_id' => '0'), array('custom_form_page_id'), array(0 => 5)), 'no page chosen');
}

function test_page_copy_links_know_the_settings_that_name_a_page_or_a_folder()
{
	$pages = pg_page_copy_link_columns('page');

	pg_assert_true(in_array('confirmation_page_id', $pages['custom_form_pages'], true), 'confirmation page');
	pg_assert_true(in_array('custom_form_page_id', $pages['form_list_view_pages'], true), 'a list\'s form');
	pg_assert_true(in_array('calendar_event_view_page_id', $pages['calendar_view_pages'], true), 'a calendar\'s event page');
	pg_assert_false(in_array('page_id', $pages['custom_form_pages'], true), 'the row\'s own page is no link');

	$folders = pg_page_copy_link_columns('folder');

	pg_assert_same(array('private_folder_id'), $folders['custom_form_pages'], 'the folder a form opens');
	pg_assert_same(array('upload_folder_id'), $folders['form_fields'], 'the folder an answer\'s file goes to');

	$fields = pg_page_copy_link_columns('field');

	pg_assert_true(in_array('order_by_1_form_field_id', $fields['form_list_view_pages'], true), 'a list\'s order');
	pg_assert_same(array('form_field_id'), $fields['form_list_view_filters'], 'a list\'s filter');
}

// A visual design page keeps a link by page id in its tree and, drawn, in
// data-pg-page-link. An empty object stays one, or the editor reads a list.
function test_page_copy_links_in_a_designed_page()
{
	$map = array(12 => 40, 1 => 7);
	$tree = '{"props":{"_attrs":[],"empty":{},"text":"page_id 12","_bindParams":{"href":{"page_id":12,"params":[]}}},"children":[{"props":{"_bindParams":{"href":{"page_id":"1"}}}},{"props":{"_bindParams":{"href":{"page_id":13}}}}]}';

	pg_assert_same('{"props":{"_attrs":[],"empty":{},"text":"page_id 12","_bindParams":{"href":{"page_id":40,"params":[]}}},"children":[{"props":{"_bindParams":{"href":{"page_id":7}}}},{"props":{"_bindParams":{"href":{"page_id":13}}}}]}', pg_page_copy_tree_links($tree, $map));
	pg_assert_same('not json', pg_page_copy_tree_links('not json', $map), 'an unreadable tree stays');
	pg_assert_same('{"a": 1}', pg_page_copy_tree_links('{"a": 1}', $map), 'a tree with no such link is not written again');

	pg_assert_same('<a data-pg-page-link="40">12</a><a data-pg-page-link="121">', pg_page_copy_code_links('<a data-pg-page-link="12">12</a><a data-pg-page-link="121">', $map));
}

function test_page_copy_links_are_moved_by_every_copy_of_several_pages()
{
	foreach (array('duplicate_folder_f.php', 'includes/explorer/handle_files.php', 'duplicate_style.php') as $file) {
		pg_assert_contains('pg_page_copy_relink(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
