<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page copy (duplicate_page() in duplicate_page_f.php): a page
 * in the Recycle Bin is refused, and the copy keeps each item's own "allow new
 * comments" switch and the comment counters of the form records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');

function duplicate_page_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');
}

// A page in the bin or a folder below it is refused: its copy landed in the
// bin with no bin record, and duplicate_page.php reached it by its id.
function test_duplicate_page_refuses_a_binned_page()
{
	$bin = array(40, 41, 42);

	pg_assert_true(pg_duplicate_page_binned(40, $bin), 'a page in the bin');
	pg_assert_true(pg_duplicate_page_binned('42', $bin), 'a page in a folder inside the bin');
	pg_assert_false(pg_duplicate_page_binned(7, $bin), 'an ordinary folder');
	pg_assert_false(pg_duplicate_page_binned(7, array()), 'no bin yet');

	$copy = duplicate_page_test_source();
	$check = strpos($copy, 'pg_duplicate_page_binned($row[\'page_folder\'], pg_recycle_bin_folder_ids())');
	$insert = strpos($copy, 'INSERT INTO page (');

	pg_assert_true(($check !== false) && ($insert !== false) && ($check < $insert), 'the copy refuses before the page row is written');
	pg_assert_contains('pg_recycle_binned_message($row[\'page_name\'], $row[\'page_id\'])', $copy, 'named as the operator knows it');
}

// The copy keeps an item's own switch: a product whose new comments were
// closed on the original took comments again on the copy.
function test_duplicate_page_copies_item_comment_switches()
{
	$copy = duplicate_page_test_source();

	pg_assert_contains('INSERT INTO allow_new_comments_for_items (page_id, item_id, item_type, allow_new_comments)', $copy, 'the rows are copied');
	pg_assert_contains('FROM allow_new_comments_for_items', $copy, 'read from the original');
}

// The records the copied comments are about, each once; only form records
// have counters.
function test_duplicate_page_comment_records()
{
	$comments = array(
		array('item_type' => 'submitted_form', 'item_id' => '5'),
		array('item_type' => 'submitted_form', 'item_id' => '5'),
		array('item_type' => 'submitted_form', 'item_id' => '9'),
		array('item_type' => 'product', 'item_id' => '3'),
		array('item_type' => '', 'item_id' => '0'),
		array('item_type' => 'submitted_form', 'item_id' => '0'),
		'not a row',
	);

	pg_assert_same(array(5, 9), pg_duplicate_page_comment_records($comments), 'form records once each');
	pg_assert_same(array(), pg_duplicate_page_comment_records(null), 'no comments');

	pg_assert_contains("pg_comment_refresh_record_info(\$new_page['id'], 'submitted_form', \$record_id)", duplicate_page_test_source(), 'the copy\'s counters are rebuilt');
}

// A release bundle filled over the API copies the live page with no panel
// session: the copy asked for one and answered a redirect to the sign-in.
function test_duplicate_page_named_person()
{
	pg_assert_same(array('id' => 7, 'role' => 0), pg_duplicate_page_person(array('id' => '7', 'role' => '0', 'username' => 'ann')), 'an administrator');
	pg_assert_same(array('id' => 7, 'role' => 1), pg_duplicate_page_person(array('id' => 7, 'role' => 1)), 'a designer');
	pg_assert_same(null, pg_duplicate_page_person(array('id' => 7, 'role' => 2)), 'a manager is asked in the panel');
	pg_assert_same(null, pg_duplicate_page_person(array('id' => 7, 'role' => 3)), 'a user is asked in the panel');
	pg_assert_same(null, pg_duplicate_page_person(array('id' => 7)), 'no role');
	pg_assert_same(null, pg_duplicate_page_person(array('id' => 0, 'role' => 0)), 'nobody');
	pg_assert_same(null, pg_duplicate_page_person(null), 'no person named');

	$bundles = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_bundles.php');

	pg_assert_contains("'write_back' => true, 'person' => \$user)", $bundles, 'the bundle names the person it checked');
}
