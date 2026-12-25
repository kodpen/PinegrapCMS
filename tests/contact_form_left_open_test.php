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
