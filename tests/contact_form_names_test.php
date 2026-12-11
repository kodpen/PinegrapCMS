<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The field names Create Contact and Edit Contact post stay the same set
 * whatever the layout (includes/forms/contact_form.php, add_contact.php,
 * edit_contact.php): a renamed or dropped name would leave a column unsaved.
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

/**
 * The sorted, unique name="…" values of the boxes and buttons in a markup
 * or source text.
 *
 * @param string $html
 * @return array
 */
function contact_form_names_test_names($html)
{
	preg_match_all('/<(?:input|select|textarea|button)\b[^>]*?\sname="([^"]+)"/', $html, $matches);
	$names = array_values(array_unique($matches[1]));
	sort($names);

	return $names;
}

function test_contact_form_names_shared_form()
{
	if (!defined('AFFILIATE_PROGRAM')) {
		define('AFFILIATE_PROGRAM', true);
	}

	if (!defined('MEMBER_ID_LABEL')) {
		define('MEMBER_ID_LABEL', 'Member ID');
	}

	if (!defined('AFFILIATE_DEFAULT_COMMISSION_RATE')) {
		define('AFFILIATE_DEFAULT_COMMISSION_RATE', 10);
	}

	$groups = array(
		array('id' => '3', 'name' => 'News', 'email_subscription' => '1', 'kind' => 'static'),
		array('id' => '8', 'name' => 'VIP', 'email_subscription' => '0', 'kind' => 'static'),
	);

	$html = pg_contact_form_name_card(array(), true, '') . pg_contact_form_detail_cards(array(), true, '', pg_contact_form_group_cells($groups, array()), array());

	pg_assert_same(array(
		'affiliate_approved', 'affiliate_code', 'affiliate_commission_rate', 'affiliate_name',
		'business_address_1', 'business_address_2', 'business_city', 'business_country', 'business_fax',
		'business_phone', 'business_state', 'business_zip_code', 'company', 'contact_group_3',
		'contact_group_8', 'contact_group_opt_in_3', 'department', 'description', 'expiration_date',
		'first_name', 'home_address_1', 'home_address_2', 'home_city', 'home_country', 'home_fax',
		'home_phone', 'home_state', 'home_zip_code', 'last_name', 'lead_source', 'member_id',
		'mobile_phone', 'nickname', 'office_location', 'salutation', 'suffix', 'tax_number',
		'tax_office', 'title', 'website',
	), contact_form_names_test_names($html), 'the shared form posts the same names');
}

function test_contact_form_names_screens()
{
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_contact.php');
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_contact.php');

	pg_assert_same(array('email_address', 'opt_in', 'send_to', 'submit_create'), contact_form_names_test_names($add), 'Create Contact\'s own names');
	pg_assert_same(array('email_address', 'id', 'opt_in', 'parasut_contact_id', 'send_to', 'submit_delete', 'submit_save'), contact_form_names_test_names($edit), 'Edit Contact\'s own names');
}
