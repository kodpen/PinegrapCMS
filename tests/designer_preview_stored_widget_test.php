<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the editor's Preview takes from a request's widget rows:
 * a full designer's tree and settings, from anyone else only the case and
 * record, the tree and settings then read from the stored widget.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function designer_preview_stored_widget_test_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

// A full designer previews the tree and settings the editor holds.
function test_preview_request_widget_keeps_a_designers_row()
{
	$row = array('id' => 4, 'tree_json' => '{"type":"root"}', 'system_region_config' => '{"regionType":"form_list_view"}', 'case' => 'empty', 'record' => 9);

	pg_assert_same($row, pg_designer_preview_request_widget($row, true));
}

// Anyone else names the widget, the case and the record only.
function test_preview_request_widget_keeps_only_case_and_record_otherwise()
{
	$row = array('id' => 4, 'tree_json' => '{"type":"root"}', 'system_region_config' => '{"regionType":"form_list_view"}', 'case' => 'empty', 'record' => 9);

	pg_assert_same(array('id' => 4, 'case' => 'empty', 'record' => 9), pg_designer_preview_request_widget($row, false));
	pg_assert_same(array('id' => 2), pg_designer_preview_request_widget(array('id' => 2, 'tree_json' => 'x'), false));
	pg_assert_same(array(), pg_designer_preview_request_widget('not a widget', false));
	pg_assert_same(array(), pg_designer_preview_request_widget('not a widget', true));
}

// With only the case and record left, the rows fall back to the stored
// tree and settings (an empty tree_json and a null cfg).
function test_preview_rows_of_a_narrowed_widget_read_the_stored_one()
{
	$rows = pg_designer_preview_override_rows(array(
		pg_designer_preview_request_widget(array('id' => 7, 'tree_json' => '{"type":"root"}', 'system_region_config' => '{"regionType":"form_item_view"}', 'case' => 'one', 'record' => 3), false),
	));

	pg_assert_same(array('tree_json' => '', 'cfg' => null, 'case' => 'one', 'record' => 3), $rows[7]);
}

// Each Preview endpoint open to a content-level operator narrows the rows
// it takes from the request by the caller's level.
function test_preview_endpoints_narrow_the_request_widgets()
{
	$src = designer_preview_stored_widget_test_source('includes/panel/designer.php');
	foreach (array('widget_ghosts', 'preview_widgets', 'preview_widgets_batch', 'preview_records', 'preview_record_open') as $sub) {
		$start = strpos($src, "case '" . $sub . "':");
		pg_assert_true($start !== false, $sub . ' is found');
		$end = strpos($src, 'break;', $start);
		$body = substr($src, $start, $end - $start);
		pg_assert_true(strpos($body, 'pg_designer_preview_request_widget') !== false, $sub . ' narrows the request widgets');
		pg_assert_true(strpos($body, 'pg_designer_is_full($user)') !== false, $sub . ' asks the caller\'s level');
	}
}

// The canvas's real records draw the stored tree when the request names
// the widget only.
function test_widget_ghosts_fall_back_to_the_stored_tree()
{
	$src = designer_preview_stored_widget_test_source('includes/fn/designer.php');
	$start = strpos($src, 'function pg_designer_widget_ghosts(');
	pg_assert_true($start !== false, 'the ghosts function is found');
	$body = substr($src, $start, 1200);
	pg_assert_true(strpos($body, 'SELECT tree_json FROM shared_components') !== false, 'the stored tree is read');
}

// The Prototype view's pictures ask for several pages' widgets in one
// request: each entry keeps its page, its widget rows and its comment
// settings, at most twelve entries; anything else is read as nothing.
function test_preview_batch_reads_each_page_of_the_request()
{
	$batch = pg_designer_preview_batch(array(
		array('page_id' => '7', 'widgets' => array(array('id' => 4)), 'comment_settings' => array('pg_comments' => 1)),
		array('page_id' => 0, 'widgets' => 'x'),
		'not an entry',
		array(),
	));

	pg_assert_same(array(
		array('page_id' => 7, 'widgets' => array(array('id' => 4)), 'comment_settings' => array('pg_comments' => 1)),
		array('page_id' => 0, 'widgets' => array(), 'comment_settings' => null),
		array('page_id' => 0, 'widgets' => array(), 'comment_settings' => null),
		array('page_id' => 0, 'widgets' => array(), 'comment_settings' => null),
	), $batch, 'each place kept, so each picture finds its answer by its place');
	pg_assert_same(array(), pg_designer_preview_batch('x'), 'no batch');
	pg_assert_same(12, count(pg_designer_preview_batch(array_fill(0, 30, array('page_id' => 1)))), 'at most twelve pages a request');

	$actions = pg_page_cache_panel_sub_actions();
	pg_assert_true(in_array('preview_widgets_batch', $actions['designer']['clean'], true), 'the batch leaves stored pages alone');
}
