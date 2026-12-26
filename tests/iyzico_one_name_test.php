<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that people read one name, "iyzico", for the payment service: on the
 * panel's screens, in the log, in mails and on receipts, in every panel
 * language. "Iyzipay" and "Pay With Iyzico" stay as stored values.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_provider.php');

// No translation says "Iyzipay" or "Iyzico", but for the words the settings
// search listens to and the upgrade line that names the stored value.
function test_iyzico_one_name_in_every_language()
{
	foreach (array('tr', 'de', 'es', 'fr') as $lang) {
		foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/' . $lang . '/*.json') as $file) {
			foreach ((array) json_decode((string) file_get_contents($file), true) as $key => $value) {
				if (strpos($key, 'orders.payment_method already knows') !== 0) {
					pg_assert_same(0, preg_match('/Iyzipay|Iyzico|İyzico/u', (string) $value), $lang . ': ' . $key);
				}
			}
		}
	}
}

function test_iyzico_one_name_for_the_method_and_the_service()
{
	pg_assert_same('Pay with iyzico', pg_payment_method_label('Pay With Iyzico'));
	pg_assert_same('iyzico', pg_payment_log_name('iyzico'));
	pg_assert_same('iyzico', pg_payment_log_name('pay_with_iyzico'));
	pg_assert_same('iyzico', pg_payment_provider_panel(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => '1'), 'Iyzipay', 'live')['label']);

	// The value the setting stores is not a name.
	pg_assert_same('Iyzipay', pg_payment_driver('iyzico')['gateway']);
	pg_assert_contains('<option value="Iyzipay"\' . $ecommerce_payment_gateway_iyzipay . \'>iyzico</option>', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/commerce.php'));
}
