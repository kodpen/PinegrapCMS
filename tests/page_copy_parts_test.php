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
