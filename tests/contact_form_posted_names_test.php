<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pins the set of field names the Contact screens post (add_contact.php,
 * edit_contact.php and their shared form, includes/forms/contact_form.php).
 * A layout round may move, group or fold fields, never add, drop or rename
 * one: the save reads these names, the API and the importer write the same
 * columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

// The names of the form controls in a piece of markup or source; a name
// built with a group id ('contact_group_' . $id) keeps its literal prefix.
function contact_form_posted_names_in($text)
{
	preg_match_all('/<(?:input|select|textarea|button)\b[^>]*\bname="([a-z][a-z0-9_]*)/', $text, $found);

	return $found[1];
}

// The work, home and reach boxes are drawn by pg_contact_form_text_field()
// with the name as its second argument.
function contact_form_posted_names_text_fields($source)
{
	preg_match_all('/pg_contact_form_text_field\(\$values, \'([a-z][a-z0-9_]*)\'/', $source, $found);

	return $found[1];
}

function contact_form_posted_names_all()
{
	$names = array();

	foreach (array('includes/forms/contact_form.php', 'add_contact.php', 'edit_contact.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$names = array_merge($names, contact_form_posted_names_in($source), contact_form_posted_names_text_fields($source));
	}

	// The name boxes are drawn from a list; the markup tells their names.
	$names = array_merge($names, contact_form_posted_names_in(pg_contact_form_name_card(array(), true)));
	$names = array_values(array_unique($names));
	sort($names);

	return $names;
}

function test_contact_form_posted_names_unchanged()
{
	$expected = array(
		'affiliate_approved', 'affiliate_code', 'affiliate_commission_rate', 'affiliate_name',
		'business_address_1', 'business_address_2', 'business_city', 'business_country',
		'business_fax', 'business_phone', 'business_state', 'business_zip_code',
		'company', 'contact_group_', 'contact_group_opt_in_', 'department', 'description',
		'email_address', 'expiration_date', 'file_id', 'first_name',
		'home_address_1', 'home_address_2', 'home_city', 'home_country', 'home_fax',
		'home_phone', 'home_state', 'home_zip_code', 'id', 'image_url', 'last_name',
		'lead_source', 'member_id', 'mobile_phone', 'nickname', 'office_location',
		'opt_in', 'parasut_contact_id', 'salutation', 'send_to', 'submit_create',
		'submit_delete', 'submit_save', 'suffix', 'tax_number', 'tax_office', 'title',
		'website',
	);
	sort($expected);

	pg_assert_same($expected, contact_form_posted_names_all(), 'the Contact screens post the same field names');
}

// Every text column the save reads has a box on the form.
function test_contact_form_posted_names_cover_the_columns()
{
	$names = contact_form_posted_names_all();

	foreach (pg_contact_form_text_columns() as $column) {
		pg_assert_true(in_array($column, $names, true), $column . ' has a box');
	}
}
