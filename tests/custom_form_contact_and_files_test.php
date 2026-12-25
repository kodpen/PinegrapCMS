<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what custom_form.php leaves outside the submission itself: how
 * long an answer written to the contact may be (pg_cf_contact_width(),
 * pg_cf_answer_length_error()), the last day of the membership it grants, and
 * the folder its uploads and signatures go into when the chosen one is in the
 * Recycle Bin or gone (pg_cf_upload_folder_pick()).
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

function test_custom_form_contact_width_is_the_columns()
{
	$lengths = array('first_name' => 50, 'email_address' => 100, 'business_zip_code' => 10);

	pg_assert_same(50, pg_cf_contact_width(array('type' => 'text box', 'contact_field' => 'first_name'), $lengths));
	pg_assert_same(100, pg_cf_contact_width(array('type' => 'email address', 'contact_field' => 'email_address'), $lengths));
	pg_assert_same(10, pg_cf_contact_width(array('type' => 'text area', 'wysiwyg' => '0', 'contact_field' => 'business_zip_code'), $lengths));
	pg_assert_same(0, pg_cf_contact_width(array('type' => 'text box', 'contact_field' => ''), $lengths), 'not connected');
	pg_assert_same(0, pg_cf_contact_width(array('type' => 'text box', 'contact_field' => 'opt_in_sms'), array('opt_in_sms' => 5)), 'no contacts column');
	pg_assert_same(0, pg_cf_contact_width(array('type' => 'text box', 'contact_field' => 'description'), $lengths), 'a column with no declared length');
	pg_assert_same(0, pg_cf_contact_width(array('type' => 'pick list', 'contact_field' => 'first_name'), $lengths), 'a choice is not the visitor\'s text');
	pg_assert_same(0, pg_cf_contact_width(array('type' => 'text area', 'wysiwyg' => '1', 'contact_field' => 'first_name'), $lengths), 'rich text');
}

function test_custom_form_answer_longer_than_the_contact_column()
{
	$field = array('type' => 'text box', 'label' => 'First Name', 'maxlength' => '0');
	$sentence = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array('First Name', 50)));

	pg_assert_same(null, pg_cf_answer_length_error($field, str_repeat('ş', 50), 50), 'letters, not bytes');
	pg_assert_same($sentence, pg_cf_answer_length_error($field, str_repeat('ş', 51), 50));
	pg_assert_same($sentence, pg_cf_answer_length_error(array('maxlength' => '80') + $field, str_repeat('a', 90), 50), 'the shorter of the two is named');
	pg_assert_same(
		lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array('First Name', 20))),
		pg_cf_answer_length_error(array('maxlength' => '20') + $field, str_repeat('a', 60), 50));
	pg_assert_same(null, pg_cf_answer_length_error($field, str_repeat('a', 500), 0), 'not written to the contact');
	pg_assert_same($sentence, pg_cf_answer_length_error(array('type' => 'text area') + $field, str_repeat('a', 24) . "\r\n" . str_repeat('b', 25), 50), 'the column holds a line break as two characters');
	pg_assert_same(null, pg_cf_answer_length_error($field, array(str_repeat('a', 60)), 50), 'a list of choices');
}

function test_custom_form_box_takes_the_shorter_length()
{
	$lengths = array('first_name' => 50);
	$field = array('type' => 'text box', 'contact_field' => 'first_name', 'maxlength' => '0');

	pg_assert_same(50, pg_cf_box_max_length($field, true, $lengths));
	pg_assert_same(0, pg_cf_box_max_length($field, false, $lengths), 'Connect to Contact off');
	pg_assert_same(20, pg_cf_box_max_length(array('maxlength' => '20') + $field, true, $lengths));
	pg_assert_same(50, pg_cf_box_max_length(array('maxlength' => '80') + $field, true, $lengths));
	pg_assert_same(80, pg_cf_box_max_length(array('maxlength' => '80') + $field, false, $lengths));
}

function test_custom_form_hidden_inputs_are_found_in_the_tree()
{
	$input = function ($name, $type) {
		return array('type' => 'semantic', 'props' => array('tag' => 'input', '_attrs' => array(
			array('name' => 'type', 'value' => $type), array('name' => 'name', 'value' => $name))), 'children' => array());
	};
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'form'), 'children' => array($input('Source', 'hidden'), $input('first_name', 'text')));

	pg_assert_same(array('source' => true), pg_cf_hidden_input_names($tree));
}

// The membership's end is a calendar day, whatever the clock does between.
function test_custom_form_membership_counts_calendar_days()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/form_gives.php');

	pg_assert_true(strpos($source, '$membership_days * 86400') === false, 'no count in seconds');
	pg_assert_true(strpos($source, "date('Y-m-d', pg_calendar_days_later(\$membership_days))") !== false);

	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	pg_assert_same('2026-04-25', date('Y-m-d', pg_calendar_days_later(30, strtotime('2026-03-26 23:30:00'))), 'clocks go forward');
	pg_assert_same('2026-11-19', date('Y-m-d', pg_calendar_days_later(30, strtotime('2026-10-20 00:30:00'))), 'clocks go back');
	date_default_timezone_set($zone);
}

// 1 top (public), 2 bin, 3 private "Clients" under the top, 10 and below: the
// folders under test.
function pg_test_cf_folders($more)
{
	$rows = array(
		1 => array('folder_parent' => 0, 'folder_access_control_type' => 'public'),
		2 => array('folder_parent' => 1, 'folder_access_control_type' => 'private'),
		3 => array('folder_parent' => 1, 'folder_access_control_type' => 'private'),
		4 => array('folder_parent' => 1, 'folder_access_control_type' => 'membership'),
	);

	foreach ($more as $id => $row) {
		$rows[$id] = array('folder_parent' => $row[0], 'folder_access_control_type' => $row[1]);
	}

	return $rows;
}

function test_custom_form_upload_folder_outside_the_bin_is_kept()
{
	pg_assert_same(10, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(1, 'private'))), 10, 2, array()));
	pg_assert_same(10, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(1, ''))), 10, 0, array()), 'a site with no bin');
}

function test_custom_form_upload_folder_in_the_bin_goes_where_it_came_from()
{
	// Private under a private folder, by its own type or by inheriting it.
	pg_assert_same(3, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, 'private'))), 10, 2, array(10 => 3)));
	pg_assert_same(3, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, ''))), 10, 2, array(10 => 3)));
	// A public one goes to its public parent; a registration one may go to
	// a stricter membership parent.
	pg_assert_same(1, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, 'public'))), 10, 2, array(10 => 1)));
	pg_assert_same(4, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, 'registration'))), 10, 2, array(10 => 4)));
	// Below a binned folder, and out of a folder binned later itself.
	pg_assert_same(3, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, ''), 11 => array(10, ''))), 11, 2, array(10 => 3)));
	pg_assert_same(3, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, ''), 11 => array(2, ''))), 11, 2, array(11 => 10, 10 => 3)));
}

function test_custom_form_upload_folder_is_never_more_open()
{
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, 'private'))), 10, 2, array(10 => 1)), 'private, out of a public folder');
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, 'private'), 11 => array(10, ''))), 11, 2, array(10 => 4)), 'private by its binned parent, out of a membership folder');
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, ''))), 10, 2, array()), 'no record of where it came from');
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, ''))), 10, 2, array(10 => 77)), 'its parent is gone');
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array()), 77, 2, array()), 'the folder itself is gone');
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array()), 2, 2, array()), 'the bin itself');
	pg_assert_same(0, pg_cf_upload_folder_pick(pg_test_cf_folders(array(10 => array(2, ''), 11 => array(2, ''))), 11, 2, array(11 => 10, 10 => 11)), 'records in a circle');
}

// Every place that files what a form received asks for the folder first.
function test_custom_form_uploads_and_signatures_ask_for_the_folder()
{
	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php');
	$signature = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signature.php');

	pg_assert_same(2, substr_count($form, 'pg_cf_upload_folder('), 'the field\'s folder and the chosen option\'s');
	pg_assert_same(1, substr_count($signature, 'pg_cf_upload_folder('));

	foreach (array('includes/fn/product_form_uploads.php' => 2, 'includes/forms/submitted_form_form.php' => 1, 'includes/fn/application_jurors.php' => 1) as $file => $writes) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($writes, substr_count($source, 'INSERT INTO files') + substr_count($source, 'pg_file_record_new('), $file . ': places that file an upload');
		pg_assert_same($writes, preg_match_all('/\((?:string|int)\) pg_cf_upload_folder\(/', $source), $file . ': each asks for the folder');
	}
}

// The access type of a deleted folder is gone with its row, so nothing says
// it was not private: no other folder is picked, and the one used instead is
// found and made private.
function test_custom_form_upload_of_a_deleted_private_folder_stays_private()
{
	$rows = pg_test_cf_folders(array(10 => array(1, 'private')));
	pg_assert_same(10, pg_cf_upload_folder_pick($rows, 10, 2, array()));

	unset($rows[10]);
	pg_assert_same(0, pg_cf_upload_folder_pick($rows, 10, 2, array()), 'deleted');
	pg_assert_same(0, pg_cf_upload_folder_pick($rows, 10, 2, array(10 => 1)), 'deleted, its restore record left behind');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/custom_form_outputs.php');
	$source = substr($source, (int) strpos($source, 'function pg_cf_upload_folder('));

	pg_assert_contains("AND folder_access_control_type = 'private'", $source, 'only a private folder of the name is taken');
	pg_assert_contains("'9997', 'private',", $source, 'and a new one is made private');
}
