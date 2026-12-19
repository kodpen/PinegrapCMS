<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found around the account form's taxpayer lookup
 * (erp_taxpayer_lookup.php): GİB's answer kept on a card after its tax
 * number was changed, and an answer left on screen for a number no longer
 * in the box.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');

// The kept e-Invoice answer belongs to one number: a different number
// drops it, a different way of writing the same number keeps it.
function test_erp_account_tax_number_changed()
{
	pg_assert_true(erp_account_tax_number_changed('1234567808', '9876543210'), 'another VKN');
	pg_assert_true(erp_account_tax_number_changed('1234567808', ''), 'number removed');
	pg_assert_true(erp_account_tax_number_changed('', '1234567808'), 'number added');
	pg_assert_true(erp_account_tax_number_changed('0123456789', '123456789'), 'a leading zero is a digit');
	pg_assert_true(erp_account_tax_number_changed('GB123', 'GB124'), 'foreign number');
	pg_assert_false(erp_account_tax_number_changed('1234567808', '123 456 78 08'), 'spaces');
	pg_assert_false(erp_account_tax_number_changed('123.456.7808', '1234567808'), 'dots');
	pg_assert_false(erp_account_tax_number_changed('gb 123-4', 'GB1234'), 'case and dashes');
	pg_assert_false(erp_account_tax_number_changed('', ''), 'both empty');
}

// The account save drops the kept answer when the number changes.
function test_erp_account_save_drops_answer_of_old_number()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	pg_assert_contains("einvoice_user = '0'", $source);
	pg_assert_contains('erp_account_tax_number_changed((string) $stored_number, $columns[\'tax_number\'])', $source);
}

// An answer on screen is about the number it was asked for: typing another
// number takes it away (and with it the offer of the registered name), on
// the account form and in the New account dialog.
function test_erp_taxpayer_answer_cleared_on_typing()
{
	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
	pg_assert_contains('number.addEventListener("input"', $form);
	pg_assert_contains('if (asked !== digits(number))', $form);

	$quick = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_account_quick.js');
	pg_assert_contains("form.elements.tax_number.addEventListener('input'", $quick);
	pg_assert_contains('if (asked !== digits())', $quick);
}
