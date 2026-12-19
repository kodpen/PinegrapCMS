<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults of records in the visitor page lists
 * (includes/fn/visitor_records.php): the page drawing records leaves a
 * ranked list only while one of its records is among the rows shown, not
 * while one waits in the spare rows read below the cut.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/visitor_records.php');

function test_visitor_records_hunt_drawing_page_stays_when_its_record_is_below_the_cut()
{
	// The blog page leads today; one of its posts is only in the spare rows.
	$rows = array(
		array('page_id' => 4, 'item_type' => '', 'item_id' => 0, 'views' => 100),
		array('page_id' => 2, 'item_type' => '', 'item_id' => 0, 'views' => 50),
		array('page_id' => 9, 'item_type' => '', 'item_id' => 0, 'views' => 20),
		array('page_id' => 4, 'item_type' => 'form', 'item_id' => 31, 'views' => 2),
	);

	pg_assert_same(array(100), array_column(pg_visitor_record_drop_drawing($rows, array(), 1), 'views'), 'the most visited today is the blog page, not the page after it');
	pg_assert_same(array(100, 50, 20), array_column(pg_visitor_record_drop_drawing($rows, array(), 3), 'views'), 'three rows asked, the post is fourth: nothing left out');
	pg_assert_same(array(50, 20, 2), array_column(pg_visitor_record_drop_drawing($rows, array(), 4), 'views'), 'the post is shown: its drawing page leaves and the list stays one short of four rows read');
}

function test_visitor_records_hunt_drawing_page_left_out_brings_the_next_row_in()
{
	$rows = array(
		array('page_id' => 4, 'item_type' => 'form', 'item_id' => 31, 'views' => 90),
		array('page_id' => 4, 'item_type' => '', 'item_id' => 0, 'views' => 80),
		array('page_id' => 2, 'item_type' => '', 'item_id' => 0, 'views' => 50),
		array('page_id' => 7, 'item_type' => 'form', 'item_id' => 40, 'views' => 30),
		array('page_id' => 7, 'item_type' => '', 'item_id' => 0, 'views' => 25),
		array('page_id' => 3, 'item_type' => '', 'item_id' => 0, 'views' => 10),
	);

	// Page 4 leaves for its post; post 40 comes into the three rows, so its
	// page 7 leaves too, though it is below the cut.
	pg_assert_same(array(90, 50, 30), array_column(pg_visitor_record_drop_drawing($rows, array(), 3), 'views'));
	// Two rows: post 40 stays below the cut and page 7 is not shown anyway.
	pg_assert_same(array(90, 50), array_column(pg_visitor_record_drop_drawing($rows, array(), 2), 'views'));
	// The home page keeps its row while its post is shown.
	pg_assert_same(array(90, 80), array_column(pg_visitor_record_drop_drawing($rows, array(4), 2), 'views'));
}
