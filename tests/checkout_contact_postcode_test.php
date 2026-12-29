<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The postcode a checkout writes on the contact: its column is shorter than
 * the order's, and a part of a postcode is another postcode.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_contact.php');

function test_checkout_contact_postcode()
{
	pg_assert_same('78701-1234', pg_checkout_contact_postcode(' 78701-1234 '), 'one that fits stays');
	pg_assert_same('SW1A 1AA', pg_checkout_contact_postcode('SW1A 1AA'), 'its space too');
	pg_assert_same('90210-1234', pg_checkout_contact_postcode('90210 - 1234'), 'without its spaces it fits');
	pg_assert_same('', pg_checkout_contact_postcode('01310-100 São Paulo'), 'never a part of one');
	pg_assert_contains('pg_checkout_contact_postcode($liveform->get_field_value(\'billing_zip_code\'))',
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/checkout_contact.php'), 'the contact is written with it');
}
