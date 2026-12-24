<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address of an ERP account beside its contact's
 * (includes/fn/erp_account_address.php): when the two differ, what is said
 * and offered, who may take it over, and that it is told of once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');

function test_erp_account_address_offered()
{
	pg_assert_same('new@example.com', pg_erp_address_offered('old@example.com', 'new@example.com'), 'the contact moved');
	pg_assert_same('new@example.com', pg_erp_address_offered('', ' new@example.com '), 'an account without an address');
	pg_assert_same('', pg_erp_address_offered(' Ann@Example.com', 'ann@example.COM '), 'letter case and outer spaces');
	pg_assert_same('', pg_erp_address_offered('old@example.com', ''), 'an emptied contact address');
	pg_assert_same('', pg_erp_address_offered('old@example.com', null), 'a contact without one');
	pg_assert_same('', pg_erp_address_offered('old@example.com', 'ann at example.com'), 'not an address');
	pg_assert_same('', pg_erp_address_offered('old@example.com', str_repeat('a1', 32)), 'an erased person');
	pg_assert_same('muller@example.com', pg_erp_address_offered('müller@example.com', 'muller@example.com'), 'another letter is another address');

	if (pg_email_idn_ready()) {
		pg_assert_same('', pg_erp_address_offered('info@xn--r8jz45g.jp', 'info@例え.jp'), 'one domain in two spellings');
	}
}
