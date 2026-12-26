<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields of a form that the site search's index, a list's feed
 * and a list's script carry: those the list's visitors may read
 * (pg_form_list_view_rss_fields(), pg_form_list_view_script_fields()).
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

// A record's values in field order, the first title and the first description
// of them for office use only.
function _form_list_open_rows()
{
	$rows = array();
	foreach (array(
		array('title', 'Office title', '1'), array('title', 'Jane', '0'), array('title', 'Cooper', '0'),
		array('description', 'Office description', '1'), array('description', 'A summary', '0'), array('description', 'A second one', '0'),
		array('', 'Office note', '1'), array('', 'A note', '0'),
	) as $i => $row) {
		$rows[] = array('id' => (string) ($i + 1), 'name' => 'field_' . ($i + 1), 'rss_field' => $row[0], 'data' => $row[1], 'type' => 'standard', 'office_use_only' => $row[2]);
	}
	return $rows;
}

function test_open_fields_of_an_rss_element()
{
	$ids = function ($rss_field, $rows) {
		return array_column(pg_form_list_view_rss_fields($rows, $rss_field), 'id');
	};

	pg_assert_same(array('2', '3'), $ids('title', _form_list_open_rows()), 'every open field, in order');
	pg_assert_same(array('5', '6'), $ids('description', _form_list_open_rows()));
	pg_assert_same(array(), $ids('category', _form_list_open_rows()), 'no field has the element');
	pg_assert_same(array(), $ids('title', array_slice(_form_list_open_rows(), 0, 1)), 'its only field is for office use only');
	pg_assert_same(array(), $ids('title', array()));
}

function test_open_fields_give_the_record_its_feed_text()
{
	pg_assert_same(array('title' => 'Jane Cooper', 'description' => 'A summary'), pg_sw_rss_text_of_rows(_form_list_open_rows()));
	pg_assert_same(array('title' => '', 'description' => ''), pg_sw_rss_text_of_rows(array_slice(_form_list_open_rows(), 0, 1)));

	// Such an item is named after its page.
	pg_assert_same('<title>Our people</title>', pg_sw_feed_title_xml('', false, 'Our people'));
}

function test_open_fields_give_the_record_its_index_text()
{
	pg_assert_same(array('title' => 'Jane Cooper', 'description' => 'A summary'), pg_sw_search_index_record_texts(array(), _form_list_open_rows(), 'P8TDKZMZGV'));

	// The record view names the record by a field for office use only.
	pg_assert_same('Jane Cooper', pg_sw_search_index_record_texts(array('title_field' => 'field_1'), _form_list_open_rows(), 'P8TDKZMZGV')['title']);
	pg_assert_same('A note', pg_sw_search_index_record_texts(array('title_field' => 'field_8'), _form_list_open_rows(), 'P8TDKZMZGV')['title']);
}

// -- the list's script ----------------------------------------------------------

function _form_list_script_dynamic()
{
	$filter = function ($name, $forms) {
		return array('name' => $name, 'count' => count($forms), 'reference_code' => 'P8TDKZMZGV', 'address_name' => 'jane', 'forms' => $forms);
	};
	return array(
		'city' => array('name' => 'city', 'group' => 'custom', 'type' => 'pick list', 'id' => '7', 'sql_name' => 'forms.city', 'html_field_name' => '9_city',
			'filters' => array($filter('Izmir', array('565', '594')), $filter('Bursa', array('570')))),
		'team' => array('name' => 'team', 'group' => 'custom', 'type' => 'pick list', 'id' => '8', 'html_field_name' => '9_team',
			'filters' => array($filter('Sales', array('570', '565')))),
	);
}

function test_script_fields_carry_what_the_script_reads()
{
	pg_assert_same(array(
		array('name' => 'city', 'html_field_name' => '9_city', 'filters' => array(
			array('name' => 'Izmir', 'forms' => array(1, 2)), array('name' => 'Bursa', 'forms' => array(3)))),
		array('name' => 'team', 'html_field_name' => '9_team', 'filters' => array(
			array('name' => 'Sales', 'forms' => array(3, 1)))),
	), pg_form_list_view_script_fields(_form_list_script_dynamic()), 'the same records match, under numbers of the page');
	pg_assert_same(array(), pg_form_list_view_script_fields(array()));
}

function test_script_fields_are_the_keys_the_script_names()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/frontend.src.js');
	$start  = strpos($source, 'function update_dynamic_fields() {');
	$end    = strpos($source, "'_row').fadeOut(", (int) $start);
	pg_assert_true(($start !== false) && ($end > $start), 'the script that reads them is found');
	$code = substr($source, $start, $end - $start);

	$read = function ($variable) use ($code) {
		preg_match_all('/\b' . $variable . '\.([a-z_]+)/', $code, $found);
		$keys = array_values(array_unique($found[1]));
		sort($keys);
		return $keys;
	};
	$written = pg_form_list_view_script_fields(_form_list_script_dynamic());
	$keys    = function ($row) {
		$keys = array_keys($row);
		sort($keys);
		return $keys;
	};

	pg_assert_same($read('field'), $keys($written[0]), 'a field carries the keys the script reads');
	pg_assert_same($read('filter'), $keys($written[0]['filters'][0]), 'and so does a filter');
}

// -- the places that take the text ------------------------------------------------

function test_every_reader_asks_for_the_open_fields()
{
	$source = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};

	$list = $source('get_form_list_view.php');
	pg_assert_same(1, substr_count($list, 'encode_json(pg_form_list_view_script_fields($dynamic_fields))'), 'the script gets the trimmed fields');
	pg_assert_false(strpos($list, 'encode_json($dynamic_fields)'));

	// A query that picks fields by their RSS element reads who a field is for.
	foreach (array('get_page.php', 'update_search_index.php') as $file) {
		$text = $source($file);
		pg_assert_same(0, preg_match("/rss_field\s*=\s*'(?:category|title|description)'/", $text), $file . ' picks the fields through pg_form_list_view_rss_fields()');
		pg_assert_true(strpos($text, 'pg_form_list_view_rss_fields(') !== false, $file);
	}

	$widgets = $source('includes/fn/widgets.php');
	foreach (array('pg_sw_submitted_form_rss_text', 'pg_sw_feed_media_field_ids', 'pg_feed_content_field_id', 'pg_sw_form_feed_parts') as $name) {
		$start = strpos($widgets, "\nfunction " . $name . '(');
		$body  = substr($widgets, $start, strpos($widgets, "\n}", $start) - $start);
		pg_assert_true(strpos($body, 'office_use_only') !== false, $name . '() reads who a field is for');
	}
}

function test_a_field_becoming_office_only_rebuilds_the_index()
{
	pg_assert_true(pg_form_field_leaves_index('0', '1'));
	pg_assert_true(pg_form_field_leaves_index('', '1'));
	pg_assert_false(pg_form_field_leaves_index('1', '1'));
	pg_assert_false(pg_form_field_leaves_index('1', '0'));
	pg_assert_false(pg_form_field_leaves_index('0', ''));

	foreach (array('edit_field.php', 'includes/fn/field_list.php', 'includes/fn/custom_form.php') as $file) {
		$text = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true((strpos($text, 'pg_form_field_leaves_index(') !== false) && (strpos($text, 'pg_search_index_rebuild_soon()') !== false), $file);
	}
}
