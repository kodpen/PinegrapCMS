<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP account form's Find a contact (erp_account_form_contact_card(),
 * includes/erp/account_form.php): a contact found by its phone number shows
 * the number, in the list and once picked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_erp_account_form_contact_phone_is_shown()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');

	pg_assert_contains('if (contact.phone) { details.push(escapeHtml(contact.phone)); }', $source, 'the row shows the number');
	pg_assert_contains('if (contact.phone) { lines.push(escapeHtml(contact.phone)); }', $source, 'and so does the picked contact');
	pg_assert_contains("\$search_all ? lang('Name, company, e-mail or phone') : lang('Name or company')", $source, 'the box says a number can be typed, only to who may search it');
}
