<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Edit Contact saved after the member changed their own details
 * (includes/forms/contact_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
}
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

/**
 * A contact with every box filled. Its end date is a real one, so what an
 * empty column puts back is asked with pg_contact_left_open_bare_row().
 */
function pg_contact_left_open_row($change = array())
{
	return array_merge(array_fill_keys(array_keys(pg_contact_form_opened_kinds()), ''), array(
		'first_name' => 'Ada', 'home_address_1' => 'Old road 1', 'expiration_date' => '2027-01-10',
		'file_id' => '0', 'affiliate_approved' => '0', 'affiliate_commission_rate' => '0.00',
	), $change);
}

function pg_contact_left_open_post($change = array())
{
	return array_merge(array(
		'first_name' => 'Ada', 'home_address_1' => 'Old road 1', 'expiration_date' => '2027-01-10',
		'opened_values' => pg_form_opened_text(pg_contact_left_open_row(), pg_contact_form_opened_kinds()),
	), $change);
}

function test_a_contact_box_nobody_changed_takes_what_is_stored_now()
{
	$post = pg_contact_form_keep_unchanged(pg_contact_left_open_post(array('first_name' => 'Ada B')),
		pg_contact_left_open_row(array('first_name' => 'Adele', 'home_address_1' => 'New street 9', 'expiration_date' => '2028-01-10', 'affiliate_approved' => '1')), true);

	pg_assert_same('Ada B', $post['first_name']);
	pg_assert_same('New street 9', $post['home_address_1']);
	pg_assert_same('2028-01-10', $post['expiration_date']);
	pg_assert_same('1', $post['affiliate_approved']);
}

function test_a_contact_picture_is_kept_or_written_whole()
{
	$stored = pg_contact_left_open_row(array('image' => 'https://example.com/new.png'));

	$kept = pg_contact_form_keep_unchanged(pg_contact_left_open_post(), $stored, false);
	pg_assert_same('https://example.com/new.png', $kept['image_url']);

	$picked = pg_contact_form_keep_unchanged(pg_contact_left_open_post(array('file_id' => '7')), $stored, false);
	pg_assert_same('7', $picked['file_id']);
	pg_assert_false(isset($picked['image_url']));
}

function test_a_contact_form_without_the_field_stays_as_posted()
{
	$post = array('first_name' => 'Ada');
	pg_assert_same($post, pg_contact_form_keep_unchanged($post, pg_contact_left_open_row(array('first_name' => 'Adele')), true));
}

/** A contact as the database holds it with nothing filled in but the first name. */
function pg_contact_left_open_bare_row($change = array())
{
	return array_merge(array_fill_keys(pg_contact_form_text_columns(), null), array(
		'first_name' => 'Ada', 'description' => '', 'tax_number' => '', 'tax_office' => '', 'image' => null,
		'parasut_contact_id' => '', 'affiliate_name' => '', 'affiliate_code' => '', 'expiration_date' => '0000-00-00',
		'file_id' => '0', 'affiliate_approved' => '0', 'affiliate_commission_rate' => '0.00',
	), $change);
}

/** What the browser posts for a contact drawn from $row, with the boxes the person changed. */
function pg_contact_left_open_sent($row, $change = array())
{
	$post = array('opened_values' => pg_form_opened_text($row, pg_contact_form_opened_kinds()));

	foreach (array_diff_key($row, array_flip(array('image', 'file_id', 'affiliate_approved'))) as $column => $value) {
		$post[$column] = (string) $value;
	}

	if ((int) $row['file_id'] > 0) {
		$post['file_id'] = (string) $row['file_id'];
	} elseif ((string) $row['image'] !== '') {
		$post += array('file_id' => '0', 'image_url' => $row['image']);
	}

	if ((string) $row['affiliate_approved'] === '1') {
		$post['affiliate_approved'] = '1';
	}

	$post['expiration_date'] = ($row['expiration_date'] === '0000-00-00') ? '' : $row['expiration_date'];
	$post['affiliate_commission_rate'] = pg_contact_form_commission_rate_value($row['affiliate_commission_rate']);

	return array_merge($post, $change);
}

/** The box a save would be refused on, '' when it goes through. */
function pg_contact_left_open_refused($post, $stored)
{
	$untouched = pg_contact_form_untouched($post, true);
	$refusal = pg_contact_form_refusal_at(pg_contact_form_keep_unchanged($post, $stored, true), $untouched);

	return $refusal ? $refusal['field'] : '';
}

function test_a_contact_with_a_name_only_is_saved()
{
	$row = pg_contact_left_open_bare_row();

	pg_assert_same('', pg_contact_left_open_refused(pg_contact_left_open_sent($row), $row), 'nothing touched');

	$post = pg_contact_left_open_sent($row, array('company' => 'Kodpen'));
	pg_assert_same('', pg_contact_left_open_refused($post, $row), 'a company written');

	$kept = pg_contact_form_keep_unchanged($post, $row, true);
	pg_assert_same($post, $kept, 'every box stays as it was posted');
	pg_assert_same('0000-00-00', pg_contact_form_columns($kept, 1)['expiration_date']);
}

function test_every_contact_column_left_empty_goes_back_as_an_empty_box()
{
	$filled = pg_contact_left_open_bare_row(array_merge(array_fill_keys(pg_contact_form_text_columns(), 'x'), array(
		'expiration_date' => '2027-01-10', 'affiliate_approved' => '1', 'affiliate_commission_rate' => '8.25',
		'affiliate_code' => 'ADA', 'affiliate_name' => 'Ada', 'tax_number' => '1', 'tax_office' => 'x', 'parasut_contact_id' => '7',
		'file_id' => '7',
	)));
	// Emptied by somebody else while the form was open.
	$kept = pg_contact_form_keep_unchanged(pg_contact_left_open_sent($filled), pg_contact_left_open_bare_row(), true);

	foreach (array_keys(pg_contact_form_opened_kinds()) as $column) {
		pg_assert_same(($column === 'first_name') ? 'Ada' : '', $kept[($column === 'image') ? 'image_url' : $column] ?? '', $column);
	}

	pg_assert_same(array(), pg_contact_form_refusal_at($kept));
}

function test_a_contact_date_is_checked_only_when_it_was_changed()
{
	$row = pg_contact_left_open_bare_row(array('expiration_date' => '2027-01-10'));

	pg_assert_same('', pg_contact_left_open_refused(pg_contact_left_open_sent($row), $row), 'left alone');
	pg_assert_same('', pg_contact_left_open_refused(pg_contact_left_open_sent($row, array('expiration_date' => '')), $row), 'emptied');
	pg_assert_same('0000-00-00', pg_contact_form_columns(pg_contact_form_keep_unchanged(pg_contact_left_open_sent($row, array('expiration_date' => '')), $row, true), 1)['expiration_date']);
	pg_assert_same('expiration_date', pg_contact_left_open_refused(pg_contact_left_open_sent($row, array('expiration_date' => '32/13/2027')), $row), 'no date');

	// The box as the site's date order draws it.
	$drawn = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? '1/10/2027' : '10/1/2027';
	$post = pg_contact_left_open_sent($row, array('expiration_date' => $drawn));
	pg_assert_true(in_array('expiration_date', pg_contact_form_untouched($post, true), true), 'the same date in the site\'s order');
	pg_assert_same($drawn, pg_contact_form_keep_unchanged($post, $row, true)['expiration_date'], 'drawn again as typed after a refusal');

	// A date the column took before the save checked it.
	$old = pg_contact_left_open_bare_row(array('expiration_date' => '2027-00-10'));
	pg_assert_same('', pg_contact_left_open_refused(pg_contact_left_open_sent($old), $old), 'a stored date that is none');
}

function test_a_stored_contact_value_nobody_touched_is_not_checked()
{
	$row = pg_contact_left_open_bare_row(array('affiliate_commission_rate' => '150.00', 'affiliate_code' => 'ADA', 'affiliate_approved' => '1', 'email_address' => 'ada at example'));

	pg_assert_same('', pg_contact_left_open_refused(pg_contact_left_open_sent($row), $row), 'an old rate above 100');
	pg_assert_same('affiliate_commission_rate', pg_contact_left_open_refused(pg_contact_left_open_sent($row, array('affiliate_commission_rate' => '160')), $row), 'a new one');

	$admin = array('role' => 0);
	$post = pg_contact_left_open_sent($row);
	pg_assert_same('email_address', pg_contact_form_problem($admin, array(), $post, 0)['field'], 'an address that is none, given now');

	pg_assert_true(pg_contact_form_affiliate_code_kept($post, pg_contact_form_untouched($post, true)), 'the code was not touched');

	$changed = pg_contact_left_open_sent($row, array('affiliate_code' => 'EVE'));
	pg_assert_false(pg_contact_form_affiliate_code_kept($changed, pg_contact_form_untouched($changed, true)), 'another code');

	$waiting = array_merge($row, array('affiliate_approved' => '0'));
	$approved = pg_contact_left_open_sent($waiting, array('affiliate_approved' => '1'));
	pg_assert_false(pg_contact_form_affiliate_code_kept($approved, pg_contact_form_untouched($approved, true)), 'approved with this save');
}

function test_untouched_contact_columns_are_not_written()
{
	$row = pg_contact_left_open_bare_row(array('expiration_date' => '2027-00-10', 'affiliate_code' => ' ADA'));
	$post = pg_contact_left_open_sent($row, array('company' => 'Kodpen'));
	$columns = pg_contact_form_columns($post, 1) + pg_contact_form_affiliate_columns($post, 'ADA');
	$kept = pg_contact_form_kept_columns($columns, $row, pg_contact_form_untouched($post, true));

	pg_assert_same(array('company', 'opt_in', 'user'), array_values(array_diff(array_keys($columns), array_keys($kept))));
	pg_assert_same('2027-00-10', $kept['expiration_date']);

	// A code made for a contact approved without one is written.
	$row = pg_contact_left_open_bare_row();
	$post = pg_contact_left_open_sent($row, array('affiliate_approved' => '1'));
	$kept = pg_contact_form_kept_columns(pg_contact_form_affiliate_columns($post, 'GEN123'), $row, pg_contact_form_untouched($post, true));
	pg_assert_false(isset($kept['affiliate_code']));
}

function test_a_contact_picture_nobody_touched_stays()
{
	foreach (array(array('file_id' => '7'), array('image' => 'https://example.com/a.png'), array()) as $picture) {
		$row = pg_contact_left_open_bare_row($picture);
		$post = pg_contact_left_open_sent($row, array('company' => 'Kodpen'));

		pg_assert_same($post, pg_contact_form_keep_unchanged($post, $row, true));
		pg_assert_same(array(), array_diff(array('file_id', 'image'), pg_contact_form_untouched($post, true)));
	}
}

function test_the_contact_email_mask_leaves_a_stored_value_that_is_no_address()
{
	pg_assert_contains('alias="email"', pg_contact_form_email_mask(null));
	pg_assert_contains('alias="email"', pg_contact_form_email_mask('ada@example.com'));
	pg_assert_same('', pg_contact_form_email_mask('ada at example'));
}

/** Every way "no end date" is sent. */
function pg_contact_left_open_no_end_dates()
{
	return array('empty' => '', 'spaces' => ' ', 'null' => null, '0' => '0', 'number 0' => 0, 'zero date' => '0000-00-00', 'zero date and time' => '0000-00-00 00:00:00');
}

// Edit Contact and Create Contact ask the refusal; a contact without an end
// date saves unchanged whatever stands for "none", stored or sent.
function test_no_end_date_is_no_refusal_in_any_shape()
{
	foreach (array('0000-00-00', '', null) as $stored) {
		$row = pg_contact_left_open_bare_row(array('expiration_date' => $stored));

		foreach (pg_contact_left_open_no_end_dates() as $name => $sent) {
			$name = var_export($stored, true) . ' stored, ' . $name . ' sent';
			$post = pg_contact_left_open_sent($row, array('expiration_date' => $sent));

			pg_assert_same(array(), pg_contact_form_refusal_at($post), $name . ', checked as a new contact');
			pg_assert_true(in_array('expiration_date', pg_contact_form_untouched($post, true), true), $name . ', untouched');
			pg_assert_same(array(), pg_contact_form_refusal_at(pg_contact_form_keep_unchanged($post, $row, true)), $name . ', put back');
			pg_assert_same('0000-00-00', pg_contact_form_columns($post, 1)['expiration_date'], $name . ', saved');
		}

		$post = pg_contact_left_open_sent($row);
		unset($post['expiration_date']);
		pg_assert_same(array(), pg_contact_form_refusal_at(pg_contact_form_keep_unchanged($post, $row, true)), 'no box sent');
	}
}

// What is put back has to pass the checks on its own, for the row the
// database gives and not one written as the boxes show it.
function test_what_is_put_back_passes_the_checks_without_the_untouched_list()
{
	$opened = pg_contact_left_open_bare_row(array('expiration_date' => '2027-01-10', 'affiliate_commission_rate' => '8.25'));

	foreach (array('0000-00-00', '2028-01-10') as $end) {
		$now = pg_contact_left_open_bare_row(array('expiration_date' => $end));
		pg_assert_same(array(), pg_contact_form_refusal_at(pg_contact_form_keep_unchanged(pg_contact_left_open_sent($opened), $now, true)), $end);
	}
}

// The doors that do not ask the refusal have a reader of their own: a file's
// row is saved without an end date (what is no date is told, never a stop),
// the Site API writes no end date at all, and a Workspace change reads the
// zero date as none.
function test_no_end_date_stops_no_other_door()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/customers.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	foreach (pg_contact_left_open_no_end_dates() as $name => $sent) {
		pg_assert_same('0000-00-00', pg_contact_import_value('expiration_date', $sent, 0, 'End')['value'], 'import, ' . $name);
		pg_assert_same(array("company = 'Kodpen'"), api_customer_set_clauses(array('company' => 'Kodpen', 'expiration_date' => $sent)), 'Site API, ' . $name);
	}

	foreach (array('', '0000-00-00') as $sent) {
		pg_assert_same('0000-00-00', ws_change_date_column(ws_change_value(array('date', 0, 'End', 'expiration_date'), $sent)), 'Workspace, ' . $sent);
	}
}
