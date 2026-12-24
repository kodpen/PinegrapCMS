<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a page keeps outside its own row and its copy takes along
 * (includes/fn/page_copy_parts.php): the name of a copied form, the lists of
 * each page type, that both Duplicate Page and the copy of a design with its
 * pages use it, and the files and the form a live page gets from the draft
 * whose layout visitors see under its address.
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

// A stylesheet limited to the home page loads on its copy too; one of every
// page, or limited to another page, is left alone.
function test_page_copy_file_pages_names_the_copy_beside_the_original()
{
	$json = json_encode(array(
		array('name' => 'site.css', 'content' => 'ş/x'),
		array('name' => 'home.css', 'pages' => array('12')),
		array('name' => 'shop.css', 'pages' => array('13')),
		array('name' => 'all.css', 'pages' => array()),
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$after = json_decode(pg_page_copy_file_pages($json, 12, 31), true);

	pg_assert_same(array('12', '31'), $after[1]['pages'], 'the copy is named');
	pg_assert_same(array('13'), $after[2]['pages'], 'another page\'s file');
	pg_assert_false(isset($after[0]['pages']), 'a file of every page');
	pg_assert_same(array(), $after[3]['pages'], 'an empty list means every page');
	pg_assert_same('ş/x', $after[0]['content'], 'the content is kept');
	pg_assert_same($json, pg_page_copy_file_pages($json, 99, 31), 'nothing to change gives the same text');
	pg_assert_same('body{}', pg_page_copy_file_pages('body{}', 12, 31), 'plain CSS is no list');

	$once = pg_page_copy_file_pages($json, 12, 31);
	pg_assert_same($once, pg_page_copy_file_pages($once, 12, 31), 'a second run changes nothing');
}

function _test_page_copy_field($name, $over = array())
{
	return $over + array('id' => 0, 'name' => $name, 'required' => 1, 'rules' => array());
}

// A form added in the draft: the live page has no field, so it gets them all.
function test_page_copy_form_fields_of_a_page_without_a_form()
{
	$drawn = array(_test_page_copy_field('email', array('id' => 900)), _test_page_copy_field('message'));

	foreach (array(false, true) as $beside) {
		$out = pg_page_copy_form_fields($drawn, array(), $beside);
		pg_assert_same(array('email', 'message'), array_column($out, 'name'));
		pg_assert_same(array(0, 0), array_column($out, 'id'), 'the draft\'s row ids are not the page\'s');
		pg_assert_same(array(1, 1), array_column($out, 'required'), 'required as drawn');
	}

	pg_assert_same(array(), pg_page_copy_form_fields(array(), array(_test_page_copy_field('email', array('id' => 5))), false), 'a design without a form writes nothing');
}

// A page the draft was written onto: a field it draws no more keeps its
// answers and stops refusing the new form's messages.
function test_page_copy_form_fields_of_a_replaced_form()
{
	$own = array(
		_test_page_copy_field('E-mail', array('id' => 5)),
		_test_page_copy_field('company', array('id' => 6, 'rules' => array('required_when' => 1))),
	);
	$out = pg_page_copy_form_fields(array(_test_page_copy_field('e-mail', array('required' => 0)), _test_page_copy_field('topic')), $own, false);

	pg_assert_same(array(5, 0, 6), array_column($out, 'id'), 'the same name keeps its row, no row is left out');
	pg_assert_same(array(0, 1, 0), array_column($out, 'required'), 'as drawn; the undrawn one is not required');
	pg_assert_same(array(), $out[2]['rules'], 'nor by a rule');

	pg_assert_same(array(), pg_page_copy_form_fields(array(_test_page_copy_field('e-mail')), array($own[0]), false), 'the same form is not written again');

	// Taken back: the own form draws its field again, and asks for it again.
	$out = pg_page_copy_form_fields(array(_test_page_copy_field('company')), array(_test_page_copy_field('company', array('id' => 6, 'required' => 0))), false);
	pg_assert_same(array(1), array_column($out, 'required'), 'required again');
}

// While an experiment shows both designs the page's own form stays as it is.
function test_page_copy_form_fields_beside_the_page_own_form()
{
	$own = array(_test_page_copy_field('email', array('id' => 5, 'rules' => array('x' => 1))), _test_page_copy_field('company', array('id' => 6)));
	$out = pg_page_copy_form_fields(array(_test_page_copy_field('email', array('required' => 0)), _test_page_copy_field('topic')), $own, true);

	pg_assert_same(array(5, 0, 6), array_column($out, 'id'));
	pg_assert_same(array(1, 0, 1), array_column($out, 'required'), 'own fields as stored, the new one not required');
	pg_assert_same(array('x' => 1), $out[0]['rules'], 'own rules kept');
}

// Every path that shows a draft's layout under a live page's address.
function test_page_copy_onto_live_is_called_where_a_draft_goes_live()
{
	foreach (array(
		array('/includes/fn/page_bundles.php', 'pg_page_copy_onto_live($draft_id, $live_id, (int) $user[\'id\'])'),
		array('/includes/fn/page_bundles.php', 'pg_page_copy_form_onto($live_id, $live_id, (int) $user[\'id\'])'),
		array('/includes/fn/experiments_sheet.php', 'pg_page_copy_onto_live((int) $variant[\'draft_page_id\'], (int) $live[\'page_id\']'),
		array('/includes/fn/experiments_sheet.php', 'pg_page_copy_form_onto((int) $draft, (int) $experiment[\'page_id\'], (int) $experiment[\'created_user_id\'], true)'),
		array('/duplicate_page_f.php', 'pg_page_copy_design_files($page_id, $new_page[\'id\'])'),
	) as $place) {
		pg_assert_contains($place[1], (string) file_get_contents(PG_FUNCTIONS_DIR . $place[0]), $place[0]);
	}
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
