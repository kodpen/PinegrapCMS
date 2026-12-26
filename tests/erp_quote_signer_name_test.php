<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name the signature card of a sales quote opens with: a firm
 * is not the person who signs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

// A person's account names who signs.
function test_quote_signer_name_opens_with_the_person()
{
	pg_assert_same('Aoife Ní Bhriain', erp_quote_signer_default(array('account_title' => 'Aoife Ní Bhriain', 'account_is_person' => '1')));
}

// A firm's title would be sealed as the signer's name, and stays for good.
function test_quote_signer_name_of_a_firm_is_left_to_be_typed()
{
	pg_assert_same('', erp_quote_signer_default(array('account_title' => 'Harbour Software Ltd', 'account_is_person' => '0')));
	// The account is gone: nobody is known.
	pg_assert_same('', erp_quote_signer_default(array('account_title' => null, 'account_is_person' => null)));
}

// The card asks it, and the quote is read with what it needs.
function test_quote_signer_name_is_asked_by_the_card()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php');
	$quotes = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

	pg_assert_true(strpos($screen, "['erp_quote_signer'][\$quote_id] ?? erp_quote_signer_default(\$quote)") !== false);
	pg_assert_true(strpos($quotes, 'a.is_person AS account_is_person') !== false);
}
